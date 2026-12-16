import 'package:material_ui/material_ui.dart';

/// Token warna dari desain.md §2.1. Jangan menulis kode hex di luar file ini.
abstract final class WarnaTani {
  static const daun700 = Color(0xFF2E6B3F);
  static const daun800 = Color(0xFF22512F);
  static const daun100 = Color(0xFFE3EFE3);
  static const tanah600 = Color(0xFF8A5A35);
  static const tanah100 = Color(0xFFF3E8DC);
  static const krem50 = Color(0xFFFAF7F0);
  static const putih = Color(0xFFFFFFFF);
  static const arang900 = Color(0xFF1F2620);
  static const arang600 = Color(0xFF56605A);
  static const arang300 = Color(0xFFC9CEC8);
  static const gabah500 = Color(0xFFD9A21B);
  static const gabah100 = Color(0xFFFBF0D2);
  static const bata600 = Color(0xFFB83A2E);
  static const bata100 = Color(0xFFF8E1DE);
  static const langit600 = Color(0xFF2F6A8F);
  static const langit100 = Color(0xFFE1ECF3);
}

/// Jarak (grid 4 pt) dan radius dari desain.md §2.3.
abstract final class UkuranTani {
  static const j8 = 8.0;
  static const j12 = 12.0;
  static const j16 = 16.0;
  static const j24 = 24.0;
  static const j32 = 32.0;

  static const radiusInput = 8.0;
  static const radiusKartu = 12.0;
  static const radiusDialog = 16.0;

  static const targetSentuh = 48.0;
  static const tombolUtamaPda = 56.0;
  static const tombolBayar = 64.0;
}
