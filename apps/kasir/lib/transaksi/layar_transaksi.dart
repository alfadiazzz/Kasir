import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../data/katalog_lokal.dart';
import 'antrean_kirim.dart';
import 'dialog_bayar.dart';
import 'dialog_lain.dart';
import 'dialog_pelanggan.dart';
import 'jumlah.dart';
import 'keranjang.dart';
import 'state.dart';

/// Layar Transaksi (desain §3.1–3.3): scan, saran, keranjang, pelanggan, bayar, tahan.
class LayarTransaksi extends ConsumerStatefulWidget {
  const LayarTransaksi({super.key, this.saatBukaKas, this.edHari, this.sinkronDetik});

  /// Dipanggil dari tombol "Buka kas" saat kas belum dibuka (pindah ke menu Kas).
  final VoidCallback? saatBukaKas;
  /// Bila null, diambil dari pengaturan server (ed_peringatan_kasir_hari / katalog_sinkron_detik).
  final int? edHari;
  final int? sinkronDetik;

  @override
  ConsumerState<LayarTransaksi> createState() => _LayarTransaksiState();
}

class _LayarTransaksiState extends ConsumerState<LayarTransaksi> {
  final _scan = TextEditingController();
  final _fokusScan = FocusNode(debugLabel: 'scan');
  final _fokusLayar = FocusNode(debugLabel: 'layar-transaksi');
  Timer? _timer;
  List<ProdukKatalog> _saran = const [];
  var _saranAktif = 0;
  var _aktif = 0; // baris keranjang aktif
  String? _pesanScan;
  var _sedangBayar = false;

  @override
  void initState() {
    super.initState();
    _mulai();
  }

  Future<void> _mulai() async {
    final sinkron = ref.read(sinkronProvider);
    final antrean = ref.read(antreanProvider);
    await sinkron.muatDariDisk();
    await antrean.muat();
    antrean.mulaiBerkala();
    ref.invalidate(keranjangProvider);
    final p = await ref.read(pengaturanServerProvider.future);
    await _sinkron();
    if (!mounted) return;
    final detik = widget.sinkronDetik ?? int.tryParse(p['katalog_sinkron_detik'] ?? '') ?? 60;
    _timer = Timer.periodic(Duration(seconds: detik), (_) => _sinkron());
  }

  Future<void> _sinkron() async {
    try {
      await ref.read(sinkronProvider).jalankan();
      if (mounted) setState(() {});
    } on GalatApi {
      // Offline: pakai katalog tersimpan. Bilah koneksi sudah memberi tahu kasir.
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    _scan.dispose();
    _fokusScan.dispose();
    _fokusLayar.dispose();
    super.dispose();
  }

  KatalogLokal get _katalog => ref.read(katalogProvider);
  Keranjang get _k => ref.read(keranjangProvider);
  void _ubah(void Function(Keranjang k) f) => ref.read(keranjangProvider.notifier).ubah(f);

  void _fokusKeScan() => _fokusScan.requestFocus();

  Future<void> _tambah(ProdukKatalog p, SatuanKatalog s) async {
    var m = 1000;
    if (p.dijualCurah) {
      final j = await dialogJumlah(context, nama: p.nama, satuan: s.nama);
      if (j == null) {
        _fokusKeScan();
        return;
      }
      m = milli(j);
    }
    _ubah((k) => k.tambah(p, s, milli: m));
    setState(() {
      _aktif = _k.baris.indexWhere((b) => b.satuan.id == s.id);
      _saran = const [];
      _pesanScan = null;
    });
    _scan.clear();
    bunyi(ref, berhasil: true);
    _fokusKeScan();
  }

  Future<void> _kirimScan(String teks) async {
    final t = teks.trim();
    if (t.isEmpty) return;
    if (_saran.isNotEmpty && _saranAktif < _saran.length && _katalog.cariBarcode(t) == null) {
      final p = _saran[_saranAktif];
      return _tambah(p, p.satuan.firstWhere((s) => s.adalahDasar, orElse: () => p.satuan.first));
    }
    final h = _katalog.cariBarcode(t);
    if (h != null) return _tambah(h.produk, h.satuan);
    bunyi(ref, berhasil: false);
    setState(() => _pesanScan = 'Barcode "$t" tidak dikenal.');
    _scan.clear();
  }

  void _ketik(String t) {
    final h = _katalog.cariNama(t);
    setState(() {
      _saran = h;
      _saranAktif = 0;
      _pesanScan = null;
    });
  }

  Future<void> _pilihPelanggan() async {
    final api = ref.read(apiKasirProvider);
    final h = await DialogCariPelanggan.tampil(context, api);
    if (h != null) _ubah((k) => k.gantiPelanggan(h.pelanggan));
    _fokusKeScan();
  }

  Future<void> _pelangganBaru() async {
    final p = await DialogPelangganBaru.tampil(context, ref.read(apiKasirProvider));
    if (p != null) _ubah((k) => k.gantiPelanggan(p));
    _fokusKeScan();
  }

  Future<void> _tahan() async {
    if (_k.kosong) return;
    final k = _k;
    await ref.read(tahananProvider.notifier).tambah(Tahanan(
          nama: '${k.pelanggan?.nama ?? 'Umum'} · ${k.baris.first.produk.nama}${k.baris.length > 1 ? ' +${k.baris.length - 1}' : ''}',
          waktu: DateTime.now(),
          keranjang: k.keJson(),
        ));
    _ubah((k) => k..kosongkan()..pelanggan = null);
    if (mounted) tampilkanToast(context, 'Transaksi ditahan. Shift+F6 untuk membukanya.');
  }

  Future<void> _bukaTahanan() async {
    final daftar = ref.read(tahananProvider);
    final t = await dialogTahanan(context, daftar);
    if (t == null || !mounted) return _fokusKeScan();
    if (!_k.kosong) {
      tampilkanToast(context, 'Tahan atau kosongkan keranjang dulu (F6).', galat: true);
      return;
    }
    final j = t.keranjang;
    final k = Keranjang.dariJson(j, pelanggan: Keranjang.pelangganDariJson(j), cariSatuan: (id) {
      final h = _katalog.cariSatuan(id);
      return h == null ? null : (h.produk, h.satuan);
    });
    ref.read(keranjangProvider.notifier).ganti(k);
    await ref.read(tahananProvider.notifier).hapus(t);
    _fokusKeScan();
  }

  Future<void> _cetakUlang() async {
    final t = ref.read(transaksiTerakhirProvider);
    if (t == null) {
      tampilkanToast(context, 'Belum ada transaksi untuk dicetak ulang.', galat: true);
      return;
    }
    try {
      final baru = await ref.read(apiKasirProvider).cetakUlang(t.id);
      await ref.read(layananStrukProvider).cetak(baru, ulang: true);
      if (mounted) tampilkanToast(context, 'Struk ${baru.nomor} dicetak ulang.');
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  Future<void> _hapusAktif() async {
    if (_k.kosong) return;
    final b = _k.baris[_aktif.clamp(0, _k.baris.length - 1)];
    if (await konfirmasi(context, 'Hapus ${b.produk.nama}?', ya: 'Hapus')) {
      _ubah((k) => k.hapus(_aktif.clamp(0, k.baris.length - 1)));
      setState(() => _aktif = 0);
    }
    _fokusKeScan();
  }

  Future<void> _kosongkan() async {
    if (_k.kosong) return;
    if (await konfirmasi(context, 'Kosongkan keranjang?', ya: 'Kosongkan')) _ubah((k) => k..kosongkan()..pelanggan = null);
    _fokusKeScan();
  }

  Future<void> _bayar() async {
    if (_k.kosong || _sedangBayar) return;
    _sedangBayar = true;
    try {
      final api = ref.read(apiKasirProvider);
      var rekening = <Rekening>[];
      try {
        rekening = (await api.daftarRekening()).where((r) => r.aktif).toList();
      } on GalatApi {
        // Offline: hanya tunai yang bisa dipilih.
      }
      if (!mounted) return;
      final cepat = (ref.read(pengaturanServerProvider).value?['kas_tombol_cepat'] ?? '').split(';').map(int.tryParse).whereType<int>().toList();
      final r = await DialogBayar.tampil(context, total: _k.total, rekening: rekening, tombolCepat: cepat.isEmpty ? tombolCepatBawaan : cepat, pelanggan: _k.pelanggan, api: api);
      if (r == null || !mounted) return;
      final k = _k;
      final item = ItemKirim(
        kunci: KlienApi.kunciBaru(),
        isi: {'pelanggan_id': k.pelanggan?.id, 'baris': k.keJsonBaris(), 'pembayaran': r.keJson(), ...r.keJsonBon()},
        keranjang: k.keJson(),
      );
      final hasil = await ref.read(antreanProvider).kirimSekarang(item);
      if (!mounted) return;
      switch (hasil) {
        case HasilAntrean.tersimpan:
        case HasilAntrean.menunggu:
          _ubah((k) => k..kosongkan()..pelanggan = null);
          setState(() => _aktif = 0);
          if (hasil == HasilAntrean.menunggu) tampilkanToast(context, 'Menunggu koneksi… transaksi dikirim otomatis. Struk tercetak setelah tersimpan.');
        case HasilAntrean.ditolak:
          break; // saatDitolak sudah memberi tahu; keranjang dikembalikan lewat tahanan
      }
    } finally {
      _sedangBayar = false;
      if (mounted) _fokusKeScan();
    }
  }

  KeyEventResult _tombol(FocusNode _, KeyEvent e) {
    if (e is! KeyDownEvent) return KeyEventResult.ignored;
    final key = e.logicalKey;
    final shift = HardwareKeyboard.instance.isShiftPressed;
    final ctrl = HardwareKeyboard.instance.isControlPressed;
    if (key == LogicalKeyboardKey.f2) {
      _fokusKeScan();
    } else if (key == LogicalKeyboardKey.f3) {
      if (!_k.kosong) _ubah((k) => k.gantiSatuan(_aktif.clamp(0, k.baris.length - 1)));
    } else if (key == LogicalKeyboardKey.f4) {
      _pilihPelanggan();
    } else if (key == LogicalKeyboardKey.f5) {
      _pelangganBaru();
    } else if (key == LogicalKeyboardKey.f6) {
      shift ? _bukaTahanan() : _tahan();
    } else if (key == LogicalKeyboardKey.f8) {
      _cetakUlang();
    } else if (key == LogicalKeyboardKey.f12) {
      _bayar();
    } else if (key == LogicalKeyboardKey.delete && ctrl) {
      _kosongkan();
    } else if (key == LogicalKeyboardKey.escape) {
      if (_saran.isNotEmpty) {
        setState(() => _saran = const []);
      } else {
        _hapusAktif();
      }
    } else if (key == LogicalKeyboardKey.arrowDown || key == LogicalKeyboardKey.arrowUp) {
      final turun = key == LogicalKeyboardKey.arrowDown;
      setState(() {
        if (_saran.isNotEmpty) {
          _saranAktif = (_saranAktif + (turun ? 1 : -1)).clamp(0, _saran.length - 1);
        } else if (!_k.kosong) {
          _aktif = (_aktif + (turun ? 1 : -1)).clamp(0, _k.baris.length - 1);
        }
      });
    } else if (_scan.text.isEmpty && !_k.kosong && (key == LogicalKeyboardKey.add || key == LogicalKeyboardKey.numpadAdd)) {
      _ubah((k) => k.geser(_aktif.clamp(0, k.baris.length - 1), 1000));
    } else if (_scan.text.isEmpty && !_k.kosong && (key == LogicalKeyboardKey.minus || key == LogicalKeyboardKey.numpadSubtract)) {
      _ubah((k) => k.geser(_aktif.clamp(0, k.baris.length - 1), -1000));
      setState(() => _aktif = _aktif.clamp(0, (_k.baris.length - 1).clamp(0, 1 << 20)));
    } else {
      return KeyEventResult.ignored;
    }
    return KeyEventResult.handled;
  }

  @override
  Widget build(BuildContext context) {
    final kas = ref.watch(kasProvider);
    final k = ref.watch(keranjangProvider);
    ref.listen(kejadianProvider, (_, e) {
      if (e != null && mounted) {
        tampilkanToast(context, e.pesan, galat: e.galat);
        setState(() {}); // jumlah antrean berubah
      }
    });
    final aktifTerbuka = kas.value?.aktif?.status == 'buka'; // B4: sesi hari ini yang sudah ditutup bukan kas terbuka
    if (kas.hasValue && !aktifTerbuka) {
      // K-209: kas hari ini yang sudah ditutup tidak bisa dibuka lagi, jadi jangan tawarkan tombol Buka kas.
      if (kas.value!.aktif != null) return const StatusKosong(pesan: 'Kas hari ini sudah ditutup.');
      final lama = kas.value!.belumDitutup;
      return StatusKosong(
        pesan: lama != null ? 'Kas tanggal ${lama.tanggal} belum ditutup. Tutup dulu sebelum membuka kas hari ini.' : 'Buka kas dulu sebelum berjualan.',
        aksi: widget.saatBukaKas,
        labelAksi: lama != null ? 'Ke menu Kas' : 'Buka kas',
      );
    }
    return Focus(
      focusNode: _fokusLayar,
      onKeyEvent: _tombol,
      child: Row(children: [
        Expanded(child: _kiri(k)),
        SizedBox(width: 380, child: _kanan(k)),
      ]),
    );
  }

  Widget _kiri(Keranjang k) {
    final hariIni = DateTime.now();
    final edHari = widget.edHari ?? int.tryParse(ref.watch(pengaturanServerProvider).value?['ed_peringatan_kasir_hari'] ?? '') ?? 30;
    const gayaKepala = TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600);
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: const EdgeInsets.all(16),
        child: TextField(
          controller: _scan,
          focusNode: _fokusScan,
          autofocus: true,
          decoration: InputDecoration(
            prefixIcon: const Icon(LucideIcons.scanBarcode, color: WarnaTani.daun700),
            hintText: 'Scan barcode atau ketik nama produk…',
            suffixIcon: const Padding(padding: EdgeInsets.only(right: 10), child: LencanaPintasan('F2')),
            suffixIconConstraints: const BoxConstraints(minWidth: 0, minHeight: 0),
            errorText: _pesanScan,
          ),
          onChanged: _ketik,
          onSubmitted: _kirimScan,
        ),
      ),
      if (_saran.isNotEmpty) _daftarSaran(k),
      Expanded(
        child: Container(
          margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          decoration: BoxDecoration(
            color: WarnaTani.putih,
            borderRadius: BorderRadius.circular(UkuranTani.radiusKartu),
            border: Border.all(color: WarnaTani.arang300),
          ),
          clipBehavior: Clip.antiAlias,
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              decoration: const BoxDecoration(
                color: WarnaTani.krem50,
                border: Border(bottom: BorderSide(color: WarnaTani.arang300)),
              ),
              child: const Row(children: [
                SizedBox(width: 28, child: Text('#', style: gayaKepala)),
                Expanded(child: Text('Produk', style: gayaKepala)),
                SizedBox(width: 70, child: Text('Satuan', style: gayaKepala)),
                SizedBox(width: 70, child: Text('Qty', textAlign: TextAlign.right, style: gayaKepala)),
                SizedBox(width: 100, child: Text('Harga', textAlign: TextAlign.right, style: gayaKepala)),
                SizedBox(width: 110, child: Text('Subtotal', textAlign: TextAlign.right, style: gayaKepala)),
              ]),
            ),
            Expanded(
              child: k.kosong
                  ? const Center(child: Text('Keranjang kosong. Scan barang untuk mulai.', style: TextStyle(color: WarnaTani.arang600)))
                  : ListView.builder(
                      itemCount: k.baris.length,
                      itemBuilder: (c, i) => _BarisView(
                        key: ValueKey('baris-${k.baris[i].satuan.id}-${k.baris[i].harga}'),
                        nomor: i + 1,
                        baris: k.baris[i],
                        aktif: i == _aktif,
                        peringatan: k.peringatan(i, hariIni: hariIni, edHari: edHari),
                        saatTap: () => setState(() => _aktif = i),
                      ),
                    ),
            ),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              decoration: const BoxDecoration(
                color: WarnaTani.krem50,
                border: Border(top: BorderSide(color: WarnaTani.arang300)),
              ),
              child: const Text(
                '↑↓ pindah baris · +/− jumlah · F3 ganti satuan · Esc hapus baris · Ctrl+Del kosongkan',
                style: TextStyle(color: WarnaTani.arang600, fontSize: 12),
              ),
            ),
          ]),
        ),
      ),
    ]);
  }

  Widget _daftarSaran(Keranjang k) => Container(
        margin: const EdgeInsets.symmetric(horizontal: 16),
        decoration: BoxDecoration(color: WarnaTani.putih, border: Border.all(color: WarnaTani.arang300), borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
        child: Column(children: [
          for (var i = 0; i < _saran.length; i++)
            InkWell(
              onTap: () => _tambah(_saran[i], _saran[i].satuan.firstWhere((s) => s.adalahDasar, orElse: () => _saran[i].satuan.first)),
              child: Container(
                color: i == _saranAktif ? WarnaTani.daun100 : null,
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                child: Row(children: [
                  Expanded(child: Text(_saran[i].nama, style: const TextStyle(fontWeight: FontWeight.w600))),
                  Text(_saran[i].satuan.firstWhere((s) => s.adalahDasar, orElse: () => _saran[i].satuan.first).nama),
                  const SizedBox(width: 16),
                  Text(FormatTani.rupiah((_saran[i].satuan.firstWhere((s) => s.adalahDasar, orElse: () => _saran[i].satuan.first).harga[k.tingkat] ?? _saran[i].satuan.first.harga['eceran']!).harga)),
                  const SizedBox(width: 16),
                  Text(_saran[i].adaJatahCabang ? 'bisa dijual ${FormatTani.jumlah(_saran[i].bisaDijual)}' : 'stok ${FormatTani.jumlah(_saran[i].stok)}', style: const TextStyle(color: WarnaTani.arang600)),
                ]),
              ),
            ),
        ]),
      );

  /// Sisa bon / batas / poin pelanggan (prd §7.6). Lewat batas: warna gabah + ikon, bukan warna saja.
  Widget _infoBon(Pelanggan p) {
    final lewat = p.lewatBatas;
    return Container(
      key: const Key('info-bon'),
      margin: const EdgeInsets.only(top: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: lewat ? WarnaTani.gabah100 : WarnaTani.krem50,
        borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
        border: Border.all(color: lewat ? WarnaTani.gabah500 : WarnaTani.arang300),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          if (lewat) const Padding(padding: EdgeInsets.only(right: 6), child: Icon(LucideIcons.triangleAlert, size: 16)),
          Expanded(child: Text('Sisa bon ${FormatTani.rupiah(p.sisaBon)}', style: const TextStyle(fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka))),
          Text('Batas ${FormatTani.rupiah(p.batasBon)}', style: const TextStyle(color: WarnaTani.arang600, fontFeatures: TemaTani.angka)),
        ]),
        if (lewat) const Text('Melewati batas bon', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
        const SizedBox(height: 2),
        Text('Poin ${FormatTani.ribuan(p.saldoPoin)}', style: const TextStyle(color: WarnaTani.arang600, fontFeatures: TemaTani.angka)),
      ]),
    );
  }

  Widget _kanan(Keranjang k) {
    final p = k.pelanggan;
    final menunggu = ref.watch(antreanProvider).menunggu;
    return Container(
      decoration: const BoxDecoration(
        color: WarnaTani.putih,
        border: Border(left: BorderSide(color: WarnaTani.arang300)),
      ),
      padding: const EdgeInsets.all(16),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        const Row(children: [
          Text('PELANGGAN', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600, letterSpacing: 0.4)),
          Spacer(),
          LencanaPintasan('F4'),
        ]),
        const SizedBox(height: 6),
        InkWell(
          onTap: _pilihPelanggan,
          borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: WarnaTani.krem50,
              borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
              border: Border.all(color: WarnaTani.arang300),
            ),
            child: Row(children: [
              Expanded(
                child: Text(p?.nama ?? 'Umum', style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis),
              ),
              const SizedBox(width: 8),
              BadgeStatus(
                '${labelTingkat(k.tingkat)} ▾',
                jenis: k.tingkat == 'eceran' ? JenisStatus.sukses : JenisStatus.aksen,
              ),
            ]),
          ),
        ),
        if (p != null) _infoBon(p),
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton(onPressed: _pelangganBaru, child: const Text('Pelanggan baru  F5')),
        ),
        const Divider(),
        Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          const Text('Barang', style: TextStyle(color: WarnaTani.arang600)),
          Text('${k.jumlahItem} item', style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: TemaTani.angka)),
        ]),
        const SizedBox(height: 6),
        Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          const Text('Subtotal', style: TextStyle(color: WarnaTani.arang600)),
          Text(FormatTani.rupiah(k.total), style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: TemaTani.angka)),
        ]),
        const SizedBox(height: 12),
        const Text('TOTAL', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600, letterSpacing: 0.4)),
        AngkaBesar(FormatTani.rupiah(k.total), ukuran: 46),
        const Spacer(),
        if (menunggu > 0)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: BadgeStatus('$menunggu tertunda (offline)', jenis: JenisStatus.peringatan),
          ),
        OutlinedButton(onPressed: k.kosong ? null : _tahan, child: const Text('Tahan  F6')),
        const SizedBox(height: 8),
        SizedBox(
          height: UkuranTani.tombolBayar,
          child: FilledButton(onPressed: k.kosong ? null : _bayar, child: const Text('BAYAR  F12', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700))),
        ),
      ]),
    );
  }
}

class _BarisView extends StatefulWidget {
  const _BarisView({super.key, required this.nomor, required this.baris, required this.aktif, required this.peringatan, required this.saatTap});

  final int nomor;
  final BarisKeranjang baris;
  final bool aktif;
  final String? peringatan;
  final VoidCallback saatTap;

  @override
  State<_BarisView> createState() => _BarisViewState();
}

class _BarisViewState extends State<_BarisView> {
  var _kedip = false;

  @override
  void initState() {
    super.initState();
    if (widget.baris.berubah) {
      _kedip = true;
      Future<void>.delayed(const Duration(milliseconds: 900), () {
        widget.baris.berubah = false;
        if (mounted) setState(() => _kedip = false);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final b = widget.baris;
    return InkWell(
      onTap: widget.saatTap,
      child: Container(
        constraints: const BoxConstraints(minHeight: 56),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        decoration: BoxDecoration(
          color: _kedip ? WarnaTani.tanah100 : (widget.aktif ? WarnaTani.daun100 : null),
          border: Border(left: BorderSide(color: widget.aktif ? WarnaTani.daun700 : Colors.transparent, width: 4), bottom: const BorderSide(color: WarnaTani.arang300)),
        ),
        child: Row(children: [
          SizedBox(width: 28, child: Text('${widget.nomor}', style: const TextStyle(fontFeatures: TemaTani.angka))),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              Text(b.produk.nama, style: const TextStyle(fontWeight: FontWeight.w600)),
              if (widget.peringatan != null)
                Container(
                  margin: const EdgeInsets.only(top: 4),
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(color: WarnaTani.bata100, borderRadius: BorderRadius.circular(6)),
                  child: Text('⚠ ${widget.peringatan}', style: const TextStyle(color: WarnaTani.bata600, fontSize: 12, fontWeight: FontWeight.w600)),
                ),
            ]),
          ),
          SizedBox(width: 70, child: Text(b.satuan.nama)),
          SizedBox(width: 70, child: Text(FormatTani.jumlah(b.jumlah), textAlign: TextAlign.right)),
          SizedBox(width: 100, child: Text(FormatTani.ribuan(b.harga), textAlign: TextAlign.right)),
          SizedBox(width: 110, child: Text(FormatTani.ribuan(b.subtotal), textAlign: TextAlign.right, style: const TextStyle(fontWeight: FontWeight.w700))),
        ]),
      ),
    );
  }
}
