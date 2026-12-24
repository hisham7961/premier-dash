/// The first and the last day a form takes are told by the clock of the business, wherever the handset is.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a day is bounded by the day of the business and by no other clock', () {
    final bounds = RegExp(r'\b(?:from|to):\s*DateTime\.now\(\)');
    final others = [
      for (final file in Directory('lib/ui').listSync(recursive: true).whereType<File>())
        if (file.path.endsWith('.dart') && bounds.hasMatch(file.readAsStringSync())) file.path,
    ];

    expect(others, isEmpty, reason: 'Formats.toBusiness(DateTime.now()) is the day there');
  });
}
