import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/kerangka.dart';
import 'package:tani99_manajemen/layar/laporan.dart';
import 'package:tani99_manajemen/notifikasi.dart';
import 'package:tani99_manajemen/simpan_berkas.dart';

/// Respons server sungguhan dari fixture core (K-317).
Map<String, dynamic> _fx(String nama) => (jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map).cast<String, dynamic>();
Map<String, dynamic> _d(String nama) => (_fx(nama)['data'] as Map).cast<String, dynamic>();

class _Kasir extends ApiKasir {
  _Kasir() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  @override
  Future<List<Persetujuan>> persetujuanMenunggu() async => (_fx('persetujuan_menunggu')['data'] as List).map((e) => Persetujuan.dariJson((e as Map).cast<String, dynamic>())).toList();

  @override
  Future<(List<Persetujuan>, bool)> riwayatPersetujuan(int halaman) async =>
      ((_fx('persetujuan_riwayat')['data'] as List).map((e) => Persetujuan.dariJson((e as Map).cast<String, dynamic>())).toList(), halaman < 2);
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

  @override
  Future<List<JenisLaporan>> daftarLaporan() async => (_fx('laporan_daftar')['data'] as List).map((e) => JenisLaporan.dariJson((e as Map).cast<String, dynamic>())).toList();

  @override
  Future<Laporan> laporan(String jenis, Map<String, Object> saring) async {
    panggilan.add('laporan:$jenis:$saring');
    final j = _d(jenis == 'laba' ? 'laporan_laba' : 'laporan_penjualan');
    // Tabel pertama dibuat 120 baris supaya halamannya bisa diuji.
    final t = ((j['tabel'] as List).first as Map).cast<String, dynamic>();
    t['jumlah_baris'] = 120;
    t['baris'] = [
      {...(t['baris'] as List).first as Map, 'transaksi': 7000 + ((saring['halaman'] as int?) ?? 1), 'penting': true},
    ];
    if (saring['tabel'] != null) j['tabel'] = [t];
    return Laporan.dariJson(j);
  }

  @override
  Future<(Uint8List, String)> eksporLaporan(String jenis, Map<String, Object> saring) async {
    panggilan.add('ekspor:$jenis:$saring');
    return (Uint8List.fromList([80, 75]), 'tani99-$jenis.xlsx');
  }

  @override
  Future<void> daftarkanTokenPush(String token, String platform) async {
    panggilan.add('push:$token');
    if (token == 'gagal') throw GalatApi('Koneksi terputus.', terputus: true);
  }
}

class _Notif implements PenerimaNotif {
  _Notif(this.alamat);

  final String? alamat;
  final baru = StreamController<String>.broadcast();
  final pesan = StreamController<String>.broadcast();
  final ketuk = StreamController<void>.broadcast();

  @override
  Future<String?> mulai() async => alamat;
  @override
  Stream<String> get alamatBaru => baru.stream;
  @override
  Stream<String> get masuk => pesan.stream;
  @override
  Stream<void> get diketuk => ketuk.stream;
}

const _hakAdmin = {'persetujuan.lihat', 'suratjalan.lihat', 'bon.laporan', 'beranda.lihat', 'laporan.lihat', 'katalog.lihat'};
StatusSesi _sesi([Set<String> hak = _hakAdmin]) =>
    StatusSesi(tahap: TahapSesi.masuk, hak: hak, pengguna: Pengguna.dariJson(const {'id': 1, 'nama': 'Bu Wulan', 'peran': 'admin', 'peran_label': 'Admin pusat', 'lokasi': null}));

Future<_Manajemen> _pasang(WidgetTester t, {Size ukuran = const Size(390, 844), Object? galat, PenerimaNotif? notif, SimpanBerkas? simpan, Set<String> hak = _hakAdmin}) async {
  t.view.physicalSize = ukuran;
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _Manajemen()..galat = galat;
  await t.pumpWidget(ProviderScope(
    key: UniqueKey(),
    retry: (_, _) => null,
    overrides: [apiKasirProvider.overrideWithValue(_Kasir()), apiManajemenProvider.overrideWithValue(api), koneksiProvider.overrideWith((ref) => Stream.value(true)),
      penerimaNotifProvider.overrideWithValue(notif),
      if (simpan != null) simpanBerkasProvider.overrideWithValue(simpan),
      pilihanSaringProvider.overrideWith((ref) async => (lokasi: [(2, 'Cabang Ngawi')], kategori: [(1, 'Insektisida')])),
    ],
    child: MaterialApp(theme: TemaTani.buat(), home: KerangkaManajemen(sesi: _sesi(hak))),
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

  Future<void> bukaTab(WidgetTester t, String nama) async {
    await t.tap(find.descendant(of: find.byType(NavigationBar), matching: find.text(nama)));
    await t.pumpAndSettle();
  }

  testWidgets('laporan: bulan ini lebih dulu, ringkasan, grafik, tabel; pindah halaman hanya untuk tabel itu', (t) async {
    final api = await _pasang(t, ukuran: const Size(390, 3000));
    await bukaTab(t, 'Laporan');
    final kini = DateTime.now();
    expect(api.panggilan.last, contains('dari: ${kini.year}-${'${kini.month}'.padLeft(2, '0')}-01'));
    expect(find.text('Rata-rata per transaksi'), findsWidgets);
    await _gulir(t, find.byTooltip('Halaman berikutnya').first);
    expect(find.text('1–50 dari 120'), findsOneWidget);
    expect(find.text('7.001'), findsOneWidget);
    await t.tap(find.byTooltip('Halaman berikutnya').first);
    await t.pumpAndSettle();
    expect(find.text('51–100 dari 120'), findsOneWidget);
    expect(find.text('7.002'), findsOneWidget);
    expect(api.panggilan.last, allOf(contains('tabel: hari'), contains('halaman: 2')));
    expect(t.takeException(), isNull);
  });

  testWidgets('laporan: filter dikirim ke server dan dipakai juga saat ekspor', (t) async {
    final disimpan = <String>[];
    final api = await _pasang(t, ukuran: const Size(1280, 1000), simpan: (isi, nama, _) async {
      disimpan.add('$nama:${isi.length}');
      return true;
    });
    await t.tap(find.text('Laporan'));
    await t.pumpAndSettle();
    await t.tap(find.text('Semua lokasi'));
    await t.pumpAndSettle();
    await t.tap(find.text('Cabang Ngawi').last);
    await t.pumpAndSettle();
    expect(api.panggilan.last, contains('lokasi: 2'));
    await t.tap(find.text('Ekspor Excel'));
    await t.pumpAndSettle();
    expect(api.panggilan.last, allOf(startsWith('ekspor:penjualan'), contains('lokasi: 2')));
    expect(disimpan, ['tani99-penjualan.xlsx:2']);
    expect(find.text('Laporan disimpan.'), findsOneWidget);

    // Piutang selalu keadaan sekarang: filter periode dan kategori hilang dan tidak dikirim.
    await t.tap(find.text('Piutang'));
    await t.pumpAndSettle();
    expect(find.text('Periode'), findsNothing);
    expect(api.panggilan.last, 'laporan:piutang:{lokasi: 2}');
  });

  testWidgets('hampir kedaluwarsa di Beranda membuka laporannya', (t) async {
    final api = await _pasang(t);
    await _gulir(t, find.textContaining('hampir kedaluwarsa'));
    await t.tap(find.textContaining('hampir kedaluwarsa'));
    await t.pumpAndSettle();
    expect(api.panggilan.last, startsWith('laporan:hampir-ed'));
    // Dibuka lagi lewat menu: kembali ke laporan pertama, tidak tertahan di hampir kedaluwarsa.
    await bukaTab(t, 'Data');
    await bukaTab(t, 'Laporan');
    expect(api.panggilan.last, startsWith('laporan:penjualan'));
  });

  testWidgets('riwayat: pemutus dan catatan tampil tanpa tombol keputusan; halaman berikutnya dimuat', (t) async {
    await _pasang(t, ukuran: const Size(390, 3000));
    await bukaTab(t, 'Persetujuan');
    await t.tap(find.text('Riwayat'));
    await t.pumpAndSettle();
    final n = (_fx('persetujuan_riwayat')['data'] as List).length;
    expect(find.text('Catatan: sampai akhir bulan saja'), findsOneWidget);
    expect(find.text('Setujui'), findsNothing);
    expect(find.byType(KartuPersetujuan), findsNWidgets(n));
    await t.tap(find.text('Muat lebih banyak'));
    await t.pumpAndSettle();
    expect(find.byType(KartuPersetujuan), findsNWidgets(2 * n));
    expect(find.text('Muat lebih banyak'), findsNothing);
  });

  group('notifikasi', () {
    testWidgets('alamat HP didaftarkan saat masuk dan saat berganti; gagal daftar tidak mengganggu', (t) async {
      final notif = _Notif('gagal');
      final api = await _pasang(t, notif: notif);
      expect(api.panggilan, contains('push:gagal'));
      notif.baru.add('alamat-2');
      await t.pumpAndSettle();
      expect(api.panggilan.last, 'push:alamat-2');
      expect(t.takeException(), isNull);
      expect(find.text('OMZET HARI INI'), findsOneWidget);
    });

    testWidgets('Firebase belum disiapkan (tanpa alamat): tidak mendaftar, aplikasi tetap jalan', (t) async {
      final api = await _pasang(t, notif: _Notif(null));
      expect(api.panggilan.where((p) => p.startsWith('push')), isEmpty);
      expect(find.text('OMZET HARI INI'), findsOneWidget);
    });

    testWidgets('diketuk saat layar lain terbuka: kembali dan membuka Persetujuan', (t) async {
      final notif = _Notif('a');
      await _pasang(t, notif: notif);
      await _gulir(t, find.text('Ngawi'));
      await t.tap(find.text('Ngawi'));
      await t.pumpAndSettle();
      expect(find.text('Cabang Ngawi'), findsOneWidget);
      notif.ketuk.add(null);
      await t.pumpAndSettle();
      expect(t.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex, 1);
      // Sedang melihat Riwayat: ketukan notifikasi kembali ke yang menunggu.
      await t.tap(find.text('Riwayat'));
      await t.pumpAndSettle();
      notif.ketuk.add(null);
      await t.pumpAndSettle();
      expect(t.widget<SegmentedButton<bool>>(find.byType(SegmentedButton<bool>)).selected, {false});
      notif.pesan.add('Ngawi minta izin bon Rp250.000 untuk Pak Budi');
      await t.pump();
      await t.pump(const Duration(milliseconds: 500));
      expect(find.text('Ngawi minta izin bon Rp250.000 untuk Pak Budi'), findsOneWidget);
    });
  });

  test('periode: batas bulan dan pergantian tahun', () {
    String r(Periode p, DateTime k) => p.rentang(k).toString().replaceAll(' 00:00:00.000', '');
    expect(r(Periode.bulanLalu, DateTime(2027, 1, 15)), '(2026-12-01, 2026-12-31)');
    expect(r(Periode.bulanLalu, DateTime(2027, 3, 31, 20)), '(2027-02-01, 2027-02-28)');
    expect(r(Periode.tujuhHari, DateTime(2027, 1, 3, 9)), '(2026-12-28, 2027-01-03)');
    expect(r(Periode.kemarin, DateTime(2027, 1, 1)), '(2026-12-31, 2026-12-31)');
  });
}
