/// A decision tried against the rules on a handset: asked, worked out, answered, set beside another
/// and put forward as a plan.
///
/// What has to hold: every figure is the server's and is said, once, to be supposed; what no rule
/// states is not a nought; a figure this reader may not see is withheld and never said to stay the
/// same; what goes out is the question somebody typed and nothing the phone worked out.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/scenario_compare_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/scenario_screen.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';

import 'layout_fit.dart';
import 'legal_papers.dart' show Reading;
import 'legal_scenarios.dart';
import 'legal_screen.dart';

final _answers = <String, Object>{
  '/legal/simulation-types': catalogue,
  simulations: {
    'data': [scenario()],
  },
  outcomeOf7: outcome(),
  '$simulations/7/runs': runs,
  '/legal/expansion-choices': choices,
  '/legal/simulation-vocabulary': vocabulary,
  '/analytics/what-if/levers': levers,
};

/// The list, or whatever [page] says instead of it.
Future<LegalScreen> _list(
  WidgetTester tester, {
  Map<String, Object> more = const {},
  List<String> permissions = author,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Widget Function(AuthController auth, FiltersController filters)? page,
}) => openLegalScreen(
  tester,
  LegalModule.simulator,
  answers: {..._answers, ...more},
  entities: companies,
  permissions: permissions,
  locale: locale,
  textScale: textScale,
  brightness: brightness,
  size: const Size(390, 9000),
  page: page,
);

/// One scenario, answered with [over] laid over what six people in Dubai would bring.
Future<LegalScreen> _one(
  WidgetTester tester, {
  Json over = const {},
  Json about = const {},
  int? run,
  Map<String, Object> more = const {},
  List<String> permissions = author,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => _list(
  tester,
  more: {outcomeOf7: outcome(over, about), ...more},
  permissions: permissions,
  locale: locale,
  textScale: textScale,
  brightness: brightness,
  page: (auth, filters) => ScenarioScreen(auth: auth, filters: filters, id: 7, run: run),
);

/// A payment with a day.
final _paid = outflow(
  'employer_contributions',
  'Employer contributions',
  'اشتراكات',
  supposed('85560.00'),
  {'on': '2027-03-12', 'why_undated': null},
);

Asked _sent(LegalScreen page) => page.asked.lastWhere((one) => one.method != 'GET');
Json _body(LegalScreen page) => mapOf(_sent(page).body);
Json _definition(LegalScreen page) => mapOf(_body(page)['legal_definition']);
bool _wrote(LegalScreen page) => page.asked.any((one) => one.method != 'GET');
final _today = matches(r'^\d{4}-\d\d-\d\d$');

/// Starts one of this [kind] from the list.
Future<LegalScreen> _starting(
  WidgetTester tester,
  String kind, {
  Map<String, Object> more = const {},
}) async {
  final page = await _list(
    tester,
    more: {
      'POST $simulations': (201, {'data': scenario()}),
      ...more,
    },
  );
  await page.tap('New scenario');
  await page.tap(kind);

  return page;
}

Future<void> _hires(LegalScreen page) async {
  await page.enter('Name of the scenario', 'Six people in Dubai');
  await page.tap('Places');
  await page.tap('United Arab Emirates');
  await page.tap('Apply');
  await page.tap('Currency');
  await page.tap('AED');
  await page.tap('Add people on other pay');
  await page.enter('People', '4');
  await page.enter('Pay of each in a year', '96,000');
  await page.tap('Add');
}

const _asked = 'What the rules would ask for';
const _silent = 'What no approved rule answers';
const _costs = 'What it would cost, and when';
const _missed = 'If these duties were missed';
const _different = 'If the figures were different';
const _reliefs = 'What might reduce it';

/// Opens what lies folded on the page. Closed, a part says in a line what lies in it.
Future<void> _unfold(LegalScreen page, List<String> parts) async {
  for (final part in parts) {
    await page.tap(part);
  }
}

void main() {
  // ─── The list ───

  testWidgets('the list says what each is about, where, and whether it became the plan', (
    tester,
  ) async {
    final page = await _list(
      tester,
      more: {
        simulations: {
          'data': [
            scenario(),
            scenario({
              'id': 8,
              'name': 'Dividend of the year',
              'scenario_type': 'dividends',
              'legal_entity': 'First Trading Company W.L.L.',
              'is_about_a_prospect': false,
              'places': [places[kuwait]],
              'adoption': standing('adopted', approval: 4, by: 'Owner'),
              'last_run_at': null,
            }),
            scenario({
              'id': 10,
              'name': 'A strong year',
              'scenario_type': 'sales_growth',
              'is_about_a_prospect': false,
              'places': [places[kuwait]],
            }),
            scenario({
              'id': 9,
              'name': 'Moving the order desk',
              'scenario_type': 'relocation',
              'is_about_a_prospect': false,
              'places': [...places.values],
              'runnable': false,
              'is_mine': false,
              'author': 'Mariam',
            }),
          ],
        },
      },
    );

    // What its author moves on with stands first: which question it is, whose, and why it waits.
    expect(
      page.reads([
        'Cannot be worked out',
        'Moving the order desk',
        'Moving sales between companies\nKuwait and United Arab Emirates\nWritten by Mariam',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'Adopted as the plan',
        'Dividend of the year',
        'Paying a dividend\nFirst Trading Company W.L.L., Kuwait\nNot worked out yet\nOwner, ',
      ]),
      isTrue,
    );
    // A draft is what most of them are, so only the others say how they stand. The day most were worked out on is
    // said over them.
    expect(
      page.reads([
        'Being weighed',
        'Worked out on 21 Dec 2026',
        'A strong year',
        'Selling more\nThe companies in view, Kuwait',
        'Six people in Dubai',
        'Hiring people\nUnited Arab Emirates',
      ]),
      isTrue,
    );
  });

  testWidgets('two chosen scenarios are opened side by side, and one alone is not', (tester) async {
    final page = await _list(
      tester,
      more: {
        simulations: {
          'data': [
            scenario(),
            scenario({'id': 8, 'name': 'In Kuwait instead'}),
          ],
        },
        '$simulations/comparison': sideBySide,
      },
    );
    await page.tap('Compare');
    await page.tap('Six people in Dubai');
    await page.tap('Compare');
    expect(page.says('Tick two or more to compare them.'), isTrue);
    expect(page.asked.any((one) => one.path.endsWith('/comparison')), isFalse);

    await page.tap('In Kuwait instead');
    await page.tap('Compare');
    expect(page.says('Scenarios side by side'), isTrue);
    expect(page.says('Line by line. Nothing is ranked.'), isTrue);
    expect(page.last('$simulations/comparison').query['ids[]'], '8');
  });

  testWidgets('with nothing written yet the page says what one is for, to whoever may write one', (
    tester,
  ) async {
    const none = {
      simulations: {'data': <Object>[]},
    };
    final page = await _list(tester, more: none);
    expect(page.says('No scenarios yet'), isTrue);
    expect(page.says('hiring in another country or opening a branch'), isTrue);

    final reader = await _list(tester, more: none, permissions: const ['legal.view']);
    expect(reader.says('Nobody has shared one with you yet.'), isTrue);
    expect(reader.says('opening a branch'), isFalse);
  });

  testWidgets('the two simulators lead to each other, for whoever may open the other', (
    tester,
  ) async {
    Widget finance(AuthController auth, FiltersController filters) =>
        WhatIfScreen(auth: auth, filters: filters);

    final page = await _list(tester, page: finance);
    await page.tap('Simulator');
    expect(page.says('Six people in Dubai'), isTrue);
    await page.tap('What if');
    expect(page.asked.where((one) => one.path == '/analytics/what-if/levers'), hasLength(2));

    final other = await _list(
      tester,
      page: finance,
      permissions: const ['finance.view', 'finance.view_simulations'],
    );
    expect(other.says('To see what tax and company rules would ask'), isFalse);
  });

  testWidgets('who may not write one is offered nothing to write, and is still shown the answer', (
    tester,
  ) async {
    final page = await _list(tester, permissions: const ['legal.view']);
    expect(page.says('New scenario'), isFalse);
    expect(page.says('For prices, discounts and costs alone'), isFalse);

    await page.tap('Six people in Dubai');
    expect(page.says('829,560.00'), isTrue);
    for (final act in [
      'Change the question',
      'Copy',
      'Answer what the rules ask',
      'Ask for approval',
      'Delete this scenario',
    ]) {
      expect(page.says(act), isFalse, reason: act);
    }
  });

  // ─── Writing one ───

  testWidgets('hiring sends the people and their pay as they were typed, and then opens it', (
    tester,
  ) async {
    final page = await _starting(tester, 'Hiring people');
    await _hires(page);
    expect(page.says('4 people at 96,000 AED a year each'), isTrue);
    await page.tap('Save and work it out');

    expect(_sent(page).path, simulations);
    final asked = _definition(page);
    expect(asked.remove('as_of'), _today);
    expect(asked, {
      'jurisdiction_ids': [emirates],
      'salary_bands': [
        {'headcount': 4, 'annual_salary': '96000'},
      ],
      'currency': 'AED',
      'answers': <String, dynamic>{},
    });
    expect(_body(page)..remove('legal_definition'), {
      'name': 'Six people in Dubai',
      'description': null,
      'shared': false,
      'is_new': true,
      'scenario_type': 'hiring',
      'legal_entity_id': null,
    });
    expect(page.says('829,560.00'), isTrue, reason: 'the new scenario is not opened');
  });

  testWidgets('a destination carries its own sales, and one named twice is refused here', (
    tester,
  ) async {
    Future<void> sells(LegalScreen page, String place, [String? sales]) async {
      await page.tap('Add a destination');
      await page.tap('Destination');
      await page.tap(place);
      if (sales != null) await page.enter('Sales there', sales);
      await page.tap('Add');
    }

    final page = await _starting(tester, 'A new market');
    await page.enter('Name of the scenario', 'Selling into the Emirates');
    await sells(page, 'United Arab Emirates', '420,000');
    await sells(page, 'United Arab Emirates');
    await page.tap('Currency');
    await page.tap('AED');
    await page.tap('Save and work it out');
    expect(page.says('One destination is named twice'), isTrue);
    expect(_wrote(page), isFalse);

    await tester.tap(find.byIcon(Signs.close).at(1));
    await page.settle();
    await sells(page, 'Kuwait');
    await page.tap('Save and work it out');
    final asked = _definition(page);
    expect(asked['jurisdiction_ids'], [emirates, kuwait]);
    // What nobody said about Kuwait is not a nought.
    expect(asked['sales_by_jurisdiction'], {'$emirates': '420000'});
    expect(asked.containsKey('costs_by_jurisdiction'), isFalse);
    expect(asked['currency'], 'AED');
    expect(asked.containsKey('product_kind'), isFalse);
  });

  testWidgets('lower sales are sent as a negative change of what the books of the company show', (
    tester,
  ) async {
    final page = await _starting(tester, 'Selling more');
    await page.enter('Name of the scenario', 'A weak quarter');
    await page.tap('Add a change');
    await page.tap('What');
    await page.tap('Sales volume');
    await page.tap('Up');
    await page.tap('Down');
    await page.enter('By (%)', '12.5');
    await page.tap('Add');
    expect(page.says('Sales volume down 12.5%'), isTrue);
    await page.tap('Places');
    await page.tap('Kuwait');
    await page.tap('Apply');
    await page.tap('Save and work it out');

    expect(_body(page)['assumptions'], [
      {'lever': 'sales_volume', 'change_percent': '-12.5'},
    ]);
    expect(_body(page)['range'], 'last_quarter');
    expect(_body(page)['legal_entity_id'], 1);
  });

  testWidgets('a move is read under the rules of the two companies it is between', (tester) async {
    final page = await _starting(tester, 'Moving sales between companies');
    await page.enter('Name of the scenario', 'Moving the order desk');
    await page.tap('Moves from');
    await page.tap('First Trading Company W.L.L.');
    await page.tap('Moves to');
    await page.tap('Second Trading L.L.C.');
    await page.enter('Share of sales that moves (%)', '30');
    expect(page.says('Only places with reviewed rules'), isFalse);
    await page.tap('Save and work it out');

    expect(_definition(page)['jurisdiction_ids'], [kuwait, emirates]);
    expect(_definition(page)['moved_share_percent'], '30');
  });

  testWidgets('a legal form is chosen from those the rules of the place name, or written', (
    tester,
  ) async {
    final page = await _starting(tester, 'Another legal form');
    await page.enter('Name of the scenario', 'Becoming a holding');
    await page.tap('Places');
    await page.tap('United Arab Emirates');
    await page.tap('Apply');
    await page.tap('Legal form today');
    await page.tap('WLL');
    await page.tap('Legal form considered');
    await page.tap('HOLDING');
    await page.tap('Save and work it out');

    expect(page.last('/legal/simulation-vocabulary').query['jurisdiction_ids[]'], '$emirates');
    expect(_definition(page)['from_form'], 'WLL');
    expect(_definition(page)['to_form'], 'HOLDING');
    // Nothing was said about it, which is not a no.
    expect(_definition(page).containsKey('joins_a_tax_group'), isFalse);
  });

  testWidgets('what starts from the books is closed, with the reason, to a role without them', (
    tester,
  ) async {
    final page = await _list(tester, permissions: const ['legal.view', 'legal.manage_entities']);
    await page.tap('New scenario');
    expect(
      page.reads(['Selling more', 'Starts from the company’s own figures, which your role']),
      isTrue,
    );
    expect(page.reads(['Hiring people', 'About hiring people.']), isTrue);

    await page.tap('Selling more');
    expect(page.says('Name of the scenario'), isFalse);
  });

  testWidgets('a refusal is said beside the button in the words of whoever refused', (
    tester,
  ) async {
    final page = await _starting(
      tester,
      'Hiring people',
      more: {
        'POST $simulations': (
          422,
          {
            'error': 'refused',
            'message': 'Refused.',
            'message_ar': 'مرفوض.',
            'is_certified_lawful': false,
            'refusals': [
              {
                'en': 'This plan hides who owns the company, and only lawful ones are worked out.',
                'ar': 'تُخفي هذه الخطة مالك الشركة، ولا تُحسب إلا الخطط المشروعة.',
              },
            ],
          },
        ),
      },
    );
    await _hires(page);
    await page.tap('Save and work it out');

    expect(page.says('only lawful ones are worked out'), isTrue);
    expect(page.says('829,560.00'), isFalse);
  });

  testWidgets(
    'a changed question keeps its name and its answers, and another name keeps the first',
    (tester) async {
      final stored = scenario()['definition']['stored_definition'] as Map;
      final page = await _one(
        tester,
        about: {
          'definition': {
            'as_of': '2026-12-20',
            'stored_definition': {
              ...stored,
              'answers': {'is_a_branch': true},
            },
          },
        },
        more: {
          'POST $simulations': (201, {'data': scenario()}),
        },
      );
      await page.tap('Change the question');
      expect(page.says('4 people at 96,000 AED a year each'), isTrue);
      await page.tap('Save and work it out again');
      expect(_body(page)['is_new'], isFalse);
      expect(_definition(page)['as_of'], '2026-12-20');
      expect(_definition(page)['answers'], {'is_a_branch': true});

      await page.tap('Change the question');
      await page.enter('Name of the scenario', 'Seven people in Dubai');
      await page.tap('Save and work it out again');
      expect(_body(page)['name'], 'Seven people in Dubai');
      expect(_body(page)['is_new'], isTrue);
    },
  );

  // ─── What one says ───

  testWidgets('the page leads with one figure, says once that it is supposed, and what was', (
    tester,
  ) async {
    final page = await _one(tester);

    expect(
      page.reads([
        'Cost to the employer in a year',
        '829,560.00 AED',
        'Salaries',
        '744,000.00 AED',
        'Paid on top',
        '85,560.00 AED',
        'Simulated',
      ]),
      isTrue,
    );
    await _unfold(page, const ['Simulated']);
    expect(page.says('Worked out from what was supposed'), isTrue);
    expect(page.times('Nothing here is filed, owed or recorded.'), 1);
    expect(page.says('Estimate'), isFalse);
    expect(
      page.reads([
        'About',
        'A company not yet formed',
        'Places',
        'United Arab Emirates',
        'People and salaries',
        '4 people at 96,000 AED a year each and 2 people at 180,000 AED a year each',
        'Rules read on',
        '20 Dec 2026',
      ]),
      isTrue,
    );
    await _unfold(page, const ['What is added to pay and taken from it']);
    expect(
      page.reads(['Employer contribution', '85,560.00 AED', 'The employer, 11.5% of pay']),
      isTrue,
    );
  });

  testWidgets(
    'what an activity does to profit names each cost, the rules of the tax and later years',
    (tester) async {
      final page = await _one(
        tester,
        over: activityWith({
          'period': {'from': '2025-12-20', 'to': '2026-12-19'},
          'parts': [
            effectOn(
              [
                [kwd('100000.000'), kwd('120000.000'), kwd('20000.000')],
                [kwd('15000.000'), kwd('24700.000'), kwd('9700.000')],
                [kwd('462.500'), kwd('1359.750'), kwd('897.250')],
                [kwd('14537.500'), kwd('23340.250'), kwd('8802.750')],
              ],
              {
                'made_of': [
                  madeOf(
                    'added_sales',
                    'Sales',
                    'المبيعات',
                    kwd('20000.000'),
                    'yearly',
                    adds: true,
                  ),
                  madeOf('running_costs', 'Running it', 'تشغيله', kwd('10000.000'), 'yearly'),
                  madeOf(
                    'licence_fee',
                    'Cost of the licence',
                    'تكلفة الرخصة',
                    kwd('300.000'),
                    'one_off',
                  ),
                ],
                'rules': [
                  {
                    'jurisdiction_id': kuwait,
                    'rule_version_id': 42,
                    'label': 'Tax on profit',
                    'label_ar': 'الضريبة على الأرباح',
                    'base': '14700.000000',
                    'base_currency': 'KWD',
                    'rate_percent': '9.250',
                  },
                ],
                'later': {'profit': kwd('10000.000'), 'left': kwd('9075.000')},
              },
            ),
          ],
        }),
      );

      expect(
        page.reads([
          'What it does to First Trading Company W.L.L.',
          'Change',
          'Today',
          'In this scenario',
          'Sales',
          '+20,000.000 KWD',
          'Every year, as supposed here',
          '100,000.000 KWD',
          '120,000.000 KWD',
          'Running it',
          '+10,000.000 KWD',
          'Every year, as supposed here',
          'Cost of the licence',
          '+300.000 KWD',
          'Once, as supposed here',
          'Profit before tax',
          '+9,700.000 KWD',
          '15,000.000 KWD',
          '24,700.000 KWD',
          'Tax on the profit',
          '+897.250 KWD',
          '9.25% of 14,700.000 KWD: Tax on profit',
          '462.500 KWD',
          '1,359.750 KWD',
          'Left after tax',
          '+8,802.750 KWD',
          '14,537.500 KWD',
          '23,340.250 KWD',
          'In each year after the first, the change is 10,000.000 KWD in profit before tax and '
              '9,075.000 KWD in what is left.',
          'The figures for today are those in the books for 20 Dec 2025 – 19 Dec 2026.',
        ]),
        isTrue,
      );
      // The names stand once over the list, and whoever hears a row hears them with its figures.
      expect(find.bySemanticsLabel(RegExp(r'^Today\n.*100,000')), findsOneWidget);
      expect(find.bySemanticsLabel(RegExp(r'^In this scenario\n.*120,000')), findsOneWidget);
    },
  );

  testWidgets('what nobody stated is listed beside the way back to it, for whoever may take it', (
    tester,
  ) async {
    const why = 'What the licence costs is not stated.';
    final missing = unavailable('data_not_available', why, 'تكلفة الرخصة غير مذكورة.');
    final asked = activityWith({
      'parts': [
        effectOn([
          for (var line = 0; line < 4; line++) [null, null, missing],
        ]),
      ],
      'unknown': [
        {'key': 'licence_fee', 'en': why, 'ar': 'تكلفة الرخصة غير مذكورة.', 'field': 'licence_fee'},
      ],
    });
    final page = await _one(tester, over: asked);
    expect(
      page.reads([
        'What is not known yet',
        why,
        'With these stated, the page can say in full',
        'Change the question',
      ]),
      isTrue,
    );
    expect(page.times(why), 1);
    // A table of nothing but missing figures is not drawn.
    expect(page.says('What it does to First Trading'), isFalse);

    final reader = await _one(tester, over: asked, permissions: const ['legal.view']);
    expect(reader.says(why), isTrue);
    expect(reader.says('Change the question'), isFalse);
  });

  testWidgets('duties that apply come first, then those that wait, and a silence is not one', (
    tester,
  ) async {
    final page = await _one(tester);
    await _unfold(page, const [_asked, _silent]);

    expect(
      page.reads([
        _asked,
        'Would apply 2, not settled 1, would not apply 2',
        'Renew the licence',
        'Returns and filings',
        'EXAMPLE-RENEWAL, every year',
        'Register as an employer',
        'Employer duties',
        'A branch is a taxable presence',
        'Not settled',
        'Taxable presence',
        'Turns on: Opened as a branch',
      ]),
      isTrue,
    );
    expect(page.says('Rules for a hundred people'), isFalse);
    await page.tap('2 rules on file would not apply');
    expect(page.reads(['Rules for a hundred people', 'Register the branch']), isTrue);
    expect(
      page.reads([
        'What no approved rule answers',
        'No approved rule here covers end-of-service pay.',
      ]),
      isTrue,
    );
    expect(page.reads(['Opened as a branch', 'Asked by: A branch is a taxable presence']), isTrue);
  });

  testWidgets('a branch beside a company shows what differs, and lists each duty once', (
    tester,
  ) async {
    Json line(int id, String title, String branch, String company, String effect, [Json? over]) => {
      'jurisdiction_id': emirates,
      'rule_version_id': id,
      'title': title,
      'title_ar': title,
      'kind': 'applicability',
      'answers': {'branch': branch, 'subsidiary': company},
      'effect': effect,
      ...?over,
    };
    final page = await _one(
      tester,
      over: {
        'scenario_type': 'new_branch',
        'headline': {
          'label': 'What would be asked for',
          'figure': null,
          'statement': '1 duty depends on the choice',
          'also': [
            {'en': 'On a branch only: 1.', 'ar': 'على الفرع وحده: 1.'},
          ],
          'beside': <Object>[],
        },
        'comparisons': [
          {
            'reads_as': 'choice',
            'sides': [
              {'key': 'branch', 'en': 'Branch', 'ar': 'فرع'},
              {'key': 'subsidiary', 'en': 'Separate company', 'ar': 'شركة مستقلة'},
            ],
            'rows': [
              line(1, 'Renew the licence', 'yes', 'yes', 'both'),
              line(2, 'Register the branch', 'yes', 'no', 'only_first'),
              line(5, 'Tax on profit', 'yes', 'yes', 'both', {
                'kind': 'rate',
                'rate_percent': '9.00',
              }),
            ],
          },
        ],
        'legal_impact': [
          duty(1, 'Renew the licence', 'جدّد الرخصة', {
            'category': 'filing',
            'form': 'EXAMPLE-RENEWAL',
            'frequency': 'year',
          }),
          duty(2, 'Register the branch', 'سجّل الفرع'),
        ],
        'tax': {
          'rates': [
            {
              'jurisdiction_id': emirates,
              'title': 'Tax on profit',
              'rate_percent': '9.00',
              'applies': 'yes',
              'charged_on': 'profit',
            },
          ],
        },
        'employment': <Object>[],
        'outflows': <Object>[],
        'sensitivity': <Object>[],
        'open_questions': <Object>[],
        'assumptions': <Object>[],
      },
    );

    // What counts a line of the drawing is its name there, and is not said a second time over it.
    expect(page.times('On a branch only: 1.'), 1);
    expect(page.reads(['1 duty depends on the choice', 'On a branch only: 1.']), isTrue);
    expect(page.reads(['What would be asked for', '1 duty depends on the choice']), isTrue);
    expect(
      page.reads(['Register the branch', 'Branch', 'Owed', 'Separate company', 'Not owed']),
      isTrue,
    );
    await page.tap('1 duty would apply either way');
    expect(page.says('Renew the licence: EXAMPLE-RENEWAL, every year'), isTrue);
    expect(page.says('What the rules would ask for'), isFalse);
    expect(page.reads(['Tax on profit', '9%', 'Charged on', 'The profit']), isTrue);
  });

  testWidgets('a limit stands beside the sales supposed, and without a guess where none were', (
    tester,
  ) async {
    Json limit(int id, String title, Json over) => duty(id, title, 'حدّ', {
      'kind': 'registration_threshold',
      'category': 'registration',
      'limit': '150000',
      'limit_currency': 'AED',
      'crossed': null,
      'covers': 'yes',
      'applies': 'no',
      ...over,
    });
    final page = await _one(
      tester,
      over: {
        'legal_impact': [
          limit(11, 'Tax registration', {
            'supposed': supposed('140000.00'),
            'crossed': false,
            'covers': 'no',
            'headroom': supposed('10000.00'),
          }),
          limit(12, 'Second limit', {'applies': 'unknown'}),
          limit(13, 'A limit for others', {'covers': 'no'}),
        ],
      },
    );

    expect(
      page.reads([
        'Registration limits',
        'Tax registration',
        'Not passed',
        'Limit',
        '150,000 AED',
        'Sales set against it',
        '140,000.00 AED',
        'Room left',
        '10,000.00 AED',
        'Second limit',
        'Not known',
        'Limit',
        '150,000 AED',
      ]),
      isTrue,
    );
    expect(page.times('Sales set against it'), 1);
    await _unfold(page, const [_asked]);
    await page.tap('2 rules on file would not apply');
    expect(page.says('A limit for others'), isTrue);
  });

  testWidgets('a payment has the day it was given, and one without a day says why once', (
    tester,
  ) async {
    Json cost(String subject, String title, Object amount, String? on) => outflow(
      'cost:$subject',
      title,
      title,
      amount,
      {'on': on, 'why_undated': on == null ? 'It is paid every year.' : null},
    );
    final page = await _one(
      tester,
      over: {
        'outflows': [
          cost('formation_cost', 'Formation cost', supposed('14000.00'), '2027-03-12'),
          cost('operating_and_renewal_costs', 'Renewal', supposed('9000.00'), null),
          cost('dissolution', 'Closing down', unavailable('not_yet_measured'), null),
          outflow(
            'employer_contributions',
            'Employer contributions',
            'اشتراكات',
            supposed('85560.00'),
          ),
        ],
        'costs': {
          'items': [
            {
              'dimension': 'formation_cost',
              'jurisdiction_id': emirates,
              'components': [
                {
                  'label': 'Licence',
                  'native_figure': money('14000.00', {'currency': 'AED', 'decimals': 2}),
                },
              ],
              'as_of': '2026-08-24',
              'source_locator': 'Example schedule, page 4',
              'needs_expert_verification': true,
            },
          ],
        },
      },
    );

    await _unfold(page, const [_costs]);
    expect(
      page.reads([
        _costs,
        'Formation cost, Renewal, Closing down, and 1 more',
        'Formation cost',
        '14,000.00 AED',
        '12 Mar 2027',
        'Licence: 14,000.00 AED',
        'Read on 24 Aug 2026 in Example schedule, page 4',
      ]),
      isTrue,
    );
    expect(page.reads(['Renewal', '9,000.00 AED', 'No date']), isTrue);
    expect(page.says('Renewal: It is paid every year.'), isTrue);
    expect(page.says('Employer contributions: It is paid through the year.'), isTrue);
    expect(page.says('Nobody has looked up what these cost: Closing down.'), isTrue);
  });

  testWidgets('what has a day can be seen beside the bills, by whoever may see those', (
    tester,
  ) async {
    const link = 'See these payments on the cash flow';
    final dated = await _one(
      tester,
      over: {
        'outflows': [_paid],
      },
      more: {'/analytics/cash-flow': 404},
    );
    await _unfold(dated, const [_costs]);
    await dated.tap(link);
    expect(dated.asked.last.path, '/analytics/cash-flow');
    expect(dated.asked.last.query['legal_scenario'], '7');
    expect(dated.says('This scenario cannot be laid beside your bills'), isTrue);

    final undated = await _one(tester);
    await _unfold(undated, const [_costs]);
    expect(undated.says('What it would cost, and when'), isTrue);
    expect(undated.says(link), isFalse);

    final reader = await _one(
      tester,
      over: {
        'outflows': [_paid],
      },
      permissions: const ['legal.view', 'legal.view_financial_exposure'],
    );
    await _unfold(reader, const [_costs]);
    expect(reader.says('12 Mar 2027'), isTrue);
    expect(reader.says(link), isFalse);
  });

  testWidgets('a missed duty is graded in words, with no likelihood and no penalty nobody stated', (
    tester,
  ) async {
    final none = await _one(tester);
    await _unfold(none, const [_missed]);
    expect(
      none.reads([
        _missed,
        'Medium 1',
        'No likelihood is given, because nothing here was measured.',
        'Missing a duty about licensing',
        'Medium',
        'No rule grades it.',
        'No approved rule on file states a penalty for any of these.',
      ]),
      isTrue,
    );

    final priced = await _one(
      tester,
      over: {
        'risks': [
          risk({
            'potential_penalty': {
              'state': 'range',
              'low': '100.00',
              'high': '1200.00',
              'currency': 'AED',
              'decimals': 2,
            },
          }),
        ],
      },
    );
    await _unfold(priced, const [_missed]);
    expect(priced.reads(['Penalty', '100.00']), isTrue);
    expect(priced.says('1,200.00'), isTrue);
    expect(priced.says('No approved rule on file states a penalty'), isFalse);
  });

  testWidgets('another figure names what it is charged as, and what never moves is a sentence', (
    tester,
  ) async {
    final page = await _one(
      tester,
      over: {
        'sensitivity': [
          ...rowsOf(answer()['sensitivity']),
          moves('headcount', 'Employees', 'عدد الموظفين', [
            for (final people in [2, 3, 4])
              step(null, '0', {'value': people, 'is_the_assumption': people == 3}),
          ]),
          moves('moved_share_percent', 'Share', 'الحصة', [step('-10', '1.00'), step('0', '1.00')]),
          fixed('recipient_country', 'Country', 'الدولة'),
          fixed('product_kind', 'What is sold', 'ما الذي يُباع'),
        ],
      },
    );

    await _unfold(page, const [_different]);
    expect(
      page.reads([
        _different,
        'People and salaries',
        'People and salaries',
        'Paid on top by the employer',
        '10% lower',
        '77,004.00 AED',
        'As supposed',
        '85,560.00 AED',
        '10% higher',
        '94,116.00 AED',
      ]),
      isTrue,
    );
    expect(page.says('Limits passed'), isFalse);
    expect(page.says('Employees: anywhere from 2 to 4, nothing on this page changes.'), isTrue);
    expect(page.says('Share: up to 10% either way, nothing on this page changes.'), isTrue);
    expect(page.says('Country and What is sold: This is one thing or another'), isTrue);
  });

  testWidgets('a reader without the amounts is told once why, and never that they would stay', (
    tester,
  ) async {
    const why = 'This amount needs permission to view legal and tax exposure.';
    final hidden = unavailable('not_permitted', why, 'يتطلب هذا المبلغ صلاحية الاطلاع عليه.');
    final page = await _one(
      tester,
      permissions: const ['legal.view'],
      about: {'is_mine': false, 'may_edit': false},
      over: {
        'headline': {
          'label': 'Cost to the employer in a year',
          'figure': hidden,
          'also': <Object>[],
          'beside': <Object>[],
        },
        'employment': [
          for (final one in rowsOf(answer()['employment']))
            {
              ...one,
              'contributions': [
                for (final part in rowsOf(one['contributions'])) {...part, 'amount': hidden},
              ],
            },
        ],
        'risks': [
          risk({'potential_penalty': hidden}),
        ],
        'outflows': <Object>[],
        'sensitivity': [
          moves('salary_bands', 'People and salaries', 'الأشخاص والرواتب', [
            for (final change in ['-10', '0', '10']) step(change, '0', {'liability': hidden}),
          ]),
        ],
      },
    );

    await _unfold(page, const [_missed, _different]);
    expect(page.times(why), 1);
    expect(page.says('Penalties are withheld.'), isTrue);
    expect(page.says('is withheld, as the amounts are: People and salaries.'), isTrue);
    expect(page.says('nothing on this page changes'), isFalse);
  });

  testWidgets('a sales scenario says what would change and over which days to every reader', (
    tester,
  ) async {
    const why = 'The figures need permission to view simulations.';
    final page = await _one(
      tester,
      permissions: const ['legal.view'],
      about: {'is_about_a_prospect': false, 'legal_entity': 'First Trading Company W.L.L.'},
      over: {
        'scenario_type': 'sales_growth',
        'employment': <Object>[],
        'risks': <Object>[],
        'sensitivity': <Object>[],
        'outflows': <Object>[],
        'financial': {'revenue': unavailable('not_permitted', why)},
        'headline': {
          'label': 'Change in profit',
          'figure': unavailable('not_permitted', why),
          'also': <Object>[],
          'beside': <Object>[],
        },
        'assumptions': [
          {'input': 'sales_volume', 'label': 'Sales volume', 'kind': 'change', 'value': '-12.5'},
          {
            'input': 'period',
            'label': 'From the figures of',
            'kind': 'period',
            'value': {'from': '2026-07-01', 'to': '2026-09-30'},
          },
        ],
      },
    );

    expect(page.reads(['What would change', 'Sales volume down 12.5%']), isTrue);
    expect(page.reads(['From the figures of', '1 Jul 2026 – 30 Sep 2026']), isTrue);
    expect(page.times(why), 1);
  });

  testWidgets('where the books give no figures, the page says why in their place', (tester) async {
    const why = 'The two companies keep their books in different currencies.';
    final page = await _one(
      tester,
      over: {
        'scenario_type': 'relocation',
        'employment': <Object>[],
        'financial': {'revenue': unavailable('not_applicable', why)},
        'headline': {
          'label': 'What moving them would ask for',
          'figure': null,
          'statement': 'Two duties would follow.',
          'also': <Object>[],
          'beside': <Object>[],
        },
      },
    );
    expect(page.says('Two duties would follow.'), isTrue);
    expect(page.times(why), 1);
  });

  testWidgets('a relief stands among the rates as what it leaves, and money keeps its currency', (
    tester,
  ) async {
    Json rate(int id, String title, Json over) => {
      ...duty(id, title, title, {'kind': 'rate'}),
      'rate_percent': null,
      'charged_on': null,
      'relief': null,
      ...over,
    };
    final page = await _one(
      tester,
      over: {
        'scenario_type': 'new_branch',
        'employment': <Object>[],
        'risks': <Object>[],
        'sensitivity': <Object>[],
        'outflows': <Object>[],
        'tax': {
          'rates': [
            rate(21, 'Tax on profit', {'rate_percent': '9.00', 'charged_on': 'profit'}),
            rate(22, 'Relief for a small company', {'relief': 'full'}),
            rate(23, 'Yearly minimum', {'amount': '1200', 'amount_currency': 'AED', 'per': 'year'}),
            rate(24, 'Goods sent abroad', {'relief': 'full', 'relief_label': 'Taxed at nought'}),
          ],
        },
      },
    );

    expect(
      page.reads([
        'Tax on profit',
        '9%',
        'Charged on',
        'The profit',
        'Relief for a small company',
        'Exempt',
        'Yearly minimum',
        '1,200 AED for each year',
        'Charged on',
        'The rule does not say',
        'Goods sent abroad',
        'Taxed at nought',
      ]),
      isTrue,
    );
  });

  testWidgets('what a treaty would allow is offered with what must be shown, and lowers no tax', (
    tester,
  ) async {
    Json offered(int id, String rate, Object withheld) => {
      'jurisdiction_id': emirates,
      'rule_version_id': null,
      'title': 'Example treaty',
      'title_ar': 'اتفاقية المثال',
      'is_full': false,
      'reduced_rate_percent': rate,
      'treaty': {'treaty_version_id': 3, 'treaty_rate_id': id, 'article': '10'},
      'would_withhold': withheld,
      'conditions': [
        {'label': 'residence for tax in Lebanon', 'label_ar': 'الإقامة الضريبية في لبنان'},
      ],
    };
    Json paid(List<Json> options) => {
      'employment': <Object>[],
      'risks': <Object>[],
      'sensitivity': <Object>[],
      'outflows': <Object>[],
      'optimization': {
        'options': options,
        'verification': 'Ask an expert before relying on any of these.',
        'verification_ar': 'اسأل خبيراً قبل الاعتماد على أيٍّ منها.',
      },
    };
    final both = paid([offered(1, '0', supposed('0.00')), offered(2, '7.5', supposed('3750.00'))]);
    final page = await _one(tester, over: both);

    await _unfold(page, const [_reliefs]);
    expect(page.says('Brings the rate to 0%, under article 10.'), isTrue);
    expect(page.says('Brings the rate to 7.5%, under article 10.'), isTrue);
    expect(page.says('3,750.00 AED would then be withheld.'), isTrue);
    expect(page.times('would then be withheld'), 1, reason: 'a nought is said by its rate');
    expect(page.says('Would have to be shown: residence for tax in Lebanon.'), isTrue);

    final arabic = await _one(tester, over: both, locale: 'ar');
    await _unfold(arabic, const ['ما قد يخفّضه']);
    expect(arabic.says('يجعل النسبة 7.5% بموجب المادة 10.'), isTrue);
    expect(arabic.says('فيُستقطع عندها 3,750.00 AED.'), isTrue);
    expect(arabic.driftingFigures(), isEmpty);

    // Whoever may not see the amounts is told of the treaty all the same.
    final reader = await _one(
      tester,
      over: paid([offered(1, '5', unavailable('not_permitted'))]),
      permissions: const ['legal.view'],
    );
    await _unfold(reader, const [_reliefs]);
    expect(reader.says('Brings the rate to 5%, under article 10.'), isTrue);
    expect(reader.says('would then be withheld'), isFalse);
  });

  testWidgets('a duty names the activity that brings it and whose text it is from', (tester) async {
    const office = {'name': 'Example Licensing Office', 'name_ar': 'مكتب الترخيص (مثال)'};
    const tax = {'name': 'Example Tax Office', 'name_ar': 'مكتب الضرائب (مثال)'};
    Json asked(List<Object> first, List<Object> second) => {
      'legal_impact': [
        duty(1, 'Hold a cosmetics licence', 'رخصة مستحضرات', {
          'because_of': 'Cosmetics',
          'because_of_ar': 'مستحضرات التجميل',
          'issued_by': first,
        }),
        duty(2, 'Renew the licence', 'جدّد الرخصة', {'issued_by': second}),
      ],
      'assumptions': [
        {
          'input': 'activity_codes',
          'label': 'Activities',
          'label_ar': 'الأنشطة',
          'kind': 'codes',
          'value': ['cosmetics', '01.11'],
          'says': 'Cosmetics, 01.11',
          'says_ar': 'مستحضرات التجميل، 01.11',
        },
      ],
    };

    final same = await _one(tester, over: asked([office], [office]));
    await _unfold(same, const [_asked]);
    expect(
      same.reads(['Hold a cosmetics licence', 'Employer duties', 'Brought by: Cosmetics']),
      isTrue,
    );
    expect(same.times('Example Licensing Office'), 1);
    expect(same.says('All of them come from texts issued by Example Licensing Office.'), isTrue);
    expect(same.says('Cosmetics, 01.11'), isTrue);

    final apart = await _one(tester, over: asked([office], [tax]));
    await _unfold(apart, const [_asked]);
    expect(
      apart.reads([
        'From a text issued by Example Licensing Office',
        'Renew the licence',
        'Employer duties',
        'From a text issued by Example Tax Office',
      ]),
      isTrue,
    );
    expect(apart.says('All of them'), isFalse);

    // A text whose authority nobody recorded is not put down to the one beside it.
    final silent = await _one(tester, over: asked([office], []), locale: 'ar');
    await _unfold(silent, const ['ما الذي تطلبه القواعد']);
    expect(silent.says('يترتب على مزاولة: مستحضرات التجميل'), isTrue);
    expect(silent.says('من نص صادر عن مكتب الترخيص (مثال)'), isTrue);
    expect(silent.says('تستند كلها'), isFalse);
  });

  testWidgets('figures a table below holds already are not shown twice', (tester) async {
    Json charge(String title, String amount) => {
      'jurisdiction_id': emirates,
      'title': title,
      'rate_percent': '5',
      'amount': supposed(amount),
    };
    final page = await _one(
      tester,
      over: {
        'employment': <Object>[],
        'sensitivity': <Object>[],
        'outflows': <Object>[],
        'tax': {
          'liability': supposed('18962.50'),
          'components': [charge('Customs duty', '9250.00'), charge('Tax on importing', '9712.50')],
        },
        'headline': {
          'label': 'What would be charged at the border',
          'figure': supposed('18962.50'),
          'also': <Object>[],
          'beside': [
            {'label': 'Customs duty', 'figure': supposed('9250.00')},
            {'label': 'Tax on importing', 'figure': supposed('9712.50')},
          ],
        },
      },
    );

    expect(page.times('9,250.00'), 1);
    expect(
      page.reads(['Customs duty\n5%', '9,250.00 AED', 'Tax on importing\n5%', '9,712.50 AED']),
      isTrue,
    );
    expect(page.reads(['What would be charged at the border', '18,962.50 AED']), isTrue);
  });

  testWidgets('an answer no rule asked about is said to change nothing', (tester) async {
    final page = await _one(
      tester,
      over: {
        'answers_nobody_asked_for': [
          {'input': 'has_a_seal', 'label': 'Has a seal', 'label_ar': 'له ختم'},
        ],
      },
    );

    expect(
      page.says('You also answered Has a seal. No rule read here asks about it, so it changes'),
      isTrue,
    );
  });

  // ─── Asking again ───

  testWidgets('one whose rules changed says so in words, and is asked again as of today', (
    tester,
  ) async {
    var asked = 0;
    final page = await _one(
      tester,
      more: {
        outcomeOf7: (Asked _) => (asked += 1) > 1
            ? outcome()
            : (
                422,
                {
                  'message': 'This scenario cannot be answered.',
                  'problems': [
                    {
                      'code': 'a_pinned_version_was_replaced',
                      'en': 'The rule on salaries was replaced on 22 Dec 2026.',
                      'ar': 'استُبدلت قاعدة الرواتب في 22 ديسمبر 2026.',
                    },
                  ],
                  'data': {
                    'scenario': scenario({'runnable': false}),
                  },
                },
              ),
        'POST $simulations': (201, {'data': scenario()}),
      },
    );
    expect(
      page.reads([
        'This scenario cannot be worked out as it stands',
        'The rule on salaries was replaced on 22 Dec 2026.',
      ]),
      isTrue,
    );
    expect(page.says('829,560'), isFalse);
    expect(page.says('Ask for approval'), isFalse);

    await page.tap('Ask again under today’s rules');
    final question = _definition(page);
    expect(question['as_of'], isNot('2026-12-20'));
    expect(question['as_of'], _today);
    expect(question['salary_bands'], [
      {'headcount': 4, 'annual_salary': '96000'},
    ]);
    expect(_body(page).containsKey('is_new'), isFalse);
    expect(page.says('829,560.00'), isTrue);
  });

  testWidgets('an answer to what a rule asks is kept with the question that was asked', (
    tester,
  ) async {
    final page = await _one(
      tester,
      more: {
        'POST $simulations': (201, {'data': scenario()}),
      },
    );
    await page.tap('Answer what the rules ask');
    await page.tap('Opened as a branch');
    await page.tap('No');
    await page.tap('Save and work it out again');

    expect(_definition(page)['answers'], {'is_a_branch': false});
    expect(_definition(page)['as_of'], '2026-12-20');
  });

  testWidgets('what was taken for an answer is said, and its author may give their own', (
    tester,
  ) async {
    final page = await _one(
      tester,
      over: {
        'taken_as': [
          {
            'en': 'The turnover supposed is counted as taxable in full.',
            'ar': 'يُحتسب الإيراد المفترَض خاضعاً للضريبة كله.',
          },
        ],
        'open_questions': <Object>[],
        'assumed_answers': [
          question('sold', 'Taxable turnover', 'الإيراد الخاضع للضريبة', {
            'type': 'decimal',
            'unit': 'currency:AED',
            'period': 'rolling_12_months',
          }),
        ],
      },
      more: {
        'POST $simulations': (201, {'data': scenario()}),
      },
    );
    expect(page.says('The turnover supposed is counted as taxable in full.'), isTrue);
    expect(page.says('What the rules still ask'), isFalse);

    await page.tap('Give the figure yourself');
    expect(page.says('Measured over: the last 12 months.'), isTrue);
    await page.enter('Taxable turnover, in AED', '90,000');
    await page.tap('Save and work it out again');
    expect(_definition(page)['answers'], {'sold': '90000'});
  });

  testWidgets('somebody else’s scenario is copied, never changed, and the copy is opened', (
    tester,
  ) async {
    final page = await _one(
      tester,
      about: {'is_mine': false, 'may_edit': false, 'author': 'Mariam', 'shared': true},
      more: {
        'POST $simulations': (
          201,
          {
            'data': scenario({'id': 12}),
          },
        ),
        '$simulations/12/outcome': outcome(const {}, {'id': 12, 'name': 'My own copy'}),
        '$simulations/12/runs': runs,
      },
    );
    for (final act in ['Change the question', 'Answer what the rules ask', 'Making it the plan']) {
      expect(page.says(act), isFalse, reason: act);
    }

    await page.tap('Make my own copy');
    await page.tap('Save and work it out');
    expect(_body(page)['is_new'], isTrue);
    expect(_body(page)['shared'], isFalse);
    expect(page.says('My own copy'), isTrue);
  });

  // ─── When it was worked out ───

  testWidgets('an earlier answer shows what was said then and whether it still comes to that', (
    tester,
  ) async {
    final page = await _one(
      tester,
      more: {
        '$simulations/7': {'data': scenario()},
        '$simulations/7/runs/30': {
          'data': answer({
            'headline': {
              'label': 'Cost to the employer in a year',
              'figure': supposed('700000.00'),
              'also': <Object>[],
              'beside': <Object>[],
            },
            'outflows': [_paid],
          }),
          'meta': {
            'run': rowsOf(runs['data'])[1],
            'places': [places[emirates]],
            'reproduced_exactly': false,
          },
        },
      },
    );
    await _unfold(page, const ['When it was worked out']);
    expect(page.says('Only you see when you worked it out.'), isTrue);
    await tester.tap(find.textContaining('3 times, last on'));
    await page.settle();

    expect(page.says('This is what it said on 2 Dec 2026'), isTrue);
    expect(page.says('it no longer comes to the same answer'), isTrue);
    expect(page.says('700,000.00'), isTrue);
    // The cash flow would work out today's answer, so an earlier one does not offer it as its own.
    await _unfold(page, const [_costs]);
    expect(page.says('12 Mar 2027'), isTrue);
    for (final other in [
      '829,560',
      'Ask for approval',
      'Change the question',
      'Answer what',
      'on the cash flow',
    ]) {
      expect(page.says(other), isFalse, reason: other);
    }
    await page.tap('Rested on 1 rule');
    expect(page.says('Employer contribution, from AE.payroll 2026.01'), isTrue);

    await page.tap('Show what it says now');
    expect(page.says('829,560.00'), isTrue);
  });

  // ─── The plan ───

  testWidgets('a draft is put forward, and an approved one adopted by the approval it was given', (
    tester,
  ) async {
    final draft = await _one(
      tester,
      more: {
        'POST $simulations/7/approval': (
          201,
          {
            'data': {'approval_id': 4},
          },
        ),
      },
    );
    expect(draft.says('This is a draft. Nobody has been asked to agree to it.'), isTrue);
    await draft.tap('Ask for approval');
    expect(_sent(draft).path, '$simulations/7/approval');

    final approved = await _one(
      tester,
      about: {'adoption': standing('approved', approval: 4, by: 'Mariam')},
      more: {
        'POST $simulations/7/adoption': {'data': scenario()},
      },
    );
    expect(approved.says('Agreed to by Mariam on 22 Dec 2026'), isTrue);
    expect(approved.says('It is not the plan until it is adopted.'), isTrue);
    expect(approved.says('Ask for approval'), isFalse);
    await approved.tap('Adopt it as the plan');
    expect(_sent(approved).path, '$simulations/7/adoption');
    expect(_sent(approved).body, {'approval_id': 4});
  });

  testWidgets('once a decision is waited for, the page offers nothing that would undo the asking', (
    tester,
  ) async {
    final page = await _one(tester, about: {'adoption': standing('waiting', approval: 4)});

    expect(page.says('It is waiting for somebody to agree to it.'), isTrue);
    expect(page.says('Answer what the rules ask'), isFalse);
    // Still possible, where the question is, and it says what it undoes.
    await page.tap('Answer them');
    expect(page.says('an approval already asked for or given no longer covers it'), isTrue);
  });

  testWidgets('a scenario is deleted only after it is asked again, and the list is read anew', (
    tester,
  ) async {
    final page = await _list(tester, more: {'DELETE $simulations/7': <String, dynamic>{}});
    await page.tap('Six people in Dubai');
    await page.tap('Delete this scenario');
    expect(page.says('Six people in Dubai is deleted, with every record of when'), isTrue);
    expect(_wrote(page), isFalse);

    final before = page.asked.length;
    await page.tap('Delete this scenario');
    expect(_sent(page).method, 'DELETE');
    expect(page.says('829,560.00'), isFalse, reason: 'the page of what was deleted is still open');
    expect(page.asked.skip(before).map((one) => one.path), contains(simulations));
  });

  // ─── Side by side ───

  Future<LegalScreen> compared(
    WidgetTester tester, {
    String locale = 'en',
    double textScale = 1,
    Brightness brightness = Brightness.light,
  }) => _list(
    tester,
    more: {'$simulations/comparison': sideBySide},
    locale: locale,
    textScale: textScale,
    brightness: brightness,
    page: (auth, filters) => ScenarioCompareScreen(auth: auth, filters: filters, ids: const [7, 8]),
  );

  testWidgets(
    'side by side, each figure stands beside its scenario and a missing one is said once',
    (tester) async {
      final page = await compared(tester);

      expect(
        page.reads([
          'Where they differ',
          'Six people in Dubai',
          'Hiring people, United Arab Emirates',
          'In Kuwait instead',
          'Hiring people, Kuwait',
          'Taxes and contributions this would bring',
          '85,560.00 AED',
          '7,200.000 KWD',
        ]),
        isTrue,
      );
      // The eye tells them by their hue, and whoever hears the page by their name beside each figure.
      expect(find.bySemanticsLabel(RegExp(r'Six people in Dubai[\s\S]*85,560')), findsOneWidget);
      expect(find.bySemanticsLabel(RegExp(r'In Kuwait instead[\s\S]*7,200')), findsOneWidget);
      await page.tap('Why a figure is missing');
      expect(page.reads(['Duties that would apply', 'Returns and filings', '2', '0']), isTrue);
      expect(page.reads(['The same in each', 'Employer duties', '1']), isTrue);
      expect(page.times('Researched cost'), 1);
      expect(page.says('None of these scenarios has a figure for: Researched cost.'), isTrue);
      expect(
        page.says('Taxes and contributions this would bring: Two currencies are not one figure.'),
        isTrue,
      );
      expect(page.says('Fewer duties may only mean fewer rules on file.'), isTrue);
    },
  );

  // ─── Both languages, both themes, and large type ───

  /// A name somebody typed, with a figure of its own in it.
  const typed = {'name': 'رواتب أعلى 10% في دبي'};
  Map<String, Object> named() => {
    simulations: {
      'data': [scenario(typed)],
    },
    outcomeOf7: outcome(const {}, typed),
  };

  testWidgets('in Arabic nothing is left in English and no figure drifts', (tester) async {
    final page = await _list(tester, more: named(), locale: 'ar', brightness: Brightness.dark);
    expect(page.driftingFigures(), isEmpty);
    await page.tap('رواتب أعلى 10% في دبي');

    expect(page.reads(['التكلفة على صاحب العمل في السنة', '829,560.00 AED']), isTrue);
    expect(page.says('4 أشخاص بأجر'), isTrue);
    await _unfold(page, const ['ما الذي تطلبه القواعد']);
    expect(page.says('جدّد الرخصة'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)), isEmpty);

    final beside = await compared(tester, locale: 'ar');
    expect(beside.reads(['الواجبات التي تنطبق', 'الإقرارات']), isTrue);
    expect(beside.driftingFigures(), isEmpty);
  });

  testWidgets('nothing is cut short in either language and either theme, in large type', (
    tester,
  ) async {
    for (final locale in ['en', 'ar']) {
      for (final brightness in Brightness.values) {
        final where = '$locale, ${brightness.name}';
        void fits(String what) =>
            expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: '$where, $what');

        final list = await _list(tester, locale: locale, textScale: 1.5, brightness: brightness);
        fits('the list');
        await list.tap(locale == 'ar' ? 'سيناريو جديد' : 'New scenario');
        fits('the kinds');
        await list.tap(locale == 'ar' ? 'توظيف أشخاص' : 'Hiring people');
        fits('the form');
        await _one(tester, locale: locale, textScale: 1.5, brightness: brightness);
        fits('one of them');
        await compared(tester, locale: locale, textScale: 1.5, brightness: brightness);
        fits('two beside each other');
      }
    }
  });
}
