<?php

namespace App\Http\Controllers\Api;

use App\Enums\JenisPerangkat;
use App\Http\Controllers\Controller;
use App\Http\Resources\LokasiResource;
use App\Http\Resources\PerangkatResource;
use App\Models\Perangkat;
use App\Services\PerangkatService;
use App\Support\Konteks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerangkatController extends Controller
{
    public function __construct(private PerangkatService $layanan) {}

    public function index(Request $request)
    {
        $q = Perangkat::with('lokasi')->orderByRaw('dicabut_pada IS NOT NULL')->orderBy('nama');
        if ($request->filled('lokasi_id')) {
            $q->where('lokasi_id', $request->integer('lokasi_id'));
        }

        return PerangkatResource::collection($q->get());
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100',
            'jenis' => ['required', Rule::enum(JenisPerangkat::class)],
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
        ]);
        [$p, $kode] = $this->layanan->buat($v['nama'], JenisPerangkat::from($v['jenis']), $v['lokasi_id'] ?? null, $request->user());
        $r = new PerangkatResource($p->load('lokasi'));
        $r->kodeDaftar = $kode;

        return $r->response()->setStatusCode(201);
    }

    public function update(Request $request, Perangkat $perangkat)
    {
        $perangkat->update($request->validate(['nama' => 'required|string|max:100']));

        return new PerangkatResource($perangkat->load('lokasi'));
    }

    public function kodeBaru(Perangkat $perangkat)
    {
        $kode = $this->layanan->kodeBaru($perangkat);
        $r = new PerangkatResource($perangkat->fresh('lokasi'));
        $r->kodeDaftar = $kode;

        return $r;
    }

    public function cabut(Perangkat $perangkat)
    {
        return new PerangkatResource($this->layanan->cabut($perangkat)->load('lokasi'));
    }

    /** HP Manajemen mendaftarkan alamat notifikasinya setelah masuk PIN. */
    public function tokenPush(Request $request)
    {
        $v = $request->validate(['token' => 'required|string|max:512', 'platform' => 'required|in:android,ios']);
        $this->layanan->aturTokenPush(Konteks::saat()->perangkat, $request->user(), $v['token'], $v['platform']);

        return response()->noContent();
    }

    /** Dipanggil aplikasi yang baru dipasang, dengan kode dari owner/admin. */
    public function daftar(Request $request)
    {
        $v = $request->validate([
            'kode' => 'required|string|max:20',
            'platform' => 'nullable|string|max:30',
            'versi_aplikasi' => 'nullable|string|max:20',
        ]);
        [$p, $token] = $this->layanan->daftar($v['kode'], $v['platform'] ?? null, $v['versi_aplikasi'] ?? null);

        return response()->json([
            'token_perangkat' => $token,
            'perangkat' => [
                'id' => $p->id,
                'nama' => $p->nama,
                'jenis' => $p->jenis->value,
                'lokasi' => $p->lokasi ? new LokasiResource($p->lokasi) : null,
            ],
        ], 201);
    }
}
