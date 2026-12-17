@TestOn('windows')
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_kasir/struk/escpos.dart';
import 'package:tani99_kasir/struk/printer_windows.dart';

/// Uji FFI winspool sungguhan. Jalankan di Windows dengan printer uji (mis. port ke berkas):
/// `$env:T99_PRINTER='Struk Uji'; flutter test test/struk/printer_windows_test.dart`
void main() {
  final printer = Platform.environment['T99_PRINTER'];
  const p = PrinterWindows();
  const bangun = StrukEscPos(namaToko: 'TANI 99', tagline: 'Uji', catatanKaki: 'Uji FFI');

  test('daftar printer memuat printer uji', () => expect(p.daftar(), contains(printer)), skip: printer == null ? 'T99_PRINTER belum diisi' : false);

  test('kirim RAW: uji cetak 58 & 80 mm + label', () {
    for (final kolom in [32, 48]) {
      p.kirim(printer!, bangun.ujiCetak(kolom: kolom, bukaLaci: true));
    }
    p.kirim(printer!, bangun.label(nama: 'Decis 25 EC', barcode: '8990000000013', harga: 38000, kolom: 32));
  }, skip: printer == null ? 'T99_PRINTER belum diisi' : false);

  test('printer tidak ada → pesan Indonesia', () {
    expect(() => p.kirim('Printer Tidak Ada 99', [0x1B, 0x40]), throwsA(predicate((e) => '$e'.contains('tidak ditemukan'))));
  });
}
