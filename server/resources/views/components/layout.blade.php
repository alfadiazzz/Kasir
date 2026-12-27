@props(['judul' => null, 'kembali' => null, 'cari' => '', 'pribadi' => false])
@inject('keranjang', 'App\Services\Online\Keranjang')
@php($kategori = ['Insektisida', 'Fungisida', 'Herbisida', 'Pupuk', 'Benih', 'Alat'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul ? "$judul · Tani 99" : 'Tani 99 · Pupuk, benih, dan obat tanaman' }}</title>
    <meta name="description" content="Belanja pupuk, benih, obat tanaman, dan alat pertanian dari rumah. Dikirim dari Pusat sampai ke alamatmu.">
    <meta name="theme-color" content="#22512F">
    @if ($pribadi)<meta name="robots" content="noindex">@endif
    <link rel="preload" href="{{ asset('toko/font/PlusJakartaSans-Regular.ttf') }}" as="font" type="font/ttf" crossorigin>
    <link rel="stylesheet" href="{{ asset('toko/toko.css') }}?v={{ filemtime(public_path('toko/toko.css')) }}">
    <script src="{{ asset('toko/toko.js') }}?v={{ filemtime(public_path('toko/toko.js')) }}" defer></script>
</head>
<body>
<a class="lompat" href="#isi">Lompat ke isi</a>
<header class="kepala {{ $kembali ? 'kepala-ringkas' : '' }}">
    <div class="lebar kepala-isi">
        @if ($kembali)
            <x-logo/>
            <a class="kepala-link" href="{{ $kembali[0] }}"><x-ikon nama="kiri"/>{{ $kembali[1] }}</a>
        @else
            <details class="menu menu-kategori">
                <summary class="kepala-link" aria-label="Kategori"><x-ikon nama="menu"/><span>Kategori</span></summary>
                <nav class="menu-isi" aria-label="Kategori">
                    @foreach ($kategori as $k)<a href="{{ route('toko.daftar', ['kategori' => [$k]]) }}">{{ $k }}</a>@endforeach
                    <a href="{{ route('toko.daftar') }}">Semua produk</a>
                    <a class="khusus-hp" href="{{ route('lacak') }}">Lacak pesanan</a>
                </nav>
            </details>
            <x-logo/>
            <form class="cari" action="{{ route('toko.daftar') }}" role="search">
                <x-ikon nama="cari"/>
                <input type="search" name="cari" value="{{ $cari }}" placeholder="Cari pupuk, benih, atau obat tanaman" aria-label="Cari barang" maxlength="100">
            </form>
            <span class="kepala-ket"><x-ikon nama="truk"/>Dikirim dari Pusat</span>
            <a class="kepala-link kepala-lacak" href="{{ route('lacak') }}"><x-ikon nama="lokasi"/>Lacak pesanan</a>
            <a class="kepala-keranjang" id="kepala-keranjang" data-segar href="{{ route('keranjang') }}"><x-ikon nama="keranjang"/><span class="sr">Keranjang, </span>{{ App\Support\Rupiah::teks($keranjang->subtotal()) }}</a>
        @endif
    </div>
</header>
<main id="isi" tabindex="-1">
    <div id="pemberitahuan" data-segar role="status">@if ($errors->has('umum'))<div class="lebar"><p class="pesan pesan-bata"><x-ikon nama="seru"/>{{ $errors->first('umum') }}</p></div>@endif</div>
    {{ $slot }}
</main>
<footer class="kaki">
    <div class="lebar kaki-isi">
        <div class="kaki-toko"><x-logo/><p>Pestisida &amp; Alat Pertanian</p><p>Pesanan online diproses dan dikirim dari Pusat</p></div>
        <nav aria-label="Belanja"><h2>Belanja</h2>
            <a href="{{ route('toko.daftar', ['kategori' => ['Pupuk']]) }}">Pupuk</a>
            <a href="{{ route('toko.daftar', ['kategori' => ['Benih']]) }}">Benih</a>
            <a href="{{ route('toko.daftar', ['kategori' => App\Http\Controllers\Toko\TokoController::OBAT]) }}">Obat tanaman</a>
            <a href="{{ route('toko.daftar', ['kategori' => ['Alat']]) }}">Alat pertanian</a></nav>
        <nav aria-label="Bantuan"><h2>Bantuan</h2>
            <a href="{{ route('bantuan') }}#belanja">Cara belanja</a>
            <a href="{{ route('bantuan') }}#pengiriman">Pengiriman</a>
            <a href="{{ route('bantuan') }}#retur">Retur barang tersegel</a></nav>
        <nav aria-label="Pesanan"><h2>Pesanan</h2>
            <a href="{{ route('lacak') }}">Lacak pesanan</a>
            <a href="{{ route('keranjang') }}">Keranjang</a>
            <x-wa>Chat Pusat di WhatsApp</x-wa></nav>
        <p class="kaki-tutup">Terima kasih, panen berlimpah!</p>
    </div>
</footer>
</body>
</html>
