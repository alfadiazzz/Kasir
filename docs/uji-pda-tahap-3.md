# Uji Tahap 3 di PDA SEUIC (dikerjakan pemilik)

Bagian ini tidak bisa diuji dari Mac: scanner PDA, bunyi, layar kecil di gudang, dan sinyal Wi-Fi gudang. Test otomatis sudah menutup aturan stok (server 365 test, aplikasi Gudang + Manajemen).

**Siapkan:** PDA SEUIC (Android), server berisi `DemoSeeder`, satu HP/Mac dengan Manajemen (akun Admin), satu komputer Kasir cabang (boleh Mac dengan `flutter run -d macos` di `apps/kasir`).

**Setelan scanner PDA** (aplikasi *Scanner* bawaan SEUIC): mode keluaran **Keyboard / wedge** (bukan broadcast), akhiran **Enter**, tanpa awalan. Matikan "bunyi scanner" bawaan bila ingin hanya bunyi aplikasi.

**Build:** `cd apps/gudang && flutter build apk` → `adb install build/app/outputs/flutter-apk/app-release.apk`. Daftarkan PDA di Manajemen → Data → Perangkat → jenis **Gudang**, lokasi **Gudang Pusat**, lalu masuk dengan PIN staf pusat (`410101`).

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | Scan satu barang di layar mana pun | kode masuk tanpa menyentuh kolom; bunyi bip; baris muncul |
| 2 | Scan barcode yang tidak ada | dua bunyi rendah + pesan merah; daftar tidak berubah |
| 3 | Scan barang yang sama 3× | satu baris, jumlah 3 |
| 4 | Barang masuk: supplier + no. faktur → scan → isi jumlah, satuan, ED (bulan/tahun), harga beli → Simpan semua | stok pusat bertambah per ED; di Manajemen → Stok → Barang masuk tampil; harga beli hanya terlihat di akun Owner |
| 5 | Barang masuk tanpa harga beli | tersimpan; Owner melihat "Harga beli belum lengkap" |
| 6 | Barang masuk: matikan Wi-Fi sebelum Simpan semua, nyalakan lagi, simpan ulang | isian tidak hilang; tersimpan satu kali (nomor PB sama tidak dobel) |
| 7 | Barang masuk: barcode belum terdaftar → "Buat produk baru (draft)" | produk muncul di Manajemen → Produk → filter "Draft dari gudang" |
| 8 | Admin: Manajemen → Stok → Surat jalan → Buat draf (tujuan Ngawi) | draf tampil di PDA → Kirim |
| 9 | PDA Kirim: scan barang sesuai draf → Kirim | stok pusat berkurang FEFO; di Kasir Ngawi → Stok tampil "Dalam perjalanan" |
| 10 | Bagikan PDF surat jalan dari Manajemen | PDF terbuka/terkirim, isi barang + ED benar |
| 11 | PDA cabang (daftarkan PDA kedua atau ubah lokasi): Terima, semua cocok | stok cabang bertambah dengan ED yang sama; "Dalam perjalanan" hilang |
| 12 | Terima dengan kurang 1 dan rusak 1, alasan kosong | ditolak minta alasan; dengan alasan → tersimpan; Manajemen menandai **Selisih** merah sampai "Sudah dicek" |
| 13 | Cabang: Minta barang → Admin memproses di Manajemen → Stok → Permintaan | jadi draf surat jalan untuk cabang itu |
| 14 | Cabang: Kirim balik (retur) ke pusat → pusat Terima | stok pindah kembali ke pusat |
| 15 | Cek stok: scan barang | stok per ED di lokasi PDA + dalam perjalanan |
| 16 | Atur stok minimum di Manajemen → Stok → Stok minimum, lalu kurangi stok di bawahnya | barang muncul di daftar "stok menipis" di PDA |
| 17 | Batalkan barang masuk hari yang sama (Manajemen, Admin) | stok dan HPP kembali; bila sebagian batch sudah terjual/dikirim → ditolak dengan pesan jelas |
| 18 | Layar & tombol | terbaca di bawah sinar terang; tombol bawah tidak tertutup keyboard; tombol − / + mudah ditekan dengan sarung tangan |
| 19 | Beranda → menu ⋮ → Matikan bunyi | tidak ada bunyi; pesan tetap tampil |

Angka yang bisa diatur (Manajemen → Data → Pengaturan): `penerimaan_batal_hari` (bawaan 0 = hari yang sama), `suratjalan_selisih_ambang` (bawaan 0), `ed_peringatan_gudang_hari` (bawaan 90).
