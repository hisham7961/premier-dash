/// Data quality, as the phone reads it — V3 §30, on the surface §46 asks for it on.
///
/// The screen's whole risk is reassurance it has not earned, so these tests are about the four
/// ways a quality screen lies:
///
///   * It prints a percentage. §30 forbids one and the engine publishes none, so a handset that
///     invented one from `counts` would be the only place in the product with a quality score.
///   * It draws an unknown check as a healthy one. The four groups are the module's whole
///     point, and the count that matters most — "could not be evaluated" — is the one easiest
///     to drop.
///   * It draws nothing, or a nought, over an answer that never arrived. A nought where no
///     check ran reads as a clean mirror.
///   * It shows a reader a company they hold nothing in. The scope is the server's, resolved
///     from the reader's own grants, and the screen has to send the company filter rather than
///     quietly ask for everything.
///
/// The four states §8 of the house standard asks to be seen — loading, empty, populated and
/// error — are each opened here, because a state nobody has rendered is a state nobody knows
/// the shape of.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, ChoiceRow, Shape;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
import 'package:premier_dashboard/ui/screens/data_quality_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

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

/// Answers the report from the captured fixture, or from whatever a test hands it instead.
class _QualityClient extends http.BaseClient {
  _QualityClient({this.report, this.status = 200, this.held});

  /// A report other than the captured one — an empty group, a payload with no methodology.
  final Map<String, dynamic>? report;

  /// The status the report comes back with. 500 is how the error state is reached.
  final int status;

  /// Held open until a test completes it, which is how the loading state is reached.
  final Completer<void>? held;

  /// Every URL asked for, so a test can read what the screen sent rather than trust it.
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (path == '/admin/data-quality/again') {
      return _reply(request, {'data': <String, dynamic>{}}, status: 202);
    }

    if (path == '/admin/data-quality') {
      if (held case final gate?) await gate.future;
      return _reply(request, report ?? _fixture('data-quality'), status: status);
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      _ => null,
    };

    return _reply(
      request,
      name == null ? {'data': <dynamic>[], 'meta': <String, dynamic>{}} : _fixture(name),
    );
  }

  http.StreamedResponse _reply(
    http.BaseRequest request,
    Map<String, dynamic> body, {
    int status = 200,
  }) => http.StreamedResponse(
    Stream.value(utf8.encode(jsonEncode(body))),
    status,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

/// The captured report with every group emptied and every count set to nought — the mirror a
/// platform with nothing wrong with it would report.
Map<String, dynamic> _allClear() {
  final body = _fixture('data-quality');
  final data = Map<String, dynamic>.from(body['data'] as Map);
  final method = Map<String, dynamic>.from(data['methodology'] as Map);

  return {
    'data': {
      ...data,
      'counts': {'confirmed': 0, 'warnings': 0, 'unknowns': 0, 'healthy': 24},
      'severities': {'critical': 0, 'high': 0, 'medium': 0, 'low': 0, 'none': 0},
      'confirmed': <dynamic>[],
      'warnings': <dynamic>[],
      'unknowns': <dynamic>[],
      'methodology': {
        ...method,
        'conditions_unknown': 0,
        'unknown_coverage': {
          'en': 'Every condition could be evaluated.',
          'ar': 'أمكن تقييم كل حالة.',
        },
      },
    },
    'meta': Map<String, dynamic>.from(body['meta'] as Map),
  };
}

/// The captured report cut down to one confirmed finding carrying exactly the evidence a test
/// hands it.
///
/// Evidence keys are the server's; the LABEL beside each one is this app's own choice, which is
/// the whole reason an untranslated key shows up as an English word in an Arabic row rather than
/// as something the server sent.
Map<String, dynamic> _withEvidence(Map<String, dynamic> evidence) {
  final body = _fixture('data-quality');
  final data = Map<String, dynamic>.from(body['data'] as Map);
  final first = Map<String, dynamic>.from((data['confirmed'] as List).first as Map);

  return {
    'data': {
      ...data,
      'counts': {'confirmed': 1, 'warnings': 0, 'unknowns': 0, 'healthy': 23},
      'confirmed': [
        {...first, 'evidence': evidence},
      ],
      'warnings': <dynamic>[],
      'unknowns': <dynamic>[],
    },
    'meta': Map<String, dynamic>.from(body['meta'] as Map),
  };
}

/// Every array key the quality checks write, read out of the server's own source.
///
/// Deliberately wider than "evidence key": it is every key those files write bar the `en` and
/// `ar` of a translated sentence. That over-counts — a key nested inside a sample row is
/// rendered as a count and never as a label, and nor is the arm of a `match` — and over-counting
/// is the only safe direction, because what this guards against is a key reaching an Arabic row
/// with no Arabic name. Telling the two apart would mean parsing PHP here, which is a second
/// implementation of the engine in a test file.
Set<String> _engineEvidenceKeys() {
  final keys = <String>{};
  final key = RegExp(r"'([a-z0-9_]+)'\s*=>");

  for (final file in Directory('../backend/app/Domain/Quality/Checks').listSync()) {
    if (file is! File || !file.path.endsWith('.php')) continue;
    keys.addAll(key.allMatches(file.readAsStringSync()).map((m) => m.group(1)!));
  }

  // The one finding the engine writes outside a check: the check itself threw.
  final centre = File('../backend/app/Domain/Quality/QualityCenter.php').readAsStringSync();
  for (final evidence in RegExp(r'evidence:\s*\[([^\]]*)\]').allMatches(centre)) {
    keys.addAll(key.allMatches(evidence.group(1)!).map((m) => m.group(1)!));
  }

  // `en` and `ar` are the bilingual pair every sentence is written in, not evidence.
  //
  // And neither is a check's own plumbing. This scrape is deliberately broad — it takes every
  // `'key' =>` in the file rather than trying to recognise an evidence array — which means it
  // also catches the keys of arrays a check passes between its own methods. Those never reach
  // a payload, so demanding a name for one would put a word in this dictionary for something
  // no reader can ever see, which is its own small untruth. Each entry below was checked
  // against the source: all six occur only inside `MissingCurrencyRates`' internal
  // `$refused` rows (`book`, `reporting`, `company_id`, `total_months`) or in the
  // `['findings' => …, 'examined' => …]` each leg returns to the method that called it. The
  // evidence those findings actually carry — `base_currency`, `reporting_currency`,
  // `months_checked`, `months_without_a_rate`, `leg`, `first_month`, `last_month`,
  // `further_pairs`, `document_months_checked`, `book_to_reporting_pairs_checked` — is named
  // in both tables and is still required here.
  //
  // `tax`, `place`, `when`, `because`, `first`, `second`, `count` and `most` are the words `TaxInAgreement`
  // fills a sentence in with before it leaves the server. Its evidence is named and required too.
  // `kind`, `id` and `name` are the rows a check hands to `Finding::naming()`: whom its examples call by
  // name, so that a model is given a reference. They stay on the server and are no evidence.
  return keys..removeAll(const [
    'kind',
    'id',
    'name',
    'en',
    'ar',
    'book',
    'reporting',
    'company_id',
    'total_months',
    'findings',
    'examined',
    'tax',
    'place',
    'when',
    'because',
    'first',
    'second',
    'count',
    'most',
  ]);
}

/// Answers `/auth/me` with the recorded owner, minus whichever permissions a test takes away.
class _ShellClient extends http.BaseClient {
  _ShellClient({this.without = const []});

  final List<String> without;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    Map<String, dynamic> body;
    if (path == '/auth/me') {
      body = _fixture('me');
      final user = (body['user'] as Map).cast<String, dynamic>();
      user['permissions'] = [
        for (final permission in (user['permissions'] as List).cast<String>())
          if (!without.contains(permission)) permission,
      ];
      body = {...body, 'user': user};
    } else {
      final name = switch (path) {
        '/companies' => 'companies',
        '/dashboard' => 'dashboard',
        _ => null,
      };
      body = name == null ? {'data': <dynamic>[], 'meta': <String, dynamic>{}} : _fixture(name);
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// Answers a dashboard built entirely of panel widgets, one per source `WidgetKind::catalogue()`
/// declares, so that every panel's route to its own screen is exercised at once.
class _PanelDashboardClient extends http.BaseClient {
  /// Every panel kind the server's registry holds, with the `source` it sends for it. A panel
  /// goes where the SOURCE says, never where a stored layout asks, so this is the only input
  /// that decides where the button leads.
  /// The third member is the heading the recorded catalogue gives that kind, which is what
  /// the open button is labelled with.
  static const panels = [
    ('financial_summary', 'finance', 'Financial summary'),
    ('subscription_metrics', 'subscriptions.movement', 'Subscriptions'),
    ('forecast', 'analytics.forecast', 'Forecast'),
    ('cash_flow_forecast', 'cash-flow.statement', 'Cash flow'),
    ('abc_analysis', 'analytics.abc', 'ABC analysis'),
    ('smart_reorder', 'analytics.reorder', 'Reorder'),
    ('data_quality', 'admin.data-quality', 'Data quality'),
    ('insights', 'insights', 'What needs you'),
    ('expense_analysis', 'finance.expenses', 'Expenses'),
    ('target_achievement', 'targets', 'Targets'),
    // Added after the catalogue these tests fetch was recorded, so its own name stands for it.
    ('legal_standing', 'legal.control-tower', 'legal_standing'),
  ];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    Map<String, dynamic> body;
    if (path == '/dashboards/1/render') {
      final render = _fixture('dashboard-render');
      final data = Map<String, dynamic>.from(render['data'] as Map);
      body = {
        'data': {
          ...data,
          'widgets': [
            for (final (index, (kind, source, _)) in panels.indexed)
              {
                'id': 'w$index',
                'kind': kind,
                'title': null,
                'title_ar': null,
                'width': 2,
                'height': 1,
                'state': 'panel',
                'source': source,
                'range': {'start': '2026-09-20', 'end': '2026-12-18'},
              },
          ],
        },
        'meta': Map<String, dynamic>.from(render['meta'] as Map),
      };
    } else {
      final name = switch (path) {
        '/auth/me' => 'me',
        '/companies' => 'companies',
        '/dashboards' => 'dashboards',
        '/dashboards/catalogue' => 'dashboard-catalogue',
        _ => null,
      };
      body = name == null ? {'data': <dynamic>[], 'meta': <String, dynamic>{}} : _fixture(name);
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// A number as the screen writes it inside a sentence: wrapped in a first-strong isolate, so a
/// minus sign or a slash cannot jump to the wrong end of an Arabic line. The production code
/// does this through `isolated()`; a test that searched for the bare digits would never match,
/// and dropping the isolate to make it match would be removing the thing worth having.
String _n(String digits) => '\u2068$digits\u2069';

void main() {
  // Real glyphs: the runner's fallback font is fixed-width boxes, which both invents overflows
  // nobody would see and hides the ones a reader would.
  setUpAll(loadTestFonts);

  late AuthController auth;
  late FiltersController filters;

  Future<_QualityClient> open(
    WidgetTester tester, {
    Map<String, dynamic>? report,
    int status = 200,
    Completer<void>? held,
    String locale = 'en',
    Set<int> companies = const {},
    bool settle = true,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    final client = _QualityClient(report: report, status: status, held: held);
    auth = AuthController(store: _FakeStore(), httpClient: client);
    filters = FiltersController();
    if (companies.isNotEmpty) filters.setCompanies({...companies});
    await auth.bootstrap(biometricRequired: false);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: DataQualityScreen(auth: auth, filters: filters),
      ),
    );

    if (settle) {
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    } else {
      await tester.pump();
    }

    return client;
  }

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  /// The footnote card sits at the foot of the list, under every finding, which is where a
  /// reader who went looking for a score arrives. A `ListView` does not build what is off
  /// screen, so it has to be scrolled to rather than asserted on blind.
  Future<void> scrollTo(WidgetTester tester, Finder target) =>
      tester.scrollUntilVisible(target, 240, scrollable: find.byType(Scrollable).first);

  group('while it is waiting', () {
    testWidgets('shows the shape of what is coming, not a spinner over a blank page', (
      tester,
    ) async {
      final held = Completer<void>();
      await open(tester, held: held, settle: false);
      await tester.pump(const Duration(milliseconds: 120));

      // MOB-10's rule: a skeleton in the shape of a panel over rows.
      expect(find.byType(Shape), findsWidgets);
      expect(find.byType(CircularProgressIndicator), findsNothing);

      // And nothing that could be read as an answer.
      expect(find.text('Conditions needing attention'), findsNothing);

      held.complete();
      await settle(tester);
      expect(find.text('Conditions needing attention'), findsOneWidget);
      expect(find.byType(Shape), findsNothing);

      // And the answer says when it arrived, on the business clock the verification dates
      // beside it are written in, not on whichever clock the handset is carrying.
      final at = Formats.toBusiness(DateTime.now().toUtc());
      final stamp = '${at.hour.toString().padLeft(2, '0')}:${at.minute.toString().padLeft(2, '0')}';
      expect(find.text('Refreshed \u2068$stamp\u2069'), findsOneWidget);
    });
  });

  group('with findings', () {
    testWidgets('leads with a count of conditions needing attention, and no score', (tester) async {
      await open(tester);

      expect(find.text('Conditions needing attention'), findsOneWidget);
      // The five confirmed faults in the captured report.
      expect(find.text('5'), findsWidgets);
      expect(find.text('${_n('24')} of ${_n('24')} conditions ran'), findsOneWidget);

      // §30 forbids a quality percentage and the engine publishes none. A handset that
      // derived one from the counts would be the only place in the product carrying a score.
      expect(find.textContaining('%'), findsNothing);

      await scrollTo(tester, find.text('Why there is no quality score'));
      expect(
        find.text('Why there is no quality score'),
        findsOneWidget,
        reason: 'the refusal is printed in words, not left as an absence to notice',
      );
      await tester.ensureVisible(find.text('Why there is no quality score'));
      await tester.pump();
      await tester.tap(find.text('Why there is no quality score'));
      await settle(tester);
      expect(find.textContaining('No quality percentage is published'), findsOneWidget);
    });

    testWidgets('says how many conditions could not be evaluated at all', (tester) async {
      await open(tester);

      // Never folded into healthy, and said in a sentence rather than left for a reader to
      // work out from two numbers.
      expect(find.textContaining('reported as unknown, never as healthy'), findsOneWidget);
    });

    testWidgets('the severity chips say what they are counted over', (tester) async {
      await open(tester);

      // 2 critical + 1 high + 6 medium + 12 low is 21 — the confirmed findings AND the
      // warnings — printed directly under a headline of 5. Unlabelled, as the web prints
      // them, the chips read as a breakdown of that 5, which is a smaller claim than the one
      // being made.
      expect(find.text('By severity, across confirmed and warnings'), findsOneWidget);
      expect(find.text('Critical ${_n('2')}'), findsOneWidget);
      expect(find.text('Low ${_n('12')}'), findsOneWidget);
      // Over the rows the grade is said once, with how many of them have it.
      expect(find.text('Critical ${_n('1')}'), findsOneWidget);
    });

    testWidgets('each row carries its severity and what is wrong, without being opened', (
      tester,
    ) async {
      await open(tester);

      // The two facts §7 asks to be visible on the face of a row.
      expect(find.text('Critical'), findsWidgets);
      expect(
        find.textContaining('inventory_balances holds 2 records with no currency at all'),
        findsOneWidget,
      );

      // What to do about the gravest stands with it; the paragraph and the evidence are behind the one tap.
      expect(find.text('What to do about it'), findsOneWidget);
      expect(find.textContaining('An amount with no currency is not a sum of money'), findsNothing);
      expect(find.text('Table'), findsNothing);
    });

    testWidgets('opens one finding to its detail, evidence and remediation', (tester) async {
      await open(tester);

      await tester.ensureVisible(find.text('Read it in full'));
      await tester.pump();
      await tester.tap(find.text('Read it in full'));
      await settle(tester);

      expect(
        find.textContaining('An amount with no currency is not a sum of money'),
        findsOneWidget,
      );
      expect(find.text('What to do about it'), findsOneWidget);
      // The evidence, by the names this product gives those keys.
      expect(find.text('Table'), findsWidgets);
      expect(find.text('Records'), findsWidgets);
      // And the figures the condition makes wrong, §29's names where there is one.
      expect(find.text('Affects'), findsOneWidget);
      expect(find.textContaining('Cost of sales (orders)'), findsWidgets);
    });

    testWidgets('names the figures it spoils as every other page does, and never by an id', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      data['confirmed'] = [
        {
          ...(data['confirmed'] as List).first as Map<String, dynamic>,
          'affected_metrics': ['revenue', 'of_an_older_release'],
          'affected_figures': [
            {'key': 'revenue', 'name': 'Revenue (orders)', 'name_ar': 'الإيراد (حسب أوامر البيع)'},
          ],
        },
      ];
      await open(tester, locale: 'ar', report: report);
      await tester.ensureVisible(find.text('اقرأها كاملة'));
      await tester.pump();
      await tester.tap(find.text('اقرأها كاملة'));
      await settle(tester);

      // Among the figures that are spoilt, and with the finding itself.
      expect(find.text('الإيراد (حسب أوامر البيع)'), findsNWidgets(2));
      expect(find.text('revenue'), findsNothing);
      expect(find.text('of_an_older_release'), findsNothing);
    });

    testWidgets('names the companies and connections it was evaluated against', (tester) async {
      await open(tester);

      // The server resolved this set from the reader's own grants, so it names nothing they
      // hold nothing in — and a reader comparing two companies' figures needs to know which
      // companies these conditions were evaluated over.
      expect(find.textContaining('Cedarline Medical Supplies'), findsWidgets);
      expect(find.text('Connections'), findsOneWidget);
      expect(find.text('Primary'), findsWidgets);
    });

    testWidgets('says as of when every record was gone through, and has it done again', (
      tester,
    ) async {
      final body = _fixture('data-quality');
      final worked = <String, dynamic>{
        'at': '2026-06-20T08:00:00+00:00',
        'changed_since': true,
        'being_worked_out': false,
      };
      (body['data'] as Map<String, dynamic>)['worked_out'] = worked;
      final client = await open(tester, report: body);

      expect(find.textContaining('Checks that go through every record: as of'), findsOneWidget);
      expect(find.textContaining('Records have changed since then.'), findsOneWidget);

      worked['being_worked_out'] = true;
      await tester.ensureVisible(find.text('Check again now'));
      await tester.pump();
      await tester.tap(find.text('Check again now'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 200));
      expect(client.asked.where((url) => url.path.endsWith('/data-quality/again')), hasLength(1));
      expect(find.textContaining('Being checked now.'), findsOneWidget);
      expect(tester.widget<Act>(find.widgetWithText(Act, 'Check again now')).onPressed, isNull);

      worked['being_worked_out'] = false;
      worked['changed_since'] = false;
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(find.textContaining('Being checked now.'), findsNothing);
    });

    testWidgets('sends the company filter, so the findings are scoped to it', (tester) async {
      final client = await open(tester, companies: {4, 2});

      final report = client.asked.firstWhere((uri) => uri.path.endsWith('/admin/data-quality'));

      // `companies[]`, which is what ResolveCompanyContext reads. Asking for everything and
      // filtering on the phone would both leak and lie.
      expect(report.queryParametersAll['companies[]'], ['2', '4']);
    });
  });

  /// One of the four heaps, as it is heard.
  Future<void> heap(WidgetTester tester, String says) async {
    final found = find.bySemanticsLabel(says);
    await tester.ensureVisible(found);
    await tester.pump();
    await tester.tap(found);
    await settle(tester);
  }

  /// One of the sheet of grades.
  Future<void> grade(WidgetTester tester, String says) async {
    await tester.ensureVisible(find.text('Any severity'));
    await tester.pump();
    await tester.tap(find.text('Any severity'));
    await settle(tester);
    await tester.tap(find.widgetWithText(ChoiceRow, says));
    await settle(tester);
  }

  group('what the list is narrowed by', () {
    testWidgets('moves between the four groups and keeps them apart', (tester) async {
      await open(tester);

      // Every group is in sight with its own count, including the one that is a question
      // nothing could answer.
      for (final says in ['Confirmed: 5', 'Unknown: 2', 'Healthy: 15']) {
        expect(find.bySemanticsLabel(says), findsOneWidget, reason: says);
      }

      await heap(tester, 'Unknown: 2');
      expect(
        find.textContaining('Synchronisation completeness could not be checked'),
        findsOneWidget,
      );
      // And the confirmed faults are gone with the group they belong to: the four states are
      // four claims, never one list. What is left of them is the gravest, over the list.
      expect(find.textContaining('holds 2 records with no currency at all'), findsOneWidget);
      expect(find.text('High ${_n('1')}'), findsOneWidget, reason: 'over which both are counted');
    });

    testWidgets('narrows by severity without asking the server again', (tester) async {
      final client = await open(tester);
      final before = client.asked.where((uri) => uri.path.endsWith('/admin/data-quality')).length;

      await grade(tester, 'Critical');

      // Two of the five confirmed findings are critical: both numbers stay in sight, so
      // a filtered list is never read as the whole of it.
      expect(find.bySemanticsLabel('Confirmed: 5'), findsOneWidget);
      expect(
        find.text('Critical ${_n('2')}'),
        findsNWidgets(2),
        reason: 'over the rows, and among all that were graded',
      );
      expect(
        client.asked.where((uri) => uri.path.endsWith('/admin/data-quality')).length,
        before,
        reason: 'the whole report is already on the phone; a severity is not a new question',
      );
    });

    testWidgets('offers no severity for a group that carries none, and lets go of the chosen', (
      tester,
    ) async {
      await open(tester);
      await grade(tester, 'Critical');
      await heap(tester, 'Unknown: 2');

      expect(find.text('Any severity'), findsNothing);
      expect(
        find.textContaining('Synchronisation completeness could not be checked'),
        findsOneWidget,
        reason: 'a severity would have emptied the group',
      );

      await heap(tester, 'Confirmed: 5');
      expect(find.text('Any severity'), findsOneWidget);
    });

    testWidgets('leaves only what spoils the figure that is pressed, and lets go of it again', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      Map<String, dynamic> spoiling(String title, String key, String name) => {
        ...first,
        'check': title,
        'title': {'en': title, 'ar': title},
        'affected_figures': [
          {'key': key, 'name': name, 'name_ar': name},
        ],
      };
      data['confirmed'] = [
        spoiling('The gravest', 'revenue', 'Revenue (orders)'),
        spoiling('The second', 'stock', 'Stock on hand'),
        spoiling('The third', 'revenue', 'Revenue (orders)'),
      ];
      await open(tester, report: report);
      expect(find.text('spoil 2 figures'), findsOneWidget);
      expect(find.text('The gravest'), findsOneWidget, reason: 'it is not said twice');

      await tester.tap(find.text('Stock on hand'));
      await settle(tester);
      expect(find.text('The second'), findsOneWidget);
      expect(find.text('The third'), findsNothing);

      await tester.ensureVisible(find.bySemanticsLabel(RegExp('^Stock on hand: ')));
      await tester.pump();
      await tester.tap(find.bySemanticsLabel(RegExp('^Stock on hand: ')));
      await settle(tester);
      expect(find.text('The third'), findsOneWidget);
    });

    testWidgets('one cause found many times is one row that says of how many, each by its name', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      Map<String, dynamic> behind(String name) => {
        ...first,
        'check': 'stale_records',
        'title': {'en': '$name: behind, last read 11 hours ago', 'ar': '$name: متأخرة'},
        'detail': {'en': '$name is read every 10 minutes.', 'ar': name},
      };
      data['confirmed'] = [
        first,
        for (final name in ['Orders', 'Invoices', 'Payments']) behind(name),
      ];
      await open(tester, report: report);

      final row = find.textContaining('sets of data: behind, last read 11 hours ago');
      expect(row, findsOneWidget);
      expect(find.text('Invoices'), findsNothing);
      await tester.ensureVisible(row);
      await tester.pump();
      await tester.tap(row);
      await settle(tester);
      for (final name in ['Orders', 'Invoices', 'Payments']) {
        expect(find.text(name), findsOneWidget);
      }
      await tester.ensureVisible(find.text('Invoices'));
      await tester.pump();
      await tester.tap(find.text('Invoices'));
      await settle(tester);
      expect(find.text('Invoices is read every 10 minutes.'), findsOneWidget);
    });

    testWidgets('each of several under one row keeps the figures it alone spoils', (tester) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      Map<String, dynamic> without(String name) => {
        ...first,
        'check': 'missing_models',
        'title': {'en': '$name: not installed', 'ar': '$name: غير مثبت'},
        'affected_figures': [
          {'key': name, 'name': 'Figure of $name', 'name_ar': name},
        ],
      };
      data['confirmed'] = [
        {...first, 'affected_figures': <Object>[]},
        for (final name in ['Orders', 'Invoices', 'Payments']) without(name),
      ];
      await open(tester, report: report);

      for (final name in ['Orders', 'Invoices', 'Payments']) {
        expect(find.text('Figure of $name'), findsOneWidget, reason: 'the page opens on it');
      }
      final row = find.textContaining(': not installed');
      await tester.ensureVisible(row);
      await tester.pump();
      await tester.tap(row);
      await settle(tester);
      await tester.ensureVisible(find.text('Invoices'));
      await tester.pump();
      await tester.tap(find.text('Invoices'));
      await settle(tester);
      expect(find.text('Affects'), findsOneWidget);
      expect(find.text('Figure of Invoices'), findsNWidgets(2));
    });

    testWidgets('where several accounts were gone through each finding says whose it is', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      data['scope'] = {
        'companies': [
          {'id': 1, 'name': 'North'},
          {'id': 2, 'name': 'South'},
        ],
        'connections': [
          {'id': 1, 'name': 'Primary'},
        ],
      };
      data['confirmed'] = [
        {...first, 'company': 'North'},
        {
          ...first,
          'company': 'South',
          'title': {'en': 'Another thing', 'ar': 'شيء آخر'},
        },
      ];
      await open(tester, report: report);

      for (final name in ['North', 'South']) {
        expect(find.textContaining(', $name, Primary'), findsOneWidget, reason: name);
      }
    });

    testWidgets('as many as one row joins are reached under it, each by its own press', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      data['confirmed'] = [
        first,
        for (var n = 1; n <= 32; n++)
          {
            ...first,
            'check': 'stale_records',
            'title': {'en': 'Set $n: behind', 'ar': 'Set $n: behind'},
            'detail': {'en': 'Set $n is read every 10 minutes.', 'ar': '$n'},
          },
      ];
      await open(tester, report: report);

      final row = find.textContaining('sets of data: behind');
      await tester.ensureVisible(row);
      await tester.pump();
      await tester.tap(row);
      await settle(tester);
      for (var n = 1; n <= 32; n++) {
        final one = find.text('Set $n');
        await tester.ensureVisible(one);
        await tester.pump();
        await tester.tap(one);
        await settle(tester);
        expect(find.text('Set $n is read every 10 minutes.'), findsOneWidget);
      }
    });

    testWidgets('the gravest of several leads to no page where each has a page of its own', (
      tester,
    ) async {
      final report = _withEvidence(const {});
      final data = report['data'] as Map<String, dynamic>;
      final first = (data['confirmed'] as List).first as Map<String, dynamic>;
      data['confirmed'] = [
        for (final n in [1, 2, 3])
          {
            ...first,
            'check': 'legal_readiness',
            'title': {'en': 'Company $n: facts are missing', 'ar': '$n: ينقص'},
            'link': '/legal/entities/$n',
          },
      ];
      await open(tester, report: report);
      expect(find.text('Open the page it is put right on'), findsNothing);

      await tester.tap(find.text('Read it in full'));
      await settle(tester);
      await tester.ensureVisible(find.text('Company 2'));
      await tester.pump();
      await tester.tap(find.text('Company 2'));
      await settle(tester);
      expect(find.text('Open the page it is put right on'), findsOneWidget);
    });
  });

  group('with nothing to report', () {
    testWidgets('says the checks ran and found nothing, rather than showing a blank', (
      tester,
    ) async {
      await open(tester, report: _allClear());

      expect(find.text('No fault confirmed'), findsOneWidget);
      expect(
        find.textContaining('Every condition that could be evaluated was evaluated'),
        findsOneWidget,
      );
      // The headline is still a measurement: nought faults out of twenty-four conditions
      // actually evaluated.
      expect(find.text('${_n('24')} of ${_n('24')} conditions ran'), findsOneWidget);
    });

    testWidgets('a report with no checks in it is not a clean mirror', (tester) async {
      // An answer carrying no methodology is one where nothing was evaluated. "0 of 0
      // conditions ran" over it would claim the mirror was checked and found clean.
      await open(tester, report: {'data': <String, dynamic>{}, 'meta': <String, dynamic>{}});

      expect(find.text('No conditions were evaluated'), findsOneWidget);
      expect(
        find.textContaining('nothing is known about the mirror — not that it is clean'),
        findsOneWidget,
      );
      expect(find.text('Conditions needing attention'), findsNothing);
    });
  });

  group('when the report cannot be read', () {
    testWidgets('says so and offers to ask again, rather than drawing a nought', (tester) async {
      await open(tester, status: 500);

      expect(find.byType(StateBlock), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
      expect(
        find.text('Conditions needing attention'),
        findsNothing,
        reason: 'a failed read must not be drawn as a mirror with nothing wrong with it',
      );
    });

    testWidgets('a reader without the permission is told, not shown an empty screen', (
      tester,
    ) async {
      await open(tester, status: 403);

      expect(find.byType(StateBlock), findsOneWidget);
      // Forbidden is not retryable: pressing a button that will refuse again teaches a reader
      // the product is broken rather than that this part of it is not theirs.
      expect(find.text('Try again'), findsNothing);
    });
  });

  group('reached from the shell', () {
    /// The sheet's own list: the tab behind it is still mounted, and carries words of its own.
    Finder inSheet(String text) =>
        find.descendant(of: find.byType(DraggableScrollableSheet), matching: find.text(text));

    Finder sheetList() => find
        .descendant(of: find.byType(DraggableScrollableSheet), matching: find.byType(Scrollable))
        .first;

    Future<void> openMore(WidgetTester tester, {List<String> without = const []}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      tester.view.physicalSize = const Size(390, 1200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      auth = AuthController(
        store: _FakeStore(),
        httpClient: _ShellClient(without: without),
      );
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);

      await tester.pumpWidget(
        MaterialApp(
          theme: withTestFont(AppTheme.light()),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: ShellScreen(auth: auth, filters: filters, settings: SettingsController()),
        ),
      );
      await settle(tester);

      await tester.tap(find.byIcon(Signs.more));
      await settle(tester);
    }

    testWidgets('is a destination of its own under Tools', (tester) async {
      await openMore(tester);

      await tester.scrollUntilVisible(
        inSheet('Data quality'),
        120,
        scrollable: sheetList(),
        maxScrolls: 40,
      );
      expect(inSheet('Data quality'), findsOneWidget);
    });

    testWidgets('is absent for a reader the server would refuse', (tester) async {
      // `admin.view_sync_health` is what the server gates `GET /admin/data-quality` on, and
      // what the web router gates the page on. An entry offered on anything else would either
      // hide a screen from someone allowed to open it or offer a 403 to someone who is not.
      await openMore(tester, without: ['admin.view_sync_health']);

      // The sheet is a lazily built list, so WHERE the absence is asserted is the whole test.
      // Asserted before a scroll, `findsNothing` passes on an entry with no permission on it at
      // all — the row is simply not in the tree yet — which is a test that cannot fail. Data
      // quality sits between "How figures work" and "Settings" in the Tools group, so the sheet
      // is scrolled to each neighbour in turn and the absence is asserted with the place the row
      // would occupy on screen and built.
      await tester.scrollUntilVisible(
        inSheet('How figures work'),
        120,
        scrollable: sheetList(),
        maxScrolls: 40,
      );
      // What the role may still open is untouched.
      expect(inSheet('How figures work'), findsOneWidget);

      await tester.scrollUntilVisible(
        inSheet('Settings'),
        120,
        scrollable: sheetList(),
        maxScrolls: 40,
      );
      expect(inSheet('Settings'), findsOneWidget, reason: 'the row after Data quality is built');
      expect(inSheet('Data quality'), findsNothing);
    });
  });

  group('reached from a dashboard panel', () {
    /// `dashboards_screen.dart` mapped five of the ten panel sources — in four arms, because
    /// `finance` and `finance.expenses` share one — and was written when that was all there
    /// was. Subscriptions, Cash flow, Concentration and Reorder were each built later in this
    /// branch, and Data quality with the change this file came with; nobody re-read the
    /// mapping, so five of the ten panels told a reader their screen was on the web when it
    /// was on the phone they were holding.
    ///
    /// What this group proves is that each of the sources in [_PanelDashboardClient.panels]
    /// reaches a screen. It does NOT prove the list is the registry's: `panels` is copied by
    /// hand from `backend/app/Domain/Dashboards/WidgetKind.php`, and the recorded
    /// `dashboard-catalogue` fixture these tests fetch carries no `source` key at all, so an
    /// source added to the registry would leave this file green. The half that reads
    /// the registry is `backend/tests/Feature/Dashboards/PanelParityTest.php`, which reads
    /// `_panelScreen()` as text and fails when a panel source is not mapped there.
    Future<void> openDashboard(WidgetTester tester) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      tester.view.physicalSize = const Size(1170, 2532);
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);

      auth = AuthController(store: _FakeStore(), httpClient: _PanelDashboardClient());
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);

      await tester.pumpWidget(
        MaterialApp(
          theme: withTestFont(AppTheme.light()),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: DashboardsScreen(auth: auth, filters: filters),
        ),
      );
      await settle(tester);
    }

    testWidgets('every panel source the registry declares has a screen on the phone', (
      tester,
    ) async {
      await openDashboard(tester);

      // A panel's tile has either the round button in its corner that leads to its screen, named for
      // whoever hears the page, or the sentence saying it has none, so asking for the button by name is
      // asking which of the two it drew.
      for (final (_, source, heading) in _PanelDashboardClient.panels) {
        await scrollTo(tester, find.byTooltip('Open $heading'));
        expect(
          find.byTooltip('Open $heading'),
          findsOneWidget,
          reason: '$source has a handset screen and the panel must offer it',
        );
        expect(
          find.text('This panel opens on the web.'),
          findsNothing,
          reason: 'no panel on screen beside $source may claim to be web-only',
        );
      }
    });

    testWidgets('the data quality panel opens the data quality screen', (tester) async {
      await openDashboard(tester);

      await scrollTo(tester, find.byTooltip('Open Data quality'));
      // It has come into the window at its foot, where the bar of the page floats over it: the reader comes
      // down a little further, as they would, and presses it where nothing lies over it.
      await tester.drag(find.byType(Scrollable).first, const Offset(0, -220));
      await settle(tester);
      await tester.tap(find.byTooltip('Open Data quality'));
      await settle(tester);

      expect(find.byType(DataQualityScreen), findsOneWidget);
    });
  });

  group('the evidence labels', () {
    test('name every key the quality engine can put in a finding', () {
      // Both halves of the dictionary, read as text: a key present in `_en` and absent from
      // `_ar` resolves to the English string at runtime, which is exactly the fault being
      // looked for and is invisible through the `Strings` API.
      final dictionary = File('lib/l10n/strings.dart').readAsStringSync();
      final arabicAt = dictionary.indexOf('const Map<String, String> _ar = {');
      expect(arabicAt, greaterThan(0), reason: 'the Arabic table is not where it was');

      final english = dictionary.substring(0, arabicAt);
      final arabic = dictionary.substring(arabicAt);

      final keys = _engineEvidenceKeys();
      expect(
        keys.length,
        greaterThan(100),
        reason: 'the quality checks were not read: the paths this test walks have moved',
      );

      final unnamed = [
        for (final key in keys)
          if (!english.contains("'quality.evidence.$key':") ||
              !arabic.contains("'quality.evidence.$key':"))
            key,
      ]..sort();

      expect(
        unnamed,
        isEmpty,
        reason:
            'A quality check writes these keys and the handset has no name for them in both '
            'languages, so each would print its own spelling — an English word inside an '
            'Arabic row. Add them to both tables in lib/l10n/strings.dart.',
      );
    });

    testWidgets('are read in Arabic, and an unknown key is named as the field it is', (
      tester,
    ) async {
      await open(
        tester,
        locale: 'ar',
        report: _withEvidence({
          'model': 'account.account',
          'missing_fields': ['currency_id', 'company_currency_id'],
          'fields_available': 42,
          'examples': [1, 2, 3],
          'nobody_has_named_this': 7,
        }),
      );

      await tester.ensureVisible(find.text('اقرأها كاملة'));
      await tester.pump();
      await tester.tap(find.text('اقرأها كاملة'));
      await settle(tester);

      // The two keys the captured report carries most often, and the one it carries most of
      // all — each by the name this app gives it, not by its own spelling.
      expect(find.text('نموذج أودو'), findsOneWidget);
      expect(find.text('حقول ناقصة'), findsOneWidget);
      expect(find.text('حقول متاحة'), findsOneWidget);
      expect(find.text('missing fields'), findsNothing);
      expect(find.text('fields available'), findsNothing);

      // The one count on this screen that used to go into its sentence raw. Arabic takes the
      // broken plural at three, and the numeral is isolated like every other figure here, so a
      // minus sign or a slash beside it cannot jump to the wrong end of the line.
      expect(find.text('أمثلة'), findsOneWidget);
      expect(find.text('${_n('3')} أمثلة مسجلة'), findsOneWidget);

      // And a key no dictionary could have known: said to be a field of the server's, with its
      // own spelling kept and isolated, rather than prettified into a label that looks like one
      // somebody forgot to translate.
      expect(find.text('الحقل ${_n('nobody_has_named_this')}'), findsOneWidget);
      expect(find.text('nobody has named this'), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('say which amount of a tax stands where, and what they are called among the data', (
      tester,
    ) async {
      final report = _withEvidence({
        'from': '2026-01-01',
        'to': '2026-03-31',
        'in_the_books': '70.000 KWD',
        'by_the_rules': '60.000 KWD',
        'apart': '10.000 KWD',
        'periods_apart': 1,
      });
      final found = ((report['data'] as Map)['confirmed'] as List).single as Map<String, dynamic>;
      found['dataset'] = 'tax_figures';
      await open(tester, locale: 'ar', report: report);

      await tester.ensureVisible(find.text('اقرأها كاملة'));
      await tester.pump();
      await tester.tap(find.text('اقرأها كاملة'));
      await settle(tester);

      for (final name in ['في الدفاتر', 'وفق القواعد المعتمدة', 'الفرق', 'الفترات المختلفة']) {
        expect(find.text(name), findsOneWidget, reason: name);
      }
      for (final amount in ['70.000 KWD', '60.000 KWD', '10.000 KWD']) {
        expect(find.text(amount), findsOneWidget, reason: amount);
      }
      expect(find.textContaining('أرقام الضريبة'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('in Arabic', () {
    testWidgets('reads in Arabic, right to left, with the same four groups', (tester) async {
      await open(tester, locale: 'ar');

      expect(find.text('جودة البيانات'), findsWidgets);
      expect(find.text('حالات تحتاج انتباهاً'), findsOneWidget);
      expect(find.bySemanticsLabel('مؤكدة: 5'), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.text('حالات تحتاج انتباهاً'))),
        TextDirection.rtl,
      );

      await scrollTo(tester, find.text('لماذا لا توجد درجة جودة'));
      expect(find.text('لماذا لا توجد درجة جودة'), findsOneWidget);
      await tester.ensureVisible(find.text('لماذا لا توجد درجة جودة'));
      await tester.pump();
      await tester.tap(find.text('لماذا لا توجد درجة جودة'));
      await settle(tester);
      expect(find.textContaining('لا تُنشَر نسبة جودة'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}
