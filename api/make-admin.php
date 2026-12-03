<?php
/**
 * Ardson Maritime — pembuat akun admin pertama.
 *
 * Jalankan SEKALI lewat CLI:
 *   php make-admin.php email@domain.com "Nama Admin"
 *
 * Password dibaca dari input tersembunyi (tidak masuk riwayat shell)
 * atau dari environment AM_ADMIN_PASS.
 *
 * Setelah akun berhasil dibuat, HAPUS file ini:
 *   rm make-admin.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Hanya bisa dijalankan dari CLI.\n");
}

require __DIR__ . '/lib.php';

$email = $argv[1] ?? '';
$name  = $argv[2] ?? 'Administrator';

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Pakai: php make-admin.php email@domain.com \"Nama Admin\"\n");
}

$pass = getenv('AM_ADMIN_PASS') ?: '';
if ($pass === '') {
    fwrite(STDOUT, 'Password untuk ' . $email . ': ');
    // Baca tanpa echo bila terminal mendukung
    $isTty = stream_isatty(STDIN);
    if ($isTty) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $pass = rtrim((string) fgets(STDIN), "\r\n");
    if ($isTty) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    }
}

if (strlen($pass) < 8) {
    exit("Password minimal 8 karakter.\n");
}

$pdo = db();

// Pastikan tabel admin ada
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach (['admin_users', 'admin_sessions', 'admin_roles'] as $t) {
    if (!in_array($t, $tables, true)) {
        exit("Tabel '{$t}' belum ada. Jalankan schema-admin.sql dulu.\n");
    }
}

$chk = $pdo->prepare('SELECT id FROM admin_users WHERE email = ?');
$chk->execute([$email]);
$existing = $chk->fetchColumn();

if ($existing) {
    $pdo->prepare('UPDATE admin_users SET password_hash = ?, name = ?, status = ? WHERE id = ?')
        ->execute([password_hash($pass, PASSWORD_DEFAULT), $name, 'active', $existing]);
    // Cabut semua sesi lama akun ini
    $pdo->prepare('DELETE FROM admin_sessions WHERE user_id = ?')->execute([$existing]);
    echo "Password akun '{$email}' direset. Semua sesi lama dicabut.\n";
} else {
    $pdo->prepare(
        'INSERT INTO admin_users (name, email, password_hash, role, status) VALUES (?,?,?,?,?)'
    )->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), 'superadmin', 'active']);
    echo "Akun admin '{$email}' dibuat dengan peran superadmin.\n";
}

echo "\nLogin di: https://beta.ardsonmaritime.com/admin/login.html\n";
echo "HAPUS file ini sekarang:  rm " . __DIR__ . "/make-admin.php\n";
