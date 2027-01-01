/// The risk register on a handset, and one risk opened and worked on.
///
/// What has to hold: a penalty that was imposed and one that might be are never one figure, a
/// critical breach stays in sight whatever is chosen, nothing withheld looks like nothing at all,
/// and no amount or day is worked out here. All of it is what the server said.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show FoldRow;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:premier_dashboard/ui/screens/legal/risk_forecast.dart';

import 'layout_fit.dart';
import 'legal_matters.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

Future<LegalScreen> _register(
  WidgetTester tester, {
  Object? answer,
  Map<String, Object> more = const {},
  List<String> permissions = worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.risks,
  answers: {
    ...aroundRisks(),
    risksPath:
        answer ??
        register(
          [criticalRow, riskRow()],
          {
            'always_shown': [criticalRow],
          },
        ),
    ...more,
  },
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// Opens every line that holds more under it, so that a test reads all there is on the page. What it needs from outside is
/// asked for only by whoever opens it, and has a test of its own.
Future<void> _unfold(WidgetTester tester, LegalScreen page) async {
  final folds = find.byWidgetPredicate(
    (widget) =>
        widget is FoldRow &&
        !widget.isOpen &&
        !const {
          'What this page needs from outside',
          'ما تحتاجه هذه الصفحة من خارج المنصة',
        }.contains(widget.name),
  );
  for (var at = 0; at < folds.evaluate().length; at++) {
    final name = find.descendant(of: folds.at(at), matching: find.byType(Text)).first;
    await tester.ensureVisible(name);
    await tester.pump();
    await tester.tap(name);
    await page.settle();
  }
}

/// Opens the one risk of the register by pressing it.
Future<LegalScreen> _risk(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  List<String> permissions = worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) async {
  final page = await _register(
    tester,
    answer: register([riskRow()]),
    more: {'$risksPath/1': answer, ...aroundRisk(1), ...more},
    permissions: permissions,
    locale: locale,
    textScale: textScale,
  );
  await page.tap(locale == 'ar' ? 'سُدِّدت ضريبة 5% ناقصة' : 'Tax was paid short');

  return page;
}

void main() {
  // ─── The register ───

  testWidgets('what may be charged is a range, and what was imposed stands apart', (tester) async {
    final page = await _register(tester);

    expect(page.reads(['Penalties that may be charged', '5,856.000 KWD to 7,792.000 KWD']), isTrue);
    expect(page.reads(['Imposed or agreed', '4,500.000']), isTrue);
    // Neither the two together, nor what the rows on the page would add up to.
    for (final sum in ['10,356.000', '12,292.000', '5,236.000']) {
      expect(page.says(sum), isFalse, reason: sum);
    }
    await _unfold(tester, page);
    expect(page.says('No approved rule states the penalty for 2 of them'), isTrue);
    expect(page.says('1 left out until somebody confirms it'), isTrue);
  });

  testWidgets('penalties that were imposed and are not known say why, by name', (tester) async {
    const why = 'One fine has no exchange rate.';
    final page = await _register(
      tester,
      more: {
        '/legal/entities/1/penalty-exposure': exposure({
          'imposed': unavailable('missing_exchange_rate', why),
        }),
      },
    );

    expect(page.says('Imposed or agreed: $why'), isTrue);
  });

  testWidgets('a critical confirmed breach stays in sight whatever is chosen', (tester) async {
    final page = await _register(
      tester,
      answer: (Asked asked) => asked.query['likelihood'] == null
          ? register(
              [criticalRow, riskRow()],
              {
                'always_shown': [criticalRow],
              },
            )
          : register([riskRow()]),
    );
    expect(page.times('The return went in late'), 2);

    await page.tap('7');

    // Gone from the list that was narrowed, and still at the top of the page.
    expect(page.times('The return went in late'), 1);
    expect(page.says('Critical and confirmed'), isTrue);
  });

  testWidgets('a cell opens the risks it counted and no others', (tester) async {
    final page = await _register(tester);
    await page.tap('7');

    final asked = page.last(risksPath).query;
    expect(
      {
        for (final name in const ['severity', 'likelihood', 'open']) name: asked[name],
      },
      {'severity': 'high', 'likelihood': 'likely', 'open': '1'},
    );
    expect(page.says('Likely'), isTrue);
  });

  testWidgets('the grid can be read as a list, and an empty cell is not called safe', (
    tester,
  ) async {
    final page = await _register(tester);
    await page.tap('The same figures as a table');

    expect(page.reads(['Critical / Almost certain', '1']), isTrue);
    expect(page.reads(['High / Likely', '7']), isTrue);
    expect(page.says('A blank cell means that nothing was recorded there.'), isTrue);
  });

  testWidgets('penalties of which only one can be charged are never added together', (
    tester,
  ) async {
    Json alternative(int id, String title, String amount) => {
      'risk_id': id,
      'title': title,
      'title_ar': title,
      'masked': false,
      'penalty': estimate(amount),
    };
    final page = await _register(
      tester,
      more: {
        '/legal/entities/1/penalty-exposure': exposure({
          'excluded': {
            'unverified': 0,
            'closed': 0,
            'no_amount': <String, int>{},
            'mutually_exclusive': [
              {
                'group': 'lateness',
                'because': 'undecided',
                'governing_risk_id': null,
                'alternatives': [
                  alternative(4, 'Charged by the month', '300.000'),
                  alternative(5, 'Charged as a share', '736.000'),
                ],
              },
            ],
          },
        }),
      },
    );

    await _unfold(tester, page);
    expect(page.says('Only one of these can be charged'), isTrue);
    expect(page.reads(['Charged by the month', '300.000']), isTrue);
    expect(page.says('1,036.000'), isFalse);
  });

  testWidgets('a reader without the amounts is told so once, and asks for no forecast', (
    tester,
  ) async {
    final withheld = riskRow({'penalty': null, 'exposure_withheld': true});
    final page = await _register(
      tester,
      permissions: const ['legal.view'],
      answer: register([withheld], {'may_read_financial_exposure': false}),
      more: {
        '/legal/entities/1/penalty-exposure': exposure({
          'potential': unavailable('not_permitted'),
          'imposed': unavailable('not_permitted'),
          'may_read_financial_exposure': false,
        }),
      },
    );

    expect(page.reads(['Open risks', '8']), isTrue);
    expect(page.times('Penalty amounts are withheld.'), 1);
    expect(page.times('ithheld'), 1, reason: 'said once, and not again on every row');
    expect(page.says('KWD'), isFalse);
    expect(page.asked.any((one) => one.path.endsWith('/penalty-forecast')), isFalse);
    // Nobody who may not write is offered to.
    expect(find.text('Record a risk'), findsNothing);
  });

  testWidgets('a figure nobody can give says why, and is not a nought', (tester) async {
    final page = await _register(
      tester,
      more: {
        '/legal/entities/1/penalty-exposure': exposure({
          'potential': unavailable(
            'no_exchange_rate',
            'No rate for these days.',
            'لا سعر صرف لهذه الأيام.',
          ),
        }),
      },
    );

    expect(page.says('No rate for these days.'), isTrue);
    expect(page.lines.where((line) => RegExp(r'^0\.0+').hasMatch(line)), isEmpty);
  });

  testWidgets('a day is passed when the server says so, whatever this phone thinks', (
    tester,
  ) async {
    final page = await _register(
      tester,
      answer: register([
        riskRow({'id': 1, 'statutory_deadline': '2001-01-01', 'is_overdue': false}),
        riskRow({'id': 2, 'statutory_deadline': '2099-01-01', 'is_overdue': true}),
      ]),
    );

    expect(page.says('Legal deadline: 1 Jan 2001, Passed'), isFalse);
    expect(page.says('Legal deadline: 1 Jan 2099, Passed'), isTrue);
  });

  test('a month nobody recorded a penalty in breaks the line', () {
    final months = monthsOf({'2025-11': '5.000', '2026-02': '7.500'});

    expect(
      [for (final month in months) (month.bucket, month.value)],
      [('2025-11-01', '5.000'), ('2025-12-01', ''), ('2026-01-01', ''), ('2026-02-01', '7.500')],
    );
  });

  // ─── One risk ───

  testWidgets('a risk or a case that a link names opens on its own page', (tester) async {
    for (final (link, answers, heading) in [
      (
        '/legal/risks/1?entity=1',
        {'$risksPath/1': oneRisk(), ...aroundRisk(1)},
        'Tax was paid short',
      ),
      (
        '/legal/cases/3?entity=1',
        {'$casesPath/3': oneCase(), ...aroundCase(3)},
        'The whole matter',
      ),
    ]) {
      final page = await openLegalScreen(
        tester,
        LegalModule.risks,
        page: (auth, filters) => legalRecord(Uri.parse(link), auth, filters)!,
        answers: answers,
        permissions: worksOnThem,
      );

      expect(page.says(heading), isTrue, reason: link);
      expect(page.says('First Trading'), isTrue, reason: 'it says whose it is');
    }
  });

  testWidgets('an amount nobody imposed says what it is, and an imposed one says who', (
    tester,
  ) async {
    final worked = await _risk(tester, oneRisk());
    expect(worked.reads(['Penalty', '736.000']), isTrue);
    expect(worked.says('Estimate'), isTrue);

    final imposed = await _risk(tester, oneRisk({'penalty': penalty('4500.000', basis: 'actual')}));
    expect(imposed.reads(['Penalty: Imposed by an authority', '4,500.000']), isTrue);
    expect(imposed.says('Estimate'), isFalse);
    // What was imposed is not worked out again from a rule.
    expect(imposed.says('Work it out from a rule'), isFalse);
  });

  testWidgets('what is held up is asked for first, and stands on the page once', (tester) async {
    Map<String, Object?> task(int id, String title, String state) => {
      'id': id,
      'title': title,
      'state': state,
      'is_live': true,
      'responsible': 'Second reader',
      'target_on': '2027-01-0$id',
    };
    final page = await _risk(
      tester,
      oneRisk({
        'may_promote_to': <String>[],
        'corrective_actions': [
          task(1, 'Pay the difference', 'open'),
          task(2, 'Ask for the notice', 'blocked'),
        ],
      }),
    );

    int at(String words) => page.lines.indexWhere((line) => line.contains(words));
    expect(at('Ask for the notice'), lessThan(at('About this risk')));
    expect(at('About this risk'), lessThan(at('Pay the difference')));
    expect(page.times('Ask for the notice'), 1);
  });

  testWidgets('a risk nobody was given anything to do about says so, once', (tester) async {
    const nobody = 'Nobody has been given anything to do about it yet.';
    for (final over in <Map<String, Object?>>[
      {'is_closed': true, 'may_move_to': <String>[], 'may_promote_to': <String>[]},
      {'remediation_plan': 'File it again.', 'may_promote_to': <String>[]},
    ]) {
      final page = await _risk(tester, oneRisk(over));
      expect(page.times(nobody), 1, reason: '$over');
    }
  });

  testWidgets('a proposal nobody confirmed cannot be confirmed from here, and says what it is', (
    tester,
  ) async {
    final page = await _risk(
      tester,
      oneRisk({
        'is_proposal': true,
        'determination': 'possible',
        'may_promote_to': ['established'],
      }),
    );

    expect(page.says('Proposed by the assistant'), isTrue);
    expect(page.says('Confirm this risk'), isFalse);
  });

  testWidgets('whoever asked to close a risk cannot answer', (tester) async {
    final asked = {
      'state': 'waiting',
      'approval_id': 12,
      'payload_digest': 'abc',
      'close_as': 'resolved',
      'note': 'The difference was paid.',
      'asked_by': 'Second reader',
      'asked_at': '2026-12-22T16:52:48.000000Z',
    };
    final mine = await _risk(tester, oneRisk({}, {...asked, 'you_asked': true}));
    expect(mine.says('You asked, so somebody else has to answer.'), isTrue);
    expect(mine.says('Agree to close it'), isFalse);

    Object? sent;
    final theirs = await _risk(
      tester,
      oneRisk({}, {...asked, 'may_decide': true}),
      permissions: const [...worksOnThem, 'legal.approve_actions'],
      more: {
        'POST /legal/approvals/12/approval': (Asked asked) {
          sent = asked.body;

          return {'data': <String, Object?>{}};
        },
      },
    );
    await theirs.tap('Agree to close it');
    expect(theirs.says('The difference was paid.'), isTrue);
    await theirs.tap('Agree to close it');

    // The answer names exactly what was read.
    expect(sent, {'seen_digest': 'abc'});
  });

  testWidgets('what it takes to close a risk is read by whoever answers and after it is closed', (
    tester,
  ) async {
    const needed = {
      'required_closure_documents': ['filing_receipt'],
    };
    for (final (over, closure) in <(Json, Json)>[
      (
        const {},
        const {'state': 'waiting', 'approval_id': 9, 'close_as': 'resolved', 'may_decide': true},
      ),
      (const {'is_closed': true, 'may_move_to': <String>[]}, const {}),
      (const {}, const {}),
    ]) {
      final page = await _risk(tester, oneRisk({...needed, ...over}, closure));
      await _unfold(tester, page);
      expect(page.times('Documents needed to close it'), 1, reason: '$over $closure');
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('a penalty is worked out from the rule of the day it was due', (tester) async {
    Object? sent;
    final page = await _risk(
      tester,
      oneRisk(),
      more: {
        '$risksPath/1/penalty-rules': {
          'data': {
            'governed_on': '2026-11-21',
            'governed_by': 'the_day_it_was_found',
            'rules': [
              {
                'rule_version_id': 14,
                'title': 'Tax paid late',
                'title_ar': 'سداد متأخر',
                'applies': 'yes',
                'needs': {'base': true, 'dates': true, 'times': false},
                'waiting_for': <Json>[],
                'terms': {
                  'charge': 'percentage',
                  'percentage': '2',
                  'charged_on': 'unpaid_tax',
                  'charged_on_label': 'the tax not paid',
                  'charged_on_label_ar': 'الضريبة غير المسددة',
                  'per': 'month',
                  'cap': null,
                },
              },
            ],
            'contested': <Json>[],
          },
        },
        'POST $risksPath/1/penalty-estimates': (Asked asked) {
          sent = asked.body;

          return (201, {'data': <String, Object?>{}});
        },
      },
    );
    await page.tap('Work it out from a rule');
    expect(page.says('Rules as they stood on 21 Nov 2026, the day this was found.'), isTrue);

    await page.tap('Rule');
    await page.tap('Tax paid late');
    expect(page.says('2% of the tax not paid for each month'), isTrue);
    await page.enter('Amount of the tax not paid', '18,400.5');
    await page.tap('Work it out');

    expect((sent as Map)['legal_rule_version_id'], 14);
    expect(sent as Map, containsPair('base_amount', '18400.5'));
  });

  testWidgets('a risk is recorded as it was typed, in both languages', (tester) async {
    Object? sent;
    final page = await _register(
      tester,
      more: {
        '/legal/jurisdictions': {
          'data': [
            {'id': 2, 'name': 'Kuwait', 'name_ar': 'الكويت', 'parent_id': null},
          ],
        },
        'POST $risksPath': (Asked asked) {
          sent = asked.body;

          return (201, oneRisk());
        },
        '$risksPath/1': oneRisk(),
        ...aroundRisk(1),
      },
    );
    await page.tap('Record a risk');
    await page.enter('Title, in English', 'Licence ran out');
    await page.enter('Title, in Arabic', 'انتهت الرخصة');
    await page.enter('What is wrong, or may be, in English', 'It lapsed in May.');
    await page.enter('What is wrong, or may be, in Arabic', 'انقضت في مايو.');
    await page.tap('How serious it is');
    await page.tap('Medium');
    await page.tap('How likely it is');
    await page.tap('Possible');
    await page.tap('Record it');

    expect(
      sent,
      allOf(
        containsPair('title', 'Licence ran out'),
        containsPair('title_ar', 'انتهت الرخصة'),
        containsPair('severity', 'medium'),
        containsPair('likelihood', 'possible'),
        // What was left empty is not sent as if somebody had said it.
        isNot(contains('penalty_amount')),
        isNot(contains('confidence')),
      ),
    );
    // And it opens, because recording it is the start of the work.
    expect(page.says('The return and the ledger differ.'), isTrue);
  });

  testWidgets('a correction sends what was changed and why, and nothing else', (tester) async {
    Object? sent;
    final page = await _register(
      tester,
      more: {
        'POST $risksPath/1/corrections': (Asked asked) {
          sent = asked.body;

          return (200, oneRisk());
        },
        '$risksPath/1': oneRisk(),
        ...aroundRisk(1),
      },
    );
    await page.tap('Tax was paid short');
    await page.tap('Correct or complete');
    await page.enter('Title, in English', 'Tax was paid late');
    await page.enter('Why it is being changed', 'The ledger was read again.');
    await page.tap('Save');

    expect(sent, {'title': 'Tax was paid late', 'reason': 'The ledger was read again.'});
  });

  testWidgets(
    'what it costs besides and what is meant to be done are corrected out of their folds',
    (tester) async {
      Object? sent;
      final page = await _register(
        tester,
        more: {
          'POST $risksPath/1/corrections': (Asked asked) {
            sent = asked.body;

            return (200, oneRisk());
          },
          '$risksPath/1': oneRisk(),
          ...aroundRisk(1),
        },
      );
      await page.tap('Tax was paid short');
      await page.tap('Correct or complete');
      await page.tap('What it may cost');
      await page.enter('Other cost', '75.5');
      await page.enter('Currency', 'kwd');
      await page.tap('The plan, and what closes it');
      await page.enter('What we intend to do', 'File it again.');
      await page.enter('Why it is being changed', 'The ledger was read again.');
      await page.tap('Save');

      expect(
        sent,
        allOf(
          containsPair('financial_impact', '75.5'),
          containsPair('financial_impact_currency', 'KWD'),
          containsPair('remediation_plan', 'File it again.'),
          containsPair('reason', 'The ledger was read again.'),
          hasLength(4),
        ),
      );
    },
  );

  testWidgets('in Arabic nothing is left in English and no figure drifts', (tester) async {
    final page = await _register(tester, locale: 'ar');
    await _unfold(tester, page);
    expect(page.says('غرامات قد تُفرض'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(
      page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)),
      // The name of the books, which is a name in either language.
      everyElement(contains('First Trading')),
    );

    final one = await _risk(tester, oneRisk(), locale: 'ar');
    expect(one.driftingFigures(), isEmpty);
    expect(one.says('الغرامة'), isTrue);
  });

  testWidgets('nothing is cut short for somebody who reads in large type', (tester) async {
    for (final locale in ['en', 'ar']) {
      await _register(tester, locale: locale, textScale: 1.5);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);

      await _risk(tester, oneRisk(), locale: locale, textScale: 1.5);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: '$locale, one risk');
    }
  });
}
