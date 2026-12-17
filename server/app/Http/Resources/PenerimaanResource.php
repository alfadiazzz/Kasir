<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class PenerimaanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Harga beli hanya untuk Owner (B1). Staf hanya tahu barisnya belum/sudah berharga.
        $owner = Gate::allows('hpp.lihat');

        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'lokasi_id' => $this->lokasi_id,
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'nama' => $this->supplier->nama]),
            'no_faktur' => $this->no_faktur,
            'tgl_faktur' => $this->tgl_faktur?->toDateString(),
            'dibuat_oleh' => $this->whenLoaded('pembuat', fn () => $this->pembuat->nama),
            'dibuat_pada' => $this->dibuat_pada?->toIso8601String(),
            'status' => $this->status,
            'alasan_batal' => $this->alasan_batal,
            'harga_beli_belum_lengkap' => $this->whenLoaded('baris', fn () => $this->baris->contains(fn ($b) => $b->harga_beli_satuan === null)),
            'baris' => $this->whenLoaded('baris', fn () => $this->baris->map(fn ($b) => [
                'produk_id' => $b->produk_id,
                'nama' => $b->produk->nama,
                'satuan' => $b->satuan->nama,
                'jumlah' => (string) $b->jumlah,
                'jumlah_dasar' => (string) $b->jumlah_dasar,
                'tgl_kedaluwarsa' => $b->tgl_kedaluwarsa?->toDateString(),
            ] + ($owner ? ['harga_beli_satuan' => $b->harga_beli_satuan] : []))),
        ];
    }
}
