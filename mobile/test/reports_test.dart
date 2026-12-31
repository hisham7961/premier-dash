/// The Reports Centre on the phone.
///
/// What is worth a test here: that the catalogue's own words survive the trip — including
/// the reason a report cannot be answered, which has to reach the reader rather than becoming
/// an empty table; that a record report's columns and a saved setup's stored configuration
/// read back as what they are; that the setup the phone would send carries the configuration
/// and no page number; and that the screen actually draws the catalogue, the figures and the
/// standing deliveries, in both languages.
///
/// The fixtures are the ones the web screenshot tool uses, read from the repository rather
/// than copied, so both clients are judged against identical figures.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/models/reports.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// Answers the Reports endpoints from the fixtures and records what was asked, so a test can
/// assert on the query the screen actually sent.
class _ReportsClient extends http.BaseClient {
  _ReportsClient({this.taxBasisNote, this.taxBasisNoteAr});

  /// The mixed-basis sentence the server puts on an executed report's `meta` when the
  /// presentation in force leaves some of the report's own figures net.
  final String? taxBasisNote;
  final String? taxBasisNoteAr;

  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/reports' => 'reports',
      '/reports/saved' => 'reports-saved',
      '/reports/schedules' => 'reports-schedules',
      _ when path.startsWith('/reports/') => 'report-${path.split('/').last.replaceAll('_', '-')}',
      _ => null,
    };

    if (name == null) {
      return _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, request);
    }

    final file = File('../tools/screens/fixtures/$name.json');

    var body = file.existsSync()
        ? jsonDecode(file.readAsStringSync()) as Map<String, dynamic>
        : jsonDecode(
            File('../tools/screens/fixtures/report-sales-by-product.json').readAsStringSync(),
          ) as Map<String, dynamic>;

    if (taxBasisNote != null || taxBasisNoteAr != null) {
      final meta = (body['meta'] as Map?)?.cast<String, dynamic>() ?? const {};
      body = {
        ...body,
        'meta': {
          ...meta,
          if (taxBasisNote != null) 'tax_basis_note': taxBasisNote,
          if (taxBasisNoteAr != null) 'tax_basis_note_ar': taxBasisNoteAr,
        },
      };
    }

    return _json(body, request);
  }

  http.StreamedResponse _json(Map<String, dynamic> body, http.BaseRequest request) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        200,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  group('the catalogue', () {
    List<ReportCategory> read(String fixture) => ((_fixture(fixture)['data'] as List))
        .whereType<Map>()
        .map((c) => ReportCategory.from(c.cast<String, dynamic>()))
        .toList();

    test('every report keeps both of its names and what it is for', () {
      final categories = read('reports');

      expect(categories, isNotEmpty);
      for (final category in categories) {
        expect(category.name(false), isNotEmpty);
        expect(category.name(true), isNot(category.name(false)));
        for (final report in category.reports) {
          expect(report.name(false), isNotEmpty);
          expect(report.name(true), isNotEmpty);
          expect(report.kind, anyOf('analysis', 'records'));
        }
      }
    });

    test('a report with no imported data carries its reason, not an empty table', () {
      final reports = [for (final c in read('reports-gap')) ...c.reports];
      final blocked = reports.where((r) => !r.available).toList();

      // The fixture was captured with the shipments table emptied inside a rolled-back
      // transaction, which is the only honest way to see this state.
      expect(blocked, isNotEmpty, reason: 'the gap fixture has no unavailable report');
      for (final report in blocked) {
        expect(report.why(false), isNotNull);
        expect(report.why(true), isNotNull);
        expect(report.why(true), isNot(report.why(false)));
      }
    });
  });

  group('an answer', () {
    // Parsing only — what `ReportAnswer` made of the envelope, not what a screen drew from it.
    // Named "keeps its declared columns" before, which read as coverage of the money column
    // reaching the handset; that is a widget test and it lives at the bottom of this file,
    // 'a record report shows the money it is about, not only its dates'.
    test('a record report parses its declared columns and rows out of the envelope', () {
      final answer = ReportAnswer.from(_fixture('report-receivables-ageing'));

      expect(answer.isRecords, isTrue);
      expect(answer.columns, isNotEmpty);
      expect(answer.rows, isNotEmpty);
      expect(answer.analysis, isNull);

      final balance = answer.columns.firstWhere((c) => c.type == 'money');
      expect(balance.isNumeric, isTrue);
      // The report mixes currencies and says which column holds each row's own.
      expect(balance.currencyFrom, isNotNull);
      // Digit for digit as the server rounded it: no parse, no double on the way to screen.
      expect(answer.rows.first[balance.id], isA<String>());
    });

    test('an analytical report is handed to the one renderer', () {
      final answer = ReportAnswer.from(_fixture('report-sales-by-product'));

      expect(answer.isRecords, isFalse);
      expect(answer.analysis, isNotNull);
      expect(answer.analysis!.rows, isNotEmpty);
      expect(answer.columns, isEmpty);
    });

    test('a report says how it was measured, in both languages', () {
      final answer = ReportAnswer.from(_fixture('report-receivables-ageing'));

      expect(answer.how(false), isNotNull);
      expect(answer.how(true), isNotNull);
      expect(answer.how(true), isNot(answer.how(false)));
    });

    test('a grouping whose values are codes is read as words, in either language', () {
      // The tax reports group by things the accounting system named, not the business:
      // `collected`, `zero_or_exempt`, `unknown`. The engine sends the words for exactly
      // those groupings, nested under the report's own meta, and the phone must read them
      // from there — a second copy of this vocabulary in Dart is a copy that drifts.
      final answer = ReportAnswer.from(_fixture('report-tax-summary'));
      final rows = answer.analysis!.rows;

      expect(answer.analysis!.conditions.dimensionValues, contains('tax_direction'));
      expect(rows.map((r) => r.labelFor(false)), contains('Collected from customers'));
      expect(rows.map((r) => r.labelFor(true)), contains('محصَّلة من العملاء'));
      // Never the raw code, in either language.
      expect(rows.map((r) => r.labelFor(false)), isNot(contains('collected')));
      expect(rows.map((r) => r.labelFor(true)), isNot(contains('collected')));
    });

    test('a grouping that carries a real name is left exactly as the server wrote it', () {
      final answer = ReportAnswer.from(_fixture('report-tax-by-rate'));

      // No vocabulary is sent for this one, and none is needed: the labels are tax names.
      expect(answer.analysis!.conditions.dimensionValues, isEmpty);
      expect(
        answer.analysis!.rows.first.labelFor(true),
        answer.analysis!.rows.first.labelFor(false),
      );
    });

    test('an unanswerable report is not an error and not a zero', () {
      final answer = ReportAnswer.from(_fixture('report-deliveries'));

      expect(answer.available, isFalse);
      expect(answer.why(false), isNotNull);
      expect(answer.why(true), isNotNull);
      expect(answer.rows, isEmpty);
    });
  });

  group('what is kept', () {
    test('a saved setup is configuration, never a query and never an answer', () {
      final setups = ((_fixture('reports-saved')['data'] as List))
          .whereType<Map>()
          .map((r) => SavedReportSetup.from(r.cast<String, dynamic>()))
          .toList();

      expect(setups, isNotEmpty);
      for (final setup in setups) {
        expect(setup.report, isNotEmpty);
        expect(setup.definition.containsKey('page'), isFalse);
        expect(setup.definition.containsKey('sql'), isFalse);
        expect(setup.definition['range'], isNotNull);
      }
    });

    test('a standing delivery carries its cadence and how the last attempt went', () {
      final rows = ((_fixture('reports-schedules')['data'] as List))
          .whereType<Map>()
          .map((r) => ReportScheduleRow.from(r.cast<String, dynamic>()))
          .toList();

      expect(rows, isNotEmpty);
      expect(rows.map((r) => r.cadence), everyElement(anyOf('daily', 'weekly', 'monthly')));
      // The fixture was captured after the delivery command actually ran, so one row is a
      // real outcome rather than an invented one.
      expect(rows.any((r) => r.lastStatus == 'delivered'), isTrue);
      // A schedule that has never run says so rather than claiming success.
      expect(rows.any((r) => r.lastStatus == null), isTrue);
      for (final row in rows) {
        expect(row.hour, inInclusiveRange(0, 23));
        if (row.cadence == 'monthly') expect(row.dayOfMonth, lessThanOrEqualTo(28));
      }
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _ReportsClient client;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _ReportsClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    /// Replaces the server with one that puts the mixed-basis sentence on the answer's meta.
    Future<void> disclosing({String? en, String? ar}) async {
      client = _ReportsClient(taxBasisNote: en, taxBasisNoteAr: ar);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, Widget screen, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 3000);
      tester.view.devicePixelRatio = 1;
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
          home: screen,
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('the screen prints the mixed-basis sentence the exported file prints', (
      tester,
    ) async {
      // Under "Including tax" a report like sales_by_customer serves a gross revenue column
      // beside an average order value, a gross profit and a margin percentage that are all
      // computed from net columns. Average order value times order count then does not
      // reconcile to the revenue in the same row. `ReportFile::notes()` has written this
      // sentence into the exported file since the Reports Centre shipped — "The file
      // outlives the screen, so it is the file that has to say so" — and the screen that
      // renders the tax switch said nothing at all.
      await disclosing(
        en:
            'Stays net of tax, having no gross basis: average order value, gross profit, '
            'margin percent.',
      );
      await open(tester, ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'));

      expect(
        find.textContaining('Stays net of tax, having no gross basis'),
        findsOneWidget,
        reason: 'the reader with a calculator is the reason this sentence exists',
      );
    });

    testWidgets('and prints the Arabic one to an Arabic reader', (tester) async {
      await disclosing(
        en: 'Stays net of tax: margin percent.',
        ar: 'تبقى بدون الضريبة: نسبة الهامش.',
      );
      await open(
        tester,
        ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'),
        locale: 'ar',
      );

      expect(find.textContaining('تبقى بدون الضريبة'), findsOneWidget);
      expect(find.textContaining('Stays net of tax'), findsNothing);
    });

    testWidgets('and says nothing when there is nothing mixed to say', (tester) async {
      // Excluding tax, every figure is on one side of it and the note would be noise.
      await open(tester, ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'));

      expect(find.textContaining('Stays net of tax'), findsNothing);
    });

    testWidgets('it opens on the catalogue and asks for nothing until told', (tester) async {
      await open(tester, ReportsScreen(auth: auth, filters: filters));

      expect(find.text('Reports Centre'), findsOneWidget);
      expect(find.text('Choose a report'), findsWidgets);
      expect(client.asked.any((u) => u.path.endsWith('/reports')), isTrue);
      expect(
        client.asked.any((u) => RegExp(r'/reports/[a-z_]+$').hasMatch(u.path)),
        isFalse,
        reason: 'no report should be run before one is chosen',
      );
    });

    testWidgets('a report that needs another permission stands on its own shelf, with what it takes', (
      tester,
    ) async {
      await open(tester, ReportsScreen(auth: auth, filters: filters));
      // Where there is no room for two columns, the shelves follow each other.
      tester.view.physicalSize = const Size(640, 3000);
      await tester.pumpAndSettle();
      // Every shelf is in sight and says how many stand on it. It opens where it is, and what is closed on it
      // stands at its foot.
      final finance = find.text('Finance');
      await tester.ensureVisible(finance);
      await tester.pumpAndSettle();
      await tester.tap(finance);
      await tester.pumpAndSettle();
      final closed = find.text('Needs a permission');
      await tester.ensureVisible(closed);
      await tester.pumpAndSettle();
      await tester.tap(closed);
      await tester.pumpAndSettle();

      // Four statements lack the same permission: each is named, and what opens them is said once.
      expect(closed, findsOneWidget);
      final shelf = (_fixture('reports')['data'] as List).cast<Map<String, dynamic>>().firstWhere(
        (one) => one['id'] == 'finance',
      );
      final names = [
        for (final group in shelf['closed'] as List)
          for (final one in (group as Map)['reports'] as List) '${(one as Map)['label']}',
      ];
      expect(names, hasLength(4));
      for (final name in names) {
        expect(find.textContaining(name), findsWidgets, reason: name);
      }
      expect(find.textContaining('Ask an owner to give it to you'), findsOneWidget);
      // Among the reports of finance, and before the shelf that follows them.
      final next = _fixture('reports')['data'] as List;
      final after =
          '${(next[next.indexWhere((one) => (one as Map)['id'] == 'finance') + 1] as Map)['label']}';
      expect(
        tester.getTopLeft(find.textContaining('Ask an owner to give it to you')).dy,
        lessThan(tester.getTopLeft(find.text(after)).dy),
      );
    });

    testWidgets('a report opened from a link runs under the reader\'s own filters', (tester) async {
      await open(tester, ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'));

      final run = client.asked.where((u) => u.path.endsWith('/reports/sales_by_product'));
      expect(run, isNotEmpty);
      expect(run.first.queryParameters['range'], 'last_30_days');
      expect(run.first.queryParameters['tax'], 'excluding');

      // The figures are drawn, with their names rather than their identifiers.
      expect(find.text('Revenue'), findsWidgets);
    });

    testWidgets('a record report is a list of rows, not a table scrolled sideways', (tester) async {
      await open(
        tester,
        ReportsScreen(auth: auth, filters: filters, opening: 'receivables_ageing'),
      );

      final answer = ReportAnswer.from(_fixture('report-receivables-ageing'));
      expect(find.text('${answer.rows.first[answer.columns.first.id]}'), findsWidgets);
    });

    testWidgets('a record report says what the words of its rows are, once over them', (
      tester,
    ) async {
      await open(
        tester,
        ReportsScreen(auth: auth, filters: filters, opening: 'receivables_ageing'),
      );

      final answer = ReportAnswer.from(_fixture('report-receivables-ageing'));
      final columns = HandsetColumns.of(answer.columns);
      final words = [
        for (final one in columns.shown)
          if (one.type == 'text' || one.type == 'dimension') one.name(false),
      ];
      expect(words, isNotEmpty);
      final over = find.byWidgetPredicate(
        (one) =>
            one is Text &&
            [columns.lead!.name(false), ...words].every((name) => '${one.data}'.contains(name)),
      );
      expect(over, findsOneWidget);
    });

    testWidgets('a record report shows the money it is about, not only its dates', (tester) async {
      // This is the assertion the test above does not make. It checks the lead column, which
      // is a document number, so it passed in full while the phone drew customer, date, due
      // date and days overdue and dropped the balance the report exists to state. The server
      // sent the figure; the screen chose its columns by position and never drew it.
      await open(
        tester,
        ReportsScreen(auth: auth, filters: filters, opening: 'receivables_ageing'),
      );

      final answer = ReportAnswer.from(_fixture('report-receivables-ageing'));
      final balance = answer.columns.firstWhere((c) => c.type == 'money');
      final shown = HandsetColumns.of(answer.columns);

      expect(
        shown.shown.map((c) => c.id),
        contains(balance.id),
        reason: 'the money column must be given one of the four slots',
      );

      // The column's name is on screen, and so is the first row's amount.
      expect(find.text(balance.name(false)), findsWidgets);
      expect(
        find.textContaining('28,473.122'),
        findsWidgets,
        reason: 'the amount itself must be drawn, not merely fetched',
      );

      // And the currency column is not spending a slot of its own beside it.
      expect(shown.shown.map((c) => c.id), isNot(contains('currency')));
    });

    testWidgets('the sheet that keeps a setup opens and can be used', (tester) async {
      // It could not, before: the app's filled buttons are full-width by theme, and a
      // full-width button beside another in a Row is asked to lay out at infinite width,
      // which throws. The sheet is the only way to save a setup, so this is the whole
      // feature rather than a detail of it.
      await open(tester, ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'));

      await tester.tap(find.byTooltip('Save setup'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text('Keep this setup'), findsOneWidget);
      expect(find.text('Save'), findsOneWidget);
      expect(find.byTooltip('Close'), findsOneWidget);
    });

    testWidgets('the Centre reads in Arabic too', (tester) async {
      await open(
        tester,
        ReportsScreen(auth: auth, filters: filters),
        locale: 'ar',
      );

      expect(find.text('مركز التقارير'), findsOneWidget);
      expect(find.text('اختر تقريراً'), findsWidgets);
    });
  });
}
