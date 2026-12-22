import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';
import 'periksa_opname.dart';

final persetujuanMenungguProvider = FutureProvider<List<Persetujuan>>((ref) => ref.watch(apiKasirProvider).persetujuanMenunggu());

/// Hak memutuskan per jenis (rencana Tahap 4 B1/B4): harga & bon = Owner, retur & opname = Owner/Admin.
const hakPutuskan = {'harga_cabang': 'harga.putuskan', 'bon_lewat_batas': 'persetujuan.bon', 'retur': 'persetujuan.retur', 'opname': 'persetujuan.opname'};
const _pemutus = {'harga_cabang': 'Owner', 'bon_lewat_batas': 'Owner', 'retur': 'Owner/Admin', 'opname': 'Owner/Admin'};
const _pesanSetuju = {
  'harga_cabang': 'Disetujui. Harga baru berlaku di cabang itu.',
  'bon_lewat_batas': 'Disetujui. Kasir bisa menyimpan bon ini.',
  'retur': 'Disetujui. Kasir memproses retur dan menyerahkan uangnya.',
};

/// Tab Persetujuan (desain §5.3). Setujui/Tolak hanya untuk yang berhak per jenis; yang lain hanya melihat.
/// Diperbarui otomatis tiap [segarkan] (30 detik) karena kasir menunggu jawaban.
class LayarPersetujuan extends ConsumerStatefulWidget {
  const LayarPersetujuan({super.key, required this.sesi, this.segarkan = const Duration(seconds: 30)});

  final StatusSesi sesi;
  final Duration segarkan;

  @override
  ConsumerState<LayarPersetujuan> createState() => _LayarPersetujuanState();
}

class _LayarPersetujuanState extends ConsumerState<LayarPersetujuan> {
  final _sibuk = <int>{};
  bool _riwayat = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(widget.segarkan, (_) => ref.invalidate(persetujuanMenungguProvider));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _putuskan(Persetujuan p, {required bool setuju}) async {
    final catatan = await showDialog<String>(context: context, builder: (_) => _DialogCatatan(setuju: setuju));
    if (catatan == null || !mounted) return;
    setState(() => _sibuk.add(p.id));
    final api = ref.read(apiKasirProvider);
    final ok = await jalankan(context, () async {
      final isi = catatan.isEmpty ? null : catatan;
      setuju ? await api.setujui(p.id, catatan: isi) : await api.tolak(p.id, catatan: isi);
      return true;
    }, sukses: setuju ? _pesanSetuju[p.jenis] ?? 'Disetujui.' : 'Ditolak.');
    if (!mounted) return;
    setState(() => _sibuk.remove(p.id));
    if (ok == true) ref.invalidate(persetujuanMenungguProvider);
  }

  Future<void> _periksa(Persetujuan p) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LayarPeriksaOpname(persetujuan: p)));
    if (mounted) ref.invalidate(persetujuanMenungguProvider);
  }

  @override
  Widget build(BuildContext context) => Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: SegmentedButton<bool>(
            segments: const [ButtonSegment(value: false, label: Text('Menunggu')), ButtonSegment(value: true, label: Text('Riwayat'))],
            selected: {_riwayat},
            onSelectionChanged: (s) => setState(() => _riwayat = s.single),
          ),
        ),
        Expanded(child: _riwayat ? const _Riwayat() : _menunggu()),
      ]);

  Widget _menunggu() {
    final d = ref.watch(persetujuanMenungguProvider);
    return RefreshIndicator(
      onRefresh: () async => ref.refresh(persetujuanMenungguProvider.future),
      child: d.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat persetujuan.', aksi: () => ref.invalidate(persetujuanMenungguProvider)),
        data: (l) => l.isEmpty
            ? ListView(children: const [SizedBox(height: 120), StatusKosong(pesan: 'Tidak ada yang menunggu persetujuan.')])
            : ListView(padding: const EdgeInsets.all(16), children: [
                for (final p in l)
                  if (widget.sesi.boleh(hakPutuskan[p.jenis] ?? '-') case final boleh)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: KartuPersetujuan(
                      persetujuan: p,
                      sibuk: _sibuk.contains(p.id),
                      saatPeriksa: boleh && p.jenis == 'opname' ? () => _periksa(p) : null,
                      saatSetuju: boleh ? () => _putuskan(p, setuju: true) : null,
                      saatTolak: boleh ? () => _putuskan(p, setuju: false) : null,
                      pemutus: _pemutus[p.jenis] ?? 'Owner',
                    ),
                  ),
              ]),
      ),
    );
  }
}

/// Keputusan yang sudah lewat: siapa memutuskan, kapan, dan catatannya. Terbaru dulu, 50 per muat.
class _Riwayat extends ConsumerStatefulWidget {
  const _Riwayat();

  @override
  ConsumerState<_Riwayat> createState() => _RiwayatState();
}

class _RiwayatState extends ConsumerState<_Riwayat> {
  final _isi = <Persetujuan>[];
  int _halaman = 0;
  bool _adaLagi = false;
  bool _memuat = true;
  String? _galat;

  @override
  void initState() {
    super.initState();
    _muat(1);
  }

  Future<void> _muat(int halaman) async {
    if (halaman > 1) setState(() => _memuat = true);
    try {
      final (l, lagi) = await ref.read(apiKasirProvider).riwayatPersetujuan(halaman);
      if (!mounted) return;
      setState(() {
        if (halaman == 1) _isi.clear();
        _isi.addAll(l);
        _halaman = halaman;
        _adaLagi = lagi;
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

  @override
  Widget build(BuildContext context) => RefreshIndicator(
        onRefresh: () => _muat(1),
        child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.all(16), children: [
          if (_galat != null) KotakGalat(_galat!, aksi: () => _muat(_halaman + 1), labelAksi: 'Coba lagi'),
          if (!_memuat && _isi.isEmpty && _galat == null) const Padding(padding: EdgeInsets.only(top: 80), child: StatusKosong(pesan: 'Belum ada keputusan.')),
          for (final p in _isi) Padding(padding: const EdgeInsets.only(bottom: 12), child: KartuPersetujuan(persetujuan: p)),
          if (_memuat) const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator())),
          if (_adaLagi && !_memuat) OutlinedButton(onPressed: () => _muat(_halaman + 1), child: const Text('Muat lebih banyak')),
        ]),
      );
}

class _DialogCatatan extends StatefulWidget {
  const _DialogCatatan({required this.setuju});

  final bool setuju;

  @override
  State<_DialogCatatan> createState() => _DialogCatatanState();
}

class _DialogCatatanState extends State<_DialogCatatan> {
  final _c = TextEditingController();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.setuju ? 'Setujui permintaan' : 'Tolak permintaan'),
        content: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Catatan untuk kasir (opsional)')),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.of(context).pop(_c.text.trim()), child: Text(widget.setuju ? 'Setujui' : 'Tolak')),
        ],
      );
}
