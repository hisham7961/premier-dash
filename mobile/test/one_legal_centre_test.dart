/// There is one Legal & Compliance Center on the phone as well. Other pages open it and never do its
/// work: whatever changes a legal record is sent from the pages of the center and from nowhere else.
///
/// Held over the sources, so that a page written tomorrow is held by having been written. The web is
/// held to the same by `oneLegalCentre.test.mjs`, and the server by `LegalBoundaryTest`.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

final _writes = RegExp(r'_?api\s*\.(post|put|patch|delete)\(');

Iterable<File> _dart(String folder) =>
    Directory(folder)
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'));

/// The classes that send something to an address of the center.
Set<String> _senders() {
  final found = <String>{};

  for (final file in _dart('lib/data')) {
    // One class at a time: a file may hold several, and only one of them belongs to the center.
    for (final part in file.readAsStringSync().split(
      RegExp(r'^(?=(?:final |abstract )*class )', multiLine: true),
    )) {
      final name = RegExp(r'^(?:final |abstract )*class (\w+)').firstMatch(part)?.group(1);
      if (name != null && part.contains('/legal') && _writes.hasMatch(part)) found.add(name);
    }
  }

  return found;
}

void main() {
  test('the classes that send to the center are found where they are written', () {
    final senders = _senders();

    expect(senders.length, greaterThan(20), reason: '$senders');
    expect(senders, contains('RisksRepository'));
  });

  test('no page outside the center sends what changes a legal record', () {
    final senders = RegExp('\\b(${_senders().join('|')})\\b');
    final outside = [
      for (final file in [..._dart('lib/ui'), ..._dart('lib/state')])
        if (!file.path.contains('/screens/legal/'))
          for (final found in senders.allMatches(file.readAsStringSync()))
            '${file.path} uses ${found.group(0)}',
    ];

    expect(outside, isEmpty);
  });

  test('no page anywhere writes an address of the center to send something to', () {
    final own = [
      for (final file in [..._dart('lib/ui'), ..._dart('lib/state')])
        for (final found in RegExp(
          r'''\.(post|put|patch|delete)\(\s*['"][^'"]*/legal/''',
        ).allMatches(file.readAsStringSync()))
          '${file.path}: ${found.group(0)}',
    ];

    expect(own, isEmpty);
  });
}
