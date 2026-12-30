/// The reporting-currency control, and what "no override" looks like.
///
/// The filter's currency is nullable: null means the reader's own reporting currency, which
/// is the normal state. On the web that null drew a select with nothing in it — a labelled
/// empty box, which reads as a figure the page failed to load — and here it drew a row of
/// chips with none of them lit, which is quieter but says no more. Worse, a reader who had
/// chosen a currency could only get back to the default by tapping the lit chip a second
/// time: an undo that nothing on the screen offers.
///
/// So the default is a chip of its own, and these tests hold that.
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
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, Choice, ChoiceRow, HeadBar;
import 'package:premier_dashboard/ui/screens/filter_sheet.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';
// The sheet wraps an Odoo account's name in a first-strong isolate, so that a Latin name in an
// Arabic screen keeps its own direction without dragging the line's alignment with it. The
// finders here ask for the string the widget actually holds rather than re-typing the markers.
import 'package:premier_dashboard/ui/widgets/primitives.dart' show ScreenTitle, isolated;

import 'fonts.dart';

FiltersController _controller() => FiltersController()
  ..available = const [
    Company(id: 1, name: 'First', displayName: 'First', currency: 'KWD'),
    Company(id: 2, name: 'Second', displayName: 'Second', currency: 'AED'),
  ];

Future<void> _openSheet(WidgetTester tester, FiltersController filters, {Locale? locale}) async {
  await tester.pumpWidget(
    MaterialApp(
      locale: locale ?? const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: withTestFont(AppTheme.light()),
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFilterSheet(context, filters),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ),
  );
  // The Strings delegate resolves asynchronously, so the first frame is empty.
  await tester.pumpAndSettle();
  await tester.tap(find.text('open'));
  await tester.pumpAndSettle();
}

void main() {
  _parsingTests();
  _accountParsingTests();

  setUpAll(loadTestFonts);

  testWidgets('no override is a chip, and it is the one that is lit', (tester) async {
    final filters = _controller();
    await _openSheet(tester, filters);

    final chip = tester.widget<Choice>(find.widgetWithText(Choice, 'Default'));
    expect(chip.isOn, isTrue, reason: 'null currency should read as the default, not as nothing');

    for (final code in ['KWD', 'AED']) {
      expect(tester.widget<Choice>(find.widgetWithText(Choice, code)).isOn, isFalse);
    }
  });

  testWidgets('a reader who chose a currency can get back to the default', (tester) async {
    final filters = _controller()..currency = 'AED';
    await _openSheet(tester, filters);

    expect(tester.widget<Choice>(find.widgetWithText(Choice, 'AED')).isOn, isTrue);

    await tester.ensureVisible(find.widgetWithText(Choice, 'Default'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(Choice, 'Default'));
    await tester.pumpAndSettle();

    expect(tester.widget<Choice>(find.widgetWithText(Choice, 'Default')).isOn, isTrue);
    expect(tester.widget<Choice>(find.widgetWithText(Choice, 'AED')).isOn, isFalse);
  });

  testWidgets('tapping a lit currency chip no longer silently clears it', (tester) async {
    // The old behaviour: the chip toggled, so a second tap on the current currency reset the
    // filter to the default with nothing to say it had. A chip that is already the answer
    // stays the answer.
    final filters = _controller()..currency = 'KWD';
    await _openSheet(tester, filters);

    await tester.ensureVisible(find.widgetWithText(Choice, 'KWD'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(Choice, 'KWD'));
    await tester.pumpAndSettle();

    expect(tester.widget<Choice>(find.widgetWithText(Choice, 'KWD')).isOn, isTrue);
  });

  testWidgets('what applies the choices is in sight however long they are', (tester) async {
    tester.view.physicalSize = const Size(360, 560);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await _openSheet(tester, _controller());

    expect(find.widgetWithText(Act, 'Apply').hitTestable(), findsOneWidget);
    expect(find.widgetWithText(Choice, 'KWD').hitTestable(), findsNothing);
  });

  testWidgets('the default chip is written in Arabic too', (tester) async {
    await _openSheet(tester, _controller(), locale: const Locale('ar'));
    expect(find.widgetWithText(Choice, 'الافتراضية'), findsOneWidget);
  });

  // ── The tax presentation a two-position control must not destroy ──────────────────────

  group('a round trip through the sheet', () {
    /// The sheet is taller than the default test view, so everything is scrolled to before
    /// it is tapped: a tap at the coordinates of an off-screen chip lands on whatever is
    /// drawn there instead, which looks like a tap that did nothing.
    Future<void> tapInSheet(WidgetTester tester, Finder target) async {
      await tester.ensureVisible(target);
      await tester.pumpAndSettle();
      await tester.tap(target);
      await tester.pumpAndSettle();
    }

    Future<void> openTall(WidgetTester tester, FiltersController filters) async {
      tester.view.physicalSize = const Size(420, 2200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await _openSheet(tester, filters);
    }

    /// Open the sheet, change only the period, press Apply.
    Future<void> changeOnlyThePeriod(WidgetTester tester, FiltersController filters) async {
      await openTall(tester, filters);
      await tapInSheet(tester, find.widgetWithText(Choice, 'This month'));
      await tapInSheet(tester, find.widgetWithText(Act, 'Apply'));
    }

    for (final presentation in FiltersController.taxPresentations) {
      testWidgets('keeps the "$presentation" presentation the reader never touched', (
        tester,
      ) async {
        // The sheet's control has two positions; the model has four. `_apply` wrote the
        // control back unconditionally, so a reader on the Reports Centre who chose
        // `tax_only` or `breakdown` and then changed the date silently lost it — the
        // figures reverted to excluding-tax, correctly labelled, and the setting had to be
        // re-made after every date change.
        final filters = _controller()..setTax(presentation);

        await changeOnlyThePeriod(tester, filters);

        expect(filters.preset, 'this_month', reason: 'the period is what the reader changed');
        expect(filters.tax, presentation);
        expect(filters.analyticsQuery['tax'], presentation);
      });
    }

    testWidgets('a reader who does move the tax control gets what they chose', (tester) async {
      final filters = _controller()..setTax('breakdown');

      await openTall(tester, filters);
      await tapInSheet(tester, find.text('Including tax'));
      await tapInSheet(tester, find.widgetWithText(Act, 'Apply'));

      expect(filters.tax, 'including');
      expect(filters.taxBasis, 'including_tax');
    });

    testWidgets('Apply commits the companies, the currency and the window together', (
      tester,
    ) async {
      final filters = _controller();
      var notifications = 0;
      filters.addListener(() => notifications++);

      await openTall(tester, filters);
      await tapInSheet(tester, find.widgetWithText(ChoiceRow, 'Second'));
      await tapInSheet(tester, find.widgetWithText(Choice, 'AED'));
      await tapInSheet(tester, find.widgetWithText(Choice, 'This month'));
      await tapInSheet(tester, find.widgetWithText(Act, 'Apply'));

      expect(filters.companyIds, {2});
      expect(filters.currency, 'AED');
      expect(filters.preset, 'this_month');
      expect(
        notifications,
        1,
        reason: 'one Apply is one question; it used to be four, three of them unchosen',
      );
    });

    testWidgets('Apply on an untouched sheet tells nobody anything', (tester) async {
      final filters = _controller()..setPreset('this_month');
      var notifications = 0;
      filters.addListener(() => notifications++);

      await openTall(tester, filters);
      await tapInSheet(tester, find.widgetWithText(Act, 'Apply'));

      expect(notifications, 0);
    });
  });

  // ── The Odoo account each company belongs to — V3 §7 ──────────────────────────────────

  testWidgets('the companies are grouped under the account each belongs to', (tester) async {
    await _openSheet(tester, _twoAccounts());

    expect(find.text(isolated('Premier Group')), findsOneWidget);
    expect(find.text(isolated('Nahda Holding')), findsOneWidget);

    // The heading sits above its own account's chips, which is what makes it a grouping rather
    // than a line of text: the first group's companies come before the second's heading.
    final premierHeading = tester.getTopLeft(find.text(isolated('Premier Group'))).dy;
    final nahdaHeading = tester.getTopLeft(find.text(isolated('Nahda Holding'))).dy;
    final logistics = tester.getTopLeft(find.widgetWithText(ChoiceRow, 'Premier Logistics')).dy;
    final nahdaCompany = tester.getTopLeft(find.widgetWithText(ChoiceRow, 'Nahda Trading')).dy;

    expect(premierHeading, lessThan(logistics));
    expect(logistics, lessThan(nahdaHeading));
    expect(nahdaHeading, lessThan(nahdaCompany));
  });

  testWidgets('one account draws no heading at all', (tester) async {
    // Every company in one connected Odoo account is the common case, and a heading that is
    // always the same word is noise.
    await _openSheet(tester, _oneAccount());

    expect(find.text(isolated('Premier Group')), findsNothing);
    expect(find.widgetWithText(ChoiceRow, 'Cedarline'), findsOneWidget);
    expect(find.widgetWithText(ChoiceRow, 'Premier Logistics'), findsOneWidget);
    expect(
      find.widgetWithText(Act, 'Select all'),
      findsNothing,
      reason: 'with one account, "this account" and "all companies" are the same selection',
    );
  });

  testWidgets("an account's select-all chooses exactly that account's companies", (tester) async {
    final filters = _twoAccounts()
      ..canCombine = true
      // Chosen before: the other account's company, which must not survive.
      ..companyIds = {3};
    await _openSheet(tester, filters);

    await _takeAccount(tester, 'Premier Group');
    await tester.ensureVisible(find.widgetWithText(Act, 'Apply'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(Act, 'Apply'));
    await tester.pumpAndSettle();

    expect(filters.companyIds, {1, 2});
  });

  testWidgets('select-all on the other account chooses only its one company', (tester) async {
    final filters = _twoAccounts()
      ..canCombine = true
      ..companyIds = {1, 2};
    await _openSheet(tester, filters);

    await _takeAccount(tester, 'Nahda Holding');
    await tester.tap(find.widgetWithText(Act, 'Apply'));
    await tester.pumpAndSettle();

    expect(filters.companyIds, {3}, reason: 'the selection is replaced, not added to');
  });

  testWidgets('without the combined permission the heading is a label, not a control', (
    tester,
  ) async {
    // Two companies is a combination, and V3 §8 makes that a permission the server enforces on
    // every request. An account of one company is not a combination, so it keeps its control.
    final filters = _twoAccounts()..canCombine = false;
    await _openSheet(tester, filters);

    expect(find.text(isolated('Premier Group')), findsOneWidget, reason: 'the name is still said');
    expect(find.text(isolated('Nahda Holding')), findsOneWidget);
    expect(find.widgetWithText(Act, 'Select all'), findsOneWidget);

    // The one that remains belongs to the single-company account.
    final control = tester.getTopLeft(find.widgetWithText(Act, 'Select all')).dy;
    expect(control, greaterThan(tester.getTopLeft(find.text(isolated('Premier Group'))).dy));
    expect(control, closeTo(tester.getTopLeft(find.text(isolated('Nahda Holding'))).dy, 24));
  });

  testWidgets('all companies chooses every one of them by name', (tester) async {
    // A request that names none is answered for one company, so nothing chosen cannot mean all.
    final filters = _twoAccounts()
      ..canCombine = true
      ..companyIds = {3};
    await _openSheet(tester, filters);

    await _tapChip(tester, 'All companies');
    await tester.tap(find.widgetWithText(Act, 'Apply'));
    await tester.pumpAndSettle();

    expect(filters.companyIds, {1, 2, 3});
    expect(filters.query['companies'], [1, 2, 3]);
  });

  testWidgets('several companies together are added up, and a business kept twice is named', (
    tester,
  ) async {
    const added =
        'What these companies have is added up as it stands. What they sold to each other is still in it.';
    final filters = _twoAccounts()
      ..canCombine = true
      ..keptTwice = const [(one: 1, other: 3)]
      ..companyIds = {1};
    await _openSheet(tester, filters);
    expect(find.text(added), findsNothing, reason: 'one company alone is nothing added up');

    await _takeAccount(tester, 'Premier Group');
    expect(find.text(added), findsOneWidget);
    expect(find.textContaining('look like one business'), findsNothing);

    await tester.ensureVisible(find.widgetWithText(ChoiceRow, 'Nahda Trading'));
    await tester.tap(find.widgetWithText(ChoiceRow, 'Nahda Trading'));
    await tester.pumpAndSettle();
    expect(
      find.text(
        '${isolated('Cedarline')} and ${isolated('Nahda Trading')} look like one business kept in two Odoo accounts. '
        'Together, its figures are counted twice.',
      ),
      findsOneWidget,
    );
  });

  testWidgets('a reader who may not combine chooses between companies', (tester) async {
    final filters = _twoAccounts()
      ..canCombine = false
      ..companyIds = {1};
    await _openSheet(tester, filters);

    expect(find.widgetWithText(ChoiceRow, 'All companies'), findsNothing);
    await _tapChip(tester, 'Nahda Trading');
    await tester.tap(find.widgetWithText(Act, 'Apply'));
    await tester.pumpAndSettle();

    expect(filters.companyIds, {3}, reason: 'the server refuses the pair on every read');
  });

  test('one tap on a company, from each place the selection can stand', () {
    Set<int> tap(Set<int> chosen, int id) =>
        companyTapped(chosen, id, available: 3, canCombine: true);

    expect(tap({1, 2, 3}, 2), {2}, reason: 'from every company, a tap means that one');
    expect(tap({1}, 3), {1, 3});
    expect(tap({1, 3}, 1), {3});
    expect(tap({3}, 3), {3}, reason: 'figures always belong to some company');
  });

  testWidgets('with the permission every account can be taken whole', (tester) async {
    await _openSheet(tester, _twoAccounts()..canCombine = true);

    expect(find.widgetWithText(Act, 'Select all'), findsNWidgets(2));
  });

  testWidgets('the select-all is written in Arabic too', (tester) async {
    await _openSheet(tester, _twoAccounts()..canCombine = true, locale: const Locale('ar'));

    expect(find.widgetWithText(Act, 'تحديد الكل'), findsNWidgets(2));
  });

  testWidgets('the filter button names the account whose figures are on screen', (tester) async {
    final filters = _twoAccounts()..companyIds = {1, 2};
    await _pumpButton(tester, filters);

    expect(find.text(isolated('Premier Group')), findsOneWidget);
    expect(
      find.text('Last 30 days'),
      findsOneWidget,
      reason: "the period is still the button's first duty",
    );
  });

  testWidgets(
    'a page gone into keeps its name in full size, and the days give up their words for it',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      Future<double> name(List<Widget> beside) async {
        await tester.pumpWidget(
          MaterialApp(
            key: UniqueKey(),
            locale: const Locale('ar'),
            supportedLocales: const [Locale('ar'), Locale('en')],
            localizationsDelegates: const [
              Strings.delegate,
              ...GlobalMaterialLocalizations.delegates,
              GlobalWidgetsLocalizations.delegate,
            ],
            theme: withTestFont(AppTheme.light()),
            home: Builder(
              builder: (context) => TextButton(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => Scaffold(
                      appBar: HeadBar(
                        title: const ScreenTitle('المالية'),
                        actions: [
                          ...beside,
                          FilterButton(filters: _controller()..companyIds = {1}),
                        ],
                      ),
                    ),
                  ),
                ),
                child: const Text('open'),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.text('open'));
        await tester.pumpAndSettle();

        return tester.getRect(find.text('المالية')).height;
      }

      final alone = await name(const []);
      expect(find.text('آخر 30 يوماً'), findsOneWidget);

      final crowded = await name([
        IconButton(onPressed: () {}, icon: const Icon(Icons.search)),
        IconButton(onPressed: () {}, icon: const Icon(Icons.star)),
      ]);
      expect(crowded, alone);
      expect(find.text('آخر 30 يوماً'), findsNothing);
      expect(
        find.bySemanticsLabel('آخر 30 يوماً'),
        findsOneWidget,
        reason: 'the button still says which days it stands for',
      );
    },
  );

  // ── Two accounts that happen to share a name — V3 §7 ──────────────────────────────────

  test('the account indicator keeps two same-named accounts apart', () {
    /*
     * The grouping keys on the account id and says so; this used to gather a `Set<String?>` of
     * names, so two Odoo accounts called the same thing collapsed to one here and stayed two
     * there. A selection spanning both was then labelled with the shared name, and the app bar
     * answered "whose figures am I reading" with one account's name over figures that combine
     * two. Both now key on the id, and this is built out of `groupByAccount`.
     */
    FiltersController colliding() => FiltersController()
      ..available = const [
        Company(
          id: 1,
          name: 'A',
          displayName: 'A',
          connectionId: 7,
          connectionName: 'Premier Group',
        ),
        Company(
          id: 2,
          name: 'B',
          displayName: 'B',
          connectionId: 9,
          connectionName: 'Premier Group',
        ),
      ];

    expect(colliding().accounts.map((a) => a.id), [7, 9]);
    expect(
      (colliding()..companyIds = {1, 2}).activeAccountName,
      isNull,
      reason: 'two accounts are two accounts, whatever they are called',
    );

    // Inside either one the name is still said: the silence is about the span, not the name.
    expect((colliding()..companyIds = {1}).activeAccountName, 'Premier Group');
    expect((colliding()..companyIds = {2}).activeAccountName, 'Premier Group');
    expect(colliding().activeAccountName, isNull, reason: 'nothing is known yet');
  });

  testWidgets('the filter button names no account when two same-named ones are in scope', (
    tester,
  ) async {
    final filters = FiltersController()
      ..available = const [
        Company(
          id: 1,
          name: 'A',
          displayName: 'A',
          connectionId: 7,
          connectionName: 'Premier Group',
        ),
        Company(
          id: 2,
          name: 'B',
          displayName: 'B',
          connectionId: 9,
          connectionName: 'Premier Group',
        ),
      ]
      ..companyIds = {1, 2};

    await _pumpButton(tester, filters);

    expect(find.text(isolated('Premier Group')), findsNothing);
    expect(find.text('Last 30 days'), findsOneWidget);
  });

  // ── What the shell gives the sheet — V3 §7, §8, §9 ─────────────────────────────────────

  testWidgets('the shipped shell fills the sheet with the reader\'s permitted companies', (
    tester,
  ) async {
    /*
     * The defect these two close. The sheet's only filler was a silent `GET /api/v1/companies`,
     * which returns `CompanyContext::companies()` — the RESOLVED scope, which for any reader
     * without a stored, still-authorised multi-company choice is one company. The company
     * section is gated on `available.length > 1`, so for a default reader the chips, the
     * account headings and the select-all were all hidden, and `canCombine` was never set by
     * anything in `lib/` at all: the select-all was dead code in the shipped app and green in
     * the tests only because the tests set the flag themselves.
     */
    final filters = await _pumpShell(
      tester,
      permissions: ['dashboard.view', 'reports.view_combined'],
    );

    expect(filters.available.map((c) => c.id), [
      1,
      2,
      3,
    ], reason: 'the grant, not the single company the request resolved to');
    expect(filters.spansAccounts, isTrue);
    expect(filters.companyIds, {1}, reason: 'and the company a silent request is answered for');
    expect(
      filters.canCombine,
      isTrue,
      reason: "nothing in lib/ set this; the server's own permission answer is what decides it",
    );
  });

  testWidgets('the shell leaves the select-all off for a reader who may not combine', (
    tester,
  ) async {
    // It is a permission, so the answer comes from the server and not from a rule invented
    // here: a reader without `reports.view_combined` is refused the request either way.
    final filters = await _pumpShell(tester, permissions: ['dashboard.view']);

    expect(filters.available, hasLength(3));
    expect(filters.canCombine, isFalse);
  });

  testWidgets('the sheet the shell filled draws the groups and the controls', (tester) async {
    // The other half of the failure: a controller that is filled correctly and a sheet that
    // never gets there. Same controller, same app, sheet opened as a reader opens it.
    final filters = await _pumpShell(
      tester,
      permissions: ['dashboard.view', 'reports.view_combined'],
    );

    await _openSheet(tester, filters);

    expect(find.text(isolated('Premier Group')), findsOneWidget);
    expect(find.text(isolated('Nahda Holding')), findsOneWidget);
    expect(find.widgetWithText(Act, 'Select all'), findsNWidgets(2));
  });

  testWidgets('the filter button names no account where naming one would guess', (tester) async {
    // One account: the same word on every screen. Two in scope: no single account is "the"
    // account. Neither is said rather than one being picked.
    await _pumpButton(tester, _oneAccount()..companyIds = {1});
    expect(find.text(isolated('Premier Group')), findsNothing);

    await _pumpButton(tester, _twoAccounts()..companyIds = {2, 3});
    expect(find.text(isolated('Premier Group')), findsNothing);
    expect(find.text(isolated('Nahda Holding')), findsNothing);
  });
}

/// Two connected Odoo accounts, with two companies in one of them and one in the other.
FiltersController _twoAccounts() => FiltersController()
  ..available = const [
    Company(
      id: 1,
      name: 'Cedarline',
      displayName: 'Cedarline',
      currency: 'KWD',
      connectionId: 7,
      connectionName: 'Premier Group',
    ),
    Company(
      id: 2,
      name: 'Premier Logistics',
      displayName: 'Premier Logistics',
      currency: 'KWD',
      connectionId: 7,
      connectionName: 'Premier Group',
    ),
    Company(
      id: 3,
      name: 'Nahda Trading',
      displayName: 'Nahda Trading',
      currency: 'AED',
      connectionId: 9,
      connectionName: 'Nahda Holding',
    ),
  ];

/// The common case: every company in one connected account.
FiltersController _oneAccount() => FiltersController()
  ..available = const [
    Company(
      id: 1,
      name: 'Cedarline',
      displayName: 'Cedarline',
      currency: 'KWD',
      connectionId: 7,
      connectionName: 'Premier Group',
    ),
    Company(
      id: 2,
      name: 'Premier Logistics',
      displayName: 'Premier Logistics',
      currency: 'KWD',
      connectionId: 7,
      connectionName: 'Premier Group',
    ),
  ];

/// Tap the select-all that sits beside [account]'s heading, scrolling it into view first.
///
/// The sheet scrolls, and a control below the fold cannot be tapped; `ensureVisible` is what
/// a reader does with a thumb.
Future<void> _takeAccount(WidgetTester tester, String account) async {
  final heading = find.text(isolated(account));
  await tester.ensureVisible(heading);
  await tester.pumpAndSettle();

  final control = find.descendant(
    of: find.ancestor(of: heading, matching: find.byType(Row)).first,
    matching: find.byType(Act),
  );

  expect(control, findsOneWidget, reason: 'no select-all beside $account');
  await tester.tap(control);
  await tester.pumpAndSettle();
}

/// The filter button on its own, which is how it appears in every app bar.
Future<void> _pumpButton(WidgetTester tester, FiltersController filters) async {
  await tester.pumpWidget(
    MaterialApp(
      locale: const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: withTestFont(AppTheme.light()),
      home: Scaffold(
        appBar: AppBar(actions: [FilterButton(filters: filters)]),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

/// The account on the payload, and the grouping built from it.
///
/// The widget tests above build `Company` through its constructor, so the parse that stands
/// between the API and the sheet needs holding separately — the same gap that left `currency`
/// null on every path until it was found.
void _accountParsingTests() {
  group('Company.from, the Odoo account', () {
    test('reads the connection CompanySummaryResource sends', () {
      final company = Company.from(const {
        'id': 4,
        'name': 'Cedarline',
        'odoo_name': 'Cedarline Co. W.L.L.',
        'currency_code': 'KWD',
        'accent_color': '#1D4ED8',
        'is_active': true,
        'odoo_connection': {'id': 7, 'name': 'Premier Group'},
      });

      expect(company.connectionId, 7);
      expect(company.connectionName, 'Premier Group');
    });

    test('a payload with no connection leaves both null, and invents no name', () {
      // What an older server sends. The sheet then draws the flat list of chips it drew before
      // this existed, rather than a heading built out of nothing.
      final company = Company.from(const {'id': 5, 'name': 'Second Co.'});

      expect(company.connectionId, isNull);
      expect(company.connectionName, isNull);
    });

    test('a connection named null is no name at all', () {
      // `'${null}'` is the four letters n-u-l-l, which would read as an account called "null".
      final company = Company.from(const {
        'id': 6,
        'name': 'Third Co.',
        'odoo_connection': {'id': 9, 'name': null},
      });

      expect(company.connectionId, 9);
      expect(company.connectionName, isNull);
    });
  });

  group('groupByAccount', () {
    Company of(int id, int? connectionId, String? connectionName) => Company(
      id: id,
      name: 'Company $id',
      displayName: 'Company $id',
      connectionId: connectionId,
      connectionName: connectionName,
    );

    test('gathers companies under their account, in the order the server sent them', () {
      final accounts = groupByAccount([
        of(1, 7, 'Premier Group'),
        of(3, 9, 'Nahda Holding'),
        of(2, 7, 'Premier Group'),
      ]);

      expect(accounts.map((a) => a.id), [7, 9]);
      expect(accounts.first.companyIds, {1, 2});
      expect(accounts.last.companyIds, {3});
    });

    test('two accounts that happen to share a name stay two groups', () {
      final accounts = groupByAccount([of(1, 7, 'Premier'), of(2, 9, 'Premier')]);

      expect(accounts.map((a) => a.id), [7, 9], reason: 'grouping is by account id, never by name');
    });

    test('companies with no named account make one unnamed group', () {
      final accounts = groupByAccount([of(1, null, null), of(2, null, null)]);

      expect(accounts, hasLength(1));
      expect(accounts.single.name, isNull);
    });
  });

  group('the account whose figures are on screen', () {
    FiltersController controller() => FiltersController()
      ..available = const [
        Company(
          id: 1,
          name: 'A',
          displayName: 'A',
          connectionId: 7,
          connectionName: 'Premier Group',
        ),
        Company(
          id: 2,
          name: 'B',
          displayName: 'B',
          connectionId: 7,
          connectionName: 'Premier Group',
        ),
        Company(
          id: 3,
          name: 'C',
          displayName: 'C',
          connectionId: 9,
          connectionName: 'Nahda Holding',
        ),
      ];

    test('is named when the selection sits inside one account', () {
      expect((controller()..companyIds = {1}).activeAccountName, 'Premier Group');
      expect((controller()..companyIds = {1, 2}).activeAccountName, 'Premier Group');
      expect((controller()..companyIds = {3}).activeAccountName, 'Nahda Holding');
    });

    test('is not named when the scope spans two accounts, or is everything', () {
      expect((controller()..companyIds = {2, 3}).activeAccountName, isNull);
      expect((controller()..companyIds = {1, 2, 3}).activeAccountName, isNull);
    });

    test('is not named when the reader holds only one account', () {
      final one = FiltersController()
        ..available = const [
          Company(
            id: 1,
            name: 'A',
            displayName: 'A',
            connectionId: 7,
            connectionName: 'Premier Group',
          ),
          Company(
            id: 2,
            name: 'B',
            displayName: 'B',
            connectionId: 7,
            connectionName: 'Premier Group',
          ),
        ]
        ..companyIds = {1};

      expect(one.activeAccountName, isNull);
      expect(one.spansAccounts, isFalse);
    });
  });
}

/// The payload the control actually receives.
///
/// Every test above builds `Company` through its constructor, so the parse that stands between
/// the API and the control was exercised by nothing — and it read three keys the API has never
/// sent. A currency row that can only appear when `currency` is non-null, fed by a parse that
/// always returned null, is a control that cannot be reached: it passed every test it had.
///
/// The map here is `CompanySummaryResource::toArray()` verbatim.
void _parsingTests() {
  group('Company.from', () {
    test('reads the keys CompanySummaryResource actually sends', () {
      final company = Company.from(const {
        'id': 4,
        'name': 'Cedarline',
        'odoo_name': 'Cedarline Co. W.L.L.',
        'currency_code': 'KWD',
        'accent_color': '#1D4ED8',
        'is_active': true,
      });

      expect(company.id, 4);
      expect(company.displayName, 'Cedarline', reason: 'the owner display override');
      expect(company.name, 'Cedarline Co. W.L.L.', reason: "Odoo's own name");
      expect(company.currency, 'KWD', reason: 'the reporting-currency control reads this');
      expect(company.color, '#1D4ED8');
    });

    test('falls back when the override is absent', () {
      final company = Company.from(const {'id': 5, 'odoo_name': 'Second Co.'});

      expect(company.displayName, 'Second Co.');
      expect(company.name, 'Second Co.');
      expect(company.currency, isNull);
    });
  });
}

/// A handset that has a token and keeps nothing between tests.
class _ShellStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'test-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<void> clearAll() async {}

  @override
  Future<String?> readDeviceId() async => 'test-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// The server the shell actually talks to, with the two answers this file is about.
///
/// `/auth/me` carries the reader's GRANT — three companies in two Odoo accounts — and their
/// permissions. `/companies` carries the RESOLVED scope, which is what a silent request gets:
/// one company. Everything else answers empty, which is enough for the shell to build.
class _ShellClient extends http.BaseClient {
  _ShellClient({required this.permissions});

  final List<String> permissions;

  static const _granted = [
    {
      'id': 1,
      'name': 'Cedarline',
      'odoo_name': 'Cedarline',
      'currency_code': 'KWD',
      'is_active': true,
      'odoo_connection': {'id': 7, 'name': 'Premier Group'},
    },
    {
      'id': 2,
      'name': 'Premier Logistics',
      'odoo_name': 'Premier Logistics',
      'currency_code': 'KWD',
      'is_active': true,
      'odoo_connection': {'id': 7, 'name': 'Premier Group'},
    },
    {
      'id': 3,
      'name': 'Nahda Trading',
      'odoo_name': 'Nahda Trading',
      'currency_code': 'AED',
      'is_active': true,
      'odoo_connection': {'id': 9, 'name': 'Nahda Holding'},
    },
  ];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final body = switch (path) {
      '/auth/me' => {
        'user': {
          'id': 1,
          'name': 'Reader',
          'email': 'reader@premier-dash.test',
          'is_owner': false,
          'permissions': permissions,
          'companies': _granted,
          'preferences': {'locale': 'en', 'reporting_currency': 'KWD'},
          'security': {'must_change_password': false, 'two_factor_enabled': false},
        },
        'server_time': '2026-01-01T00:00:00+00:00',
        'demo_mode': false,
      },
      // `ScopeSelection::remembered()` answers a silent request with a single company.
      '/companies' => {
        'data': [_granted.first],
        'meta': {
          'scope': [1],
        },
      },
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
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

/// Build the real shell against that server and hand back the controller it filled.
/// Taps a company chip, scrolled to first: the sheet is taller than the screen under it.
Future<void> _tapChip(WidgetTester tester, String label) async {
  final chip = find.widgetWithText(ChoiceRow, label);
  await tester.ensureVisible(chip);
  await tester.pumpAndSettle();
  await tester.tap(chip);
  await tester.pumpAndSettle();
  await tester.ensureVisible(find.widgetWithText(Act, 'Apply'));
  await tester.pumpAndSettle();
}

Future<FiltersController> _pumpShell(
  WidgetTester tester, {
  required List<String> permissions,
}) async {
  SharedPreferences.setMockInitialValues({'premier.locale': 'en'});

  tester.view.physicalSize = const Size(390, 1400);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  final auth = AuthController(
    store: _ShellStore(),
    httpClient: _ShellClient(permissions: permissions),
  );
  final filters = FiltersController();
  await auth.bootstrap(biometricRequired: false);

  await tester.pumpWidget(
    MaterialApp(
      locale: const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: withTestFont(AppTheme.light()),
      home: ShellScreen(auth: auth, filters: filters, settings: SettingsController()),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));

  return filters;
}
