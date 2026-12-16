<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PengaturanService;
use Illuminate\Http\Request;

class PengaturanController extends Controller
{
    public function __construct(private PengaturanService $pengaturan) {}

    public function index()
    {
        return ['data' => $this->pengaturan->semua()];
    }

    public function update(Request $request)
    {
        $v = $request->validate(['nilai' => 'required|array|min:1']);
        $this->pengaturan->ubah($v['nilai'], $request->user()->id);

        return ['data' => $this->pengaturan->semua()];
    }
}
