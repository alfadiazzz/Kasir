import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_kasir/kas/pecahan.dart';

void main() {
  test('hitung uang dan rincian untuk server', () {
    final l = {100000: 2, 50000: 1, 20000: 0, 5000: 3};
    expect(hitungUang(l, 7500), 200000 + 50000 + 15000 + 7500);
    expect(rincianServer(l, 7500), {'100000': 2, '50000': 1, '5000': 3, 'koin': 7500});
    expect(rincianServer({100000: 0}, 0), isEmpty);
  });

  test('pecahan dari setelan server, bawaan bila kosong', () {
    expect(pecahanDariSetelan('100000;50000;1000'), [100000, 50000, 1000]);
    expect(pecahanDariSetelan(null), hasLength(7));
  });
}
