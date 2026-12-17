import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

class _Palsu implements HttpClientAdapter {
  _Palsu(this.rute);
  final Map<String, (int, Map<String, dynamic>)> rute;
  final diterima = <RequestOptions>[];
  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? b, Future<void>? c) async {
    diterima.add(o);
    final (s, isi) = rute['${o.method} ${o.uri.path.replaceFirst('/api/v1', '')}'] ?? (404, {'pesan': 'x'});
    return ResponseBody.fromString(jsonEncode(isi), s, headers: {Headers.contentTypeHeader: ['application/json']});
  }
  @override
  void close({bool force = false}) {}
}

const _trx = {
  'id': 7, 'nomor': 'T99-NGW-261217-001', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': 'selesai',
  'tingkat': 'langganan', 'jumlah_item': 3, 'total': 112500, 'dibayar': 120000, 'kembalian': 7500, 'cetak_ulang': 0,
  'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi', 'jenis': 'cabang'},
  'kasir': {'id': 5, 'nama': 'Joko'},
  'pelanggan': {'id': 3, 'nama': 'Pak Slamet', 'no_hp': '081234500001'},
  'baris': [
    {'id': 1, 'produk_id': 9, 'satuan_produk_id': 20, 'nama_produk': 'Urea', 'nama_satuan': 'kg', 'jumlah': '12.500', 'harga_satuan': 9000, 'sumber_harga': 'tingkat', 'subtotal': 112500},
  ],
  'pembayaran': [
    {'metode': 'tunai', 'jumlah': 112500, 'uang_diterima': 120000, 'rekening': null, 'referensi': null},
  ],
  'stok_terbaru': [
    {'produk_id': 9, 'tersedia': '87.500'},
  ],
};

void main() {
  late _Palsu server;
  late ApiKasir api;
  setUp(() {
    server = _Palsu({
      'POST /transaksi': (201, {'data': _trx}),
      'GET /kas/aktif': (200, {'data': null, 'belum_ditutup': null}),
      'POST /otorisasi': (201, {'data': {'token': 'abc', 'aksi': 'batalkan_transaksi', 'kedaluwarsa': '2026-12-17T09:02:00+07:00', 'oleh': {'id': 1, 'nama': 'Bu Wulan'}}}),
      // bentuk persis seperti server: dibungkus `data`
      'POST /kas/buka': (201, {'data': {'id': 3, 'tanggal': '2026-12-17', 'status': 'buka', 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi', 'jenis': 'cabang'}, 'perangkat': {'id': 6, 'nama': 'Kasir 1'}, 'modal_awal': 200000, 'dibuka_pada': '2026-12-17T16:00:35+07:00', 'ditutup_pada': null, 'uang_dihitung': null, 'uang_seharusnya': null, 'selisih': null, 'selisih_besar': false, 'rincian_pecahan': null, 'catatan': null}}),
      'GET /katalog/sinkron': (200, {'data': {
        'waktu_server': '2026-12-17T09:00:00+07:00', 'penuh': true, 'segarkan_pada': null, 'jumlah_produk': 1, 'jumlah_satuan': 1, 'lanjut': null, 'dihapus': [],
        'produk': [
          {'id': 9, 'kode': 'UREA', 'kode_internal': '12345', 'nama': 'Urea', 'merek': null, 'kategori': 'Pupuk', 'dijual_curah': true, 'punya_kedaluwarsa': true, 'stok': '87.500', 'ed_terdekat': '2027-01-01',
            'satuan': [{'id': 20, 'nama': 'kg', 'faktor': '1.000', 'adalah_dasar': true, 'barcode': null, 'harga': {'eceran': {'harga': 9000, 'sumber': 'dasar', 'berlaku_sampai': null}, 'langganan': {'harga': 9000, 'sumber': 'dasar', 'berlaku_sampai': null}, 'grosir': {'harga': 8600, 'sumber': 'dasar', 'berlaku_sampai': null}}}]},
        ],
      }}),
    });
    final simpan = PenyimpananTokenMemori();
    api = ApiKasir(KlienApi(alamatServer: 'https://t.test', token: simpan, dio: Dio()..httpClientAdapter = server));
  });

  test('Transaksi.dariJson membaca struk lengkap', () {
    final t = Transaksi.dariJson(_trx);
    expect(t.nomor, 'T99-NGW-261217-001');
    expect(t.total, 112500);
    expect(t.kembalian, 7500);
    expect(t.pelanggan?.nama, 'Pak Slamet');
    expect(t.baris.single.jumlah, '12.500');
    expect(t.pembayaran.single.uangDiterima, 120000);
    expect(t.dibatalkan, isFalse);
  });

  test('kirimTransaksi memakai kunci idempotensi yang diberikan (kirim ulang aman)', () async {
    final t = await api.kirimTransaksi({'baris': []}, kunci: 'kunci-1');
    expect(t.transaksi.id, 7);
    expect(t.stokTerbaru['9'], '87.500');
    expect(server.diterima.single.headers['Idempotency-Key'], 'kunci-1');
  });

  test('bukaKas membaca sesi dengan lokasi dari server', () async {
    final s = await api.bukaKas(200000);
    expect(s.modalAwal, 200000);
    expect(s.lokasi?.nama, 'Cabang Ngawi');
  });

  test('kasAktif kosong → null; katalog & otorisasi terbaca', () async {
    final k = await api.kasAktif();
    expect(k.aktif, isNull);
    expect(k.belumDitutup, isNull);

    final h = await api.halamanKatalog();
    expect(h.produk.single.satuan.single.harga['grosir']!.harga, 8600);
    expect(h.produk.single.satuan.single.faktor, '1.000');
    expect(h.lanjut, isNull);

    final o = await api.mintaOtorisasi(pin: '271828', aksi: 'batalkan_transaksi', subjek: '7');
    expect(o.token, 'abc');
    expect(o.namaPemberi, 'Bu Wulan');
  });

  testWidgets('DialogPin mengembalikan PIN yang diketik', (t) async {
    t.view.physicalSize = const Size(800, 1200);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    String? hasil;
    await t.pumpWidget(MaterialApp(
      theme: TemaTani.buat(),
      home: Builder(builder: (c) => Scaffold(body: TextButton(onPressed: () async => hasil = await DialogPin.tampil(c, judul: 'PIN Owner/Admin', keterangan: 'Batalkan transaksi'), child: const Text('buka')))),
    ));
    await t.tap(find.text('buka'));
    await t.pumpAndSettle();
    expect(find.text('PIN Owner/Admin'), findsOneWidget);
    for (final d in '271828'.split('')) {
      await t.tap(find.widgetWithText(OutlinedButton, d));
      await t.pump();
    }
    await t.pumpAndSettle();
    expect(hasil, '271828');
  });

  testWidgets('KartuPersetujuan menampilkan harga lama→baru dan memanggil setuju/tolak', (t) async {
    final p = Persetujuan.dariJson({
      'id': 4, 'jenis': 'harga_cabang', 'status': 'menunggu', 'lokasi': {'id': 4, 'kode': 'MDN', 'nama': 'Cabang Madiun', 'jenis': 'cabang'},
      'diminta_oleh': {'id': 8, 'nama': 'Andi'}, 'catatan': null, 'dibuat_pada': '2026-12-17T08:00:00+07:00',
      'data': {'nama_produk': 'Regent 50 SC', 'satuan': 'botol', 'tingkat': 'langganan', 'harga_lama': 50000, 'harga_baru': 48000, 'alasan': 'Pelanggan minta murah', 'berlaku_sampai': null},
    });
    var setuju = false, tolak = false;
    await t.pumpWidget(MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: KartuPersetujuan(persetujuan: p, saatSetuju: () => setuju = true, saatTolak: () => tolak = true))));
    expect(find.text('Regent 50 SC (botol)'), findsOneWidget);
    expect(find.textContaining('Rp50.000'), findsOneWidget);
    expect(find.textContaining('Rp48.000'), findsOneWidget);
    expect(find.textContaining('Pelanggan minta murah'), findsOneWidget);
    await t.tap(find.text('Setujui'));
    await t.tap(find.text('Tolak'));
    expect(setuju && tolak, isTrue);
  });
}
