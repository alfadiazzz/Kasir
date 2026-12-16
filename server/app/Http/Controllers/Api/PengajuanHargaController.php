<?php

namespace App\Http\Controllers\Api;

use App\Enums\Tingkat;
use App\Http\Controllers\Controller;
use App\Http\Resources\PersetujuanResource;
use App\Models\Persetujuan;
use App\Models\SatuanProduk;
use App\Services\PengajuanHargaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PengajuanHargaController extends Controller
{
    public function __construct(private PengajuanHargaService $layanan) {}

    /** Staf melihat pengajuan lokasinya; owner/admin melihat semua. */
    public function index(Request $request)
    {
        $p = $request->user();
        $q = Persetujuan::with(['lokasi', 'pemohon', 'pemutus'])->where('jenis', 'harga_cabang')->latest('id');
        if (! $p->semuaLokasi()) {
            $q->where('lokasi_id', $p->lokasi_id);
        }
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }

        return PersetujuanResource::collection($q->paginate(50));
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'satuan_produk_id' => 'required|integer|exists:satuan_produk,id',
            'tingkat' => ['required', Rule::enum(Tingkat::class)],
            'harga_baru' => 'required|integer|min:1',
            'alasan' => 'required|string|max:255',
            'berlaku_sampai' => 'nullable|date_format:Y-m-d',
        ]);
        $p = $this->layanan->ajukan(
            $request->user(), SatuanProduk::with('produk')->findOrFail($v['satuan_produk_id']), Tingkat::from($v['tingkat']),
            $v['harga_baru'], $v['alasan'], $v['berlaku_sampai'] ?? null,
        );

        return (new PersetujuanResource($p))->response()->setStatusCode(201);
    }

    public function batalkan(Request $request, Persetujuan $persetujuan)
    {
        return new PersetujuanResource($this->layanan->batalkan($request->user(), $persetujuan));
    }
}
