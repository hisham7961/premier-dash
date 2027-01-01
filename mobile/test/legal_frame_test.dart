/// The frame every page of the Legal & Compliance Center stands in: one navigation, one chosen
/// legal entity and one filing period, on whichever page the reader is.
///
/// The property that matters most is the last group's. A page that keeps one company's figures on
/// screen while the next company's are on their way shows, for that moment, a tax bill under the
/// wrong name; and if the next answer never comes, it shows it for as long as the reader looks.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/filing_period.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/models/records.dart' show SessionUser;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_nav.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_page.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_pages.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';
import 'reader_pages.dart';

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

/// Somebody who may read what the tax pages say.
const _reader = ['legal.view', 'tax.view_exposure'];

/// Pages the web has and this app is still to get. V4 is not finished while a name stands here.
const _stillToCome = <String>{};

const _longName = 'Fixture International General Trading and Contracting Company W.L.L.';
const _longNameAr = 'شركة المثال الدولية للتجارة العامة والمقاولات ذات المسؤولية المحدودة';

Map<String, dynamic> _entity(
  int id,
  String name, {
  String? nameAr,
  String kind = 'registered',
  List<String> books = const [],
}) => {
  'id': id,
  'kind': kind,
  'name': name,
  'name_ar': nameAr ?? name,
  'country_code': 'KW',
  'company_links': [
    for (final (index, company) in books.indexed)
      {'id': index, 'company_name': company, 'link_state': 'verified'},
    // A proposal is not a source of figures, and naming it as one would be untrue.
    {'id': 90, 'company_name': 'Proposed Company', 'link_state': 'proposed'},
  ],
};

/// The first of the list is a holding company with nothing behind it, as it usually is.
final _entities = [
  _entity(1, 'Amber Holding'),
  _entity(2, 'Basalt Trading', books: ['Basalt', 'Basalt Retail']),
  _entity(3, 'Cedar Contracting', books: ['Cedar']),
  _entity(4, 'Dune Ventures', kind: 'planned'),
];

class _Client extends http.BaseClient {
  _Client({List<Map<String, dynamic>>? entities, this.permissions = _reader})
    : entities = entities ?? _entities;

  final List<Map<String, dynamic>> entities;
  final List<String> permissions;

  final asked = <String>[];

  /// The next answer to a path ending in this waits for its completer, or fails.
  final held = <String, Completer<void>>{};
  final failing = <String>{};

  int count(String path) => asked.where((other) => other == path).length;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    asked.add(path);

    for (final MapEntry(key: ending, value: gate) in held.entries.toList()) {
      if (path.endsWith(ending)) await gate.future;
    }

    final fails = failing.any(path.endsWith);

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@example.test',
          'locale': 'en',
          'permissions': permissions,
          'companies': <dynamic>[],
        },
      },
      '/legal/entities' => {
        'data': entities,
        'meta': {'registered': 3, 'planned': 1},
      },
      _ => {
        // Every answer says which question it is the answer to.
        'data': {'thresholds': <dynamic>[], 'problem': 'answer for $path'},
        'meta': <String, dynamic>{},
      },
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(fails ? {'message': 'no'} : body))),
      fails ? 500 : 200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

void main() {
  late _Client client;
  late FiltersController filters;

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 80));
    }
  }

  Future<AuthController> open(
    WidgetTester tester, {
    LegalModule module = LegalModule.thresholds,
    String locale = 'en',
    List<Map<String, dynamic>>? entities,
    List<String> permissions = _reader,
    Size size = const Size(390, 844),
    double scale = 1,
    Widget Function(AuthController auth)? page,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    client = _Client(entities: entities, permissions: permissions);
    filters = FiltersController();
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        // A test that opens the app twice opens it twice, and not the second time on top of what
        // the first left in the navigator.
        key: UniqueKey(),
        theme: AppTheme.light(),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(scale)),
          child: child!,
        ),
        home: Builder(
          builder: (context) => Scaffold(
            body: TextButton(
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => page?.call(auth) ?? module.screen(auth, filters),
                ),
              ),
              child: const Text('the rest of the app'),
            ),
          ),
        ),
      ),
    );

    await settle(tester);

    await tester.tap(find.text('the rest of the app'));
    await settle(tester);

    return auth;
  }

  Future<void> choose(WidgetTester tester, {required String now, required String next}) async {
    await tester.tap(find.textContaining(now).first);
    await settle(tester);
    await tester.tap(find.textContaining(next).last);
    await settle(tester);
  }

  group('The list of pages', () {
    /// `{ to: '/legal/x', key: 'x', group: 'tax' }`, as the web lists them. One that somebody from
    /// outside reads elsewhere says where in `also`.
    final web = [
      for (final match in RegExp(
        r"\{ to: '([^']+)',(?: also: '[^']+',)? key: '([^']+)', group: '([^']+)' \}",
      ).allMatches(File('../backend/resources/js/lib/legalModules.js').readAsStringSync()))
        (to: match.group(1)!, key: match.group(2)!, group: match.group(3)!),
    ];

    /// The pages the server gives to whoever holds a link and is not signed in. They are on no list.
    final byLink = [
      for (final match in RegExp(
        r"foreach \(\[([^\]]+)\] as \$page\)",
      ).allMatches(File('../backend/routes/web.php').readAsStringSync()))
        for (final page in match[1]!.split(',')) page.trim().replaceAll("'", ''),
    ];

    /// Of those, what this app has a page of its own for, and where that is.
    const alsoHere = {'recover': 'lib/ui/screens/way_back_screens.dart'};

    test('is the web’s, but for the pages that stay at a desk by name', () {
      expect(web.length, greaterThanOrEqualTo(8), reason: 'the web’s list was not read');

      final here = {for (final module in LegalModule.values) module.name: module};

      for (final page in web) {
        if (legalWebOnly.containsKey(page.key)) {
          expect(here, isNot(contains(page.key)), reason: '${page.key} is no longer web-only');
          continue;
        }

        if (_stillToCome.contains(page.key)) {
          expect(here, isNot(contains(page.key)), reason: '${page.key} is here: off the list');
          continue;
        }

        expect(here, contains(page.key), reason: '${page.key} is on the web and not here');
        expect(here[page.key]!.group.name, page.group, reason: page.key);
        // What each asks for is the server's to say, by the id both clients know the page by.
        expect(serverPages[here[page.key]!.page]?['address'], page.to, reason: page.key);
        // The server writes one address for both clients, on an alert and on a search hit.
        expect(here[page.key]!.address, page.to, reason: page.key);
        expect(LegalModule.at(page.to), here[page.key], reason: page.key);
      }

      expect(
        here.keys.toSet().difference({for (final page in web) page.key}),
        isEmpty,
        reason: 'these are here and not on the web',
      );
      expect(
        legalWebOnly.keys.toSet().difference({for (final page in web) page.key, ...byLink}),
        isEmpty,
        reason: 'these are excused and do not exist',
      );
    });

    test('says why each page behind a link stays on the web', () {
      expect(byLink, isNotEmpty, reason: 'the pages behind a link were not read');
      expect([...legalWebOnly.keys, ...alsoHere.keys], containsAll(byLink));

      for (final MapEntry(key: page, value: path) in alsoHere.entries) {
        expect(byLink, contains(page), reason: '$page is not behind a link any more');
        expect(legalWebOnly.keys, isNot(contains(page)), reason: page);
        expect(File(path).existsSync(), isTrue, reason: '$page has no page here');
      }
    });

    test('finds the web’s pages behind another by their names, but for the ones that stay at a desk', () {
      final web = RegExp(r"^    '(/legal/[^']+)': \[", multiLine: true)
          .allMatches(File('../backend/resources/js/lib/legalModules.js').readAsStringSync())
          .map((page) => page.group(1)!)
          .toSet();
      final here = legalPagesWithin.keys.toSet();

      expect(web, isNotEmpty, reason: 'the web’s list was not read');
      expect(here.difference(web), isEmpty);
      // What a form, a taxonomy and a connection are is set up at a desk; their work is done here.
      expect(web.difference(here), {
        '/legal/filings/forms',
        '/legal/filings/taxonomies',
        '/legal/filings/connections',
      });
      for (final key in legalPagesWithin.values.expand((keys) => keys)) {
        for (final language in ['ar', 'en']) {
          expect(Strings(Locale(language))(key), isNot(key), reason: '$language: $key');
        }
      }
    });

    test('names every page and every group in both languages', () {
      for (final strings in const [Strings(Locale('en')), Strings(Locale('ar'))]) {
        for (final key in [
          for (final group in LegalGroup.values) 'legal.groups.${group.name}',
          for (final module in LegalModule.values) 'legal.modules.${module.name}',
        ]) {
          expect(strings(key), isNot(key));
        }
      }
    });

    SessionUser reader(Json said) => SessionUser.from(withPages({'id': 1, 'name': '', ...said}));

    test('offers a page only to somebody who may open it, and no empty group', () {
      expect(legalNavigation(null), isEmpty);
      expect(legalNavigation(reader({'permissions': <String>[]})), isEmpty);

      final all = legalNavigation(reader({'is_owner': true}));
      expect({for (final pages in all.values) ...pages}, LegalModule.values.toSet());
      expect(all.keys.toSet(), {for (final module in LegalModule.values) module.group});
    });

    test('the one entry of the main menu leads to the first page its reader may open', () {
      LegalModule? way(List<String> held, {List<String> off = const []}) =>
          wayIntoTheCenter(reader({'permissions': held, 'legal_parts_off': off}));
      const settings = ['finance.view', 'finance.view_tax', 'tax.view_registrations'];

      expect(wayIntoTheCenter(reader({'is_owner': true})), LegalModule.overview);
      expect(way(['legal.view']), LegalModule.overview);
      // The tax settings were read before the center, and are read without the rest of it.
      expect(way(settings), LegalModule.tax);
      expect(way(['admin.view', 'admin.manage_settings', ...settings]), LegalModule.tax);
      expect(
        way(['admin.view', 'admin.manage_settings', 'finance.view']),
        isNull,
        reason: 'it would lead to a page that refuses',
      );
      expect(way(const []), isNull);
      expect(way(settings, off: ['tax']), isNull);
    });

    test('offers an adviser from outside the parts they are engaged for and no other', () {
      Set<LegalModule> offered(Iterable<Object?> areas, {List<String> given = wholePages}) => {
        for (final pages in legalNavigation(
          reader({
            'from_outside': true,
            'engagements': [
              engagement({
                'areas': [...areas],
                'pages': given,
              }),
            ],
          }),
        ).values)
          ...pages,
      };

      expect(offered(const []), isEmpty);
      expect(offered(const ['documents']), {LegalModule.documents, LegalModule.correspondence});

      // Every part a page of this app belongs to opens its own pages.
      String? partOf(LegalModule module) => serverPages[module.page]!['engaged_for'] as String?;
      String? nameOf(LegalModule module) => serverPages[module.page]!['given_as'] as String?;
      final parts = {for (final module in LegalModule.values) ?partOf(module)};
      expect(parts.length, greaterThan(5));
      for (final part in parts) {
        expect(offered([part]), {
          for (final module in LegalModule.values)
            if (partOf(module) == part) module,
        }, reason: part);
      }
      // A page about the whole entity is given by its name. The lists of records are there without it.
      expect(offered([...parts], given: const []), {
        LegalModule.calendar,
        LegalModule.filings,
        LegalModule.documents,
        LegalModule.correspondence,
        LegalModule.risks,
        LegalModule.cases,
      });
      for (final name in {for (final module in LegalModule.values) ?nameOf(module)}) {
        expect(
          offered([...parts], given: [name]),
          containsAll([
            for (final module in LegalModule.values)
              if (nameOf(module) == name) module,
          ]),
          reason: name,
        );
      }
      // What decides, watches or spends is nobody's from outside, whatever they are engaged for.
      expect(
        offered([...parts]).intersection({
          LegalModule.overview,
          LegalModule.approvals,
          LegalModule.monitoring,
          LegalModule.officer,
          LegalModule.advisors,
          LegalModule.dataRoom,
          LegalModule.guardrails,
        }),
        isEmpty,
      );
    });
  });

  group('The navigation', () {
    testWidgets('names the group and the page being read, and has the others one press away', (
      tester,
    ) async {
      await open(tester);

      final nav = find.byType(LegalNav);
      Finder inNav(String text) => find.descendant(of: nav, matching: find.text(text));

      expect(inNav('Tax & filings'), findsOneWidget);
      expect(inNav('Registration limits'), findsOneWidget);
      expect(inNav('Other taxes'), findsNothing);

      await tester.tap(inNav('Registration limits'));
      await settle(tester);
      for (final page in ['Tax position', 'Other taxes', 'Governance']) {
        expect(find.widgetWithText(ListTile, page), findsOneWidget, reason: page);
      }
      // The page that is being read is the one that is chosen.
      expect(
        tester.widget<ListTile>(find.widgetWithText(ListTile, 'Registration limits')).selected,
        isTrue,
      );
    });

    testWidgets('opens any page from the group’s button, in place of this one', (tester) async {
      await open(tester);

      await tester.tap(find.text('Tax & filings'));
      await settle(tester);
      expect(find.text('Companies & governance'), findsOneWidget);

      await tester.ensureVisible(find.text('Governance'));
      await tester.pump();
      await tester.tap(find.text('Governance'));
      await settle(tester);
      expect(client.asked, contains('/legal/entities/2/governance-acts'));

      // One step back leaves the center, however many of its pages were opened.
      final navigator = tester.state<NavigatorState>(find.byType(Navigator).first);
      navigator.pop();
      await settle(tester);
      expect(find.text('the rest of the app'), findsOneWidget);
    });

    testWidgets('a page reached without its permission says so, and asks for nothing', (
      tester,
    ) async {
      // An alert or a search hit opens a page the navigation never offered.
      final page = await openLegalScreen(
        tester,
        LegalModule.thresholds,
        answers: const {},
        permissions: const ['dashboard.view'],
      );

      expect(page.says('Not permitted'), isTrue);
      expect(page.asked.where((asked) => asked.path.startsWith('/legal')), isEmpty);
    });

    testWidgets('a tax page names the permission its reader is missing', (tester) async {
      for (final (locale, named) in const [
        ('en', 'View amounts of tax'),
        ('ar', 'عرض المبالغ الضريبية'),
      ]) {
        final page = await openLegalScreen(
          tester,
          LegalModule.taxPosition,
          answers: const {},
          locale: locale,
        );

        expect(page.says(named), isTrue, reason: locale);
        expect(page.asked.where((asked) => asked.path.startsWith('/legal')), isEmpty);
      }
    });

    testWidgets('is not drawn where there is one page to choose from', (tester) async {
      await open(tester, permissions: const []);

      expect(find.text('Tax & filings'), findsNothing);
    });
  });

  group('The legal entity', () {
    testWidgets('is the first registered one with books behind it, not the first of the list', (
      tester,
    ) async {
      await open(tester);

      expect(find.textContaining('Basalt Trading'), findsOneWidget);
      expect(client.asked, contains('/legal/entities/2/thresholds'));
      expect(client.asked, isNot(contains('/legal/entities/1/thresholds')));
      // The companies linked for certain, and not the one somebody proposed.
      expect(find.textContaining('Basalt\u2069 and'), findsOneWidget);
      expect(find.textContaining('Proposed Company'), findsNothing);
    });

    testWidgets('that has no books says so, and a planned one says it does not exist yet', (
      tester,
    ) async {
      await open(tester);

      await tester.tap(find.textContaining('Basalt Trading'));
      await settle(tester);
      expect(find.textContaining('No Odoo company is linked'), findsOneWidget);
      expect(find.textContaining('It does not exist yet'), findsOneWidget);

      await tester.tap(find.textContaining('Amber Holding'));
      await settle(tester);
      expect(client.asked, contains('/legal/entities/1/thresholds'));
      expect(find.textContaining('No Odoo company is linked'), findsOneWidget);
      // In a word beside the name, and in full at the foot, where whose books a page reads is said.
      expect(find.textContaining('no books'), findsOneWidget);
      expect(
        tester.getTopLeft(find.textContaining('No Odoo company is linked')).dy,
        greaterThan(tester.getBottomLeft(find.byType(LegalNav)).dy + 100),
      );
    });

    testWidgets('and the period stay chosen on the next page, and the list is asked for once', (
      tester,
    ) async {
      await open(tester, module: LegalModule.taxPosition);

      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');
      expect(client.asked.last, '/legal/entities/3/tax-position');
      final period = FilingPeriod.around(Formats.toBusiness(DateTime.now()))[3];
      filters.legal.choosePeriod(period.key);
      await settle(tester);
      final before = client.asked.length;

      await tester.tap(find.byType(LegalNav));
      await settle(tester);
      await tester.tap(find.widgetWithText(ListTile, 'Other taxes'));
      await settle(tester);

      expect(client.asked.sublist(before), ['/legal/entities/3/other-taxes']);
      expect(client.count('/legal/entities'), 1);
      expect(find.textContaining('Cedar Contracting'), findsWidgets);
      expect(find.text(period.label(const Strings(Locale('en')))), findsWidgets);
    });

    testWidgets('can be read whole on the narrowest phone, at one and a half times the size', (
      tester,
    ) async {
      for (final (locale, name) in const [('en', _longName), ('ar', _longNameAr)]) {
        await open(
          tester,
          page: (auth) => LegalPage(
            module: LegalModule.taxPosition,
            title: 'Both choices',
            auth: auth,
            filters: filters,
            entity: true,
            period: true,
            regions: (context, subject) => const [Text('The page')],
          ),
          locale: locale,
          size: const Size(360, 800),
          scale: 1.5,
          entities: [
            _entity(1, _longName, nameAr: _longNameAr, books: const [_longName]),
            _entity(2, 'Second', nameAr: 'الثانية'),
          ],
        );

        expect(tester.takeException(), isNull);
        expect(find.textContaining(name), findsWidgets);
        expect(clippedIn(tester, find.byType(LegalPage)), isEmpty);

        await tester.tap(find.textContaining(name).first);
        await settle(tester);
        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(BottomSheet)), isEmpty);
      }
    });
  });

  group('What a page shows belongs to what it is about', () {
    testWidgets('the last entity’s answer is gone before the next one’s arrives', (tester) async {
      await open(tester);
      expect(find.textContaining('answer for /legal/entities/2/'), findsOneWidget);

      final gate = client.held['/legal/entities/3/thresholds'] = Completer<void>();
      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');

      expect(find.textContaining('Cedar Contracting'), findsOneWidget);
      expect(find.textContaining('answer for'), findsNothing);
      expect(find.byType(PanelSkeleton), findsOneWidget);

      gate.complete();
      await settle(tester);
      expect(find.textContaining('answer for /legal/entities/3/'), findsOneWidget);
    });

    testWidgets('and does not come back when the next one never arrives', (tester) async {
      await open(tester);

      client.failing.add('/legal/entities/3/thresholds');
      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');

      expect(find.textContaining('answer for'), findsNothing);
      expect(find.text('Try again'), findsOneWidget);

      client.failing.clear();
      await tester.tap(find.text('Try again'));
      await settle(tester);
      expect(find.textContaining('answer for /legal/entities/3/'), findsOneWidget);
    });

    testWidgets('an answer that arrives after its entity was left is not shown', (tester) async {
      final gate = Completer<void>();
      await open(tester);

      client.held['/legal/entities/3/thresholds'] = gate;
      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');
      await choose(tester, now: 'Cedar Contracting', next: 'Amber Holding');
      expect(find.textContaining('answer for /legal/entities/1/'), findsOneWidget);

      gate.complete();
      await settle(tester);
      expect(find.textContaining('answer for /legal/entities/1/'), findsOneWidget);
      expect(find.textContaining('answer for /legal/entities/3/'), findsNothing);
    });

    testWidgets('pulling the page down asks every region again and keeps what is there', (
      tester,
    ) async {
      await open(
        tester,
        page: (auth) => LegalPage(
          module: LegalModule.governance,
          title: 'Two regions',
          auth: auth,
          filters: filters,
          entity: true,
          regions: (context, subject) => [
            for (final path in const ['one', 'two'])
              AsyncSection<dynamic>(
                load: () => auth.api.get('/legal/entities/${subject.entityId}/$path'),
                builder: (context, payload) => Text('${(payload as Map)['data']['problem']}'),
              ),
          ],
        ),
      );
      expect(client.count('/legal/entities/2/one'), 1);
      expect(client.count('/legal/entities/2/two'), 1);

      final gate = client.held['/legal/entities/2/one'] = Completer<void>();
      await tester.fling(find.textContaining('entities/2/one'), const Offset(0, 420), 1000);
      await settle(tester);

      expect(client.count('/legal/entities'), 2);
      expect(client.count('/legal/entities/2/one'), 2);
      expect(client.count('/legal/entities/2/two'), 2);
      expect(find.textContaining('answer for /legal/entities/2/one'), findsOneWidget);
      expect(find.byType(RefreshProgressIndicator), findsOneWidget);

      gate.complete();
      await settle(tester);
      expect(find.byType(RefreshProgressIndicator), findsNothing);
    });

    testWidgets('a refresh that fails says so over the answer it could not replace', (
      tester,
    ) async {
      await open(tester);

      client.failing.add('/legal/entities/2/thresholds');
      unawaited(tester.state<SectionedPageState>(find.byType(SectionedPage)).refresh());
      await settle(tester);

      expect(find.byType(StaleNotice), findsOneWidget);
      expect(find.textContaining('answer for /legal/entities/2/'), findsOneWidget);
    });
  });

  group('The rest of the app', () {
    testWidgets('is not asked anything again because a legal entity or a period was chosen', (
      tester,
    ) async {
      await open(tester, module: LegalModule.taxPosition);

      var told = 0;
      filters.addListener(() => told++);
      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');
      filters.legal.choosePeriod('2026');
      await settle(tester);

      expect(told, 0);
    });

    testWidgets('may change its dates without this page asking again, and not its companies', (
      tester,
    ) async {
      await open(tester);
      filters.companyIds = {5, 6};
      filters.setPreset('this_year');
      await settle(tester);
      final before = client.asked.length;

      filters.setPreset('last_year');
      await settle(tester);
      expect(client.asked.length, before);

      filters.setCompanies({6});
      await settle(tester);
      // Another selection of companies reaches other entities, so the list is asked for first.
      expect(client.asked.sublist(before), [
        '/legal/entities',
        '/legal/entities/2/thresholds',
        '/legal/entities/2/thresholds/forecast',
      ]);
    });

    testWidgets('leaves nothing of one reader’s choice to the next', (tester) async {
      await open(tester);
      await choose(tester, now: 'Basalt Trading', next: 'Cedar Contracting');

      filters.reset();

      expect(filters.legal.directoryFor(const {}), isNull);
      expect(filters.legal.entityIn(_entities)?['id'], 2);
    });
  });
}
