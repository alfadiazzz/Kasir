<?php

namespace App\Services;

use App\Enums\Tingkat;
use App\Exceptions\AturanBisnisException;
use App\Models\HargaCabang;
use App\Models\Pengguna;
use App\Models\Persetujuan;
use App\Models\SatuanProduk;
use App\Support\Konteks;
use App\Support\Rupiah;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Alur perubahan harga cabang (prd.md §7.4 [keputusan]). */
class PengajuanHargaService
{
    public function __construct(private HargaService $harga) {}

    public function ajukan(Pengguna $staf, SatuanProduk $satuan, Tingkat $tingkat, int $hargaBaru, string $alasan, ?string $berlakuSampai): Persetujuan
    {
        if (! $staf->stafPenjualan()) {
            throw new AturanBisnisException('Hanya staf yang berjualan yang bisa mengajukan perubahan harga cabang.', 403);
        }
        $lokasiId = $staf->lokasi_id;
        $hargaLama = $this->harga->efektif($satuan, $lokasiId, $tingkat);
        if ($hargaLama === null) {
            throw new AturanBisnisException("{$satuan->produk->nama} ({$satuan->nama}) belum punya harga jual dari pusat.");
        }
        if ($hargaBaru <= 0) {
            throw new AturanBisnisException('Harga baru harus lebih dari Rp0.');
        }
        if ($hargaBaru === $hargaLama) {
            throw new AturanBisnisException('Harga baru sama dengan harga sekarang ('.Rupiah::teks($hargaLama).').');
        }
        if ($berlakuSampai !== null && Carbon::parse($berlakuSampai)->lt(today())) {
            throw new AturanBisnisException('Tanggal berlaku sampai tidak boleh sebelum hari ini.');
        }

        return Persetujuan::create([
            'jenis' => 'harga_cabang',
            'lokasi_id' => $lokasiId,
            'diminta_oleh' => $staf->id,
            'perangkat_id' => Konteks::saat()->perangkat?->id,
            'status' => 'menunggu',
            'data' => [
                'satuan_produk_id' => $satuan->id,
                'produk_id' => $satuan->produk_id,
                'nama_produk' => $satuan->produk->nama,
                'satuan' => $satuan->nama,
                'tingkat' => $tingkat->value,
                'harga_lama' => $hargaLama,
                'harga_baru' => $hargaBaru,
                'alasan' => $alasan,
                'berlaku_sampai' => $berlakuSampai ? Carbon::parse($berlakuSampai)->toDateString() : null,
            ],
        ]);
    }

    public function setujui(Pengguna $owner, Persetujuan $p, ?string $catatan): Persetujuan
    {
        return DB::transaction(function () use ($owner, $p, $catatan) {
            $p = $this->kunciMenunggu($owner, $p);
            $d = $p->data;
            $sekarang = now();

            // Harga cabang lama untuk satuan + lokasi + tingkat yang sama dicabut.
            HargaCabang::where('satuan_produk_id', $d['satuan_produk_id'])
                ->where('lokasi_id', $p->lokasi_id)
                ->where('tingkat', $d['tingkat'])
                ->whereNull('dicabut_pada')
                ->get()
                ->each(fn ($h) => $h->update(['dicabut_pada' => $sekarang]));

            HargaCabang::create([
                'satuan_produk_id' => $d['satuan_produk_id'],
                'lokasi_id' => $p->lokasi_id,
                'tingkat' => $d['tingkat'],
                'harga' => $d['harga_baru'],
                'berlaku_mulai' => $sekarang,
                'berlaku_sampai' => $d['berlaku_sampai'],
                'persetujuan_id' => $p->id,
            ]);

            $p->update(['status' => 'disetujui', 'diputuskan_oleh' => $owner->id, 'diputuskan_pada' => $sekarang, 'catatan' => $catatan]);

            return $p;
        });
    }

    public function tolak(Pengguna $owner, Persetujuan $p, ?string $catatan): Persetujuan
    {
        return DB::transaction(function () use ($owner, $p, $catatan) {
            $p = $this->kunciMenunggu($owner, $p);
            $p->update(['status' => 'ditolak', 'diputuskan_oleh' => $owner->id, 'diputuskan_pada' => now(), 'catatan' => $catatan]);

            return $p;
        });
    }

    public function batalkan(Pengguna $staf, Persetujuan $p): Persetujuan
    {
        return DB::transaction(function () use ($staf, $p) {
            $p = Persetujuan::lockForUpdate()->findOrFail($p->id);
            if ($p->diminta_oleh !== $staf->id) {
                throw new AturanBisnisException('Hanya pengaju yang bisa membatalkan pengajuan ini.', 403);
            }
            $this->pastikanMenunggu($p);
            $p->update(['status' => 'dibatalkan']);

            return $p;
        });
    }

    private function kunciMenunggu(Pengguna $owner, Persetujuan $p): Persetujuan
    {
        if (! $owner->adalahOwner()) {
            throw new AturanBisnisException('Hanya owner yang bisa memutuskan perubahan harga cabang.', 403);
        }
        $p = Persetujuan::lockForUpdate()->findOrFail($p->id);
        $this->pastikanMenunggu($p);

        return $p;
    }

    private function pastikanMenunggu(Persetujuan $p): void
    {
        if ($p->status !== 'menunggu') {
            throw new AturanBisnisException("Pengajuan ini sudah {$p->status}.", 409);
        }
    }
}
