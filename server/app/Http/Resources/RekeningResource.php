<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RekeningResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'bank' => $this->bank, 'nomor' => $this->nomor, 'atas_nama' => $this->atas_nama, 'aktif' => $this->aktif, 'urutan' => $this->urutan];
    }
}
