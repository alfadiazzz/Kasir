@props(['pesan' => null])
@inject('pengaturan', 'App\Services\PengaturanService')
@php($nomor = preg_replace('/^0/', '62', App\Support\NomorHp::normalkan($pengaturan->get('online_whatsapp')) ?? ''))
<a {{ $attributes }} href="https://wa.me/{{ $nomor }}{{ $pesan ? '?text='.rawurlencode($pesan) : '' }}" target="_blank" rel="noopener">{{ $slot }}</a>
