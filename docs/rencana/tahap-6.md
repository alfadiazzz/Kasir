# Rencana Tahap 6A (stok opname) — Tani 99

22 Des 2026 · untuk dias · Status: **DISETUJUI pemilik 22 Des 2026 21.49 WIB** (sesuai rekomendasi, termasuk Owner ikut boleh menyetujui selisih). Ini ringkasan bagian 6A. Keputusan pelaksanaan: `docs/keputusan.md` K-601..K-613. Persiapan uji coba cabang (6B) dikerjakan terpisah setelah 6A di-merge.

## Keputusan

- **B1.** Selama menghitung, PDA tidak menampilkan stok tercatat. Angkanya baru tampil di ringkasan selisih. Tambahan 22 Des 2026: Cek stok dan daftar stok lain di PDA juga menyembunyikan angka lokasi itu sampai hitungan ditutup atau dibatalkan (K-613). Rupiah hanya di Manajemen: Owner menurut harga modal, Admin menurut eceran pusat.
- **B2.** Barang yang belum dihitung tidak dianggap habis; harus dijawab "Hitung sekarang" atau "Memang tidak ada". Cakupan rak diganti "Barang pilihan".
- **B3.** Admin pusat dan Owner boleh menyetujui; notifikasi hanya ke Admin. Pilihannya setujui semua atau kembalikan barang tertentu.

## Alur

1. **Mulai** dari PDA oleh staf di lokasinya: Semua barang, Per kategori, atau Barang pilihan. Satu sesi per lokasi, beberapa PDA boleh ikut.
2. **Hitung:** scan, isi jumlah fisik dan rusak per tanggal kedaluwarsa. Tiap barang langsung tersimpan; sesi bisa dijeda.
3. **Tutup sesi:** selesaikan daftar belum dihitung, lihat selisih, pilih alasan, kirim. Sesi tanpa selisih langsung selesai.
4. **Persetujuan** di Manajemen.
5. **Koreksi stok** saat disetujui, dalam satu transaksi database, lewat `StokService`, mutasi jenis `opname` dengan dokumen `SO-<kode>-<YYMMDD>-<urut>`.

## Aturan hitung

- Penjualan tetap jalan. Yang diterapkan adalah selisih saat barang dihitung. Sistem 10, fisik 7, terjual 2, disetujui: stok 5.
- Ada mutasi antara scan dan simpan: ditolak, hitung ulang barang itu. Berlaku juga untuk "Tambah".
- Stok tidak pernah negatif. Kalau stok tidak cukup saat disetujui, barang itu dikembalikan dan tidak ada stok yang berubah.
- Selisih tertukar tanggal dicatat apa adanya. Barang rusak pindah ke stok rusak. "Dimusnahkan" mengeluarkan stok rusak atau kedaluwarsa.
- Barang dalam perjalanan tidak dihitung. HPP rata-rata tidak berubah. Kerugian selisih tidak masuk laba kotor.

## Test terpenting

Contoh angka di atas; dua PDA dalam satu sesi; penjualan di tengah hitungan; persetujuan ganda; stok tidak negatif; jumlah mutasi sama dengan stok; staf hanya lokasinya; harga modal tidak bocor. Semuanya di `server/tests/Feature/OpnameTest.php`.
