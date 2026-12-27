import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../transaksi/dialog_pelanggan.dart' show labelTingkat;
import '../transaksi/state.dart';
import '../umum/kolom_rupiah.dart';

final pengajuanSayaProvider = FutureProvider<List<Persetujuan>>((ref) => ref.watch(apiKasirProvider).pengajuanSaya());

/// Menu Stok: cek stok (cabang ini + lokasi lain per batch ED), ajukan perubahan harga, cetak label, pengajuan saya.
class LayarStok extends StatelessWidget {
  const LayarStok({super.key});

  @override
  Widget build(BuildContext context) => const DefaultTabController(
        length: 2,
        child: Column(children: [
          TabBar(tabs: [Tab(text: 'Cek stok'), Tab(text: 'Pengajuan saya')]),
          Expanded(child: TabBarView(children: [_CekStok(), _PengajuanSaya()])),
        ]),
      );
}

String _tgl(String? iso) {
  if (iso == null) return 'tanpa ED';
  final d = DateTime.parse(iso);
  return 'ED ${d.day.toString().padLeft(2, '0')}-${d.month.toString().padLeft(2, '0')}-${d.year}';
}

class _CekStok extends ConsumerStatefulWidget {
  const _CekStok();

  @override
  ConsumerState<_CekStok> createState() => _CekStokState();
}

class _CekStokState extends ConsumerState<_CekStok> {
  final _c = TextEditingController();
  List<ProdukKatalog> _hasil = const [];
  ProdukKatalog? _pilih;
  List<BatchStokInfo>? _batch;
  List<Map<String, dynamic>> _perjalanan = const [];
  String? _galatBatch;
  var _sini = 'cabang ini';

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  void _cari(String t) {
    final k = ref.read(katalogProvider);
    final barcode = k.cariBarcode(t);
    setState(() => _hasil = barcode != null ? [barcode.produk] : k.cariNama(t));
  }

  Future<void> _buka(ProdukKatalog p) async {
    setState(() { _pilih = p; _batch = null; _galatBatch = null; });
    try {
      final (b, jalan) = await ref.read(apiKasirProvider).stokPerBatch(p.id);
      if (mounted && _pilih?.id == p.id) setState(() { _batch = b; _perjalanan = jalan; });
    } on GalatApi catch (e) {
      if (mounted) setState(() => _galatBatch = e.pesan);
    }
  }

  @override
  Widget build(BuildContext context) {
    final lokasi = ref.watch(sesiProvider).perangkat?.lokasi;
    final lokasiSaya = lokasi?.id;
    _sini = lokasi?.adalahPusat ?? false ? 'pusat' : 'cabang ini';
    return Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      SizedBox(
        width: 380,
        child: Column(children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(prefixIcon: Icon(Icons.search), hintText: 'Scan atau ketik nama barang'), onChanged: _cari),
          ),
          Expanded(
            child: ListView(children: [
              for (final p in _hasil)
                ListTile(selected: p.id == _pilih?.id, title: Text(p.nama), subtitle: Text('Stok $_sini: ${FormatTani.jumlah(p.stok)}${p.adaJatahCabang ? ' · bisa dijual ${FormatTani.jumlah(p.bisaDijual)}' : ''}'), onTap: () => _buka(p)),
            ]),
          ),
        ]),
      ),
      const VerticalDivider(width: 1),
      Expanded(child: _pilih == null ? const StatusKosong(pesan: 'Pilih barang untuk melihat stok dan harga.') : _detail(_pilih!, lokasiSaya)),
    ]);
  }

  Widget _detail(ProdukKatalog p, int? lokasiSaya) {
    final perLokasi = <String, List<BatchStokInfo>>{};
    for (final b in _batch ?? const <BatchStokInfo>[]) {
      (perLokasi[b.namaLokasi] ??= []).add(b);
    }
    return ListView(padding: const EdgeInsets.all(24), children: [
      Text(p.nama, style: Theme.of(context).textTheme.headlineSmall),
      if (p.merek != null) Text(p.merek!, style: const TextStyle(color: WarnaTani.arang600)),
      const SizedBox(height: 16),
      const Text('Harga', style: TextStyle(fontWeight: FontWeight.w700)),
      for (final s in p.satuan)
        Text('${s.nama}: Eceran ${FormatTani.rupiah(s.harga['eceran']!.harga)} · Langganan ${FormatTani.rupiah(s.harga['langganan']!.harga)} · Grosir ${FormatTani.rupiah(s.harga['grosir']!.harga)}'),
      const SizedBox(height: 16),
      const Text('Stok per lokasi', style: TextStyle(fontWeight: FontWeight.w700)),
      if (p.adaJatahCabang)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Align(
            alignment: Alignment.centerLeft,
            child: BadgeStatus('${FormatTani.jumlah(p.jatahCabang)} sudah disetujui untuk cabang, bisa dijual ${FormatTani.jumlah(p.bisaDijual)}', jenis: JenisStatus.peringatan),
          ),
        ),
      if (_galatBatch != null) KotakGalat(_galatBatch!),
      if (_batch == null && _galatBatch == null) const Padding(padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
      if (_batch != null && _batch!.isEmpty) const Text('Tidak ada stok di lokasi mana pun.'),
      for (final e in perLokasi.entries)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(e.key + (e.value.first.lokasiId == lokasiSaya ? ' ($_sini)' : ''), style: const TextStyle(fontWeight: FontWeight.w600)),
            for (final b in e.value) Text('   ${FormatTani.jumlah(b.jumlah)} · ${_tgl(b.kedaluwarsa)}${b.kondisi != 'baik' ? ' · ${b.kondisi}' : ''}'),
          ]),
        ),
      for (final j in _perjalanan.where((j) => (j['tujuan'] as Map)['id'] == lokasiSaya))
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Row(children: [
            const BadgeStatus('Dalam perjalanan', jenis: JenisStatus.info),
            const SizedBox(width: 8),
            Text('${FormatTani.jumlah(j['jumlah'] as String)} ke $_sini · ${j['nomor']}'),
          ]),
        ),
      const SizedBox(height: 24),
      Wrap(spacing: 12, children: [
        FilledButton(onPressed: () => _ajukan(p), child: const Text('Ajukan perubahan harga')),
        OutlinedButton(onPressed: () => _label(p), child: const Text('Cetak label')),
      ]),
    ]);
  }

  Future<void> _ajukan(ProdukKatalog p) async {
    final ok = await showDialog<bool>(context: context, builder: (_) => _DialogAjukanHarga(produk: p, api: ref.read(apiKasirProvider)));
    if (ok == true) {
      ref.invalidate(pengajuanSayaProvider);
      if (mounted) tampilkanToast(context, 'Pengajuan dikirim. Menunggu persetujuan Owner.');
    }
  }

  Future<void> _label(ProdukKatalog p) async {
    final dengan = p.satuan.where((s) => s.barcode != null).toList();
    if (dengan.isEmpty) {
      tampilkanToast(context, 'Barang ini belum punya barcode.', galat: true);
      return;
    }
    final r = await showDialog<(SatuanKatalog, int)>(context: context, builder: (_) => _DialogLabel(satuan: dengan));
    if (r == null) return;
    try {
      await ref.read(layananStrukProvider).cetakLabel(nama: '${p.nama} (${r.$1.nama})', barcode: r.$1.barcode!, harga: r.$1.harga['eceran']!.harga, salinan: r.$2);
      if (mounted) tampilkanToast(context, 'Label dikirim ke printer.');
    } on Object catch (e) {
      if (mounted) tampilkanToast(context, e.toString().replaceFirst('Exception: ', ''), galat: true);
    }
  }
}

class _DialogAjukanHarga extends StatefulWidget {
  const _DialogAjukanHarga({required this.produk, required this.api});

  final ProdukKatalog produk;
  final ApiKasir api;

  @override
  State<_DialogAjukanHarga> createState() => _DialogAjukanHargaState();
}

class _DialogAjukanHargaState extends State<_DialogAjukanHarga> {
  late SatuanKatalog _satuan = widget.produk.satuan.firstWhere((s) => s.adalahDasar, orElse: () => widget.produk.satuan.first);
  var _tingkat = 'eceran';
  var _harga = 0;
  DateTime? _sampai;
  final _alasan = TextEditingController();
  String? _galat;
  var _sibuk = false;

  @override
  void dispose() {
    _alasan.dispose();
    super.dispose();
  }

  bool get _bisa => _harga > 0 && _alasan.text.trim().isNotEmpty && !_sibuk;

  Future<void> _kirim() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      await widget.api.ajukanHarga(
        satuanId: _satuan.id,
        tingkat: _tingkat,
        hargaBaru: _harga,
        alasan: _alasan.text.trim(),
        berlakuSampai: _sampai == null ? null : '${_sampai!.year}-${_sampai!.month.toString().padLeft(2, '0')}-${_sampai!.day.toString().padLeft(2, '0')}',
      );
      if (mounted) Navigator.of(context).pop(true);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text('Ajukan harga: ${widget.produk.nama}'),
        content: SizedBox(
          width: 420,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
              DropdownButtonFormField<SatuanKatalog>(
              isExpanded: true,
                initialValue: _satuan,
                decoration: const InputDecoration(labelText: 'Satuan'),
                items: [for (final s in widget.produk.satuan) DropdownMenuItem(value: s, child: Text(s.nama))],
                onChanged: (v) => setState(() => _satuan = v!),
              ),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
              isExpanded: true,
                initialValue: _tingkat,
                decoration: const InputDecoration(labelText: 'Tingkat harga'),
                items: [for (final t in ['eceran', 'langganan', 'grosir']) DropdownMenuItem(value: t, child: Text(labelTingkat(t)))],
                onChanged: (v) => setState(() => _tingkat = v!),
              ),
              const SizedBox(height: 8),
              Text('Harga sekarang: ${FormatTani.rupiah(_satuan.harga[_tingkat]!.harga)}', style: const TextStyle(color: WarnaTani.arang600)),
              KolomRupiah(label: 'Harga baru', autofocus: true, saatUbah: (n) => setState(() => _harga = n)),
              const SizedBox(height: 8),
              Text(_sampai == null ? 'Berlaku: permanen' : 'Berlaku sampai ${_sampai!.day}-${_sampai!.month}-${_sampai!.year}'),
              Wrap(children: [
                TextButton(
                  onPressed: () async {
                    final d = await showDatePicker(context: context, initialDate: DateTime.now().add(const Duration(days: 7)), firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 365)));
                    if (d != null) setState(() => _sampai = d);
                  },
                  child: const Text('Atur masa berlaku'),
                ),
                if (_sampai != null) TextButton(onPressed: () => setState(() => _sampai = null), child: const Text('Jadikan permanen')),
              ]),
              TextField(controller: _alasan, decoration: const InputDecoration(labelText: 'Alasan (mis. toko sebelah jual lebih murah)'), onChanged: (_) => setState(() {})),
            ]),
          ),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _bisa ? _kirim : null, child: const Text('Kirim pengajuan')),
        ],
      );
}

class _DialogLabel extends StatefulWidget {
  const _DialogLabel({required this.satuan});

  final List<SatuanKatalog> satuan;

  @override
  State<_DialogLabel> createState() => _DialogLabelState();
}

class _DialogLabelState extends State<_DialogLabel> {
  late SatuanKatalog _s = widget.satuan.first;
  var _salinan = 1;

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Cetak label'),
        content: SizedBox(
          width: 340,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            DropdownButtonFormField<SatuanKatalog>(
              isExpanded: true,
              initialValue: _s,
              decoration: const InputDecoration(labelText: 'Satuan'),
              items: [for (final s in widget.satuan) DropdownMenuItem(value: s, child: Text('${s.nama} · ${s.barcode}'))],
              onChanged: (v) => setState(() => _s = v!),
            ),
            const SizedBox(height: 12),
            Row(children: [
              const Expanded(child: Text('Jumlah label')),
              IconButton(onPressed: _salinan > 1 ? () => setState(() => _salinan--) : null, icon: const Icon(Icons.remove)),
              Text('$_salinan', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
              IconButton(onPressed: _salinan < 50 ? () => setState(() => _salinan++) : null, icon: const Icon(Icons.add)),
            ]),
            Text('Harga di label: ${FormatTani.rupiah(_s.harga['eceran']!.harga)} (Eceran)', style: const TextStyle(color: WarnaTani.arang600)),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.of(context).pop((_s, _salinan)), child: const Text('Cetak')),
        ],
      );
}

class _PengajuanSaya extends ConsumerWidget {
  const _PengajuanSaya();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final d = ref.watch(pengajuanSayaProvider);
    return d.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat pengajuan.', aksi: () => ref.invalidate(pengajuanSayaProvider)),
      data: (l) => l.isEmpty
          ? const StatusKosong(pesan: 'Belum ada pengajuan harga.')
          : ListView(children: [
              for (final p in l)
                ListTile(
                  title: Text('${p.data['nama_produk']} (${p.data['satuan']}) → ${FormatTani.rupiah(p.data['harga_baru'] as int)}'),
                  subtitle: Text('${labelTingkat(p.data['tingkat'] as String)} · ${p.data['alasan'] ?? ''}${p.catatan != null ? ' · Catatan: ${p.catatan}' : ''}'),
                  trailing: BadgeStatus(
                    switch (p.status) { 'menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', _ => 'Dibatalkan' },
                    jenis: switch (p.status) { 'menunggu' => JenisStatus.peringatan, 'disetujui' => JenisStatus.sukses, _ => JenisStatus.bahaya },
                  ),
                ),
            ]),
    );
  }
}
