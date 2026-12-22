# Uji siap pakai Tahap 6B (dikerjakan pemilik)

Test otomatis sudah menutup aturan uang, stok, impor, dan backup. Daftar ini untuk yang butuh perangkat, akun, atau server asli. Pakai data percobaan, kecuali bagian C.

## A. Aplikasi

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | Perbarui Kasir dan Manajemen lebih dulu | versi baru terpasang di semua komputer |
| 2 | Manajemen → Data → Impor → Pelanggan & bon → simpan templat, isi 3 pelanggan (1 dengan sisa bon), unggah | pratinjau menampilkan jumlah pelanggan dan total bon awal |
| 3 | Terapkan, lalu buka Bon dan Laporan → Piutang | "Bon awal" tampil dengan tanggalnya; omzet hari ini tidak berubah |
| 4 | Unggah berkas yang sama lagi | "baris dilewati"; total piutang tetap |
| 5 | Kasir → Bon → bayar sebagian bon awal itu | struk pelunasan menulis "Bon awal"; poin tidak bertambah; kas bertambah |
| 6 | Sebagai Admin, unggah berkas dengan batas_bon terisi | ditolak "hanya bisa diisi Owner" |
| 7 | Tekan Bayar di Kasir, langsung matikan server, nyalakan lagi | tersimpan satu kali, struk keluar satu kali |

## B. Android (butuh APK)

| # | Uji | Lulus bila |
|---|-----|-----------|
| 8 | `flutter build apk --release` tanpa `key.properties` | gagal dengan pesan "kunci tanda tangan belum siap" |
| 9 | Buat kunci (`docs/panduan-kunci-apk.md`), build lagi, pasang | terpasang dan bisa dipakai |
| 10 | Naikkan versi, build, pasang di atas yang lama | diperbarui tanpa menghapus aplikasi |
| 11 | HP tanpa scanner: buka Gudang, Cek stok | belum ada permintaan izin kamera |
| 12 | Tekan tombol kamera, izinkan, arahkan ke barcode | barang tampil, layar kamera tertutup sendiri |
| 13 | Tolak izin kamera | pesan cara mengizinkannya; mengetik kode tetap bisa |
| 14 | PDA SEUIC: scan dengan tombol fisik seperti biasa | sama seperti sebelumnya |

## C. Server sungguhan

| # | Uji | Lulus bila |
|---|-----|-----------|
| 15 | `docs/panduan-server.md` langkah 1–6 | semua baris pemeriksaan sesuai |
| 16 | `tani99:backup`, lalu lihat tempat terpisah | berkas hari ini ada |
| 17 | `tani99:uji-backup` | "BISA dikembalikan", waktu transaksi terakhir benar |
| 18 | Besok paginya | backup pukul 23.30 ada tanpa dijalankan siapa pun |
| 19 | Cabut internet Kasir, lakukan `docs/panduan-sistem-berhenti.md` dengan 3 nota | semua nota masuk satu kali dan kas cocok |
