<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenggunaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'peran' => $this->peran->value,
            'peran_label' => $this->peran->label(),
            'lokasi' => $this->lokasi_id ? new LokasiResource($this->lokasi) : null,
            'aktif' => $this->aktif,
            'pin_diubah_pada' => $this->pin_diubah_pada?->toIso8601String(),
            // PIN polos hanya ada sesaat setelah dibuat/di-reset, untuk ditampilkan sekali ke owner.
            'pin' => $this->when($this->pinPolos !== null, $this->pinPolos),
        ];
    }
}
