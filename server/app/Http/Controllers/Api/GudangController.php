<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PenerimaanResource;
use App\Http\Resources\ProdukResource;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Models\Opname;
use App\Models\Penerimaan;
use App\Models\Produk;
use App\Models\StokMinimum;
use App\Models\Supplier;
use App\Services\Gudang\PenerimaanService;
use App\Services\Gudang\StokInfoService;
use App\Services\KatalogService;
use App\Support\Jumlah;
use App\Support\Konteks;
use App\Support\Pda;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tahap 3: supplier, barang masuk, produk draft, stok info. */
class GudangController extends Controller
{
    private const JUMLAH = ['required', 'regex:/^\d+(\.\d{1,3})?$/'];

    // --- Supplier ---

    public function supplier(Request $request)
    {
        $q = Supplier::orderBy('nama');
        if (! $request->boolean('semua')) {
            $q->where('aktif', true);
        }
        if ($cari = $request->query('cari')) {
            $q->where('nama', 'like', '%'.$cari.'%');
        }

        return ['data' => $q->limit(500)->get(['id', 'nama', 'telepon', 'alamat', 'aktif'])];
    }

    public function tambahSupplier(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100|unique:supplier,nama', 'telepon' => 'nullable|string|max:20', 'alamat' => 'nullable|string|max:255',
        ], ['nama.unique' => 'Supplier dengan nama ini sudah ada.']);

        return response()->json(['data' => Supplier::create($v)], 201);
    }

    public function ubahSupplier(Request $request, Supplier $supplier)
    {
        $v = $request->validate([
            'nama' => ['sometimes', 'string', 'max:100', Rule::unique('supplier', 'nama')->ignore($supplier->id)],
            'telepon' => 'nullable|string|max:20', 'alamat' => 'nullable|string|max:255', 'aktif' => 'sometimes|boolean',
        ]);
        $supplier->update($v);

        return ['data' => $supplier];
    }

    // --- Barang masuk ---

    public function simpanPenerimaan(Request $request, PenerimaanService $layanan)
    {
        $v = $request->validate([
            'supplier_id' => 'required|integer',
            'no_faktur' => 'required|string|max:50',
            'tgl_faktur' => 'nullable|date',
            'baris' => 'required|array|min:1|max:300',
            'baris.*.satuan_produk_id' => 'required|integer',
            'baris.*.jumlah' => self::JUMLAH,
            'baris.*.tgl_kedaluwarsa' => 'nullable|date',
            'baris.*.harga_beli_satuan' => 'nullable|integer|min:1',
        ]);
        $p = $layanan->simpan($request->user(), Konteks::saat()->perangkat, $v);

        return (new PenerimaanResource($p->load('supplier', 'pembuat', 'baris.produk', 'baris.satuan')))->response()->setStatusCode(201);
    }

    public function penerimaan(Request $request)
    {
        $v = $request->validate(['tanggal' => 'nullable|date']);
        $u = $request->user();
        $q = Penerimaan::with('supplier', 'pembuat', 'baris.produk', 'baris.satuan')
            ->whereDate('dibuat_pada', $v['tanggal'] ?? today())->orderByDesc('id');
        if ($u->adalahStaf()) {
            $q->where('lokasi_id', $u->lokasi_id);
        }

        return PenerimaanResource::collection($q->limit(200)->get());
    }

    public function lihatPenerimaan(Penerimaan $penerimaan)
    {
        return new PenerimaanResource($penerimaan->load('supplier', 'pembuat', 'baris.produk', 'baris.satuan'));
    }

    public function batalkanPenerimaan(Request $request, Penerimaan $penerimaan, PenerimaanService $layanan)
    {
        $v = $request->validate(['token' => 'nullable|string|max:100', 'alasan' => 'required|string|max:255']);
        $p = $layanan->batalkan($penerimaan, $request->user(), Konteks::saat()->perangkat, $v['token'] ?? null, $v['alasan']);

        return new PenerimaanResource($p->load('supplier', 'pembuat', 'baris.produk', 'baris.satuan'));
    }

    // --- Produk draft (barcode belum terdaftar saat barang masuk) ---

    public function produkDraft(Request $request, KatalogService $katalog)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:150', 'satuan_dasar' => 'required|string|max:30',
            'barcode' => 'nullable|string|max:40', 'punya_kedaluwarsa' => 'required|boolean', 'kategori_id' => 'nullable|integer|exists:kategori,id',
        ]);
        $u = $request->user();
        Pda::pastikan($u, Konteks::saat()->perangkat, (int) $u->lokasi_id);
        $p = $katalog->buatProduk([
            'nama' => $v['nama'], 'status' => 'draft', 'punya_kedaluwarsa' => $v['punya_kedaluwarsa'],
            'kategori_id' => $v['kategori_id'] ?? Kategori::firstOrCreate(['nama' => 'Belum dikategorikan'])->id,
            'satuan' => [['nama' => $v['satuan_dasar'], 'faktor' => 1, 'adalah_dasar' => true, 'barcode' => $v['barcode'] ?? null]],
        ]);

        return (new ProdukResource($p))->response()->setStatusCode(201);
    }

    /** Barcode baru dipasang ke satuan produk yang sudah ada, hanya kalau satuan itu belum punya barcode. */
    public function hubungkanBarcode(Request $request, Produk $produk, KatalogService $katalog)
    {
        $v = $request->validate(['satuan_produk_id' => 'required|integer', 'barcode' => 'required|string|max:40']);
        $u = $request->user();
        Pda::pastikan($u, Konteks::saat()->perangkat, (int) $u->lokasi_id);
        $s = $produk->satuan()->whereKey($v['satuan_produk_id'])->first() ?? throw new AturanBisnisException('Satuan tidak ditemukan di produk ini.');
        if ($s->barcode) {
            throw new AturanBisnisException("Satuan {$s->nama} sudah punya barcode {$s->barcode}. Minta Admin mengubahnya.");
        }
        $katalog->ubahSatuan($s, ['barcode' => $v['barcode']]);

        return new ProdukResource($produk->load('satuan', 'kategori'));
    }

    // --- Stok info ---

    public function hampirEd(Request $request, StokInfoService $info)
    {
        $lokasi = $this->lokasi($request);

        return ['data' => $info->hampirEd($lokasi), 'disembunyikan' => in_array($lokasi, Opname::lokasiTersembunyi(), true)];
    }

    public function menipis(Request $request, StokInfoService $info)
    {
        $lokasi = $this->lokasi($request);

        return ['data' => $info->menipis($lokasi), 'disembunyikan' => in_array($lokasi, Opname::lokasiTersembunyi(), true)];
    }

    public function ringkasan(Request $request, StokInfoService $info)
    {
        $lokasi = $this->lokasi($request);

        return ['data' => $info->ringkasan($lokasi, Lokasi::find($lokasi)?->adalahPusat() ?? false)];
    }

    public function stokMinimum(Request $request)
    {
        $lokasi = $this->lokasi($request);

        return ['data' => StokMinimum::with('produk.satuanDasar')->where('lokasi_id', $lokasi)->get()->map(fn ($m) => [
            'produk_id' => $m->produk_id, 'nama' => $m->produk->nama, 'satuan_dasar' => $m->produk->satuanDasar?->nama, 'jumlah_dasar' => (string) $m->jumlah_dasar,
        ])->sortBy('nama')->values()];
    }

    /** Minimum 0 = dihapus. */
    public function aturStokMinimum(Request $request)
    {
        $v = $request->validate([
            'lokasi_id' => 'required|integer|exists:lokasi,id', 'produk_id' => 'required|integer|exists:produk,id', 'jumlah_dasar' => self::JUMLAH,
        ]);
        $kunci = ['lokasi_id' => $v['lokasi_id'], 'produk_id' => $v['produk_id']];
        if (! Jumlah::positif(Jumlah::bulat($v['jumlah_dasar']))) {
            StokMinimum::where($kunci)->get()->each->delete();

            return ['data' => null];
        }

        return ['data' => StokMinimum::updateOrCreate($kunci, ['jumlah_dasar' => Jumlah::bulat($v['jumlah_dasar'])])];
    }

    /** Staf: selalu lokasinya sendiri. Owner/Admin: ?lokasi= wajib. */
    private function lokasi(Request $request): int
    {
        $u = $request->user();
        if ($u->adalahStaf()) {
            return (int) $u->lokasi_id;
        }

        return (int) ($request->validate(['lokasi' => 'required|integer|exists:lokasi,id'])['lokasi']);
    }
}
