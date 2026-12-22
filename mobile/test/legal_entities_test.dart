/// The legal entities on a handset — V4 §5.
///
/// §5's payload is recorded identity rather than derived figures, so none of it is a `Metric` and
/// the unavailable vocabulary does not apply. Each silence has to be read on its own terms, and
/// these tests ask whether five of them still are.
///
/// **A planned company is counted apart.** §4 keeps one out of every compliance denominator, and a
/// single total here is the first place that rule would quietly stop holding.
///
/// **A masked fact is masked and not empty.** The rows, the keys and the count survive; only the
/// values go. A shareholder list that vanished would read as a company with no shareholders.
///
/// **The ownership total does not defeat the masking.** The server derives it from the same
/// percentages it bullets out and gates it on nothing, so with one recorded holder the masked
/// figure is readable off the total. This screen drops it.
///
/// **An unestablished filing cycle is not annual.** §9 forbids the conversion and the cost of
/// guessing is a missed filing.
///
/// **A place with no warehouse is given no sentence.** Null means that OR a warehouse out of
/// scope, and nothing in the payload separates them.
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
import 'package:premier_dashboard/ui/screens/legal/entities_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'layout_fit.dart';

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

/// The mask the server substitutes for a sensitive value, character for character.
const mask = '\u2022\u2022\u2022';

Map<String, dynamic> _link({
  int id = 1,
  String? company = 'Fixture Trading',
  int connection = 3,
  String? connectionName = 'Fixture connection',
  String state = 'verified',
  String? reason,
}) => {
  'id': id,
  'company_id': 10 + id,
  'company_name': company,
  'odoo_connection_id': connection,
  'connection_name': connectionName,
  'link_state': state,
  'verified_at': state == 'verified' ? '2026-02-01T00:00:00+00:00' : null,
  'unlinked_at': state == 'unlinked' ? '2026-03-01T00:00:00+00:00' : null,
  'reason': reason,
};

Map<String, dynamic> _fact({
  String key = 'shareholder',
  bool masked = false,
  bool noteMasked = false,
  Map<String, dynamic>? value,
  String? note,
}) => {
  'id': 90,
  'fact_key': key,
  'sensitive': true,
  'masked': masked,
  'source_note_masked': noteMasked,
  'value':
      value ??
      (masked ? {'name': mask, 'percentage': mask} : {'name': 'Holder One', 'percentage': '60'}),
  'provenance': 'asserted',
  'confidence': 'high',
  'effective_from': '2026-01-01',
  'effective_to': null,
  'recorded_at': '2026-12-01T00:00:00+00:00',
  'verified_at': null,
  'source_note': note,
};

/// One entity as the server's own presenter publishes it. No real company, number or holder.
Map<String, dynamic> _entity({
  String source = 'odoo_linked',
  String kind = 'registered',
  List<dynamic>? links,
  List<dynamic>? facts,
  List<dynamic>? registrations,
  List<dynamic>? establishments,
  Map<String, dynamic>? shareholding,
  String? taxResidency,
}) => {
  'id': 7,
  'kind': kind,
  'status': 'active',
  'name': 'Fixture Holdings',
  'name_ar': 'شركة النموذج',
  'short_name': 'Fixture',
  'display_name': 'Fixture Holdings',
  'country_code': 'KW',
  'jurisdiction': const {
    'id': 2,
    'code': 'KW',
    'level': 'country',
    'name': 'Kuwait',
    'name_ar': 'الكويت',
    'country_code': 'KW',
  },
  'entity_form': 'WLL',
  'registration_number': 'FIXTURE-1',
  'tax_identification_number': null,
  'formation_date': '2020-03-01',
  'dissolution_date': null,
  'functional_currency': 'KWD',
  'tax_residency_country': taxResidency,
  'accent_color': null,
  'notes': null,
  'fact_count': facts?.length ?? 0,
  'establishment_count': establishments?.length ?? 0,
  'registration_count': registrations?.length ?? 0,
  'company_links': links ?? [_link()],
  'source': source,
  'facts': facts ?? const [],
  'establishments': establishments ?? const [],
  'registrations': registrations ?? const [],
  'shareholding': shareholding,
};

class _Client extends http.BaseClient {
  _Client(this.entity, {this.registered = 2, this.planned = 1, this.connectionIds = const [3]});

  final Map<String, dynamic> entity;
  final int registered;
  final int planned;
  final List<int> connectionIds;
  final paths = <String>[];
  final queries = <String, Map<String, String>>{};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    paths.add(path);
    queries[path] = request.url.queryParameters;

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@example.test',
          'locale': 'ar',
          'permissions': const ['legal.view'],
          'companies': <dynamic>[],
        },
      },
      '/companies' => {'data': <dynamic>[]},
      '/legal/entities' => {
        'data': [
          {
            'id': 7,
            'name': 'Fixture Holdings',
            'name_ar': 'شركة النموذج',
            'display_name': 'Fixture Holdings',
            'kind': entity['kind'],
            'status': 'active',
            'source': entity['source'],
            'country_code': 'KW',
            'company_links': entity['company_links'],
          },
        ],
        'meta': {
          'registered': registered,
          'planned': planned,
          'scope': {
            'entity_ids': const [7],
            'is_combined': false,
            'connection_ids': connectionIds,
          },
        },
      },
      '/legal/entities/7' => {'data': entity},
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

/// Text as a reader sees it, with the bidirectional isolates stripped.
String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

Iterable<String> _raw(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((widget) => widget.data ?? widget.textSpan?.toPlainText() ?? '');

Iterable<String> _texts(WidgetTester tester) => _raw(tester).map(plain);

bool hasText(WidgetTester tester, String needle) =>
    _texts(tester).any((text) => text.contains(needle));

void main() {
  Future<_Client> open(
    WidgetTester tester,
    Map<String, dynamic> entity, {
    String locale = 'en',
    Size size = const Size(900, 6000),
    double textScale = 1.0,
    ThemeData? theme,
    int registered = 2,
    int planned = 1,
    List<int> connectionIds = const [3],
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client(
      entity,
      registered: registered,
      planned: planned,
      connectionIds: connectionIds,
    );
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MediaQuery(
        data: MediaQueryData(size: size, textScaler: TextScaler.linear(textScale)),
        child: MaterialApp(
          theme: theme ?? AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: EntitiesScreen(auth: auth, filters: FiltersController()),
        ),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  group('The register says what it counts', () {
    testWidgets('registered and planned are two figures and never one total', (tester) async {
      await open(tester, _entity(), registered: 4, planned: 1);

      // §4: a planned entity inside a compliance denominator makes every coverage figure read low
      // for a reason nobody on the screen can see.
      expect(hasText(tester, '4 registered'), isTrue);
      expect(hasText(tester, '1 planned, counted apart'), isTrue);
      expect(hasText(tester, '5 '), isFalse, reason: 'the two counts were added together');
    });

    testWidgets('more than one connection is said out loud', (tester) async {
      await open(tester, _entity(), connectionIds: const [3, 4]);

      expect(hasText(tester, 'Across 2 Odoo connections'), isTrue);
      expect(hasText(tester, 'never combined'), isTrue);
    });

    testWidgets('one connection is not worth a sentence', (tester) async {
      await open(tester, _entity(), connectionIds: const [3]);

      expect(hasText(tester, 'Odoo connections'), isFalse);
    });
  });

  group('The four kinds of entity', () {
    testWidgets('a standalone entity says there are no figures to expect', (tester) async {
      /*
       * "No ERP" and "an ERP nobody has linked yet" read the same to a reader and mean opposite
       * things to an owner deciding whether a figure is missing or a company is quiet.
       */
      await open(tester, _entity(source: 'standalone', links: const []));

      expect(hasText(tester, 'No ERP behind it'), isTrue);
      expect(hasText(tester, 'Nothing is missing'), isTrue);
      expect(hasText(tester, 'No company is linked to this entity.'), isTrue);
    });

    testWidgets('a proposed link says its figures are not this entity\u2019s yet', (tester) async {
      await open(
        tester,
        _entity(
          source: 'link_proposed',
          links: [_link(state: 'proposed')],
        ),
      );

      expect(hasText(tester, 'Link awaiting verification'), isTrue);
      expect(hasText(tester, 'nobody has verified it yet'), isTrue);

      // And it is NOT the standalone sentence, which would tell the reader to expect nothing.
      expect(hasText(tester, 'Nothing is missing'), isFalse);
    });

    testWidgets('two verified connections carry the rule about never combining', (tester) async {
      await open(
        tester,
        _entity(
          source: 'multi_source',
          links: [
            _link(id: 1, connection: 3),
            _link(id: 2, connection: 4, company: 'Fixture Two'),
          ],
        ),
      );

      expect(hasText(tester, 'never added across them'), isTrue);
    });

    testWidgets('a company the reader does not hold is on the list without its name', (tester) async {
      await open(
        tester,
        _entity(
          links: [
            _link(id: 1),
            _link(id: 2, company: null, connectionName: null),
          ],
        ),
      );

      expect(hasText(tester, 'Fixture Trading'), isTrue);
      expect(hasText(tester, 'A company outside your access'), isTrue);
      expect(hasText(tester, 'null'), isFalse);
    });

    testWidgets('a proposal to a second connection does not raise that rule', (tester) async {
      /*
       * A proposed link is not yet a second source of figures. Counting it would have proposing a
       * link silently change what the screen claims about the entity's totals.
       */
      await open(
        tester,
        _entity(
          links: [
            _link(id: 1, connection: 3),
            _link(id: 2, connection: 4, state: 'proposed'),
          ],
        ),
      );

      expect(hasText(tester, 'never added across them'), isFalse);
    });
  });

  group('What has not been recorded', () {
    testWidgets('an unrecorded field keeps its row and says so', (tester) async {
      await open(tester, _entity());

      // A dropped row reads as a field this platform does not hold, which an owner cannot tell
      // from one they have simply not filled in.
      expect(find.text('Tax identification number'), findsOneWidget);
      expect(hasText(tester, 'Not recorded'), isTrue);
    });

    testWidgets('an unrecorded tax residency is never the country of registration', (tester) async {
      await open(tester, _entity(taxResidency: null));

      final residency = find.ancestor(of: find.text('Tax residency'), matching: find.byType(Row));

      expect(residency, findsWidgets);

      // §10's withholding treatment turns on tax residence, and defaulting it to KW — the country
      // of registration — would invent a legal conclusion.
      final row = tester.widgetList<Text>(
        find.descendant(of: residency.first, matching: find.byType(Text)),
      );

      expect(row.map((t) => t.data).contains('KW'), isFalse);
      expect(row.map((t) => t.data).contains('Not recorded'), isTrue);
    });

    testWidgets('an entity with no facts says so rather than showing an empty card', (
      tester,
    ) async {
      await open(tester, _entity());

      expect(hasText(tester, 'No fact has been recorded about this entity.'), isTrue);
      expect(hasText(tester, 'No place of operation has been recorded'), isTrue);
      expect(hasText(tester, 'No registration has been recorded'), isTrue);
    });
  });

  group('A masked fact', () {
    testWidgets('keeps its rows and its keys, and gains a word for the withholding', (
      tester,
    ) async {
      await open(tester, _entity(facts: [_fact(masked: true, noteMasked: true)]));

      expect(find.text('Shareholder'), findsOneWidget);
      expect(find.text('Values withheld'), findsOneWidget);

      // Masked, not omitted. The two field rows are still there, carrying the server's own mask.
      expect(find.text('Holding'), findsOneWidget);
      expect(hasText(tester, mask), isTrue);

      // "There is no note" against "there is a note you may not read" — different facts.
      expect(hasText(tester, 'A note was written beside this fact and is withheld'), isTrue);
    });

    testWidgets('never reads as a company with no shareholders', (tester) async {
      await open(tester, _entity(facts: [_fact(masked: true)]));

      expect(hasText(tester, 'No fact has been recorded'), isFalse);
    });

    testWidgets('prints both of the two clocks under their own words', (tester) async {
      await open(tester, _entity(facts: [_fact()]));

      /*
       * §8: when it became true, and when somebody wrote it down. One under the other's label
       * makes a late entry look like a late fact.
       *
       * Asserted on the clocks line itself rather than on the whole screen: "verified" is also in
       * the sentence that says an entity's figures come from one verified Odoo company, so a
       * screen-wide search for it would pass whatever the clocks said.
       */
      final clocks = _texts(tester).where((text) => text.contains('true since')).toList();

      expect(clocks, hasLength(1));
      expect(clocks.single, contains('written down'));

      // The third clock has no value on this fact, so it is absent rather than printed empty.
      expect(clocks.single, isNot(contains('verified')));
    });
  });

  group('The ownership total', () {
    testWidgets('is shown whole when the register adds up and nothing is masked', (tester) async {
      await open(
        tester,
        _entity(facts: [_fact()], shareholding: const {'total': '100.0000', 'problem': null}),
      );

      expect(find.textContaining('100%'), findsOneWidget);
      expect(hasText(tester, '100.0000'), isFalse, reason: 'four places nobody claimed');
      expect(hasText(tester, 'account for the whole company'), isTrue);
    });

    testWidgets('is stated, not flagged, when the register is short', (tester) async {
      // A cap table is entered over days: under a hundred on a Tuesday means one more shareholder
      // is coming, so it is said in words and left for a person to judge.
      await open(
        tester,
        _entity(
          facts: [_fact()],
          shareholding: const {'total': '66.6660', 'problem': 'under_one_hundred'},
        ),
      );

      expect(find.textContaining('66.666%'), findsOneWidget);
      expect(hasText(tester, 'do not yet account for the whole company'), isTrue);
    });

    testWidgets('is dropped where the percentages behind it are withheld', (tester) async {
      // An older server sent the total beside the bullets. It is not printed.
      await open(
        tester,
        _entity(
          facts: [_fact(masked: true)],
          shareholding: const {'total': '60.0000', 'problem': 'under_one_hundred'},
        ),
      );

      expect(find.textContaining('60%'), findsNothing, reason: 'the masked holding came back');
      expect(
        hasText(tester, '60.0000'),
        isFalse,
        reason: 'the masked holding came back as a total',
      );
      expect(hasText(tester, 'its figures are withheld from you'), isTrue);
      expect(hasText(tester, 'legal.view_sensitive_parties'), isTrue);
    });

    testWidgets('says it is withheld when the server says so, and not that it is empty', (
      tester,
    ) async {
      await open(
        tester,
        _entity(shareholding: const {'total': null, 'problem': null, 'withheld': true}),
      );

      expect(hasText(tester, 'its figures are withheld from you'), isTrue);
      expect(hasText(tester, 'No ownership register has been recorded'), isFalse);
    });

    testWidgets('is absent, and not nought, when nobody has entered a register', (tester) async {
      await open(tester, _entity(shareholding: null));

      expect(hasText(tester, 'No ownership register has been recorded'), isTrue);
      expect(hasText(tester, 'not the same as a company owned by nobody'), isTrue);

      final zero = RegExp(r'(^|[^\d.,])0(\.0+)?( per cent|%)');

      for (final text in _texts(tester)) {
        expect(zero.hasMatch(text), isFalse, reason: text);
      }
    });
  });

  group('A filing cycle', () {
    testWidgets('nobody has established reads as unestablished, never as annual', (tester) async {
      await open(
        tester,
        _entity(
          registrations: const [
            {
              'id': 1,
              'kind': 'vat',
              'number': 'V-1',
              'status': 'active',
              'filing_period_days': null,
              'notes': null,
            },
          ],
        ),
      );

      expect(find.text('Value added tax'), findsOneWidget);
      expect(hasText(tester, 'Not established'), isTrue);

      // §9: no implicit conversion of unknown to not applicable. A wrong filing cycle on a tax
      // registration is a missed deadline rather than a cosmetic error.
      for (final word in ['Annual', 'annual', 'Yearly', 'yearly']) {
        expect(hasText(tester, word), isFalse, reason: word);
      }
    });

    testWidgets('in days is printed in days', (tester) async {
      await open(
        tester,
        _entity(
          registrations: const [
            {
              'id': 1,
              'kind': 'vat',
              'number': null,
              'status': 'pending',
              'filing_period_days': 90,
              'notes': null,
            },
          ],
        ),
      );

      expect(hasText(tester, 'every 90 days'), isTrue);
      expect(find.text('Pending'), findsOneWidget);
    });

    testWidgets('of a kind this build has no word for shows the server\u2019s own', (tester) async {
      /*
       * §6: a jurisdiction can require a registration kind nobody has met before, and adding one
       * must not be a migration. The fallback is the server's raw word, not a dotted key.
       */
      await open(
        tester,
        _entity(
          registrations: const [
            {
              'id': 1,
              'kind': 'zakat',
              'number': null,
              'status': 'active',
              'filing_period_days': null,
              'notes': null,
            },
          ],
        ),
      );

      expect(hasText(tester, 'zakat'), isTrue);
      expect(
        hasText(tester, 'legal.entity.regKind'),
        isFalse,
        reason: 'a dictionary key reached the screen',
      );
    });
  });

  group('A place of operation', () {
    testWidgets('with a warehouse says so, and one without says nothing', (tester) async {
      await open(
        tester,
        _entity(
          establishments: const [
            {
              'id': 3,
              'kind': 'warehouse',
              'name': 'Fixture Store',
              'display_name': 'Fixture Store',
              'country_code': 'KW',
              'licence_number': null,
              'address': null,
              'warehouse_id': 44,
              'opened_on': '2021-01-01',
              'closed_on': null,
            },
            {
              'id': 4,
              'kind': 'office',
              'name': 'Fixture Office',
              'display_name': 'Fixture Office',
              'country_code': 'KW',
              'licence_number': null,
              'address': null,
              'warehouse_id': null,
              'opened_on': null,
              'closed_on': null,
            },
          ],
        ),
      );

      expect(find.text('Fixture Store'), findsOneWidget);
      expect(find.text('Fixture Office'), findsOneWidget);

      // Exactly once: the office's null means the place is not a warehouse OR its warehouse is out
      // of this reader's scope, and nothing in the payload separates the two.
      expect(_texts(tester).where((text) => text.contains('linked to a warehouse')).length, 1);
    });
  });

  group('In Arabic', () {
    testWidgets('the words and the sentences are the reader\u2019s own language', (tester) async {
      await open(
        tester,
        _entity(source: 'standalone', links: const [], facts: [_fact(masked: true)]),
        locale: 'ar',
      );

      expect(find.text('لا يوجد نظام موارد خلفه'), findsOneWidget);
      expect(find.text('القيم محجوبة'), findsOneWidget);
      expect(hasText(tester, 'لا ينقص شيء'), isTrue);
      expect(hasText(tester, 'الكويت'), isTrue, reason: 'the jurisdiction is in English');
    });

    testWidgets('a figure inside Arabic prose is isolated', (tester) async {
      await open(
        tester,
        _entity(facts: [_fact()]),
        locale: 'ar',
        connectionIds: const [3, 4],
      );

      final isolated = _raw(tester).where((text) => text.contains('\u2066')).toList();

      expect(isolated, isNotEmpty, reason: 'no counted sentence carries a bidi isolate');
    });
  });

  group('What it asks the server', () {
    testWidgets('the directory, then the one entity, and no company selection', (tester) async {
      final client = await open(tester, _entity());

      expect(client.paths, contains('/legal/entities'));
      expect(client.paths, contains('/legal/entities/7'));

      // Which companies an entity reaches is the server's answer, not the reader's option.
      expect(client.queries['/legal/entities'], isNot(contains('companies')));
      expect(client.queries['/legal/entities/7'], isEmpty);
    });
  });

  group('On a real handset', () {
    testWidgets('nothing overflows or clips at one and a half times the text size', (tester) async {
      await open(
        tester,
        _entity(
          source: 'multi_source',
          links: [
            _link(id: 1, connection: 3),
            _link(id: 2, connection: 4, company: 'Fixture Two'),
          ],
          facts: [_fact(masked: true, noteMasked: true)],
          shareholding: const {'total': '60.0000', 'problem': 'under_one_hundred'},
          registrations: const [
            {
              'id': 1,
              'kind': 'commercial_licence',
              'number': 'CL-00000001',
              'status': 'active',
              'filing_period_days': 365,
              'notes': null,
            },
          ],
          establishments: const [
            {
              'id': 3,
              'kind': 'representative_office',
              'name': 'Fixture Representative Office',
              'display_name': 'Fixture Representative Office',
              'country_code': 'KW',
              'licence_number': 'L-00000001',
              'address': null,
              'warehouse_id': 44,
              'opened_on': '2021-01-01',
              'closed_on': null,
            },
          ],
        ),
        size: const Size(390, 10000),
        textScale: 1.5,
        connectionIds: const [3, 4],
      );

      expect(tester.takeException(), isNull);
      expect(clippedIn(tester, find.byType(EntitiesScreen)), isEmpty);
    });
  });

  group('In the dark theme', () {
    testWidgets('the same words are on the screen', (tester) async {
      await open(tester, _entity(facts: [_fact(masked: true)]), theme: AppTheme.dark());

      expect(tester.takeException(), isNull);
      expect(find.text('Values withheld'), findsOneWidget);
      expect(hasText(tester, 'Not recorded'), isTrue);
    });
  });
}
