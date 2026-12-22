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
}
