import 'dart:async';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'layar/beranda.dart';
import 'layar/data.dart';
import 'layar/laporan.dart';
import 'layar/persetujuan.dart';
import 'layar/stok.dart';
import 'notifikasi.dart';

/// Navigasi desain.md §5.1: HP = tab bawah, Mac/layar lebar = sidebar kiri.
/// Beranda · Persetujuan (dengan badge jumlah menunggu) · Laporan · Data · Akun; Stok di sidebar Mac, di dalam Data pada HP.
class KerangkaManajemen extends ConsumerStatefulWidget {
  const KerangkaManajemen({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<KerangkaManajemen> createState() => _KerangkaManajemenState();
}

class _KerangkaManajemenState extends ConsumerState<KerangkaManajemen> {
  String _tab = 'Beranda';
  String? _laporanAwal;
  int _ketukanNotif = 0;
  final _langganan = <StreamSubscription<void>>[];

  @override
  void initState() {
    super.initState();
    unawaited(_mulaiNotif());
  }

  @override
  void dispose() {
    for (final l in _langganan) {
      l.cancel();
    }
    super.dispose();
  }

  void _pilihTab(String tab) => setState(() {
        _tab = tab;
        _laporanAwal = null;
      });

  void _bukaLaporan(String jenis) => setState(() {
        _tab = 'Laporan';
        _laporanAwal = jenis;
      });

  /// Dijalankan setiap kali seseorang masuk, supaya notifikasi mengikuti akun yang sedang dipakai di HP ini.
  Future<void> _mulaiNotif() async {
    final notif = ref.read(penerimaNotifProvider);
    if (notif == null || !widget.sesi.boleh('persetujuan.lihat')) return;
    _langganan.addAll([
      notif.alamatBaru.listen(_daftarkan),
      notif.masuk.listen((teks) {
        if (!mounted) return;
        ref.invalidate(persetujuanMenungguProvider);
        tampilkanToast(context, teks);
      }),
      notif.diketuk.listen((_) {
        if (!mounted) return;
        ref.invalidate(persetujuanMenungguProvider);
        Navigator.of(context).popUntil((r) => r.isFirst);
        setState(() {
          _tab = 'Persetujuan';
          _ketukanNotif++; // layar baru, supaya mulai dari Menunggu walau tadi di Riwayat
        });
      }),
    ]);
    final alamat = await notif.mulai();
    if (alamat != null) await _daftarkan(alamat);
  }

  Future<void> _daftarkan(String alamat) async {
    if (!mounted) return;
    try {
      await ref.read(apiManajemenProvider).daftarkanTokenPush(alamat, Platform.isIOS ? 'ios' : 'android');
    } on GalatApi {
      // Dicoba lagi saat aplikasi dibuka berikutnya; tab Persetujuan tetap menampilkan permintaan.
    }
  }

  List<(IconData, IconData, String, Widget)> _menu({required bool lebar}) => [
        (LucideIcons.house, LucideIcons.house, 'Beranda', LayarBeranda(sesi: widget.sesi, bukaPersetujuan: () => setState(() => _tab = 'Persetujuan'), bukaLaporan: _bukaLaporan)),
        if (widget.sesi.boleh('persetujuan.lihat')) (LucideIcons.clipboardCheck, LucideIcons.clipboardCheck, 'Persetujuan', LayarPersetujuan(key: ValueKey(_ketukanNotif), sesi: widget.sesi)),
        if (widget.sesi.boleh('laporan.lihat'))
          (LucideIcons.chartColumn, LucideIcons.chartColumn, 'Laporan', LayarLaporan(key: ValueKey(_laporanAwal), awal: _laporanAwal)),
        if (lebar && widget.sesi.boleh('suratjalan.lihat')) (LucideIcons.warehouse, LucideIcons.warehouse, 'Stok', LayarStokMenu(sesi: widget.sesi)),
        (LucideIcons.database, LucideIcons.database, 'Data', LayarData(sesi: widget.sesi, denganStok: !lebar)),
        (LucideIcons.user, LucideIcons.user, 'Akun', _LayarAkunSaya(sesi: widget.sesi)),
      ];

  /// Ikon dengan badge jumlah pengajuan yang menunggu (diperbarui saat aplikasi dibuka kembali, ditarik, atau ada notifikasi).
  Widget _ikon(IconData ikon, String label) {
    if (label != 'Persetujuan') return Icon(ikon);
    final n = ref.watch(persetujuanMenungguProvider).value?.length ?? 0;
    return Badge(isLabelVisible: n > 0, label: Text('$n'), child: Icon(ikon));
  }

  @override
  Widget build(BuildContext context) {
    final lebar = MediaQuery.sizeOf(context).width >= 900;
    final menu = _menu(lebar: lebar);
    // Jendela Mac yang dipersempit saat di Stok: pindah ke Data, tempat Stok berada pada layar sempit.
    var indeks = menu.indexWhere((m) => m.$3 == _tab);
    if (indeks < 0) indeks = menu.indexWhere((m) => m.$3 == 'Data');
    final halaman = menu[indeks].$4;
    final terputus = ref.watch(koneksiProvider).value == false;

    final isi = Column(
      children: [
        BilahKoneksi(terputus: terputus),
        Expanded(child: halaman),
      ],
    );
    if (lebar) {
      final nPersetujuan = ref.watch(persetujuanMenungguProvider).value?.length ?? 0;
      final pengguna = widget.sesi.pengguna;
      return Scaffold(
        body: Row(
          children: [
            Container(
              width: 220,
              color: WarnaTani.daun800,
              padding: const EdgeInsets.fromLTRB(14, 18, 14, 14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const LogoTani(
                    ukuran: 36,
                    warnaTeks: WarnaTani.putih,
                    subjudul: 'Manajemen',
                    warnaSubjudul: WarnaTani.daun100,
                  ),
                  const SizedBox(height: 18),
                  Divider(color: WarnaTani.putih.withValues(alpha: 0.14), height: 1),
                  const SizedBox(height: 14),
                  for (var i = 0; i < menu.length; i++)
                    _ItemSidebarManajemen(
                      ikon: menu[i].$1,
                      label: menu[i].$3,
                      aktif: i == indeks,
                      badge: menu[i].$3 == 'Persetujuan' ? nPersetujuan : 0,
                      onTap: () => _pilihTab(menu[i].$3),
                    ),
                  const Spacer(),
                  if (pengguna != null)
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: WarnaTani.daun700,
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Row(children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                pengguna.nama,
                                style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w700, fontSize: 13),
                                overflow: TextOverflow.ellipsis,
                              ),
                              Text(
                                pengguna.peranLabel,
                                style: const TextStyle(color: WarnaTani.daun100, fontSize: 11),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ],
                          ),
                        ),
                        IconButton(
                          tooltip: 'Keluar',
                          onPressed: () => ref.read(sesiProvider.notifier).keluar(),
                          icon: const Icon(LucideIcons.logOut, size: 18, color: WarnaTani.putih),
                        ),
                      ]),
                    ),
                ],
              ),
            ),
            Expanded(child: isi),
          ],
        ),
      );
    }
    return Scaffold(
      body: SafeArea(child: isi),
      bottomNavigationBar: NavigationBar(
        selectedIndex: indeks,
        onDestinationSelected: (i) => _pilihTab(menu[i].$3),
        destinations: [for (final (a, b, l, _) in menu) NavigationDestination(icon: _ikon(a, l), selectedIcon: _ikon(b, l), label: l)],
      ),
    );
  }
}

class _ItemSidebarManajemen extends StatelessWidget {
  const _ItemSidebarManajemen({
    required this.ikon,
    required this.label,
    required this.aktif,
    required this.badge,
    required this.onTap,
  });

  final IconData ikon;
  final String label;
  final bool aktif;
  final int badge;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final warna = aktif ? WarnaTani.putih : WarnaTani.putih.withValues(alpha: 0.78);
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Material(
        color: aktif ? WarnaTani.daun700 : Colors.transparent,
        borderRadius: BorderRadius.circular(8),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: SizedBox(
            height: 44,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 12),
              child: Row(children: [
                Icon(ikon, size: 20, color: warna),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    label,
                    style: TextStyle(color: warna, fontSize: 14, fontWeight: aktif ? FontWeight.w700 : FontWeight.w500),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                if (badge > 0)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                    decoration: BoxDecoration(color: WarnaTani.gabah500, borderRadius: BorderRadius.circular(12)),
                    child: Text(
                      '$badge',
                      style: const TextStyle(color: WarnaTani.arang900, fontSize: 12, fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka),
                    ),
                  ),
              ]),
            ),
          ),
        ),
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
