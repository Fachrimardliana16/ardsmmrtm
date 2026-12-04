<?php
/**
 * Ardson Maritime — konfigurasi API (Tahap 1)
 *
 * SALIN file ini menjadi config.php lalu isi kredensialnya.
 * config.php TIDAK boleh di-commit (sudah masuk .gitignore).
 */

return [
    'db' => [
        'host'    => getenv('ARDSON_DB_HOST') ?: 'localhost',
        'port'    => getenv('ARDSON_DB_PORT') ?: '3306',
        'name'    => getenv('ARDSON_DB_NAME') ?: 'ardson_beta_db',
        'user'    => getenv('ARDSON_DB_USER') ?: 'ardson_beta',
        'pass'    => getenv('ARDSON_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    // Domain yang diizinkan memanggil API (CORS).
    'allowed_origins' => [
        'https://beta.ardsonmaritime.com',
        'https://www.ardsonmaritime.com',
        'https://ardsonmaritime.com',
        'http://localhost:8300',
        'http://127.0.0.1:8300',
    ],

    // Folder penyimpanan CV. Harus bisa ditulis oleh PHP.
    'upload_dir' => __DIR__ . '/../uploads/cv',

    // Batas ukuran CV (byte). Frontend membatasi 5 MB.
    'max_upload_bytes' => 5 * 1024 * 1024,

    // Ekstensi CV yang diterima.
    'allowed_ext' => ['pdf', 'doc', 'docx'],

    // Rate limit form publik: maksimal N permintaan per IP per jendela.
    'rate_limit' => [
        'max'    => 20,
        'window' => 600, // detik (10 menit)
    ],

    // Tampilkan detail error? WAJIB false di produksi.
    'debug' => false,
];
