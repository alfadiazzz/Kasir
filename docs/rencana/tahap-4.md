# Rencana Tahap 4 (Bon, retur, poin) — Tani 99

17 Des 2026 · untuk dias · Status: **DISETUJUI pemilik 17 Des 2026 21.33 WIB** (B1–B6 sesuai rekomendasi + bagian D). Keputusan pelaksanaan: `docs/keputusan.md` K-401..K-412.

Sumber: `docs/prd.md` (§3, §5, §7.5–7.9, §11 tahap 4), `docs/desain.md` (§3.1, §3.3–3.5, §5.3), `docs/keputusan.md` (K-001..K-317), `catatan.md` lokal, dan kode di `main` setelah PR #2 (Tahap 3) di-merge 17 Des 2026.

## A. Ringkasan dalam 10 butir

1. **Cakupan sesuai PRD §11 tahap 4:** pembayaran **Bon** (dengan DP), **batas bon** + izin Owner bila lewat batas, **pelunasan** di cabang mana pun (alokasi ke bon tertua), **retur** dengan syarat, dan **poin** (mengumpulkan saja, tanpa tukar hadiah, PRD §3).
2. **Tetap di tahap lain:** notifikasi push, beranda owner, dan laporan + ekspor Excel tetap Tahap 5; stok opname Tahap 6. Persetujuan bon dan retur memakai tab **Persetujuan** Manajemen yang sudah ada (diperbarui otomatis), belum dengan push.
3. **Satu transaksi database untuk semuanya:** transaksi + pengurangan stok + pembayaran + bon + poin disimpan sekaligus. Retur juga: stok kembali + uang keluar / bon berkurang + poin berkurang dalam satu `DB::transaction`.
4. **Stok tetap hanya lewat `StokService`.** Retur memakai jenis mutasi `retur` yang sudah ada di enum, kembali ke **batch asal** transaksi (tersegel → kondisi baik, rusak → kondisi `rusak`, tidak bisa dijual).
5. **Bon bukan "pembayaran".** Transaksi boleh `dibayar < total` hanya untuk pelanggan terdaftar; sisanya menjadi satu baris `bon` milik transaksi itu. Sisa bon pelanggan selalu dihitung dari tabel `bon`, dan baris pelanggan dikunci `FOR UPDATE` supaya dua cabang tidak bisa sama-sama melewati batas pada detik yang sama.
6. **Poin dihitung dari uang yang benar-benar masuk** ke sebuah transaksi (bayar di muka + pelunasan − uang retur), dibulatkan ke bawah per transaksi, memakai tarif yang dipotret saat transaksi. Setiap perubahan menulis baris `poin_riwayat`, jadi versi 2 tinggal menambah "pengurangan poin".
7. **Tutup kas ikut berubah:** uang seharusnya = modal + penjualan tunai + **pelunasan tunai − retur tunai** − pengeluaran (PRD §7.9).
8. **Kasir:** menu **Bon & Pelunasan** dan **Retur** (sekarang bertulisan "hadir di Tahap 4") diaktifkan, tab **Bon** di Dialog Bayar, panel pelanggan menampilkan sisa bon / batas / poin, struk menampilkan poin dan sisa bon, plus struk pelunasan dan struk retur.
9. **Manajemen:** batas bon (Owner) dan saldo + riwayat poin di Data › Pelanggan, kartu persetujuan bon dan retur di tab Persetujuan, dan layar **Bon** (piutang per cabang + bon terlama) yang sederhana.
10. **Cara kerja sama seperti Tahap 3:** TDD, test server di MySQL 8, test Flutter per paket, `catatan.md` lokal diperbarui tiap commit (tidak di-push), tanpa baris kontributor AI, author = git config pemilik. Commit di branch dijaga sedikit (±6) dan PR di-merge pemilik dengan **Squash and merge**.

## B. Pertanyaan yang menghalangi

Enam hal ini mengubah apa yang dibangun. Rekomendasi saya ada di tiap butir, jadi cukup jawab "setuju" kalau cocok, atau sebut nomor yang ingin diubah.

**B1. Batas bon bawaan dan izin lewat batas.** Pelanggan belum punya kolom batas bon. Matriks PRD §5 menyebut batas bon diatur Owner saja.

- *Rekomendasi:*
  - Kolom `batas_bon` di pelanggan, hanya bisa diubah **Owner** di Manajemen. Pelanggan baru (termasuk yang didaftarkan kasir) mendapat nilai pengaturan `bon_batas_bawaan` = **Rp0**. Artinya bon pertama pelanggan baru selalu perlu izin Owner sampai Owner mengisi batasnya. Ini paling aman untuk uang; kalau Owner ingin pelanggan baru langsung boleh bon kecil, cukup ubah angka pengaturan.
  - Kalau sisa bon setelah transaksi melewati batas, tombol menjadi **"Minta izin owner"** (desain §3.3). Kasir menunggu di dialog ("Menunggu persetujuan owner…", bisa dibatalkan, keranjang tidak hilang). Owner menyetujui dari tab Persetujuan di HP.
  - Izin **sekali pakai**, terikat pelanggan + cabang + jumlah bon maksimum yang diminta, berlaku `persetujuan_kasir_berlaku_menit` (30 menit). Kalau isi keranjang berubah sehingga bon lebih besar, izin harus diminta ulang.
  - Alternatif di tempat: kalau Owner sedang di toko, **PIN Owner** di komputer kasir (otorisasi sekali pakai yang sudah ada dari Tahap 2) juga bisa mengizinkan. Hanya Owner, bukan Admin, sesuai PRD §7.6.

**B2. Cara menghitung poin.** PRD §7.5: poin dari nilai yang sudah dibayar, untuk bon diberikan saat pelunasan, retur mengurangi poin transaksi asal.

- *Rekomendasi:* poin sebuah transaksi = **bulat ke bawah (uang bersih yang masuk untuk transaksi itu ÷ tarif)**, dengan uang bersih = bayar di muka (tunai/transfer, termasuk DP) + pelunasan yang dialokasikan ke bon transaksi itu − uang yang dikembalikan lewat retur. Setiap kali angka itu berubah, server menghitung ulang dan menulis selisihnya ke `poin_riwayat`. Contoh dengan tarif Rp10.000: belanja Rp186.750 lunas → +18; bon Rp500.000 dengan DP Rp100.000 → +10 sekarang, lalu +40 saat lunas.
  - Tarif dipotret di transaksi, jadi kalau Owner mengubah `poin_per_rupiah`, transaksi lama tidak ikut berubah.
  - Pelanggan "Umum" tidak mendapat poin. Void mengembalikan semua poin transaksi itu.
  - Dengan cara ini saldo poin tidak bisa negatif dan tidak ada sisa pembulatan yang menumpuk.

**B3. Uang retur dikembalikan ke mana, dan barangnya masuk batch mana.** PRD §7.8: uang (tunai/transfer) atau pengurangan bon kalau transaksi asal memakai bon.

- *Rekomendasi:*
  - Nilai retur = jumlah dikembalikan × harga per satuan **di transaksi asal** (bukan harga hari ini), dibulatkan seperti subtotal (K-207).
  - Kalau transaksi asal masih punya sisa bon, nilai retur **mengurangi sisa bon dulu**; sisanya dikembalikan sebagai uang. Kasir memilih **tunai** (bawaan, mengurangi kas laci dan wajib kas hari ini terbuka) atau **transfer** (dicatat dengan keterangan, misalnya nomor rekening pelanggan).
  - Barang kembali ke **batch asal** yang tercatat di `transaksi_baris_batch` (ED terjauh dulu). Kondisi "layak jual" → batch baik; "rusak" → batch kondisi `rusak` di cabang itu.
  - **"Kemasan tersegel" wajib dicentang**; tanpa centang, retur tidak bisa disimpan (PRD §7.8).
  - Satu transaksi boleh diretur beberapa kali, tetapi jumlah per baris tidak boleh melebihi yang terjual dikurangi yang sudah diretur. Tukar barang = retur + transaksi baru (PRD).

**B4. Retur yang tidak memenuhi syarat** (lewat 7 hari, beda cabang, atau nilainya ≥ Rp500.000).

- *Rekomendasi:* ketiganya **tidak ditolak mati**, tetapi perlu persetujuan **Owner atau Admin** dengan mekanisme yang sama seperti B1 (dari HP lewat tab Persetujuan, atau PIN Owner/Admin di tempat). Kartu persetujuan menyebut alasannya, misalnya "lewat 9 hari" atau "dibeli di Caruban". Dengan begitu pengecualian tetap bisa, tapi selalu tercatat siapa yang mengizinkan.
  - Retur yang menunggu persetujuan **belum mengubah stok atau uang**. Setelah disetujui, kasir menekan "Proses" (saat itulah uang diserahkan), jadi kas laci tetap cocok.
  - Pelanggan "Umum" tanpa struk tidak bisa retur (transaksinya tidak bisa ditemukan). Pelanggan terdaftar tanpa struk bisa dicari dari riwayat belanjanya.

**B5. Koreksi kalau kasir salah input pelunasan atau retur.** Void transaksi sudah ada (hari yang sama, kas masih buka, PIN Owner/Admin). Pelunasan dan retur belum punya jalan koreksi.

- *Rekomendasi:*
  - **Batalkan pelunasan** dan **batalkan retur** dengan aturan yang sama persis seperti void: hari yang sama, sesi kas masih terbuka, PIN Owner/Admin, alasan wajib. Semua efeknya dibalik (alokasi bon, stok, poin, kas).
  - **Void transaksi ditolak** kalau transaksi itu sudah punya pelunasan atau retur yang aktif; batalkan itu dulu. Ini mencegah uang dan poin "hilang" di antara dokumen.

**B6. Seberapa banyak bagian Manajemen ikut Tahap 4.** PRD §7.7 meminta laporan bon terlama dan piutang per cabang, sementara laporan umumnya Tahap 5.

- *Rekomendasi:* ikut Tahap 4 secukupnya supaya bon bisa langsung dipakai dan ditagih:
  - Data › Pelanggan: batas bon (Owner), sisa bon, saldo poin, daftar bon, riwayat poin.
  - Tab Persetujuan: kartu "bon lewat batas" dan "retur", diperbarui otomatis tiap 30 detik + badge jumlah.
  - Layar **Bon**: total piutang per cabang, daftar bon terlama (umur hari), ketuk untuk melihat pelanggan.
  - Ekspor Excel dan push notifikasi tetap Tahap 5.

**Membantu tapi tidak menghalangi:** apakah toko memakai **jatuh tempo** bon (misalnya "bayar setelah panen")? PRD tidak menyebutnya. Saya tidak membuatnya di Tahap 4; layar Bon menampilkan umur bon dalam hari, cukup untuk menagih saat panen.

## C. Rencana Tahap 4

### C1. Area yang berubah

```
server/
├─ database/migrations/2026_12_19_*      ← bon, pelunasan, retur, poin; kolom baru pelanggan/transaksi; enum persetujuan
├─ app/Services/Bon/    BonService · PelunasanService · PoinService
├─ app/Services/Retur/  ReturService
├─ app/Services/        TransaksiService (bon + poin) · KasService (pelunasan & retur tunai) · OtorisasiService (aksi baru)
├─ app/Support/Hak.php                    ← hak baru (C3)
├─ config/tani99.php                      ← pengaturan baru (C7)
└─ tests/Feature/  BonTest · PelunasanTest · ReturTest · PoinTest · PersetujuanKasirTest · KasTest (diperluas)
packages/core/lib/src/
├─ model/    tahap4.dart (bon, pelunasan, retur, poin, persetujuan kasir)
└─ api/      api_kasir.dart (+bon, pelunasan, retur, poin, persetujuan)
apps/kasir/lib/
├─ transaksi/  dialog_bayar.dart (tab Bon + DP + minta izin) · panel pelanggan (sisa bon/batas/poin)
├─ bon/        layar Bon & Pelunasan + struk pelunasan
├─ retur/      layar Retur + struk retur
└─ struk/      escpos.dart (poin, sisa bon, struk pelunasan, struk retur)
apps/manajemen/lib/layar/
└─ pelanggan.dart (batas bon, poin, bon) · persetujuan.dart (kartu bon & retur) · bon.dart (baru)
```

### C2. Skema tabel Tahap 4

Uang `BIGINT` Rupiah, jumlah `DECIMAL(15,3)` satuan dasar, waktu WIB (K-101).

| Tabel | Kolom penting | Catatan |
| --- | --- | --- |
| `pelanggan` (ubah) | + `batas_bon` (default dari pengaturan), + `saldo_poin` | `saldo_poin` = cache dari `poin_riwayat`, diperbarui dalam transaksi yang sama |
| `transaksi` (ubah) | + `bon` (sisa yang jadi bon saat dibuat), + `poin_tarif`, + `poin_diberikan` | `dibayar < total` hanya bila `bon > 0` dan pelanggan terdaftar |
| `bon` | transaksi_id (unik), pelanggan_id, lokasi_id, jumlah, terbayar, berkurang_retur, status (belum_lunas/lunas/batal), persetujuan_id | Sisa = jumlah − terbayar − berkurang_retur (kolom turunan, CHECK ≥ 0) |
| `pelunasan` | nomor `PL-<kode>-<YYMMDD>-<urut>`, pelanggan_id, lokasi_id, perangkat_id, sesi_kas_id, kasir_id, jumlah, metode (tunai/transfer), uang_diterima, kembalian, rekening_id, referensi, status (selesai/batal) + kolom pembatalan | Lokasi = cabang tempat membayar (uangnya masuk kas cabang itu) |
| `pelunasan_alokasi` | pelunasan_id, bon_id, jumlah | Bon tertua dulu (tanggal transaksi, lalu id) |
| `retur` | nomor `RT-<kode>-<YYMMDD>-<urut>`, transaksi_id, lokasi_id, perangkat_id, sesi_kas_id, kasir_id, nilai, kurangi_bon, uang_kembali, metode_uang, referensi, status (menunggu/disetujui/ditolak/selesai/batal), alasan_pengecualian, persetujuan_id, diotorisasi_oleh + kolom pembatalan | Menunggu/disetujui = belum mengubah stok/uang |
| `retur_baris` | retur_id, transaksi_baris_id, jumlah, jumlah_dasar, kondisi (baik/rusak), nilai | |
| `retur_baris_batch` | retur_baris_id, batch_asal_id, batch_tujuan_id, jumlah_dasar | Jejak batch untuk pembatalan |
| `poin_riwayat` | pelanggan_id, perubahan (+/−), saldo_setelah, sumber (transaksi/pelunasan/retur/void/batal), sumber_id, transaksi_id, pengguna_id | Hanya ditambah, tidak pernah diubah/dihapus (seperti `mutasi_stok`) |
| `persetujuan` (ubah) | enum `jenis` + `bon_lewat_batas`, `retur`; + `berlaku_sampai`, `dipakai_pada` | Satu tabel untuk semua jenis (K-111) |

Penomoran memakai `Services\Penomoran` (kunci `FOR UPDATE`).

### C3. Endpoint (`/api/v1`) dan hak

| Kelompok | Endpoint | Siapa |
| --- | --- | --- |
| Transaksi (ubah) | `POST /transaksi` menerima `bon` (+ `persetujuan_id` atau `token` PIN Owner bila lewat batas). Respons menambah `poin`, `saldo_poin`, `sisa_bon` | Staf cabang di Kasir |
| Bon | `GET /pelanggan/{id}/bon` · `GET /bon?lokasi=&urut=terlama` · `GET /bon/ringkasan` (piutang per cabang) | Staf: pelanggan mana pun (bon bisa dilunasi di cabang mana pun). Daftar & ringkasan: Owner, Admin |
| Pelunasan | `POST /pelunasan` (wajib Idempotency-Key) · `GET /pelunasan?tanggal=` · `GET /pelunasan/{id}` · `POST /pelunasan/{id}/batalkan` (B5) | Buat: staf cabang di Kasir. Batalkan: token PIN Owner/Admin |
| Retur | `GET /transaksi/cari-retur?nomor=` (sisa yang bisa diretur per baris + syarat yang dilanggar) · `POST /retur` (wajib Idempotency-Key; langsung selesai atau jadi menunggu) · `POST /retur/{id}/proses` (setelah disetujui) · `POST /retur/{id}/batalkan` · `GET /retur?tanggal=` · `GET /retur/{id}` | Staf cabang di Kasir. Batalkan: token PIN Owner/Admin |
| Persetujuan kasir | `POST /persetujuan/bon` · `GET /persetujuan/{id}` (kasir menanyakan status tiap 5 detik) · `POST /persetujuan/{id}/batalkan` (kasir membatalkan permintaan) | Minta: staf cabang. Putuskan: endpoint persetujuan yang sudah ada |
| Poin | `GET /pelanggan/{id}/poin` (riwayat) | Semua yang boleh melihat pelanggan |
| Pelanggan (ubah) | `PATCH /pelanggan/{id}` menerima `batas_bon` | Owner saja |

Hak baru di `Hak.php` (+ baris `HakAksesTest::matriks()`): `bon.lihat`, `bon.laporan`, `pelunasan.buat`, `pelunasan.batalkan`, `retur.ajukan`, `retur.batalkan`, `pelanggan.atur_batas_bon` (Owner), `persetujuan.bon` (memutuskan bon: Owner), `persetujuan.retur` (memutuskan retur: Owner, Admin). Aksi baru untuk token PIN: `izin_bon` (Owner), `izin_retur`, `batalkan_pelunasan`, `batalkan_retur` (Owner/Admin).

### C4. Layar per aplikasi

**Kasir (Windows):**

1. **Panel pelanggan** (desain §3.1): sisa bon, batas, poin di bawah nama pelanggan; sisa bon yang melewati batas tampil `gabah` + ikon + teks (desain §1.4).
2. **Dialog Bayar → tab Bon (Alt+3)** (§3.3): sisa bon sekarang, batas, sisa setelah transaksi, kolom DP opsional (tunai/transfer seperti tab lain). Lewat batas → tombol "Minta izin owner" `gabah-500` → dialog menunggu (bisa dibatalkan) dengan pilihan "PIN Owner di sini". Tab Bon nonaktif untuk "Umum".
3. **Bon & Pelunasan** (§3.4): F4 cari pelanggan → daftar bon (tanggal, no. transaksi, cabang, jumlah, terbayar, sisa) → "Bayar sejumlah" + metode → ringkasan alokasi ("lunas: 2 bon, sebagian: 1 bon") → Simpan → struk pelunasan. Tab "Pelunasan hari ini" dengan cetak ulang dan Batalkan (PIN).
4. **Retur** (§3.4): scan/ketik no. transaksi (atau cari dari riwayat pelanggan) → baris yang masih bisa diretur → centang + jumlah, "Kemasan tersegel" (wajib), kondisi (layak jual / rusak) → ringkasan: berkurang dari bon / uang dikembalikan + metode → Simpan. Kalau perlu persetujuan: status menunggu seperti bon, lalu "Proses". Tab "Retur hari ini" dengan Batalkan (PIN).
5. **Struk** (§3.5): baris "Poin +18 · Saldo poin 358" dan "Sisa bon RpX"; catatan retur memakai `retur_maks_hari`. Struk pelunasan (alokasi per bon, sisa bon) dan struk retur (barang, nilai, cara pengembalian).
6. **Toast** setelah bayar: "… tersimpan · +18 poin". **Tutup kas**: ringkasan menambah baris "Pelunasan tunai" dan "Retur tunai".
7. **Offline:** transaksi bon tetap lewat antrean B3 (Tahap 2); kalau server menolak (mis. lewat batas), masuk tahanan. **Pelunasan dan retur hanya saat online** (tombol nonaktif bila terputus), karena uang keluar/masuk harus tercatat lebih dulu.

**Manajemen:**

1. **Data › Pelanggan:** batas bon (hanya Owner bisa ubah), sisa bon, saldo poin, tab Bon dan tab Riwayat poin.
2. **Persetujuan:** kartu "Bon lewat batas" (pelanggan, cabang, kasir, sisa sekarang → sesudah, batas) dan kartu "Retur" (no. transaksi, barang, nilai, alasan pengecualian). Setujui/Tolak sesuai hak (B1, B4). Diperbarui otomatis tiap 30 detik.
3. **Bon (baru):** total piutang semua cabang dan per cabang, daftar bon terlama (umur hari), filter cabang.

**Gudang:** tidak berubah.

### C5. Urutan kerja (±6 commit)

Setiap langkah: test dulu → kode → test hijau → `catatan.md` lokal diperbarui.

1. **Server dasar:** migrasi C2, model (poin_riwayat & bon tidak bisa dihapus), hak C3 + matriks, pengaturan C7, penomoran PL/RT.
2. **Server bon + poin:** `TransaksiService` menerima bon (kunci baris pelanggan, cek batas, izin sekali pakai, PIN Owner), `PoinService` (hitung ulang per transaksi, C6), void mengembalikan poin dan menolak bila sudah ada pelunasan/retur (B5), `PelunasanService` (alokasi bon tertua, batalkan), `KasService` (pelunasan tunai).
3. **Server retur + seeder:** `ReturService` (syarat → langsung/menunggu, batch asal, kurangi bon dulu, uang, poin, batalkan), persetujuan bon & retur di layanan persetujuan, ringkasan piutang, kas (retur tunai). Seeder demo: batas bon untuk pelanggan langganan, beberapa bon (satu lebih dari 60 hari), satu pelunasan, satu retur, satu persetujuan bon menunggu.
4. **core + Kasir:** model & API, tab Bon di Dialog Bayar + menunggu izin, panel pelanggan, Bon & Pelunasan, Retur, struk (poin, sisa bon, pelunasan, retur), tutup kas.
5. **Manajemen:** Pelanggan (batas bon, poin, bon), kartu persetujuan bon & retur, layar Bon.
6. **Dokumentasi:** `docs/keputusan.md` K-401.., README, `docs/rencana/tahap-4.md`, tambahan checklist uji Windows (struk pelunasan & retur di printer asli).

### C6. Aturan hitung

- **Bon saat transaksi:** `bon = total − dibayar`, hanya untuk pelanggan terdaftar dan aktif. Sisa bon pelanggan = Σ sisa `bon` berstatus belum lunas di **semua cabang**. Lewat batas bila `sisa_sekarang + bon > batas_bon`.
- **Pelunasan:** jumlah ≤ sisa bon pelanggan (tidak ada saldo titipan). Alokasi ke bon tertua dulu; bon yang sisanya 0 menjadi `lunas`. Tunai boleh dengan kembalian (uang diterima ≥ jumlah).
- **Nilai retur per baris:** `bulat(jumlah_retur × harga_satuan_asal)` (setengah ke atas, K-207); untuk baris yang diretur habis, nilai = sisa subtotal baris supaya total retur tidak pernah melebihi yang dibayar.
- **Retur pada transaksi bon:** `kurangi_bon = min(nilai, sisa bon transaksi)`, `uang_kembali = nilai − kurangi_bon`.
- **Poin transaksi:** `floor((dibayar_di_muka + Σ alokasi pelunasan − Σ uang_kembali retur) ÷ poin_tarif)`; selisih dengan `poin_diberikan` ditulis ke `poin_riwayat`.
- **Kas:** seharusnya = modal + tunai penjualan + tunai pelunasan − tunai retur − pengeluaran; dokumen batal tidak dihitung.

### C7. Pengaturan baru (bisa diubah Owner)

- `poin_per_rupiah` (10.000), `retur_maks_hari` (7), `retur_batas_persetujuan` (500.000) **sudah ada** sejak Tahap 1, sekarang benar-benar dipakai.
- `bon_batas_bawaan` = 0 (batas bon pelanggan baru, B1).
- `persetujuan_kasir_berlaku_menit` = 30 (masa berlaku izin bon/retur dari HP).

### C8. Yang belum bisa saya uji sendiri

Cetak struk pelunasan/retur di printer thermal asli dan alur menunggu izin dengan Owner memakai HP sungguhan. Saya uji dengan test widget, VM Windows Parallels (seperti Tahap 2), dan Manajemen di simulator iPhone/macOS; baris uji tambahan masuk checklist uji Windows.

## D. Masih terbuka dari tahap sebelumnya (tidak menghalangi Tahap 4)

- **Commit "Selaraskan tampilan Flutter dengan desain Figma Tani 99 v1.0" (c65f905)** ada di branch lokal `tahap-3-gudang` setelah PR #2 di-merge, dan belum di-push atau masuk PR. Usul: saya buka **PR kecil tersendiri** untuk commit itu dulu (supaya ditinjau terpisah), lalu Tahap 4 dibuat dari `main` sesudahnya. Kalau lebih suka, bisa juga ikut di PR Tahap 4.
- **Uji perangkat keras** belum dilakukan pemilik: PDA SEUIC (`docs/uji-pda-tahap-3.md`) dan kasir Windows asli (cetak RAW di printer thermal, laci, scanner, label).
- Perubahan lokal `server/.env.example` (DB root) dan `docs/rencana/rencana-tahap-3.md` (belum di-track) tetap dibiarkan, tidak ikut di-commit.
