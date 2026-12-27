<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PelangganResource;
use App\Models\Pelanggan;
use App\Models\Transaksi;
use App\Services\PelangganService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PelangganController extends Controller
{
    public function __construct(private PelangganService $layanan) {}

    public function index(Request $request)
    {
        $semua = $request->boolean('termasuk_nonaktif') && $request->user()->can('pelanggan.atur_tingkat');

        return PelangganResource::collection($this->layanan->cari($request->query('cari'), $semua));
    }

    public function show(Pelanggan $pelanggan)
    {
        $riwayat = Transaksi::where('pelanggan_id', $pelanggan->id)->with('sesiKas.lokasi')->latest('id')->limit(50)->get()
            ->map(fn ($t) => [
                'id' => $t->id, 'nomor' => $t->nomor, 'lokasi' => $t->sesiKas->lokasi->namaPenjualan(), 'total' => $t->total,
                'status' => $t->status, 'dibuat_pada' => $t->dibuat_pada->toIso8601String(),
            ])->all();

        return ['data' => (new PelangganResource($pelanggan))->resolve() + ['riwayat' => $riwayat]];
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100',
            'no_hp' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:255',
            'tingkat' => ['nullable', Rule::in(['eceran', 'langganan', 'grosir'])],
        ]);

        return (new PelangganResource($this->layanan->buat($request->user(), $v)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Pelanggan $pelanggan)
    {
        $v = $request->validate([
            'nama' => 'sometimes|required|string|max:100',
            'no_hp' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:255',
            'tingkat' => ['sometimes', Rule::in(['eceran', 'langganan', 'grosir'])],
            'aktif' => 'sometimes|boolean',
            'batas_bon' => 'sometimes|integer|min:0',
        ]);

        return new PelangganResource($this->layanan->ubah($request->user(), $pelanggan, $v));
    }
}
