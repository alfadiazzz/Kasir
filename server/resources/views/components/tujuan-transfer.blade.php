@props(['p', 'rekening'])
<div class="tujuan"><div class="salin-baris"><div><small>Jumlah transfer</small><b class="besar">{{ App\Support\Rupiah::teks($p->total) }}</b></div><button type="button" class="salin" data-salin="{{ $p->total }}"><x-ikon nama="salin" ukuran="18"/><span>Salin</span></button></div>
    @forelse ($rekening as $r)<div class="salin-baris"><div><small>Nomor rekening {{ $r->bank }}</small><b class="besar">{{ $r->nomor }}</b><small>Atas nama {{ $r->atas_nama }}</small></div><button type="button" class="salin" data-salin="{{ $r->nomor }}"><x-ikon nama="salin" ukuran="18"/><span>Salin</span></button></div>
    @empty<p>Hubungi Pusat untuk nomor rekeningnya.</p>@endforelse</div>
