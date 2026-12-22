import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Fixture diambil dari respons server demo sungguhan (K-317), bukan ditulis tangan.
Map<String, dynamic> _f(String nama) => (jsonDecode(File('test/fixture/$nama.json').readAsStringSync()) as Map).cast<String, dynamic>();
Map<String, dynamic> _d(String nama) => (_f(nama)['data'] as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _l(String nama) => (_f(nama)['data'] as List).map((e) => (e as Map).cast<String, dynamic>()).toList();

void main() {
  test('pelanggan membawa batas bon, sisa bon, saldo poin', () {
    final p = Pelanggan.dariJson(_l('pelanggan_cari').first);
    expect(p.nama, 'Pak Slamet');
    expect(p.batasBon, 2000000);
    expect(p.sisaBon, greaterThan(0));
    expect(p.saldoPoin, greaterThan(0));
  });

  test('transaksi bon: bon, sisa, poin, sisa bon pelanggan', () {
    final t = Transaksi.dariJson(_d('transaksi_bon'));
    expect(t.bon, t.total - t.dibayar);
    expect(t.bonSisa, t.bon);
    expect(t.poin, 5);
    expect(t.sisaBonPelanggan, isNotNull);
    expect(t.pelanggan!.saldoPoin, greaterThan(0));
    final detail = Transaksi.dariJson(_d('transaksi_detail'));
    expect(detail.sisaBonPelanggan, isNotNull);
  });

  test('galat lewat batas membawa data izin_bon', () {
    final izin = (_f('transaksi_lewat_batas')['data'] as Map)['izin_bon'] as Map;
    expect(izin['batas_bon'], 0);
    expect(izin['bon'], 36000);
  });

  test('daftar bon pelanggan, laporan, ringkasan piutang, riwayat poin', () {
    final d = DaftarBon.dariJson(_d('bon_pelanggan'));
    expect(d.bon.first.umurHari, 65);
    expect(d.sisaBon, d.bon.fold<int>(0, (a, b) => a + b.sisa));
    final lap = _l('bon_laporan').map(BonPelanggan.dariJson).toList();
    expect(lap.first.namaPelanggan, isNotNull);
    final r = RingkasanPiutang.dariJson(_d('bon_ringkasan'));
    expect(r.total, r.perCabang.fold<int>(0, (a, c) => a + c.sisa));
    final poin = _d('poin_pelanggan');
    expect((poin['riwayat'] as List).map((e) => RiwayatPoin.dariJson((e as Map).cast<String, dynamic>())).first.sumber, isNotEmpty);
  });

  test('bon awal dari impor tidak punya transaksi', () {
    final b = BonPelanggan.dariJson({..._l('bon_laporan').first, 'transaksi_id': null, 'nomor_transaksi': 'Bon awal'});
    expect(b.nomorTransaksi, 'Bon awal');
  });

  test('pelunasan dengan alokasi bon tertua', () {
    final p = Pelunasan.dariJson(_d('pelunasan'));
    expect(p.nomor, startsWith('PL-NGW-'));
    expect(p.alokasi.first.jumlah, greaterThan(0));
    expect(p.jumlah, p.alokasi.fold<int>(0, (a, x) => a + x.jumlah));
    expect(_l('pelunasan_hari_ini').map(Pelunasan.dariJson), isNotEmpty);
  });

  test('cari retur, retur selesai, retur menunggu', () {
    final c = CariRetur.dariJson(_d('retur_cari'));
    expect(c.baris.first.bisaRetur, '2.000');
    expect(c.pengecualian, isEmpty);
    final r = Retur.dariJson(_d('retur'));
    expect(r.selesai, isTrue);
    expect(r.kurangiBon + r.uangKembali, r.nilai);
    final m = Retur.dariJson(_d('retur_menunggu'));
    expect(m.status, 'menunggu');
    expect(m.pengecualian.single, contains('perlu persetujuan'));
    expect(_l('retur_belum_diproses').map(Retur.dariJson).single.status, 'menunggu');
  });

  test('persetujuan bon & retur terbungkus data seperti endpoint lain', () {
    final z = Persetujuan.dariJson(_d('persetujuan_bon'));
    expect(z.jenis, 'bon_lewat_batas');
    expect(z.data['sisa_setelah'], 38000);
    final semua = _l('persetujuan_menunggu').map(Persetujuan.dariJson).toList();
    expect(semua.map((x) => x.jenis), containsAll(['retur', 'bon_lewat_batas', 'harga_cabang']));
  });

  test('ringkasan kas memuat pelunasan & retur', () {
    final s = SesiKas.dariJson(_d('kas_ringkasan'));
    expect(s.pelunasanTunai, 300000);
    expect(s.uangSeharusnya, s.modalAwal + s.tunai! + s.pelunasanTunai! - s.returTunai! - s.pengeluaran!);
  });

  testWidgets('KartuPersetujuan menampilkan bon lewat batas & retur sesuai jenis', (t) async {
    final semua = _l('persetujuan_menunggu').map(Persetujuan.dariJson).toList();
    await t.pumpWidget(MaterialApp(
      theme: TemaTani.buat(),
      home: Scaffold(body: SingleChildScrollView(child: Column(children: [for (final p in semua) KartuPersetujuan(persetujuan: p, pemutus: 'Owner/Admin')]))),
    ));
    expect(find.text('Retur'), findsOneWidget);
    expect(find.text('Bon lewat batas'), findsNWidgets(2));
    expect(find.text('Ubah harga'), findsOneWidget);
    expect(find.text('Pak Warno'), findsWidgets);
    expect(find.textContaining('perlu persetujuan'), findsOneWidget);
    expect(find.text('Hanya Owner/Admin yang dapat memutuskan.'), findsNWidgets(4));
  });
}
