/// Subscriptions, as the phone reads them and as it draws them — V3 §17.
///
/// What is worth a test here is the one thing this screen can get wrong in a way nobody would
/// notice: presenting an assumption as a measurement. So the tests are about coverage
/// travelling with every answer, a period nobody observed reporting a reason rather than six
/// zeroes, an unconvertible point reporting no figure rather than a short one, a cohort month
/// nobody observed printing a dash rather than nought per cent, and the lifetime figures
/// arriving in the days Odoo's own dates measure rather than in months somebody invented.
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
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/subscriptions.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/subscriptions_screen.dart';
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

class _SubscriptionClient extends http.BaseClient {
  _SubscriptionClient({this.observed = true});

  /// Whether the mirror has a history behind it. False gives the answers a brand new mirror
  /// gives, which is the state this screen is most often opened in.
  final bool observed;
  final List<Uri> asked = [];

  /// What is answered in place of the fixture of a path.
  final Map<String, Object> instead = {};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');
    final suffix = observed ? '-observed' : '';

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/subscriptions/movement' => 'subscriptions-movement$suffix',
      '/analytics/subscriptions/series' => 'subscriptions-series$suffix',
      '/analytics/subscriptions/renewals' => 'subscriptions-renewals$suffix',
      '/analytics/subscriptions/cohorts' => 'subscriptions-cohorts$suffix',
      '/analytics/subscriptions/coverage' => 'subscriptions-coverage$suffix',
      _ => null,
    };

    final body = instead.containsKey(path)
        ? instead[path]!
        : name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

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

/// A cohorts answer wide enough to need the scroll the pinned column exists for: twelve months
/// of horizon, every one of them observed, over six cohorts. The captured fixture carries five
/// month columns and an empty `cohorts` array, so it can neither overflow a 390 pt screen nor
/// render the grid at all — which is why this widget went unphotographed and untested.
class _WideCohortClient extends http.BaseClient {
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final body = switch (path) {
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      '/analytics/subscriptions/cohorts' => _wideCohorts(),
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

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

Map<String, dynamic> _wideCohorts() => {
  'data': {
    'retention': {
      'horizon': 12,
      'cohorts': [
        for (var row = 0; row < 6; row++)
          {
            'cohort': '2026-0${row + 1}',
            'subscriptions': 20 + row,
            'customers': 15 + row,
            'periods': [
              for (var month = 0; month <= 11; month++)
                {
                  'month': '2026-${month + 1}',
                  'offset': month,
                  'observed': true,
                  'still_billing': 20 - month,
                  'retention_percent': '${90 - month}.0',
                },
            ],
          },
      ],
      'coverage': {'from': '2026-01-01', 'to': '2026-12-01', 'days_observed': 340},
      'basis': 'Fixture.',
      'basis_ar': 'Fixture.',
    },
    'lifetime': <String, dynamic>{},
  },
  'meta': <String, dynamic>{},
};

void main() {
  group('the answers', () {
    test('a bridge carries its coverage, its parts and the identity they prove', () {
      final movement = SubscriptionMovement.from(
        _fixture('subscriptions-movement-observed')['data'] as Map<String, dynamic>,
      );

      expect(movement.available, isTrue);
      expect(movement.coverage.covered, isTrue);
      expect(movement.currency, 'KWD');
      expect(movement.reconciles, isTrue);

      // Every figure is a string all the way to the screen: a double would hand the phone a
      // rounding the backend took care to avoid.
      expect(movement.opening, isA<String>());
      expect(movement.closing, contains('.'));

      // Six steps, in reading order, each with the sign it moves the running figure by.
      expect(movement.steps.map((s) => s.key), [
        'opening',
        'new',
        'expansion',
        'contraction',
        'churned',
        'closing',
      ]);
      expect(movement.steps.map((s) => s.sign), [0, 1, 1, -1, -1, 0]);

      // The engine counts contracts in the past tense while a bridge row is named for the
      // movement; the model reads the engine's spelling, not the row's.
      expect(movement.steps[2].count, 9);
      expect(movement.steps[3].count, 6);
    });

    test('a period nobody observed reports a reason, not six zeroes', () {
      final movement = SubscriptionMovement.from(
        _fixture('subscriptions-movement')['data'] as Map<String, dynamic>,
      );

      expect(movement.available, isFalse);
      expect(movement.opening, isNull);
      expect(movement.closing, isNull);
      expect(movement.coverage.state, 'not_covered');
      expect(movement.coverage.reason, 'no_subscription_history');
      expect(movement.coverage.detailText(true), isNotEmpty);
      expect(movement.coverage.detailText(false), contains('has not yet recorded'));
    });

    test('an unmeasurable growth point reports no figure rather than a short one', () {
      final series = SubscriptionSeries.from(
        _fixture('subscriptions-series-observed')['data'] as Map<String, dynamic>,
      );

      expect(series.available, isTrue);
      expect(series.points, isNotEmpty);

      final blank = series.points.where((p) => p.amount == null).toList();
      expect(blank, hasLength(1), reason: 'the fixture holds one unconvertible date');
      // And it says which currency stopped it, with how many contracts were in it.
      expect(series.unconvertible, isNotEmpty);
      expect(series.unconvertible.first.currency, 'AED');
      expect(series.unconvertible.first.subscriptions, greaterThan(0));
    });

    test('a renewal reads the contract book, so it answers with no history at all', () {
      final window = RenewalWindow.from(
        (_fixture('subscriptions-renewals-observed')['data'] as Map<String, dynamic>),
        meta: _fixture('subscriptions-renewals-observed')['meta'] as Map<String, dynamic>,
      );

      expect(window.days, 30);
      expect(window.count, 7);
      expect(window.renewals, hasLength(7));
      expect(window.currency, 'KWD');

      final first = window.renewals.first;
      expect(first.customer, isNotEmpty);
      expect(first.plan, isNotEmpty);
      expect(first.dueOn, matches(RegExp(r'^\d{4}-\d{2}-\d{2}$')));
      expect(first.monthly, isA<String>());

      // A date Odoo has not moved on is a fact about the contract, named rather than hidden.
      final late = window.renewals.where((r) => r.overdue).toList();
      expect(late, hasLength(1));
      expect(late.first.daysUntil, lessThan(0));
      expect(window.overdue, 1);

      // What a billing date is, in both languages, travelling with the window.
      expect(window.noteText(false), contains('not a promise'));
      expect(window.noteText(true), isNotEmpty);

      // The renewals endpoint spelled the unconvertible count `count`; the model reads both.
      expect(window.unconvertible.single.subscriptions, 1);
    });

    test('an amount no rate converts is read in its own currency', () {
      final named = UnconvertibleCurrency.from(const {
        'currency': 'SAR',
        'subscriptions': 1,
        'amount': '300.00',
      });

      expect(
        (named.currency, named.subscriptions, named.amount, named.places),
        ('SAR', 1, '300.00', 2),
      );
      expect(UnconvertibleCurrency.from(const {'currency': 'SAR', 'count': 2}).amount, isNull);
    });

    test('a cohort is followed only as far as somebody was looking', () {
      final cohorts = SubscriptionCohorts.from(
        _fixture('subscriptions-cohorts-observed')['data'] as Map<String, dynamic>,
      );

      expect(cohorts.hasCohorts, isTrue);
      expect(cohorts.cohorts, hasLength(5));

      final oldest = cohorts.cohorts.first;
      expect(oldest.cohort, '2026-07');
      expect(oldest.subscriptions, 24);

      // The months before observation began hold no measurement, and the cell must be a dash:
      // nought per cent would say the cohort left in a month when nobody was looking.
      expect(oldest.at(0)!.observed, isFalse);
      expect(oldest.at(0)!.retentionPercent, isNull);
      expect(oldest.at(3)!.observed, isTrue);
      expect(oldest.at(3)!.retentionPercent, '87.5');

      // A month end that has not arrived is absent rather than nought.
      expect(oldest.at(11), isNull);
      // So the table stops where the longest cohort stops, not at the horizon.
      expect(cohorts.months.last, 4);
      expect(cohorts.horizon, greaterThan(cohorts.months.last));
    });

    test('a lifetime is in the days Odoo measures, with what each figure rests on', () {
      final cohorts = SubscriptionCohorts.from(
        _fixture('subscriptions-cohorts-observed')['data'] as Map<String, dynamic>,
      );

      expect(cohorts.hasLifetime, isTrue);
      // Days, not months: converting here would be a figure the platform made up out of one
      // it was given.
      expect(cohorts.completedMeanDays, '412.6');
      expect(cohorts.completedMedianDays, '366.0');
      expect(cohorts.runningMeanDays, '228.4');
      // The counts are the figures' own caveat, and they must not be averaged together.
      expect(cohorts.completedSubscriptions, 37);
      expect(cohorts.runningSubscriptions, 191);
    });

    test('a mirror with no history says so instead of claiming a lifetime', () {
      final cohorts = SubscriptionCohorts.from(
        _fixture('subscriptions-cohorts')['data'] as Map<String, dynamic>,
      );

      expect(cohorts.hasCohorts, isFalse);
      expect(cohorts.hasLifetime, isFalse);
      expect(cohorts.months, [0]);
      expect(cohorts.retentionText(true), isNotEmpty);
      expect(cohorts.retentionText(false), contains('unobserved'));
    });

    test('coverage names the connection and whether it observes at all', () {
      final history = SubscriptionHistory.from(
        _fixture('subscriptions-coverage-observed')['data'] as Map<String, dynamic>,
        meta: _fixture('subscriptions-coverage-observed')['meta'] as Map<String, dynamic>,
      );

      expect(history.observing, isTrue);
      expect(history.connections.single.connection, 'Primary');
      expect(history.connections.single.historyFrom, '2026-10-01');
      expect(history.connections.single.hasGaps, isFalse);
      expect(history.forRange.state, 'partial');
      expect(history.forRange.observedFrom, '2026-10-01');

      // Whose history this is, said on every answer in both languages.
      expect(history.noteText(false), contains('observed by Premier'));
      expect(history.noteText(true), isNotEmpty);
    });

    test('a connection that cannot observe is not one that has observed nothing', () {
      final history = SubscriptionHistory.from(
        _fixture('subscriptions-coverage')['data'] as Map<String, dynamic>,
      );

      expect(history.observing, isFalse);
      expect(history.connections.single.observing, isFalse);
      expect(history.connections.single.historyFrom, isNull);
      expect(history.forRange.reason, 'no_subscription_history');
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _SubscriptionClient client;

    Future<void> start({bool observed = true}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _SubscriptionClient(observed: observed);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 3600);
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
          home: SubscriptionsScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('draws the bridge, its parts and whether they add up', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Subscriptions'), findsOneWidget);
      expect(find.text('Opening'), findsOneWidget);
      expect(find.text('Expansion'), findsOneWidget);
      expect(find.text('Churned'), findsOneWidget);
      expect(find.text('Closing'), findsOneWidget);
      expect(find.text('The movement adds up'), findsOneWidget);

      // The headline is the closing figure, and it carries its currency.
      expect(find.textContaining('51,575.000'), findsWidgets);
      expect(find.text('Gross revenue retention'), findsOneWidget);
    });

    testWidgets('a book that can be measured still says what cannot be told of its customers', (
      tester,
    ) async {
      await start();
      client.instead['/analytics/subscriptions/cohorts'] = _fixture('subscriptions-cohorts');
      await open(tester);

      expect(find.text('The movement adds up'), findsOneWidget);
      expect(find.text('No cohort can be followed yet'), findsOneWidget);
      expect(find.text('No lifetime can be measured yet'), findsOneWidget);
    });

    testWidgets('the book names how many it holds and the cohorts how many began', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining(RegExp('Measured between .*191 subscriptions')), findsOneWidget);
      expect(find.text('Cohort · Started'), findsOneWidget);
    });

    testWidgets('a mirror with no history says so instead of showing zeroes', (tester) async {
      await start(observed: false);
      await open(tester);

      expect(find.text('No movement can be measured yet'), findsOneWidget);
      // Why not is told on the same piece, in the server's words.
      expect(find.textContaining('has not yet recorded'), findsOneWidget);
      // Nowhere on this screen is a bridge of six noughts.
      expect(find.text('0.000'), findsNothing);
      expect(find.text('The movement adds up'), findsNothing);
    });

    testWidgets('the growth view breaks the line where nothing was measured', (tester) async {
      await start();
      await open(tester);

      expect(find.text('What the book has been worth'), findsOneWidget);
      // The date whose contracts could not all be converted reports no figure, and says which
      // currency stopped it.
      expect(find.textContaining('AED'), findsWidgets);
    });

    testWidgets('a single day says what the book was worth, and another step can be chosen', (
      tester,
    ) async {
      await start();
      final series = _fixture('subscriptions-series-observed');
      final told = series['data'] as Map<String, dynamic>;
      client.instead['/analytics/subscriptions/series'] = {
        ...series,
        'data': {
          ...told,
          'points': [(told['points'] as List).first],
        },
      };
      await open(tester);

      expect(find.text('What the book has been worth'), findsOneWidget);
      expect(find.textContaining('43,100.000'), findsOneWidget);
      expect(find.textContaining('166'), findsOneWidget);
      await tester.tap(find.text('Quarterly'));
      await tester.pump(const Duration(milliseconds: 120));
      expect(client.asked.map((one) => one.queryParameters['grain']), contains('quarter'));
    });

    testWidgets('too little to measure names the days that were observed', (tester) async {
      await start(observed: false);
      final movement = _fixture('subscriptions-movement');
      final told = movement['data'] as Map<String, dynamic>;
      client.instead['/analytics/subscriptions/movement'] = {
        ...movement,
        'data': {
          ...told,
          'coverage': {
            ...told['coverage'] as Map<String, dynamic>,
            'state': 'partial',
            'days_observed': 1,
            'observed_from': '2026-12-18',
          },
        },
      };
      await open(tester);

      expect(find.textContaining('Observing since'), findsOneWidget);
      expect(find.text('Partly observed'), findsOneWidget);
    });

    testWidgets('what the book leaves out and what the renewals leave out are told apart', (
      tester,
    ) async {
      await start();
      for (final (name, many) in [('movement', 4), ('renewals', 1)]) {
        final answer = _fixture('subscriptions-$name-observed');
        client.instead['/analytics/subscriptions/$name'] = {
          ...answer,
          'data': {
            ...answer['data'] as Map<String, dynamic>,
            'unconvertible': [
              {'currency': 'AED', 'subscriptions': many, 'amount': '$many.00'},
            ],
          },
        };
      }
      await open(tester);

      expect(find.textContaining('Amounts no rate could convert · Movement'), findsWidgets);
      expect(find.textContaining('Amounts no rate could convert · Renewals'), findsWidgets);
    });

    testWidgets('growth without one point says why instead of leaving the page', (tester) async {
      await start();
      final answer = _fixture('subscriptions-series-observed');
      client.instead['/analytics/subscriptions/series'] = {
        ...answer,
        'data': {...answer['data'] as Map<String, dynamic>, 'points': <dynamic>[]},
      };
      await open(tester);

      expect(find.textContaining('Observed without a gap'), findsOneWidget);
    });

    testWidgets('the renewals view names who, when and how much', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Due'), findsOneWidget);
      expect(find.text('Gulf Pharma Trading'), findsOneWidget);
      // A contract past its billing date is named as overdue, in a word as well as a colour.
      expect(find.text('Already overdue'), findsWidgets);
      await tester.ensureVisible(find.text('How it is counted'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('How it is counted'));
      await tester.pumpAndSettle();
      expect(find.textContaining('not a promise'), findsOneWidget);
    });

    testWidgets('the cohort table dashes a month nobody observed', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Cohort retention'), findsOneWidget);
      expect(find.text('Jul 26'), findsOneWidget);
      // Three unobserved month ends in the oldest cohort, and more in the rows below it.
      expect(find.text('—'), findsWidgets);
      expect(find.text('88%'), findsWidgets);
      // Never a nought where nobody was looking.
      expect(find.text('0%'), findsNothing);

      // And the lifetime, in days, with what each figure rests on.
      expect(find.text('Completed, on average'), findsOneWidget);
      expect(find.textContaining('412.6 days'), findsOneWidget);
      expect(find.text('37 subscriptions'), findsOneWidget);
    });

    /// The cohort label stays beside its row when the months are scrolled past it.
    ///
    /// Every column used to sit inside the one horizontal scroll view, row headers included. On a
    /// 390 pt screen with a twelve-month horizon the table is several screens wide, so the label
    /// naming the row left the viewport well before the later months arrived: a retention figure
    /// was then read without knowing whose cohort it belonged to, on the one screen the app keeps
    /// as a grid on purpose.
    ///
    /// Presence alone is not the assertion — the widget was always *in the tree*, just off
    /// screen — so the label's render box is measured against the viewport as well.
    testWidgets('the cohort column stays in view when the months are scrolled', (tester) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      final wide = _WideCohortClient();
      final wideAuth = AuthController(store: _FakeStore(), httpClient: wide);
      await wideAuth.bootstrap(biometricRequired: false);

      // A handset, which is the width this is about.
      tester.view.physicalSize = const Size(390, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: SubscriptionsScreen(auth: wideAuth, filters: FiltersController()),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      await tester.ensureVisible(find.text('Cohort retention'));
      await tester.pumpAndSettle();
      final label = find.text('Jan 26');
      expect(
        label,
        findsOneWidget,
        reason: 'the oldest cohort is on screen before anything is scrolled',
      );

      // The grid's own scroll view, found through a month column rather than by index: the view
      // selector above it scrolls horizontally too, and dragging that one proves nothing.
      expect(find.text('M11'), findsOneWidget, reason: 'the twelfth month column is built');

      final grid = find.ancestor(of: find.text('M11'), matching: find.byType(Scrollable)).first;

      await tester.drag(grid, const Offset(-4000, 0));
      await tester.pumpAndSettle();

      // The drag has to have moved something, or the rest of this test asserts nothing.
      expect(
        tester.state<ScrollableState>(grid).position.pixels,
        greaterThan(0.0),
        reason: 'the months were actually scrolled',
      );

      expect(label, findsOneWidget, reason: 'the cohort label is still in the tree');

      final box = tester.getRect(label);
      expect(box.left, greaterThanOrEqualTo(0.0), reason: 'and still inside the viewport');
      expect(box.right, lessThanOrEqualTo(390.0), reason: 'and still inside the viewport');
    });

    testWidgets('the window the reader picks is the window it asks for', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('90 days'));
      await tester.pumpAndSettle();

      final renewals = client.asked.where((u) => u.path.endsWith('/renewals')).toList();
      expect(renewals, isNotEmpty);
      expect(renewals.last.queryParameters['days'], '90');
    });
  });
}
