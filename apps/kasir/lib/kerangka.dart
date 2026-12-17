import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'kas/layar_kas.dart';
import 'pengaturan/layar_pengaturan.dart';
import 'stok/layar_stok.dart';
import 'transaksi/layar_transaksi.dart';

/// Menu sidebar Kasir (desain.md §3.1) dan tahap rilis tempat layarnya dibuat (prd.md §11).
const menuKasir = <(IconData, String, String)>[
  (Icons.shopping_cart_outlined, 'Kasir', 'Layar transaksi hadir di Tahap 2.'),
  (Icons.payments_outlined, 'Bon', 'Bon & pelunasan hadir di Tahap 4.'),
  (Icons.undo, 'Retur', 'Retur penjualan hadir di Tahap 4.'),
  (Icons.inventory_2_outlined, 'Stok', 'Cek stok & ajukan harga cabang.'),
  (Icons.receipt_long_outlined, 'Kas', 'Buka/tutup kas.'),
  (Icons.settings_outlined, 'Pengaturan', 'Printer struk & laci uang.'),
];

/// Kerangka aplikasi Kasir untuk Tahap 1: sidebar 72 px, area isi, bilah status bawah.
class KerangkaKasir extends ConsumerStatefulWidget {
  const KerangkaKasir({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<KerangkaKasir> createState() => _KerangkaKasirState();
}

class _KerangkaKasirState extends ConsumerState<KerangkaKasir> {
  var _pilih = 0;

  Widget _isi(String judul, String pesan) {
    if (_pilih == 0) return LayarTransaksi(saatBukaKas: () => setState(() => _pilih = menuKasir.indexWhere((m) => m.$2 == 'Kas')));
    if (judul == 'Pengaturan') return const LayarPengaturan();
    if (judul == 'Kas') return const LayarKas();
    if (judul == 'Stok') return const LayarStok();
    return Center(
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Text(judul, style: Theme.of(context).textTheme.headlineMedium),
        const SizedBox(height: 8),
        Text(pesan, style: Theme.of(context).textTheme.bodyLarge?.copyWith(color: WarnaTani.arang600)),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sesi = widget.sesi;
    final online = ref.watch(koneksiProvider).value ?? true;
    final (_, judul, pesan) = menuKasir[_pilih];
    return Scaffold(
      body: Row(children: [
        _Sidebar(pilih: _pilih, ubah: (i) => setState(() => _pilih = i)),
        Expanded(
          child: Column(children: [
            BilahKoneksi(terputus: !online, pesan: 'Koneksi ke server terputus. Transaksi tidak bisa disimpan sampai tersambung lagi.'),
            Expanded(child: _isi(judul, pesan)),
            _BilahStatus(sesi: sesi, online: online),
          ]),
        ),
      ]),
    );
  }
}

class _Sidebar extends StatelessWidget {
  const _Sidebar({required this.pilih, required this.ubah});

  final int pilih;
  final ValueChanged<int> ubah;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 72,
      color: WarnaTani.daun800,
      child: Column(children: [
        const SizedBox(height: 12),
        const LogoTani(ukuran: 40, denganTeks: false),
        const SizedBox(height: 16),
        for (var i = 0; i < menuKasir.length; i++)
          _ItemSidebar(ikon: menuKasir[i].$1, label: menuKasir[i].$2, aktif: i == pilih, tekan: () => ubah(i)),
      ]),
    );
  }
}

class _ItemSidebar extends StatelessWidget {
  const _ItemSidebar({required this.ikon, required this.label, required this.aktif, required this.tekan});

  final IconData ikon;
  final String label;
  final bool aktif;
  final VoidCallback tekan;

  @override
  Widget build(BuildContext context) {
    final warna = aktif ? WarnaTani.putih : WarnaTani.putih.withValues(alpha: 0.7);
    return Semantics(
      selected: aktif,
      button: true,
      child: InkWell(
        onTap: tekan,
        child: Container(
          width: 72,
          height: 64,
          decoration: BoxDecoration(
            color: aktif ? WarnaTani.daun700 : null,
            border: Border(left: BorderSide(color: aktif ? WarnaTani.gabah500 : Colors.transparent, width: 3)),
          ),
          child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(ikon, color: warna, size: 24),
            const SizedBox(height: 4),
            Text(label, style: TextStyle(color: warna, fontSize: 11, fontWeight: FontWeight.w600)),
          ]),
        ),
      ),
    );
  }
}

class _BilahStatus extends ConsumerWidget {
  const _BilahStatus({required this.sesi, required this.online});

  final StatusSesi sesi;
  final bool online;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final kecil = Theme.of(context).textTheme.bodySmall;
    return Container(
      height: 36,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      decoration: const BoxDecoration(color: WarnaTani.putih, border: Border(top: BorderSide(color: WarnaTani.arang300))),
      child: Row(children: [
        Icon(Icons.circle, size: 10, color: online ? WarnaTani.daun700 : WarnaTani.bata600),
        const SizedBox(width: 6),
        Text(online ? 'Online' : 'Terputus', style: kecil?.copyWith(fontWeight: FontWeight.w600)),
        const Spacer(),
        Text('Kasir: ${sesi.pengguna?.nama ?? '-'} · ${sesi.perangkat?.lokasi?.nama ?? '-'} · ${sesi.perangkat?.nama ?? ''}', style: kecil),
        const SizedBox(width: 12),
        TextButton.icon(
          onPressed: () => ref.read(sesiProvider.notifier).keluar(),
          icon: const Icon(Icons.logout, size: 16),
          label: const Text('Keluar'),
        ),
      ]),
    );
  }
}
