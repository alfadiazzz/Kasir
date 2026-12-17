import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

void main() {
  test('perbandingan versi per angka, bukan per teks', () {
    expect(versiDiBawah('0.1.0', '0.1.0'), isFalse);
    expect(versiDiBawah('0.1.0', '0.1.1'), isTrue);
    expect(versiDiBawah('0.9.10', '0.10.0'), isTrue);
    expect(versiDiBawah('1.0.0+3', '0.99.9'), isFalse);
    expect(versiDiBawah('0.1', '0.1.0'), isFalse);
  });

  testWidgets('di bawah versi minimum: layar pembaruan menggantikan aplikasi', (t) async {
    Future<void> pasang(String? minimum) => t.pumpWidget(ProviderScope(
          overrides: [
            jenisAplikasiProvider.overrideWithValue(JenisAplikasi.kasir),
            versiAplikasiProvider.overrideWithValue('0.1.0'),
            versiMinimumProvider.overrideWith((ref) => Stream.value(minimum)),
            sesiProvider.overrideWith(() => _SesiMasuk()),
          ],
          child: MaterialApp(theme: TemaTani.buat(), home: GerbangSesi(namaAplikasi: 'Tani 99 Kasir', isi: (c, s) => const Text('ISI APLIKASI'))),
        ));
    await pasang('0.2.0');
    await t.pumpAndSettle();
    expect(find.text('Aplikasi perlu diperbarui'), findsOneWidget);
    expect(find.text('ISI APLIKASI'), findsNothing);

    await t.pumpWidget(const SizedBox()); // ProviderScope baru, bukan mengganti override
    await pasang('0.1.0');
    await t.pumpAndSettle();
    expect(find.text('ISI APLIKASI'), findsOneWidget);
  });
}

class _SesiMasuk extends PengelolaSesi {
  @override
  StatusSesi build() => const StatusSesi(tahap: TahapSesi.masuk);
}
