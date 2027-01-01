/// The shapes a page's figures are drawn in: one that leads, several that belong together, and how
/// they were worked out.
///
/// What is held here is that a figure that is missing keeps its place and says why, that the reason
/// is said once however many figures it covers, and that an estimate is never drawn as a record.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Digits;
import 'package:premier_dashboard/ui/widgets/figures.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';

import 'fonts.dart';
import 'layout_fit.dart';
import 'legal_screen.dart' show estimate, money, unavailable;

Metric _money(String value) => Metric.from(money(value));

final _noRate = Metric.from(
  unavailable(
    'missing_exchange_rate',
    'Missing USD exchange rate on 2026-10-04.',
    'أسعار الصرف الناقصة: USD. في تاريخ 2026-10-04.',
  ),
);

const _range = Metric(state: MetricState.range, low: '90.000', high: '110.000', currency: 'KWD');

void main() {
  setUpAll(loadTestFonts);

  Future<void> draw(
    WidgetTester tester,
    Widget child, {
    String locale = 'en',
    double textScale = 1,
    double width = 390,
  }) async {
    tester.view.physicalSize = Size(width, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        key: UniqueKey(),
        theme: withTestFont(AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: MediaQuery(
          data: MediaQueryData(textScaler: TextScaler.linear(textScale)),
          child: Scaffold(body: SingleChildScrollView(child: child)),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  List<String> lines(WidgetTester tester) => [
    for (final text in tester.widgetList<Text>(find.byType(Text)))
      (text.data ?? text.textSpan?.toPlainText() ?? '').replaceAll(RegExp('[\u2066-\u2069]'), ''),
  ];

  int times(WidgetTester tester, String words) =>
      lines(tester).where((line) => line.contains(words)).length;

  group('Several figures together', () {
    testWidgets('say a reason they share once, naming the figures it is about', (tester) async {
      await draw(
        tester,
        FigureStrip(
          figures: [
            StripFigure('Tax collected', _money('18450.500')),
            StripFigure('Taxable base', _noRate),
            StripFigure('Sales in the period', _noRate),
          ],
        ),
      );

      expect(times(tester, 'Not available'), 2, reason: 'each keeps its place');
      expect(times(tester, 'Missing USD exchange rate'), 1);
      expect(lines(tester), contains('Taxable base and Sales in the period'));
    });

    testWidgets('and name none of them where it is about them all', (tester) async {
      await draw(
        tester,
        FigureStrip(figures: [StripFigure('Paid', _noRate), StripFigure('Collected', _noRate)]),
      );

      expect(times(tester, 'Missing USD exchange rate'), 1);
      expect(times(tester, 'Paid and Collected'), 0);
    });

    testWidgets('draw a nought quieter than a figure', (tester) async {
      await draw(
        tester,
        FigureStrip(
          figures: [
            StripFigure('Overdue', _money('0.000'), tone: Colors.red),
            StripFigure('Open', _money('12.000'), tone: Colors.red),
          ],
        ),
      );

      final [nought, figure] = [
        for (final text in tester.widgetList<MetricText>(find.byType(MetricText))) text.style!,
      ];
      expect(nought.color, isNot(Colors.red), reason: 'nothing overdue wants no attention');
      expect(figure.color, Colors.red);
      expect(figure.fontWeight!.value, greaterThan(nought.fontWeight!.value));
    });

    testWidgets('mark an estimate, and say what it rests on only where that is asked', (
      tester,
    ) async {
      final figures = [StripFigure('Estimated tax', Metric.from(estimate('500.000')))];

      await draw(tester, FigureStrip(figures: figures));
      expect(lines(tester), contains('Estimate'));
      expect(times(tester, 'Approved rates applied'), 0);

      await draw(tester, FigureStrip(figures: figures, basis: true));
      expect(times(tester, 'Approved rates applied to recorded sales.'), 1);
    });

    testWidgets('open what they count', (tester) async {
      var opened = 0;
      await draw(
        tester,
        FigureStrip(figures: [StripFigure('Open', _money('12.000'), onTap: () => opened++)]),
      );

      await tester.tap(find.text('Open'));
      expect(opened, 1);
    });
  });

  group('The figure a page is about', () {
    testWidgets('keeps its place when there is none, and says why', (tester) async {
      await draw(tester, LeadFigure(label: 'Net tax on record', metric: _noRate));

      expect(lines(tester), [
        'Net tax on record',
        'Not available',
        'Missing USD exchange rate on 2026-10-04.',
      ]);
    });

    testWidgets('begins where its name begins, in either direction', (tester) async {
      for (final locale in ['en', 'ar']) {
        await draw(
          tester,
          LeadFigure(label: 'Net', metric: _money('0.000')),
          locale: locale,
        );
        final figure = tester.getRect(find.byType(Digits));
        final name = tester.getRect(find.text('Net'));

        expect(
          locale == 'ar' ? figure.right : figure.left,
          closeTo(locale == 'ar' ? name.right : name.left, 1),
          reason: locale,
        );
      }
    });

    testWidgets('is two bounds where that is all that is known', (tester) async {
      await draw(tester, const LeadFigure(label: 'Exposure', metric: _range));

      expect(times(tester, '90.000\u00A0KWD'), 1);
      expect(times(tester, '110.000\u00A0KWD'), 1);
      expect(times(tester, 'Not available'), 0);
    });

    testWidgets('never fits by losing digits, however long it is', (tester) async {
      for (final locale in ['en', 'ar']) {
        await draw(
          tester,
          LeadFigure(label: 'Net tax on record', metric: _money('123456789012.345')),
          locale: locale,
          textScale: 1.5,
          width: 320,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(LeadFigure)), isEmpty);
        expect(times(tester, '123,456,789,012.345'), 1);
      }
    });
  });

  testWidgets('in Arabic every word of it is Arabic', (tester) async {
    await draw(
      tester,
      Column(
        children: [
          LeadFigure(label: 'الصافي', metric: Metric.from(estimate('500.000'))),
          FigureStrip(
            figures: [StripFigure('المحصَّل', _noRate), StripFigure('المدفوع', _money('5.000'))],
          ),
        ],
      ),
      locale: 'ar',
    );

    expect(times(tester, 'نِسب معتمدة على مبيعات مسجَّلة.'), 1);
    expect(times(tester, 'أسعار الصرف الناقصة: USD.'), 1);
    expect(times(tester, 'غير متاح'), 1);
    for (final english in ['Not available', 'Estimate', 'Missing', 'Approved']) {
      expect(times(tester, english), 0, reason: english);
    }
  });

  test('a reason that is not about every figure says which ones it is about', () {
    const strings = Strings(Locale('en'));
    final left = Metric.from(unavailable('not_recorded', 'No budget was set.'));

    final told = figureNotes([('Spent', _money('5')), ('Left', left)], strings);
    expect(told.single.said(strings), 'Left: No budget was set.');

    final alike = figureNotes([('Spent', left), ('Left', left)], strings);
    expect(alike.single.said(strings), 'No budget was set.');
  });

  testWidgets('how figures are worked out is closed until somebody asks', (tester) async {
    await draw(tester, const ExplainNotes(['It is not a return.', null, 'It is not a return.']));

    expect(times(tester, 'It is not a return.'), 0);
    await tester.tap(find.byType(ExpansionTile));
    await tester.pumpAndSettle();
    expect(times(tester, 'It is not a return.'), 1, reason: 'a repeated note is said once');

    await draw(tester, const ExplainNotes([null, '  ']));
    expect(find.byType(ExpansionTile), findsNothing);
  });
}
