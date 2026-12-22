import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_gudang/layar/stok.dart';

/// Hanya respons server yang palsu, supaya pembacaan JSON-nya ikut teruji.
class _Api extends ApiGudang {
  _Api(Map<String, Object> respons)
      : super(KlienApi(
          alamatServer: 'https://t.test',
          token: PenyimpananTokenMemori(),
          dio: Dio()
            ..interceptors.add(InterceptorsWrapper(
              onRequest: (o, h) => h.resolve(Response(requestOptions: o, statusCode: 200, data: respons.entries.firstWhere((e) => o.uri.path.endsWith(e.key)).value)),
            )),
        ));

  @override
  Future<HasilScan?> scan(String kode) async {
    final p = ProdukGudang.dariJson({'id': 15, 'nama': 'Ally', 'satuan': [{'id': 25, 'nama': 'bungkus', 'faktor': '1.000'}]});
    return HasilScan(p, p.satuan.single);
  }
}

const _pesan = 'Angka stok disembunyikan selama opname berjalan.';

Map<String, Object?> _ed(String? jumlah) =>
    {'produk_id': 15, 'nama': 'Ally', 'satuan_dasar': 'bungkus', 'jumlah': jumlah, 'tgl_kedaluwarsa': '2027-01-15', 'sisa_hari': 23, 'status': 'hampir'};

Future<void> _pasang(WidgetTester t, Widget layar, Map<String, Object> respons) async {
  t.view.physicalSize = const Size(360, 720);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  await t.pumpWidget(ProviderScope(
    overrides: [apiGudangProvider.overrideWithValue(_Api(respons)), koneksiProvider.overrideWithValue(const AsyncData(true))],
    child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: layar),
  ));
  await t.pumpAndSettle();
}

void main() {
  setUp(() => BunyiPda.aktif = false);

  testWidgets('cek stok: lokasi yang diopname diberi keterangan, lokasi lain tetap berangka', (t) async {
    await _pasang(t, const LayarCekStok(), {
      '/stok': {
        'data': [
          {'lokasi': {'id': 2, 'nama': 'Cabang Magetan'}, 'jumlah': '25.000', 'kondisi': 'baik', 'tgl_kedaluwarsa': '2027-05-31'},
        ],
        'disembunyikan': [{'id': 1, 'nama': 'Cabang Ngawi'}],
        'dalam_perjalanan': <Object>[],
      },
    });
    await t.enterText(find.byKey(const Key('kolom-scan')), '111');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pumpAndSettle();
    expect(find.text('Cabang Ngawi'), findsOneWidget);
    expect(find.text(_pesan), findsOneWidget);
    expect(find.textContaining('25 bungkus'), findsOneWidget);
  });

  testWidgets('hampir ED: tanggal tetap tampil tanpa jumlah selama opname', (t) async {
    await _pasang(t, const LayarInfoStok(jenis: JenisInfo.hampirEd), {'/stok/hampir-ed': {'data': [_ed(null)], 'disembunyikan': true}});
    expect(find.text(_pesan), findsOneWidget);
    expect(find.text('Ally'), findsOneWidget);
    expect(find.textContaining('bungkus'), findsNothing);
  });

  testWidgets('hampir ED: jumlah tampil lagi di luar opname', (t) async {
    await _pasang(t, const LayarInfoStok(jenis: JenisInfo.hampirEd), {'/stok/hampir-ed': {'data': [_ed('2.000')], 'disembunyikan': false}});
    expect(find.text(_pesan), findsNothing);
    expect(find.textContaining('2 bungkus'), findsOneWidget);
  });

  testWidgets('stok menipis: keterangan, bukan "tidak ada"', (t) async {
    await _pasang(t, const LayarInfoStok(jenis: JenisInfo.menipis), {'/stok/menipis': {'data': <Object>[], 'disembunyikan': true}});
    expect(find.text(_pesan), findsOneWidget);
    expect(find.textContaining('Tidak ada stok'), findsNothing);
  });
}
