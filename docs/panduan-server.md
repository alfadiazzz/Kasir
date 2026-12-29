# Panduan server sungguhan (VPS)

Dikerjakan sekali oleh pemilik, sekitar satu jam. Skripnya belum pernah dijalankan di VPS asli, jadi lakukan sebelum hari uji coba, bukan pada harinya.

## 1. Yang disiapkan

- **VPS Ubuntu 24.04** di Indonesia, masih kosong. Ukuran awal yang wajar: 2 CPU, RAM 4 GB, disk 40 GB.
- **Domain**, misalnya `api.tokoanda.id`, dengan catatan DNS **A** ke alamat IP VPS.
- **Tempat backup di luar VPS**, misalnya Google Drive milik usaha.
- Masuk ke VPS memakai kunci SSH, bukan kata sandi.

## 2. Ambil kodenya

Repo ini privat, jadi VPS butuh *deploy key* (hanya baca). Di VPS:

```bash
sudo ssh-keygen -t ed25519 -f /root/.ssh/id_ed25519 -N ""
```

```bash
sudo cat /root/.ssh/id_ed25519.pub
```

Tempel hasilnya di GitHub → repo → Settings → Deploy keys → Add, **tanpa** mencentang "Allow write access". Lalu ganti `PEMILIK/REPO`:

```bash
sudo git clone git@github.com:PEMILIK/REPO.git /opt/tani99
```

## 3. Pasang

```bash
sudo bash /opt/tani99/deploy/pasang-vps.sh api.tokoanda.id
```

Skrip ini memasang PHP, MySQL, https, antrean, jadwal, dan firewall, serta membuat semua rahasia baru. **Jangan menyalin `.env` dari Mac.** Kalau berhenti di tengah, perbaiki penyebabnya lalu jalankan lagi; `.env` dan database yang sudah ada tidak diganti.

**Simpan `PIN_PEPPER` dan `APP_KEY`** dari `/opt/tani99/server/.env` di pengelola kata sandi, saat itu juga. Backup database tidak memuatnya. Tanpa `PIN_PEPPER` yang sama, semua PIN di hasil pemulihan tidak berlaku.

## 4. Akun pertama

```bash
cd /opt/tani99/server && sudo -u www-data php artisan tani99:pasang
```

PIN owner ditampilkan sekali. Jangan menjalankan `DemoSeeder` di server ini.

## 5. Backup ke tempat terpisah

Hubungkan rclone dan beri nama `cadangan`:

```bash
sudo -u www-data rclone config --config /var/lib/tani99/rclone.conf
```

Backup berisi nama, nomor HP, dan bon pelanggan. Kalau tujuannya penyimpanan awan, tambahkan lapisan *crypt* di `rclone config` dan pakai nama lapisan itu. Kata sandi *crypt* disimpan di pengelola kata sandi; tanpa itu backup tidak bisa dibuka.

Isi tujuannya di `/opt/tani99/server/.env`, misalnya `BACKUP_TUJUAN=cadangan:tani99`, lalu:

```bash
cd /opt/tani99/server && sudo -u www-data php artisan optimize && sudo -u www-data php artisan tani99:backup
```

Buktikan bisa dikembalikan. Perintah ini mengunduh backup terbaru dan mengembalikannya ke database uji; database asli tidak disentuh:

```bash
cd /opt/tani99/server && sudo -u www-data php artisan tani99:uji-backup
```

Foto bukti transfer toko online ada di `BACKUP_TUJUAN/bukti-pesanan` dan tidak ikut diuji perintah di atas. Untuk mengembalikannya (ganti tujuannya sesuai `BACKUP_TUJUAN`):

```bash
sudo -u www-data rclone copy --config /var/lib/tani99/rclone.conf cadangan:tani99/bukti-pesanan /opt/tani99/server/storage/app/private/bukti-pesanan
```

Backup jalan sendiri setiap hari pukul 23.30 WIB (`BACKUP_JAM`) dan disimpan 30 hari. Lamanya bisa diubah di Manajemen → Pengaturan.

**Belum ada peringatan otomatis kalau backup gagal.** Seminggu sekali, lihat apakah backup semalam ada di tempat terpisah. Sebulan sekali, jalankan `tani99:uji-backup`. Penyebab kegagalan tercatat di `server/storage/logs/`.

## 6. Pemeriksaan

| Periksa | Harus |
|---|---|
| Buka `https://api.tokoanda.id/up` di HP | halaman terbuka dengan gembok |
| `systemctl is-active tani99-antrean caddy php8.3-fpm mysql` | empat kali `active` |
| `cd /opt/tani99/server && sudo -u www-data php artisan schedule:list` | ada `tani99:backup` |
| `grep -E '^APP_(ENV\|DEBUG)' /opt/tani99/server/.env` | `production` dan `false` |
| `sudo reboot`, tunggu 2 menit, ulangi baris 1 dan 2 | sama seperti sebelumnya |

Untuk notifikasi HP, taruh kunci Firebase di `/var/lib/tani99/` (README bagian 6), lalu jalankan `php artisan optimize` dan `sudo systemctl restart tani99-antrean`.

## Memperbarui

Di luar jam buka:

```bash
sudo bash /opt/tani99/deploy/perbarui.sh
```

Skrip ini membuat backup dulu; kalau backup gagal, tidak ada yang diperbarui. Kalau gagal sesudahnya, server tetap dalam mode perbaikan dan aplikasi menunggu. Perbaiki penyebabnya lalu jalankan ulang, atau kembalikan backup yang baru dibuat.

## Memulihkan setelah server rusak

1. Sewa VPS baru, ulangi langkah 2 dan 3, lalu arahkan DNS ke IP baru.
2. Isi `PIN_PEPPER` dan `APP_KEY` di `.env` dengan nilai lama dari pengelola kata sandi.
3. Hubungkan rclone (langkah 5), lalu ambil backup terbaru, misalnya `tani99-20270115-233000.sql.gz`, ke `/root/`.
4. Kembalikan. **Ini mengganti isi database `tani99` di server itu**, jadi hanya untuk server baru:

```bash
sudo sh -c 'gzip -dc /root/tani99-20270115-233000.sql.gz | mysql tani99'
```

5. `cd /opt/tani99/server && sudo -u www-data php artisan migrate --force && sudo -u www-data php artisan optimize`
6. Penjualan setelah jam backup hilang dari server. Masukkan ulang dari struk dan nota tulis.
