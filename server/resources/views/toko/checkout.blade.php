@php($kirim = old('pengiriman', 'reguler'))
@php($kirim = isset($ongkir[$kirim]) ? $kirim : 'reguler')
@php($metode = old('metode', $adaRekening ? 'transfer' : 'cod'))
<x-layout judul="Checkout" pribadi :kembali="[route('keranjang'), 'Kembali ke keranjang']">
    <form class="lebar halaman" method="post" action="{{ route('checkout.simpan') }}" data-checkout data-sekali>@csrf
        <input type="hidden" name="kunci" value="{{ $kunci }}"><input type="hidden" name="subtotal" value="{{ $subtotal }}">
        @foreach ($ongkir as $k => $n)<input type="hidden" name="ongkir[{{ $k }}]" value="{{ $n }}">@endforeach
        <h1>Checkout</h1>
        <div class="kolom"><div class="tumpuk">
            <section class="kotak"><h2>Alamat pengiriman</h2><div class="isian-petak">
                <x-isian nama="nama" label="Nama penerima" required maxlength="100" autocomplete="name"/>
                <x-isian nama="hp" label="Nomor HP" required type="tel" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="0812 3456 7890"/>
                <x-isian nama="alamat" label="Alamat lengkap" required maxlength="255" autocomplete="street-address" placeholder="Dusun, RT/RW, desa"/>
                <x-isian nama="kabupaten" label="Kabupaten atau kota" required maxlength="100" autocomplete="address-level2"/>
                <x-isian nama="kecamatan" label="Kecamatan" required maxlength="100" autocomplete="address-level3"/>
                <x-isian nama="kode_pos" label="Kode pos" required inputmode="numeric" pattern="[0-9]{5}" title="5 angka" maxlength="5" autocomplete="postal-code"/>
                <x-isian nama="catatan" label="Catatan untuk kurir (tidak wajib)" maxlength="255"/></div></section>
            <section class="kotak"><div class="kotak-kepala"><h2 id="j-kirim">Pengiriman</h2><p class="kotak-ket"><x-ikon nama="truk"/>Dikirim dari Pusat</p></div>
                <div role="radiogroup" aria-labelledby="j-kirim" class="pilihan-tumpuk">@foreach (App\Models\PesananOnline::PENGIRIMAN as $k => $x)<label class="pilihan pilihan-bulat"><input type="radio" name="pengiriman" value="{{ $k }}" data-ongkir="{{ $ongkir[$k] }}" data-nama="{{ $x['nama'] }}" @checked($kirim === $k)><span><b>{{ $x['nama'] }}</b><small>{{ $x['untuk'] }}, perkiraan {{ implode('–', $x['hari']) }} hari</small></span><b>{{ App\Support\Rupiah::teks($ongkir[$k]) }}</b></label>@endforeach</div></section>
            <section class="kotak"><h2 id="j-bayar">Pembayaran</h2><div role="radiogroup" aria-labelledby="j-bayar" class="pilihan-tumpuk">
                @if ($adaRekening)<label class="pilihan pilihan-bulat"><input type="radio" name="metode" value="transfer" @checked($metode === 'transfer')><span><b>Transfer bank</b><small>Nomor rekening tampil setelah pesanan dibuat</small></span></label>@endif
                <label class="pilihan pilihan-bulat"><input type="radio" name="metode" value="cod" @checked($metode === 'cod')><span><b>Bayar di tempat</b><small>Bayar tunai ke kurir saat pesanan sampai</small></span></label></div>@error('metode')<p class="galat">{{ $message }}</p>@enderror</section>
        </div>
        <section class="kotak ringkasan"><h2>Ringkasan pesanan</h2>
            <ul class="ringkas-barang">@foreach ($baris as $x)<li><img src="{{ $x->barang->gambar }}" alt="" width="56" height="56"><span><b>{{ $x->barang->nama }}</b><small>{{ $x->jumlah }} {{ $x->satuan->nama }} × {{ App\Support\Rupiah::teks($x->satuan->harga) }}</small></span><b>{{ App\Support\Rupiah::teks($x->subtotal) }}</b></li>@endforeach</ul>
            <dl class="rinci"><div><dt>Subtotal</dt><dd>{{ App\Support\Rupiah::teks($subtotal) }}</dd></div><div><dt>Ongkos kirim (<span data-nama-ongkir>{{ App\Models\PesananOnline::PENGIRIMAN[$kirim]['nama'] }}</span>)</dt><dd data-ongkir-teks>{{ App\Support\Rupiah::teks($ongkir[$kirim]) }}</dd></div>
                <div class="rinci-total" aria-live="polite"><dt>Total</dt><dd data-total-teks>{{ App\Support\Rupiah::teks($subtotal + $ongkir[$kirim]) }}</dd></div></dl>
            <button class="tombol">Buat pesanan</button><p class="redup">Pesanan diproses dan dikirim dari Pusat.</p></section></div>
    </form>
</x-layout>
