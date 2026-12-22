import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/sesi.dart';
import '../model/tahap5.dart';
import 'klien_api.dart';

final apiManajemenProvider = Provider<ApiManajemen>((ref) => ApiManajemen(ref.watch(klienApiProvider)));

/// Endpoint Tahap 5 untuk aplikasi Manajemen. Tanggal = "2026-12-22"; null = hari ini menurut server.
class ApiManajemen {
  ApiManajemen(this._api);

  final KlienApi _api;

  Map<String, dynamic> _satu(Map<String, dynamic> r) => (r['data'] as Map).cast<String, dynamic>();

  Future<Beranda> beranda({String? tanggal}) async => Beranda.dariJson(_satu(await _api.get('/beranda', query: {'tanggal': ?tanggal})));

  Future<DetailCabang> detailCabang(int lokasi, {String? tanggal}) async =>
      DetailCabang.dariJson(_satu(await _api.get('/beranda/cabang/$lokasi', query: {'tanggal': ?tanggal})));

  Future<List<JenisLaporan>> daftarLaporan() async =>
      ((await _api.get('/laporan'))['data'] as List).map((e) => JenisLaporan.dariJson((e as Map).cast<String, dynamic>())).toList();

  /// [saring]: dari, sampai, lokasi, kategori; `tabel` + `halaman` untuk membuka halaman lain satu tabel.
  Future<Laporan> laporan(String jenis, Map<String, Object> saring) async => Laporan.dariJson(_satu(await _api.get('/laporan/$jenis', query: saring)));

  Future<(Uint8List, String)> eksporLaporan(String jenis, Map<String, Object> saring) => _api.unduh('/laporan/$jenis/ekspor', query: saring);

  Future<void> daftarkanTokenPush(String token, String platform) => _api.put('/perangkat/token-push', data: {'token': token, 'platform': platform});
}
