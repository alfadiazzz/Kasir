<?php

namespace App\Services;

use App\Enums\Tingkat;
use App\Models\HargaCabang;
use App\Models\MutasiStok;
use App\Models\Opname;
use App\Models\Perangkat;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Services\Gudang\JatahCabangService;
use Illuminate\Support\Carbon;

/**
 * Katalog untuk cache lokal kasir (rencana C7): produk aktif yang punya harga jual, satuan & barcode,
 * harga final tiga tingkat untuk cabang perangkat, dan stok layak jual ringkas. HPP tidak pernah ikut.
 * Tanpa `sejak` = sinkron penuh. Dengan `sejak` = hanya produk yang berubah; `dihapus` berisi produk yang
 * berubah tetapi tidak lagi dijual. `jumlah_produk`/`jumlah_satuan` memungkinkan aplikasi mendeteksi
 * penghapusan permanen (tidak terlihat dari perubahan) lalu meminta sinkron penuh.
 */
class KatalogSinkronService
{
    public function __construct(private HargaService $harga, private StokService $stok, private JatahCabangService $jatah) {}

    /**
     * Satu halaman katalog (maks $batas produk, urut id). Aplikasi mengulang dengan `setelah` = `lanjut`
     * sampai `lanjut` kosong, dan memakai `waktu_server` halaman pertama sebagai `sejak` berikutnya.
     * `dihapus` hanya diisi di halaman pertama.
     */
    public function sinkron(Perangkat $perangkat, ?Carbon $sejak, int $setelah = 0, int $batas = 1000): array
    {
        $lokasiId = $perangkat->lokasi_id;
        $sekarang = now();

        $dijual = fn () => Produk::where('status', 'aktif')->whereHas('satuan', fn ($q) => $this->satuanJual($q));
        $query = $dijual()->with(['kategori:id,nama', 'satuan' => fn ($q) => $this->satuanJual($q)->orderBy('faktor')]);

        $berubah = null;
        if ($sejak) {
            $berubah = $this->idBerubah($lokasiId, $sejak, $sekarang);
            $query->whereIn('id', $berubah);
        }
        $halaman = $query->where('id', '>', $setelah)->orderBy('id')->limit($batas + 1)->get();
        $lanjut = $halaman->count() > $batas ? $halaman[$batas - 1]->id : null;
        $halaman = $halaman->take($batas);

        $stok = in_array($lokasiId, Opname::lokasiTersembunyi(), true) ? null : $this->stok->ringkasPerProduk($lokasiId);
        $cabang = HargaCabang::where('lokasi_id', $lokasiId)->berlakuPada($sekarang)
            ->orderByDesc('berlaku_mulai')->orderByDesc('id')->get()->groupBy('satuan_produk_id');
        $produk = $halaman->map(fn (Produk $p) => $this->petakan($p, $lokasiId, $sekarang, $cabang, $stok))->values()->all();
        $dihapus = [];
        if ($berubah !== null && $setelah === 0) {
            $dihapus = array_values(array_diff($berubah, $dijual()->whereIn('id', $berubah)->pluck('id')->all()));
        }

        return [
            'waktu_server' => $sekarang->toIso8601String(),
            'penuh' => $sejak === null,
            'segarkan_pada' => $this->segarkanPada($lokasiId, $sekarang)?->toIso8601String(),
            'jumlah_produk' => $dijual()->count(),
            'jumlah_satuan' => SatuanProduk::whereHas('produk', fn ($q) => $q->where('status', 'aktif'))->tap(fn ($q) => $this->satuanJual($q))->count(),
            'lanjut' => $lanjut,
            'produk' => $produk,
            'dihapus' => $dihapus,
            // Selalu lengkap (bukan hanya yang berubah), karena jatah bisa hilang tanpa mengubah produk atau stoknya.
            'jatah_cabang' => (object) ($setelah === 0 && $perangkat->lokasi->adalahPusat() ? $this->jatah->perProduk() : []),
        ];
    }

    private function satuanJual($q)
    {
        return $q->where('aktif', true)->whereNotNull('harga_eceran');
    }

    /** @return list<int> id produk yang mungkin berubah sejak waktu itu, di cabang ini. */
    private function idBerubah(int $lokasiId, Carbon $sejak, Carbon $sekarang): array
    {
        $dariProduk = Produk::where('updated_at', '>=', $sejak)->pluck('id');
        $dariSatuan = SatuanProduk::where('updated_at', '>=', $sejak)->pluck('produk_id');
        $dariHarga = SatuanProduk::whereIn('id', HargaCabang::where('lokasi_id', $lokasiId)->where(
            fn ($q) => $q->where('updated_at', '>=', $sejak)->orWhereBetween('berlaku_mulai', [$sejak, $sekarang])
        )->select('satuan_produk_id'))->pluck('produk_id');
        $dariStok = MutasiStok::where('lokasi_id', $lokasiId)->where('dibuat_pada', '>=', $sejak)->distinct()->pluck('produk_id');

        return $dariProduk->merge($dariSatuan)->merge($dariHarga)->merge($dariStok)->unique()->values()->all();
    }

    /** Kapan harga cabang berikutnya berubah sendiri (mulai/berakhir): aplikasi harus sinkron penuh saat itu. */
    private function segarkanPada(int $lokasiId, Carbon $sekarang): ?Carbon
    {
        $dasar = HargaCabang::where('lokasi_id', $lokasiId)->whereNull('dicabut_pada');
        $berakhir = (clone $dasar)->berlakuPada($sekarang)->whereNotNull('berlaku_sampai')->min('berlaku_sampai');
        $mulai = (clone $dasar)->where('berlaku_mulai', '>', $sekarang)->min('berlaku_mulai');

        return collect([
            $berakhir ? Carbon::parse($berakhir)->addDay()->startOfDay() : null,
            $mulai ? Carbon::parse($mulai) : null,
        ])->filter()->sort()->first();
    }

    private function petakan(Produk $p, int $lokasiId, Carbon $waktu, $cabang, ?array $stok): array
    {
        return [
            'id' => $p->id,
            'kode' => $p->kode,
            'kode_internal' => $p->kode_internal, // dipetakan aplikasi ke satuan dasar (K-108)
            'nama' => $p->nama,
            'merek' => $p->merek,
            'kategori' => $p->kategori?->nama,
            'dijual_curah' => $p->dijual_curah,
            'punya_kedaluwarsa' => $p->punya_kedaluwarsa,
            'stok' => $stok === null ? null : ($stok[$p->id]['jumlah'] ?? '0.000'),
            'ed_terdekat' => $stok[$p->id]['ed_terdekat'] ?? null,
            'satuan' => $p->satuan->map(function (SatuanProduk $s) use ($p, $lokasiId, $waktu, $cabang) {
                $s->setRelation('produk', $p);
                $dimuat = HargaService::kelompokkanPerTingkat($cabang->get($s->id, collect()));
                $harga = [];
                foreach (Tingkat::cases() as $t) {
                    $r = $this->harga->rincian($s, $lokasiId, $t, $waktu, $dimuat);
                    $harga[$t->value] = ['harga' => $r['harga'], 'sumber' => $r['sumber'], 'berlaku_sampai' => $r['berlaku_sampai']];
                }

                return ['id' => $s->id, 'nama' => $s->nama, 'faktor' => $s->faktor, 'adalah_dasar' => $s->adalah_dasar, 'barcode' => $s->barcode, 'harga' => $harga];
            })->values()->all(),
        ];
    }
}
