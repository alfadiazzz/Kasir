# Rencana Kasir Toko Pusat — Tani 99

27 Des 2026 · untuk dias · Revisi 2 · Status: **DISETUJUI pemilik 27 Des 2026 15.40 WIB**, dengan B1 = jatah cabang dikunci; B2–B5 sesuai rekomendasi.

**Sudah diputuskan dias (27 Des 2026):** stok toko **menyatu** dengan stok gudang pusat.

Sumber: permintaan dias 27 Des 2026, `docs/prd.md` (§4, §5, §6, §7.2, §7.10), `docs/desain.md` §3.1, `docs/keputusan.md` (K-104, K-118, K-311, K-318, K-604, K-613), dan kode di `main` (6b1dd2a).

## A. Ringkasan

1. **Komputer kasir dipasang di lokasi gudang pusat.** Transaksi, bon, retur, kas, struk, dan poin sama seperti di cabang.
2. **Penjualan langsung memotong stok gudang pusat.** Barang tidak perlu dikirim dari gudang ke toko.
3. **Permintaan barang dari cabang masuk ke Kasir Toko Pusat dulu.** Setelah disetujui, baru muncul di PDA gudang.
4. Aplikasi baru tidak diperlukan. Aplikasi Kasir mendapat satu menu tambahan, **Permintaan**, yang hanya tampil di komputer Toko Pusat.
5. Dikerjakan sebagai **satu PR** ke `main`, dan dias yang merge.

### Alur permintaan

```
Cabang (PDA)            Toko Pusat (Kasir)          Gudang pusat (PDA)        Cabang (PDA)
Minta barang      →     Setujui / ubah jumlah  →    Buat surat jalan,    →    Terima kiriman
                        / tolak                     scan, kirim
[Menunggu toko pusat]   [Disetujui | Ditolak]       [Diproses]                [Selesai]
```

Menyetujui permintaan tidak mengubah stok. Stok gudang baru berkurang saat barang dikirim, sama seperti sekarang.

## B. Keputusan

Semua sudah diputuskan pemilik.

**B1. Barang yang sudah disetujui untuk cabang, bolehkah masih dijual di toko?** Karena stoknya satu, barang itu bisa terjual sebelum sempat dikirim.

**Keputusan pemilik: tidak boleh, jatah cabang dikunci.** Contoh: stok 10, sudah disetujui 8 untuk cabang, maka toko hanya bisa menjual 2. Penjualan yang lebih dari itu ditolak. Kunci lepas kalau barang dikirim atau persetujuannya ditarik. (Rekomendasi awal: boleh, dengan peringatan.)

**B2. Apakah staf toko dan staf gudang orang yang sama?**

*Rekomendasi:* **satu jenis akun, "staf pusat"**, yang bisa memakai Kasir dan PDA gudang, sama seperti staf cabang sekarang. Setiap tindakan tetap tercatat atas nama orangnya. Akibatnya, staf gudang yang ada sekarang juga bisa berjualan dan memegang kas di komputer Toko Pusat. Kalau keduanya harus dipisah, perlu ditambah hak per akun.

**B3. Siapa yang boleh menyetujui permintaan cabang?**

*Rekomendasi:* **staf pusat, hanya dari komputer Kasir Toko Pusat**, dan **Admin pusat** dari Manajemen, supaya cabang tidak tertahan saat toko tutup. PDA gudang tidak bisa menyetujui. Owner melihat saja, sama seperti sekarang.

**B4. Bolehkah disetujui sebagian?**

*Rekomendasi:* **boleh.** Jumlah tiap barang bisa diubah, atau diisi 0 kalau tidak diberikan. Cabang melihat "diminta 10, disetujui 6". Menolak seluruh permintaan wajib disertai alasan.

**B5. Apakah gudang masih boleh mengirim ke cabang tanpa permintaan?**

*Rekomendasi:* **masih boleh**, seperti sekarang, misalnya untuk pengiriman rutin. Aturan persetujuan hanya berlaku untuk permintaan dari cabang.

### Akibat stok menyatu yang perlu diketahui

- **Selisih stok toko dan gudang tidak bisa dibedakan.** Opname menghitung keduanya sebagai satu lokasi, jadi barang di rak toko dan di gudang harus dihitung bersama.
- **Barang masuk yang salah input** hanya bisa dibatalkan selama belum ada yang terjual atau terkirim. Dengan toko berjualan dari stok yang sama, kesempatan itu lebih singkat. Sesudahnya, koreksi lewat opname.
- **Barang rusak dari retur pembeli** masuk stok rusak gudang pusat.

### Yang perlu disiapkan dias

- **Nama dan alamat toko untuk struk.** Usul: "Toko Pusat". Kode lokasi pusat yang sekarang ikut tercetak di nomor transaksi, misalnya `T99-PST-261227-001`.
- **Komputer kasir:** Windows, scanner, printer struk, dan laci uang, sama seperti cabang. PDA tambahan tidak perlu.

## C. Rancangan

### C1. Pendekatan

| Pilihan | Penilaian |
|---|---|
| **Kasir didaftarkan ke lokasi gudang pusat** (dipilih) | Sesuai keputusan stok menyatu. Stok, FEFO, mutasi, dan opname tetap memakai satu lokasi tanpa aturan baru |
| Lokasi toko tersendiri yang meminjam stok gudang | Setiap perubahan stok harus tahu "stok milik lokasi mana". Risiko salah hitungnya besar |
| Lokasi toko tersendiri dengan stok sendiri | Tidak dipilih dias |

### C2. Database

| Tabel | Perubahan |
|---|---|
| `lokasi` | `melayani_penjualan` (ya/tidak, hanya untuk gudang pusat, awalnya tidak) dan `nama_toko` untuk struk dan laporan |
| `permintaan_barang` | Status baru `disetujui`; kolom `diputuskan_oleh`, `diputuskan_pada`, `catatan_gudang` |
| `permintaan_barang_baris` | `jumlah_disetujui` (kosong = belum diputuskan) |

- Status: `menunggu` → `disetujui` → `diproses` → `selesai`, atau `menunggu` → `ditolak`.
- Permintaan lama yang masih `menunggu` diubah menjadi `disetujui` dengan jumlah penuh, karena memang sudah ditujukan ke gudang.
- **Selama Toko Pusat belum diaktifkan, permintaan langsung ke gudang** seperti sekarang. Uji coba di Madiun tidak terganggu.

### C3. Server

**Penjualan di pusat**
- Komputer Kasir boleh didaftarkan ke gudang pusat setelah Toko Pusat diaktifkan Owner. Buka kas mengikuti aturan yang sama.
- Staf pusat mendapat hak penjualan yang sama dengan staf cabang: transaksi, kas, bon, pelunasan, retur, pelanggan, dan pengajuan harga. Hak ini hanya berlaku selama Toko Pusat aktif. Harga modal tetap tidak terlihat.
- Tempat yang sekarang hanya mengenal cabang ikut disesuaikan: beranda per cabang, ringkasan piutang, dan impor bon awal. Kalau terlewat, omzet atau piutang Toko Pusat tidak muncul di sana.
- Toko Pusat tidak bisa dinonaktifkan selama kasnya masih terbuka atau masih ada permintaan `menunggu`.

**Permintaan barang**

| Endpoint | Siapa | Perilaku |
|---|---|---|
| `POST /permintaan-barang` | Staf cabang | Masuk `menunggu`. Kalau Toko Pusat belum aktif: langsung `disetujui` |
| `POST /permintaan-barang/{id}/setujui` (baru) | Staf pusat dari Kasir, Admin | Jumlah per barang. Minimal satu barang lebih dari 0 |
| `POST /permintaan-barang/{id}/tolak` | Staf pusat dari Kasir, Admin | Alasan wajib. Hanya saat `menunggu` |
| `POST /permintaan-barang/{id}/proses` | Staf pusat dari PDA, Admin | Hanya saat `disetujui`. Draf surat jalan memakai jumlah yang disetujui |
| `POST /permintaan-barang/{id}/kembalikan` (baru) | Staf pusat dari PDA, Admin | Gudang tidak bisa memenuhi: kembali ke `menunggu` dengan catatan |
| `GET /permintaan-barang` | Semua | Cabang hanya miliknya. PDA pusat hanya yang sudah disetujui |

- Draf surat jalan yang dibatalkan mengembalikan permintaan ke `disetujui`, supaya tidak perlu disetujui dua kali.
- Setiap keputusan dikunci di database dan masuk log aktivitas. Kalau dua orang memutuskan bersamaan, hanya satu yang berhasil.

**Jatah cabang (B1)**
- Jatah = jumlah di permintaan yang disetujui + draf surat jalan dari pusat yang belum dikirim. Angkanya dihitung dari dokumen, tidak disimpan sebagai stok baru.
- Dikirim ke Kasir Toko Pusat bersama sinkron katalog, jadi kasir langsung melihat sisa yang bisa dijual tanpa memperlambat scan. Server menolak penjualan yang melebihinya.
- Persetujuan bisa ditarik dari Kasir selama belum diproses gudang.
- Stok tetap tidak bisa negatif. Kalau stoknya tetap kurang, misalnya karena disetujui melebihi stok, pengiriman ditolak dengan nama barangnya, dan gudang bisa mengurangi jumlah atau mengembalikan permintaan.

### C4. Layar

**Kasir Toko Pusat: menu Permintaan** (dengan angka jumlah yang menunggu)

```
┌─────┬──────────────────────┬──────────────────────────────────────────────┐
│Kasir│ MENUNGGU (2)         │ Cabang Madiun · Rudi · 27 Des 08.15          │
│Bon  │ ▸ Cabang Madiun      │ Catatan: untuk minggu depan                  │
│Retur│   2 barang · 08.15   │                                              │
│Stok │   Cabang Ngawi       │ Barang        Diminta  Stok    Sisa   Setujui│
│Perm.│   1 barang · 07.50   │                        cabang  pusat         │
│ (2) │                      │ Urea 50 kg    10 sak   2       40     [ 10 ] │
│Kas  │ RIWAYAT              │ Gramoxone 1L  12 btl   0       8 ⚠    [  8 ] │
│     │   Disetujui, ditolak │                                              │
│     │                      │                     [ Tolak ]  [ SETUJUI ]   │
└─────┴──────────────────────┴──────────────────────────────────────────────┘
```

- "Sisa pusat" = stok gudang pusat dikurangi jatah cabang lain. Kalau kurang, tampil peringatan dan tetap boleh disetujui, karena barang dari supplier bisa datang sebelum dikirim.
- Angka menunggu diperbarui otomatis tiap 60 detik (bisa diatur Owner) tanpa mengganggu transaksi yang sedang berjalan.
- Bisa dikerjakan dengan keyboard. Tombol F yang sudah ada tidak berubah.

**Kasir Toko Pusat: layar transaksi** menampilkan peringatan jatah cabang (B1) di baris keranjang, di tempat yang sama dengan peringatan stok kurang.

**Gudang (PDA):**
- Pusat: "Kirim ke cabang" hanya menampilkan permintaan yang disetujui, beserta nama penyetujunya, dan ada tombol "Kembalikan ke Toko Pusat".
- Cabang: "Permintaan saya" menampilkan status, alasan penolakan, dan jumlah yang disetujui.

**Manajemen:**
- Lokasi: Owner mengaktifkan "Melayani penjualan" di gudang pusat dan mengisi nama toko.
- Permintaan barang: Admin menyetujui, mengubah jumlah, atau menolak. Owner melihat.
- Beranda dan laporan penjualan: Toko Pusat tampil sebagai satu baris seperti cabang.

### C5. Urutan kerja

Setiap langkah: test dulu, lalu kode, lalu `catatan.md` di Mac diperbarui.

1. **Server, penjualan di pusat:** migrasi, hak, kas, laporan.
2. **Server, permintaan:** persetujuan, pengembalian, jatah cabang, data contoh.
3. **Paket bersama + Kasir:** menu Permintaan, peringatan jatah, nama toko di struk.
4. **Gudang + Manajemen:** perubahan layar di C4.
5. **Dokumen:** PRD, desain, keputusan, daftar uji.

Pekerjaan dimulai dari `main`. Perbaikan jumlah curah (`perbaikan/jumlah-curah`) sebaiknya di-merge lebih dulu karena sama-sama menyentuh aplikasi Kasir. Server dan ketiga aplikasi harus diperbarui bersamaan.

### C6. Test terpenting

- Penjualan di Toko Pusat memotong stok gudang pusat secara FEFO, dengan mutasi yang merujuk transaksinya.
- Penjualan dan pengiriman barang yang sama secara bersamaan: stok tidak pernah negatif.
- Penjualan di toko saat opname pusat berjalan: koreksi tetap benar (K-604).
- Permintaan cabang tidak terlihat di PDA dan tidak bisa diproses sebelum disetujui.
- Disetujui sebagian: surat jalan berisi jumlah yang disetujui, dan barang bernilai 0 tidak ikut.
- Menyetujui, menolak, dan mengembalikan tidak membuat mutasi stok.
- Staf cabang, dan staf pusat dari PDA, ditolak saat mencoba menyetujui.
- Staf pusat tidak bisa membuka transaksi, kas, atau omzet cabang.
- Omzet, piutang, dan kas Toko Pusat ikut dalam beranda dan laporan.
- Selama Toko Pusat belum aktif, semua alur lama tetap berjalan.

### C7. Memulai Toko Pusat

1. Owner mengaktifkan "Melayani penjualan" dan mengisi nama toko.
2. Daftarkan komputer kasir ke gudang pusat.
3. Kalau barang di rak toko belum tercatat di stok gudang, lakukan opname dulu.
4. Buka kas, lalu berjualan.

## D. Perubahan PRD yang ikut disetujui

Dengan menyetujui rencana ini, dias menyetujui perubahan pada butir [keputusan] berikut:

- **§5:** staf gudang pusat menjadi staf pusat, dengan tambahan hak berjualan dan menyetujui permintaan barang dari cabang.
- **§6:** aplikasi Kasir dipakai di cabang dan di gudang pusat.

Ikut disesuaikan: §7.2 (gudang pusat bisa melayani penjualan) dan §7.10b (permintaan disetujui Toko Pusat atau Admin sebelum ke gudang).

## E. Di luar rencana ini

- Pemberitahuan push ke HP untuk permintaan barang. Bisa ditambahkan setelah Firebase aktif.
- Pengiriman langsung antar cabang, yang tetap di versi berikutnya (PRD §12).
