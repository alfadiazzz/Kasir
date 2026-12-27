<x-layout-staf judul="Masuk">
    @if ($perangkat)
        <form class="kotak sempit" method="post" action="{{ route('staf.pin') }}">@csrf<h1>Pesanan online</h1><p>{{ $perangkat->nama }}</p><div class="isian"><label for="pin">PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="12" required autofocus></div><button class="tombol">Masuk</button></form>
    @else
        <form class="kotak sempit" method="post" action="{{ route('staf.daftarkan') }}">@csrf<h1>Daftarkan browser ini</h1><p>Di aplikasi Manajemen, buat perangkat baru: jenis Gudang di lokasi pusat untuk staf, atau jenis Manajemen untuk Owner dan Admin. Lalu isi kodenya di sini.</p><div class="isian"><label for="kode">Kode pendaftaran</label><input id="kode" name="kode" autocomplete="off" autocapitalize="characters" maxlength="20" required autofocus></div><button class="tombol">Daftarkan</button></form>
    @endif
</x-layout-staf>
