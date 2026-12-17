<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Pengguna;
use App\Models\Persetujuan;
use App\Models\Retur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Satu pintu memutuskan persetujuan (K-111): harga cabang & bon lewat batas = Owner, retur = Owner/Admin.
 * Izin bon/retur yang disetujui berlaku `persetujuan_kasir_berlaku_menit` dan sekali pakai.
 */
class PersetujuanService
{
    private const HAK = ['harga_cabang' => 'harga.putuskan', 'bon_lewat_batas' => 'persetujuan.bon', 'retur' => 'persetujuan.retur'];

    public function __construct(private PengajuanHargaService $harga, private PengaturanService $pengaturan) {}

    public function setujui(Pengguna $oleh, Persetujuan $z, ?string $catatan): Persetujuan
    {
        $this->wajibBoleh($oleh, $z);
        if ($z->jenis === 'harga_cabang') {
            return $this->harga->setujui($oleh, $z, $catatan);
        }

        return DB::transaction(function () use ($oleh, $z, $catatan) {
            $z = $this->kunciMenunggu($z);
            $menit = (int) $this->pengaturan->get('persetujuan_kasir_berlaku_menit');
            $z->update(['status' => 'disetujui', 'diputuskan_oleh' => $oleh->id, 'diputuskan_pada' => now(), 'catatan' => $catatan, 'berlaku_sampai' => now()->addMinutes($menit)]);
            if ($z->jenis === 'retur') {
                Retur::whereKey($z->data['retur_id'])->where('status', 'menunggu')->update(['status' => 'disetujui']);
            }

            return $z;
        });
    }

    public function tolak(Pengguna $oleh, Persetujuan $z, ?string $catatan): Persetujuan
    {
        $this->wajibBoleh($oleh, $z);
        if ($z->jenis === 'harga_cabang') {
            return $this->harga->tolak($oleh, $z, $catatan);
        }

        return DB::transaction(function () use ($oleh, $z, $catatan) {
            $z = $this->kunciMenunggu($z);
            $z->update(['status' => 'ditolak', 'diputuskan_oleh' => $oleh->id, 'diputuskan_pada' => now(), 'catatan' => $catatan]);
            if ($z->jenis === 'retur') {
                Retur::whereKey($z->data['retur_id'])->where('status', 'menunggu')->update(['status' => 'ditolak']);
            }

            return $z;
        });
    }

    private function wajibBoleh(Pengguna $oleh, Persetujuan $z): void
    {
        if (! Gate::forUser($oleh)->allows(self::HAK[$z->jenis])) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }

    private function kunciMenunggu(Persetujuan $z): Persetujuan
    {
        $z = Persetujuan::lockForUpdate()->findOrFail($z->id);
        if ($z->status !== 'menunggu') {
            throw new AturanBisnisException("Pengajuan ini sudah {$z->status}.", 409);
        }

        return $z;
    }
}
