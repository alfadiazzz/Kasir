import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/pengaturan/layar_pengaturan.dart';
import 'package:tani99_kasir/struk/layanan_struk.dart';
import 'package:tani99_kasir/struk/setelan_perangkat.dart';
import 'package:tani99_kasir/transaksi/state.dart';

class _Struk implements LayananStruk {
  final uji = <bool>[];

  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async => uji.add(denganLaci);

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async {}

  @override
  Future<void> cetakPelunasan(Pelunasan p, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> cetakRetur(Retur r, {bool ulang = false, bool bukaLaci = false}) async {}
}

void main() {
  testWidgets('setelan disimpan di komputer ini; uji cetak dan uji laci memanggil printer', (t) async {
    t.view.physicalSize = const Size(1366, 768);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    final simpan = PenyimpananMemori();
    final struk = _Struk();
    final c = ProviderContainer(overrides: [
      penyimpananProvider.overrideWithValue(simpan),
      layananStrukProvider.overrideWithValue(struk),
      daftarPrinterProvider.overrideWith((ref) async => ['EPSON TM-T82', 'POS-58']),
    ]);
    addTearDown(c.dispose);
    await t.pumpWidget(UncontrolledProviderScope(container: c, child: MaterialApp(theme: TemaTani.buat(), home: const Scaffold(body: LayarPengaturan()))));
    await t.pumpAndSettle();

    await t.tap(find.text('80 mm'));
    await t.pumpAndSettle();
    expect(c.read(setelanPerangkatProvider).kolom, 48);
    await t.tap(find.byType(Switch).first);
    await t.pumpAndSettle();
    expect(c.read(setelanPerangkatProvider).laciOtomatis, isFalse);
    expect((await simpan.baca('setelan_perangkat') as Map)['lebar_mm'], 80);

    await t.tap(find.text('Uji cetak'));
    await t.tap(find.text('Uji laci uang'));
    await t.pumpAndSettle();
    expect(struk.uji, [false, true]);
  });
}
