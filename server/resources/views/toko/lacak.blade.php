@php
    $w = fn ($t) => $t ? App\Support\Waktu::teks($t) : null;
    $urut = ['menunggu_bayar' => 1, 'diperiksa' => 1, 'diproses' => 2, 'dikirim' => 3, 'selesai' => 5][$p->status] ?? 0;
    $bayar = match (true) {
        $p->status === 'menunggu_bayar' => ['Menunggu pembayaran', 'Transfer sebelum '.$w($p->batas_bayar)],
        $p->status === 'diperiksa' => ['Pembayaran diperiksa', 'Bukti dikirim '.$w($p->bukti_dikirim_pada).'. Paling lama 1 hari kerja'],
        default => ['Pembayaran diterima', $w($p->dibayar_pada)],
    };
    $langkah = [
        ['Pesanan dibuat', $w($p->created_at), 0],
        ...($p->cod() ? [] : [[...$bayar, 1]]),
        ['Disiapkan di Pusat', $urut < 2 ? 'Setelah pembayaran diterima' : null, 2],
        ['Dibawa kurir ke alamatmu', $p->dikirim_pada ? 'Berangkat dari Pusat '.$w($p->dikirim_pada) : 'Nomor resi muncul setelah pesanan dikirim', 3],
        ['Pesanan sampai', $p->selesai_pada ? $w($p->selesai_pada) : ($p->cod() ? 'Siapkan uang tunai '.App\Support\Rupiah::teks($p->total).' untuk kurir' : 'Periksa barang sebelum menerima paket'), 4],
    ];
    $judul = match ($p->status) { 'menunggu_bayar' => 'Menunggu pembayaranmu', 'diperiksa' => 'Pembayaran sedang diperiksa', 'diproses' => 'Pesananmu sedang disiapkan', 'dikirim' => 'Perkiraan sampai '.$p->perkiraanSampai(), 'selesai' => 'Pesanan sudah sampai', 'batal' => 'Pesanan dibatalkan' };
@endphp
<x-layout judul="Lacak pesanan" pribadi>
    <div class="lebar halaman"><h1>Lacak pesanan</h1><p class="sub">Nomor pesanan <b>{{ $p->nomor }}</b></p>
        <div class="kolom"><div class="tumpuk"><section class="kotak"><div class="kotak-kepala"><h2>{{ $judul }}</h2><x-status :p="$p"/></div>
            @if ($p->status === 'batal')
                <p>{{ $p->alasan_batal ? "Dibatalkan Pusat: {$p->alasan_batal}" : 'Pembayaran belum kami terima sampai batas waktunya.' }}</p>
                @if ($p->dibayar_pada && ! $p->cod())<p>Uang yang sudah kamu transfer dikembalikan. Hubungi Pusat untuk pengembaliannya.</p>@endif
                <div class="tombol-baris"><form method="post" action="{{ route('pesanan.lagi', $p->token) }}">@csrf<button class="tombol">Pesan lagi</button></form></div>
            @else
                @if ($p->status === 'menunggu_bayar')<p>@if ($p->bukti_ditolak)Bukti sebelumnya belum sesuai: “{{ $p->bukti_ditolak }}”. @endif Transfer sebelum {{ $w($p->batas_bayar) }} supaya pesananmu tidak dibatalkan.</p><div class="tombol-baris"><a class="tombol" href="{{ route('pesanan.bayar', $p->token) }}">Bayar sekarang</a><a class="tombol tombol-garis" href="{{ route('pesanan.bukti', $p->token) }}">Kirim bukti transfer</a></div>@endif
                @if ($p->status === 'diperiksa')<p>Pesananmu disiapkan setelah transfernya cocok. Kamu tidak perlu transfer lagi.</p>@endif
                <ol class="langkah">@foreach ($langkah as [$nama, $ket, $n])<li class="{{ $n < $urut ? 'lewat' : ($n === $urut ? 'kini' : '') }}" @if ($n === $urut) aria-current="step" @endif><span class="langkah-titik">@if ($n < $urut)<x-ikon nama="cek" ukuran="16"/>@endif</span><div><b>{{ $nama }}</b>@if ($n === $urut)<span class="lencana lencana-daun">Sekarang</span>@endif @if ($ket)<small>{{ $ket }}</small>@endif</div></li>@endforeach</ol>
            @endif</section><x-pengiriman :p="$p"/></div>
            <x-ringkasan :p="$p"><x-wa class="tombol tombol-garis" :pesan="'Halo, saya mau bertanya tentang pesanan '.$p->nomor">Chat Pusat di WhatsApp</x-wa><p class="redup">Ada barang kurang atau rusak? Hubungi Pusat dan sebutkan nomor pesanan.</p></x-ringkasan></div></div>
</x-layout>
