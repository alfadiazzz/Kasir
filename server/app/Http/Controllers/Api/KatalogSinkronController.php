<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\KatalogSinkronService;
use App\Support\Konteks;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class KatalogSinkronController extends Controller
{
    public function index(Request $request, KatalogSinkronService $layanan)
    {
        $v = $request->validate(['sejak' => 'nullable|date', 'setelah' => 'nullable|integer|min:0', 'batas' => 'nullable|integer|min:1|max:2000']);

        return ['data' => $layanan->sinkron(Konteks::saat()->perangkat, isset($v['sejak']) ? Carbon::parse($v['sejak']) : null, $v['setelah'] ?? 0, $v['batas'] ?? 1000)];
    }
}
