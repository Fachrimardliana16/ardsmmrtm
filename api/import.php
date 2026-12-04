<?php
/**
 * Ardson Maritime — importer SQL sekali pakai.
 *
 * Menjalankan schema.sql lalu seed.sql langsung dari server, tanpa perlu
 * phpMyAdmin atau memindahkan berkas ke laptop.
 *
 * CARA PAKAI
 *   1. Buka config.php, tambahkan baris:  'import_token' => 'ISI_TOKEN_RAHASIA',
 *      (token bebas, minimal 16 karakter)
 *   2. Buka di browser:
 *      https://beta.ardsonmaritime.com/api/import.php?token=ISI_TOKEN_RAHASIA
 *   3. SETELAH SELESAI, HAPUS FILE INI:
 *      rm ~/domains/ardsonmaritime.com/public_html/beta/api/import.php
 *
 * Tanpa token yang benar, skrip menolak berjalan.
 */

declare(strict_types=1);

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    exit('config.php belum ada.');
}
$CONFIG = require $configPath;

$token = $CONFIG['import_token'] ?? '';
if (!is_string($token) || strlen($token) < 16) {
    http_response_code(403);
    exit('import_token belum diisi di config.php (minimal 16 karakter).');
}
if (!hash_equals($token, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit('Token salah.');
}

header('Content-Type: text/plain; charset=utf-8');

$d = $CONFIG['db'];
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $d['host'], $d['port'], $d['name'], $d['charset']);

try {
    $pdo = new PDO($dsn, $d['user'], $d['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Koneksi database gagal: ' . $e->getMessage());
}

echo "Terhubung ke database: {$d['name']}\n";
echo str_repeat('=', 56), "\n\n";

/**
 * Pecah isi berkas SQL menjadi statement, dengan menghormati tanda kutip
 * tunggal dan komentar. Sengaja sederhana: cukup untuk skema proyek ini.
 */
function split_sql(string $sql): array
{
    $statements = [];
    $current = '';
    $inString = false;
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];

        // Di dalam string: hanya peduli kutip tunggal, dengan '' sebagai escape
        if ($inString) {
            $current .= $c;
            if ($c === "'") {
                if ($i + 1 < $len && $sql[$i + 1] === "'") {
                    $current .= $sql[++$i];
                } else {
                    $inString = false;
                }
            }
            continue;
        }

        // Komentar baris
        if ($c === '-' && substr($sql, $i, 2) === '--') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            $current .= "\n";
            continue;
        }

        // Komentar blok
        if ($c === '/' && substr($sql, $i, 2) === '/*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $len : $end + 1;
            continue;
        }

        if ($c === "'") {
            $inString = true;
            $current .= $c;
            continue;
        }

        if ($c === ';') {
            $trimmed = trim($current);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $current = '';
            continue;
        }

        $current .= $c;
    }

    $trimmed = trim($current);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }
    return $statements;
}

function run_file(PDO $pdo, string $file, string $label): void
{
    if (!is_file($file)) {
        echo "[LEWATI] {$label}: berkas tidak ditemukan ({$file})\n";
        return;
    }
    $sql = file_get_contents($file);
    $statements = split_sql($sql);
    echo "{$label}: " . count($statements) . " statement\n";

    $n = 0;
    foreach ($statements as $stmt) {
        $n++;
        try {
            $pdo->exec($stmt);
        } catch (PDOException $e) {
            $code = $e->errorInfo[1] ?? 0;
            // 1050 tabel sudah ada, 1062 duplikat — keduanya aman diabaikan
            if (in_array($code, [1050, 1062], true)) {
                echo "  #{$n} dilewati (sudah ada)\n";
                continue;
            }
            echo "  #{$n} GAGAL: " . $e->getMessage() . "\n";
            echo "  Potongan: " . substr(preg_replace('/\s+/', ' ', $stmt), 0, 140) . "…\n";
        }
    }
    echo "{$label}: selesai\n\n";
}

run_file($pdo, __DIR__ . '/schema.sql', 'SKEMA');
run_file($pdo, __DIR__ . '/seed.sql', 'DATA AWAL');

// ---------------------------------------------------------------
// Ringkasan hasil
// ---------------------------------------------------------------

echo str_repeat('=', 56), "\nISI DATABASE SEKARANG\n";

foreach (['jobs', 'insights', 'settings', 'seafarers', 'crew_requests', 'contacts', 'subscribers'] as $table) {
    try {
        $count = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        printf("  %-16s %d baris\n", $table, $count);
    } catch (Throwable $e) {
        printf("  %-16s TIDAK ADA (%s)\n", $table, $e->getMessage());
    }
}

echo "\nSELESAI. HAPUS FILE api/import.php sekarang:\n";
echo "  rm ~/domains/ardsonmaritime.com/public_html/beta/api/import.php\n";
