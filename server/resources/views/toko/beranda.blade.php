<x-layout>
    <section class="hero">
        <picture><source media="(max-width: 767px)" srcset="{{ asset('toko/gambar/hero-h.jpg') }}"><img class="hero-foto" src="{{ asset('toko/gambar/hero-d.jpg') }}" alt="Petani berjalan di sawah dengan gunung di belakangnya" fetchpriority="high"></picture>
        <div class="lebar"><div class="hero-teks">
            <h1>Pupuk, benih, dan obat tanaman untuk musim ini</h1>
            <p>Belanja dari rumah. Pesananmu dikirim dari Pusat sampai ke alamatmu.</p>
            <div class="hero-tombol"><a class="tombol tombol-putih" href="{{ route('toko.daftar') }}">Mulai belanja</a><a class="tombol tombol-garis-putih" href="{{ route('toko.daftar', ['kategori' => ['Pupuk']]) }}">Lihat pupuk</a></div>
        </div></div>
    </section>
    <div class="lebar">
        <nav class="petak-kategori" aria-label="Kategori barang">
            @foreach ([['Insektisida', 'Pengendali hama', 'botol-hijau'], ['Fungisida', 'Pengendali jamur', 'bungkus-krem'], ['Herbisida', 'Pengendali gulma', 'jerigen-merah'], ['Pupuk', 'Urea, NPK, KCl, ZA', 'pupuk-1kg-hijau'], ['Benih', 'Padi, jagung, cabai', 'benih-padi'], ['Alat', 'Sprayer dan pelindung', 'sprayer']] as [$k, $ket, $g])
                <a href="{{ route('toko.daftar', ['kategori' => [$k]]) }}"><span><b>{{ $k }}</b><small>{{ $ket }}</small></span><img src="{{ asset("toko/gambar/$g.svg") }}" alt="" width="96" height="96"></a>
            @endforeach
        </nav>
        <section class="bagian">
            <div class="bagian-kepala"><h2>Paling sering dibeli</h2><a href="{{ route('toko.daftar') }}">Lihat semua<x-ikon nama="kanan" ukuran="18"/></a></div>
            <nav class="chip-baris" aria-label="Lihat menurut kategori"><a class="chip chip-aktif" href="{{ route('toko.daftar') }}">Semua</a>
                @foreach (['Insektisida', 'Fungisida', 'Herbisida', 'Pupuk', 'Benih', 'Alat'] as $k)<a class="chip" href="{{ route('toko.daftar', ['kategori' => [$k]]) }}">{{ $k }}</a>@endforeach</nav>
            <div class="petak petak-5">@forelse ($laris as $b)<x-kartu :b="$b"/>@empty<p>Belum ada barang.</p>@endforelse</div>
        </section>
        @if ($curah->isNotEmpty())
            <section class="bagian">
                <div class="bagian-kepala"><div><h2>Pupuk kemasan 1 kg</h2><p>Isi 1 kg per bungkus, dikirim dari Pusat.</p></div></div>
                <div class="petak-pupuk">
                    @foreach ($curah as $b)
                        <article class="pupuk" id="p-{{ $b->id }}" data-segar>
                            <a href="{{ $b->url }}"><span>{{ $b->nama }}</span><b>{{ App\Support\Rupiah::teks($b->harga) }}</b><small>{{ $b->habis ? 'Stok habis' : 'per bungkus' }}</small></a>
                            <img src="{{ $b->gambar }}" alt="" width="180" height="180" loading="lazy">
                            @unless ($b->habis)<form method="post" action="{{ route('keranjang.atur') }}" data-keranjang>@csrf<input type="hidden" name="satuan_id" value="{{ $b->satuan[0]->id }}"><input type="hidden" name="tambah" value="1"><button class="pupuk-tambah" name="jumlah" value="1" aria-label="Tambah {{ $b->nama }} ke keranjang"><x-ikon nama="plus" ukuran="22"/></button></form>@endunless
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        @if ($alat->isNotEmpty())
            <section class="bagian">
                <div class="bagian-kepala"><h2>Alat semprot dan pelindung diri</h2><a href="{{ route('toko.daftar', ['kategori' => ['Alat']]) }}">Lihat semua alat<x-ikon nama="kanan" ukuran="18"/></a></div>
                <div class="petak petak-5">@foreach ($alat as $b)<x-kartu :b="$b" awalan="a"/>@endforeach</div>
            </section>
        @endif
        <section class="ajakan">
            <picture><source media="(max-width: 767px)" srcset="{{ asset('toko/gambar/banner-h.jpg') }}"><img src="{{ asset('toko/gambar/banner-d.jpg') }}" alt="Pembeli menerima paket dari kurir" loading="lazy"></picture>
            <div><h2>Pesan dari rumah,<br>kami kirim ke alamatmu</h2><p>Semua pesanan online diproses dan dikirim dari Pusat.</p>
                <ul><li><x-ikon nama="keranjang" ukuran="18"/>Pilih barang</li><li><x-ikon nama="lokasi" ukuran="18"/>Isi alamat</li><li><x-ikon nama="truk" ukuran="18"/>Pesanan dikirim</li></ul></div>
        </section>
    </div>
</x-layout>
