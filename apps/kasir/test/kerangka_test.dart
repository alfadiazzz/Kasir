import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/kerangka.dart';

void main() {
  testWidgets('kerangka kasir menampilkan sidebar, kasir dan cabang', (t) async {
    t.view.physicalSize = const Size(1366, 768);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    const lokasi = Lokasi(id: 2, kode: 'NGW', nama: 'Cabang Ngawi', jenis: 'cabang');
    const sesi = StatusSesi(
      tahap: TahapSesi.masuk,
      perangkat: InfoPerangkat(id: 1, nama: 'Kasir 1', jenis: 'kasir', lokasi: lokasi),
      pengguna: Pengguna(id: 5, nama: 'Rina', peran: 'staf', peranLabel: 'Staf operasional', lokasi: lokasi),
    );
    await t.pumpWidget(ProviderScope(
      overrides: [koneksiProvider.overrideWithValue(const AsyncData(true))],
      child: MaterialApp(theme: TemaTani.buat(), home: const KerangkaKasir(sesi: sesi)),
    ));
    for (final (_, label, _) in menuKasir) {
      expect(find.text(label), findsWidgets);
    }
    expect(find.textContaining('Kasir: Rina · Cabang Ngawi'), findsOneWidget);
    expect(find.text('Online'), findsOneWidget);

    await t.tap(find.text('Bon'));
    await t.pump();
    expect(find.text('Tekan F4 untuk mencari pelanggan.'), findsOneWidget);
  });
}
