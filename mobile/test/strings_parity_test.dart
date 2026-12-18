/// Every string the app can print exists in both languages.
///
/// Arabic is the product's default locale, not a translation layer, so a key that reached
/// `_en` and not `_ar` is not a missing translation — it is an Arabic reader seeing a bare
/// key like `brands.cannotDeleteBody` where a sentence belongs. `Strings.call` returns the
/// key itself when it finds nothing, which is deliberate (it keeps a screen rendering) and is
/// exactly why nothing shouts: the screen looks fine, and the word is machine-readable
/// nonsense.
///
/// The two maps are private, so this reads the source. That is the same trade the stylesheet
/// parity test makes: parsing is a little crude, and it is the only way to compare two things
/// one of which is not exported.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The keys of one `const Map<String, String> _name = { … };` in strings.dart.
Set<String> keysOf(String map) {
  final source = File('lib/l10n/strings.dart').readAsStringSync();
  final start = source.indexOf('const Map<String, String> $map = {');
  expect(start, isNot(-1), reason: '$map is not declared in strings.dart');

  // To the closing `};` at the start of a line — how every map in this file ends.
  final end = source.indexOf('\n};', start);
  expect(end, isNot(-1), reason: '$map is not closed');

  final body = source.substring(start, end);

  // A key is a single-quoted string at the start of a line, followed by a colon. Values can
  // contain quotes and colons, so anchoring to the line start is what keeps them out.
  return RegExp(
    r"^\s{2}'([^']+)':",
    multiLine: true,
  ).allMatches(body).map((match) => match.group(1)!).toSet();
}

void main() {
  late Set<String> english;
  late Set<String> arabic;

  setUpAll(() {
    english = keysOf('_en');
    arabic = keysOf('_ar');
  });

  test('both maps were actually parsed', () {
    expect(english.length, greaterThan(1500), reason: 'the parser found suspiciously few keys');
    expect(arabic.length, greaterThan(1500));
  });

  test('every English key has an Arabic sentence', () {
    final missing = english.difference(arabic).toList()..sort();

    expect(
      missing,
      isEmpty,
      reason:
          'an Arabic reader would see these keys printed as themselves:\n  ${missing.join('\n  ')}',
    );
  });

  test('every Arabic key has an English sentence, or is a shape English does not have', () {
    // Arabic counts in four shapes. `Zero`, `Two` and `Few` are grammatical categories
    // English simply does not have — "لا عملاء" rather than "0 عميل" — so an Arabic-only key
    // with one of those suffixes is correct, provided the base key it varies exists in both.
    // Anything else would print an English sentence to an Arabic reader, or a bare key.
    const arabicOnlyShapes = ['Zero', 'Two', 'Few'];

    final unexplained = <String>[];
    for (final key in arabic.difference(english)) {
      final shape = arabicOnlyShapes.where(key.endsWith).firstOrNull;
      if (shape == null) {
        unexplained.add(key);
        continue;
      }

      final base = key.substring(0, key.length - shape.length);
      if (!english.contains(base) || !arabic.contains(base)) {
        unexplained.add('$key (its base "$base" is missing)');
      }
    }
    unexplained.sort();

    expect(
      unexplained,
      isEmpty,
      reason:
          'these exist only in Arabic and are not a plural shape:\n  ${unexplained.join('\n  ')}',
    );
  });

  test('a plural shape English does have is in both languages', () {
    // `One` is not gated on the locale: `plural` reaches for it at a count of one whichever
    // language is on, and falls back to `_en` when Arabic has none — which hands an English
    // singular to an Arabic reader. That fallback keeps a screen rendering; it is not a
    // translation.
    final missing = [
      for (final key in english.where((key) => key.endsWith('One')))
        if (!arabic.contains(key) && english.contains(key.substring(0, key.length - 3))) key,
    ]..sort();

    expect(
      missing,
      isEmpty,
      reason: 'an Arabic reader would get the English singular for:\n  ${missing.join('\n  ')}',
    );
  });

  test('no key is declared twice in one language', () {
    // A set cannot show this, so the raw matches are counted instead. The later declaration
    // silently wins in a Dart map literal, which makes a duplicate a sentence nobody can find.
    for (final map in ['_en', '_ar']) {
      final source = File('lib/l10n/strings.dart').readAsStringSync();
      final start = source.indexOf('const Map<String, String> $map = {');
      final body = source.substring(start, source.indexOf('\n};', start));
      final all = RegExp(
        r"^\s{2}'([^']+)':",
        multiLine: true,
      ).allMatches(body).map((match) => match.group(1)!).toList();

      final seen = <String>{};
      final twice = [
        for (final key in all)
          if (!seen.add(key)) key,
      ]..sort();
      expect(twice, isEmpty, reason: '$map declares these more than once: ${twice.join(', ')}');
    }
  });
}
