import 'package:tani99_core/tani99_core.dart';

import 'escpos.dart';
import 'layanan_struk.dart';
import 'printer_windows.dart';
import 'setelan_perangkat.dart';

typedef KirimRaw = void Function(String printer, List<int> data);

/// Struk + laci lewat printer Windows. [kirim] dan [bacaSetelan]/[bacaToko] dapat diganti di test.
class LayananStrukEscPos implements LayananStruk {
  LayananStrukEscPos({required this.bacaSetelan, required this.bacaToko, KirimRaw? kirim}) : kirim = kirim ?? const PrinterWindows().kirim;

  final SetelanPerangkat Function() bacaSetelan;
  final StrukEscPos Function() bacaToko;
  final KirimRaw kirim;

  String _printer(SetelanPerangkat s) {
    final p = s.printer ?? const PrinterWindows().bawaan();
    if (p == null || p.isEmpty) throw Exception('Printer belum dipilih. Buka menu Pengaturan.');
    return p;
  }

  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async {
    final s = bacaSetelan();
    final data = bacaToko().struk(t, kolom: s.kolom, ulang: ulang, bukaLaci: bukaLaci && s.laciOtomatis);
    kirim(_printer(s), data);
  }

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async {
    final s = bacaSetelan();
    kirim(_printer(s), bacaToko().ujiCetak(kolom: s.kolom, bukaLaci: denganLaci));
  }

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async {
    final s = bacaSetelan();
    kirim(_printer(s), bacaToko().label(nama: nama, barcode: barcode, harga: harga, kolom: s.kolom, salinan: salinan));
  }

  @override
  Future<void> cetakPelunasan(Pelunasan p, {bool ulang = false, bool bukaLaci = false}) async {
    final s = bacaSetelan();
    kirim(_printer(s), bacaToko().pelunasan(p, kolom: s.kolom, ulang: ulang, bukaLaci: bukaLaci && s.laciOtomatis));
  }

  @override
  Future<void> cetakRetur(Retur r, {bool ulang = false, bool bukaLaci = false}) async {
    final s = bacaSetelan();
    kirim(_printer(s), bacaToko().retur(r, kolom: s.kolom, ulang: ulang, bukaLaci: bukaLaci && s.laciOtomatis));
  }
}
