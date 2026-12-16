<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PersetujuanResource;
use App\Models\Persetujuan;
use App\Services\PengajuanHargaService;
use Illuminate\Http\Request;

class PersetujuanController extends Controller
{
    public function __construct(private PengajuanHargaService $harga) {}

    public function index(Request $request)
    {
        $q = Persetujuan::with(['lokasi', 'pemohon', 'pemutus'])->latest('id');
        $q->where('status', $request->query('status', 'menunggu'));
        if ($request->filled('jenis')) {
            $q->where('jenis', $request->query('jenis'));
        }

        return PersetujuanResource::collection($q->paginate(50));
    }

    public function setujui(Request $request, Persetujuan $persetujuan)
    {
        $v = $request->validate(['catatan' => 'nullable|string|max:255']);

        return new PersetujuanResource(match ($persetujuan->jenis) {
            'harga_cabang' => $this->harga->setujui($request->user(), $persetujuan, $v['catatan'] ?? null),
        });
    }

    public function tolak(Request $request, Persetujuan $persetujuan)
    {
        $v = $request->validate(['catatan' => 'nullable|string|max:255']);

        return new PersetujuanResource(match ($persetujuan->jenis) {
            'harga_cabang' => $this->harga->tolak($request->user(), $persetujuan, $v['catatan'] ?? null),
        });
    }
}
