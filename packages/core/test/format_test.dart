import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';

void main() {
  test('format Rupiah Indonesia', () {
    expect(FormatTani.rupiah(1250000), 'Rp1.250.000');
    expect(FormatTani.rupiah(0), 'Rp0');
    expect(FormatTani.rupiah(-45000), '-Rp45.000');
    expect(FormatTani.ribuan(186750), '186.750');
  });

  test('jumlah dari server ditampilkan dengan koma desimal', () {
    expect(FormatTani.jumlah('2.500'), '2,5');
    expect(FormatTani.jumlah('24.000'), '24');
    expect(FormatTani.jumlah('1250.125'), '1.250,125');
  });

  test('membaca masukan Rupiah', () {
    expect(FormatTani.bacaRupiah('Rp1.250.000'), 1250000);
    expect(FormatTani.bacaRupiah('200000'), 200000);
    expect(FormatTani.bacaRupiah('12,5'), isNull);
    expect(FormatTani.bacaRupiah(''), isNull);
  });

  test('membaca jumlah desimal, dibulatkan 3 angka setengah ke atas tanpa double', () {
    expect(FormatTani.bacaJumlah('2,5'), '2.500');
    expect(FormatTani.bacaJumlah('2.5555'), '2.556');
    expect(FormatTani.bacaJumlah('2,9995'), '3.000');
    expect(FormatTani.bacaJumlah('abc'), isNull);
  });

  test('barcode dikenali di isian jumlah, juga yang diawali nol', () {
    for (final b in ['8990000001', '12345678', '00012345', ' 89900000990028']) {
      expect(FormatTani.sepertiBarcode(b), isTrue, reason: b);
    }
    for (final j in ['2,5', '999999,999', '0.125', '']) {
      expect(FormatTani.sepertiBarcode(j), isFalse, reason: j);
    }
  });
}
