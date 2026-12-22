/// One legal entity's tax position on a handset — V4 §§10 and 12.
///
/// Two kinds of figure share this screen and the whole of its design is about not letting them
/// merge: **what the books recorded** is tax Odoo posted, **what a rule says** is this platform's
/// arithmetic over an approved rule version. Every test here asks whether one of four things
/// still holds.
///
/// **An estimate is never printed as a measurement.** It carries its badge and its basis, and the
/// basis says how much of the period it covers.
///
/// **A withheld figure is named.** A reader who may not see posted tax gets every recorded figure
/// present and refused, not a shorter screen — because a figure that vanishes reads as a figure
/// that is nought.
///
/// **A gap is a sentence, not a blank.** A shape of sale no rate was settled on says which of the
/// three ways it was and what the rules could not answer.
///
/// **The period is a filing period.** A quarter or a year, never an analytics preset, and the
/// year is an identifier rather than a quantity.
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
import 'package:premier_dashboard/ui/screens/legal/tax_position_screen.dart';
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

Map<String, dynamic> _money(String value) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
};

Map<String, dynamic> _withheld(String permission) => {
  'state': 'unavailable',
  'value': null,
  'reason': 'not_permitted',
  'detail': 'This figure needs the $permission permission.',
  'detail_ar': 'يتطلب هذا الرقم صلاحية $permission.',
  'meta': {'permission': permission},
};

Map<String, dynamic> _estimate(String value, String basis, String basisAr) => {
  'state': 'estimated',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
  'basis': basis,
  'basis_ar': basisAr,
  'meta': {'shapes_covered': 1, 'shapes_in_period': 2, 'covers_the_whole_period': false},
};

Map<String, dynamic> _shape({
  required String state,
  required Map<String, dynamic> attributes,
  String? ruleKey,
  String? rate,
  String? reason,
  String? reasonAr,
  List<String> agreedWith = const [],
  int lines = 12,
  String base = '1000.000',
}) => {
  'attributes': attributes,
  'lines': lines,
  'base': _money(base),
  'state': state,
  'rule_key': ruleKey,
  'rule_version_id': ruleKey == null ? null : 318,
  'rate': rate,
  'agreed_with': agreedWith,
  'gaps': const <String, dynamic>{},
  'reason': reason,
  'reason_ar': reasonAr,
};

Map<String, dynamic> _position({bool mayReadRecorded = true, bool mayReadModelled = true}) => {
  'data': {
    'entity': {'id': 11, 'name': 'Northbridge Trading FZ-LLC', 'country_code': 'AE'},
    'period': {'from': '2026-10-01', 'to': '2026-12-31'},
    'currency': 'KWD',
    'figures': {
      'tax_collected': mayReadRecorded ? _money('18450.500') : _withheld('finance.view_tax'),
      'tax_paid': mayReadRecorded ? _money('6120.250') : _withheld('finance.view_tax'),
      'tax_net': mayReadRecorded ? _money('12330.250') : _withheld('finance.view_tax'),
      'taxable_base': mayReadRecorded ? _money('369010.000') : _withheld('finance.view_tax'),
      'sales_base': mayReadRecorded ? _money('412880.000') : _withheld('finance.view_tax'),
      'base_at_a_decided_rate': mayReadRecorded
          ? _money('369010.000')
          : _withheld('finance.view_tax'),
      'base_without_a_decided_rate': mayReadRecorded
          ? _money('43870.000')
          : _withheld('finance.view_tax'),
      'tax_estimated': mayReadModelled
          ? _estimate(
              '18450.500',
              'Each of this period’s sales at the rate the rule approved for it, over 1 of the 2 '
                  'shapes of sale in the period. No rate was settled on the rest.',
              'كل مبيعات هذه الفترة بالنسبة التي اعتمدتها القاعدة لها، على ١ من أصل ٢ من أشكال '
                  'البيع في الفترة. ولم تُحدَّد نسبة لما تبقّى.',
            )
          : _withheld('legal.view_financial_exposure'),
      'estimate_difference': mayReadModelled
          ? {
              'state': 'unavailable',
              'value': null,
              'reason': 'rate_not_settled',
              'detail': 'No rate was settled on 1 of this period’s 2 shapes of sale.',
              'detail_ar': 'لم تُحدَّد نسبة لـ١ من أصل ٢ من أشكال البيع في هذه الفترة.',
              'meta': const <String, dynamic>{},
            }
          : _withheld('legal.view_financial_exposure'),
    },
    'basis': {
      'companies_counted': 3,
      'companies_excluded_unverified': 1,
      'rates_in_force': [
        {'rule_key': 'vat.standard', 'rule_version_id': 318, 'rate': '5'},
        {'rule_key': 'vat.reduced.food', 'rule_version_id': 320, 'rate': '2.5'},
      ],
      'sale_attributes_read': ['product_category'],
      'sale_shapes': 2,
      'sale_shapes_decided': 1,
      'sale_shapes_undecided': 1,
      'undecided_by_reason': {'not_settled': 1},
    },
    'classification': mayReadRecorded
        ? {
            'state': 'ok',
            'reason': null,
            'reason_ar': null,
            'shapes': [
              _shape(
                state: 'decided',
                attributes: {'product_category': 'All / Saleable / Hardware'},
                ruleKey: 'vat.standard',
                rate: '5',
                agreedWith: const ['vat.zero.medical'],
                base: '369010.000',
                lines: 1284,
              ),
              _shape(
                state: 'not_settled',
                attributes: const {'product_category': null},
                base: '43870.000',
                lines: 37,
                reason:
                    'No approved rate could be settled for these goods: at least one rule could '
                    'not be answered from what is recorded about them.',
                reasonAr:
                    'تعذّر تحديد نسبة معتمدة لهذه السلع: تعذّرت الإجابة على قاعدة واحدة على الأقل '
                    'مما هو مسجَّل عنها.',
              ),
            ],
          }
        : {
            'state': 'not_permitted',
            'reason': 'Seeing which goods fell under which rate needs permission to view tax.',
            'reason_ar': 'يتطلب عرض السلع التي خضعت لكل نسبة صلاحية عرض الضريبة.',
            'shapes': const <dynamic>[],
          },
  },
  'meta': {
    'recorded_note': 'The recorded figures are tax Odoo posted on documents in this period.',
    'estimate_note': 'It is this platform’s arithmetic over approved rules, not a return.',
    'base_note': 'There are two bases and they are not the same figure.',
    'max_shapes': 2000,
    'may_read_recorded': mayReadRecorded,
    'may_read_modelled': mayReadModelled,
  },
};

class _Client extends http.BaseClient {
  _Client(this.position, {this.entities = const [1]});

  final Map<String, dynamic> position;

  /// How many entities the directory answers with. Empty is a different screen.
  final List<int> entities;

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
          for (final id in entities)
            {
              'id': 10 + id,
              'name': 'Northbridge Trading FZ-LLC',
              'name_ar': 'نورثبريدج للتجارة',
              'country_code': 'AE',
            },
        ],
      },
      _ =>
        path.endsWith('/tax-position')
            ? position
            : {'data': <dynamic>[], 'meta': <String, dynamic>{}},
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
///
/// `isolateFiguresInProse` wraps every figure in U+2066/U+2069 so a sign cannot travel to the far
/// end of an Arabic line. They are invisible on screen and are not part of the sentence, so a
/// test that matches on the raw string is matching on something nobody reads.
String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

/// Every string on the screen, as a reader sees it.
///
/// `data` **and** `textSpan`: `MoneyText` composes an amount and its currency code as two spans
/// so the code can be set quieter, and a helper reading only `data` finds nothing where the
/// figure is — which looks exactly like a screen that failed to draw it.
Iterable<String> _texts(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((widget) => plain(widget.data ?? widget.textSpan?.toPlainText() ?? ''));

bool hasText(WidgetTester tester, String needle) =>
    _texts(tester).any((text) => text.contains(needle));

void main() {
  Future<_Client> open(
    WidgetTester tester,
    Map<String, dynamic> position, {
    String locale = 'en',
    List<int> entities = const [1],
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client(position, entities: entities);
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = const Size(900, 4800);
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
        // A fixed date, not the clock: a test states the period it means rather than depending on
        // the day it runs.
        home: TaxPositionScreen(
          auth: auth,
          filters: FiltersController(),
          now: DateTime.utc(2026, 11, 15),
        ),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  group('The tax position', () {
    testWidgets('leads with what the books recorded, in full and with its currency', (
      tester,
    ) async {
      await open(tester, _position());

      // The net is the one large figure because it is the measurement. Written in full — a tax
      // figure is one somebody copies onto a return, and `12.3K` is not a number you can copy.
      expect(hasText(tester, '12,330.250'), isTrue);
      expect(hasText(tester, 'KWD'), isTrue);
      expect(find.text('Net tax on record'), findsOneWidget);
      expect(hasText(tester, '18,450.500'), isTrue);
    });

    testWidgets('an estimate is badged and says how much of the period it covers', (tester) async {
      await open(tester, _position());

      // Twice: once as the tile's label and once beside the sentence that qualifies it.
      expect(find.text('Estimated tax'), findsWidgets);

      // The basis, not a phrase composed by the client: the server's sentence names the coverage,
      // and dropping it would present an estimate over half a period as an estimate of all of it.
      expect(hasText(tester, 'over 1 of the 2 shapes of sale'), isTrue);
    });

    testWidgets('a difference no rate was settled for is withheld with its reason', (tester) async {
      await open(tester, _position());

      expect(find.text('Estimate less record'), findsWidgets);
      expect(hasText(tester, 'No rate was settled on 1 of this period'), isTrue);
    });

    testWidgets('every rate in force is named, whether or not it answered', (tester) async {
      await open(tester, _position());

      // §33 asks an approved rule version's calculations to be reproducible, so a reader checking
      // a period needs the versions of every rule that was asked — not only the one that won.
      expect(find.text('vat.standard'), findsWidgets);
      expect(find.text('vat.reduced.food'), findsOneWidget);
      expect(hasText(tester, 'v318'), isTrue);
      expect(hasText(tester, 'v320'), isTrue);
    });

    testWidgets('a shape no rate was settled on says so and names the attribute', (tester) async {
      await open(tester, _position());

      expect(find.text('Not settled'), findsOneWidget);
      expect(find.text('Rate decided'), findsOneWidget);

      // A product nobody classified reads "Not recorded", never an empty cell: a blank where an
      // attribute should be is indistinguishable from an attribute whose value is empty.
      expect(find.text('Not recorded'), findsOneWidget);
      expect(hasText(tester, 'at least one rule could not be answered'), isTrue);
    });

    testWidgets('several rules agreeing are named beside the one that was recorded', (
      tester,
    ) async {
      await open(tester, _position());

      expect(hasText(tester, 'vat.zero.medical'), isTrue);
    });

    testWidgets('the denominator is published: how many companies, how many kinds of sale', (
      tester,
    ) async {
      await open(tester, _position());

      expect(hasText(tester, '3 companies counted'), isTrue);
      expect(hasText(tester, '1 excluded'), isTrue);
      expect(hasText(tester, '1 of 2 kinds of sale placed'), isTrue);
    });

    testWidgets('the period is a filing period and the year is not a quantity', (tester) async {
      await open(tester, _position());

      // Q4 2026, from a fixed clock. "2,026" would be a year grouped as though somebody might
      // add it up.
      expect(hasText(tester, 'Q4 2026'), isTrue);
      expect(hasText(tester, '2,026'), isFalse);
    });

    testWidgets('it asks for exactly the period it shows, and sends no company selection', (
      tester,
    ) async {
      final client = await open(tester, _position());

      final query = client.queries['/legal/entities/11/tax-position'];

      expect(query, isNotNull);
      expect(query!['from'], '2026-10-01');
      expect(query['to'], '2026-12-31');
      expect(query.containsKey('companies'), isFalse);
    });
  });

  group('What a reader may not see', () {
    testWidgets('is named rather than dropped, with the grant that would open it', (tester) async {
      await open(tester, _position(mayReadRecorded: false));

      // Present and refused. A figure that vanishes from the screen reads as a figure that is
      // nought, which is the mistake §4 forbids about coverage and is no better about tax.
      expect(find.text('Tax collected'), findsWidgets);
      expect(find.text('Taxable base'), findsWidgets);
      expect(hasText(tester, 'finance.view_tax'), isTrue);

      // And the decomposition of the ledger goes with them, with the server's own sentence.
      expect(hasText(tester, 'needs permission to view tax'), isTrue);
      expect(find.text('Rate decided'), findsNothing);
    });

    testWidgets('the estimate alone can be withheld, leaving the record readable', (tester) async {
      await open(tester, _position(mayReadModelled: false));

      expect(hasText(tester, '18,450.500'), isTrue);
      expect(hasText(tester, 'legal.view_financial_exposure'), isTrue);
    });
  });

  group('In Arabic', () {
    testWidgets('the denominator is one Arabic sentence with its figures in place', (tester) async {
      await open(tester, _position(), locale: 'ar');

      expect(hasText(tester, 'شركة محتسبة'), isTrue);
      expect(hasText(tester, 'الربع 4 2026'), isTrue);

      // The server's Arabic reason, not the English one falling through.
      expect(hasText(tester, 'تعذّر تحديد نسبة معتمدة لهذه السلع'), isTrue);
    });
  });

  group('With no legal entity', () {
    testWidgets('it is a different screen, not a position of nought', (tester) async {
      await open(tester, _position(), entities: const []);

      expect(find.text('No legal entity for these companies'), findsOneWidget);
      expect(find.text('Net tax on record'), findsNothing);
    });
  });
}
