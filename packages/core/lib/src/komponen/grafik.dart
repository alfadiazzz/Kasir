import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../tema/tema.dart';
import '../tema/warna.dart';

/// Satu titik/batang: label pendek, nilai untuk panjangnya, dan teks yang dibaca orang.
class DataGrafik {
  const DataGrafik(this.label, this.nilai, this.teks);

  final String label;
  final num nilai;
  final String teks;
}

/// Batang mendatar satu warna (desain §5.2). Panjangnya sebanding dengan nilai terbesar; nilai negatif tidak berbatang.
class Batang extends StatelessWidget {
  const Batang({super.key, required this.nilai, required this.maks, this.tinggi = 10});

  final num nilai;
  final num maks;
  final double tinggi;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
        child: ClipRRect(
          borderRadius: BorderRadius.circular(4),
          child: Container(
            height: tinggi,
            color: WarnaTani.daun100,
            alignment: Alignment.centerLeft,
            child: FractionallySizedBox(widthFactor: maks <= 0 ? 0 : (nilai / maks).clamp(0, 1).toDouble(), child: Container(color: WarnaTani.daun700)),
          ),
        ),
      );
}

/// Grafik batang untuk perbandingan: label dan nilai tertulis di tiap baris, jadi tidak perlu sumbu.
class GrafikBatang extends StatelessWidget {
  const GrafikBatang(this.data, {super.key});

  final List<DataGrafik> data;

  @override
  Widget build(BuildContext context) {
    final maks = data.fold<num>(0, (m, d) => math.max(m, d.nilai));
    return Column(children: [
      for (final d in data)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 5),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: Text(d.label, maxLines: 1, overflow: TextOverflow.ellipsis)),
              const SizedBox(width: 8),
              Text(d.teks, style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: TemaTani.angka)),
            ]),
            const SizedBox(height: 4),
            Batang(nilai: d.nilai, maks: maks, tinggi: 8),
          ]),
        ),
    ]);
  }
}

/// Grafik garis untuk tren. Titik tertinggi diberi nilai; ketuk atau geser untuk membaca titik lain.
class GrafikGaris extends StatefulWidget {
  const GrafikGaris(this.data, {super.key, this.tinggi = 180});

  final List<DataGrafik> data;
  final double tinggi;

  @override
  State<GrafikGaris> createState() => _GrafikGarisState();
}

class _GrafikGarisState extends State<GrafikGaris> {
  int? _pilih;

  @override
  void didUpdateWidget(GrafikGaris lama) {
    super.didUpdateWidget(lama);
    if (lama.data != widget.data) _pilih = null;
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.data;
    if (data.isEmpty) return const SizedBox.shrink();
    var i = _pilih ?? 0;
    if (_pilih == null) {
      for (var k = 1; k < data.length; k++) {
        if (data[k].nilai > data[i].nilai) i = k;
      }
    }
    final kecil = Theme.of(context).textTheme.bodySmall;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text('${data[i].label}: ${data[i].teks}', style: const TextStyle(fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka)),
      const SizedBox(height: 8),
      LayoutBuilder(builder: (context, k) {
        void pilih(Offset p) => setState(() => _pilih = data.length == 1 ? 0 : (p.dx / k.maxWidth * (data.length - 1)).round().clamp(0, data.length - 1));
        return Semantics(
          label: 'Grafik garis dari ${data.first.label} sampai ${data.last.label}. ${data[i].label}: ${data[i].teks}',
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (d) => pilih(d.localPosition),
            onHorizontalDragUpdate: (d) => pilih(d.localPosition),
            child: CustomPaint(size: Size(k.maxWidth, widget.tinggi), painter: _LukisGaris([for (final d in data) d.nilai.toDouble()], i)),
          ),
        );
      }),
      const SizedBox(height: 4),
      Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
        Text(data.first.label, style: kecil),
        if (data.length > 1) Text(data.last.label, style: kecil),
      ]),
    ]);
  }
}

class _LukisGaris extends CustomPainter {
  const _LukisGaris(this.nilai, this.pilih);

  final List<double> nilai;
  final int pilih;

  @override
  void paint(Canvas canvas, Size size) {
    // Nol selalu ikut, supaya naik-turunnya tidak terlihat lebih besar dari sebenarnya.
    final atas = math.max(nilai.reduce(math.max), 0.0);
    final bawah = math.min(nilai.reduce(math.min), 0.0);
    final rentang = atas == bawah ? 1.0 : atas - bawah;
    const tepi = 6.0;
    double y(double v) => tepi + (atas - v) / rentang * (size.height - 2 * tepi);
    Offset titik(int i) => Offset(nilai.length == 1 ? size.width / 2 : i / (nilai.length - 1) * size.width, y(nilai[i]));

    canvas.drawLine(Offset(0, y(0)), Offset(size.width, y(0)), Paint()..color = WarnaTani.arang300);
    canvas.drawLine(Offset(titik(pilih).dx, 0), Offset(titik(pilih).dx, size.height), Paint()..color = WarnaTani.arang300);
    final garis = Path()..moveTo(titik(0).dx, titik(0).dy);
    for (var i = 1; i < nilai.length; i++) {
      garis.lineTo(titik(i).dx, titik(i).dy);
    }
    canvas.drawPath(
      garis,
      Paint()
        ..color = WarnaTani.daun700
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..strokeJoin = StrokeJoin.round,
    );
    canvas.drawCircle(titik(pilih), 5, Paint()..color = WarnaTani.daun700);
  }

  @override
  bool shouldRepaint(_LukisGaris lama) => lama.nilai != nilai || lama.pilih != pilih;
}
