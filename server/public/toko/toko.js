// Semua halaman tetap jalan tanpa berkas ini; di sini hanya supaya tidak memuat ulang satu halaman penuh.
document.documentElement.classList.add('js');
const rp = (n) => 'Rp' + String(n).replace(/\B(?=(\d{3})+$)/g, '.');

// Keranjang: kirim di belakang layar, lalu ganti hanya bagian yang bertanda data-segar.
let sibuk = false;
document.addEventListener('submit', async (e) => {
    const f = e.target.closest('form');
    if (f.matches('[data-sekali]')) {
        if (f.dataset.terkirim) return e.preventDefault();
        f.dataset.terkirim = '1';
        return;
    }
    if (!f.matches('[data-keranjang]')) return;
    e.preventDefault();
    if (sibuk) return;
    sibuk = true;
    const tombol = e.submitter, wadah = f.closest('[data-segar], .detail-isi'), baris = f.closest('li')?.id;
    try {
        const r = await fetch(f.action, { method: 'POST', body: new FormData(f, tombol) });
        if (!r.ok) throw r;
        const baru = new DOMParser().parseFromString(await r.text(), 'text/html');
        document.querySelectorAll('[data-segar]').forEach((el) => {
            const b = baru.getElementById(el.id);
            if (b && !b.isEqualNode(el)) el.replaceWith(b);
        });
        if (!tombol.isConnected) { // tombolnya ikut terganti: kembalikan fokus ke tempat yang sama
            const w = (baris && document.getElementById(baris)) || document.getElementById(wadah.id);
            (w?.querySelector(`[data-peran="${tombol.dataset.peran || 'tambah'}"]:not(:disabled)`) || w?.querySelector('button:not(:disabled), a'))?.focus({ preventScroll: true });
        }
    } catch {
        f.append(Object.assign(document.createElement('input'), { type: 'hidden', name: tombol.name, value: tombol.value }));
        f.submit(); // jaringan atau sesi bermasalah: biarkan browser menampilkan galatnya
    } finally {
        sibuk = false;
    }
});
// Halaman yang dibuka lagi lewat tombol Kembali: boleh dikirim lagi.
addEventListener('pageshow', () => document.querySelectorAll('[data-terkirim]').forEach((f) => delete f.dataset.terkirim));

// Saringan langsung berlaku di layar lebar; di HP menunggu tombol Tampilkan.
document.querySelector('[data-saring]')?.addEventListener('change', (e) => {
    if (matchMedia('(min-width: 1024px)').matches) e.currentTarget.requestSubmit();
});

// Menu: tutup dengan klik di luar atau Escape.
document.addEventListener('click', (e) => document.querySelectorAll('details.menu[open]').forEach((d) => d.contains(e.target) || (d.open = false)));
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('details.menu[open]').forEach((d) => { d.open = false; d.querySelector('summary').focus(); });
    if (location.hash === '#saring') location.hash = 'isi';
});

// Detail produk: satuan, jumlah, dan total di tombol.
const beli = document.querySelector('[data-beli]');
if (beli) {
    const jumlah = beli.elements.jumlah;
    const hitung = () => {
        const s = beli.querySelector('[name=satuan_id]:checked') || beli.querySelector('[name=satuan_id]');
        jumlah.max = s.dataset.maks;
        if (+jumlah.value > +s.dataset.maks) jumlah.value = s.dataset.maks;
        document.querySelector('.detail-harga [data-harga]').textContent = rp(s.dataset.harga);
        if (s.dataset.nama) document.querySelector('[data-satuan]').textContent = s.dataset.nama;
        beli.querySelector('[data-total]').textContent = +jumlah.value > 0 ? ' · ' + rp(jumlah.value * s.dataset.harga) : '';
    };
    beli.addEventListener('input', hitung);
    beli.addEventListener('click', (e) => {
        const g = e.target.closest('[data-geser]');
        if (!g) return;
        jumlah.value = Math.max(1, Math.min(+jumlah.max, +jumlah.value + +g.dataset.geser));
        hitung();
    });
    hitung();
}

// Checkout: total mengikuti pilihan pengiriman.
const co = document.querySelector('[data-checkout]');
co?.addEventListener('change', () => {
    const k = co.querySelector('[name=pengiriman]:checked');
    co.querySelector('[data-nama-ongkir]').textContent = k.dataset.nama;
    co.querySelector('[data-ongkir-teks]').textContent = rp(k.dataset.ongkir);
    co.querySelector('[data-total-teks]').textContent = rp(+co.elements.subtotal.value + +k.dataset.ongkir);
});

// Bukti transfer: tampilkan foto yang dipilih.
document.querySelector('[data-bukti] input[type=file]')?.addEventListener('change', (e) => {
    const f = e.target.files[0], g = document.querySelector('.unggah img');
    g.hidden = !f;
    if (f) g.src = URL.createObjectURL(f);
    document.querySelector('[data-nama-foto]').textContent = f ? f.name : 'Pilih foto';
});

function salin(teks) {
    if (navigator.clipboard) return navigator.clipboard.writeText(teks);
    // navigator.clipboard hanya ada di localhost dan https, tidak di alamat Wi-Fi.
    const kotak = document.createElement('textarea');
    kotak.value = teks;
    kotak.readOnly = true;
    kotak.style.position = 'fixed';
    document.body.append(kotak);
    kotak.select();
    const berhasil = document.execCommand('copy');
    kotak.remove();
    if (!berhasil) throw new Error('gagal menyalin');
}

document.addEventListener('click', async (e) => {
    const t = e.target.closest('[data-salin]');
    if (!t) return;
    const label = t.querySelector('span');
    try { await salin(t.dataset.salin); label.textContent = 'Tersalin'; } catch { label.textContent = 'Salin manual'; }
    setTimeout(() => { label.textContent = 'Salin'; }, 2000);
});
