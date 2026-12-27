<?php

namespace App\Http\Controllers\Api;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PermintaanResource;
use App\Http\Resources\SuratJalanResource;
use App\Models\PermintaanBarang;
use App\Models\SuratJalan;
use App\Services\Gudang\PermintaanService;
use App\Services\Gudang\SuratJalanService;
use App\Support\Konteks;
use Illuminate\Http\Request;

class SuratJalanController extends Controller
{
    private const DETAIL = ['asal', 'tujuan', 'baris.produk.satuanDasar', 'baris.satuan', 'baris.batch'];

    private const PERMINTAAN = ['lokasi', 'pembuat', 'pemutus', 'baris.produk.satuanDasar', 'baris.satuan', 'suratJalan'];

    private const BARIS = [
        'baris' => 'required|array|min:1|max:300',
        'baris.*.satuan_produk_id' => 'required|integer',
        'baris.*.jumlah' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
    ];

    public function __construct(private SuratJalanService $layanan) {}

    public function index(Request $request)
    {
        $v = $request->validate(['status' => 'nullable|in:draf,dikirim,diterima,batal', 'arah' => 'nullable|in:kirim,kembali', 'selisih' => 'nullable|boolean', 'tanggal' => 'nullable|date']);
        $u = $request->user();
        $q = SuratJalan::with('asal', 'tujuan')->withCount('baris')->orderByDesc('id');
        if ($u->adalahStaf()) {
            $q->where(fn ($w) => $w->where('asal_lokasi_id', $u->lokasi_id)->orWhere('tujuan_lokasi_id', $u->lokasi_id));
        }
        foreach (['status', 'arah'] as $k) {
            if (isset($v[$k])) {
                $q->where($k, $v[$k]);
            }
        }
        if (! empty($v['selisih'])) {
            $q->where('ada_selisih', true)->whereNull('selisih_dicek_pada');
        }
        if (isset($v['tanggal'])) {
            $q->whereDate('created_at', $v['tanggal']);
        }

        return SuratJalanResource::collection($q->limit(200)->get());
    }

    public function show(Request $request, SuratJalan $suratJalan)
    {
        $this->bolehBaca($request, $suratJalan);

        return new SuratJalanResource($suratJalan->load(self::DETAIL));
    }

    public function store(Request $request)
    {
        $v = $request->validate(['tujuan_lokasi_id' => 'nullable|integer', 'catatan' => 'nullable|string|max:255', 'baris' => 'sometimes|array|max:300'] + array_slice(self::BARIS, 1, null, true));

        return (new SuratJalanResource($this->layanan->buatDraf($request->user(), $v)->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    public function update(Request $request, SuratJalan $suratJalan)
    {
        $v = $request->validate(['catatan' => 'nullable|string|max:255', 'baris' => 'sometimes|array|max:300'] + array_slice(self::BARIS, 1, null, true));

        return new SuratJalanResource($this->layanan->ubahDraf($suratJalan, $request->user(), $v)->load(self::DETAIL));
    }

    public function batal(Request $request, SuratJalan $suratJalan)
    {
        return new SuratJalanResource($this->layanan->batal($suratJalan, $request->user())->load(self::DETAIL));
    }

    public function kirim(Request $request, SuratJalan $suratJalan)
    {
        $v = $request->validate(self::BARIS);

        return new SuratJalanResource($this->layanan->kirim($suratJalan, $request->user(), Konteks::saat()->perangkat, $v['baris'])->load(self::DETAIL));
    }

    public function terima(Request $request, SuratJalan $suratJalan)
    {
        $v = $request->validate([
            'baris' => 'present|array|max:300',
            'baris.*.produk_id' => 'required|integer|distinct',
            'baris.*.baik' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'baris.*.rusak' => ['nullable', 'regex:/^\d+(\.\d{1,3})?$/'],
            'baris.*.alasan' => 'nullable|string|max:255',
        ]);

        return new SuratJalanResource($this->layanan->terima($suratJalan, $request->user(), Konteks::saat()->perangkat, $v['baris'])->load(self::DETAIL));
    }

    public function selisihDicek(Request $request, SuratJalan $suratJalan)
    {
        return new SuratJalanResource($this->layanan->tandaiDicek($suratJalan, $request->user())->load(self::DETAIL));
    }

    // --- Permintaan barang ---

    public function permintaan(Request $request)
    {
        $v = $request->validate(['status' => 'nullable|in:menunggu,disetujui,diproses,ditolak,selesai']);
        $u = $request->user();
        $q = PermintaanBarang::with(self::PERMINTAAN)->orderByDesc('id');
        if ($u->stafCabang()) {
            $q->where('lokasi_id', $u->lokasi_id);
        } elseif ($u->stafPusat() && Konteks::saat()->perangkat?->jenis === JenisPerangkat::Gudang) {
            $q->whereIn('status', ['disetujui', 'diproses', 'selesai']); // yang belum disetujui hanya tampil di Kasir Toko Pusat
        }
        if (isset($v['status'])) {
            $q->where('status', $v['status']);
        }

        return PermintaanResource::collection($q->limit(200)->get());
    }

    public function mintaBarang(Request $request, PermintaanService $layanan)
    {
        $v = $request->validate(self::BARIS + ['catatan' => 'nullable|string|max:255']);
        $p = $layanan->buat($request->user(), $v);

        return (new PermintaanResource($p->load(self::PERMINTAAN)))->response()->setStatusCode(201);
    }

    /** Angka di menu Permintaan Kasir Toko Pusat; dipanggil berkala, jadi sengaja ringan. */
    public function permintaanMenunggu()
    {
        return ['data' => ['jumlah' => PermintaanBarang::where('status', 'menunggu')->count()]];
    }

    /** Detail beserta stok cabang dan sisa pusat, untuk yang memutuskan. */
    public function lihatPermintaan(Request $request, PermintaanBarang $permintaan, PermintaanService $layanan)
    {
        $permintaan->load(self::PERMINTAAN);

        return (new PermintaanResource($permintaan))->denganPertimbangan($layanan->pertimbangan($permintaan, $request->user(), Konteks::saat()->perangkat));
    }

    public function setujuiPermintaan(Request $request, PermintaanBarang $permintaan, PermintaanService $layanan)
    {
        $v = $request->validate([
            'baris' => 'required|array|min:1|max:300',
            'baris.*.id' => 'required|integer|distinct',
            'baris.*.jumlah' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ]);
        $p = $layanan->setujui($permintaan, $request->user(), Konteks::saat()->perangkat, $v['baris']);

        return new PermintaanResource($p->load(self::PERMINTAAN));
    }

    public function kembalikanPermintaan(Request $request, PermintaanBarang $permintaan, PermintaanService $layanan)
    {
        $v = $request->validate(['catatan' => 'required|string|max:255']);

        return new PermintaanResource($layanan->kembalikan($permintaan, $request->user(), $v['catatan'])->load(self::PERMINTAAN));
    }

    public function prosesPermintaan(Request $request, PermintaanBarang $permintaan, PermintaanService $layanan)
    {
        return (new SuratJalanResource($layanan->proses($permintaan, $request->user(), Konteks::saat()->perangkat)->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    public function tolakPermintaan(Request $request, PermintaanBarang $permintaan, PermintaanService $layanan)
    {
        $v = $request->validate(['alasan' => 'required|string|max:255']);
        $p = $layanan->tolak($permintaan, $request->user(), Konteks::saat()->perangkat, $v['alasan']);

        return new PermintaanResource($p->load(self::PERMINTAAN));
    }

    private function bolehBaca(Request $request, SuratJalan $sj): void
    {
        $u = $request->user();
        if ($u->adalahStaf() && ! in_array($u->lokasi_id, [$sj->asal_lokasi_id, $sj->tujuan_lokasi_id], true)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }
}
