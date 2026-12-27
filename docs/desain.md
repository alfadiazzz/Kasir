# Desain — Sistem Kasir & Stok "Tani 99"

Versi 1.0 · 16 Desember 2026 · Pendamping `prd.md`

> Nama orang, cabang, produk, dan angka di semua sketsa hanyalah **contoh** untuk menggambarkan tata letak.
>
> Dokumen ini mengatur **tampilan dan cara pakai** ketiga aplikasi. Fitur dan aturan bisnis ada di `prd.md`. Desain Figma lama (bernuansa kafe: menu makanan, "Makan di Tempat") **tidak dipakai**. Yang diambil hanya pelajarannya: sidebar ringkas dan keranjang di panel kanan.

---

## 1. Prinsip

1. **Scan dulu, klik belakangan.** Di Kasir dan Gudang, fokus kursor *selalu* kembali ke kolom scan setelah setiap aksi. Transaksi biasa bisa diselesaikan tanpa mouse.
2. **Angka adalah bintangnya.** Total, kembalian, stok, dan omzet tampil besar, rata kanan, dengan angka berlebar sama (*tabular*).
3. **Satu layar, satu tugas.** Tidak ada dashboard penuh grafik untuk staf. Grafik hanya ada di Manajemen.
4. **Peringatan tidak boleh lolos.** Stok kurang, kedaluwarsa, bon lewat batas, dan selisih ditampilkan dengan warna + ikon + teks, tidak pernah dengan warna saja.
5. **Terasa toko tani yang tepercaya.** Hijau daun dan warna tanah, bersih, tidak "startup".

## 2. Arah visual: "Nuansa pertanian" **[keputusan]**

Hijau daun yang dalam sebagai warna utama, cokelat tanah sebagai aksen hangat, dan latar krem lembut seperti kertas nota, bukan putih dingin. Kuning gabah dipakai khusus untuk peringatan. Ilustrasi tidak diperlukan; karakter datang dari warna, tipografi, dan logo daun sederhana.

### 2.1 Warna (token)

| Token | Hex | Dipakai untuk |
|---|---|---|
| `daun-700` (primary) | `#2E6B3F` | Tombol utama (Bayar, Simpan), elemen aktif, logo |
| `daun-800` | `#22512F` | Hover/pressed, sidebar Kasir |
| `daun-100` | `#E3EFE3` | Latar terpilih, badge sukses |
| `tanah-600` (aksen) | `#8A5A35` | Aksen sekunder, tingkat harga Langganan/Grosir, ikon kategori |
| `tanah-100` | `#F3E8DC` | Latar badge aksen |
| `krem-50` (latar) | `#FAF7F0` | Latar aplikasi |
| `putih` (permukaan) | `#FFFFFF` | Kartu, panel, input |
| `arang-900` (teks) | `#1F2620` | Teks utama |
| `arang-600` | `#56605A` | Teks sekunder |
| `arang-300` | `#C9CEC8` | Garis, border |
| `gabah-500` (peringatan) | `#D9A21B` | Hampir kedaluwarsa, stok menipis, menunggu persetujuan |
| `gabah-100` | `#FBF0D2` | Latar peringatan |
| `bata-600` (bahaya) | `#B83A2E` | Error, stok habis, kedaluwarsa, selisih kas, hapus |
| `bata-100` | `#F8E1DE` | Latar bahaya |
| `langit-600` (info) | `#2F6A8F` | Transfer, info netral, "dalam perjalanan" |

Kontras teks di atas latar memenuhi WCAG AA (≥ 4.5:1). Teks putih hanya dipakai di atas `daun-700`, `daun-800`, `tanah-600`, `bata-600`, dan `langit-600`.

Mode gelap **tidak** dibuat di versi 1.

### 2.2 Tipografi
- Font: **Plus Jakarta Sans** untuk semua teks. Angka memakai fitur `tnum` (tabular).
- Skala (Kasir/Manajemen desktop): 12 · 14 · 16 (body) · 20 · 24 · 32 · **48 (total & kembalian)**.
- PDA: body minimal **18**, judul 22, angka jumlah 28. Layar PDA kecil dan sering dipakai di gudang yang terang atau sambil berjalan.
- Bobot: 400 body, 600 label/tombol, 700 angka penting.

### 2.3 Bentuk & jarak
- Grid 4 pt. Jarak umum: 8 / 12 / 16 / 24 / 32.
- Radius: 8 (input, tombol), 12 (kartu, panel), 16 (dialog).
- Bayangan sangat tipis, hanya untuk dialog dan panel melayang. Pemisah antar-area cukup dengan border `arang-300`.
- Target sentuh minimal **48 × 48** (PDA & HP), dan tombol utama PDA setinggi **56**.

### 2.4 Ikon & logo
- Ikon garis 2 px, misalnya Lucide (satu set untuk semua aplikasi).
- Logo: daun tunggal dalam lingkaran `daun-700` + tulisan "Tani 99" tebal. Dibuat sederhana supaya tetap jelas saat dicetak hitam-putih di struk thermal.

### 2.5 Status (dipakai konsisten di semua aplikasi)

| Status | Tampilan |
|---|---|
| Lunas / Diterima / Disetujui | badge `daun-100` + teks `daun-700` + ikon centang |
| Bon / Menunggu / Hampir kedaluwarsa / Stok menipis | badge `gabah-100` + teks gelap + ikon jam/segitiga |
| Habis / Kedaluwarsa / Ditolak / Selisih | badge `bata-100` + teks `bata-600` + ikon silang/seru |
| Dalam perjalanan / Transfer | badge biru muda + teks `langit-600` + ikon truk/bank |

### 2.6 Gerak
Singkat dan fungsional: 120–180 ms untuk umpan balik (baris masuk keranjang menyala hijau sekilas, angka total berganti). Tanpa animasi dekoratif. Mengikuti setelan "kurangi gerakan" di perangkat.

### 2.7 Suara (Kasir & Gudang)
- Bunyi "bip" pendek: scan berhasil.
- Bunyi rendah dua kali + baris berkedip merah: barcode tidak dikenal atau stok kurang.
- Bunyi bisa dimatikan di pengaturan perangkat.

---

## 3. Aplikasi KASIR (Windows, 1366×768 sampai 1920×1080)

### 3.1 Tata letak layar Transaksi
Untuk toko retail, yang utama adalah **daftar keranjang**, bukan grid foto produk. Kasir bekerja dengan scan, bukan dengan mencari gambar.

```
┌────┬──────────────────────────────────────────────┬───────────────────────────┐
│ 🌿 │  [ 🔍 Scan barcode / ketik nama produk…  F2 ]  │ PELANGGAN            F4   │
│    │                                              │ Pak Darmo · Langganan ▾   │
│ 🛒 │  #  Produk                 Satuan  Qty  Harga │ Sisa bon Rp1.200.000      │
│Kasir│  1  Decis 25 EC 100 ml    botol    2   38.000│ Batas   Rp3.000.000       │
│    │     ⚠ ED 12-01-2027                    76.000 │ Poin    340               │
│ 💵 │  2  Gramoxone 1 L          botol    1   92.000│───────────────────────────│
│Bon │                                        92.000 │ Barang          5 item    │
│    │  3  Urea Pusri (curah)     kg     2,5  7.500 │ Subtotal     Rp186.750    │
│ ↩  │                                        18.750 │                           │
│Retur│ ▸4  Sprayer Swan 16 L      unit     … (aktif)│ TOTAL                     │
│    │                                              │ Rp186.750                 │
│ 📦 │                                              │  (48 pt, daun-700)        │
│Stok│                                              │                           │
│    │                                              │ [ Tahan  F6 ]             │
│ 🧾 │                                              │ [   BAYAR   F12   ]       │
│Kas │  Esc hapus baris · +/- jumlah · F3 satuan   │                           │
│    │                                              │                           │
│ ⚙  │──────────────────────────────────────────────│ Kasir: Rina · Cabang Ngawi│
│    │ ● Online   Kas dibuka 07:58   Trx hari ini 42 │                           │
└────┴──────────────────────────────────────────────┴───────────────────────────┘
```

- **Sidebar** (72 px, `daun-800`): Kasir, Bon & Pelunasan, Retur, Stok (cek stok & ajukan harga), Kas, Pengaturan. Ikon + label kecil.
- **Kolom scan** selalu di atas dan selalu fokus. Saat mengetik nama, muncul daftar saran (maks 8 hasil, berisi nama, satuan, harga sesuai tingkat pelanggan, dan stok) yang dipilih dengan ↑↓ Enter.
- **Baris keranjang** setinggi 56 px, dengan baris aktif ditandai bar kiri `daun-700`. Peringatan kedaluwarsa/stok tampil di bawah nama barang.
- **Panel kanan** (380 px): pelanggan di atas, total di bawah. Tombol **BAYAR** setinggi 64 px, `daun-700`, dan selalu terlihat.
- **Bilah status bawah:** koneksi (● hijau Online / ● merah Terputus), status kas, jumlah transaksi hari ini.
- Ganti pelanggan ke tingkat harga lain: harga di keranjang langsung berubah, dan baris yang harganya berubah berkedip `tanah-100` sekali.

**Di Kasir Toko Pusat** sidebar mendapat satu menu lagi di bawah Stok: **Permintaan**, dengan angka permintaan cabang yang menunggu (lencana `gabah-500`). Kiri: daftar menunggu (paling lama di atas) dan riwayat. Kanan: tabel barang, diminta, stok cabang, sisa pusat, dan kolom jumlah yang disetujui; tombol **Tolak** (outline) dan **SETUJUI F12**. Jumlah di atas sisa pusat diberi tanda `bata-600` tetapi tetap bisa disetujui. Kalau keranjang melebihi yang boleh dijual, barisnya bertuliskan "8 untuk cabang, bisa dijual 2" di tempat peringatan stok kurang. Komputer kasir cabang tidak berubah.

### 3.2 Pintasan keyboard

| Tombol | Aksi |
|---|---|
| F2 | Fokus kolom scan |
| F3 | Ganti satuan baris aktif |
| F4 | Cari/pilih pelanggan |
| F5 | Pelanggan baru (form cepat) |
| F6 | Tahan transaksi · Shift+F6 buka transaksi ditahan |
| F8 | Cetak ulang struk terakhir |
| F12 | Bayar |
| ↑ ↓ | Pindah baris |
| + / − | Tambah/kurangi jumlah baris aktif |
| Esc | Hapus baris aktif (konfirmasi Enter) / tutup dialog |
| Ctrl+Del | Kosongkan keranjang (konfirmasi) |

### 3.3 Dialog Bayar
```
┌──────────────────────── Pembayaran ───────────────────────┐
│ Total belanja                              Rp186.750      │
│                                                           │
│  [ Tunai  1 ]   [ Transfer  2 ]   [ Bon  3 ]              │
│                                                           │
│  Uang diterima   [        200.000 ]                       │
│  Cepat: [Uang pas] [100rb] [150rb] [200rb] [250rb]        │
│                                                           │
│  + Tambah metode lain (campuran)                          │
│ ───────────────────────────────────────────────────────── │
│  KEMBALIAN                                 Rp13.250       │
│                                         (48 pt, daun-700) │
│                         [ Batal Esc ]  [ Selesai Enter ]  │
└───────────────────────────────────────────────────────────┘
```
- **Bon**: menampilkan sisa bon sekarang, batas, dan sisa bon setelah transaksi. Ada kolom DP opsional. Kalau melewati batas, tombol berubah menjadi **"Minta izin owner"** (`gabah-500`) dan dialog menunggu jawaban dengan pesan "Menunggu persetujuan owner…" yang bisa dibatalkan.
- **Transfer**: pilih rekening tujuan, centang "Dana sudah masuk".
- Setelah Selesai: struk tercetak, laci terbuka (tunai), muncul toast hijau "Transaksi T99-NGW-261216-042 tersimpan · +18 poin", lalu keranjang kosong dan fokus kembali ke scan.

### 3.4 Layar lain
- **Bon & Pelunasan:** cari pelanggan, lalu daftar bon (tanggal, no. transaksi, cabang, sisa), kolom "Bayar sejumlah", metode, Simpan, cetak struk pelunasan.
- **Retur:** scan/ketik no. transaksi, centang barang dan jumlah yang dikembalikan, centang "Kemasan tersegel", pilih kondisi (layak jual / rusak) dan cara pengembalian. Kalau perlu persetujuan, tampil status menunggu seperti bon.
- **Stok:** cari barang untuk melihat stok di cabang ini dan cabang lain, beserta batch kedaluwarsa. Tombol **Ajukan perubahan harga** membuka form: harga sekarang, harga baru, tingkat, masa berlaku, alasan. Ada juga daftar "Pengajuan saya" dengan status masing-masing.
- **Kas:** buka kas (modal awal), catat pengeluaran kas kecil, tutup kas (input per pecahan 100rb, 50rb, …, koin). Ringkasan tutup kas menampilkan *seharusnya / dihitung / selisih*, dan selisih tampil merah kalau melewati ambang.
- **Pelanggan baru (F5):** dialog kecil berisi Nama*, No. HP, Desa/alamat, Tingkat harga (default Eceran). Enter untuk simpan, lalu pelanggan langsung terpilih di transaksi.

### 3.5 Struk (thermal 58/80 mm, hitam-putih)
```
        🌿 TANI 99
   Pestisida & Alat Pertanian
  Cabang Ngawi · Jl. Raya … 12
  ──────────────────────────────
  T99-NGW-261216-042
  16/12/2026 17:42   Kasir: Rina
  Pelanggan: Pak Darmo (Langganan)
  ──────────────────────────────
  Decis 25 EC 100 ml
    2 botol x 38.000      76.000
  Gramoxone 1 L
    1 botol x 92.000      92.000
  Urea Pusri
    2,5 kg x 7.500        18.750
  ──────────────────────────────
  TOTAL                  186.750
  Tunai                  200.000
  Kembali                 13.250
  ──────────────────────────────
  Poin +18 · Saldo poin 358
  Sisa bon Rp1.200.000
  ──────────────────────────────
  Barang tersegel dapat diretur
  maks. 7 hari dengan struk ini.
     Terima kasih, panen berlimpah!
```

---

## 4. Aplikasi GUDANG (PDA SEUIC Android, layar ±4–6 inci, portrait)

### 4.1 Pola umum
- Satu tangan, jempol. Tombol utama selalu **di bawah layar**, lebar penuh, 56 px.
- Tombol scan fisik SEUIC langsung mengisi kolom aktif. Tidak perlu mengetuk kolom terlebih dulu.
- Setiap hasil scan langsung tampil sebagai kartu besar: nama, satuan, foto kecil (kalau ada), stok di lokasi ini.
- Jumlah diisi dengan tombol **− / angka / +** besar. Mengetuk angka membuka keypad numerik.
- Header menampilkan nama lokasi dengan jelas (misalnya "📍 GUDANG PUSAT" atau "📍 Cabang Ngawi") supaya tidak salah lokasi.

### 4.2 Beranda
```
┌──────────────────────────────┐
│ 📍 Cabang Ngawi        Rina ▾│
├──────────────────────────────┤
│ ┌──────────┐  ┌──────────┐   │
│ │ 🚚       │  │ 📋       │   │
│ │ Terima   │  │ Stok     │   │
│ │ kiriman  │  │ opname   │   │
│ │  (2) ●   │  │          │   │
│ └──────────┘  └──────────┘   │
│ ┌──────────┐  ┌──────────┐   │
│ │ 🔍       │  │ ⏳       │   │
│ │ Cek stok │  │ Hampir   │   │
│ │          │  │ ED  (7)  │   │
│ └──────────┘  └──────────┘   │
│ ┌──────────┐                 │
│ │ 📦 Minta │                 │
│ │ barang   │                 │
│ └──────────┘                 │
└──────────────────────────────┘
```
Di Gudang Pusat, isi beranda berganti menjadi: **Barang masuk (supplier)**, **Kirim ke cabang**, **Terima retur cabang**, **Stok opname**, **Cek stok**, **Hampir ED**.

### 4.3 Terima kiriman
```
┌──────────────────────────────┐
│ ← SJ-261216-007  dari Pusat  │
│ 12 jenis · 3 sudah cocok     │
├──────────────────────────────┤
│ [ Scan barang…            ]  │
├──────────────────────────────┤
│ ✅ Decis 25 EC 100 ml        │
│    dikirim 24 · diterima 24  │
│ ⚠ Gramoxone 1 L             │
│    dikirim 12 · diterima 10  │
│    [ Catat alasan selisih ]  │
│ ○ Urea Pusri 50 kg           │
│    dikirim 10 · belum scan   │
│ …                            │
├──────────────────────────────┤
│ [   SELESAI & SIMPAN   ]     │
└──────────────────────────────┘
```
Urutan baris: yang selisih di atas, lalu belum di-scan, lalu yang cocok. Tombol Selesai memunculkan ringkasan selisih sebelum disimpan.

### 4.4 Barang masuk dari supplier (pusat)
Langkah: **Supplier & no. faktur → scan barang → kartu isian** (jumlah, satuan, **tanggal kedaluwarsa** dengan pemilih bulan/tahun yang besar, harga beli) **→ daftar → Simpan semua**. Barcode yang tidak dikenal memunculkan pilihan "Buat produk baru (draft)" atau "Hubungkan ke produk…".

### 4.5 Stok opname
Pilih cakupan (semua / kategori / barang pilihan), lalu scan, isi jumlah fisik per tanggal kedaluwarsa. Stok tercatat tidak ditampilkan selama menghitung. Progres tampil sebagai "86 / 240 barang". Selama berjalan, sesi bisa dijeda dan dilanjutkan. Sebelum ditutup, daftar "Belum dihitung" harus kosong. Saat **Tutup sesi**, tampil ringkasan selisih (merah untuk kurang, biru untuk lebih), staf memilih alasannya, lalu sesi dikirim untuk persetujuan admin atau owner.

---

## 5. Aplikasi MANAJEMEN (iPhone/Android portrait; macOS jendela lebar)

### 5.1 Navigasi
- HP: tab bar bawah dengan **Beranda · Persetujuan (badge) · Laporan · Data · Akun**.
- Mac: sidebar kiri berisi menu yang sama, dan konten memakai 2 kolom (daftar + detail).

### 5.2 Beranda owner (layar yang dibuka setiap malam)
```
┌──────────────────────────────┐
│ Selamat malam, <nama owner>  │
│ Selasa, 16 Des 2026          │
├──────────────────────────────┤
│ OMZET HARI INI               │
│ Rp48.350.000                 │
│ ▲ 12% dari kemarin           │
│ ▲ 4% dari Selasa lalu        │
│ 312 transaksi · Bon baru 6,2jt│
├──────────────────────────────┤
│ PER CABANG                   │
│ Ngawi      12,4jt ▲8%  ✅kas │
│ ██████████████               │
│ Madiun     10,1jt ▼3%  ✅kas │
│ ███████████                  │
│ Caruban     9,8jt ▲21% ⚠kas │
│ ██████████       selisih -45rb│
│ Maospati    8,6jt ▲2%  ○belum│
│ █████████                    │
│ Sine        7,4jt ▼5%  ✅kas │
│ ████████                     │
├──────────────────────────────┤
│ ⏳ 3 menunggu persetujuan  › │
│ 🧾 Piutang total 86,2jt     › │
│ ⚠ 14 barang hampir ED       › │
└──────────────────────────────┘
```
- Angka omzet utama berukuran 40 pt `arang-900`. Panah ▲ `daun-700`, ▼ `bata-600`.
- Bar per cabang memakai satu warna (`daun-700`) dan diurutkan dari omzet terbesar.
- Ketuk cabang untuk melihat detail cabang: penjualan per jam, metode bayar, produk terlaris hari ini, dan ringkasan tutup kas.
- Pilih tanggal di header (Hari ini · Kemarin · pilih tanggal).
- Tarik ke bawah untuk memperbarui.

### 5.3 Persetujuan
Kartu per permintaan, misalnya: "Cabang Caruban · Rina · 17:20 — Decis 25 EC 100 ml (botol, Eceran) Rp38.000 → **Rp36.000**, sampai 31 Des 2026. Alasan: toko sebelah Rp36rb." Di bawahnya ada tombol **Tolak** (outline `bata-600`) dan **Setujui** (`daun-700`), plus kolom catatan opsional.

Notifikasi push berbunyi seperti: "Caruban minta ubah harga Decis → Rp36.000".

### 5.4 Laporan & Data
- Laporan dibuka dari filter atas (periode · lokasi · kategori) dan menampilkan ringkasan angka, grafik sederhana (garis untuk tren, batang untuk perbandingan), lalu tabel. Ada tombol **Ekspor Excel**.
- Data berisi: Produk & harga, Pelanggan, Lokasi, Akun & perangkat, Rekening, Pengaturan. Formulir yang panjang dikerjakan di Mac (2 kolom); di HP cukup untuk mengubah hal kecil.

---

## 6. Status kosong, memuat, dan error
- **Kosong:** kalimat singkat + satu aksi, misalnya "Belum ada kiriman masuk hari ini." atau "Keranjang kosong — scan barang untuk mulai."
- **Memuat:** kerangka abu-abu (skeleton) untuk daftar. Di kasir, tidak pernah ada spinner yang memblokir kolom scan.
- **Error:** jelaskan apa yang terjadi dan apa yang bisa dilakukan, misalnya "Stok Gramoxone 1 L tinggal 1 botol, keranjang berisi 2." disertai tombol "Ubah jumlah". Jangan menampilkan kode error mentah.
- **Koneksi terputus:** bilah tipis `bata-600` di atas berisi "Koneksi terputus — transaksi akan dikirim otomatis saat tersambung", dan tombol Bayar tetap bisa ditekan.

## 7. Aksesibilitas
- Kontras AA, target sentuh ≥ 48 px, dan status tidak hanya dibedakan dengan warna.
- Semua aksi Kasir bisa dijangkau dengan keyboard. Urutan Tab logis, dan fokus terlihat jelas (cincin 2 px `daun-700`).
- Ukuran teks mengikuti setelan sistem di HP (minimal sampai 130%) tanpa merusak tata letak.

## 8. Yang perlu dibuat oleh desainer/pembangun
- Logo final "Tani 99" (daun + teks), versi warna dan hitam-putih untuk struk.
- Komponen bersama: Tombol (utama, sekunder, bahaya, peringatan), Input (teks, angka Rupiah, desimal, tanggal ED), Badge status, Baris keranjang, Kartu scan PDA, Kartu persetujuan, Bar cabang, Toast, Dialog, Bilah koneksi.
- Mockup layar dalam urutan prioritas: Transaksi Kasir → Dialog Bayar → Terima kiriman (PDA) → Beranda owner → Persetujuan → Tutup kas → Barang masuk → Stok opname → sisanya.
