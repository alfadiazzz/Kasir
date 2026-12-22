# Uji Tahap 5 di aplikasi Manajemen (dikerjakan pemilik)

Rumus omzet, laba, dan hak akses sudah ditutup test otomatis. Daftar ini untuk hal yang perlu dilihat di perangkat asli.

**Siapkan:** server dengan data demo atau salinan data asli, satu komputer Kasir, Manajemen di Mac dan HP. Bagian C perlu HP Android dan Firebase (README bagian 6).

## A. Beranda

| # | Uji | Lulus bila |
|---|-----|-----------|
| 1 | Jual tunai, transfer, dan bon di Kasir, lalu tarik Beranda ke bawah | omzet naik sebesar ketiganya; bon baru tampil terpisah |
| 2 | Lunasi bon | omzet tetap; pelunasan masuk bertambah |
| 3 | Retur, lalu batalkan satu transaksi | omzet turun sebesar keduanya |
| 4 | Pilih Kemarin | dibandingkan satu hari penuh, tanpa tulisan "sampai jam …" |
| 5 | Ketuk satu cabang | per jam, metode bayar, terlaris, dan kas sesuai transaksi di Kasir |
| 6 | Tutup kas dengan selisih besar | selisihnya merah di baris cabang itu |

## B. Laporan dan Riwayat

| # | Uji | Lulus bila |
|---|-----|-----------|
| 7 | Laporan Penjualan, periode Hari ini | omzetnya sama dengan Beranda |
| 8 | Ekspor Excel di Mac | dialog simpan muncul; berkas terbuka di Excel/Numbers; kolom angka bisa dijumlahkan |
| 9 | Ekspor Excel di HP | lembar bagikan muncul; terkirim ke WhatsApp/Files dan bisa dibuka |
| 10 | Masuk sebagai Admin | Laba kotor tidak ada; Nilai stok memakai harga eceran |
| 11 | Laba kotor sebagai Owner | barang tanpa harga beli muncul di "Belum ada harga modal" |
| 12 | Setujui satu dan tolak satu permintaan dengan catatan | keduanya ada di Riwayat dengan nama, waktu, dan catatan |

## C. Notifikasi (Android)

| # | Uji | Lulus bila |
|---|-----|-----------|
| 13 | Aplikasi ditutup, ajukan harga dari Kasir | notifikasi masuk; diketuk → tab Persetujuan |
| 14 | Aplikasi sedang terbuka | pesan muncul di aplikasi dan jumlah menunggu bertambah |
| 15 | Izin bon → Owner; retur di atas batas → Owner dan Admin | hanya yang berhak menerima |
| 16 | Keluar dari akun, lalu ajukan lagi | HP itu tidak menerima apa pun |
| 17 | Matikan `queue:work`, ajukan dari Kasir, nyalakan lagi | Kasir tidak terganggu; notifikasi menyusul kalau permintaan masih menunggu |

Angka yang bisa diatur (Manajemen → Data → Pengaturan): `beranda_terlaris_jumlah` (10), `laporan_maks_hari` (366), `laporan_ekspor_maks_baris` (50.000).
