<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LokasiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kode' => $this->kode,
            'nama' => $this->nama,
            'jenis' => $this->jenis,
            'alamat' => $this->alamat,
            'telepon' => $this->telepon,
            'aktif' => $this->aktif,
            'melayani_penjualan' => $this->berjualan(),
            'nama_toko' => $this->nama_toko,
        ];
    }
}
