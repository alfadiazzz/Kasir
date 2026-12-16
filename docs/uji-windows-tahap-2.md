# Uji Tahap 2 di komputer Windows (dikerjakan pemilik)

Bagian ini tidak bisa diuji dari Mac: printer RAW, laci kas, scanner USB, dan kecepatan. Siapkan: komputer Windows kasir, scanner USB (mode keyboard), printer thermal 58 mm dan 80 mm, laci kas (lewat printer), server berisi `DemoSeeder`.

Build: `cd apps/kasir && flutter build windows`. Daftarkan perangkat Kasir cabang, lalu buka **Pengaturan** → pilih printer, lebar kertas, centang laci, tekan **Uji cetak**.

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | Scan satu barang | baris muncul < 300 ms |
| 2 | Scan 5 barang → F8 Bayar tunai → Enter | seluruhnya < 30 detik |
| 3 | Bayar tunai | struk tercetak, laci terbuka |
| 4 | Bayar transfer | struk tercetak, laci TIDAK terbuka |
| 5 | Bayar campuran (tunai + transfer) | total pas, laci terbuka |
| 6 | Struk 58 mm dan 80 mm | tidak terpotong, tidak berantakan; ubah lebar di Pengaturan |
| 7 | Cetak ulang dari Kas → Transaksi hari ini | struk bertanda CETAK ULANG |
| 8 | Stok kurang | ditolak dengan nama barangnya |
| 9 | Cabut jaringan saat Bayar, sambungkan lagi | transaksi tercatat satu kali (cek nomor di Manajemen/server) |
| 10 | Void dengan PIN Owner/Admin | berhasil, stok kembali |
| 11 | Void dengan PIN staf | ditolak |
| 12 | F5 pelanggan baru → pilih pelanggan Langganan | harga keranjang berubah |
| 13 | Stok → Ajukan perubahan harga; di Manajemen → Persetujuan → Setujui | harga baru tampil di kasir cabang itu saja |
| 14 | Stok → Cetak label | barcode terbaca scanner; ukuran kertas label sesuai (belum diuji) |
| 15 | Tutup kas dengan selisih besar | merah di kasir, dan di Manajemen → Data → Tutup kas |
| 16 | Naikkan `versi_minimum` di server di atas versi aplikasi | aplikasi menampilkan "perlu diperbarui" |
