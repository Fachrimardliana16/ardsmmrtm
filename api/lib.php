<?php
/**
 * Ardson Maritime — helper API (dipakai index.php dan admin.php)
 *
 * Berisi: koneksi DB, respons JSON, autentikasi admin, rate limit,
 * validasi, katalog, dan pembuat referensi.
 */

declare(strict_types=1);

// ---------------------------------------------------------------
// Bootstrap konfigurasi
// ---------------------------------------------------------------

function am_config(): array
{
    static $cfg = null;
    if (is_array($cfg)) {
        return $cfg;
    }
    $path = __DIR__ . '/config.php';
    if (!is_file($path)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'API belum dikonfigurasi.']);
        exit;
    }
    $cfg = require $path;
    return $cfg;
}

function am_boot(): void
{
    $cfg = am_config();
    ini_set('display_errors', $cfg['debug'] ? '1' : '0');
    error_reporting($cfg['debug'] ? E_ALL : 0);
    date_default_timezone_set('Asia/Jakarta');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && in_array($origin, $cfg['allowed_origins'], true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

// ---------------------------------------------------------------
// Respons
// ---------------------------------------------------------------

function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ok(array $data, int $status = 200): void
{
    json_out(['ok' => true] + $data, $status);
}

function fail(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'message' => $message], $status);
}

// ---------------------------------------------------------------
// Database
// ---------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $d = am_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $d['host'], $d['port'], $d['name'], $d['charset']);
    try {
        $pdo = new PDO($dsn, $d['user'], $d['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('[ardson-api] DB connection failed: ' . $e->getMessage());
        fail('Layanan sedang tidak tersedia.', 503);
    }
    return $pdo;
}

// ---------------------------------------------------------------
// Autentikasi admin
// ---------------------------------------------------------------

const SESSION_TTL = 43200; // 12 jam

function bearer_token(): string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $h = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (stripos($h, 'Bearer ') === 0) {
        return trim(substr($h, 7));
    }
    return '';
}

/** Kembalikan baris user untuk token yang valid, atau 401. */
function require_admin(): array
{
    $token = bearer_token();
    if ($token === '') {
        fail('Sesi tidak ditemukan. Silakan masuk kembali.', 401);
    }
    $hash = hash('sha256', $token);
    $stmt = db()->prepare(
        'SELECT s.user_id, s.expires_at, u.name, u.email, u.role, u.status
           FROM admin_sessions s
           JOIN admin_users u ON u.id = s.user_id
          WHERE s.token_hash = ? LIMIT 1'
    );
    $stmt->execute([$hash]);
    $row = $stmt->fetch();

    if (!$row) {
        fail('Sesi tidak valid. Silakan masuk kembali.', 401);
    }
    if (strtotime($row['expires_at']) < time()) {
        db()->prepare('DELETE FROM admin_sessions WHERE token_hash = ?')->execute([$hash]);
        fail('Sesi sudah berakhir. Silakan masuk kembali.', 401);
    }
    if (($row['status'] ?? 'active') !== 'active') {
        fail('Akun ini tidak aktif.', 403);
    }

    // Perpanjang otomatis bila masa berlaku tinggal separuh
    if (strtotime($row['expires_at']) - time() < SESSION_TTL / 2) {
        db()->prepare('UPDATE admin_sessions SET expires_at = ? WHERE token_hash = ?')
            ->execute([date('Y-m-d H:i:s', time() + SESSION_TTL), $hash]);
    }

    return $row;
}

function issue_token(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    db()->prepare(
        'INSERT INTO admin_sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)'
    )->execute([hash('sha256', $token), $userId, date('Y-m-d H:i:s', time() + SESSION_TTL)]);
    // Bersihkan sesi kedaluwarsa sekali-sekian
    db()->prepare('DELETE FROM admin_sessions WHERE expires_at < NOW()')->execute();
    return $token;
}

function log_event(string $level, ?string $actor, string $action, ?string $target = null, ?string $detail = null): void
{
    try {
        db()->prepare(
            'INSERT INTO admin_logs (level, actor, action, target, detail) VALUES (?, ?, ?, ?, ?)'
        )->execute([$level, $actor, $action, $target, $detail]);
    } catch (Throwable $e) {
        error_log('[ardson-api] log_event: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------
// Rate limit
// ---------------------------------------------------------------

function rate_limit_check(): void
{
    $cfg = am_config();
    $ip  = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown')[0]);
    $key = sys_get_temp_dir() . '/ardson_rl_' . md5($ip);
    $now = time();
    $max = (int) $cfg['rate_limit']['max'];
    $win = (int) $cfg['rate_limit']['window'];

    $hits = [];
    if (is_file($key)) {
        $raw = @file_get_contents($key);
        if ($raw !== false) {
            $hits = json_decode($raw, true) ?: [];
        }
    }
    $hits = array_values(array_filter($hits, static fn ($t) => ($now - (int) $t) < $win));

    if (count($hits) >= $max) {
        fail('Terlalu banyak pengiriman. Silakan coba lagi nanti.', 429);
    }
    $hits[] = $now;
    @file_put_contents($key, json_encode($hits), LOCK_EX);
}

// ---------------------------------------------------------------
// Input & validasi
// ---------------------------------------------------------------

function body(): array
{
    static $parsed = null;
    if (is_array($parsed)) {
        return $parsed;
    }
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ctype, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $parsed = json_decode($raw ?: '{}', true) ?: [];
    } else {
        $parsed = $_POST ?: [];
    }
    return $parsed;
}

function field(array $src, string $key, string $label, bool $required = true, int $max = 0): string
{
    $v = isset($src[$key]) ? trim((string) $src[$key]) : '';
    if ($required && $v === '') {
        fail($label . ' wajib diisi.', 422);
    }
    if ($max > 0 && mb_strlen($v) > $max) {
        fail($label . ' terlalu panjang (maksimal ' . $max . ' karakter).', 422);
    }
    return $v;
}

function need_email(string $email): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('Alamat email tidak valid.', 422);
    }
}

function need_enum(string $value, array $allowed, string $label): string
{
    if (!in_array($value, $allowed, true)) {
        fail($label . ' tidak dikenali.', 422);
    }
    return $value;
}

function client_ip(): string
{
    return substr(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0]), 0, 64);
}

function next_reference(PDO $pdo, string $counter, string $prefix): string
{
    $pdo->prepare('UPDATE counters SET value = value + 1 WHERE name = ?')->execute([$counter]);
    $stmt = $pdo->prepare('SELECT value FROM counters WHERE name = ?');
    $stmt->execute([$counter]);
    $n = (int) ($stmt->fetchColumn() ?: 1);
    return sprintf('%s-%s-%05d', $prefix, date('Y'), $n);
}

// ---------------------------------------------------------------
// Katalog (cermin server/src/data/catalog.js)
// ---------------------------------------------------------------

const RANKS_DECK = [
    'Master / Captain', 'Chief Officer', 'Second Officer', 'Third Officer',
    'Fourth Officer', 'Deck Cadet', 'Bosun', 'Able Seaman (AB)',
    'Ordinary Seaman (OS)', 'Deck Rating',
];
const RANKS_ENGINE = [
    'Chief Engineer', 'Second Engineer', 'Third Engineer', 'Fourth Engineer',
    'Fifth Engineer', 'Engine Cadet', 'ETO', 'Electrician', 'Fitter',
    'Motorman', 'Oiler', 'Wiper', 'Engine Rating',
];
const VESSEL_TYPES = [
    'Container Vessel', 'Bulk Carrier', 'General Cargo', 'Oil / Product Tanker',
    'Chemical Tanker', 'LNG / LPG Carrier', 'Offshore Vessel', 'Tugboat',
    'Supply Vessel (PSV / AHTS)', 'Passenger / Cruise Ship', 'Ferry / Ro-Ro',
    'Yacht', 'Fishing Vessel', 'Other Vessel', 'No Experience',
];
const DOCUMENTS = [
    'Passport', "Seaman's Book", 'BST (Basic Safety Training)',
    'Medical Certificate (Fit for Sea Service)',
];
const JOB_CATEGORIES = ['deck', 'engine'];
const JOB_STATUSES = ['open', 'filled', 'closed'];
const SEAFARER_STATUSES = ['new', 'screening', 'verified', 'rejected', 'proposed'];
const REQUEST_STATUSES = ['new', 'reviewing', 'proposed', 'filled', 'closed'];
const CONTACT_STATUSES = ['new', 'read', 'replied', 'archived'];
const INSIGHT_STATUSES = ['published', 'draft'];

function department_of_rank(string $rank): string
{
    if (in_array($rank, RANKS_DECK, true)) {
        return 'deck';
    }
    if (in_array($rank, RANKS_ENGINE, true)) {
        return 'engine';
    }
    return '';
}

// ---------------------------------------------------------------
// Formatter (bentuk respons = yang diharapkan frontend)
// ---------------------------------------------------------------

function format_job(array $r): array
{
    return [
        'id'                => $r['id'],
        'title'             => $r['title'],
        'category'          => $r['category'],
        'vessel_type'       => $r['vessel_type'],
        'vessel_name'       => $r['vessel_name'] ?? '',
        'principal'         => $r['principal'],
        'flag_state'        => $r['flag_state'] ?? '',
        'salary_min'        => $r['salary_min'] !== null ? (int) $r['salary_min'] : null,
        'salary_max'        => $r['salary_max'] !== null ? (int) $r['salary_max'] : null,
        'salary_currency'   => $r['salary_currency'] ?? 'USD',
        'contract_duration' => $r['contract_duration'] ?? '',
        'joining_date'      => $r['joining_date'] ?? null,
        'status'            => $r['status'],
        'posted_at'         => isset($r['posted_at']) && $r['posted_at']
            ? str_replace(' ', 'T', (string) $r['posted_at']) . 'Z' : null,
    ];
}

function format_insight(array $r): array
{
    return [
        'id'         => (string) $r['id'],
        'slug'       => $r['slug'],
        'title'      => $r['title'],
        'tag'        => $r['tag'] ?? '',
        'date'       => $r['date'] ?? null,
        'read'       => $r['read'] ?? '',
        'image'      => $r['image'] ?? '',
        'lede'       => $r['lede'] ?? '',
        'body'       => $r['body'] ?? '',
        'status'     => $r['status'],
        'created_at' => isset($r['created_at']) && $r['created_at']
            ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : null,
    ];
}

function format_seafarer(array $r): array
{
    $certs = [];
    if (!empty($r['certifications'])) {
        $d = json_decode((string) $r['certifications'], true);
        $certs = is_array($d) ? $d : [];
    }
    return [
        'id'               => (string) $r['id'],
        'reference'        => $r['reference'],
        'name'             => $r['name'],
        'email'            => $r['email'],
        'phone'            => $r['phone'],
        'applied_rank'     => $r['applied_rank'],
        'department'       => $r['department'] ?? '',
        'vessel_experience' => $r['vessel_experience'] ?? '',
        'certifications'   => $certs,
        'cv_file'          => $r['cv_file'] ?? null,
        'status'           => $r['status'],
        'notes'            => $r['notes'] ?? '',
        'created_at'       => isset($r['created_at']) && $r['created_at']
            ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : null,
    ];
}

function format_crew_request(array $r): array
{
    return [
        'id'                => (string) $r['id'],
        'reference'         => $r['reference'],
        'company_name'      => $r['company_name'],
        'email'             => $r['email'],
        'vessel_type'       => $r['vessel_type'],
        'joining_date'      => $r['joining_date'] ?? null,
        'required_ranks'    => $r['required_ranks'],
        'contract_duration' => $r['contract_duration'] ?? '',
        'flag_state'        => $r['flag_state'] ?? '',
        'emergency'         => !empty($r['emergency']),
        'port'              => $r['port'] ?? '',
        'status'            => $r['status'],
        'created_at'        => isset($r['created_at']) && $r['created_at']
            ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : null,
    ];
}

function format_contact(array $r): array
{
    return [
        'id'         => (string) $r['id'],
        'name'       => $r['name'],
        'email'      => $r['email'],
        'message'    => $r['message'],
        'status'     => $r['status'],
        'created_at' => isset($r['created_at']) && $r['created_at']
            ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : null,
    ];
}

function format_subscriber(array $r): array
{
    return [
        'id'            => (string) $r['id'],
        'email'         => $r['email'],
        'subscribed_at' => isset($r['subscribed_at']) && $r['subscribed_at']
            ? str_replace(' ', 'T', (string) $r['subscribed_at']) . 'Z' : null,
    ];
}

function slugify(string $text): string
{
    $t = strtolower(trim($text));
    $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
    $t = trim($t, '-');
    return $t !== '' ? $t : 'artikel-' . date('YmdHis');
}

/** Pecah isi SQL jadi statement (sadar string & komentar). */
function split_sql(string $sql): array
{
    $out = [];
    $cur = '';
    $inString = false;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($inString) {
            $cur .= $c;
            if ($c === "'") {
                if ($i + 1 < $len && $sql[$i + 1] === "'") {
                    $cur .= $sql[++$i];
                } else {
                    $inString = false;
                }
            }
            continue;
        }
        if ($c === '-' && substr($sql, $i, 2) === '--') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            $cur .= "\n";
            continue;
        }
        if ($c === '/' && substr($sql, $i, 2) === '/*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $len : $end + 1;
            continue;
        }
        if ($c === "'") {
            $inString = true;
            $cur .= $c;
            continue;
        }
        if ($c === ';') {
            if (trim($cur) !== '') {
                $out[] = trim($cur);
            }
            $cur = '';
            continue;
        }
        $cur .= $c;
    }
    if (trim($cur) !== '') {
        $out[] = trim($cur);
    }
    return $out;
}
