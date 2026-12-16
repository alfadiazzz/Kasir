<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LokasiResource;
use App\Http\Resources\PenggunaResource;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Services\LoginService;
use App\Support\Hak;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuthController extends Controller
{
    public function __construct(private LoginService $login) {}

    /** Info perangkat sebelum login (untuk layar PIN: nama lokasi). */
    public function perangkat(Request $request)
    {
        return ['perangkat' => $this->dataPerangkat($request->user())];
    }

    public function pin(Request $request)
    {
        $v = $request->validate(['pin' => 'required|string|max:12']);
        [$pengguna, $token] = $this->login->masuk($request->user(), $v['pin']);

        return response()->json(['token' => $token] + $this->sesi($pengguna, $request->user()));
    }

    public function saya(Request $request)
    {
        return $this->sesi($request->user(), $request->user()->currentAccessToken()->perangkat);
    }

    public function keluar(Request $request)
    {
        LogAktivitas::catat('auth.keluar', $request->user());
        $request->user()->currentAccessToken()->delete();

        return response()->json(['pesan' => 'Berhasil keluar.']);
    }

    private function sesi(Pengguna $p, Perangkat $d): array
    {
        $hak = collect(Hak::daftar())->keys()->filter(fn ($h) => Gate::forUser($p)->allows($h))->values();

        return [
            'pengguna' => new PenggunaResource($p->load('lokasi')),
            'perangkat' => $this->dataPerangkat($d),
            'hak' => $hak,
        ];
    }

    private function dataPerangkat(Perangkat $d): array
    {
        return [
            'id' => $d->id,
            'nama' => $d->nama,
            'jenis' => $d->jenis->value,
            'lokasi' => $d->lokasi ? new LokasiResource($d->lokasi) : null,
        ];
    }
}
