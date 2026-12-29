import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'kerangka.dart';

/// Harus sama dengan `version` di pubspec.yaml (dijaga versi_kasir_test.dart). Naikkan setiap membuat pemasang baru.
const versiKasir = '0.2.0';

void main() {
  runApp(ProviderScope(
    overrides: [
      jenisAplikasiProvider.overrideWithValue(JenisAplikasi.kasir),
      versiAplikasiProvider.overrideWithValue(versiKasir),
    ],
    child: const AplikasiKasir(),
  ));
}

class AplikasiKasir extends StatelessWidget {
  const AplikasiKasir({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Tani 99 Kasir',
      debugShowCheckedModeBanner: false,
      theme: TemaTani.buat(),
      home: GerbangSesi(namaAplikasi: 'Tani 99 Kasir', isi: (context, sesi) => KerangkaKasir(sesi: sesi)),
    );
  }
}
