<?php
/**
 * Ardson Maritime — diagnostik koneksi database (khusus CLI).
 *
 * Mencoba beberapa kemungkinan nama user MySQL dengan password yang sudah
 * tersimpan di config.php, lalu melaporkan mana yang berhasil.
 *
 * Jalankan:
 *   php diag.php
 *
 * Tidak bisa diakses lewat browser (menolak kalau bukan CLI).
 * HAPUS file ini setelah masalah koneksi selesai.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Hanya bisa dijalankan dari CLI.\n");
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    exit("config.php belum ada.\n");
}
$c = require $configPath;
$d = $c['db'];

echo "=== Konfigurasi saat ini ===\n";
echo "host : {$d['host']}\n";
echo "port : {$d['port']}\n";
echo "db   : {$d['name']}\n";
echo "user : {$d['user']}\n";
echo "pass : " . (empty($d['pass']) ? 'KOSONG' : 'terisi (' . strlen((string) $d['pass']) . ' karakter)') . "\n";
echo "\n";

// Kandidat nama user: yang ada di config, versi ber-prefix, dan tanpa prefix.
$base = preg_replace('/^u\d+_/', '', (string) $d['user']);
$candidates = array_values(array_unique(array_filter([
    (string) $d['user'],
    'u948800133_' . $base,
    $base,
    'u948800133_' . $base . '_db',
])));

echo "=== Menguji user dengan password dari config.php ===\n";
$winner = null;
foreach ($candidates as $user) {
    try {
        $pdo = new PDO(
            "mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4",
            $user,
            (string) $d['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $msg = $pdo->query('SELECT VERSION()')->fetchColumn();
        echo "  COCOK  {$user}   (server: {$msg})\n";
        $winner = $user;
        break;
    } catch (PDOException $e) {
        $code = $e->errorInfo[1] ?? 0;
        $reason = match (true) {
            $code === 1045 => 'akses ditolak (user/password salah)',
            $code === 1049 => 'database tidak ditemukan',
            $code === 1044 => 'user tidak punya izin ke database ini',
            default        => substr($e->getMessage(), 0, 70),
        };
        echo "  gagal  {$user}   -> {$reason}\n";
    }
}

echo "\n";

if ($winner === null) {
    echo "Tidak ada kombinasi user yang berhasil.\n\n";
    echo "Kemungkinan penyebab:\n";
    echo "  1. Password di config.php salah (reset dari hPanel > Databases)\n";
    echo "  2. User belum ditambahkan ke database (hPanel > Databases > Add user)\n";
    echo "  3. Nama user memakai suffix acak, mis. u948800133_XXXXX\n";
    echo "     -> lihat di hPanel > Databases > MySQL Databases\n";
    exit(1);
}

// ---------------------------------------------------------------
// Cek tabel bila berhasil
// ---------------------------------------------------------------

echo "=== Tabel di database '{$d['name']}' ===\n";
$expected = ['jobs', 'insights', 'settings', 'seafarers', 'crew_requests', 'contacts', 'subscribers', 'counters'];
$found = [];
try {
    $rows = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $found = array_map('strval', $rows);
} catch (Throwable $e) {
    echo "  gagal membaca daftar tabel: " . $e->getMessage() . "\n";
}

if (!$found) {
    echo "  (kosong — belum ada tabel, jalankan import.php)\n";
} else {
    foreach ($expected as $t) {
        if (in_array($t, $found, true)) {
            $n = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            printf("  %-16s ADA      %d baris\n", $t, $n);
        } else {
            printf("  %-16s BELUM ADA\n", $t);
        }
    }
    $extra = array_diff($found, $expected);
    if ($extra) {
        echo "  tabel lain: " . implode(', ', $extra) . "\n";
    }
}

echo "\n";
if ($winner !== $d['user']) {
    echo "PERBAIKI config.php: ubah 'user' menjadi '{$winner}'\n";
} else {
    echo "User di config.php sudah benar.\n";
}
