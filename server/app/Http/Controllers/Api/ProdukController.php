<?php

namespace App\Http\Controllers\Api;

use App\Enums\Tingkat;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProdukResource;
use App\Http\Resources\SatuanResource;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Services\HargaService;
use App\Services\KatalogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProdukController extends Controller
{
    public function __construct(private KatalogService $katalog) {}

    public function index(Request $request)
    {
        $q = Produk::with(['satuan', 'kategori'])->orderBy('nama');
        if ($cari = trim((string) $request->query('cari'))) {
            $q->where(fn ($w) => $w->where('nama', 'like', "%{$cari}%")
                ->orWhere('kode', $cari)->orWhere('kode_internal', $cari)->orWhere('merek', 'like', "%{$cari}%")
                ->orWhereHas('satuan', fn ($s) => $s->where('barcode', $cari)));
        }
        if ($request->filled('kategori_id')) {
            $q->where('kategori_id', $request->integer('kategori_id'));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }

        return ProdukResource::collection($q->paginate(min(100, $request->integer('per_halaman', 50))));
    }

    public function show(Produk $produk)
    {
        return new ProdukResource($produk->load('satuan', 'kategori'));
    }

    private function aturanProduk(bool $baru, ?Produk $p = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes|required';

        return [
            'kode' => ['nullable', 'string', 'max:40', Rule::unique('produk', 'kode')->ignore($p?->id)],
            'nama' => "$wajib|string|max:150",
            'merek' => 'nullable|string|max:80',
            'kategori_id' => "$wajib|integer|exists:kategori,id",
            'bahan_aktif' => 'nullable|string|max:150',
            'status' => ['sometimes', Rule::in(['draft', 'aktif', 'nonaktif'])],
            'dijual_curah' => 'sometimes|boolean',
            'punya_kedaluwarsa' => 'sometimes|boolean',
        ];
    }

    private function aturanSatuan(string $awalan = ''): array
    {
        return [
            "{$awalan}nama" => 'required|string|max:30',
            "{$awalan}faktor" => 'required|numeric|gt:0',
            "{$awalan}adalah_dasar" => 'sometimes|boolean',
            "{$awalan}barcode" => 'nullable|string|max:40',
            "{$awalan}harga_eceran" => 'nullable|integer|min:1',
            "{$awalan}harga_langganan" => 'nullable|integer|min:1',
            "{$awalan}harga_grosir" => 'nullable|integer|min:1',
        ];
    }

    public function store(Request $request)
    {
        $v = $request->validate($this->aturanProduk(true) + ['satuan' => 'required|array|min:1'] + $this->aturanSatuan('satuan.*.'));

        return (new ProdukResource($this->katalog->buatProduk($v)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Produk $produk)
    {
        return new ProdukResource($this->katalog->ubahProduk($produk, $request->validate($this->aturanProduk(false, $produk))));
    }

    public function nonaktifkan(Produk $produk)
    {
        return new ProdukResource($this->katalog->ubahProduk($produk, ['status' => 'nonaktif']));
    }

    public function destroy(Produk $produk)
    {
        $this->katalog->hapusProduk($produk);

        return response()->json(['pesan' => "{$produk->nama} dihapus."]);
    }

    public function tambahSatuan(Request $request, Produk $produk)
    {
        $s = $this->katalog->tambahSatuan($produk, $request->validate($this->aturanSatuan()));

        return (new SatuanResource($s))->response()->setStatusCode(201);
    }

    public function ubahSatuan(Request $request, SatuanProduk $satuan)
    {
        $v = $request->validate([
            'nama' => 'sometimes|required|string|max:30',
            'faktor' => 'sometimes|numeric|gt:0',
            'barcode' => 'nullable|string|max:40',
            'aktif' => 'sometimes|boolean',
        ]);

        return new SatuanResource($this->katalog->ubahSatuan($satuan, $v));
    }

    public function hapusSatuan(SatuanProduk $satuan)
    {
        $this->katalog->hapusSatuan($satuan);

        return response()->json(['pesan' => "Satuan {$satuan->nama} dihapus."]);
    }

    public function aturHarga(Request $request, SatuanProduk $satuan)
    {
        $v = $request->validate([
            'harga_eceran' => 'present|nullable|integer|min:1',
            'harga_langganan' => 'present|nullable|integer|min:1',
            'harga_grosir' => 'present|nullable|integer|min:1',
        ]);

        return new SatuanResource($this->katalog->aturHarga($satuan, $v['harga_eceran'], $v['harga_langganan'], $v['harga_grosir']));
    }

    public function barcode(string $kode)
    {
        $s = $this->katalog->cariBarcode($kode);
        abort_if($s === null, 404);

        return ['satuan' => new SatuanResource($s), 'produk' => new ProdukResource($s->produk->load('satuan', 'kategori'))];
    }

    /** Harga yang berlaku untuk satu satuan di satu lokasi dan tingkat. */
    public function hargaEfektif(Request $request, HargaService $harga)
    {
        $v = $request->validate([
            'satuan_produk_id' => 'required|integer|exists:satuan_produk,id',
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
            'tingkat' => ['nullable', Rule::enum(Tingkat::class)],
        ]);
        $pengguna = $request->user();
        $lokasiId = $v['lokasi_id'] ?? $pengguna->lokasi_id;
        abort_if($lokasiId === null, 422, 'Lokasi wajib dipilih.');

        return $harga->rincian(SatuanProduk::with('produk')->findOrFail($v['satuan_produk_id']), (int) $lokasiId, Tingkat::from($v['tingkat'] ?? 'eceran'));
    }
}
