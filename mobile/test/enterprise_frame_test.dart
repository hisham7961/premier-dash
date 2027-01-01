import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow;
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/enterprise/enterprise_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/records.dart' show SessionUser;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/strategy_view.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_links.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_modules.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_page.dart';
import 'package:premier_dashboard/ui/screens/enterprise/settings_screen.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

/// A page of no piece, so that the frame is held to its contract whichever pages are built.
class _Seen extends StatelessWidget {
  const _Seen(this.auth, this.filters);

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.marketing',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        load: () => subject.desk.read('views/probe'),
        builder: (context, answer) => Text('${mapOf(answer['data'])['said']}'),
      ),
    ],
  );
}

/// Addresses are asked of a desk here, and nothing is sent.
class _NoApi extends Fake implements ApiClient {}

const _said = {
  '/enterprise/views/probe': {
    'data': {'said': 'What was seen'},
  },
};

void main() {
  tearDown(() => enterprisePagesOfATest = null);

  group('a page', () {
    testWidgets('asks for the company in view and no other, with the days', (tester) async {
      final screen = await openEnterprise(tester, page: _Seen.new, answers: _said);

      expect(screen.says('What was seen'), isTrue);
      final asked = screen.asked.singleWhere((one) => one.path.endsWith('/probe'));
      expect(asked.query, {'range': 'last_30_days', 'companies': '1'});
    });

    testWidgets('asks for several together, once somebody names them', (tester) async {
      final screen = await openEnterprise(tester, page: _Seen.new, answers: _said);
      await screen.tap('First Trading');
      await screen.tap('Several companies side by side…');
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      await screen.tap('Show them');

      expect(screen.asked.last.query['companies'], '1,2');
    });

    testWidgets('does not offer several to whoever may not see them together', (tester) async {
      final screen = await openEnterprise(
        tester,
        page: _Seen.new,
        answers: _said,
        permissions: const ['enterprise.view'],
      );
      await screen.tap('First Trading');

      expect(screen.says('Several companies side by side'), isFalse);
    });

    testWidgets('asks nothing while the center is off, and says so', (tester) async {
      final screen = await openEnterprise(
        tester,
        page: _Seen.new,
        center: enterpriseCenterAnswer(on: false),
      );

      expect(screen.says('The connectivity center is off'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/probe')), isEmpty);
    });

    for (final (state, says) in const [
      ('off', 'The center is off for'),
      ('part_of_the_books', 'is not open to you here'),
      ('not_permitted', 'You may not view the center for'),
    ]) {
      testWidgets('asks nothing of a company that is $state, and says why', (tester) async {
        final screen = await openEnterprise(
          tester,
          page: _Seen.new,
          center: enterpriseCenterAnswer(
            companies: [
              {'state': state, 'on': state == 'off' ? false : null, 'sources': null},
            ],
          ),
        );

        expect(screen.says(says), isTrue);
        expect(screen.asked.where((one) => one.path.endsWith('/probe')), isEmpty);
      });
    }

    testWidgets('says that the work of a company was stopped and hides nothing', (tester) async {
      final screen = await openEnterprise(
        tester,
        page: _Seen.new,
        answers: _said,
        center: enterpriseCenterAnswer(
          companies: const [
            {'state': 'stopped'},
          ],
        ),
      );

      expect(screen.says('Work for this company is stopped'), isTrue);
      expect(screen.says('What was seen'), isTrue);
    });
  });

  group('a link', () {
    Future<LegalScreen> follow(WidgetTester tester, String address, [Map<String, String>? pages]) =>
        openEnterprise(
          tester,
          pages: pages,
          page: (auth, filters) => Scaffold(
            body: Builder(
              builder: (context) {
                final go = enterpriseLink(context, address, auth: auth, filters: filters);

                return TextButton(onPressed: go, child: Text(go == null ? 'Nowhere' : 'Go'));
              },
            ),
          ),
        );

    testWidgets('opens the area on the company it names', (tester) async {
      final screen = await follow(tester, '/enterprise/treasury?entity=2');
      await screen.tap('Go');

      expect(screen.says('No system has been connected for'), isTrue);
      expect(
        screen.lines.any(
          (line) => line.contains('connected for') && line.contains('Second Retail'),
        ),
        isTrue,
      );
    });

    testWidgets('names a company that is not theirs, and nothing is shown in its place', (
      tester,
    ) async {
      final screen = await follow(tester, '/enterprise/treasury?entity=99');
      await screen.tap('Go');

      expect(screen.says('No system has been connected for'), isFalse);
    });

    testWidgets('of a page that is not theirs leads nowhere', (tester) async {
      final screen = await follow(tester, '/enterprise/treasury', const {'legal': 'open'});

      expect(screen.says('Nowhere'), isTrue);
    });
  });

  testWidgets('an area says which first step is missing, and a closed one which right', (
    tester,
  ) async {
    final center = enterpriseCenterAnswer(
      companies: const [
        {'sources': 2},
      ],
      areas: const {
        'treasury': {
          'state': 'closed',
          'needs': {'en': 'You need to view the treasury.', 'ar': 'تحتاج إلى عرض الخزينة.'},
        },
      },
    );
    final empty = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise.marketing')!.screen(auth, filters),
      center: center,
    );
    expect(empty.says('nothing in this area is worked out from them yet'), isTrue);

    final closed = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise.treasury')!.screen(auth, filters),
      center: center,
    );
    expect(closed.says('This area is not open to you'), isTrue);
    expect(closed.says('You need to view the treasury.'), isTrue);
    final its = areasAsSent.firstWhere((one) => one['key'] == 'treasury');
    expect(closed.says('${mapOf(its['about'])['text']}'), isTrue);
  });

  testWidgets('where its pages did not come, the tower still names its areas and companies', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise')!.screen(auth, filters),
      answers: const {'/enterprise/views': 500},
      center: enterpriseCenterAnswer(
        companies: const [
          {},
          {'name': 'Second Retail', 'state': 'stopped'},
        ],
        areas: {
          '${areasAsSent.first['key']}': const {'state': 'ready'},
        },
      ),
    );

    expect(screen.says('Second Retail'), isTrue, reason: screen.lines.join('\n'));
    expect(screen.says('${mapOf(areasAsSent.last['about'])['text']}'), isTrue);
  });

  testWidgets('pages of their own that belong to an area stand on it, for whoever may open them', (
    tester,
  ) async {
    Future<bool> shows(Map<String, String> pages) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => enterpriseModule('enterprise.integrations')!.screen(auth, filters),
        pages: pages,
      );

      return screen.says('Statements and tables');
    }

    expect(await shows(allOfTheCenter), isTrue);
    expect(await shows({...allOfTheCenter}..remove('enterprise.files')), isFalse);
  });

  testWidgets('each company in view is told of its own first step, and the way to it is there', (
    tester,
  ) async {
    final center = enterpriseCenterAnswer(
      companies: const [
        {'sources': 5, 'sources_active': 1},
        {'name': 'Second Retail', 'sources': 0},
        {'name': 'Third Works', 'sources': 2, 'sources_active': 0},
      ],
    );
    final tower = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise')!.screen(auth, filters),
      center: center,
    );
    expect(tower.says('5 sources given to it, 1 with an active account'), isTrue);
    expect(tower.says('2 sources given to it, none with an active account'), isTrue);

    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise.marketing')!.screen(auth, filters),
      center: center,
    );
    await screen.tap('First Trading');
    await screen.tap('Several companies side by side…');
    for (final name in const ['First Trading', 'Second Retail', 'Third Works', 'Show them']) {
      await screen.tap(name);
    }

    final said = screen.lines.singleWhere((line) => line.contains('No system has been connected'));
    expect(said, contains('No system has been connected for Second Retail.'));
    expect(
      said,
      contains('Sources were given to Third Works, and no account behind them is active.'),
    );
    expect(said, contains('Sources were given to First Trading, and nothing in this area'));
    expect(screen.says('Open the integrations'), isTrue);
  });

  testWidgets('the way to the switch is offered to whoever may turn it, and to nobody else', (
    tester,
  ) async {
    for (final (may, on) in const [(true, false), (false, false), (true, true), (false, true)]) {
      final screen = await openEnterprise(
        tester,
        page: _Seen.new,
        center: enterpriseCenterAnswer(
          on: on,
          may: may ? const ['turn'] : const [],
          companies: const [
            {'state': 'off', 'on': false, 'sources': null},
          ],
        ),
      );

      expect(screen.says('Open the settings'), may);
      if (on) expect(screen.says('Somebody who administers the center can turn it on'), !may);
    }
  });

  testWidgets('is one entry of the app that opens on the tower, and none while it is off', (
    tester,
  ) async {
    Widget shell(AuthController auth, FiltersController filters) =>
        ShellScreen(auth: auth, filters: filters, settings: SettingsController());

    final screen = await openEnterprise(tester, page: shell, otherwise: const {'data': <Object>[]});
    expect(screen.says('What the center covers'), isTrue);
    await screen.tap('More');
    expect(screen.times('Enterprise Connectivity & Operational Intelligence'), 1);

    final off = await openEnterprise(
      tester,
      pages: {for (final page in allOfTheCenter.keys) page: 'off'},
      page: shell,
      otherwise: const {'data': <Object>[]},
    );
    await off.tap('More');
    expect(off.says('Enterprise Connectivity & Operational Intelligence'), isFalse);
  });

  test(
    'while it is off the entry leads whoever may turn it to its switch, and a mere reader nowhere',
    () {
      String? way({required String tower, List<int>? turnsFor}) => wayIntoEnterprise(
        SessionUser.from({
          ...signedIn()['data'] as Map<String, dynamic>,
          'pages': {
            'enterprise': {'state': tower},
            'enterprise.settings': turnsFor == null
                ? {'state': 'open'}
                : {
                    'state': 'partial',
                    'parts': [
                      {'part': 'turn', 'companies': turnsFor},
                    ],
                  },
          },
        }),
      )?.page;

      expect(way(tower: 'off'), 'enterprise.settings');
      expect(way(tower: 'off', turnsFor: const [3]), 'enterprise.settings');
      expect(way(tower: 'off', turnsFor: const []), isNull);
      expect(way(tower: 'open', turnsFor: const []), 'enterprise');
    },
  );

  testWidgets('its pages are found by name from everywhere in the app', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SearchScreen(auth: auth, filters: filters),
      otherwise: const {'data': <String, Object>{}},
    );
    await tester.enterText(find.byType(TextField), 'Treasury');
    await screen.settle();
    await screen.tap('Payment and Treasury Intelligence');

    expect(screen.says('No system has been connected for'), isTrue);
  });

  testWidgets('the tower in Arabic and in large text says everything and nothing runs over', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => enterpriseModule('enterprise')!.screen(auth, filters),
      center: enterpriseCenterAnswer(
        companies: const [
          {'sources': 3},
        ],
      ),
      locale: 'ar',
      textScale: 2,
      size: const Size(320, 6000),
    );

    expect(Directionality.of(tester.element(find.byType(EnterprisePage))), TextDirection.rtl);
    expect(screen.says('ما يغطيه المركز'), isTrue);
    for (final one in areasAsSent.skip(1)) {
      expect(screen.says('${mapOf(one['title'])['text_ar']}'), isTrue, reason: '${one['key']}');
    }
    for (final one in areasAsSent) {
      expect(screen.says('${mapOf(one['about'])['text_ar']}'), isTrue, reason: '${one['key']}');
    }
    expect(screen.says('مصادر مُسندة إليها'), isTrue);
    expect(screen.says('بحساب فعّال'), isTrue);
    expect(screen.lines.where((line) => RegExp('[A-Za-z]').hasMatch(line)), isEmpty);
    expect(screen.driftingFigures(), isEmpty);
    expect(tester.takeException(), isNull);
  });

  testWidgets('settings turn a company with a reason, for whoever may', (tester) async {
    Map<String, dynamic> center({bool secondIsOn = false, List<String> may = const ['turn']}) =>
        enterpriseCenterAnswer(
          may: may,
          companies: [
            const {},
            {
              'name': 'Second Retail',
              'on': secondIsOn,
              'state': secondIsOn ? 'on' : 'off',
              'sources': null,
            },
          ],
        );
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EnterpriseSettingsScreen(auth: auth, filters: filters),
      center: center(),
      answers: {'PUT /enterprise/companies/2/switch': center(secondIsOn: true)},
    );
    final second = find.descendant(
      of: find.ancestor(of: find.textContaining('Second Retail'), matching: find.byType(EntryRow)),
      matching: find.byType(Switch),
    );
    await tester.ensureVisible(second);
    await tester.pumpAndSettle();
    await tester.tap(second);
    await tester.pumpAndSettle();
    expect(screen.says('Turn the center on for Second Retail?'), isTrue);
    await screen.enter('Reason', 'We begin here');
    await screen.send('Turn on');
    final sent = screen.asked.singleWhere((one) => one.method == 'PUT');
    expect(sent.body, {'on': true, 'reason': 'We begin here'});

    final reader = await openEnterprise(
      tester,
      page: (auth, filters) => EnterpriseSettingsScreen(auth: auth, filters: filters),
      center: center(may: const []),
    );
    expect(reader.says('Turn on'), isFalse);
    expect(reader.says('Turn off'), isFalse);
    // How each company stands is read, and no switch answers.
    final switches = tester.widgetList<Switch>(find.byType(Switch));
    expect(switches, hasLength(2));
    expect(switches.every((one) => one.onChanged == null), isTrue);
  });

  test('nothing of one company is asked while several are in view', () {
    final api = _NoApi();
    final desk = EnterpriseDesk.ofCompanies(api, const [1, 2]);

    expect(desk.at('views/marketing.course'), '/enterprise/views/marketing.course');
    expect(() => desk.at('sources'), throwsStateError);
    expect(
      EnterpriseDesk.ofCompanies(api, const [7]).at('sources'),
      '/enterprise/companies/7/sources',
    );
  });

  group('the list', () {
    test('has the pages of the web, or says why one stays there', () {
      final web = Directory('../backend/resources/js/lib/enterprise');
      if (!web.existsSync()) return markTestSkipped('the list of the web is not in this tree');

      final areas = RegExp(r"AREAS = \[([^\]]*)\]")
          .firstMatch(File('${web.path}/sitemap.js').readAsStringSync())![1]!;
      expect([for (final name in RegExp(r"'(\w+)'").allMatches(areas)) name[1]], enterpriseAreas);

      final row = RegExp(
        r"\{[^{}]*?id: '([\w.]+)'[^{}]*?key: '(\w+)'(?:[^{}]*?(?:group|within): '([\w.]+)')?",
        dotAll: true,
      );
      for (final file in Directory('${web.path}/pages').listSync().whereType<File>()) {
        for (final page in row.allMatches(file.readAsStringSync())) {
          if (enterpriseWebOnly.containsKey(page[1])) continue;
          final here = enterpriseModule(page[1]!);
          expect(here, isNotNull, reason: '${page[1]} is on the web alone and nothing says why');
          expect(here!.name, page[2]);
          if (here.isEntry) expect(here.group.name, page[3], reason: page[1]);
        }
      }
    });

    test('names every page once, with an address and a way to it', () {
      expect({for (final page in enterprisePages) page.page}, hasLength(enterprisePages.length));
      for (final page in enterprisePages) {
        expect(
          page.address,
          page.page == 'enterprise' ? '/enterprise' : startsWith('/enterprise/'),
        );
        expect(page.group, isNotNull);
        expect(page.takes.where((one) => one.isOfACompany), isEmpty, reason: page.page);
      }
      expect(enterpriseCenter.pages.first.takes, {StrategyFilter.days});
    });

    test('joins every file of pages and of words', () {
      List<String> filesIn(String folder) => [
        for (final file in Directory(folder).listSync().whereType<File>())
          if (file.path.split('/').last case final name when name != 'words.dart') name,
      ];
      final lists = File('lib/ui/screens/enterprise/enterprise_modules.dart').readAsStringSync();
      for (final file in filesIn('lib/ui/screens/enterprise/pages')) {
        expect(lists, contains("import 'pages/$file';"));
        expect(
          lists,
          matches(
            RegExp(
              '_pages = <EnterpriseModule>\\[[^\\]]*\\.\\.\\.${file.replaceAll('.dart', '')}Pages',
            ),
          ),
        );
      }
      final words = File('lib/l10n/enterprise/words.dart').readAsStringSync();
      for (final file in filesIn('lib/l10n/enterprise')) {
        expect(words, contains("import '$file';"));
      }
    });
  });
}
