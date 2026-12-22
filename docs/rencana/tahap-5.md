# Rencana Tahap 5 (Manajemen: beranda owner, notifikasi, laporan) — Tani 99

22 Des 2026 · untuk dias · Status: **DISETUJUI pemilik 22 Des 2026 18.39 WIB** (B1–B5 sesuai rekomendasi). Keputusan pelaksanaan: `docs/keputusan.md` K-501..K-511.

Sumber: `docs/prd.md` (§5, §7.4, §7.9, §7.11, §8, §11 tahap 5), `docs/desain.md` (§2, §5, §6), `docs/keputusan.md` (K-001..K-419), `catatan.md` lokal, dan kode di `main` setelah PR #8 (898e33c).

## A. Ringkasan

1. **Yang dibangun:** beranda omzet yang dibuka owner setiap malam, detail per cabang, notifikasi ke HP saat ada permintaan persetujuan, dan tab Laporan dengan ekspor Excel.
2. **Yang sudah ada dan tidak dibuat ulang:** tab Persetujuan (harga, bon, retur; menyegarkan tiap 30 detik), layar Bon/piutang, layar Tutup kas, dan semua menu Data (produk, pelanggan, lokasi, akun, rekening, pengaturan).
3. **Yang masih kosong hari ini:** Beranda hanya berisi jumlah cabang, produk, dan permintaan yang menunggu. Tab Laporan belum ada. Notifikasi belum ada sama sekali. Riwayat keputusan belum bisa dilihat.
4. **Tahap ini hampir seluruhnya membaca data.** Stok, uang, bon, dan poin tidak diubah oleh kode baru. Satu-satunya tabel baru adalah alamat notifikasi HP.
5. **Semua angka dihitung di server**, dengan satu rumus omzet yang dipakai beranda, laporan, dan Excel, supaya ketiganya tidak pernah berbeda.
6. **Tetap di Tahap 6:** stok opname, termasuk laporan selisih opname dan persetujuan selisihnya, karena datanya belum ada.
7. **Cara kerja sama seperti Tahap 4:** test dulu, commit sedikit (±6) atas nama dias, tanpa kontributor AI, satu PR langsung ke `main`, dias yang merge dengan "Squash and merge".

## B. Yang perlu diputuskan

Cukup jawab "setuju" kalau semua rekomendasi cocok, atau sebut nomor yang ingin diubah.

**B1. Notifikasi ke iPhone butuh akun Apple berbayar.** Aplikasi sekarang ditandatangani dengan akun Apple gratis (Personal Team). Akun gratis tidak mendapat fitur notifikasi push, dan aplikasi yang dipasang di iPhone berhenti terbuka setelah 7 hari sampai dipasang ulang dari Xcode. Apple Developer Program sekitar US$99 per tahun. Android tidak terkena batas ini, dan layanan pengirimnya (Firebase Cloud Messaging dari Google) gratis.

- *Rekomendasi:* pakai Firebase untuk Android dan iPhone. Kodenya dibuat sekaligus untuk keduanya. **Android bisa diuji dulu; iPhone menyala setelah akun Apple berbayar aktif**, tanpa mengubah rancangan. Sebelum itu, iPhone tetap melihat permintaan baru saat aplikasi dibuka.
- Kalau owner memakai iPhone, akun berbayar pada akhirnya tetap diperlukan karena batas 7 hari tadi.
- *Alternatif:* pesan lewat bot Telegram. Gratis dan jalan di iPhone tanpa akun Apple, tetapi nama pelanggan dan angka bon melewati Telegram, dan menyetujui tetap harus pindah ke aplikasi.
- Push hanya untuk HP sesuai PRD. Di Mac, badge dan penyegaran otomatis tetap dipakai.

**B2. Arti "omzet" dan pembandingnya.** PRD tidak menjelaskan apakah bon dihitung dan bagaimana retur dikurangkan.

- *Rekomendasi:* **omzet = semua penjualan yang selesai hari itu (tunai + transfer + bon) − nilai retur yang diproses hari itu.** Transaksi yang dibatalkan tidak dihitung. Pelunasan bon **bukan** omzet, karena sudah dihitung saat barangnya dijual; pelunasan tampil terpisah sebagai uang masuk.
- Contoh: penjualan tunai Rp8 juta, bon baru Rp2 juta, retur Rp500 ribu, pelunasan Rp1 juta → omzet Rp9.500.000. Bon baru Rp2 juta dan pelunasan Rp1 juta ditulis di bawahnya.
- **Pembanding untuk hari yang masih berjalan memakai jam yang sama.** Kalau dibuka pukul 14.00, angkanya dibandingkan dengan kemarin sampai pukul 14.00, dan layar menulis "sampai 14.00". Tanpa ini, beranda selalu tampak turun di siang hari. Untuk tanggal yang sudah lewat, yang dibandingkan adalah satu hari penuh.

**B3. Laba kotor kalau harga modal belum diisi.** Sejak Tahap 3, barang masuk boleh disimpan tanpa harga beli, jadi sebagian penjualan bisa tidak punya harga modal.

- *Rekomendasi:* barang tanpa harga modal **tidak ikut dihitung** dalam laba, dan laporan menulis jelas "Rp1.250.000 penjualan belum ada harga modalnya" beserta daftar barangnya. Menganggap modalnya nol akan membuat laba terlihat terlalu besar.
- Harga modal yang dipakai adalah yang tercatat **saat barang dijual**, bukan harga modal hari ini. Mengisi harga beli belakangan tidak mengubah laba penjualan lama.
- Retur barang layak jual membatalkan labanya. Retur barang rusak dihitung sebagai rugi sebesar nilai yang dikembalikan, karena barangnya tidak bisa dijual lagi.
- Contoh: jual 10 botol Rp38.000 bermodal Rp30.000 → laba Rp80.000. Satu botol diretur layak jual → Rp72.000. Kalau botol itu rusak → Rp42.000.

**B4. Apa yang dilihat Admin pusat.** PRD memberi Admin semua laporan kecuali laba, dan harga modal hanya untuk Owner.

- *Rekomendasi:* Admin mendapat beranda omzet yang sama dengan Owner. Laba, harga modal, dan nilai stok menurut modal **tidak dikirim server** ke Admin, termasuk di Excel. Di laporan nilai stok, Admin melihat jumlah dan nilai menurut harga jual eceran.

**B5. Laporan untuk staf cabang.** Matriks PRD memberi staf laporan lokasinya sendiri, tetapi staf tidak memakai aplikasi Manajemen dan desain Kasir tidak punya menu Laporan.

- *Rekomendasi:* tidak membuat layar laporan di Kasir pada tahap ini. Staf cabang sudah punya daftar transaksi hari ini dan ringkasan tutup kas. Kalau setelah uji coba cabang ternyata dibutuhkan, layarnya ditambahkan kemudian.

## C. Rencana

### C1. Layar Manajemen

1. **Beranda** (desain §5.2), untuk tanggal yang dipilih (Hari ini · Kemarin · pilih tanggal):
   - Omzet besar 40 pt, naik/turun dari kemarin dan dari hari yang sama minggu lalu, jumlah transaksi, bon baru, dan pelunasan masuk.
   - Per cabang: omzet, naik/turun dari kemarin, batang satu warna, urut dari terbesar, dan status kas: sudah tutup, belum tutup, belum buka, atau selisih di atas ambang. Cabang dengan beberapa komputer dianggap sudah tutup hanya kalau semua kasnya tutup.
   - Di bawahnya: menunggu persetujuan, total piutang, dan barang hampir kedaluwarsa. Masing-masing membuka layarnya.
   - Diperbarui dengan tarik ke bawah dan saat aplikasi dibuka kembali.
2. **Detail cabang:** penjualan per jam, metode bayar (tunai/transfer/bon), produk terlaris hari itu, dan ringkasan tutup kas per komputer.
3. **Persetujuan:** ditambah tab **Riwayat** (siapa memutuskan, kapan, catatan) dan catatan opsional saat menyetujui; sekarang catatan hanya ada saat menolak. Notifikasi yang diketuk membuka tab ini.
4. **Laporan** (desain §5.4): pilih jenis, filter periode · lokasi · kategori, ringkasan angka, grafik sederhana, tabel, tombol **Ekspor Excel**.
5. **Navigasi HP:** Beranda · Persetujuan · Laporan · Data · Akun, sesuai desain. Menu **Stok** yang ditambahkan di Tahap 3 pindah ke dalam Data di HP supaya bilah bawah tetap lima. Di Mac, Stok tetap di sidebar.

### C2. Daftar laporan

| Laporan | Isi | Grafik | Siapa |
| --- | --- | --- | --- |
| Penjualan | Omzet, transaksi, rata-rata per transaksi, metode bayar; per hari dan per cabang | Garis per hari, batang per cabang | Owner, Admin |
| Produk & kategori | Jumlah terjual (satuan dasar), omzet, retur; urut terlaris | Batang 10 teratas | Owner, Admin |
| Laba kotor | Omzet, modal, laba, persen laba; per hari, cabang, produk; bagian tanpa harga modal | Garis per hari | **Owner** |
| Piutang | Total, per cabang, umur bon (0–30, 31–60, 61–90, > 90 hari), per pelanggan | Batang umur | Owner, Admin |
| Tutup kas | Modal, seharusnya, dihitung, selisih per hari per komputer | – | Owner, Admin |
| Mutasi stok | Semua keluar-masuk barang: waktu, jenis, jumlah, saldo, dokumen, petugas | – | Owner, Admin |
| Nilai stok | Jumlah dan nilai per lokasi **saat ini**; barang rusak dan dalam perjalanan dipisah | Batang per lokasi | Owner (modal), Admin (harga eceran) |
| Hampir kedaluwarsa | Batch per lokasi, sisa hari, jumlah | – | Owner, Admin |

Pengelompokan kategori memakai kategori produk saat ini, karena kategori lama tidak dicatat di transaksi. Nilai stok untuk tanggal lampau tidak disediakan, karena riwayat harga modal tidak disimpan per tanggal.

### C3. Server

- **Rumus di satu tempat:** `app/Services/Laporan/` berisi `OmzetService` (dipakai beranda dan laporan), `LabaService`, dan satu kelas per laporan. Tabel ringkasan harian **tidak** dibuat; angka dihitung langsung dari transaksi supaya selalu cocok. Untuk ±1.000 transaksi/hari ini diperkirakan cukup dengan indeks yang tepat, dan saya ukur dengan data tiruan setahun sebelum PR dibuka. Target saya beranda < 1 detik.
- **Migrasi:** tabel `token_push` (perangkat, pengguna, token, platform) dan indeks tanggal pada `transaksi`, `retur`, `pelunasan`, `mutasi_stok`. Tidak ada kolom lama yang diubah.

| Endpoint (`/api/v1`) | Isi | Hak |
| --- | --- | --- |
| `GET /beranda?tanggal=` | Omzet, pembanding, per cabang, status kas, tiga angka bawah | `beranda.lihat` (Owner, Admin) |
| `GET /beranda/cabang/{lokasi}?tanggal=` | Detail cabang | `beranda.lihat` |
| `GET /laporan/{jenis}?dari=&sampai=&lokasi=&kategori=` | Ringkasan, data grafik, tabel berhalaman | `laporan.lihat` (Owner, Admin); laba memakai `hpp.lihat` (Owner) |
| `GET /laporan/{jenis}/ekspor` | Berkas `.xlsx` dengan filter yang sama | Sama dengan laporannya |
| `PUT /perangkat/token-push` | Daftarkan HP untuk notifikasi | `persetujuan.lihat`, hanya perangkat Manajemen |
| `GET /persetujuan?status=riwayat` | Keputusan yang sudah lewat | `persetujuan.lihat` |

- **Excel** dibuat di server dengan `openspout`, yang sudah dipakai untuk impor. Angka tetap berupa angka supaya bisa dijumlahkan. Mac membuka dialog simpan; HP membuka lembar bagikan (WhatsApp, Files, email).
- **Grafik** digambar sendiri dengan komponen kecil di `packages/core` (garis dan batang), tanpa pustaka tambahan.

### C4. Notifikasi

- **Kapan dan ke siapa:** permintaan harga cabang dan izin bon → Owner. Retur yang perlu persetujuan → Owner dan Admin. Aturannya mengikuti hak memutuskan yang sudah ada.
- **Isi**, contohnya: "Caruban minta ubah harga Decis → Rp36.000", "Ngawi minta izin bon Rp250.000 untuk Pak Warno". Isi ini bisa terbaca di layar kunci HP.
- **Tidak boleh mengganggu kasir:** notifikasi dikirim lewat antrean setelah permintaan tersimpan. Kalau Google sedang gangguan, permintaan tetap masuk dan tab Persetujuan tetap menampilkannya. Sebelum mengirim, server memeriksa bahwa permintaan masih menunggu.
- HP berhenti menerima notifikasi begitu akunnya keluar, dinonaktifkan, atau perangkatnya dicabut.
- Server perlu satu proses antrean yang selalu jalan (`queue:work`). Kunci rahasia Firebase hanya disimpan di server, tidak masuk repo.
- Pustaka: `kreait/laravel-firebase` di server (versi 7.3 mendukung Laravel 13 dan PHP 8.3) dan `firebase_messaging` di aplikasi. HP Android perlu layanan Google Play.

### C5. Aturan hitung

- **Omzet cabang per hari** = Σ `transaksi.total` berstatus selesai (tanggal transaksi) − Σ `retur.nilai` berstatus selesai (tanggal diproses, cabang tempat retur). Hari = 00.00–24.00 WIB. Retur atas penjualan hari lain bisa membuat omzet cabang yang sepi menjadi negatif; angkanya ditampilkan apa adanya.
- **Naik/turun** = (hari ini − pembanding) ÷ pembanding, dibulatkan ke persen terdekat. Kalau pembandingnya nol atau negatif, tampil "–", bukan persen.
- **Bon baru** = Σ `transaksi.bon` hari itu.
- **Laba** per baris = subtotal − jumlah dasar × harga modal saat dijual, dibulatkan ke rupiah. Retur layak jual mengurangi laba sebesar nilai retur − modalnya; retur rusak mengurangi sebesar nilai retur.
- **Pengaturan baru** yang bisa diubah Owner: `laporan_maks_hari` (366, periode terpanjang sekali buka) dan `beranda_terlaris_jumlah` (10). Ambang selisih kas dan batas hampir kedaluwarsa memakai pengaturan yang sudah ada.

### C6. Urutan kerja (±6 commit, branch `tahap-5-manajemen` dari `main`)

1. **Server beranda:** migrasi, hak + matriks test, `OmzetService`, beranda, detail cabang. Data demo ditambah supaya ada kemarin dan minggu lalu.
2. **Server laporan + Excel:** delapan laporan, `LabaService`, ekspor, uji kecepatan dengan data setahun.
3. **Server notifikasi:** token push, antrean, riwayat persetujuan. Test memakai pengirim palsu.
4. **Aplikasi: Beranda, detail cabang, navigasi**, komponen grafik di `packages/core`.
5. **Aplikasi: Laporan, Excel, Riwayat persetujuan, penerimaan notifikasi.**
6. **Dokumentasi:** `keputusan.md` K-501.., README (Firebase, `queue:work`), daftar centang uji Tahap 5.

Test terpenting: angka beranda = laporan = Excel untuk data yang sama; jumlah semua cabang = total; void, retur beda hari, retur rusak, dan bon terhitung benar; Admin tidak pernah menerima laba atau harga modal; gagal kirim notifikasi tidak menggagalkan permintaan kasir.

### C7. Yang saya butuhkan dari dias

- **Proyek Firebase** (gratis) dengan akun Google dias. Langkahnya saya tuliskan saat sampai di commit 3; bagian lain tidak menunggu ini.
- **HP Android** untuk uji notifikasi, dan akun Apple berbayar kalau iPhone ikut (B1).
- Notifikasi di HP sungguhan tidak bisa saya uji sendiri. Tampilan saya periksa di Mac dan simulator.

## D. Di luar Tahap 5, tetapi perlu diketahui

- **Server masih berjalan di Mac dias.** Owner baru bisa membuka beranda dari rumah setiap malam setelah server ada di internet dengan `https`. Untuk menguji Tahap 5, HP dan Mac cukup di Wi-Fi yang sama. Saran saya, sewa VPS dan pasang servernya sebelum uji coba cabang di Tahap 6.
- **Aplikasi Manajemen tetap masuk selama 30 hari** tanpa meminta PIN lagi, padahal nanti menampilkan omzet dan laba. Face ID/sidik jari (usulan PRD §7.1) belum dibuat dan tidak termasuk rencana ini. Kalau mau, bisa saya tambahkan sebagai commit kecil.
- **Belum diputuskan dari Tahap 4:** transaksi yang tersangkut "sedang diproses" kalau server mati mendadak. Kasir sudah diingatkan setelah 2 menit, tetapi penjualannya tidak selesai sendiri. Sebaiknya diputuskan sebelum uji coba cabang.
- **Masih menunggu uji dias:** printer dan laci asli, PDA SEUIC, dan persetujuan dari HP.

Rujukan B1: [batas akun Apple gratis (Apple)](https://developer.apple.com/help/account/basics/about-your-developer-account) · [gratis vs berbayar, termasuk push dan harga](https://flaviocopes.com/apple-developer-free-vs-paid/) · [Firebase di Flutter](https://firebase.google.com/docs/cloud-messaging/flutter/get-started.md) · [harga Firebase](https://firebase.google.com/pricing) · [kreait/laravel-firebase](https://packagist.org/packages/kreait/laravel-firebase)
