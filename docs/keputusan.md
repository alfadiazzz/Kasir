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

## Tahap 2 (Kasir jualan) — disetujui pemilik B1–B4 + keputusan teknis

**K-201 · B1 Pelanggan baru dari kasir selalu Eceran.** Tingkat harga (Langganan/Grosir) dan status aktif hanya diubah Owner/Admin di Manajemen (`pelanggan.atur_tingkat`).

**K-202 · B2 Void.** Hanya di hari yang sama dan selama sesi kas transaksi itu masih terbuka; wajib token otorisasi Owner/Admin (PIN staf ditolak). Stok kembali ke batch asal lewat `StokService`.

**K-203 · B3 Bayar saat offline.** Tombol Bayar tetap bisa ditekan; struk dan laci baru jalan setelah server menyimpan. Kiriman ulang memakai `Idempotency-Key` yang sama, jadi tercatat sekali. Transaksi yang ditolak server setelah antre (mis. stok habis) dipindah ke "tahanan" supaya kasir memutuskan.

**K-204 · B4 Cetak label** (EAN-13 + nama + harga Eceran) ada di menu Stok Kasir lewat printer yang sama dengan struk. Ukuran kertas label belum diuji di perangkat keras.

**K-205 · Pelanggan "Umum"** = `pelanggan_id` kosong, bukan baris khusus.

**K-206 · Harga selalu dari server.** Harga di aplikasi hanya tampilan; selisih → 409 dan keranjang diperbarui.

**K-207 · Pembulatan.** Subtotal dibulatkan ke rupiah terdekat (setengah ke atas); total tidak dibulatkan lagi.

**K-208 · Transaksi ditahan** disimpan lokal di komputer itu dan tidak menahan stok.

**K-209 · Kas lewat tengah malam.** Transaksi hanya masuk ke sesi kas hari ini; kas kemarin wajib ditutup sebelum kas baru dibuka. Staf pusat tidak punya kas (403 dari gate `kas.kelola`).

**K-210 · Token otorisasi sekali pakai 2 menit** untuk aksi Owner/Admin dari perangkat staf, supaya PIN tidak ikut tersimpan di catatan idempotensi.

**K-211 · HPP rata-rata dipotret per baris transaksi** untuk laporan laba Tahap 5.

**K-212 · Penyimpanan lokal Kasir = berkas JSON** (tulis atomik tmp+rename), bukan drift/sqlite. Alasan: ribuan produk muat di memori, tanpa dependensi native di Windows. Ganti ke sqlite bila katalog jauh lebih besar. *Menyimpang dari C12 rencana.*

**K-213 · Cetak RAW lewat `winspool.drv` (dart:ffi) langsung**, bukan paket win32. Hanya diuji dengan analyzer di Mac; wajib diuji di Windows.

**K-214 · Sinkron katalog** berhalaman dengan kursor (batas memori PHP CLI 128M), inkremental dengan `>=` pada `sejak`; penghapusan keras terdeteksi dari `jumlah_produk/jumlah_satuan` lalu klien sinkron penuh. `kode_internal` dipetakan klien ke satuan dasar.

**K-215 · Setelan Kasir** (tombol cepat, ED, pecahan kas, ambang selisih) dibaca dari `GET /pengaturan` (semua peran boleh baca) dan disimpan ke disk.

**K-216 · Tab dialog Bayar** memakai Alt+1/Alt+2 (angka polos dipakai untuk mengetik nominal).

**K-217 · Versi minimum.** `GerbangSesi` (core) memeriksa `GET /versi/{aplikasi}` saat dibuka lalu tiap 5 menit; di bawah minimum → layar "perlu diperbarui". Tanpa jaringan aplikasi tetap bisa dipakai (kasir offline tidak boleh terkunci).

**K-218 · Admin melihat tapi tidak memutuskan** persetujuan harga (`harga.putuskan` = Owner); rekening transfer hanya Owner yang mengubah.

## Tahap 3 (Gudang) — disetujui pemilik 17 Des 2026: B1–B5 sesuai rekomendasi + bagian D

**K-301 · B1 Harga beli** boleh kosong saat barang masuk; HPP dihitung dari baris yang berharga. Harga beli dan tanda "harga beli belum lengkap" hanya dikirim server ke yang boleh `hpp.lihat` (Owner).

**K-302 · B2 Selisih surat jalan.** Kurang = hilang di jalan (tidak kembali ke stok pusat). Rusak = masuk batch kondisi `rusak` di cabang (mutasi `rusak`). Lebih = stok pusat dikurangi FEFO sebesar kelebihan; bila pusat kosong tetap diterima dengan ED batch terakhir. **Alasan wajib** untuk setiap baris yang selisihnya melebihi `suratjalan_selisih_ambang` (bawaan 0) atau ada yang rusak (422 bila kosong). SJ berselisih tampil merah di Manajemen sampai Owner/Admin menekan "Sudah dicek".

**K-303 · B3 Batal barang masuk** oleh Owner/Admin (atau staf pusat dengan token PIN Owner/Admin aksi `batalkan_penerimaan`), dalam `penerimaan_batal_hari` (bawaan 0 = hari yang sama) dan hanya bila batch dari penerimaan itu masih utuh. HPP dihitung balik. Faktur unik (supplier, no_faktur) hanya di antara penerimaan aktif, jadi faktur yang dibatalkan bisa dimasukkan ulang.

**K-304 · B4 Terima kiriman** dibagi ke batch kiriman urut ED (FEFO), yang baik dulu lalu yang rusak.

**K-305 · B5** permintaan barang cabang, kirim balik (retur) cabang → pusat, stok minimum per produk per lokasi, dan PDF surat jalan semuanya ikut Tahap 3.

**K-306 · HPP rata-rata tertimbang** dihitung atas stok seluruh lokasi **termasuk yang dalam perjalanan**; kirim/terima antar lokasi tidak mengubah HPP.

**K-307 · "Dalam perjalanan"** = baris `surat_jalan_batch` pada SJ berstatus `dikirim`, tanpa lokasi bayangan. `GET /stok?produk_id=` ikut mengembalikannya; Kasir menampilkan yang menuju cabangnya saja.

**K-308 · Hak `otorisasi.minta`** (semua staf) menggantikan `transaksi.batalkan` sebagai syarat meminta token PIN, karena staf pusat juga perlu (batal barang masuk).

**K-309 · Terima dikirim per `produk_id`** (baik/rusak dalam satuan dasar). Produk yang muncul dua kali dalam satu SJ dengan satuan berbeda digabung ke satuan dasar.

**K-310 · Owner hanya melihat surat jalan** (tidak membuat draf); draf dibuat Admin (Manajemen) atau staf (PDA). Produk draft dari PDA tanpa kategori masuk kategori "Belum dikategorikan" dan dilengkapi di Manajemen (filter "Draft").

**K-311 · Aksi stok gudang hanya dari perangkat Gudang** di lokasi staf (`Support\Pda::pastikan`, sejalan K-104).

**K-312 · ED diisi bulan/tahun** di PDA dan disimpan sebagai tanggal terakhir bulan itu.

**K-313 · Draf barang masuk di PDA disimpan di memori aplikasi**, tidak di disk: aman dari koneksi putus (isian tidak hilang), tetapi hilang bila aplikasi ditutup. *Menyimpang sedikit dari C4 "tersimpan lokal".* Ganti ke disk bila di lapangan sering terjadi aplikasi tertutup.

**K-314 · PDF surat jalan dibuat di aplikasi Manajemen** (paket `pdf` + `printing`, tombol Bagikan PDF), bukan endpoint server `/pdf`. Alasan: tanpa pustaka PDF di PHP, langsung bisa dibagikan dari Mac/HP. *Menyimpang dari C3.*

**K-315 · Nominal cepat Dialog Bayar:** "Uang pas" + dua pembulatan ke atas dari sisa (kelipatan 10rb, 50rb, 100rb) + nominal `kas_tombol_cepat` yang belum muncul. Kelipatan pembulatan ditulis di kode (aturan tampilan, bukan angka bisnis); minta dijadikan pengaturan bila perlu.

**K-316 · Ikon Lucide** (`lucide_icons_flutter`, diekspor dari core) dipakai di kerangka ketiga aplikasi dan semua layar Tahap 3; layar lama diganti bertahap.

**K-317 · Uji kontrak JSON ke server sungguhan.** Uji Windows menemukan dua bug yang lolos karena test aplikasi memakai data palsu (katalog tanpa bungkus `data`, lokasi sesi kas tanpa `jenis`). Fixture kini mengikuti respons server, dan `packages/core/test/kontrak_server_test.dart` (opsional, butuh `T99_SERVER` + token) membaca semua respons GET penting dengan model aplikasi.

**K-318 · Baris penomoran dibuat di luar transaksi.** `Penomoran::siapkan()` (INSERT IGNORE) dipanggil sebelum `DB::transaction` di penjualan, barang masuk, dan surat jalan; `berikut()` lalu hanya mengunci baris yang sudah ada. Alasan: `SELECT ... FOR UPDATE` pada baris yang belum ada memasang gap lock dan menyebabkan deadlock pada transaksi pertama hari itu (uji paralel 17 Des 2026: 33 dari 102 gagal 500). Transaksi tersebut juga diberi 3 percobaan sebagai pengaman.

**K-319 · 409 "sedang diproses" bukan penolakan.** Middleware Idempotensi memberi `data.kode` (`sedang_diproses`, `kunci_dipakai`). Antrean kirim Kasir membiarkan penjualan dengan `sedang_diproses` tetap di antrean dan mengirim ulang dengan kunci yang sama; 409 lain (harga berubah, kunci dipakai) tetap ditolak ke tahanan. Bila server menjawab "sedang diproses" lebih dari 2 menit, kasir diingatkan sekali agar tidak membayar ulang.

## Tahap 4 (Bon, retur, poin) — disetujui pemilik 17 Des 2026 21.33 WIB: B1–B6 sesuai rekomendasi + bagian D

**K-401 · Batas bon & izin lewat batas (B1).** `pelanggan.batas_bon` hanya diubah Owner (`pelanggan.atur_batas_bon`); pelanggan baru mendapat pengaturan `bon_batas_bawaan` (Rp0). Lewat batas → server menolak 422 dengan `data.izin_bon`; izin berupa persetujuan Owner dari HP (`persetujuan_id`, sekali pakai, terikat pelanggan + cabang + bon maksimum, berlaku `persetujuan_kasir_berlaku_menit` = 30) atau token PIN **Owner saja** (aksi `izin_bon`, subjek = id pelanggan). Baris pelanggan dikunci `FOR UPDATE` saat transaksi bon supaya dua cabang tidak sama-sama lolos batas.

**K-402 · DP bon tanpa kembalian.** Di transaksi bon, pembayaran adalah DP (tunai dan/atau transfer, boleh kosong), harus lebih kecil dari total, dan **tidak menghasilkan kembalian**: uang tunai yang diterima dicatat seluruhnya sebagai DP. Kalau pembayaran menutup total, kasir memakai tab Tunai/Transfer. *Detail yang tidak disebut rencana.*

**K-403 · Poin (B2).** Poin transaksi = ⌊uang bersih masuk ÷ tarif⌋, uang bersih = pembayaran di muka + alokasi pelunasan − uang kembali retur. Setiap perubahan dihitung ulang dan selisihnya ditulis ke `poin_riwayat` (hanya tambah). Tarif dipotret di `transaksi.poin_tarif`. Umum tanpa poin; void mengembalikan semua poin transaksi.

**K-404 · Saldo poin & sisa bon di struk cetak ulang** menampilkan angka **saat dicetak ulang**, bukan saat transaksi (server tidak memotret saldo per transaksi). Baris "Poin +X" tetap poin transaksi itu.

**K-405 · Retur: nilai, urutan uang, dan stok (B3).** Nilai = jumlah × harga di transaksi asal. Nilai mengurangi sisa bon transaksi dulu, sisanya uang tunai (bawaan, kas harus buka) atau transfer (keterangan). Stok kembali dengan **ED batch asal** ke **cabang tempat retur dilakukan** (batch baik atau rusak sesuai kondisi). Untuk retur di cabang yang sama ini berarti batch asal; untuk retur beda cabang (pengecualian yang disetujui) barang masuk stok cabang yang menerimanya, karena barangnya memang ada di sana. *Menyempurnakan B3 ("batch asal") untuk kasus beda cabang.*

**K-406 · Pengecualian retur (B4)** — lewat `retur_maks_hari`, beda cabang, atau nilai ≥ `retur_batas_persetujuan` — menjadi retur **menunggu** + persetujuan jenis `retur` (Owner/Admin, hak `persetujuan.retur`), atau langsung selesai dengan token PIN Owner/Admin (aksi `izin_retur`, subjek = id transaksi). Menunggu/disetujui belum mengubah stok/uang; kasir menekan **Proses** setelah disetujui. Pelanggan terdaftar tanpa struk: Kasir memilih transaksi dari riwayat belanja pelanggan.

**K-407 · Koreksi (B5).** Batalkan pelunasan dan batalkan retur yang selesai = aturan void (hari yang sama, kas buka, PIN Owner/Admin, alasan wajib) dan membalik semua efek. Retur menunggu/disetujui cukup dibatalkan kasir dengan alasan. Void transaksi ditolak bila ada retur aktif atau bon sudah terbayar.

**K-408 · Persetujuan satu pintu.** `PersetujuanService` memutuskan semua jenis: harga & bon = Owner (`harga.putuskan`, `persetujuan.bon`), retur = Owner/Admin (`persetujuan.retur`). Rute setujui/tolak kini `can:persetujuan.lihat` lalu hak per jenis dicek di layanan. Kasir meminta izin bon dengan hak `persetujuan.minta` (staf cabang) dan menanyakan status tiap 5 detik; Manajemen menyegarkan tab Persetujuan tiap 30 detik. Hak baca retur untuk kasir: `retur.lihat`. *Nama hak `persetujuan.minta` dan `retur.lihat` ditambahkan di luar daftar rencana.*

**K-409 · `PersetujuanResource` dibungkus `{data}` secara manual** (`bungkus()`): Laravel tidak membungkus resource yang array-nya sudah punya kunci `data`. Ini juga memperbaiki bug laten Tahap 2: Kasir `ajukanHarga` membaca `data` yang salah.

**K-410 · Pelunasan dan retur hanya online** (tombol nonaktif saat terputus), dengan Idempotency-Key tetap per formulir. Transaksi bon tetap lewat antrean offline B3; kalau server menolak (mis. lewat batas), penjualan masuk tahanan.

**K-411 · Alokasi pelunasan bon tertua dulu**, lintas cabang; uang pelunasan masuk kas cabang tempat membayar (`ringkasan kas`: `pelunasan_tunai/transfer`, `retur_tunai/transfer`; uang seharusnya = modal + tunai + pelunasan tunai − retur tunai − pengeluaran).

**K-412 · Satu commit server** untuk rencana C5 langkah 1–3 (migrasi, layanan, API) karena ketiganya saling bergantung dan test-nya ditulis bersama; branch Tahap 4 berisi 6 commit. *Menyimpang dari pembagian langkah C5 (hanya pembagian commit, isinya sama).*

**K-413 · Pola K-318 untuk nomor Tahap 4.** Pelunasan (`PL-`) dan retur (`RT-`) memanggil `Penomoran::siapkan()` sebelum `DB::transaction`, sama seperti penjualan, supaya pelunasan/retur pertama hari itu tidak deadlock. Diuji dengan `MengamatiPenomoran`.

## Perbaikan hasil uji Tahap 4 — disetujui pemilik 22 Des 2026

**K-414 · Teks lewat batas bon** (keputusan pemilik): "Lebih Rp<kelebihan> dari batas Rp<batas>. Perlu izin Owner." menggantikan "Melewati batas RpX. Perlu izin Owner." di dialog Bayar.

**K-415 · Kas yang sudah ditutup tetap dikembalikan `GET /kas/aktif`** (status `tutup`), tidak diubah menjadi `null`. Alasannya: K-209 (satu kas per komputer per hari) membuat buka kas kedua ditolak, jadi Kasir tidak boleh menawarkannya. Klien yang membedakan: layar Kas menampilkan "· ditutup" dengan uang dihitung dan selisih, tanpa tombol Tutup kas/Catat pengeluaran; layar Transaksi hanya terbuka bila `status == 'buka'`. Bon/Retur tetap memakai pesan "Buka kas dulu…" dari server. Server tidak berubah; kontrak ini dikunci oleh test `KasTest`.

**K-416 · Satu percobaan kirim per Idempotency-Key di antrean Kasir.** Penyebab B1: `kirimSekarang` memasukkan penjualan ke antrean lalu menunggu tulis disk (lambat di Windows). Kalau detak timer 5 detik jatuh di tengahnya, timer ikut mengirim penjualan yang sama, dan `kirimSekarang` mendapati kunci sedang dipakai sehingga mengembalikan "menunggu"; toast "Menunggu koneksi…" menimpa toast sukses. Kalau timer sudah selesai lebih dulu, penjualan terkirim dua kali dengan kunci sama (server aman karena idempotensi, tetapi struk/laci bisa dua kali). Sekarang percobaan yang sedang berjalan disimpan sebagai `Future` per kunci dan dipegang sebelum tulis disk; pemanggil kedua menunggu hasil yang sama. Hasilnya: tepat satu kiriman, satu struk/laci, dan toast sesuai hasil sebenarnya.

**K-417 · "Transaksi hari ini" diambil ulang setiap tab dibuka** (`FutureProvider.autoDispose`), disegarkan setelah penjualan dari antrean tersimpan, dan punya tombol Muat ulang.

**K-418 · Temuan kecil uji Tahap 4 ikut diperbaiki.** (a) Tombol "Uang pas"/nominal cepat mengembalikan fokus ke kolom uang, jadi Enter langsung menyelesaikan pembayaran; di Windows klik tombol melepas fokus kolom. (b) Jumlah retur di atas "maks" ditandai di kolom dan tombol simpan dimatikan (dihitung dalam perseribu tanpa float); server tetap memeriksa ulang. (c) Retur yang menunggu/disetujui hanya tampil di "Belum diproses", tidak diulang di "Retur hari ini".

**K-419 · Setelah kas hari ini ditutup, layar Kasir hanya menampilkan "Kas hari ini sudah ditutup."** tanpa tombol Buka kas (keputusan pemilik 22 Des 2026), karena buka kas kedua hari itu pasti ditolak (K-209). Pesan galat jumlah retur di atas maks dipindah ke bawah tabel ("<barang>: lebih dari maks X."), sementara kolom isiannya cukup berbingkai merah. Sebelumnya teks di kolom 90 px terpotong jadi "Lebih d…".

## Tahap 5 — Manajemen: beranda, laporan, notifikasi (rencana disetujui pemilik 22 Des 2026)

Rencana: `docs/rencana/tahap-5.md`. B1–B5 disetujui sesuai rekomendasi. Butir bertanda † adalah pilihan pelaksanaan yang tidak disebut di rencana.

**K-501 · Omzet (B2)** = penjualan selesai (tunai + transfer + bon) − retur yang diproses hari itu. Void tidak dihitung, pelunasan ditampilkan terpisah. Satu rumus di `OmzetService` dipakai beranda, laporan, dan Excel; test memastikan ketiganya sama. Hari yang masih berjalan dibandingkan sampai jam yang sama. Pembanding nol atau negatif tampil "–".

**K-502 · Laba kotor (B3)** memakai harga modal saat barang dijual. Penjualan tanpa harga modal dipisah sebagai "Belum ada harga modal" (sudah dikurangi returnya), sehingga selalu berlaku omzet = modal + laba + tanpa modal.† Retur rusak mengurangi laba sebesar nilai retur.

**K-503 · Admin (B4)** tidak menerima laba dan harga modal dari server, termasuk di Excel. Nilai stok untuk Admin memakai harga eceran pusat.†

**K-504 · Semua laporan berformat sama**† (ringkasan, grafik, catatan, tabel, dengan tipe tiap kolom dari server). Aplikasi cukup satu layar dan Excel satu penulis; laporan baru tidak butuh kode aplikasi. Tabel 50 baris per halaman.

**K-505 · Batas ekspor Excel**† `laporan_ekspor_maks_baris` (bawaan 50.000) selain `laporan_maks_hari` (366). Di atas itu server menolak dengan saran memperpendek periode atau memilih satu cabang.

**K-506 · Beranda.**† Menunggu persetujuan, piutang, dan hampir kedaluwarsa selalu keadaan sekarang, walau tanggal yang dipilih sudah lewat. Hampir kedaluwarsa dihitung per produk, bukan per batch. Terlaris diurutkan menurut omzet. Cabang nonaktif tetap muncul kalau ada penjualan. Cabang dianggap tutup hanya kalau semua kasnya tutup, dan selisih yang tampil adalah yang terbesar.

**K-507 · Notifikasi (B1)** lewat Firebase, dikirim dari antrean setelah permintaan tersimpan. Penerima ditentukan saat mengirim: akun yang berhak memutuskan jenis itu dan sesinya masih hidup, jadi keluar, dinonaktifkan, atau dicabut langsung menghentikan notifikasi. Tanpa kunci Firebase tidak ada yang diantrekan. Pengiriman diulang hanya kalau tidak satu HP pun menerima, supaya tidak ada yang mendapat dua kali.†

**K-508 · Aplikasi jalan tanpa Firebase.** `google-services.json` opsional: tanpa berkas itu Android tetap bisa dibangun dan aplikasi hanya tidak menerima notifikasi. Memakai alamat *token* FCM; penggantinya (FID) ditandai baru oleh `firebase_messaging` 17 tetapi belum dipakai di server.†

**K-509 · Riwayat persetujuan** berisi yang disetujui dan ditolak saja; permintaan yang dibatalkan kasir tidak tampil.† Menyetujui sekarang juga membuka dialog catatan opsional, jadi butuh satu ketukan lagi.

**K-510 · Menyimpan Excel**† dengan dialog simpan di Mac dan lembar bagikan di HP (`share_plus`, paket baru).

**K-511 · Baris cabang menampilkan rupiah penuh,**† bukan "12,4jt", supaya bisa dicocokkan dengan laporan.

## Tahap 6A — Stok opname (rencana disetujui pemilik 22 Des 2026)

Rencana: `docs/rencana/tahap-6.md`. B1–B3 disetujui sesuai rekomendasi. Butir bertanda † adalah pilihan pelaksanaan yang tidak disebut di rencana.

**K-601 · Yang menyetujui selisih (B3): Admin pusat dan Owner.** Ini mengubah matriks PRD §5, yang tadinya hanya memberi Owner hak melihat. Notifikasi tetap hanya ke Admin. Pilihannya menyetujui semua, atau mengembalikan barang tertentu; stok belum berubah sampai semuanya disetujui.

**K-602 · Menghitung tanpa melihat stok tercatat (B1).** Server tidak mengirim angka sistem atau selisih ke PDA sebelum sesi ditutup; PDA hanya tahu tanggal mana yang tercatat. Nilai rupiah hanya dikirim ke Manajemen: Owner menurut harga modal, Admin menurut eceran pusat (K-503). Menu lain di PDA mengikuti K-613.

**K-603 · Barang belum dihitung (B2)** tidak dianggap habis. Sesi "Semua barang" dan "Per kategori" baru bisa ditutup setelah setiap barang yang masih punya stok tercatat dihitung atau dinyatakan "Memang tidak ada". Cakupan rak diganti "Barang pilihan".

**K-604 · Yang diterapkan adalah selisih, bukan angka fisik.** Selisih = fisik − stok tercatat saat barang dihitung, jadi penjualan boleh jalan terus. Contoh: sistem 10, fisik 7, terjual 2 sebelum disetujui, hasil akhirnya 5.

**K-605 · Penanda stok.** Saat barang dibuka, PDA menerima id mutasi terakhir barang itu di lokasinya dan mengirimnya kembali saat menyimpan. Kalau sudah ada mutasi baru, server menolak dan barang dihitung ulang. "Tambah" memeriksa hal yang sama terhadap hitungan pertama. Batch dikunci dulu, baru mutasi terakhir dibaca, supaya penjualan yang baru selesai pasti terlihat.†

**K-606 · Setiap tanggal dan kondisi yang tercatat wajib dijawab,** termasuk 0. Kalau tidak, server menolak dan menyebut tanggal yang terlewat.†

**K-607 · Stok tidak cukup saat disetujui.** Barang itu dikembalikan untuk dihitung ulang, persetujuannya dicatat "ditolak" dengan keterangan, dan tidak ada stok yang berubah termasuk barang lain. Pengiriman berikutnya membuat persetujuan baru.

**K-608 · Satu sesi per lokasi sampai disetujui,**† termasuk selama menunggu pusat, karena sesi kedua bisa mengoreksi selisih yang sama dua kali. Dijaga oleh indeks unik di database.

**K-609 · Batal hanya sebelum sesi pernah ditutup.**† Sesudah angka sistem tampil, selisih tidak bisa dihilangkan dengan membatalkan sesi. Karena alasan yang sama, pada putaran hitung ulang hanya barang yang dikembalikan pusat yang bisa dihitung lagi.

**K-610 · Alasan per selisih:**† "Hilang" hanya untuk yang kurang, "Dimusnahkan" hanya untuk barang rusak atau lewat kedaluwarsa yang kurang, "Lainnya" wajib berketerangan. Alasan yang dipilih ikut mengisi selisih lain barang yang sama yang masih kosong.

**K-611 · Laporan Selisih opname.** Harga modal dan eceran disimpan saat disetujui, jadi laporan lama tidak berubah kalau harga berubah.† Kurang dan lebih dihitung bersih per barang per sesi, sehingga tertukar tanggal atau pindah ke stok rusak tidak menambah keduanya.† Kerugian selisih tidak masuk laba kotor, dan HPP rata-rata tidak berubah.

**K-612 · Koneksi putus saat menyimpan hitungan.**† Isian di PDA dikunci sampai server menjawab, supaya pengiriman ulang memakai isi dan Idempotency-Key yang sama dan "Tambah" tidak tercatat dua kali.

**K-613 · Angka stok disembunyikan di PDA selama opname berjalan** (keputusan pemilik 22 Des 2026). Selama sesi berstatus dihitung, termasuk saat hitung ulang, server tidak mengirim jumlah stok lokasi itu ke perangkat Gudang; setelah ditutup atau dibatalkan, angkanya tampil lagi. Berlaku di Cek stok (tanpa jumlah, ED, maupun total), Hampir ED (nama dan tanggal tetap, tanpa jumlah), Stok menipis (daftar dikosongkan, karena masuk daftar saja sudah menunjukkan kisaran stok), dan pesan "stok tidak cukup" saat mengirim barang.† PDA cabang lain juga tidak melihat angka lokasi itu.† Kasir dan Manajemen tidak berubah.

## Tahap 6B — Siap dipakai di toko (rencana disetujui pemilik 22 Des 2026)

**K-614 · Kiriman yang tersangkut karena server mati.** Penjualan, pelunasan, retur, dan proses retur menyimpan Idempotency-Key di barisnya sendiri, dalam transaksi database yang sama, dengan indeks unik. Kiriman ulang diputuskan dari baris itu: kalau sudah ada, struknya dikembalikan; kalau belum, disimpan. Baris lama tanpa kunci tetap sah. "Masih diproses" ditentukan oleh kunci baris di database (`FOR UPDATE NOWAIT`), bukan oleh batas waktu, karena database melepasnya sendiri saat server mati.† Kunci yang sudah tercatat dari komputer lain, atau dengan isi berbeda, ditolak.† Rute lain tetap memakai K-319.

**K-615 · Bon awal dari buku lama.** Disimpan sebagai bon tanpa transaksi, dengan tanggal bon dan cabangnya. Masuk piutang dan batas bon, dan dilunasi seperti bon biasa (tertua dulu); uang pelunasannya masuk kas pada hari dibayar. Tidak masuk omzet, laba, atau kas saat diimpor, dan tidak memberi poin, termasuk saat dilunasi. Di layar dan struk namanya "Bon awal".

**K-616 · Impor pelanggan.** Kolom `kode_lokasi` ditambahkan karena piutang dilaporkan per cabang; wajib hanya kalau ada sisa bon.† Orang yang sama dikenali dari nomor HP, atau nama + desa kalau tanpa nomor.† Pelanggan yang sudah terdaftar tidak diubah, hanya bon awalnya yang ditambahkan.† Setiap baris bon punya sidik unik, jadi berkas yang sama tidak menggandakan bon walau pelanggannya sudah diubah atau bonnya sudah lunas. Bon awal kedua untuk pelanggan dan cabang yang sama lewat berkas lain ditolak.† Owner dan Admin boleh mengimpor, tetapi `batas_bon` hanya bisa diisi Owner (PRD §5).†

**K-617 · Scan kamera di Gudang** memakai `mobile_scanner` 7.5.1 (rilis 11 Des 2026, penerbit terverifikasi, BSD-3), diperiksa di pub.dev dan GitHub 22 Des 2026; 8.0.0 masih beta. Pembaca barcodenya ikut di dalam APK, jadi jalan tanpa internet dan tanpa Google Play, dengan tambahan ukuran sekitar 3–10 MB. Tombol kamera ada di setiap kolom scan; satu kali buka membaca satu barcode. Izin kamera baru diminta saat tombolnya ditekan. ITF dan Codabar tidak dibaca karena mudah salah.† Scanner PDA tidak berubah, dan PDA tanpa kamera tetap bisa memasang aplikasinya.

**K-618 · Kunci tanda tangan APK.** Build rilis Gudang dan Manajemen membaca `android/key.properties` (di-`.gitignore`) dan gagal dengan pesan jelas kalau berkas, isian, atau kuncinya tidak ada; tidak pernah jatuh ke kunci debug. Kuncinya dibuat dan disimpan pemilik: `docs/panduan-kunci-apk.md`.

**K-619 · Backup.** `tani99:backup` jalan setiap hari pukul 23.30 WIB (`BACKUP_JAM`), memeriksa berkasnya utuh, lalu mengirimnya lewat rclone ke `BACKUP_TUJUAN`. rclone dipilih karena tujuannya bisa diganti (Google Drive, S3, SFTP) tanpa mengubah kode.† Foto bukti transfer toko online ikut dikirim ke `BACKUP_TUJUAN/bukti-pesanan`; yang sudah terkirim tidak dikirim ulang dan tidak dihapus. Tanpa tujuan terpisah, perintahnya dianggap gagal walau salinan di server ada.† Yang lebih tua dari `backup_simpan_hari` (30) dihapus hanya setelah backup baru terkirim. `tani99:uji-backup` mengunduh backup terbaru dari tempat terpisah dan mengembalikannya ke database yang namanya wajib berakhiran `_uji_backup`; nama lain ditolak. Backup tidak memuat `.env`; `PIN_PEPPER` harus disimpan sendiri, karena tanpa itu semua PIN tidak berlaku.

**K-620 · Server sungguhan** memakai Ubuntu 24.04 dengan paket bawaannya (PHP 8.3, MySQL 8.0), Caddy untuk https otomatis, systemd untuk antrean, dan cron untuk jadwal.† `deploy/pasang-vps.sh` membuat semua rahasia baru di server; `.env` dari Mac tidak dipakai. `deploy/perbarui.sh` membatalkan pembaruan kalau backup sebelum pembaruan gagal.†

## Toko Pusat (27 Des 2026)

Rencana: `docs/rencana/kasir-toko-pusat.md`, disetujui pemilik 27 Des 2026. Tanda † = pilihan teknis saat pengerjaan.

**K-701 · Toko Pusat memakai lokasi gudang pusat.** Pemilik memilih stok toko menyatu dengan stok gudang, jadi kasirnya didaftarkan ke lokasi pusat dan tidak ada lokasi baru. Akibatnya selisih stok toko dan gudang tidak bisa dibedakan, dan opname menghitung keduanya bersama. `lokasi.melayani_penjualan` menyalakannya, awalnya mati; selama mati semua alur lama tidak berubah. `lokasi.nama_toko` dipakai di struk, kas, dan laporan penjualan; dokumen gudang tetap memakai nama gudang.† Tidak bisa dimatikan selama kas pusat terbuka atau masih ada permintaan yang menunggu.

**K-702 · Hak staf pusat.** Selama Toko Pusat aktif, staf pusat mendapat hak penjualan yang sama dengan staf cabang, dengan akun yang sama untuk gudang dan toko. Hak dicek di server setiap permintaan, jadi mati begitu Toko Pusat dimatikan. Harga modal tetap tidak terlihat.

**K-703 · Persetujuan permintaan cabang.** Status: `menunggu` → `disetujui` → `diproses` → `selesai`, atau `ditolak`. Diputuskan staf pusat dari komputer Kasir atau oleh Admin; PDA dan Owner tidak bisa. Boleh sebagian, minimal satu barang lebih dari 0. Menolak wajib beralasan. Persetujuan bisa ditarik dari Kasir atau dikembalikan dari PDA selama belum diproses, dengan catatan. Draf surat jalan yang dibatalkan mengembalikan permintaan ke `disetujui`, supaya tidak disetujui dua kali. Menyetujui lebih dari sisa pusat diperbolehkan dengan peringatan, karena barang dari supplier bisa datang sebelum dikirim. Permintaan lama yang masih `menunggu` diubah menjadi `disetujui` penuh saat migrasi.

**K-704 · Jatah cabang dikunci.** Pemilik memilih penjualan ditolak, bukan sekadar diperingatkan. Jatah = permintaan `disetujui` + draf surat jalan dari pusat, dihitung dari dokumennya dan tidak disimpan sebagai stok.† Draf pengiriman rutin (tanpa permintaan) ikut mengunci.† Yang bisa dijual = stok − jatah, tidak pernah kurang dari 0. Pengiriman ke cabang tidak dibatasi jatah cabang lain; stok tetap tidak bisa negatif.†

**K-705 · Penjualan dan persetujuan bersamaan.** Keduanya mengunci satu baris `kunci_proses` sebagai perintah pertama di transaksinya, supaya jatah dan stok yang dibaca pasti yang terbaru.† Bukan baris `lokasi`, karena baris itu ikut terkunci oleh foreign key mutasi stok dan bisa saling menunggu dengan pengiriman.† Hanya berlaku di pusat; penjualan cabang tidak terpengaruh. Diuji dengan enam proses sungguhan yang berjalan bersamaan.

**K-706 · Kasir membawa peta jatah.** `GET /katalog/sinkron` mengirim peta jatah lengkap di halaman pertama setiap kali, hanya untuk pusat, karena jatah bisa hilang tanpa mengubah produknya.† Angka di layar bisa tertinggal sampai satu selang sinkron; keputusan akhir tetap di server.† Angka permintaan yang menunggu diperiksa tiap `permintaan_cek_detik` (60, bisa diatur Owner).

## Toko Online (27 Des 2026)

Rencana: `docs/rencana/toko-online.md`, disetujui pemilik 27 Des 2026. Tanda † = pilihan teknis saat pengerjaan.

**K-801 · Toko Online memakai stok pusat langsung.** Stok berkurang saat pesanan dibuat (mutasi `penjualan` dengan rujukan `pesanan_online`) dan kembali ke batch yang sama kalau pesanan batal (`void`). Tidak bergantung pada `melayani_penjualan`.†

**K-802 · Jatah cabang juga dikunci untuk pesanan online.** Yang tampil dan bisa dipesan = stok layak jual − jatah cabang (K-704), diperiksa ulang di balik `kunci_proses` yang sama dengan Kasir (K-705).†

**K-803 · Harga online = harga eceran yang berlaku di pusat.** Barang curah hanya dijual per satuan dasar (kemasan 1 kg), sak 50 kg tidak dijual online. Harga langganan dan poin belum berlaku karena pembeli tidak punya akun.

**K-804 · Pembayaran.** Transfer dengan foto bukti yang diperiksa staf, dan bayar di tempat tanpa batas nilai. Lewat `online_batas_bayar_jam` pesanan batal sendiri; pesanan yang buktinya sedang diperiksa tidak pernah batal sendiri.† Bukti yang ditolak memberi batas waktu baru.†

**K-805 · Halaman staf.** Browser didaftarkan sebagai perangkat dengan kode dari Manajemen, lalu masuk dengan PIN, sama seperti aplikasi lain. Hak `pesanan_online.kelola`: Owner, Admin, staf pusat.†

**K-806 · Pesanan online belum masuk omzet, kas, dan laba.** Dicatat terpisah dulu; `hpp_dasar` tetap disimpan per baris supaya labanya bisa dihitung nanti.†

**K-807 · Sisa masa berlaku barang online.** Barang yang masa berlakunya tersisa kurang dari `online_sisa_ed_hari` (30, bisa diatur) tidak dijual online, karena masih menempuh pengiriman. Barang tanpa kedaluwarsa tidak terpengaruh, dan Kasir tetap boleh menjualnya. Jatah cabang dihitung dari semua stok, jadi yang tampil online = yang lebih kecil antara stok − jatah dan stok yang masa berlakunya cukup.†

## Pemasang Kasir Windows (29 Des 2026)

Diminta pemilik 29 Des 2026. Tanda † = pilihan teknis saat pengerjaan.

**K-901 · Pemasang Inno Setup, dibuat dan diuji di GitHub Actions.** Satu berkas .exe x64 (Windows 10/11; di Windows ARM berjalan lewat emulasi), dipasang ke Program Files untuk semua akun Windows dan perlu izin administrator.† Pustaka Visual C++ ikut di dalamnya, jadi tidak perlu internet saat memasang.† Belum bertanda tangan kode, jadi Windows SmartScreen memperingatkan saat pertama dibuka.

**K-902 · Data kasir tidak ikut dihapus.** Token perangkat, antrean penjualan, dan setelan printer ada di `%APPDATA%\id.tani99\tani99_kasir`. Memperbarui atau menghapus aplikasi tidak menyentuhnya, supaya penjualan yang belum terkirim tidak hilang.† Nama folder itu berasal dari `CompanyName` dan `ProductName` di `Runner.rc`, jadi keduanya tidak boleh diubah.

**K-903 · Satu jendela Kasir per komputer.** Membuka Kasir kedua kali hanya memunculkan jendela yang sudah ada, karena dua jendela akan menimpa berkas antrean yang sama. Pemasang menolak jalan selama Kasir terbuka.†

**K-904 · Versi Kasir punya nomor sendiri.** Mulai 0.2.0, dikirim ke server, sehingga `versi_minimum_kasir` bisa menolak versi lama tanpa memengaruhi Gudang dan Manajemen.†
