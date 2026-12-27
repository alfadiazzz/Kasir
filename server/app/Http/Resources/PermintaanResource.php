<?php

namespace App\Http\Resources;

use App\Models\Lokasi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermintaanResource extends JsonResource
{
    /** @var array<int, array{stok_cabang: string, sisa_pusat: string}> */
    private array $pertimbangan = [];

    /** @param  array<int, array{stok_cabang: string, sisa_pusat: string}>  $angka  id baris → angka satuan dasar */
    public function denganPertimbangan(array $angka): self
    {
        $this->pertimbangan = $angka;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lokasi' => ['id' => $this->lokasi->id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->nama],
            'status' => $this->status,
            'catatan' => $this->catatan,
            'alasan_tolak' => $this->alasan_tolak,
            'catatan_gudang' => $this->catatan_gudang,
            'diputuskan_oleh' => $this->pemutus?->nama,
            'diputuskan_pada' => $this->diputuskan_pada?->toIso8601String(),
            'bisa_dikembalikan' => $this->status === 'disetujui' && (bool) Lokasi::pusat()?->melayani_penjualan,
            'dibuat_oleh' => $this->pembuat->nama,
            'dibuat_pada' => $this->created_at?->toIso8601String(),
            'surat_jalan_id' => $this->suratJalan?->id,
            'baris' => $this->baris->map(fn ($b) => [
                'id' => $b->id, 'produk_id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_produk_id' => $b->satuan_produk_id,
                'satuan' => $b->satuan->nama, 'jumlah' => (string) $b->jumlah,
                'jumlah_disetujui' => $b->jumlah_disetujui !== null ? (string) $b->jumlah_disetujui : null,
                'faktor' => (string) $b->satuan->faktor, 'satuan_dasar' => $b->produk->satuanDasar?->nama,
            ] + ($this->pertimbangan[$b->id] ?? [])),
        ];
    }
}
