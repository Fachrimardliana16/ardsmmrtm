<?php
/**
 * Ardson Maritime — endpoint admin panel (Tahap 2)
 *
 * Semua rute di bawah butuh header: Authorization: Bearer <token>
 * kecuali /login yang menerbitkan token.
 *
 * Bentuk respons mengikuti yang sudah diharapkan js/admin.js:
 *   { ok: true, data: <payload>, message?: string }
 */

declare(strict_types=1);

require_once __DIR__ . '/lib.php';

am_boot();

// ---------------------------------------------------------------
// Router
// ---------------------------------------------------------------

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptDir !== '' && $scriptDir !== '/') {
    // buang prefix direktori skrip (/api atau /api/admin.php)
    if (str_starts_with($path, $scriptDir)) {
        $path = substr($path, strlen($scriptDir));
    }
    $base = rtrim(dirname($scriptDir), '/');
    if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
}
$path = '/' . trim($path, '/');
$path = preg_replace('#^/(?:api/)?v\d+(?=/|$)#', '', $path) ?: '';
$path = '/' . trim($path, '/');
// buang segmen nama berkas bila ada (mis. /admin.php/login)
$path = preg_replace('#^/admin\.php#', '', $path) ?: '';
// Bila dipanggil lewat index.php (tanpa rewrite), masih ada sisa /admin.
$path = preg_replace('#^/admin(?=/|$)#', '', $path) ?: '';
$path = '/' . trim($path, '/');

try {
    // ===========================================================
    // Autentikasi
    // ===========================================================

    if ($path === '/login' && $method === 'POST') {
        $in = body();
        $user = trim((string) ($in['user'] ?? ''));
        $pass = (string) ($in['password'] ?? '');

        if ($user === '' || $pass === '') {
            fail('Email/username dan password wajib diisi.', 422);
        }

        $stmt = db()->prepare('SELECT * FROM admin_users WHERE email = ? OR name = ? LIMIT 1');
        $stmt->execute([$user, $user]);
        $row = $stmt->fetch();

        // Pesan sengaja disamakan supaya tidak membocorkan akun mana yang ada.
        if (!$row || !password_verify($pass, $row['password_hash'])) {
            log_event('warn', $user, 'Login gagal', null, 'Kredensial salah');
            fail('Email atau password salah.', 401);
        }
        if (($row['status'] ?? 'active') !== 'active') {
            fail('Akun ini tidak aktif.', 403);
        }

        $token = issue_token((int) $row['id']);
        db()->prepare('UPDATE admin_users SET last_login_at = NOW() WHERE id = ?')
            ->execute([$row['id']]);
        log_event('info', $row['email'], 'Login berhasil');

        ok([
            'message' => 'Berhasil masuk.',
            'data' => ['token' => $token, 'user' => $row['email'], 'name' => $row['name'], 'role' => $row['role']],
        ]);
    }

    if ($path === '/logout' && $method === 'POST') {
        $token = bearer_token();
        if ($token !== '') {
            db()->prepare('DELETE FROM admin_sessions WHERE token_hash = ?')
                ->execute([hash('sha256', $token)]);
        }
        ok(['message' => 'Berhasil keluar.']);
    }

    // Semua rute berikutnya wajib login.
    $admin = require_admin();

    // ===========================================================
    // Ringkasan dashboard
    // ===========================================================

    if ($path === '/stats' && $method === 'GET') {
        $pdo = db();
        $one = static fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();

        $stats = [
            'openJobs'       => $one("SELECT COUNT(*) FROM jobs WHERE status = 'open'"),
            'totalJobs'      => $one('SELECT COUNT(*) FROM jobs'),
            'seafarers'      => $one('SELECT COUNT(*) FROM seafarers'),
            'crewRequests'   => $one('SELECT COUNT(*) FROM crew_requests'),
            'openRequests'   => $one("SELECT COUNT(*) FROM crew_requests WHERE status IN ('new','reviewing')"),
            'unreadContacts' => $one("SELECT COUNT(*) FROM contacts WHERE status = 'new'"),
            'subscribers'    => $one('SELECT COUNT(*) FROM subscribers'),
            'insights'       => $one("SELECT COUNT(*) FROM insights WHERE status = 'published'"),
            'users'          => $one('SELECT COUNT(*) FROM admin_users'),
            'errors'         => $one("SELECT COUNT(*) FROM admin_logs WHERE level IN ('error','warn')"),
        ];

        $recent = [
            'seafarers' => array_map('format_seafarer',
                $pdo->query('SELECT * FROM seafarers ORDER BY created_at DESC LIMIT 5')->fetchAll()),
            'requests' => array_map('format_crew_request',
                $pdo->query('SELECT * FROM crew_requests ORDER BY created_at DESC LIMIT 5')->fetchAll()),
            'jobs' => array_map('format_job',
                $pdo->query('SELECT * FROM jobs ORDER BY posted_at DESC, id DESC LIMIT 5')->fetchAll()),
        ];

        ok(['data' => ['stats' => $stats, 'recent' => $recent]]);
    }

    // ===========================================================
    // Lowongan
    // ===========================================================

    if ($path === '/jobs' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM jobs ORDER BY posted_at DESC, id DESC')->fetchAll();
        ok(['data' => array_map('format_job', $rows)]);
    }

    if ($path === '/jobs' && $method === 'POST') {
        $in = body();
        $title = field($in, 'title', 'Posisi', true, 120);
        need_enum($title, array_merge(RANKS_DECK, RANKS_ENGINE), 'Posisi');
        $category = need_enum(field($in, 'category', 'Departemen'), JOB_CATEGORIES, 'Departemen');
        $vessel = need_enum(field($in, 'vessel_type', 'Tipe kapal'), VESSEL_TYPES, 'Tipe kapal');
        $principal = field($in, 'principal', 'Principal', true, 140);
        $status = isset($in['status']) && $in['status'] !== ''
            ? need_enum((string) $in['status'], JOB_STATUSES, 'Status') : 'open';

        $pdo = db();
        $seq = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
        $id = 'AM-JOB-' . (1000 + $seq + 1 + random_int(0, 9));
        while (true) {
            $chk = $pdo->prepare('SELECT 1 FROM jobs WHERE id = ?');
            $chk->execute([$id]);
            if (!$chk->fetchColumn()) {
                break;
            }
            $id = 'AM-JOB-' . (2000 + random_int(0, 9999));
        }

        $pdo->prepare(
            'INSERT INTO jobs (id, title, category, vessel_type, vessel_name, principal,
                flag_state, salary_min, salary_max, salary_currency, contract_duration,
                joining_date, status, posted_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
        )->execute([
            $id, $title, $category, $vessel,
            ($in['vessel_name'] ?? '') !== '' ? mb_substr((string) $in['vessel_name'], 0, 120) : null,
            $principal,
            ($in['flag_state'] ?? '') !== '' ? mb_substr((string) $in['flag_state'], 0, 80) : null,
            isset($in['salary_min']) && $in['salary_min'] !== '' ? (int) $in['salary_min'] : null,
            isset($in['salary_max']) && $in['salary_max'] !== '' ? (int) $in['salary_max'] : null,
            ($in['salary_currency'] ?? 'USD') ?: 'USD',
            ($in['contract_duration'] ?? '') !== '' ? mb_substr((string) $in['contract_duration'], 0, 60) : null,
            ($in['joining_date'] ?? '') !== '' ? (string) $in['joining_date'] : null,
            $status,
        ]);

        log_event('info', $admin['email'], 'Tambah lowongan', $id, $title);
        $stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = ?');
        $stmt->execute([$id]);

        ok(['message' => 'Lowongan disimpan.', 'data' => format_job($stmt->fetch())], 201);
    }

    if (preg_match('#^/jobs/([A-Za-z0-9\-_]+)$#', $path, $m)) {
        $id = $m[1];
        $pdo = db();

        if ($method === 'PATCH') {
            $in = body();
            $sets = [];
            $args = [];
            $map = [
                'title' => 'title', 'category' => 'category', 'vessel_type' => 'vessel_type',
                'vessel_name' => 'vessel_name', 'principal' => 'principal', 'flag_state' => 'flag_state',
                'salary_currency' => 'salary_currency', 'contract_duration' => 'contract_duration',
                'joining_date' => 'joining_date', 'status' => 'status',
            ];
            foreach ($map as $key => $col) {
                if (array_key_exists($key, $in)) {
                    $sets[] = "`{$col}` = ?";
                    $args[] = $in[$key] === '' ? null : (string) $in[$key];
                }
            }
            foreach (['salary_min', 'salary_max'] as $numKey) {
                if (array_key_exists($numKey, $in)) {
                    $sets[] = "`{$numKey}` = ?";
                    $args[] = ($in[$numKey] === '' || $in[$numKey] === null) ? null : (int) $in[$numKey];
                }
            }
            if (!$sets) {
                fail('Tidak ada perubahan yang dikirim.', 422);
            }
            if (in_array('status', array_keys(array_filter($map, static fn ($c) => $c === 'status')), true)
                && isset($in['status']) && $in['status'] !== '') {
                need_enum((string) $in['status'], JOB_STATUSES, 'Status');
            }
            $args[] = $id;
            $pdo->prepare('UPDATE jobs SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);

            log_event('info', $admin['email'], 'Ubah lowongan', $id);
            $stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                fail('Lowongan tidak ditemukan.', 404);
            }
            ok(['message' => 'Lowongan diperbarui.', 'data' => format_job($row)]);
        }

        if ($method === 'DELETE') {
            $pdo->prepare('DELETE FROM jobs WHERE id = ?')->execute([$id]);
            log_event('info', $admin['email'], 'Hapus lowongan', $id);
            ok(['message' => 'Lowongan dihapus.']);
        }
    }

    // ===========================================================
    // Insight (artikel)
    // ===========================================================

    if ($path === '/insights' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM insights ORDER BY `date` DESC, id DESC')->fetchAll();
        ok(['data' => array_map('format_insight', $rows)]);
    }

    if ($path === '/insights' && $method === 'POST') {
        $in = body();
        $title = field($in, 'title', 'Judul', true, 200);
        $slug = slugify(($in['slug'] ?? '') !== '' ? (string) $in['slug'] : $title);
        $status = isset($in['status']) && $in['status'] !== ''
            ? need_enum((string) $in['status'], INSIGHT_STATUSES, 'Status') : 'draft';

        $pdo = db();
        $id = 'ins-' . date('YmdHis') . '-' . random_int(100, 999);
        $pdo->prepare(
            'INSERT INTO insights (id, slug, title, tag, `date`, `read`, image, lede, body, status)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $slug, $title,
            ($in['tag'] ?? '') !== '' ? mb_substr((string) $in['tag'], 0, 60) : null,
            ($in['date'] ?? '') !== '' ? (string) $in['date'] : date('Y-m-d'),
            ($in['read'] ?? '') !== '' ? mb_substr((string) $in['read'], 0, 40) : null,
            ($in['image'] ?? '') !== '' ? mb_substr((string) $in['image'], 0, 500) : null,
            (string) ($in['lede'] ?? ''),
            (string) ($in['body'] ?? ''),
            $status,
        ]);

        log_event('info', $admin['email'], 'Tambah artikel', $id, $title);
        $stmt = $pdo->prepare('SELECT * FROM insights WHERE id = ?');
        $stmt->execute([$id]);
        ok(['message' => 'Artikel disimpan.', 'data' => format_insight($stmt->fetch())], 201);
    }

    if (preg_match('#^/insights/([A-Za-z0-9\-_]+)$#', $path, $m)) {
        $id = $m[1];
        $pdo = db();

        if ($method === 'PATCH') {
            $in = body();
            $sets = [];
            $args = [];
            foreach (['title', 'slug', 'tag', 'lede', 'body', 'image'] as $k) {
                if (array_key_exists($k, $in)) {
                    $sets[] = "`{$k}` = ?";
                    $args[] = (string) $in[$k];
                }
            }
            foreach (['date', 'read', 'status'] as $k) {
                if (array_key_exists($k, $in)) {
                    $sets[] = "`{$k}` = ?";
                    $args[] = $in[$k] === '' ? null : (string) $in[$k];
                }
            }
            if (!$sets) {
                fail('Tidak ada perubahan yang dikirim.', 422);
            }
            $args[] = $id;
            $pdo->prepare('UPDATE insights SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            log_event('info', $admin['email'], 'Ubah artikel', $id);

            $stmt = $pdo->prepare('SELECT * FROM insights WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                fail('Artikel tidak ditemukan.', 404);
            }
            ok(['message' => 'Artikel diperbarui.', 'data' => format_insight($row)]);
        }

        if ($method === 'DELETE') {
            $pdo->prepare('DELETE FROM insights WHERE id = ?')->execute([$id]);
            log_event('info', $admin['email'], 'Hapus artikel', $id);
            ok(['message' => 'Artikel dihapus.']);
        }
    }

    // ===========================================================
    // Seafarer
    // ===========================================================

    if ($path === '/seafarers' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM seafarers ORDER BY created_at DESC')->fetchAll();
        ok(['data' => array_map('format_seafarer', $rows)]);
    }

    if (preg_match('#^/seafarers/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $pdo = db();

        if ($method === 'GET') {
            $stmt = $pdo->prepare('SELECT * FROM seafarers WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                fail('Pelaut tidak ditemukan.', 404);
            }
            ok(['data' => format_seafarer($row)]);
        }

        if ($method === 'PATCH') {
            $in = body();
            $sets = [];
            $args = [];
            if (isset($in['status'])) {
                need_enum((string) $in['status'], SEAFARER_STATUSES, 'Status');
                $sets[] = '`status` = ?';
                $args[] = (string) $in['status'];
            }
            if (array_key_exists('notes', $in)) {
                $sets[] = '`notes` = ?';
                $args[] = (string) $in['notes'];
            }
            if (!$sets) {
                fail('Tidak ada perubahan yang dikirim.', 422);
            }
            $args[] = $id;
            $pdo->prepare('UPDATE seafarers SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            log_event('info', $admin['email'], 'Ubah pelaut', (string) $id);

            $stmt = $pdo->prepare('SELECT * FROM seafarers WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                fail('Pelaut tidak ditemukan.', 404);
            }
            ok(['message' => 'Data pelaut diperbarui.', 'data' => format_seafarer($row)]);
        }
    }

    // Unduh CV — hanya untuk admin yang login
    if (preg_match('#^/seafarers/(\d+)/cv$#', $path, $m) && $method === 'GET') {
        $id = (int) $m[1];
        $stmt = db()->prepare('SELECT cv_file, cv_original, name FROM seafarers WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || empty($row['cv_file'])) {
            fail('CV tidak tersedia.', 404);
        }
        $file = am_config()['upload_dir'] . '/' . basename((string) $row['cv_file']);
        if (!is_file($file)) {
            fail('Berkas CV tidak ditemukan di penyimpanan.', 404);
        }
        log_event('info', $admin['email'], 'Unduh CV', (string) $id);
        $download = $row['cv_original'] ?: ($row['name'] . '-cv.pdf');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $download) . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    // ===========================================================
    // Permintaan kru
    // ===========================================================

    if ($path === '/crew-requests' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM crew_requests ORDER BY created_at DESC')->fetchAll();
        ok(['data' => array_map('format_crew_request', $rows)]);
    }

    if (preg_match('#^/crew-requests/(\d+)$#', $path, $m) && $method === 'PATCH') {
        $in = body();
        $status = need_enum(field($in, 'status', 'Status'), REQUEST_STATUSES, 'Status');
        db()->prepare('UPDATE crew_requests SET `status` = ? WHERE id = ?')->execute([$status, (int) $m[1]]);
        log_event('info', $admin['email'], 'Ubah permintaan kru', $m[1], $status);
        $stmt = db()->prepare('SELECT * FROM crew_requests WHERE id = ?');
        $stmt->execute([(int) $m[1]]);
        $row = $stmt->fetch();
        if (!$row) {
            fail('Permintaan tidak ditemukan.', 404);
        }
        ok(['message' => 'Status diperbarui.', 'data' => format_crew_request($row)]);
    }

    // ===========================================================
    // Pesan kontak
    // ===========================================================

    if ($path === '/contacts' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM contacts ORDER BY created_at DESC')->fetchAll();
        ok(['data' => array_map('format_contact', $rows)]);
    }

    if (preg_match('#^/contacts/(\d+)$#', $path, $m) && $method === 'PATCH') {
        $in = body();
        $status = need_enum(field($in, 'status', 'Status'), CONTACT_STATUSES, 'Status');
        db()->prepare('UPDATE contacts SET `status` = ? WHERE id = ?')->execute([$status, (int) $m[1]]);
        log_event('info', $admin['email'], 'Ubah pesan', $m[1], $status);
        $stmt = db()->prepare('SELECT * FROM contacts WHERE id = ?');
        $stmt->execute([(int) $m[1]]);
        $row = $stmt->fetch();
        if (!$row) {
            fail('Pesan tidak ditemukan.', 404);
        }
        ok(['message' => 'Pesan diperbarui.', 'data' => format_contact($row)]);
    }

    // ===========================================================
    // Pelanggan newsletter
    // ===========================================================

    if ($path === '/subscribers' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM subscribers ORDER BY subscribed_at DESC')->fetchAll();
        ok(['data' => array_map('format_subscriber', $rows)]);
    }

    // ===========================================================
    // Pengaturan situs
    // ===========================================================

    if ($path === '/settings' && $method === 'GET') {
        $stmt = db()->query('SELECT section, payload FROM settings');
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['section']] = json_decode((string) $r['payload'], true);
        }
        ok(['data' => $out]);
    }

    if (preg_match('#^/settings/([a-z_]+)/reset$#', $path, $m) && $method === 'POST') {
        $section = $m[1];
        // Nilai awal diambil dari seed.sql bila ada.
        $seed = read_seed_section($section);
        if ($seed === null) {
            fail('Bagian pengaturan tidak ditemukan.', 404);
        }
        db()->prepare(
            'INSERT INTO settings (section, payload) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload)'
        )->execute([$section, json_encode($seed, JSON_UNESCAPED_UNICODE)]);
        log_event('warn', $admin['email'], 'Reset pengaturan', $section);
        ok(['message' => 'Pengaturan dikembalikan ke bawaan.', 'data' => all_settings()]);
    }

    if (preg_match('#^/settings/blocks/([A-Za-z]+)/reset$#', $path, $m) && $method === 'POST') {
        $key = $m[1];
        $current = all_settings();
        $seed = read_seed_section('blocks');
        if (!isset($seed[$key])) {
            fail('Blok tidak ditemukan.', 404);
        }
        $current['blocks'][$key] = $seed[$key];
        save_section('blocks', $current['blocks']);
        log_event('warn', $admin['email'], 'Reset blok', $key);
        ok(['message' => 'Blok dikembalikan ke bawaan.', 'data' => all_settings()]);
    }

    if ($path === '/settings/pages' && $method === 'PATCH') {
        $in = body();
        $pages = all_settings()['pages'] ?? [];
        foreach ($in as $slug => $value) {
            if ($value === null) {
                unset($pages[$slug]);
            } else {
                $pages[$slug] = $value;
            }
        }
        save_section('pages', $pages);
        ok(['message' => 'Halaman disesuaikan.', 'data' => all_settings()]);
    }

    if (preg_match('#^/settings/([a-z_]+)$#', $path, $m) && $method === 'PATCH') {
        $section = $m[1];
        if (!in_array($section, ['site', 'hero', 'pages', 'blocks', 'help', 'profile_button', 'help_button'], true)) {
            fail('Bagian pengaturan tidak dikenali.', 422);
        }
        $in = body();
        if ($in === []) {
            fail('Tidak ada perubahan yang dikirim.', 422);
        }
        $current = all_settings();
        $existing = $current[$section] ?? null;

        // array_replace_recursive tidak bisa mengosongkan array: nilai []
        // diabaikan, sehingga menutup semua slide atau semua item blok
        // tidak pernah tersimpan. Array di level teratas diganti utuh,
        // objek tetap di-merge agar field lain tidak hilang.
        if (!is_array($existing) || array_is_list($existing)) {
            $merged = $in;
        } else {
            $merged = $existing;
            foreach ($in as $key => $value) {
                $isList = is_array($value) && array_is_list($value);
                if ($isList || !is_array($value) || !isset($merged[$key]) || !is_array($merged[$key])) {
                    $merged[$key] = $value;
                } else {
                    $merged[$key] = array_replace_recursive($merged[$key], $value);
                }
            }
        }

        $current[$section] = $merged;
        save_section($section, $merged);
        $current[$section] = $merged;
        log_event('info', $admin['email'], 'Ubah pengaturan', $section);
        ok(['message' => 'Pengaturan disimpan.', 'data' => all_settings()]);
    }

    // ===========================================================
    // Hero slides
    // ===========================================================

    if ($path === '/hero-slides' && $method === 'GET') {
        $hero = all_settings()['hero'] ?? [];
        ok(['data' => $hero['slides'] ?? []]);
    }

    if ($path === '/hero-slides/reorder' && $method === 'POST') {
        $order = body()['order'] ?? [];
        if (!is_array($order)) {
            fail('Format urutan tidak valid.', 422);
        }
        $hero = all_settings()['hero'] ?? [];
        $byId = [];
        foreach ($hero['slides'] ?? [] as $s) {
            $byId[$s['id']] = $s;
        }
        $reordered = [];
        foreach ($order as $sid) {
            if (isset($byId[$sid])) {
                $reordered[] = $byId[$sid];
                unset($byId[$sid]);
            }
        }
        foreach ($byId as $s) {
            $reordered[] = $s;
        }
        $hero['slides'] = $reordered;
        save_section('hero', $hero);
        ok(['message' => 'Urutan slide disimpan.', 'data' => $reordered]);
    }

    if ($path === '/hero-slides' && $method === 'POST') {
        $in = body();
        $hero = all_settings()['hero'] ?? [];
        $slides = $hero['slides'] ?? [];
        $id = 'slide-' . str_pad((string) (count($slides) + 1), 3, '0', STR_PAD_LEFT);
        $slides[] = slide_from_input($in, $id);
        $hero['slides'] = $slides;
        save_section('hero', $hero);
        log_event('info', $admin['email'], 'Tambah slide hero', $id);
        ok(['message' => 'Slide ditambahkan.', 'data' => slide_from_input($in, $id)], 201);
    }

    if (preg_match('#^/hero-slides/([A-Za-z0-9\-_]+)$#', $path, $m)) {
        $id = $m[1];
        $hero = all_settings()['hero'] ?? [];
        $slides = $hero['slides'] ?? [];
        $idx = null;
        foreach ($slides as $i => $s) {
            if (($s['id'] ?? '') === $id) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) {
            fail('Slide tidak ditemukan.', 404);
        }

        if ($method === 'PATCH') {
            $merged = array_replace($slides[$idx], slide_from_input(body(), $id));
            $slides[$idx] = $merged;
            $hero['slides'] = $slides;
            save_section('hero', $hero);
            log_event('info', $admin['email'], 'Ubah slide hero', $id);
            ok(['message' => 'Slide diperbarui.', 'data' => $merged]);
        }

        if ($method === 'DELETE') {
            array_splice($slides, $idx, 1);
            $hero['slides'] = $slides;
            save_section('hero', $hero);
            log_event('info', $admin['email'], 'Hapus slide hero', $id);
            ok(['message' => 'Slide dihapus.']);
        }
    }

    // ===========================================================
    // Pengguna admin
    // ===========================================================

    if ($path === '/users' && $method === 'GET') {
        $rows = db()->query(
            'SELECT id, name, email, role, status, last_login_at, created_at FROM admin_users ORDER BY id'
        )->fetchAll();
        ok(['data' => array_map(static fn ($r) => [
            'id'         => (string) $r['id'],
            'name'       => $r['name'],
            'email'      => $r['email'],
            'role'       => $r['role'],
            'status'     => $r['status'],
            'last_login' => $r['last_login_at'],
        ], $rows)]);
    }

    if ($path === '/users' && $method === 'POST') {
        $in = body();
        $name = field($in, 'name', 'Nama', true, 120);
        $email = field($in, 'email', 'Email', true, 160);
        need_email($email);
        $pass = field($in, 'password', 'Password', true, 200);
        if (strlen($pass) < 8) {
            fail('Password minimal 8 karakter.', 422);
        }
        $role = ($in['role'] ?? '') !== '' ? (string) $in['role'] : 'admin';

        $chk = db()->prepare('SELECT 1 FROM admin_users WHERE email = ?');
        $chk->execute([$email]);
        if ($chk->fetchColumn()) {
            fail('Email sudah terdaftar.', 409);
        }

        db()->prepare('INSERT INTO admin_users (name, email, password_hash, role) VALUES (?,?,?,?)')
            ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
        log_event('info', $admin['email'], 'Tambah pengguna', $email);
        ok(['message' => 'Pengguna ditambahkan.'], 201);
    }

    if (preg_match('#^/users/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'PATCH') {
            $in = body();
            $sets = [];
            $args = [];
            foreach (['name', 'email', 'role', 'status'] as $k) {
                if (isset($in[$k]) && $in[$k] !== '') {
                    $sets[] = "`{$k}` = ?";
                    $args[] = (string) $in[$k];
                }
            }
            if (isset($in['password']) && $in['password'] !== '') {
                if (strlen((string) $in['password']) < 8) {
                    fail('Password minimal 8 karakter.', 422);
                }
                $sets[] = '`password_hash` = ?';
                $args[] = password_hash((string) $in['password'], PASSWORD_DEFAULT);
            }
            if (!$sets) {
                fail('Tidak ada perubahan yang dikirim.', 422);
            }
            $args[] = $id;
            db()->prepare('UPDATE admin_users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            ok(['message' => 'Pengguna diperbarui.']);
        }
        if ($method === 'DELETE') {
            if ($id === (int) $admin['user_id']) {
                fail('Tidak bisa menghapus akun yang sedang dipakai.', 422);
            }
            db()->prepare('DELETE FROM admin_users WHERE id = ?')->execute([$id]);
            db()->prepare('DELETE FROM admin_sessions WHERE user_id = ?')->execute([$id]);
            log_event('warn', $admin['email'], 'Hapus pengguna', (string) $id);
            ok(['message' => 'Pengguna dihapus.']);
        }
    }

    // ===========================================================
    // Peran
    // ===========================================================

    if ($path === '/roles' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM admin_roles ORDER BY id')->fetchAll();
        ok(['data' => array_map(static fn ($r) => [
            'id'          => (string) $r['id'],
            'key'         => $r['key'],
            'label'       => $r['label'],
            'permissions' => json_decode((string) ($r['permissions'] ?? '[]'), true) ?: [],
        ], $rows)]);
    }

    // ===========================================================
    // Backup
    // ===========================================================

    if ($path === '/backups' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM admin_backups ORDER BY created_at DESC')->fetchAll();
        ok(['data' => array_map(static fn ($r) => [
            'id'         => $r['id'],
            'label'      => $r['label'],
            'size'       => (int) ($r['size_bytes'] ?? 0),
            'created_at' => $r['created_at'],
        ], $rows)]);
    }

    if ($path === '/backups' && $method === 'POST') {
        $pdo = db();
        $dump = [
            'created_at' => date('c'),
            'jobs'       => $pdo->query('SELECT * FROM jobs')->fetchAll(),
            'insights'   => $pdo->query('SELECT * FROM insights')->fetchAll(),
            'settings'   => $pdo->query('SELECT * FROM settings')->fetchAll(),
        ];
        $json = json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $dir = sys_get_temp_dir() . '/ardson_backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $id = 'bk-' . date('Ymd-His');
        @file_put_contents($dir . '/' . $id . '.json', $json);
        $pdo->prepare('INSERT INTO admin_backups (id, label, size_bytes) VALUES (?,?,?)')
            ->execute([$id, 'Manual backup', strlen($json)]);
        log_event('info', $admin['email'], 'Buat backup', $id);
        ok(['message' => 'Backup dibuat.', 'data' => ['id' => $id, 'size' => strlen($json)]], 201);
    }

    if (preg_match('#^/backups/([A-Za-z0-9\-_]+)$#', $path, $m) && $method === 'DELETE') {
        db()->prepare('DELETE FROM admin_backups WHERE id = ?')->execute([$m[1]]);
        @unlink(sys_get_temp_dir() . '/ardson_backups/' . $m[1] . '.json');
        ok(['message' => 'Backup dihapus.']);
    }

    if (preg_match('#^/backups/([A-Za-z0-9\-_]+)/restore$#', $path, $m) && $method === 'POST') {
        $file = sys_get_temp_dir() . '/ardson_backups/' . $m[1] . '.json';
        if (!is_file($file)) {
            fail('Berkas backup tidak ditemukan.', 404);
        }
        $dump = json_decode((string) file_get_contents($file), true);
        if (!is_array($dump)) {
            fail('Berkas backup tidak valid.', 422);
        }
        log_event('warn', $admin['email'], 'Restore backup', $m[1],
            'Pemulihan otomatis belum dijalankan; backup tersedia di ' . $file);
        fail('Restore otomatis belum diaktifkan. Unduh berkas backup dan import manual.', 501);
    }

    // ===========================================================
    // Log
    // ===========================================================

    if ($path === '/logs' && $method === 'GET') {
        $level = $_GET['level'] ?? '';
        $sql = 'SELECT * FROM admin_logs';
        $args = [];
        if ($level !== '' && $level !== 'all') {
            $sql .= ' WHERE level = ?';
            $args[] = $level;
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 300';
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        ok(['data' => array_map(static fn ($r) => [
            'id'         => (string) $r['id'],
            'level'      => $r['level'],
            'actor'      => $r['actor'],
            'action'     => $r['action'],
            'target'     => $r['target'],
            'detail'     => $r['detail'],
            'created_at' => $r['created_at'],
        ], $stmt->fetchAll())]);
    }

    if ($path === '/logs' && $method === 'DELETE') {
        $level = $_GET['level'] ?? '';
        if ($level !== '' && $level !== 'all') {
            db()->prepare('DELETE FROM admin_logs WHERE level = ?')->execute([$level]);
        } else {
            db()->prepare('DELETE FROM admin_logs')->execute();
        }
        ok(['message' => 'Log dibersihkan.']);
    }

    fail('Endpoint admin tidak ditemukan.', 404);

} catch (PDOException $e) {
    error_log('[ardson-admin] PDO: ' . $e->getMessage());
    fail('Terjadi kesalahan pada server.', 500);
} catch (Throwable $e) {
    error_log('[ardson-admin] ' . $e->getMessage());
    fail('Terjadi kesalahan pada server.', 500);
}

// ---------------------------------------------------------------
// Helper khusus admin
// ---------------------------------------------------------------

function all_settings(): array
{
    $stmt = db()->query('SELECT section, payload FROM settings');
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[$r['section']] = json_decode((string) $r['payload'], true);
    }
    return $out;
}

function save_section(string $section, $value): void
{
    db()->prepare(
        'INSERT INTO settings (section, payload) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE payload = VALUES(payload)'
    )->execute([$section, json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

/** Ambil nilai bawaan sebuah section dari seed.sql. */
function read_seed_section(string $section)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        $file = __DIR__ . '/seed.sql';
        if (is_file($file)) {
            $sql = (string) file_get_contents($file);
            if (preg_match(
                '/INSERT INTO settings \(section, payload\) VALUES\n(.*?)\nON DUPLICATE/s',
                $sql, $m
            )) {
                if (preg_match_all("/\('([a-z_]+)', '(.*)'\)[,;]?\s*$/m", $m[1], $rows, PREG_SET_ORDER)) {
                    foreach ($rows as $row) {
                        $decoded = json_decode(str_replace("''", "'", $row[2]), true);
                        if ($decoded !== null) {
                            $cache[$row[1]] = $decoded;
                        }
                    }
                }
            }
        }
    }
    return $cache[$section] ?? null;
}

function slide_from_input(array $in, string $id): array
{
    return [
        'id'             => $id,
        'type'           => in_array($in['type'] ?? 'image', ['image', 'video', 'text'], true) ? $in['type'] : 'image',
        'image'          => (string) ($in['image'] ?? ''),
        'video'          => (string) ($in['video'] ?? ''),
        'video_fallback' => (string) ($in['video_fallback'] ?? ''),
        'poster'         => (string) ($in['poster'] ?? ''),
        'duration'       => (int) ($in['duration'] ?? 7000),
        'eyebrow'        => (string) ($in['eyebrow'] ?? ''),
        'title'          => (string) ($in['title'] ?? ''),
        'title_accent'   => (string) ($in['title_accent'] ?? ''),
        'lede'           => (string) ($in['lede'] ?? ''),
        'badge_title'    => (string) ($in['badge_title'] ?? ''),
        'badge_text'     => (string) ($in['badge_text'] ?? ''),
    ];
}
