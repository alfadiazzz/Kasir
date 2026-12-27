// Semua halaman tetap jalan tanpa berkas ini; di sini hanya supaya tidak memuat ulang satu halaman penuh.
document.documentElement.classList.add('js');
const rp = (n) => 'Rp' + String(n).replace(/\B(?=(\d{3})+$)/g, '.');

// Keranjang: kirim di belakang layar, lalu ganti hanya bagian yang bertanda data-segar.
// Dikirim satu per satu menurut urutan ketukan: isi keranjang ada di sesi, jadi kiriman bersamaan saling menimpa.
let antrean = Promise.resolve(), menunggu = 0, berturut = 0, gagal = 0;
const beliDikirim = new Set();
document.addEventListener('submit', (e) => {
    const f = e.target.closest('form');
    if (f.matches('[data-sekali]')) {
        if (f.dataset.terkirim) return e.preventDefault();
        f.dataset.terkirim = '1';
        return;
    }
    if (!f.matches('[data-keranjang]')) return;
    e.preventDefault();
    if (f.matches('[data-beli]')) { // ketuk dua kali di halaman barang tidak menambah dua kali
        if (beliDikirim.has(f)) return;
        beliDikirim.add(f);
    }
    const tombol = e.submitter, isi = new FormData(f, tombol), wadah = f.closest('[data-segar], .detail-isi'), baris = f.closest('li')?.id;
    f.setAttribute('aria-busy', 'true');
    menunggu++;
    berturut++;
    antrean = antrean.then(() => kirimKeranjang(f, tombol, isi, wadah, baris));
});

/** @returns {Promise<boolean>} false kalau ada yang gagal, supaya pembeli tetap di halaman ini dan membaca pesannya */
async function kirimKeranjang(f, tombol, isi, wadah, baris) {
    let galat = false;
    try {
        const r = await fetch(f.action, { method: 'POST', body: isi });
        if (!r.ok) throw r;
        const baru = new DOMParser().parseFromString(await r.text(), 'text/html');
        document.querySelectorAll('[data-segar]').forEach((el) => {
            const b = baru.getElementById(el.id);
            if (b && !b.isEqualNode(el)) el.replaceWith(b);
        });
        if (!tombol.isConnected && document.activeElement === document.body) { // tombolnya ikut terganti: kembalikan fokus ke tempat yang sama
            const w = (baris && document.getElementById(baris)) || document.getElementById(wadah.id);
            (w?.querySelector(`[data-peran="${tombol.dataset.peran || 'tambah'}"]:not(:disabled)`) || w?.querySelector('button:not(:disabled), a'))?.focus({ preventScroll: true });
        }
    } catch {
        galat = true;
        gagal++;
    }
    f.removeAttribute('aria-busy');
    beliDikirim.delete(f);
    if (--menunggu) return true;
    const sendiri = berturut === 1, adaGagal = gagal > 0;
    berturut = gagal = 0;
    if (!adaGagal) return true;
    if (sendiri && galat) {
        f.append(Object.assign(document.createElement('input'), { type: 'hidden', name: tombol.name, value: tombol.value }));
        f.submit(); // jaringan atau sesi bermasalah: biarkan browser menampilkan galatnya
        return false;
    }
    const p = Object.assign(document.createElement('p'), { className: 'pesan pesan-bata', textContent: 'Sebagian perubahan keranjang belum tersimpan. Muat ulang halaman ini, lalu periksa keranjangmu.' });
    const lebar = Object.assign(document.createElement('div'), { className: 'lebar' });
    lebar.append(p);
    document.getElementById('pemberitahuan').replaceChildren(lebar);
    scrollTo({ top: 0 });
    return false;
}

// Pindah halaman menunggu keranjang selesai dikirim, supaya ketukan terakhir tidak hilang.
document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!menunggu || !a || a.target || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    antrean.then((beres) => { if (beres) location.href = a.href; });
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
