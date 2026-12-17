import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_kasir/transaksi/dialog_bayar.dart';

void main() {
  test('dua pembulatan ke atas dari total, lalu pengaturan tanpa dobel', () {
    expect(nominalCepat(137500, [100000, 150000, 200000]), [140000, 150000, 200000]);
    expect(nominalCepat(140000, [50000, 200000]), [150000, 200000]);
    expect(nominalCepat(5000, []), [10000, 50000]);
    expect(nominalCepat(0, []), isEmpty);
  });
}
