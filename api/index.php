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

require_once __DIR__ . '/lib.php';

// ---------------------------------------------------------------
// Delegasi rute admin ke admin.php (Tahap 2).
// Diletakkan TEPAT SETELAH declare(strict_types=1) karena declare wajib
// jadi statement pertama. require_once mencegah tabrakan fungsi
// body/db/ok/fail yang ada di kedua berkas.
// ---------------------------------------------------------------
(function (): void {
    $uri  = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($uri, PHP_URL_PATH) ?: '/';
    if (preg_match('#(^|/)admin(/|$)#', $path)) {
        require_once __DIR__ . '/admin.php';
        exit;
    }
})();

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




// ---------------------------------------------------------------
// Database
// ---------------------------------------------------------------


// ---------------------------------------------------------------
// Rate limit sederhana berbasis file (tanpa Redis di shared hosting)
// ---------------------------------------------------------------


// ---------------------------------------------------------------
// Validasi & parsing input
// ---------------------------------------------------------------






/** Nomor referensi berurutan: AM-2026-00001 */

// ---------------------------------------------------------------
// Katalog (cermin dari server/src/data/catalog.js)
// ---------------------------------------------------------------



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
        // Cache pendek: perubahan dari panel admin harus langsung terlihat.
        // 60 detik terlalu lama saat operator menyunting konten.
        header('Cache-Control: public, max-age=5, must-revalidate');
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


