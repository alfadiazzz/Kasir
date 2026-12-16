<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use Illuminate\Http\Request;

class LogAktivitasController extends Controller
{
    public function index(Request $request)
    {
        $q = LogAktivitas::with('pengguna:id,nama')->latest('id');
        foreach (['pengguna_id', 'lokasi_id', 'perangkat_id'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->integer($k));
            }
        }
        if ($request->filled('aksi')) {
            $q->where('aksi', 'like', $request->query('aksi').'%');
        }

        return $q->paginate(100)->through(fn (LogAktivitas $l) => [
            'id' => $l->id,
            'aksi' => $l->aksi,
            'pengguna' => $l->pengguna?->nama,
            'perangkat_id' => $l->perangkat_id,
            'lokasi_id' => $l->lokasi_id,
            'subjek' => $l->subjek_type ? $l->subjek_type.':'.$l->subjek_id : null,
            'sebelum' => $l->sebelum,
            'sesudah' => $l->sesudah,
            'ip' => $l->ip,
            'waktu' => $l->dibuat_pada?->toIso8601String(),
        ]);
    }
}
