<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Data struk retur. */
class ReturResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'dibuat_pada' => $this->dibuat_pada->toIso8601String(),
            'diproses_pada' => $this->diproses_pada?->toIso8601String(),
            'transaksi' => ['id' => $this->transaksi_id, 'nomor' => $this->transaksi->nomor, 'dibuat_pada' => $this->transaksi->dibuat_pada->toIso8601String()],
            'lokasi' => ['id' => $this->lokasi_id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->namaPenjualan()],
            'kasir' => ['id' => $this->kasir_id, 'nama' => $this->kasir->nama],
            'pelanggan' => $this->pelanggan ? ['id' => $this->pelanggan->id, 'nama' => $this->pelanggan->nama, 'saldo_poin' => (int) $this->pelanggan->saldo_poin] : null,
            'status' => $this->status,
            'nilai' => (int) $this->nilai,
            'kurangi_bon' => (int) $this->kurangi_bon,
            'uang_kembali' => (int) $this->uang_kembali,
            'metode_uang' => $this->metode_uang,
            'referensi' => $this->referensi,
            'alasan' => $this->alasan,
            'pengecualian' => $this->pengecualian ?? [],
            'persetujuan_id' => $this->persetujuan_id,
            'alasan_batal' => $this->alasan_batal,
            'cetak_ulang' => $this->cetak_ulang,
            'baris' => $this->baris->map(fn ($b) => [
                'transaksi_baris_id' => $b->transaksi_baris_id, 'nama_produk' => $b->transaksiBaris->nama_produk, 'nama_satuan' => $b->transaksiBaris->nama_satuan,
                'jumlah' => $b->jumlah, 'kondisi' => $b->kondisi, 'nilai' => (int) $b->nilai,
            ])->values(),
        ];
    }
}
