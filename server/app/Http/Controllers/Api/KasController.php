<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\SesiKasResource;
use App\Models\SesiKas;
use App\Services\KasService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class KasController extends Controller
{
    public function __construct(private KasService $kas) {}

    public function index(Request $request)
    {
        $v = $request->validate(['tanggal' => 'nullable|date', 'lokasi' => 'nullable|integer']);
        $pengguna = $request->user();
        $lokasi = $pengguna->semuaLokasi() ? ($v['lokasi'] ?? null) : $pengguna->lokasi_id;
        $q = SesiKas::with(['lokasi', 'perangkat'])->whereDate('tanggal', $v['tanggal'] ?? today())->orderBy('lokasi_id')->orderBy('id');
        if ($lokasi) {
            $q->where('lokasi_id', $lokasi);
        }

        return SesiKasResource::collection($q->get());
    }

    public function aktif()
    {
        $perangkat = Konteks::saat()->perangkat;
        $sesi = $this->kas->aktif($perangkat);
        $lama = $this->kas->belumDitutup($perangkat);

        return [
            'data' => $sesi ? (new SesiKasResource($sesi->load(['lokasi', 'perangkat'])))->resolve() : null,
            'belum_ditutup' => $lama ? (new SesiKasResource($lama->load(['lokasi', 'perangkat'])))->resolve() : null,
        ];
    }

    public function buka(Request $request)
    {
        $v = $request->validate(['modal_awal' => 'required|integer|min:0|max:100000000']);
        $sesi = $this->kas->buka(Konteks::saat()->perangkat, $request->user(), $v['modal_awal']);

        return (new SesiKasResource($sesi->load(['lokasi', 'perangkat'])))->response()->setStatusCode(201);
    }

    public function pengeluaran(Request $request, SesiKas $sesi)
    {
        $this->milikKomputerIni($sesi);
        $v = $request->validate(['jumlah' => 'required|integer|min:1|max:100000000', 'keterangan' => 'required|string|max:255']);
        $p = $this->kas->catatPengeluaran($sesi, $request->user(), $v['jumlah'], $v['keterangan']);

        return response()->json(['data' => ['id' => $p->id, 'jumlah' => $p->jumlah, 'keterangan' => $p->keterangan]], 201);
    }

    public function ringkasan(Request $request, SesiKas $sesi)
    {
        if (! $request->user()->bolehLokasi($sesi->lokasi_id)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
        $sesi->load(['lokasi', 'perangkat']);

        return ['data' => array_merge((new SesiKasResource($sesi))->resolve(), $this->kas->ringkasan($sesi))];
    }

    public function tutup(Request $request, SesiKas $sesi)
    {
        $this->milikKomputerIni($sesi);
        $v = $request->validate([
            'rincian' => 'nullable|array',
            'uang_dihitung' => 'nullable|integer|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);
        $sesi = $this->kas->tutup($sesi, $request->user(), $v['rincian'] ?? null, $v['uang_dihitung'] ?? null, $v['catatan'] ?? null)->load(['lokasi', 'perangkat']);

        return ['data' => array_merge((new SesiKasResource($sesi))->resolve(), $this->kas->ringkasan($sesi))];
    }

    private function milikKomputerIni(SesiKas $sesi): void
    {
        if ($sesi->perangkat_id !== Konteks::saat()->perangkat?->id) {
            throw new AturanBisnisException('Kas ini milik komputer kasir lain.', 403);
        }
    }
}
