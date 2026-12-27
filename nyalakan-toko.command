#!/bin/sh
# Klik dua kali untuk menyalakan toko online di Mac ini. Tutup jendelanya untuk mematikan.
PATH="/opt/homebrew/bin:$PATH"
cd "$(dirname "$0")/server" || exit 1
wifi=$(ipconfig getifaddr en0 || ipconfig getifaddr en1)

if lsof -nP -iTCP:8001 -sTCP:LISTEN >/dev/null 2>&1; then
    echo "Toko online sudah menyala: http://localhost:8001"
    [ -n "$wifi" ] && echo "Dari HP di Wi-Fi yang sama: http://$wifi:8001"
    open http://localhost:8001
    exit 0
fi
if ! php artisan migrate:status >/dev/null 2>&1; then
    echo "Database belum bisa dibuka. Nyalakan MySQL di XAMPP, lalu klik berkas ini lagi."
    exit 1
fi

php artisan schedule:work >/dev/null 2>&1 & # membatalkan pesanan yang lewat batas bayar
jadwal=$!
cd public || exit 1
# 0.0.0.0 = bisa dibuka dari HP di Wi-Fi yang sama; APP_DEBUG mati supaya rincian galat tidak ikut terbuka.
APP_DEBUG=false PHP_CLI_SERVER_WORKERS=6 php -d upload_max_filesize=10M -d post_max_size=12M -S 0.0.0.0:8001 \
    ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >/dev/null 2>&1 &
server=$!
caffeinate -i -w $server & # Mac yang tidur mematikan toko dan melewatkan backup 23.30
trap 'pkill -P $server; kill $jadwal $server 2>/dev/null' EXIT # pekerja php tidak ikut mati bersama induknya
trap 'exit 0' HUP INT TERM

sleep 2
if ! kill -0 $server 2>/dev/null; then
    echo "Toko online gagal menyala."
    exit 1
fi
echo "Toko online menyala  : http://localhost:8001"
[ -n "$wifi" ] && echo "Dari HP (Wi-Fi sama) : http://$wifi:8001"
echo "Halaman staf Pusat   : http://localhost:8001/staf"
echo "Biarkan jendela ini terbuka. Menutupnya mematikan toko."
open http://localhost:8001
wait $server
