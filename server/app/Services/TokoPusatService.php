<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Lokasi;
use App\Models\PermintaanBarang;
use App\Models\SesiKas;
use App\Services\Gudang\JatahCabangService;
use Illuminate\Support\Facades\DB;

/** Mengaktifkan atau menonaktifkan penjualan di gudang pusat (Toko Pusat). */
class TokoPusatService
{
    public function __construct(private JatahCabangService $jatah) {}

    public function ubah(Lokasi $lokasi, array $isi): Lokasi
    {
        return DB::transaction(function () use ($lokasi, $isi) {
            $this->jatah->kunci(); // permintaan yang sedang dibuat melihat status Toko Pusat yang sama
            $lokasi->refresh()->fill($isi);
            if ($lokasi->melayani_penjualan && blank($lokasi->nama_toko)) {
                throw new AturanBisnisException('Isi nama toko untuk struk, misalnya Toko Pusat.');
            }
            if ($lokasi->isDirty('melayani_penjualan') && ! $lokasi->melayani_penjualan) {
                if (SesiKas::where('lokasi_id', $lokasi->id)->where('status', 'buka')->exists()) {
                    throw new AturanBisnisException('Kas Toko Pusat masih terbuka. Tutup kas dulu.');
                }
                if ($n = PermintaanBarang::where('status', 'menunggu')->count()) {
                    throw new AturanBisnisException("Masih ada {$n} permintaan cabang yang menunggu. Setujui atau tolak dulu.");
                }
            }
            $lokasi->save();

            return $lokasi;
        });
    }
}
