<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PesananOnline extends Model
{
    use Tercatat;

    /** Perkiraan sampai dihitung dari hari barang dikirim. */
    public const PENGIRIMAN = [
        'reguler' => ['nama' => 'Reguler', 'untuk' => 'Untuk pesanan ringan', 'hari' => [2, 4]],
        'kargo' => ['nama' => 'Kargo', 'untuk' => 'Untuk pesanan berat atau banyak barang', 'hari' => [3, 6]],
    ];

    /** status → [label, warna, ikon] */
    public const STATUS = [
        'menunggu_bayar' => ['Menunggu pembayaran', 'gabah', 'jam'],
        'diperiksa' => ['Sedang diperiksa', 'gabah', 'cari'],
        'diproses' => ['Sedang disiapkan', 'daun', 'gudang'],
        'dikirim' => ['Sedang dikirim', 'daun', 'truk'],
        'selesai' => ['Selesai', 'daun', 'cek'],
        'batal' => ['Dibatalkan', 'bata', 'silang'],
    ];

    protected $table = 'pesanan_online';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'kunci_kirim'];

    protected array $tidakDicatat = ['token', 'kunci_kirim'];

    protected function casts(): array
    {
        return array_fill_keys(['batas_bayar', 'bukti_dikirim_pada', 'dibayar_pada', 'dikirim_pada', 'selesai_pada', 'dibatalkan_pada'], 'datetime')
            + array_fill_keys(['subtotal', 'ongkir', 'total'], 'integer');
    }

    public function baris(): HasMany
    {
        return $this->hasMany(PesananOnlineBaris::class);
    }

    public function cod(): bool
    {
        return $this->metode === 'cod';
    }

    public function lewatBatasBayar(): bool
    {
        return $this->status === 'batal' && $this->alasan_batal === null;
    }

    public function namaPengiriman(): string
    {
        return self::PENGIRIMAN[$this->pengiriman]['nama'];
    }

    public function lamaKirim(): string
    {
        return implode('–', self::PENGIRIMAN[$this->pengiriman]['hari']).' hari';
    }

    /** "29–31 Desember 2026", dihitung dari hari dikirim. */
    public function perkiraanSampai(): ?string
    {
        if (! $this->dikirim_pada) {
            return null;
        }
        [$a, $b] = array_map(fn (int $n): Carbon => $this->dikirim_pada->copy()->addDays($n)->locale('id'), self::PENGIRIMAN[$this->pengiriman]['hari']);

        return ($a->isSameMonth($b) ? $a->format('j') : $a->translatedFormat('j F')).'–'.$b->translatedFormat('j F Y');
    }
}
