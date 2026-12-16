import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/data.dart';
import 'package:tani99_manajemen/layar/pengaturan.dart';

class _Server implements HttpClientAdapter {
  _Server(this.rute);

  final Map<String, Object> rute;
  final List<RequestOptions> diterima = [];

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? body, Future<void>? cancel) async {
    diterima.add(o);
    final isi = rute['${o.method} ${o.uri.path.replaceFirst('/api/v1', '')}'];
    return ResponseBody.fromString(
      jsonEncode(isi ?? {'pesan': 'Tidak ada'}),
      isi == null ? 404 : 200,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
      },
    );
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

void main() {
  testWidgets('menu Data hanya menampilkan yang boleh dibuka', (t) async {
    const admin = StatusSesi(tahap: TahapSesi.masuk, hak: {'katalog.lihat', 'katalog.kelola', 'impor.kelola'});
    await t.pumpWidget(_app(const Scaffold(body: LayarData(sesi: admin)), _Server({})));
    expect(find.text('Produk & harga'), findsOneWidget);
    expect(find.text('Impor CSV/Excel'), findsOneWidget);
    expect(find.text('Akun'), findsNothing);
    expect(find.text('Perangkat'), findsNothing);
    expect(find.text('Lokasi'), findsNothing);
  });

  testWidgets('pengaturan dimuat dari server dan bisa diubah owner', (t) async {
    final server = _Server({
      'GET /pengaturan': {
        'data': [
          {'kunci': 'poin_per_rupiah', 'nilai': 10000, 'tipe': 'integer', 'label': 'Belanja per 1 poin (Rp)', 'bawaan': 10000},
          {'kunci': 'toko_nama', 'nilai': 'Tani 99', 'tipe': 'string', 'label': 'Nama toko', 'bawaan': 'Tani 99'},
        ],
      },
      'PATCH /pengaturan': {'data': []},
    });
    const owner = StatusSesi(tahap: TahapSesi.masuk, hak: {'pengaturan.kelola'});
    await t.pumpWidget(_app(const LayarPengaturan(sesi: owner), server));
    await t.pumpAndSettle();
    expect(find.text('Belanja per 1 poin (Rp)'), findsOneWidget);
    expect(find.text('10.000'), findsOneWidget);

    await t.tap(find.text('Nama toko'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'Tani 99 Ngawi');
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    final patch = server.diterima.firstWhere((o) => o.method == 'PATCH');
    expect(patch.data, {
      'nilai': {'toko_nama': 'Tani 99 Ngawi'},
    });
    expect(patch.headers['Idempotency-Key'], isNotNull);
  });
}
