# Uji stok opname Tahap 6A (dikerjakan pemilik)

Test otomatis sudah menutup aturan stok dan hak akses. Yang belum diuji: PDA SEUIC sungguhan (scan, layar, sinyal gudang) dan notifikasi HP.

**Siapkan:** server dengan kode ini dan sudah `php artisan migrate`; PDA dengan aplikasi Gudang baru; Manajemen baru (akun Admin dan Owner); satu Kasir di cabang yang sama. **Perbarui Manajemen dulu:** versi lama tidak mengenal kartu opname. Pakai data percobaan, bukan data toko.

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | PDA → Stok opname → Barang pilihan → Mulai | nomor SO-… tampil |
| 2 | Scan barang yang punya dua tanggal | kedua tanggal tampil **tanpa** jumlah; Simpan mati sampai dua-duanya diisi |
| 3 | Isi 3 lebih sedikit dari stok sebenarnya, Simpan | kembali ke layar scan, barang ada di "Terakhir dihitung" |
| 4 | Buka barang lain di PDA, jual barang itu di Kasir, baru Simpan | ditolak "Stok … baru saja berubah"; isian kosong lagi |
| 5 | Scan barang nomor 3 lagi | ditawari Tambah atau Ganti |
| 6 | Matikan Wi-Fi, Simpan, nyalakan, Simpan lagi | tersimpan sekali, jumlah tidak dobel |
| 7 | PDA kedua di lokasi yang sama membuka Stok opname | masuk ke sesi yang sama |
| 8 | Tutup sesi | selisih merah/biru, tanpa rupiah; Kirim ditolak sampai semua alasan dipilih |
| 9 | Kirim, lalu jual 2 barang nomor 3 di Kasir | penjualan berhasil |
| 10 | Manajemen (Admin) → Persetujuan → Periksa selisih | nilai "menurut harga eceran"; di akun Owner "menurut harga modal" |
| 11 | Centang satu barang → Kembalikan, isi catatan | barang dan catatannya muncul di PDA; stok belum berubah |
| 12 | Hitung ulang, tutup, kirim, lalu Setujui semua | stok barang nomor 3 = stok awal − 3 − 2 |
| 13 | Manajemen → Laporan → Selisih opname → Ekspor Excel | angka sama dengan layar; Admin tidak melihat harga modal |
| 14 | Laporan → Mutasi stok | baris "Stok opname" dengan nomor SO |
| 15 | Sesi "Per kategori", tutup sebelum selesai | daftar "Belum dihitung" muncul; "Memang tidak ada" mencatat 0 |
| 16 | Kalau Firebase sudah disiapkan: kirim opname | HP Admin mendapat notifikasi, HP Owner tidak |
| 17 | Selama sesi berjalan: PDA → Cek stok, Hampir ED, Stok menipis | tertulis "Angka stok disembunyikan selama opname berjalan", bukan 0; stok lokasi lain tetap tampil; Kasir tetap menampilkan stok |
| 18 | Tutup atau batalkan sesi, buka Cek stok lagi | angkanya tampil kembali |
