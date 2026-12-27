<?php

namespace App\Services\Gudang;

use App\Models\BatchStok;
use App\Models\Opname;
use App\Models\OpnameBaris;
use App\Models\PermintaanBarang;
use App\Models\StokMinimum;
use App\Models\SuratJalan;
use App\Services\PengaturanService;
use App\Services\StokService;
use App\Support\Jumlah;

/** Daftar hampir kedaluwarsa, stok menipis, dan angka badge beranda PDA (prd.md §7.10e, desain §4.2). */
class StokInfoService
{
    public function __construct(private StokService $stok, private PengaturanService $pengaturan) {}

    /** Batch baik yang ED-nya ≤ hari ini + ed_peringatan_gudang_hari, termasuk yang sudah lewat. */
    public function queryHampirEd()
    {
        $batas = today()->addDays((int) $this->pengaturan->get('ed_peringatan_gudang_hari'))->toDateString();

        return BatchStok::where('kondisi', 'baik')->where('jumlah', '>', 0)->whereNotNull('tgl_kedaluwarsa')->where('tgl_kedaluwarsa', '<=', $batas);
    }

    /** Selama lokasi diopname, PDA tetap melihat barang dan tanggalnya, tanpa jumlah (K-613). */
    public function hampirEd(int $lokasiId)
    {
        $sembunyi = in_array($lokasiId, Opname::lokasiTersembunyi(), true);

        return $this->queryHampirEd()->with('produk.satuanDasar')->where('lokasi_id', $lokasiId)
            ->orderBy('tgl_kedaluwarsa')->limit(500)->get()
            ->map(fn (BatchStok $b) => [
                'batch_id' => $b->id, 'produk_id' => $b->produk_id, 'nama' => $b->produk->nama,
                'satuan_dasar' => $b->produk->satuanDasar?->nama, 'jumlah' => $sembunyi ? null : (string) $b->jumlah,
                'tgl_kedaluwarsa' => $b->tgl_kedaluwarsa->toDateString(),
                'sisa_hari' => (int) today()->diffInDays($b->tgl_kedaluwarsa, false),
                'status' => $b->tgl_kedaluwarsa->lt(today()) ? 'lewat' : 'hampir',
            ])->values();
    }

    /** Produk yang stok layak jualnya di bawah minimum lokasi ini. Kosong di PDA selama diopname: masuk daftar saja sudah menunjukkan kisaran stoknya. */
    public function menipis(int $lokasiId)
    {
        if (in_array($lokasiId, Opname::lokasiTersembunyi(), true)) {
            return collect();
        }
        $ada = $this->stok->ringkasPerProduk($lokasiId);

        return StokMinimum::with('produk.satuanDasar')->where('lokasi_id', $lokasiId)->get()
            ->map(function (StokMinimum $m) use ($ada) {
                $jumlah = $ada[$m->produk_id]['jumlah'] ?? Jumlah::bulat('0');

                return [
                    'produk_id' => $m->produk_id, 'nama' => $m->produk->nama, 'satuan_dasar' => $m->produk->satuanDasar?->nama,
                    'jumlah' => $jumlah, 'minimum' => (string) $m->jumlah_dasar,
                    'status' => Jumlah::positif($jumlah) ? 'menipis' : 'habis',
                ];
            })
            ->filter(fn ($x) => Jumlah::banding($x['jumlah'], $x['minimum']) < 0)
            ->sortBy('nama')->values();
    }

    /** Angka badge beranda PDA untuk satu lokasi. */
    public function ringkasan(int $lokasiId, bool $pusat): array
    {
        $masuk = SuratJalan::where('status', 'dikirim')->where('tujuan_lokasi_id', $lokasiId);

        return [
            'surat_jalan_masuk' => (clone $masuk)->where('arah', 'kirim')->count(),
            'retur_masuk' => (clone $masuk)->where('arah', 'kembali')->count(),
            'draf_kirim' => SuratJalan::where('status', 'draf')->where('asal_lokasi_id', $lokasiId)->count(),
            // Pusat: sudah disetujui dan menunggu gudang. Cabang: permintaannya sendiri yang belum disetujui.
            'permintaan_menunggu' => $pusat ? PermintaanBarang::where('status', 'disetujui')->count() : PermintaanBarang::where('status', 'menunggu')->where('lokasi_id', $lokasiId)->count(),
            'hampir_ed' => $this->hampirEd($lokasiId)->count(),
            'menipis' => $this->menipis($lokasiId)->count(),
            'opname_ulang' => OpnameBaris::where('status', 'hitung_ulang')->whereHas('opname', fn ($q) => $q->where('lokasi_id', $lokasiId)->where('status', 'berjalan'))->count(),
        ];
    }
}
