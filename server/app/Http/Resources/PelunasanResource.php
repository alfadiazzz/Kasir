<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Data struk pelunasan. */
class PelunasanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'dibuat_pada' => $this->dibuat_pada->toIso8601String(),
            'lokasi' => ['id' => $this->lokasi_id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->nama],
            'kasir' => ['id' => $this->kasir_id, 'nama' => $this->kasir->nama],
            'pelanggan' => ['id' => $this->pelanggan->id, 'nama' => $this->pelanggan->nama, 'no_hp' => $this->pelanggan->no_hp, 'saldo_poin' => (int) $this->pelanggan->saldo_poin],
            'jumlah' => (int) $this->jumlah,
            'metode' => $this->metode,
            'uang_diterima' => $this->uang_diterima === null ? null : (int) $this->uang_diterima,
            'kembalian' => (int) $this->kembalian,
            'rekening' => $this->rekening ? ['bank' => $this->rekening->bank, 'nomor' => $this->rekening->nomor, 'atas_nama' => $this->rekening->atas_nama] : null,
            'referensi' => $this->referensi,
            'status' => $this->status,
            'alasan_batal' => $this->alasan_batal,
            'cetak_ulang' => $this->cetak_ulang,
            'alokasi' => $this->alokasi->map(fn ($a) => [
                'bon_id' => $a->bon_id, 'nomor_transaksi' => $a->bon->transaksi->nomor, 'tanggal' => $a->bon->transaksi->dibuat_pada->toIso8601String(),
                'jumlah' => (int) $a->jumlah, 'sisa_bon' => (int) $a->bon->sisa, 'lunas' => $a->bon->status === 'lunas',
            ])->values(),
            'sisa_bon_pelanggan' => (int) $this->pelanggan->bon()->where('status', 'belum_lunas')->sum('sisa'),
        ];
    }
}
