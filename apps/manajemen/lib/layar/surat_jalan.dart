import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';
import 'package:tani99_core/tani99_core.dart';

import 'barang_masuk.dart' show mintaTeks;
import 'stok_minimum.dart' show pilihProduk;

/// Stok › Surat jalan: buat draf, pantau status, lihat selisih + "Sudah dicek", bagikan PDF.
class LayarSuratJalan extends ConsumerStatefulWidget {
  const LayarSuratJalan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarSuratJalan> createState() => _LayarSuratJalanState();
}

class _LayarSuratJalanState extends ConsumerState<LayarSuratJalan> {
  String? _status; // null = semua
  var _selisih = false;
  late Future<List<SuratJalan>> _daftar = _ambil();

  Future<List<SuratJalan>> _ambil() => ref.read(apiGudangProvider).daftarSuratJalan(status: _status, selisih: _selisih);
  void _muat() => setState(() { _daftar = _ambil(); });

  Future<void> _buka(SuratJalan sj) async {
    await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => LayarDetailSuratJalan(sesi: widget.sesi, id: sj.id)));
    _muat();
  }

  Future<void> _buat() async {
    final sj = await showDialog<SuratJalan>(context: context, builder: (_) => DialogDrafSuratJalan(api: ref.read(apiGudangProvider)));
    if (sj != null && mounted) await _buka(sj);
  }

  @override
  Widget build(BuildContext context) {
    Widget chip(String label, String? status) => ChoiceChip(label: Text(label), selected: !_selisih && _status == status, onSelected: (_) {
          _selisih = false;
          _status = status;
          _muat();
        });
    return Scaffold(
      appBar: AppBar(title: const Text('Surat jalan')),
      floatingActionButton: widget.sesi.boleh('suratjalan.buat') ? FloatingActionButton.extended(onPressed: _buat, icon: const Icon(LucideIcons.plus), label: const Text('Buat draf')) : null,
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
          child: Wrap(spacing: 8, runSpacing: 8, children: [
            chip('Semua', null),
            chip('Draf', 'draf'),
            chip('Dalam perjalanan', 'dikirim'),
            chip('Diterima', 'diterima'),
            FilterChip(label: const Text('Selisih belum dicek'), selected: _selisih, onSelected: (v) {
              _selisih = v;
              _status = null;
              _muat();
            }),
          ]),
        ),
        Expanded(
          child: FutureBuilder(
            future: _daftar,
            builder: (c, s) {
              if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat surat jalan.', aksi: _muat);
              if (!s.hasData) return const Center(child: CircularProgressIndicator());
              if (s.data!.isEmpty) return const StatusKosong(pesan: 'Tidak ada surat jalan.');
              return ListView(children: [
                for (final sj in s.data!)
                  ListTile(
                    title: Text('${sj.nomor} · ${sj.asal.nama} → ${sj.tujuan.nama}'),
                    subtitle: Text('${sj.jumlahBaris ?? sj.baris.length} barang${sj.arah == 'kembali' ? ' · retur ke pusat' : ''}'),
                    trailing: Wrap(spacing: 6, children: [
                      if (sj.adaSelisih && !sj.selisihDicek) const BadgeStatus('Selisih', jenis: JenisStatus.bahaya),
                      BadgeStatus(sj.labelStatus, jenis: _jenis(sj.status)),
                    ]),
                    onTap: () => _buka(sj),
                  ),
              ]);
            },
          ),
        ),
      ]),
    );
  }
}

JenisStatus _jenis(String status) => switch (status) {
      'diterima' => JenisStatus.sukses,
      'dikirim' => JenisStatus.info,
      'batal' => JenisStatus.bahaya,
      _ => JenisStatus.peringatan,
    };

class LayarDetailSuratJalan extends ConsumerStatefulWidget {
  const LayarDetailSuratJalan({super.key, required this.sesi, required this.id});

  final StatusSesi sesi;
  final int id;

  @override
  ConsumerState<LayarDetailSuratJalan> createState() => _LayarDetailSuratJalanState();
}

class _LayarDetailSuratJalanState extends ConsumerState<LayarDetailSuratJalan> {
  late Future<SuratJalan> _sj = ref.read(apiGudangProvider).suratJalan(widget.id);

  void _muat() => setState(() { _sj = ref.read(apiGudangProvider).suratJalan(widget.id); });

  Future<void> _aksi(Future<SuratJalan> Function(ApiGudang) f, String pesan) async {
    try {
      await f(ref.read(apiGudangProvider));
      if (mounted) tampilkanToast(context, pesan);
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder(
        future: _sj,
        builder: (c, s) {
          final sj = s.data;
          return Scaffold(
            appBar: AppBar(title: Text(sj?.nomor ?? 'Surat jalan'), actions: [
              if (sj != null && sj.status != 'draf')
                IconButton(tooltip: 'Bagikan PDF', icon: const Icon(LucideIcons.share2), onPressed: () async => Printing.sharePdf(bytes: await pdfSuratJalan(sj), filename: '${sj.nomor}.pdf')),
            ]),
            body: s.hasError
                ? StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat.', aksi: _muat)
                : sj == null
                    ? const Center(child: CircularProgressIndicator())
                    : ListView(padding: const EdgeInsets.all(16), children: [
                        Wrap(spacing: 8, runSpacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [
                          BadgeStatus(sj.labelStatus, jenis: _jenis(sj.status)),
                          if (sj.adaSelisih) BadgeStatus(sj.selisihDicek ? 'Selisih sudah dicek' : 'Selisih', jenis: sj.selisihDicek ? JenisStatus.sukses : JenisStatus.bahaya),
                          Text('${sj.asal.nama} → ${sj.tujuan.nama}'),
                        ]),
                        if (sj.catatan != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(sj.catatan!)),
                        const SizedBox(height: 12),
                        for (final b in sj.baris)
                          Card(
                            child: Padding(
                              padding: const EdgeInsets.all(12),
                              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                Text(b.nama, style: const TextStyle(fontWeight: FontWeight.w700)),
                                Text([
                                  if (b.rencana != null) 'Rencana ${FormatTani.jumlah(b.rencana!)} ${b.satuan}',
                                  'Dikirim ${FormatTani.jumlah(b.dikirim)} ${b.satuanDasar}',
                                  if (b.diterima != null) 'Diterima ${FormatTani.jumlah(b.diterima!)}',
                                  if (b.rusak != '0.000') 'Rusak ${FormatTani.jumlah(b.rusak)}',
                                ].join(' · ')),
                                if (b.selisih != null && b.selisih != '0.000')
                                  Text('Selisih ${FormatTani.jumlah(b.selisih!)} ${b.satuanDasar}${b.alasan != null ? ' — ${b.alasan}' : ''}', style: const TextStyle(color: WarnaTani.bata600, fontWeight: FontWeight.w600)),
                                for (final bt in b.batch) Text('   ${FormatTani.jumlah(bt.jumlah)} · ${bt.kedaluwarsa == null ? 'tanpa ED' : 'ED ${bt.kedaluwarsa}'}', style: const TextStyle(color: WarnaTani.arang600)),
                              ]),
                            ),
                          ),
                        const SizedBox(height: 16),
                        Wrap(spacing: 12, runSpacing: 8, children: [
                          if (sj.adaSelisih && !sj.selisihDicek && widget.sesi.boleh('suratjalan.cek_selisih'))
                            FilledButton(onPressed: () => _aksi((a) => a.selisihDicek(sj.id), 'Selisih ditandai sudah dicek.'), child: const Text('Sudah dicek')),
                          if (sj.status == 'draf' && widget.sesi.boleh('suratjalan.buat'))
                            OutlinedButton(onPressed: () => _aksi((a) => a.batalSuratJalan(sj.id), 'Draf dibatalkan.'), child: const Text('Batalkan draf')),
                        ]),
                        if (sj.status == 'draf') const Padding(padding: EdgeInsets.only(top: 12), child: Text('Draf dikirim oleh staf gudang pusat dari PDA (scan barang, batch dipilih FEFO).', style: TextStyle(color: WarnaTani.arang600))),
                      ]),
          );
        },
      );
}

/// PDF surat jalan A4 sederhana (dibuat di aplikasi, tidak perlu server).
Future<Uint8List> pdfSuratJalan(SuratJalan sj) {
  final doc = pw.Document(title: sj.nomor);
  doc.addPage(pw.MultiPage(
    pageFormat: PdfPageFormat.a4,
    build: (_) => [
      pw.Text('TANI 99 · SURAT JALAN', style: pw.TextStyle(fontSize: 16, fontWeight: pw.FontWeight.bold)),
      pw.SizedBox(height: 4),
      pw.Text('No. ${sj.nomor}   Status: ${sj.labelStatus}'),
      pw.Text('Dari: ${sj.asal.nama}   Ke: ${sj.tujuan.nama}'),
      if (sj.dikirimPada != null) pw.Text('Dikirim: ${sj.dikirimPada}'),
      if (sj.diterimaPada != null) pw.Text('Diterima: ${sj.diterimaPada}'),
      pw.SizedBox(height: 12),
      pw.TableHelper.fromTextArray(
        headers: ['Barang', 'Dikirim', 'Diterima', 'Rusak', 'Satuan', 'ED'],
        data: [
          for (final b in sj.baris)
            [
              b.nama,
              FormatTani.jumlah(b.dikirim),
              b.diterima == null ? '' : FormatTani.jumlah(b.diterima!),
              b.rusak == '0.000' ? '' : FormatTani.jumlah(b.rusak),
              b.satuanDasar,
              b.batch.map((x) => x.kedaluwarsa ?? '-').join(', '),
            ],
        ],
      ),
      pw.SizedBox(height: 40),
      pw.Row(mainAxisAlignment: pw.MainAxisAlignment.spaceBetween, children: [
        pw.Text('Pengirim: ____________'),
        pw.Text('Penerima: ____________'),
      ]),
    ],
  ));
  return doc.save();
}

/// Buat draf surat jalan: tujuan cabang + baris (produk, satuan, jumlah).
class DialogDrafSuratJalan extends StatefulWidget {
  const DialogDrafSuratJalan({super.key, required this.api});

  final ApiGudang api;

  @override
  State<DialogDrafSuratJalan> createState() => _DialogDrafSuratJalanState();
}

class _DialogDrafSuratJalanState extends State<DialogDrafSuratJalan> {
  List<Lokasi>? _cabang;
  int? _tujuan;
  final _baris = <(ProdukGudang, SatuanGudang, TextEditingController)>[];
  String? _galat;
  var _sibuk = false;

  @override
  void initState() {
    super.initState();
    widget.api.lokasi().then((l) {
      if (mounted) setState(() => _cabang = l.where((x) => !x.adalahPusat && x.aktif).toList());
    }, onError: (Object e) => setState(() => _galat = e is GalatApi ? e.pesan : 'Gagal memuat cabang.'));
  }

  @override
  void dispose() {
    for (final b in _baris) {
      b.$3.dispose();
    }
    super.dispose();
  }

  Future<void> _tambah() async {
    final p = await pilihProduk(context, widget.api);
    if (p != null) setState(() => _baris.add((p, p.satuan.first, TextEditingController(text: '1'))));
  }

  Future<void> _simpan() async {
    final jumlah = [for (final b in _baris) FormatTani.bacaJumlah(b.$3.text)];
    if (jumlah.any((j) => j == null)) {
      setState(() => _galat = 'Periksa jumlah: isi angka lebih dari 0.');
      return;
    }
    setState(() { _sibuk = true; _galat = null; });
    try {
      final sj = await widget.api.buatSuratJalan(tujuanId: _tujuan, baris: [
        for (var i = 0; i < _baris.length; i++) {'satuan_produk_id': _baris[i].$2.id, 'jumlah': jumlah[i]},
      ]);
      if (mounted) Navigator.of(context).pop(sj);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Draf surat jalan'),
        content: SizedBox(
          width: 520,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
            DropdownButtonFormField<int>(
              isExpanded: true,
              initialValue: _tujuan,
              decoration: const InputDecoration(labelText: 'Tujuan'),
              items: [for (final l in _cabang ?? const <Lokasi>[]) DropdownMenuItem(value: l.id, child: Text(l.nama))],
              onChanged: (v) => setState(() => _tujuan = v),
            ),
            const SizedBox(height: 8),
            for (var i = 0; i < _baris.length; i++)
              Row(children: [
                Expanded(flex: 3, child: Text(_baris[i].$1.nama)),
                const SizedBox(width: 8),
                Expanded(
                  flex: 2,
                  child: DropdownButton<int>(
                    isExpanded: true,
                    value: _baris[i].$2.id,
                    items: [for (final s in _baris[i].$1.satuan) DropdownMenuItem(value: s.id, child: Text(s.nama))],
                    onChanged: (v) => setState(() => _baris[i] = (_baris[i].$1, _baris[i].$1.satuan.firstWhere((s) => s.id == v), _baris[i].$3)),
                  ),
                ),
                const SizedBox(width: 8),
                SizedBox(width: 80, child: TextField(controller: _baris[i].$3, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Jumlah'))),
                IconButton(tooltip: 'Hapus', icon: const Icon(LucideIcons.trash2), onPressed: () => setState(() => _baris.removeAt(i).$3.dispose())),
              ]),
            Align(alignment: Alignment.centerLeft, child: TextButton.icon(onPressed: _tambah, icon: const Icon(LucideIcons.plus), label: const Text('Tambah barang'))),
          ]),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _sibuk || _tujuan == null || _baris.isEmpty ? null : _simpan, child: const Text('Simpan draf')),
        ],
      );
}

/// Stok › Permintaan barang dari cabang: Admin bisa menyetujui saat Toko Pusat tutup, lalu memprosesnya jadi draf surat jalan.
class LayarPermintaan extends ConsumerStatefulWidget {
  const LayarPermintaan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarPermintaan> createState() => _LayarPermintaanState();
}

class _LayarPermintaanState extends ConsumerState<LayarPermintaan> {
  late Future<List<PermintaanBarang>> _daftar = ref.read(apiGudangProvider).daftarPermintaan();

  void _muat() => setState(() { _daftar = ref.read(apiGudangProvider).daftarPermintaan(); });

  Future<void> _proses(PermintaanBarang p) async {
    try {
      final sj = await ref.read(apiGudangProvider).prosesPermintaan(p.id);
      if (!mounted) return;
      tampilkanToast(context, 'Draf ${sj.nomor} dibuat dari permintaan ${p.lokasi.nama}.');
      await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => LayarDetailSuratJalan(sesi: widget.sesi, id: sj.id)));
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  Future<void> _tolak(PermintaanBarang p) async {
    final alasan = await mintaTeks(context, judul: 'Tolak permintaan ${p.lokasi.nama}?', label: 'Alasan', tombol: 'Tolak');
    if (alasan != null) await _putuskan(() => ref.read(apiGudangProvider).tolakPermintaan(p.id, alasan: alasan));
  }

  Future<void> _kembalikan(PermintaanBarang p) async {
    final catatan = await mintaTeks(context, judul: 'Kembalikan permintaan ${p.lokasi.nama} ke Toko Pusat?', label: 'Alasan', tombol: 'Kembalikan');
    if (catatan != null) await _putuskan(() => ref.read(apiGudangProvider).kembalikanPermintaan(p.id, catatan: catatan));
  }

  Future<void> _putuskan(Future<void> Function() aksi) async {
    try {
      await aksi();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
    if (mounted) _muat(); // juga setelah galat: mungkin sudah diputuskan orang lain
  }

  Future<void> _periksa(PermintaanBarang p) async {
    try {
      final detail = await ref.read(apiGudangProvider).permintaan(p.id);
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text('Permintaan ${p.lokasi.nama}'),
          content: SizedBox(
            width: 760,
            child: SingleChildScrollView(
              child: FormPermintaan(
                permintaan: detail,
                saatSetujui: (baris) {
                  Navigator.pop(ctx);
                  _putuskan(() => ref.read(apiGudangProvider).setujuiPermintaan(p.id, baris));
                },
                saatTolak: () {
                  Navigator.pop(ctx);
                  _tolak(p);
                },
              ),
            ),
          ),
        ),
      );
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final proses = widget.sesi.boleh('permintaan.proses');
    final putuskan = widget.sesi.boleh('permintaan.putuskan');
    return Scaffold(
      appBar: AppBar(title: const Text('Permintaan barang')),
      body: FutureBuilder(
        future: _daftar,
        builder: (c, s) {
          if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat permintaan.', aksi: _muat);
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          if (s.data!.isEmpty) return const StatusKosong(pesan: 'Tidak ada permintaan barang.');
          return ListView(children: [
            for (final p in s.data!)
              ExpansionTile(
                title: Text('${p.lokasi.nama} · ${p.baris.length} barang'),
                subtitle: Text('${p.dibuatOleh}${p.catatan != null ? ' · ${p.catatan}' : ''}${p.alasanTolak != null ? ' · ditolak: ${p.alasanTolak}' : ''}${p.catatanGudang != null ? ' · dikembalikan: ${p.catatanGudang}' : ''}'),
                trailing: BadgePermintaan(p.status),
                children: [
                  for (final b in p.baris) ListTile(dense: true, title: Text(b.ringkas)),
                  if (p.diputuskanOleh != null) ListTile(dense: true, title: Text('Diputuskan ${p.diputuskanOleh}')),
                  if (putuskan && p.status == 'menunggu')
                    Padding(
                      padding: const EdgeInsets.all(8),
                      child: FilledButton(onPressed: () => _periksa(p), child: const Text('Periksa & setujui')),
                    ),
                  if (proses && p.status == 'disetujui')
                    Padding(
                      padding: const EdgeInsets.all(8),
                      child: Wrap(spacing: 12, children: [
                        FilledButton(onPressed: () => _proses(p), child: const Text('Proses jadi surat jalan')),
                        if (p.bisaDikembalikan)
                          OutlinedButton(onPressed: () => _kembalikan(p), child: const Text('Kembalikan ke Toko Pusat'))
                        else
                          OutlinedButton(onPressed: () => _tolak(p), child: const Text('Tolak')),
                      ]),
                    ),
                ],
              ),
          ]);
        },
      ),
    );
  }
}
