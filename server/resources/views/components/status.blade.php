@props(['p'])
@php([$label, $warna, $ikon] = App\Models\PesananOnline::STATUS[$p->status])
<span class="lencana lencana-{{ $warna }}"><x-ikon :nama="$ikon" ukuran="14"/>{{ $label }}</span>
