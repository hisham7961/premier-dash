/// A bare figure inside a sentence the server wrote, in a line that runs right to left.
///
/// The measurement first, because the filed finding had the mechanism slightly wrong and the
/// refuter who adjudicated it said so: it claimed the figure drifts down the line. It does
/// not. What swaps is the inside of the figure — the per-cent sign is a European terminator
/// and resolves on its own, so `12.5%` paints as `%12.5` with the sign before the digits
/// unless something holds the two together.
///
/// So this test reads the glyph boxes rather than asserting a string, and the fix is
/// asserted the same way: the digits to the right of the sign in the shipped form, the sign
/// to the right of the digits once the figure is isolated, which is `12.5%` read as one run.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/widgets/figure_text.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show ProseText;

/// Where the box holding [part] starts, with [line] laid out right to left.
double _leftOf(String line, String part) {
  final painter = TextPainter(
    text: TextSpan(text: line, style: const TextStyle(fontSize: 14)),
    textDirection: TextDirection.rtl,
  )..layout(maxWidth: 2000);

  final at = line.indexOf(part);
  expect(at, isNot(-1));

  return painter
      .getBoxesForSelection(TextSelection(baseOffset: at, extentOffset: at + part.length))
      .map((box) => box.left)
      .reduce((a, b) => a < b ? a : b);
}

void main() {
  group('a percentage in Arabic prose', () {
    const sentence = 'ارتفع الإيراد 12.5% مقارنة بالفترة السابقة.';

    test('paints its sign before its digits when it is left bare', () {
      // The defect, measured: the sign at 336 and the digits at 350, so the line reads
      // `%12.5`.
      expect(
        _leftOf(sentence, '%'),
        lessThan(_leftOf(sentence, '12.5')),
        reason: 'this is the shipped behaviour and the reason the helper exists',
      );
    });

    test('and after them once the figure is isolated', () {
      final fixed = isolateFiguresInProse(sentence);

      expect(
        _leftOf(fixed, '%'),
        greaterThan(_leftOf(fixed, '12.5')),
        reason: 'digits then sign, which is 12.5% read as one run',
      );
    });

    test('and the figure as a whole does not move', () {
      // The half of the finding that was wrong, held here so nobody re-files it: isolating
      // changes the inside of the figure and not where the figure sits in the line.
      final fixed = isolateFiguresInProse(sentence);

      expect(_leftOf(fixed, '12.5'), _leftOf(sentence, '%'));
    });
  });

  group('ProseText', () {
    testWidgets('isolates in a right-to-left line', (tester) async {
      await tester.pumpWidget(
        const Directionality(
          textDirection: TextDirection.rtl,
          child: ProseText('ارتفع الإيراد 12.5% مقارنة بالفترة السابقة.'),
        ),
      );

      final text = tester.widget<Text>(find.byType(Text));
      expect(text.data, contains('\u2066'));
    });

    test('the point an ending of an address begins with stays in front of it', () {
      final said = isolateFiguresInProse('اسم المتجر قبل .example.com');
      // Painted from left to right, the point comes first and the letters after it.
      expect(_leftOf(said, '.'), lessThan(_leftOf(said, 'example')));
    });

    testWidgets('and leaves an English line exactly as it was', (tester) async {
      // Two invisible code points in every English sentence would reach exported text and
      // anything a reader selects and copies, and change nothing they see.
      await tester.pumpWidget(
        const Directionality(
          textDirection: TextDirection.ltr,
          child: ProseText('Revenue rose 12.5% against the previous period.'),
        ),
      );

      final text = tester.widget<Text>(find.byType(Text));
      expect(text.data, 'Revenue rose 12.5% against the previous period.');
    });
  });
}
