@php($habis = $p->status === 'batal')
@php($gagal = $p->status === 'menunggu_bayar' && $p->bukti_ditolak)
@php($judul = match (true) { $habis => 'Waktu bayar habis', (bool) $gagal => 'Pembayaran gagal', $p->status === 'diperiksa' => 'Bukti sudah terkirim', default => 'Pesanan berhasil dibuat' })
<x-layout :judul="$judul" pribadi :kembali="[route('toko'), 'Lanjut belanja']">
    <div class="lebar halaman">
        <div class="hasil"><span class="hasil-ikon {{ $habis || $gagal ? 'hasil-bata' : '' }}"><x-ikon :nama="$habis ? 'jam' : ($gagal ? 'seru' : 'cek')" ukuran="28"/></span><div><h1>{{ $judul }}</h1><p>Nomor pesanan <b>{{ $p->nomor }}</b></p></div></div>
        <div class="kolom"><div class="tumpuk">
            <section class="kotak">
                @if ($habis)
                    <div class="kotak-kepala"><h2>Pesanan dibatalkan</h2><x-status :p="$p"/></div><p>Pembayaran belum kami terima sampai {{ App\Support\Waktu::teks($p->batas_bayar) }}.</p>
                    <div class="tujuan"><small>Total pesanan</small><b class="besar">{{ App\Support\Rupiah::teks($p->total) }}</b></div>
                    <p>Barang tidak dikirim. Kalau masih butuh, kamu bisa memesan lagi.</p>
                    <div class="tombol-baris"><form method="post" action="{{ route('pesanan.lagi', $p->token) }}">@csrf<button class="tombol">Pesan lagi</button></form><x-wa class="tombol tombol-garis" :pesan="'Halo, saya mau bertanya tentang pesanan '.$p->nomor">Chat Pusat di WhatsApp</x-wa></div>
                    <p class="redup">Sudah telanjur transfer? Hubungi Pusat, lalu sebutkan nomor pesanan dan kirim bukti transfernya.</p>
                @elseif ($p->status === 'diperiksa')
                    <div class="kotak-kepala"><h2>Bukti sedang diperiksa</h2><x-status :p="$p"/></div><p>Pusat sedang mencocokkan transfermu dengan pesanan ini. Kamu tidak perlu transfer lagi.</p>
                    <div class="tujuan"><div><small>Jumlah transfer</small><b class="besar">{{ App\Support\Rupiah::teks($p->total) }}</b></div><div><small>Bukti dikirim</small><b>{{ App\Support\Waktu::teks($p->bukti_dikirim_pada) }}</b></div><div><small>Perkiraan selesai</small><b>Paling lama 1 hari kerja</b></div></div>
                    <div class="tombol-baris"><a class="tombol" href="{{ route('pesanan.lacak', $p->token) }}">Lacak pesanan</a><a class="tombol tombol-garis" href="{{ route('toko') }}">Lanjut belanja</a></div>
                    <p class="redup">Kalau buktinya belum sesuai, statusnya berubah di halaman ini dan kamu bisa mengirim ulang.</p>
                @elseif ($p->status === 'menunggu_bayar')
                    <div class="kotak-kepala"><h2>{{ $gagal ? 'Bukti transfer belum sesuai' : 'Selesaikan pembayaran' }}</h2><x-status :p="$p"/></div>
                    <p>@if ($gagal)Pusat menulis: “{{ $p->bukti_ditolak }}”. Kirim bukti yang benar sebelum {{ App\Support\Waktu::teks($p->batas_bayar) }}.@else Transfer sebelum {{ App\Support\Waktu::teks($p->batas_bayar) }}.@endif</p>
                    <x-tujuan-transfer :p="$p" :rekening="$rekening"/>
                    <div class="tombol-baris"><a class="tombol" href="{{ route('pesanan.bukti', $p->token) }}">{{ $gagal ? 'Kirim ulang bukti' : 'Kirim bukti transfer' }}</a>@if ($gagal)<x-wa class="tombol tombol-garis" :pesan="'Halo, saya mau bertanya tentang pembayaran pesanan '.$p->nomor">Chat Pusat di WhatsApp</x-wa>@else<a class="tombol tombol-garis" href="{{ route('pesanan.lacak', $p->token) }}">Lacak pesanan</a>@endif</div>
                    @if ($gagal)<p class="redup">Uang sudah terkirim? Jangan transfer lagi. Hubungi Pusat dan sebutkan nomor pesanan.</p>@endif
                @elseif ($p->cod())
                    <div class="kotak-kepala"><h2>Bayar saat pesanan sampai</h2><x-status :p="$p"/></div><p>Serahkan uang tunai ke kurir yang mengantar pesananmu.</p>
                    <div class="tujuan"><div><small>Uang tunai yang disiapkan</small><b class="besar">{{ App\Support\Rupiah::teks($p->total) }}</b></div><div><small>Perkiraan sampai</small><b>{{ $p->lamaKirim() }} setelah dikirim</b></div></div><p>Siapkan uang pas supaya kurir tidak perlu mencari kembalian.</p>
                    <div class="tombol-baris"><a class="tombol" href="{{ route('pesanan.lacak', $p->token) }}">Lacak pesanan</a><a class="tombol tombol-garis" href="{{ route('toko') }}">Lanjut belanja</a></div>
                @else
                    <div class="kotak-kepala"><h2>Pembayaran sudah diterima</h2><x-status :p="$p"/></div><p>Pesananmu sedang disiapkan di Pusat.</p><div class="tombol-baris"><a class="tombol" href="{{ route('pesanan.lacak', $p->token) }}">Lacak pesanan</a></div>
                @endif
            </section>
            @if (! $habis)<x-pengiriman :p="$p"/>@endif
        </div><x-ringkasan :p="$p"><p class="redup">Simpan nomor pesanan. Dengan nomor ini dan nomor HP kamu bisa melacak pesanan kapan saja.</p></x-ringkasan></div>
    </div>
</x-layout>
