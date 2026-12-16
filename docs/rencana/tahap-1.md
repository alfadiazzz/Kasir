# Rencana Tahap 1 (Fondasi) — Tani 99

Dec 16, 2026 · @dias · Status: **disetujui pemilik 16 Des 2026** (termasuk rekomendasi B1 dan B2).

Sumber: `prd.md`, `desain.md`, `prompt.md`, dan instruksi proyek. Repo `alfadiazzz/Kasir` saat ini masih kosong (hanya README).

## A. Ringkasan dalam 10 butir

1. **Satu server pusat + tiga aplikasi.** Laravel 13 (API JSON saja) + MySQL 8 + Sanctum token per perangkat. Klien Flutter satu monorepo: Kasir (Windows), Gudang (PDA SEUIC Android), Manajemen (iOS, Android, macOS). Online, tanpa mode offline penuh.
2. **Tiga peran.** Owner dan Admin pusat melihat semua lokasi. Staf operasional merangkap kasir/gudang dan terikat ke satu lokasi (gudang pusat atau satu cabang). Hak akses dan batas lokasi dicek di server.
3. **Lokasi bisa bertambah lewat pengaturan.** Satu gudang pusat, banyak cabang. Cabang baru mulai stok 0 dan harus bisa aktif dalam < 1 jam.
4. **Login PIN 6 digit, unik untuk semua akun, di perangkat yang sudah didaftarkan ke satu lokasi.** Salah 5 kali, perangkat terkunci 1 menit.
5. **Stok dalam satuan dasar per batch (produk + lokasi + tanggal kedaluwarsa).** Keluar secara FEFO, tidak boleh negatif, dan setiap perubahan adalah baris `mutasi_stok` dengan dokumen rujukan.
6. **Satuan bertingkat dan curah.** Satu satuan dasar, satuan lain dengan faktor konversi, tiap satuan bisa punya barcode dan harga sendiri. Curah memakai desimal 3 angka. EAN-13 dengan digit cek salah ditolak.
7. **Harga tiga tingkat (Eceran, Langganan, Grosir/Kios)** ditetapkan pusat. Harga cabang hanya lewat pengajuan staf yang disetujui owner, bisa dengan masa berlaku. Kasir tidak bisa mengubah harga atau memberi diskon.
8. **Uang dan stok selalu konsisten.** Uang integer Rupiah, satu transaksi database dengan row lock, kiriman dari klien idempoten (UUID), semua aksi penting masuk `log_aktivitas`. Laba/HPP hanya untuk owner, difilter di server.
9. **Kasir harus cepat dan bisa tanpa mouse.** Scan sampai masuk keranjang < 300 ms (katalog di-cache lokal), fokus selalu kembali ke kolom scan. Tampilan bernuansa pertanian: `daun-700` #2E6B3F, krem #FAF7F0, Plus Jakarta Sans dengan angka tabular, semua teks Bahasa Indonesia, format `Rp1.250.000`.
10. **Dikerjakan bertahap (6 tahap), mulai dari Fondasi:** server, akun & perangkat, lokasi, katalog & satuan, harga, impor CSV. Logika bisnis server ditulis dengan TDD, ada seeder data contoh toko tani, dan angka bertanda \[usulan\] disimpan sebagai pengaturan.

## B. Pertanyaan yang menghalangi

Hanya dua yang benar-benar mengubah apa yang dibangun di Tahap 1. Saya tulis rekomendasi saya, jadi cukup jawab "setuju" kalau cocok.

**B1. Satuan yang tidak diberi harga sendiri.** PRD bilang tiap satuan "bisa" punya harga sendiri. Kalau satuan dus tidak diisi harganya, apakah dus boleh dijual dengan harga = 12 × harga botol, atau tidak boleh dijual sampai harganya diisi?

- *Rekomendasi:* **wajib diisi.** Satuan tanpa harga Eceran tidak muncul di kasir. Alasannya, harga dus biasanya lebih murah dari 12 botol, jadi perkalian otomatis bisa membuat toko rugi atau pelanggan protes. Langganan/Grosir yang kosong tetap ikut Eceran sesuai PRD.

**B2. Harga modal di stok awal.** HPP baru tercatat saat barang masuk dari supplier (Tahap 3). Barang hasil impor stok awal belum punya HPP, sehingga laba kotor bulan pertama akan salah.

- *Rekomendasi:* CSV stok awal punya kolom **harga modal per satuan (opsional)**. Kalau diisi, menjadi HPP awal produk. Kalau kosong, laporan laba menandai produk itu "HPP belum ada" alih-alih menganggapnya Rp0.

**Membantu tapi tidak menghalangi:** kalau sistem lama bisa mengekspor data (Excel/CSV), kirimkan contoh beberapa baris. Saya akan buat impor yang bisa langsung menerima format itu. Kalau tidak ada, impor memakai templat Tani 99 di bagian C6.

**Cara saya membaca cakupan Tahap 1** (koreksi kalau keliru): server dikerjakan lengkap untuk fondasi. Di sisi aplikasi, Manajemen mendapat layar data (lokasi, akun, perangkat, katalog, harga, impor, pengaturan). Kasir dan Gudang baru sampai pendaftaran perangkat, login PIN, dan kerangka layar, supaya alur perangkat dan build Windows/Android sudah terbukti sebelum Tahap 2.

## C. Rencana Tahap 1

### C1. Struktur repo

```
Kasir/
├─ catatan.md          ← log kerja untuk AI lain, diperbarui setiap commit
├─ README.md           ← Bahasa Indonesia
├─ docs/  prd.md · desain.md · keputusan.md · rencana/tahap-1.md
├─ server/             ← Laravel 13, API JSON saja
├─ packages/core/      ← model, klien API, PIN, format Rupiah, tema, komponen
├─ apps/kasir/  apps/gudang/  apps/manajemen/
└─ .github/workflows/  ← test server (MySQL 8) + flutter analyze/test
```

**Aturan `catatan.md` (permintaan pemilik):** setiap commit kode disertai pembaruan `catatan.md` di root repo, berisi tanggal, tahap, apa yang dikerjakan, file/area yang berubah, keputusan yang diambil (dengan tautan ke `docs/keputusan.md`), cara menjalankan/menguji, dan apa yang belum selesai. Tujuannya supaya AI lain bisa langsung paham kondisi repo sebelum mengubah apa pun.

### C2. Skema tabel Tahap 1

Semua tabel InnoDB, utf8mb4. Uang `BIGINT` Rupiah, jumlah stok `DECIMAL(15,3)`. Nama tabel dan kolom Bahasa Indonesia mengikuti PRD §9.

| Tabel | Kolom penting | Catatan |
| --- | --- | --- |
| `lokasi` | kode (unik, mis. NGW), nama, jenis (pusat/cabang), alamat, telepon, aktif | Hanya boleh satu `pusat` (unik lewat kolom turunan). Kode dipakai di no. transaksi `T99-NGW-…` |
| `pengguna` | nama, peran (owner/admin/staf), lokasi\_id (wajib untuk staf), pin\_kunci (HMAC, unik), aktif | PIN tidak disimpan polos. Lihat C7 |
| `perangkat` | nama, jenis (kasir/gudang/manajemen), lokasi\_id, platform, versi\_aplikasi, kode\_daftar\_hash, kode\_kedaluwarsa, terdaftar\_pada, terakhir\_aktif, dicabut\_pada | Token Sanctum milik perangkat; token pengguna terikat ke perangkat |
| `percobaan_pin` | perangkat\_id, jumlah\_gagal, terkunci\_sampai | Batas & lama kunci dari pengaturan |
| `kategori` | nama, urutan, aktif | Insektisida, Fungisida, Herbisida, Pupuk, Benih, Alat |
| `produk` | kode\_internal (unik), nama, merek, kategori\_id, bahan\_aktif, foto, status (draft/aktif/nonaktif), dijual\_curah, punya\_kedaluwarsa, hpp\_rata (owner saja) | Tidak bisa dihapus kalau sudah punya riwayat, cukup nonaktif |
| `satuan_produk` | produk\_id, nama, faktor `DECIMAL(12,3)`, adalah\_dasar, barcode (unik global, boleh kosong), harga\_eceran, harga\_langganan, harga\_grosir, aktif | Tepat satu satuan dasar per produk (faktor 1) |
| `harga_cabang` | satuan\_produk\_id, lokasi\_id, tingkat, harga, berlaku\_mulai, berlaku\_sampai (boleh kosong = permanen), persetujuan\_id, dicabut\_pada | Dibuat hanya dari persetujuan |
| `persetujuan` | jenis (harga\_cabang; nanti bon, retur, opname), lokasi\_id, diminta\_oleh, data (JSON), status (menunggu/disetujui/ditolak/dibatalkan), diputuskan\_oleh, diputuskan\_pada, catatan | Satu tabel untuk semua jenis persetujuan, dipakai ulang di Tahap 4–6 |
| `batch_stok` | produk\_id, lokasi\_id, tgl\_kedaluwarsa (boleh kosong), kondisi (baik/rusak), jumlah `CHECK (jumlah >= 0)` | Unik (produk, lokasi, ED, kondisi); ED kosong ditangani dengan kolom turunan supaya tetap unik |
| `mutasi_stok` | batch\_id, produk\_id, lokasi\_id, jenis, jumlah (bertanda), saldo\_setelah, referensi\_type + referensi\_id, pengguna\_id, perangkat\_id, catatan, dibuat\_pada | Hanya ditambah, tidak pernah diubah atau dihapus |
| `impor` | jenis (katalog/stok\_awal), lokasi\_id, nama\_file, status (pratinjau/diterapkan/gagal), ringkasan & galat (JSON), pengguna\_id, diterapkan\_pada | Menjadi dokumen rujukan mutasi `stok_awal` |
| `kunci_idempotensi` | kunci (UUID dari klien), perangkat\_id, rute, hash\_isi, status\_respons, isi\_respons, dibuat\_pada | Dipakai semua POST yang mengubah data, sejak Tahap 1 |
| `pengaturan` | kunci, nilai (JSON), diubah\_oleh | Berisi semua angka \[usulan\], lihat C8 |
| `log_aktivitas` | pengguna\_id, perangkat\_id, lokasi\_id, aksi, subjek, sebelum, sesudah, ip, dibuat\_pada | Hanya ditambah |

Tabel pelanggan, transaksi, rekening, supplier, dan seterusnya dibuat di tahap masing-masing.

### C3. Endpoint (`/api/v1`)

| Kelompok | Endpoint | Siapa |
| --- | --- | --- |
| Pemasangan awal | `php artisan tani99:pasang` (perintah server, bukan endpoint): buat akun owner pertama + kode daftar perangkat Manajemen pertama | Pemilik server |
| Perangkat | `POST /perangkat` (buat perangkat + kode daftar 8 karakter, berlaku 15 menit) · `GET /perangkat` · `PATCH /perangkat/{id}` · `POST /perangkat/{id}/cabut` | Owner, Admin |
|  | `POST /perangkat/daftar` (kode → token perangkat, sekali pakai, dibatasi laju) | Perangkat baru |
| Auth | `POST /auth/pin` · `POST /auth/keluar` · `GET /auth/saya` | Perangkat terdaftar |
| Versi | `GET /versi/{aplikasi}` (versi minimum & terbaru) | Semua |
| Lokasi | `GET /lokasi` · `POST /lokasi` · `PATCH /lokasi/{id}` | Baca: semua. Ubah: Owner |
| Akun | `GET/POST /pengguna` · `PATCH /pengguna/{id}` · `POST /pengguna/{id}/reset-pin` (PIN baru dibuat sistem, tampil sekali) · `POST /pengguna/{id}/nonaktifkan` | Owner |
| Kategori | `GET/POST /kategori` · `PATCH /kategori/{id}` | Baca: semua. Ubah: Owner, Admin |
| Produk | `GET /produk` (cari, filter, halaman) · `GET /produk/{id}` · `POST /produk` · `PATCH /produk/{id}` · `POST /produk/{id}/nonaktifkan` · `DELETE /produk/{id}` (hanya tanpa riwayat) | Baca: semua. Ubah: Owner, Admin |
| Satuan & barcode | `POST /produk/{id}/satuan` · `PATCH /satuan/{id}` · `DELETE /satuan/{id}` · `GET /barcode/{kode}` · `POST /produk/{id}/kode-internal` | Owner, Admin (cari barcode: semua) |
| Harga | `PUT /satuan/{id}/harga` (3 tingkat pusat) · `GET /harga/efektif?satuan=&lokasi=&tingkat=` | Ubah: Owner, Admin |
| Pengajuan harga cabang | `POST /pengajuan-harga` · `GET /pengajuan-harga` · `POST /pengajuan-harga/{id}/batalkan` | Staf cabang (lokasinya sendiri) |
|  | `POST /persetujuan/{id}/setujui` · `POST /persetujuan/{id}/tolak` | Owner (untuk harga cabang) |
| Stok (baca) | `GET /stok?produk=&lokasi=` (per batch) | Owner, Admin; staf lokasinya sendiri |
| Impor | `GET /impor/templat/{jenis}` · `POST /impor/{jenis}` (unggah → pratinjau, belum ada yang ditulis) · `GET /impor/{id}` · `POST /impor/{id}/terapkan` | Owner, Admin |
| Pengaturan | `GET /pengaturan` · `PATCH /pengaturan` | Baca: semua (yang relevan). Ubah: Owner |
| Log | `GET /log-aktivitas` | Owner |

Semua respons error berbentuk JSON dengan pesan Bahasa Indonesia yang jelas (mis. "Barcode 8991234567890 sudah dipakai oleh Decis 25 EC 100 ml (botol)."), tanpa kode error mentah. HPP hanya muncul di respons untuk owner.

### C4. Layar Tahap 1

**packages/core (dipakai ketiga aplikasi):** token warna & tipografi dari desain.md §2 (font Plus Jakarta Sans dibundel, angka tabular), format Rupiah & desimal koma, klien API dengan penyimpanan token aman, pesan error Indonesia, dan komponen dasar: Tombol (utama/sekunder/bahaya/peringatan), Input (teks, Rupiah, desimal), Badge status, Toast, Dialog, Bilah koneksi, Papan PIN.

**Manajemen (Mac diutamakan, tetap bisa di HP):**

1. Daftarkan perangkat (masukkan kode) → Login PIN
2. Data › Lokasi: daftar, tambah cabang, ubah
3. Data › Akun: daftar, tambah, reset PIN, nonaktifkan, atur lokasi
4. Data › Perangkat: daftar, buat kode daftar, cabut
5. Data › Kategori
6. Data › Produk & harga: daftar + cari, formulir produk dengan tabel satuan (faktor, barcode, harga 3 tingkat), cetak kode internal
7. Data › Impor: pilih jenis → unduh templat → unggah → pratinjau galat per baris → Terapkan
8. Data › Pengaturan: daftar angka yang bisa diatur

**Kasir (Windows):** daftarkan perangkat, login PIN (bisa dengan keyboard numerik), kerangka layar dengan sidebar `daun-800` dan bilah status (Online/Terputus, nama kasir, cabang). Layar Transaksi diisi di Tahap 2.

**Gudang (Android/PDA):** daftarkan perangkat, login PIN, Beranda dengan header lokasi "📍 …" dan kartu menu sesuai jenis lokasi (kartu masih nonaktif sampai Tahap 3).

UI untuk pengajuan harga (Kasir › Stok) dan daftar persetujuan sederhana di Manajemen saya usulkan masuk Tahap 2. Notifikasi push tetap di Tahap 5. Server dan test-nya sudah lengkap di Tahap 1.

### C5. Urutan pekerjaan

Setiap langkah: test dulu (merah) → kode → test hijau → commit + pembaruan `catatan.md`.

1. **Persiapan repo:** struktur folder, salin `prd.md`/`desain.md` ke `docs/`, buat `docs/keputusan.md` dan `catatan.md`, CI GitHub Actions dengan MySQL 8.
2. **Kerangka server:** Laravel 13 API-only, Sanctum, zona waktu Asia/Jakarta, format error Indonesia, middleware idempotensi, layanan `log_aktivitas`, layanan pengaturan.
3. **Lokasi & akun:** PIN unik, hash, reset, nonaktif.
4. **Perangkat & login:** kode daftar, token perangkat, login PIN, kunci 5× salah, pencabutan perangkat.
5. **Hak akses:** Policy per peran + pembatasan lokasi, dengan test matriks dari PRD §5.
6. **Katalog:** kategori, produk, satuan & konversi, validasi barcode EAN, kode internal, larangan hapus produk yang punya riwayat.
7. **Harga:** harga pusat 3 tingkat, penentu harga efektif, pengajuan & persetujuan harga cabang, masa berlaku habis otomatis.
8. **Inti stok:** `batch_stok`, `mutasi_stok`, `StokService` (tambah, kurangi FEFO, tolak negatif, row lock). Dipakai impor sekarang dan penjualan di Tahap 2.
9. **Impor CSV/Excel:** katalog dan stok awal, dengan pratinjau dan penerapan atomik.
10. **Seeder** data contoh.
11. **Monorepo Flutter:** pub workspace, `packages/core`, tema & komponen.
12. **Aplikasi Manajemen:** layar C4.
13. **Kasir & Gudang:** pendaftaran, login, kerangka layar; uji build Windows dan Android (PDA).
14. **README** Bahasa Indonesia (jalankan server lokal di macOS + XAMPP, build tiap aplikasi, daftarkan perangkat, tambah cabang), lengkapi `docs/keputusan.md`, demo ke pemilik.

### C6. Impor CSV/Excel

- Menerima **CSV dan .xlsx**. CSV dari Excel berbahasa Indonesia biasanya memakai pemisah `;` dan desimal koma, jadi pemisah dan format angka dideteksi otomatis. Tanggal boleh `DD-MM-YYYY` atau `YYYY-MM-DD`.
- **Dua langkah:** unggah → **pratinjau** (jumlah baris baru/diubah, daftar galat per baris dengan alasan Indonesia, belum ada yang ditulis) → **Terapkan**. Penerapan bersifat semua-atau-tidak-sama-sekali dalam satu transaksi database, dan hanya bisa kalau galat = 0.
- **Bisa diulang dengan aman:** produk dicocokkan lewat kode produk/barcode, jadi mengimpor file yang sama dua kali memperbarui data, bukan menggandakan.

**Templat katalog** (satu baris per satuan, dikelompokkan per kode produk): `kode_produk; nama; merek; kategori; bahan_aktif; punya_kedaluwarsa (ya/tidak); dijual_curah (ya/tidak); satuan; faktor; satuan_dasar (ya/tidak); barcode; harga_eceran; harga_langganan; harga_grosir; aktif`

**Templat stok awal** (per lokasi): `kode_lokasi; kode_produk atau barcode; satuan; jumlah; tgl_kedaluwarsa; harga_modal_per_satuan (opsional, lihat B2)` Jumlah dikonversi ke satuan dasar. ED wajib untuk produk yang `punya_kedaluwarsa`. Setiap baris menjadi mutasi `stok_awal` yang merujuk ke dokumen impor.

Contoh galat: "Baris 14: barcode 8991234567891 digit ceknya salah." · "Baris 22: kategori 'Fungisda' tidak dikenal (maksud Anda 'Fungisida'?)." · "Baris 31: Decis 25 EC wajib punya tanggal kedaluwarsa."

### C7. Keamanan login & perangkat

- Karena akun dikenali dari PIN-nya saja, PIN disimpan sebagai **HMAC-SHA256 dengan kunci rahasia server** (di `.env`, bukan di database) dan diberi indeks unik. Bcrypt tidak bisa dipakai untuk mencari akun dari PIN.
- Perangkat Kasir/Gudang hanya menerima login **staf lokasi perangkat itu**. Perangkat Manajemen hanya menerima Owner/Admin. PIN Owner/Admin di komputer kasir nanti dipakai sebagai **otorisasi** aksi tertentu (mis. void di Tahap 2), bukan login penuh.
- Mencabut perangkat langsung membatalkan token perangkat dan semua sesi pengguna di perangkat itu.

### C8. Pengaturan awal (angka \[usulan\], bisa diubah owner)

PIN: maks salah 5, kunci 60 detik · Poin: 1 per Rp10.000 · Retur: 7 hari, perlu persetujuan ≥ Rp500.000 · Peringatan ED: kasir 30 hari, gudang 90 hari · Selisih kas ditandai > Rp10.000 · Versi minimum per aplikasi · Nama toko & catatan kaki struk. Tahap 1 baru memakai pengaturan PIN dan versi, sisanya disiapkan untuk tahap berikutnya.

### C9. Rencana test (TDD, PHPUnit di MySQL 8, bukan SQLite)

Test jalan di MySQL supaya row lock, `DECIMAL`, dan `CHECK` diuji sama seperti produksi.

| Area | Kasus yang diuji |
| --- | --- |
| Konversi satuan | 2 dus × 12 = 24 botol; 1 sak = 50 kg; curah 2,5555 → 2,556 (3 desimal); tepat satu satuan dasar; faktor harus > 0 |
| Barcode | EAN-13 & EAN-8 digit cek salah ditolak; barcode unik di semua satuan; kode internal EAN-13 awalan toko (200–299) valid dan unik |
| Harga | tingkat kosong → Eceran; harga cabang hanya berlaku di cabang & tingkat itu; cabang lain tetap harga pusat; masa berlaku lewat (batas 23:59:59 WIB) → kembali ke pusat; persetujuan terbaru menang; produk draft/satuan tanpa harga tidak bisa dijual (sesuai B1) |
| Pengajuan harga | staf hanya untuk lokasinya; hanya owner yang bisa menyetujui (admin ditolak); disetujui dua kali tidak membuat dua harga; ditolak tidak mengubah harga; semua tercatat di log |
| PIN & perangkat | PIN ganda ditolak; login dengan PIN; 5× salah → terkunci 60 dtk lalu terbuka; akun nonaktif ditolak; staf cabang A ditolak di perangkat cabang B; kode daftar sekali pakai & kedaluwarsa; perangkat dicabut → token mati |
| Hak akses | test berbasis tabel untuk setiap endpoint × peran (Owner, Admin, staf cabang, staf gudang); staf tidak bisa membaca/mengubah data lokasi lain; HPP tidak muncul untuk admin dan staf |
| Stok | setiap perubahan menghasilkan satu baris mutasi dengan rujukan; stok tidak bisa negatif (ditolak layanan dan `CHECK` database); FEFO: ED terdekat dulu, tanpa ED terakhir, yang sudah kedaluwarsa dilewati; batch dengan ED kosong tetap unik; dua koneksi bersamaan tidak bisa mengambil stok yang sama |
| Idempotensi | UUID + isi sama → respons yang sama, tidak dobel; UUID sama + isi beda → ditolak (409) |
| Impor | pratinjau tidak menulis apa pun; satu baris galat → tidak ada yang diterapkan; impor ulang tidak menggandakan; stok awal dikonversi ke satuan dasar dan membuat mutasi `stok_awal`; CSV `;` + desimal koma terbaca benar |
| Log aktivitas | buat/ubah produk, harga, akun, perangkat, impor, persetujuan tercatat dengan sebelum/sesudah |

Di sisi Flutter: unit test format Rupiah/desimal dan klien API, widget test Papan PIN dan formulir produk.

### C10. Seeder data contoh

Dua seeder terpisah. **Seeder produksi** hanya mengisi pengaturan default dan kategori. **Seeder demo** (ditolak berjalan di lingkungan produksi) berisi:

- 1 Gudang Pusat (PST) + 5 cabang contoh (Ngawi, Madiun, Caruban, Maospati, Sine, sesuai contoh desain; nama asli bisa diganti lewat aplikasi).
- 1 owner, 1 admin, 2 staf per lokasi, dengan PIN pengembangan yang tercatat di README.
- 6 kategori dan ±60 produk realistis: insektisida/fungisida/herbisida dalam botol 100 ml–1 L dengan dus isi 12/24/40, fungisida bubuk dalam bungkus, pupuk curah per kg dengan sak 50 kg, benih per bungkus, alat (sprayer, cangkul) tanpa kedaluwarsa. Sebagian barcode pabrik, sebagian kode internal.
- Harga 3 tingkat (sebagian Langganan/Grosir sengaja kosong), 2 harga cabang (satu permanen, satu yang masa berlakunya hampir habis), 1 pengajuan harga yang menunggu.
- Stok awal per lokasi dalam beberapa batch: ED > 1 tahun, < 90 hari, < 30 hari, dan satu yang sudah kedaluwarsa, semua lewat mutasi `stok_awal`.
- Pelanggan dengan tiga tingkat harga ditambahkan di Tahap 2, saat tabel pelanggan dibuat.

### C11. Keputusan teknis kecil (dicatat di `docs/keputusan.md`)

- Waktu disimpan dan dihitung dalam Asia/Jakarta (WIB tidak mengenal pergantian jam musim panas, jadi laporan harian lebih sederhana dan aman).
- Flutter: pub workspace bawaan Dart untuk monorepo, Riverpod untuk state, go\_router untuk navigasi, dio untuk HTTP, flutter\_secure\_storage untuk token. Cache katalog SQLite (drift) dibuat di Tahap 2.
- Merek disimpan sebagai teks bebas (bukan tabel tersendiri) di versi 1.
- Ditambahkan penanda `punya_kedaluwarsa` di produk, supaya alat seperti sprayer tidak dipaksa mengisi ED dan FEFO tetap benar.

### C12. Tahap 1 dianggap selesai kalau

- [ ] Semua test server dan Flutter lulus, CI hijau.
- [ ] Server lokal di Mac (XAMPP) jalan dengan seeder demo, sesuai README.
- [ ] Mac didaftarkan sebagai perangkat Manajemen, owner login dengan PIN.
- [ ] Owner menambah cabang baru, membuat akun staf, membuat kode daftar, lalu komputer Windows (Kasir) dan PDA (Gudang) terdaftar dan staf bisa login. Staf cabang lain ditolak.
- [ ] Produk dengan 3 satuan, barcode, dan harga 3 tingkat bisa dibuat; barcode EAN salah ditolak; produk yang punya riwayat tidak bisa dihapus.
- [ ] Impor katalog dan stok awal dari CSV/Excel: pratinjau menunjukkan galat, setelah diperbaiki bisa diterapkan, dan stok per lokasi per batch bisa dilihat.
- [ ] Pengajuan dan persetujuan harga cabang terbukti lewat test (UI di Tahap 2).
- [ ] `catatan.md`, `docs/keputusan.md`, dan README terisi.
