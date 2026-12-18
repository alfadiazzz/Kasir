<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Otorisasi;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\PercobaanPin;
use App\Support\Konteks;
use App\Support\Pin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PIN Owner/Admin diketik di komputer kasir untuk satu tindakan (keputusan K-104). Hasilnya token sekali pakai
 * yang berlaku singkat; PIN tidak pernah ikut di request tindakannya. Salah PIN dihitung & dikunci seperti login.
 */
class OtorisasiService
{
    public const AKSI = ['batalkan_transaksi', 'batalkan_penerimaan', 'izin_bon', 'izin_retur', 'batalkan_pelunasan', 'batalkan_retur'];

    /** Aksi yang hanya boleh diizinkan Owner (prd.md §7.6: bon lewat batas). Lainnya Owner atau Admin. */
    public const KHUSUS_OWNER = ['izin_bon'];

    public function __construct(private PengaturanService $pengaturan) {}

    /** @return array{0: Otorisasi, 1: string} otorisasi dan token polos (hanya dikembalikan sekali) */
    public function beri(Perangkat $perangkat, string $pin, string $aksi, ?string $subjek): array
    {
        $percobaan = DB::transaction(function () use ($perangkat) {
            $c = PercobaanPin::lockForUpdate()->find($perangkat->id) ?? PercobaanPin::create(['perangkat_id' => $perangkat->id]);
            if ($c->terkunci_sampai?->isFuture()) {
                $detik = (int) ceil(now()->diffInSeconds($c->terkunci_sampai));
                throw new AturanBisnisException("Perangkat terkunci karena PIN salah berulang kali. Coba lagi dalam {$detik} detik.", 429);
            }

            return $c;
        });

        $pemilik = Pin::formatSah($pin) ? Pengguna::where('pin_kunci', Pin::kunci($pin))->first() : null;
        if ($pemilik === null || ! $pemilik->aktif || ! ($pemilik->adalahOwner() || $pemilik->adalahAdmin())) {
            $this->gagal($percobaan, $perangkat, $aksi);
        }

        $percobaan->update(['jumlah_gagal' => 0, 'terkunci_sampai' => null]);
        if (in_array($aksi, self::KHUSUS_OWNER, true) && ! $pemilik->adalahOwner()) {
            throw new AturanBisnisException('Izin ini hanya bisa diberikan Owner. Masukkan PIN Owner.', 403);
        }
        $token = Str::random(48);
        $o = Otorisasi::create([
            'pengguna_id' => $pemilik->id, 'perangkat_id' => $perangkat->id, 'aksi' => $aksi, 'token_hash' => hash('sha256', $token),
            'kedaluwarsa' => now()->addSeconds((int) $this->pengaturan->get('otorisasi_berlaku_detik')), 'subjek' => $subjek,
        ]);
        LogAktivitas::catat('otorisasi.diberikan', $pemilik, null, ['aksi' => $aksi, 'subjek' => $subjek, 'perangkat_id' => $perangkat->id]);

        return [$o->setRelation('pemilik', $pemilik), $token];
    }

    /** Memakai token (sekali). Harus dipanggil di dalam DB::transaction milik pemanggil. */
    public function pakai(Perangkat $perangkat, ?string $token, string $aksi, string $subjek): Otorisasi
    {
        $o = $token ? Otorisasi::where('token_hash', hash('sha256', $token))->lockForUpdate()->first() : null;
        $sah = $o && $o->aksi === $aksi && $o->perangkat_id === $perangkat->id && $o->dipakai_pada === null && $o->kedaluwarsa->isFuture()
            && ($o->subjek === null || $o->subjek === $subjek);
        if (! $sah) {
            throw new AturanBisnisException('Otorisasi tidak valid atau sudah kedaluwarsa. Minta PIN Owner/Admin lagi.');
        }
        $o->update(['dipakai_pada' => now()]);

        return $o;
    }

    private function gagal(PercobaanPin $c, Perangkat $perangkat, string $aksi): never
    {
        $maks = (int) $this->pengaturan->get('pin_maks_gagal');
        $detik = (int) $this->pengaturan->get('pin_kunci_detik');
        $gagal = $c->jumlah_gagal + 1;
        $kunci = $gagal >= $maks;
        $c->update(['jumlah_gagal' => $kunci ? 0 : $gagal, 'terkunci_sampai' => $kunci ? now()->addSeconds($detik) : null]);

        Konteks::saat()->perangkat = $perangkat;
        LogAktivitas::catat('otorisasi.gagal', null, null, ['aksi' => $aksi, 'percobaan' => $gagal]);

        if ($kunci) {
            throw new AturanBisnisException("PIN salah {$maks} kali. Perangkat dikunci {$detik} detik.", 429);
        }
        throw new AturanBisnisException('PIN Owner/Admin salah. Sisa '.($maks - $gagal).' percobaan sebelum perangkat dikunci.');
    }
}
