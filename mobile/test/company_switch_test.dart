/// Another company is chosen while a page is open, for every page of the application.
///
/// The pages come from the shell's own list, the one its menu and its search are made of, so that a
/// new page is held to this by being there. The answers about the second company are held back:
/// nothing of the first may still be read, and whatever was asked for it is asked for the second.
/// The same pages are held to other days as well.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart' show setEquals;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show PlaceBar;
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_pages.dart';
import 'package:premier_dashboard/ui/screens/named_pages.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/widgets/reading.dart';
import 'package:shared_preferences/shared_preferences.dart';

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

const _mark = 'Belonging-to-the-first';
const _question = 'Answer to ';

/// [data] with [name] in every place that held [_mark].
Object? _named(Object? data, String name) => switch (data) {
  final List<dynamic> rows => [for (final row in rows) _named(row, name)],
  final Map<String, dynamic> row => {
    for (final MapEntry(:key, :value) in row.entries) key: _named(value, name),
  },
  _ => data == _mark ? name : data,
};

/// A record with a word in every place a page is likely to read a name from.
final _row = <String, dynamic>{
  for (final key in ['name', 'title', 'number', 'reference', 'label', 'display_name', 'subject'])
    key: _mark,
  'id': 1,
  'company_id': 1,
  'state': 'draft',
  'is_active': true,
};

/// What words mean, what the assistant can do and the law as it is published: the same for every
/// company, and asked for once.
const _ofNoCompany = {
  '/kpis/definitions',
  '/ai/capabilities',
  '/legal/correspondence-vocabulary',
  '/legal/document-vocabulary',
  '/legal/guardrail-vocabulary',
  '/legal/authorities',
  '/legal/jurisdictions',
};

/// What may be supposed, measured and ordered, and by what: the same for all days.
const _ofNoDays = {
  ..._ofNoCompany,
  '/analytics/what-if/levers',
  '/analytics/metrics',
  '/analytics/abc/options',
  '/reports',
};

typedef _Asked = ({String path, String companies});

class _Server extends http.BaseClient {
  final asked = <_Asked>[];

  /// What it answers about the first company.
  Object? data = [_row];
  int Function(String path) status = (_) => 200;

  /// Each name in an answer is then the question it answers, and [questions] has them all.
  bool saysWhatWasAsked = false;
  final questions = <String>{};

  /// What it answers about the second waits, until it is let go.
  bool holdsTheSecond = true;
  final _waiting = <void Function()>[];

  void letGo() {
    holdsTheSecond = false;
    for (final answer in [..._waiting]) {
      answer();
    }
    _waiting.clear();
  }

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final companies = (request.url.queryParametersAll['companies[]'] ?? const []).join(',');
    if (request.method == 'GET') asked.add((path: path, companies: companies));
    if (companies == '2' && holdsTheSecond) {
      final held = Completer<http.StreamedResponse>();
      _waiting.add(() => held.complete(_answer(request, path)));

      return held.future;
    }

    return _answer(request, path);
  }

  http.StreamedResponse _answer(http.BaseRequest request, String path) {
    final code = path == '/auth/me' ? 200 : status(path);
    final question = _ofNoDays.contains(path) ? _mark : '$_question${request.url.query}';
    if (request.method == 'GET' && question != _mark) questions.add('$path?${request.url.query}');
    final body = switch (path) {
      '/auth/me' => _reader(),
      _ when code != 200 => {'message': 'Refused.'},
      '/finance' when data is List => jsonDecode(
        File('../tools/screens/fixtures/finance.json').readAsStringSync(),
      ),
      _ => {
        'data': saysWhatWasAsked ? _named(data, question) : data,
        'meta': {'total': 1, 'current_page': 1, 'last_page': 1},
      },
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      code,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }

  Map<String, dynamic> _reader() {
    final recorded = jsonDecode(
      File('../tools/screens/fixtures/me.json').readAsStringSync(),
    ) as Map<String, dynamic>;

    return {
      ...recorded,
      'user': {
        ...(recorded['user'] as Map).cast<String, dynamic>(),
        'companies': [
          {'id': 1, 'name': 'First Trading'},
          {'id': 2, 'name': 'Second Trading'},
        ],
        'selected_company_ids': [1],
      },
    };
  }
}

/// The gross margin in the recorded answer.
const _margin = '85.27%';

void main() {
  late _Server server;
  late FiltersController filters;
  late AuthController auth;

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 8; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 2)));
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  /// Past the moment at which a request that is never answered is given up.
  Future<void> letGo(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(minutes: 5));
  }

  Future<void> open(
    WidgetTester tester,
    Widget Function(AuthController auth, FiltersController filters) page, {
    Object? data,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    server = _Server();
    if (data != null) server.data = data;
    filters = FiltersController();
    auth = AuthController(store: _Store(), httpClient: server)
      ..companiesInScope = (() => filters.companyIds)
      ..companiesOnShow = (() => filters.companiesOnShow);
    await tester.runAsync(() => auth.bootstrap(biometricRequired: false));
    filters.setAvailable(auth.user!.companies, landing: const [1]);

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
        home: page(auth, filters),
      ),
    );
    await settle(tester);
  }

  List<NamedPage> pages(WidgetTester tester) {
    final context = tester.element(find.byType(PlaceBar));

    return [
      ...ShellScreen.pagesAt(context),
      ...pagesOfTheCenter(context, auth, filters, inside: false),
    ];
  }

  Widget shell(AuthController auth, FiltersController filters) =>
      ShellScreen(auth: auth, filters: filters, settings: SettingsController());

  testWidgets('no page leaves anything of the first company under the name of the second', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(420, 5000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final handler = FlutterError.onError;

    await open(tester, shell);
    final count = pages(tester).length;
    expect(count, greaterThan(80));

    final wrong = <String>[];
    var marked = 0;

    for (var at = 0; at < count; at++) {
      // From an answer with something to show to one with nothing: the first the page can draw.
      for (final data in <Object>[
        [_row],
        _row,
        const <dynamic>[],
      ]) {
        final faults = <Object>[];
        FlutterError.onError = (details) => faults.add(details.exception);
        await open(tester, shell, data: data);
        final page = pages(tester)[at];
        page.open(tester.element(find.byType(PlaceBar)));
        await settle(tester);
        final drawn = faults.where((fault) => !'$fault'.contains('overflowed')).isEmpty;
        if (!drawn && data is! List<dynamic> || !drawn && (data as List).isNotEmpty) continue;

        final before = {
          for (final one in server.asked)
            if (one.companies == '1') one.path,
        };
        if (find.textContaining(_mark).evaluate().isNotEmpty) marked++;
        server.asked.clear();
        filters.setCompanies({2});
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 20));

        final name = page.title;
        if (find.textContaining(_mark).evaluate().isNotEmpty) wrong.add('$name still shows it');
        server.letGo();
        await settle(tester);
        final after = {
          for (final one in server.asked)
            if (one.companies == '2') one.path,
        };
        final left = before.difference(after).difference(_ofNoCompany);
        if (left.isNotEmpty) wrong.add('$name did not ask again: $left');
        if (server.asked.any((one) => one.companies == '1')) wrong.add('$name asked for the first');
        break;
      }
    }
    await letGo(tester);
    FlutterError.onError = handler;

    expect(wrong, isEmpty, reason: wrong.join('\n'));
    expect(marked, greaterThan(20), reason: 'how many had something of the first to show');
  });

  testWidgets('every page says of other days what it says when opened with them', (tester) async {
    tester.view.physicalSize = const Size(420, 5000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final handler = FlutterError.onError;

    Set<String> answers() => {
      for (final text in tester.widgetList<Text>(find.byType(Text)))
        if ('${text.data ?? text.textSpan?.toPlainText()}' case final said
            when said.contains(_question))
          said,
    };

    await open(tester, shell);
    final count = pages(tester).length;
    final wrong = <String>[];
    var told = 0;

    for (var at = 0; at < count; at++) {
      for (final data in <Object>[
        [_row],
        _row,
      ]) {
        final faults = <Object>[];
        FlutterError.onError = (details) => faults.add(details.exception);

        var name = '';

        // The page as it is opened on [preset], and then, where there are any, on the days [after] it.
        Future<(Set<String>, Set<String>)> read(String? preset, {String? after}) async {
          await open(tester, shell, data: data);
          server.saysWhatWasAsked = true;
          if (preset != null) filters.setPreset(preset);
          await settle(tester);
          server.questions.clear();
          final page = pages(tester)[at];
          name = page.title;
          page.open(tester.element(find.byType(PlaceBar)));
          await settle(tester);
          if (after != null) {
            server.questions.clear();
            filters.setPreset(after);
            await settle(tester);
          }

          return (answers(), {...server.questions});
        }

        final (said, asked) = await read('last_year');
        final (_, before) = await read(null);
        final (after, again) = await read(null, after: 'last_year');
        if (faults.any((fault) => !'$fault'.contains('overflowed'))) continue;

        if (said.isNotEmpty) told++;
        final left = asked.difference(before).difference(again);
        if (left.isNotEmpty) wrong.add('$name did not ask: $left');
        if (!setEquals(said, after)) {
          wrong.add('$name says ${after.difference(said)} and not ${said.difference(after)}');
        }
        break;
      }
    }
    await letGo(tester);
    FlutterError.onError = handler;

    expect(wrong, isEmpty, reason: wrong.join('\n'));
    expect(told, greaterThan(20), reason: 'how many had an answer to show');
  });

  group('the figures of one company', () {
    Future<void> finance(WidgetTester tester) async {
      // The margin is a line of the statement, which stands under what leads.
      tester.view.physicalSize = const Size(800, 1800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await open(tester, (auth, filters) => FinanceScreen(auth: auth, filters: filters));
      expect(find.text(_margin), findsOneWidget);
    }

    testWidgets('go before the next frame when another is chosen', (tester) async {
      await finance(tester);
      filters.setCompanies({2});
      await tester.pump();
      expect(find.text(_margin), findsNothing);
      server.letGo();
      await settle(tester);
    });

    testWidgets('go where the other one is refused', (tester) async {
      await finance(tester);
      server
        ..holdsTheSecond = false
        ..status = (_) => 403;
      filters.setCompanies({2});
      await settle(tester);
      expect(find.text(_margin), findsNothing);
    });

    testWidgets('go when the days they are of are no longer the days asked for', (tester) async {
      await finance(tester);
      server.status = (_) => 503;
      filters.setPreset('last_year');
      await settle(tester);
      expect(find.text(_margin), findsNothing);
    });

    testWidgets('go when this account may no longer read them', (tester) async {
      await finance(tester);
      server.status = (_) => 403;
      await tester.dragFrom(const Offset(400, 300), const Offset(0, 1000));
      await settle(tester);
      expect(find.text(_margin), findsNothing);
    });

    testWidgets('stay and say that they were not refreshed when the server is down', (
      tester,
    ) async {
      await finance(tester);
      server.status = (_) => 503;
      await tester.dragFrom(const Offset(400, 300), const Offset(0, 1000));
      await settle(tester);
      expect(find.text(_margin), findsOneWidget);
      expect(find.textContaining('not refreshed'), findsOneWidget);
    });
  });
}
