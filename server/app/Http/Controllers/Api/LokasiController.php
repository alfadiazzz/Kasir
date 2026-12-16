<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\LokasiResource;
use App\Models\Lokasi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LokasiController extends Controller
{
    public function index()
    {
        return LokasiResource::collection(Lokasi::orderByRaw("jenis = 'cabang'")->orderBy('nama')->get());
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'kode' => ['required', 'string', 'regex:/^[A-Z]{2,5}$/', 'unique:lokasi,kode'],
            'nama' => 'required|string|max:100',
            'jenis' => ['required', Rule::in(['pusat', 'cabang'])],
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
        ], ['kode.regex' => 'Kode lokasi harus 2–5 huruf kapital, mis. NGW.']);
        if ($v['jenis'] === 'pusat' && Lokasi::pusat()) {
            throw new AturanBisnisException('Gudang pusat sudah ada. Hanya boleh ada satu gudang pusat.');
        }

        // Cabang baru mulai dengan stok 0 (prd.md §7.2): tidak ada data stok yang ikut dibuat.
        return (new LokasiResource(Lokasi::create($v)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Lokasi $lokasi)
    {
        $v = $request->validate([
            'nama' => 'sometimes|required|string|max:100',
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
            'aktif' => 'sometimes|boolean',
        ]);
        if (array_key_exists('aktif', $v) && ! $v['aktif'] && $lokasi->adalahPusat()) {
            throw new AturanBisnisException('Gudang pusat tidak bisa dinonaktifkan.');
        }
        $lokasi->update($v);

        return new LokasiResource($lokasi);
    }
}
