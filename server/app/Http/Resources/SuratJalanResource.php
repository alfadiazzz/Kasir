<?php

namespace App\Http\Resources;

use App\Support\Jumlah;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SuratJalanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lokasi = fn ($l) => ['id' => $l->id, 'kode' => $l->kode, 'nama' => $l->nama];

        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'arah' => $this->arah,
            'status' => $this->status,
            'asal' => $lokasi($this->asal),
            'tujuan' => $lokasi($this->tujuan),
            'permintaan_id' => $this->permintaan_id,
            'catatan' => $this->catatan,
            'dibuat_pada' => $this->created_at?->toIso8601String(),
            'dikirim_pada' => $this->dikirim_pada?->toIso8601String(),
            'diterima_pada' => $this->diterima_pada?->toIso8601String(),
            'ada_selisih' => $this->ada_selisih,
            'selisih_dicek' => $this->selisih_dicek_pada !== null,
            'jumlah_baris' => $this->whenCounted('baris'),
            'baris' => $this->whenLoaded('baris', fn () => $this->baris->map(fn ($b) => [
                'produk_id' => $b->produk_id,
                'nama' => $b->produk->nama,
                'punya_kedaluwarsa' => $b->produk->punya_kedaluwarsa,
                'satuan_produk_id' => $b->satuan_produk_id,
                'satuan' => $b->satuan->nama,
                'faktor' => (string) $b->satuan->faktor,
                'satuan_dasar' => $b->produk->satuanDasar?->nama,
                'jumlah_rencana' => $b->jumlah_rencana !== null ? (string) $b->jumlah_rencana : null,
                'dikirim_dasar' => (string) $b->jumlah_dikirim_dasar,
                'diterima_dasar' => $b->jumlah_diterima_dasar !== null ? (string) $b->jumlah_diterima_dasar : null,
                'rusak_dasar' => (string) $b->jumlah_rusak_dasar,
                'selisih_dasar' => $b->jumlah_diterima_dasar !== null ? Jumlah::kurang((string) $b->jumlah_diterima_dasar, (string) $b->jumlah_dikirim_dasar) : null,
                'alasan_selisih' => $b->alasan_selisih,
                'batch' => $b->batch->map(fn ($x) => ['tgl_kedaluwarsa' => $x->tgl_kedaluwarsa?->toDateString(), 'jumlah_dasar' => (string) $x->jumlah_dasar]),
            ])),
        ];
    }
}
