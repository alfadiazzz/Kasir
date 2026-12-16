import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'layar/beranda.dart';
import 'layar/data.dart';

/// Navigasi desain.md §5.1: HP = tab bawah, Mac/layar lebar = sidebar kiri.
/// Tahap 1: Beranda (ringkas) · Data · Akun. Persetujuan & Laporan menyusul (Tahap 2 & 5).
class KerangkaManajemen extends ConsumerStatefulWidget {
  const KerangkaManajemen({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<KerangkaManajemen> createState() => _KerangkaManajemenState();
}

class _KerangkaManajemenState extends ConsumerState<KerangkaManajemen> {
  int _tab = 0;

  static const _menu = [
    (Icons.home_outlined, Icons.home, 'Beranda'),
    (Icons.inventory_2_outlined, Icons.inventory_2, 'Data'),
    (Icons.person_outline, Icons.person, 'Akun'),
  ];

  @override
  Widget build(BuildContext context) {
    final halaman = [LayarBeranda(sesi: widget.sesi), LayarData(sesi: widget.sesi), _LayarAkunSaya(sesi: widget.sesi)][_tab];
    final lebar = MediaQuery.sizeOf(context).width >= 900;
    final terputus = ref.watch(koneksiProvider).value == false;

    final isi = Column(
      children: [
        BilahKoneksi(terputus: terputus),
        Expanded(child: halaman),
      ],
    );
    if (lebar) {
      return Scaffold(
        body: Row(
          children: [
            NavigationRail(
              selectedIndex: _tab,
              onDestinationSelected: (i) => setState(() => _tab = i),
              labelType: NavigationRailLabelType.all,
              leading: const Padding(padding: EdgeInsets.symmetric(vertical: 16), child: LogoTani(ukuran: 36, denganTeks: false)),
              destinations: [for (final (a, b, l) in _menu) NavigationRailDestination(icon: Icon(a), selectedIcon: Icon(b), label: Text(l))],
            ),
            const VerticalDivider(width: 1),
            Expanded(child: isi),
          ],
        ),
      );
    }
    return Scaffold(
      body: SafeArea(child: isi),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [for (final (a, b, l) in _menu) NavigationDestination(icon: Icon(a), selectedIcon: Icon(b), label: l)],
      ),
    );
  }
}

class _LayarAkunSaya extends ConsumerWidget {
  const _LayarAkunSaya({required this.sesi});

  final StatusSesi sesi;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = sesi.pengguna!;
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        Text(p.nama, style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 4),
        Text(p.peranLabel, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: WarnaTani.arang600)),
        const SizedBox(height: 8),
        Text('Perangkat: ${sesi.perangkat?.nama ?? '-'}', style: Theme.of(context).textTheme.bodySmall),
        const SizedBox(height: 32),
        OutlinedButton.icon(onPressed: () => ref.read(sesiProvider.notifier).keluar(), icon: const Icon(Icons.logout), label: const Text('Keluar')),
      ],
    );
  }
}
