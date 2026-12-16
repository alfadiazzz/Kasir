<?php

namespace App\Http\Controllers\Api;

use App\Enums\Peran;
use App\Http\Controllers\Controller;
use App\Http\Resources\PenggunaResource;
use App\Models\Pengguna;
use App\Services\PenggunaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PenggunaController extends Controller
{
    public function __construct(private PenggunaService $layanan) {}

    public function index(Request $request)
    {
        $q = Pengguna::with('lokasi')->orderByDesc('aktif')->orderBy('nama');
        if ($request->filled('lokasi_id')) {
            $q->where('lokasi_id', $request->integer('lokasi_id'));
        }

        return PenggunaResource::collection($q->get());
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100',
            'peran' => ['required', Rule::enum(Peran::class)],
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
            'pin' => 'nullable|string',
        ]);
        $p = $this->layanan->buat($v['nama'], Peran::from($v['peran']), $v['lokasi_id'] ?? null, $v['pin'] ?? null);

        return (new PenggunaResource($p))->response()->setStatusCode(201);
    }

    public function update(Request $request, Pengguna $pengguna)
    {
        $v = $request->validate([
            'nama' => 'sometimes|required|string|max:100',
            'peran' => ['sometimes', Rule::enum(Peran::class)],
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
        ]);

        return new PenggunaResource($this->layanan->ubah($pengguna, $v));
    }

    public function resetPin(Request $request, Pengguna $pengguna)
    {
        $v = $request->validate(['pin' => 'nullable|string']);

        return new PenggunaResource($this->layanan->resetPin($pengguna, $v['pin'] ?? null));
    }

    public function nonaktifkan(Pengguna $pengguna)
    {
        return new PenggunaResource($this->layanan->aturAktif($pengguna, false));
    }

    public function aktifkan(Pengguna $pengguna)
    {
        return new PenggunaResource($this->layanan->aturAktif($pengguna, true));
    }
}
