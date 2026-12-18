import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

final persetujuanMenungguProvider = FutureProvider<List<Persetujuan>>((ref) => ref.watch(apiKasirProvider).persetujuanMenunggu());

/// Hak memutuskan per jenis (rencana Tahap 4 B1/B4): harga & bon = Owner, retur = Owner/Admin.
const hakPutuskan = {'harga_cabang': 'harga.putuskan', 'bon_lewat_batas': 'persetujuan.bon', 'retur': 'persetujuan.retur'};
const _pemutus = {'harga_cabang': 'Owner', 'bon_lewat_batas': 'Owner', 'retur': 'Owner/Admin'};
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
    String? catatan;
    if (!setuju) {
      catatan = await showDialog<String>(context: context, builder: (_) => const _DialogCatatan());
      if (catatan == null || !mounted) return;
    }
    setState(() => _sibuk.add(p.id));
    final api = ref.read(apiKasirProvider);
    final ok = await jalankan(context, () async {
      setuju ? await api.setujui(p.id) : await api.tolak(p.id, catatan: catatan!.isEmpty ? null : catatan);
      return true;
    }, sukses: setuju ? _pesanSetuju[p.jenis] ?? 'Disetujui.' : 'Ditolak.');
    if (!mounted) return;
    setState(() => _sibuk.remove(p.id));
    if (ok == true) ref.invalidate(persetujuanMenungguProvider);
  }

  @override
  Widget build(BuildContext context) {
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

class _DialogCatatan extends StatefulWidget {
  const _DialogCatatan();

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
        title: const Text('Tolak permintaan'),
        content: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Catatan untuk kasir (opsional)')),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.of(context).pop(_c.text.trim()), child: const Text('Tolak')),
        ],
      );
}
