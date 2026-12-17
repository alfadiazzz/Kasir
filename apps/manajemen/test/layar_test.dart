import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/data.dart';
import 'package:tani99_manajemen/layar/pengaturan.dart';
import 'package:tani99_manajemen/layar/produk.dart';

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
    key: UniqueKey(),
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

  testWidgets('detail produk menampilkan banner HPP hanya bila server mengirim hpp_rata (Owner)', (t) async {
    final produkDasar = {
      'id': 7,
      'nama': 'Regent 50 SC',
      'kode': 'PRD-007',
      'kode_internal': 'INT-007',
      'kategori_id': 1,
      'dijual_curah': false,
      'punya_kedaluwarsa': true,
      'status': 'aktif',
      'satuan': [
        {'id': 11, 'nama': 'botol', 'faktor': '1', 'adalah_dasar': true, 'bisa_dijual': true, 'harga_eceran': 50000, 'harga_langganan': 48000, 'harga_grosir': 45000},
      ],
    };
    const sesi = StatusSesi(tahap: TahapSesi.masuk, hak: {'katalog.lihat'});

    // Owner: server menyertakan hpp_rata.
    await t.pumpWidget(
      _app(
        const LayarDetailProduk(key: Key('detail-owner'), sesi: sesi, id: 7),
        _Server({
          'GET /kategori': {'data': [{'id': 1, 'nama': 'Insektisida'}]},
          'GET /produk/7': {'data': {...produkDasar, 'hpp_rata': 36000}},
        }),
      ),
    );
    await t.pumpAndSettle();
    expect(find.byKey(const Key('banner-hpp-owner')), findsOneWidget);
    expect(find.textContaining('Rp36.000 / botol'), findsOneWidget);
    expect(find.textContaining('Margin 28,0%'), findsOneWidget);

    // Admin/Staf: server tidak menyertakan hpp_rata.
    await t.pumpWidget(
      _app(
        const LayarDetailProduk(key: Key('detail-admin'), sesi: sesi, id: 7),
        _Server({
          'GET /kategori': {'data': [{'id': 1, 'nama': 'Insektisida'}]},
          'GET /produk/7': {'data': produkDasar},
        }),
      ),
    );
    await t.pumpAndSettle();
    expect(find.byKey(const Key('banner-hpp-owner')), findsNothing);
  });
}
