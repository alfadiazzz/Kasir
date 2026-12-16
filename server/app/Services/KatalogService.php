<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Support\Barcode;
use App\Support\Jumlah;
use Illuminate\Support\Facades\DB;

/** Produk, satuan bertingkat, barcode (prd.md §7.3). */
class KatalogService
{
    /**
     * @param  array  $data  kolom produk + 'satuan' => list satuan (tepat satu adalah_dasar dengan faktor 1)
     */
    public function buatProduk(array $data): Produk
    {
        $satuan = $data['satuan'] ?? [];
        $this->cekDaftarSatuan($satuan);

        return DB::transaction(function () use ($data, $satuan) {
            $produk = Produk::create(collect($data)->only([
                'kode', 'nama', 'merek', 'kategori_id', 'bahan_aktif', 'foto', 'status', 'dijual_curah', 'punya_kedaluwarsa',
            ])->all());
            foreach ($satuan as $s) {
                $this->simpanSatuan($produk, $s);
            }

            return $produk->load('satuan', 'kategori');
        });
    }

    public function ubahProduk(Produk $p, array $data): Produk
    {
        $p->update(collect($data)->only([
            'kode', 'nama', 'merek', 'kategori_id', 'bahan_aktif', 'foto', 'status', 'dijual_curah', 'punya_kedaluwarsa',
        ])->all());

        return $p->load('satuan', 'kategori');
    }

    public function hapusProduk(Produk $p): void
    {
        if ($p->punyaRiwayat()) {
            throw new AturanBisnisException("{$p->nama} sudah punya riwayat stok, jadi tidak bisa dihapus. Nonaktifkan saja.", 409);
        }
        DB::transaction(function () use ($p) {
            if (\App\Models\HargaCabang::whereIn('satuan_produk_id', $p->satuan()->pluck('id'))->exists()) {
                throw new AturanBisnisException("{$p->nama} sudah punya riwayat harga cabang, jadi tidak bisa dihapus. Nonaktifkan saja.", 409);
            }
            \App\Models\BatchStok::where('produk_id', $p->id)->where('jumlah', 0)->delete();
            $p->satuan()->get()->each->delete();
            $p->delete();
        });
    }

    public function tambahSatuan(Produk $p, array $s): SatuanProduk
    {
        if (! empty($s['adalah_dasar'])) {
            throw new AturanBisnisException('Produk ini sudah punya satuan dasar. Satuan dasar tidak bisa ditambah atau diganti.');
        }
        if ($p->satuan()->where('nama', $s['nama'])->exists()) {
            throw new AturanBisnisException("Satuan {$s['nama']} sudah ada di produk ini.");
        }

        return $this->simpanSatuan($p, $s + ['adalah_dasar' => false]);
    }

    public function ubahSatuan(SatuanProduk $s, array $data): SatuanProduk
    {
        if (array_key_exists('faktor', $data) && $s->adalah_dasar && Jumlah::banding((string) $data['faktor'], '1') !== 0) {
            throw new AturanBisnisException('Faktor satuan dasar selalu 1.');
        }
        if (array_key_exists('aktif', $data) && ! $data['aktif'] && $s->adalah_dasar) {
            throw new AturanBisnisException('Satuan dasar tidak bisa dinonaktifkan.');
        }
        if (array_key_exists('barcode', $data)) {
            $data['barcode'] = $this->cekBarcode($data['barcode'], $s->id);
        }
        if (array_key_exists('faktor', $data)) {
            $data['faktor'] = $this->cekFaktor($data['faktor']);
        }
        if (isset($data['nama']) && $s->produk->satuan()->where('nama', $data['nama'])->where('id', '!=', $s->id)->exists()) {
            throw new AturanBisnisException("Satuan {$data['nama']} sudah ada di produk ini.");
        }
        $s->update(collect($data)->only(['nama', 'faktor', 'barcode', 'aktif'])->all());

        return $s;
    }

    public function hapusSatuan(SatuanProduk $s): void
    {
        if ($s->adalah_dasar) {
            throw new AturanBisnisException('Satuan dasar tidak bisa dihapus.');
        }
        if (\App\Models\HargaCabang::where('satuan_produk_id', $s->id)->exists()) {
            throw new AturanBisnisException("Satuan {$s->nama} sudah punya riwayat harga, jadi tidak bisa dihapus. Nonaktifkan saja.", 409);
        }
        $s->delete();
    }

    /** Harga pusat 3 tingkat. Tingkat kosong (null) memakai harga Eceran. */
    public function aturHarga(SatuanProduk $s, ?int $eceran, ?int $langganan, ?int $grosir): SatuanProduk
    {
        foreach (['Eceran' => $eceran, 'Langganan' => $langganan, 'Grosir' => $grosir] as $label => $h) {
            if ($h !== null && $h <= 0) {
                throw new AturanBisnisException("Harga {$label} harus lebih dari Rp0, atau dikosongkan.");
            }
        }
        if ($eceran === null && ($langganan !== null || $grosir !== null)) {
            throw new AturanBisnisException('Isi harga Eceran dulu sebelum harga Langganan/Grosir.');
        }
        $s->update(['harga_eceran' => $eceran, 'harga_langganan' => $langganan, 'harga_grosir' => $grosir]);

        return $s;
    }

    /** @return SatuanProduk|null satuan pemilik barcode, atau satuan dasar kalau yang dipindai kode internal produk */
    public function cariBarcode(string $kode): ?SatuanProduk
    {
        $s = SatuanProduk::with('produk')->where('barcode', $kode)->first();
        if ($s) {
            return $s;
        }
        $p = Produk::where('kode_internal', $kode)->first();

        return $p?->satuanDasar()->with('produk')->first();
    }

    private function simpanSatuan(Produk $p, array $s): SatuanProduk
    {
        $faktor = $this->cekFaktor($s['faktor'] ?? null);
        if (! empty($s['adalah_dasar']) && Jumlah::banding($faktor, '1') !== 0) {
            throw new AturanBisnisException('Faktor satuan dasar harus 1.');
        }
        foreach (['harga_eceran', 'harga_langganan', 'harga_grosir'] as $k) {
            if (isset($s[$k]) && (int) $s[$k] <= 0) {
                throw new AturanBisnisException('Harga harus lebih dari Rp0, atau dikosongkan.');
            }
        }

        return SatuanProduk::create([
            'produk_id' => $p->id,
            'nama' => trim($s['nama']),
            'faktor' => $faktor,
            'adalah_dasar' => (bool) ($s['adalah_dasar'] ?? false),
            'barcode' => $this->cekBarcode($s['barcode'] ?? null),
            'harga_eceran' => $s['harga_eceran'] ?? null,
            'harga_langganan' => $s['harga_langganan'] ?? null,
            'harga_grosir' => $s['harga_grosir'] ?? null,
            'aktif' => $s['aktif'] ?? true,
        ]);
    }

    private function cekDaftarSatuan(array $satuan): void
    {
        if ($satuan === []) {
            throw new AturanBisnisException('Produk wajib punya minimal satu satuan (satuan dasar).');
        }
        if (collect($satuan)->where('adalah_dasar', true)->count() !== 1) {
            throw new AturanBisnisException('Produk wajib punya tepat satu satuan dasar.');
        }
        $nama = collect($satuan)->pluck('nama')->map(fn ($n) => mb_strtolower(trim($n)));
        if ($nama->duplicates()->isNotEmpty()) {
            throw new AturanBisnisException('Nama satuan tidak boleh ganda: '.$nama->duplicates()->first().'.');
        }
        $bc = collect($satuan)->pluck('barcode')->filter();
        if ($bc->duplicates()->isNotEmpty()) {
            throw new AturanBisnisException('Barcode '.$bc->duplicates()->first().' dipakai dua kali.');
        }
    }

    private function cekFaktor(mixed $faktor): string
    {
        if (! is_numeric($faktor) || ! Jumlah::positif(Jumlah::bulat((string) $faktor))) {
            throw new AturanBisnisException('Faktor konversi harus angka lebih dari 0.');
        }

        return Jumlah::bulat((string) $faktor);
    }

    private function cekBarcode(?string $kode, ?int $kecualiSatuan = null): ?string
    {
        $kode = $kode !== null ? trim($kode) : null;
        if ($kode === null || $kode === '') {
            return null;
        }
        if (! Barcode::sah($kode)) {
            throw new AturanBisnisException(preg_match('/^\d{8}$|^\d{13}$/', $kode)
                ? "Barcode {$kode} digit ceknya salah. Periksa lagi angkanya."
                : "Barcode {$kode} tidak sah (hanya huruf, angka, dan tanda baca tanpa spasi).");
        }
        $pakai = SatuanProduk::with('produk')->where('barcode', $kode)->when($kecualiSatuan, fn ($q) => $q->where('id', '!=', $kecualiSatuan))->first();
        if ($pakai) {
            throw new AturanBisnisException("Barcode {$kode} sudah dipakai oleh {$pakai->produk->nama} ({$pakai->nama}).");
        }
        if (Produk::where('kode_internal', $kode)->exists()) {
            throw new AturanBisnisException("Barcode {$kode} bentrok dengan kode internal produk lain.");
        }

        return $kode;
    }
}
