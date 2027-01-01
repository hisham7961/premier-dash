/// The Global Legal Control Tower on a handset — V4 §4.
///
/// One rule governs this screen and every test here is a way of asking whether it still holds:
/// **no coverage means unknown, not 100% compliance.** The server states it in the type — the
/// score arrives `unavailable` with `no_legal_coverage` where nothing is covered — and the only
/// way a client can break it is by reading a figure's value without branching on its state, which
/// draws an empty string where the platform means "not measured". A clean bill of health rendered
/// in whitespace is the worst thing this screen could produce, and it would produce it silently.
///
/// So the first two cases are an uncovered tenant and a partly covered one, and both assert what
/// is *not* on the screen as much as what is.
library;

import 'dart:convert';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/legal/control_tower_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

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

Map<String, dynamic> _ok(Object? value) => {'state': 'ok', 'value': value};

/// A figure the platform cannot measure, in the envelope the server actually sends.
Map<String, dynamic> _unavailable(String reason, String detail, String detailAr) => {
  'state': 'unavailable',
  'value': null,
  'reason': reason,
  'detail': detail,
  'detail_ar': detailAr,
};

Map<String, dynamic> _tower({
  required Map<String, dynamic> score,
  int entities = 2,
  List<Map<String, dynamic>> uncovered = const [],
}) => {
  'data': {
    'as_of': '2026-12-20T00:00:00+00:00',
    'scope': {
      'legal_entities': entities,
      'jurisdictions': 2,
      'jurisdictions_covered': uncovered.isEmpty ? 2 : 2 - uncovered.length,
      'jurisdictions_without_a_pack': uncovered,
    },
    // The server sends it always: with nothing in it, it says so.
    'attention': {
      'rows': <Object>[],
      'none': {'en': 'Nothing waits for anybody.', 'ar': 'لا شيء ينتظر أحداً.'},
    },
    'figures': {
      'compliance_score': score,
      'legal_entities_live': _ok(entities),
      'coverage': uncovered.isEmpty
          ? _ok('100')
          : _ok(((2 - uncovered.length) / 2 * 100).toStringAsFixed(2)),
      'obligations_on_record': _ok(14),
      'obligations_applicable': _ok(11),
      'obligations_not_applicable': _ok(1),
      'obligations_applicability_unknown': _ok(2),
      'obligations_compliant': _ok(7),
      'obligations_in_breach': _ok(1),
      'obligations_at_risk': _ok(2),
      'obligations_overdue': _ok(1),
      'obligations_due_soon': _ok(3),
      'obligations_compliance_unknown': _ok(1),
      'tasks_open': _ok(4),
      'tasks_blocked': _ok(1),
      'approvals_pending': _ok(2),
      'source_changes_to_review': _ok(0),
      'cross_border_to_review': _ok(2),
      // The six §4 names and does not yet measure. Each says so for itself.
      'estimated_tax_liability': _unavailable(
        'not_yet_measured',
        'Not measured yet.',
        'لم يُقَس بعد.',
      ),
      'potential_penalty_exposure': _unavailable(
        'not_yet_measured',
        'Not measured yet.',
        'لم يُقَس بعد.',
      ),
      'legal_cost_forecast': _unavailable('not_yet_measured', 'Not measured yet.', 'لم يُقَس بعد.'),
      'cases_open': _unavailable('not_yet_measured', 'Not measured yet.', 'لم يُقَس بعد.'),
      'audit_readiness': _unavailable('not_yet_measured', 'Not measured yet.', 'لم يُقَس بعد.'),
      'legal_health': _unavailable('not_yet_measured', 'Not measured yet.', 'لم يُقَس بعد.'),
    },
  },
  'meta': {'companies': []},
};

class _Client extends http.BaseClient {
  _Client(this.tower);

  final Map<String, dynamic> tower;
  final paths = <String>[];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    paths.add(path);

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@example.test',
          'locale': 'ar',
          'permissions': ['legal.view'],
          'companies': <dynamic>[],
        },
      },
      '/companies' => {'data': <dynamic>[]},
      '/legal/control-tower' => tower,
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
  Future<_Client> open(
    WidgetTester tester,
    Map<String, dynamic> tower, {
    String locale = 'en',
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client(tower);
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = const Size(900, 4200);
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
        home: ControlTowerScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  /// Every figure inside a sentence is wrapped in U+2066/U+2069 so the bidirectional algorithm
  /// cannot move it — which is the whole point of `isolateFiguresInProse`, and which makes a
  /// plain `contains('7 of 11')` fail on text that is perfectly correct. Compared without them.
  String plain(String text) => text.replaceAll('\u2066', '').replaceAll('\u2069', '');

  List<String> drawn(WidgetTester tester) => tester
      .widgetList<Text>(find.byType(Text))
      .map((text) => text.data ?? text.textSpan?.toPlainText() ?? '')
      .where((text) => text.isNotEmpty)
      .toList();

  group('the compliance score', () {
    /// §4's rule, and the reason this screen exists in the shape it does. A tenant with no
    /// published pack must be told the platform is claiming nothing — in the largest type on
    /// the screen, not in a blank where a percentage would be.
    testWidgets('an uncovered tenant reads Unknown and never a percentage', (tester) async {
      await open(
        tester,
        _tower(
          score: _unavailable(
            'no_legal_coverage',
            'No jurisdiction in scope has a published compliance pack.',
            'لا ولاية قضائية ضمن النطاق لها حزمة امتثال منشورة.',
          ),
        ),
      );

      expect(find.text('Unknown'), findsOneWidget);

      // Not a percentage of any size where the score is, and not an empty space either.
      final text = drawn(tester).map(plain).toList();
      expect(
        text.any((t) => RegExp(r'^\d').hasMatch(t) && t.endsWith('%')),
        isFalse,
        reason: 'no percentage may stand where the score is unknown',
      );

      // And the reason beside it. The dictionary's sentence is preferred over the server's
      // `detail` where this build has one, because the dictionary is translated and the
      // server's two fixed languages are the fallback — `Metric.reasonText` decides, not this
      // screen, and the test asserts the outcome rather than the route.
      expect(
        text.any((t) => t.contains('compliance is unknown, not complete')),
        isTrue,
        reason: 'the reason the score is unknown belongs beside it',
      );
    });

    testWidgets('a measured score is drawn as a percentage with its denominator', (tester) async {
      await open(
        tester,
        _tower(
          score: {
            'state': 'ok',
            'value': '63.64',
            'meta': {
              'numerator': 7,
              'denominator': 11,
              'excluded_applicability_unknown': 2,
              'excluded_not_applicable': 1,
            },
          },
        ),
      );

      final text = drawn(tester);

      expect(text.any((t) => t.contains('63.64')), isTrue);

      // A percentage whose population is a mystery is not a figure anybody can act on.
      final prose = text.map(plain).toList();
      expect(prose.any((t) => t.contains('7 of 11 obligations counted')), isTrue);
      expect(prose.any((t) => t.contains('2 excluded — applicability undecided')), isTrue);
      expect(prose.any((t) => t.contains('1 excluded — not applicable')), isTrue);
    });

    /// An estimate is not a measurement and must not read as one. The server sends its own
    /// basis; the screen prints it rather than composing a sentence of its own.
    testWidgets('an estimated score carries the basis the server gave it', (tester) async {
      await open(
        tester,
        _tower(
          score: {
            'state': 'estimated',
            'value': '80.00',
            'basis': 'Part of the scope has no published pack and is excluded.',
            'basis_ar': 'جزء من النطاق بلا حزمة منشورة وهو مستثنى.',
            'meta': {'numerator': 4, 'denominator': 5},
          },
        ),
      );

      expect(
        drawn(tester).map(plain).any((t) => t.contains('no published pack and is excluded')),
        isTrue,
      );
    });
  });

  group('the figures', () {
    testWidgets('the four groups are drawn, each under its own heading', (tester) async {
      // On a phone, where the pieces follow each other. A window sets the work beside what waits.
      await open(tester, _tower(score: _ok('100')));
      tester.view.physicalSize = const Size(390, 4200);
      await tester.pumpAndSettle();

      expect(find.text('Needs you'), findsOneWidget);
      expect(find.text('On record'), findsOneWidget);
      expect(find.text('Work in hand'), findsOneWidget);
      expect(find.text('Scope'), findsOneWidget);
      expect(find.text('Nothing waits for anybody.'), findsOneWidget);
      // The share leads with the duties it is of, what needs somebody follows it, and the work comes after.
      final heights = [
        for (final words in ['On record', 'Needs you', 'Work in hand'])
          tester.getTopLeft(find.text(words)).dy,
      ];
      expect(heights, [...heights]..sort());
    });

    /// Six tiles all reading "Not measured" would look like six faults of this screen. One
    /// heading saying it once reads as the part of §4 that is not built — and omitting them
    /// would be worse again, because a figure absent from a dashboard reads as zero.
    testWidgets('the six unmeasured figures are named, not omitted and not zeroed', (tester) async {
      await open(tester, _tower(score: _ok('100')));

      expect(find.text('Not measured yet'), findsOneWidget);

      for (final name in const [
        'Estimated tax liability',
        'Potential penalty exposure',
        'Legal cost forecast',
        'Open cases',
        'Audit readiness',
        'Legal health',
      ]) {
        expect(
          find.textContaining(name),
          findsOneWidget,
          reason: '$name must be named rather than dropped',
        );
      }
    });

    testWidgets('an uncovered jurisdiction is named and said to be excluded', (tester) async {
      await open(
        tester,
        _tower(
          score: _ok('100'),
          uncovered: [
            {
              'id': 3,
              'code': 'SA',
              'name': 'Saudi Arabia',
              'name_ar': 'السعودية',
              'coverage_status': 'unknown',
            },
          ],
        ),
      );

      expect(find.text('Saudi Arabia'), findsOneWidget);
      expect(
        drawn(tester)
            .map(plain)
            .any((t) => t.contains('excluded from the score, not counted as compliant')),
        isTrue,
      );
    });

    testWidgets('a tenant with no legal entity gets a different screen, not an empty score', (
      tester,
    ) async {
      await open(tester, _tower(score: _ok('100'), entities: 0));

      expect(find.text('Nothing to report yet'), findsOneWidget);
      expect(find.text('Needs you'), findsNothing);
    });
  });

  testWidgets('the amounts say when a year of books was last read for them', (tester) async {
    final tower = _tower(score: _ok('100'));
    (tower['data'] as Map)['figures']['tax_recorded'] = {
      'state': 'ok',
      'value': '120.000',
      'currency': 'KWD',
      'decimals': 3,
      'meta': {'worked_out_at': '2026-12-20T08:00:00+00:00'},
    };
    await open(tester, tower);

    await tester.scrollUntilVisible(
      find.textContaining('Taxes and readiness for an audit were worked out on'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
  });

  group('what it asks the server', () {
    /// §4's figures are as-at-now by definition: an obligation is overdue today or it is not.
    /// Sending the shared filter's period would imply a period these figures do not have.
    testWidgets('it sends no period, currency or tax basis', (tester) async {
      final client = await open(tester, _tower(score: _ok('100')));

      expect(client.paths, contains('/legal/control-tower'));
      expect(client.paths.any((p) => p.contains('from=') || p.contains('currency=')), isFalse);
    });
  });

  group('in Arabic', () {
    testWidgets('the unknown score and its reason are both Arabic', (tester) async {
      await open(
        tester,
        _tower(
          score: _unavailable(
            'no_legal_coverage',
            'No jurisdiction in scope has a published compliance pack.',
            'لا ولاية قضائية ضمن النطاق لها حزمة امتثال منشورة.',
          ),
        ),
        locale: 'ar',
      );

      expect(find.text('غير معلوم'), findsOneWidget);
      expect(find.text('Unknown'), findsNothing);

      // The reason, in Arabic, whichever of the two sources `Metric.reasonText` chose.
      final text = drawn(tester).map(plain).toList();
      expect(
        text.any((t) => t.contains('الامتثال غير معلوم') || t.contains('حزمة امتثال')),
        isTrue,
        reason: 'the reason must be Arabic too, not an English sentence under an Arabic score',
      );
      expect(text.any((t) => t.contains('compliance pack')), isFalse);
    });

    /// Arabic and English do not order this sentence the same way, so it is one key with
    /// placeholders rather than fragments the layout puts in order — and the figures inside it
    /// are isolated, or the bidirectional algorithm moves them to the wrong end.
    testWidgets('the denominator sentence is one Arabic sentence with its figures in place', (
      tester,
    ) async {
      await open(
        tester,
        _tower(
          score: {
            'state': 'ok',
            'value': '63.64',
            'meta': {'numerator': 7, 'denominator': 11},
          },
        ),
        locale: 'ar',
      );

      // Its own form of the word: the navigation above it names a page about duties as well.
      final line = drawn(tester).firstWhere((t) => t.contains('التزاماً'));

      expect(plain(line).contains('احتُسب'), isTrue);
      expect(line.contains('\u2066'), isTrue, reason: 'each figure is isolated for the bidi pass');
    });
  });
}
