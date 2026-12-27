import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

Map<String, dynamic> _baris(int id, String nama, String jumlah, {String faktor = '1.000', String satuan = 'sak', String? disetujui, String? sisa, int? produk}) => {
      'id': id, 'produk_id': produk ?? id, 'nama': nama, 'satuan_produk_id': id, 'satuan': satuan, 'jumlah': jumlah, 'jumlah_disetujui': disetujui,
      'faktor': faktor, 'satuan_dasar': 'sak', 'stok_cabang': '2.000', 'sisa_pusat': sisa,
    };

PermintaanBarang _p(List<Map<String, dynamic>> baris) => PermintaanBarang.dariJson({
      'id': 1, 'lokasi': {'id': 2, 'kode': 'MDN', 'nama': 'Cabang Madiun'}, 'status': 'menunggu', 'dibuat_oleh': 'Rudi', 'dibuat_pada': '2026-12-27T08:15:00+07:00', 'baris': baris,
    });

void main() {
  test('ringkas menyebut jumlah yang diubah atau tidak diberikan', () {
    expect(_p([_baris(1, 'Urea', '10.000')]).baris.single.ringkas, 'Urea 10 sak');
    expect(_p([_baris(1, 'Urea', '10.000', disetujui: '10.000')]).baris.single.ringkas, 'Urea 10 sak');
    expect(_p([_baris(1, 'Urea', '10.000', disetujui: '6.000')]).baris.single.ringkas, 'Urea diminta 10, disetujui 6 sak');
    expect(_p([_baris(1, 'Urea', '10.000', disetujui: '0.000')]).baris.single.ringkas, 'Urea diminta 10 sak, tidak diberikan');
  });

  test('jatah cabang: sisa jual tidak pernah negatif; peta kosong dari PHP boleh [] atau {}', () {
    const p = ProdukKatalog(id: 1, kode: 'U', nama: 'Urea', dijualCurah: false, punyaKedaluwarsa: false, stok: '10.000', satuan: []);
    expect(p.bisaDijual, '10.000');
    expect(p.denganJatah('8.500').bisaDijual, '1.500');
    expect(p.denganJatah('8.000').denganStok('5.000').bisaDijual, '0.000');
    expect(HalamanKatalog.petaJatah(<Object>[]), isEmpty);
    expect(HalamanKatalog.petaJatah({'5': '8.000'}), {5: '8.000'});
  });

  Future<(List<List<Map<String, dynamic>>>, List<String>)> pasang(WidgetTester t, PermintaanBarang p, {double lebar = 1000}) async {
    t.view.physicalSize = Size(lebar, 800);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    final setuju = <List<Map<String, dynamic>>>[];
    final tolak = <String>[];
    await t.pumpWidget(MaterialApp(
      theme: TemaTani.buat(),
      home: Scaffold(body: SingleChildScrollView(child: FormPermintaan(permintaan: p, saatSetujui: setuju.add, saatTolak: () => tolak.add('ya'), pintasan: true))),
    ));
    await t.pump();
    return (setuju, tolak);
  }

  testWidgets('usul awal mengikuti sisa pusat dalam satuan utuh, F12 menyetujui semua baris', (t) async {
    final (setuju, _) = await pasang(t, _p([
      _baris(1, 'Urea', '10.000', sisa: '40.000'),
      _baris(2, 'Gramoxone', '3.000', faktor: '4.000', satuan: 'dus', sisa: '10.000'), // 12 diminta, 10 tersisa → 2 dus
      _baris(3, 'Decis', '5.000', sisa: '-1.000'),
    ]));
    expect(find.text('3 dus (12 sak)'), findsOneWidget);
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    expect(setuju.single, [
      {'id': 1, 'jumlah': '10.000'},
      {'id': 2, 'jumlah': '2.000'},
      {'id': 3, 'jumlah': '0.000'},
    ]);
  });

  testWidgets('melebihi sisa hanya diperingatkan; bukan angka dan semua nol tidak bisa disetujui', (t) async {
    final (setuju, tolak) = await pasang(t, _p([_baris(1, 'Urea', '10.000', sisa: '8.000')]), lebar: 420);
    final kolom = find.byKey(const Key('setujui-1'));
    final tombol = find.widgetWithText(FilledButton, 'SETUJUI  F12');
    expect(find.text('Melebihi sisa pusat'), findsNothing);
    await t.enterText(kolom, '9,5');
    await t.pump();
    expect(find.text('Melebihi sisa pusat'), findsOneWidget);
    await t.tap(tombol);
    expect(setuju.single.single['jumlah'], '9.500');
    for (final salah in ['abc', '0', '']) {
      await t.enterText(kolom, salah);
      await t.pump();
      expect(t.widget<FilledButton>(tombol).onPressed, isNull, reason: '"$salah"');
    }
    await t.tap(find.text('Tolak'));
    expect(tolak, ['ya']);
    expect(t.takeException(), isNull);
  });
}
