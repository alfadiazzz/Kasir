<?php

namespace App\Services\Online;

use App\Enums\Tingkat;
use App\Models\HargaCabang;
use App\Models\Lokasi;
use App\Models\Opname;
use App\Models\Produk;
use App\Models\StokMinimum;
use App\Services\Gudang\JatahCabangService;
use App\Services\HargaService;
use App\Services\PengaturanService;
use App\Services\StokService;
use App\Support\Jumlah;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Barang yang tampil di Toko Online: harga eceran pusat, dan stok pusat dikurangi jatah cabang (K-802, K-803, K-807). */
class KatalogOnlineService
{
    private ?Collection $isi = null;

    public function __construct(private HargaService $harga, private StokService $stok, private JatahCabangService $jatah, private PengaturanService $pengaturan) {}

    /** Masa berlaku yang harus tersisa supaya barang boleh dijual online (K-807). */
    public function sisaEdHari(): int
    {
        return max(0, (int) $this->pengaturan->get('online_sisa_ed_hari'));
    }

    /**
     * Semua barang online, urut paling sering dibeli. Diingat selama satu request; `$segar` membaca ulang (di dalam transaksi).
     * shortcut: seluruh katalog dibaca per halaman, pindah ke saringan SQL kalau produknya sudah ribuan.
     *
     * @return Collection<int, object> produk_id → barang
     */
    public function daftar(bool $segar = false): Collection
    {
        if ($this->isi && ! $segar) {
            return $this->isi;
        }
        $pusat = Lokasi::pusat();
        if (! $pusat) {
            return $this->isi = collect();
        }
        $stok = $this->stok->ringkasPerProduk($pusat->id);
        $layakKirim = $this->stok->ringkasPerProduk($pusat->id, $this->sisaEdHari());
        $jatah = $this->jatah->perProduk();
        // Selama pusat diopname, tanda menipis disembunyikan seperti di PDA (K-613).
        $minimum = in_array($pusat->id, Opname::lokasiTersembunyi(), true) ? collect() : StokMinimum::where('lokasi_id', $pusat->id)->pluck('jumlah_dasar', 'produk_id');
        $cabang = HargaCabang::where('lokasi_id', $pusat->id)->berlakuPada(now())
            ->orderByDesc('berlaku_mulai')->orderByDesc('id')->get()->groupBy('satuan_produk_id');
        $terjual = $this->terjual();

        return $this->isi = Produk::where('status', 'aktif')->where('dijual_online', true)
            ->with(['kategori:id,nama', 'satuan' => fn ($q) => $q->where('aktif', true)->whereNotNull('harga_eceran')])
            ->orderBy('nama')->get()
            ->map(function (Produk $p) use ($pusat, $stok, $layakKirim, $jatah, $minimum, $cabang, $terjual) {
                $ada = Jumlah::kurang($stok[$p->id]['jumlah'] ?? '0', $jatah[$p->id] ?? '0');
                // Jatah dihitung dari semua stok; yang dijual online tidak melebihi stok yang masa berlakunya masih cukup.
                $ada = Jumlah::min($ada, $layakKirim[$p->id]['jumlah'] ?? '0');
                $ada = Jumlah::positif($ada) ? $ada : Jumlah::bulat('0');
                $dasar = $p->satuan->firstWhere('adalah_dasar', true);
                $satuan = $p->satuan->filter(fn ($s) => ! $p->dijual_curah || $s->adalah_dasar)->map(function ($s) use ($p, $pusat, $cabang, $ada, $dasar) {
                    $s->setRelation('produk', $p);
                    $harga = $this->harga->rincian($s, $pusat->id, Tingkat::Eceran, null, HargaService::kelompokkanPerTingkat($cabang->get($s->id, collect())))['harga'];
                    $nama = $p->dijual_curah ? 'bungkus' : $s->nama;

                    return (object) [
                        'id' => $s->id, 'nama' => $nama, 'faktor' => (string) $s->faktor, 'harga' => $harga,
                        'label' => Str::ucfirst($nama).($s->adalah_dasar || ! $dasar ? '' : ' isi '.Jumlah::teks((string) $s->faktor).' '.$dasar->nama),
                        'hemat' => 0,
                        'maks' => BigDecimal::of($ada)->dividedBy($s->faktor, 0, RoundingMode::Down)->toInt(),
                    ];
                })->values();
                if ($satuan->isEmpty()) {
                    return null;
                }
                if ($dasar) { // dibanding membeli satuan dasar sebanyak isinya
                    $satuan->each(fn ($s) => $s->hemat = max(0, BigDecimal::of($s->faktor)->multipliedBy($satuan[0]->harga)->toScale(0, RoundingMode::HalfUp)->toInt() - $s->harga));
                }
                $nama = $p->dijual_curah ? "{$p->nama} 1 {$dasar->nama}" : $p->nama;

                return (object) [
                    'id' => $p->id, 'nama' => $nama, 'merek' => $p->merek, 'kategori' => $p->kategori?->nama ?? 'Lainnya', 'bahan' => $p->bahan_aktif,
                    'curah' => $p->dijual_curah, 'satuan' => $satuan, 'harga' => $satuan[0]->harga, 'stok' => $ada,
                    'habis' => $satuan[0]->maks < 1, 'menipis' => isset($minimum[$p->id]) && Jumlah::banding($ada, (string) $minimum[$p->id]) < 0,
                    'terjual' => $terjual[$p->id] ?? 0, 'gambar' => GambarProduk::untuk($p),
                    'url' => route('toko.detail', [$p->id, Str::slug($nama)]),
                ];
            })->filter()->sortByDesc('terjual')->keyBy('id');
    }

    /** @return array<int, int> produk_id → berapa kali dibeli dalam 90 hari, di semua cabang dan online */
    private function terjual(): array
    {
        return Cache::remember('toko-online.terjual', 3600, function () {
            $sejak = now()->subDays(90);
            $toko = DB::table('transaksi_baris AS b')->join('transaksi AS t', 't.id', '=', 'b.transaksi_id')
                ->where('t.status', 'selesai')->where('t.dibuat_pada', '>=', $sejak)->select('b.produk_id');
            $online = DB::table('pesanan_online_baris AS b')->join('pesanan_online AS t', 't.id', '=', 'b.pesanan_online_id')
                ->where('t.status', '<>', 'batal')->where('t.created_at', '>=', $sejak)->select('b.produk_id');

            return DB::query()->fromSub($toko->unionAll($online), 'x')->groupBy('produk_id')->selectRaw('produk_id, COUNT(*) AS n')->pluck('n', 'produk_id')->all();
        });
    }
}
