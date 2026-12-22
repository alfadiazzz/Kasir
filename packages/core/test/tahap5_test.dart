import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Respons server sungguhan (DemoSeeder + penjualan hari ini).
Map<String, dynamic> _d(String nama) => ((jsonDecode(File('test/fixture/$nama.json').readAsStringSync()) as Map)['data'] as Map).cast<String, dynamic>();

void main() {
  test('beranda: jumlah cabang = total, status kas dan persen kosong terbaca', () {
    final b = Beranda.dariJson(_d('beranda'));
    expect(b.cabang.fold(0, (j, c) => j + c.omzet), b.ringkasan.omzet);
    expect(b.cabang.map((c) => c.statusKas).toSet(), {'tutup', 'belum_tutup', 'belum_buka'});
    expect(b.cabang.singleWhere((c) => c.selisihBesar).selisihKas, -45000);
    expect(b.ringkasan.sampaiJam, isNotNull);

    final j = _d('beranda')
      ..['sampai_jam'] = null
      ..['kemarin'] = {'omzet': 0, 'persen': null};
    expect(Beranda.dariJson(j).ringkasan.persenKemarin, isNull);
    expect(Beranda.dariJson(j).ringkasan.sampaiJam, isNull);
  });

  test('detail cabang: per jam dan metode bayar berjumlah sama dengan omzet', () {
    final d = DetailCabang.dariJson(_d('beranda_cabang'));
    expect(d.perJam.fold(0, (j, x) => j + x.$2), d.ringkasan.omzet);
    expect(d.metode.values.reduce((a, b) => a + b), d.ringkasan.omzet + d.ringkasan.retur);
    expect(d.terlaris, isNotEmpty);
    expect(d.kas.single.jumlahTransaksi, d.ringkasan.transaksi);
  });

  Future<void> pasang(WidgetTester t, Widget w) => t.pumpWidget(MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: Center(child: SizedBox(width: 300, child: w)))));

  testWidgets('batang sebanding dengan nilai terbesar; negatif dan semua nol tidak merusak layar', (t) async {
    await pasang(t, const GrafikBatang([DataGrafik('A', 100, 'Rp100'), DataGrafik('B', 50, 'Rp50'), DataGrafik('C', -20, '-Rp20')]));
    final lebar = t.widgetList<FractionallySizedBox>(find.byType(FractionallySizedBox)).map((x) => x.widthFactor);
    expect(lebar, [1.0, 0.5, 0.0]);
    expect(find.text('-Rp20'), findsOneWidget);
    await pasang(t, const GrafikBatang([DataGrafik('A', 0, 'Rp0')]));
    expect(t.takeException(), isNull);
  });

  testWidgets('garis: awalnya menunjuk titik tertinggi, ketukan memilih titik terdekat', (t) async {
    await pasang(t, const GrafikGaris([DataGrafik('1 Des', 10, 'Rp10'), DataGrafik('2 Des', 90, 'Rp90'), DataGrafik('3 Des', -5, '-Rp5')]));
    expect(find.text('2 Des: Rp90'), findsOneWidget);
    final kotak = t.getRect(find.descendant(of: find.byType(GrafikGaris), matching: find.byType(GestureDetector)));
    await t.tapAt(kotak.centerRight - const Offset(2, 0));
    await t.pump();
    expect(find.text('3 Des: -Rp5'), findsOneWidget);
    for (final data in [
      <DataGrafik>[],
      const [DataGrafik('1 Des', 0, 'Rp0')],
    ]) {
      await pasang(t, GrafikGaris(data));
      expect(t.takeException(), isNull);
    }
  });
}
