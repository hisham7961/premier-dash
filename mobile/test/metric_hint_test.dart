/// The hint beside a figure — V3 §29, and the owner's parity decision of 2026-12-19.
///
/// The web renders `MetricNotes` under every finance section and resolves each figure
/// through `MetricHint`; the handset published the same catalogue only as an index screen
/// under More. The owner asked for the figure's own explanation to be reachable from the
/// figure. These are the properties that makes it parity rather than a second dictionary:
///
///  1. the marker appears only where the server's catalogue carries that figure's key, so a
///     figure the reader's role hides has no marker at all — never an empty sheet;
///  2. what the sheet says is the catalogue's own words, in the reader's language, from
///     `name_ar` / `formula_ar` / `caution_ar`;
///  3. the key it resolves is the key the web resolves, read from the same fixture of the
///     same endpoint;
///  4. a screen that installs no dictionary keeps exactly the layout it had.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/definitions.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/widgets/metric_hint.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

import 'fonts.dart';
import 'layout_fit.dart';

/// The recorded answer of `GET /api/v1/kpis/definitions` — the same file the web's screenshot
/// harness and `parity_screens_test` read, which is what makes "the same dictionary" a fact
/// rather than a claim.
Map<String, dynamic> _catalogue() =>
    jsonDecode(File('../tools/screens/fixtures/definitions.json').readAsStringSync())
        as Map<String, dynamic>;

/// The catalogue as the server would answer it for a reader whose role hides [hidden].
///
/// `KpiDefinitions::visibleTo` filters server-side, so a hidden figure is not an entry with a
/// flag on it: it is absent. The handset does no filtering of its own — that would be a
/// second opinion on the same permission, and the wrong one.
DefinitionsAnswer _answerWithout(Set<String> hidden) {
  final body = _catalogue();
  final data = (body['data'] as Map).cast<String, dynamic>()
    ..removeWhere((key, _) => hidden.contains(key));

  return DefinitionsAnswer.from({'data': data, 'meta': body['meta']});
}

Metric _amount(String value) => Metric.from({
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  // Three decimals because the fixture's reporting currency is the dinar and the server says
  // so in the payload; `moneyDecimals()` is what reads it everywhere a screen needs it.
  'decimals': 3,
});

Future<void> _show(
  WidgetTester tester,
  Widget body, {
  String locale = 'en',
  double textScale = 1.0,
}) async {
  tester.view.physicalSize = const Size(1170, 2532);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      locale: Locale(locale),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
        child: child!,
      ),
      home: Scaffold(body: SingleChildScrollView(child: body)),
    ),
  );

  await tester.pumpAndSettle();
}

/// The dictionary around a subtree, answered from the fixture.
Widget _withDictionary(Widget child, {Set<String> hidden = const {}, String? reader}) =>
    MetricDictionaryScope(load: () async => _answerWithout(hidden), reader: reader, child: child);

void main() {
  setUpAll(loadTestFonts);

  final markers = find.byIcon(Signs.info);

  group('the marker', () {
    testWidgets('appears on a tile whose figure the catalogue explains', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
          ),
        ),
      );

      expect(markers, findsOneWidget);
    });

    testWidgets('is absent where the reader may not see the figure', (tester) async {
      // The server left `gross_profit` out of this reader's catalogue, which is how a
      // permission reads on the wire. A marker that opened nothing would be worse than none.
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
          ),
          hidden: const {'gross_profit'},
        ),
      );

      expect(markers, findsNothing);
    });

    testWidgets('is absent for a key no catalogue carries', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'not_a_figure', label: 'Something else'),
          ),
        ),
      );

      expect(markers, findsNothing);
    });

    testWidgets('is absent on a screen that installs no dictionary', (tester) async {
      await _show(
        tester,
        const SizedBox(
          width: 180,
          child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
        ),
      );

      expect(markers, findsNothing);
    });

    testWidgets('is absent on a tile that names no figure', (tester) async {
      await _show(
        tester,
        _withDictionary(const SizedBox(width: 180, child: _Tile(label: 'Gross profit'))),
      );

      expect(markers, findsNothing);
    });

    testWidgets('names the figure it explains, for a reader listening', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
          ),
        ),
      );

      final semantics = tester.getSemantics(markers);
      expect(semantics.label, contains('Gross profit'));
      expect(semantics.label, contains('How is this measured?'));
    });
  });

  group('the sheet behind it', () {
    testWidgets("shows that figure's own entry, in the catalogue's words", (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
          ),
        ),
      );

      await tester.tap(markers);
      await tester.pumpAndSettle();

      final row = (_catalogue()['data'] as Map)['gross_profit'] as Map;

      // The key, so a reader comparing the phone with an export or the API sees the same
      // name for the same figure.
      expect(find.text('gross_profit'), findsOneWidget);
      expect(find.text('${row['name']}'), findsWidgets);
      expect(find.text('${row['formula']}'), findsOneWidget);
      expect(find.text('${row['source']}'), findsOneWidget);
      expect(find.text('${row['date_basis']}'), findsOneWidget);

      // This entry carries no caution, and a heading with nothing behind it says less than
      // its absence does — "Read with care: —" reads as a warning nobody wrote.
      expect(row['caution'], isNull, reason: 'the fixture moved; pick another figure');
      expect(find.text('Read with care'), findsNothing);

      // And the index is still the index: the sheet says where every other figure is.
      expect(find.textContaining('How figures are calculated'), findsOneWidget);
    });

    testWidgets('reads Arabic from the Arabic fields of the same entry', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'مجمل الربح'),
          ),
        ),
        locale: 'ar',
      );

      await tester.tap(markers);
      await tester.pumpAndSettle();

      final row = (_catalogue()['data'] as Map)['gross_profit'] as Map;

      expect(row['formula_ar'], isNotNull, reason: 'the fixture has no Arabic to show');
      expect(find.text('${row['name_ar']}'), findsWidgets);
      expect(find.text('${row['formula_ar']}'), findsOneWidget);

      // Not the English of the same field, which is the whole point of §29's one dictionary:
      // the Arabic is the catalogue's, not a translation written on the phone.
      expect(find.text('${row['formula']}'), findsNothing);
    });
  });

  group('a caution', () {
    testWidgets('is shown where the catalogue carries one, in the reader\'s language', (
      tester,
    ) async {
      // `net_invoiced_sales` is the figure whose caution matters most on a phone: it is the
      // one an owner quotes. The sheet shows the catalogue's sentence, not a phrasing of
      // this app's own.
      await _show(
        tester,
        _withDictionary(
          const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'net_invoiced_sales', label: 'صافي المبيعات'),
          ),
        ),
        locale: 'ar',
      );

      await tester.tap(find.byIcon(Signs.info));
      await tester.pumpAndSettle();

      final row = (_catalogue()['data'] as Map)['net_invoiced_sales'] as Map;

      expect(find.text('يُقرأ بحذر'), findsOneWidget);
      expect(find.text('${row['caution_ar']}'), findsOneWidget);
      expect(find.text('${row['caution']}'), findsNothing);
    });
  });

  group('its touch', () {
    testWidgets('takes a thumb that lands beside it, and no more room for it', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SectionCard(
            title: 'Working capital',
            subtitle: 'At the end of the day',
            metrics: ['receivables'],
            child: Text('rows'),
          ),
        ),
      );

      final mark = tester.getRect(find.byType(MetricHintGroup));
      expect(mark.size, const Size(30, 30));

      await tester.tapAt(mark.centerLeft - const Offset(7, 0));
      await tester.pumpAndSettle();
      expect(find.text('receivables'), findsOneWidget);
    });

    testWidgets('opens a sheet that is called by the figure and can be closed by a press', (
      tester,
    ) async {
      await _show(
        tester,
        _withDictionary(const MetricHint(metricKey: 'gross_profit', size: 18), hidden: const {}),
      );
      await tester.tap(markers);
      await tester.pumpAndSettle();

      final name = '${((_catalogue()['data'] as Map)['gross_profit'] as Map)['name']}';
      expect(find.text(name), findsOneWidget);

      await tester.tap(find.byIcon(Signs.close));
      await tester.pumpAndSettle();
      expect(find.text(name), findsNothing);
    });
  });

  group('a card of rows', () {
    testWidgets('carries one marker for the figures in it', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SectionCard(
            title: 'Working capital',
            metrics: ['receivables', 'payables', 'cash_position'],
            child: Text('rows'),
          ),
        ),
      );

      expect(markers, findsOneWidget);

      await tester.tap(markers);
      await tester.pumpAndSettle();

      final data = (_catalogue()['data'] as Map).cast<String, dynamic>();
      final sheet = find.descendant(
        of: find.byType(DraggableScrollableSheet),
        matching: find.byType(Scrollable),
      );

      // Three full entries are longer than a sheet, so each is scrolled to rather than
      // assumed: a list that only built its first child would pass on presence alone.
      for (final key in ['receivables', 'payables', 'cash_position']) {
        await tester.scrollUntilVisible(find.text(key), 200, scrollable: sheet);
        expect(find.text(key), findsOneWidget);
        expect(find.text('${(data[key] as Map)['name']}'), findsWidgets);
      }
    });

    testWidgets('drops the figures this reader may not see', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SectionCard(
            title: 'Working capital',
            metrics: ['receivables', 'payables'],
            child: Text('rows'),
          ),
          hidden: const {'payables'},
        ),
      );

      await tester.tap(markers);
      await tester.pumpAndSettle();

      expect(find.text('receivables'), findsOneWidget);
      expect(find.text('payables'), findsNothing);
    });

    testWidgets('has no marker when it may see none of them', (tester) async {
      await _show(
        tester,
        _withDictionary(
          const SectionCard(
            title: 'Working capital',
            metrics: ['receivables', 'payables'],
            child: Text('rows'),
          ),
          hidden: const {'receivables', 'payables'},
        ),
      );

      expect(markers, findsNothing);
    });
  });

  group('the dictionary', () {
    testWidgets('leaves the figures alone when the request fails', (tester) async {
      await _show(
        tester,
        MetricDictionaryScope(
          load: () async => throw const SocketException('offline'),
          child: const SizedBox(
            width: 180,
            child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
          ),
        ),
      );

      expect(markers, findsNothing, reason: 'no dictionary means no marker, not an error');
      expect(find.text('Gross profit'), findsOneWidget);
    });

    testWidgets('is asked once per scope, not once per tile', (tester) async {
      var asked = 0;

      await _show(
        tester,
        MetricDictionaryScope(
          load: () async {
            asked++;
            return _answerWithout(const {});
          },
          child: const MetricGrid(
            children: [
              _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
              _Tile(metricKey: 'net_profit', label: 'Net profit'),
              _Tile(metricKey: 'collections', label: 'Collections'),
            ],
          ),
        ),
      );

      expect(markers, findsNWidgets(3));
      expect(asked, 1);
    });

    testWidgets('is fetched again for another reader', (tester) async {
      // Belt to the braces of the widget's own lifetime: a sign-out replaces the tree below
      // `homeFor`, so the catalogue of a reader who has gone cannot be shown to the next one.
      // If the scope is ever reused across readers, the name it was fetched for refetches it.
      var asked = 0;
      Widget scope(String reader) => MetricDictionaryScope(
        load: () async {
          asked++;
          return _answerWithout(reader == 'second' ? const {'gross_profit'} : const {});
        },
        reader: reader,
        child: const SizedBox(
          width: 180,
          child: _Tile(metricKey: 'gross_profit', label: 'Gross profit'),
        ),
      );

      await _show(tester, scope('first'));
      expect(markers, findsOneWidget);

      await _show(tester, scope('second'));
      expect(asked, 2);
      expect(markers, findsNothing);
    });
  });

  group('the layout', () {
    /// The grid the dashboard draws, at the width and the text size this app is read at.
    const grid = Padding(
      padding: EdgeInsets.all(16),
      child: MetricGrid(
        children: [
          _Tile(metricKey: 'net_invoiced_sales', label: 'صافي المبيعات المفوترة'),
          _Tile(metricKey: 'gross_profit', label: 'مجمل الربح'),
          _Tile(metricKey: 'collections', label: 'المتحصلات'),
          _Tile(metricKey: 'receivables', label: 'الذمم المدينة'),
        ],
      ),
    );

    for (final locale in const ['ar', 'en']) {
      for (final scale in const [1.0, 1.5]) {
        testWidgets('the marker costs no tile its label ($locale, ${scale}x)', (tester) async {
          // Dense tiles are a third of a phone wide and their labels already ellipsise on
          // purpose, so the question is not whether anything is clipped — it is whether the
          // marker clipped anything that fit without it. Measured both ways at the size this
          // app is actually read at, rather than asserted away.
          await _show(tester, grid, locale: locale, textScale: scale);
          expect(tester.takeException(), isNull);
          final without = clippedIn(tester, find.byType(MetricGrid));

          await _show(tester, _withDictionary(grid), locale: locale, textScale: scale);

          expect(markers, findsNWidgets(4));
          // An overflow throws rather than clips, so this is the assertion that the label
          // row, the marker and the figure all fit at this size in this language.
          expect(tester.takeException(), isNull);
          expect(clippedIn(tester, find.byType(MetricGrid)), without);
        });
      }
    }
  });
}

/// A tile in the shape the finance and dashboard screens build them: dense, with money.
class _Tile extends StatelessWidget {
  const _Tile({required this.label, this.metricKey});

  final String label;
  final String? metricKey;

  @override
  Widget build(BuildContext context) =>
      MetricTile(label: label, metricKey: metricKey, metric: _amount('158014.090'), dense: true);
}
