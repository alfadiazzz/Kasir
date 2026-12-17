# Rencana Tahap 2 (Kasir jualan) — Tani 99

17 Des 2026 · @dias · Status: **disetujui pemilik 17 Des 2026** (termasuk rekomendasi B1, B2, B3, dan B4)

Sumber: `docs/prd.md`, `docs/desain.md`, `docs/keputusan.md` (K-001..K-004, K-101..K-123), `catatan.md` lokal, dan kode Tahap 1 di `github.com/alfadiazzz/Kasir` (main, commit 6e5ffca).

## A. Ringkasan dalam 10 butir

1. **Cakupan sesuai PRD §11 tahap 2:** transaksi, pelanggan, pembayaran tunai/transfer (termasuk campuran), struk & laci, buka/tutup kas. Ditambah yang ditunda dari Tahap 1: layar persetujuan harga cabang dan pengajuan harga dari Kasir (K-123), otorisasi PIN Owner/Admin di komputer kasir (K-104), cache katalog lokal untuk scan < 300 ms, dan pemeriksaan versi minimum aplikasi.
2. **Bon, retur, dan poin tetap di Tahap 4.** Tombol Bon di dialog Bayar, menu Bon & Retur, serta baris poin dan sisa bon di struk belum muncul. Skema disiapkan supaya Tahap 4 tinggal menambah, tanpa mengubah tabel Tahap 2.
3. **Kasir tetap "scan, scan, bayar".** Katalog (produk, satuan, barcode, harga final per tingkat untuk cabang itu, stok ringkas) disimpan di SQLite lokal (drift) dan dimuat ke memori, jadi pencarian barcode tidak menunggu server.
4. **Server tetap penentu harga dan stok.** Saat transaksi disimpan, server menghitung ulang harga (HargaService, K-116) dan mengecek stok semua baris sekaligus. Kalau harga sudah berubah, transaksi ditolak dan keranjang diperbarui sebelum pelanggan membayar.
5. **Satu transaksi database** untuk: nomor transaksi, baris, pengurangan stok FEFO lewat StokService, dan pembayaran. Kiriman transaksi wajib `Idempotency-Key` (K-112), jadi coba ulang saat koneksi putus tidak mencatat dua kali.
6. **Pelanggan berlaku di semua cabang**, dengan tingkat harga Eceran/Langganan/Grosir. Pelanggan "Umum" berarti transaksi tanpa pelanggan.
7. **Kas per komputer per hari.** Transaksi baru ditolak sebelum kas dibuka. Tutup kas menghitung uang seharusnya, selisih, dan rincian pecahan, lalu ringkasannya terlihat di Manajemen.
8. **Void hanya dengan PIN Owner/Admin** yang diketik di komputer kasir (otorisasi sekali pakai, bukan login). Stok kembali ke batch asalnya.
9. **Struk thermal 58/80 mm dan laci uang** lewat perintah ESC/POS ke printer yang terpasang di Windows. Lebar kertas, printer, laci, dan bunyi diatur per komputer.
10. **Dikerjakan TDD seperti Tahap 1:** test server di MySQL 8, unit/widget test Flutter, setiap commit memperbarui `catatan.md` lokal (tidak di-push) dan tanpa baris kontributor AI.

## B. Pertanyaan yang menghalangi

Empat hal ini mengubah apa yang dibangun. Rekomendasi saya ada di setiap butir, jadi cukup jawab "setuju" kalau cocok.

**B1. Siapa yang boleh memberi pelanggan tingkat Langganan/Grosir?** desain.md §3.4 menaruh pilihan tingkat harga di form Pelanggan baru (F5) di kasir. Tapi matriks PRD §5 hanya memberi staf hak "tambah & ubah kontak", dan anti-tujuan PRD §4 melarang kasir memberi diskon sendiri. Kalau staf bisa memilih Langganan, itu sama dengan memberi harga lebih murah tanpa owner.

- *Rekomendasi:* pelanggan yang didaftarkan staf selalu **Eceran**. Di form F5, tingkat tampil sebagai teks "Eceran" (bukan pilihan). Mengubah tingkat ke Langganan/Grosir hanya dari Manajemen oleh Owner/Admin, dan tercatat di log aktivitas.

**B2. Void setelah kas ditutup.** PRD §7.6: void hanya di hari yang sama dengan PIN admin/owner. Kalau transaksi tunai di-void setelah tutup kas, uang di laci yang sudah dihitung tidak lagi cocok dengan catatan.

- *Rekomendasi:* void hanya boleh **di hari yang sama dan selama sesi kas transaksi itu masih terbuka**. Sesudah tutup kas, koreksi lewat retur (Tahap 4).

**B3. Menekan Bayar saat koneksi terputus.** desain.md §6 berbunyi "transaksi akan dikirim otomatis saat tersambung" dan tombol Bayar tetap bisa ditekan. Tapi PRD §8 tidak memakai mode offline penuh, dan stok baru dicek saat server menyimpan. Kalau struk dicetak sebelum server menerima, pelanggan bisa pulang membawa barang yang ternyata stoknya kurang, dan uang laci tidak cocok.

- *Rekomendasi:* Bayar tetap bisa ditekan. Dialog menampilkan "Menunggu koneksi… mencoba ulang" dan aplikasi mengirim ulang otomatis dengan kunci yang sama. **Struk dicetak dan laci terbuka hanya setelah server menyimpan.** Kasir bisa menunggu atau membatalkan (keranjang tetap utuh). Untuk putus singkat (beberapa detik) kasir hampir tidak merasakan bedanya.

**B4. Cetak label kode internal dari Kasir, masuk Tahap 2?** PRD §7.3 memasukkan cetak label barcode kode internal ke versi 1, dari aplikasi Kasir ke printer thermal. Fitur ini belum dibuat di Tahap 1 dan tidak disebut di daftar Tahap 2, padahal modul printer baru dibuat sekarang.

- *Rekomendasi:* **masukkan ke Tahap 2** sebagai satu layar kecil di menu Stok: cari produk → pilih satuan → jumlah label → cetak (EAN-13 + nama + harga Eceran). Kalau tidak, saya tandai sebagai pekerjaan tersisa dan tidak dibuat sekarang.

**Membantu tapi tidak menghalangi:** merek/model printer struk, laci uang, dan scanner di salah satu cabang (PRD §13). Saya akan menguji dengan perintah ESC/POS umum; dengan model sebenarnya, pengujian di Windows bisa langsung memakai alatnya.

## C. Rencana Tahap 2

### C1. Area yang berubah

```
server/
├─ database/migrations/2026_12_17_*      ← pelanggan, rekening, sesi kas, transaksi, otorisasi, penomoran
├─ app/Services/  PelangganService · RekeningService · KasService · TransaksiService
│                 OtorisasiService · KatalogSinkronService · Penomoran
├─ app/Support/Hak.php                    ← hak baru (C3)
├─ config/tani99.php                      ← pengaturan baru (C8)
└─ tests/Feature/  PelangganTest · KasTest · TransaksiTest · VoidTest · KatalogSinkronTest …
packages/core/lib/src/
├─ model/   pelanggan, transaksi, kas, rekening, persetujuan
└─ komponen/ InputRupiah (sudah), BarisKeranjang, KartuPersetujuan, DialogPin (otorisasi)
apps/kasir/lib/
├─ data/        drift: katalog, stok ringkas, keranjang aktif, transaksi ditahan
├─ transaksi/   layar transaksi, saran, dialog bayar, pelanggan (F4/F5), tahan (F6)
├─ struk/       penyusun ESC/POS (Dart murni) + pencetak Windows (RAW spooler) + laci
├─ kas/  stok/  pengaturan/
└─ kerangka.dart  ← menu Kasir, Stok, Kas, Pengaturan aktif; Bon & Retur bertuliskan "Tahap 4"
apps/manajemen/lib/layar/
└─ persetujuan.dart · pelanggan.dart · rekening.dart · tutup_kas.dart
```

### C2. Skema tabel Tahap 2

Uang `BIGINT` Rupiah, jumlah `DECIMAL(15,3)`, waktu WIB (K-101). Semua tabel di bawah ditambah, tidak ada tabel Tahap 1 yang diubah kecuali `persetujuan.jenis` (enum diperluas di Tahap 4, bukan sekarang).

| Tabel | Kolom penting | Catatan |
| --- | --- | --- |
| `pelanggan` | nama, no_hp (unik, boleh kosong, disimpan ternormalisasi 08…), alamat, tingkat (eceran/langganan/grosir), catatan, aktif, didaftarkan_di (lokasi), dibuat_oleh | Berlaku semua cabang. Batas bon dan saldo poin ditambah di Tahap 4 |
| `rekening` | bank, nomor, atas_nama, aktif, urutan | Rekening tujuan transfer, diatur owner |
| `sesi_kas` | lokasi_id, perangkat_id, tanggal, dibuka_oleh, dibuka_pada, modal_awal, ditutup_oleh, ditutup_pada, uang_dihitung, rincian_pecahan (JSON), uang_seharusnya, selisih, catatan, status (buka/tutup) | Unik (perangkat_id, tanggal). Angka penutupan disimpan sebagai potret saat tutup |
| `pengeluaran_kas` | sesi_kas_id, jumlah, keterangan, pengguna_id, dibuat_pada | Hanya ditambah |
| `penomoran` | lokasi_id, jenis, tanggal, terakhir | Dikunci `FOR UPDATE` untuk nomor `T99-<kode>-<YYMMDD>-<urut 3 digit>` |
| `transaksi` | nomor (unik), lokasi_id, perangkat_id, sesi_kas_id, kasir_id, pelanggan_id (kosong = Umum), tingkat, jumlah_item, total, dibayar, kembalian, status (selesai/batal), dibatalkan_pada, dibatalkan_oleh, diotorisasi_oleh, alasan_batal, cetak_ulang, dibuat_pada | Tidak bisa diubah setelah tersimpan kecuali kolom batal & cetak_ulang |
| `transaksi_baris` | transaksi_id, produk_id, satuan_produk_id, nama_produk & nama_satuan (potret), jumlah, faktor, jumlah_dasar, harga_satuan, sumber_harga (pusat/cabang), subtotal, hpp_dasar (potret `produk.hpp_rata`, hanya owner) | HPP potret dipakai laporan laba Tahap 5 |
| `transaksi_baris_batch` | transaksi_baris_id, batch_id, jumlah_dasar | Batch yang diambil FEFO. Dipakai void sekarang dan retur Tahap 4 |
| `pembayaran` | transaksi_id, metode (tunai/transfer), jumlah, uang_diterima (tunai), rekening_id, referensi, dikonfirmasi | Campuran = beberapa baris. Metode `bon` ditambah di Tahap 4 |
| `otorisasi` | pengguna_id (owner/admin), perangkat_id, aksi, token_hash, kedaluwarsa (2 menit), dipakai_pada, subjek | Token sekali pakai dari PIN (K-104) |

Mutasi stok memakai jenis yang sudah ada: `penjualan` (referensi transaksi) dan `void`.

### C3. Endpoint (`/api/v1`)

| Kelompok | Endpoint | Siapa |
| --- | --- | --- |
| Katalog kasir | `GET /katalog/sinkron?sejak=` (produk aktif, satuan, barcode, harga final per tingkat untuk cabang perangkat beserta `berlaku_sampai`, stok tersedia ringkas, daftar yang dihapus/nonaktif, `segarkan_pada`) | Perangkat Kasir |
| Pelanggan | `GET /pelanggan?cari=` (nama/HP) · `GET /pelanggan/{id}` (+ riwayat belanja semua cabang) · `POST /pelanggan` · `PATCH /pelanggan/{id}` | Baca & tambah/ubah kontak: Owner, Admin, staf cabang. Ubah tingkat: Owner, Admin (B1) |
| Rekening | `GET /rekening` · `POST /rekening` · `PATCH /rekening/{id}` | Baca: Owner, Admin, staf cabang. Ubah: Owner |
| Kas | `GET /kas/aktif` · `POST /kas/buka` · `POST /kas/{id}/pengeluaran` · `GET /kas/{id}/ringkasan` · `POST /kas/{id}/tutup` | Staf cabang di perangkat Kasir lokasinya |
|  | `GET /kas?tanggal=&lokasi=` | Owner, Admin (semua); staf (lokasinya) |
| Transaksi | `POST /transaksi` (wajib Idempotency-Key) · `GET /transaksi?tanggal=` · `GET /transaksi/{id}` · `POST /transaksi/{id}/cetak-ulang` (hanya mencatat) | Buat: staf cabang di perangkat Kasir. Baca: Owner, Admin; staf lokasinya |
| Otorisasi | `POST /otorisasi` (PIN + aksi → token 2 menit, kunci 5× salah sama seperti login) | Dari perangkat Kasir, PIN milik Owner/Admin |
| Void | `POST /transaksi/{id}/batalkan` (token otorisasi + alasan) | Staf cabang + otorisasi Owner/Admin |
| Harga cabang | sudah ada: `POST /pengajuan-harga` · `GET /pengajuan-harga` · `POST /pengajuan-harga/{id}/batalkan` · `GET /persetujuan` · `POST /persetujuan/{id}/setujui|tolak` | Tidak berubah (K-123) |
| Stok | sudah ada: `GET /stok?produk=&lokasi=` | Semua peran boleh lihat semua lokasi (K-118) |

Hak baru di `App\Support\Hak` (+ baris di `HakAksesTest::matriks()`): `transaksi.buat`, `transaksi.lihat`, `transaksi.batalkan`, `pelanggan.lihat`, `pelanggan.tambah`, `pelanggan.atur_tingkat`, `rekening.lihat`, `rekening.kelola`, `kas.kelola`, `kas.lihat`, `katalog.sinkron`. Staf gudang pusat tidak mendapat hak pelanggan maupun transaksi (PRD §5). Perangkat Kasir yang terdaftar di gudang pusat ditolak saat membuka kas.

### C4. Layar per aplikasi

**Kasir (Windows):**

1. **Transaksi** (desain §3.1–3.3): kolom scan selalu fokus, saran maks 8 (nama, satuan, harga sesuai tingkat, stok), keranjang 56 px dengan peringatan ED < 30 hari dan stok, panel pelanggan & total 48 pt, dialog Bayar (Tunai dengan tombol cepat, Transfer dengan rekening + centang "Dana sudah masuk", campuran), dialog jumlah curah, toast hasil. Semua pintasan §3.2 kecuali yang milik Tahap 4. Bunyi bip/gagal (§2.7).
2. **Pelanggan:** F4 cari (nama/HP), F5 form cepat (Nama*, No. HP, Desa; tingkat sesuai B1). Ganti pelanggan → harga keranjang menyesuaikan dan baris yang berubah berkedip `tanah-100`.
3. **Tahan transaksi:** F6 tahan, Shift+F6 daftar yang ditahan, disimpan lokal di komputer itu.
4. **Kas:** buka kas (modal awal), catat pengeluaran, tutup kas per pecahan (100rb … koin) atau total, ringkasan seharusnya/dihitung/selisih (merah di atas ambang). Tab **Transaksi hari ini**: cetak ulang dan batalkan (dialog PIN otorisasi). Layar Transaksi menampilkan "Buka kas dulu" kalau kas belum dibuka.
5. **Stok:** cari barang → stok di cabang ini dan lokasi lain per batch ED; **Ajukan perubahan harga** (harga sekarang, harga baru, tingkat, masa berlaku, alasan); daftar **Pengajuan saya** dengan status. Kalau B4 disetujui: **Cetak label**.
6. **Pengaturan perangkat:** pilih printer Windows, lebar 58/80 mm, laci otomatis untuk tunai, bunyi, uji cetak.
7. **Versi:** saat dibuka, cek `GET /versi/kasir`; kalau di bawah minimum, aplikasi meminta pembaruan dan tidak bisa dipakai.
8. Menu Bon dan Retur tetap tampil dengan keterangan "hadir di Tahap 4".

**Manajemen:**

1. **Persetujuan** (tab dengan badge jumlah menunggu): kartu desain §5.3 dengan Setujui/Tolak + catatan; tombol Setujui hanya untuk Owner, Admin melihat saja. Notifikasi push tetap Tahap 5, jadi badge diperbarui saat aplikasi dibuka/ditarik.
2. **Data › Pelanggan:** daftar + cari, ubah data dan tingkat harga, riwayat belanja semua cabang.
3. **Data › Rekening:** tambah, ubah, nonaktifkan (Owner).
4. **Tutup kas:** daftar per tanggal per cabang/komputer: modal, seharusnya, dihitung, selisih (merah di atas ambang), status belum ditutup.
5. **Data › Pengaturan:** angka baru dari C8 ikut tampil otomatis.
6. Cek versi minimum saat dibuka (sama seperti Kasir).

**Gudang:** tidak berubah di Tahap 2, kecuali cek versi minimum.

### C5. Urutan kerja

Setiap langkah: test dulu (merah) → kode → test hijau → commit dengan author pemilik, tanpa baris Co-Authored-By/AI, dan `catatan.md` lokal diperbarui (tidak ikut di-push, K-004).

1. **Migrasi & model** C2 + hak baru C3 + baris matriks hak akses.
2. **Pelanggan:** layanan, normalisasi HP, aturan tingkat (B1), API, log aktivitas.
3. **Rekening:** layanan & API.
4. **Kas:** buka, pengeluaran, ringkasan (rumus C6), tutup, aturan satu kas per komputer per hari.
5. **Transaksi:** penomoran, harga server, cek stok semua baris, FEFO + `transaksi_baris_batch`, pembayaran tunai/transfer/campuran, idempotensi wajib.
6. **Otorisasi PIN & void** (B2).
7. **Katalog sinkron** + uji ukuran respons untuk 10.000 produk.
8. **Seeder demo** C10.
9. **packages/core:** model & klien API Tahap 2, DialogPin, KartuPersetujuan.
10. **Kasir: data lokal** (drift, indeks barcode di memori, sinkron berkala, keranjang & tahanan tersimpan).
11. **Kasir: layar Transaksi, pelanggan, dialog Bayar** + widget test pintasan keyboard.
12. **Kasir: struk & laci** (penyusun ESC/POS + uji byte, pencetak Windows), pengaturan perangkat, cetak ulang.
13. **Kasir: Kas, Transaksi hari ini & void, Stok & ajukan harga** (+ cetak label kalau B4).
14. **Manajemen:** Persetujuan, Pelanggan, Rekening, Tutup kas; cek versi di ketiga aplikasi.
15. **Uji di Windows dengan scanner, printer, dan laci** + ukur kecepatan, perbarui README dan `docs/keputusan.md`, salin rencana ini ke `docs/rencana/tahap-2.md`, demo ke pemilik.

### C6. Alur simpan transaksi (server)

1. Kunci idempotensi diperiksa (middleware yang sudah ada).
2. Validasi: perangkat Kasir di cabang, pengguna staf lokasi itu, sesi kas hari ini terbuka di perangkat ini, pelanggan aktif (atau Umum), setiap satuan aktif dan punya harga.
3. Harga dihitung ulang per baris dengan `HargaService::rincian` untuk tingkat pelanggan. Kalau berbeda dengan harga yang dikirim aplikasi → 409 berisi daftar harga terbaru; aplikasi memperbarui keranjang dan memberi tanda.
4. Jumlah dikonversi ke satuan dasar (K-110), dijumlahkan per produk (dua baris produk sama dengan satuan berbeda dihitung bersama), lalu stok dicek untuk **semua** produk dulu. Kalau ada yang kurang, satu galat 422 berisi semua barang yang kurang ("Stok Gramoxone 1 L tinggal 1 botol, keranjang berisi 2.").
5. Subtotal = jumlah × harga, dibulatkan ke rupiah terdekat (setengah ke atas). Total = jumlah subtotal.
6. Pembayaran: transfer tidak boleh melebihi total dan wajib dikonfirmasi; tunai menutup sisanya; kembalian hanya dari tunai.
7. Dalam satu `DB::transaction`: nomor dari `penomoran`, simpan transaksi + baris, `StokService::kurangiFefo` per produk dengan referensi transaksi, catat batch, simpan pembayaran, log aktivitas.
8. Respons berisi semua data struk dan stok terbaru produk terkait, untuk memperbarui cache.

**Void:** token otorisasi valid & belum dipakai, transaksi hari ini, sesi kasnya masih buka (B2), status selesai → stok dikembalikan ke batch yang sama lewat `StokService::tambah` jenis `void`, status batal, log berisi kasir dan pemberi otorisasi.

**Uang seharusnya** = modal awal + tunai bersih dari transaksi selesai (total dikurangi bagian transfer) − pengeluaran kas. Pelunasan tunai dan retur tunai ditambahkan ke rumus di Tahap 4.

### C7. Cache katalog & kecepatan scan

- Saat login dan setiap 60 detik (dan langsung setelah kembali online), aplikasi memanggil `GET /katalog/sinkron?sejak=`. Sinkron penuh saat pertama kali atau sesudah `segarkan_pada` (harga cabang berakhir).
- Data disimpan di drift, lalu dimuat ke peta di memori: barcode/kode internal → satuan. Scan = satu pencarian peta, tanpa jaringan. Pencarian nama memakai indeks lokal (maks 8 hasil).
- Stok di saran hanya petunjuk; penentu tetap server saat simpan.
- Target diuji: pencarian barcode di 10.000 produk < 50 ms di test, dan scan sampai baris tampil < 300 ms diukur di komputer kasir Windows.

### C8. Pengaturan baru (angka bisa diubah owner)

`kas_tombol_cepat` (100.000; 150.000; 200.000; 250.000) · `kas_pecahan` (100rb, 50rb, 20rb, 10rb, 5rb, 2rb, 1rb, koin) · `katalog_sinkron_detik` (60) · `otorisasi_berlaku_detik` (120). Sudah ada dan mulai dipakai: `ed_peringatan_kasir_hari` (30), `selisih_kas_ambang` (10.000), `toko_nama`, `toko_tagline`, `struk_catatan_kaki`, `versi_minimum_*`. Printer, lebar kertas, laci, dan bunyi adalah setelan per komputer, disimpan di komputer itu.

### C9. Struk & laci

- Penyusun struk ESC/POS ditulis dalam Dart murni (teks rata kiri/kanan sesuai 32 kolom untuk 58 mm dan 48 kolom untuk 80 mm, logo teks, potong kertas) dan diuji dengan perbandingan byte.
- Dikirim sebagai data RAW ke printer yang terpasang di Windows, jadi semua printer thermal yang mendukung ESC/POS bisa dipakai. Laci dibuka dengan perintah pulsa ESC/POS lewat printer, hanya untuk transaksi yang ada pembayaran tunainya.
- Isi struk sesuai desain §3.5 tanpa baris poin dan sisa bon (Tahap 4). Cetak ulang (F8 atau dari Transaksi hari ini) memberi tanda "CETAK ULANG" dan tercatat.

### C10. Rencana test

| Area | Kasus yang diuji |
| --- | --- |
| Pelanggan | nama wajib; HP unik setelah normalisasi (0812…, +62812…, 62812… dianggap sama); staf tidak bisa mengubah tingkat (B1); staf gudang pusat ditolak; cari nama/HP |
| Kas | transaksi ditolak tanpa kas buka; satu kas per komputer per hari; kas kemarin yang belum ditutup harus ditutup dulu; rumus seharusnya (tunai, campuran, pengeluaran, void tidak dihitung); selisih dan rincian pecahan tersimpan |
| Transaksi | harga dari server per tingkat & harga cabang; harga berubah → 409 berisi harga baru; satuan tanpa harga/produk draft ditolak; stok kurang → semua barang kurang disebut sekaligus; dua baris produk sama dijumlahkan; curah 2,5 × 7.500 = 18.750 dan pembulatan rupiah; FEFO dan batch tercatat; tunai/transfer/campuran, transfer wajib terkonfirmasi, kembalian benar; nomor urut per cabang per hari tanpa loncat/ganda saat bersamaan; idempotensi (kirim ulang = satu transaksi); semua dalam satu transaksi DB (galat di tengah → tidak ada stok berkurang) |
| Otorisasi & void | PIN staf ditolak sebagai otorisasi; token sekali pakai dan kedaluwarsa; 5× salah mengunci perangkat; void hari lain atau setelah tutup kas ditolak; stok kembali ke batch asal; log mencatat dua orang |
| Katalog sinkron | hanya produk aktif dengan harga; harga final sesuai cabang perangkat; perubahan sejak waktu tertentu saja; harga cabang dengan masa berlaku memberi `segarkan_pada`; HPP tidak pernah ikut |
| Hak akses | baris baru untuk setiap endpoint × peran di `HakAksesTest::matriks()`; staf cabang A tidak bisa membaca transaksi/kas cabang B |
| Flutter | penyusun ESC/POS (byte 58 & 80 mm); format struk; indeks barcode & kecepatan; logika keranjang (satuan, curah, jumlah, ganti tingkat); dialog Bayar (kembalian, campuran); widget test pintasan F2–F12; layar Persetujuan |

### C11. Seeder demo (tambahan)

- ±20 pelanggan dengan ketiga tingkat (sebagian tanpa HP).
- 2 rekening transfer.
- Untuk 2 cabang contoh: sesi kas kemarin yang sudah ditutup (satu dengan selisih di atas ambang) dan beberapa transaksi tunai/transfer/campuran, termasuk satu yang di-void.
- Pengajuan harga yang menunggu (sudah ada dari Tahap 1) untuk mencoba layar Persetujuan.

### C12. Keputusan teknis kecil (dicatat di `docs/keputusan.md`)

- Pelanggan "Umum" = `pelanggan_id` kosong, bukan baris khusus.
- Harga di transaksi selalu dari server; harga di aplikasi hanya tampilan. Selisih harga → 409 dan keranjang diperbarui.
- Subtotal dibulatkan ke rupiah terdekat, setengah ke atas; total tidak dibulatkan lagi.
- Transaksi ditahan disimpan lokal di komputer itu dan tidak menahan stok.
- Kas yang lewat tengah malam: transaksi hanya masuk ke sesi kas hari ini; kas kemarin wajib ditutup sebelum kas baru dibuka.
- Otorisasi Owner/Admin lewat token sekali pakai 2 menit, supaya PIN tidak ikut tersimpan di catatan idempotensi.
- HPP rata-rata dipotret per baris transaksi untuk laporan laba Tahap 5.
- Cache katalog: drift + sqlite3 di Windows; pencetakan RAW lewat spooler Windows.

### C13. Tahap 2 dianggap selesai kalau

- [ ] Semua test server dan Flutter lulus, CI hijau.
- [ ] Di komputer Windows dengan scanner USB: scan sampai baris tampil < 300 ms, dan 5 barang "scan, scan, bayar" tunai selesai < 30 detik.
- [ ] Kas dibuka, transaksi tunai, transfer, dan campuran tersimpan; struk 58 mm dan 80 mm tercetak; laci terbuka hanya untuk tunai.
- [ ] Stok kurang ditolak dengan nama barangnya; stok berkurang FEFO dan terlihat di mutasi.
- [ ] Koneksi diputus saat Bayar, lalu disambung: transaksi tercatat sekali.
- [ ] Void dengan PIN Owner/Admin berhasil, dengan PIN staf ditolak; stok kembali.
- [ ] Pelanggan baru dari F5, ganti pelanggan Langganan → harga keranjang berubah.
- [ ] Staf mengajukan harga dari Kasir → Owner menyetujui di Manajemen → harga baru muncul di kasir cabang itu saja.
- [ ] Tutup kas dengan selisih → terlihat merah di Manajemen.
- [ ] Aplikasi di bawah versi minimum meminta pembaruan.
- [ ] `catatan.md` lokal, `docs/keputusan.md`, README, dan `docs/rencana/tahap-2.md` terisi.
