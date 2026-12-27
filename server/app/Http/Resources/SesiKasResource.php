<?php

namespace App\Http\Resources;

use App\Services\KasService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SesiKasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tanggal' => $this->tanggal->toDateString(),
            'status' => $this->status,
            'lokasi' => ['id' => $this->lokasi_id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->namaPenjualan(), 'jenis' => $this->lokasi->jenis],
            'perangkat' => ['id' => $this->perangkat_id, 'nama' => $this->perangkat->nama],
            'modal_awal' => (int) $this->modal_awal,
            'dibuka_pada' => $this->dibuka_pada->toIso8601String(),
            'ditutup_pada' => $this->ditutup_pada?->toIso8601String(),
            'uang_dihitung' => $this->uang_dihitung,
            'uang_seharusnya' => $this->uang_seharusnya,
            'selisih' => $this->selisih,
            'selisih_besar' => app(KasService::class)->selisihBesar($this->resource),
            'rincian_pecahan' => $this->rincian_pecahan,
            'catatan' => $this->catatan,
        ];
    }
}
