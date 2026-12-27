# Uji Kasir Toko Pusat (dikerjakan pemilik)

Test otomatis sudah menutup aturan stok, kunci jatah, dan hak akses. Yang belum diuji: aplikasi berjalan di komputer kasir dan PDA sungguhan, serta struk dari printer.

**Siapkan:** backup database, server dengan kode ini dan sudah `php artisan migrate`, lalu perbarui **Manajemen, Gudang, dan Kasir bersamaan**. PDA versi lama tidak menampilkan permintaan yang sudah disetujui. Pakai data percobaan.

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | Sebelum diaktifkan: PDA cabang meminta barang | langsung muncul di PDA gudang, seperti sebelumnya |
| 2 | Manajemen (Owner) → Lokasi → Gudang Pusat → Melayani penjualan, isi nama toko | tersimpan; di akun Admin tidak bisa diubah |
| 3 | Daftarkan komputer kasir ke Gudang Pusat, masuk dengan PIN staf pusat, buka kas | menu **Permintaan** tampil; bilah bawah bertuliskan nama toko |
| 4 | Jual satu barang | nomor T99-PST-…, struk memuat nama toko, stok gudang pusat berkurang |
| 5 | PDA cabang meminta 2 barang | di Kasir pusat angka menu bertambah paling lama 1 menit kemudian; **tidak** muncul di PDA gudang |
| 6 | Kasir pusat → Permintaan: ubah satu jumlah, isi 0 yang lain, SETUJUI | PDA gudang menampilkan jumlah yang disetujui dan nama penyetujunya |
| 7 | Stok 10, disetujui 8: jual 3 di Kasir pusat | peringatan "8 untuk cabang, bisa dijual 2", dan penjualan ditolak |
| 8 | Jual 2 | berhasil |
| 9 | PDA gudang → Kembalikan ke Toko Pusat | kembali ke daftar menunggu dengan catatannya; barangnya bisa dijual lagi |
| 10 | Setujui lagi, Proses di PDA, kirim, terima di cabang | stok pusat berkurang saat dikirim; status di cabang "Diterima" |
| 11 | Tolak satu permintaan | alasan wajib, dan terbaca di PDA cabang → Permintaan saya |
| 12 | Manajemen (Admin) → Permintaan barang → Periksa & setujui | bisa; di akun Owner tombolnya tidak ada |
| 13 | Beranda dan laporan penjualan | Toko Pusat tampil sebagai satu baris dengan omzet dari nomor 4 dan 8 |
| 14 | Matikan "Melayani penjualan" saat kas pusat masih buka | ditolak dengan alasannya |
