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
            'batas_bon' => (int) $this->batas_bon,
            'saldo_poin' => (int) $this->saldo_poin,
            'sisa_bon' => (int) ($this->sisa_bon ?? $this->bon()->where('status', 'belum_lunas')->sum('sisa')),
            'catatan' => $this->catatan,
            'aktif' => $this->aktif,
            'didaftarkan_di' => $this->didaftarkan_di,
        ];
    }
}
