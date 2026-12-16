<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\KategoriResource;
use App\Models\Kategori;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KategoriController extends Controller
{
    public function index()
    {
        return KategoriResource::collection(Kategori::orderBy('urutan')->orderBy('nama')->get());
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:60|unique:kategori,nama',
            'urutan' => 'nullable|integer|min:0',
        ]);

        return (new KategoriResource(Kategori::create($v)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Kategori $kategori)
    {
        $v = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:60', Rule::unique('kategori', 'nama')->ignore($kategori->id)],
            'urutan' => 'nullable|integer|min:0',
            'aktif' => 'sometimes|boolean',
        ]);
        $kategori->update($v);

        return new KategoriResource($kategori);
    }
}
