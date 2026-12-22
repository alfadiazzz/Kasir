<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransaksiResource;
use App\Models\Bon;
use App\Models\LogAktivitas;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Services\StokService;
use App\Services\TransaksiService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class TransaksiController extends Controller
{
    private const RELASI = ['lokasi', 'kasir', 'pelanggan', 'baris', 'pembayaran.rekening', 'bonnya'];

    public function __construct(private TransaksiService $layanan, private StokService $stok) {}

    public function store(Request $request)
    {
        $v = $request->validate([
            'pelanggan_id' => 'nullable|integer',
            'baris' => 'required|array|min:1|max:200',
            'baris.*.satuan_produk_id' => 'required|integer',
            'baris.*.jumlah' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'baris.*.harga_satuan' => 'required|integer|min:0',
            'pembayaran' => 'present|array|max:10',
            'bon' => 'sometimes|boolean',
            'persetujuan_id' => 'nullable|integer',
            'token' => 'nullable|string|max:100',
            'pembayaran.*.metode' => 'required|in:tunai,transfer',
            'pembayaran.*.jumlah' => 'required_if:pembayaran.*.metode,transfer|integer|min:1',
            'pembayaran.*.uang_diterima' => 'required_if:pembayaran.*.metode,tunai|integer|min:1',
            'pembayaran.*.rekening_id' => 'required_if:pembayaran.*.metode,transfer|integer',
            'pembayaran.*.dikonfirmasi' => 'sometimes|boolean',
            'pembayaran.*.referensi' => 'nullable|string|max:100',
        ], ['baris.*.jumlah.regex' => 'Jumlah harus angka positif, maksimal 3 desimal.']);

        $k = Konteks::saat();
        $t = $this->layanan->simpan($request->user(), $k->perangkat, $v, $request->attributes->get('kunci_kirim'))->load(self::RELASI);
        $stok = $t->baris->pluck('produk_id')->unique()->map(fn ($id) => ['produk_id' => $id, 'tersedia' => $this->stok->tersedia(Produk::find($id), $t->lokasi_id)])->values();

        return response()->json(['data' => (new TransaksiResource($t))->resolve() + ['stok_terbaru' => $stok, 'sisa_bon_pelanggan' => $this->sisaBon($t)]], 201);
    }

    public function index(Request $request)
    {
        $v = $request->validate(['tanggal' => 'nullable|date', 'lokasi' => 'nullable|integer']);
        $u = $request->user();
        $lokasi = $u->semuaLokasi() ? ($v['lokasi'] ?? null) : $u->lokasi_id;
        $q = Transaksi::with(self::RELASI)->whereDate('dibuat_pada', $v['tanggal'] ?? today())->orderByDesc('id')->limit(500);
        if ($lokasi) {
            $q->where('lokasi_id', $lokasi);
        }

        return TransaksiResource::collection($q->get());
    }

    public function show(Request $request, Transaksi $transaksi)
    {
        $this->bolehBaca($request, $transaksi);

        return ['data' => (new TransaksiResource($transaksi->load(self::RELASI)))->resolve() + ['sisa_bon_pelanggan' => $this->sisaBon($transaksi)]];
    }

    public function batalkan(Request $request, Transaksi $transaksi)
    {
        $this->bolehBaca($request, $transaksi);
        $v = $request->validate(['token' => 'nullable|string|max:100', 'alasan' => 'required|string|max:255']);
        $t = $this->layanan->batalkan($transaksi, $request->user(), Konteks::saat()->perangkat, $v['token'] ?? null, $v['alasan']);

        return new TransaksiResource($t->load(self::RELASI));
    }

    /** Hanya mencatat bahwa struk dicetak ulang; pencetakan dilakukan aplikasi Kasir. */
    public function cetakUlang(Request $request, Transaksi $transaksi)
    {
        $this->bolehBaca($request, $transaksi);
        $lama = $transaksi->cetak_ulang;
        $transaksi->cetak_ulang = $lama + 1;
        $transaksi->saveQuietly();
        LogAktivitas::catat('transaksi.cetak_ulang', $transaksi, ['cetak_ulang' => $lama], ['cetak_ulang' => $transaksi->cetak_ulang]);

        return new TransaksiResource($transaksi->load(self::RELASI));
    }

    private function sisaBon(Transaksi $t): ?int
    {
        return $t->pelanggan_id ? (int) Bon::where('pelanggan_id', $t->pelanggan_id)->where('status', 'belum_lunas')->sum('sisa') : null;
    }

    private function bolehBaca(Request $request, Transaksi $t): void
    {
        if (! $request->user()->bolehLokasi($t->lokasi_id)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }
}
