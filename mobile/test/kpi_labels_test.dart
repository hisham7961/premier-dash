/// Every figure the API can put on a screen has a name in both languages.
///
/// The dashboard builds its labels as `kpi.<the key the server used>`, and a key with no
/// entry in the string tables falls through to the key itself — so the owner was shown
/// `kpi.net_invoiced_sales`, `kpi.gross_profit` and `kpi.collections`, in raw English, in
/// the middle of an Arabic dashboard. Nothing failed; it just read like a debug build.
///
/// This walks the recorded analytics payloads in tools/screens/fixtures, finds every value
/// shaped like a metric (an envelope with a `state`), and insists both tables name it.
///
/// It also holds the other half of naming a figure: not what it is called, but where its
/// derivation is. See `_methodDisclosureTests`.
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
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/widgets/metric_hint.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

/// The keys of every metric envelope in the payload, however deeply it sits.
const _shapes = {'current', 'previous', 'change', 'percent', 'points', 'freshness'};

Set<String> _metricKeys(Object? node) {
  final found = <String>{};

  void walk(Object? value) {
    if (value is Map) {
      value.forEach((key, child) {
        if (child is Map && child.containsKey('state') && !_shapes.contains('$key')) {
          found.add('$key');
        }
        // Shapes, not names: a comparison holds `current`/`previous`/`change` under the
        // metric's own name, the ageing maps carry bucket labels of their own ("1–30"), and
        // `freshness` is the honesty envelope rather than a figure.
        if (!_shapes.contains('$key') && !'$key'.endsWith('_ageing')) walk(child);
      });
    } else if (value is List) {
      for (final item in value) {
        walk(item);
      }
    }
  }

  walk(node);
  return found;
}

/// No screen may name a typeface the app does not ship.
///
/// `pubspec.yaml` declares no fonts: the app uses the platform's own face through
/// `fontFamilyFallback`, which is why Arabic and Latin both render on a handset without a
/// 4 MB asset. A `fontFamily:` written into a widget asks for a family by name instead, and
/// a name the platform does not have is drawn as a row of empty boxes. Three screens had
/// asked for `monospace` that way; it is absent on iOS and it rendered as boxes in our own
/// screenshot harness, which is to say nobody could have verified it.
void _fontFamilyTests() {
  test('no screen names a typeface the app does not ship', () {
    final offenders = <String>[];

    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart')) continue;

      final source = file.readAsStringSync();
      for (final match in RegExp(r"fontFamily:\s*'([^']+)'").allMatches(source)) {
        offenders.add('${file.path}: ${match.group(1)}');
      }
    }

    expect(offenders, isEmpty, reason: 'a named family the platform may not have');
  });
}

void main() {
  _fontFamilyTests();

  _methodDisclosureTests();
  _parityTests();
  _keysExistTests();
  _builtKeysTests();
  const english = Strings(Locale('en'));
  const arabic = Strings(Locale('ar'));

  // Shapes rather than figures: a trend point, a row in a table, the parts of a target.
  const notLabels = {'target', 'achieved', 'remaining', 'pace'};

  for (final payload in const ['dashboard', 'sales', 'finance', 'inventory']) {
    test('$payload: every metric has a name in both languages', () {
      final body = jsonDecode(File('../tools/screens/fixtures/$payload.json').readAsStringSync());
      final keys = _metricKeys((body as Map)['data']).difference(notLabels);

      expect(keys, isNotEmpty, reason: 'the fixture holds no metrics at all');

      for (final key in keys) {
        expect(
          english('kpi.$key'),
          isNot('kpi.$key'),
          reason: 'no English name for kpi.$key, so the screen prints the key',
        );
        expect(
          arabic('kpi.$key'),
          isNot('kpi.$key'),
          reason: 'no Arabic name for kpi.$key, so the Arabic screen prints English',
        );
      }
    });
  }
}

/// Both tables name the same things.
///
/// Every literal key a screen asks for is one the table answers.
///
/// `Strings.call` falls back to the key itself when it is missing, so a typo — or a key
/// added to the web dictionary and forgotten here — renders as `app.delete` on a button
/// instead of "Delete". Nothing else catches that: it analyses, it builds, it ships, and it
/// is only visible to whoever happens to look at that control (which is how
/// `app.delete` reached two delete buttons in the Reports Centre).
void _keysExistTests() {
  test('every key a screen names is in the table', () {
    // The words of the strategic center stand in files of their own, which the tables take in.
    final declared = {
      for (final file in Directory('lib/l10n').listSync(recursive: true).whereType<File>())
        for (final match in RegExp(
          r"^  '([^']+)':",
          multiLine: true,
        ).allMatches(file.readAsStringSync()))
          match.group(1)!,
    };

    // The plural variants are reached by suffix, so the base key is what a screen names.
    const suffixes = ['Zero', 'One', 'Two', 'Few', 'Many'];
    final asked = <String, String>{};

    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart') || file.path.endsWith('strings.dart')) continue;
      final text = file.readAsStringSync();

      for (final call in RegExp(
        r"strings(?:\.or|\.plural)?\(\s*'([a-z][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)+)'",
      ).allMatches(text)) {
        asked[call.group(1)!] = file.path;
      }
    }

    expect(asked, isNotEmpty, reason: 'the scan found no keys at all, so it proves nothing');

    final missing = {
      for (final entry in asked.entries)
        if (!declared.contains(entry.key) &&
            !suffixes.any((suffix) => declared.contains('${entry.key}$suffix')))
          entry.key: entry.value,
    };

    expect(missing, isEmpty, reason: 'named by a screen but absent from the tables');
  });
}

/// Keys a screen builds rather than writes.
///
/// `_keysExistTests` scans for literal keys, so an interpolated one — `exports.revoked_$reason`,
/// where the server sends the reason — is invisible to it. The reasons are a closed set
/// (`ExportController::noLongerPermitted`), so they can be named here; a server test holds what it
/// can answer to this list, so a new one fails there rather than on a phone.
void _builtKeysTests() {
  test('every key built from a server reason code exists in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();

    for (final reason in [
      'company_revoked',
      'entity_revoked',
      'combined_not_permitted',
      'not_permitted',
    ]) {
      expect(
        RegExp("'exports.revoked_$reason':").allMatches(source).length,
        2,
        reason: 'exports.revoked_$reason is not in both tables',
      );
    }
  });

  /// `Metric.reasonText` builds `metric.reason.<code>` from whatever the server sent, so the
  /// parity test above cannot see these keys and neither can the existence test. Every reason
  /// the backend can actually send is listed here by hand, from `Unavailable`'s own constants.
  /// A code with no sentence showed the bare code on the handset — `never_synced` under a
  /// blank tile — which is what this list exists to stop coming back.
  test('every unavailable reason the server can send has a sentence in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();

    const reasons = [
      'missing_exchange_rate',
      'data_not_available',
      'no_cost_basis',
      'no_orders',
      'no_activity',
      'new_activity',
      'valuation_not_available',
      'accounts_not_classified',
      'no_company_in_scope',
      'not_permitted',
      'never_synced',
      'before_coverage',
      'no_target_set',
      'result_too_large',
      'insufficient_history',
      'dimension_not_available',
    ];

    for (final reason in reasons) {
      expect(
        RegExp("'metric.reason.$reason':").allMatches(source).length,
        2,
        reason: 'metric.reason.$reason is not in both tables',
      );
    }
  });
}

/// The string tables are hand-written and private, so this reads the source rather than
/// the maps: a key added to one table and forgotten in the other shows the owner English
/// text on an Arabic screen, which is the exact failure this suite exists to catch.
/// Arabic alone carries the zero, the dual, the 3-to-10 plural and the 11-to-99 singular, so `Zero`,
/// `Two`, `Few` and `Many` are expected to be missing from English.
void _parityTests() {
  Set<String> without(Set<String> arabic, Set<String> english) => {
    for (final key in arabic.difference(english))
      if (!['Zero', 'Two', 'Few', 'Many'].any(key.endsWith)) key,
  };

  test('every key of the centers made of pieces is in both tables of its file', () {
    for (final file in [
      for (final center in const ['strategy', 'workforce', 'enterprise'])
        ...Directory('lib/l10n/$center').listSync().whereType<File>(),
    ]) {
      final tables = {
        for (final table in RegExp(
          r'const Map<String, String> \w+(En|Ar) = (?:<String, String>)?\{(.*?)\};',
          dotAll: true,
        ).allMatches(file.readAsStringSync()))
          table.group(1)!: {
            for (final key in RegExp(r"^  '([^']+)':", multiLine: true).allMatches(table.group(2)!))
              key.group(1)!,
          },
      };
      expect(tables['En']!.difference(tables['Ar']!), isEmpty, reason: '${file.path}, in Arabic');
      expect(without(tables['Ar']!, tables['En']!), isEmpty, reason: '${file.path}, in English');
    }
  });

  test('every key is in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();
    Set<String> keysOf(String table) {
      final body = RegExp(
        'const Map<String, String> $table = \\{(.*?)\\n\\};',
        dotAll: true,
      ).firstMatch(source)!.group(1)!;
      return RegExp(
        r"^  '([^']+)':",
        multiLine: true,
      ).allMatches(body).map((match) => match.group(1)!).toSet();
    }

    final english = keysOf('_en');
    final arabic = keysOf('_ar');
    final arabicOnly = without(arabic, english);

    expect(english, isNotEmpty);
    expect(english.difference(arabic), isEmpty, reason: 'missing from the Arabic table');
    expect(arabicOnly, isEmpty, reason: 'in Arabic but not in English');
  });

  group('the position grid', () {
    test('names the one balance that is not as at the end of the period', () {
      // Receivables, payables and cash in that grid are balances as at the end of the window
      // the reader chose. Stock value is not: `InventoryMetrics::stockValue` reads the
      // on-hand quantities with no date predicate at all and converts at today's rate,
      // because `inventory_balances` is a current-quantity mirror with no history behind it.
      // An owner closing June in July reads four figures under one heading of which one is as
      // at today. The web attaches a per-card note; the handset has none, so the label says
      // it.
      const en = Strings(Locale('en'));
      const ar = Strings(Locale('ar'));

      expect(en('kpi.stock_value.asAtToday'), 'Stock value (as at today)');
      expect(en('kpi.stock_value.asAtToday'), isNot(en('kpi.stock_value')));

      // And in Arabic, as a sentence rather than a key printed as itself.
      expect(ar('kpi.stock_value.asAtToday'), isNot('kpi.stock_value.asAtToday'));
      expect(ar('kpi.stock_value.asAtToday'), contains('اليوم'));
    });
  });
}

// ── Where the figure's derivation is ───────────────────────────────────────────────────
//
// The web attaches `MetricNotes` to every finance section — FinancePage.vue:143,165,177,200,
// DashboardPage.vue:175,190,214,229 — and resolves each figure through `MetricHint`. The
// handset published the same catalogue, from the same endpoint, as one index screen under
// More: nothing was unexplained, but the reader had to leave the figure to reach it. That is
// the asymmetry the review recorded as `cfo-handset-has-no-per-card-method-disclosure`
// (OVERSTATED, P3) and left to the owner, because it changes a screen rather than fixing a
// defect. The owner took it on 2026-12-19 and asked for the verdict's own minimal fix: port
// the hint affordance to `MetricTile` and `SectionCard`, resolving the same
// `GET /api/v1/kpis/definitions` dictionary the web reads, keeping the index screen as the
// index rather than the only route.
//
// So: every tile on the two screens the decision names must say which figure it is showing,
// in the dictionary's own vocabulary, and must carry the marker wherever the catalogue
// explains that figure. A tile whose figure the catalogue does not carry — which is how a
// permission reads, since the server filters the catalogue to the reader — carries none,
// because a marker that opens nothing is worse than no marker.
//
// The shape of the affordance and the behaviour behind it are tested in
// `metric_hint_test.dart`; what is measured here is that the two screens use it.

Map<String, dynamic> _fixtureFile(String name) =>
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

/// Answers the handful of paths these two screens ask, from the recorded fixtures.
class _FixtureClient extends http.BaseClient {
  static const _byPath = {
    '/auth/me': 'me',
    '/companies': 'companies',
    '/dashboard': 'dashboard',
    '/finance': 'finance',
    '/kpis/definitions': 'definitions',
  };

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final name = _byPath[request.url.path.replaceFirst('/api/v1', '')];
    final body = name != null
        ? _fixtureFile(name)
        : {'data': <dynamic>[], 'meta': <String, dynamic>{}};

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

void _methodDisclosureTests() {
  group('the method behind a figure', () {
    setUpAll(loadTestFonts);

    late AuthController auth;
    late FiltersController filters;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      auth = AuthController(store: _FakeStore(), httpClient: _FixtureClient());
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    /// The keys the catalogue carries, read from the same recorded answer of the same
    /// endpoint the web's dictionary loads as its `kpis` source. "The same key the web uses"
    /// is this set.
    Set<String> explained() =>
        ((_fixtureFile('definitions')['data'] as Map).cast<String, dynamic>()).keys.toSet();

    /// The blocks each screen lays out as figures, as the screen itself reads them from the
    /// payload. `receivables_ageing` is inside `working_capital` and is drawn as rows rather
    /// than tiles, so it is covered by its card rather than by a tile — exactly as the web
    /// covers it with `MetricNotes` under the ageing card.
    const sections = {
      'the dashboard': ['headline', 'position', 'margin'],
      'finance': ['revenue', 'profitability', 'cash', 'working_capital'],
    };

    /// Payload keys whose explanation lives in the catalogue under another name.
    ///
    /// One of them, and the web carries the same table for the same reason:
    /// `DashboardPage.vue`'s `positionTiles` gives the cash tile `metric: 'cash_position'`
    /// and resolves its note through that. Without this the tile is the one figure in that
    /// grid with no derivation behind it, and no test would say so — the payload key `cash`
    /// is absent from the catalogue, which is also what a figure the reader may not see looks
    /// like. Two clients explaining the same figure must agree on which entry it is.
    const aliases = {'cash': 'cash_position'};

    Future<void> show(WidgetTester tester, Widget home, {String locale = 'en'}) async {
      // A phone's width and a viewport tall enough to hold the whole screen: a list builds
      // only what is in view, so on an 844-point viewport the position grid and the ageing
      // card are not built at all and a test asking what the screen SAID would pass on the
      // half of it that happened to be above the fold. Whether it FITS a real phone is
      // `handset_layout_test`'s question, and it is asked there at 390×844.
      tester.view.physicalSize = const Size(1170, 9000);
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
          home: home,
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    for (final (screen, build)
        in <
          (
            String,
            Widget Function({required AuthController auth, required FiltersController filters}),
          )
        >[('the dashboard', DashboardScreen.new), ('finance', FinanceScreen.new)]) {
      testWidgets('$screen loads the dictionary the web reads', (tester) async {
        await show(tester, build(auth: auth, filters: filters));

        expect(
          find.byType(MetricDictionaryScope),
          findsAtLeastNWidgets(1),
          reason:
              '$screen installs no MetricDictionaryScope, so no figure on it can offer its '
              'own derivation. Wrap the screen body in one, loading '
              '() => auth.analytics.definitionCatalogue() — the same '
              'GET /api/v1/kpis/definitions the web resolves its kpis hints through. This is '
              "decision 8 of the owner's 2026-12-19 set (DECISIONS.md): the affordance is "
              'built and tested in metric_hint_test.dart; what is outstanding is the wiring '
              'at the call sites, which is handed to the chair as a patch.',
        );
      });

      testWidgets('$screen offers the derivation of every figure it shows', (tester) async {
        await show(tester, build(auth: auth, filters: filters));

        final catalogue = explained();

        // What the screen is showing, read from the payload it was answered with: the keys
        // of the sections it lays out as figures. Compared against the catalogue, because a
        // key the catalogue does not carry is one this reader may not see — the server
        // filters it — and the right answer for those is no marker at all.
        final payload =
            (_fixtureFile(screen == 'finance' ? 'finance' : 'dashboard')['data'] as Map);
        final shown = <String>{
          for (final section in sections[screen]!)
            ...((payload[section] as Map?) ?? const {}).keys.map(
              (key) => aliases['$key'] ?? '$key',
            ),
        }.intersection(catalogue);

        expect(shown, isNotEmpty, reason: 'the fixture shows no figure the catalogue explains');

        // Offered at the figure: a tile naming that key with its marker drawn, or the card
        // the figure sits in naming it — the web does both, per tile where the figures are
        // tiles and per card where they are rows (`MetricNotes` under the ageing card).
        final offered = <String>{};
        final spurious = <String>[];

        for (final element in find.byType(MetricTile).evaluate()) {
          final tile = element.widget as MetricTile;
          final marked = find
              .descendant(
                of: find.byWidget(tile),
                matching: find.byIcon(Icons.info_outline_rounded),
              )
              .evaluate()
              .isNotEmpty;

          if (!marked) continue;
          // A marker on a figure the catalogue does not carry opens an empty sheet, which
          // tells a reader they cannot find out. It must not be drawn.
          if (tile.metricKey == null || !catalogue.contains(tile.metricKey)) {
            spurious.add(tile.metricKey ?? tile.label);
          } else {
            offered.add(tile.metricKey!);
          }
        }

        for (final card in tester.widgetList<SectionCard>(find.byType(SectionCard))) {
          offered.addAll(card.metrics.where(catalogue.contains));
        }

        // And the markers that belong to a figure which is not a tile at all: the dashboard's
        // hero is its own card, and it is the figure the owner reads first.
        for (final element in find.byType(MetricHint).evaluate()) {
          final hint = element.widget as MetricHint;
          final drawn = find
              .descendant(
                of: find.byElementPredicate((candidate) => identical(candidate, element)),
                matching: find.byIcon(Icons.info_outline_rounded),
              )
              .evaluate()
              .isNotEmpty;

          if (!drawn) continue;
          if (hint.metricKey != null && catalogue.contains(hint.metricKey)) {
            offered.add(hint.metricKey!);
          }
        }

        expect(spurious, isEmpty, reason: 'markers with no entry behind them: $spurious');
        expect(
          shown.difference(offered),
          isEmpty,
          reason:
              'the catalogue explains these figures and $screen does not offer that '
              'explanation at the figure. Name the key at the call site — '
              'MetricTile(metricKey: <key>) where the figure is a tile, or '
              'SectionCard(metrics: [<key>]) where it is a row — and wrap the screen body in '
              "a MetricDictionaryScope. Decision 8 of the owner's 2026-12-19 set; the "
              'wiring is handed to the chair as a patch: '
              '${shown.difference(offered).toList()..sort()}',
        );
      });
    }

    testWidgets('the index under More is still the index', (tester) async {
      // The sheet explains the figure in front of the reader; the catalogue screen answers
      // "what else is there". The decision was to add the first route, not to remove the
      // second, so the string that names it is still in both tables and still reachable.
      const en = Strings(Locale('en'));
      const ar = Strings(Locale('ar'));

      expect(en('definitions.title'), 'How figures are calculated');
      expect(ar('definitions.title'), isNot('definitions.title'));
      expect(en('nav.definitions'), isNot('nav.definitions'));
    });
  });
}
