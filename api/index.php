<?php
/**
 * Ardson Maritime — API Tahap 1 (PHP + MySQL)
 *
 * Menggantikan server Node untuk kebutuhan situs publik: daftar lowongan,
 * artikel insight, pengaturan situs, dan penerimaan form (seafarer,
 * crew request, kontak, newsletter). Admin panel belum termasuk.
 *
 * Semua respons mengikuti bentuk yang sudah dipakai frontend:
 *   { ok: true, data: ... }  atau  { ok: false, message: "..." }
 */

declare(strict_types=1);

// ---------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'API belum dikonfigurasi.']);
    exit;
}
$CONFIG = require $configPath;

ini_set('display_errors', $CONFIG['debug'] ? '1' : '0');
error_reporting($CONFIG['debug'] ? E_ALL : 0);
date_default_timezone_set('Asia/Jakarta');

// ---------------------------------------------------------------
// CORS
// ---------------------------------------------------------------

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $CONFIG['allowed_origins'], true)) {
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

// ---------------------------------------------------------------
// Utilitas respons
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
    global $CONFIG;
    $d = $CONFIG['db'];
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
// Rate limit sederhana berbasis file (tanpa Redis di shared hosting)
// ---------------------------------------------------------------

function rate_limit_check(): void
{
    global $CONFIG;
    $ip  = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ip  = trim(explode(',', $ip)[0]);
    $key = sys_get_temp_dir() . '/ardson_rl_' . md5($ip);
    $now = time();
    $max = (int) $CONFIG['rate_limit']['max'];
    $win = (int) $CONFIG['rate_limit']['window'];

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
// Validasi & parsing input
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
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    return substr(trim(explode(',', $ip)[0]), 0, 64);
}

/** Nomor referensi berurutan: AM-2026-00001 */
function next_reference(PDO $pdo, string $counter, string $prefix): string
{
    $pdo->prepare('UPDATE counters SET value = value + 1 WHERE name = ?')->execute([$counter]);
    $stmt = $pdo->prepare('SELECT value FROM counters WHERE name = ?');
    $stmt->execute([$counter]);
    $n = (int) ($stmt->fetchColumn() ?: 1);
    return sprintf('%s-%s-%05d', $prefix, date('Y'), $n);
}

// ---------------------------------------------------------------
// Katalog (cermin dari server/src/data/catalog.js)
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
// Router
// ---------------------------------------------------------------

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Buang prefix direktori skrip (mis. /api, /api/index.php) agar router
// bekerja sama baik diakses sebagai /api/jobs maupun /api/v1/jobs.
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($path, $scriptDir)) {
    $path = substr($path, strlen($scriptDir));
}
$path = '/' . trim($path, '/');

// Frontend memanggil /api/v1/*; router di bawah memakai path tanpa versi.
// Terima /jobs, /v1/jobs, dan /api/v1/jobs tanpa mengubah daftar rute.
$path = preg_replace('#^/(?:api/)?v\d+(?=/|$)#', '', $path) ?: '';
if ($path === '' || $path === '/') {
    // Akar API: beri petunjuk singkat, jangan 404 kosong.
    if ($method === 'GET') {
        ok(['service' => 'Ardson Maritime API', 'version' => 'v1']);
    }
    fail('Endpoint tidak ditemukan.', 404);
}
$path = '/' . trim($path, '/');

// ---------------------------------------------------------------
// Delegasi: rute /admin/* ditangani admin.php (Tahap 2).
// Ditaruh di sini supaya tetap bekerja walau .htaccess tidak aktif.
// ---------------------------------------------------------------
if (preg_match('#^/(?:api/)?v?\d*/?admin(/|$)#', $path) || $path === '/admin' || $path === '/admin/') {
    require __DIR__ . '/admin.php';
    exit;
}

try {
    // ---------- Health ----------
    if ($path === '/health' && $method === 'GET') {
        db()->query('SELECT 1');
        ok(['status' => 'ok', 'time' => date('c')]);
    }

    // ---------- Jobs ----------
    if ($path === '/jobs' && $method === 'GET') {
        $category = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : '';
        $sql = 'SELECT * FROM jobs WHERE status = :status';
        $args = ['status' => 'open'];
        if (in_array($category, ['deck', 'engine'], true)) {
            $sql .= ' AND category = :cat';
            $args['cat'] = $category;
        }
        $sql .= ' ORDER BY posted_at DESC, id DESC';
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        $rows = array_map('format_job', $stmt->fetchAll());
        ok(['count' => count($rows), 'data' => $rows]);
    }

    if (preg_match('#^/jobs/([A-Za-z0-9\-_]+)$#', $path, $m) && $method === 'GET') {
        $stmt = db()->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();
        if (!$row) {
            fail('Lowongan tidak ditemukan.', 404);
        }
        ok(['data' => format_job($row)]);
    }

    // ---------- Insights ----------
    if ($path === '/insights' && $method === 'GET') {
        $stmt = db()->query("SELECT * FROM insights WHERE status = 'published' ORDER BY `date` DESC, id DESC");
        $rows = array_map('format_insight', $stmt->fetchAll());
        ok(['count' => count($rows), 'data' => $rows]);
    }

    if (preg_match('#^/insights/([A-Za-z0-9\-_]+)$#', $path, $m) && $method === 'GET') {
        $stmt = db()->prepare('SELECT * FROM insights WHERE slug = ? LIMIT 1');
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();
        if (!$row) {
            fail('Artikel tidak ditemukan.', 404);
        }
        ok(['data' => format_insight($row)]);
    }

    // ---------- Settings ----------
    if ($path === '/settings' && $method === 'GET') {
        $stmt = db()->query('SELECT section, payload FROM settings');
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['section']] = json_decode($r['payload'], true);
        }
        header('Cache-Control: public, max-age=60, stale-while-revalidate=300');
        ok(['data' => $out]);
    }

    // ---------- Seafarer registration ----------
    if ($path === '/seafarers/register' && $method === 'POST') {
        rate_limit_check();
        $in = body();

        $name    = field($in, 'name', 'Nama lengkap', true, 120);
        $email   = field($in, 'email', 'Email', true, 160);
        $phone   = field($in, 'phone', 'Telepon / WhatsApp', true, 32);
        $rank    = field($in, 'applied_rank', 'Rank yang dilamar', true, 120);
        $vessel  = field($in, 'vessel_experience', 'Pengalaman kapal', false, 80);

        need_email($email);
        if (!preg_match('/^[+()\d\s\-]+$/', $phone)) {
            fail('Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.', 422);
        }
        if (!in_array($rank, array_merge(RANKS_DECK, RANKS_ENGINE), true)) {
            fail('Rank tidak dikenali.', 422);
        }
        if ($vessel !== '' && !in_array($vessel, VESSEL_TYPES, true)) {
            fail('Tipe kapal tidak dikenali.', 422);
        }

        $certs = [];
        $rawCerts = $in['certifications'] ?? '[]';
        if (is_string($rawCerts)) {
            $decoded = json_decode($rawCerts, true);
            $certs = is_array($decoded) ? $decoded : [];
        } elseif (is_array($rawCerts)) {
            $certs = $rawCerts;
        }
        $certs = array_values(array_filter(array_map(
            static fn ($c) => is_string($c) ? mb_substr(trim($c), 0, 80) : '',
            $certs
        )));

        // --- Upload CV ---
        $cvStored = null;
        $cvOriginal = null;
        if (!empty($_FILES['cv_file']['name'])) {
            $f = $_FILES['cv_file'];
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                fail('Berkas CV gagal diunggah.', 400);
            }
            if (($f['size'] ?? 0) > (int) $CONFIG['max_upload_bytes']) {
                fail('Ukuran CV maksimal 5 MB.', 422);
            }
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $CONFIG['allowed_ext'], true)) {
                fail('CV harus berformat PDF, DOC, atau DOCX.', 422);
            }

            $dir = $CONFIG['upload_dir'];
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                error_log('[ardson-api] upload dir tidak bisa dibuat: ' . $dir);
                fail('Penyimpanan CV sedang tidak tersedia.', 500);
            }
            $safe = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $dest = rtrim($dir, '/') . '/' . $safe;
            if (!move_uploaded_file($f['tmp_name'], $dest)) {
                fail('CV gagal disimpan.', 500);
            }
            @chmod($dest, 0640);
            $cvStored   = $safe;
            $cvOriginal = mb_substr(basename($f['name']), 0, 255);
        }

        $pdo = db();
        $reference = next_reference($pdo, 'seafarer', 'AM');

        $stmt = $pdo->prepare(
            'INSERT INTO seafarers
             (reference, name, email, phone, applied_rank, department, vessel_experience,
              certifications, cv_file, cv_original, source_ip)
             VALUES (:ref, :name, :email, :phone, :rank, :dept, :vessel, :certs, :cv, :cvorig, :ip)'
        );
        $stmt->execute([
            'ref'    => $reference,
            'name'   => $name,
            'email'  => $email,
            'phone'  => $phone,
            'rank'   => $rank,
            'dept'   => department_of_rank($rank),
            'vessel' => $vessel !== '' ? $vessel : null,
            'certs'  => json_encode($certs, JSON_UNESCAPED_UNICODE),
            'cv'     => $cvStored,
            'cvorig' => $cvOriginal,
            'ip'     => client_ip(),
        ]);

        ok([
            'message' => 'Pendaftaran diterima. Tim crewing akan memverifikasi dokumen Anda dalam 2 hari kerja.',
            'data'    => ['reference' => $reference],
        ], 201);
    }

    // ---------- Crew request (principal) ----------
    if ($path === '/principals/crew-request' && $method === 'POST') {
        rate_limit_check();
        $in = body();

        $company = field($in, 'company_name', 'Nama perusahaan', true, 160);
        $email   = field($in, 'email', 'Email kontak', true, 160);
        $vessel  = field($in, 'vessel_type', 'Tipe kapal', true, 80);
        $joindate = field($in, 'joining_date', 'Tanggal bergabung', true, 32);
        $ranks   = field($in, 'required_ranks', 'Daftar rank', true, 2000);

        need_email($email);
        if (!in_array($vessel, VESSEL_TYPES, true)) {
            fail('Tipe kapal tidak dikenali.', 422);
        }
        $ts = strtotime($joindate);
        if ($ts === false) {
            fail('Tanggal bergabung tidak valid.', 422);
        }

        $pdo = db();
        $reference = next_reference($pdo, 'crew_request', 'AMR');

        $stmt = $pdo->prepare(
            'INSERT INTO crew_requests
             (reference, company_name, email, vessel_type, joining_date, required_ranks,
              contract_duration, flag_state, source_ip)
             VALUES (:ref, :company, :email, :vessel, :jd, :ranks, :dur, :flag, :ip)'
        );
        $stmt->execute([
            'ref'     => $reference,
            'company' => $company,
            'email'   => $email,
            'vessel'  => $vessel,
            'jd'      => date('Y-m-d', $ts),
            'ranks'   => $ranks,
            'dur'     => mb_substr(trim((string) ($in['contract_duration'] ?? '')), 0, 60) ?: null,
            'flag'    => mb_substr(trim((string) ($in['flag_state'] ?? '')), 0, 80) ?: null,
            'ip'      => client_ip(),
        ]);

        ok([
            'message' => 'Permintaan kru diterima. Proposal kandidat akan dikirim dalam 24 jam.',
            'data'    => ['reference' => $reference],
        ], 201);
    }

    // ---------- Emergency replacement ----------
    if ($path === '/principals/emergency' && $method === 'POST') {
        rate_limit_check();
        $in = body();

        $company = field($in, 'company_name', 'Nama perusahaan', true, 160);
        $email   = field($in, 'email', 'Email kontak', true, 160);
        $vessel  = field($in, 'vessel_type', 'Tipe kapal', true, 80);
        $ranks   = field($in, 'required_ranks', 'Daftar rank', true, 2000);
        need_email($email);

        $pdo = db();
        $reference = next_reference($pdo, 'crew_request', 'AMR');

        $stmt = $pdo->prepare(
            'INSERT INTO crew_requests
             (reference, company_name, email, vessel_type, joining_date, required_ranks,
              emergency, port, reason, source_ip)
             VALUES (:ref, :company, :email, :vessel, :jd, :ranks, 1, :port, :reason, :ip)'
        );
        $stmt->execute([
            'ref'     => $reference,
            'company' => $company,
            'email'   => $email,
            'vessel'  => $vessel,
            'jd'      => date('Y-m-d'),
            'ranks'   => $ranks,
            'port'    => mb_substr(trim((string) ($in['port'] ?? '')), 0, 120) ?: null,
            'reason'  => mb_substr(trim((string) ($in['reason'] ?? '')), 0, 120) ?: null,
            'ip'      => client_ip(),
        ]);

        ok([
            'message' => 'Permintaan darurat diterima. Petugas jaga akan menghubungi Anda.',
            'data'    => ['reference' => $reference],
        ], 201);
    }

    // ---------- Contact ----------
    if ($path === '/contact' && $method === 'POST') {
        rate_limit_check();
        $in = body();

        $name    = field($in, 'name', 'Nama', true, 120);
        $email   = field($in, 'email', 'Email', true, 160);
        $message = field($in, 'message', 'Pesan', true, 4000);
        need_email($email);
        if (mb_strlen($message) < 10) {
            fail('Pesan minimal 10 karakter.', 422);
        }

        $stmt = db()->prepare(
            'INSERT INTO contacts (name, email, message, source_ip) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $message, client_ip()]);

        ok(['message' => 'Pesan terkirim. Kami akan membalas dalam 1-2 hari kerja.'], 201);
    }

    // ---------- Newsletter ----------
    if ($path === '/newsletter' && $method === 'POST') {
        rate_limit_check();
        $in = body();
        $email = field($in, 'email', 'Email', true, 160);
        need_email($email);

        $stmt = db()->prepare(
            'INSERT INTO subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE email = email'
        );
        $stmt->execute([$email]);

        ok(['message' => 'Terima kasih, Anda sudah berlangganan.'], 201);
    }

    fail('Endpoint tidak ditemukan.', 404);

} catch (PDOException $e) {
    error_log('[ardson-api] PDO: ' . $e->getMessage());
    fail('Terjadi kesalahan pada server.', 500);
} catch (Throwable $e) {
    error_log('[ardson-api] ' . $e->getMessage());
    fail('Terjadi kesalahan pada server.', 500);
}

// ---------------------------------------------------------------
// Formatter — bentuk respons harus sama dengan server Node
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
        'posted_at'         => isset($r['posted_at']) ? str_replace(' ', 'T', (string) $r['posted_at']) . 'Z' : null,
    ];
}

function format_insight(array $r): array
{
    return [
        'id'         => $r['id'],
        'slug'       => $r['slug'],
        'title'      => $r['title'],
        'tag'        => $r['tag'] ?? '',
        'date'       => $r['date'] ?? null,
        'read'       => $r['read'] ?? '',   // kolom di-backtick di SQL
        'image'      => $r['image'] ?? '',
        'lede'       => $r['lede'] ?? '',
        'body'       => $r['body'] ?? '',
        'status'     => $r['status'],
        'created_at' => isset($r['created_at']) ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : null,
    ];
}
