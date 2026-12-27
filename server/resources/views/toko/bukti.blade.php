<x-layout judul="Kirim bukti transfer" pribadi :kembali="[route('pesanan.bayar', $p->token), 'Kembali']">
    <div class="lebar halaman"><h1>Kirim bukti transfer</h1><p class="sub">Nomor pesanan <b>{{ $p->nomor }}</b></p>
        <div class="kolom"><section class="kotak"><div class="kotak-kepala"><h2>Foto bukti transfer</h2><x-status :p="$p"/></div><p>Kirim sebelum {{ App\Support\Waktu::teks($p->batas_bayar) }}.</p>
            <form method="post" enctype="multipart/form-data" action="{{ route('pesanan.bukti.kirim', $p->token) }}" data-bukti data-sekali>@csrf
                <label class="unggah"><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" required @error('foto') aria-invalid="true" aria-describedby="foto-galat" @enderror><img alt="" hidden><span><x-ikon nama="foto" ukuran="32"/><b data-nama-foto>Pilih foto</b><small>JPG, PNG, atau WebP, paling besar 8 MB</small></span></label>
                @error('foto')<p class="galat" id="foto-galat">{{ $message }}</p>@enderror
                <ol class="langkah-singkat"><li>Pastikan jumlahnya {{ App\Support\Rupiah::teks($p->total) }} dan nomor rekeningnya benar.</li><li>Pastikan foto tidak buram atau terpotong.</li></ol>
                <button class="tombol">Kirim bukti</button></form></section>
            <x-ringkasan :p="$p"/></div></div>
</x-layout>
