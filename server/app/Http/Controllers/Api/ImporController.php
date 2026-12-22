<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Impor;
use App\Services\Impor\ImporService;
use Illuminate\Http\Request;

class ImporController extends Controller
{
    public function __construct(private ImporService $layanan) {}

    public function templat(string $jenis)
    {
        return response($this->layanan->templat($jenis), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"templat-{$jenis}.csv\"",
        ]);
    }

    public function unggah(Request $request, string $jenis)
    {
        $request->validate(['file' => 'required|file|max:10240|extensions:csv,txt,xlsx']);
        $f = $request->file('file');
        $impor = $this->layanan->pratinjau($jenis, $f->getRealPath(), $f->getClientOriginalName(), $request->user());

        return response()->json(['data' => $this->data($impor)], 201);
    }

    public function show(Impor $impor)
    {
        return ['data' => $this->data($impor)];
    }

    public function terapkan(Request $request, Impor $impor)
    {
        return ['data' => $this->data($this->layanan->terapkan($impor, $request->user()))];
    }

    public function batalkan(Impor $impor)
    {
        if ($impor->status === 'pratinjau') {
            $impor->update(['status' => 'dibatalkan']);
        }

        return ['data' => $this->data($impor)];
    }

    private function data(Impor $i): array
    {
        return [
            'id' => $i->id,
            'jenis' => $i->jenis,
            'nama_file' => $i->nama_file,
            'status' => $i->status,
            'ringkasan' => $i->ringkasan,
            'galat' => $i->galat,
            'peringatan' => $i->peringatan,
            'bisa_diterapkan' => $i->status === 'pratinjau' && empty($i->galat),
            'diterapkan_pada' => $i->diterapkan_pada?->toIso8601String(),
            'dibuat_pada' => $i->created_at?->toIso8601String(),
        ];
    }
}
