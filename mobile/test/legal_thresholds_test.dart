/// Registration thresholds on a handset — V4 §10.
///
/// Two kinds of fact share each row and they are not even the same disclosure: an approved limit
/// is public legal knowledge, and the figure beside it is this business's turnover. Every test
/// here asks whether one of four things still holds.
///
/// **The screen never says registered.** A figure over a limit means the figure is over the
/// limit, and the sentence saying so is the server's rather than one composed here.
///
/// **No date is given for when a limit will be reached**, and the absence is stated.
///
/// **A row with no comparison shows the limit and no bar.** One drawn at nought would say the
/// business is comfortably clear of a limit nobody compared it against.
///
/// **A withheld figure takes the crossing with it.** One bit saying a business is over 375,000 is
/// the same disclosure in one character.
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
import 'package:premier_dashboard/ui/screens/legal/thresholds_screen.dart';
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

Map<String, dynamic> _withheld() => {
  'state': 'unavailable',
  'value': null,
  'reason': 'not_permitted',
  'detail': 'This figure needs the finance.view permission.',
  'detail_ar': 'يتطلب هذا الرقم صلاحية finance.view.',
  'meta': {'permission': 'finance.view'},
};

Map<String, dynamic> _row({
  required String key,
  required String title,
  required String amount,
  String? measures = 'taxable_turnover',
  Map<String, dynamic>? figure,
  bool? crossed,
  String? headroom,
  String? reason,
  String? reasonAr,
  String? windowFrom = '2025-12-21',
  int version = 411,
}) => {
  'rule_key': key,
  'rule_version_id': version,
  'title': title,
  'title_ar': 'عنوان $version',
  'amount': amount,
  'unit': 'currency:KWD',
  'currency': 'KWD',
  'decimals': 3,
  'measured_over': 'rolling_12_months',
  'basis': null,
  'measures': measures,
  'window_from': windowFrom,
  'window_to': '2026-12-21',
  'figure': figure ?? _money('412880.000'),
  'crossed': crossed,
  'headroom': headroom,
  'reason': reason,
  'reason_ar': reasonAr,
};

Map<String, dynamic> _figures() => {
  'turnover': {
    'customer': true,
    'from_tax_rows': false,
    'label': 'Turnover',
    'label_ar': 'إجمالي المبيعات',
  },
  'taxable_turnover': {
    'customer': true,
    'from_tax_rows': true,
    'label': 'Taxable turnover',
    'label_ar': 'المبيعات الخاضعة للضريبة',
  },
};

Map<String, dynamic> _position({
  List<Map<String, dynamic>>? thresholds,
  bool mayReadFigures = true,
}) => {
  'data': {
    'entity': {'id': 11, 'name': 'Northbridge Trading FZ-LLC', 'country_code': 'AE'},
    'as_of': '2026-12-21',
    'companies_counted': 3,
    'companies_excluded_unverified': 1,
    'thresholds':
        thresholds ??
        [
          _row(
            key: 'vat.registration',
            title: 'VAT registration',
            amount: '375000',
            crossed: true,
            headroom: '-37880.000',
          ),
          _row(
            key: 'corporate.small_business',
            title: 'Small business relief',
            amount: '1000000',
            measures: 'turnover',
            figure: _money('612300.000'),
            crossed: false,
            headroom: '387700.000',
            version: 413,
          ),
        ],
    'problem': null,
    'problem_ar': null,
  },
  'meta': {
    'crossing_note': 'A figure over a limit means the figure is over the limit.',
    'no_forecast_note': 'No date is given for when a limit will be reached.',
    'may_read_figures': mayReadFigures,
    'figures': _figures(),
  },
};

class _Client extends http.BaseClient {
  _Client(this.position, {this.entities = const [1]});

  final Map<String, dynamic> position;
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
        path.endsWith('/thresholds')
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

/// Text as a reader sees it, with the bidirectional isolates stripped and spans flattened.
String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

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
        home: ThresholdsScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  group('A threshold row', () {
    testWidgets('puts the limit beside what the business has done against it', (tester) async {
      await open(tester, _position());

      expect(hasText(tester, '375,000.000'), isTrue);
      expect(hasText(tester, '412,880.000'), isTrue);
      expect(find.text('At or over the limit'), findsOneWidget);
      expect(find.text('Under the limit'), findsOneWidget);

      // The bar's width is capped and the figure beside it is not. A bar that stops at the end
      // and a percentage that stops with it would tell a reader they are *at* the limit when
      // they are a tenth past it.
      expect(hasText(tester, '110.1%'), isTrue);
      expect(hasText(tester, '61.2%'), isTrue);
    });

    testWidgets('labels the gap by its sign rather than printing a negative room left', (
      tester,
    ) async {
      await open(tester, _position());

      // "Room left: −37,880" reads as a subtraction a reader has to perform.
      expect(find.text('Over by'), findsOneWidget);
      expect(find.text('Room left'), findsOneWidget);
      // U+2212, the typographic minus the money formatter draws — not the ASCII hyphen the
      // server sends. The label is decided from the server's own string and the glyph is the
      // formatter's, which is why both appear in this one assertion.
      expect(hasText(tester, '\u221237,880.000'), isTrue);
    });

    testWidgets('names the figure it is measured on from the server catalogue', (tester) async {
      await open(tester, _position());

      // From `meta.figures`, so a figure this build has never heard of still has a name.
      expect(find.text('Taxable turnover'), findsOneWidget);
      expect(find.text('Turnover'), findsOneWidget);
      expect(find.text('The last 12 months'), findsWidgets);
    });

    testWidgets('prints the window as one run, in the reader’s own words for a date', (
      tester,
    ) async {
      await open(tester, _position(), locale: 'ar');

      // One isolate around both dates. Isolating each separately leaves the order of the two to
      // the paragraph direction, and the window then reads from its end to its start.
      expect(hasText(tester, '\u206821 ديسمبر 2025 – 21 ديسمبر 2026'), isTrue);
    });
  });

  group('What the screen must never say', () {
    testWidgets('is the server sentence about crossing, printed rather than composed', (
      tester,
    ) async {
      await open(tester, _position());

      expect(hasText(tester, 'means the figure is over the limit'), isTrue);
      expect(hasText(tester, 'No date is given'), isTrue);

      // Nowhere on the screen.
      for (final forbidden in ['must register', 'You are registered', 'liable']) {
        expect(hasText(tester, forbidden), isFalse, reason: forbidden);
      }
    });
  });

  group('A row with no comparison', () {
    testWidgets('shows the limit, the reason once, and no bar', (tester) async {
      await open(
        tester,
        _position(
          thresholds: [
            _row(
              key: 'excise.registration',
              title: 'Excise registration',
              amount: '15000',
              measures: null,
              figure: {
                'state': 'unavailable',
                'value': null,
                'reason': 'data_not_available',
                'detail': 'This threshold does not say which figure it is measured on.',
                'detail_ar': 'لا يحدّد هذا الحدّ الرقم الذي يُقاس عليه.',
                'meta': const <String, dynamic>{},
              },
              crossed: null,
              windowFrom: null,
              reason: 'This threshold does not say which figure it is measured on.',
              reasonAr: 'لا يحدّد هذا الحدّ الرقم الذي يُقاس عليه.',
            ),
          ],
        ),
      );

      expect(hasText(tester, '15,000.000'), isTrue);
      expect(find.text('Not compared'), findsOneWidget);

      // A bar at nought would say the business is comfortably clear of a limit nobody compared
      // it against.
      expect(find.byType(LinearProgressIndicator), findsNothing);

      // And the sentence once, not twice: the figure cell takes a dash because the row below
      // already carries the words.
      expect(_texts(tester).where((t) => t.contains('does not say which figure')).length, 1);
    });
  });

  group('A reader without finance', () {
    testWidgets('sees the limit and neither the figure nor the crossing', (tester) async {
      await open(
        tester,
        _position(
          mayReadFigures: false,
          thresholds: [
            _row(
              key: 'vat.registration',
              title: 'VAT registration',
              amount: '375000',
              figure: _withheld(),
              crossed: null,
              headroom: null,
              windowFrom: null,
              reason:
                  'The limit is shown; what this business has done against it needs '
                  'permission to view finance.',
              reasonAr: 'الحدّ معروض؛ أما ما حقّقته هذه المنشأة مقابله فيتطلب صلاحية عرض المالية.',
            ),
          ],
        ),
      );

      // The limit is public legal knowledge and is shown.
      expect(hasText(tester, '375,000.000'), isTrue);

      // The figure is not, and neither is the single bit derived from it.
      expect(find.text('Not compared'), findsOneWidget);
      expect(find.byType(LinearProgressIndicator), findsNothing);
      expect(hasText(tester, '412,880'), isFalse);
      expect(hasText(tester, 'needs permission to view finance'), isTrue);
    });
  });

  group('In Arabic', () {
    testWidgets('the denominator and the state are the reader own language', (tester) async {
      await open(tester, _position(), locale: 'ar');

      expect(hasText(tester, 'شركة محتسبة'), isTrue);
      expect(find.text('بلغ الحدّ أو تجاوزه'), findsOneWidget);
      expect(find.text('المبيعات الخاضعة للضريبة'), findsOneWidget);
    });
  });

  group('With no legal entity', () {
    testWidgets('it is a different screen, not a list of limits nobody is measured against', (
      tester,
    ) async {
      await open(tester, _position(), entities: const []);

      expect(find.text('No legal entity for these companies'), findsOneWidget);
      expect(find.text('Limit'), findsNothing);
    });
  });

  group('What it asks the server', () {
    testWidgets('sends no period and no company selection', (tester) async {
      final client = await open(tester, _position());

      // A threshold has no period of its own: each rule states its window and the only question
      // is as at when. Which companies count is the server's answer, not the reader's.
      expect(client.queries['/legal/entities/11/thresholds'], isEmpty);
    });
  });
}
