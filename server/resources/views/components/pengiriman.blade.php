@props(['p'])
<section class="kotak">
    <h2>Pengiriman</h2>
    <div class="dua">
        <div><small>Alamat tujuan</small><b>{{ $p->nama }}</b><p>{{ $p->hp }}</p><p>{{ $p->alamat }}, {{ $p->kecamatan }}, {{ $p->kabupaten }} {{ $p->kode_pos }}</p>@if ($p->catatan)<p class="redup">Catatan: {{ $p->catatan }}</p>@endif</div>
        <div><small>Kurir</small><b>{{ $p->namaPengiriman() }}</b>
            <p>Dikirim dari Pusat{{ $p->status === 'menunggu_bayar' || $p->status === 'diperiksa' ? ' setelah pembayaran diterima' : '' }}</p>
            <p>Perkiraan sampai {{ $p->lamaKirim() }} setelah dikirim</p></div>
    </div>
    @if ($p->resi)<div class="salin-baris"><div><small>Nomor resi</small><b>{{ $p->resi }}</b></div><button type="button" class="salin" data-salin="{{ $p->resi }}"><x-ikon nama="salin" ukuran="18"/><span>Salin</span></button></div>@endif
</section>
