/// Concentration, as the phone reads it — V3 §34.
///
/// The thing a Pareto reading gets wrong when it is drawn carelessly is the denominator, so
/// that is what these tests are about: shares are shares of the positive contribution, the
/// entities outside that denominator are counted rather than dropped, the net sits beside the
/// shares instead of behind them, and the rule that puts an entity in one class rather than
/// the next is on the screen.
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
import 'package:premier_dashboard/models/concentration.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/concentration_screen.dart';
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

class _AbcClient extends http.BaseClient {
  _AbcClient({this.abc});

  final Map<String, dynamic>? abc;
  final List<Uri> asked = [];

  /// What the choices are answered with instead of being named.
  int? optionsRefused;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (optionsRefused case final status? when path == '/analytics/abc/options') {
      return http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode({'error': 'refused', 'message': 'No.'}))),
        status,
        headers: const {'content-type': 'application/json'},
        request: request,
      );
    }

    final body = switch (path) {
      '/analytics/abc' => abc ?? _fixture('abc'),
      '/analytics/abc/options' => _fixture('abc-options'),
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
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

void main() {
  group('the ranking', () {
    test('keeps the share and the net apart', () {
      final result = Concentration.from(_fixture('abc'));

      expect(result.available, isTrue);
      expect(result.entries, hasLength(50));
      expect(result.entities, 54);
      expect(result.rankedEntities, 54);

      // The two totals arrive separately and must stay separate: the shares are shares of the
      // positive one, and the net is the figure the rest of the dashboard reports.
      expect(result.positiveTotal?.isAvailable, isTrue);
      expect(result.netTotal?.isAvailable, isTrue);
      expect(result.basisText(false), contains('share of the contribution that was positive'));
      expect(result.basisText(true), isNotEmpty);
    });

    test('drops no class that holds something and prints no class that does not', () {
      final result = Concentration.from(_fixture('abc'));
      final ids = result.classes.map((c) => c.id).toList();

      expect(ids, containsAll(['a', 'b', 'c']));
      // Zero, negative and unmeasured are empty in this period. Three cards reading "0" are
      // not findings, so they are absent — and the catalogue at the foot still defines them.
      expect(ids, isNot(contains('zero')));
      expect(ids, isNot(contains('negative')));
      expect(result.hasUnranked, isFalse);
    });

    test('a class carries its count, its share and its own description', () {
      final result = Concentration.from(_fixture('abc'));
      final top = result.classOf('a')!;

      expect(top.count, 23);
      expect(top.share, '81.3639');
      expect(top.contribution?.isAvailable, isTrue);
      expect(top.labelText(false), 'Class A');
      expect(top.labelText(true), 'الفئة أ');
      expect(top.descriptionText(false), contains('worth individual attention'));
      expect(top.descriptionText(true), isNotEmpty);
    });

    test('an entry keeps its name, its place and the running total at it', () {
      final result = Concentration.from(_fixture('abc'));
      final first = result.entries.first;

      expect(first.rank, 1);
      expect(first.label, 'دانة القحطاني');
      expect(first.classId, 'a');
      expect(first.share, '6.7247');
      expect(first.cumulativeShare, '6.7247');
      expect(first.ranked, isTrue);
      expect(first.tied, isFalse);
      expect(first.keys['customer'], 1027);

      // The curve is drawn from these, so the fraction has to be a fraction of one.
      expect(first.cumulativeFraction, closeTo(0.067247, 0.000001));
      expect(result.entries.last.cumulativeFraction, lessThanOrEqualTo(1.0));
    });

    test('carries the rule that decides which side of a line an entity falls', () {
      final result = Concentration.from(_fixture('abc'));

      expect(result.thresholds?.a, '80.00');
      expect(result.thresholds?.boundaryText(false), contains('class A reaches its threshold'));
      expect(result.thresholds?.boundaryText(true), isNotEmpty);
    });
  });

  group('the choices', () {
    test('only figures with parts that add to a whole', () {
      final options = AbcOptions.from(_fixture('abc-options'));

      expect(options.eligible, 64);
      expect(options.of, 92);
      expect(options.metrics, hasLength(64));
      expect(options.eligibilityText(false), contains('cumulative share is a share of a total'));
      expect(options.eligibilityText(true), isNotEmpty);
    });

    test('a breakdown is offered only where the figure accepts it', () {
      final options = AbcOptions.from(_fixture('abc-options'));
      final offered = options.entitiesFor('revenue').map((e) => e.id).toList();

      expect(offered, contains('customer'));
      expect(offered, contains('product'));
      // `revenue` is read from sales lines and carries no supplier, so the pairing is never
      // offered rather than offered and refused.
      expect(options.metric('revenue')!.dimensions, isNot(contains('supplier')));
      expect(offered, isNot(contains('supplier')));
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _AbcClient client;

    Future<void> start({Map<String, dynamic>? abc}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _AbcClient(abc: abc);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 5200);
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
          home: ConcentrationScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('leads on how few carry how much', (tester) async {
      await start();
      await open(tester);

      // The sentence the screen exists to say, rounded in prose and exact in the card below.
      expect(find.text('23 of 54 carry 81.4% of it'), findsOneWidget);
      // Exact with its class, which stands open and is named once over all who are in it.
      expect(find.textContaining('81.3639%'), findsOneWidget);
      expect(find.text('Class A'), findsOneWidget);
      expect(find.text('23 of 54'), findsOneWidget);

      // It is there twice once all of them stand there, which is the boundary rule showing its working: the running
      // total at the twenty-third entity IS the class's share.
      await tester.ensureVisible(find.text('Show all 23'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Show all 23'));
      await tester.pumpAndSettle();
      expect(find.textContaining('81.3639%'), findsNWidgets(2));
    });

    testWidgets('says what the shares are shares of', (tester) async {
      await start();
      await open(tester);

      await tester.ensureVisible(find.text('What the shares are shares of'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('What the shares are shares of'));
      await tester.pumpAndSettle();
      expect(find.textContaining('share of the contribution that was positive'), findsOneWidget);
      expect(find.textContaining('class A reaches its threshold'), findsOneWidget);
    });

    testWidgets('names the ranking it drew and the ranking it did not', (tester) async {
      await start();
      await open(tester);

      // Fifty of fifty-four: the cap is stated, never silent.
      expect(find.text('Top 50 of 54 ranked.'), findsOneWidget);
      // Two different customers in this period share a display name, which is why the screen
      // prints the label the dimension gave and keeps the identifying keys on the entry.
      Future<void> press(Finder what) async {
        await tester.ensureVisible(what);
        await tester.pumpAndSettle();
        await tester.tap(what);
        await tester.pumpAndSettle();
      }

      // Each class opens, and then shows all who are in it.
      await press(find.textContaining('Show all'));
      for (final name in ['Class B', 'Class C']) {
        await press(find.text(name));
        final all = find.textContaining('Show all');
        if (all.evaluate().isNotEmpty) await press(all);
      }
      expect(find.text('دانة القحطاني'), findsNWidgets(2));
    });

    testWidgets('names each of those the share could not account for', (tester) async {
      final abc = _fixture('abc');
      final answer = abc['data'] as Map<String, dynamic>;
      final entries = (answer['entries'] as List).cast<Map<String, dynamic>>();
      final classes = answer['classes'] as Map<String, dynamic>;
      void moves(int at, String to, String name, Map<String, dynamic> contribution) {
        entries[at] = {
          ...entries[at],
          'labels': {'customer': name},
          'class': to,
          'contribution': contribution,
          'share': null,
          'cumulative_share': null,
          'rank': null,
        };
        classes[to] = {...classes[to] as Map<String, dynamic>, 'count': 1};
      }

      moves(48, 'zero', 'Brought nothing', {
        ...entries[48]['contribution'] as Map<String, dynamic>,
        'value': '0.000',
      });
      moves(49, 'unmeasured', 'Cost not known', {
        'state': 'unavailable',
        'reason': 'cost_missing',
        'detail': 'The cost of one line is not known.',
      });
      answer['ranked_entities'] = 52;
      await start(abc: abc);
      await open(tester);
      expect(find.text('Top 48 of 52 ranked.'), findsOneWidget);

      for (final (id, name) in [('zero', 'Brought nothing'), ('unmeasured', 'Cost not known')]) {
        expect(find.text(name), findsNothing);
        final band = Concentration.from(abc).classOf(id)!;
        await tester.ensureVisible(find.text(band.labelText(false)));
        await tester.pumpAndSettle();
        await tester.tap(find.text(band.labelText(false)));
        await tester.pumpAndSettle();
        expect(find.text(name), findsOneWidget);
      }
      // Nobody outside the share has a place in the order, the last or the noughth.
      expect(find.text('0'), findsNothing);
      expect(find.textContaining(RegExp(r'^\W*0\.000')), findsOneWidget);
    });

    testWidgets('asks for the figure and the breakdown the reader picked', (tester) async {
      await start();
      await open(tester);

      final asked = client.asked.where((u) => u.path.endsWith('/abc')).toList();
      expect(asked, isNotEmpty);
      expect(asked.last.queryParameters['metric'], 'revenue');
      expect(asked.last.queryParameters['dimension'], 'product');
    });

    testWidgets('an analysis that could not be run says so instead of drawing nought', (
      tester,
    ) async {
      await start(
        abc: {
          'data': {
            'available': false,
            'reason': 'no_positive_contribution',
            'detail': 'Nothing in this period contributed anything to apportion.',
            'detail_ar': 'لا شيء في هذه المدة ساهم بما يمكن تقسيمه.',
          },
          'meta': <String, dynamic>{},
        },
      );
      await open(tester);

      expect(find.text('This analysis is not available'), findsOneWidget);
      expect(
        find.text('Nothing in this period contributed anything to apportion.'),
        findsOneWidget,
      );
    });

    testWidgets('choices that do not come say why, and ask again only where that can help', (
      tester,
    ) async {
      await start();
      client.optionsRefused = 500;
      await open(tester);

      expect(find.textContaining('ApiException'), findsNothing);
      expect(find.text('Try again'), findsOneWidget);
      expect(client.asked.any((one) => one.path.endsWith('/analytics/abc')), isFalse);

      client.optionsRefused = 403;
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();

      expect(find.textContaining('ApiException'), findsNothing);
      expect(find.text('Try again'), findsNothing);
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('تحليل التركّز ABC'), findsOneWidget);
      // Once, over all who are in it.
      expect(find.text('الفئة أ'), findsOneWidget);
      expect(find.text('الحصص حصصٌ ممّاذا'), findsOneWidget);
      expect(find.text('\u206623\u2069 من \u206654\u2069'), findsOneWidget);
    });
  });
}
