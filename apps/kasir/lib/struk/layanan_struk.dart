import 'package:tani99_core/tani99_core.dart';

/// Pencetak struk + laci. Implementasi Windows ada di `struk/` (langkah 12); bawaan tidak melakukan apa-apa.
abstract class LayananStruk {
  /// Cetak struk. [bukaLaci] hanya untuk transaksi yang ada pembayaran tunainya.
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false});

  /// Halaman uji untuk memastikan printer (dan laci) bekerja.
  Future<void> ujiCetak({bool denganLaci = false});

  /// Label rak: nama, barcode, harga Eceran.
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1});
}

class LayananStrukKosong implements LayananStruk {
  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async {}

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async {}
}
