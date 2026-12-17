<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PelangganResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'no_hp' => $this->no_hp,
            'alamat' => $this->alamat,
            'tingkat' => $this->tingkat,
            'catatan' => $this->catatan,
            'aktif' => $this->aktif,
            'didaftarkan_di' => $this->didaftarkan_di,
        ];
    }
}
