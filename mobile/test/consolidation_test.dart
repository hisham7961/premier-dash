/// A group of companies on the phone: what its pages read out of an answer, and the three states in
/// which a figure does the most harm, which are one that is withheld, one that is incomplete, and one
/// that is not for whoever reads it.
///
/// The answers have the shape of the server's. Every name and figure in them is made up.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/compliance.dart' show Signal;
import 'package:premier_dashboard/models/consolidation.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/consolidation/entries_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/group_links.dart';
import 'package:premier_dashboard/ui/screens/consolidation/group_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/groups_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/line_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/matches_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/paper_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/part_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/report_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/reports_screen.dart';
import 'package:premier_dashboard/ui/screens/consolidation/versions_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/widgets/figures.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';

import 'legal_advice.dart' show Json, ar, en;
import 'legal_screen.dart';

const _english = Strings(Locale('en'));

/// The group, as the server and as the pages address it.
const _group = '/finance/consolidation/groups/3';
const _page = '/finance/consolidation/3';

Json _word(String code, String en, String ar) => {'code': code, 'en': en, 'ar': ar};

final _formal = _word('formal', 'Formal consolidation', 'توحيد رسمي');
final _combined = _word('combined', 'Combined view', 'عرض مجمّع');

const _amber = {
  'id': 1,
  'name': 'Amber Trading',
  'currency': 'KWD',
  'connection': {'id': 8, 'name': 'First account'},
};
const _basalt = {
  'id': 2,
  'name': 'Basalt Retail',
  'currency': 'USD',
  'connection': {'id': 9, 'name': 'Second account'},
};

final _lacking = [
  _word(
    'no_structure',
    'Nobody has approved which companies belong to the group and how each is taken in.',
    'لم يعتمد أحد الشركات التي تتكون منها المجموعة وطريقة ضم كل منها.',
  ),
  _word(
    'no_accounts',
    'Nobody has approved the accounts of the group.',
    'لم يعتمد أحد حسابات المجموعة.',
  ),
];

/// A group whose reader may do everything in it, and of which nothing is approved yet.
Json _groupOf([Json over = const {}]) => {
  'id': 3,
  'name': 'Quartz group',
  'name_ar': 'مجموعة كوارتز',
  'name_ar_given': 'مجموعة كوارتز',
  'head': _amber,
  'companies': [_amber, _basalt],
  'company_count': 2,
  'holds_all': true,
  'archived_at': null,
  'opened_by': 'First Person',
  'opened_at': '2026-04-10T09:00:00+00:00',
  'may': _may(),
  'governs': {'structure': null, 'policy': null, 'chart': null},
  'in_hand': {
    'structure': null,
    'policy': null,
    'chart': null,
    'entries': 0,
    'entries_waiting': 0,
    'matches_to_check': 0,
  },
  'can_be_asked': {
    'combined': {'ready': true, 'missing': <Json>[]},
    'formal': {'ready': false, 'missing': _lacking},
  },
  'one_company_twice': <Json>[],
  'reports': <Json>[],
  ...over,
};

Json _may([Json over = const {}]) => {
  'prepare': true,
  'approve': true,
  'see_figures': true,
  'export': true,
  'lacks': <Json>[],
  ...over,
};

Json _inReport(Json company, [Json over = const {}]) => {
  'company': company,
  'currency': company['currency'],
  'method': _word('full', 'taken in full', 'تُضم بالكامل'),
  'ownership': '100',
  'share': '100',
  'counts': true,
  'left_out': null,
  'counted_from': '2026-01-01',
  'year_end': null,
  'books_read_at': '2026-04-10T09:00:00+00:00',
  'is_complete': true,
  'accounts': null,
  'dealings': null,
  'reasons': <Json>[],
  ...over,
};

Json _total(String code, String en, String ar, Json all, [Json over = const {}]) => {
  'what': _word(code, en, ar),
  'all': all,
  'companies': all,
  'eliminations': money('0.000'),
  'adjustments': money('0.000'),
  ...over,
};

/// A formal consolidation that was worked out whole.
Json _report([Json over = const {}]) => {
  'id': 7,
  'kind': _formal,
  'reach': _word('group', 'The whole group', 'المجموعة كاملة'),
  'period': {'from': '2026-01-01', 'to': '2026-03-31'},
  'currency': 'KWD',
  'state': _word('completed', 'Ready', 'جاهز'),
  'is_over': true,
  'is_complete': true,
  'is_reconciled': true,
  'asked_by': 'Second Person',
  'asked_at': '2026-04-10T09:00:00+00:00',
  'finished_at': '2026-04-10T09:00:00+00:00',
  'group': {'id': 3, 'name': 'Quartz group', 'name_ar': 'مجموعة كوارتز'},
  'chosen': <Json>[],
  'chosen_ids': <int>[],
  'failure': null,
  'withheld': <Json>[],
  'rests_on': {'structure': null, 'policy': null, 'chart': null},
  'totals': [
    _total('assets', 'Assets', 'الأصول', money('5000.250')),
    _total('result', 'Result', 'النتيجة', money('812.500')),
  ],
  'owners': null,
  'lines': <Json>[],
  'reconciliation': null,
  'coverage': {'notes': <Json>[]},
  'companies': [_inReport(_amber), _inReport(_basalt)],
  'rates': <Json>[],
  'digest': null,
  ...over,
};

final _withheld = _report({
  'currency': null,
  'state': _word('withheld', 'No figures', 'بلا أرقام'),
  'is_complete': null,
  'is_reconciled': null,
  'withheld': _lacking,
  'totals': null,
  'coverage': null,
  'companies': [
    for (final company in [_amber, _basalt])
      _inReport(company, {'counts': false, 'left_out': _lacking.first, 'is_complete': false}),
  ],
});

/// The page at an address, as somebody who may open the group sees it.
Future<LegalScreen> _open(
  WidgetTester tester,
  String address, {
  required Map<String, Object> answers,
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.approvals,
  page: (auth, filters) => groupPageAt(Uri.parse(address), auth, filters)!,
  permissions: const ['finance.view_consolidation'],
  locale: locale,
  answers: answers,
);

void main() {
  group('what is read out of an answer', () {
    test('a report is read from what is owned down to what the group keeps, each sum once', () {
      Json line(int id, Json section, String label, Json amount, [Json over = const {}]) => {
        'id': id,
        'section': section,
        'code': null,
        'label': label,
        'label_ar': null,
        'amount': amount,
        'companies': amount,
        'eliminations': money('0.000'),
        'adjustments': money('0.000'),
        'part_count': 1,
        ...over,
      };
      final rows = statementOf(
        _english,
        _report({
          'lines': [
            line(1, _word('assets', 'Assets', 'الأصول'), 'Cash', money('5000.250')),
            line(2, _word('income', 'Income', 'الإيرادات'), 'Sales', money('900.000'), {
              'companies': money('950.000'),
              'eliminations': money('-50.000'),
            }),
            line(
              3,
              _word('unplaced', 'With no place', 'بلا موضع'),
              'Without an account',
              unavailable('missing_exchange_rate'),
              {'eliminations': unavailable('missing_exchange_rate')},
            ),
          ],
          'totals': [
            _total('assets', 'Assets', 'الأصول', money('5000.250')),
            _total('income', 'Income', 'الإيرادات', money('900.000')),
            _total('gross_profit', 'Gross profit', 'مجمل الربح', money('900.000')),
            _total('result', 'Result', 'النتيجة', money('812.500')),
          ],
          'owners': {
            'result': {'group': money('800.000'), 'outside': money('12.500')},
          },
        }),
      );

      expect(
        [for (final row in rows) (row.level, row.words)],
        [
          (RowLevel.heading, 'Assets'),
          (RowLevel.line, 'Cash'),
          (RowLevel.total, 'Assets'),
          // Beside what is owned, and again where income and expenses come to it.
          (RowLevel.total, 'Result'),
          (RowLevel.heading, 'Income'),
          (RowLevel.line, 'Sales'),
          (RowLevel.total, 'Income'),
          (RowLevel.total, 'Result'),
          (RowLevel.heading, 'With no place'),
          (RowLevel.line, 'Without an account'),
          (RowLevel.total, en('consolidation.statement.ours.result')),
        ],
        reason: 'without goods sold there is no gross profit to state',
      );

      List<(String, Object?)> sides(String of) => [
        for (final (side, metric) in rows.firstWhere((row) => row.words == of).sides)
          (side, metric.raw),
      ];
      expect(sides('Cash'), isEmpty, reason: 'the companies are all there is');
      expect(sides('Sales'), [('companies', '950.000'), ('eliminations', '-50.000')]);
      expect(sides('Without an account'), [
        ('companies', null),
        ('eliminations', null),
      ], reason: 'what nobody knows is said, and only a nought is left out');
    });

    test('a figure that is not there is missing, and not nought', () {
      expect(totalled(_report(), 'result').raw, '812.500');
      expect(totalled(_report(), 'expenses').isAvailable, isFalse);
      expect(totalled(_withheld, 'result').isAvailable, isFalse);
      expect(booked(null).isAvailable, isFalse);
      expect(booked({'amount': '12.5', 'currency': 'KWD', 'decimals': 3}).raw, '12.5');
    });

    test('what is wrong with a report stands beside it, and only once it is worked out', () {
      final doubted = _report({'is_complete': false, 'is_reconciled': false});

      expect(standingOf(_english, _report()), [('Ready', Signal.positive)]);
      expect(standingOf(_english, doubted), [
        ('Ready', Signal.positive),
        (en('consolidation.report.incomplete'), Signal.warning),
        (en('consolidation.report.unreconciled'), Signal.danger),
      ]);
      expect(standingOf(_english, _withheld), [('No figures', Signal.warning)]);
    });

    test('a reason leads to the page that settles it, and the end of a year to none of these', () {
      const settled = {
        'kept_twice': GroupPart.structures,
        'no_policy': GroupPart.policies,
        'accounts_not_placed': GroupPart.charts,
        'stock_may_hold_a_profit': GroupPart.entries,
        'dealings_left_in': GroupPart.matches,
        'year_end_not_known': null,
      };

      settled.forEach((code, page) => expect(settledOn({'code': code}), page, reason: code));
    });

    test('whoever holds a part of the group is offered neither the whole nor what governs it', () {
      final part = _groupOf({
        'holds_all': false,
        'companies': [_amber],
      });

      expect(reachesOf(_groupOf()), ['group', 'company', 'companies', 'connection']);
      expect(reachesOf(part), ['company']);
      expect(
        [
          for (final page in GroupPart.values)
            if (opensPart(part, page)) page,
        ],
        [GroupPart.reports, GroupPart.matches],
      );
    });

    test('a structure goes back whole, with the one company that was put right in it', () {
      final paper = {
        'effective_from': '2026-01-01',
        'note': null,
        'members': [
          {
            'company': _amber,
            'ownership': '100',
            'control': _word('head', 'head of the group', 'رأس المجموعة'),
            'method': _word('full', 'taken in full', 'تُضم بالكامل'),
            'joined_on': null,
            'left_on': null,
            'investment': null,
            'basis': null,
          },
          {
            'company': _basalt,
            'ownership': '80.5',
            'control': _word('controlled', 'controlled by the group', 'تسيطر عليها المجموعة'),
            'method': _word('full', 'taken in full', 'تُضم بالكامل'),
            'joined_on': '2025-06-01',
            'left_on': null,
            'investment': _word('carried', 'carried by another company', 'مسجل في شركة أخرى'),
            'basis': 'The deed of 2025',
          },
        ],
        'rulings': [
          {
            'company': _amber,
            'other': _basalt,
            'verdict': _word('different', 'Two companies', 'شركتان'),
            'counts': null,
            'basis': null,
          },
        ],
      };
      const amber = {'company_id': 1, 'ownership': '100', 'control': 'head', 'method': 'full'};

      expect(structureSent(paper), {
        'effective_from': '2026-01-01',
        'note': null,
        'members': [
          amber,
          {
            'company_id': 2,
            'ownership': '80.5',
            'control': 'controlled',
            'method': 'full',
            'joined_on': '2025-06-01',
            'investment': 'carried',
            'basis': 'The deed of 2025',
          },
        ],
        'rulings': [
          {'company_id': 1, 'other_company_id': 2, 'verdict': 'different'},
        ],
      });
      expect(structureToBeginWith(null, _amber), {
        'members': [amber],
      });
      expect(isAbout((paper['rulings']! as List).first as Json, 2, 1), isTrue);
    });

    test('accounts are sorted as a person sorts them, and stand only among their own kind', () {
      final codes = ['A2', '10.10', '2', 'a10', '10.2', '10'];
      final sorted = [
        for (final code in codes) {'code': code},
      ]..sort(byCode);

      expect([for (final one in sorted) one['code']], ['2', '10', '10.2', '10.10', 'A2', 'a10']);
      expect(standsWith('asset', 'liability'), isTrue);
      expect(standsWith('income', 'cost_of_sales'), isTrue);
      expect(standsWith('asset', 'equity'), isFalse);
      expect(standsWith('', 'asset'), isFalse, reason: 'an account of no type has no place');
    });

    test('a report is offered over the months that are over', () {
      expect(monthsThatAreOver('2026-03-10'), (from: '2026-01-01', to: '2026-02-28'));
      expect(monthsThatAreOver('2026-01-10'), (from: '2025-01-01', to: '2025-12-31'));
    });

    test('two companies are told apart by their account only where there are several', () {
      expect(
        [
          for (final (_, name, _) in companyChoices(_english, const [_amber])) _plain(name),
        ],
        ['Amber Trading'],
      );
      final both = companyChoices(_english, const [_amber, _basalt]);
      expect(_plain(both.last.$2), contains('Second account'));
    });
  });

  for (final (locale, words) in [('en', en), ('ar', ar)]) {
    testWidgets('a combined view and a formal consolidation never share a name, in $locale', (
      tester,
    ) async {
      for (final (kind, other) in [(_combined, _formal), (_formal, _combined)]) {
        final page = await _open(
          tester,
          '$_page/reports/7',
          locale: locale,
          answers: {
            _group: {'data': _groupOf()},
            '$_group/reports/7': {
              'data': _report({'kind': kind}),
            },
          },
        );

        expect(page.lines, contains(kind[locale]));
        expect(page.says('${other[locale]}'), isFalse);
        expect(page.says(words('consolidation.report.is.${kind['code']}')), isTrue);
        expect(page.driftingFigures(), isEmpty);
      }
    });

    testWidgets('what is withheld says what is missing and shows no figure, in $locale', (
      tester,
    ) async {
      final page = await _open(
        tester,
        '$_page/reports/7',
        locale: locale,
        answers: {
          _group: {'data': _groupOf()},
          '$_group/reports/7': {'data': _withheld},
        },
      );

      expect(page.says(words('consolidation.report.withheld')), isTrue);
      for (final reason in _lacking) {
        expect(page.times('${reason[locale]}'), 1, reason: '${reason['code']}');
      }
      expect(find.byType(LeadFigure), findsNothing);
      expect(find.byType(MetricText), findsNothing);
      expect(page.says('KWD'), isFalse);
    });
  }

  testWidgets('a reason opens the page where it is settled', (tester) async {
    final page = await _open(
      tester,
      '$_page/reports/7',
      answers: {
        _group: {'data': _groupOf()},
        '$_group/reports/7': {'data': _withheld},
        '$_group/structures': {
          'data': <Json>[],
          'meta': {'current_page': 1, 'last_page': 1, 'total': 0},
        },
      },
    );

    await page.tap('${_lacking.first['en']}');

    expect(find.byType(VersionsScreen), findsOneWidget);
    expect(page.says(en('consolidation.overview.none.structures')), isTrue);
  });

  testWidgets('what is incomplete or does not reconcile says so over its figures', (tester) async {
    const why = 'There is no rate to turn USD into KWD on 16 January 2026.';
    const placed = '3 of its accounts have no place among those of the group.';
    final page = await _open(
      tester,
      '$_page/reports/7',
      answers: {
        _group: {'data': _groupOf()},
        '$_group/reports/7': {
          'data': _report({
            'is_complete': false,
            'is_reconciled': false,
            'totals': [
              _total('assets', 'Assets', 'الأصول', money('5000.250')),
              _total('result', 'Result', 'النتيجة', unavailable('missing_exchange_rate', why)),
            ],
            'companies': [
              _inReport(_amber),
              // One that is not in the figures can be what they lack.
              _inReport(_basalt, {
                'counts': false,
                'is_complete': false,
                'reasons': [_word('accounts_not_placed', placed, 'ثلاثة من حساباتها بلا موضع.')],
              }),
            ],
          }),
        },
      },
    );

    final figure = tester.getTopLeft(find.byType(LeadFigure)).dy;
    for (final said in [
      en('consolidation.report.unreconciledTitle'),
      en('consolidation.report.incompleteTitle'),
      placed,
    ]) {
      expect(tester.getTopLeft(find.text(said).first).dy, lessThan(figure), reason: said);
    }

    // What could not be worked out is not nought, and what could be is still there.
    expect(
      find.descendant(of: find.byType(LeadFigure), matching: find.text(en('metric.unavailable'))),
      findsOneWidget,
    );
    expect(page.says(why), isTrue);
    expect(page.says('5,000.250 KWD'), isTrue);
    expect([
      for (final line in page.lines)
        if (RegExp(r'^[-+−]?0(\.0+)?( KWD)?$').hasMatch(line)) line,
    ], isEmpty);
  });

  testWidgets('a report of a group that was put away is read, and not worked out again', (
    tester,
  ) async {
    for (final (putAway, offered) in [(null, true), ('2026-05-01T09:00:00+00:00', false)]) {
      final page = await _open(
        tester,
        '$_page/reports/7',
        answers: {
          _group: {
            'data': _groupOf({'archived_at': putAway}),
          },
          '$_group/reports/7': {'data': _report()},
        },
      );

      expect(page.says('812.500 KWD'), isTrue);
      expect(page.lines.contains(en('consolidation.report.again')), offered);
      expect(page.lines.contains(en('consolidation.putAway')), !offered);
    }
  });

  group('without a permission an amount takes', () {
    const lacks = {
      'key': 'finance.view_payroll_expenses',
      'name': 'See payroll expenses',
      'name_ar': 'الاطلاع على مصروفات الرواتب',
    };
    final group = _groupOf({
      'may': _may({
        'see_figures': false,
        'export': false,
        'lacks': [lacks],
      }),
      'reports': [_report()],
    });

    testWidgets('the group says which, and offers nothing that would be refused', (tester) async {
      final page = await _open(
        tester,
        _page,
        answers: {
          _group: {'data': group},
        },
      );

      expect(page.says(en('consolidation.overview.noFigures')), isTrue);
      expect(page.says(lacks['name']!), isTrue);
      expect(page.says('Second Person'), isTrue, reason: 'that a report was asked for is said');
      for (final offered in ['ask.title', 'tabs.matches', 'tabs.entries']) {
        expect(page.lines, isNot(contains(en('consolidation.$offered'))), reason: offered);
      }

      // The report in the list leads nowhere.
      await page.tap('Formal consolidation');
      expect(find.byType(GroupReportScreen), findsNothing);
    });

    testWidgets('a report opened by its address says which, and is not asked for', (tester) async {
      final page = await _open(
        tester,
        '$_page/reports/7',
        answers: {
          _group: {'data': group},
        },
      );

      expect(page.says(lacks['name']!), isTrue);
      expect(find.byType(MetricText), findsNothing);
      expect([for (final one in page.asked) one.path], [_group]);
    });
  });

  testWidgets('an address opens the page the web has under it, for whoever may open the group', (
    tester,
  ) async {
    Future<Widget? Function(String address)> pages(List<String> permissions) async {
      late AuthController reader;
      late FiltersController chosen;
      await openLegalScreen(
        tester,
        LegalModule.approvals,
        page: (auth, filters) {
          (reader, chosen) = (auth, filters);

          return const SizedBox.shrink();
        },
        permissions: permissions,
        answers: const {},
      );

      return (address) => groupPageAt(Uri.parse(address), reader, chosen);
    }

    final at = await pages(const ['finance.view_consolidation']);
    expect(at('/finance/consolidation'), isA<GroupsScreen>());
    expect(at(_page), isA<GroupScreen>().having((page) => page.desk.id, 'group', 3));
    expect(at('$_page/reports'), isA<GroupReportsScreen>());
    expect(
      at('$_page/reports/7'),
      isA<GroupReportScreen>().having((page) => page.report, 'report', 7),
    );
    expect(
      at('$_page/reports/7/lines/11'),
      isA<GroupLineScreen>().having((page) => (page.report, page.line), 'line', (7, 11)),
    );
    expect(
      at('$_page/reports/7/parts/12'),
      isA<GroupPartScreen>().having((page) => (page.report, page.part), 'part', (7, 12)),
    );
    expect(
      at('$_page/matches?match=5'),
      isA<GroupMatchesScreen>().having((page) => page.match, 'match', 5),
    );
    expect(at('$_page/entries'), isA<GroupEntriesScreen>());
    for (final kind in GroupPart.governing) {
      expect(
        at('$_page/${kind.name}'),
        isA<VersionsScreen>().having((page) => page.kind, 'kind', kind),
      );
    }
    for (final kind in [...GroupPart.governing, GroupPart.entries]) {
      expect(
        at('$_page/${kind.name}/12'),
        isA<PaperScreen>().having((page) => (page.kind, page.paper), 'paper', (kind, 12)),
      );
    }
    for (final nowhere in ['$_page/anything', '$_page/matches/5', '/finance/consolidations']) {
      expect(at(nowhere), isNull, reason: nowhere);
    }

    final elsewhere = await pages(const ['legal.view']);
    expect(elsewhere('$_page/structures/12'), isNull);
  });

  testWidgets('a request in the list of approvals opens its paper, and what was read is approved', (
    tester,
  ) async {
    final digest = 'c3' * 32;
    var approved = false;
    Json policy(Object _) => {
      'data': {
        'id': 12,
        'number': 2,
        'status': approved
            ? _word('approved', 'Approved', 'معتمد')
            : _word('waiting', 'Waiting for approval', 'بانتظار الاعتماد'),
        'effective_from': '2026-01-01',
        'prepared_by': 'First Person',
        'prepared_at': '2026-04-10T09:00:00+00:00',
        'decided_by': approved ? 'Reader' : null,
        'decided_at': approved ? '2026-04-11T09:00:00+00:00' : null,
        'note': null,
        'currency': 'KWD',
        'balances_rate': _word('closing', 'the rate of the last day', 'اليوم الأخير'),
        'flows_rate': _word('monthly_average', 'the average of each month', 'متوسط كل شهر'),
        'equity_rate': _word('closing', 'the rate of the last day', 'اليوم الأخير'),
        'rate_source': _word('own', 'each company’s own account', 'حساب كل شركة'),
        'rate_company': null,
        'period_alignment': _word(
          'same_dates',
          'every company over the same dates',
          'الفترة نفسها',
        ),
        'minority_method': _word('none', 'not stated', 'لم تُذكر'),
        'approval': {
          'digest': digest,
          'asked_by': 'First Person',
          'asked_at': '2026-04-10T09:00:00+00:00',
          'note': null,
        },
        'may': {
          'change': false,
          'put_up': false,
          'take_back': false,
          'drop': false,
          'decide': !approved,
        },
        'decision_note': null,
        'decided_by_another': null,
        'still_missing': <Json>[],
      },
    };

    late Future<void> Function()? Function(String link) open;
    final page = await openLegalScreen(
      tester,
      LegalModule.approvals,
      page: (auth, filters) => Builder(
        builder: (context) {
          open = (link) => legalLink(context, link, auth: auth, filters: filters);

          return const Scaffold(body: SizedBox.shrink());
        },
      ),
      permissions: const ['legal.view', 'finance.view_consolidation'],
      answers: {
        _group: {'data': _groupOf()},
        '$_group/policies/12': policy,
        'POST $_group/policies/12/approve': (Asked asked) {
          approved = true;

          return policy(asked);
        },
      },
    );

    open('$_page/policies/12')!().ignore();
    await page.settle();
    expect(page.lines, contains(en('consolidation.paper.names.policies', {'n': '2'})));
    expect(page.says(en('consolidation.paper.means.waiting')), isTrue);

    final approve = en('consolidation.paper.approve');
    await page.tap(approve);
    // From the sheet, whose button is the later of the two.
    await page.tap(approve);

    final decided = page.asked.singleWhere((one) => one.method == 'POST');
    expect(decided.path, '$_group/policies/12/approve');
    expect(decided.body, {'seen_digest': digest});
    expect(page.says(en('consolidation.paper.means.approved')), isTrue);
    expect(page.lines, isNot(contains(approve)), reason: 'there is nothing left to decide');
  });
}

String _plain(String text) => text.replaceAll(RegExp('[\u2066-\u2069]'), '');
