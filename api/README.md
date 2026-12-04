# API Tahap 1 — PHP + MySQL

Menggantikan server Node untuk kebutuhan **situs publik**: daftar lowongan,
artikel insight, pengaturan situs, dan penerimaan form (pendaftaran seafarer,
crew request, kontak, newsletter).

Admin panel belum termasuk — itu Tahap 2.

---

## Arsitektur

```
beta.ardsonmaritime.com/
├── index.html, jobs.html, …      ← frontend statis (sudah terpasang)
├── css/, js/, assets/, admin/    ← aset statis
└── api/
    ├── .htaccess                 ← routing semua request ke index.php
    ├── index.php                 ← router + semua endpoint
    ├── config.php                ← kredensial DB (TIDAK di-commit)
    └── uploads/cv/               ← CV pelamar (di public_html/beta/uploads/cv)
```

Frontend memanggil `/api/v1/...`. Di server, `.htaccess` di `beta/` perlu
meneruskan prefix itu ke folder `api/`.

---

## Endpoint

| Method | Path | Keterangan |
|---|---|---|
| GET | `/api/v1/health` | Cek koneksi DB |
| GET | `/api/v1/jobs` | Daftar lowongan (`?category=deck\|engine`) |
| GET | `/api/v1/jobs/:id` | Detail lowongan |
| GET | `/api/v1/insights` | Daftar artikel |
| GET | `/api/v1/insights/:slug` | Detail artikel |
| GET | `/api/v1/settings` | Brand, hero, blok konten |
| POST | `/api/v1/seafarers/register` | Pendaftaran seafarer (multipart, + CV) |
| POST | `/api/v1/principals/crew-request` | Permintaan kru |
| POST | `/api/v1/principals/emergency` | Permintaan darurat |
| POST | `/api/v1/contact` | Pesan kontak |
| POST | `/api/v1/newsletter` | Langganan newsletter |

Semua respons berbentuk `{ ok: true, data: … }` atau `{ ok: false, message: … }`
— sama dengan yang sudah diharapkan frontend.

---

## Langkah pemasangan

### 1. Import skema

phpMyAdmin → database `ardson_beta_db` → tab **Import**:

1. `api/schema.sql` → buat semua tabel
2. `api/seed.sql` → isi 6 lowongan, 3 artikel, 7 section pengaturan

Jalankan berurutan. Kalau `seed.sql` dijalankan dua kali, akan gagal karena
primary key sudah ada — itu normal.

### 2. Buat `config.php`

```bash
cd ~/domains/ardsonmaritime.com/public_html/beta/api
cp config.example.php config.php
nano config.php
```

Isi bagian `db`:

```php
'host' => 'localhost',
'name' => 'ardson_beta_db',
'user' => 'ardson_beta',
'pass' => 'PASSWORD_DATABASE_KAMU',
```

### 3. Buat folder upload CV

```bash
mkdir -p ~/domains/ardsonmaritime.com/public_html/beta/uploads/cv
chmod 755 ~/domains/ardsonmaritime.com/public_html/beta/uploads
```

CV **tidak** boleh diakses publik. Pastikan `uploads/` punya `.htaccess`
berisi `Require all denied`, dan akses hanya lewat API.

### 4. Routing `/api/v1/*`

Tambahkan ke `.htaccess` di `public_html/beta/`:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^api/v1/(.*)$ api/index.php [QSA,L]
</IfModule>
```

### 5. Verifikasi

```bash
curl -s https://beta.ardsonmaritime.com/api/v1/health
curl -s https://beta.ardsonmaritime.com/api/v1/jobs | head -c 200
curl -s -o /dev/null -w "%{http_code}\n" https://beta.ardsonmaritime.com/api/v1/settings
```

Harapan: `{"ok":true,...}`, JSON berisi 6 lowongan, dan `200`.

---

## Yang perlu dipastikan di hPanel

PHP Configuration → aktifkan:
- `pdo_mysql`
- `mbstring`
- `fileinfo`
- `openssl`

---

## Batasan

- **Belum ada admin panel.** Menambah/mengubah lowongan harus lewat phpMyAdmin
  sampai Tahap 2 selesai.
- **Rate limit berbasis file** di direktori temp sistem. Cukup untuk mencegah
  spam form, bukan pengganti WAF.
- **CV disimpan polos** (tidak dienkripsi). Server Node sebelumnya memakai
  AES-256-GCM; di PHP ini belum diimplementasikan. Kalau CV pelamar asli mulai
  masuk, tambahkan enkripsi sebelum go-live.
- **Notifikasi email belum aktif.** Form tersimpan di database, tapi tidak ada
  email ke tim crewing.
