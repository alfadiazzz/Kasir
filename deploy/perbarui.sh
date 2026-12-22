#!/usr/bin/env bash
# Memperbarui server Tani 99 ke versi terbaru di branch main. Lakukan di luar jam buka.
# Pakai: sudo bash deploy/perbarui.sh
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Jalankan dengan sudo." >&2; exit 1; }
cd "$(dirname "$0")/../server"
artisan() { sudo -u www-data php artisan "$@"; }

echo "== Backup sebelum memperbarui"
artisan tani99:backup || { echo "Backup gagal, pembaruan dibatalkan. Tidak ada yang berubah." >&2; exit 1; }

artisan down --retry=15
trap 'echo "GAGAL. Server masih dalam mode perbaikan. Lihat docs/panduan-server.md bagian Memperbarui." >&2' ERR
git pull --ff-only origin main
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
chown -R www-data:www-data storage bootstrap/cache
artisan optimize:clear
artisan migrate --force
artisan optimize
systemctl reload php8.3-fpm
systemctl restart tani99-antrean
artisan up
echo "Server sudah diperbarui."
