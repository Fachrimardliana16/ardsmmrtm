<?php
/**
 * Ardson Maritime — pembuat akun admin pertama.
 *
 * Jalankan SEKALI:
 *   php make-admin.php admin@domain.com "Nama Admin" 'PasswordKuat123'
 *
 * Password boleh dikirim sebagai argumen ke-3 (praktis di shared hosting
 * yang tidak punya TTY interaktif), atau lewat environment AM_ADMIN_PASS.
 * Setelah akun jadi, HAPUS file ini.
 */

declare(strict_types=1);

// Izinkan CLI maupun web — sebagian shared hosting menjalankan `php`
// sebagai CGI sehingga PHP_SAPI bukan 'cli'.
$isCli = PHP_SAPI === 'cli';

require __DIR__ . '/lib.php';

$email = $argv[1] ?? $_GET['email'] ?? '';
$name  = $argv[2] ?? $_GET['name'] ?? 'Administrator';
$pass  = $argv[3] ?? getenv('AM_ADMIN_PASS') ?: ($_GET['password'] ?? '');

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Pakai: php make-admin.php email@domain.com \"Nama Admin\" 'PasswordKuat123'\n");
}

if ($pass === '') {
    if ($isCli) {
        fwrite(STDOUT, 'Password untuk ' . $email . ': ');
        $tty = @stream_isatty(STDIN);
        if ($tty) {
            shell_exec('stty -echo 2>/dev/null');
        }
        $pass = rtrim((string) fgets(STDIN), "\r\n");
        if ($tty) {
            shell_exec('stty echo 2>/dev/null');
            fwrite(STDOUT, "\n");
        }
    }
    if ($pass === '') {
        exit("Password kosong. Kirim sebagai argumen ke-3.\n");
    }
}

if (strlen($pass) < 8) {
    exit("Password minimal 8 karakter.\n");
}

$pdo = db();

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
