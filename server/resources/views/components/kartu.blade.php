@props(['b'])
@inject('keranjang', 'App\Services\Online\Keranjang')
@php($s = $b->satuan[0])
@php($n = $keranjang->jumlah($s->id))
<article class="kartu {{ $n ? 'kartu-terisi' : '' }} {{ $b->habis ? 'kartu-habis' : '' }}" id="{{ $attributes->get('awalan', 'k') }}-{{ $b->id }}" data-segar>
    @if ($b->habis)<span class="lencana lencana-bata"><x-ikon nama="silang" ukuran="14"/>Habis</span>
    @elseif ($b->menipis)<span class="lencana lencana-gabah"><x-ikon nama="seru" ukuran="14"/>Stok menipis</span>@endif
    <a class="kartu-link" href="{{ $b->url }}">
        <img src="{{ $b->gambar }}" alt="" width="200" height="200" loading="lazy">
        <span class="kartu-ket">{{ $b->kategori }}{{ $b->merek ? " · $b->merek" : '' }}</span>
        <span class="kartu-nama">{{ $b->nama }}</span>
        <span class="kartu-harga"><b>{{ App\Support\Rupiah::teks($s->harga) }}</b> <small>per {{ $s->nama }}</small></span>
    </a>
    @if ($n)
        <x-jumlah :satuan="$s" :jumlah="$n" :nama="$b->nama" class="kartu-kaki kartu-jumlah"/>
    @elseif ($b->habis)
        <p class="kartu-kaki kartu-kosong">Stok habis</p>
    @else
        <form class="kartu-kaki" method="post" action="{{ route('keranjang.atur') }}" data-keranjang>@csrf
            <input type="hidden" name="satuan_id" value="{{ $s->id }}">
            <button class="kartu-tambah" name="jumlah" value="1"><x-ikon nama="plus" ukuran="18"/>Tambah<span class="sr"> {{ $b->nama }} ke keranjang</span></button>
        </form>
    @endif
</article>
