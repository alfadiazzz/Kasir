import 'dart:convert';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/kerangka.dart';

/// Respons server sungguhan dari fixture core (K-317).
Map<String, dynamic> _fx(String nama) => (jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map).cast<String, dynamic>();
Map<String, dynamic> _d(String nama) => (_fx(nama)['data'] as Map).cast<String, dynamic>();

class _Kasir extends ApiKasir {
  _Kasir() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  @override
  Future<List<Persetujuan>> persetujuanMenunggu() async => (_fx('persetujuan_menunggu')['data'] as List).map((e) => Persetujuan.dariJson((e as Map).cast<String, dynamic>())).toList();
}

class _Manajemen extends ApiManajemen {
  _Manajemen() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final panggilan = <String>[];
  Object? galat;

  @override
  Future<Beranda> beranda({String? tanggal}) async {
    panggilan.add('beranda:$tanggal');
    if (galat != null) throw galat!;
    return Beranda.dariJson(_d('beranda'));
  }

  @override
  Future<DetailCabang> detailCabang(int lokasi, {String? tanggal}) async {
    panggilan.add('cabang:$lokasi:$tanggal');
    return DetailCabang.dariJson(_d('beranda_cabang'));
  }
}

const _hakAdmin = {'persetujuan.lihat', 'suratjalan.lihat', 'bon.laporan', 'beranda.lihat', 'laporan.lihat', 'katalog.lihat'};
StatusSesi _sesi([Set<String> hak = _hakAdmin]) =>
    StatusSesi(tahap: TahapSesi.masuk, hak: hak, pengguna: Pengguna.dariJson(const {'id': 1, 'nama': 'Bu Wulan', 'peran': 'admin', 'peran_label': 'Admin pusat', 'lokasi': null}));

Future<_Manajemen> _pasang(WidgetTester t, {Size ukuran = const Size(390, 844), Object? galat}) async {
  t.view.physicalSize = ukuran;
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _Manajemen()..galat = galat;
  await t.pumpWidget(ProviderScope(
    key: UniqueKey(),
    retry: (_, _) => null,
    overrides: [apiKasirProvider.overrideWithValue(_Kasir()), apiManajemenProvider.overrideWithValue(api), koneksiProvider.overrideWith((ref) => Stream.value(true))],
    child: MaterialApp(theme: TemaTani.buat(), home: KerangkaManajemen(sesi: _sesi())),
  ));
  await t.pumpAndSettle();
  return api;
}

Future<void> _gulir(WidgetTester t, Finder f) async {
  await t.ensureVisible(f);
  await t.pumpAndSettle();
}

void main() {
  setUpAll(() => initializeDateFormatting('id'));

  testWidgets('beranda di HP: omzet, pembanding, cabang urut omzet, status kas', (t) async {
    await _pasang(t);
    final b = Beranda.dariJson(_d('beranda'));
    expect(find.text(FormatTani.rupiah(b.ringkasan.omzet)), findsOneWidget);
    expect(find.textContaining('▲ ${b.ringkasan.persenKemarin}% dari kemarin', findRichText: true), findsWidgets);
    expect(find.textContaining('dari Selasa lalu', findRichText: true), findsOneWidget);
    expect(find.textContaining(b.ringkasan.sampaiJam!), findsOneWidget);
    await _gulir(t, find.text('Sine'));
    expect(find.text('Selisih -Rp45.000'), findsOneWidget);
    expect(find.text('Belum buka'), findsOneWidget);
    expect(find.text('Belum tutup'), findsOneWidget);
    expect(t.takeException(), isNull);
  });

  testWidgets('beranda: Kemarin meminta tanggal kemarin, ketuk cabang membuka detail dengan tanggal yang sama', (t) async {
    final api = await _pasang(t);
    await t.tap(find.text('Kemarin'));
    await t.pumpAndSettle();
    final k = DateTime.now().subtract(const Duration(days: 1));
    final iso = '${k.year}-${'${k.month}'.padLeft(2, '0')}-${'${k.day}'.padLeft(2, '0')}';
    expect(api.panggilan, ['beranda:null', 'beranda:$iso']);
    await _gulir(t, find.text('Ngawi'));
    await t.tap(find.text('Ngawi'));
    await t.pumpAndSettle();
    expect(api.panggilan.last, 'cabang:2:$iso');
    expect(find.text('Cabang Ngawi'), findsOneWidget);
    await _gulir(t, find.text('PRODUK TERLARIS'));
    expect(t.takeException(), isNull);
  });

  testWidgets('beranda dimuat ulang saat aplikasi dibuka kembali', (t) async {
    final api = await _pasang(t);
    for (final s in [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused, AppLifecycleState.hidden, AppLifecycleState.inactive, AppLifecycleState.resumed]) {
      t.binding.handleAppLifecycleStateChanged(s);
    }
    await t.pumpAndSettle();
    expect(api.panggilan, ['beranda:null', 'beranda:null']);
  });

  testWidgets('beranda gagal dimuat: pesan server dan Coba lagi', (t) async {
    final api = await _pasang(t, galat: GalatApi('Koneksi terputus. Periksa internet lalu coba lagi.', terputus: true));
    expect(find.text('Koneksi terputus. Periksa internet lalu coba lagi.'), findsOneWidget);
    api.galat = null;
    await t.tap(find.text('Coba lagi'));
    await t.pumpAndSettle();
    expect(find.text('OMZET HARI INI'), findsOneWidget);
  });

  testWidgets('menunggu persetujuan membuka tab Persetujuan', (t) async {
    await _pasang(t);
    await _gulir(t, find.textContaining('menunggu persetujuan'));
    await t.tap(find.textContaining('menunggu persetujuan'));
    await t.pumpAndSettle();
    expect(t.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex, 1);
  });

  testWidgets('HP: Stok di dalam Data; Mac: Stok di sidebar', (t) async {
    await _pasang(t);
    Finder bilah(String s) => find.descendant(of: find.byType(NavigationBar), matching: find.text(s));
    expect(bilah('Stok'), findsNothing);
    await t.tap(bilah('Data'));
    await t.pumpAndSettle();
    expect(find.text('Stok'), findsOneWidget);

    await _pasang(t, ukuran: const Size(1280, 800));
    expect(find.byType(NavigationBar), findsNothing);
    await t.tap(find.text('Stok'));
    await t.pumpAndSettle();
    expect(find.text('Surat jalan'), findsOneWidget);
    // Jendela dipersempit: Stok tidak ada di bilah bawah, jadi pindah ke Data.
    t.view.physicalSize = const Size(500, 800);
    await t.pumpAndSettle();
    expect(t.takeException(), isNull);
    expect(find.text('Produk & harga'), findsOneWidget);
  });
}
