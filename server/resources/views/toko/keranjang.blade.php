<x-layout judul="Keranjang">
    <div class="lebar halaman" id="isi-keranjang" data-segar>
        @if ($baris->isEmpty())
            <section class="kotak kosong"><span class="kosong-ikon"><x-ikon nama="keranjang" ukuran="28"/></span><h1>Keranjang masih kosong</h1><p>Pilih barang yang kamu butuhkan, lalu kembali ke sini untuk memesan.</p><a class="tombol" href="{{ route('toko.daftar') }}">Mulai belanja</a></section>
        @else
            <h1>Keranjang</h1>
            <div class="kolom">
                <div><section class="kotak"><p class="kotak-ket"><x-ikon nama="truk"/>Dikirim dari Pusat</p>
                    <ul class="isi-keranjang">@foreach ($baris as $x)
                        <li id="b-{{ $x->satuan->id }}"><img src="{{ $x->barang->gambar }}" alt="" width="80" height="80">
                            <div class="ik-nama"><small>{{ $x->barang->kategori }}{{ $x->barang->merek ? " · {$x->barang->merek}" : '' }}</small><a href="{{ $x->barang->url }}"><b>{{ $x->barang->nama }}</b></a><small>{{ App\Support\Rupiah::teks($x->satuan->harga) }} per {{ $x->satuan->label === ucfirst($x->satuan->nama) ? $x->satuan->nama : lcfirst($x->satuan->label) }}</small>
                                @if ($x->kurang)<small class="galat">Stok tidak cukup. Kurangi jumlahnya.</small>@endif</div>
                            <x-jumlah :satuan="$x->satuan" :jumlah="$x->jumlah" :nama="$x->barang->nama"/>
                            <b class="ik-harga">{{ App\Support\Rupiah::teks($x->subtotal) }}</b>
                            <form class="ik-hapus" method="post" action="{{ route('keranjang.atur') }}" data-keranjang>@csrf<input type="hidden" name="satuan_id" value="{{ $x->satuan->id }}"><button name="jumlah" value="0" aria-label="Hapus {{ $x->barang->nama }} dari keranjang"><x-ikon nama="hapus"/></button></form></li>
                    @endforeach</ul></section>
                    <a class="link-kiri" href="{{ route('toko.daftar') }}"><x-ikon nama="kiri" ukuran="18"/>Lanjut belanja</a></div>
                <section class="kotak ringkasan"><h2>Ringkasan belanja</h2>
                    <dl class="rinci"><div><dt>Subtotal ({{ $baris->count() }} barang)</dt><dd>{{ App\Support\Rupiah::teks($baris->sum('subtotal')) }}</dd></div><div><dt>Ongkos kirim</dt><dd>Dihitung saat checkout</dd></div>
                        <div class="rinci-total"><dt>Total sementara</dt><dd>{{ App\Support\Rupiah::teks($baris->sum('subtotal')) }}</dd></div></dl>
                    @if ($baris->contains('kurang', true))<p class="galat">Sesuaikan dulu barang yang stoknya tidak cukup.</p>@else<a class="tombol" href="{{ route('checkout') }}">Lanjut ke checkout</a>@endif</section>
            </div>
            @if ($lain->isNotEmpty())<section class="bagian"><div class="bagian-kepala"><h2>Lengkapi pesananmu</h2></div><div class="petak petak-5">@foreach ($lain as $b)<x-kartu :b="$b"/>@endforeach</div></section>@endif
        @endif
    </div>
</x-layout>
