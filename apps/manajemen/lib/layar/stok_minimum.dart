import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'barang_masuk.dart' show mintaTeks;

/// Stok › Stok minimum per lokasi (dasar daftar "stok menipis" di PDA). 0 = hapus minimum.
class LayarStokMinimum extends ConsumerStatefulWidget {
  const LayarStokMinimum({super.key});

  @override
  ConsumerState<LayarStokMinimum> createState() => _LayarStokMinimumState();
}

class _LayarStokMinimumState extends ConsumerState<LayarStokMinimum> {
  List<Lokasi>? _lokasi;
  Lokasi? _pilih;
  Future<List<Map<String, dynamic>>>? _daftar;
  String? _galat;

  @override
  void initState() {
    super.initState();
    ref.read(apiGudangProvider).lokasi().then((l) {
      if (!mounted) return;
      setState(() {
        _lokasi = l.where((x) => x.aktif).toList();
        _pilih = _lokasi!.where((x) => !x.adalahPusat).firstOrNull ?? _lokasi!.firstOrNull;
      });
      _muat();
    }, onError: (Object e) => setState(() => _galat = e is GalatApi ? e.pesan : 'Gagal memuat lokasi.'));
  }

  void _muat() {
    final l = _pilih;
    if (l != null) setState(() { _daftar = ref.read(apiGudangProvider).stokMinimum(l.id); });
  }

  Future<void> _atur({int? produkId, String? nama, String? satuan, String? awal}) async {
    final api = ref.read(apiGudangProvider);
    var id = produkId;
    var label = nama;
    var dasar = satuan;
    if (id == null) {
      final p = await showDialog<ProdukGudang>(context: context, builder: (_) => _DialogCariProduk(api: api));
      if (p == null) return;
      id = p.id;
      label = p.nama;
      dasar = p.satuan.where((s) => s.faktor == '1.000').firstOrNull?.nama ?? p.satuan.first.nama;
    }
    if (!mounted) return;
    final teks = await mintaTeks(context, judul: 'Minimum $label', label: 'Jumlah minimum ($dasar)', tombol: 'Simpan', awal: awal == null ? '' : _polos(awal), bantuan: 'Isi 0 untuk menghapus', angka: true);
    final jumlah = teks == null ? null : FormatTani.bacaJumlah(teks);
    if (teks == null) return;
    if (jumlah == null) {
      if (mounted) tampilkanToast(context, 'Jumlah tidak valid.', galat: true);
      return;
    }
    try {
      await api.aturStokMinimum(lokasiId: _pilih!.id, produkId: id, jumlahDasar: jumlah);
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Stok minimum')),
      floatingActionButton: _pilih == null ? null : FloatingActionButton.extended(onPressed: () => _atur(), icon: const Icon(LucideIcons.plus), label: const Text('Atur produk')),
      body: _galat != null
          ? StatusKosong(pesan: _galat!)
          : _lokasi == null
              ? const Center(child: CircularProgressIndicator())
              : Column(children: [
                  Padding(
                    padding: const EdgeInsets.all(16),
                    child: DropdownButtonFormField<int>(
                      isExpanded: true,
                      initialValue: _pilih?.id,
                      decoration: const InputDecoration(labelText: 'Lokasi'),
                      items: [for (final l in _lokasi!) DropdownMenuItem(value: l.id, child: Text(l.nama))],
                      onChanged: (v) {
                        _pilih = _lokasi!.firstWhere((l) => l.id == v);
                        _muat();
                      },
                    ),
                  ),
                  Expanded(
                    child: FutureBuilder(
                      future: _daftar,
                      builder: (c, s) {
                        if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat.', aksi: _muat);
                        if (!s.hasData) return const Center(child: CircularProgressIndicator());
                        if (s.data!.isEmpty) return const StatusKosong(pesan: 'Belum ada stok minimum di lokasi ini.');
                        return ListView(children: [
                          for (final m in s.data!)
                            ListTile(
                              title: Text(m['nama'] as String),
                              trailing: Text('${FormatTani.jumlah(m['jumlah_dasar'] as String)} ${m['satuan_dasar'] ?? ''}'),
                              onTap: () => _atur(produkId: m['produk_id'] as int, nama: m['nama'] as String, satuan: m['satuan_dasar'] as String?, awal: m['jumlah_dasar'] as String),
                            ),
                        ]);
                      },
                    ),
                  ),
                ]),
    );
  }
}

/// Cari produk lewat server (nama/kode/barcode). Dipakai juga oleh layar surat jalan.
class _DialogCariProduk extends StatefulWidget {
  const _DialogCariProduk({required this.api});

  final ApiGudang api;

  @override
  State<_DialogCariProduk> createState() => _DialogCariProdukState();
}

class _DialogCariProdukState extends State<_DialogCariProduk> {
  List<ProdukGudang> _hasil = const [];

  Future<void> _cari(String t) async {
    if (t.trim().length < 2) return;
    try {
      final h = await widget.api.cariProduk(t.trim());
      if (mounted) setState(() => _hasil = h);
    } on GalatApi catch (_) {}
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Pilih produk'),
        content: SizedBox(
          width: 440,
          height: 420,
          child: Column(children: [
            TextField(autofocus: true, decoration: const InputDecoration(prefixIcon: Icon(LucideIcons.search), hintText: 'Nama, kode, atau barcode'), onChanged: _cari),
            Expanded(
              child: ListView(children: [
                for (final p in _hasil) ListTile(title: Text(p.nama), subtitle: Text(p.satuan.map((s) => s.nama).join(' · ')), onTap: () => Navigator.of(context).pop(p)),
              ]),
            ),
          ]),
        ),
        actions: [TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal'))],
      );
}

Future<ProdukGudang?> pilihProduk(BuildContext context, ApiGudang api) => showDialog<ProdukGudang>(context: context, builder: (_) => _DialogCariProduk(api: api));

/// "1000.500" → "1000,5" (tanpa pemisah ribuan, supaya terbaca ulang oleh bacaJumlah).
String _polos(String dariServer) {
  final [bulat, pecahan] = '$dariServer.0'.split('.').take(2).toList();
  final p = pecahan.replaceFirst(RegExp(r'0+$'), '');
  return p.isEmpty ? bulat : '$bulat,$p';
}
