# Deploy — Hostinger Node.js (beta.ardsonmaritime.com)

Panduan ini ditulis untuk setup Hostinger **hPanel → Node.js app**, bukan cPanel.
Satu proses Node melayani **situs statis + API** sekaligus (`SERVE_STATIC=true`).

---

## 0. Ringkasan arsitektur

```
beta.ardsonmaritime.com
        │
        ▼
  [ Node.js app @ Hostinger ]
        │
        ├── express.static → ./  (index.html, jobs.html, css/, js/, assets/)
        └── /api/v1/*      → server/server.js
```

Tidak ada build step PHP, tidak ada database eksternal. Semua data ada di
memori proses (lihat bagian **Batasan**).

---

## 1. Yang harus ada di server

| Kebutuhan | Nilai |
|---|---|
| Node.js | **≥ 18** (disarankan 20 atau 22) |
| Root directory app | `server` |
| Start command | `node server.js` |
| Entry file | `server/server.js` |
| Port | dari env `PORT` (Hostinger biasanya menyuntikkan sendiri) |

Repo di-clone dari: `https://github.com/Fachrimardliana16/ardsmmrtm.git`

---

## 2. Environment variables

Set di hPanel → Node.js → **Environment variables**. Jangan pernah commit `.env`.

```env
NODE_ENV=production
PORT=4000
SERVE_STATIC=true
TRUST_PROXY=1

# --- Admin ---
ADMIN_USER=admin@ardsonmaritime.com
ADMIN_PASSWORD=<password kuat, BUKAN ardson-admin-2026>
ADMIN_TOKENS=<64 hex>

# --- Domain publik (CORS) ---
CORS_ORIGINS=https://beta.ardsonmaritime.com

# --- Upload CV ---
CV_ENCRYPTION_KEY=<64 hex>
VIRUS_SCAN_STRICT=false

# --- Notifikasi (opsional; tanpa ini notifikasi hanya di-log) ---
NOTIFY_EMAIL_TO=ardsonmaritime@outlook.com
# SMTP_HOST=
# SMTP_PORT=587
# SMTP_USER=
# SMTP_PASS=
# SMTP_FROM=no-reply@ardsonmaritime.com
```

Generate nilai acak:

```bash
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Jalankan dua kali: sekali untuk `ADMIN_TOKENS`, sekali untuk `CV_ENCRYPTION_KEY`.

---

## 3. Langkah deploy

```bash
# 1. clone (sudah kamu lakukan)
git clone https://github.com/Fachrimardliana16/ardsmmrtm.git
cd ardsmmrtm/server

# 2. install dependensi
npm install --omit=dev

# 3. buat folder upload (kalau belum ada)
mkdir -p uploads/cv

# 4. jalankan
node server.js
```

Di hPanel: **Node.js → Application** → set root `server`, start `node server.js`,
lalu **Restart**.

Aktifkan **SSL (Let's Encrypt)** untuk `beta.ardsonmaritime.com`.

---

## 4. Verifikasi setelah deploy

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://beta.ardsonmaritime.com/
curl -s -o /dev/null -w "%{http_code}\n" https://beta.ardsonmaritime.com/jobs.html
curl -s https://beta.ardsonmaritime.com/api/v1/jobs | head -c 200
curl -s -o /dev/null -w "%{http_code}\n" https://beta.ardsonmaritime.com/admin/login.html
```

Semua harus `200`. Kalau `/` 404 tapi `/api/v1/jobs` 200, berarti
`SERVE_STATIC` belum `true` atau working directory bukan `server/`.

Uji login admin:

```bash
curl -s -X POST https://beta.ardsonmaritime.com/api/v1/admin/login \
  -H 'Content-Type: application/json' \
  -d '{"user":"admin@ardsonmaritime.com","password":"<PASSWORD>"}'
```

Harus balas `{"ok":true,...}` dengan token.

---

## 5. Batasan yang harus diketahui klien

**a. Data hilang setiap restart.** `server/src/data/store.js` menyimpan semua
entitas di memori. Deploy, restart, atau crash → vacancy, seafarer, crew
request, dan pesan hilang. Untuk beta boleh; **jangan dipakai menerima lamaran
asli** sebelum diganti ke database (SQLite cukup).

**b. CV tersimpan di disk lokal** (`server/uploads/cv/`). Pastikan direktori ini
**tidak ditimpa** saat redeploy. Kalau Hostinger me-reset working directory,
CV ikut hilang — perlu volume persisten atau object storage.

**c. Scan virus tidak aktif.** ClamAV butuh root, tidak tersedia di shared
hosting. `VIRUS_SCAN_STRICT=false` berarti upload diterima tanpa scan.
Kalau nanti menerima CV asli, sambungkan layanan scan eksternal.

**d. Package `canvas` sudah dihapus** dari `server/package.json` karena tidak
dipakai di kode dan gagal dikompilasi di shared hosting.

---

## 6. Update setelah ada perubahan

```bash
cd ardsmmrtm
git pull origin main
cd server
npm install --omit=dev
```

Lalu **Restart** app dari hPanel. Halaman statis ikut terbarui karena
disajikan langsung dari repo (tidak ada langkah build di server).

> Catatan: `scripts/build.mjs` (yang menggabungkan `_pages/` + `_partials/`
> menjadi HTML) dijalankan **secara lokal sebelum commit**, bukan di server.
> Jadi HTML hasil build sudah ada di repo.

---

## 7. Kalau perlu mengubah katalog (rank / vessel / dokumen)

Katalog ada di `server/src/data/catalog.js` dan dicerminkan ke `js/catalog.js`
oleh build script. Setelah mengubahnya, jalankan **di lokal**:

```bash
node scripts/build.mjs
git add -A && git commit -m "chore(catalog): update ranks"
git push origin main
```

Lalu `git pull` + Restart di server.
