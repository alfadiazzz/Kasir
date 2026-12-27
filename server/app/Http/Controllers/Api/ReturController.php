<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReturResource;
use App\Models\LogAktivitas;
use App\Models\Retur;
use App\Services\Retur\ReturService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class ReturController extends Controller
{
    private const RELASI = ['lokasi', 'kasir', 'pelanggan', 'transaksi', 'baris.transaksiBaris'];

    public function __construct(private ReturService $layanan) {}

    /** Cari transaksi untuk diretur: sisa per baris + syarat yang tidak terpenuhi. */
    public function cari(Request $request)
    {
        $v = $request->validate(['nomor' => 'required|string|max:30']);
        $h = $this->layanan->cari($v['nomor'], Konteks::saat()->perangkat);
        $t = $h['transaksi'];

        return ['data' => [
            'transaksi' => [
                'id' => $t->id, 'nomor' => $t->nomor, 'dibuat_pada' => $t->dibuat_pada->toIso8601String(), 'total' => (int) $t->total,
                'lokasi' => ['id' => $t->lokasi_id, 'kode' => $t->lokasi->kode, 'nama' => $t->lokasi->namaPenjualan()],
                'pelanggan' => $t->pelanggan ? ['id' => $t->pelanggan->id, 'nama' => $t->pelanggan->nama] : null,
            ],
            'baris' => $h['baris'],
            'pengecualian' => $h['pengecualian'],
            'sisa_bon_transaksi' => $h['sisa_bon_transaksi'],
        ]];
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'transaksi_id' => 'required|integer',
            'baris' => 'required|array|min:1|max:200',
            'baris.*.transaksi_baris_id' => 'required|integer',
            'baris.*.jumlah' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'baris.*.kondisi' => 'required|in:baik,rusak',
            'tersegel' => 'required|boolean',
            'metode_uang' => 'nullable|in:tunai,transfer',
            'referensi' => 'nullable|string|max:100',
            'alasan' => 'nullable|string|max:255',
            'token' => 'nullable|string|max:100',
        ], ['baris.*.jumlah.regex' => 'Jumlah harus angka positif, maksimal 3 desimal.']);
        $r = $this->layanan->ajukan($request->user(), Konteks::saat()->perangkat, $v, $request->attributes->get('kunci_kirim'));

        return (new ReturResource($r->load(self::RELASI)))->response()->setStatusCode(201);
    }

    public function proses(Request $request, Retur $retur)
    {
        $v = $request->validate(['metode_uang' => 'nullable|in:tunai,transfer', 'referensi' => 'nullable|string|max:100']);
        $r = $this->layanan->proses($retur, $request->user(), Konteks::saat()->perangkat, $v['metode_uang'] ?? null, $v['referensi'] ?? null, $request->attributes->get('kunci_kirim'));

        return new ReturResource($r->load(self::RELASI));
    }

    public function batalkan(Request $request, Retur $retur)
    {
        $this->bolehBaca($request, $retur);
        $v = $request->validate(['token' => 'nullable|string|max:100', 'alasan' => 'required|string|max:255']);
        $r = $this->layanan->batalkan($retur, $request->user(), Konteks::saat()->perangkat, $v['token'] ?? null, $v['alasan']);

        return new ReturResource($r->load(self::RELASI));
    }

    /** Retur per tanggal dibuat; `status=menunggu,disetujui` untuk yang belum diproses. */
    public function index(Request $request)
    {
        $v = $request->validate(['tanggal' => 'nullable|date', 'lokasi' => 'nullable|integer', 'status' => 'nullable|string']);
        $u = $request->user();
        $lokasi = $u->semuaLokasi() ? ($v['lokasi'] ?? null) : $u->lokasi_id;
        $q = Retur::with(self::RELASI)->orderByDesc('id')->limit(500)->when($lokasi, fn ($q) => $q->where('lokasi_id', $lokasi));
        if (! empty($v['status'])) {
            $q->whereIn('status', explode(',', $v['status']));
        } else {
            $q->whereDate('dibuat_pada', $v['tanggal'] ?? today());
        }

        return ReturResource::collection($q->get());
    }

    public function show(Request $request, Retur $retur)
    {
        $this->bolehBaca($request, $retur);

        return new ReturResource($retur->load(self::RELASI));
    }

    public function cetakUlang(Request $request, Retur $retur)
    {
        $this->bolehBaca($request, $retur);
        $lama = $retur->cetak_ulang;
        $retur->cetak_ulang = $lama + 1;
        $retur->saveQuietly();
        LogAktivitas::catat('retur.cetak_ulang', $retur, ['cetak_ulang' => $lama], ['cetak_ulang' => $retur->cetak_ulang]);

        return new ReturResource($retur->load(self::RELASI));
    }

    private function bolehBaca(Request $request, Retur $r): void
    {
        if (! $request->user()->bolehLokasi($r->lokasi_id)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }
}
