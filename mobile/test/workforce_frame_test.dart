import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/workforce_view.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_links.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_page.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'workforce_screen.dart';
import 'workforce_still_to_come.dart';

/// Pages the frame is tried on: a list that can be drawn, the record behind it, and one's own.
class _Page extends WorkforceModule {
  const _Page(
    super.page,
    this.address, {
    super.group,
    super.behind,
    super.whose,
    super.takes,
    super.isDrawn,
    required super.opens,
  }) : super(piece: 'shell', name: 'work');

  @override
  final String address;

  @override
  String get label => 'workforce.shell.bar.filters.department';
}

final _pages = [
  _Page(
    'workforce.orders',
    '/workforce/orders',
    group: WorkforceGroup.operations,
    takes: const {
      WorkforceFilter.entity,
      WorkforceFilter.department,
      WorkforceFilter.role,
      WorkforceFilter.days,
    },
    isDrawn: true,
    opens: (auth, filters, _) => _Names('workforce.orders', auth, filters),
  ),
  _Page(
    'workforce.order',
    '/workforce/orders/:order',
    behind: 'workforce.orders',
    opens: (auth, filters, at) =>
        _Names('workforce.order', auth, filters, title: 'Order ${at['order']}'),
  ),
  _Page(
    'workforce.own',
    '/workforce/own',
    group: WorkforceGroup.workforce,
    whose: Whose.mine,
    opens: (auth, filters, _) => _Names('workforce.own', auth, filters),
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
  Widget build(BuildContext context) => WorkforcePage(
    page: page,
    title: title,
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        load: () => subject.desk.read('names'),
        builder: (context, answer) => Text(
          '${mapOf(answer['data'])['said']}${subject.isNarrowed ? ', narrowed' : ''}, ${subject.way.name}',
        ),
      ),
      TextButton(
        onPressed: workforceLink(
          context,
          '/workforce/orders/99?office=22',
          auth: auth,
          filters: filters,
        ),
        child: const Text('To 99'),
      ),
    ],
  );
}

Map<String, dynamic> _said(String words) => {
  'data': {'said': words},
};

const _open = {'workforce.orders': 'open', 'workforce.order': 'open', 'workforce.own': 'open'};

const _choices = {
  'data': {
    'department': [
      {'value': 4, 'name': 'Finance', 'name_ar': 'المالية'},
    ],
    'role': [
      {'value': 'analyst', 'name': 'Analyst', 'name_ar': 'محلل'},
    ],
  },
};

void main() {
  setUp(() => workforcePagesOfATest = _pages);
  tearDown(() => workforcePagesOfATest = null);

  Widget orders(AuthController auth, FiltersController filters) =>
      _Names('workforce.orders', auth, filters);

  const first = '/workforce/offices/21/names';
  const second = '/workforce/offices/22/names';

  Future<LegalScreen> openLink(
    WidgetTester tester,
    String address, {
    Map<String, Object> answers = const {},
    Map<String, String> pages = _open,
    Object? offices,
    void Function(FiltersController filters)? seen,
  }) => openWorkforce(
    tester,
    pages: pages,
    answers: answers,
    offices: offices,
    page: (auth, filters) {
      seen?.call(filters);

      return Scaffold(
        body: Builder(
          builder: (context) {
            final go = workforceLink(context, address, auth: auth, filters: filters);

            return TextButton(onPressed: go, child: Text(go == null ? 'Nowhere' : 'Go'));
          },
        ),
      );
    },
  );

  group('a page', () {
    testWidgets('asks for the office in view and no other, with what it takes', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {first: _said('Of the first')},
      );

      expect(screen.says('Of the first, office'), isTrue);
      final asked = screen.asked.singleWhere((one) => one.path.endsWith('/names'));
      expect(asked.path, first);
      expect(asked.query, {'range': 'last_30_days'});
    });

    testWidgets('of one’s own asks over all of them, and needs only that there is one', (
      tester,
    ) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: (auth, filters) => _Names('workforce.own', auth, filters),
        answers: {'/workforce/mine/names': _said('My own')},
      );

      expect(screen.says('My own'), isTrue);
      expect(screen.says('First Trading'), isFalse);
    });

    testWidgets('drops an answer that comes after another office was chosen', (tester) async {
      final late = Completer<Object>();
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {first: (Asked _) => late.future, second: _said('Of the second')},
      );

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(screen.says('Of the second'), isTrue);

      late.complete(_said('Of the first'));
      await screen.settle();
      expect(screen.says('Of the first'), isFalse);
      expect(screen.says('Of the second'), isTrue);
    });

    testWidgets('that is not theirs asks for nothing of an office', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: const {'workforce.own': 'open'},
        page: orders,
      );

      expect([
        for (final one in screen.asked) one.path,
      ], isNot(contains(startsWith('/workforce/offices/'))));
    });

    testWidgets('closes with a right that is taken away while it is read', (tester) async {
      var isTaken = false;
      late FiltersController kept;
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: (auth, filters) => orders(auth, kept = filters),
        answers: {
          first: (Asked _) async => isTaken
              ? (403, {'code': 'forbidden', 'message': 'No', 'message_ar': 'لا'})
              : _said('Of the first'),
        },
      );
      expect(screen.says('Of the first'), isTrue);

      isTaken = true;
      kept.setPreset('last_month');
      await screen.settle();
      expect(screen.says('Of the first'), isFalse);
    });

    testWidgets('is read as an office or as lists, at one address and on one choice', (
      tester,
    ) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {first: _said('Of the first')},
      );

      await screen.tap('Management view');
      expect(screen.says('Of the first, management'), isTrue);
      expect(screen.says('First Trading'), isTrue);
    });
  });

  group('an office of a group', () {
    testWidgets('is called one, with its companies, and narrowed to one of them', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        offices: workforceOffices(offices: const [groupOffice]),
        answers: {
          '/workforce/offices/30/names': (Asked one) async => _said('Of ${one.query['entity']}'),
          '/workforce/offices/30/choices': _choices,
        },
      );
      expect(screen.says('Premier Group, a group'), isTrue);
      expect(screen.says('One office for First Trading, Second Retail'), isTrue);

      await screen.tap('Last 30 days');
      await screen.tap('Every company of the group');
      await screen.tap('Second Retail');
      await screen.tap('Show');
      expect(screen.says('Of 2, narrowed'), isTrue);
    });

    testWidgets('offers no company where there is one alone', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {first: _said('Names'), '/workforce/offices/21/choices': _choices},
      );

      await screen.tap('Last 30 days');
      expect(screen.says('Every department'), isTrue);
      expect(screen.says('Every company of the group'), isFalse);
    });
  });

  group('a closed office', () {
    Future<LegalScreen> open(WidgetTester tester, Map<String, dynamic> offices) => openWorkforce(
      tester,
      pages: _open,
      page: orders,
      offices: offices,
      answers: {first: _said('Of the first')},
    );

    void asksNothing(LegalScreen screen) =>
        expect(screen.asked.where((one) => one.path.contains('/offices/')), isEmpty);

    testWidgets('says that the center is off', (tester) async {
      final screen = await open(tester, workforceOffices(isOn: false));

      expect(screen.says('The center is off'), isTrue);
      expect(screen.says('somebody who administers the center'), isTrue);
      asksNothing(screen);
    });

    testWidgets('says so in its own words where the page itself is off', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: const {'workforce.orders': 'off'},
        page: orders,
      );

      expect(screen.says('The center is off'), isTrue);
      expect(screen.says('compliance'), isFalse);
    });

    testWidgets('says that no office is theirs', (tester) async {
      final screen = await open(tester, workforceOffices(offices: const []));

      expect(screen.says('No office is open to you'), isTrue);
      asksNothing(screen);
    });

    testWidgets('says of a company without one that it has none yet', (tester) async {
      final screen = await open(
        tester,
        workforceOffices(
          offices: const [
            {'id': null, 'state': 'none'},
          ],
        ),
      );

      expect(screen.says('First Trading has no office yet'), isTrue);
      asksNothing(screen);
    });

    testWidgets('says that it is off, and open for the other', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        offices: workforceOffices(
          offices: const [
            {'state': 'off', 'why': 'off'},
            {'id': 22, 'name': 'Second Retail'},
          ],
        ),
        answers: {second: _said('Of the second')},
      );
      // The one that is open is read first.
      expect(screen.says('Of the second'), isTrue);

      await screen.tap('Second Retail');
      await screen.tap('First Trading, turned off');
      expect(screen.says('First Trading is turned off'), isTrue);
      expect(screen.says('Of the second'), isFalse);
    });

    testWidgets('says that part of the books is missing, or a permission', (tester) async {
      for (final (why, words) in const [
        ('part_of_the_books', 'First Trading is not open to you here'),
        ('group_permission', 'First Trading is not open to you'),
      ]) {
        final screen = await open(
          tester,
          workforceOffices(
            offices: [
              {'why': why},
            ],
          ),
        );
        expect(screen.says(words), isTrue, reason: why);
        asksNothing(screen);
      }
    });

    testWidgets('that rests is read on, with why and since', (tester) async {
      for (final (state, words) in const [
        ('paused', 'This office is paused.'),
        ('stopped', 'This office was stopped.'),
      ]) {
        final screen = await open(
          tester,
          workforceOffices(
            offices: [
              {'state': state, 'state_reason': 'Stocktaking'},
            ],
          ),
        );
        expect(screen.says(words), isTrue);
        expect(screen.says('Stocktaking'), isTrue);
        expect(screen.says('Of the first'), isTrue);
      }
    });
  });

  testWidgets('without a connection it says so and asks again', (tester) async {
    var isDown = true;
    final screen = await openWorkforce(
      tester,
      pages: _open,
      page: orders,
      offices: (Asked _) async => isDown ? throw const SocketException('down') : workforceOffices(),
      answers: {first: _said('Of the first')},
    );
    expect(screen.says('Of the first'), isFalse);

    isDown = false;
    await screen.tap('Try again');
    expect(screen.says('Of the first'), isTrue);
  });

  group('a link', () {
    testWidgets('opens the record on the office it names', (tester) async {
      final screen = await openLink(
        tester,
        '/workforce/orders/12?office=22',
        answers: {second: _said('Of the second')},
      );

      await screen.tap('Go');
      expect(screen.says('Order 12'), isTrue);
      expect(screen.says('Of the second'), isTrue);
      expect(screen.asked.where((one) => one.path.contains('/offices/21/')), isEmpty);
    });

    testWidgets('asks which offices are theirs again before it opens one', (tester) async {
      final screen = await openLink(
        tester,
        '/workforce/orders?office=21',
        seen: (filters) => filters.workforce.remember(mapOf(workforceOffices()['data'])),
        answers: {second: _said('Of the second')},
        offices: workforceOffices(
          offices: const [
            {'id': 22, 'name': 'Second Retail'},
          ],
        ),
      );

      await screen.tap('Go');
      expect(screen.says('This office is not open to you'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/names')), isEmpty);
      await screen.tap('Go to your own offices');
      expect(screen.says('Of the second'), isTrue);
    });

    testWidgets('takes what the page is narrowed to and how it is read', (tester) async {
      final screen = await openLink(
        tester,
        '/workforce/orders?office=21&department=4&range=last_month&view=management',
        answers: {first: _said('Names'), '/workforce/offices/21/choices': _choices},
      );

      await screen.tap('Go');
      expect(screen.says('Names, narrowed, management'), isTrue);
      expect(screen.says('Finance'), isTrue);
      final asked = screen.asked.lastWhere((one) => one.path.endsWith('/names'));
      expect(asked.query, {'range': 'last_month', 'department': '4'});
    });

    testWidgets('of a page that is not theirs leads nowhere', (tester) async {
      for (final address in [
        '/workforce/orders',
        '/workforce/no-such-page',
        '/workforcex',
        'https://elsewhere.test/workforce/own',
      ]) {
        final screen = await openLink(tester, address, pages: const {'workforce.own': 'open'});
        expect(screen.says('Nowhere'), isTrue, reason: address);
      }
    });
  });

  group('a record', () {
    testWidgets('keeps its own office behind one that was opened over it', (tester) async {
      late FiltersController kept;
      final screen = await openLink(
        tester,
        '/workforce/orders/12?office=21',
        seen: (filters) => kept = filters,
        answers: {first: _said('Of the first'), second: _said('Of the second')},
      );
      await screen.tap('Go');
      await screen.tap('To 99');
      expect(kept.workforce.office!['id'], 22);

      tester.state<NavigatorState>(find.byType(Navigator).first).pop();
      await screen.settle();
      expect(screen.says('Order 12'), isTrue);
      expect(screen.says('Of the first'), isTrue);
      expect(kept.workforce.office!['id'], 21);
    });

    testWidgets('gives way to the list where another office is chosen on it', (tester) async {
      final screen = await openLink(
        tester,
        '/workforce/orders/12?office=21',
        answers: {first: _said('Of the first'), second: _said('Of the second')},
      );
      await screen.tap('Go');

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(screen.says('Of the second'), isTrue);
      expect(screen.says('Order 12'), isFalse);
      expect(screen.asked.where((one) => one.path == second), hasLength(1));
    });
  });

  group('what is in view', () {
    testWidgets('is narrowed on one sheet and asked for once', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {
          first: (Asked one) async => _said('In ${one.query['department']}'),
          '/workforce/offices/21/choices': _choices,
        },
      );

      await screen.tap('Last 30 days');
      await screen.tap('Every department');
      await screen.tap('Finance');
      await screen.tap('Show');
      expect(screen.says('In 4, narrowed'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/names')), hasLength(2));
    });

    testWidgets('still opens its sheet where the choices could not be read', (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {
          first: _said('Names'),
          '/workforce/offices/21/choices': (Asked _) async =>
              (500, {'code': 'server_error', 'message': 'No', 'message_ar': 'لا'}),
        },
      );

      await screen.tap('Last 30 days');
      expect(screen.says('The departments and roles of this office could not be read.'), isTrue);
      expect(screen.says('Days'), isTrue);
    });

    testWidgets('is kept under a name and opened again', (tester) async {
      final views = <Map<String, dynamic>>[];
      final screen = await openWorkforce(
        tester,
        pages: _open,
        page: orders,
        answers: {
          first: (Asked one) async => _said('In ${one.query['range']}'),
          'POST /workforce/offices/21/views': (Asked one) async {
            views.add({'id': 5, ...mapOf(one.body)});

            return {'data': views.last};
          },
          '/workforce/offices/21/views': (Asked _) async => {'data': views},
        },
      );

      await tester.tap(find.byTooltip('Saved views'));
      await screen.settle();
      expect(screen.says('No view is saved for this office yet.'), isTrue);
      await screen.enter('Name', 'My month');
      await screen.send('Save this view');
      expect(screen.says('My month'), isTrue);
      expect(views.single['page'], 'workforce.orders');
      expect(views.single['view'], {'range': 'last_30_days', 'view': 'office'});

      await screen.tap('My month');
      expect(screen.says('In last_30_days'), isTrue);
    });
  });

  testWidgets('the search looks in the office in view and opens what is there', (tester) async {
    final screen = await openWorkforce(
      tester,
      pages: _open,
      page: orders,
      answers: {
        first: _said('Of the first'),
        second: _said('Of the second'),
        '/workforce/offices/21/search': {
          'data': [
            {
              'kind': 'order',
              'title': 'Aged debts',
              'title_ar': 'ديون متأخرة',
              'link': '/workforce/orders/99?office=22',
            },
          ],
          'meta': {'failed': <String>[]},
        },
      },
    );

    await tester.tap(find.byTooltip('Search this office'));
    await screen.settle();
    expect(find.byType(SearchScreen), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'aged');
    await tester.pump(const Duration(milliseconds: 600));
    await screen.settle();
    expect(screen.asked.last.query, containsPair('q', 'aged'));
  });

  testWidgets('is one entry of the app, and where somebody starts who has nothing else', (
    tester,
  ) async {
    Widget shell(AuthController auth, FiltersController filters) =>
        ShellScreen(auth: auth, filters: filters, settings: SettingsController());

    final screen = await openWorkforce(
      tester,
      pages: const {'workforce.orders': 'open', 'workforce.own': 'open'},
      page: shell,
      answers: {'/workforce/mine/names': _said('My own')},
      otherwise: const {'data': <Object>[]},
    );
    // The first page of the navigation that is theirs, whatever stands first in a list.
    expect(screen.says('My own'), isTrue);
    await screen.tap('More');
    expect(screen.times('AI Workforce Center'), 1);

    final off = await openWorkforce(
      tester,
      pages: const {'workforce.orders': 'off'},
      page: shell,
      otherwise: const {'data': <Object>[]},
    );
    await off.tap('More');
    expect(off.says('AI Workforce Center'), isFalse);
  });

  testWidgets('in Arabic, dark and in large text everything is said and nothing runs over', (
    tester,
  ) async {
    for (final brightness in Brightness.values) {
      final screen = await openWorkforce(
        tester,
        pages: _open,
        locale: 'ar',
        textScale: 2,
        brightness: brightness,
        size: const Size(320, 3000),
        page: orders,
        offices: workforceOffices(
          offices: const [
            {...groupOffice, 'state': 'paused'},
            {},
          ],
        ),
        answers: {'/workforce/offices/30/names': _said('أسماء')},
      );

      expect(Directionality.of(tester.element(find.byType(WorkforcePage))), TextDirection.rtl);
      expect(screen.says('مجموعة بريمير'), isTrue);
      expect(screen.says('workforce.'), isFalse);
      expect(
        screen.lines.where(
          (line) =>
              RegExp('[A-Za-z]').hasMatch(line.replaceAll(RegExp('To 99|office|management'), '')),
        ),
        isEmpty,
      );
      expect(screen.driftingFigures(), isEmpty);
      expect(tester.takeException(), isNull);
    }
  });

  group('the list', () {
    setUp(() => workforcePagesOfATest = null);

    test('has the pages of the web, in its order, or says why one stays there', () {
      final web = Directory('../backend/resources/js/lib/workforce/pages');
      if (!web.existsSync()) return markTestSkipped('the list of the web is not in this tree');

      final row = RegExp(
        r"\{[^{}]*?id: '([\w.]+)'[^{}]*?key: '(\w+)'(?:[^{}]*?(?:group|within): '([\w.]+)')?",
        dotAll: true,
      );
      for (final file in web.listSync().whereType<File>()) {
        for (final page in row.allMatches(file.readAsStringSync())) {
          if (workforceWebOnly.containsKey(page[1]) || workforceStillToCome.contains(page[1])) {
            continue;
          }
          final here = workforceModule(page[1]!);
          expect(here, isNotNull, reason: '${page[1]} is on the web alone and nothing says why');
          expect(here!.name, page[2]);
          if (here.isEntry) expect(here.group.name, page[3], reason: page[1]);
        }
      }

      final said = File('../backend/resources/js/lib/workforce/sitemap.js').readAsStringSync();
      for (final MapEntry(key: group, value: names) in workforceSitemap.entries) {
        final row = RegExp('${group.name}: \\[([^\\]]*)\\]').firstMatch(said);
        expect(
          [for (final name in RegExp(r"'(\w+)'").allMatches(row?[1] ?? '')) name[1]],
          names,
          reason: group.name,
        );
      }
    });

    test('awaits no page that is here, nor one that stays on the web', () {
      expect(workforceStillToCome.where((page) => workforceModule(page) != null), isEmpty);
      expect(workforceStillToCome.where(workforceWebOnly.containsKey), isEmpty);
    });

    test('names every page once, with an address, a place and a way to it', () {
      expect({for (final page in workforcePages) page.page}, hasLength(workforcePages.length));
      for (final page in workforcePages) {
        expect(
          page.address,
          page.page == 'workforce' ? '/workforce' : startsWith('/workforce/'),
          reason: page.page,
        );
        expect(WorkforceGroup.values, contains(page.group));
        if (page.isEntry) {
          expect(workforceSitemap[page.group], contains(page.name), reason: page.page);
        }
      }
    });
  });
}
