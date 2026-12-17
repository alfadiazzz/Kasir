import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../tema/tema.dart';
import '../tema/warna.dart';

/// Status konsisten di semua aplikasi (desain.md §2.5): warna + ikon + teks, tidak pernah warna saja.
enum JenisStatus { sukses, peringatan, bahaya, info }

class BadgeStatus extends StatelessWidget {
  const BadgeStatus(this.teks, {super.key, this.jenis = JenisStatus.sukses});

  final String teks;
  final JenisStatus jenis;

  @override
  Widget build(BuildContext context) {
    final (latar, depan, ikon) = switch (jenis) {
      JenisStatus.sukses => (WarnaTani.daun100, WarnaTani.daun700, LucideIcons.circleCheck),
      JenisStatus.peringatan => (WarnaTani.gabah100, WarnaTani.arang900, LucideIcons.clock),
      JenisStatus.bahaya => (WarnaTani.bata100, WarnaTani.bata600, LucideIcons.circleAlert),
      JenisStatus.info => (WarnaTani.langit100, WarnaTani.langit600, LucideIcons.info),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(color: latar, borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(ikon, size: 16, color: depan),
        const SizedBox(width: 4),
        Flexible(child: Text(teks, style: TextStyle(color: depan, fontWeight: FontWeight.w600, fontSize: 13))),
      ]),
    );
  }
}

/// Logo sederhana: daun dalam lingkaran daun-700 + "Tani 99" (desain.md §2.4).
class LogoTani extends StatelessWidget {
  const LogoTani({super.key, this.ukuran = 40, this.denganTeks = true, this.warnaTeks = WarnaTani.arang900});

  final double ukuran;
  final bool denganTeks;
  final Color warnaTeks;

  @override
  Widget build(BuildContext context) {
    final lingkaran = Container(
      width: ukuran,
      height: ukuran,
      decoration: const BoxDecoration(color: WarnaTani.daun700, shape: BoxShape.circle),
      child: Icon(LucideIcons.leaf, color: WarnaTani.putih, size: ukuran * 0.6),
    );
    if (!denganTeks) return lingkaran;
    return Row(mainAxisSize: MainAxisSize.min, children: [
      lingkaran,
      SizedBox(width: ukuran * 0.25),
      Text('Tani 99', style: TextStyle(fontSize: ukuran * 0.55, fontWeight: FontWeight.w700, color: warnaTeks)),
    ]);
  }
}

/// Bilah tipis bata-600 saat koneksi putus (desain.md §6).
class BilahKoneksi extends StatelessWidget {
  const BilahKoneksi({super.key, required this.terputus, this.pesan = 'Koneksi terputus — data akan dikirim otomatis saat tersambung'});

  final bool terputus;
  final String pesan;

  @override
  Widget build(BuildContext context) {
    if (!terputus) return const SizedBox.shrink();
    return Semantics(
      liveRegion: true,
      child: Container(
        width: double.infinity,
        color: WarnaTani.bata600,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        child: Row(children: [
          const Icon(LucideIcons.wifiOff, color: WarnaTani.putih, size: 16),
          const SizedBox(width: 8),
          Expanded(child: Text(pesan, style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w600))),
        ]),
      ),
    );
  }
}

/// Kotak pesan galat di dalam formulir/layar.
class KotakGalat extends StatelessWidget {
  const KotakGalat(this.pesan, {super.key});

  final String pesan;

  @override
  Widget build(BuildContext context) => Container(
        width: double.infinity,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: WarnaTani.bata100, borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Icon(LucideIcons.circleAlert, color: WarnaTani.bata600, size: 20),
          const SizedBox(width: 8),
          Expanded(child: Text(pesan, style: const TextStyle(color: WarnaTani.bata600, fontWeight: FontWeight.w600))),
        ]),
      );
}

/// Kalimat singkat + satu aksi (desain.md §6).
class StatusKosong extends StatelessWidget {
  const StatusKosong({super.key, required this.pesan, this.aksi, this.labelAksi});

  final String pesan;
  final VoidCallback? aksi;
  final String? labelAksi;

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(pesan, textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyLarge?.copyWith(color: WarnaTani.arang600)),
            if (aksi != null) ...[
              const SizedBox(height: 16),
              OutlinedButton(onPressed: aksi, child: Text(labelAksi ?? 'Coba lagi')),
            ],
          ]),
        ),
      );
}

/// Toast hijau/merah singkat.
void tampilkanToast(BuildContext context, String pesan, {bool galat = false}) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
    content: Row(children: [
      Icon(galat ? LucideIcons.circleAlert : LucideIcons.circleCheck, color: WarnaTani.putih),
      const SizedBox(width: 8),
      Expanded(child: Text(pesan)),
    ]),
    backgroundColor: galat ? WarnaTani.bata600 : WarnaTani.daun700,
  ));
}

/// Angka uang/stok besar, rata kanan, tabular.
class AngkaBesar extends StatelessWidget {
  const AngkaBesar(this.teks, {super.key, this.ukuran = 48, this.warna = WarnaTani.daun700});

  final String teks;
  final double ukuran;
  final Color warna;

  @override
  Widget build(BuildContext context) => Text(teks, textAlign: TextAlign.right, style: TemaTani.angkaBesar(ukuran: ukuran, warna: warna));
}
