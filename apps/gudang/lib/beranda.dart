import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'layar/barang_masuk.dart';
import 'layar/kirim.dart';
import 'layar/minta.dart';
import 'layar/opname.dart';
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
      (ikon: LucideIcons.clipboardCheck, label: 'Stok opname', badge: (r) => r.opnameUlang, buka: () => const LayarOpname()),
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
    final daftar = menuUntuk(pusat);
    final jumlahGrid = daftar.length.isOdd ? daftar.length - 1 : daftar.length;
    final sisaBawah = daftar.length.isOdd ? daftar.last : null;

    Future<void> bukaMenu(Widget Function() pembuat) async {
      await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => pembuat()));
      ref.invalidate(ringkasanGudangProvider);
    }

    return Scaffold(
      appBar: AppBar(
        backgroundColor: WarnaTani.daun800,
        foregroundColor: WarnaTani.putih,
        toolbarHeight: 72,
        title: Text('📍 ${pusat ? 'GUDANG PUSAT' : (lokasi?.nama ?? '-')}', style: const TextStyle(fontWeight: FontWeight.w700)),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: PopupMenuButton<String>(
              onSelected: (v) {
                if (v == 'keluar') ref.read(sesiProvider.notifier).keluar();
                if (v == 'bunyi') BunyiPda.aktif = !BunyiPda.aktif;
              },
              itemBuilder: (_) => [
                PopupMenuItem(value: 'bunyi', child: Text(BunyiPda.aktif ? 'Matikan bunyi' : 'Nyalakan bunyi')),
                const PopupMenuItem(value: 'keluar', child: Text('Keluar')),
              ],
              child: Container(
                height: 44,
                padding: const EdgeInsets.symmetric(horizontal: 14),
                decoration: BoxDecoration(
                  color: WarnaTani.daun700,
                  borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
                ),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  Text(sesi.pengguna?.nama ?? '', style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w600)),
                  const SizedBox(width: 6),
                  const Icon(LucideIcons.chevronDown, size: 18, color: WarnaTani.putih),
                ]),
              ),
            ),
          ),
        ],
      ),
      body: Column(children: [
        BilahKoneksi(terputus: !online, pesan: 'Koneksi terputus. Data tidak bisa dikirim sampai tersambung lagi.'),
        Expanded(
          child: RefreshIndicator(
            onRefresh: () => ref.refresh(ringkasanGudangProvider.future),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                GridView.count(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  crossAxisCount: 2,
                  mainAxisSpacing: 12,
                  crossAxisSpacing: 12,
                  childAspectRatio: 1.05,
                  children: [
                    for (var i = 0; i < jumlahGrid; i++)
                      _Kartu(
                        ikon: daftar[i].ikon,
                        label: daftar[i].label,
                        badge: ringkasan == null ? 0 : (daftar[i].badge?.call(ringkasan) ?? 0),
                        utama: i == 0,
                        peringatan: daftar[i].label == 'Hampir ED',
                        onTap: daftar[i].buka == null ? null : () => bukaMenu(daftar[i].buka!),
                      ),
                  ],
                ),
                if (sisaBawah != null) ...[
                  const SizedBox(height: 12),
                  _KartuMendatar(
                    ikon: sisaBawah.ikon,
                    label: sisaBawah.label,
                    badge: ringkasan == null ? 0 : (sisaBawah.badge?.call(ringkasan) ?? 0),
                    onTap: sisaBawah.buka == null ? null : () => bukaMenu(sisaBawah.buka!),
                  ),
                ],
                const SizedBox(height: 16),
                const Center(
                  child: Text(
                    'Scanner barcode PDA aktif otomatis di setiap layar scan',
                    style: TextStyle(color: WarnaTani.arang600, fontSize: 12),
                    textAlign: TextAlign.center,
                  ),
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
  const _Kartu({
    required this.ikon,
    required this.label,
    required this.badge,
    required this.onTap,
    this.utama = false,
    this.peringatan = false,
  });

  final IconData ikon;
  final String label;
  final int badge;
  final VoidCallback? onTap;
  final bool utama;
  final bool peringatan;

  @override
  Widget build(BuildContext context) {
    final latar = utama ? WarnaTani.daun700 : (peringatan ? WarnaTani.gabah100 : WarnaTani.putih);
    final batas = utama ? WarnaTani.daun800 : (peringatan ? WarnaTani.gabah500 : WarnaTani.arang300);
    final warnaTeks = utama ? WarnaTani.putih : WarnaTani.arang900;
    final warnaIkon = utama ? WarnaTani.putih : (peringatan ? WarnaTani.tanah600 : WarnaTani.daun700);

    return Card(
      color: latar,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(UkuranTani.radiusKartu),
        side: BorderSide(color: batas, width: peringatan ? 1.2 : 1),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Opacity(
            opacity: onTap == null ? 0.5 : 1,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
              Row(children: [
                Icon(ikon, size: 30, color: warnaIkon),
                const Spacer(),
                if (badge > 0)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                    decoration: BoxDecoration(
                      color: utama ? WarnaTani.gabah500 : WarnaTani.bata600,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      '$badge',
                      style: TextStyle(color: utama ? WarnaTani.arang900 : WarnaTani.putih, fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka),
                    ),
                  ),
              ]),
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(label, style: Theme.of(context).textTheme.titleMedium?.copyWith(color: warnaTeks, fontWeight: FontWeight.w700)),
                if (onTap == null)
                  Text('Hadir di Tahap 6', style: Theme.of(context).textTheme.bodySmall?.copyWith(color: utama ? WarnaTani.daun100 : WarnaTani.arang600)),
              ]),
            ]),
          ),
        ),
      ),
    );
  }
}

class _KartuMendatar extends StatelessWidget {
  const _KartuMendatar({required this.ikon, required this.label, required this.badge, required this.onTap});

  final IconData ikon;
  final String label;
  final int badge;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      color: WarnaTani.putih,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(UkuranTani.radiusKartu),
        side: const BorderSide(color: WarnaTani.arang300),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
          child: Row(children: [
            Icon(ikon, size: 28, color: WarnaTani.daun700),
            const SizedBox(width: 14),
            Expanded(child: Text(label, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
            if (badge > 0)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                decoration: BoxDecoration(color: WarnaTani.bata600, borderRadius: BorderRadius.circular(12)),
                child: Text('$badge', style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka)),
              ),
          ]),
        ),
      ),
    );
  }
}
