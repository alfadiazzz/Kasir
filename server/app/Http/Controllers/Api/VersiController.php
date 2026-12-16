<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PengaturanService;

class VersiController extends Controller
{
    /** Aplikasi memeriksa versi minimum saat dibuka (prd.md §8). */
    public function show(string $aplikasi, PengaturanService $pengaturan)
    {
        abort_unless(in_array($aplikasi, ['kasir', 'gudang', 'manajemen'], true), 404);

        return ['aplikasi' => $aplikasi, 'versi_minimum' => $pengaturan->get("versi_minimum_$aplikasi"), 'waktu_server' => now()->toIso8601String()];
    }
}
