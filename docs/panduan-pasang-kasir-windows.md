# Memasang Kasir di komputer Windows

Butuh Windows 10 atau 11 (64-bit), akun administrator untuk memasang, dan komputer yang bisa menghubungi server.

## Memasang

1. Salin `Pasang-Tani99-Kasir-x.y.z.exe` ke komputer kasir (flashdisk atau unduhan), lalu klik dua kali.
2. Kalau muncul "Windows protected your PC", tekan **More info** → **Run anyway**. Peringatan ini muncul karena berkasnya belum bertanda tangan digital. Lanjutkan hanya kalau berkasnya dari pemilik.
3. Tekan **Yes** saat Windows meminta izin, lalu **Lanjut** sampai selesai.
4. Di aplikasi Manajemen: **Data → Perangkat → Daftarkan**, pilih jenis Kasir dan lokasinya. Kodenya berlaku 15 menit.
5. Buka **Tani 99 Kasir** dari Desktop, isi alamat server dan kode tadi, lalu masuk dengan PIN.
6. Pasang driver printer dari pembuatnya, lalu di Kasir buka **Pengaturan**, pilih printer dan lebar kertas, tekan **Uji cetak**.

Alamat server harus bisa dibuka dari komputer itu. `127.0.0.1` berarti komputer itu sendiri, jadi untuk mencoba server di Mac pakai alamat Wi-Fi Mac, misalnya `http://192.168.1.10:8001`. Untuk toko sungguhan pakai `https://` (`panduan-server.md`).

## Memperbarui

Tutup Kasir, lalu jalankan pemasang versi baru. Tidak perlu menghapus yang lama atau mendaftar ulang. Pemasang menolak jalan selama Kasir masih terbuka.

## Menghapus

Settings → Apps → Tani 99 Kasir → Uninstall. Data kasir di `%APPDATA%\id.tani99\tani99_kasir` sengaja dibiarkan, karena bisa berisi penjualan yang belum terkirim.

## Membuat pemasang baru

1. Naikkan `version` di `apps/kasir/pubspec.yaml` dan `versiKasir` di `apps/kasir/lib/main.dart` (harus sama).
2. GitHub Actions membuat dan mengujinya, lalu menaruhnya di GitHub → **Releases** sebagai draf **Kasir Windows x.y.z**. Draf hanya terlihat oleh pemilik repo. Versi yang sudah diterbitkan tidak ditimpa.
3. Kalau versi lama tidak boleh dipakai lagi, naikkan "Versi minimum aplikasi Kasir" di Pengaturan server.
