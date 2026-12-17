import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'layar/beranda.dart';
import 'layar/data.dart';
import 'layar/persetujuan.dart';
import 'layar/stok.dart';

/// Navigasi desain.md §5.1: HP = tab bawah, Mac/layar lebar = sidebar kiri.
/// Beranda · Persetujuan (Owner/Admin, dengan badge jumlah menunggu) · Stok · Data · Akun. Laporan menyusul (Tahap 5).
class KerangkaManajemen extends ConsumerStatefulWidget {
  const KerangkaManajemen({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<KerangkaManajemen> createState() => _KerangkaManajemenState();
}

class _KerangkaManajemenState extends ConsumerState<KerangkaManajemen> {
  int _tab = 0;

  List<(IconData, IconData, String, Widget)> get _menu => [
        (LucideIcons.house, LucideIcons.house, 'Beranda', LayarBeranda(sesi: widget.sesi)),
        if (widget.sesi.boleh('persetujuan.lihat')) (LucideIcons.clipboardCheck, LucideIcons.clipboardCheck, 'Persetujuan', LayarPersetujuan(sesi: widget.sesi)),
        if (widget.sesi.boleh('suratjalan.lihat')) (LucideIcons.warehouse, LucideIcons.warehouse, 'Stok', LayarStokMenu(sesi: widget.sesi)),
        (LucideIcons.database, LucideIcons.database, 'Data', LayarData(sesi: widget.sesi)),
        (LucideIcons.user, LucideIcons.user, 'Akun', _LayarAkunSaya(sesi: widget.sesi)),
      ];

  /// Ikon dengan badge jumlah pengajuan yang menunggu (diperbarui saat aplikasi dibuka/ditarik; push di Tahap 5).
  Widget _ikon(IconData ikon, String label) {
    if (label != 'Persetujuan') return Icon(ikon);
    final n = ref.watch(persetujuanMenungguProvider).value?.length ?? 0;
    return Badge(isLabelVisible: n > 0, label: Text('$n'), child: Icon(ikon));
  }

  @override
  Widget build(BuildContext context) {
    final menu = _menu;
    final halaman = menu[_tab.clamp(0, menu.length - 1)].$4;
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
              destinations: [for (final (a, b, l, _) in menu) NavigationRailDestination(icon: _ikon(a, l), selectedIcon: _ikon(b, l), label: Text(l))],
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
        destinations: [for (final (a, b, l, _) in menu) NavigationDestination(icon: _ikon(a, l), selectedIcon: _ikon(b, l), label: l)],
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
        OutlinedButton.icon(onPressed: () => ref.read(sesiProvider.notifier).keluar(), icon: const Icon(LucideIcons.logOut), label: const Text('Keluar')),
      ],
    );
  }
}
