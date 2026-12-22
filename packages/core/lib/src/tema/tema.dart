import 'package:material_ui/material_ui.dart';

import 'warna.dart';

/// Jenis perangkat menentukan skala huruf (desain.md §2.2).
enum SkalaTani { desktop, pda }

abstract final class TemaTani {
  static const keluargaFont = 'PlusJakartaSans';
  static const _paket = 'tani99_core';

  /// Gaya angka: tabular, rata lebar, untuk total, stok, dan omzet.
  static const angka = [FontFeature.tabularFigures()];

  static TextStyle angkaBesar({double ukuran = 48, Color warna = WarnaTani.daun700}) => TextStyle(
        fontFamily: keluargaFont,
        package: _paket,
        fontSize: ukuran,
        fontWeight: FontWeight.w700,
        color: warna,
        fontFeatures: angka,
      );

  static ThemeData buat({SkalaTani skala = SkalaTani.desktop}) {
    final body = skala == SkalaTani.pda ? 18.0 : 16.0;
    final judul = skala == SkalaTani.pda ? 22.0 : 20.0;

    TextStyle gaya(double ukuran, FontWeight bobot, [Color warna = WarnaTani.arang900]) => TextStyle(
          fontFamily: keluargaFont,
          package: _paket,
          fontSize: ukuran,
          fontWeight: bobot,
          color: warna,
          fontFeatures: angka,
        );

    final skema = ColorScheme(
      brightness: Brightness.light,
      primary: WarnaTani.daun700,
      onPrimary: WarnaTani.putih,
      primaryContainer: WarnaTani.daun100,
      onPrimaryContainer: WarnaTani.daun800,
      secondary: WarnaTani.tanah600,
      onSecondary: WarnaTani.putih,
      secondaryContainer: WarnaTani.tanah100,
      onSecondaryContainer: WarnaTani.arang900,
      error: WarnaTani.bata600,
      onError: WarnaTani.putih,
      errorContainer: WarnaTani.bata100,
      onErrorContainer: WarnaTani.bata600,
      surface: WarnaTani.putih,
      onSurface: WarnaTani.arang900,
      onSurfaceVariant: WarnaTani.arang600,
      outline: WarnaTani.arang300,
      outlineVariant: WarnaTani.arang300,
    );

    final bentukInput = OutlineInputBorder(
      borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
      borderSide: const BorderSide(color: WarnaTani.arang300),
    );

    final tinggiTombol = skala == SkalaTani.pda ? UkuranTani.tombolUtamaPda : UkuranTani.targetSentuh;

    return ThemeData(
      useMaterial3: true,
      colorScheme: skema,
      scaffoldBackgroundColor: WarnaTani.krem50,
      fontFamily: keluargaFont,
      package: _paket,
      textTheme: TextTheme(
        displaySmall: gaya(32, FontWeight.w700),
        headlineSmall: gaya(24, FontWeight.w700),
        titleLarge: gaya(judul, FontWeight.w600),
        titleMedium: gaya(body, FontWeight.w600),
        bodyLarge: gaya(body, FontWeight.w400),
        bodyMedium: gaya(skala == SkalaTani.pda ? 18 : 14, FontWeight.w400),
        bodySmall: gaya(skala == SkalaTani.pda ? 16 : 12, FontWeight.w400, WarnaTani.arang600),
        labelLarge: gaya(body, FontWeight.w600),
      ),
      dividerTheme: const DividerThemeData(color: WarnaTani.arang300, thickness: 1, space: 1),
      cardTheme: CardThemeData(
        color: WarnaTani.putih,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(UkuranTani.radiusKartu),
          side: const BorderSide(color: WarnaTani.arang300),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: WarnaTani.putih,
        border: bentukInput,
        enabledBorder: bentukInput,
        focusedBorder: bentukInput.copyWith(borderSide: const BorderSide(color: WarnaTani.daun700, width: 2)),
        errorBorder: bentukInput.copyWith(borderSide: const BorderSide(color: WarnaTani.bata600)),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: Size(64, tinggiTombol),
          backgroundColor: WarnaTani.daun700,
          foregroundColor: WarnaTani.putih,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
          textStyle: gaya(body, FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: Size(64, tinggiTombol),
          foregroundColor: WarnaTani.daun700,
          side: const BorderSide(color: WarnaTani.arang300),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
          textStyle: gaya(body, FontWeight.w600),
        ),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: WarnaTani.putih,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusDialog)),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: WarnaTani.arang900,
        contentTextStyle: gaya(14, FontWeight.w600, WarnaTani.putih),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
      ),
      focusColor: WarnaTani.daun100,
    );
  }
}
