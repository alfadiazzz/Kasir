import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_kasir/main.dart';

void main() {
  test('versi yang dikirim ke server sama dengan versi di pubspec', () {
    final baris = File('pubspec.yaml').readAsLinesSync().firstWhere((b) => b.startsWith('version:'));
    expect(baris.split(':')[1].trim().split('+').first, versiKasir);
  });
}
