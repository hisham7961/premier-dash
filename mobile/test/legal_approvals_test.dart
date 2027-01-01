/// The approval queue on a handset — V4 §4.
///
/// Every test here asks whether one of four things still holds.
///
/// **A button the gate will refuse is worse than no button.** The server answers `may_decide`
/// per row, because an operation needing a second person cannot be decided by whoever raised it;
/// a screen that drew from the reader's permissions instead would offer an act that fails.
///
/// **A decision carries the digest the screen rendered.** Not one looked up afterwards: that
/// would compare the payload with itself and prove nothing.
///
/// **A refusal says which rule turned it down**, in the server's own machine keys, because a
/// sentence composed on the client is a second vocabulary that can only drift.
///
/// **Approving is not acting**, and the sentence saying so is on the screen rather than in a
/// document somebody has to find.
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
import 'package:premier_dashboard/ui/screens/legal/approval_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/approvals_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/request_words.dart';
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

const _digest = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

Map<String, dynamic> _row({
  int id = 41,
  String operation = 'legal.rule_version.activate',
  String label = 'Put a reviewed rule version in force',
  String status = 'pending',
  bool mayDecide = true,
  bool isMine = false,
  bool secondPerson = false,
  bool qualified = true,
  String? requestNote,
  String? decidedBy,
}) => {
  'id': id,
  'operation': operation,
  'operation_label': label,
  'subject_type': 'legal_rule_version',
  'subject_id': 318,
  'subject_version': '2026.01.1',
  'scope_kind': 'global',
  'company_id': null,
  'legal_entity_id': null,
  'status': status,
  'payload_digest': _digest,
  'requested_by': 'Rawan Al-Saleh',
  'requested_at': '2026-12-21T09:12:00+03:00',
  'request_note': requestNote,
  'decided_by': decidedBy,
  'decided_at': decidedBy == null ? null : '2026-12-21T11:40:00+03:00',
  'decision_note': null,
  'decider_qualification': null,
  'expires_at': null,
  'consumed_at': null,
  'needs_a_second_person': secondPerson,
  'needs_a_stated_qualification': qualified,
  'may_decide': mayDecide && status == 'pending',
  'is_mine': isMine,
};

Map<String, dynamic> _queue(List<Map<String, dynamic>> rows) => {
  'data': rows,
  'meta': {
    'statuses': const ['pending', 'approved', 'rejected', 'withdrawn', 'superseded'],
    'operations': const <dynamic>[],
    'pending': rows.where((r) => r['status'] == 'pending').length,
    'may_decide': const ['legal.rule_version.activate'],
    'note': 'Approving a request grants the authority to carry it out. It does not carry it out.',
  },
};

class _Client extends http.BaseClient {
  _Client(this.queue, {this.refusal = const [], this.withheld = false});

  final Map<String, dynamic> queue;

  /// The machine keys a decision is turned down with, when the fixture refuses one.
  final List<String> refusal;

  /// Whether the server withholds the payload from this reader.
  final bool withheld;

  final posts = <String, Map<String, dynamic>>{};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path.startsWith('/legal/approvals/')) {
      final body = request is http.Request && request.body.isNotEmpty
          ? jsonDecode(request.body) as Map<String, dynamic>
          : <String, dynamic>{};
      posts[path] = body;

      if (refusal.isNotEmpty) {
        return _answer(
          {'message': 'This decision could not be recorded.', 'problems': refusal},
          request,
          422,
        );
      }

      return _answer({'data': _row(status: 'approved', mayDecide: false)}, request);
    }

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
      '/legal/approvals' => queue,
      _ =>
        path.startsWith('/legal/approvals/')
            ? {
                'data': {
                  ...(queue['data'] as List).first as Map<String, dynamic>,
                  'payload': withheld ? null : {'rate': '5', 'unit': 'percent'},
                  'summary': [
                    if (!withheld) ...?((queue['data'] as List).first as Map)['states'] as List?,
                    if (!withheld)
                      {
                        'label': {'en': 'What it states', 'ar': 'ما تنصّ عليه'},
                        'kind': 'words',
                        'text': {'en': 'A rate of 5%', 'ar': 'نسبة 5%'},
                      },
                  ],
                  'payload_withheld_because': withheld
                      ? 'the_operation_is_decided_by_somebody_else'
                      : null,
                  'events': [
                    {
                      'action': 'requested',
                      'from_status': null,
                      'to_status': 'pending',
                      'actor': 'Rawan Al-Saleh',
                      'note': null,
                      'because': <dynamic>[],
                      'at': '2026-12-21T09:12:00+03:00',
                    },
                    {
                      'action': 'refused',
                      'from_status': 'pending',
                      'to_status': 'approved',
                      'actor': 'Rawan Al-Saleh',
                      'note': null,
                      'because': [
                        {
                          'code': 'digest_mismatch',
                          'en': 'What you were shown has changed since.',
                          'ar': 'تغيّر ما عُرض عليك.',
                        },
                      ],
                      'at': '2026-12-21T10:12:00+03:00',
                    },
                  ],
                },
              }
            : {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

    return _answer(body, request);
  }

  http.StreamedResponse _answer(
    Map<String, dynamic> body,
    http.BaseRequest request, [
    int code = 200,
  ]) => http.StreamedResponse(
    Stream.value(utf8.encode(jsonEncode(body))),
    code,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

Iterable<String> _texts(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((widget) => plain(widget.data ?? widget.textSpan?.toPlainText() ?? ''));

bool hasText(WidgetTester tester, String needle) =>
    _texts(tester).any((text) => text.contains(needle));

void main() {
  Future<_Client> open(
    WidgetTester tester,
    Map<String, dynamic> queue, {
    String locale = 'en',
    List<String> refusal = const [],
    bool withheld = false,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client(queue, refusal: refusal, withheld: withheld);
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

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
        home: ApprovalsScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  group('The queue', () {
    testWidgets('shows what is waiting and says that approving is not acting', (tester) async {
      await open(tester, _queue([_row(requestNote: 'Checked against the gazette.')]));

      expect(find.text('Put a reviewed rule version in force'), findsOneWidget);
      expect(find.text('Waiting'), findsWidgets);
      expect(hasText(tester, '1 waiting'), isTrue);

      // The server's own sentence, printed rather than composed: a reader who approves a rule
      // version and then wonders why it is not in force has been failed by this screen.
      expect(hasText(tester, 'does not carry it out'), isTrue);
      expect(hasText(tester, 'Checked against the gazette'), isTrue);
    });

    testWidgets('offers no decision on a row the gate would refuse', (tester) async {
      await open(
        tester,
        _queue([_row(mayDecide: false, isMine: true, secondPerson: true, qualified: false)]),
      );

      // The sentence the server's per-row answer implies, and no decision offered on the row.
      expect(hasText(tester, 'needs a second person'), isTrue);
      expect(find.text('Read and decide'), findsNothing);

      // Their own request can still be withdrawn, and its row leads to where that is done.
      await tester.tap(find.text('Put a reviewed rule version in force'));
      await tester.pumpAndSettle();
      expect(find.text('Withdraw'), findsOneWidget);
      expect(find.text('Approve'), findsNothing);
    });

    testWidgets('says so when the authority is somebody else entirely', (tester) async {
      await open(tester, _queue([_row(mayDecide: false)]));

      expect(hasText(tester, 'needs an authority you do not hold'), isTrue);
      expect(find.text('Read and decide'), findsNothing);
      expect(find.text('Open'), findsNothing);
    });

    testWidgets('a list that was cut says how many wait, also where none waits for this reader', (
      tester,
    ) async {
      final queue = _queue([_row(mayDecide: false), _row(id: 42, mayDecide: false)]);
      (queue['meta'] as Map)
        ..['pending'] = 130
        ..['more'] = true;
      await open(tester, queue);

      expect(hasText(tester, '130 waiting'), isTrue);
    });

    testWidgets('an empty queue is a sentence, not a blank screen', (tester) async {
      await open(tester, _queue(const []));

      expect(find.text('Nothing is waiting'), findsOneWidget);
      expect(hasText(tester, 'needs an authorised decision'), isTrue);
    });
  });

  group('What a request comes to', () {
    Map<String, dynamic> line(String label, [String kind = 'text']) => {
      'label': {'en': label, 'ar': label},
      'kind': kind,
      'text': {'en': label, 'ar': label},
    };

    test('the matter, whose it is and what becomes of it come before the facts', () {
      final decided = decidedOf([
        line('Obligation'),
        line('Version'),
        line('For'),
        line('Place'),
        line('Amount', 'money'),
        line('To be replaced with'),
        line('Reason given', 'typed'),
        line('Until', 'day'),
      ]);
      Object? en(Map<String, dynamic>? one) => (one?['label'] as Map?)?['en'];

      expect(en(decided.what), 'Obligation');
      expect(en(decided.whose), 'For');
      expect(en(decided.amount), 'Amount');
      expect(decided.becomes.map(en), ['To be replaced with']);
      expect(decided.why.map(en), ['Reason given']);
      expect(decided.facts.map(en), ['Until']);
      expect(decided.usual.map(en), ['Version', 'Place']);
    });

    test('a label nobody knows here is never folded, and no line is lost', () {
      final lines = [line('About'), line('Something new'), line('Version'), line('For')];
      final decided = decidedOf(lines);

      expect(decided.facts, [lines[1], lines[2]]);
      expect(decided.usual, isEmpty);
    });
  });

  group('Deciding', () {
    testWidgets('shows the payload before the buttons', (tester) async {
      await open(tester, _queue([_row()]));

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();

      // The digest check only means anything if the decider saw what they are deciding.
      expect(find.text('What is being decided'), findsOneWidget);
      expect(hasText(tester, 'What it states'), isTrue);
      expect(hasText(tester, 'A rate of 5%'), isTrue);
      expect(find.text('Approve'), findsOneWidget);
      expect(find.text('Refuse'), findsOneWidget);

      // And what is signed, name by name, one press away.
      expect(find.textContaining('rate: 5'), findsNothing);
      await tester.tap(find.text('History'));
      await tester.pumpAndSettle();
      expect(find.textContaining('rate: 5'), findsWidgets);
    });

    testWidgets(
      'a request that says only what kind of thing it is about is called as in the list',
      (tester) async {
        await open(
          tester,
          _queue([
            {
              ..._row(),
              'about': {'en': 'FY2026-Q2', 'ar': 'FY2026-Q2'},
              'states': [
                {
                  'label': {'en': 'About', 'ar': 'بشأن'},
                  'kind': 'text',
                  'text': {'en': 'Quarter', 'ar': 'ربع سنة'},
                },
              ],
            },
          ]),
        );
        final sheet = find.byType(ApprovalSheet);
        await tester.tap(find.text('Read and decide'));
        await tester.pumpAndSettle();

        final own = find.descendant(of: sheet, matching: find.textContaining('FY2026-Q2'));
        final kind = find.descendant(of: sheet, matching: find.text('Quarter'));
        expect(own, findsOneWidget);
        expect(kind, findsOneWidget);
        expect(tester.getTopLeft(own).dy, lessThan(tester.getTopLeft(kind).dy));
      },
    );

    testWidgets('its history says in words why an attempt was turned down', (tester) async {
      await open(tester, _queue([_row()]));

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('history')));
      await tester.pumpAndSettle();

      expect(find.text('Turned down'), findsOneWidget);
      expect(hasText(tester, 'What you were shown has changed since.'), isTrue);
      expect(hasText(tester, 'digest_mismatch'), isFalse);
    });

    testWidgets('sends back the digest the screen rendered', (tester) async {
      final client = await open(tester, _queue([_row()]));

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Approve'));
      await tester.pumpAndSettle();

      final body = client.posts['/legal/approvals/41/approval'];

      expect(body, isNotNull);
      expect(body!['seen_digest'], _digest);
    });

    testWidgets('asks for a qualification only where the operation needs one', (tester) async {
      await open(tester, _queue([_row(qualified: false)]));

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();

      expect(find.text('Your qualification to decide this'), findsNothing);
      expect(find.text('Note'), findsOneWidget);
    });

    testWidgets('says why, where the payload is not this reader to see', (tester) async {
      // The server serves a payload to whoever may act on the operation and to the requester who
      // wrote it, and withholds it from everybody else who may open the centre. An empty box would
      // read as a request about nothing, so the reason stands in the payload's own place.
      await open(tester, _queue([_row()]), withheld: true);

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();

      expect(find.text('What is being decided'), findsOneWidget);
      expect(
        hasText(tester, 'holding a permission you do not'),
        isTrue,
        reason: 'the reason stands where the payload would have been',
      );
      // And nothing is invented in its place.
      expect(hasText(tester, 'rate: 5'), isFalse);
    });

    testWidgets('a refusal names the rule that turned it down', (tester) async {
      await open(tester, _queue([_row()]), refusal: const ['digest_mismatch']);

      await tester.tap(find.text('Read and decide'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Approve'));
      await tester.pumpAndSettle();

      // The gate's own machine key, turned into the reader's language by the dictionary rather
      // than by a sentence composed where the request was made.
      expect(hasText(tester, 'What is being decided changed after you opened it.'), isTrue);
    });
  });

  group('In Arabic', () {
    testWidgets("the state and the refusal are the reader's own language", (tester) async {
      await open(tester, _queue([_row(mayDecide: false)]), locale: 'ar');

      expect(find.text('بانتظار القرار'), findsWidgets);
      expect(hasText(tester, 'لا تملكها'), isTrue);
    });
  });
}
