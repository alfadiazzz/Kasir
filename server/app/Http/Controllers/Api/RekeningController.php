<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RekeningResource;
use App\Models\Rekening;
use Illuminate\Http\Request;

/** Rekening tujuan transfer. Owner mengatur; staf cabang hanya melihat yang aktif. */
class RekeningController extends Controller
{
    public function index(Request $request)
    {
        $q = Rekening::orderBy('urutan')->orderBy('id');
        if ($request->user()->adalahStaf()) {
            $q->where('aktif', true);
        }

        return RekeningResource::collection($q->get());
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'bank' => 'required|string|max:50',
            'nomor' => 'required|string|max:50',
            'atas_nama' => 'required|string|max:100',
            'urutan' => 'sometimes|integer|min:0|max:65535',
        ]);

        return (new RekeningResource(Rekening::create($v)->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Rekening $rekening)
    {
        $v = $request->validate([
            'bank' => 'sometimes|required|string|max:50',
            'nomor' => 'sometimes|required|string|max:50',
            'atas_nama' => 'sometimes|required|string|max:100',
            'aktif' => 'sometimes|boolean',
            'urutan' => 'sometimes|integer|min:0|max:65535',
        ]);
        $rekening->update($v);

        return new RekeningResource($rekening);
    }
}
