@props(['judul'])
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>{{ $judul }} · Staf Tani 99</title>
    <link rel="stylesheet" href="{{ asset('toko/toko.css') }}?v={{ filemtime(public_path('toko/toko.css')) }}"><script src="{{ asset('toko/toko.js') }}?v={{ filemtime(public_path('toko/toko.js')) }}" defer></script></head>
<body><header class="kepala kepala-ringkas"><div class="lebar kepala-isi"><x-logo/>
    @isset($petugas)<nav class="staf-menu" aria-label="Menu staf"><a class="kepala-link" href="{{ route('staf.pesanan') }}">Pesanan</a><a class="kepala-link" href="{{ route('staf.barang') }}">Barang online</a><form method="post" action="{{ route('staf.keluar') }}">@csrf<button class="kepala-link">Keluar</button></form></nav>@endisset</div></header>
<main id="isi" class="lebar halaman">
    @if ($errors->any())<p class="pesan pesan-bata" role="alert"><x-ikon nama="seru"/>{{ $errors->first() }}</p><br>@elseif (session('pesan'))<p class="pesan pesan-daun" role="status"><x-ikon nama="cek"/>{{ session('pesan') }}</p><br>@endif
    {{ $slot }}</main></body></html>
