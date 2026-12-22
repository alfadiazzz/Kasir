import 'dart:convert';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/persetujuan.dart';

Map<String, dynamic> _d(String nama) =>
    ((jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map)['data'] as Map).cast<String, dynamic>();

final _klien = KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori());

class _Kasir extends ApiKasir {
  _Kasir() : super(_klien);

  final panggilan = <String>[];
  GalatApi? galat;

  @override
  Future<List<Persetujuan>> persetujuanMenunggu() async => panggilan.isEmpty ? [Persetujuan.dariJson(_d('persetujuan_opname'))] : [];

  Future<void> _catat(String s) async {
    panggilan.add(s);
    if (galat != null) throw galat!;
  }

  @override
  Future<void> setujuiOpname(int id) => _catat('setujui $id');

  @override
  Future<void> kembalikanOpname(int id, List<int> barang, {String? catatan}) => _catat('kembalikan $id $barang $catatan');
}

class _Gudang extends ApiGudang {
  _Gudang(this.fixture) : super(_klien);

  final String fixture;

  @override
  Future<RingkasanSelisih> selisihOpname(int id) async => RingkasanSelisih.dariJson(_d(fixture));
}

Future<_Kasir> _pasang(WidgetTester t, {String fixture = 'opname_selisih_owner', Set<String> hak = const {'persetujuan.lihat', 'persetujuan.opname'}}) async {
  t.view.physicalSize = const Size(390, 844);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _Kasir();
  await t.pumpWidget(ProviderScope(
    overrides: [apiKasirProvider.overrideWithValue(api), apiGudangProvider.overrideWithValue(_Gudang(fixture))],
    child: MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: LayarPersetujuan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: hak)))),
  ));
  await t.pumpAndSettle();
  return api;
}

Future<void> _ketuk(WidgetTester t, Finder f) async {
  await t.ensureVisible(f);
  await t.pumpAndSettle();
  await t.tap(f);
  await t.pumpAndSettle();
}

void main() {
  final id = _d('persetujuan_opname')['id'];

  testWidgets('opname: kartu membuka rincian, lalu setujui semua', (t) async {
    final api = await _pasang(t);
    expect(find.text('2 barang berselisih'), findsOneWidget);
    expect(find.text('Setujui'), findsNothing, reason: 'tidak bisa disetujui tanpa melihat rincian');
    await _ketuk(t, find.text('Periksa selisih'));
    expect(find.text('Kurang 1 botol'), findsOneWidget);
    expect(find.text('Alasan: Hilang'), findsOneWidget);
    expect(find.textContaining('menurut harga modal'), findsOneWidget);
    expect(t.takeException(), isNull);
    await _ketuk(t, find.text('Setujui semua'));
    expect(api.panggilan, isEmpty);
    await _ketuk(t, find.text('Setujui'));
    expect(api.panggilan, ['setujui $id']);
    expect(find.text('Tidak ada yang menunggu persetujuan.'), findsOneWidget);
  });

  testWidgets('opname: barang yang dicentang dikembalikan dengan catatan', (t) async {
    final api = await _pasang(t, fixture: 'opname_selisih_admin');
    await _ketuk(t, find.text('Periksa selisih'));
    expect(find.textContaining('menurut harga eceran'), findsOneWidget);
    await _ketuk(t, find.byType(Checkbox).last);
    expect(find.text('Setujui semua'), findsNothing);
    await _ketuk(t, find.text('Kembalikan 1 barang'));
    await t.enterText(find.byType(TextField), 'cek rak belakang');
    await _ketuk(t, find.text('Kembalikan'));
    expect(api.panggilan, ['kembalikan $id [2] cek rak belakang']);
  });

  testWidgets('opname: stok tidak cukup lagi, pesan server tampil dan daftar dimuat ulang', (t) async {
    final api = await _pasang(t);
    api.galat = GalatApi('Stok Decis sudah berubah.', status: 409, data: {'kode': 'dikembalikan'});
    await _ketuk(t, find.text('Periksa selisih'));
    await _ketuk(t, find.text('Setujui semua'));
    await _ketuk(t, find.text('Setujui'));
    expect(find.text('Stok Decis sudah berubah.'), findsOneWidget);
    expect(find.text('Periksa selisih'), findsNothing);
  });

  testWidgets('opname: tanpa hak hanya melihat kartu', (t) async {
    await _pasang(t, hak: {'persetujuan.lihat'});
    expect(find.text('Hanya Owner/Admin yang dapat memutuskan.'), findsOneWidget);
    expect(find.text('Periksa selisih'), findsNothing);
  });
}
