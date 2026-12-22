import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

/// Stok opname (desain §4.5, rencana Tahap 6A). Semua hitungan langsung tersimpan di server, jadi menutup layar = menjeda sesi.
/// Stok tercatat baru muncul di ringkasan selisih, sesudah sesi ditutup.
class LayarOpname extends ConsumerStatefulWidget {
  const LayarOpname({super.key});

  @override
  ConsumerState<LayarOpname> createState() => _LayarOpnameState();
}

class _LayarOpnameState extends ConsumerState<LayarOpname> {
  late final ApiGudang _api = ref.read(apiGudangProvider);
  SesiOpname? _sesi;
  RingkasanSelisih? _selisih;
  List<BarangBelum> _ulang = const [];
  String? _galat;
  bool _memuat = true;
  bool _sibuk = false;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final s = await _api.opnameAktif();
      final selisih = s != null && s.status != 'berjalan' ? await _api.selisihOpname(s.id) : null;
      final ulang = s != null && s.status == 'berjalan' && s.putaran > 1 ? await _api.belumOpname(s.id) : const <BarangBelum>[];
      if (!mounted) return;
      setState(() {
        _sesi = s;
        _selisih = selisih;
        _ulang = ulang;
        _galat = null;
        _memuat = false;
      });
    } on GalatApi catch (e) {
      if (!mounted) return;
      setState(() {
        _galat = e.pesan;
        _memuat = false;
      });
    }
  }

  /// Jalankan aksi lalu muat ulang, juga saat ditolak: PDA lain mungkin sudah mengubah sesi ini.
  Future<SesiOpname?> _aksi(Future<SesiOpname> Function() f) async {
    setState(() => _sibuk = true);
    final s = await coba(context, f);
    if (s != null) BunyiPda.berhasil();
    await _muat();
    if (mounted) setState(() => _sibuk = false);
    return s;
  }

  Future<bool> _yakin(String judul, String isi, String ya) async =>
      await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(judul),
          content: Text(isi),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Kembali')),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ya)),
          ],
        ),
      ) ??
      false;

  Future<void> _scan(String kode) async {
    final h = await coba(context, () => _api.scan(kode));
    if (!mounted) return;
    if (h != null) {
      BunyiPda.berhasil();
      return _hitung(h.produk.id);
    }
    // Barang tanpa barcode: ketik namanya di kolom yang sama.
    final hasil = await coba(context, () => _api.cariProduk(kode));
    if (!mounted || hasil == null) return;
    if (hasil.isEmpty) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Barcode atau nama "$kode" tidak ditemukan.', galat: true);
      return;
    }
    final id = await showModalBottomSheet<int>(
      context: context,
      builder: (ctx) => SafeArea(
        child: ListView(shrinkWrap: true, children: [for (final p in hasil) ListTile(title: Text(p.nama), onTap: () => Navigator.pop(ctx, p.id))]),
      ),
    );
    if (id != null && mounted) await _hitung(id);
  }

  Future<void> _hitung(int produkId) async {
    final id = _sesi!.id;
    final barang = await coba(context, () => _api.barangOpname(id, produkId));
    if (barang == null || !mounted) return;
    String mode = 'baru';
    if (barang.hitunganLama != null) {
      final pilih = await pilihTambahGanti(context, barang);
      if (pilih == null || !mounted) return;
      mode = pilih;
    }
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LayarHitungBarang(opnameId: id, barang: barang, mode: mode)));
    if (mounted) await _muat();
  }

  Future<void> _belum() async {
    final produkId = await Navigator.of(context).push<int>(MaterialPageRoute(builder: (_) => LayarBelumDihitung(opnameId: _sesi!.id)));
    if (!mounted) return;
    produkId == null ? await _muat() : await _hitung(produkId);
  }

  Future<void> _tutup() async {
    final id = _sesi!.id;
    final belum = await coba(context, () => _api.belumOpname(id));
    if (belum == null || !mounted) return;
    if (belum.isNotEmpty) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Masih ada ${belum.length} barang yang belum dihitung.', galat: true);
      return _belum();
    }
    if (!await _yakin('Tutup sesi?', 'Setelah ditutup, selisih dengan catatan sistem ditampilkan dan hitungan tidak bisa diubah lagi.', 'Tutup sesi') || !mounted) return;
    final s = await _aksi(() => _api.tutupOpname(id));
    if (s?.status == 'selesai' && mounted) tampilkanToast(context, '${s!.nomor} selesai. Semua cocok, tidak ada selisih.');
  }

  Future<void> _kirim() async {
    final kosong = _selisih!.barang.where((b) => b.selisih.any((s) => s.alasan == null)).firstOrNull;
    if (kosong != null) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Pilih alasan selisih untuk ${kosong.nama}.', galat: true);
      return;
    }
    if (!await _yakin('Kirim ke pusat?', '${_selisih!.barang.length} barang berselisih dikirim untuk disetujui. Stok berubah setelah disetujui.', 'Kirim') || !mounted) return;
    final s = await _aksi(() => _api.kirimOpname(_sesi!.id));
    if (s != null && mounted) tampilkanToast(context, '${s.nomor} dikirim ke pusat.');
  }

  Future<void> _batalkan() async {
    if (!await _yakin('Batalkan sesi?', 'Semua hitungan di ${_sesi!.nomor} tidak dipakai. Stok tidak berubah.', 'Batalkan sesi') || !mounted) return;
    await _aksi(() => _api.batalkanOpname(_sesi!.id));
  }

  Future<void> _alasan(BarangSelisih b, SelisihTanggal s, String alasan) async {
    String? catatan;
    if (alasan == 'lainnya') {
      catatan = await showDialog<String>(context: context, builder: (_) => _DialogKeterangan(awal: s.catatan));
      if (catatan == null || !mounted) return;
    }
    // Baris lain barang yang sama biasanya sebabnya sama; yang sudah dipilih tidak ditimpa.
    final kena = [s, for (final x in b.selisih) if (x != s && x.alasan == null && x.alasanBoleh(DateTime.now()).contains(alasan)) x];
    final lama = [for (final x in kena) (x.alasan, x.catatan)];
    setState(() {
      for (final x in kena) {
        x
          ..alasan = alasan
          ..catatan = catatan;
      }
    });
    final ok = await coba(context, () => _api.alasanOpname(_sesi!.id, kena));
    if (ok != null || !mounted) return;
    setState(() {
      for (final (i, x) in kena.indexed) {
        x
          ..alasan = lama[i].$1
          ..catatan = lama[i].$2;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final s = _sesi;
    if (_memuat) return const LayarPda(judul: 'Stok opname', isi: Center(child: CircularProgressIndicator()));
    if (_galat != null) return LayarPda(judul: 'Stok opname', isi: StatusKosong(pesan: _galat!, aksi: _muat));
    if (s == null) return _Mulai(sibuk: _sibuk, mulai: (cakupan, kategori) => _aksi(() => _api.mulaiOpname(cakupan, kategoriId: kategori)));
    return LayarPda(
      judul: s.nomor,
      aksi: [
        if (s.status == 'berjalan' && s.putaran == 1)
          PopupMenuButton<void>(itemBuilder: (_) => [PopupMenuItem(onTap: _batalkan, child: const Text('Batalkan sesi'))]),
      ],
      isi: RefreshIndicator(onRefresh: _muat, child: s.status == 'berjalan' ? _berjalan(s) : _ringkasan(s)),
      bawah: switch (s.status) {
        'berjalan' => TombolBawah(label: 'TUTUP SESI', onPressed: _tutup, memuat: _sibuk),
        'ditutup' => TombolBawah(label: 'KIRIM KE PUSAT', onPressed: _kirim, memuat: _sibuk),
        _ => null,
      },
    );
  }

  Widget _berjalan(SesiOpname s) {
    final teks = Theme.of(context).textTheme;
    return ListView(padding: const EdgeInsets.all(12), children: [
      Text(switch (s.cakupan) { 'semua' => 'Semua barang', 'kategori' => 'Kategori ${s.kategori}', _ => 'Barang pilihan' }, style: teks.bodyMedium),
      Text(s.total == null ? '${s.dihitung} barang dihitung' : '${s.dihitung} / ${s.total} barang', style: teks.headlineSmall?.copyWith(fontFeatures: TemaTani.angka)),
      if ((s.total ?? 0) > 0) Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: LinearProgressIndicator(value: s.dihitung / s.total!, minHeight: 8)),
      if (s.putaran > 1) ...[
        const SizedBox(height: 8),
        if (s.hitungUlang == 0)
          const BadgeStatus('Sudah dihitung ulang semua. Tutup sesi untuk melanjutkan.')
        else
          KotakGalat('${s.hitungUlang} barang diminta dihitung ulang oleh pusat.${s.catatanPusat == null ? '' : ' Catatan: ${s.catatanPusat}'}'),
        for (final b in _ulang) ListTile(contentPadding: EdgeInsets.zero, leading: const Icon(LucideIcons.rotateCcw), title: Text(b.nama), trailing: const Icon(LucideIcons.chevronRight), onTap: () => _hitung(b.produkId)),
      ],
      const SizedBox(height: 8),
      KolomScan(kamera: pindaiKamera, onScan: _scan, petunjuk: 'Scan atau ketik nama…'),
      if (s.putaran == 1 && (s.total ?? 0) > s.dihitung)
        Align(alignment: Alignment.centerLeft, child: TextButton(onPressed: _belum, child: Text('Lihat ${s.total! - s.dihitung} barang belum dihitung'))),
      const SizedBox(height: 8),
      if (s.terakhir.isEmpty) const StatusKosong(pesan: 'Scan barang pertama untuk mulai menghitung.') else Text('Terakhir dihitung', style: teks.titleMedium),
      for (final b in s.terakhir)
        ListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(b.nama),
          subtitle: Text('${teksHitungan(b.tanggal, b.satuanDasar)}\noleh ${b.oleh}'),
          onTap: s.putaran == 1 ? () => _hitung(b.produkId) : null,
        ),
    ]);
  }

  Widget _ringkasan(SesiOpname s) {
    final r = _selisih!;
    final bisaIsi = s.status == 'ditutup' && !_sibuk;
    return ListView(padding: const EdgeInsets.all(12), children: [
      if (s.status == 'menunggu') const Padding(padding: EdgeInsets.only(bottom: 8), child: BadgeStatus('Menunggu persetujuan pusat. Stok belum berubah.', jenis: JenisStatus.peringatan)),
      Text('${r.barang.length} dari ${r.dihitung} barang berselisih', style: Theme.of(context).textTheme.titleLarge),
      if (s.status == 'ditutup') const Text('Pilih alasan untuk tiap selisih, lalu kirim ke pusat.'),
      for (final b in r.barang)
        Card(
          margin: const EdgeInsets.only(top: 12),
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text(b.nama, style: Theme.of(context).textTheme.titleMedium),
              for (final x in b.selisih) ...[
                const SizedBox(height: 8),
                BarisSelisih(selisih: x, satuan: b.satuanDasar),
                if (!bisaIsi)
                  Text('Alasan: ${SelisihTanggal.labelAlasan[x.alasan] ?? '-'}${x.catatan == null ? '' : ' (${x.catatan})'}')
                else ...[
                  DropdownButton<String>(
                    key: Key('alasan-${x.id}'),
                    isExpanded: true,
                    hint: const Text('Pilih alasan'),
                    value: x.alasan,
                    items: [for (final a in x.alasanBoleh(DateTime.now())) DropdownMenuItem(value: a, child: Text(SelisihTanggal.labelAlasan[a]!))],
                    onChanged: (a) => _alasan(b, x, a!),
                  ),
                  if (x.catatan != null) Text('Keterangan: ${x.catatan}'),
                ],
              ],
            ]),
          ),
        ),
    ]);
  }
}

/// "06/2027 · baik 7, rusak 1 botol". Tanggal yang nol ikut ditulis supaya terlihat sudah dijawab.
String teksHitungan(List<HitunganTanggal> tanggal, String satuan) => tanggal.isEmpty
    ? 'Tidak ada'
    : tanggal.map((t) {
        final rusak = Mili.dari(t.rusak ?? '0');
        return '${t.kedaluwarsa == null ? '' : '${teksEdHari(t.kedaluwarsa)}: '}${Mili.teks(Mili.dari(t.baik ?? '0'))} $satuan${rusak > 0 ? ' + rusak ${Mili.teks(rusak)}' : ''}';
      }).join('\n');

/// Tahap awal: cakupan, lalu mulai.
class _Mulai extends ConsumerStatefulWidget {
  const _Mulai({required this.mulai, required this.sibuk});

  final void Function(String cakupan, int? kategoriId) mulai;
  final bool sibuk;

  @override
  ConsumerState<_Mulai> createState() => _MulaiState();
}

class _MulaiState extends ConsumerState<_Mulai> {
  String _cakupan = 'semua';
  int? _kategori;
  List<(int, String)>? _daftar;

  Future<void> _pilih(String c) async {
    setState(() => _cakupan = c);
    if (c != 'kategori' || _daftar != null) return;
    final l = await coba(context, () => ref.read(apiGudangProvider).kategori());
    if (mounted) setState(() => _daftar = l);
  }

  @override
  Widget build(BuildContext context) {
    const pilihan = [
      ('semua', 'Semua barang', 'Semua barang yang tercatat ada di lokasi ini.'),
      ('kategori', 'Per kategori', 'Misalnya hanya herbisida.'),
      ('pilihan', 'Barang pilihan', 'Hanya barang yang Anda scan.'),
    ];
    return LayarPda(
      judul: 'Stok opname',
      isi: ListView(padding: const EdgeInsets.all(12), children: [
        Text('Apa yang mau dihitung?', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 8),
        for (final (nilai, judul, ket) in pilihan)
          Card(
            child: ListTile(
              minTileHeight: 72,
              leading: Icon(_cakupan == nilai ? LucideIcons.circleCheck : LucideIcons.circle, color: _cakupan == nilai ? WarnaTani.daun700 : WarnaTani.arang600),
              title: Text(judul),
              subtitle: Text(ket),
              selected: _cakupan == nilai,
              onTap: () => _pilih(nilai),
            ),
          ),
        if (_cakupan == 'kategori' && _daftar != null)
          DropdownButton<int>(
            isExpanded: true,
            hint: const Text('Pilih kategori'),
            value: _kategori,
            items: [for (final (id, nama) in _daftar!) DropdownMenuItem(value: id, child: Text(nama))],
            onChanged: (v) => setState(() => _kategori = v),
          ),
        const SizedBox(height: 16),
        const Text('Sebelum mulai, pastikan tidak ada transaksi yang masih menunggu terkirim di komputer kasir. Penjualan tetap boleh jalan selama menghitung.'),
      ]),
      bawah: TombolBawah(label: 'MULAI MENGHITUNG', memuat: widget.sibuk, onPressed: _cakupan == 'kategori' && _kategori == null ? null : () => widget.mulai(_cakupan, _cakupan == 'kategori' ? _kategori : null)),
    );
  }
}

/// Barang yang sudah dihitung: tambahkan (rak lain) atau ganti seluruhnya.
Future<String?> pilihTambahGanti(BuildContext context, BarangOpname b) => showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ListTile(title: Text('${b.nama} sudah dihitung'), subtitle: Text('${teksHitungan(b.hitunganLama!, b.satuanDasar.nama)}\noleh ${b.dihitungOleh}')),
          ListTile(leading: const Icon(LucideIcons.plus), title: const Text('Tambah'), subtitle: const Text('Ada lagi di rak lain, jumlahnya ditambahkan.'), onTap: () => Navigator.pop(ctx, 'tambah')),
          ListTile(leading: const Icon(LucideIcons.rotateCcw), title: const Text('Ganti'), subtitle: const Text('Hitungan lama salah, hitung semuanya dari awal.'), onTap: () => Navigator.pop(ctx, 'ganti')),
        ]),
      ),
    );

class _Baris {
  _Baris(this.ed, {this.wajibBaik = false, this.wajibRusak = false}) : tampilRusak = wajibRusak;

  final String? ed;
  final bool wajibBaik;
  final bool wajibRusak;
  bool tampilRusak;
  int? baik;
  int? rusak;
}

/// Isi jumlah fisik satu barang per tanggal kedaluwarsa. Setiap tanggal yang tercatat wajib dijawab, juga kalau 0.
class LayarHitungBarang extends ConsumerStatefulWidget {
  const LayarHitungBarang({super.key, required this.opnameId, required this.barang, required this.mode});

  final int opnameId;
  final BarangOpname barang;
  final String mode;

  @override
  ConsumerState<LayarHitungBarang> createState() => _LayarHitungBarangState();
}

class _LayarHitungBarangState extends ConsumerState<LayarHitungBarang> {
  late BarangOpname _b = widget.barang;
  late String _mode = widget.mode;
  late List<_Baris> _baris = _awal();
  final _kunci = KlienApi.kunciBaru();
  bool _menyimpan = false;

  /// Jawaban server tidak diterima: mungkin sudah tersimpan. Isian dikunci supaya kirim ulang memakai isi dan kunci yang sama.
  bool _belumPasti = false;

  List<_Baris> _awal() => [
        for (final t in _b.tanggal) _Baris(t.kedaluwarsa, wajibBaik: t.adaBaik, wajibRusak: t.adaRusak),
        if (!_b.punyaKedaluwarsa && !_b.tanggal.any((t) => t.kedaluwarsa == null)) _Baris(null, wajibBaik: true),
      ];

  bool get _siap =>
      _baris.any((b) => b.baik != null || b.rusak != null) &&
      (_mode == 'tambah' || _baris.every((b) => (!b.wajibBaik || b.baik != null) && (!b.tampilRusak || b.rusak != null)));

  Future<void> _tambahTanggal() async {
    final ed = await pilihKedaluwarsa(context, bolehLewat: true);
    if (ed == null || !mounted) return;
    // Pemilih hanya bulan/tahun; tanggal tercatat di bulan yang sama adalah barang yang sama.
    if (_baris.any((b) => b.ed?.substring(0, 7) == ed.substring(0, 7))) {
      tampilkanToast(context, '${teksEd(ed)} sudah ada di daftar.', galat: true);
      return;
    }
    setState(() => _baris.add(_Baris(ed, wajibBaik: true)));
  }

  Future<void> _simpan() async {
    setState(() => _menyimpan = true);
    try {
      await ref.read(apiGudangProvider).hitungOpname(widget.opnameId, produkId: _b.produkId, penanda: _b.penanda, mode: _mode, kunci: _kunci, tanggal: [
        for (final b in _baris)
          if (b.baik != null || b.rusak != null) HitunganTanggal(kedaluwarsa: b.ed, baik: b.baik == null ? null : Mili.keServer(b.baik!), rusak: b.rusak == null ? null : Mili.keServer(b.rusak!)),
      ]);
      if (!mounted) return;
      BunyiPda.berhasil();
      tampilkanToast(context, '${_b.nama} tersimpan.');
      Navigator.pop(context);
    } on GalatApi catch (e) {
      if (!mounted) return;
      BunyiPda.gagal();
      setState(() {
        _menyimpan = false;
        _belumPasti = e.terputus || e.sedangDiproses || (e.status ?? 0) >= 500;
      });
      tampilkanToast(context, _belumPasti ? 'Belum tersimpan pasti. Tekan Simpan lagi.' : e.pesan, galat: true);
      if (e.kode == 'stok_berubah') await _ulangi();
      if (e.kode == 'sudah_dihitung') await _sudahDihitung();
    }
  }

  /// Ada penjualan atau kiriman sejak barang di-scan: angka tadi tidak bisa dibandingkan lagi.
  Future<void> _ulangi() async {
    final b = await coba(context, () => ref.read(apiGudangProvider).barangOpname(widget.opnameId, _b.produkId));
    if (!mounted) return;
    if (b == null) return Navigator.pop(context);
    setState(() {
      _b = b;
      _mode = b.hitunganLama == null ? 'baru' : 'ganti';
      _baris = _awal();
    });
  }

  /// PDA lain lebih dulu menghitung barang ini; isian di sini tetap ada.
  Future<void> _sudahDihitung() async {
    final b = await coba(context, () => ref.read(apiGudangProvider).barangOpname(widget.opnameId, _b.produkId));
    if (b?.hitunganLama == null || !mounted) return;
    final mode = await pilihTambahGanti(context, b!);
    if (mode != null && mounted) setState(() => _mode = mode);
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    return LayarPda(
      judul: 'Hitung barang',
      isi: ListView(padding: const EdgeInsets.all(12), children: [
        Text(_b.nama, style: teks.titleLarge),
        Text(switch (_mode) {
          'tambah' => 'Isi hanya jumlah tambahannya.',
          'ganti' => 'Hitung semuanya dari awal.',
          _ => 'Hitung semua yang ada di lokasi ini.',
        }),
        if (_belumPasti) const Padding(padding: EdgeInsets.only(top: 8), child: KotakGalat('Koneksi terputus saat menyimpan. Isian dikunci; tekan Simpan lagi sampai berhasil.')),
        AbsorbPointer(
          absorbing: _belumPasti || _menyimpan,
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            for (final (i, b) in _baris.indexed)
              Card(
                margin: const EdgeInsets.only(top: 12),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    if (_b.punyaKedaluwarsa || b.ed != null) Text(teksEdHari(b.ed), style: teks.titleMedium),
                    _Jumlah(key: Key('baik-$i'), label: 'Baik', satuan: _b.satuan, dasar: _b.satuanDasar, mili: b.baik, onUbah: (v) => setState(() => b.baik = v)),
                    if (b.tampilRusak)
                      _Jumlah(key: Key('rusak-$i'), label: 'Rusak', satuan: _b.satuan, dasar: _b.satuanDasar, mili: b.rusak, onUbah: (v) => setState(() => b.rusak = v))
                    else
                      TextButton(onPressed: () => setState(() => b.tampilRusak = true), child: const Text('Ada yang rusak')),
                  ]),
                ),
              ),
            if (_b.punyaKedaluwarsa)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: OutlinedButton.icon(icon: const Icon(LucideIcons.calendarPlus), label: const Text('Tambah tanggal lain'), onPressed: _tambahTanggal),
              ),
          ]),
        ),
      ]),
      bawah: TombolBawah(label: _siap ? 'SIMPAN' : (_baris.isEmpty ? 'TAMBAH TANGGAL DULU' : 'ISI SEMUA JUMLAH DULU'), memuat: _menyimpan, onPressed: _siap ? _simpan : null),
    );
  }
}

/// Jumlah dalam satuan dasar, dengan tombol tambah per satuan besar. null = belum diisi.
class _Jumlah extends StatelessWidget {
  const _Jumlah({super.key, required this.label, required this.satuan, required this.dasar, required this.mili, required this.onUbah});

  final String label;
  final List<SatuanGudang> satuan;
  final SatuanGudang dasar;
  final int? mili;
  final ValueChanged<int> onUbah;

  @override
  Widget build(BuildContext context) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const SizedBox(height: 8),
        Text('$label (${dasar.nama})'),
        PenghitungJumlah(mili: mili ?? 0, boleh0: true, desimal: true, satuan: dasar.nama, onUbah: onUbah),
        Wrap(spacing: 8, children: [
          for (final s in satuan)
            if (s.id != dasar.id) ActionChip(label: Text('+1 ${s.nama} (${FormatTani.jumlah(s.faktor)})'), onPressed: () => onUbah((mili ?? 0) + Mili.dari(s.faktor))),
          if (mili == null) ActionChip(label: const Text('Tidak ada (0)'), onPressed: () => onUbah(0)),
        ]),
        if (mili == null) const Text('Belum diisi', style: TextStyle(color: WarnaTani.bata600, fontWeight: FontWeight.w600)),
      ]);
}

/// Barang tercatat yang belum dihitung (B2). Mengembalikan produk_id kalau petugas memilih "Hitung sekarang".
class LayarBelumDihitung extends ConsumerStatefulWidget {
  const LayarBelumDihitung({super.key, required this.opnameId});

  final int opnameId;

  @override
  ConsumerState<LayarBelumDihitung> createState() => _LayarBelumDihitungState();
}

class _LayarBelumDihitungState extends ConsumerState<LayarBelumDihitung> {
  List<BarangBelum>? _daftar;
  bool _sibuk = false;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    final l = await coba(context, () => ref.read(apiGudangProvider).belumOpname(widget.opnameId));
    if (!mounted) return;
    if (l == null && _daftar == null) return Navigator.pop(context);
    setState(() => _daftar = l ?? _daftar);
  }

  Future<void> _tidakAda(BarangBelum b) async {
    final ya = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Memang tidak ada?'),
        content: Text('${b.nama} dicatat 0 di lokasi ini.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Kembali')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Ya, tidak ada')),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() => _sibuk = true);
    await coba(context, () => ref.read(apiGudangProvider).opnameTidakAda(widget.opnameId, produkId: b.produkId, penanda: b.penanda));
    if (!mounted) return;
    await _muat();
    if (mounted) setState(() => _sibuk = false);
  }

  @override
  Widget build(BuildContext context) {
    final l = _daftar;
    return LayarPda(
      judul: 'Belum dihitung${l == null ? '' : ' (${l.length})'}',
      isi: l == null
          ? const Center(child: CircularProgressIndicator())
          : l.isEmpty
              ? StatusKosong(pesan: 'Semua barang sudah dihitung.', aksi: () => Navigator.pop(context), labelAksi: 'Kembali ke sesi')
              : ListView.separated(
                  padding: const EdgeInsets.all(12),
                  itemCount: l.length,
                  separatorBuilder: (_, _) => const Divider(height: 32),
                  itemBuilder: (_, i) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    Text(l[i].nama, style: Theme.of(context).textTheme.titleMedium),
                    const SizedBox(height: 8),
                    Row(children: [
                      Expanded(child: OutlinedButton(onPressed: _sibuk ? null : () => _tidakAda(l[i]), child: const Text('Memang tidak ada', textAlign: TextAlign.center))),
                      const SizedBox(width: 8),
                      Expanded(child: FilledButton(onPressed: _sibuk ? null : () => Navigator.pop(context, l[i].produkId), child: const Text('Hitung sekarang', textAlign: TextAlign.center))),
                    ]),
                  ]),
                ),
    );
  }
}

class _DialogKeterangan extends StatefulWidget {
  const _DialogKeterangan({this.awal});

  final String? awal;

  @override
  State<_DialogKeterangan> createState() => _DialogKeteranganState();
}

class _DialogKeteranganState extends State<_DialogKeterangan> {
  late final _c = TextEditingController(text: widget.awal);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Keterangan'),
        content: TextField(controller: _c, autofocus: true, maxLength: 200, decoration: const InputDecoration(labelText: 'Kenapa berselisih?')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
          ValueListenableBuilder(
            valueListenable: _c,
            builder: (_, v, _) => FilledButton(onPressed: v.text.trim().isEmpty ? null : () => Navigator.pop(context, v.text.trim()), child: const Text('Simpan')),
          ),
        ],
      );
}
