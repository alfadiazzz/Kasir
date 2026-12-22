<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alamat notifikasi satu HP Manajemen (Tahap 5). Satu baris per perangkat, milik akun yang terakhir masuk. */
class TokenPush extends Model
{
    protected $table = 'token_push';

    protected $fillable = ['perangkat_id', 'pengguna_id', 'token', 'platform'];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }

    /**
     * Hanya HP yang sesi PIN-nya masih hidup. Keluar, menonaktifkan akun, dan mencabut perangkat menghapus atau
     * mematikan sesi itu, jadi notifikasinya ikut berhenti tanpa kode tambahan di tempat-tempat tersebut.
     */
    public function scopeAktif(Builder $q): void
    {
        $q->whereHas('pengguna', fn ($p) => $p->where('aktif', true))
            ->whereExists(fn ($s) => $s->from('personal_access_tokens AS a')->whereColumn('a.perangkat_id', 'token_push.perangkat_id')
                ->whereColumn('a.tokenable_id', 'token_push.pengguna_id')->where('a.tokenable_type', 'pengguna')
                ->where(fn ($e) => $e->whereNull('a.expires_at')->orWhere('a.expires_at', '>', now())));
    }
}
