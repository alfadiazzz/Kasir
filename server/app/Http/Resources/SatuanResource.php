<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SatuanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'produk_id' => $this->produk_id,
            'nama' => $this->nama,
            'faktor' => $this->faktor,
            'adalah_dasar' => $this->adalah_dasar,
            'barcode' => $this->barcode,
            'harga_eceran' => $this->harga_eceran,
            'harga_langganan' => $this->harga_langganan,
            'harga_grosir' => $this->harga_grosir,
            'bisa_dijual' => $this->aktif && $this->harga_eceran !== null,
            'aktif' => $this->aktif,
        ];
    }
}
