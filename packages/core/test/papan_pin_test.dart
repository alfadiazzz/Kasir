import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

void main() {
  Future<List<String>> pasang(WidgetTester t) async {
    final terkirim = <String>[];
    await t.pumpWidget(MaterialApp(
      theme: TemaTani.buat(),
      home: Scaffold(body: Center(child: PapanPin(saatLengkap: (p) async => terkirim.add(p)))),
    ));
    await t.pump();
    return terkirim;
  }

  testWidgets('ketuk 6 digit mengirim PIN lalu mengosongkan', (t) async {
    t.view.physicalSize = const Size(800, 1000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    final terkirim = await pasang(t);
    for (final d in '583920'.split('')) {
      await t.tap(find.widgetWithText(OutlinedButton, d));
      await t.pump();
    }
    expect(terkirim, ['583920']);
  });

  testWidgets('bisa diketik dengan keyboard, Backspace menghapus', (t) async {
    t.view.physicalSize = const Size(800, 1000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    final terkirim = await pasang(t);
    for (final k in [LogicalKeyboardKey.digit5, LogicalKeyboardKey.digit9, LogicalKeyboardKey.backspace]) {
      await t.sendKeyEvent(k);
    }
    for (final k in [LogicalKeyboardKey.digit8, LogicalKeyboardKey.digit3, LogicalKeyboardKey.digit9, LogicalKeyboardKey.digit2, LogicalKeyboardKey.digit0]) {
      await t.sendKeyEvent(k);
    }
    await t.pump();
    expect(terkirim, ['583920']);
  });
}
