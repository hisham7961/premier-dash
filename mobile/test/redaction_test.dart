/// What the page shows as taken out is what the server takes out: every place a passage stands,
/// whatever way it is written there. The server and the web are asked for the same list
/// (`HoweverWrittenTest`, `resources/js/lib/redaction.test.mjs`).
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/redaction.dart';

/// How many places each passage stands in.
List<int> _found(String words, List<String> passages) {
  final read = Redaction(words);

  return [for (final passage in passages) read.placesOf(passage).length];
}

String _left(String words, List<String> passages) {
  final read = Redaction(words);

  return [
    for (final piece in read.pieces(read.partsOf(passages)))
      if (!piece.out) piece.text,
  ].join('|');
}

List<String> _sheets(String words) => [
  for (final (from, to) in sheetsOf(words)) words.substring(from, to),
];

void main() {
  final given = jsonDecode(
    File('../backend/tests/Fixtures/passages.json').readAsStringSync(),
  ) as Map<String, dynamic>;

  for (final Map<String, dynamic> one in given['cases'] as List) {
    test('a passage is found however the paper writes it: ${one['name']}', () {
      final words = one['words'] as String;
      final passages = (one['passages'] as List).cast<String>();
      final read = Redaction(words);

      expect(_found(words, passages), one['found']);
      // A page that ended inside a passage still ends there: the server's copy keeps the sign for it.
      expect(
        [
          for (final (:text, :out) in read.pieces(read.partsOf(passages)))
            out ? redactionMark + text.replaceAll(RegExp(r'[^\f]'), '') : text,
        ].join(),
        one['left'],
      );
      expect(says(words, passages), (one['found'] as List).any((times) => times != 0));
    });
  }

  test('every other form of a letter is the plain one', () {
    final wrong = <String>[];

    for (final MapEntry(key: first, value: forms) in (given['letters'] as Map).entries) {
      var code = int.parse(first as String, radix: 16);

      for (final form in (forms as String).split(' ')) {
        final said = RegExp(r'^(.+?)(?:\*(\d+))?$', unicode: true).firstMatch(form)!;
        final plain = said[1] == '\u2205' ? '' : said[1]!.replaceAll('\u2423', ' ');

        for (var left = int.parse(said[2] ?? '1'); left > 0; left -= 1, code += 1) {
          final one = String.fromCharCode(code);
          final (words, passage) = plain.isEmpty ? ('a${one}b', 'ab') : (one * 2, plain * 2);
          if (!says(words, [passage]) || plain.isNotEmpty && !says(passage, [words])) {
            wrong.add('${code.toRadixString(16)} is not $plain');
          }
        }
      }
    }

    expect(wrong, isEmpty);
  });

  test(
    'a passage is found wherever it stands, whatever the case, the spacing or the word around it',
    () {
      expect(
        _found('Example Trading, example  trading and Example\nTradings', ['example trading']),
        [3],
      );
      expect(
        _left('Example Trading pays. Example Tradings too.', ['example trading']),
        ' pays. |s too.',
      );
    },
  );

  test(
    'the letters of one Arabic word written two ways are one word, with its marks or without',
    () {
      expect(_found('شركة أمثلة، وشركه امثله، وشَرِكَة أمثلة', ['شركة أمثلة']), [3]);
      // The mark after the last letter goes with it, and none is left standing where a word was.
      expect(_left('قالَ محمدٌ نعم', ['محمد']), 'قالَ | نعم');
    },
  );

  test('either set of digits is the same figure', () {
    expect(_found('الرقم ١٢٣٤ أو 1234', ['1234']), [2]);
  });

  test('two passages that overlap leave one gap, and nothing between them survives', () {
    const words = 'Sharq Example Trading Company';
    const passages = ['Sharq Example', 'Example Trading'];

    expect(Redaction(words).partsOf(passages), [(0, 21)]);
    expect(_left(words, passages), ' Company');
    expect(Redaction(words).without([(0, 21)]), '$redactionMark Company');
  });

  test(
    'what cannot be looked for is found nowhere, and what is written like a pattern is only words',
    () {
      expect(shortestPassage, 2);
      expect(_found('a b (c) [d]', ['a', '(c)', 'x.*']), [0, 1, 0]);
      expect(_found(r'a/b + c^2 {n} $5 | \d?', ['a/b + c^2', r'{n} $5', r'| \d?']), [1, 1, 1]);
      expect(isTooShort(' a '), isTrue);
      // One letter with its vowel mark is one letter.
      expect(isTooShort('مُ'), isTrue);
      expect(isTooShort('من'), isFalse);
    },
  );

  test('a dash is found however long it was drawn', () {
    expect(
      _found('Al-Example, Al\u2013Example and AL \u2014 EXAMPLE', ['al-example', 'al - example']),
      [3, 3],
    );
  });

  test('a title or a reason that still says a passage is told apart from one that does not', () {
    expect(says('Contract with EXAMPLE trading', ['Example Trading']), isTrue);
    expect(says('Contract, redacted copy', ['Example Trading']), isFalse);
    expect(says(null, ['Example Trading']), isFalse);
  });

  test('a stretch of the words is drawn with only what is taken out of it', () {
    final read = Redaction('one two three four five');
    final parts = read.partsOf(['two three four']);

    // The passage begins on one sheet and ends on the next.
    expect(read.pieces(parts, (0, 13)), [
      (text: 'one ', out: false),
      (text: 'two three', out: true),
    ]);
    expect(read.pieces(parts, (13, 23)), [(text: ' four', out: true), (text: ' five', out: false)]);
    expect(read.pieces(parts, (18, 23)), [(text: ' five', out: false)]);
  });

  test('the words come in sheets: one for each page, and a page without words is none', () {
    expect(_sheets('First page.\n\fSecond page.\f \n\fThird page.\f'), [
      'First page.',
      'Second page.',
      'Third page.',
    ]);
    expect(_sheets(''), isEmpty);
    expect(_sheets(' \f\n'), isEmpty);
  });

  test(
    'a long page is parted between two paragraphs, and none is longer than a passage may be',
    () {
      final paragraph = '${List.filled(100, 'word').join(' ')}\nand its last line.';
      final page = List.filled(9, paragraph).join('\n\n');
      final sheets = _sheets(page);

      expect(sheets.join('\n\n'), page, reason: 'nothing is lost between two sheets');
      expect(sheets.length, greaterThan(1));
      for (final sheet in sheets) {
        expect(sheet.length, lessThanOrEqualTo(longestPassage));
        expect(sheet, endsWith('and its last line.'));
      }

      // Without a paragraph or a line to part it at, between two words.
      final run = List.filled(1000, 'word').join(' ');
      expect(_sheets(run).length, greaterThan(1));
      expect(_sheets(run).join(' '), run);
      // And without even that, where the longest passage ends.
      expect(_sheets('x' * 5000).map((sheet) => sheet.length), [2000, 2000, 1000]);
    },
  );
}
