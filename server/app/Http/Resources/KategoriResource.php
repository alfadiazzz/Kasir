<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KategoriResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'nama' => $this->nama, 'urutan' => $this->urutan, 'aktif' => $this->aktif];
    }
}
