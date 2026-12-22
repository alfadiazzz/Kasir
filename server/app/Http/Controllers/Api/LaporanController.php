<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Services\Laporan\EksporExcel;
use App\Services\Laporan\LaporanHampirEd;
use App\Services\Laporan\LaporanLaba;
use App\Services\Laporan\LaporanMutasiStok;
use App\Services\Laporan\LaporanNilaiStok;
use App\Services\Laporan\LaporanOpname;
use App\Services\Laporan\LaporanPenjualan;
use App\Services\Laporan\LaporanPiutang;
use App\Services\Laporan\LaporanProduk;
use App\Services\Laporan\LaporanTutupKas;
use App\Services\Laporan\Saringan;
use App\Services\Laporan\Tabel;
use App\Services\PengaturanService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** Semua laporan berbentuk sama (ringkasan, grafik, tabel, catatan), jadi aplikasi dan Excel cukup satu penampil. */
class LaporanController extends Controller
{
    private const BARIS_PER_HALAMAN = 50;

    /** jenis => [judul, kelas, filter yang berlaku] */
    private const DAFTAR = [
        'penjualan' => ['Penjualan', LaporanPenjualan::class, ['periode', 'lokasi', 'kategori']],
        'produk' => ['Produk & kategori', LaporanProduk::class, ['periode', 'lokasi', 'kategori']],
        'laba' => ['Laba kotor', LaporanLaba::class, ['periode', 'lokasi', 'kategori']],
        'piutang' => ['Piutang', LaporanPiutang::class, ['lokasi']],
        'tutup-kas' => ['Tutup kas', LaporanTutupKas::class, ['periode', 'lokasi']],
        'mutasi-stok' => ['Mutasi stok', LaporanMutasiStok::class, ['periode', 'lokasi', 'kategori']],
        'nilai-stok' => ['Nilai stok', LaporanNilaiStok::class, ['lokasi', 'kategori']],
        'opname' => ['Selisih opname', LaporanOpname::class, ['periode', 'lokasi', 'kategori']],
        'hampir-ed' => ['Hampir kedaluwarsa', LaporanHampirEd::class, ['lokasi', 'kategori']],
    ];

    /** Hak tambahan di atas `laporan.lihat`. */
    private const HAK = ['laba' => 'hpp.lihat'];

    public function __construct(private PengaturanService $pengaturan) {}

    public function daftar()
    {
        return ['data' => collect(self::DAFTAR)->filter(fn ($_, $jenis) => $this->boleh($jenis))
            ->map(fn ($d, $jenis) => ['jenis' => $jenis, 'judul' => $d[0], 'filter' => $d[2]])->values()];
    }

    public function show(Request $request, string $jenis)
    {
        [$judul, $kelas] = $this->pilih($jenis);
        $f = $this->saringan($request, $jenis);
        $v = $request->validate(['tabel' => 'nullable|string', 'halaman' => 'nullable|integer|min:1']);
        $laporan = app($kelas)->buat($f);
        $tabel = collect($laporan['tabel'])->when($v['tabel'] ?? null, fn ($t, $kunci) => $t->where('kunci', $kunci)->values());
        if ($tabel->isEmpty()) {
            throw new AturanBisnisException('Tabel laporan tidak dikenal.');
        }

        return ['data' => [
            'jenis' => $jenis, 'judul' => $judul, 'dari' => $f->dari->toDateString(), 'sampai' => $f->sebelum->copy()->subDay()->toDateString(),
            'ringkasan' => $laporan['ringkasan'], 'grafik' => $laporan['grafik'], 'catatan' => $laporan['catatan'],
            'tabel' => $tabel->map(fn (Tabel $t) => [
                'kunci' => $t->kunci, 'judul' => $t->judul, 'kolom' => array_map(fn ($k) => ['kunci' => $k[0], 'judul' => $k[1], 'tipe' => $k[2]], $t->kolom),
                'jumlah_baris' => $t->jumlahBaris(), 'per_halaman' => self::BARIS_PER_HALAMAN, 'baris' => $t->halaman((int) ($v['halaman'] ?? 1), self::BARIS_PER_HALAMAN),
            ]),
        ]];
    }

    public function ekspor(Request $request, string $jenis, EksporExcel $excel)
    {
        [$judul, $kelas, $filter] = $this->pilih($jenis);
        $f = $this->saringan($request, $jenis);
        $laporan = app($kelas)->buat($f);
        $baris = max(array_map(fn (Tabel $t) => $t->jumlahBaris(), $laporan['tabel']));
        $maks = (int) $this->pengaturan->get('laporan_ekspor_maks_baris');
        if ($baris > $maks) {
            $angka = fn (int $n) => number_format($n, 0, ',', '.');
            throw new AturanBisnisException("Laporan ini {$angka($baris)} baris, paling banyak {$angka($maks)} per berkas Excel. Perpendek periodenya atau pilih satu cabang.");
        }
        $sampai = $f->sebelum->copy()->subDay();
        $berperiode = in_array('periode', $filter, true);
        $path = $excel->tulis("$judul — ".$this->pengaturan->get('toko_nama'), array_values(array_filter([
            $berperiode ? ['Periode', "{$f->dari->toDateString()} s.d. {$sampai->toDateString()}"] : null,
            ['Lokasi', $f->lokasi ? Lokasi::find($f->lokasi)->nama : 'Semua lokasi'],
            $f->kategori ? ['Kategori', Kategori::find($f->kategori)->nama] : null,
            ['Dibuat', now()->format('d/m/Y H.i')],
        ])), $laporan);
        $nama = "tani99-$jenis-".($berperiode ? $f->dari->format('Ymd').'-'.$sampai->format('Ymd') : now()->format('Ymd')).'.xlsx';

        return response()->download($path, $nama, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function pilih(string $jenis): array
    {
        $d = self::DAFTAR[$jenis] ?? throw new AturanBisnisException('Laporan tidak ditemukan.', 404);
        if (! $this->boleh($jenis)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }

        return $d;
    }

    private function boleh(string $jenis): bool
    {
        return ! isset(self::HAK[$jenis]) || Gate::allows(self::HAK[$jenis]);
    }

    /** Filter yang tidak berlaku untuk laporan ini diabaikan. */
    private function saringan(Request $request, string $jenis): Saringan
    {
        $v = $request->validate([
            'dari' => 'nullable|date_format:Y-m-d', 'sampai' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'lokasi' => 'nullable|integer|exists:lokasi,id', 'kategori' => 'nullable|integer|exists:kategori,id',
        ]);
        $sampai = Carbon::parse($v['sampai'] ?? 'today')->startOfDay();
        $dari = Carbon::parse($v['dari'] ?? $sampai)->startOfDay();
        if ($dari > $sampai) {
            throw new AturanBisnisException('Tanggal awal tidak boleh sesudah tanggal akhir.');
        }
        $maks = (int) $this->pengaturan->get('laporan_maks_hari');
        if ((int) $dari->diffInDays($sampai) + 1 > $maks) {
            throw new AturanBisnisException("Periode paling panjang $maks hari.");
        }
        $berlaku = fn (string $k) => in_array($k, self::DAFTAR[$jenis][2], true) && isset($v[$k]) ? (int) $v[$k] : null;

        return new Saringan($dari, $sampai->copy()->addDay(), $berlaku('lokasi'), $berlaku('kategori'), Gate::allows('hpp.lihat'));
    }
}
