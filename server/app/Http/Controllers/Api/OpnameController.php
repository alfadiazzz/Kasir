<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Opname;
use App\Models\OpnameHitungan;
use App\Models\Produk;
use App\Services\Gudang\OpnameService;
use App\Support\Konteks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OpnameController extends Controller
{
    private const JUMLAH = ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'];

    public function __construct(private OpnameService $layanan) {}

    /** Sesi yang belum selesai di lokasi staf, atau null. */
    public function aktif(Request $request)
    {
        $o = $this->layanan->aktif($request->user()->lokasi_id);

        return ['data' => $o ? $this->layanan->keadaan($o) : null];
    }

    public function store(Request $request)
    {
        $v = $request->validate(['cakupan' => 'required|in:semua,kategori,pilihan', 'kategori_id' => 'required_if:cakupan,kategori|nullable|integer|exists:kategori,id']);
        $o = $this->layanan->mulai($request->user(), Konteks::saat()->perangkat, $v['cakupan'], $v['kategori_id'] ?? null);

        return response()->json(['data' => $this->layanan->keadaan($o)], 201);
    }

    public function show(Request $request, Opname $opname)
    {
        $this->bolehBaca($request, $opname);

        return ['data' => $this->layanan->keadaan($opname)];
    }

    public function barang(Request $request, Opname $opname, Produk $produk)
    {
        $this->bolehBaca($request, $opname);

        return ['data' => $this->layanan->barang($opname, $produk)];
    }

    public function belum(Request $request, Opname $opname)
    {
        $this->bolehBaca($request, $opname);

        return ['data' => $this->layanan->belum($opname)];
    }

    public function hitung(Request $request, Opname $opname)
    {
        $v = $request->validate([
            'produk_id' => 'required|integer|exists:produk,id', 'penanda' => 'required|integer', 'mode' => 'required|in:baru,tambah,ganti',
            'tanggal' => 'required|array|min:1|max:50', 'tanggal.*.tgl_kedaluwarsa' => 'nullable|date_format:Y-m-d|distinct',
            'tanggal.*.baik' => self::JUMLAH, 'tanggal.*.rusak' => self::JUMLAH,
        ]);

        return $this->simpan($request, $opname, $v, $v['mode'], $v['tanggal']);
    }

    /** "Memang tidak ada": semua stok tercatat barang ini dijawab 0. */
    public function tidakAda(Request $request, Opname $opname)
    {
        return $this->simpan($request, $opname, $request->validate(['produk_id' => 'required|integer|exists:produk,id', 'penanda' => 'required|integer']), 'baru', null);
    }

    public function tutup(Request $request, Opname $opname)
    {
        return ['data' => $this->layanan->keadaan($this->layanan->tutup($opname, $request->user(), Konteks::saat()->perangkat))];
    }

    public function selisih(Request $request, Opname $opname)
    {
        $this->bolehBaca($request, $opname);
        $u = $request->user();

        return ['data' => $this->layanan->selisih($opname, $u->adalahStaf() ? null : ($u->can('hpp.lihat') ? 'modal' : 'eceran'))];
    }

    public function alasan(Request $request, Opname $opname)
    {
        $v = $request->validate([
            'baris' => 'required|array|min:1|max:500', 'baris.*.id' => 'required|integer|distinct',
            'baris.*.alasan' => ['required', Rule::in(array_keys(OpnameHitungan::ALASAN))], 'baris.*.catatan' => 'nullable|string|max:200',
        ]);

        return ['data' => $this->layanan->keadaan($this->layanan->alasan($opname, $request->user(), Konteks::saat()->perangkat, $v['baris']))];
    }

    public function kirim(Request $request, Opname $opname)
    {
        return ['data' => $this->layanan->keadaan($this->layanan->kirim($opname, $request->user(), Konteks::saat()->perangkat))];
    }

    public function batalkan(Request $request, Opname $opname)
    {
        return ['data' => $this->layanan->keadaan($this->layanan->batalkan($opname, $request->user(), Konteks::saat()->perangkat))];
    }

    private function simpan(Request $request, Opname $opname, array $v, string $mode, ?array $tanggal)
    {
        $o = $this->layanan->hitung($opname, $request->user(), Konteks::saat()->perangkat, Produk::findOrFail($v['produk_id']), (int) $v['penanda'], $mode, $tanggal);

        return ['data' => $this->layanan->keadaan($o)];
    }

    private function bolehBaca(Request $request, Opname $o): void
    {
        if (! $request->user()->bolehLokasi($o->lokasi_id)) {
            throw new AturanBisnisException('Anda tidak punya akses untuk tindakan ini.', 403);
        }
    }
}
