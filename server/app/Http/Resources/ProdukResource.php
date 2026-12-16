<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class ProdukResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kode' => $this->kode,
            'kode_internal' => $this->kode_internal,
            'nama' => $this->nama,
            'merek' => $this->merek,
            'kategori' => new KategoriResource($this->whenLoaded('kategori')),
            'kategori_id' => $this->kategori_id,
            'bahan_aktif' => $this->bahan_aktif,
            'foto' => $this->foto,
            'status' => $this->status,
            'dijual_curah' => $this->dijual_curah,
            'punya_kedaluwarsa' => $this->punya_kedaluwarsa,
            'satuan' => SatuanResource::collection($this->whenLoaded('satuan')),
            // Harga modal hanya untuk owner, difilter di server (prd.md §5).
            'hpp_rata' => $this->when(Gate::allows('hpp.lihat'), $this->hpp_rata),
            'diubah_pada' => $this->updated_at?->toIso8601String(),
        ];
    }
}
