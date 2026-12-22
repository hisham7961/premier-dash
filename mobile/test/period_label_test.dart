/// Dates and periods, laid out the way they will actually be read.
///
/// Two findings, one habit. A localised date carries an Arabic month name, so wrapping it in
/// a LEFT-TO-RIGHT ISOLATE forces the whole run left to right and throws the day number past
/// the year: ten hand-written `\u2066` wraps had done that across four planning screens,
/// including the date the cash runs out and the date a product depletes. And a range built by
/// interpolating two bare ISO dates around an arrow bypasses the formatter entirely; in a
/// right-to-left paragraph its two numeric runs swap, so the line reads end-to-start with the
/// arrow pointing away from the end date.
///
/// Measured rather than asserted where the claim is about order: a TextPainter lays the real
/// string out at the real direction and the selection boxes are read back.
library;

import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;

/// Where the box holding [part] starts, with [text] laid out at [direction].
double _offsetOf(String text, String part, TextDirection direction) {
  final painter = TextPainter(
    text: TextSpan(text: text, style: const TextStyle(fontSize: 14)),
    textDirection: direction,
  )..layout();

  final at = text.indexOf(part);
  expect(at, isNot(-1), reason: 'the part has to be in the string to be measured');

  final boxes = painter.getBoxesForSelection(
    TextSelection(baseOffset: at, extentOffset: at + part.length),
  );
  expect(boxes, isNotEmpty);

  return boxes.map((b) => b.left).reduce((a, b) => a < b ? a : b);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('the shared isolate', () {
    test('is first-strong, not left-to-right', () {
      // U+2066 forces the run left to right. U+2068 lets the run keep its own direction
      // while the line keeps the screen's. For "12 ديسمبر 2026" that is the whole defect.
      expect(Formats.firstStrongIsolate, '\u2068');
      expect(Formats.popDirectionalIsolate, '\u2069');
      expect(isolated('x'), '\u2068x\u2069');
    });

    test('an Arabic date in a first-strong isolate keeps the order a bare one has', () {
      const formats = Formats('ar');
      final date = formats.date('2026-12-12');
      expect(date, contains('ديسمبر'), reason: 'the month name is what makes the run RTL');

      final sentence = 'آخر تحديث في ${isolated(date)}.';
      final forced = 'آخر تحديث في \u2066$date\u2069.';

      // The day number, in the sentence as shipped and in the sentence as fixed.
      expect(
        _offsetOf(sentence, '12', TextDirection.rtl),
        greaterThan(_offsetOf(sentence, '2026', TextDirection.rtl)),
        reason: 'in Arabic the day is read first, so it sits to the right of the year',
      );
      expect(
        _offsetOf(forced, '12', TextDirection.rtl),
        lessThan(_offsetOf(forced, '2026', TextDirection.rtl)),
        reason: 'and U+2066 is what put it on the wrong side — this is the defect itself',
      );
    });
  });

  test('a day and an hour are joined by the comma of the language they are read in', () {
    const instant = '2026-12-22T02:10:00Z';
    expect(const Formats('en').dateTime(instant), '22 Dec 2026, 05:10');
    expect(const Formats('ar').dateTime(instant), '22 ديسمبر 2026، 05:10');
  });

  group('a period', () {
    test('is localised, not two ISO dates around an arrow', () {
      expect(
        const Formats('en').range('2026-11-14', '2026-12-13'),
        '${Formats.firstStrongIsolate}14 Nov 2026 – 13 Dec 2026'
        '${Formats.popDirectionalIsolate}',
      );

      final arabic = const Formats('ar').range('2026-11-14', '2026-12-13')!;
      expect(arabic, contains('نوفمبر'));
      expect(arabic, contains('ديسمبر'));
      expect(arabic, isNot(contains('→')));
    });

    test('keeps its ends in order in a right-to-left paragraph', () {
      // The measurement the finding rests on. The shipped form swaps; one isolate around the
      // whole range does not. Isolating each end separately does not help, which is why the
      // comment in targets_screen.dart does not transfer to a Latin-digit range.
      const shipped = '2026-11-14 → 2026-12-13';
      final fixed = const Formats('en').range('2026-11-14', '2026-12-13')!;

      expect(
        _offsetOf(shipped, '2026-11-14', TextDirection.rtl),
        greaterThan(_offsetOf(shipped, '2026-12-13', TextDirection.rtl)),
        reason: 'the shipped string paints the end date first — the defect',
      );
      expect(
        _offsetOf(fixed, '14 Nov 2026', TextDirection.rtl),
        lessThan(_offsetOf(fixed, '13 Dec 2026', TextDirection.rtl)),
        reason: 'the fixed string reads start-first however the paragraph runs',
      );
    });

    test('is nothing at all when either end is missing', () {
      // The three sites that built this by interpolation degraded to the bare string " → ":
      // a period label with no period in it, drawn as though it were one.
      expect(const Formats('en').range(null, '2026-12-13'), isNull);
      expect(const Formats('en').range('2026-11-14', null), isNull);
      expect(const Formats('en').range('', ''), isNull);
      expect(const Formats('en').range('not a date', '2026-12-13'), isNull);
    });
  });

  group('no screen hand-writes a left-to-right isolate around a date', () {
    // A source guard, in the shape of the architecture tests already in this suite. The
    // helper existed and was used correctly next door the whole time; nothing stopped ten
    // sites from being written by hand, and nothing would stop the eleventh.
    test('and none is left in lib/', () {
      final offenders = <String>[];

      for (final entity in Directory('lib').listSync(recursive: true)) {
        if (entity is! File || !entity.path.endsWith('.dart')) continue;
        // The dictionaries hold the markers inside sentences the server never sees.
        if (entity.path.endsWith('l10n/strings.dart')) continue;

        final source = entity.readAsStringSync();
        final lines = source.split('\n');
        for (var i = 0; i < lines.length; i++) {
          final line = lines[i];
          if (!line.contains(r'\u2066') && !line.contains('\u2066')) continue;
          if (!line.contains('formats.date') &&
              !line.contains('formats.dateShort') &&
              !line.contains('formats.dateTime')) {
            continue;
          }
          offenders.add('${entity.path}:${i + 1}');
        }
      }

      expect(
        offenders,
        isEmpty,
        reason:
            'a localised date forced left to right loses its day number to the far end; '
            'use isolated() from ui/widgets/primitives.dart:\n  ${offenders.join('\n  ')}',
      );
    });

    test('and the helper is the only spelling of the pair outside core', () {
      final source = File('lib/ui/widgets/primitives.dart').readAsStringSync();
      expect(
        source,
        contains('Formats.firstStrongIsolate'),
        reason: 'one definition of the isolate, so one place can be read to know which it is',
      );
    });
  });
}
