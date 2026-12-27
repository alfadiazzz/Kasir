import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/barang_masuk.dart';
import 'package:tani99_manajemen/layar/lokasi.dart';
import 'package:tani99_manajemen/layar/stok.dart';
import 'package:tani99_manajemen/layar/surat_jalan.dart';

/// Fixture = respons server sungguhan (diambil dari server demo), supaya bentuk JSON tidak melenceng.
class _Server implements HttpClientAdapter {
  _Server(this.rute);

  final Map<String, Object> rute;
  final List<RequestOptions> diterima = [];

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? body, Future<void>? cancel) async {
    diterima.add(o);
    final isi = rute['${o.method} ${o.uri.path.replaceFirst('/api/v1', '')}'];
    return ResponseBody.fromString(jsonEncode(isi ?? {'pesan': 'Tidak ada'}), isi == null ? 404 : 200, headers: {
      Headers.contentTypeHeader: ['application/json'],
    });
  }

  @override
  void close({bool force = false}) {}
}

Widget _app(Widget anak, _Server server) {
  final token = PenyimpananTokenMemori();
  return ProviderScope(
    overrides: [
      jenisAplikasiProvider.overrideWithValue(JenisAplikasi.manajemen),
      penyimpananTokenProvider.overrideWithValue(token),
      klienApiProvider.overrideWithValue(KlienApi(alamatServer: 'http://uji', token: token, dio: Dio()..httpClientAdapter = server)),
    ],
    child: MaterialApp(theme: TemaTani.buat(), home: anak),
  );
}

const _lok = {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi'};
const _pusat = {'id': 1, 'kode': 'PST', 'nama': 'Gudang Pusat'};

Map<String, dynamic> _sj({bool selisih = false, bool dicek = false, String status = 'diterima'}) => {
      'id': 1, 'nomor': 'SJ-261217-001', 'arah': 'kirim', 'status': status, 'asal': _pusat, 'tujuan': _lok, 'permintaan_id': null, 'catatan': null,
      'dibuat_pada': '2026-12-17T15:39:35+07:00', 'dikirim_pada': '2026-12-17T15:39:35+07:00', 'diterima_pada': '2026-12-17T17:00:00+07:00',
      'ada_selisih': selisih, 'selisih_dicek': dicek,
      'baris': [
        {'produk_id': 1, 'nama': 'Decis 25 EC 100 ml', 'punya_kedaluwarsa': true, 'satuan_produk_id': 1, 'satuan': 'botol', 'faktor': '1.000', 'satuan_dasar': 'botol',
          'jumlah_rencana': null, 'dikirim_dasar': '5.000', 'diterima_dasar': selisih ? '4.000' : '5.000', 'rusak_dasar': '0.000', 'selisih_dasar': selisih ? '-1.000' : '0.000',
          'alasan_selisih': selisih ? 'Satu botol hilang' : null, 'batch': [{'tgl_kedaluwarsa': '2027-05-26', 'jumlah_dasar': '5.000'}]},
      ],
    };

void main() {
  testWidgets('menu Stok mengikuti hak', (t) async {
    const admin = StatusSesi(tahap: TahapSesi.masuk, hak: {'penerimaan.lihat', 'suratjalan.lihat', 'permintaan.lihat', 'stok.atur_minimum'});
    const stafCabang = StatusSesi(tahap: TahapSesi.masuk, hak: {'suratjalan.lihat', 'permintaan.lihat'});
    await t.pumpWidget(_app(const LayarStokMenu(sesi: admin), _Server({})));
    expect(find.text('Barang masuk'), findsOneWidget);
    expect(find.text('Stok minimum'), findsOneWidget);
    await t.pumpWidget(_app(const LayarStokMenu(sesi: stafCabang), _Server({})));
    await t.pumpAndSettle();
    expect(find.text('Barang masuk'), findsNothing);
    expect(find.text('Stok minimum'), findsNothing);
    expect(find.text('Surat jalan'), findsOneWidget);
  });

  testWidgets('surat jalan: badge Selisih di daftar, alasan di detail, Sudah dicek hanya untuk yang berhak', (t) async {
    final ringkas = Map<String, dynamic>.from(_sj(selisih: true))..remove('baris')..['jumlah_baris'] = 1;
    final server = _Server({
      'GET /surat-jalan': {'data': [ringkas]},
      'GET /surat-jalan/1': {'data': _sj(selisih: true)},
      'POST /surat-jalan/1/selisih-dicek': {'data': _sj(selisih: true, dicek: true)},
    });
    const admin = StatusSesi(tahap: TahapSesi.masuk, hak: {'suratjalan.lihat', 'suratjalan.cek_selisih'});
    await t.pumpWidget(_app(const LayarSuratJalan(sesi: admin), server));
    await t.pumpAndSettle();
    expect(find.text('Selisih'), findsOneWidget);
    await t.tap(find.textContaining('SJ-261217-001'));
    await t.pumpAndSettle();
    expect(find.textContaining('Satu botol hilang'), findsOneWidget);
    expect(find.byTooltip('Bagikan PDF'), findsOneWidget);
    await t.tap(find.text('Sudah dicek'));
    await t.pumpAndSettle();
    expect(server.diterima.where((o) => o.path.endsWith('/selisih-dicek')), hasLength(1));
  });

  testWidgets('surat jalan: tanpa hak cek_selisih tidak ada tombol Sudah dicek', (t) async {
    final server = _Server({'GET /surat-jalan/1': {'data': _sj(selisih: true)}});
    const owner = StatusSesi(tahap: TahapSesi.masuk, hak: {'suratjalan.lihat'});
    await t.pumpWidget(_app(const LayarDetailSuratJalan(sesi: owner, id: 1), server));
    await t.pumpAndSettle();
    expect(find.text('Sudah dicek'), findsNothing);
  });

  test('PDF surat jalan terbentuk', () async {
    final b = await pdfSuratJalan(SuratJalan.dariJson(_sj(selisih: true)));
    expect(String.fromCharCodes(b.take(4)), '%PDF');
  });

  testWidgets('permintaan: proses jadi draf surat jalan', (t) async {
    final server = _Server({
      'GET /permintaan-barang': {'data': [
        {'id': 1, 'lokasi': _lok, 'status': 'disetujui', 'catatan': 'Stok menipis menjelang musim tanam', 'alasan_tolak': null, 'dibuat_oleh': 'Rina', 'dibuat_pada': '2026-12-17T15:39:35+07:00', 'surat_jalan_id': null,
          'baris': [{'produk_id': 6, 'nama': 'Furadan 3 GR 2 kg', 'satuan_produk_id': 10, 'satuan': 'bungkus', 'jumlah': '10.000'}]},
      ]},
      'POST /permintaan-barang/1/proses': {'data': _sj(status: 'draf')},
      'GET /surat-jalan/1': {'data': _sj(status: 'draf')},
    });
    const admin = StatusSesi(tahap: TahapSesi.masuk, hak: {'permintaan.lihat', 'permintaan.proses', 'suratjalan.buat'});
    await t.pumpWidget(_app(const LayarPermintaan(sesi: admin), server));
    await t.pumpAndSettle();
    await t.tap(find.textContaining('Cabang Ngawi'));
    await t.pumpAndSettle();
    expect(find.text('Furadan 3 GR 2 kg 10 bungkus'), findsOneWidget);
    expect(find.text('Tolak'), findsOneWidget, reason: 'Toko Pusat belum aktif: gudang yang menolak');
    await t.tap(find.text('Proses jadi surat jalan'));
    await t.pumpAndSettle();
    expect(find.text('Batalkan draf'), findsOneWidget, reason: 'langsung membuka draf yang dibuat');
  });

  testWidgets('barang masuk: harga beli hanya bila dikirim server; batalkan minta alasan', (t) async {
    Map<String, dynamic> p({bool harga = false}) => {
          'id': 5, 'nomor': 'PB-261217-001', 'lokasi_id': 1, 'supplier': {'id': 1, 'nama': 'PT Agro Makmur Sentosa'}, 'no_faktur': 'F-77', 'tgl_faktur': '2026-12-17',
          'dibuat_oleh': 'Joko', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': 'selesai', 'alasan_batal': null, 'harga_beli_belum_lengkap': false,
          'baris': [{'produk_id': 1, 'nama': 'Decis 25 EC 100 ml', 'satuan': 'botol', 'jumlah': '24.000', 'jumlah_dasar': '24.000', 'tgl_kedaluwarsa': '2028-01-31', if (harga) 'harga_beli_satuan': 31000}],
        };
    final server = _Server({
      'GET /penerimaan': {'data': [p(harga: true)]},
      'POST /penerimaan/5/batalkan': {'data': p()..['status'] = 'batal'},
    });
    const owner = StatusSesi(tahap: TahapSesi.masuk, hak: {'penerimaan.lihat', 'penerimaan.batalkan', 'hpp.lihat'});
    await t.pumpWidget(_app(const LayarBarangMasuk(sesi: owner), server));
    await t.pumpAndSettle();
    await t.tap(find.textContaining('PB-261217-001'));
    await t.pumpAndSettle();
    expect(find.text('Rp31.000'), findsOneWidget);
    await t.tap(find.text('Batalkan'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'Salah faktur');
    await t.pump();
    await t.tap(find.text('Batalkan penerimaan'));
    await t.pumpAndSettle();
    final post = server.diterima.firstWhere((o) => o.method == 'POST');
    expect((post.data as Map)['alasan'], 'Salah faktur');
  });

  testWidgets('permintaan menunggu: Admin menyetujui sebagian, Owner hanya melihat', (t) async {
    final p = {'id': 1, 'lokasi': _lok, 'status': 'menunggu', 'catatan': null, 'alasan_tolak': null, 'dibuat_oleh': 'Rina', 'dibuat_pada': '2026-12-27T08:00:00+07:00', 'surat_jalan_id': null,
      'baris': [{'id': 9, 'produk_id': 6, 'nama': 'Urea', 'satuan_produk_id': 10, 'satuan': 'sak', 'jumlah': '10.000', 'jumlah_disetujui': null, 'faktor': '1.000', 'satuan_dasar': 'sak', 'stok_cabang': '2.000', 'sisa_pusat': '8.000'}]};
    final server = _Server({'GET /permintaan-barang': {'data': [p]}, 'GET /permintaan-barang/1': {'data': p}, 'POST /permintaan-barang/1/setujui': {'data': p}});
    await t.pumpWidget(_app(const LayarPermintaan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'permintaan.lihat'})), server));
    await t.pumpAndSettle();
    await t.tap(find.textContaining('Cabang Ngawi'));
    await t.pumpAndSettle();
    expect(find.text('Periksa & setujui'), findsNothing);

    await t.pumpWidget(const SizedBox());
    await t.pumpWidget(_app(const LayarPermintaan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'permintaan.lihat', 'permintaan.proses', 'permintaan.putuskan'})), server));
    await t.pumpAndSettle();
    await t.tap(find.textContaining('Cabang Ngawi'));
    await t.pumpAndSettle();
    expect(find.text('Proses jadi surat jalan'), findsNothing);
    await t.tap(find.text('Periksa & setujui'));
    await t.pumpAndSettle();
    await t.tap(find.widgetWithText(FilledButton, 'Setujui'));
    await t.pumpAndSettle();
    final post = server.diterima.singleWhere((o) => o.method == 'POST');
    expect((post.data as Map)['baris'], [{'id': 9, 'jumlah': '8.000'}]);
  });

  testWidgets('lokasi: Owner mengaktifkan Toko Pusat', (t) async {
    final server = _Server({
      'GET /lokasi': {'data': [{'id': 1, 'kode': 'PST', 'nama': 'Gudang Pusat', 'jenis': 'pusat', 'alamat': null, 'telepon': null, 'aktif': true, 'melayani_penjualan': false, 'nama_toko': null}]},
      'PATCH /lokasi/1': {'data': <String, Object?>{}},
    });
    await t.pumpWidget(_app(const LayarLokasi(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'lokasi.kelola'})), server));
    await t.pumpAndSettle();
    await t.tap(find.text('Gudang Pusat'));
    await t.pumpAndSettle();
    expect(find.text('Toko Pusat'), findsNothing);
    await t.tap(find.text('Melayani penjualan'));
    await t.pumpAndSettle();
    expect(find.text('Toko Pusat'), findsOneWidget);
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    final data = server.diterima.singleWhere((o) => o.method == 'PATCH').data as Map;
    expect([data['melayani_penjualan'], data['nama_toko']], [true, 'Toko Pusat']);
  });
}
