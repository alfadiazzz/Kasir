import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../struk/printer_windows.dart';
import '../struk/setelan_perangkat.dart';
import '../transaksi/state.dart';

/// Nama printer terpasang di komputer ini (kosong di luar Windows).
final daftarPrinterProvider = FutureProvider<List<String>>((ref) async {
  try {
    return const PrinterWindows().daftar();
  } on UnsupportedError {
    return const <String>[];
  }
});

/// Pengaturan perangkat (desain §3, rencana C4-6): printer, lebar kertas, laci, bunyi, uji cetak.
class LayarPengaturan extends ConsumerWidget {
  const LayarPengaturan({super.key});

  Future<void> _uji(BuildContext context, WidgetRef ref, {required bool laci}) async {
    try {
      await ref.read(layananStrukProvider).ujiCetak(denganLaci: laci);
      if (context.mounted) tampilkanToast(context, laci ? 'Uji cetak + laci terkirim.' : 'Uji cetak terkirim.');
    } on Object catch (e) {
      if (context.mounted) tampilkanToast(context, e.toString().replaceFirst('Exception: ', ''), galat: true);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(setelanPerangkatProvider);
    final aksi = ref.read(setelanPerangkatProvider.notifier);
    final printer = ref.watch(daftarPrinterProvider).value ?? const <String>[];
    return ListView(padding: const EdgeInsets.all(24), children: [
      Text('Pengaturan perangkat', style: Theme.of(context).textTheme.headlineSmall),
      const SizedBox(height: 4),
      const Text('Disimpan di komputer ini saja.', style: TextStyle(color: WarnaTani.arang600)),
      const SizedBox(height: 24),
      DropdownButtonFormField<String?>(
        isExpanded: true,
        initialValue: printer.contains(s.printer) ? s.printer : null,
        decoration: const InputDecoration(labelText: 'Printer struk'),
        items: [
          const DropdownMenuItem(value: null, child: Text('Printer bawaan Windows')),
          for (final p in printer) DropdownMenuItem(value: p, child: Text(p)),
        ],
        onChanged: (v) => aksi.ubah(SetelanPerangkat(printer: v, lebarMm: s.lebarMm, laciOtomatis: s.laciOtomatis, bunyi: s.bunyi)),
      ),
      if (printer.isEmpty) const Padding(padding: EdgeInsets.only(top: 4), child: Text('Daftar printer hanya tersedia di Windows.', style: TextStyle(color: WarnaTani.arang600))),
      const SizedBox(height: 16),
      const Text('Lebar kertas', style: TextStyle(fontWeight: FontWeight.w600)),
      const SizedBox(height: 8),
      SegmentedButton<int>(
        segments: const [ButtonSegment(value: 58, label: Text('58 mm')), ButtonSegment(value: 80, label: Text('80 mm'))],
        selected: {s.lebarMm},
        onSelectionChanged: (v) => aksi.ubah(s.salin(lebarMm: v.first)),
      ),
      const SizedBox(height: 8),
      SwitchListTile(
        contentPadding: EdgeInsets.zero,
        value: s.laciOtomatis,
        title: const Text('Buka laci uang otomatis untuk pembayaran tunai'),
        onChanged: (v) => aksi.ubah(s.salin(laciOtomatis: v)),
      ),
      SwitchListTile(
        contentPadding: EdgeInsets.zero,
        value: s.bunyi,
        title: const Text('Bunyi bip saat scan'),
        onChanged: (v) => aksi.ubah(s.salin(bunyi: v)),
      ),
      const SizedBox(height: 16),
      Wrap(spacing: 12, children: [
        OutlinedButton.icon(onPressed: () => _uji(context, ref, laci: false), icon: const Icon(Icons.print_outlined), label: const Text('Uji cetak')),
        OutlinedButton.icon(onPressed: () => _uji(context, ref, laci: true), icon: const Icon(Icons.point_of_sale), label: const Text('Uji laci uang')),
      ]),
    ]);
  }
}
