<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OtorisasiService;
use App\Support\Konteks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OtorisasiController extends Controller
{
    public function store(Request $request, OtorisasiService $layanan)
    {
        $v = $request->validate([
            'pin' => 'required|string|max:20',
            'aksi' => ['required', Rule::in(OtorisasiService::AKSI)],
            'subjek' => 'nullable|string|max:100',
        ]);
        [$o, $token] = $layanan->beri(Konteks::saat()->perangkat, $v['pin'], $v['aksi'], $v['subjek'] ?? null);

        return response()->json(['data' => [
            'token' => $token, 'aksi' => $o->aksi, 'kedaluwarsa' => $o->kedaluwarsa->toIso8601String(),
            'oleh' => ['id' => $o->pemilik->id, 'nama' => $o->pemilik->nama],
        ]], 201);
    }
}
