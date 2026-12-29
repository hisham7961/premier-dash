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
  'sheet': 13,
  'toast': 33,
};

void main() {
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
