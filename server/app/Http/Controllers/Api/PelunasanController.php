<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PelunasanResource;
use App\Models\LogAktivitas;
use App\Models\Pelunasan;
use App\Services\Bon\PelunasanService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class PelunasanController extends Controller
{
    private const RELASI = ['lokasi', 'kasir', 'pelanggan', 'rekening', 'alokasi.bon.transaksi'];

    public function __construct(private PelunasanService $layanan) {}

    public function store(Request $request)
    {
        $v = $request->validate([
            'pelanggan_id' => 'required|integer',
            'jumlah' => 'required|integer|min:1',
            'metode' => 'required|in:tunai,transfer',
            'uang_diterima' => 'nullable|integer|min:1',
            'rekening_id' => 'required_if:metode,transfer|nullable|integer',
            'dikonfirmasi' => 'sometimes|boolean',
            'referensi' => 'nullable|string|max:100',
        ]);
        $pl = $this->layanan->buat($request->user(), Konteks::saat()->perangkat, $v, $request->attributes->get('kunci_kirim'));

        return (new PelunasanResource($pl->load(self::RELASI)))->response()->setStatusCode(201);
    }

    public function index(Request $request)
    {
        $v = $request->validate(['tanggal' => 'nullable|date', 'lokasi' => 'nullable|integer']);
        $u = $request->user();
        $lokasi = $u->semuaLokasi() ? ($v['lokasi'] ?? null) : $u->lokasi_id;
        $q = Pelunasan::with(self::RELASI)->whereDate('dibuat_pada', $v['tanggal'] ?? today())->orderByDesc('id')->limit(500)
            ->when($lokasi, fn ($q) => $q->where('lokasi_id', $lokasi));

        return PelunasanResource::collection($q->get());
    }

    public function show(Request $request, Pelunasan $pelunasan)
    {
        $this->bolehBaca($request, $pelunasan);

        return new PelunasanResource($pelunasan->load(self::RELASI));
    }

    public function batalkan(Request $request, Pelunasan $pelunasan)
    {
        $this->bolehBaca($request, $pelunasan);
        $v = $request->validate(['token' => 'nullable|string|max:100', 'alasan' => 'required|string|max:255']);
        $pl = $this->layanan->batalkan($pelunasan, $request->user(), Konteks::saat()->perangkat, $v['token'] ?? null, $v['alasan']);

        return new PelunasanResource($pl->load(self::RELASI));
    }

    public function cetakUlang(Request $request, Pelunasan $pelunasan)
    {
        $this->bolehBaca($request, $pelunasan);
        $lama = $pelunasan->cetak_ulang;
        $pelunasan->cetak_ulang = $lama + 1;
        $pelunasan->saveQuietly();
        LogAktivitas::catat('pelunasan.cetak_ulang', $pelunasan, ['cetak_ulang' => $lama], ['cetak_ulang' => $pelunasan->cetak_ulang]);

        return new PelunasanResource($pelunasan->load(self::RELASI));
    }

    private function bolehBaca(Request $request, Pelunasan $p): void
    {
        if (! $request->user()->bolehLokasi($p->lokasi_id)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }
}
