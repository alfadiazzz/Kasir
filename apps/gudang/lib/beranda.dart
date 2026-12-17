import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'layar/barang_masuk.dart';
import 'layar/kirim.dart';
import 'layar/minta.dart';
import 'layar/stok.dart';
import 'layar/terima.dart';

/// Angka badge beranda, dimuat ulang setiap kembali ke beranda.
final ringkasanGudangProvider = FutureProvider.autoDispose<RingkasanGudang>((ref) => ref.watch(apiGudangProvider).ringkasan());

typedef MenuGudang = ({IconData ikon, String label, int Function(RingkasanGudang)? badge, Widget Function()? buka});

List<MenuGudang> menuUntuk(bool pusat) => [
      if (pusat) ...[
        (ikon: LucideIcons.packagePlus, label: 'Barang masuk (supplier)', badge: null, buka: () => const LayarBarangMasuk()),
        (ikon: LucideIcons.truck, label: 'Kirim ke cabang', badge: (r) => r.drafKirim + r.permintaanMenunggu, buka: () => const LayarDaftarKirim()),
        (ikon: LucideIcons.undo2, label: 'Terima retur cabang', badge: (r) => r.returMasuk, buka: () => const LayarDaftarTerima(arah: 'kembali')),
      ] else ...[
        (ikon: LucideIcons.truck, label: 'Terima kiriman', badge: (r) => r.suratJalanMasuk, buka: () => const LayarDaftarTerima(arah: 'kirim')),
      ],
      (ikon: LucideIcons.clipboardCheck, label: 'Stok opname', badge: null, buka: null),
      (ikon: LucideIcons.search, label: 'Cek stok', badge: null, buka: () => const LayarCekStok()),
      (ikon: LucideIcons.hourglass, label: 'Hampir ED', badge: (r) => r.hampirEd, buka: () => const LayarInfoStok(jenis: JenisInfo.hampirEd)),
      if (!pusat) ...[
        (ikon: LucideIcons.packageSearch, label: 'Minta barang', badge: null, buka: () => const LayarMinta()),
        (ikon: LucideIcons.undo2, label: 'Kirim balik ke pusat', badge: (r) => r.drafKirim, buka: () => const LayarDaftarKirim()),
      ],
      (ikon: LucideIcons.triangleAlert, label: 'Stok menipis', badge: (r) => r.menipis, buka: () => const LayarInfoStok(jenis: JenisInfo.menipis)),
    ];

class BerandaGudang extends ConsumerWidget {
  const BerandaGudang({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final lokasi = sesi.perangkat?.lokasi;
    final pusat = lokasi?.adalahPusat ?? false;
    final online = ref.watch(koneksiProvider).value ?? true;
    final ringkasan = ref.watch(ringkasanGudangProvider).value;
    return Scaffold(
      appBar: AppBar(
        backgroundColor: WarnaTani.daun700,
        foregroundColor: WarnaTani.putih,
        title: Text('📍 ${pusat ? 'GUDANG PUSAT' : (lokasi?.nama ?? '-')}', style: const TextStyle(fontWeight: FontWeight.w700)),
        actions: [
          PopupMenuButton<String>(
            onSelected: (v) {
              if (v == 'keluar') ref.read(sesiProvider.notifier).keluar();
              if (v == 'bunyi') BunyiPda.aktif = !BunyiPda.aktif;
            },
            itemBuilder: (_) => [
              PopupMenuItem(value: 'bunyi', child: Text(BunyiPda.aktif ? 'Matikan bunyi' : 'Nyalakan bunyi')),
              const PopupMenuItem(value: 'keluar', child: Text('Keluar')),
            ],
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(children: [Text(sesi.pengguna?.nama ?? ''), const Icon(LucideIcons.chevronDown)]),
            ),
          ),
        ],
      ),
      body: Column(children: [
        BilahKoneksi(terputus: !online, pesan: 'Koneksi terputus. Data tidak bisa dikirim sampai tersambung lagi.'),
        Expanded(
          child: RefreshIndicator(
            onRefresh: () => ref.refresh(ringkasanGudangProvider.future),
            child: GridView.count(
              padding: const EdgeInsets.all(16),
              crossAxisCount: 2,
              mainAxisSpacing: 12,
              crossAxisSpacing: 12,
              children: [
                for (final m in menuUntuk(pusat))
                  _Kartu(
                    ikon: m.ikon,
                    label: m.label,
                    badge: ringkasan == null ? 0 : (m.badge?.call(ringkasan) ?? 0),
                    onTap: m.buka == null
                        ? null
                        : () async {
                            await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => m.buka!()));
                            ref.invalidate(ringkasanGudangProvider);
                          },
                  ),
              ],
            ),
          ),
        ),
      ]),
    );
  }
}

class _Kartu extends StatelessWidget {
  const _Kartu({required this.ikon, required this.label, required this.badge, required this.onTap});

  final IconData ikon;
  final String label;
  final int badge;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      color: WarnaTani.putih,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Opacity(
            opacity: onTap == null ? 0.5 : 1,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
              Row(children: [
                Icon(ikon, size: 32, color: WarnaTani.daun700),
                const Spacer(),
                if (badge > 0)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                    decoration: BoxDecoration(color: WarnaTani.bata600, borderRadius: BorderRadius.circular(12)),
                    child: Text('$badge', style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w700)),
                  ),
              ]),
              Text(label, style: Theme.of(context).textTheme.titleMedium),
              if (onTap == null) Text('Hadir di Tahap 6', style: Theme.of(context).textTheme.bodySmall),
            ]),
          ),
        ),
      ),
    );
  }
}
