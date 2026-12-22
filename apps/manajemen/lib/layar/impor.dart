import 'dart:convert';

import 'package:file_selector/file_selector.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

const _keterangan = {
  'katalog': 'Satu baris per satuan. Baris dengan kode_produk yang sama digabung jadi satu produk; tepat satu satuan per produk bertanda satuan_dasar = ya.',
  'stok_awal': 'Hanya untuk lokasi yang belum punya transaksi stok. harga_modal_per_satuan boleh kosong.',
  'pelanggan': 'Satu baris per pelanggan, atau satu baris per bon kalau bonnya lebih dari satu. sisa_bon butuh tanggal_bon dan kode_lokasi. '
      'Pelanggan yang sudah terdaftar tidak diubah, hanya bon awalnya yang ditambahkan. batas_bon hanya bisa diisi Owner.',
};

/// Impor CSV/Excel: unggah → pratinjau (galat & peringatan) → terapkan (K-115).
class LayarImpor extends ConsumerStatefulWidget {
  const LayarImpor({super.key});

  @override
  ConsumerState<LayarImpor> createState() => _LayarImporState();
}

class _LayarImporState extends ConsumerState<LayarImpor> {
  var _jenis = 'katalog';
  Map<String, dynamic>? _hasil;
  var _sibuk = false;

  /// Kunci idempotensi untuk "Terapkan", dipakai ulang kalau dicoba lagi.
  String? _kunci;
  final _templat = <String, String>{};

  @override
  void initState() {
    super.initState();
    _muatTemplat();
  }

  Future<void> _muatTemplat() async {
    final jenis = _jenis;
    if (_templat.containsKey(jenis)) return;
    try {
      final r = await ref.read(klienApiProvider).get('/impor/templat/$jenis');
      if (mounted) setState(() => _templat[jenis] = r['data'].toString());
    } on GalatApi {
      // Daftar kolom hanya bantuan; layar tetap bisa dipakai tanpa itu.
    }
  }

  List<String> get _kolom {
    final t = _templat[_jenis];
    if (t == null) return [];
    return t.replaceFirst('\uFEFF', '').split('\n').first.trim().split(';');
  }

  Future<void> _simpanTemplat() async {
    final t = _templat[_jenis];
    if (t == null) return;
    final lokasi = await getSaveLocation(suggestedName: 'templat-$_jenis.csv');
    if (lokasi == null) return;
    await XFile.fromData(utf8.encode(t), mimeType: 'text/csv', name: 'templat-$_jenis.csv').saveTo(lokasi.path);
    if (mounted) tampilkanToast(context, 'Templat disimpan.');
  }

  Future<void> _pilihBerkas() async {
    const grup = XTypeGroup(
      label: 'CSV / Excel',
      extensions: ['csv', 'txt', 'xlsx'],
      uniformTypeIdentifiers: ['public.comma-separated-values-text', 'public.plain-text', 'org.openxmlformats.spreadsheetml.sheet'],
    );
    final berkas = await openFile(acceptedTypeGroups: [grup]);
    if (berkas == null || !mounted) return;
    setState(() => _sibuk = true);
    final isi = await berkas.readAsBytes();
    if (!mounted) return;
    final r = await jalankan(context, () => ref.read(klienApiProvider).unggah('/impor/$_jenis', isi: isi, namaFile: berkas.name));
    if (!mounted) return;
    setState(() {
      _sibuk = false;
      if (r != null) {
        _hasil = (r['data'] as Map).cast<String, dynamic>();
        _kunci = KlienApi.kunciBaru();
      }
    });
  }

  Future<void> _terapkan() async {
    final ringkas = _hasil!['ringkasan'] as Map;
    if (!await konfirmasi(context, 'Terapkan ${ringkas['jumlah_baris']} baris dari ${_hasil!['nama_file']}?', ya: 'Terapkan')) return;
    if (!mounted) return;
    setState(() => _sibuk = true);
    final r = await jalankan(
      context,
      () => ref.read(klienApiProvider).post('/impor/${_hasil!['id']}/terapkan', kunciIdempotensi: _kunci),
      sukses: 'Impor diterapkan.',
    );
    if (!mounted) return;
    setState(() {
      _sibuk = false;
      if (r != null) _hasil = (r['data'] as Map).cast<String, dynamic>();
    });
  }

  Future<void> _batalkan() async {
    await jalankan(context, () => ref.read(klienApiProvider).post('/impor/${_hasil!['id']}/batalkan'));
    if (mounted) setState(() => _hasil = null);
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final h = _hasil;
    return Scaffold(
      appBar: AppBar(title: const Text('Impor CSV/Excel')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'katalog', label: Text('Katalog produk')),
              ButtonSegment(value: 'stok_awal', label: Text('Stok awal')),
              ButtonSegment(value: 'pelanggan', label: Text('Pelanggan & bon')),
            ],
            selected: {_jenis},
            onSelectionChanged: h == null
                ? (v) {
                    setState(() => _jenis = v.first);
                    _muatTemplat();
                  }
                : null,
          ),
          const SizedBox(height: 16),
          Text('Kolom berkas', style: teks.titleSmall),
          const SizedBox(height: 4),
          Text(_kolom.isEmpty ? 'Memuat…' : _kolom.join(', ')),
          const SizedBox(height: 4),
          Text(_keterangan[_jenis]!),
          const SizedBox(height: 4),
          Text('Baris pertama harus nama kolom. Angka boleh memakai titik ribuan (25.000). Tanggal: 2027-03-31 atau 31/03/2027.', style: teks.bodySmall),
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: _templat[_jenis] == null ? null : _simpanTemplat,
              icon: const Icon(Icons.download),
              label: const Text('Simpan templat berisi contoh'),
            ),
          ),
          const SizedBox(height: 8),
          if (h == null)
            FilledButton.icon(
              onPressed: _sibuk ? null : _pilihBerkas,
              icon: const Icon(Icons.upload_file),
              label: Text(_sibuk ? 'Memeriksa…' : 'Pilih berkas dan periksa'),
            )
          else ...[
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(child: Text(h['nama_file'] as String, style: teks.titleMedium)),
                        BadgeStatus(switch (h['status']) {
                          'diterapkan' => 'Diterapkan',
                          'dibatalkan' => 'Dibatalkan',
                          _ => 'Pratinjau',
                        }, jenis: h['status'] == 'diterapkan' ? JenisStatus.sukses : JenisStatus.info),
                      ],
                    ),
                    const SizedBox(height: 8),
                    for (final e in (h['ringkasan'] as Map).entries)
                      Text('${e.key.toString().replaceAll('_', ' ')}: ${e.value is List ? (e.value as List).join(', ') : e.value}'),
                  ],
                ),
              ),
            ),
            for (final g in (h['galat'] as List? ?? []).cast<Map>()) Padding(padding: const EdgeInsets.only(top: 8), child: KotakGalat(g['pesan'] as String)),
            for (final p in (h['peringatan'] as List? ?? []).cast<Map>())
              ListTile(
                dense: true,
                leading: const Icon(Icons.warning_amber, color: WarnaTani.gabah500),
                title: Text(p['pesan'] as String),
              ),
            const SizedBox(height: 16),
            Row(
              children: [
                if (h['status'] == 'pratinjau') ...[
                  FilledButton(onPressed: (h['bisa_diterapkan'] == true && !_sibuk) ? _terapkan : null, child: const Text('Terapkan')),
                  const SizedBox(width: 12),
                  TextButton(onPressed: _sibuk ? null : _batalkan, child: const Text('Batalkan')),
                ] else
                  FilledButton.tonal(onPressed: () => setState(() => _hasil = null), child: const Text('Impor berkas lain')),
              ],
            ),
            if (h['bisa_diterapkan'] != true && h['status'] == 'pratinjau')
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text('Perbaiki semua galat di berkas lalu unggah ulang.', style: teks.bodySmall),
              ),
          ],
        ],
      ),
    );
  }
}
