<?php

namespace App\Models\Concerns;

use App\Models\LogAktivitas;

/**
 * Mencatat setiap buat/ubah/hapus model ke log_aktivitas, beserta data sebelum & sesudah.
 * Kolom rahasia didaftarkan di $tidakDicatat.
 */
trait Tercatat
{
    protected static function bootTercatat(): void
    {
        static::created(function ($m) {
            LogAktivitas::catat($m->namaLog().'.dibuat', $m, null, $m->dataLog($m->getAttributes()));
        });
        static::updated(function ($m) {
            $berubah = array_keys($m->getChanges());
            $berubah = array_values(array_diff($berubah, ['updated_at']));
            if ($berubah === []) {
                return;
            }
            $sebelum = array_intersect_key($m->getOriginal(), array_flip($berubah));
            $sesudah = array_intersect_key($m->getAttributes(), array_flip($berubah));
            LogAktivitas::catat($m->namaLog().'.diubah', $m, $m->dataLog($sebelum), $m->dataLog($sesudah));
        });
        static::deleted(function ($m) {
            LogAktivitas::catat($m->namaLog().'.dihapus', $m, $m->dataLog($m->getOriginal()), null);
        });
    }

    public function namaLog(): string
    {
        return $this->getTable();
    }

    protected function dataLog(array $data): array
    {
        $buang = array_merge(['created_at', 'updated_at', 'penanda_pusat', 'penanda_dasar', 'ed_kunci'], $this->tidakDicatat ?? []);
        $data = array_diff_key($data, array_flip($buang));
        foreach ($data as $k => $v) {
            if ($v instanceof \DateTimeInterface) {
                $data[$k] = $v->format('Y-m-d H:i:s');
            } elseif ($v instanceof \BackedEnum) {
                $data[$k] = $v->value;
            }
        }

        return $data;
    }
}
