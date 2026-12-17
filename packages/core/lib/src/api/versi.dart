import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/sesi.dart';
import 'klien_api.dart';

/// true bila [versi] lebih rendah dari [minimum] (angka dipisah titik, mis. 0.9.10 < 0.10.0).
bool versiDiBawah(String versi, String minimum) {
  List<int> pecah(String v) => v.split('+').first.split('.').map((x) => int.tryParse(x) ?? 0).toList();
  final a = pecah(versi);
  final b = pecah(minimum);
  for (var i = 0; i < 3; i++) {
    final x = i < a.length ? a[i] : 0;
    final y = i < b.length ? b[i] : 0;
    if (x != y) return x < y;
  }
  return false;
}

/// Versi minimum aplikasi ini dari server (`GET /versi/{aplikasi}`), diperiksa saat dibuka lalu tiap 5 menit.
/// Kalau server tidak terjangkau, tidak ada nilai baru: aplikasi tetap bisa dipakai offline.
final versiMinimumProvider = StreamProvider<String?>((ref) async* {
  final api = ref.watch(klienApiProvider);
  final jenis = ref.watch(jenisAplikasiProvider).name;
  while (true) {
    var jeda = const Duration(minutes: 5);
    try {
      yield (await api.get('/versi/$jenis'))['versi_minimum'] as String?;
    } on GalatApi {
      jeda = const Duration(seconds: 30);
    }
    await Future<void>.delayed(jeda);
  }
});
