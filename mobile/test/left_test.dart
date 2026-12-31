/// What is left by hand and on the old parts only becomes less.
///
/// Where a number here is higher than what is left, take it down to it: `dart run test/left.dart` says them all, and
/// `dart run test/left.dart card` where those of one kind are.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'left.dart';

const _most = {
  'size': 0,
  'weight': 0,
  'corner': 0,
  'colour': 13,
  'frame': 19,
  'card': 1336,
  'row': 1590,
  'state': 559,
  'figure': 182,
  'button': 137,
  'sheet': 12,
  'toast': 33,
};

void main() {
  test('a page that goes to a place in itself asks whether motion is wanted', () {
    // The framework takes the time out of what it moves by itself, not out of a scroll that is told how long to take.
    final told = RegExp(r'\.animateTo\(|ensureVisible\([^;]*?duration:', dotAll: true);
    final asks = RegExp(r'disableAnimationsOf|glide\(');
    final files = Directory('lib').listSync(recursive: true).whereType<File>();
    expect(files.where((one) => one.path.endsWith('.dart')).length, greaterThan(500));
    expect([
      for (final one in files.where((one) => one.path.endsWith('.dart')))
        if (one.readAsStringSync() case final said when told.hasMatch(said) && !asks.hasMatch(said))
          one.path,
    ], isEmpty);
  });

  test(
    'a page takes its sizes, weights and corners from the steps, and its parts from the kit',
    () {
      final found = left(Directory.current);
      expect(found.keys, unorderedEquals(_most.keys));
      for (final MapEntry(key: kind, value: places) in found.entries) {
        expect(
          places.length,
          lessThanOrEqualTo(_most[kind]!),
          reason:
              '$kind: ${places.length}, and at most ${_most[kind]}. The last ones: '
              '${places.reversed.take(5).join(', ')}',
        );
      }
    },
  );
}
