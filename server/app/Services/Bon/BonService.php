<?php

namespace App\Services\Bon;

use App\Exceptions\AturanBisnisException;
use App\Models\Bon;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Services\OtorisasiService;
use App\Support\Rupiah;

/** Bon pelanggan (prd.md §7.6–7.7). Sisa bon selalu dihitung dari tabel bon, di semua cabang. */
class BonService
{
    public function __construct(private OtorisasiService $otorisasi) {}

    public function sisaPelanggan(int $pelangganId): int
    {
        return (int) Bon::where('pelanggan_id', $pelangganId)->where('status', 'belum_lunas')->sum('sisa');
    }

    /**
     * Cek batas bon untuk bon baru. Pelanggan harus sudah dikunci (FOR UPDATE) oleh pemanggil.
     * Lewat batas → wajib izin Owner: persetujuan dari HP (sekali pakai) atau token PIN Owner di kasir.
     *
     * @return array{persetujuan_id: ?int, diizinkan_oleh: ?int}
     */
    public function izinkan(Pelanggan $p, int $bon, Perangkat $perangkat, ?int $persetujuanId, ?string $token): array
    {
        $sisa = $this->sisaPelanggan($p->id);
        $batas = (int) $p->batas_bon;
        if ($sisa + $bon <= $batas) {
            return ['persetujuan_id' => null, 'diizinkan_oleh' => null];
        }
        if ($persetujuanId) {
            $z = Persetujuan::lockForUpdate()->find($persetujuanId);
            $sah = $z && $z->jenis === 'bon_lewat_batas' && $z->status === 'disetujui' && $z->dipakai_pada === null
                && $z->berlaku_sampai?->isFuture() && $z->lokasi_id === $perangkat->lokasi_id
                && (int) ($z->data['pelanggan_id'] ?? 0) === $p->id && $bon <= (int) ($z->data['bon'] ?? 0);
            if (! $sah) {
                throw new AturanBisnisException('Izin bon tidak berlaku (sudah dipakai, kedaluwarsa, atau bon lebih besar dari yang diizinkan). Minta izin lagi.');
            }
            $z->update(['dipakai_pada' => now()]);

            return ['persetujuan_id' => $z->id, 'diizinkan_oleh' => $z->diputuskan_oleh];
        }
        if ($token) {
            $o = $this->otorisasi->pakai($perangkat, $token, 'izin_bon', (string) $p->id);

            return ['persetujuan_id' => null, 'diizinkan_oleh' => $o->pengguna_id];
        }
        throw new AturanBisnisException(
            'Bon melewati batas: sisa bon '.Rupiah::teks($sisa).' + '.Rupiah::teks($bon).' > batas '.Rupiah::teks($batas).'. Minta izin owner.',
            422,
            ['izin_bon' => ['pelanggan_id' => $p->id, 'sisa_bon' => $sisa, 'bon' => $bon, 'batas_bon' => $batas]],
        );
    }

    /** Kasir meminta izin Owner dari HP untuk bon lewat batas. */
    public function mintaIzin(Pengguna $staf, Perangkat $perangkat, Pelanggan $p, int $bon): Persetujuan
    {
        if ($bon <= 0) {
            throw new AturanBisnisException('Jumlah bon harus lebih dari Rp0.');
        }
        $sisa = $this->sisaPelanggan($p->id);
        if ($sisa + $bon <= (int) $p->batas_bon) {
            throw new AturanBisnisException('Bon ini masih di dalam batas, tidak perlu izin.');
        }

        return Persetujuan::create([
            'jenis' => 'bon_lewat_batas', 'lokasi_id' => $perangkat->lokasi_id, 'diminta_oleh' => $staf->id,
            'perangkat_id' => $perangkat->id, 'status' => 'menunggu',
            'data' => [
                'pelanggan_id' => $p->id, 'nama_pelanggan' => $p->nama, 'sisa_bon' => $sisa, 'bon' => $bon,
                'sisa_setelah' => $sisa + $bon, 'batas_bon' => (int) $p->batas_bon,
            ],
        ]);
    }
}
