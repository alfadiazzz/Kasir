<?php

namespace App\Http\Controllers\Toko;

use App\Http\Controllers\Controller;
use App\Services\Online\KatalogOnlineService;
use App\Services\Online\PesananOnlineService;
use App\Services\PengaturanService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TokoController extends Controller
{
    public const OBAT = ['Insektisida', 'Fungisida', 'Herbisida'];

    private const HARGA = ['bawah' => 'Di bawah Rp25.000', 'tengah' => 'Rp25.000–Rp100.000', 'atas' => 'Di atas Rp100.000'];

    private const URUT = ['laris' => 'Paling sering dibeli', 'murah' => 'Harga terendah', 'mahal' => 'Harga tertinggi'];

    public function __construct(private KatalogOnlineService $katalog) {}

    public function beranda()
    {
        $semua = $this->katalog->daftar();

        return view('toko.beranda', [
            'laris' => $semua->take(10), 'curah' => $semua->where('curah', true)->take(4), 'alat' => $semua->where('kategori', 'Alat')->take(5),
        ]);
    }

    public function daftar(Request $request)
    {
        $v = $request->validate([
            'cari' => 'nullable|string|max:100', 'kategori' => 'array', 'kategori.*' => 'string', 'merek' => 'array', 'merek.*' => 'string',
            'harga' => 'array', 'harga.*' => 'string', 'tersedia' => 'nullable|boolean', 'urut' => 'nullable|string',
        ]);
        $cari = trim($v['cari'] ?? '');
        $kata = preg_split('/\s+/', Str::lower($cari), -1, PREG_SPLIT_NO_EMPTY);
        $semua = $this->katalog->daftar()->filter(fn ($b) => collect($kata)->every(
            fn ($k) => str_contains(Str::lower("{$b->nama} {$b->merek} {$b->kategori} {$b->bahan}"), $k)
        ));

        $pilih = ['kategori' => $v['kategori'] ?? [], 'merek' => $v['merek'] ?? [], 'harga' => $v['harga'] ?? [], 'stok' => empty($v['tersedia']) ? [] : ['tersedia']];
        $nilai = [
            'kategori' => fn ($b) => $b->kategori, 'merek' => fn ($b) => $b->merek,
            'harga' => fn ($b) => $b->harga < 25000 ? 'bawah' : ($b->harga <= 100000 ? 'tengah' : 'atas'),
            'stok' => fn ($b) => $b->habis ? 'habis' : 'tersedia',
        ];
        $saring = fn (?string $kecuali = null): Collection => $semua->filter(fn ($b) => collect($pilih)->every(
            fn ($isi, $jenis) => $jenis === $kecuali || $isi === [] || in_array($nilai[$jenis]($b), $isi, true)
        ));
        // Angka di tiap pilihan = hasil kalau pilihan itu ditambah, dengan saringan jenis lain tetap berlaku.
        $hitung = fn (string $jenis) => $saring($jenis)->countBy(fn ($b) => $nilai[$jenis]($b) ?? '')
            ->union(array_fill_keys(array_intersect($pilih[$jenis], $semua->map($nilai[$jenis])->all()), 0))->except('');

        $urut = isset(self::URUT[$v['urut'] ?? '']) ? $v['urut'] : 'laris';
        $hasil = $saring();
        $hasil = match ($urut) {
            'murah' => $hasil->sortBy('harga'), 'mahal' => $hasil->sortByDesc('harga'), default => $hasil,
        };
        $kategori = $pilih['kategori'];

        return view('toko.daftar', [
            'hasil' => $hasil, 'cari' => $cari, 'pilih' => $pilih, 'urut' => $urut, 'pilihanUrut' => self::URUT, 'pilihanHarga' => self::HARGA,
            'hitung' => ['kategori' => $hitung('kategori')->sortKeys(), 'merek' => $hitung('merek')->sortKeys(), 'harga' => $hitung('harga'), 'stok' => $hitung('stok')],
            'aktif' => count($pilih, COUNT_RECURSIVE) - count($pilih),
            'judul' => match (true) {
                $cari !== '' => "Hasil untuk “{$cari}”", count($kategori) === 1 => $kategori[0],
                collect($kategori)->sort()->values()->all() === collect(self::OBAT)->sort()->values()->all() => 'Obat tanaman',
                $kategori !== [] => implode(', ', $kategori), default => 'Semua produk',
            },
            'laris' => $semua->isEmpty() ? $this->katalog->daftar()->take(5) : collect(),
        ]);
    }

    public function detail(int $produk, PesananOnlineService $pesanan)
    {
        $semua = $this->katalog->daftar();
        $b = $semua->get($produk) ?? abort(404);
        $lain = $semua->where('kategori', $b->kategori)->where('id', '!=', $b->id)->take(5);

        return view('toko.detail', [
            'b' => $b, 'lain' => $lain, 'obat' => in_array($b->kategori, self::OBAT, true),
            'ongkir' => min($pesanan->ongkir('reguler'), $pesanan->ongkir('kargo')),
        ]);
    }

    public function bantuan(PesananOnlineService $pesanan, PengaturanService $pengaturan)
    {
        return view('toko.bantuan', [
            'ongkir' => ['reguler' => $pesanan->ongkir('reguler'), 'kargo' => $pesanan->ongkir('kargo')],
            'batasJam' => (int) $pengaturan->get('online_batas_bayar_jam'), 'returHari' => (int) $pengaturan->get('retur_maks_hari'),
        ]);
    }
}
