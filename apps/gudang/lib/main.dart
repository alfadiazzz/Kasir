import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'beranda.dart';

void main() {
  runApp(ProviderScope(overrides: [jenisAplikasiProvider.overrideWithValue(JenisAplikasi.gudang)], child: const AplikasiGudang()));
}

class AplikasiGudang extends StatelessWidget {
  const AplikasiGudang({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Tani 99 Gudang',
      debugShowCheckedModeBanner: false,
      theme: TemaTani.buat(skala: SkalaTani.pda),
      home: GerbangSesi(namaAplikasi: 'Tani 99 Gudang', isi: (context, sesi) => BerandaGudang(sesi: sesi)),
    );
  }
}
