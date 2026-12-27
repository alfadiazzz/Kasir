@props(['satuan', 'jumlah', 'nama'])
<form {{ $attributes->merge(['class' => 'jumlah']) }} method="post" action="{{ route('keranjang.atur') }}" data-keranjang>@csrf
    <input type="hidden" name="satuan_id" value="{{ $satuan->id }}"><input type="hidden" name="tambah" value="1">
    <button name="jumlah" value="-1" data-peran="kurang" aria-label="Kurangi {{ $nama }}"><x-ikon nama="minus"/></button>
    <span aria-label="Jumlah {{ $jumlah }}">{{ $jumlah }}</span>
    <button name="jumlah" value="1" data-peran="tambah" aria-label="Tambah {{ $nama }}" @disabled($jumlah >= $satuan->maks)><x-ikon nama="plus"/></button>
</form>
