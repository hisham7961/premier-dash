/// What this app opens to a reader is what the server says, for as long as it says so.
///
/// The server names the pages with `/auth/me` and marks every answer with the rights it was given
/// under. A right taken away takes the page away while it is open; an answer given under other rights,
/// or on its way when another company was chosen, is dropped and asked for again; a server of the
/// release before names nothing, and is read as it was then.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/reader_pages.dart';
import 'package:premier_dashboard/models/records.dart' show SessionUser;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/head.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/widgets/own_page.dart';
import 'package:premier_dashboard/ui/widgets/reading.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'legal_screen.dart';
import 'reader_pages.dart';
import 'strategy_still_to_come.dart';
import 'workforce_still_to_come.dart';

class _Store extends SecureStore {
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

/// A server whose rights change while the app is open.
class _Server extends http.BaseClient {
  List<String> held = ['finance.view', 'sales.view'];

  /// The mark of the release that has one. Null on the release before.
  String? get mark => namesPages ? held.join('+') : null;
  bool namesPages = true;

  /// What `/auth/me` answers with instead, for one that cannot be read.
  int? refusesToSay;

  final asked = <String>[];

  /// Answers held back, by the path they are to. Each keeps the rights it was asked under.
  final onTheirWay = <String, Completer<void>>{};

  int timesAsked(String question) => asked.where((one) => one == question).length;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    asked.add('${request.method} $path');
    final under = mark;
    final figure = 'figure of ${held.join('+')}';
    final late = onTheirWay.remove(path);
    if (late != null) await late.future;

    final user = <String, dynamic>{
      'id': 1,
      'name': 'Reader',
      'permissions': held,
      'companies': const [
        {'id': 1, 'name': 'First Trading'},
        {'id': 2, 'name': 'Second Trading'},
      ],
    };
    final (status, body) = switch (path) {
      '/auth/me' when refusesToSay != null => (refusesToSay!, {'message': 'Unavailable'}),
      '/auth/me' => (
        200,
        {
          'data': namesPages ? {...withPages(user), 'authority': mark} : user,
        },
      ),
      _ when path.startsWith('/auth/pages/') => (200, whyClosed(path.split('/').last, held)),
      _ => (200, {'data': figure}),
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
        'x-authority': ?under,
      },
      request: request,
    );
  }
}

/// A page with something typed on it and a figure the server is asked for.
class _Page extends StatefulWidget {
  const _Page(this.auth);

  final AuthController auth;

  @override
  State<_Page> createState() => _PageState();
}

class _PageState extends State<_Page> {
  @override
  Widget build(BuildContext context) => Scaffold(
    body: Column(
      children: [
        const TextField(),
        Expanded(
          child: AsyncView<String>(
            load: () async => '${((await widget.auth.api.get('/finance')) as Map)['data']}',
            builder: (context, figure, _) => Text(figure),
          ),
        ),
      ],
    ),
  );
}

void main() {
  late _Server server;
  late AuthController auth;
  late FiltersController filters;

  Future<void> signIn([void Function(_Server server)? as]) async {
    SharedPreferences.setMockInitialValues({'premier.server_base': 'https://fixtures.test/api/v1'});
    server = _Server();
    as?.call(server);
    filters = FiltersController();
    auth = AuthController(store: _Store(), httpClient: server)
      ..companiesInScope = (() => filters.companyIds)
      ..companiesOnShow = (() => filters.companiesOnShow);
    await auth.bootstrap(biometricRequired: false);
    filters.setAvailable(auth.user!.companies, landing: const [1]);
    server.asked.clear();
  }

  group('the table', () {
    test('has the same pages at the same addresses as the server', () {
      const waits = {...strategyStillToCome, ...workforceStillToCome};
      // What is still to come, on either side, is named one by one and stands there no longer than that.
      expect(waits.where(pageAddresses.containsKey), isEmpty);
      expect(workforceAheadOfTheServer.where(serverPages.containsKey), isEmpty);
      expect({...pageAddresses}..removeWhere((id, _) => workforceAheadOfTheServer.contains(id)), {
        for (final MapEntry(key: id, value: page) in serverPages.entries)
          if (page['address'] != null && !waits.contains(id)) id: page['address'],
      });
    });

    test('finds the page of a link, and none for an address of nobody', () {
      expect(pageAt('/legal/filings/12'), 'legal.filing');
      expect(pageAt('/legal/filings/adjustments'), 'legal.filing.adjustments');
      expect(pageAt('/orders/7'), 'order');
      // A part of a company's page and a page of its own beside it read alike.
      expect(pageAt('/legal/entities/7/people'), 'legal.entity');
      expect(pageAt('/legal/entities/7/from-file'), 'legal.entity-file');
      expect(pageAt('/legal/entities/7/on'), 'legal.entity-day');
      expect(pageAt('/nowhere/at/all'), isNull);
    });

    test('knows every page of the center by a page of the server', () {
      for (final module in LegalModule.values) {
        expect(serverPages[module.page]?['address'], module.address, reason: module.name);
      }
      for (final id in askedBefore.keys) {
        expect(serverPages, contains(id), reason: id);
      }
    });
  });

  test('nothing that leads to a page asks for a permission in order to offer it', () {
    // Choosing several companies at once and saving a file are acts, and no page of their own.
    const acts = {'reports.view_combined', 'reports.export'};

    for (final file in const [
      'screens/shell_screen.dart',
      'screens/settings_screen.dart',
      'screens/search_screen.dart',
      'screens/named_pages.dart',
      'screens/dashboards_screen.dart',
      'screens/notice_pieces.dart',
      'screens/account_pieces.dart',
      'screens/legal/legal_modules.dart',
      'screens/legal/legal_nav.dart',
      'screens/legal/legal_links.dart',
      'screens/legal/legal_records.dart',
      'screens/legal/legal_pages.dart',
      'screens/legal/portal_screen.dart',
      'screens/legal/report_line.dart',
      'screens/consolidation/group_links.dart',
      'widgets/ranking.dart',
      'screens/center/center.dart',
      'screens/center/center_nav.dart',
      'screens/center/center_frame.dart',
      'screens/strategy/strategy_modules.dart',
      'screens/strategy/strategy_links.dart',
      'screens/strategy/strategy_nav.dart',
      'screens/strategy/strategy_page.dart',
      'screens/strategy/view_bar.dart',
      'screens/workforce/workforce_modules.dart',
      'screens/workforce/workforce_links.dart',
      'screens/workforce/workforce_nav.dart',
      'screens/workforce/workforce_page.dart',
      'screens/workforce/office_bar.dart',
      'screens/workforce/closed_office.dart',
      'screens/enterprise/enterprise_modules.dart',
      'screens/enterprise/enterprise_links.dart',
      'screens/enterprise/enterprise_nav.dart',
      'screens/enterprise/enterprise_page.dart',
    ]) {
      final asked = RegExp(r"\b(?:can|may|canAt|canSomewhere)\('([\w.]+)'")
          .allMatches(File('lib/ui/$file').readAsStringSync());

      expect({for (final one in asked) one[1]!}.difference(acts), isEmpty, reason: file);
    }
  });

  group('a page', () {
    test('is what the server named, whatever permission stands beside it', () {
      final reader = SessionUser.from({
        'id': 1,
        'name': '',
        'permissions': ['finance.view'],
        'pages': {
          'sales': {'state': 'open'},
          'legal.risks': {'state': 'off'},
          'finance': {
            'state': 'partial',
            'parts': [
              {
                'part': 'latePayers',
                'name': {'en': 'Slow payers', 'ar': 'المتأخرون'},
                'needs': [
                  {
                    'permission': 'finance.view_receivables',
                    'name': {'en': 'Receivables', 'ar': 'المستحقات'},
                  },
                ],
              },
            ],
          },
        },
      });

      expect(reader.opens('sales'), isTrue);
      expect(reader.opens('payments'), isFalse);
      expect(reader.opens('legal.risks'), isFalse, reason: 'it is turned off');
      expect(reader.opens('finance'), isTrue);
      expect(reader.closedPart('finance', 'latePayers')!.needs.single['en'], 'Receivables');
      expect(reader.closedPart('sales', 'analysis'), isNull);
    });

    test('is what this app asked for before, on a server of the release before', () {
      final reader = SessionUser.from({
        'id': 1,
        'name': '',
        'permissions': ['finance.view', 'legal.view'],
      });

      expect(reader.pages, isNull);
      expect(reader.opens('finance'), isTrue);
      expect(reader.opens('legal.overview'), isTrue);
      expect(reader.opens('sales'), isFalse);
      expect(reader.closedPart('finance', 'latePayers'), isNotNull);
    });
  });

  group('an answer under other rights', () {
    test('is dropped, the menus are read again, and it is asked for once more', () async {
      await signIn();
      server.held = ['sales.view'];

      expect(await auth.api.get('/sales'), {'data': 'figure of sales.view'});
      expect(server.asked, ['GET /sales', 'GET /auth/me', 'GET /sales']);
      expect(auth.user!.opens('finance'), isFalse);
      expect(auth.user!.opens('sales'), isTrue);

      // The rights are known now, and the next answer is only read.
      server.asked.clear();
      await auth.api.get('/sales');
      expect(server.asked, ['GET /sales']);
    });

    test('that comes late does not take the place of what was asked since', () async {
      await signIn();
      final late = server.onTheirWay['/sales'] = Completer<void>();
      final first = auth.api.get('/sales');
      await pumpEventQueue();
      server.held = ['sales.view'];
      await auth.api.get('/sales');
      late.complete();

      expect(await first, {'data': 'figure of sales.view'});
    });

    test('says what was written once, and never writes it again', () async {
      await signIn();
      server.held = ['sales.view'];

      expect(await auth.api.post('/targets'), {'data': 'figure of sales.view'});
      expect(server.timesAsked('POST /targets'), 1);
      expect(server.timesAsked('GET /auth/me'), 1);
      expect(auth.user!.opens('finance'), isFalse);
    });

    test('is not shown where the rights could not be read', () async {
      await signIn();
      server
        ..held = ['sales.view']
        ..refusesToSay = 503;

      await expectLater(auth.api.get('/sales'), throwsA(isA<ApiException>()));
      // What was written stands all the same, and says so.
      expect(await auth.api.post('/targets'), {'data': 'figure of sales.view'});
    });

    test('is any answer at all, on a server that marks none', () async {
      await signIn((server) => server.namesPages = false);
      server.held = ['sales.view'];

      expect(await auth.api.get('/sales'), {'data': 'figure of sales.view'});
      expect(server.asked, ['GET /sales']);
    });
  });

  group('the rights are read again', () {
    test('when the app is looked at after a while, and not at every glance', () async {
      await signIn();
      server.held = ['sales.view'];

      await auth.lookedAtAgain(at: DateTime.now().add(const Duration(minutes: 1)));
      expect(server.asked, isEmpty);
      expect(auth.user!.opens('finance'), isTrue);

      await auth.lookedAtAgain(at: DateTime.now().add(const Duration(minutes: 6)));
      expect(server.asked, ['GET /auth/me']);
      expect(auth.user!.opens('finance'), isFalse);
    });

    test('and stay as they were where nothing answers', () async {
      await signIn();
      server.refusesToSay = 503;

      await auth.lookedAtAgain(at: DateTime.now().add(const Duration(minutes: 6)));
      await auth.choseCompanies();

      expect(auth.user!.opens('finance'), isTrue);
    });

    test('once for everything that asks at the same moment', () async {
      await signIn();
      await Future.wait([auth.choseCompanies(), auth.reread(), auth.reread()]);

      expect(server.asked, ['GET /auth/me']);
    });
  });

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 8; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 2)));
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  Future<void> open(WidgetTester tester, {void Function(_Server server)? as}) async {
    await tester.runAsync(() => signIn(as));
    await tester.pumpWidget(
      MaterialApp(
        key: UniqueKey(),
        theme: AppTheme.light(),
        locale: const Locale('en'),
        supportedLocales: const [Locale('en'), Locale('ar')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        builder: (context, child) => ReadingScope(auth: auth, filters: filters, child: child!),
        home: OwnPage(auth: auth, page: 'finance', called: 'nav.finance', child: _Page(auth)),
      ),
    );
    await settle(tester);
  }

  testWidgets('a right taken away takes the open page away, and says what it needs', (
    tester,
  ) async {
    await open(tester);
    expect(find.text('figure of finance.view+sales.view'), findsOneWidget);

    server.held = ['sales.view'];
    // Somewhere else in the app something is asked for.
    await tester.runAsync(() => auth.api.get('/sales'));
    await settle(tester);

    expect(find.byType(_Page), findsNothing);
    expect(
      find.textContaining(const Strings(Locale('en'))('permissions.named.finance.view')),
      findsOneWidget,
    );
    expect(find.textContaining('finance.view'), findsNothing);
    // Which page it was stays over what is said of it.
    expect(find.widgetWithText(HeadBar, 'Finance'), findsOneWidget);
    expect(server.asked.last, 'GET /auth/pages/finance');
  });

  testWidgets('a right given back while the page says it is closed opens it', (tester) async {
    await open(tester, as: (server) => server.held = ['sales.view']);
    expect(find.byType(_Page), findsNothing);

    server.held = ['finance.view', 'sales.view'];
    await tester.runAsync(() => auth.api.get('/sales'));
    await settle(tester);

    expect(find.text('figure of finance.view+sales.view'), findsOneWidget);
  });

  testWidgets('a page that stays theirs keeps what was typed, and asks for its figures again', (
    tester,
  ) async {
    await open(tester);
    await tester.enterText(find.byType(TextField), 'half a sentence');

    server.held = ['finance.view'];
    await tester.runAsync(() => auth.api.get('/sales'));
    await settle(tester);

    expect(find.text('half a sentence'), findsOneWidget);
    expect(find.text('figure of finance.view'), findsOneWidget);
    expect(find.text('figure of finance.view+sales.view'), findsNothing);
  });

  testWidgets('another company chosen with an answer on its way does not show that answer', (
    tester,
  ) async {
    final late = Completer<void>();
    await open(tester, as: (server) => server.onTheirWay['/finance'] = late);
    expect(find.textContaining('figure of'), findsNothing);

    server.held = ['finance.view'];
    filters.setCompanies({2});
    await tester.runAsync(auth.choseCompanies);
    await settle(tester);
    expect(find.text('figure of finance.view'), findsOneWidget);

    late.complete();
    await settle(tester);
    expect(find.text('figure of finance.view'), findsOneWidget);
    expect(find.text('figure of finance.view+sales.view'), findsNothing);
  });

  testWidgets('a server of the release before is asked nothing it does not know', (tester) async {
    await open(
      tester,
      as: (server) => server
        ..namesPages = false
        ..held = ['sales.view'],
    );

    expect(find.byType(_Page), findsNothing);
    expect(server.asked, isEmpty);
    expect(find.byType(StateBlock), findsOneWidget);
  });

  for (final (locale, name) in const [('en', 'Section forecast'), ('ar', 'قسم forecast')]) {
    testWidgets('a closed section stands in its place by its name and is not asked for ($locale)', (
      tester,
    ) async {
      const limits = '/legal/entities/1/thresholds';
      const answer = {'data': <String, dynamic>{}, 'meta': <String, dynamic>{}};

      final closed = await openLegalScreen(
        tester,
        LegalModule.thresholds,
        locale: locale,
        answers: {limits: answer},
      );
      expect(closed.says(name), isTrue);
      expect([for (final one in closed.asked) one.path], isNot(contains('$limits/forecast')));

      final open = await openLegalScreen(
        tester,
        LegalModule.thresholds,
        locale: locale,
        permissions: ['legal.view', ...listOfNeeds('legal.thresholds', 'forecast')],
        answers: {limits: answer, '$limits/forecast': answer},
      );
      expect(open.says(name), isFalse);
      expect([for (final one in open.asked) one.path], contains('$limits/forecast'));
    });
  }
}

/// What a section asks for beside its page.
List<String> listOfNeeds(String page, String part) => [
  for (final one in (serverPages[page]!['parts'] as Map)[part] as List) '$one',
];
