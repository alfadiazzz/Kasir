# Server Tani 99 (Laravel 13, API JSON)

Sebelum mengubah apa pun, baca:
1. `../catatan.md` — log kerja lokal (tidak ada di git, hanya di folder kerja pemilik): apa yang sudah dibuat, cara menjalankan, apa yang belum.
2. `../docs/prd.md`, `../docs/desain.md` — sumber kebenaran fitur & tampilan.
3. `../docs/keputusan.md` — keputusan teknis yang sudah diambil.

Aturan inti: stok hanya berubah lewat `App\Services\StokService` (selalu menulis `mutasi_stok`), uang integer Rupiah,
jumlah DECIMAL(15,3) dihitung dengan `App\Support\Jumlah` (tanpa float), hak akses dicek di server (`App\Support\Hak`).
Test memakai MySQL (`tani99_test`): `php artisan test`.
Setiap commit kode wajib memperbarui `../catatan.md` lokal; file itu masuk `.gitignore` dan tidak ikut di-push.
