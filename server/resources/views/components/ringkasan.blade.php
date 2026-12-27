@props(['p'])
<section class="kotak ringkasan">
    <h2>Ringkasan pesanan</h2>
    <ul class="ringkas-barang">
        @foreach ($p->baris as $b)
            <li><img src="{{ App\Services\Online\GambarProduk::untuk($b->produk) }}" alt="" width="56" height="56">
                <span><b>{{ $b->nama_produk }}</b><small>{{ $b->jumlah }} {{ $b->nama_satuan }} × {{ App\Support\Rupiah::teks($b->harga_satuan) }}</small></span>
                <b>{{ App\Support\Rupiah::teks($b->subtotal) }}</b></li>
        @endforeach
    </ul>
    <dl class="rinci"><div><dt>Subtotal</dt><dd>{{ App\Support\Rupiah::teks($p->subtotal) }}</dd></div>
        <div><dt>Ongkos kirim ({{ $p->namaPengiriman() }})</dt><dd>{{ App\Support\Rupiah::teks($p->ongkir) }}</dd></div>
        <div class="rinci-total"><dt>Total</dt><dd>{{ App\Support\Rupiah::teks($p->total) }}</dd></div></dl>
    {{ $slot }}
</section>
