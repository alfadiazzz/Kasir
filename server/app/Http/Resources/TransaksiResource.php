<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Data struk dan detail transaksi. HPP tidak pernah ikut. */
class TransaksiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'dibuat_pada' => $this->dibuat_pada->toIso8601String(),
            'lokasi' => ['id' => $this->lokasi_id, 'kode' => $this->lokasi->kode, 'nama' => $this->lokasi->namaPenjualan()],
            'kasir' => ['id' => $this->kasir_id, 'nama' => $this->kasir->nama],
            'pelanggan' => $this->pelanggan ? ['id' => $this->pelanggan->id, 'nama' => $this->pelanggan->nama, 'no_hp' => $this->pelanggan->no_hp, 'saldo_poin' => (int) $this->pelanggan->saldo_poin] : null,
            'tingkat' => $this->tingkat,
            'status' => $this->status,
            'jumlah_item' => $this->jumlah_item,
            'total' => (int) $this->total,
            'dibayar' => (int) $this->dibayar,
            'kembalian' => (int) $this->kembalian,
            'bon' => (int) $this->bon,
            'bon_sisa' => $this->relationLoaded('bonnya') && $this->bonnya ? (int) $this->bonnya->sisa : 0,
            'poin' => (int) $this->poin_diberikan,
            'cetak_ulang' => $this->cetak_ulang,
            'alasan_batal' => $this->alasan_batal,
            'dibatalkan_pada' => $this->dibatalkan_pada?->toIso8601String(),
            'baris' => $this->baris->map(fn ($b) => [
                'id' => $b->id, 'produk_id' => $b->produk_id, 'satuan_produk_id' => $b->satuan_produk_id,
                'nama_produk' => $b->nama_produk, 'nama_satuan' => $b->nama_satuan, 'jumlah' => $b->jumlah,
                'harga_satuan' => (int) $b->harga_satuan, 'sumber_harga' => $b->sumber_harga, 'subtotal' => (int) $b->subtotal,
            ])->values(),
            'pembayaran' => $this->pembayaran->map(fn ($p) => [
                'metode' => $p->metode, 'jumlah' => (int) $p->jumlah, 'uang_diterima' => $p->uang_diterima,
                'rekening' => $p->rekening ? ['bank' => $p->rekening->bank, 'nomor' => $p->rekening->nomor, 'atas_nama' => $p->rekening->atas_nama] : null,
                'referensi' => $p->referensi,
            ])->values(),
        ];
    }
}
