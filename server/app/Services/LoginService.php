<?php

namespace App\Services;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\PercobaanPin;
use App\Models\Perangkat;
use App\Support\Konteks;
use App\Support\Pin;
use Illuminate\Support\Facades\DB;

/** Login PIN di perangkat terdaftar (prd.md §7.1, keputusan K-102, K-104). */
class LoginService
{
    public function __construct(private PengaturanService $pengaturan) {}

    /** @return array{0: Pengguna, 1: string} pengguna dan token pengguna polos */
    public function masuk(Perangkat $perangkat, string $pin): array
    {
        // Kunci perangkat dicek & dicatat di transaksi tersendiri supaya hitungan gagal tetap tersimpan.
        $percobaan = DB::transaction(function () use ($perangkat) {
            $c = PercobaanPin::lockForUpdate()->find($perangkat->id) ?? PercobaanPin::create(['perangkat_id' => $perangkat->id]);
            if ($c->terkunci_sampai?->isFuture()) {
                $detik = (int) ceil(now()->diffInSeconds($c->terkunci_sampai));
                throw new AturanBisnisException("Perangkat terkunci karena PIN salah berulang kali. Coba lagi dalam {$detik} detik.", 429);
            }

            return $c;
        });

        $pengguna = Pin::formatSah($pin) ? Pengguna::with('lokasi')->where('pin_kunci', Pin::kunci($pin))->first() : null;
        $masalah = match (true) {
            $pengguna === null => 'PIN salah.',
            ! $pengguna->aktif => 'Akun ini sudah dinonaktifkan. Hubungi owner.',
            ! $this->bolehDiPerangkat($pengguna, $perangkat) => 'Akun ini tidak bisa masuk di perangkat ini.',
            default => null,
        };

        if ($masalah !== null) {
            $this->gagal($percobaan, $perangkat, $pengguna, $masalah);
        }

        $percobaan->update(['jumlah_gagal' => 0, 'terkunci_sampai' => null]);
        $k = Konteks::saat();
        $k->pengguna = $pengguna;
        $k->perangkat = $perangkat;
        $token = $pengguna->createToken('pin:'.$perangkat->jenis->value, ['*'], now()->addHours(config('tani99.sesi_jam.'.$perangkat->jenis->value)));
        $token->accessToken->forceFill(['perangkat_id' => $perangkat->id])->save();
        LogAktivitas::catat('auth.masuk', $pengguna);

        return [$pengguna, $token->plainTextToken];
    }

    public function bolehDiPerangkat(Pengguna $p, Perangkat $d): bool
    {
        return match ($d->jenis) {
            JenisPerangkat::Manajemen => $p->adalahOwner() || $p->adalahAdmin(),
            JenisPerangkat::Kasir, JenisPerangkat::Gudang => $p->adalahStaf() && $p->lokasi_id === $d->lokasi_id,
        };
    }

    private function gagal(PercobaanPin $c, Perangkat $perangkat, ?Pengguna $pengguna, string $masalah): never
    {
        $maks = (int) $this->pengaturan->get('pin_maks_gagal');
        $detik = (int) $this->pengaturan->get('pin_kunci_detik');
        $gagal = $c->jumlah_gagal + 1;
        $kunci = $gagal >= $maks;
        $c->update(['jumlah_gagal' => $kunci ? 0 : $gagal, 'terkunci_sampai' => $kunci ? now()->addSeconds($detik) : null]);

        Konteks::saat()->perangkat = $perangkat;
        LogAktivitas::catat('auth.gagal', $pengguna, null, ['alasan' => $masalah, 'percobaan' => $gagal]);

        if ($kunci) {
            throw new AturanBisnisException("PIN salah {$maks} kali. Perangkat dikunci {$detik} detik.", 429);
        }
        $sisa = $maks - $gagal;
        throw new AturanBisnisException("{$masalah} Sisa {$sisa} percobaan sebelum perangkat dikunci.", 422);
    }
}
