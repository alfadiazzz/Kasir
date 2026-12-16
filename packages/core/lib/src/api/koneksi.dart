import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/sesi.dart';
import 'klien_api.dart';

/// true = tersambung ke server. Diperiksa tiap 15 detik lewat `GET /versi/{aplikasi}`.
final koneksiProvider = StreamProvider<bool>((ref) async* {
  final api = ref.watch(klienApiProvider);
  final jenis = ref.watch(jenisAplikasiProvider).name;
  while (true) {
    try {
      await api.get('/versi/$jenis');
      yield true;
    } on GalatApi catch (e) {
      yield !e.terputus;
    }
    await Future<void>.delayed(const Duration(seconds: 15));
  }
});
