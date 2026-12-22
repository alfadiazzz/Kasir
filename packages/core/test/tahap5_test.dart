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

  test('laporan: ringkasan, grafik, dan tabel dari server terbaca dan diformat menurut tipenya', () {
    final l = Laporan.dariJson(_d('laporan_laba'));
    expect(l.ringkasan.first, ('Laba kotor', FormatTani.rupiah(_d('laporan_laba')['ringkasan'][0]['nilai'] as int)));
    expect(l.grafik.single.garis, isTrue);
    expect(l.tabel.map((t) => t.kunci), ['hari', 'cabang', 'produk']);
    expect(l.tabel.first.kolom.map((k) => k.angka), [false, true, true, true, true, true]);
    final jenis = (jsonDecode(File('test/fixture/laporan_daftar.json').readAsStringSync())['data'] as List).map((e) => JenisLaporan.dariJson((e as Map).cast<String, dynamic>()));
    expect(jenis.firstWhere((j) => j.jenis == 'piutang').filter, {'lokasi'});
  });

  test('teks tanpa gaya khusus (label bilah bawah, judul kolom) tetap memakai font aplikasi', () {
    final t = TemaTani.buat();
    expect(t.textTheme.labelMedium!.fontFamily, t.textTheme.bodyMedium!.fontFamily);
    expect(t.textTheme.titleSmall!.fontFamily, 'packages/tani99_core/PlusJakartaSans');
  });

  test('sel laporan menurut tipe', () {
    String f(Object? n, String t) => FormatTani.menurutTipe(n, t);
    expect(f(-45000, 'rupiah'), '-Rp45.000');
    expect(f('12.500', 'jumlah'), '12,5');
    expect(f('-3.000', 'jumlah'), '-3');
    expect(f('-0.500', 'jumlah'), '-0,5');
    expect(f(1234, 'angka'), '1.234');
    expect(f(18, 'persen'), '18%');
    expect(f('2026-12-22', 'tanggal'), '22-12-2026');
    expect(f(null, 'rupiah'), '–');
    expect(f('Cabang Ngawi', 'teks'), 'Cabang Ngawi');
  });

  test('riwayat persetujuan memuat pemutus, waktu, dan catatan', () {
    final p = Persetujuan.dariJson(((jsonDecode(File('test/fixture/persetujuan_riwayat.json').readAsStringSync()) as Map)['data'] as List).cast<Map<String, dynamic>>().first);
    expect(p.status, 'disetujui');
    expect(p.pemutus, isNotNull);
    expect(p.diputuskanPada, isNotNull);
    expect(p.catatan, 'sampai akhir bulan saja');
  });

  test('unduh: nama berkas dari server; galat JSON tetap terbaca walau diterima sebagai byte', () async {
    final lama = HttpOverrides.current;
    HttpOverrides.global = null; // binding test memblokir HTTP; server ini lokal
    addTearDown(() => HttpOverrides.global = lama);
    final server = await HttpServer.bind('127.0.0.1', 0);
    addTearDown(() => server.close(force: true));
    server.listen((r) async {
      if (r.uri.path.endsWith('ok')) {
        r.response.headers.set('content-disposition', 'attachment; filename=tani99-laba.xlsx');
        r.response.add([80, 75, 3, 4]);
      } else {
        r.response.statusCode = 422;
        r.response.headers.contentType = ContentType.json;
        r.response.write(jsonEncode({'pesan': 'Periode paling panjang 366 hari.'}));
      }
      await r.response.close();
    });
    final api = KlienApi(alamatServer: 'http://127.0.0.1:${server.port}', token: PenyimpananTokenMemori());
    final (isi, nama) = await api.unduh('/ok');
    expect(isi, [80, 75, 3, 4]);
    expect(nama, 'tani99-laba.xlsx');
    await expectLater(api.unduh('/gagal'), throwsA(isA<GalatApi>().having((e) => e.pesan, 'pesan', 'Periode paling panjang 366 hari.')));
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
