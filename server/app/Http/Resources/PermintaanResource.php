<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermintaanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lokasi' => ['id' => $this->lokasi->id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->nama],
            'status' => $this->status,
            'catatan' => $this->catatan,
            'alasan_tolak' => $this->alasan_tolak,
            'dibuat_oleh' => $this->pembuat->nama,
            'dibuat_pada' => $this->created_at?->toIso8601String(),
            'surat_jalan_id' => $this->suratJalan?->id,
            'baris' => $this->baris->map(fn ($b) => [
                'produk_id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_produk_id' => $b->satuan_produk_id,
                'satuan' => $b->satuan->nama, 'jumlah' => (string) $b->jumlah,
            ]),
        ];
    }
}
