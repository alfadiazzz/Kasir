# Toko Online — rancangan dan rencana

Disetujui pemilik 27 Des 2026. Desain: berkas Figma "Tani 99 · Toko Online". Keputusan: `docs/keputusan.md` K-801 dst.

## Tujuan

Pembeli belanja dari rumah tanpa akun; semua pesanan disiapkan dan dikirim dari Pusat. Tidak ada ambil di toko dan tidak ada pilihan cabang.

## Pendekatan

Dipilih: halaman Blade di server Kasir yang sama. Harga dan stok langsung dari sumbernya, tanpa sinkron dan tanpa alat build baru.
Tidak dipilih: situs terpisah yang membaca API (dua sumber stok, dua server), dan platform jadi (tidak tahu jatah cabang).

## Yang dibuat

| Bagian | Isi |
|---|---|
| Toko | Beranda, daftar + saringan (kategori, merek, harga, stok, urutan, cari), detail, keranjang, checkout, bantuan |
| Pesanan | Bayar, kirim bukti, bukti diperiksa/ditolak, waktu habis, lacak (nomor + HP) |
| Staf (`/staf`) | Periksa bukti, terima/tolak, kirim + resi, selesai, batalkan, pilih barang yang tampil online |
| Data | `pesanan_online`, `pesanan_online_baris`, `pesanan_online_batch`, `produk.dijual_online`, `sessions` |

Status: `menunggu_bayar` → `diperiksa` → `diproses` → `dikirim` → `selesai`, atau `batal`. COD mulai dari `diproses`. Bukti ditolak kembali ke `menunggu_bayar`.

## Belum dikerjakan

QRIS, akun pembeli dan poin, foto produk, ongkir menurut jarak/berat, omzet online di laporan Manajemen, notifikasi pesanan baru ke HP, retur pesanan online yang sudah selesai (karena itu halaman Bantuan tidak menjanjikan retur).
