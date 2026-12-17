import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

final persetujuanMenungguProvider = FutureProvider<List<Persetujuan>>((ref) => ref.watch(apiKasirProvider).persetujuanMenunggu());

/// Tab Persetujuan (desain §5.3). Setujui/Tolak hanya untuk yang berhak memutuskan (Owner); Admin hanya melihat.
class LayarPersetujuan extends ConsumerStatefulWidget {
  const LayarPersetujuan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarPersetujuan> createState() => _LayarPersetujuanState();
}

class _LayarPersetujuanState extends ConsumerState<LayarPersetujuan> {
  final _sibuk = <int>{};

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
    }, sukses: setuju ? 'Disetujui. Harga baru berlaku di cabang itu.' : 'Ditolak.');
    if (!mounted) return;
    setState(() => _sibuk.remove(p.id));
    if (ok == true) ref.invalidate(persetujuanMenungguProvider);
  }

  @override
  Widget build(BuildContext context) {
    final d = ref.watch(persetujuanMenungguProvider);
    final boleh = widget.sesi.boleh('harga.putuskan');
    return RefreshIndicator(
      onRefresh: () async => ref.refresh(persetujuanMenungguProvider.future),
      child: d.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat persetujuan.', aksi: () => ref.invalidate(persetujuanMenungguProvider)),
        data: (l) => l.isEmpty
            ? ListView(children: const [SizedBox(height: 120), StatusKosong(pesan: 'Tidak ada yang menunggu persetujuan.')])
            : ListView(padding: const EdgeInsets.all(16), children: [
                for (final p in l)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: KartuPersetujuan(
                      persetujuan: p,
                      sibuk: _sibuk.contains(p.id),
                      saatSetuju: boleh ? () => _putuskan(p, setuju: true) : null,
                      saatTolak: boleh ? () => _putuskan(p, setuju: false) : null,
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
        title: const Text('Tolak pengajuan'),
        content: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Catatan untuk kasir (opsional)')),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.of(context).pop(_c.text.trim()), child: const Text('Tolak')),
        ],
      );
}
