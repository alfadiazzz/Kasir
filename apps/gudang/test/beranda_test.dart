import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_gudang/beranda.dart';

StatusSesi _sesi(Lokasi l) => StatusSesi(
      tahap: TahapSesi.masuk,
      perangkat: InfoPerangkat(id: 1, nama: 'PDA 1', jenis: 'gudang', lokasi: l),
      pengguna: const Pengguna(id: 5, nama: 'Joko', peran: 'staf', peranLabel: 'Staf operasional'),
    );

Future<void> _pasang(WidgetTester t, Lokasi l) async {
  t.view.physicalSize = const Size(480, 900);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  await t.pumpWidget(ProviderScope(
    overrides: [koneksiProvider.overrideWithValue(const AsyncData(true))],
    child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: BerandaGudang(sesi: _sesi(l))),
  ));
}

void main() {
  testWidgets('beranda cabang menampilkan nama cabang dan menu cabang', (t) async {
    await _pasang(t, const Lokasi(id: 2, kode: 'NGW', nama: 'Cabang Ngawi', jenis: 'cabang'));
    expect(find.text('📍 Cabang Ngawi'), findsOneWidget);
    expect(find.text('Terima kiriman'), findsOneWidget);
    expect(find.text('Kirim ke cabang'), findsNothing);
  });

  testWidgets('beranda pusat menampilkan GUDANG PUSAT dan menu pusat', (t) async {
    await _pasang(t, const Lokasi(id: 1, kode: 'PST', nama: 'Gudang Pusat', jenis: 'pusat'));
    expect(find.text('📍 GUDANG PUSAT'), findsOneWidget);
    expect(find.text('Kirim ke cabang'), findsOneWidget);
    expect(find.text('Minta barang'), findsNothing);
  });
}
