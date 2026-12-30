import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow;
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/strategy_view.dart';
import 'package:premier_dashboard/ui/kit/rows.dart' show EntryRow;
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_links.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_page.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';
import 'strategy_still_to_come.dart';

/// Pages the frame is tried on: a list, the record behind it, one of several companies.
class _Page extends StrategyModule {
  const _Page(
    super.page,
    this.address, {
    required super.name,
    super.group,
    super.behind,
    super.about,
    super.takes,
    required super.opens,
  }) : super(piece: 'web');

  @override
  final String address;

  @override
  String get label => 'strategy.web.view.filters.$name';
}

final _pages = [
  _Page(
    'strategy.brands',
    '/strategy/brands',
    name: 'brand',
    group: StrategyGroup.business,
    about: About.either,
    takes: const {StrategyFilter.days, StrategyFilter.brand, StrategyFilter.basis},
    opens: (auth, filters, _) => _Names('strategy.brands', auth, filters),
  ),
  _Page(
    'strategy.brand',
    '/strategy/brands/:brand',
    name: 'brand',
    behind: 'strategy.brands',
    opens: (auth, filters, at) =>
        _Names('strategy.brand', auth, filters, title: 'Brand ${at['brand']}'),
  ),
  _Page(
    'strategy.portfolio',
    '/strategy/portfolio',
    name: 'market',
    group: StrategyGroup.overview,
    about: About.group,
    opens: (auth, filters, _) => _Names('strategy.portfolio', auth, filters),
  ),
];

/// Draws whose page it is and what the server answered it.
class _Names extends StatelessWidget {
  const _Names(this.page, this.auth, this.filters, {this.title});

  final String page;
  final AuthController auth;
  final FiltersController filters;
  final String? title;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: page,
    title: title,
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        load: () => subject.desk.read('names'),
        builder: (context, answer) =>
            Text('${mapOf(answer['data'])['said']}${subject.isNarrowed ? ', narrowed' : ''}'),
      ),
    ],
  );
}

Map<String, dynamic> _said(String words) => {
  'data': {'said': words},
};

const _open = {'strategy.brands': 'open', 'strategy.brand': 'open', 'strategy.portfolio': 'open'};
const _seesGroups = ['strategy.view', 'strategy.view_portfolio', 'reports.view_combined'];

void main() {
  setUp(() => pagesOfATest = _pages);
  tearDown(() => pagesOfATest = null);

  Widget brands(AuthController auth, FiltersController filters) =>
      _Names('strategy.brands', auth, filters);

  Future<LegalScreen> openLink(
    WidgetTester tester,
    String address, {
    Map<String, Object> answers = const {},
    Map<String, String> pages = _open,
    List<String> permissions = const ['strategy.view'],
    Map<String, dynamic>? companies,
    void Function(FiltersController filters)? seen,
  }) => openStrategy(
    tester,
    pages: pages,
    permissions: permissions,
    answers: answers,
    companies: companies,
    page: (auth, filters) {
      seen?.call(filters);

      return Scaffold(
        body: Builder(
          builder: (context) {
            final go = strategyLink(context, address, auth: auth, filters: filters);

            return TextButton(onPressed: go, child: Text(go == null ? 'Nowhere' : 'Go'));
          },
        ),
      );
    },
  );

  group('a page', () {
    testWidgets('asks for the company in view and no other, with what it takes', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        answers: {'/strategy/companies/1/names': _said('Names of the first')},
      );

      expect(screen.says('Names of the first'), isTrue);
      final asked = screen.asked.singleWhere((one) => one.path.endsWith('/names'));
      expect(asked.query, {'range': 'last_30_days', 'tax_basis': 'excluding_tax'});
    });

    testWidgets('drops an answer that comes after another company was chosen', (tester) async {
      final late = Completer<Object>();
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        answers: {
          '/strategy/companies/1/names': (Asked _) => late.future,
          '/strategy/companies/2/names': _said('Names of the second'),
        },
      );

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(screen.says('Names of the second'), isTrue);

      late.complete(_said('Names of the first'));
      await screen.settle();
      expect(screen.says('Names of the first'), isFalse);
      expect(screen.says('Names of the second'), isTrue);
    });

    testWidgets('is asked for anew where the days of the app change', (tester) async {
      late FiltersController kept;
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: (auth, filters) => brands(auth, kept = filters),
        answers: {
          '/strategy/companies/1/names': (Asked one) async => _said('Of ${one.query['range']}'),
        },
      );

      kept.setPreset('last_month');
      await screen.settle();
      expect(screen.says('Of last_month'), isTrue);
      expect(screen.says('Of last_30_days'), isFalse);
    });

    testWidgets('that is not theirs asks for nothing of a company', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: const {'strategy.portfolio': 'open'},
        page: brands,
      );

      expect([for (final one in screen.asked) one.path], isNot(contains(startsWith('/strategy/'))));
    });

    testWidgets('closes with a right that is taken away while it is read', (tester) async {
      var isTaken = false;
      late FiltersController kept;
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: (auth, filters) => brands(auth, kept = filters),
        answers: {
          '/strategy/companies/1/names': (Asked _) async => isTaken
              ? (403, {'code': 'forbidden', 'message': 'No', 'message_ar': 'لا'})
              : _said('Names of the first'),
        },
      );
      expect(screen.says('Names of the first'), isTrue);

      isTaken = true;
      kept.setPreset('last_month');
      await screen.settle();
      expect(screen.says('Names of the first'), isFalse);
    });
  });

  group('a closed center', () {
    testWidgets('says that it is off and asks nothing of a company', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        companies: strategyCompanies(isOn: false),
      );

      expect(screen.says('The center is off'), isTrue);
      expect(screen.says('Open the settings'), isFalse);
      expect(screen.asked.where((one) => one.path.contains('/companies/')), isEmpty);
    });

    testWidgets('says so in its own words where the page itself is off', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: const {'strategy.brands': 'off'},
        page: brands,
      );

      expect(screen.says('The center is off'), isTrue);
      expect(screen.says('compliance'), isFalse);
    });

    testWidgets('is off for one company and open for the other', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        companies: strategyCompanies(
          companies: const [
            {'is_on': false},
            {'name': 'Second Retail'},
          ],
        ),
        answers: {'/strategy/companies/2/names': _said('Names of the second')},
      );
      // The one that is open is read first.
      expect(screen.says('Names of the second'), isTrue);

      await screen.tap('Second Retail');
      await screen.tap('First Trading, center off');
      expect(screen.says('The center is off for First Trading'), isTrue);
      expect(screen.says('Names of the second'), isFalse);
    });

    testWidgets('says of a company some of whose books are missing that it is not open', (
      tester,
    ) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        companies: strategyCompanies(
          companies: const [
            {'closed': 'part_of_the_books'},
          ],
        ),
      );

      expect(screen.says('First Trading is not open to you here'), isTrue);
    });

    testWidgets('says that no company is theirs', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        companies: strategyCompanies(companies: const []),
      );

      expect(screen.says('No company is open to you here'), isTrue);
    });
  });

  group('several companies', () {
    testWidgets('are named by the reader and asked for together', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        permissions: _seesGroups,
        page: (auth, filters) => _Names('strategy.portfolio', auth, filters),
        answers: {'/strategy/group/names': _said('Side by side')},
      );
      expect(screen.says('Choose the companies to compare'), isTrue);

      await screen.tap('Choose companies');
      await screen.tap('First Trading');
      await screen.tap('Show them');
      expect(screen.says('Choose two or more.'), isTrue);

      await screen.tap('Second Retail');
      await screen.tap('Show them');
      expect(screen.says('Side by side'), isTrue);
      expect(screen.asked.last.query['entities'], '1,2');
    });

    testWidgets('are not offered to whoever may not compare them', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        answers: {'/strategy/companies/1/names': _said('Names of the first')},
      );

      await screen.tap('First Trading');
      expect(screen.says('Several companies side by side'), isFalse);
    });
  });

  group('a link', () {
    testWidgets('opens the record on the company it names', (tester) async {
      final screen = await openLink(
        tester,
        '/strategy/brands/12?entity=2',
        answers: {'/strategy/companies/2/names': _said('Names of the second')},
      );

      await screen.tap('Go');
      expect(screen.says('Brand 12'), isTrue);
      expect(screen.says('Names of the second'), isTrue);
      expect(screen.asked.where((one) => one.path.contains('/companies/1/')), isEmpty);
    });

    testWidgets('names a company that is not theirs, and nothing is asked for in its place', (
      tester,
    ) async {
      final screen = await openLink(tester, '/strategy/brands?entity=77');

      await screen.tap('Go');
      expect(screen.says('This company is not open to you'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/names')), isEmpty);
    });

    testWidgets('takes what the page is narrowed to with it', (tester) async {
      final screen = await openLink(
        tester,
        '/strategy/brands?entity=1&brand=9&range=last_month&basis=including_tax',
        answers: {
          '/strategy/companies/1/names': _said('Names'),
          '/strategy/companies/1/choices': {
            'data': {
              'brand': [
                {'value': '9', 'name': 'Harbour', 'name_ar': 'هاربر'},
              ],
            },
          },
        },
      );

      await screen.tap('Go');
      expect(screen.says('Names, narrowed'), isTrue);
      expect(screen.says('Harbour'), isTrue);
      final asked = screen.asked.lastWhere((one) => one.path.endsWith('/names'));
      expect(asked.query, {'range': 'last_month', 'brand': '9', 'tax_basis': 'including_tax'});
    });

    testWidgets('of a page that is not theirs leads nowhere', (tester) async {
      for (final address in [
        '/strategy/brands',
        '/strategy/no-such-page',
        '/strategyx',
        'https://elsewhere.test/strategy/portfolio',
      ]) {
        final screen = await openLink(tester, address, pages: const {'strategy.portfolio': 'open'});
        expect(screen.says('Nowhere'), isTrue, reason: address);
      }
    });

    testWidgets('out of a list of several companies leaves the list as it was', (tester) async {
      late FiltersController kept;
      final screen = await openLink(
        tester,
        '/strategy/brands/12?entity=2',
        permissions: _seesGroups,
        seen: (filters) => (kept = filters).strategy
          ..remember(mapOf(strategyCompanies()['data']))
          ..chooseGroup([1, 2]),
        answers: {'/strategy/companies/2/names': _said('Names of the second')},
      );

      await screen.tap('Go');
      expect(screen.says('Names of the second'), isTrue);
      expect(kept.strategy.group, isEmpty);

      tester.state<NavigatorState>(find.byType(Navigator).first).pop();
      await screen.settle();
      expect(kept.strategy.group, [1, 2]);
    });
  });

  group('what is in view', () {
    testWidgets('is narrowed on one sheet and asked for once', (tester) async {
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        answers: {
          '/strategy/companies/1/names': (Asked one) async => _said('Brand ${one.query['brand']}'),
          '/strategy/companies/1/choices': {
            'data': {
              'brand': [
                {'value': '9', 'name': 'Harbour', 'name_ar': 'هاربر'},
              ],
            },
          },
        },
      );

      await screen.tap('Last 30 days, Excluding tax');
      await screen.tap('Every brand');
      await screen.tap('Harbour');
      await screen.tap('Show');
      expect(screen.says('Brand 9, narrowed'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/names')), hasLength(2));
    });

    testWidgets('is kept under a name and opened again', (tester) async {
      final views = <Map<String, dynamic>>[];
      final screen = await openStrategy(
        tester,
        pages: _open,
        page: brands,
        answers: {
          '/strategy/companies/1/names': (Asked one) async => _said('Of ${one.query['range']}'),
          'GET /strategy/companies/1/views': (Asked _) async => {'data': views},
          'POST /strategy/companies/1/views': (Asked one) async {
            views.add({
              'id': 5,
              ...mapOf(one.body),
              'view': {'range': 'last_month'},
            });

            return {'data': views.last};
          },
        },
      );

      await tester.ensureVisible(find.byTooltip('Saved views'));
      await tester.pump();
      await tester.tap(find.byTooltip('Saved views'));
      await screen.settle();
      await screen.enter('Name', 'Our quarter');
      await screen.send('Save this view');
      expect(mapOf(screen.asked.lastWhere((one) => one.method == 'POST').body), {
        'name': 'Our quarter',
        'page': 'strategy.brands',
        'view': {'range': 'last_30_days', 'basis': 'excluding_tax'},
      });

      await screen.tap('Our quarter');
      expect(screen.says('Of last_month'), isTrue);
    });
  });

  testWidgets('the search looks in the company in view, and a hit opens its page', (tester) async {
    final screen = await openStrategy(
      tester,
      pages: _open,
      page: brands,
      answers: {
        '/strategy/companies/1/names': _said('Names of the first'),
        '/strategy/companies/1/search': {
          'data': {
            'groups': [
              {
                'type': 'brand',
                'label': 'Brands',
                'label_ar': 'العلامات',
                'total': 2,
                'results': [
                  {'id': 12, 'title': 'Harbour', 'to': '/strategy/brands/12?entity=1'},
                  {'id': 13, 'title': 'Quay', 'to': '/strategy/no-such-page'},
                ],
              },
            ],
          },
          'meta': {'skipped': <Object>[]},
        },
      },
    );

    await tester.tap(find.byTooltip('Search the center'));
    await screen.settle();
    await tester.enterText(find.byType(TextField), 'har');
    await screen.settle();
    expect(screen.says('Brands'), isTrue);
    expect(
      tester.widget<EntryRow>(find.widgetWithText(EntryRow, 'Quay')).onTap,
      isNull,
      reason: 'a hit without a page here is a line of text',
    );

    await screen.tap('Harbour');
    expect(screen.says('Brand 12'), isTrue);
  });

  testWidgets('is one entry of the app, and where somebody starts who has nothing else', (
    tester,
  ) async {
    Widget shell(AuthController auth, FiltersController filters) =>
        ShellScreen(auth: auth, filters: filters, settings: SettingsController());
    final answers = {'/strategy/companies/1/names': _said('Names of the first')};

    final screen = await openStrategy(
      tester,
      pages: const {'strategy.brands': 'open'},
      page: shell,
      answers: answers,
      otherwise: const {'data': <Object>[]},
    );
    expect(screen.says('Names of the first'), isTrue);
    await screen.tap('More');
    expect(screen.times('Strategic Intelligence Center'), 1);

    final off = await openStrategy(
      tester,
      pages: const {'strategy.brands': 'off'},
      page: shell,
      otherwise: const {'data': <Object>[]},
    );
    await off.tap('More');
    expect(off.says('Strategic Intelligence Center'), isFalse);
  });

  testWidgets('its pages are found by name from everywhere in the app', (tester) async {
    final screen = await openStrategy(
      tester,
      pages: _open,
      page: (auth, filters) => SearchScreen(auth: auth, filters: filters),
      answers: {'/strategy/companies/1/names': _said('Names of the first')},
      otherwise: const {'data': <String, Object>{}},
    );
    await tester.enterText(find.byType(TextField), 'Brand');
    await screen.settle();
    await screen.tap('Brand');
    expect(screen.says('Names of the first'), isTrue);
  });

  testWidgets('in Arabic and in large text everything is said and nothing runs over', (
    tester,
  ) async {
    final screen = await openStrategy(
      tester,
      pages: _open,
      locale: 'ar',
      textScale: 2,
      size: const Size(320, 3000),
      page: brands,
      answers: {'/strategy/companies/1/names': _said('أسماء')},
    );

    expect(Directionality.of(tester.element(find.byType(StrategyPage))), TextDirection.rtl);
    expect(screen.says('الأولى للتجارة'), isTrue);
    expect(screen.says('strategy.'), isFalse);
    expect(screen.lines.where((line) => RegExp('[A-Za-z]').hasMatch(line)), isEmpty);
    expect(screen.driftingFigures(), isEmpty);
    expect(tester.takeException(), isNull);
  });

  group('the list', () {
    setUp(() => pagesOfATest = null);

    test('has the pages of the web, in its order, or says why one stays there', () {
      final web = Directory('../backend/resources/js/lib/strategy/pages');
      if (!web.existsSync()) return markTestSkipped('the list of the web is not in this tree');

      final row = RegExp(
        r"\{[^{}]*?id: '([\w.]+)'[^{}]*?key: '(\w+)'(?:[^{}]*?(?:group|within): '([\w.]+)')?",
        dotAll: true,
      );
      for (final file in web.listSync().whereType<File>()) {
        for (final page in row.allMatches(file.readAsStringSync())) {
          if (strategyWebOnly.containsKey(page[1]) || strategyStillToCome.contains(page[1])) {
            continue;
          }
          final here = strategyModule(page[1]!);
          expect(here, isNotNull, reason: '${page[1]} is on the web alone and nothing says why');
          expect(here!.name, page[2]);
          if (here.isEntry) expect(here.group.name, page[3], reason: page[1]);
        }
      }

      final said = File('../backend/resources/js/lib/strategy/sitemap.js').readAsStringSync();
      for (final MapEntry(key: group, value: names) in sitemap.entries) {
        final row = RegExp('${group.name}: \\[([^\\]]*)\\]').firstMatch(said);
        expect(
          [for (final name in RegExp(r"'(\w+)'").allMatches(row?[1] ?? '')) name[1]],
          names,
          reason: group.name,
        );
      }
    });

    test('awaits no page that is here, nor one that stays on the web', () {
      expect(strategyStillToCome.where((page) => strategyModule(page) != null), isEmpty);
      expect(strategyStillToCome.where(strategyWebOnly.containsKey), isEmpty);
    });

    test('names every page once, with an address and a way to it', () {
      expect({for (final page in strategyPages) page.page}, hasLength(strategyPages.length));
      for (final page in strategyPages) {
        // The control tower is the entry itself, and stands at its address. Every other page is below it.
        expect(
          page.address,
          page.page == 'strategy.tower' ? '/strategy' : startsWith('/strategy/'),
          reason: page.page,
        );
        expect(page.group, isNotNull);
      }
    });
  });

  testWidgets('settings turn a company with a reason, and say who may do what', (tester) async {
    pagesOfATest = null;
    Map<String, dynamic> center({bool secondIsOn = false}) => {
      'data': {
        'is_on': true,
        'since': '2026-12-01T08:00:00+00:00',
        'by': 'Owner',
        'reason': null,
        'companies': [
          {'id': 1, 'name': 'First Trading', 'is_on': true, 'since': '2026-12-01', 'by': 'Owner'},
          {'id': 2, 'name': 'Second Retail', 'is_on': secondIsOn},
        ],
      },
    };
    var secondIsOn = false;
    final screen = await openStrategy(
      tester,
      permissions: const ['strategy.view', 'strategy.administer'],
      page: (auth, filters) => strategyModule('strategy.settings')!.screen(auth, filters),
      answers: {
        '/strategy/center/switch': (Asked _) async => center(secondIsOn: secondIsOn),
        '/strategy/center/settings': {
          'data': {
            'permissions': [
              {
                'key': 'strategy.administer',
                'name': 'Administer the center',
                'name_ar': 'إدارة المركز',
                'does': 'Turns it on and off.',
                'does_ar': 'يشغّله ويوقفه.',
                'is_sensitive': true,
              },
            ],
          },
        },
        'PUT /strategy/center/companies/2/switch': (Asked _) async {
          secondIsOn = true;

          return center(secondIsOn: true);
        },
      },
    );
    expect(screen.says('turned on by Owner'), isTrue);
    expect(screen.says('1 of 2'), isTrue);

    // The rights are looked up under their row.
    expect(screen.says('Administer the center'), isFalse);
    await screen.tap('Sensitive');
    expect(screen.says('Administer the center'), isTrue);
    expect(screen.says('Turns it on and off.'), isTrue);

    // The whole center is turned by the button on the leading piece, and that asks first.
    await screen.tap('Turn off');
    expect(screen.says('Turn the center off?'), isTrue);
    await tester.tapAt(const Offset(20, 20));
    await tester.pumpAndSettle();
    expect(screen.says('Turn the center off?'), isFalse);

    // The switch of a company asks, and stands where it stood until the answer is there.
    final second = find.descendant(
      of: find.ancestor(of: find.textContaining('Second Retail'), matching: find.byType(EntryRow)),
      matching: find.byType(Switch),
    );
    await tester.ensureVisible(second);
    await tester.pumpAndSettle();
    await tester.tap(second);
    await tester.pumpAndSettle();
    expect(screen.says('Turn the center on for Second Retail?'), isTrue);
    expect(tester.widget<Switch>(second).value, isFalse);
    await screen.enter('Reason', 'The profile is approved');
    await screen.send('Turn on');

    final sent = screen.asked.singleWhere((one) => one.method == 'PUT');
    expect(sent.body, {'on': true, 'reason': 'The profile is approved'});
    expect(screen.says('Turned on.'), isTrue);
    expect(tester.widget<Switch>(second).value, isTrue);
    expect(screen.says('2 of 2'), isTrue);
  });
}
