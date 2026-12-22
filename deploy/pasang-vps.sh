#!/usr/bin/env bash
# Pemasangan server Tani 99 di VPS Ubuntu 24.04 yang masih kosong. Panduan: docs/panduan-server.md.
# Pakai: sudo bash deploy/pasang-vps.sh api.contoh.id
# Aman dijalankan ulang: .env dan database yang sudah ada tidak diganti.
set -euo pipefail

DOMAIN="${1:-}"
APLIKASI="$(cd "$(dirname "$0")/.." && pwd)"
SERVER="$APLIKASI/server"
DB=tani99

gagal() { echo "GAGAL: $*" >&2; exit 1; }
[[ $EUID -eq 0 ]] || gagal "jalankan dengan sudo."
[[ "$DOMAIN" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || gagal "sebutkan nama domainnya, misalnya: sudo bash deploy/pasang-vps.sh api.contoh.id"
. /etc/os-release
[[ "$ID" == ubuntu && "$VERSION_ID" == 24.04 ]] || gagal "skrip ini hanya untuk Ubuntu 24.04 (di sini: $PRETTY_NAME)."
[[ "$APLIKASI" == /opt/* ]] || gagal "taruh kodenya di /opt/tani99, bukan di $APLIKASI."

echo "== Paket"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq mysql-server caddy composer git unzip rclone ufw unattended-upgrades \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath
timedatectl set-timezone Asia/Jakarta

echo "== Firewall (SSH, http, https)"
ufw allow OpenSSH >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable >/dev/null

echo "== Rahasia baru dan database"
install -d -m 700 -o www-data -g www-data /var/lib/tani99
if [[ ! -f "$SERVER/.env" ]]; then
  # Semua rahasia dibuat acak di sini. Jangan menyalin .env dari Mac.
  SANDI_DB="$(openssl rand -hex 24)"
  umask 077
  sed -e "s|^APP_ENV=.*|APP_ENV=production|" -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" -e "s|^APP_URL=.*|APP_URL=https://$DOMAIN|" \
      -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" -e "s|^PIN_PEPPER=.*|PIN_PEPPER=$(openssl rand -base64 32)|" \
      -e "s|^LOG_STACK=.*|LOG_STACK=daily|" -e "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|" \
      -e "s|^DB_HOST=.*|DB_HOST=127.0.0.1|" -e "s|^DB_DATABASE=.*|DB_DATABASE=$DB|" -e "s|^DB_USERNAME=.*|DB_USERNAME=$DB|" -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$SANDI_DB|" \
      -e "s|^BACKUP_RCLONE_CONFIG=.*|BACKUP_RCLONE_CONFIG=/var/lib/tani99/rclone.conf|" \
      "$SERVER/.env.example" > "$SERVER/.env.baru"
  mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB'@'localhost';
ALTER USER '$DB'@'localhost' IDENTIFIED BY '$SANDI_DB';
CREATE USER IF NOT EXISTS '$DB'@'127.0.0.1';
ALTER USER '$DB'@'127.0.0.1' IDENTIFIED BY '$SANDI_DB';
GRANT ALL ON \`$DB\`.* TO '$DB'@'localhost', '$DB'@'127.0.0.1';
GRANT ALL ON \`${DB}_uji_backup\`.* TO '$DB'@'localhost', '$DB'@'127.0.0.1';
SQL
  mv "$SERVER/.env.baru" "$SERVER/.env"
  umask 022
fi
chown root:www-data "$SERVER/.env"
chmod 640 "$SERVER/.env"

echo "== Aplikasi"
cd "$SERVER"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
chown -R www-data:www-data storage bootstrap/cache # sesudah composer, yang berjalan sebagai root
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize

echo "== HTTPS"
cat > /etc/caddy/Caddyfile <<CADDY
$DOMAIN {
	root * $SERVER/public
	encode gzip
	request_body {
		max_size 12MB
	}
	header Strict-Transport-Security "max-age=31536000"
	php_fastcgi unix//run/php/php8.3-fpm.sock
	file_server
}
CADDY
cat > /etc/php/8.3/fpm/conf.d/99-tani99.ini <<INI
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 256M
max_execution_time = 120
INI
caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
systemctl restart php8.3-fpm
systemctl enable --now caddy
systemctl reload caddy

echo "== Antrean dan jadwal"
cat > /etc/systemd/system/tani99-antrean.service <<UNIT
[Unit]
Description=Antrean Tani 99 (notifikasi)
After=network.target mysql.service
StartLimitIntervalSec=0

[Service]
User=www-data
WorkingDirectory=$SERVER
ExecStart=/usr/bin/php artisan queue:work --tries=3 --backoff=30 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
# Backup harian dan pekerjaan terjadwal lain diatur di server/routes/console.php.
echo "* * * * * www-data cd $SERVER && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/tani99
chmod 644 /etc/cron.d/tani99
systemctl daemon-reload
systemctl enable --now tani99-antrean
systemctl restart tani99-antrean

echo
echo "Server terpasang. Lanjutkan docs/panduan-server.md langkah 4 (akun owner), 5 (backup), dan 6 (pemeriksaan)."
