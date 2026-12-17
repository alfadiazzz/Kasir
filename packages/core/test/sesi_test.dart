import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';

/// Server palsu: memetakan "METODE /jalur" ke (status, isi).
class ServerPalsu implements HttpClientAdapter {
  ServerPalsu(this.rute);

  final Map<String, (int, Map<String, dynamic>)> rute;
  final List<RequestOptions> diterima = [];

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? body, Future<void>? cancel) async {
    diterima.add(o);
    final kunci = '${o.method} ${o.uri.path.replaceFirst('/api/v1', '')}';
    final (status, isi) = rute[kunci] ?? (404, {'pesan': 'Data tidak ditemukan.'});
    return ResponseBody.fromString(jsonEncode(isi), status, headers: {
      Headers.contentTypeHeader: ['application/json'],
    });
  }

  @override
  void close({bool force = false}) {}
}

const _perangkat = {
  'id': 1,
  'nama': 'Kasir 1',
  'jenis': 'kasir',
  'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi', 'jenis': 'cabang'},
};

void main() {
  late PenyimpananTokenMemori simpan;
  late ServerPalsu server;

  ProviderContainer buat() {
    final dio = Dio()..httpClientAdapter = server;
    return ProviderContainer(overrides: [
      jenisAplikasiProvider.overrideWithValue(JenisAplikasi.kasir),
      penyimpananTokenProvider.overrideWithValue(simpan),
      klienApiProvider.overrideWithValue(KlienApi(alamatServer: '', token: simpan, dio: dio)),
    ]);
  }

  setUp(() {
    simpan = PenyimpananTokenMemori();
    server = ServerPalsu({
      'POST /perangkat/daftar': (201, {'token_perangkat': 'tp', 'perangkat': _perangkat}),
      'GET /auth/perangkat': (200, {'perangkat': _perangkat}),
      'POST /auth/pin': (200, {
        'token': 'tu',
        'perangkat': _perangkat,
        'pengguna': {'id': 5, 'nama': 'Rina', 'peran': 'staf', 'peran_label': 'Staf operasional', 'lokasi': _perangkat['lokasi']},
        'hak': ['harga.ajukan', 'stok.lihat'],
      }),
    });
  });

  test('perangkat baru: daftar → PIN → masuk, token tersimpan', () async {
    final c = buat();
    await Future<void>.delayed(Duration.zero);
    await c.read(sesiProvider.notifier).muat();
    expect(c.read(sesiProvider).tahap, TahapSesi.belumTerdaftar);

    await c.read(sesiProvider.notifier).daftarPerangkat(alamatServer: 'https://tani99.test', kode: 'ABCD2345');
    expect(c.read(sesiProvider).tahap, TahapSesi.perluPin);
    expect(c.read(sesiProvider).perangkat?.lokasi?.kode, 'NGW');
    expect(simpan.perangkat, 'tp');
    expect(simpan.server, 'https://tani99.test');

    final ok = await c.read(sesiProvider.notifier).masukPin('583920');
    expect(ok, isTrue);
    final s = c.read(sesiProvider);
    expect(s.tahap, TahapSesi.masuk);
    expect(s.pengguna?.nama, 'Rina');
    expect(s.boleh('harga.ajukan'), isTrue);
    expect(s.boleh('katalog.kelola'), isFalse);
    expect(simpan.pengguna, 'tu');

    // Request PIN memakai token perangkat dan membawa Idempotency-Key.
    final pin = server.diterima.lastWhere((o) => o.path == '/auth/pin');
    expect(pin.headers['Authorization'], 'Bearer tp');
    expect(pin.headers['Idempotency-Key'], isNotNull);
  });

  test('PIN salah menampilkan pesan dari server', () async {
    server.rute['POST /auth/pin'] = (422, {'pesan': 'PIN salah. Sisa 4 percobaan sebelum perangkat dikunci.'});
    simpan
      ..server = 'https://tani99.test'
      ..perangkat = 'tp';
    final c = buat();
    await c.read(sesiProvider.notifier).muat();
    expect(await c.read(sesiProvider.notifier).masukPin('111112'), isFalse);
    expect(c.read(sesiProvider).galat, 'PIN salah. Sisa 4 percobaan sebelum perangkat dikunci.');
    expect(c.read(sesiProvider).terkunciSampai, isNull);
    expect(c.read(sesiProvider).tahap, TahapSesi.perluPin);
  });

  test('PIN dikunci (429) menyimpan waktu terkunciSampai dari pesan server', () async {
    server.rute['POST /auth/pin'] = (429, {'pesan': 'PIN salah 5 kali. Perangkat dikunci 60 detik.'});
    simpan
      ..server = 'https://tani99.test'
      ..perangkat = 'tp';
    final c = buat();
    await c.read(sesiProvider.notifier).muat();
    final sebelum = DateTime.now();
    expect(await c.read(sesiProvider.notifier).masukPin('111112'), isFalse);
    final s = c.read(sesiProvider);
    expect(s.galat, 'PIN salah 5 kali. Perangkat dikunci 60 detik.');
    expect(s.terkunciSampai, isNotNull);
    expect(s.terkunciSampai!.difference(sebelum).inSeconds, greaterThanOrEqualTo(58));
  });

  test('kode untuk jenis perangkat lain ditolak di aplikasi', () async {
    server.rute['POST /perangkat/daftar'] = (201, {'token_perangkat': 'tp', 'perangkat': {..._perangkat, 'jenis': 'gudang'}});
    final c = buat();
    await c.read(sesiProvider.notifier).daftarPerangkat(alamatServer: 'https://x.test', kode: 'K');
    expect(c.read(sesiProvider).tahap, TahapSesi.belumTerdaftar);
    expect(c.read(sesiProvider).galat, contains('bukan aplikasi kasir'));
    expect(simpan.perangkat, isNull);
  });

  test('perangkat dicabut → kembali ke layar daftar', () async {
    server.rute['GET /auth/perangkat'] = (401, {'pesan': 'Perangkat ini belum terdaftar atau sudah dicabut. Hubungi owner/admin.'});
    simpan
      ..server = 'https://x.test'
      ..perangkat = 'tp';
    final c = buat();
    await c.read(sesiProvider.notifier).muat();
    expect(c.read(sesiProvider).tahap, TahapSesi.belumTerdaftar);
    expect(simpan.perangkat, isNull);
  });

  test('koneksi putus diterjemahkan ke pesan Indonesia', () async {
    final dio = Dio()..httpClientAdapter = _Putus();
    final api = KlienApi(alamatServer: 'https://x.test', token: simpan, dio: dio);
    expect(
      () => api.get('/produk'),
      throwsA(isA<GalatApi>().having((e) => e.terputus, 'terputus', true).having((e) => e.pesan, 'pesan', contains('Koneksi terputus'))),
    );
  });

  // K-319: aplikasi membedakan 409 "sedang diproses" dari 409 lain lewat data.kode, bukan lewat pesan.
  test('409 dari server: kode sedang_diproses dikenali, 409 harga berubah tidak', () async {
    server.rute['POST /transaksi'] = (409, {'pesan': 'Permintaan yang sama sedang diproses. Tunggu sebentar.', 'data': {'kode': 'sedang_diproses'}});
    final api = KlienApi(alamatServer: 'https://tani99.test', token: simpan, dio: Dio()..httpClientAdapter = server);
    await expectLater(
      api.post('/transaksi', data: {}, kunciIdempotensi: 'k1'),
      throwsA(isA<GalatApi>().having((e) => e.sedangDiproses, 'sedangDiproses', true).having((e) => e.kode, 'kode', 'sedang_diproses')),
    );

    server.rute['POST /transaksi'] = (409, {
      'pesan': 'Harga berubah. Keranjang diperbarui, periksa lagi sebelum membayar.',
      'data': {
        'harga': [
          {'satuan_produk_id': 1, 'harga_satuan': 38000, 'sumber_harga': 'eceran'}
        ]
      },
    });
    await expectLater(
      api.post('/transaksi', data: {}, kunciIdempotensi: 'k2'),
      throwsA(isA<GalatApi>().having((e) => e.sedangDiproses, 'sedangDiproses', false).having((e) => e.kode, 'kode', isNull)),
    );
  });
}

class _Putus implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? b, Future<void>? c) =>
      throw DioException.connectionError(requestOptions: o, reason: 'putus');
  @override
  void close({bool force = false}) {}
}
