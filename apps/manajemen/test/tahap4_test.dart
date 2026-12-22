import 'dart:convert';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/bon.dart';
import 'package:tani99_manajemen/layar/pelanggan.dart';
import 'package:tani99_manajemen/layar/persetujuan.dart';

/// Respons server sungguhan dari fixture core (K-317).
Map<String, dynamic> _fx(String nama) => (jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _l(String nama) => (_fx(nama)['data'] as List).map((e) => (e as Map).cast<String, dynamic>()).toList();
Map<String, dynamic> _d(String nama) => (_fx(nama)['data'] as Map).cast<String, dynamic>();

class _Api extends ApiKasir {
  _Api() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final panggilan = <String>[];
  Map<String, dynamic>? ubah;
  var muat = 0;

  @override
  Future<List<Persetujuan>> persetujuanMenunggu() async {
    muat++;
    return _l('persetujuan_menunggu').map(Persetujuan.dariJson).toList();
  }

  @override
  Future<void> setujui(int id, {String? catatan}) async => panggilan.add('setujui:$id:$catatan');

  @override
  Future<List<Pelanggan>> daftarPelanggan({String? cari}) async => _l('pelanggan_cari').map(Pelanggan.dariJson).toList();

  @override
  Future<(Pelanggan, List<Map<String, dynamic>>)> detailPelanggan(int id) async => (Pelanggan.dariJson(_l('pelanggan_cari').first), <Map<String, dynamic>>[]);

  @override
  Future<DaftarBon> bonPelanggan(int pelangganId, {bool semua = false}) async => DaftarBon.dariJson(_d('bon_pelanggan'));

  @override
  Future<(int, List<RiwayatPoin>)> poinPelanggan(int pelangganId) async {
    final d = _d('poin_pelanggan');
    return ((d['saldo_poin'] as num?)?.toInt() ?? 0, (d['riwayat'] as List).map((e) => RiwayatPoin.dariJson((e as Map).cast<String, dynamic>())).toList());
  }

  @override
  Future<Pelanggan> ubahPelanggan(int id, Map<String, dynamic> isi) async {
    ubah = isi;
    return Pelanggan.dariJson(_l('pelanggan_cari').first);
  }

  @override
  Future<RingkasanPiutang> ringkasanPiutang() async => RingkasanPiutang.dariJson(_d('bon_ringkasan'));

  @override
  Future<List<BonPelanggan>> daftarBon({int? lokasi}) async => _l('bon_laporan').map(BonPelanggan.dariJson).toList();
}

Future<_Api> _pasang(WidgetTester t, Widget layar) async {
  t.view.physicalSize = const Size(1200, 2400);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _Api();
  await t.pumpWidget(ProviderScope(overrides: [apiKasirProvider.overrideWithValue(api)], child: MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: layar))));
  await t.pumpAndSettle();
  return api;
}

const _admin = StatusSesi(tahap: TahapSesi.masuk, hak: {'persetujuan.lihat', 'persetujuan.retur', 'pelanggan.lihat', 'pelanggan.atur_tingkat'});

void main() {
  testWidgets('Persetujuan: Admin boleh memutuskan retur, bon & harga hanya dilihat', (t) async {
    final api = await _pasang(t, const LayarPersetujuan(sesi: _admin));
    expect(find.text('Retur'), findsOneWidget);
    expect(find.text('Setujui'), findsOneWidget, reason: 'hanya kartu retur');
    expect(find.text('Hanya Owner yang dapat memutuskan.'), findsNWidgets(3));
    await t.tap(find.text('Setujui'));
    await t.pumpAndSettle();
    expect(api.panggilan, isEmpty, reason: 'catatan opsional ditanyakan dulu');
    await t.enterText(find.byType(TextField), 'barang masih utuh');
    await t.tap(find.widgetWithText(FilledButton, 'Setujui').last);
    await t.pumpAndSettle();
    final retur = _l('persetujuan_menunggu').firstWhere((x) => x['jenis'] == 'retur');
    expect(api.panggilan, ['setujui:${retur['id']}:barang masih utuh']);
  });

  testWidgets('Persetujuan: Owner memutuskan bon; daftar diperbarui otomatis', (t) async {
    final api = await _pasang(
        t, const LayarPersetujuan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'persetujuan.lihat', 'persetujuan.bon', 'persetujuan.retur', 'harga.putuskan'}), segarkan: Duration(seconds: 2)));
    expect(find.text('Setujui'), findsNWidgets(4));
    final awal = api.muat;
    await t.pump(const Duration(seconds: 2));
    await t.pumpAndSettle();
    expect(api.muat, greaterThan(awal));
  });

  testWidgets('Pelanggan: Admin melihat sisa bon, bon & poin; batas bon terkunci dan tidak dikirim', (t) async {
    final api = await _pasang(t, const LayarPelanggan(sesi: _admin));
    final p = Pelanggan.dariJson(_l('pelanggan_cari').first);
    await t.tap(find.text(p.nama));
    await t.pumpAndSettle();
    expect(find.text('Hanya Owner yang bisa mengubah'), findsOneWidget);
    final d = DaftarBon.dariJson(_d('bon_pelanggan'));
    expect(find.textContaining('Sisa bon ${FormatTani.rupiah(d.sisaBon)}'), findsOneWidget);
    await t.tap(find.textContaining('Bon belum lunas'));
    await t.pumpAndSettle();
    expect(find.textContaining(d.bon.first.nomorTransaksi), findsOneWidget);
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    expect(api.ubah!.containsKey('batas_bon'), isFalse);
  });

  testWidgets('Pelanggan: Owner mengubah batas bon', (t) async {
    final api = await _pasang(t, const LayarPelanggan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'pelanggan.lihat', 'pelanggan.atur_tingkat', 'pelanggan.atur_batas_bon'})));
    final p = Pelanggan.dariJson(_l('pelanggan_cari').first);
    await t.tap(find.text(p.nama));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'Batas bon'), '3000000');
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    expect(api.ubah!['batas_bon'], 3000000);
  });

  testWidgets('Bon: total piutang, per cabang, bon tertua di atas', (t) async {
    final api = await _pasang(t, const LayarBonManajemen(sesi: _admin));
    final r = RingkasanPiutang.dariJson(_d('bon_ringkasan'));
    expect(find.text(FormatTani.rupiah(r.total)), findsOneWidget);
    for (final c in r.perCabang) {
      expect(find.textContaining(c.nama), findsWidgets);
    }
    final l = _l('bon_laporan').map(BonPelanggan.dariJson).toList()..sort((a, b) => b.umurHari.compareTo(a.umurHari));
    final pertama = t.getTopLeft(find.textContaining(l.first.nomorTransaksi)).dy;
    final terakhir = t.getTopLeft(find.textContaining(l.last.nomorTransaksi)).dy;
    expect(pertama, lessThanOrEqualTo(terakhir));
    await t.tap(find.textContaining(l.first.nomorTransaksi));
    await t.pumpAndSettle();
    expect(find.text('Riwayat poin'), findsOneWidget, reason: 'ketuk bon membuka detail pelanggan');
    expect(api.ubah, isNull);
  });
}
