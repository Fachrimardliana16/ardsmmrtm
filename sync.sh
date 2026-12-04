#!/usr/bin/env bash
# Deploy ulang beta Ardson Maritime ke docroot Hostinger.
#
# Pakai dari mana saja:
#   bash ~/domains/ardsonmaritime.com/beta_core/sync.sh
#
# Yang dilakukan:
#   1. tarik commit terbaru dari origin/main
#   2. salin berkas statis + api ke docroot yang benar-benar tersaji
#   3. cek cepat tiga endpoint
#
# Catatan: JANGAN menyalin ke public_html (itu WordPress produksi).
# Docroot beta adalah public_html/beta.

set -euo pipefail

REPO="$HOME/domains/ardsonmaritime.com/beta_core"
DOCROOT="$HOME/domains/ardsonmaritime.com/public_html/beta"
BASE_URL="https://beta.ardsonmaritime.com"

echo "==> Menarik kode terbaru"
cd "$REPO"
git pull origin main
git log --oneline -1

echo
echo "==> Menyalin ke docroot beta"
cp -r "$REPO"/{*.html,css,js,assets,admin,api} "$DOCROOT"/
echo "    selesai"

echo
echo "==> Cek endpoint"
for path in /api/v1/health /api/v1/jobs /api/v1/settings; do
    code=$(curl -s -o /dev/null -w '%{http_code}' -m 20 "${BASE_URL}${path}" || echo "000")
    printf "    %-22s %s\n" "$path" "$code"
done

echo
echo "==> Cek halaman"
for path in /index.html /jobs.html /admin/login.html; do
    code=$(curl -s -o /dev/null -w '%{http_code}' -m 20 "${BASE_URL}${path}" || echo "000")
    printf "    %-22s %s\n" "$path" "$code"
done

echo
echo "Selesai. Kalau ada yang bukan 200, cek log di hPanel."
