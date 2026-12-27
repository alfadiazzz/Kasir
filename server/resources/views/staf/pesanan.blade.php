<x-layout-staf judul="Pesanan online">
    <h1>Pesanan online</h1>
    @if ($petugas->semuaLokasi())<p class="sub">Selesai bulan ini: {{ $bulanIni->n }} pesanan, {{ App\Support\Rupiah::teks((int) $bulanIni->total) }} termasuk ongkos kirim. Belum masuk omzet di aplikasi Manajemen.</p>@endif
    <br><nav class="chip-baris" aria-label="Status pesanan">@foreach (App\Models\PesananOnline::STATUS as $k => [$label])<a class="chip {{ $k === $status ? 'chip-aktif' : '' }}" href="{{ route('staf.pesanan', ['status' => $k]) }}" @if ($k === $status) aria-current="page" @endif>{{ $label }} ({{ $jumlah[$k] ?? 0 }})</a>@endforeach</nav>
    <div class="staf-daftar">@forelse ($daftar as $p)
        <a class="staf-pesanan" href="{{ route('staf.lihat', $p) }}"><span><b>{{ $p->nomor }}</b><small>{{ App\Support\Waktu::teks($p->created_at) }}</small></span><span>{{ $p->nama }}, {{ $p->kecamatan }}<small>{{ $p->baris->count() }} barang · {{ $p->namaPengiriman() }} · {{ $p->cod() ? 'Bayar di tempat' : 'Transfer' }}</small></span><b>{{ App\Support\Rupiah::teks($p->total) }}</b><x-status :p="$p"/></a>
    @empty<p class="kotak">Tidak ada pesanan dengan status ini.</p>@endforelse</div>
    @if ($daftar->hasPages())<nav class="halaman-nomor" aria-label="Halaman">@if ($daftar->previousPageUrl())<a class="tombol tombol-garis" href="{{ $daftar->previousPageUrl() }}">Sebelumnya</a>@endif @if ($daftar->nextPageUrl())<a class="tombol tombol-garis" href="{{ $daftar->nextPageUrl() }}">Berikutnya</a>@endif</nav>@endif
</x-layout-staf>
