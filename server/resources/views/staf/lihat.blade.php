@php($aksi = fn (string $a) => route('staf.ubah', [$p, $a]))
<x-layout-staf :judul="$p->nomor">
    <h1>{{ $p->nomor }}</h1><p class="sub">Dipesan {{ App\Support\Waktu::teks($p->created_at) }} · {{ $p->cod() ? 'Bayar di tempat' : 'Transfer bank' }}</p>
    <div class="kolom"><div class="tumpuk">
        <section class="kotak staf-aksi"><div class="kotak-kepala"><h2>Tindakan</h2><x-status :p="$p"/></div>
            @if ($p->status === 'menunggu_bayar')<p>Batas transfer {{ App\Support\Waktu::teks($p->batas_bayar) }}.@if ($p->bukti_ditolak) Bukti terakhir ditolak: “{{ $p->bukti_ditolak }}”.@endif</p>@endif
            @if ($p->status === 'dikirim' && $p->cod())<p>Tandai selesai setelah uang tunai {{ App\Support\Rupiah::teks($p->total) }} diterima dari kurir.</p>@endif
            @if ($p->status === 'batal')<p>{{ $p->alasan_batal ?? 'Batal sendiri karena lewat batas bayar.' }} Stoknya sudah kembali.</p>@if ($p->dibayar_pada && ! $p->cod())<p class="galat">Pembayarannya sudah diterima. Kembalikan {{ App\Support\Rupiah::teks($p->total) }} ke pembeli.</p>@endif @endif
            @if (in_array($p->status, ['menunggu_bayar', 'diperiksa']))<form method="post" action="{{ $aksi('terima') }}" data-sekali>@csrf<button class="tombol">Uang {{ App\Support\Rupiah::teks($p->total) }} sudah masuk</button></form>@endif
            @if ($p->status === 'diperiksa')<form method="post" action="{{ $aksi('tolak') }}" data-sekali>@csrf<div class="isian"><label for="tolak">Alasan bukti ditolak (dibaca pembeli)</label><input id="tolak" name="alasan" maxlength="200" required placeholder="Jumlahnya kurang Rp10.000"></div><button class="tombol tombol-garis">Tolak bukti</button></form>@endif
            @if ($p->status === 'diproses')<form method="post" action="{{ $aksi('kirim') }}" data-sekali>@csrf<div class="isian"><label for="resi">Nomor resi (boleh kosong kalau diantar sendiri)</label><input id="resi" name="resi" maxlength="60" autocomplete="off"></div><button class="tombol">Sudah diserahkan ke kurir</button></form>@endif
            @if ($p->status === 'dikirim')<form method="post" action="{{ $aksi('selesai') }}" data-sekali>@csrf<button class="tombol">Pesanan sudah sampai</button></form>@endif
            @if ($bisaBatal)<form method="post" action="{{ $aksi('batalkan') }}" data-sekali>@csrf<div class="isian"><label for="batal">Alasan dibatalkan (dibaca pembeli)</label><input id="batal" name="alasan" maxlength="200" required></div><button class="tombol tombol-bata">Batalkan pesanan</button><p class="redup">{{ $p->status === 'dikirim' ? 'Batalkan setelah barangnya kembali ke Pusat, karena stoknya langsung bertambah.' : 'Stoknya langsung kembali.' }}</p></form>@endif
        </section>
        @if ($p->bukti)<section class="kotak staf-bukti"><h2>Bukti transfer</h2><p class="sub">Dikirim {{ App\Support\Waktu::teks($p->bukti_dikirim_pada) }}</p><a href="{{ route('staf.bukti', $p) }}" target="_blank"><img src="{{ route('staf.bukti', $p) }}" alt="Bukti transfer dari {{ $p->nama }}"></a></section>@endif
        <x-pengiriman :p="$p"/></div><x-ringkasan :p="$p"/></div>
</x-layout-staf>
