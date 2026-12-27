<?php

namespace App\Jobs;

use App\Models\Persetujuan;
use App\Models\TokenPush;
use App\Services\PersetujuanService;
use App\Support\Rupiah;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;

/** Notifikasi HP untuk permintaan persetujuan baru, ke akun yang berhak memutuskan jenis itu (rencana C4). */
class KirimNotifPersetujuan implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> detik */
    public array $backoff = [10, 60];

    public function __construct(public int $persetujuanId) {}

    /**
     * Antrekan setelah permintaan tersimpan. Gangguan antrean atau Google hanya dicatat di log; permintaan kasir tetap
     * masuk. Tanpa kunci Firebase tidak ada yang diantrekan.
     */
    public static function jadwalkan(Persetujuan $z): void
    {
        if (config('firebase.projects.app.credentials')) {
            // Bus::dispatch, bukan dispatch(): yang kedua baru berjalan setelah rescue() selesai.
            DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new self($z->id))));
        }
    }

    public function handle(): void
    {
        $z = Persetujuan::with('lokasi')->find($this->persetujuanId);
        if ($z?->status !== 'menunggu') {
            return;
        }
        $token = TokenPush::aktif()->with('pengguna')->get()
            ->filter(fn ($t) => Gate::forUser($t->pengguna)->allows(PersetujuanService::HAK[$z->jenis]))
            ->filter(fn ($t) => $z->jenis !== 'opname' || $t->pengguna->adalahAdmin()) // Owner boleh memutuskan, tapi tidak diberi tahu (B3)
            ->pluck('token')->values()->all();
        if ($token === []) {
            return;
        }

        $pesan = CloudMessage::new()
            ->withNotification(['title' => 'Permintaan persetujuan', 'body' => $this->isi($z)])
            ->withData(['jenis' => 'persetujuan', 'id' => (string) $z->id])
            ->withDefaultSounds()->withHighestPossiblePriority();
        $hasil = app(Messaging::class)->sendMulticast($pesan, $token);

        $mati = [...$hasil->unknownTokens(), ...$hasil->invalidTokens()];
        TokenPush::whereIn('token', $mati)->delete();
        // Dicoba lagi hanya kalau tidak ada satu HP pun yang menerima, supaya tidak ada yang mendapat notifikasi dua kali.
        $gagal = $hasil->failures()->getItems();
        if (count($gagal) === count($token) && count($mati) < count($token)) {
            throw $gagal[0]->error();
        }
    }

    private function isi(Persetujuan $z): string
    {
        $d = $z->data;
        $cabang = preg_replace('/^Cabang /', '', $z->jenis === 'opname' ? $z->lokasi->nama : $z->lokasi->namaPenjualan());

        return "$cabang minta ".match ($z->jenis) {
            'harga_cabang' => "ubah harga {$d['nama_produk']} → ".Rupiah::teks($d['harga_baru']),
            'bon_lewat_batas' => 'izin bon '.Rupiah::teks($d['bon'])." untuk {$d['nama_pelanggan']}",
            'opname' => "persetujuan opname {$d['nomor']}: {$d['berselisih']} barang berselisih",
            'retur' => 'izin retur '.Rupiah::teks($d['nilai'])." dari struk {$d['nomor_transaksi']}",
        };
    }
}
