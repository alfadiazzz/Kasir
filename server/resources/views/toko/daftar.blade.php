@php($satu = count($pilih['kategori']) === 1 ? $pilih['kategori'][0] : null)
@php($tetap = array_filter(['cari' => $cari, 'urut' => $urut === 'laris' ? null : $urut]))
<x-layout :judul="$judul" :cari="$cari">
    <div class="lebar halaman">
        <nav class="remah" aria-label="Lokasi halaman"><a href="{{ route('toko') }}">Beranda</a> / <span>{{ $cari !== '' ? 'Hasil pencarian' : $judul }}</span></nav>
        @if ($cari !== '' && $laris->isNotEmpty())
            <section class="kotak kosong"><span class="kosong-ikon"><x-ikon nama="cari" ukuran="28"/></span><h1>“{{ $cari }}” tidak ditemukan</h1>
                <p>Coba kata yang lebih pendek, misalnya “urea” atau “benih”. Kalau tetap tidak ada, tanyakan ke Pusat.</p>
                <div class="tombol-baris"><a class="tombol" href="{{ route('toko.daftar') }}">Lihat semua produk</a><x-wa class="tombol tombol-garis" :pesan="'Halo, saya mencari '.$cari.'. Apakah ada?'">Chat Pusat di WhatsApp</x-wa></div></section>
            <section class="bagian"><div class="bagian-kepala"><h2>Paling sering dibeli</h2></div><div class="petak petak-5">@foreach ($laris as $b)<x-kartu :b="$b"/>@endforeach</div></section>
        @else
            <div class="daftar-kepala">
                <div><h1>{{ $judul }}</h1><p>{{ $hasil->count() }} produk</p></div>
                <nav class="chip-baris khusus-hp" aria-label="Kategori"><a class="chip {{ $pilih['kategori'] === [] ? 'chip-aktif' : '' }}" href="{{ route('toko.daftar', $tetap) }}">Semua</a>
                    @foreach (['Pupuk', 'Insektisida', 'Fungisida', 'Herbisida', 'Benih', 'Alat'] as $k)<a class="chip {{ $satu === $k ? 'chip-aktif' : '' }}" href="{{ route('toko.daftar', $tetap + ['kategori' => [$k]]) }}">{{ $k }}</a>@endforeach</nav>
                <div class="daftar-alat">
                    <a class="tombol-kotak khusus-hp" href="#saring"><x-ikon nama="saring" ukuran="18"/>Saring{{ $aktif ? " ($aktif)" : '' }}</a>
                    <details class="menu menu-urut"><summary class="tombol-kotak"><x-ikon class="khusus-hp" nama="urut" ukuran="18"/><span><span class="khusus-lebar">Urutkan: </span>{{ $pilihanUrut[$urut] }}</span><x-ikon class="khusus-lebar" nama="bawah" ukuran="18"/></summary>
                        <div class="menu-isi">@foreach ($pilihanUrut as $k => $label)<a href="{{ request()->fullUrlWithQuery(['urut' => $k]) }}" @if ($k === $urut) aria-current="true" @endif>{{ $label }}@if ($k === $urut)<x-ikon nama="cek" ukuran="18"/>@endif</a>@endforeach</div></details>
                </div>
            </div>
            <div class="daftar-isi">
                <form class="saring" id="saring" action="{{ route('toko.daftar') }}" data-saring>
                    <div class="saring-kepala khusus-hp"><b>Saring</b><a href="#isi" aria-label="Tutup saringan"><x-ikon nama="tutup" ukuran="24"/></a></div>
                    @foreach ($tetap as $k => $isi)<input type="hidden" name="{{ $k }}" value="{{ $isi }}">@endforeach
                    @foreach (['kategori' => 'Kategori', 'merek' => 'Merek'] as $jenis => $label)
                        @if ($hitung[$jenis]->isNotEmpty())<fieldset><legend>{{ $label }}</legend>
                            @foreach ($hitung[$jenis] as $k => $n)<label class="centang"><input type="checkbox" name="{{ $jenis }}[]" value="{{ $k }}" @checked(in_array((string) $k, $pilih[$jenis], true))><span>{{ $k }}</span><small>{{ $n }}</small></label>@endforeach</fieldset>@endif
                    @endforeach
                    <fieldset><legend>Harga</legend>@foreach ($pilihanHarga as $k => $label)@if (isset($hitung['harga'][$k]))<label class="centang"><input type="checkbox" name="harga[]" value="{{ $k }}" @checked(in_array($k, $pilih['harga'], true))><span>{{ $label }}</span><small>{{ $hitung['harga'][$k] }}</small></label>@endif @endforeach</fieldset>
                    <fieldset><legend>Stok</legend><label class="centang"><input type="checkbox" name="tersedia" value="1" @checked($pilih['stok'])><span>Tersedia saja</span><small>{{ $hitung['stok']['tersedia'] ?? 0 }}</small></label></fieldset>
                    <div class="saring-kaki"><button class="tombol">Tampilkan</button>@if ($aktif)<a class="tombol tombol-garis" href="{{ route('toko.daftar', $tetap) }}">Hapus saringan</a>@endif</div>
                </form>
                @if ($hasil->isEmpty())
                    <section class="kotak kosong"><h2>Tidak ada barang yang cocok</h2><p>Kurangi saringannya supaya lebih banyak barang tampil.</p><a class="tombol" href="{{ route('toko.daftar', $tetap) }}">Hapus saringan</a></section>
                @else
                    <div class="petak petak-4">@foreach ($hasil as $b)<x-kartu :b="$b"/>@endforeach</div>
                @endif
            </div>
        @endif
    </div>
</x-layout>
