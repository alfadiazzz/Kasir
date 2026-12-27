# PRD — Sistem Kasir & Stok "Tani 99"

Versi 1.0 · 16 Desember 2026 · Pemilik produk: Muhammad Syahrial Alfadiaz

> Keterangan tanda: **[keputusan]** = diputuskan pemilik dalam sesi konsultasi. **[usulan]** = keputusan perancang yang boleh diubah, biasanya lewat pengaturan.

---

## 1. Latar belakang

Tani 99 adalah usaha keluarga yang menjual **pestisida dan perlengkapan pertanian**. Saat ini ada **5 cabang** dan **1 gudang pusat**, dan jumlah cabangnya akan terus bertambah.

Masalah saat ini:
- Kasir yang dipakai **lambat**.
- Fiturnya hanya kasir dan stok. Tidak ada yang membantu urusan sehari-hari seperti bon petani, harga langganan, kedaluwarsa, atau selisih stok.
- Stok di sistem **sering tidak sama** dengan stok fisik di rak.

Pernah dibuat versi lama (Laravel 13 + dua file HTML, server di satu laptop lewat `php artisan serve`). Versi itu **tidak dilanjutkan** karena terlalu banyak yang perlu direvisi. Ide yang tetap dipakai dari versi lama: login PIN, pemisahan hak per peran, stok per lokasi, dan PDA SEUIC untuk barang masuk.

## 2. Tujuan

1. **Kasir cepat.** Alur "scan, scan, bayar" untuk pelanggan umum selesai di bawah 30 detik untuk 5 barang. Scan barcode sampai barang masuk keranjang di bawah 300 ms.
2. **Stok cepat diperbarui dan akurat lewat PDA.** Barang masuk, kiriman antar lokasi, dan stok opname semuanya dikerjakan dengan scan.
3. **Satu data pusat untuk semua cabang**, sehingga menambah cabang baru cukup lewat pengaturan, tanpa instalasi server baru.
4. **Owner bisa memantau omzet tiap cabang dari HP setiap malam.**
5. Mendukung kebiasaan toko tani: **satuan bertingkat dan curah, harga langganan, bon, kedaluwarsa, poin pelanggan.**

## 3. Bukan tujuan (versi 1)

- Mode offline penuh. **[keputusan]** Internet di semua cabang stabil.
- CCTV, animasi penyemangat, atau confetti dari versi lama.
- Penukaran poin dengan hadiah. Versi 1 hanya **mengumpulkan** poin; katalog dan penukaran hadiah masuk versi 2. **[keputusan]**
- Pembayaran QRIS atau kartu. **[keputusan]** Pembayaran hanya tunai, transfer, dan bon.
- PPN. **[keputusan]** Toko tidak memungut PPN.
- Akuntansi lengkap (jurnal, neraca) dan pembelian ke supplier dalam bentuk PO atau utang dagang.
- Timbangan digital yang tersambung ke aplikasi (bisa ditambahkan nanti, lihat §12).
- Aplikasi untuk pelanggan.

## 4. Anti-tujuan (dianggap gagal walaupun "jalan")

- Kasir lebih lambat dari sistem yang lama, misalnya karena harus mengklik banyak menu untuk transaksi biasa.
- Stok bisa berubah tanpa jejak (siapa, kapan, alasan apa).
- Kasir bisa mengubah harga atau memberi diskon sendiri tanpa persetujuan owner.
- Satu cabang bisa melihat atau mengubah data cabang lain.
- Uang di laci tidak bisa dicocokkan dengan catatan sistem.

## 5. Pengguna & perangkat **[keputusan]**

| Peran | Perangkat | Lokasi |
|---|---|---|
| **Owner** | HP (iPhone & Android) | Semua lokasi |
| **Admin pusat** | Mac, HP | Semua lokasi |
| **Staf operasional** (merangkap kasir, kepala cabang, dan petugas gudang) | Komputer Windows + scanner barcode USB + printer struk thermal + laci uang; PDA SEUIC (Android) | Terikat ke **satu lokasi**: gudang pusat atau satu cabang |

Cabang hanya berisi staf operasional. Tidak ada peran kepala cabang tersendiri. **[keputusan]**

### Matriks hak akses

| Fitur | Owner | Admin pusat | Staf cabang | Staf pusat |
|---|---|---|---|---|
| Transaksi penjualan, bon, pelunasan | – | – | ✅ | ✅ \* |
| Daftarkan/ubah pelanggan | ✅ | ✅ | ✅ (tambah & ubah kontak) | ✅ \* (tambah & ubah kontak) |
| Tutup kas | lihat | lihat | ✅ | ✅ \* |
| Retur | setujui (lihat §7.7) | setujui | ajukan | ajukan \* |
| Barang masuk dari supplier | lihat | lihat | – | ✅ |
| Kirim barang ke cabang | lihat | ✅ (buat permintaan) | minta barang | ✅ |
| Setujui permintaan barang cabang | lihat | ✅ | – | ✅ \* (dari Kasir) |
| Terima kiriman | lihat | lihat | ✅ | ✅ (retur ke pusat) |
| Stok opname | setujui selisih (K-601) | setujui selisih | ✅ | ✅ |
| Katalog produk, satuan, barcode | ✅ | ✅ | – | tambah produk baru (draft) |
| Harga pusat & harga langganan | ✅ | ✅ | – | – |
| Ajukan perubahan harga cabang | – | – | ✅ | ✅ \* |
| Setujui perubahan harga cabang | ✅ | – | – | – |
| Harga modal & laba | ✅ | – **[usulan]** | – | – |
| Batas bon, aturan poin, akun, lokasi | ✅ | – | – | – |
| Laporan | semua | semua kecuali laba | lokasinya sendiri, tanpa laba | lokasinya sendiri |

\* Hanya selama Toko Pusat aktif (§7.2). Staf pusat merangkap gudang dan toko dengan satu akun; menyetujui permintaan cabang hanya dari komputer Kasir, tidak dari PDA. **[keputusan 27 Des 2026]**

## 6. Aplikasi yang dibangun

**[keputusan]** Pendekatan B: server + aplikasi terpisah per perangkat.

| Aplikasi | Platform | Pengguna |
|---|---|---|
| **Tani 99 Kasir** | Windows | Staf operasional di cabang dan di Toko Pusat |
| **Tani 99 Gudang** | Android (PDA SEUIC), juga bisa di HP Android biasa dengan kamera | Staf operasional (cabang & gudang pusat) |
| **Tani 99 Manajemen** | iOS, Android, macOS | Owner, admin pusat |
| **Server API** | VPS Indonesia | Semua aplikasi |

## 7. Kebutuhan fungsional

### 7.1 Akun & login
- Login dengan **PIN 6 digit**. PIN unik di antara semua akun, sehingga akun dikenali dari PIN-nya.
- Komputer kasir dan PDA didaftarkan sekali ke satu lokasi oleh owner/admin (**pendaftaran perangkat**), setelah itu staf cukup memasukkan PIN. **[usulan]**
- Aplikasi Manajemen memakai PIN + perangkat terdaftar. Biometrik (Face ID / sidik jari) boleh dipakai setelah login pertama. **[usulan]**
- Kalau PIN salah 5 kali, perangkat terkunci 1 menit.
- Owner mengelola akun: tambah, nonaktifkan, reset PIN, dan atur lokasi.
- Setiap aksi penting dicatat di **log aktivitas** (siapa, kapan, perangkat, lokasi, data sebelum dan sesudah).

### 7.2 Lokasi
- Jenis lokasi: **Gudang pusat** (satu) dan **Cabang** (banyak).
- Owner bisa menambah cabang baru dari aplikasi Manajemen. Cabang baru mulai dengan stok 0.
- **Toko Pusat. [keputusan 27 Des 2026]** Owner bisa mengaktifkan "Melayani penjualan" di gudang pusat dan mengisi nama tokonya. Komputer kasir lalu bisa didaftarkan ke gudang pusat; penjualannya **langsung memotong stok gudang pusat** (satu stok, FEFO, mutasi seperti biasa). Kas, bon, retur, dan laporannya tercatat atas nama toko itu.
- **Jatah cabang dikunci. [keputusan 27 Des 2026]** Barang yang sudah disetujui untuk cabang tetapi belum dikirim tidak bisa dijual di Toko Pusat.

### 7.3 Katalog produk
- Data produk: nama, merek, kategori (misalnya Insektisida, Fungisida, Herbisida, Pupuk, Benih, Alat), bahan aktif *(opsional)*, foto *(opsional)*, status aktif.
- **Satuan bertingkat:** satu **satuan dasar** (misalnya botol, kg, liter) dan satuan lain dengan faktor konversi (misalnya dus = 12 botol, sak = 50 kg). **Stok selalu disimpan dalam satuan dasar.**
- Setiap satuan bisa punya barcode sendiri dan harga sendiri.
- **Produk curah:** ditandai "dijual curah". Kasir memasukkan jumlah desimal (misalnya 2,5 kg). Jumlah dibulatkan ke 3 angka desimal.
- Produk tanpa barcode pabrik diberi **kode internal** yang bisa dicetak sebagai label barcode. Pencetakan label masuk versi 1, dari aplikasi Kasir ke printer thermal. **[usulan]**
- Barcode EAN-13 dengan digit cek yang salah ditolak.
- Produk tidak bisa dihapus kalau sudah punya riwayat; produk seperti itu cukup **dinonaktifkan**.
- Impor katalog awal dari file Excel/CSV, dan stok awal per lokasi juga lewat CSV. **[usulan]**

### 7.4 Harga
- **Harga pusat** ditetapkan owner/admin per produk per satuan, dengan tiga tingkat: **Eceran** (default), **Langganan**, dan **Grosir/Kios**. Tingkat yang dikosongkan otomatis memakai harga Eceran.
- Pelanggan punya tingkat harga. Saat kasir memilih pelanggan, harga di keranjang langsung menyesuaikan.
- **Perubahan harga cabang** (**[keputusan]**):
  1. Staf cabang mengajukan dari aplikasi Kasir: produk, satuan, tingkat harga, harga baru, alasan, dan masa berlaku (permanen, atau sampai tanggal tertentu).
  2. Owner menerima notifikasi di HP, lalu **Setujui / Tolak** (bisa disertai catatan).
  3. Jika disetujui, harga cabang itu berlaku sejak saat disetujui. Cabang lain tidak terpengaruh.
  4. Harga cabang dengan masa berlaku otomatis kembali ke harga pusat setelah tanggalnya lewat.
- Kasir **tidak bisa** mengubah harga atau memberi diskon manual di layar transaksi. **[keputusan]**
- **Harga modal (HPP)** dicatat saat barang masuk dari supplier di gudang pusat. Rumus HPP adalah **rata-rata tertimbang** per produk, berlaku untuk semua lokasi. **[usulan]**

### 7.5 Pelanggan & poin
- Data pelanggan berlaku di semua cabang: nama, nomor HP (unik, opsional untuk pelanggan tanpa HP), alamat/desa, tingkat harga, catatan, batas bon.
- Pencarian dengan nama atau nomor HP. Pendaftaran cepat dari layar kasir hanya mewajibkan nama, dan nomor HP sangat disarankan.
- Profil pelanggan memuat riwayat belanja (semua cabang), sisa bon, dan saldo poin.
- Pelanggan default adalah **"Umum"**, tanpa poin dan tanpa bon.
- **Poin (versi 1, mengumpulkan saja):**
  - Aturan diatur owner: **1 poin per Rp10.000** belanja. **[usulan, bisa diatur]**
  - Poin hanya didapat dari nilai yang **sudah dibayar**. Untuk transaksi bon, poin diberikan saat pelunasan, sebanding dengan jumlah yang dilunasi. **[usulan]**
  - Retur mengurangi poin dari transaksi asal.
  - Semua perubahan poin tercatat di riwayat poin, sehingga versi 2 (tukar hadiah) tinggal menambahkan "pengurangan poin".

### 7.6 Transaksi penjualan (aplikasi Kasir)
- Barang bisa masuk ke keranjang dengan **scan barcode** (scanner USB) atau dengan mengetik nama/kode lalu Enter. Scan berulang menambah jumlah barang yang sama.
- Satuan barang yang di-scan mengikuti barcode-nya: barcode dus berarti 1 dus. Satuan bisa diganti di baris keranjang.
- Produk curah membuka input jumlah desimal.
- Semua aksi bisa dikerjakan **tanpa mouse** (lihat desain.md §Pintasan).
- Kasir bisa **menahan transaksi** lalu membukanya lagi, untuk melayani pelanggan lain dulu. **[usulan]**
- Stok dicek saat transaksi disimpan. Penjualan ditolak kalau stok tidak cukup, dan kasir diberi tahu barang mana yang kurang.
- **Pembayaran** (**[keputusan]**):
  - **Tunai**: masukkan uang diterima, kembalian dihitung otomatis, ada tombol cepat untuk nominal umum.
  - **Transfer**: pilih rekening tujuan (diatur owner), dengan catatan referensi opsional. Kasir mengonfirmasi dana sudah masuk.
  - **Bon**: hanya untuk pelanggan terdaftar (bukan "Umum"). Bisa sebagian dibayar di muka (DP) dan sisanya menjadi bon. Ditolak kalau melewati **batas bon** pelanggan; owner bisa mengizinkan dari HP (persetujuan seperti perubahan harga). **[usulan]**
  - Pembayaran **campuran** (misalnya sebagian tunai, sebagian transfer) diperbolehkan. **[usulan]**
- **Kedaluwarsa:** stok keluar otomatis diambil dari batch dengan tanggal kedaluwarsa paling dekat (FEFO). Kalau barang di keranjang punya batch yang tinggal < 30 hari, muncul tanda peringatan. Batch yang sudah lewat kedaluwarsa tidak bisa dijual. **[usulan]**
- **Struk:** dicetak langsung ke printer thermal 58 mm atau 80 mm (bisa diatur per komputer), dan laci uang terbuka otomatis untuk pembayaran tunai. Isi struk: nama toko, cabang, alamat, no. transaksi, tanggal & jam, kasir, pelanggan, daftar barang (nama, jumlah, satuan, harga, subtotal), total, pembayaran, kembalian, sisa bon (kalau ada), poin didapat & saldo poin, dan catatan kaki. Struk bisa dicetak ulang.
- **Batalkan transaksi** yang sudah tersimpan (void) hanya boleh di hari yang sama dan perlu PIN admin atau owner. Stok dan poin dikembalikan. **[usulan]**
- Nomor transaksi: `T99-<kode cabang>-<YYMMDD>-<urut>`.

### 7.7 Bon & pelunasan
- Daftar bon per pelanggan berisi transaksi, tanggal, jumlah, sudah dibayar, dan sisa.
- **Pelunasan** bisa dilakukan di cabang mana pun, sebagian atau penuh, dengan tunai atau transfer. Pelunasan dialokasikan ke bon tertua lebih dulu. Ada struk pelunasan.
- Laporan **bon terlama** dan **total piutang per cabang** tersedia di Manajemen, untuk menagih saat musim panen.

### 7.8 Retur **[keputusan: bisa, dengan syarat]**
Syarat default **[usulan, bisa diatur owner]**:
- Paling lambat **7 hari** setelah pembelian, dengan **struk/no. transaksi**, di **cabang tempat membeli**.
- Kemasan masih **tersegel** (kasir mencentang konfirmasi).
- Pengembalian berupa **uang** (tunai/transfer) atau **pengurangan bon** kalau transaksi asal dibayar dengan bon. Tukar barang dicatat sebagai retur + transaksi baru.
- Retur di bawah Rp500.000 langsung diproses kasir. Retur di atas itu perlu persetujuan admin atau owner dari HP.
- Barang retur yang tersegel kembali menjadi stok cabang. Barang rusak dicatat sebagai **stok rusak** dan tidak bisa dijual.

### 7.9 Tutup kas harian **[keputusan]**
- **Buka kas** di awal hari: isi modal awal laci.
- **Tutup kas** di akhir hari: hitung uang fisik (input per pecahan atau total), lalu sistem menampilkan **uang seharusnya** = modal awal + penjualan tunai + pelunasan tunai − retur tunai − pengeluaran kas, beserta **selisihnya**.
- Pengeluaran kas kecil (misalnya beli plastik atau bensin) dicatat dengan keterangan. **[usulan]**
- Ringkasan tutup kas terkirim ke Manajemen. Selisih di atas Rp10.000 ditandai merah. **[usulan]**
- Transaksi baru tidak bisa dibuat sebelum kas dibuka. Satu kas per komputer kasir per hari.

### 7.10 Stok & gudang (aplikasi Gudang di PDA)
Semua perubahan stok tercatat sebagai **mutasi** (jenis, jumlah, lokasi, batch, pengguna, waktu, referensi dokumen). Stok tidak pernah diubah langsung tanpa dokumen.

**a. Barang masuk dari supplier (gudang pusat)**
- Pilih/isi supplier dan no. faktur, scan barang, isi jumlah (dalam satuan yang di-scan), **tanggal kedaluwarsa**, dan harga beli per satuan, lalu Simpan. Semua baris disimpan sekaligus (atomik).
- Barcode yang belum terdaftar bisa dibuat sebagai **produk draft** (nama + satuan dasar) atau dihubungkan ke produk yang sudah ada. Produk draft baru bisa dijual setelah admin melengkapi harganya.

**b. Kirim barang pusat ke cabang**
- Cabang bisa membuat **permintaan barang** (opsional). Selama Toko Pusat aktif, permintaan **masuk ke Toko Pusat dulu**: disetujui (jumlah tiap barang bisa diubah, 0 = tidak diberikan) atau ditolak dengan alasan, oleh staf pusat di Kasir atau Admin. Baru setelah disetujui permintaan muncul di PDA gudang. Gudang bisa mengembalikannya dengan catatan. Selama Toko Pusat belum aktif, permintaan langsung ke gudang. **[keputusan 27 Des 2026]**
- Admin atau gudang pusat membuat **surat jalan**: tujuan cabang, scan barang, jumlah. Batch dipilih otomatis secara FEFO.
- Saat dikirim, stok pusat berkurang dan barang berstatus **dalam perjalanan**.
- Surat jalan bisa dicetak atau dilihat sebagai daftar di PDA cabang.

**c. Terima kiriman (cabang)**
- Pilih surat jalan yang masuk, scan barang yang datang, lalu sistem membandingkan dengan surat jalan.
- **Selisih** (kurang, lebih, rusak) dicatat dengan alasan. Stok cabang bertambah sebesar jumlah yang benar-benar diterima, dan selisih diteruskan ke admin pusat.
- Cabang juga bisa **mengirim balik** barang ke pusat (misalnya barang mendekati kedaluwarsa) dengan alur yang sama.

**d. Stok opname**
- Buat sesi opname dari PDA: semua barang, per kategori, atau barang pilihan (hanya yang di-scan). Satu sesi berjalan per lokasi; beberapa PDA boleh menghitung bersama. Scan barang, isi jumlah fisik dan rusak (per tanggal kedaluwarsa). Selama menghitung, stok tercatat tidak ditampilkan (K-602).
- Barang yang tercatat tetapi belum dihitung harus dijawab "Hitung sekarang" atau "Memang tidak ada" sebelum sesi ditutup (K-603).
- Setelah sesi ditutup, sistem menampilkan **selisih** per barang, dan staf memilih alasannya. Nilai rupiah hanya tampil di Manajemen.
- Penyesuaian stok baru berlaku setelah **disetujui admin pusat atau owner** (K-601), yang juga bisa mengembalikan barang tertentu untuk dihitung ulang. Selama sesi opname berjalan, penjualan tetap boleh, dan perhitungan selisih memakai stok pada saat barang dihitung.

**e. Cek stok & kedaluwarsa**
- Scan barang untuk melihat stok di lokasi ini dan di semua lokasi lain, beserta batch dan tanggal kedaluwarsa.
- Daftar **hampir kedaluwarsa** (≤ 90 hari, bisa diatur) dan **stok menipis** (di bawah stok minimum per produk per lokasi).

### 7.11 Manajemen (owner & admin)
- **Beranda owner (dibuka setiap malam):** omzet hari ini semua cabang dan per cabang, perbandingan dengan kemarin dan dengan hari yang sama minggu lalu, jumlah transaksi, status tutup kas (sudah atau belum, beserta selisih), dan jumlah persetujuan yang menunggu.
- **Persetujuan:** perubahan harga cabang, bon melebihi batas, retur besar, selisih opname (admin atau owner; notifikasinya hanya ke admin). Notifikasi push ke HP.
- **Laporan:** penjualan per periode, per cabang, per produk, per kategori; produk terlaris; **laba kotor** (owner saja); piutang/bon; mutasi stok; nilai stok per lokasi; selisih opname; hampir kedaluwarsa; tutup kas. Bisa diekspor ke Excel.
- Kelola katalog, harga, pelanggan, lokasi, akun, rekening transfer, dan pengaturan (aturan poin, syarat retur, ambang peringatan).

## 8. Kebutuhan non-fungsional
- **Kecepatan:** scan sampai barang muncul di keranjang < 300 ms (pencarian produk dari cache lokal katalog di aplikasi Kasir, disinkronkan dari server). Simpan transaksi < 1 detik dengan koneksi normal.
- **Koneksi putus singkat:** aplikasi menampilkan tanda "Koneksi terputus". Keranjang yang sedang diisi tidak hilang, dan penyimpanan dicoba ulang otomatis. Pengiriman transaksi harus **idempoten** (kunci unik dari klien) supaya tidak tercatat dua kali. Tidak ada mode offline penuh.
- **Konsistensi stok:** pengurangan stok dan pencatatan transaksi terjadi dalam satu transaksi database. Stok tidak boleh negatif.
- **Skala:** dirancang untuk ±20 cabang, ±10.000 produk, ±1.000 transaksi/hari total tanpa perubahan arsitektur.
- **Keamanan:** HTTPS; token per perangkat; PIN disimpan sebagai hash; hak akses dicek di server, bukan di aplikasi; data cabang dibatasi di server.
- **Cadangan:** backup database harian otomatis, disimpan 30 hari di lokasi terpisah dari VPS.
- **Pembaruan aplikasi:** aplikasi Kasir dan Gudang memeriksa versi baru saat dibuka. Kalau server mewajibkan versi minimum, aplikasi lama diminta memperbarui.
- **Bahasa:** Bahasa Indonesia. Format Rupiah `Rp1.250.000`, desimal dengan koma.
- **Zona waktu:** Asia/Jakarta (WIB) untuk semua laporan harian.

## 9. Data utama (gambaran)
`lokasi`, `pengguna`, `perangkat`, `produk`, `kategori`, `satuan_produk` (faktor, barcode, harga per tingkat), `harga_cabang` (+ masa berlaku), `permintaan_harga`, `batch_stok` (produk, lokasi, tgl kedaluwarsa, jumlah), `mutasi_stok`, `supplier`, `penerimaan` (+ baris), `surat_jalan` (+ baris, status), `opname` (+ baris), `pelanggan`, `poin_riwayat`, `transaksi` (+ baris, + pembayaran), `bon` / `pelunasan` (+ alokasi), `retur` (+ baris), `sesi_kas` (+ pengeluaran), `persetujuan`, `log_aktivitas`, `pengaturan`.

## 10. Tolok ukur keberhasilan
- Waktu rata-rata transaksi di kasir turun dibandingkan sistem lama (diukur 2 minggu pertama).
- Selisih stok opname per bulan menurun dari bulan ke bulan.
- Owner membuka beranda omzet di HP setiap hari tanpa perlu menelepon cabang.
- Menambah cabang baru selesai dalam < 1 jam (buat lokasi + daftarkan perangkat + impor stok awal).

## 11. Tahapan rilis **[usulan]**
1. **Fondasi:** server, akun & perangkat, lokasi, katalog & satuan, harga, impor CSV.
2. **Kasir:** transaksi, pelanggan, pembayaran tunai/transfer, struk & laci, buka/tutup kas.
3. **Gudang:** barang masuk, surat jalan, terima kiriman, kedaluwarsa (FEFO), cek stok.
4. **Bon, retur, poin.**
5. **Manajemen:** beranda owner, persetujuan + notifikasi, laporan.
6. **Stok opname** + uji coba di 1 cabang, lalu diluncurkan ke 5 cabang.

## 12. Versi berikutnya (di luar versi 1)
Tukar poin dengan hadiah (katalog hadiah), timbangan digital, QRIS, pesan WhatsApp untuk pengingat bon dan struk digital, transfer antar cabang (cabang ke cabang langsung).

## 13. Pertanyaan terbuka
- Jumlah produk dan apakah sebagian besar sudah punya barcode pabrik. Ini memengaruhi seberapa banyak label internal yang harus dicetak.
- Merek/model printer struk, laci uang, dan scanner yang sudah dimiliki tiap cabang.
- Angka-angka bertanda **[usulan]** (poin per Rp10.000, retur 7 hari, ambang Rp500.000, peringatan 30/90 hari) dipastikan owner sebelum peluncuran. Semuanya bisa diatur di Pengaturan.
