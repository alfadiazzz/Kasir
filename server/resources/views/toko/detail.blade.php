<x-layout :judul="$b->nama">
    <div class="lebar halaman">
        <nav class="remah" aria-label="Lokasi halaman"><a href="{{ route('toko') }}">Beranda</a> / <a href="{{ route('toko.daftar', ['kategori' => [$b->kategori]]) }}">{{ $b->kategori }}</a> / <span>{{ $b->nama }}</span></nav>
        <div class="detail">
            <div class="kotak detail-gambar"><img src="{{ $b->gambar }}" alt="Gambar kemasan {{ $b->nama }}" width="400" height="400"></div>
            <div class="detail-isi">
                <p class="detail-ket">{{ $b->kategori }}{{ $b->merek ? " · $b->merek" : '' }}</p>
                <h1>{{ $b->nama }}</h1>
                <p class="detail-harga"><b data-harga>{{ App\Support\Rupiah::teks($b->harga) }}</b> <span>per <span data-satuan>{{ $b->satuan[0]->nama }}</span></span></p>
                @if ($b->habis)
                    <p class="pesan pesan-bata"><x-ikon nama="silang"/>Stok habis. Tanyakan ke Pusat kapan datang lagi.</p>
                    <x-wa class="tombol tombol-garis" :pesan="'Halo, apakah '.$b->nama.' sudah ada lagi?'">Chat Pusat di WhatsApp</x-wa>
                @else
                    <form method="post" action="{{ route('keranjang.atur') }}" data-keranjang data-beli>@csrf
                        <input type="hidden" name="tambah" value="1">
                        @if ($b->satuan->count() > 1)
                            <fieldset class="satuan"><legend>Pilih satuan</legend>
                                @foreach ($b->satuan as $s)<label class="pilihan"><input type="radio" name="satuan_id" value="{{ $s->id }}" data-harga="{{ $s->harga }}" data-nama="{{ $s->nama }}" data-maks="{{ $s->maks }}" @checked($loop->first) @disabled($s->maks < 1)><span><b>{{ $s->label }}</b><small>{{ $s->maks < 1 ? 'Stok tidak cukup' : App\Support\Rupiah::teks($s->harga).($s->hemat ? ' · hemat '.App\Support\Rupiah::teks($s->hemat) : '') }}</small></span></label>@endforeach</fieldset>
                        @else
                            <input type="hidden" name="satuan_id" value="{{ $b->satuan[0]->id }}" data-harga="{{ $b->harga }}" data-maks="{{ $b->satuan[0]->maks }}">
                        @endif
                        <div class="beli"><label class="sr" for="jumlah">Jumlah</label>
                            <div class="jumlah"><button type="button" data-geser="-1" aria-label="Kurangi jumlah"><x-ikon nama="minus"/></button><input id="jumlah" name="jumlah" type="number" inputmode="numeric" value="1" min="1" max="{{ $b->satuan[0]->maks }}" required><button type="button" data-geser="1" aria-label="Tambah jumlah"><x-ikon nama="plus"/></button></div>
                            <button class="tombol">Tambah ke keranjang<span data-total></span></button></div>
                    </form>
                    <p id="di-keranjang" data-segar role="status">@php($n = $b->satuan->sum(fn ($s) => app(App\Services\Online\Keranjang::class)->jumlah($s->id)))@if ($n)<span class="pesan pesan-daun"><x-ikon nama="cek"/>Sudah ada di keranjang. <a href="{{ route('keranjang') }}">Lihat keranjang</a></span>@endif</p>
                @endif
                <h2>Pengiriman</h2>
                <dl class="tabel"><div><dt><x-ikon nama="gudang"/>Dikirim dari</dt><dd>Pusat @unless ($b->habis)<span class="lencana lencana-daun"><x-ikon nama="cek" ukuran="14"/>Tersedia</span>@endunless</dd></div>
                    <div><dt><x-ikon nama="truk"/>Ongkos kirim</dt><dd>Mulai {{ App\Support\Rupiah::teks($ongkir) }}</dd></div></dl>
                <h2>Rincian produk</h2>
                <dl class="tabel"><div><dt>Golongan</dt><dd>{{ $b->kategori }}</dd></div>@if ($b->merek)<div><dt>Merek</dt><dd>{{ $b->merek }}</dd></div>@endif @if ($b->bahan)<div><dt>Bahan aktif</dt><dd>{{ $b->bahan }}</dd></div>@endif</dl>
            </div>
            @if ($obat)<section class="kotak detail-aman"><h2>Pakai dengan aman</h2><ul class="daftar-cek"><li><x-ikon nama="cek"/>Ikuti dosis dan cara pakai pada label kemasan.</li><li><x-ikon nama="cek"/>Pakai masker dan sarung tangan saat menyemprot.</li><li><x-ikon nama="cek"/>Simpan jauh dari makanan dan jangkauan anak.</li></ul></section>@endif
        </div>
        @if ($lain->isNotEmpty())<section class="bagian"><div class="bagian-kepala"><h2>{{ $b->kategori }} lain</h2><a href="{{ route('toko.daftar', ['kategori' => [$b->kategori]]) }}">Lihat semua<x-ikon nama="kanan" ukuran="18"/></a></div><div class="petak petak-5">@foreach ($lain as $x)<x-kartu :b="$x"/>@endforeach</div></section>@endif
    </div>
</x-layout>
