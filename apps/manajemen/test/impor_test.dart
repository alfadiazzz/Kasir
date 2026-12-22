import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/impor.dart';

class _Klien extends KlienApi {
  _Klien() : super(alamatServer: 'https://t.test', token: PenyimpananTokenMemori());

  @override
  Future<Map<String, dynamic>> get(String jalur, {Map<String, dynamic>? query}) async => {'data': '\uFEFFkolom_${jalur.split('/').last};x\n'};
}

void main() {
  testWidgets('Impor pelanggan bisa dipilih dan muat di layar HP', (t) async {
    t.view.physicalSize = const Size(360, 800);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    await t.pumpWidget(ProviderScope(overrides: [klienApiProvider.overrideWithValue(_Klien())], child: MaterialApp(theme: TemaTani.buat(), home: const LayarImpor())));
    await t.pumpAndSettle();
    await t.tap(find.text('Pelanggan & bon'));
    await t.pumpAndSettle();
    expect(find.text('kolom_pelanggan, x'), findsOneWidget);
    expect(find.textContaining('hanya bon awalnya yang ditambahkan'), findsOneWidget);
    expect(t.takeException(), isNull);
  });
}
