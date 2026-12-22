import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'kerangka.dart';
import 'notifikasi.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('id');
  runApp(ProviderScope(overrides: [
    jenisAplikasiProvider.overrideWithValue(JenisAplikasi.manajemen),
    penerimaNotifProvider.overrideWithValue(penerimaUntukPerangkatIni()),
  ], child: const AplikasiManajemen()));
}

class AplikasiManajemen extends StatelessWidget {
  const AplikasiManajemen({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Tani 99 Manajemen',
      debugShowCheckedModeBanner: false,
      theme: TemaTani.buat(),
      home: GerbangSesi(
        namaAplikasi: 'Tani 99 Manajemen',
        isi: (context, sesi) => KerangkaManajemen(sesi: sesi),
      ),
    );
  }
}
