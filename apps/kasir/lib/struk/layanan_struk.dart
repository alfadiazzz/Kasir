import 'package:tani99_core/tani99_core.dart';

/// Pencetak struk + laci. Implementasi Windows ada di `struk/` (langkah 12); bawaan tidak melakukan apa-apa.
abstract class LayananStruk {
  /// Cetak struk. [bukaLaci] hanya untuk transaksi yang ada pembayaran tunainya.
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false});
}

class LayananStrukKosong implements LayananStruk {
  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async {}
}
