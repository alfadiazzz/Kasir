<?php

namespace App\Services\Laporan;

use App\Http\Resources\SesiKasResource;
use App\Models\Bon;
use App\Models\Lokasi;
use App\Models\Persetujuan;
use App\Models\SesiKas;
use App\Services\Gudang\StokInfoService;
use App\Services\KasService;
use App\Services\PengaturanService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Beranda owner & detail cabang (desain §5.2). Hari yang masih berjalan dibandingkan sampai jam yang sama (B2). */
class BerandaService
{
    public function __construct(
        private OmzetService $omzet, private ProdukTerjualService $produk, private KasService $kas,
        private StokInfoService $stok, private PengaturanService $pengaturan,
    ) {}

    public function ringkasan(CarbonInterface $tanggal): array
    {
        [$dari, $sebelum] = $this->rentang($tanggal);
        $per = $this->omzet->per('lokasi', $dari, $sebelum);
        $kemarin = $this->omzet->per('lokasi', $dari->copy()->subDay(), $sebelum->copy()->subDay());
        $mingguLalu = $this->omzet->per('lokasi', $dari->copy()->subWeek(), $sebelum->copy()->subWeek());
        $sesi = SesiKas::whereDate('tanggal', $dari)->get()->groupBy('lokasi_id');
        $total = OmzetService::jumlahkan($per);
        $cabang = Lokasi::orderBy('nama')->get()
            ->filter(fn ($l) => ($l->berjualan() && $l->aktif) || isset($per[$l->id]))
            ->map(fn ($l) => [
                'lokasi' => $this->lokasi($l), 'omzet' => $per[$l->id]['omzet'] ?? 0, 'transaksi' => $per[$l->id]['transaksi'] ?? 0,
                'persen_kemarin' => OmzetService::persen($per[$l->id]['omzet'] ?? 0, $kemarin[$l->id]['omzet'] ?? 0),
                'kas' => $this->statusKas($sesi[$l->id] ?? collect()),
            ])->sortByDesc('omzet')->values();

        return $this->kepala($dari, $total) + [
            'pelunasan' => $this->omzet->pelunasan($dari, $sebelum),
            'kemarin' => $this->banding($total, $kemarin),
            'minggu_lalu' => $this->banding($total, $mingguLalu),
            'cabang' => $cabang,
            // Tiga angka berikut selalu keadaan sekarang, bukan keadaan pada tanggal yang dipilih.
            'menunggu' => Persetujuan::where('status', 'menunggu')->count(),
            'piutang' => (int) Bon::where('status', 'belum_lunas')->sum('sisa'),
            'hampir_ed' => $this->stok->queryHampirEd()->distinct()->count('produk_id'),
        ];
    }

    public function cabang(Lokasi $l, CarbonInterface $tanggal): array
    {
        [$dari, $sebelum] = $this->rentang($tanggal);
        $jam = $this->omzet->per('jam', $dari, $sebelum, $l->id);
        $total = OmzetService::jumlahkan($jam);
        $kosong = ['omzet' => 0, 'transaksi' => 0];
        $sesi = SesiKas::with(['lokasi', 'perangkat'])->where('lokasi_id', $l->id)->whereDate('tanggal', $dari)->orderBy('id')->get();

        return ['lokasi' => $this->lokasi($l)] + $this->kepala($dari, $total) + [
            'pelunasan' => $this->omzet->pelunasan($dari, $sebelum, $l->id),
            'kemarin' => $this->banding($total, $this->omzet->per('lokasi', $dari->copy()->subDay(), $sebelum->copy()->subDay(), $l->id)),
            'minggu_lalu' => $this->banding($total, $this->omzet->per('lokasi', $dari->copy()->subWeek(), $sebelum->copy()->subWeek(), $l->id)),
            // Jam tanpa penjualan di tengah hari ikut sebagai 0 supaya grafiknya tidak melompat.
            'per_jam' => $jam->isEmpty() ? [] : array_map(fn ($j) => ['jam' => $j] + array_intersect_key($jam[$j] ?? $kosong, $kosong), range($jam->keys()->min(), $jam->keys()->max())),
            'metode' => $this->omzet->metode($dari, $sebelum, $l->id),
            'terlaris' => $this->produk->hitung($dari, $sebelum, $l->id)->take((int) $this->pengaturan->get('beranda_terlaris_jumlah'))
                ->map(fn ($p) => ['produk_id' => $p['produk_id'], 'nama' => $p['nama'], 'satuan_dasar' => $p['satuan_dasar'], 'jumlah' => $p['jumlah'], 'omzet' => $p['omzet']])->values(),
            'kas' => $sesi->map(fn ($s) => array_merge((new SesiKasResource($s))->resolve(), $this->kas->ringkasan($s)))->values(),
        ];
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} hari penuh, atau sampai sekarang untuk hari ini */
    private function rentang(CarbonInterface $tanggal): array
    {
        $dari = $tanggal->copy()->startOfDay();

        return [$dari, $dari->isToday() ? now() : $dari->copy()->addDay()];
    }

    private function kepala(CarbonInterface $dari, array $total): array
    {
        return [
            'tanggal' => $dari->toDateString(), 'sampai_jam' => $dari->isToday() ? now()->format('H.i') : null,
            'omzet' => $total['omzet'], 'penjualan' => $total['penjualan'], 'retur' => $total['retur'],
            'transaksi' => $total['transaksi'], 'bon_baru' => $total['bon'],
        ];
    }

    private function banding(array $total, Collection $pembanding): array
    {
        $omzet = (int) $pembanding->sum('omzet');

        return ['omzet' => $omzet, 'persen' => OmzetService::persen($total['omzet'], $omzet)];
    }

    /** Beberapa komputer: tutup hanya kalau semuanya tutup; selisih yang ditampilkan yang terbesar. */
    private function statusKas(Collection $sesi): array
    {
        $terbesar = $sesi->whereNotNull('selisih')->sortByDesc(fn ($s) => abs($s->selisih))->first();

        return [
            'status' => $sesi->isEmpty() ? 'belum_buka' : ($sesi->contains('status', 'buka') ? 'belum_tutup' : 'tutup'),
            'selisih' => $terbesar?->selisih, 'selisih_besar' => $terbesar !== null && $this->kas->selisihBesar($terbesar),
        ];
    }

    private function lokasi(Lokasi $l): array
    {
        return ['id' => $l->id, 'kode' => $l->kode, 'nama' => $l->namaPenjualan()];
    }
}
