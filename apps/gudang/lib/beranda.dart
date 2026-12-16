import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Menu beranda per jenis lokasi (desain.md §4.2). Semua menu dibuka di Tahap 3.
const menuCabang = <(IconData, String)>[
  (Icons.local_shipping_outlined, 'Terima kiriman'),
  (Icons.fact_check_outlined, 'Stok opname'),
  (Icons.search, 'Cek stok'),
  (Icons.hourglass_bottom, 'Hampir ED'),
  (Icons.move_to_inbox_outlined, 'Minta barang'),
];

const menuPusat = <(IconData, String)>[
  (Icons.add_business_outlined, 'Barang masuk (supplier)'),
  (Icons.local_shipping_outlined, 'Kirim ke cabang'),
  (Icons.assignment_return_outlined, 'Terima retur cabang'),
  (Icons.fact_check_outlined, 'Stok opname'),
  (Icons.search, 'Cek stok'),
  (Icons.hourglass_bottom, 'Hampir ED'),
];

class BerandaGudang extends ConsumerWidget {
  const BerandaGudang({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final lokasi = sesi.perangkat?.lokasi;
    final pusat = lokasi?.adalahPusat ?? false;
    final menu = pusat ? menuPusat : menuCabang;
    final online = ref.watch(koneksiProvider).value ?? true;
    return Scaffold(
      appBar: AppBar(
        backgroundColor: WarnaTani.daun700,
        foregroundColor: WarnaTani.putih,
        title: Text('📍 ${pusat ? 'GUDANG PUSAT' : (lokasi?.nama ?? '-')}', style: const TextStyle(fontWeight: FontWeight.w700)),
        actions: [
          PopupMenuButton<String>(
            onSelected: (_) => ref.read(sesiProvider.notifier).keluar(),
            itemBuilder: (_) => const [PopupMenuItem(value: 'keluar', child: Text('Keluar'))],
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(children: [Text(sesi.pengguna?.nama ?? ''), const Icon(Icons.arrow_drop_down)]),
            ),
          ),
        ],
      ),
      body: Column(children: [
        BilahKoneksi(terputus: !online, pesan: 'Koneksi terputus. Data tidak bisa dikirim sampai tersambung lagi.'),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: Text('Menu gudang dibuka di Tahap 3. Untuk sekarang perangkat ini sudah terdaftar dan siap dipakai.',
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: WarnaTani.arang600)),
        ),
        Expanded(
          child: GridView.count(
            padding: const EdgeInsets.all(16),
            crossAxisCount: 2,
            mainAxisSpacing: 12,
            crossAxisSpacing: 12,
            children: [for (final (ikon, label) in menu) _Kartu(ikon: ikon, label: label)],
          ),
        ),
      ]),
    );
  }
}

class _Kartu extends StatelessWidget {
  const _Kartu({required this.ikon, required this.label});

  final IconData ikon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Card(
      color: WarnaTani.putih,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Opacity(
          opacity: 0.5,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Icon(ikon, size: 32, color: WarnaTani.daun700),
            Text(label, style: Theme.of(context).textTheme.titleMedium),
            Text('Tahap 3', style: Theme.of(context).textTheme.bodySmall),
          ]),
        ),
      ),
    );
  }
}
