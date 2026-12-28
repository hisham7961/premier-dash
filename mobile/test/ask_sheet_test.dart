/// The contextual assistant on the handset, as the phone draws it and as the phone asks.
///
/// `ask_about_test.dart` holds the payload. This holds the screen: that a button appears only
/// where the server offered the kind, that pressing an action sends the key rather than a
/// sentence, that the chip over the reader's question is the server's label and not the one
/// this app had locally, and that a refusal is read out in the server's own words.
///
/// The last is the one worth having a test for. A refusal here arrives as a validation error
/// on `context`, and the obvious implementation shows a generic "something went wrong" — which
/// in this product is the difference between "you may not open that record" and "the assistant
/// is broken".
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
import 'package:premier_dashboard/models/ask_about.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/ask_sheet.dart';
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

/// Answers `/ai/capabilities` and `/ai/conversations/ask`, and records what it was sent.
class _AskClient extends http.BaseClient {
  _AskClient({this.offers = const ['product', 'dashboard'], this.refuse = false});

  final List<String> offers;

  /// Answer the ask with the refusal the server gives for a subject the reader cannot open.
  final bool refuse;

  final List<Map<String, dynamic>> asked = [];

  /// The language each capability request was made in, in order.
  final List<String> capabilityCalls = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (path == '/auth/me') return _json(_fixture('me'), 200, request);

    if (path == '/ai/capabilities') {
      final locale = request.headers['X-Locale'] ?? 'en';
      capabilityCalls.add(locale);
      final arabic = locale.startsWith('ar');

      return _json(
        {
          'data': {
            'ask_about': {
              'kinds': offers,
              'intents': {
                'product': ['analyse', 'risks'],
                'dashboard': ['analyse'],
              },
              // Composed by the server in the reader's own language, which is what makes a
              // cached copy wrong the moment the reader switches.
              'labels': arabic
                  ? {'analyse': 'حلّل هذا', 'risks': 'ما الذي يستدعي الانتباه؟'}
                  : {'analyse': 'Analyse this', 'risks': 'What should worry me?'},
              'nouns': arabic
                  ? {'product': 'المنتج', 'dashboard': 'لوحة المعلومات'}
                  : {'product': 'product', 'dashboard': 'dashboard'},
            },
          },
        },
        200,
        request,
      );
    }

    if (path == '/ai/conversations/ask') {
      final sent = request is http.Request
          ? (jsonDecode(request.body) as Map).cast<String, dynamic>()
          : <String, dynamic>{};
      asked.add(sent);

      if (refuse) {
        return _json(
          {
            'message': 'That is not something you can ask about here.',
            'errors': {
              'context': ['That is not something you can ask about here.'],
            },
          },
          422,
          request,
        );
      }

      return _json(
        {
          'data': {
            'conversation': {'id': 7, 'title': 'Nitrile gloves', 'message_count': 2},
            'question': {
              'id': 11,
              'role': 'user',
              'state': 'answered',
              'content': 'Analyse the product on my screen.',
              'blocks': <dynamic>[],
              'sources': <dynamic>[],
              // The server's label, off the record — deliberately not the one the button was
              // drawn with, so a test can tell which of the two reached the screen.
              'asked_about': {
                'kind': 'product',
                'id': '412',
                'label': 'Nitrile gloves',
                'reference': 'GLV-1',
                'range': {'preset': 'last_30_days', 'start': '2026-11-15', 'end': '2026-12-14'},
                'currency': 'KWD',
                'tax': 'excluding',
              },
            },
            'message': {
              'id': 12,
              'role': 'assistant',
              'state': 'answered',
              'content': 'It sold 1,200 units.',
              'blocks': [
                {'type': 'paragraph', 'text': 'It sold 1,200 units.'},
              ],
              'sources': <dynamic>[],
              'tool_calls': 2,
            },
          },
        },
        201,
        request,
      );
    }

    return _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, 200, request);
  }

  http.StreamedResponse _json(Map<String, dynamic> body, int status, http.BaseRequest request) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        status,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  setUpAll(loadTestFonts);

  late AuthController auth;
  late FiltersController filters;
  late _AskClient client;

  Future<void> start({
    List<String> offers = const ['product', 'dashboard'],
    bool refuse = false,
  }) async {
    // The capability report is cached for the signed-in reader, and these tests sign the same
    // reader in over and over with a different answer behind them each time.
    forgetAskCapability();

    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    client = _AskClient(offers: offers, refuse: refuse);
    auth = AuthController(store: _FakeStore(), httpClient: client);
    filters = FiltersController()..currency = 'KWD';
    await auth.bootstrap(biometricRequired: false);
  }

  Future<void> open(
    WidgetTester tester, {
    String kind = AskSubject.product,
    String locale = 'en',
  }) async {
    tester.view.physicalSize = const Size(900, 2000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    // The app keeps the two in step (`app.dart` does this on every settings change), and the
    // action labels come back composed in whichever language the request named.
    auth.setApiLocale(locale);

    await tester.pumpWidget(
      MaterialApp(
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        theme: withTestFont(AppTheme.light()),
        home: Scaffold(
          body: Center(
            child: AskAboutButton(
              auth: auth,
              filters: filters,
              // The label the screen has locally. The chip must not show this.
              subject: AskSubject(kind: kind, id: '412', label: 'The product page'),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('a kind the server did not offer draws no button at all', (tester) async {
    await start(offers: const ['dashboard']);
    await open(tester);

    // Absent, not disabled: a control that is always there and always refuses teaches the
    // reader to stop reading the row it sits in.
    expect(find.text('Ask about this'), findsNothing);
  });

  testWidgets('a kind the server offered draws the button and its actions', (tester) async {
    await start();
    await open(tester);

    expect(find.text('Ask about this'), findsOneWidget);

    await tester.tap(find.text('Ask about this'));
    await tester.pumpAndSettle();

    // The actions the server listed for this kind, with the server's own labels. The
    // dashboard's single action is not among them.
    expect(find.text('Analyse this'), findsOneWidget);
    expect(find.text('What should worry me?'), findsOneWidget);
    expect(find.text('Ask about what is on this screen'), findsOneWidget);
  });

  testWidgets('pressing an action sends the key and the subject, and no question text', (
    tester,
  ) async {
    await start();
    await open(tester);
    await tester.tap(find.text('Ask about this'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Analyse this'));
    await tester.pumpAndSettle();

    expect(client.asked, hasLength(1));
    final sent = client.asked.single;

    expect(sent['intent'], 'analyse');
    expect(sent['question'], isNull, reason: 'the server writes the question, not the handset');
    expect((sent['context'] as Map)['kind'], 'product');
    expect((sent['context'] as Map)['id'], '412');
    expect(((sent['context'] as Map)['range'] as Map)['preset'], 'last_30_days');
    expect((sent['context'] as Map)['currency'], 'KWD');
    expect((sent['context'] as Map).containsKey('label'), isFalse);
    expect((sent['context'] as Map).containsKey('companies'), isFalse);
  });

  testWidgets('the chip over the question is the label the server read, not the page title', (
    tester,
  ) async {
    await start();
    await open(tester);
    await tester.tap(find.text('Ask about this'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Analyse this'));
    await tester.pumpAndSettle();

    // The record's own name and reference, the currency, and the period the answer was
    // actually computed over — all four off the server's reply.
    //
    // The reference is its own run inside the line, so that a narrow screen cannot break it
    // at its hyphens and turn one code into what reads as two.
    expect(find.textContaining('Nitrile gloves'), findsOneWidget);
    expect(find.text('GLV-1'), findsOneWidget);
    // Strengthened: this asserted `'2026-11-15 → 2026-12-14'`, the raw interpolation of two
    // ISO dates around an arrow, and so held that defect in place. The pair bypassed
    // `Formats` altogether, and in an Arabic paragraph the bidi algorithm swaps their two
    // numeric runs — the line reads end-to-start with the arrow pointing away from the end
    // date. The period is now localised and carried as one isolated run.
    expect(find.textContaining('15 Nov 2026'), findsOneWidget);
    expect(find.textContaining('14 Dec 2026'), findsOneWidget);
    expect(find.textContaining('→'), findsNothing);
    expect(find.text('KWD'), findsOneWidget);

    // The answer, and the question the server composed rather than the button's label.
    expect(find.text('It sold 1,200 units.'), findsOneWidget);
    expect(find.text('Analyse the product on my screen.'), findsOneWidget);

    // The heading of the sheet is still the screen's own title, which is a different claim:
    // it names what is behind the sheet, not what the server resolved.
    expect(find.text('The product page'), findsOneWidget);
  });

  testWidgets('a refused subject is reported in the server’s own words', (tester) async {
    await start(refuse: true);
    await open(tester);
    await tester.tap(find.text('Ask about this'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Analyse this'));
    await tester.pumpAndSettle();

    expect(find.text('That is not something you can ask about here.'), findsOneWidget);

    // And the question does not sit on screen looking answered.
    expect(find.text('It sold 1,200 units.'), findsNothing);
  });

  testWidgets('a typed question of one character is not sent', (tester) async {
    await start();
    await open(tester);
    await tester.tap(find.text('Ask about this'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'a');
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Signs.send));
    await tester.pumpAndSettle();

    expect(client.asked, isEmpty);
  });

  testWidgets('Arabic draws the Arabic furniture and the server’s Arabic labels', (tester) async {
    await start();
    await open(tester, locale: 'ar');

    expect(find.text('اسأل عن هذا'), findsOneWidget);

    await tester.tap(find.text('اسأل عن هذا'));
    await tester.pumpAndSettle();

    // The furniture is this app's. The action labels are the server's, asked for in Arabic
    // and shown as they came back: the client never translates them itself.
    expect(find.text('اسأل عن'), findsOneWidget);
    expect(find.text('حلّل هذا'), findsOneWidget);
  });

  testWidgets('switching language re-reads the labels rather than keeping the old ones', (
    tester,
  ) async {
    await start();
    await open(tester);

    expect(client.capabilityCalls, ['en']);
    expect(find.text('Ask about this'), findsOneWidget);

    // What the settings screen does: the same reader, the same session, a different
    // language. The report is held against the reader, and its labels are prose.
    auth.setApiLocale('ar');
    await open(tester, locale: 'ar');

    expect(client.capabilityCalls, ['en', 'ar']);

    await tester.tap(find.text('اسأل عن هذا'));
    await tester.pumpAndSettle();

    expect(find.text('حلّل هذا'), findsOneWidget);
    expect(find.text('Analyse this'), findsNothing);
  });
}
