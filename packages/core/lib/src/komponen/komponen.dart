import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../tema/tema.dart';
import '../tema/warna.dart';

/// Status konsisten di semua aplikasi (desain.md §2.5): warna + ikon + teks, tidak pernah warna saja.
enum JenisStatus { sukses, peringatan, bahaya, info, aksen }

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
      JenisStatus.aksen => (WarnaTani.tanah100, WarnaTani.tanah600, LucideIcons.tag),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(color: latar, borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(ikon, size: 16, color: depan),
        const SizedBox(width: 5),
        Flexible(child: Text(teks, style: TextStyle(color: depan, fontWeight: FontWeight.w600, fontSize: 13))),
      ]),
    );
  }
}

/// Lencana pintasan keyboard kecil seperti `F2`, `F4`, `F12`, `Esc` (Figma 01 & 02).
class LencanaPintasan extends StatelessWidget {
  const LencanaPintasan(this.label, {super.key, this.terang = false});

  final String label;
  final bool terang;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: terang ? WarnaTani.putih.withValues(alpha: 0.16) : WarnaTani.krem50,
        borderRadius: BorderRadius.circular(6),
        border: Border.all(color: terang ? WarnaTani.putih.withValues(alpha: 0.3) : WarnaTani.arang300),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w700,
          color: terang ? WarnaTani.putih : WarnaTani.arang600,
          fontFeatures: TemaTani.angka,
        ),
      ),
    );
  }
}

/// Logo resmi Tani 99: vektor daun tunggal + garis tanah dalam lingkaran `daun-700` (atau hitam-putih struk).
class LogoTani extends StatelessWidget {
  const LogoTani({
    super.key,
    this.ukuran = 40,
    this.denganTeks = true,
    this.warnaTeks = WarnaTani.arang900,
    this.subjudul,
    this.warnaSubjudul,
    this.monokrom = false,
  });

  final double ukuran;
  final bool denganTeks;
  final Color warnaTeks;
  final String? subjudul;
  final Color? warnaSubjudul;
  final bool monokrom;

  @override
  Widget build(BuildContext context) {
    final lingkaran = Container(
      width: ukuran,
      height: ukuran,
      decoration: BoxDecoration(
        color: monokrom ? const Color(0xFF000000) : WarnaTani.daun700,
        shape: BoxShape.circle,
      ),
      alignment: Alignment.center,
      child: CustomPaint(
        size: Size.square(ukuran * 0.58),
        painter: const _LukisDaunTani(WarnaTani.putih),
      ),
    );
    if (!denganTeks) return lingkaran;
    return Row(mainAxisSize: MainAxisSize.min, children: [
      lingkaran,
      SizedBox(width: ukuran * 0.28),
      Flexible(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              monokrom ? 'TANI 99' : 'Tani 99',
              style: TextStyle(fontSize: ukuran * 0.52, fontWeight: FontWeight.w700, color: warnaTeks, height: 1.15),
            ),
            if (subjudul != null)
              Text(
                subjudul!,
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w400, color: warnaSubjudul ?? WarnaTani.arang600),
              ),
          ],
        ),
      ),
    ]);
  }
}

class _LukisDaunTani extends CustomPainter {
  const _LukisDaunTani(this.warna);

  final Color warna;

  @override
  void paint(Canvas canvas, Size size) {
    final sx = size.width / 24.0;
    final sy = size.height / 24.0;

    final daun = Path()
      ..moveTo(18.8 * sx, 4.5 * sy)
      ..cubicTo(13.2 * sx, 4.5 * sy, 7.4 * sx, 7.3 * sy, 5.7 * sx, 12.9 * sy)
      ..cubicTo(4.9 * sx, 15.4 * sy, 5.5 * sx, 17.5 * sy, 6.8 * sx, 19.0 * sy)
      ..cubicTo(8.3 * sx, 20.3 * sy, 10.4 * sx, 20.9 * sy, 12.9 * sx, 20.1 * sy)
      ..cubicTo(18.5 * sx, 18.4 * sy, 21.3 * sx, 12.6 * sy, 18.8 * sx, 4.5 * sy)
      ..close();

    final tulang = Path()
      ..moveTo(8.5 * sx, 16.8 * sy)
      ..cubicTo(10.4 * sx, 13.7 * sy, 13.1 * sx, 11.0 * sy, 16.4 * sx, 9.1 * sy)
      ..cubicTo(13.7 * sx, 11.7 * sy, 11.3 * sx, 14.3 * sy, 9.7 * sx, 17.7 * sy)
      ..close();

    final bentuk = Path.combine(PathOperation.difference, daun, tulang);
    canvas.drawPath(bentuk, Paint()..color = warna);

    final tanah = Path()
      ..moveTo(4.5 * sx, 20.4 * sy)
      ..quadraticBezierTo(8.5 * sx, 19.5 * sy, 13.5 * sx, 19.6 * sy);
    canvas.drawPath(
      tanah,
      Paint()
        ..color = warna
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.0 * sx
        ..strokeCap = StrokeCap.round,
    );
  }

  @override
  bool shouldRepaint(covariant _LukisDaunTani oldDelegate) => oldDelegate.warna != warna;
}

/// Bilah tipis bata-600 saat koneksi putus (desain.md §6 & Figma 00B).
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
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Row(children: [
          const Icon(LucideIcons.wifiOff, color: WarnaTani.putih, size: 16),
          const SizedBox(width: 8),
          Expanded(child: Text(pesan, style: const TextStyle(color: WarnaTani.putih, fontWeight: FontWeight.w600, fontSize: 13))),
        ]),
      ),
    );
  }
}

/// Kotak pesan galat di dalam formulir/layar dengan border `bata-600` + tombol aksi opsional (Figma 00B).
class KotakGalat extends StatelessWidget {
  const KotakGalat(this.pesan, {super.key, this.aksi, this.labelAksi});

  final String pesan;
  final VoidCallback? aksi;
  final String? labelAksi;

  @override
  Widget build(BuildContext context) => Container(
        width: double.infinity,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: WarnaTani.bata100,
          borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
          border: Border.all(color: WarnaTani.bata600, width: 1.2),
        ),
        child: Row(crossAxisAlignment: CrossAxisAlignment.center, children: [
          const Icon(LucideIcons.circleAlert, color: WarnaTani.bata600, size: 20),
          const SizedBox(width: 10),
          Expanded(child: Text(pesan, style: const TextStyle(color: WarnaTani.bata600, fontWeight: FontWeight.w600))),
          if (aksi != null && labelAksi != null) ...[
            const SizedBox(width: 12),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: WarnaTani.bata600,
                minimumSize: const Size(0, 36),
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              ),
              onPressed: aksi,
              child: Text(labelAksi!, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
            ),
          ],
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
