/// The rule for a figure that sits beside text running the other way.
///
/// Two halves. The string facts come first — what `figure_text.dart` puts around a figure
/// and what it leaves alone. The widget facts come second, and they are the ones that
/// caught the cluster: an amount, its currency code and its per-cent sign have to be ONE
/// run pinned left-to-right, not two or three neighbours in a `Row`, because a row is laid
/// out in the direction of the screen and in Arabic that put the per-cent sign and the
/// currency code on the far side of the digits.
library;

import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Digits;
import 'package:premier_dashboard/ui/widgets/analysis.dart';
import 'package:premier_dashboard/ui/widgets/figure_text.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

String wrap(String text) => '$lri$text$pdi';

void main() {
  group('isolateFigure', () {
    test('fences a figure off at both ends', () {
      expect(isolateFigure('−300,000'), wrap('−300,000'));
      expect(isolateFigure('29.23%'), wrap('29.23%'));
    });

    test('does not isolate a figure the server already isolated', () {
      expect(isolateFigure(wrap('463,332.392 KWD')), wrap('463,332.392 KWD'));
    });

    test('leaves an empty string alone', () {
      expect(isolateFigure(''), '');
    });
  });

  group('figureRun', () {
    test('puts the currency code after the amount, as the server writes it', () {
      // By a space that no line breaks at: the code never stands alone in the next one.
      expect(figureRun('463,332.392', currency: 'KWD'), wrap('463,332.392\u00A0KWD'));
    });

    test('keeps the per-cent sign inside the same run as the digits', () {
      expect(figureRun('29.23', percent: true), wrap('29.23%'));
    });

    test('a bare amount is still one run', () {
      expect(figureRun('1,234.500'), wrap('1,234.500'));
    });

    test('a figure that is not available is left as the dash it already is', () {
      expect(figureRun('—'), wrap('—'));
    });
  });

  group('proseFromTheRight', () {
    test(
      'a line in Latin letters alone keeps its full stop, and the lines beside it stay as they are',
      () {
        expect(
          proseFromTheRight('The year as it was agreed.\nالنسخة السارية'),
          '\u2068The year as it was agreed.\u2069\nالنسخة السارية',
        );
        expect(proseFromTheRight('Rimal Bank'), isolateFiguresInProse('Rimal Bank'));
      },
    );
  });

  group('isolateFiguresInProse', () {
    test('isolates a bare percentage inside Arabic prose', () {
      expect(
        isolateFiguresInProse('من 40.8% في الفترة السابقة إلى 37.2% في هذه الفترة.'),
        'من ${wrap('40.8%')} في الفترة السابقة إلى ${wrap('37.2%')} في هذه الفترة.',
      );
    });

    test('does not swallow the full stop that ends the sentence', () {
      expect(
        isolateFiguresInProse('نسبة التحصيل هذه الفترة: 26.2%.'),
        'نسبة التحصيل هذه الفترة: ${wrap('26.2%')}.',
      );
    });

    test('keeps an amount and its code in one isolate', () {
      expect(
        isolateFiguresInProse('هذه الفترة: 690,382.826 KWD.'),
        'هذه الفترة: ${wrap('690,382.826 KWD')}.',
      );
    });

    test('leaves what the server already isolated exactly as it arrived', () {
      final body = 'المستحق الآن: ${wrap('463,332.392 KWD')}. نسبة التحصيل: 26.2%.';

      expect(
        isolateFiguresInProse(body),
        'المستحق الآن: ${wrap('463,332.392 KWD')}. نسبة التحصيل: ${wrap('26.2%')}.',
      );
    });

    test('running twice changes nothing the first run did not', () {
      final once = isolateFiguresInProse('الإيراد منخفض 12.5%');

      expect(isolateFiguresInProse(once), once);
    });

    test('a date is one run, so its parts cannot change places', () {
      expect(
        isolateFiguresInProse('إيراد مرتفع بشكل غير معتاد في 2026-12-11'),
        'إيراد مرتفع بشكل غير معتاد في ${wrap('2026-12-11')}',
      );
    });

    test('a reference stays whole, and its hyphen is not read as a minus', () {
      expect(isolateFiguresInProse('رقم السجل CR-1001.'), 'رقم السجل ${lri}CR-1001$pdi.');
      expect(isolateFiguresInProse('AED, SAR'), 'AED, SAR');
      expect(
        isolateFiguresInProse('أقل بمقدار KWD -1,250.500'),
        'أقل بمقدار KWD $lri-1,250.500$pdi',
      );
    });

    test('a Latin name of several words is one thing in an Arabic sentence, its last full stop with it', () {
      expect(
        isolateFiguresInProse('ذمة Cedarline Medical Supplies Co. متأخرة'),
        'ذمة ${lri}Cedarline Medical Supplies Co.$pdi متأخرة',
      );
      expect(
        isolateFiguresInProse('ذمة Cedarline Medical Supplies Trading Company W.L.L. متأخرة'),
        'ذمة ${lri}Cedarline Medical Supplies Trading Company W.L.L.$pdi متأخرة',
      );
      expect(
        isolateFiguresInProse('قيود Cedarline Medical Supplies Co. لم تُرحَّل'),
        'قيود ${lri}Cedarline Medical Supplies Co.$pdi لم تُرحَّل',
      );
      expect(isolateFiguresInProse('زار Cedarline ثم مضى'), 'زار Cedarline ثم مضى');
      expect(isolateFiguresInProse('Cedarline Medical is late'), 'Cedarline Medical is late');
    });

    test('a question in Latin letters keeps its mark, and what is said after its colon', () {
      expect(
        isolateFiguresInProse(
          'ينتظر جوابك: Do we begin in Oman, and with whom?: With one distributor',
        ),
        'ينتظر جوابك: ${lri}Do we begin in Oman, and with whom?: With one distributor$pdi',
      );
      expect(
        isolateFiguresInProse('سؤال: Who answers on Fridays?'),
        'سؤال: ${lri}Who answers on Fridays?$pdi',
      );
    });

    test('the size of a thing stays in its Latin name, and an amount after a name does not', () {
      expect(
        isolateFiguresInProse('نفد Bright Serum 30 ml أمس'),
        'نفد ${lri}Bright Serum 30 ml$pdi أمس',
      );
      expect(isolateFiguresInProse('بيع Box of 24 مرة'), 'بيع ${lri}Box of 24$pdi مرة');
      expect(
        isolateFiguresInProse('على Cedarline Medical 120.500 KWD'),
        'على ${lri}Cedarline Medical$pdi ${lri}120.500 KWD$pdi',
      );
    });

    test('an address keeps its strokes at both ends', () {
      expect(
        isolateFiguresInProse('من https://moci.example/register/.'),
        'من ${lri}https://moci.example/register/$pdi.',
      );
    });

    test(
      'two figures with an Arabic word between them are two things, however they were fenced',
      () {
        expect(isolateFiguresInProse('${lri}30 من 31$pdi'), '${lri}30$pdi من ${lri}31$pdi');
      },
    );

    test('a sentence with no figure in it is handed back unchanged', () {
      expect(isolateFiguresInProse('لا توجد بيانات لهذه الفترة.'), 'لا توجد بيانات لهذه الفترة.');
      expect(isolateFiguresInProse(''), '');
    });
  });

  group('breakable', () {
    test('lets a long address break where a reader expects', () {
      // Found by photographing the supplier profile: at two thirds of a phone's width the
      // layout had nowhere legal to break and drew `alnahda.supplies@example.inval` over
      // `id`, which is a different address and reads as a typo in the owner's own records.
      const zwsp = '\u200b';

      expect(
        breakable('alnahda.supplies@example.invalid'),
        'alnahda.supplies@${zwsp}example.${zwsp}invalid',
      );
      // Before the `@` is left alone: `alnahda.supplies` is the part a reader scans as one
      // word, and breaking inside it buys nothing the domain break has not already bought.
      expect(breakable('a@b.c'), 'a@${zwsp}b.${zwsp}c');
    });

    test('leaves everything that is not an address exactly as it arrived', () {
      // A tax number, a phone number, a name — and above all a figure, whose decimal point
      // must never become a break opportunity.
      for (final value in ['SA-903490', '+966 9867 6542', 'AlNahda Logistics', '576,986.383']) {
        expect(breakable(value), value, reason: '$value was altered');
      }
    });

    test('is invisible: the breaks add no width and no glyph', () {
      final broken = breakable('owner@example.com');

      expect(broken.replaceAll('\u200b', ''), 'owner@example.com');
      expect(isolated(broken).contains('\u2068'), isTrue);
    });
  });

  group('one figure, one run', widgetFacts);
}

/// The app as an Arabic reader meets it: right to left, with this project's own theme and
/// dictionary, because every widget under test reads all three.
Widget arabicHost(Widget child) => MaterialApp(
  theme: AppTheme.light(),
  locale: const Locale('ar'),
  supportedLocales: const [Locale('ar'), Locale('en')],
  localizationsDelegates: const [Strings.delegate, ...GlobalMaterialLocalizations.delegates],
  home: Scaffold(body: Center(child: child)),
);

/// Put a widget on screen the way an Arabic reader meets it.
///
/// Two pumps, not one: the localisation delegates resolve on a later frame, and a tree
/// photographed before they have is a tree with nothing in it.
Future<void> pumpArabic(WidgetTester tester, Widget child) async {
  await tester.pumpWidget(arabicHost(child));
  await tester.pump();
}

/// Whatever a figure ended up painting, as one plain string.
String painted(WidgetTester tester) {
  final rich = find.descendant(of: find.byType(Digits), matching: find.byType(RichText));
  return tester.widget<RichText>(rich.first).text.toPlainText();
}

void widgetFacts() {
  const percentMetric = Metric(state: MetricState.ok, raw: '29.23', meta: {'unit': 'percent'});

  const moneyMetric = Metric(state: MetricState.ok, raw: '1234.5', currency: 'KWD', decimals: 3);

  testWidgets('MoneyText writes the amount and then its code, in Arabic too', (tester) async {
    await pumpArabic(tester, const MoneyText('1234.5', currency: 'KWD', decimals: 3));

    expect(painted(tester), '1,234.500 KWD');
  });

  testWidgets('MoneyText keeps the per-cent sign in the same run as the digits', (tester) async {
    await pumpArabic(tester, const MoneyText('29.23', decimals: 2, percent: true));

    // One widget holding the whole figure, not a Text('29.23') beside a Text('%').
    expect(find.text('29.23%'), findsOneWidget);
    expect(find.text('%'), findsNothing);
  });

  testWidgets('a figure that is not available takes no per-cent sign', (tester) async {
    await pumpArabic(tester, const MoneyText(null, decimals: 2, percent: true));

    expect(find.text('—'), findsOneWidget);
    expect(find.text('—%'), findsNothing);
  });

  testWidgets('every MoneyText run is pinned left to right', (tester) async {
    await pumpArabic(tester, const MoneyText('29.23', decimals: 2, percent: true));

    expect(tester.widget<Text>(find.text('29.23%')).textDirection, TextDirection.ltr);
  });

  testWidgets('MetricFigure draws a percentage as one run', (tester) async {
    await pumpArabic(tester, const MetricFigure(metric: percentMetric));

    expect(find.text('29.23%'), findsOneWidget);
    expect(find.text('%'), findsNothing);
  });

  testWidgets('MetricFigure puts the currency code after the amount', (tester) async {
    await pumpArabic(tester, const MetricFigure(metric: moneyMetric, showCurrency: true));

    expect(painted(tester), '1,234.500 KWD');
  });

  testWidgets('MetricTile draws a percentage as one run', (tester) async {
    await pumpArabic(tester, const MetricTile(label: 'نسبة الربح', metric: percentMetric));

    expect(find.text('29.23%'), findsOneWidget);
    expect(find.text('%'), findsNothing);
  });

  testWidgets('MetricTile writes the amount and then its code, like every other tile', (
    tester,
  ) async {
    await pumpArabic(tester, const MetricTile(label: 'الإيراد', metric: moneyMetric));

    expect(painted(tester), '1,234.500 KWD');
    // The code was a separate child of a row, which an Arabic layout moved to the other
    // end of the figure; nothing is left holding it on its own.
    expect(find.text('KWD'), findsNothing);
  });

  testWidgets('MetricTile prints a missing figure’s reason to its last word', (tester) async {
    const missing = Metric(state: MetricState.unavailable, reason: 'missing_exchange_rate');

    await pumpArabic(
      tester,
      const SizedBox(
        width: 120,
        child: MetricTile(label: 'صافي المبيعات المفوترة', dense: true, metric: missing),
      ),
    );

    final strings = Strings.of(tester.element(find.byType(MetricTile)));
    final said = find.text(strings('metric.reason.missing_exchange_rate'));
    final paragraph = tester.renderObject<RenderParagraph>(
      find.descendant(of: said, matching: find.byType(RichText)),
    );

    // More lines than the two it used to be cut at, and nothing after the last of them.
    expect(paragraph.size.height, greaterThan(40));
    expect(paragraph.didExceedMaxLines, isFalse);
  });

  group('the compact abbreviation', () {
    // It truncated instead of rounding: it took the first digit past the unit and stopped, so
    // 23,890,000 read "23.8M" — a figure that is not the one it abbreviates, low by nearly a
    // hundred thousand — and 1,999,999 read "1.9M" where every other figure in this file
    // would say 2.0M.
    const money = MoneyFormat();

    String compact(String raw) => money.compact(Decimal.tryParse(raw)!);

    test('rounds at the cut rather than dropping what is past it', () {
      expect(compact('23890000'), '23.9M');
      expect(compact('23840000'), '23.8M');
      expect(compact('23850000'), '23.9M', reason: 'half away from zero, as roundTo does');
    });

    test('carries into the head, and into the unit above it', () {
      expect(compact('1999999'), '2.0M');
      expect(compact('999999'), '1.0M');
      expect(compact('999999999'), '1.0B');
      expect(compact('999999999999'), '1.0T');
    });

    test('keeps the tenth when it had to round, and drops it when it did not', () {
      // "2M" for 1,999,999 asserts an exactness the figure does not have; "1M" for exactly
      // one million is simply true.
      expect(compact('1000000'), '1M');
      expect(compact('23000000'), '23M');
      expect(compact('1999999'), '2.0M');
    });

    test('the sign survives the carry', () {
      expect(compact('-23890000'), '\u221223.9M');
      expect(compact('-1999999'), '\u22122.0M');
      expect(compact('-999999'), '\u22121.0M');
    });

    test('a figure below a thousand is printed in full', () {
      expect(compact('999'), '999');
      expect(compact('0'), '0');
      expect(compact('1500'), '1.5K');
    });
  });
}
