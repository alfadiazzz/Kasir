import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

void main() {
  test('Mili mengubah jumlah server tanpa double', () {
    expect(Mili.dari('12.500'), 12500);
    expect(Mili.dari('-2.000'), -2000);
    expect(Mili.keServer(1500), '1.500');
    expect(Mili.keServer(-250), '-0.250');
    expect(Mili.teks(1250000), '1.250');
    expect(teksEd('2027-06-30'), 'ED 06/2027');
    expect(teksEd(null), 'tanpa ED');
  });

  test('SuratJalan dan HasilScan dari JSON', () {
    final sj = SuratJalan.dariJson({
      'id': 7, 'nomor': 'SJ-261218-007', 'arah': 'kirim', 'status': 'dikirim', 'ada_selisih': false, 'selisih_dicek': false,
      'asal': {'id': 1, 'kode': 'PST', 'nama': 'Gudang Pusat'}, 'tujuan': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi'},
      'baris': [
        {'produk_id': 3, 'nama': 'Decis', 'punya_kedaluwarsa': true, 'satuan_produk_id': 9, 'satuan': 'botol', 'faktor': '1.000', 'satuan_dasar': 'botol',
         'jumlah_rencana': '12.000', 'dikirim_dasar': '15.000', 'diterima_dasar': null, 'rusak_dasar': '0.000', 'selisih_dasar': null, 'alasan_selisih': null,
         'batch': [{'tgl_kedaluwarsa': '2027-03-31', 'jumlah_dasar': '10.000'}]},
      ],
    });
    expect(sj.labelStatus, 'Dalam perjalanan');
    expect(sj.baris.single.batch.single.kedaluwarsa, '2027-03-31');
    final h = HasilScan.dariJson({
      'satuan': {'id': 2, 'nama': 'dus', 'faktor': '12.000'},
      'produk': {'id': 3, 'nama': 'Decis', 'status': 'aktif', 'punya_kedaluwarsa': true, 'satuan': [
        {'id': 1, 'nama': 'botol', 'faktor': '1.000'}, {'id': 2, 'nama': 'dus', 'faktor': '12.000', 'barcode': '899'},
      ]},
    });
    expect([h.satuan.nama, h.produk.satuanDasar.nama], ['dus', 'botol']);
  });

  testWidgets('PenghitungJumlah: tombol + dan − tidak turun di bawah 1', (t) async {
    var nilai = 1000;
    await t.pumpWidget(MaterialApp(home: Scaffold(body: StatefulBuilder(builder: (c, atur) => PenghitungJumlah(mili: nilai, onUbah: (v) => atur(() => nilai = v))))));
    await t.tap(find.byTooltip('Kurangi'));
    expect(nilai, 1000);
    await t.tap(find.byTooltip('Tambah'));
    await t.pump();
    expect(find.text('2'), findsOneWidget);
  });

  testWidgets('PenghitungJumlah: barcode yang discan ke isian jumlah ditolak, jumlah wajar diterima', (t) async {
    var nilai = 12000;
    await t.pumpWidget(MaterialApp(home: Scaffold(body: StatefulBuilder(builder: (c, atur) => PenghitungJumlah(mili: nilai, desimal: true, onUbah: (v) => atur(() => nilai = v))))));
    await t.tap(find.text('12'));
    await t.pumpAndSettle();
    for (final scan in ['89900000990028', '128990000001', '00012345']) {
      await t.enterText(find.byType(TextField), scan);
      await t.testTextInput.receiveAction(TextInputAction.done);
      await t.pumpAndSettle();
      expect(find.textContaining('bukan jumlah'), findsOneWidget, reason: scan);
      expect(t.widget<TextField>(find.byType(TextField)).controller!.text, isEmpty);
      expect(t.widget<EditableText>(find.byType(EditableText)).focusNode.hasFocus, isTrue);
      expect(nilai, 12000);
    }
    await t.enterText(find.byType(TextField), '2,5');
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    expect(nilai, 2500);
  });
}
