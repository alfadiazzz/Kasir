<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PersetujuanResource;
use App\Models\Pelanggan;
use App\Models\Persetujuan;
use App\Services\Bon\BonService;
use App\Services\PengajuanHargaService;
use App\Services\PersetujuanService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class PersetujuanController extends Controller
{
    public function __construct(private PersetujuanService $layanan) {}

    public function index(Request $request)
    {
        $q = Persetujuan::with(['lokasi', 'pemohon', 'pemutus']);
        $status = $request->query('status', 'menunggu');
        $status === 'riwayat'
            ? $q->whereIn('status', ['disetujui', 'ditolak'])->latest('diputuskan_pada')->latest('id')
            : $q->where('status', $status)->latest('id');
        if ($request->filled('jenis')) {
            $q->where('jenis', $request->query('jenis'));
        }

        return PersetujuanResource::collection($q->paginate(50));
    }

    /** Kasir menanyakan status permintaannya sendiri; Owner/Admin boleh semua. */
    public function show(Request $request, Persetujuan $persetujuan)
    {
        $u = $request->user();
        if (! $u->can('persetujuan.lihat') && $persetujuan->diminta_oleh !== $u->id) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }

        return (new PersetujuanResource($persetujuan->load(['lokasi', 'pemohon', 'pemutus'])))->bungkus();
    }

    public function setujui(Request $request, Persetujuan $persetujuan)
    {
        $v = $request->validate(['catatan' => 'nullable|string|max:255']);

        return (new PersetujuanResource($this->layanan->setujui($request->user(), $persetujuan, $v['catatan'] ?? null)->load(['lokasi', 'pemohon', 'pemutus'])))->bungkus();
    }

    public function tolak(Request $request, Persetujuan $persetujuan)
    {
        $v = $request->validate(['catatan' => 'nullable|string|max:255', 'barang' => 'nullable|array|max:500', 'barang.*' => 'integer|distinct']);

        return (new PersetujuanResource($this->layanan->tolak($request->user(), $persetujuan, $v['catatan'] ?? null, $v['barang'] ?? [])->load(['lokasi', 'pemohon', 'pemutus'])))->bungkus();
    }

    public function mintaBon(Request $request, BonService $bon)
    {
        $v = $request->validate(['pelanggan_id' => 'required|integer', 'bon' => 'required|integer|min:1']);
        $p = Pelanggan::findOrFail($v['pelanggan_id']);

        return (new PersetujuanResource($bon->mintaIzin($request->user(), Konteks::saat()->perangkat, $p, $v['bon'])->load(['lokasi', 'pemohon'])))
            ->bungkus(201);
    }

    /** Pemohon membatalkan permintaannya yang masih menunggu (semua jenis). */
    public function batalkan(Request $request, Persetujuan $persetujuan, PengajuanHargaService $harga)
    {
        if ($persetujuan->jenis === 'retur') {
            throw new AturanBisnisException('Batalkan lewat layar Retur supaya returnya ikut batal.');
        }
        if ($persetujuan->jenis === 'opname') {
            throw new AturanBisnisException('Opname yang sudah dikirim tidak bisa ditarik. Minta pusat mengembalikan barangnya.');
        }

        return (new PersetujuanResource($harga->batalkan($request->user(), $persetujuan)->load(['lokasi', 'pemohon', 'pemutus'])))->bungkus();
    }
}
