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

## Hasil uji 17 Des 2026 — Windows 11 ARM64 (Parallels di Mac), tanpa perangkat keras

Build release dari branch `tahap-3-gudang` (setelah perbaikan commit "Perbaiki sinkron katalog & Buka kas"). Server Laravel di Mac, perangkat "Kasir VM Windows" cabang Ngawi, staf Ngawi `420201`, admin untuk void.

| # | Hasil | Catatan |
|---|-------|---------|
| — | **lulus** | `flutter build windows` (perlu komponen Visual Studio *C++ ATL* untuk ARM64), daftar perangkat dengan kode, login PIN, Buka kas, sinkron katalog + cari |
| 1 | belum bisa diuji | butuh scanner USB; di VM barcode diketik |
| 2 | belum diuji di VM | alur bayar tunai lulus (T99-NGW-261217-001) tapi waktu 5 barang tidak diukur |
| 3 | sebagian | transaksi tunai tersimpan, perintah cetak & laci terkirim ke spooler; fisik struk/laci butuh printer thermal |
| 4, 5 | belum diuji di VM | ditutup test widget + server |
| 6 | belum bisa diuji | butuh printer 58/80 mm. Windows ARM tidak punya driver "Generic / Text Only"; driver v4 (PCL6 Class) membuang data RAW — referensi RawPrinterHelper Microsoft juga 0 byte, jadi FFI kita benar, isi byte harus dicek dengan driver thermal v3 sungguhan |
| 7 | **lulus** | cetak ulang → `cetak_ulang = 1` |
| 8, 9 | belum diuji di VM | ditutup test server (stok kurang, idempotensi) |
| 10 | **lulus** | void dengan PIN admin: mutasi penjualan −1 lalu void +1 |
| 11 | **lulus** | void dengan PIN staf ditolak |
| 12, 13, 15, 16 | belum diuji di VM | ditutup test widget + server |
| 14 | belum bisa diuji | butuh printer label + scanner |
| — | **lulus** | daftar printer (EnumPrintersW) di ARM64; Uji cetak & Uji laci terkirim; `printer_windows_test.dart` 3/3 di Windows; log aplikasi bersih |

Bug yang ditemukan dan sudah diperbaiki: (1) sinkron katalog gagal di aplikasi nyata — respons `{data: …}` tidak dibuka; (2) Buka kas gagal — lokasi sesi kas tanpa `jenis`. Keduanya lolos test karena data palsu; lihat K-317.

Yang tetap harus diuji pemilik di komputer kasir sungguhan (x64 + printer + laci + scanner): baris 1–6, 9, 14.
