<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PersetujuanResource extends JsonResource
{
    /**
     * Laravel tidak membungkus resource yang punya kunci `data` sendiri, jadi dibungkus manual
     * supaya bentuknya sama dengan endpoint lain: {"data": {...}}.
     */
    public function bungkus(int $status = 200)
    {
        return response()->json(['data' => $this->resolve()], $status);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jenis' => $this->jenis,
            'status' => $this->status,
            'lokasi' => new LokasiResource($this->lokasi),
            'diminta_oleh' => ['id' => $this->diminta_oleh, 'nama' => $this->pemohon?->nama],
            'data' => $this->data,
            'diputuskan_oleh' => $this->diputuskan_oleh ? ['id' => $this->diputuskan_oleh, 'nama' => $this->pemutus?->nama] : null,
            'diputuskan_pada' => $this->diputuskan_pada?->toIso8601String(),
            'catatan' => $this->catatan,
            'dibuat_pada' => $this->created_at?->toIso8601String(),
        ];
    }
}
