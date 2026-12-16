# Catatan keputusan teknis — Tani 99

Setiap keputusan teknis yang diambil selama pengerjaan dicatat di sini. Keputusan bisnis ada di `prd.md` dan `desain.md`.
Format: nomor · tanggal · keputusan · alasan.

## Disetujui pemilik (16 Des 2026, saat menyetujui rencana Tahap 1)

**K-001 · Satuan tanpa harga tidak bisa dijual.** Setiap satuan yang dijual wajib punya harga Eceran sendiri. Harga satuan besar (dus, sak) tidak dihitung otomatis dari faktor × harga satuan dasar, karena harga dus biasanya lebih murah. Tingkat Langganan/Grosir yang kosong tetap memakai harga Eceran (PRD §7.4).

**K-002 · Harga modal di stok awal.** Templat impor stok awal punya kolom `harga_modal_per_satuan` (opsional). Kalau diisi, menjadi HPP awal produk (rata-rata tertimbang dari semua baris stok awal produk itu). Kalau kosong, `produk.hpp_rata` tetap `NULL` dan laporan laba nanti menandai "HPP belum ada", bukan menganggapnya Rp0.

**K-003 · Cakupan aplikasi di Tahap 1.** Manajemen mendapat layar data. Kasir dan Gudang baru sampai pendaftaran perangkat, login PIN, dan kerangka layar.

**K-004 · `catatan.md` diperbarui di setiap commit kode** (permintaan pemilik), sebagai konteks untuk AI/pengembang lain. Diubah 16 Des 2026 (permintaan pemilik): `catatan.md` hanya disimpan lokal di folder kerja pemilik, masuk `.gitignore`, dan tidak ikut di-push. Tetap wajib dibaca sebelum mengerjakan apa pun dan tetap diperbarui setiap commit.

## Keputusan teknis

**K-101 · Zona waktu.** Aplikasi Laravel dan sesi MySQL memakai Asia/Jakarta (`+07:00`). WIB tidak punya jam musim panas, sehingga laporan harian cukup memakai tanggal lokal.

**K-102 · PIN disimpan sebagai HMAC-SHA256.** Akun dikenali dari PIN saja (PIN unik), jadi PIN harus bisa dicari. Bcrypt tidak bisa dicari, maka dipakai `HMAC-SHA256(PIN_PEPPER, pin)` dengan indeks unik. `PIN_PEPPER` ada di `.env`, tidak di database. Ruang PIN 6 digit kecil, jadi perlindungan utamanya adalah kunci perangkat (5× salah → 60 detik) dan rahasia pepper.

**K-103 · Dua lapis token.** Perangkat mendapat token Sanctum sendiri saat didaftarkan (disimpan aman di perangkat). Login PIN menghasilkan token pengguna yang terikat ke perangkat (`perangkat_id` di `personal_access_tokens`). Setiap request dari aplikasi membawa token pengguna; server memeriksa bahwa perangkatnya belum dicabut. Mencabut perangkat menghapus semua token perangkat itu.

**K-104 · Aturan login per jenis perangkat.** Perangkat Kasir/Gudang hanya menerima staf yang lokasinya sama dengan lokasi perangkat. Perangkat Manajemen hanya menerima Owner/Admin. PIN Owner/Admin di perangkat kasir nanti dipakai sebagai otorisasi aksi tertentu (Tahap 2), bukan login.

**K-105 · Test memakai MySQL 8, bukan SQLite**, supaya row lock, `DECIMAL`, `CHECK`, dan kolom turunan diuji sama seperti produksi. Database test: `tani99_test`.

**K-106 · Batch dengan ED kosong.** MySQL membolehkan banyak `NULL` di indeks unik, jadi `batch_stok` memakai kolom turunan `ed_kunci = COALESCE(tgl_kedaluwarsa, '9999-12-31')` untuk indeks unik (produk, lokasi, ed_kunci, kondisi). Urutan FEFO: ED terdekat dulu, tanpa ED paling akhir, yang sudah lewat ED tidak diambil.

**K-107 · Penanda `punya_kedaluwarsa` di produk.** Pestisida, pupuk, benih wajib ED saat stok masuk; alat (sprayer, cangkul) tidak.

**K-108 · Kode internal = EAN-13 awalan 20.** Produk tanpa barcode pabrik diberi kode `20` + 10 digit urut + digit cek. Rentang 200–299 memang dicadangkan GS1 untuk pemakaian internal toko, jadi tidak bentrok dengan barcode pabrik.

**K-109 · Validasi barcode.** Barcode 13 digit angka diperlakukan sebagai EAN-13 dan 8 digit angka sebagai EAN-8; digit cek salah ditolak. Format lain (Code128, dsb.) diterima apa adanya. Barcode unik di seluruh satuan semua produk.

**K-110 · Pembulatan jumlah curah.** Jumlah dibulatkan ke 3 desimal dengan aturan setengah ke atas, dihitung dengan `bcmath`/string, tidak pernah float.

**K-111 · Satu tabel `persetujuan`** untuk semua jenis persetujuan (harga cabang sekarang; bon, retur, opname nanti). Datanya disimpan di kolom JSON `data`, hasilnya dibuat oleh layanan per jenis.

**K-112 · Idempotensi.** Semua request yang mengubah data boleh membawa header `Idempotency-Key` (UUID). Request yang membuat dokumen penting (impor terapkan, pengajuan harga, nanti transaksi) wajib membawanya. Kunci sama + isi sama → respons yang tersimpan dikembalikan; kunci sama + isi beda → 409.

**K-113 · Impor CSV & Excel.** CSV dibaca dengan deteksi pemisah (`;` atau `,`) dan angka format Indonesia (`1.250.000`, `2,5`). Excel `.xlsx` dibaca dengan `openspout/openspout`. Penerapan semua-atau-tidak-sama-sekali dalam satu transaksi.

**K-114 · Flutter.** Satu pub workspace (fitur bawaan Dart) dengan `packages/core` dan tiga aplikasi. State: Riverpod. Navigasi: go_router. HTTP: dio. Token: flutter_secure_storage. Font Plus Jakarta Sans dibundel sebagai aset (bukan diunduh saat jalan).

**K-115 · Merek disimpan sebagai teks bebas** di versi 1.

**K-116 · Urutan penentuan harga.** Harga cabang tingkat itu → harga pusat tingkat itu → kalau keduanya kosong, harga Eceran yang berlaku di cabang itu (harga cabang Eceran → harga pusat Eceran). Jadi harga Langganan pusat yang terisi tetap dipakai walaupun cabang menurunkan harga Eceran; kalau perlu, cabang mengajukan harga Langganan juga.

**K-117 · Batas kedaluwarsa.** Batch dengan ED hari ini masih boleh dijual; ED kemarin dan sebelumnya tidak diambil FEFO.

**K-118 · Siapa melihat stok lokasi lain.** Semua peran boleh *melihat* stok semua lokasi (prd.md §7.10e "cek stok di lokasi ini dan di semua lokasi lain"). Mengubah stok tetap hanya di lokasi sendiri.

**K-119 · Kode daftar perangkat.** 8 karakter dari abjad tanpa huruf/angka yang mirip (0/O, 1/I/L), disimpan sebagai SHA-256, sekali pakai, berlaku 15 menit (`config/tani99.php`). Sesi pengguna: 16 jam di Kasir/Gudang, 30 hari di Manajemen.

**K-120 · Impor stok awal untuk lokasi yang sudah berjalan ditolak.** Kalau lokasi sudah punya mutasi selain `stok_awal`, impor stok awal ditolak (koreksi lewat stok opname). Impor stok awal kedua kali ke lokasi baru diberi peringatan "akan MENAMBAH stok".

**K-121 · Pemasangan awal lewat perintah server.** `php artisan tani99:pasang` membuat gudang pusat, owner pertama, dan kode daftar perangkat Manajemen pertama (masalah ayam-dan-telur: belum ada perangkat untuk login).

**K-122 · Build debug Android boleh http.** `usesCleartextTraffic="true"` hanya di `android/app/src/debug/AndroidManifest.xml` supaya bisa mencoba dengan server lokal di Mac. Build rilis tetap wajib `https://`.

**K-123 · Layar persetujuan harga cabang di Tahap 2** (sesuai rencana Tahap 1 yang disetujui). API pengajuan/persetujuan harga cabang sudah lengkap di Tahap 1 dan dites; layarnya (Manajemen → Persetujuan, Kasir → Stok → ajukan harga) dibuat bersama menu Stok kasir di Tahap 2, karena pengaju harga adalah staf di aplikasi Kasir.
