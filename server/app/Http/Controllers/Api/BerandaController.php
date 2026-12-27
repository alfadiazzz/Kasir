<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Lokasi;
use App\Models\Transaksi;
use App\Services\Laporan\BerandaService;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BerandaController extends Controller
{
    public function __construct(private BerandaService $beranda) {}

    public function index(Request $request)
    {
        return ['data' => $this->beranda->ringkasan($this->tanggal($request))];
    }

    public function cabang(Request $request, Lokasi $lokasi)
    {
        if (! $lokasi->berjualan() && ! Transaksi::where('lokasi_id', $lokasi->id)->exists()) {
            throw new AturanBisnisException('Cabang tidak ditemukan.', 404);
        }

        return ['data' => $this->beranda->cabang($lokasi, $this->tanggal($request))];
    }

    private function tanggal(Request $request): CarbonInterface
    {
        $v = $request->validate(['tanggal' => 'nullable|date_format:Y-m-d|before_or_equal:today']);

        return Carbon::parse($v['tanggal'] ?? 'today');
    }
}
