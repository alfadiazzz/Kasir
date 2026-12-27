<?php

namespace App\Http\Controllers\Toko;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\Perangkat;
use App\Models\PesananOnline;
use App\Models\Produk;
use App\Models\TokenAkses;
use App\Services\LoginService;
use App\Services\Online\PesananOnlineService;
use App\Services\PerangkatService;
use App\Support\Konteks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Halaman staf pusat untuk pesanan online (K-805). */
class StafController extends Controller
{
    private const COOKIE = 'perangkat_staf';

    public function __construct(private PesananOnlineService $pesanan) {}

    public function formMasuk(Request $request)
    {
        return view('staf.masuk', ['perangkat' => $this->perangkat($request)]);
    }

    /** Kode dari Manajemen → browser ini menjadi perangkat terdaftar. Tokennya di cookie terenkripsi. */
    public function daftarkan(Request $request, PerangkatService $layanan)
    {
        $v = $request->validate(['kode' => 'required|string|max:20']);
        [, $token] = $layanan->daftar($v['kode'], 'web', null);

        return redirect()->route('staf.masuk')->withCookie(cookie(self::COOKIE, $token, 60 * 24 * 365, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    public function masuk(Request $request, LoginService $login)
    {
        $v = $request->validate(['pin' => 'required|string|max:12']);
        $perangkat = $this->perangkat($request) ?? abort(403);
        Konteks::saat()->ip = $request->ip();
        [$pengguna, $token] = $login->masuk($perangkat, $v['pin']);
        if (! Gate::forUser($pengguna)->allows('pesanan_online.kelola')) {
            TokenAkses::findToken($token)?->delete();

            return back()->withErrors(['umum' => 'Pesanan online hanya bisa dibuka Owner, Admin, dan staf Pusat.']);
        }
        $request->session()->regenerate();
        $request->session()->put('token_staf', $token);

        return redirect()->route('staf.pesanan');
    }

    public function keluar(Request $request)
    {
        LogAktivitas::catat('auth.keluar', Konteks::saat()->pengguna);
        TokenAkses::findToken((string) $request->session()->get('token_staf'))?->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staf.masuk');
    }

    public function daftar(Request $request)
    {
        $this->pesanan->batalkanYangHabis();
        $jumlah = PesananOnline::groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status');
        $status = $request->query('status');
        $status = isset(PesananOnline::STATUS[$status]) ? $status : ($jumlah->has('diperiksa') ? 'diperiksa' : 'diproses');
        $selesai = in_array($status, ['selesai', 'batal'], true);

        return view('staf.pesanan', [
            'status' => $status, 'jumlah' => $jumlah,
            'daftar' => PesananOnline::with('baris')->where('status', $status)->orderBy('id', $selesai ? 'desc' : 'asc')->paginate(30)->withQueryString(),
            'bulanIni' => PesananOnline::where('status', 'selesai')->where('selesai_pada', '>=', now()->startOfMonth())->selectRaw('COUNT(*) AS n, COALESCE(SUM(total), 0) AS total')->first(),
        ]);
    }

    public function lihat(PesananOnline $pesanan)
    {
        return view('staf.lihat', ['p' => $pesanan->load('baris.produk.kategori', 'baris.produk.satuan'), 'bisaBatal' => in_array($pesanan->status, PesananOnlineService::BISA_BATAL, true)]);
    }

    public function bukti(PesananOnline $pesanan)
    {
        abort_unless($pesanan->bukti && Storage::disk('local')->exists($pesanan->bukti), 404);

        return Storage::disk('local')->response($pesanan->bukti, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function ubah(Request $request, PesananOnline $pesanan, string $aksi)
    {
        $v = $request->validate(match ($aksi) {
            'tolak', 'batalkan' => ['alasan' => 'required|string|max:200'], 'kirim' => ['resi' => 'nullable|string|max:60'], default => [],
        });
        match ($aksi) {
            'terima' => $this->pesanan->terimaPembayaran($pesanan), 'tolak' => $this->pesanan->tolakBukti($pesanan, $v['alasan']),
            'kirim' => $this->pesanan->kirim($pesanan, $v['resi'] ?? null), 'selesai' => $this->pesanan->selesai($pesanan),
            'batalkan' => $this->pesanan->batalkan($pesanan, $v['alasan']),
        };

        return redirect()->route('staf.lihat', $pesanan)->with('pesan', 'Tersimpan.');
    }

    public function barang()
    {
        return view('staf.barang', ['produk' => Produk::with('kategori')->where('status', 'aktif')->orderBy('nama')->get()->groupBy('kategori.nama')]);
    }

    public function ubahBarang(Request $request, Produk $produk)
    {
        $produk->update(['dijual_online' => $request->boolean('dijual_online')]);

        return redirect()->to(route('staf.barang').'#barang-'.$produk->id);
    }

    private function perangkat(Request $request): ?Perangkat
    {
        $p = TokenAkses::findToken((string) $request->cookie(self::COOKIE))?->tokenable;

        return $p instanceof Perangkat && $p->terdaftar() && ! $p->dicabut() ? $p : null;
    }
}
