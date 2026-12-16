<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerangkatResource extends JsonResource
{
    public ?string $kodeDaftar = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'jenis' => $this->jenis->value,
            'lokasi' => $this->lokasi_id ? new LokasiResource($this->lokasi) : null,
            'platform' => $this->platform,
            'versi_aplikasi' => $this->versi_aplikasi,
            'status' => $this->status(),
            'kode_kedaluwarsa' => $this->kode_kedaluwarsa?->toIso8601String(),
            'terdaftar_pada' => $this->terdaftar_pada?->toIso8601String(),
            'terakhir_aktif' => $this->terakhir_aktif?->toIso8601String(),
            'dicabut_pada' => $this->dicabut_pada?->toIso8601String(),
            'kode_daftar' => $this->when($this->kodeDaftar !== null, $this->kodeDaftar),
        ];
    }
}
