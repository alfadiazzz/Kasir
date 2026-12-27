<?php

namespace App\Http\Controllers\Toko;

use App\Http\Controllers\Controller;
use App\Models\PesananOnline;
use App\Models\Rekening;
use App\Services\Online\Keranjang;
use App\Services\Online\PesananOnlineService;
use App\Support\NomorHp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Checkout sampai lacak pesanan. Alamat halaman pesanan memuat token acak, jadi hanya pemegangnya yang bisa membuka. */
class PesananController extends Controller
{
    public function __construct(private PesananOnlineService $pesanan) {}

    public function checkout(Keranjang $keranjang)
    {
        $baris = $keranjang->baris();
        if ($baris->isEmpty() || $baris->contains('kurang', true)) {
            return redirect()->route('keranjang');
        }

        return view('toko.checkout', [
            'baris' => $baris, 'subtotal' => $keranjang->subtotal(), 'kunci' => (string) Str::uuid(),
            'ongkir' => collect(PesananOnline::PENGIRIMAN)->map(fn ($_, $k) => $this->pesanan->ongkir($k)),
            'adaRekening' => Rekening::where('aktif', true)->exists(),
        ]);
    }

    public function simpan(Request $request, Keranjang $keranjang)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100', 'hp' => ['required', 'string', fn ($_, $isi, $tolak) => NomorHp::normalkan($isi) ?? $tolak('Isi nomor HP yang benar, misalnya 0812 3456 7890.')], 'alamat' => 'required|string|max:255',
            'kabupaten' => 'required|string|max:100', 'kecamatan' => 'required|string|max:100', 'kode_pos' => 'required|digits:5',
            'catatan' => 'nullable|string|max:255', 'pengiriman' => ['required', Rule::in(array_keys(PesananOnline::PENGIRIMAN))],
            'metode' => ['required', Rule::in(Rekening::where('aktif', true)->exists() ? ['transfer', 'cod'] : ['cod'])],
            'kunci' => 'required|uuid', 'subtotal' => 'required|integer', 'ongkir' => 'required|array', 'ongkir.*' => 'integer',
        ], ['kode_pos.digits' => 'Kode pos terdiri dari 5 angka.'],
            ['nama' => 'nama penerima', 'alamat' => 'alamat lengkap', 'kabupaten' => 'kabupaten atau kota', 'kode_pos' => 'kode pos']);

        $lama = PesananOnline::where('kunci_kirim', $v['kunci'])->first(); // tombol tertekan dua kali: keranjang sudah kosong
        $p = $lama ?? $this->pesanan->buat(
            ['hp' => NomorHp::normalkan($v['hp'])] + collect($v)->except('kunci', 'subtotal', 'ongkir')->all(), $keranjang->isi(),
            (int) $v['subtotal'] + (int) ($v['ongkir'][$v['pengiriman']] ?? 0), $v['kunci'],
        );
        $keranjang->kosongkan();

        return redirect()->route('pesanan.bayar', $p->token);
    }

    public function bayar(string $token)
    {
        $p = $this->cariToken($token);
        if (in_array($p->status, ['dikirim', 'selesai'], true) || ($p->status === 'batal' && ! $p->lewatBatasBayar())) {
            return redirect()->route('pesanan.lacak', $token);
        }

        return view('toko.bayar', ['p' => $p, 'rekening' => Rekening::where('aktif', true)->orderBy('urutan')->orderBy('id')->get()]);
    }

    public function bukti(string $token)
    {
        $p = $this->cariToken($token);

        return $p->status === 'menunggu_bayar' ? view('toko.bukti', ['p' => $p]) : redirect()->route('pesanan.bayar', $token);
    }

    public function kirimBukti(Request $request, string $token)
    {
        $p = $this->cariToken($token);
        $request->validate(['foto' => 'required|file|mimes:jpg,jpeg,png,webp|max:8192'], [
            'foto.required' => 'Pilih foto bukti transfer dulu.', 'foto.uploaded' => 'Foto gagal diunggah. Ukurannya paling besar 8 MB.',
            'foto.max' => 'Foto terlalu besar. Ukurannya paling besar 8 MB.', 'foto.mimes' => 'Pakai foto JPG, PNG, atau WebP.',
        ]);
        if ($p->status === 'menunggu_bayar') {
            $this->pesanan->kirimBukti($p, $request->file('foto'));
        }

        return redirect()->route('pesanan.bayar', $token);
    }

    public function lacak(string $token)
    {
        return view('toko.lacak', ['p' => $this->cariToken($token)]);
    }

    public function cari(Request $request)
    {
        $v = $request->validate(['nomor' => 'required|string|max:30', 'hp' => 'required|string|max:30'], [], ['nomor' => 'nomor pesanan', 'hp' => 'nomor HP']);
        $p = PesananOnline::where('nomor', Str::upper(trim($v['nomor'])))->where('hp', NomorHp::normalkan($v['hp']) ?? '')->first();
        if (! $p) {
            throw ValidationException::withMessages(['umum' => 'Pesanan tidak ditemukan. Periksa nomor pesanan dan nomor HP yang dipakai saat memesan.']);
        }

        return redirect()->route('pesanan.lacak', $p->token);
    }

    public function pesanLagi(string $token, Keranjang $keranjang)
    {
        $cukup = true;
        foreach ($this->cariToken($token)->baris as $b) {
            $cukup = $keranjang->atur($b->satuan_produk_id, $b->jumlah) && $cukup;
        }

        return redirect()->route('keranjang')->withErrors($cukup ? [] : ['umum' => 'Sebagian barang stoknya sudah berkurang. Periksa lagi jumlahnya.']);
    }

    private function cariToken(string $token): PesananOnline
    {
        $this->pesanan->batalkanYangHabis();

        return PesananOnline::with('baris.produk.kategori', 'baris.produk.satuan')->where('token', $token)->firstOrFail();
    }
}
