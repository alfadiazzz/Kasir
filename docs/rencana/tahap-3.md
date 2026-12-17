# Rencana Tahap 3 (Gudang) — Tani 99

17 Des 2026 · untuk dias · Status: **disetujui pemilik 17 Des 2026** (B1–B5 sesuai rekomendasi, termasuk usulan bagian D: nominal cepat Dialog Bayar dan ikon Lucide)

Sumber: `docs/prd.md` (§5, §7.10, §11 tahap 3), `docs/desain.md` (§2.5, §2.7, §4), `docs/keputusan.md` (K-001..K-218), `catatan.md` lokal, dan kode di `main` setelah PR #1 (Tahap 2) di-merge 17 Des 2026.

## A. Ringkasan dalam 10 butir

1. **Cakupan sesuai PRD §11 tahap 3:** barang masuk dari supplier, surat jalan pusat → cabang, terima kiriman (dengan selisih), kedaluwarsa (FEFO), cek stok. Ditambah yang ada di desain §4.2 dan matriks PRD §5: **minta barang** (cabang), **kirim balik ke pusat** (retur cabang → pusat), **hampir ED** dan **stok menipis**.
2. **Stok opname tetap Tahap 6**, bon/retur pelanggan/poin tetap Tahap 4, notifikasi push dan laporan tetap Tahap 5. Ubin Stok opname di beranda PDA tampil dengan keterangan "hadir di Tahap 6".
3. **Semua perubahan stok tetap lewat `StokService`** di dalam satu `DB::transaction`, memakai jenis mutasi yang sudah ada: `penerimaan`, `kirim`, `terima`, `rusak`. Setiap mutasi menunjuk dokumennya (penerimaan atau surat jalan).
4. **Barang masuk** disimpan sekaligus (atomik): supplier, no. faktur, baris (produk, satuan yang di-scan, jumlah, ED, harga beli). Satuan diubah ke satuan dasar, batch per ED dibuat/ditambah, HPP rata-rata produk diperbarui.
5. **Surat jalan dua langkah:** *draf* (dibuat Admin di Manajemen atau staf pusat di PDA, boleh dari permintaan cabang) → *dikirim* (staf pusat scan barang, batch dipilih FEFO, stok pusat berkurang, status "dalam perjalanan") → *diterima* (cabang).
6. **Terima kiriman** di PDA cabang sesuai mockup desain §4.3: scan, bandingkan dengan surat jalan, catat alasan selisih (kurang/lebih/rusak), ringkasan sebelum simpan. Stok cabang bertambah sebesar yang benar-benar diterima; selisih tercatat dan terlihat oleh Admin.
7. **PDA SEUIC** memakai scanner bawaan dalam mode "keyboard/wedge" (sama seperti scanner USB kasir), jadi kolom scan yang aktif langsung terisi. Pola layar: satu tangan, tombol utama 56 px di bawah, kartu scan besar, jumlah − / angka / + (desain §4.1).
8. **Manajemen** mendapat: daftar Barang masuk (lihat), Surat jalan (buat draf, pantau status, lihat selisih, bagikan PDF), Supplier, stok minimum per produk per lokasi, dan lengkapi produk draft.
9. **Pekerjaan sisa yang dijanjikan** ikut di PR ini: `actions/checkout@v4` → `@v5` di CI (peringatan Node 20).
10. **Cara kerja sama seperti Tahap 2:** TDD, test server di MySQL 8, test Flutter per paket, `catatan.md` lokal diperbarui tiap commit (tidak di-push), tanpa baris kontributor AI. Commit di branch dijaga sedikit (target ±6, bukan 16) dan PR di-merge dengan **Squash and merge** oleh pemilik.

## B. Pertanyaan yang menghalangi

Lima hal ini mengubah apa yang dibangun. Rekomendasi saya ada di tiap butir, jadi cukup jawab "setuju" kalau cocok, atau sebut nomor yang ingin diubah.

**B1. Harga beli diisi staf gudang, padahal "harga modal" hanya untuk Owner.** PRD §7.10a meminta harga beli per satuan diisi saat barang masuk (oleh staf gudang pusat), sementara matriks §5 membatasi "Harga modal & laba" untuk Owner.

- *Rekomendasi:* staf gudang pusat **boleh mengisi** harga beli saat barang masuk (dari faktur), tapi **tidak bisa melihat** HPP rata-rata, harga beli penerimaan lama, maupun nilai rupiah stok. Setelah disimpan, harga beli penerimaan hanya terlihat oleh Owner (Admin tidak, sesuai [usulan] di §5). Harga beli boleh dikosongkan; kalau kosong, HPP rata-rata tidak berubah dan penerimaan itu ditandai "harga beli belum ada" untuk dilengkapi Owner.

**B2. Barang yang dikirim berlebih atau rusak di jalan.** PRD §7.10c: stok cabang bertambah sebesar yang benar-benar diterima, selisih diteruskan ke admin. Untuk *kurang* jelas (barang hilang di jalan). Untuk *lebih*, barangnya keluar dari pusat tanpa tercatat, jadi stok pusat di sistem terlalu tinggi.

- *Rekomendasi:*
  - **Kurang:** cabang menerima jumlah yang datang; sisanya tercatat sebagai "hilang di jalan" di surat jalan (tidak kembali ke stok pusat).
  - **Rusak:** masuk stok cabang sebagai batch kondisi `rusak` (tidak bisa dijual, tidak ikut FEFO), mutasi jenis `rusak`.
  - **Lebih:** masuk stok cabang, dan **stok pusat dikurangi sebesar kelebihan itu** (FEFO, mutasi `kirim` dengan referensi surat jalan yang sama), karena barangnya memang keluar dari pusat. Kalau stok pusat tidak cukup, kelebihan tetap diterima di cabang dan ditandai untuk dicek di opname.
  - Semua selisih tampil di Manajemen → Surat jalan dengan badge merah "Selisih" sampai Admin menandai "sudah dicek".

**B3. Salah input barang masuk setelah disimpan.** Penerimaan disimpan atomik dan stok langsung bertambah. Kalau staf salah ketik jumlah atau ED, apa jalan koreksinya? (Opname baru ada di Tahap 6.)

- *Rekomendasi:* **Batalkan penerimaan** oleh Owner/Admin dari Manajemen (atau di PDA dengan PIN Owner/Admin, memakai otorisasi sekali pakai yang sudah ada dari Tahap 2), **di hari yang sama** dan hanya kalau batch dari penerimaan itu masih utuh (belum terjual/terkirim). Stok dikurangi lewat mutasi balik, HPP dihitung ulang, lalu staf memasukkan ulang yang benar. Lewat dari itu, koreksi menunggu opname (Tahap 6).

**B4. Siapa yang menentukan ED saat cabang menerima?** Surat jalan membawa batch ber-ED dari pusat. Di PDA cabang, staf hanya scan barang.

- *Rekomendasi:* cabang **tidak mengisi ED**. Jumlah yang diterima dibagikan ke batch yang dikirim urut FEFO (ED terdekat dulu dianggap datang), jadi ED di cabang mengikuti ED pusat. Kartu barang di PDA menampilkan ED yang tercatat (mis. "ED 03/2027") supaya staf bisa melihat kalau barang fisik berbeda dan mencatatnya sebagai selisih.

**B5. Fitur pelengkap: ikut Tahap 3 sekarang atau ditunda?**
  - (a) **Minta barang** dari PDA cabang (daftar produk + jumlah; pusat/Admin mengubahnya jadi draf surat jalan),
  - (b) **Kirim balik ke pusat** (alur surat jalan yang sama dengan arah cabang → pusat; ubin "Terima retur cabang" di PDA pusat),
  - (c) **Stok minimum per produk per lokasi** untuk daftar "stok menipis" (diatur Admin di Manajemen; belum ada tabelnya),
  - (d) **PDF surat jalan** dari Manajemen (bagikan/cetak dari Mac/HP; PDA tidak mencetak).

- *Rekomendasi:* **keempatnya ikut Tahap 3.** Semuanya memakai tabel dan layar yang sama dengan surat jalan, dan ubinnya sudah ada di desain §4.2. Tanpa (c), ubin "stok menipis" kosong.

**Membantu tapi tidak menghalangi:** model PDA SEUIC yang dipakai (mis. AUTOID 9/Q9/UTouch) dan apakah scanner-nya bisa disetel ke mode keyboard. Saya akan membuat kolom scan yang menerima input keyboard; kalau model tertentu hanya mengirim broadcast intent, saya tambahkan penerimanya sesudah tahu modelnya.

## C. Rencana Tahap 3

### C1. Area yang berubah

```
server/
├─ database/migrations/2026_12_18_*      ← supplier, penerimaan, surat jalan, permintaan, stok minimum
├─ app/Services/  SupplierService · PenerimaanService · SuratJalanService
│                 PermintaanBarangService · StokInfoService (hampir ED, menipis) · HppService
├─ app/Support/Hak.php                    ← hak baru (C3)
├─ config/tani99.php                      ← pengaturan baru (C7)
└─ tests/Feature/  PenerimaanTest · SuratJalanTest · TerimaKirimanTest · PermintaanTest · StokInfoTest …
packages/core/lib/src/
├─ model/    supplier, penerimaan, surat_jalan, permintaan, batch info
├─ api/      api_gudang.dart
└─ komponen/ KartuScan (PDA), PenghitungJumlah (− / angka / +), PemilihEd (bulan/tahun besar)
apps/gudang/lib/
├─ beranda.dart        ← ubin aktif per jenis lokasi + badge jumlah
├─ scan/               kolom scan wedge, bunyi bip/gagal
├─ masuk/              barang masuk (pusat) + produk draft
├─ kirim/              surat jalan: daftar draf, scan & kirim (pusat; juga kirim balik dari cabang)
├─ terima/             terima kiriman (cabang; juga terima retur di pusat)
├─ minta/              minta barang (cabang)
└─ stok/               cek stok, hampir ED, stok menipis
apps/manajemen/lib/layar/
└─ barang_masuk.dart · surat_jalan.dart · supplier.dart · stok_minimum.dart · (produk draft di layar Produk)
.github/workflows/ci.yml                   ← checkout@v5
```

### C2. Skema tabel Tahap 3

Uang `BIGINT` Rupiah, jumlah `DECIMAL(15,3)` satuan dasar, waktu WIB (K-101). Hanya menambah tabel. Tabel lama yang disentuh: `persetujuan` tidak, `produk` tidak (status `draft` sudah ada).

| Tabel | Kolom penting | Catatan |
| --- | --- | --- |
| `supplier` | nama (unik), telepon, alamat, aktif | Staf pusat boleh menambah langsung dari layar barang masuk |
| `penerimaan` | nomor `PB-<YYMMDD>-<urut>`, lokasi_id (pusat), supplier_id, no_faktur, tgl_faktur, dibuat_oleh, status (selesai/batal), dibatalkan_oleh, diotorisasi_oleh, alasan_batal | Unik (supplier_id, no_faktur) supaya faktur tidak masuk dua kali |
| `penerimaan_baris` | penerimaan_id, produk_id, satuan_produk_id, jumlah, faktor, jumlah_dasar, tgl_kedaluwarsa, harga_beli_satuan (boleh kosong, B1), batch_id | `harga_beli_*` disembunyikan dari selain Owner |
| `surat_jalan` | nomor `SJ-<YYMMDD>-<urut>`, asal_lokasi_id, tujuan_lokasi_id, arah (kirim/kembali), status (draf/dikirim/diterima/batal), permintaan_id, dibuat_oleh, dikirim_oleh/pada, diterima_oleh/pada, selisih_dicek_oleh/pada, catatan | |
| `surat_jalan_baris` | surat_jalan_id, produk_id, satuan_produk_id, jumlah_rencana, jumlah_dikirim_dasar, jumlah_diterima_dasar, jumlah_rusak_dasar, alasan_selisih | |
| `surat_jalan_batch` | surat_jalan_baris_id, batch_asal_id, tgl_kedaluwarsa, jumlah_dasar, diterima_dasar, batch_tujuan_id | "Dalam perjalanan" = baris di sini pada surat jalan berstatus `dikirim` (tanpa lokasi bayangan) |
| `permintaan_barang` (+ `_baris`) | lokasi_id, status (menunggu/diproses/ditolak/selesai), dibuat_oleh, catatan; baris: produk, satuan, jumlah | B5a |
| `stok_minimum` | produk_id, lokasi_id, jumlah_dasar | Unik (produk, lokasi). B5c |

Penomoran memakai `Services\Penomoran` dari Tahap 2 (kunci `FOR UPDATE`).

### C3. Endpoint (`/api/v1`) dan hak

| Kelompok | Endpoint | Siapa |
| --- | --- | --- |
| Supplier | `GET/POST /supplier`, `PATCH /supplier/{id}` | Baca & tambah: Owner, Admin, staf pusat. Ubah/nonaktif: Owner, Admin |
| Barang masuk | `POST /penerimaan` (wajib Idempotency-Key) · `GET /penerimaan?tanggal=` · `GET /penerimaan/{id}` · `POST /penerimaan/{id}/batalkan` (B3) | Buat: staf pusat di PDA pusat. Lihat: Owner, Admin, staf pusat (tanpa harga beli kecuali Owner) |
| Produk draft | `POST /produk/draft` (nama, satuan dasar, barcode, punya ED) · `POST /produk/{id}/hubungkan-barcode` | Staf pusat. Mengaktifkan draft: Owner/Admin di layar Produk yang sudah ada |
| Surat jalan | `POST /surat-jalan` (draf) · `PATCH /surat-jalan/{id}` · `POST /surat-jalan/{id}/kirim` (wajib Idempotency-Key) · `POST /surat-jalan/{id}/terima` (wajib Idempotency-Key) · `POST /surat-jalan/{id}/batal` (hanya draf) · `POST /surat-jalan/{id}/selisih-dicek` · `GET /surat-jalan?status=&arah=` · `GET /surat-jalan/{id}` · `GET /surat-jalan/{id}/pdf` | Draf: Admin, staf pusat (dan staf cabang untuk arah kembali). Kirim: staf lokasi asal. Terima: staf lokasi tujuan. Selisih dicek: Admin, Owner |
| Permintaan | `POST /permintaan-barang` · `GET /permintaan-barang` · `POST /permintaan-barang/{id}/proses` (→ draf SJ) · `.../tolak` | Buat: staf cabang. Proses/tolak: Admin, staf pusat |
| Stok info | `GET /stok/hampir-ed?lokasi=` · `GET /stok/menipis?lokasi=` · `PUT /stok-minimum` | Lihat: semua (K-118). Atur minimum: Owner, Admin |

Hak baru di `Hak.php` (+ baris `HakAksesTest::matriks()`): `supplier.lihat`, `supplier.kelola`, `penerimaan.buat`, `penerimaan.lihat`, `penerimaan.batalkan`, `produk.draft`, `suratjalan.buat`, `suratjalan.kirim`, `suratjalan.terima`, `suratjalan.cek_selisih`, `permintaan.buat`, `permintaan.proses`, `stok.atur_minimum`. Aksi stok di PDA hanya dari perangkat Gudang di lokasi staf itu (K-104).

### C4. Layar per aplikasi

**Gudang (PDA, portrait, body 18 / jumlah 28, tombol 56 px):**

1. **Beranda** (desain §4.2): header "📍 lokasi" + nama staf. Cabang: Terima kiriman (badge jumlah SJ masuk), Stok opname (Tahap 6), Cek stok, Hampir ED (badge), Minta barang, Kirim balik, Stok menipis. Pusat: Barang masuk, Kirim ke cabang (badge draf), Terima retur cabang (badge), Stok opname (Tahap 6), Cek stok, Hampir ED.
2. **Barang masuk** (§4.4): supplier (cari/tambah) & no. faktur → scan → kartu isian (jumlah, satuan, ED bulan/tahun besar bila `punya_kedaluwarsa`, harga beli) → daftar → **Simpan semua**. Barcode tidak dikenal → "Buat produk baru (draft)" atau "Hubungkan ke produk…". Daftar tersimpan lokal sampai berhasil dikirim (koneksi putus tidak menghapus isian).
3. **Kirim ke cabang:** pilih draf (atau buat baru: tujuan) → scan barang, jumlah per baris, tanda bila beda dari rencana → **Kirim** (ringkasan dulu). Stok kurang ditolak dengan nama barangnya.
4. **Terima kiriman** (§4.3): urutan selisih → belum scan → cocok; "Catat alasan selisih" (kurang/lebih/rusak + catatan); **Selesai & simpan** menampilkan ringkasan selisih.
5. **Minta barang, Kirim balik:** scan + jumlah → kirim.
6. **Cek stok:** scan → stok lokasi ini dan semua lokasi, per batch ED dan kondisi.
7. **Hampir ED / Stok menipis:** daftar dengan badge status §2.5 (gabah untuk hampir ED/menipis, bata untuk sudah lewat ED/habis).
8. Bunyi bip / gagal dua kali (§2.7), bisa dimatikan di pengaturan perangkat.

**Manajemen:**

1. **Data › Supplier.**
2. **Stok › Barang masuk:** daftar per tanggal, detail; harga beli hanya untuk Owner; tombol Batalkan (B3).
3. **Stok › Surat jalan:** buat draf (tujuan, produk, jumlah), daftar per status, detail per baris dan batch, badge "Selisih" + tombol "Sudah dicek", bagikan PDF.
4. **Stok › Permintaan barang:** proses jadi draf SJ atau tolak.
5. **Stok › Stok minimum:** per lokasi, cari produk, isi minimum.
6. **Data › Produk:** filter "Draft" untuk dilengkapi (satuan, harga) lalu diaktifkan.

**Kasir:** tidak berubah, kecuali menu Stok ikut menampilkan "dalam perjalanan" untuk cabangnya.

### C5. Urutan kerja (±6 commit)

Setiap langkah: test dulu → kode → test hijau → `catatan.md` lokal diperbarui.

1. **Server dasar:** migrasi C2, model, hak C3 + matriks, supplier, penomoran.
2. **Server barang masuk:** penerimaan atomik, HPP rata-rata (C6), produk draft, batalkan (B3).
3. **Server surat jalan & permintaan:** draf → kirim (FEFO) → terima (selisih, B2/B4), kirim balik, permintaan, hampir ED, stok menipis, PDF, seeder demo (supplier, 2 SJ dalam perjalanan ke Ngawi, 1 permintaan, minimum stok).
4. **core + Gudang:** model & `ApiGudang`, komponen PDA, beranda, barang masuk, kirim, terima, minta, kirim balik, cek stok, hampir ED, menipis.
5. **Manajemen + CI:** layar C4, `checkout@v5`.
6. **Dokumentasi:** `docs/keputusan.md` K-301.., README, `docs/rencana/tahap-3.md`, checklist uji di PDA SEUIC untuk pemilik.

### C6. Aturan hitung

- **HPP rata-rata** (per satuan dasar, seluruh lokasi): `hpp_baru = (stok_total_lama × hpp_lama + jumlah_masuk × harga_beli_dasar) ÷ (stok_total_lama + jumlah_masuk)`; bila `hpp_lama` kosong → harga beli baris itu. Kirim/terima antar lokasi tidak mengubah HPP. Pembatalan penerimaan menghitung ulang dengan rumus terbalik.
- **Harga beli dasar** = harga beli per satuan ÷ faktor satuan, disimpan 4 desimal.
- **Produk ber-ED wajib ED** saat masuk (K-107); ED yang sudah lewat ditolak, ED < `ed_peringatan_gudang_hari` diberi peringatan tapi boleh.
- **Kirim** memakai `kurangiFefo` (batch baik, belum lewat ED, K-117). **Terima** memakai `tambah` ke batch cabang dengan ED yang sama (B4).

### C7. Pengaturan baru (bisa diubah Owner)

- `ed_peringatan_gudang_hari` sudah ada (90).
- `penerimaan_batal_hari` = 0 (hanya hari yang sama, B3).
- `suratjalan_selisih_ambang` = 0 (selisih sekecil apa pun ditandai).

### C8. Yang belum bisa saya uji sendiri

Scanner fisik SEUIC, ukuran layar PDA asli, dan bunyi. Saya uji dengan emulator Android ukuran 5 inci dan input keyboard; checklist uji di PDA akan disiapkan di langkah 6.

## D. Masih terbuka dari tahap sebelumnya (tidak menghalangi Tahap 3)

- **Uji Windows Tahap 2** (`docs/uji-windows-tahap-2.md`) belum dilaporkan: cetak RAW, laci, kecepatan scan, ukuran label.
- **Nominal cepat Dialog Bayar:** sekarang tetap dari pengaturan `kas_tombol_cepat`. Usul: tambahkan tombol "Uang pas" + dua pembulatan ke atas dari total (mis. total Rp137.500 → Rp140.000, Rp150.000), sisanya tetap dari pengaturan. Bisa dikerjakan kecil di PR Tahap 3 kalau pemilik setuju.
- **Ikon Lucide:** belum diputuskan. Usul: pakai paket `lucide_icons_flutter` di semua aplikasi mulai Tahap 3, ganti ikon Material yang ada pelan-pelan.
