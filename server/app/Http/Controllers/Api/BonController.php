<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bon;
use App\Models\Lokasi;
use App\Models\Pelanggan;
use App\Models\PoinRiwayat;
use Illuminate\Http\Request;

/** Daftar bon, laporan piutang, dan riwayat poin (prd.md §7.5, §7.7). */
class BonController extends Controller
{
    /** Bon satu pelanggan di semua cabang. `semua=1` termasuk yang lunas/batal. */
    public function pelanggan(Request $request, Pelanggan $pelanggan)
    {
        $q = Bon::with('transaksi', 'lokasi')->where('bon.pelanggan_id', $pelanggan->id)
            ->join('transaksi', 'transaksi.id', '=', 'bon.transaksi_id')->orderBy('transaksi.dibuat_pada')->orderBy('bon.id')->select('bon.*');
        if (! $request->boolean('semua')) {
            $q->where('bon.status', 'belum_lunas');
        }
        $bon = $q->limit(500)->get();

        return ['data' => [
            'pelanggan' => ['id' => $pelanggan->id, 'nama' => $pelanggan->nama, 'batas_bon' => (int) $pelanggan->batas_bon, 'saldo_poin' => (int) $pelanggan->saldo_poin],
            'sisa_bon' => (int) $pelanggan->bon()->where('status', 'belum_lunas')->sum('sisa'),
            'bon' => $bon->map(fn (Bon $b) => $this->baris($b))->values(),
        ]];
    }

    /** Bon terlama (belum lunas) untuk menagih, bisa difilter cabang. */
    public function index(Request $request)
    {
        $v = $request->validate(['lokasi' => 'nullable|integer']);
        $bon = Bon::with('transaksi', 'lokasi', 'pelanggan')->where('bon.status', 'belum_lunas')
            ->when($v['lokasi'] ?? null, fn ($q, $l) => $q->where('bon.lokasi_id', $l))
            ->join('transaksi', 'transaksi.id', '=', 'bon.transaksi_id')->orderBy('transaksi.dibuat_pada')->orderBy('bon.id')->select('bon.*')
            ->limit(500)->get();

        return ['data' => $bon->map(fn (Bon $b) => $this->baris($b) + ['pelanggan' => ['id' => $b->pelanggan_id, 'nama' => $b->pelanggan->nama, 'no_hp' => $b->pelanggan->no_hp]])->values()];
    }

    /** Total piutang per cabang (cabang tempat bon dibuat). */
    public function ringkasan()
    {
        $per = Bon::where('status', 'belum_lunas')->groupBy('lokasi_id')->selectRaw('lokasi_id, SUM(sisa) AS sisa, COUNT(*) AS jumlah, COUNT(DISTINCT pelanggan_id) AS pelanggan')->get()->keyBy('lokasi_id');
        $cabang = Lokasi::where('jenis', 'cabang')->orderBy('nama')->get()->map(fn ($l) => [
            'lokasi' => ['id' => $l->id, 'kode' => $l->kode, 'nama' => $l->nama],
            'sisa' => (int) ($per[$l->id]->sisa ?? 0), 'jumlah_bon' => (int) ($per[$l->id]->jumlah ?? 0), 'jumlah_pelanggan' => (int) ($per[$l->id]->pelanggan ?? 0),
        ]);

        return ['data' => ['total' => $cabang->sum('sisa'), 'per_cabang' => $cabang->values()]];
    }

    public function poin(Pelanggan $pelanggan)
    {
        $r = PoinRiwayat::with('transaksi:id,nomor')->where('pelanggan_id', $pelanggan->id)->orderByDesc('id')->limit(200)->get();

        return ['data' => [
            'saldo_poin' => (int) $pelanggan->saldo_poin,
            'riwayat' => $r->map(fn ($x) => [
                'id' => $x->id, 'perubahan' => $x->perubahan, 'saldo_setelah' => $x->saldo_setelah, 'sumber' => $x->sumber,
                'nomor_transaksi' => $x->transaksi->nomor, 'dibuat_pada' => $x->dibuat_pada->toIso8601String(),
            ])->values(),
        ]];
    }

    private function baris(Bon $b): array
    {
        return [
            'id' => $b->id, 'transaksi_id' => $b->transaksi_id, 'nomor_transaksi' => $b->transaksi->nomor,
            'tanggal' => $b->transaksi->dibuat_pada->toIso8601String(), 'umur_hari' => (int) $b->transaksi->dibuat_pada->copy()->startOfDay()->diffInDays(today()),
            'lokasi' => ['id' => $b->lokasi_id, 'kode' => $b->lokasi->kode, 'nama' => $b->lokasi->nama],
            'jumlah' => (int) $b->jumlah, 'terbayar' => (int) $b->terbayar, 'berkurang_retur' => (int) $b->berkurang_retur, 'sisa' => (int) $b->sisa, 'status' => $b->status,
        ];
    }
}
