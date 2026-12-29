# Tani 99 — Sistem Kasir & Stok

Sistem kasir dan stok untuk usaha pestisida & perlengkapan pertanian: 1 gudang pusat + beberapa cabang.

- `server/` — API Laravel 13 (PHP 8.3+, MySQL 8). Semua aturan stok, uang, dan hak akses dicek di sini.
- `apps/kasir` — aplikasi kasir Windows.
- `apps/gudang` — aplikasi gudang Android (PDA SEUIC).
- `apps/manajemen` — aplikasi owner/admin (iPhone, Android, Mac).
- `packages/core` — kode Flutter bersama (tema, klien API, login).
- `docs/` — PRD, desain, keputusan teknis, rencana tiap tahap. `catatan.md` — log kerja lokal untuk pengembang/AI berikutnya (tidak di-commit, ada di `.gitignore`).

Status: **Tahap 6** selesai di sisi kode. Stok opname: `docs/panduan-opname.md`. Siap dipakai di toko: `docs/panduan-server.md` (VPS dan backup), `docs/panduan-kunci-apk.md`, `docs/panduan-sistem-berhenti.md`. Rencana: `docs/rencana/tahap-6.md`. Notifikasi HP perlu Firebase (bagian 6). Uji yang masih perlu perangkat asli: `docs/uji-windows-tahap-2.md`, `docs/uji-pda-tahap-3.md`, `docs/uji-manajemen-tahap-5.md`, `docs/uji-opname-tahap-6.md`, `docs/uji-siap-pakai-tahap-6.md`.

## 1. Menjalankan server di Mac (untuk mencoba)

Butuh PHP 8.3+, Composer, dan MySQL 8. Paling mudah lewat Homebrew:

```bash
brew install php composer mysql
brew services start mysql
mysql -uroot -e "CREATE DATABASE tani99; CREATE DATABASE tani99_test; CREATE USER 'tani99'@'localhost' IDENTIFIED BY 'tani99'; GRANT ALL ON tani99.* TO 'tani99'@'localhost'; GRANT ALL ON tani99_test.* TO 'tani99'@'localhost';"
```

(XAMPP juga bisa: pakai MySQL/MariaDB-nya, tapi pastikan PHP di Terminal versi 8.3 atau lebih baru — cek dengan `php -v`.)

```bash
cd server
composer install
cp .env.example .env
php artisan key:generate
php artisan tani99:pepper     # membuat PIN_PEPPER acak di .env — SIMPAN, jangan diganti setelah ada akun
php artisan migrate --seed    # tabel + kategori bawaan
```

Lalu pilih salah satu:

**a. Data demo** (untuk mencoba; jangan di server sungguhan):
```bash
php artisan db:seed --class=DemoSeeder
```
Membuat Gudang Pusat + 5 cabang (Ngawi, Madiun, Caruban, Maospati, Sine), 30 produk dengan stok. PIN demo:
owner `271828`, admin `314159`, staf lokasi ke-n `4n0n01` / `4n0n02` dengan n = 1 untuk Gudang Pusat (misalnya staf pusat `410101`, staf Ngawi `420201`, `420202`).

**b. Pemasangan sungguhan:**
```bash
php artisan tani99:pasang
```
Membuat gudang pusat, akun owner (PIN ditampilkan sekali), dan **kode daftar** untuk perangkat Manajemen pertama.

Jalankan server agar bisa diakses dari HP/komputer lain di jaringan yang sama:
```bash
php artisan serve --host=0.0.0.0 --port=8000
```
Alamat server untuk aplikasi = `http://<IP Mac>:8000` (lihat IP di Pengaturan Sistem → Wi-Fi → Detail).
Untuk server sungguhan wajib `https://`; pemasangannya di `docs/panduan-server.md`.

Toko online di Mac ini: klik dua kali `nyalakan-toko.command`, lalu buka `http://localhost:8001` (staf Pusat: `/staf`). HP di Wi-Fi yang sama memakai alamat yang tampil di jendelanya.

Test server: `php artisan test` (memakai database `tani99_test`).

## 2. Membuat aplikasi

Butuh Flutter 3.50+ (`flutter --version`). Dari root repo:

```bash
flutter pub get
cd apps/manajemen && flutter run -d macos     # atau: flutter build ios / flutter build apk
cd apps/kasir     && flutter build windows    # dijalankan di komputer Windows
cd apps/gudang    && flutter build apk        # pasang ke PDA: adb install build/app/outputs/flutter-apk/app-release.apk
```

Pemasang Kasir untuk Windows (`Pasang-Tani99-Kasir-x.y.z.exe`) dibuat otomatis oleh GitHub Actions; lihat `docs/panduan-pasang-kasir-windows.md`.

Catatan: build Android/iOS debug boleh memakai `http://` ke server lokal; build rilis harus `https://`. APK rilis butuh kunci tanda tangan (`docs/panduan-kunci-apk.md`); tanpa kunci, pakai `flutter build apk --debug`.

## 3. Mendaftarkan perangkat & masuk

1. Di aplikasi **Manajemen** pertama: isi alamat server dan kode daftar dari `tani99:pasang` (atau dari Data → Perangkat kalau sudah ada perangkat lain), lalu masuk dengan PIN owner.
2. Untuk perangkat lain (komputer kasir, PDA, HP admin): Manajemen → **Data → Perangkat → Daftarkan**. Pilih jenis dan lokasinya. Kode 8 huruf muncul, berlaku 15 menit.
3. Di perangkat baru: buka aplikasinya, isi alamat server + kode, lalu masuk dengan PIN.

Kasir dan PDA terikat ke satu lokasi; staf hanya bisa masuk di perangkat lokasinya sendiri.

## 4. Menambah cabang

Manajemen → **Data → Lokasi → Tambah cabang** (kode 2–5 huruf, misalnya `NGW`). Cabang baru mulai dengan stok 0. Setelah itu:
buat akun staf (Data → Akun), daftarkan komputer kasir & PDA (Data → Perangkat), lalu isi stok awal lewat **Data → Impor → Stok awal**.

## 5. Impor dari sistem lama

Manajemen → **Data → Impor CSV/Excel**. Simpan templat, isi di Excel, lalu unggah (`.csv` atau `.xlsx`).
Server memeriksa semua baris dulu dan menampilkan galat/peringatan per baris; data baru masuk setelah tombol **Terapkan** ditekan.
Urutan: impor **Katalog** dulu, baru **Stok awal**.

**Pelanggan & bon** berisi daftar pelanggan dan sisa bon dari buku lama (`nama`, `no_hp`, `desa`, `tingkat`, `batas_bon`, `sisa_bon`, `tanggal_bon`, `kode_lokasi`). Bon awal masuk piutang dan dilunasi seperti biasa, tetapi tidak dihitung sebagai omzet, laba, atau kas, dan tidak memberi poin. Perbarui aplikasi Kasir dan Manajemen **sebelum** mengimpornya; versi lama tidak bisa membaca bon awal.

## 6. Notifikasi persetujuan ke HP (Firebase)

Opsional: tanpa langkah ini semua fitur lain tetap jalan, dan permintaan tetap tampil di tab Persetujuan. Gratis. **Android dulu**; iPhone menunggu akun Apple Developer berbayar.

**a. Buat proyek** (sekali, dengan akun Google pemilik)
1. Buka <https://console.firebase.google.com> → **Create a project**, misalnya `tani99`. Google Analytics tidak diperlukan.
2. Di proyek itu: **Add app → Android**, nama paket `id.tani99.tani99_manajemen`.
3. Unduh `google-services.json`, taruh di `apps/manajemen/android/app/`, lalu bangun ulang APK. Langkah Gradle yang ditampilkan Firebase tidak perlu diikuti, sudah ada di repo.

**b. Kunci untuk server**
1. **Project settings → Service accounts → Generate new private key.** Berkas JSON ini **rahasia**: simpan di server, di luar folder repo, dan jangan dikirim lewat chat.
2. Di `server/.env`, isi alamat lengkap berkasnya: `FIREBASE_CREDENTIALS=/alamat/lengkap/kunci-firebase.json`, lalu `php artisan config:clear`.

Kedua berkas sudah masuk `.gitignore`.

**c. Nyalakan antrean.** Notifikasi dikirim oleh proses terpisah yang harus selalu jalan:
```bash
cd server && php artisan queue:work
```
Di server sungguhan, `deploy/pasang-vps.sh` sudah memasangnya sebagai layanan yang selalu menyala. Jalankan `php artisan queue:restart` setiap kali kode atau `.env` berubah. Kiriman yang gagal bisa dilihat dengan `php artisan queue:failed`.

**d. Coba.** Masuk di HP Android sebagai Owner, izinkan notifikasi, lalu ajukan harga dari Kasir. HP perlu layanan Google Play.

**iPhone** (setelah akun Apple berbayar aktif): daftarkan aplikasi iOS `id.tani99.tani99Manajemen` di proyek yang sama, tambahkan `GoogleService-Info.plist` ke `ios/Runner` lewat Xcode, nyalakan *Push Notifications* di Signing & Capabilities, lalu unggah kunci APNs ke Firebase.
