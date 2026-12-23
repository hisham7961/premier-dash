/// What the phone app of the release before offered it offers still, and at the same right.
///
/// `release_before.json` was written from that release by `tools/release/fixture.sh`, with the reader that
/// reads this app here. The tabs are held by `before_the_center_test.dart`, and what each part of the
/// centre asks for by `releaseBefore.test.mjs`, which asks it of the same addresses.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'what_the_phone_offers.dart' show asksOf, partsOf, rowsOf;

void main() {
  final before =
      (jsonDecode(File('../backend/tests/Fixtures/release_before.json').readAsStringSync())
              as Map<String, dynamic>)['phone']
          as Map<String, dynamic>;

  /// Of what stands here, only what stood there: what came since is no difference.
  Map<String, Object?> still(Map<String, Object?> now, Map<String, dynamic> of) => {
    for (final name in of.keys)
      if (now.containsKey(name)) name: now[name],
  };

  test('every row of the menu is offered to the same readers and opens the same screen', () {
    final rows = before['rows'] as Map<String, dynamic>;

    expect(rows, isNotEmpty);
    expect(still(rowsOf('.'), rows), rows);
  });

  test('every part of its legal centre opens the same screen', () {
    final parts = before['parts'] as Map<String, dynamic>;

    expect(parts, isNotEmpty);
    expect(still(partsOf('.'), parts), parts);
  });

  test('whatever it asked the server for, it asks for still', () {
    final asks = (before['asks'] as List<dynamic>).cast<String>().toSet();

    expect(asks, isNotEmpty);
    expect(asks.difference(asksOf('.')), isEmpty);
  });
}
