/// The governance register on a handset — V4 §18.
///
/// Two kinds of fact share this screen and the whole of its job is keeping them apart: what a
/// body decided, and what an authority did about it. §18 says in capitals that the first does not
/// legally incorporate, authorize, transfer ownership or dissolve a company.
///
/// Every test here asks whether one of five things still holds.
///
/// **A recorded act does not read as registered**, and in Arabic above all. «مسجَّل» is precisely
/// the word for registered with an authority, so §18's separation would hold in English and
/// vanish in the default locale with every other test green.
///
/// **An act with no proof says no authority record is held here**, never "not registered". One is
/// a fact about this platform's filing cabinet and the other about the registry.
///
/// **`requirement: unknown` is never shown as a negative.** Nobody has looked, which is not the
/// same as no.
///
/// **`operative_from` is the instrument's own term**, never "in effect from". M5d deliberately
/// gave the act no effective-from column, and a date under that heading rebuilds it where no
/// CHECK can object.
///
/// **A sensitive act's words are withheld and its shape is not.** The kind and the dates say a
/// share transfer was recorded, which is what `sensitive` already says.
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
import 'package:premier_dashboard/ui/screens/legal/governance_screen.dart';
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

/// One act, with only the keys a case cares about replaced.
Map<String, dynamic> _act({
  int id = 1,
  String kind = 'resolution_other',
  String state = 'recorded',
  String? title = 'A resolution of the board',
  String? titleAr = 'قرار من مجلس الإدارة',
  bool masked = false,
  String? decidedOn = '2026-03-04',
  String? body = 'board',
  String? from,
  String? to,
  String requirement = 'unknown',
  List<Map<String, dynamic>> proofs = const [],
}) => {
  'id': id,
  'kind': kind,
  'sensitive': masked,
  'masked': masked,
  'title': masked ? null : title,
  'title_ar': masked ? null : titleAr,
  'particulars': masked ? null : <String, dynamic>{},
  'record_state': state,
  'decided_by_body': body,
  'body_detail': null,
  'decision_mode': 'meeting',
  'decided_on': decidedOn,
  'decided_on_is_unknown': decidedOn == null,
  'operative_from': from,
  'operative_to': to,
  'minute_reference': null,
  'subject_type': null,
  'subject_id': null,
  'content_digest': '0',
  'approval_id': state == 'recorded' ? 41 : null,
  'recorded_at': null,
  'settled_reason': null,
  'settled_at': null,
  'default_requirement': requirement,
  'may_cause': <dynamic>[],
  'registrations': proofs,
};

Map<String, dynamic> _certificate({bool standing = true}) => {
  'id': 7,
  'legal_governance_act_id': 1,
  'outcome': 'registered',
  'standing': standing,
  'requirement': 'required',
  'external_party': 'Department of Economic Development',
  'filed_on': '2026-03-10',
  'registered_on': '2026-03-18',
  'authority_reference': 'CR-2026-88421',
  'instrument_kind': 'certificate',
  'withdrawn_at': standing ? null : '2026-06-01T09:00:00+00:00',
  'withdrawal_reason': standing ? null : 'Transcribed from the wrong filing.',
};

Map<String, dynamic> _standing({
  bool supported = true,
  List<String> problems = const [],
  Map<String, dynamic>? lifecycle,
}) => {
  'data': {
    'existence': {
      'ready': supported,
      'supported': supported,
      'act_id': 1,
      'proof_id': supported ? 7 : null,
      'problems': problems,
    },
    'lifecycle':
        lifecycle ??
        {
          'dissolved': {
            'ready': false,
            'act_id': null,
            'problems': ['a_dissolution_needs_the_registrar_and_not_only_the_board'],
          },
        },
  },
  'meta': <String, dynamic>{},
};

class _Client extends http.BaseClient {
  _Client(this.acts, this.standing, {this.entities = const [1]});

  final Map<String, dynamic> acts;
  final Map<String, dynamic> standing;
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
        path.endsWith('/governance-standing')
            ? standing
            : path.endsWith('/governance-acts')
            ? acts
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

String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

Iterable<String> _texts(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((widget) => plain(widget.data ?? widget.textSpan?.toPlainText() ?? ''));

bool hasText(WidgetTester tester, String needle) =>
    _texts(tester).any((text) => text.contains(needle));

void main() {
  Future<_Client> open(
    WidgetTester tester,
    List<Map<String, dynamic>> rows, {
    String locale = 'en',
    Map<String, dynamic>? standing,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client({'data': rows, 'meta': <String, dynamic>{}}, standing ?? _standing());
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
        home: GovernanceScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  testWidgets('a recorded act is not described as registered', (tester) async {
    await open(tester, [_act()]);

    expect(hasText(tester, 'Recorded on this platform'), isTrue);
    expect(
      hasText(tester, 'Registered on'),
      isFalse,
      reason: 'a record of a decision read as an authority having acted',
    );
  });

  testWidgets('and in Arabic it is not the word for registered with an authority', (tester) async {
    await open(tester, [_act()], locale: 'ar');

    expect(hasText(tester, 'مُدوَّن في هذه المنصة'), isTrue);

    // The whole hazard in one assertion: «مسجَّل» is the word for registered with an authority,
    // so a recorded act carrying it collapses §18's separation in the default locale.
    final stateWords = _texts(tester).where((text) => text.contains('مسجَّل')).toList();

    expect(
      stateWords.every((text) => text.contains('مسجَّل لدى')),
      isTrue,
      reason: 'the only «مسجَّل» on this screen belongs to the proof: $stateWords',
    );
  });

  testWidgets('an act with no proof says no authority record is held, not "not registered"', (
    tester,
  ) async {
    await open(tester, [_act()]);

    expect(hasText(tester, 'No authority record is held here'), isTrue);
    expect(hasText(tester, 'Not registered'), isFalse);
  });

  testWidgets('and an act with one names the counterpart', (tester) async {
    await open(tester, [
      _act(requirement: 'required', proofs: [_certificate()]),
    ]);

    expect(hasText(tester, 'Registered with Department of Economic Development'), isTrue);
    expect(hasText(tester, 'Registration is required'), isTrue);
  });

  testWidgets('a withdrawn proof is not a standing one', (tester) async {
    await open(tester, [
      _act(proofs: [_certificate(standing: false)]),
    ]);

    expect(hasText(tester, 'The authority record held here has been withdrawn'), isTrue);
    expect(hasText(tester, 'Registered with'), isFalse);
  });

  testWidgets('an unknown requirement is never shown as a negative', (tester) async {
    await open(tester, [_act()]);

    expect(hasText(tester, 'Nobody has determined whether this needs registering'), isTrue);
    expect(
      hasText(tester, 'Registration is not required'),
      isFalse,
      reason: 'nobody has looked, which is not the same as no',
    );
  });

  testWidgets('a mandate term is labelled as the instrument\'s own, not as effect', (tester) async {
    await open(tester, [
      _act(kind: 'delegation_of_authority', from: '2026-06-01', to: '2027-05-31'),
    ]);

    // Matched without the apostrophe: the string uses a typographic one, and a test that pins
    // the glyph fails on a typographer's correction rather than on a change of meaning.
    expect(hasText(tester, 'own term'), isTrue);
    expect(
      hasText(tester, 'In effect from'),
      isFalse,
      reason: 'the act carries no effective-from column, deliberately',
    );
  });

  testWidgets('a sensitive act withholds its words and keeps its shape', (tester) async {
    await open(tester, [_act(kind: 'share_transfer', masked: true, decidedOn: '2026-05-12')]);

    expect(hasText(tester, 'The title names parties you may not read.'), isTrue);
    // The shape is still readable: withholding it would make the register private by being
    // unreadable, which is a different thing from masking.
    expect(hasText(tester, 'Share transfer'), isTrue);
    expect(hasText(tester, '12 May 2026'), isTrue);
  });

  testWidgets('every kind and state is a sentence rather than a machine key', (tester) async {
    await open(tester, [
      _act(kind: 'incorporation', state: 'recorded'),
      _act(id: 2, kind: 'share_transfer', state: 'drafted', masked: true),
      _act(id: 3, kind: 'name_change', state: 'superseded'),
    ]);

    for (final key in ['incorporation', 'share_transfer', 'name_change', 'drafted', 'superseded']) {
      expect(hasText(tester, key), isFalse, reason: '"$key" reached the screen as a machine key');
    }

    expect(hasText(tester, 'Incorporation'), isTrue);
    expect(hasText(tester, 'Superseded'), isTrue);
  });

  testWidgets('a company with nothing behind its existence says so, and why', (tester) async {
    await open(tester, [
      _act(),
    ], standing: _standing(supported: false, problems: ['no_authority_has_registered_it']));

    expect(hasText(tester, 'Nothing held here stands behind this company'), isTrue);
    expect(hasText(tester, 'No authority record is held for the incorporation act.'), isTrue);
  });

  testWidgets('a dissolution is shown as needing the registrar and not only the board', (
    tester,
  ) async {
    await open(tester, [_act()]);

    expect(hasText(tester, 'Moves this company could make'), isTrue);
    expect(hasText(tester, 'A dissolution needs the registrar'), isTrue);
  });

  testWidgets('what it asks the server is the register and the standing, and no company', (
    tester,
  ) async {
    final client = await open(tester, [_act()]);

    expect(client.paths.any((path) => path.endsWith('/governance-acts')), isTrue);
    expect(client.paths.any((path) => path.endsWith('/governance-standing')), isTrue);

    // Which entities a reader reaches is the server's answer, so no company selection is sent.
    final acts = client.queries.entries
        .firstWhere((entry) => entry.key.endsWith('/governance-acts'))
        .value;

    expect(acts.containsKey('companies'), isFalse);
  });

  testWidgets('with no legal entity it is a different screen, not an empty register', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });

    final client = _Client(
      {'data': <dynamic>[], 'meta': <String, dynamic>{}},
      _standing(),
      entities: const [],
    );
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = const Size(900, 2400);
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
        home: GovernanceScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    expect(find.text('No legal entity for these companies'), findsOneWidget);
    expect(
      client.paths.any((path) => path.endsWith('/governance-acts')),
      isFalse,
      reason: 'the register was fetched for an entity that does not exist',
    );
  });
}
