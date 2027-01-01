/// What the parts of `lib/ui/kit` hold, whatever page they stand on.
library;

import 'dart:ui' show Tristate;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart' show FewRows;
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show ActRow, RecordAct;
import 'package:premier_dashboard/ui/widgets/figure_text.dart' show isolateFigure;
import 'package:premier_dashboard/ui/widgets/primitives.dart' show ProseText, ScreenTitle, isolated;

import 'fonts.dart';

Metric money(String amount, {MetricState state = MetricState.ok}) =>
    Metric(state: state, raw: amount, currency: 'KWD', decimals: 3);

Widget host(Widget child, {String locale = 'ar', bool still = false, bool dark = true}) =>
    MaterialApp(
      theme: dark ? AppTheme.dark() : AppTheme.light(),
      locale: Locale(locale),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      builder: (context, page) => MediaQuery(
        data: MediaQuery.of(context).copyWith(disableAnimations: still),
        child: page!,
      ),
      home: Scaffold(
        body: Align(alignment: Alignment.topCenter, child: child),
      ),
    );

extension on WidgetTester {
  /// The words of a language are there one frame after the app.
  Future<void> show(Widget app) async {
    await pumpWidget(app);
    await pump();
  }
}

/// What is written on the page just now, without what a screen reader is told.
Iterable<String> written(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((one) => one.data ?? one.textSpan!.toPlainText());

Widget _nothing(BuildContext context) => const SizedBox.shrink();

void main() {
  setUpAll(loadTestFonts);

  test('a number stays with the word before it, set apart or not', () {
    expect(byItsNumber('Version ${isolated('3')}, 1 March'), 'Version\u00a03,\u00a01 March');
    expect(byItsNumber('مسودة ${isolated('1,204.5')}'), 'مسودة\u00a01,204.5');
    // One that was set apart where it was written and again in the line.
    expect(byItsNumber('Approved ${isolated(isolated('2'))}, Drafts'), 'Approved\u00a02, Drafts');
    // What begins the words has nothing to go with, and what is no bare number keeps its marks.
    expect(byItsNumber('${isolated('3')} days'), '${isolated('3')} days');
    expect(byItsNumber('Due ${isolated('3 March')}'), 'Due ${isolated('3 March')}');
    expect(
      byItsNumber('Under ${isolated('Order ${isolated('7')}')}'),
      'Under ${isolated('Order\u00a07')}',
    );
  });

  group('a figure', () {
    testWidgets('runs from the old to the new, never from zero, and is told once', (tester) async {
      await tester.show(host(Figure(money('1000'))));
      expect(find.text('1,000.000 KWD'), findsOneWidget, reason: 'the first one is there at once');
      await tester.pumpWidget(host(Figure(money('2000'))));
      final seen = <double>[];
      for (var i = 0; i < 20; i++) {
        final text = written(tester).single.replaceAll(RegExp('[^0-9.]'), '');
        seen.add(double.parse(text));
        expect(tester.getSemantics(find.byType(Text)).label, '2,000.000 KWD');
        await tester.pump(const Duration(milliseconds: 16));
      }
      expect(seen.first, 1000);
      expect(seen.last, 2000);
      expect(seen.every((one) => one >= 1000 && one <= 2000), isTrue);
      expect(seen.toSet().length, greaterThan(5));
      expect(tester.hasRunningAnimations, isFalse, reason: '240 ms and no more');
    });

    testWidgets('changes at once for whoever asked for less movement, and into another currency', (
      tester,
    ) async {
      await tester.show(host(Figure(money('1000')), still: true));
      await tester.show(host(Figure(money('2000')), still: true));
      expect(written(tester).single, '2,000.000 KWD');
      await tester.show(host(Figure(money('2000'))));
      await tester.show(
        host(const Figure(Metric(state: MetricState.ok, raw: '9', currency: 'AED', decimals: 2))),
      );
      expect(written(tester).single, '9.00 AED');
    });

    testWidgets('stands to the right of a unit in Arabic and to the left of any other', (
      tester,
    ) async {
      Future<TextDirection?> read(String unit) async {
        await tester.show(host(Digits(Decimal.tryParse('-84.6'), unit: unit, decimals: 1)));
        final drawn = tester.widget<Text>(find.byType(Text).last);
        final said = drawn.textSpan!.toPlainText().replaceAll(RegExp('[\u2066-\u2069]'), '');
        expect(said, endsWith('84.6$unit'));

        return drawn.textDirection;
      }

      expect(await read(' نقطة'), TextDirection.rtl);
      expect(await read('%'), TextDirection.ltr);
      expect(const Measure(unit: ' نقطة').write(Decimal.tryParse('84.6')), startsWith('\u2067'));
      expect(const Measure(unit: '%').write(Decimal.tryParse('84.6')), startsWith('\u2066'));
    });

    testWidgets('that is not known is said in words, and an estimate says so', (tester) async {
      await tester.show(host(const Figure(Metric.missing), locale: 'en'));
      expect(find.text('Not available'), findsOneWidget);
      await tester.show(host(Figure(money('5', state: MetricState.estimated)), locale: 'en'));
      expect(find.byType(EstimateMark), findsOneWidget);
    });

    testWidgets('is large in words as well, and two lines of Arabic keep clear of each other', (
      tester,
    ) async {
      double? high(FigureSize size, {required bool words}) {
        final context = tester.element(find.byType(SizedBox).first);
        return (words ? size.words(context) : size.style(context)).height;
      }

      await tester.show(host(const SizedBox()));
      for (final size in [FigureSize.high, FigureSize.lead, FigureSize.hero]) {
        expect(high(size, words: true), greaterThanOrEqualTo(1.3));
        expect(high(size, words: false), lessThan(1.3));
        // Set closer, the sign that keeps a figure in its order would push the line past its edge.
        expect(size.words(tester.element(find.byType(SizedBox).first)).letterSpacing, 0);
      }
      // One a size smaller stands close as before, and is measured as wide as it is drawn: it breaks only where it must.
      expect(FigureSize.head.words(tester.element(find.byType(SizedBox).first)).letterSpacing, 0);
      await tester.show(host(const SizedBox(), locale: 'en'));
      expect(high(FigureSize.lead, words: true), high(FigureSize.lead, words: false));
    });

    test('is written with a dash and no unit where there is none', () {
      expect(const Digits(null, unit: '%').value, isNull);
      expect(Decimal.tryParse('x'), isNull);
    });
  });

  testWidgets('an Arabic day given as a figure keeps the order of its words', (tester) async {
    await tester.show(
      host(
        locale: 'ar',
        Column(
          children: [
            const EntryRow(name: 'القرار', figureText: '9 أغسطس 2026'),
            EntryRow(name: 'الموعد', figureText: isolated('10 أغسطس 2026')),
            const EntryRow(name: 'المبلغ', figureText: '980.000'),
            EntryRow(name: 'الخصم', figureText: '${isolated('+1.3')} نقطة'),
            const EntryRow(name: 'الهامش', figureText: '-2.50 نقطة'),
          ],
        ),
      ),
    );

    // A number set apart before its Arabic word is no reason to leave the two in the order of English.
    expect(find.text(isolated('${isolated('+1.3')} نقطة')), findsOneWidget);
    // Apart from what is set from left to right, once, whoever gave it so.
    expect(find.text(isolated('9 أغسطس 2026')), findsOneWidget);
    expect(find.text(isolated('10 أغسطس 2026')), findsOneWidget);
    expect(find.text('980.000'), findsOneWidget);
    // The sign stays with its number where a word of Arabic follows it.
    expect(find.text(isolated('${isolateFigure('-2.50')} نقطة')), findsOneWidget);
  });

  testWidgets('a long amount stands under a name it would leave no room', (tester) async {
    tester.view
      ..physicalSize = const Size(390, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    Future<(Offset, Offset)> places(String name, double wide) async {
      await tester.show(
        host(
          Center(
            child: SizedBox(
              width: 320,
              child: EntryRow(
                name: name,
                figure: SizedBox(key: const ValueKey('figure'), width: wide, height: 20),
              ),
            ),
          ),
        ),
      );
      return (
        tester.getBottomLeft(find.text(name)),
        tester.getTopLeft(find.byKey(const ValueKey('figure'))),
      );
    }

    final (long, under) = await places('Estimated tax liability', 180);
    expect(under.dy, greaterThanOrEqualTo(long.dy));
    // A short name keeps it beside it, and so does a long one with a small figure.
    final (short, beside) = await places('Tax', 180);
    expect(beside.dy, lessThan(short.dy));
    final (again, small) = await places('Estimated tax liability of the year', 90);
    expect(small.dy, lessThan(again.dy));
  });

  for (final locale in ['ar', 'en']) {
    testWidgets('the points of the figures of a sheet stand on one line, $locale', (tester) async {
      tester.view
        ..physicalSize = const Size(390, 800)
        ..devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.show(
        host(
          locale: locale,
          const RowPanel(
            children: [
              EntryRow(name: 'AlNahda Trading Co.', figureText: '104,200.125'),
              EntryRow(name: 'شركة الأفق', figureText: '980.000'),
              EntryRow(name: 'Gulf', figureText: '7.500'),
            ],
          ),
        ),
      );
      // Where the digits end is where the points stand, all having three places.
      double endOf(String text) {
        final box = tester.renderObject<RenderBox>(find.text(text));
        final painter = TextPainter(
          text: TextSpan(text: text, style: EntryRow.figureStyle(tester.element(find.text(text)))),
          textDirection: TextDirection.ltr,
        )..layout();
        expect(box.size.width, greaterThanOrEqualTo(painter.width.floor()));
        return tester.getTopRight(find.text(text)).dx;
      }

      final ends = ['104,200.125', '980.000', '7.500'].map(endOf).toList();
      expect(ends.toSet(), hasLength(1));
      // A Latin name in an Arabic list begins where the Arabic one does.
      final names = ['AlNahda Trading Co.', 'شركة الأفق'].map((name) {
        final paragraph = tester.renderObject<RenderParagraph>(
          find.descendant(of: find.text(name), matching: find.byType(RichText)),
        );
        final box = paragraph.getBoxesForSelection(
          TextSelection(baseOffset: 0, extentOffset: name.length),
        );
        final edge = locale == 'ar' ? box.last.right : box.first.left;
        return paragraph.localToGlobal(Offset(edge, 0)).dx.round();
      });
      expect(names.toSet(), hasLength(1));
    });
  }

  testWidgets('a figure under its name begins where the name begins', (tester) async {
    tester.view
      ..physicalSize = const Size(330, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    const long = 'Revenue per customer, counted by the orders they placed in those months';
    await tester.show(
      host(
        locale: 'en',
        const RowPanel(
          children: [
            EntryRow(name: 'Orders', figureText: '1,448,855.450 KWD'),
            EntryRow(name: long, figureText: '72.5', under: 'Before 38.2 (6 Nov 2026)'),
          ],
        ),
      ),
    );
    final (name, figure) = (find.text(long), find.text('72.5'));
    expect(tester.getTopLeft(figure).dy, greaterThanOrEqualTo(tester.getBottomLeft(name).dy));
    expect(tester.getTopLeft(figure).dx, tester.getTopLeft(name).dx);
  });

  for (final locale in ['en', 'ar']) {
    testWidgets(
      'rows that open keep the figure and the arrow on one line, and all figures in one place ($locale)',
      (tester) async {
        tester.view
          ..physicalSize = const Size(330, 1000)
          ..devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        const long = 'Revenue per customer, counted by the orders they placed in those months';
        FoldRow row(String name, String figure) => FoldRow(
          name: name,
          about: 'Cairo',
          lead: const SizedBox.square(dimension: 40),
          figure: Text(figure),
          within: (_) => const FoldRow(name: 'Within', figure: Text('9'), within: _nothing),
        );
        Future<void> show(List<Widget> rows) => tester.show(
          host(
            locale: locale,
            Tile(
              child: Column(mainAxisSize: MainAxisSize.min, children: rows),
            ),
          ),
        );
        Offset mid(Finder what) => tester.getCenter(what);
        void onOneLine(String figure, int at) => expect(
          mid(find.text(figure)).dy,
          moreOrLessEquals(mid(find.byIcon(Signs.down).at(at)).dy, epsilon: 1),
        );

        await show([row('Orders', '12'), row('Returns', '1,448,855.450')]);
        onOneLine('12', 0);
        onOneLine('1,448,855.450', 1);
        expect(mid(find.text('12')).dy, moreOrLessEquals(mid(find.text('Orders')).dy, epsilon: 1));

        // One name leaves its figure no room, and so the short one has it under the name as well.
        await show([row('Orders', '12'), row(long, '1,448,855.450')]);
        onOneLine('12', 0);
        onOneLine('1,448,855.450', 1);
        for (final (name, figure) in [('Orders', '12'), (long, '1,448,855.450')]) {
          expect(
            tester.getTopLeft(find.text(figure)).dy,
            greaterThanOrEqualTo(tester.getBottomLeft(find.text(name)).dy),
          );
        }

        // What opens under a row is a list of its own.
        await tester.tap(find.text('Orders'));
        await tester.pumpAndSettle();
        expect(mid(find.text('9')).dy, moreOrLessEquals(mid(find.text('Within')).dy, epsilon: 1));

        // Without it they all go back beside their names.
        await show([row('Orders', '12')]);
        expect(mid(find.text('12')).dy, moreOrLessEquals(mid(find.text('Orders')).dy, epsilon: 1));
      },
    );
  }

  testWidgets('what is said under a figure in two lines keeps the side the figure stands on', (
    tester,
  ) async {
    tester.view
      ..physicalSize = const Size(330, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    const long = 'Estimated, before 1,047,156.025 KWD (22 Sep 2026), as of 21 Dec 2026';
    await tester.show(
      host(
        locale: 'en',
        const RowPanel(
          children: [
            EntryRow(name: 'Operating profit', figureText: '1,854,973.531 KWD', under: long),
            EntryRow(name: 'Orders', figureText: '71', under: 'Estimated'),
          ],
        ),
      ),
    );
    TextAlign? sideOf(String words) => tester
        .renderObject<RenderParagraph>(
          find.descendant(of: find.text(words), matching: find.byType(RichText)),
        )
        .textAlign;
    expect(sideOf(long), TextAlign.start);
    expect(sideOf('Estimated'), TextAlign.end);
  });

  testWidgets('Arabic figures of a list keep their column over words of any length', (
    tester,
  ) async {
    await tester.show(
      host(
        locale: 'ar',
        const RowPanel(
          children: [
            EntryRow(name: 'اعتُمد', figureText: '09:00', under: 'Owner'),
            EntryRow(name: 'رُوجع', figureText: '10:30', under: 'Example outside accountant'),
            EntryRow(name: 'فُتح', figureText: '11:45', under: 'Example accountant'),
          ],
        ),
      ),
    );
    final edges = {
      for (final hour in ['09:00', '10:30', '11:45'])
        tester.getTopRight(find.text(hour)).dx.roundToDouble(),
    };
    expect(edges, hasLength(1), reason: '$edges');
  });

  testWidgets('of less than one the places after the point are as large as the figure', (
    tester,
  ) async {
    for (final (amount, runs) in [('0.03', 1), ('12.03', 2), ('0.00', 2)]) {
      await tester.show(
        host(
          Builder(
            // Each anew, for one that changes runs to its new value.
            key: ValueKey(amount),
            builder: (context) => Digits(
              Decimal.tryParse(amount),
              decimals: 2,
              style: FigureSize.high.style(context),
            ),
          ),
        ),
      );
      final told = tester.widget<Text>(find.byType(Text)).textSpan! as TextSpan;
      expect(told.children, hasLength(runs), reason: amount);
    }
  });

  testWidgets('the line under a head keeps clear of the button in the cut corner', (tester) async {
    await tester.show(
      host(
        RowPanel(
          title: 'Position',
          onOpen: (_) {},
          children: const [EntryRow(name: 'Cash', figureText: '7.500')],
        ),
        locale: 'en',
      ),
    );
    final line = tester.getRect(
      find.descendant(of: find.byType(Divider), matching: find.byType(DecoratedBox)),
    );
    final button = tester.getRect(find.byType(RoundAct));
    expect(line.right, lessThanOrEqualTo(button.left));
    expect(line.left, tester.getTopLeft(find.text('Cash')).dx);
  });

  testWidgets('from one day to another stands on one line', (tester) async {
    tester.view
      ..physicalSize = const Size(390, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    const span = '1 November 2026 – 30 November 2026';
    await tester.show(
      host(const Pairs([('Period', span), ('Number', '114'), ('Due', '3 March')]), locale: 'en'),
    );
    double topOf(String text) => tester.getTopLeft(find.text(text)).dy;
    expect(tester.getSize(find.text(span)).height, tester.getSize(find.text('114')).height);
    // The two short facts still share a line.
    expect(topOf('114'), topOf('3 March'));
    expect(topOf('114'), greaterThan(topOf(span)));
  });

  testWidgets('a few rows have one line at most, and say whether the others are open', (
    tester,
  ) async {
    Future<void> show({bool isUnderHead = true}) => tester.show(
      host(
        FewRows(
          [for (var at = 1; at < 7; at++) EntryRow(name: 'Row $at')],
          most: 3,
          isUnderHead: isUnderHead,
        ),
        locale: 'en',
      ),
    );
    final handle = tester.ensureSemantics();
    await show();
    expect(find.byType(Divider), findsOneWidget);
    Tristate open() =>
        tester.getSemantics(find.byType(TextButton)).getSemanticsData().flagsCollection.isExpanded;
    expect(open(), Tristate.isFalse);
    await tester.tap(find.byType(TextButton));
    await tester.pump();
    expect(find.text('Row 6'), findsOneWidget);
    expect(open(), Tristate.isTrue);
    await show(isUnderHead: false);
    expect(find.byType(Divider), findsNothing);
    handle.dispose();
  });

  testWidgets('days that all have passed are called the last due, until a finger names one', (
    tester,
  ) async {
    Widget days({required bool leads}) => host(
      locale: 'en',
      SizedBox(
        width: 340,
        child: DueDays(
          const [
            DueDay('Harbor Labs', -12, says: '12 days late'),
            DueDay('Delta Supplies', -805, says: '805 days late'),
          ],
          says: 'Still to come',
          today: 'Today',
          starts: (days) => '$days',
          ends: (days) => '$days',
          leads: leads,
        ),
      ),
    );

    await tester.show(days(leads: false));
    expect(find.text('Last due: 12 days late'), findsOneWidget);

    await tester.tapAt(tester.getRect(find.byType(Finger)).bottomLeft + const Offset(5, -12));
    await tester.pump();
    expect(find.text('805 days late'), findsOneWidget);
    expect(find.textContaining('Last due'), findsNothing);

    await tester.show(days(leads: true));
    expect(find.textContaining('Last due'), findsNothing);
  });

  testWidgets('a name in the head keeps its full stop at its end', (tester) async {
    await tester.show(host(const ScreenTitle('Harbor Trading Co.')));

    final name = tester.widget<Text>(find.text('Harbor Trading Co.'));
    expect(name.textDirection, TextDirection.ltr);
    expect(name.textAlign, TextAlign.right);
  });

  testWidgets('words around a name in the head are laid out as the words are read', (tester) async {
    final title = 'Change “${isolated('السيولة كل صباح أحد')}”';
    await tester.show(host(ScreenTitle(title)));
    expect(tester.widget<Text>(find.text(title)).textDirection, TextDirection.ltr);

    final name = isolated('السيولة كل صباح أحد');
    await tester.show(host(ScreenTitle(name)));
    expect(tester.widget<Text>(find.text(name)).textDirection, TextDirection.rtl);
  });

  testWidgets('a label keeps its way where the name after it runs the other', (tester) async {
    final labelled = 'Method: ${isolated('شركة الأفق للتجارة العامة')}';
    await tester.show(
      host(
        Column(children: [NameText(labelled), const NameText('شركة الأفق للتجارة')]),
        locale: 'en',
      ),
    );
    TextDirection? wayOf(String text) => tester.widget<Text>(find.text(text)).textDirection;
    expect(wayOf(labelled), TextDirection.ltr);
    expect(wayOf('شركة الأفق للتجارة'), TextDirection.rtl);
  });

  testWidgets('who and when stand in the order of the page, however long the name is', (
    tester,
  ) async {
    final who = '${isolated('Example office manager')}، ${isolated('31 ديسمبر 2026')}';
    await tester.show(host(NameText(who), locale: 'ar'));
    expect(tester.widget<Text>(find.text(who)).textDirection, TextDirection.rtl);
  });

  testWidgets('Arabic words before a long Latin name begin where the page begins', (tester) async {
    const name = 'Do we begin in Oman with one distributor, and with which six articles?';
    final row = find.byType(NameText);
    Future<Text> shown(String words, String locale) async {
      await tester.show(host(NameText(words), locale: locale));

      return tester.widget<Text>(find.descendant(of: row, matching: find.byType(Text)));
    }

    final said = await shown('قرار ينتظر جوابك: $name', 'ar');
    expect(said.textDirection, TextDirection.rtl);
    expect(said.data, 'قرار ينتظر جوابك: \u2066$name\u2069');

    // A name alone keeps its own way and its own letters.
    final alone = await shown(name, 'ar');
    expect((alone.textDirection, alone.data), (TextDirection.ltr, name));
  });

  testWidgets('a head is as high as its letters need', (tester) async {
    Future<double> at(double scale) async {
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          home: MediaQuery(
            data: MediaQueryData(textScaler: TextScaler.linear(scale)),
            child: const HeadRoom(
              child: Scaffold(appBar: HeadBar(title: Text('Orders'))),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();

      return tester.getSize(find.byType(AppBar)).height;
    }

    final usual = await at(1);
    expect(usual, HeadBar.height);
    expect(await at(1.3), greaterThan(usual));
    expect(tester.takeException(), isNull);
  });

  testWidgets('a drawing that cannot be had leaves no room behind', (tester) async {
    Widget later(Future<String> Function() load) => MaterialApp(
      theme: AppTheme.light(),
      home: Scaffold(
        body: Later<String>(
          load: load,
          beside: 1,
          builder: (context, found) => SizedBox(height: 200, child: Text(found ?? 'coming')),
          refused: (context) => const SizedBox(key: Key('refused')),
        ),
      ),
    );

    await tester.pumpWidget(later(() async => throw const FormatException('no')));
    expect(find.text('coming'), findsOneWidget);
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('refused')), findsOneWidget);
    expect(find.text('coming'), findsNothing);
  });

  testWidgets('every choice of a piece is in sight by its name', (tester) async {
    final pressed = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: SizedBox(
            width: 340,
            child: NamedPicks([
              for (final name in ['Grouped by', 'Ranked by', 'Order', 'Show'])
                NamedPick(label: name, value: 'Chosen', onTap: () => pressed.add(name)),
            ]),
          ),
        ),
      ),
    );

    for (final name in ['Grouped by', 'Ranked by', 'Order', 'Show']) {
      expect(find.text(name).hitTestable(), findsOneWidget);
      expect(
        tester
            .getSize(find.ancestor(of: find.text(name), matching: find.byType(InkWell)).first)
            .height,
        greaterThanOrEqualTo(44),
      );
    }
    await tester.tap(find.text('Show'));
    expect(pressed, ['Show']);
  });

  testWidgets('a tile in a tile draws no second box', (tester) async {
    await tester.show(
      host(
        const Tile(
          title: 'one',
          child: Tile(title: 'two', child: Text('three')),
        ),
      ),
    );
    final page = find.descendant(of: find.byType(Tile), matching: find.byType(Material));
    expect(page, findsOneWidget);
    expect(tester.getTopRight(find.text('one')).dx, tester.getTopRight(find.text('three')).dx);
  });

  testWidgets('one line says all there is to know, and all of it in full where it is grave', (
    tester,
  ) async {
    const demo = Caution(title: 'Demo', body: 'Not your business.');
    await tester.show(host(const StateLine([demo, Caution(title: 'Old', body: 'An hour.')])));
    expect(find.text('Demo · Old'), findsOneWidget);
    expect(
      tester.getSemantics(find.text('Demo · Old')).label,
      contains('Not your business.'),
      reason: 'whoever hears the page hears it at once',
    );
    await tester.tap(find.byType(StateLine));
    await tester.pumpAndSettle();
    // A sentence in Latin letters keeps its full stop at its own end on an Arabic page.
    expect(find.text(isolated('Not your business.')), findsOneWidget);
    expect(find.text(isolated('An hour.')), findsOneWidget);

    await tester.show(
      host(
        const StateLine([
          Caution(title: 'Never read', body: 'Nothing is known.', isGrave: true),
          demo,
        ], key: Key('2')),
      ),
    );
    expect(find.text(isolated('Nothing is known.')), findsOneWidget);
  });

  testWidgets(
    'two pieces beside each other end together where little is missing, and a hole is not filled',
    (tester) async {
      tester.view
        ..physicalSize = const Size(1024, 900)
        ..devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      Future<List<double>> ends(List<double> highs) async {
        await tester.show(
          host(
            Gripping(
              above: (_) => Tile(
                key: const Key('above'),
                child: SizedBox(height: highs[0]),
              ),
              below: (_) => Tile(
                key: const Key('below'),
                child: SizedBox(height: highs[1]),
              ),
              beneath: [
                for (final (at, high) in highs.skip(2).indexed)
                  Tile(
                    key: Key('beneath $at'),
                    child: SizedBox(height: high),
                  ),
              ],
            ),
          ),
        );
        expect(tester.takeException(), isNull);

        return [
          for (var at = 0; at < highs.length; at++)
            tester.getBottomLeft(find.byKey(Key(['above', 'below', 'beneath 0'][at]))).dy,
        ];
      }

      final near = await ends([300, 240]);
      expect(near[0], near[1]);
      final far = await ends([600, 100]);
      expect(far[0] - far[1], 500);

      // What follows stands under the shorter one, and it is the last of a column that grows.
      final under = await ends([500, 200, 220]);
      expect(under[2], under[0]);
      expect(under[0] - under[1], greaterThan(220));
    },
  );

  testWidgets('a choice says all of its words, in large letters on a narrow phone as well', (
    tester,
  ) async {
    const said = 'من الأحد إلى الخميس، في الفترة الصباحية: 3 ساعات ونصف';
    tester.view
      ..physicalSize = const Size(360, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.show(
      host(
        locale: 'ar',
        MediaQuery(
          data: const MediaQueryData(size: Size(360, 800), textScaler: TextScaler.linear(1.5)),
          child: ScopeLine([
            Choice('يوم الجمعة: 6 ساعات', isOn: false, onChange: (_) {}),
            Choice(said, isOn: true, onChange: (_) {}),
            Choice('يوم السبت: 4 ساعات', isOn: false, onChange: (_) {}),
          ]),
        ),
      ),
    );

    final line = tester.renderObject<RenderParagraph>(
      find.descendant(of: find.text(said), matching: find.byType(RichText)),
    );
    expect(line.didExceedMaxLines, isFalse);
    expect(line.size.width, lessThan(360));
    expect(
      line.size.height,
      greaterThan(line.getMinIntrinsicHeight(double.infinity) * 1.9),
      reason: 'it goes on beneath',
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('a choice stands on one line with the others for as long as the window has it', (
    tester,
  ) async {
    tester.view
      ..physicalSize = const Size(390, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    const longest = 'Could not be assessed this week 14';
    await tester.show(
      host(
        ScopeLine([
          Choice('All', isOn: true, onChange: (_) {}),
          Choice('Critical 0', hue: (hues) => hues.coral, isOn: false, onChange: (_) {}),
          Choice(longest, hue: (hues) => hues.sky, isOn: false, onChange: (_) {}),
        ]),
      ),
    );

    final all = tester.getRect(find.widgetWithText(Choice, 'All'));
    for (final words in ['Critical 0', longest]) {
      final one = tester.getRect(find.widgetWithText(Choice, words));
      expect((one.top, one.height), (all.top, all.height), reason: words);
    }
    expect(tester.getSize(find.widgetWithText(Choice, longest)).width, greaterThan(390 * 0.66));
  });

  testWidgets('a segment moves with a touch that is felt, and the chosen one is said', (
    tester,
  ) async {
    final felt = <Object?>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (
      call,
    ) async {
      if (call.method == 'HapticFeedback.vibrate') felt.add(call.arguments);
      return null;
    });
    addTearDown(
      () => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        null,
      ),
    );
    var chosen = 1;
    await tester.show(
      host(
        StatefulBuilder(
          builder: (context, set) => Segments(
            choices: const [(1, 'Month'), (2, 'Year')],
            chosen: chosen,
            onChoose: (now) => set(() => chosen = now),
          ),
        ),
      ),
    );
    expect(tester.getSize(find.byType(InkWell).first).height, greaterThanOrEqualTo(44));
    await tester.tap(find.text('Year'));
    await tester.pumpAndSettle();
    expect(chosen, 2);
    expect(felt, ['HapticFeedbackType.selectionClick']);
    // The chosen one does nothing when it is pressed again.
    await tester.tap(find.text('Year'));
    expect(felt, hasLength(1));
  });

  testWidgets('each of a few is as wide as its words, and all of them are in sight', (
    tester,
  ) async {
    await tester.show(
      host(
        Segments(
          choices: const [(7, '7 days'), (30, '30 days'), (90, '90 days')],
          chosen: 30,
          onChoose: (_) {},
        ),
      ),
    );
    for (final words in ['7 days', '30 days', '90 days']) {
      expect(find.text(words).hitTestable(), findsOneWidget, reason: words);
      expect(
        tester
            .getSize(find.ancestor(of: find.text(words), matching: find.byType(InkWell)).first)
            .width,
        lessThan(130),
        reason: words,
      );
    }
  });

  testWidgets('a button under way keeps its place and is not pressed twice', (tester) async {
    var pressed = 0;
    await tester.show(host(Act('Save', isUnderWay: true, onPressed: () => pressed++)));
    await tester.tap(find.text('Save'));
    expect(pressed, 0);
    expect(tester.getSize(find.byType(Act)).height, greaterThanOrEqualTo(44));
  });

  testWidgets('what is done is said with a way back', (tester) async {
    var back = false;
    await tester.show(
      host(
        Builder(
          builder: (context) =>
              Act('go', onPressed: () => toast(context, 'Archived', onUndo: () => back = true)),
        ),
        locale: 'en',
      ),
    );
    await tester.tap(find.text('go'));
    await tester.pumpAndSettle();
    expect(find.text('Archived'), findsOneWidget);
    await tester.tap(find.text('Undo'));
    expect(back, isTrue);
  });

  testWidgets('a sheet opens half way, follows the finger up, and closes by its button', (
    tester,
  ) async {
    await tester.show(
      host(
        Builder(
          builder: (context) => Act(
            'go',
            onPressed: () => openSheet<void>(
              context,
              title: 'Companies',
              builder: (_) => const SizedBox(
                height: 1200,
                child: Align(alignment: Alignment.topCenter, child: Text('inside')),
              ),
            ),
          ),
        ),
        locale: 'en',
      ),
    );
    await tester.tap(find.text('go'));
    await tester.pumpAndSettle();
    final half = tester.getTopLeft(find.text('Companies')).dy;
    expect(half, greaterThan(200));
    await tester.drag(find.text('inside'), const Offset(0, -400));
    await tester.pumpAndSettle();
    expect(tester.getTopLeft(find.text('Companies')).dy, lessThan(100));
    await tester.tap(find.byTooltip('Close'));
    await tester.pumpAndSettle();
    expect(find.text('Companies'), findsNothing);
  });

  testWidgets('a field that has an end says how much room is left once little of it is', (
    tester,
  ) async {
    for (final (locale, left) in const [
      ('en', '19 characters remaining'),
      ('ar', '19 حرفًا متبقيًا'),
    ]) {
      await tester.show(
        host(
          const NamedField('Name', child: TextField(maxLength: 120, buildCounter: roomLeft)),
          locale: locale,
        ),
      );
      await tester.enterText(find.byType(TextField), 'a' * 95);
      await tester.pump();
      expect(find.byType(Text), findsOneWidget, reason: 'its name alone, while there is room');
      await tester.enterText(find.byType(TextField), 'a' * 101);
      await tester.pump();
      expect(find.text(left), findsOneWidget);
    }
  });

  testWidgets(
    'a field that asks the server tells what is written once the reader stops, sends it or empties it',
    (tester) async {
      final told = <String>[];
      await tester.show(host(FindField(says: 'بحث', afterPause: true, onChanged: told.add)));

      await tester.enterText(find.byType(TextField), 'Sa');
      await tester.pump(const Duration(milliseconds: 300));
      await tester.enterText(find.byType(TextField), 'Salam ');
      await tester.pump(const Duration(milliseconds: 300));
      expect(told, isEmpty, reason: 'the reader is still writing');
      expect(
        tester.widget<TextField>(find.byType(TextField)).textDirection,
        TextDirection.ltr,
        reason: 'a Latin word goes its own way on an Arabic page',
      );
      await tester.pump(const Duration(milliseconds: 100));
      expect(told, ['Salam']);

      await tester.enterText(find.byType(TextField), 'Salama');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pump(const Duration(seconds: 1));
      expect(told, [
        'Salam',
        'Salama',
      ], reason: 'sent at once, and not a second time after the pause');

      await tester.enterText(find.byType(TextField), 'x');
      await tester.pump();
      await tester.tap(find.byTooltip('امسح'));
      await tester.pump(const Duration(seconds: 1));
      expect(told, ['Salam', 'Salama', '']);
      expect(tester.widget<TextField>(find.byType(TextField)).textDirection, isNull);
    },
  );

  testWidgets(
    'the name over a box is heard at the box, and what is wrong with it as soon as it is known',
    (tester) async {
      final handle = tester.ensureSemantics();
      Widget asked(String? wrong) => host(
        Column(
          children: [
            NamedField('Reference', wrong: wrong, child: const TextField()),
            NamedField(
              'Shown by',
              child: Wrap(
                children: [
                  TextButton(onPressed: () {}, child: const Text('Day')),
                  TextButton(onPressed: () {}, child: const Text('Month')),
                ],
              ),
            ),
          ],
        ),
        locale: 'en',
      );
      await tester.show(asked(null));
      final box = tester.getSemantics(find.byType(TextField)).getSemanticsData();
      expect(box.label, 'Reference');
      expect(box.flagsCollection.isTextField, isTrue);
      expect(find.bySemanticsLabel('Reference'), findsOneWidget, reason: 'and heard once');
      // Several answers under one name stay answers of their own.
      expect(find.bySemanticsLabel('Shown by'), findsOneWidget);
      expect(find.bySemanticsLabel('Day'), findsOneWidget);
      expect(find.bySemanticsLabel('Month'), findsOneWidget);

      await tester.show(asked('Twelve digits'));
      expect(
        tester
            .getSemantics(find.text('Twelve digits'))
            .getSemanticsData()
            .flagsCollection
            .isLiveRegion,
        isTrue,
      );
      handle.dispose();
    },
  );

  testWidgets(
    'a row that says there is nothing holds an act that fills whatever room it is given',
    (tester) async {
      await tester.show(
        host(
          const Blank(
            room: Room.row,
            title: 'Nothing yet',
            act: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Wrap(children: [Text('Begin')]),
              ],
            ),
          ),
          locale: 'en',
        ),
      );
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.byType(Wrap)).width, tester.getSize(find.text('Begin')).width);
    },
  );

  testWidgets('a step without a day of its own is its words alone, and says that it is to come', (
    tester,
  ) async {
    await tester.show(
      host(
        const TimeLine([
          Happening('3 October 2026', 'Opened'),
          Happening('', 'Answered'),
          Happening('', 'Decided', isNotYet: true),
        ]),
      ),
    );

    final said = [for (final one in tester.widgetList<Text>(find.byType(Text))) one.data];
    expect(said, ['3 October 2026', 'Opened', 'Answered', 'لم يحدث بعد', 'Decided']);
  });

  testWidgets('a quiet act beside the cut corner is words that begin where the text begins', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    Widget act(String name) => ActRow([RecordAct(name, () async => null, quiet: true)]);
    await tester.pumpWidget(
      host(
        Gripping(
          above: (grip) => Tile(
            rank: Rank.lead,
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                act('Elsewhere'),
                const Text('Text'),
                AboveGrip(grip, child: act('Show ended ones too')),
              ],
            ),
          ),
          below: (grip) => Tile(
            grip: grip,
            child: BesideGrip(grip, child: const Text('Head')),
          ),
        ),
        locale: 'en',
      ),
    );

    await tester.pumpAndSettle();

    expect(
      tester.getTopLeft(find.text('Show ended ones too')).dx,
      closeTo(tester.getTopLeft(find.text('Text')).dx, 0.5),
    );
    expect(tester.widget<Text>(find.text('Show ended ones too')).textAlign, TextAlign.start);
    expect(tester.widget<Text>(find.text('Elsewhere')).textAlign, TextAlign.center);
  });

  testWidgets(
    'a sentence stands beside the cut corner while it is short, and over it in the whole width where it is not',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final long = List.filled(14, 'sentence').join(' ');

      for (final locale in ['en', 'ar']) {
        for (final (words, isRead, isWhole) in [
          ('Short', false, false),
          (long, false, true),
          (long, true, true),
        ]) {
          await tester.pumpWidget(
            host(
              Gripping(
                above: (grip) => Tile(
                  rank: Rank.lead,
                  grip: grip,
                  child: AboveGrip(
                    grip,
                    isRead: isRead,
                    child: isRead ? Column(children: [Text(words)]) : ProseText(words),
                  ),
                ),
                below: (grip) => Tile(
                  grip: grip,
                  child: BesideGrip(grip, child: const Text('Head')),
                ),
              ),
              locale: locale,
            ),
          );
          await tester.pumpAndSettle();

          final (said, head) = (
            tester.getRect(find.textContaining(words)),
            tester.getRect(find.text('Head')),
          );
          // It begins at the edge of the text, whichever width it has.
          expect(locale == 'en' ? said.left : 390 - said.right, lessThan(60));
          expect(said.width > 200, isWhole, reason: '$locale: $words');
          // Over the corner it ends before the lower piece begins.
          if (isWhole) expect(said.bottom, lessThan(head.top));
        }
      }
    },
  );
}
