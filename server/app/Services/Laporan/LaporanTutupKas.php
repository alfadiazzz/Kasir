<?php

namespace App\Services\Laporan;

use App\Models\SesiKas;
use App\Services\KasService;

class LaporanTutupKas
{
    public function __construct(private KasService $kas) {}

    public function buat(Saringan $f): array
    {
        $sesi = SesiKas::with(['lokasi', 'perangkat'])->where('tanggal', '>=', $f->dari->toDateString())->where('tanggal', '<', $f->sebelum->toDateString())
            ->when($f->lokasi, fn ($q) => $q->where('lokasi_id', $f->lokasi))->orderByDesc('tanggal')->orderBy('lokasi_id')->orderBy('id')->get();

        return [
            'ringkasan' => [
                ['label' => 'Kas ditutup', 'nilai' => $sesi->where('status', 'tutup')->count(), 'tipe' => 'angka'],
                ['label' => 'Belum ditutup', 'nilai' => $sesi->where('status', 'buka')->count(), 'tipe' => 'angka'],
                ['label' => 'Selisih di atas batas', 'nilai' => $sesi->filter(fn ($s) => $this->kas->selisihBesar($s))->count(), 'tipe' => 'angka'],
                ['label' => 'Total kurang', 'nilai' => (int) $sesi->where('selisih', '<', 0)->sum('selisih'), 'tipe' => 'rupiah'],
                ['label' => 'Total lebih', 'nilai' => (int) $sesi->where('selisih', '>', 0)->sum('selisih'), 'tipe' => 'rupiah'],
            ],
            'grafik' => [],
            'tabel' => [new Tabel('kas', 'Tutup kas', [
                ['tanggal', 'Tanggal', 'tanggal'], ['lokasi', 'Cabang', 'teks'], ['komputer', 'Komputer', 'teks'], ['status', 'Status', 'teks'], ['modal_awal', 'Modal awal', 'rupiah'],
                ['seharusnya', 'Seharusnya', 'rupiah'], ['dihitung', 'Dihitung', 'rupiah'], ['selisih', 'Selisih', 'rupiah'], ['catatan', 'Catatan', 'teks'],
            ], $sesi, fn (SesiKas $s) => [
                'tanggal' => $s->tanggal->toDateString(), 'lokasi' => $s->lokasi->namaPenjualan(), 'komputer' => $s->perangkat->nama, 'status' => $s->status === 'buka' ? 'belum tutup' : 'tutup',
                'modal_awal' => (int) $s->modal_awal, 'seharusnya' => $s->uang_seharusnya, 'dihitung' => $s->uang_dihitung, 'selisih' => $s->selisih,
                'catatan' => $s->catatan, 'penting' => $this->kas->selisihBesar($s),
            ])],
            'catatan' => [],
        ];
    }
}
