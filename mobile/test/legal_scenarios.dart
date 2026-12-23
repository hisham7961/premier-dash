/// Scenarios of a decision somebody is thinking about, in the shapes the server sends them.
/// Everything in them is invented: the rules, the places' answers and the figures.
library;

import 'package:premier_dashboard/models/papers.dart';

import 'legal_screen.dart';

const kuwait = 1, emirates = 2;
const simulations = '/legal/simulations';
const outcomeOf7 = '$simulations/7/outcome';

/// Somebody who may ask, see the books and see what a duty could cost.
const author = [
  'legal.view',
  'legal.manage_entities',
  'legal.view_financial_exposure',
  'finance.view',
  'finance.view_simulations',
];

const _simulated = ('Simulated from the stated assumptions.', 'محاكاة من الافتراضات المذكورة.');

Json _place(int id, String name, String nameAr) => {
  'id': id,
  'name': name,
  'name_ar': nameAr,
  'within': null,
  'within_ar': null,
  'is_covered': true,
};

final places = {
  kuwait: _place(kuwait, 'Kuwait', 'الكويت'),
  emirates: _place(emirates, 'United Arab Emirates', 'الإمارات العربية المتحدة'),
};

final companies = legalEntities([
  {'jurisdiction': places[kuwait]},
  {
    'name': 'Second Trading L.L.C.',
    'name_ar': 'الثانية للتجارة ذ.م.م',
    'jurisdiction': places[emirates],
  },
]);

// ─── What can be asked ───

Json _kind(String en, String ar, String group) => {
  'group': group,
  'modelled': true,
  'en': en,
  'ar': ar,
  'about': 'About ${en.toLowerCase()}.',
  'about_ar': 'عن $ar.',
};

Json _words(String en, String ar) => {'en': en, 'ar': ar, 'help': null, 'help_ar': null};

final kinds = <String, Json>{
  'sales_growth': _kind('Selling more', 'زيادة المبيعات', 'trading'),
  'new_market': _kind('A new market', 'سوق جديدة', 'cross_border'),
  'new_branch': _kind('A new branch', 'فرع جديد', 'structure'),
  'new_activity': _kind('A new activity', 'نشاط جديد', 'structure'),
  'structure_change': _kind('Another legal form', 'شكل قانوني آخر', 'structure'),
  'relocation': _kind('Moving sales between companies', 'نقل المبيعات بين شركتين', 'intercompany'),
  'hiring': _kind('Hiring people', 'توظيف أشخاص', 'employment'),
  'dividends': _kind('Paying a dividend', 'توزيع أرباح', 'distribution'),
};

final catalogue = {
  'data': kinds,
  'meta': {
    'modelled': [...kinds.keys],
    'fields': {
      'sales_growth': <Object>[],
      'new_market': {
        'sales_by_jurisdiction': ['amounts_by_jurisdiction', false],
        'costs_by_jurisdiction': ['amounts_by_jurisdiction', false],
        'currency': ['currency', false],
        'product_kind': ['product_kind', false],
      },
      'new_branch': {
        'activity_codes': ['codes', false],
        'supposed_turnover': ['decimal', false],
        'currency': ['currency', false],
        'headcount': ['integer', false],
      },
      'new_activity': {
        'activity_codes': ['codes', true],
        'licence_fee': ['decimal', false],
        'currency': ['currency', false],
        'exchange_rate': ['rate', false],
      },
      'structure_change': {
        'from_form': ['code', true],
        'to_form': ['code', true],
        'joins_a_tax_group': ['boolean', false],
      },
      'relocation': {
        'from_legal_entity_id': ['entity', true],
        'to_legal_entity_id': ['entity', true],
        'moved_share_percent': ['percent', true],
      },
      'hiring': {
        'salary_bands': ['bands', true],
        'currency': ['currency', true],
      },
      'dividends': {
        'distribution_amount': ['decimal', true],
        'currency': ['currency', true],
        'recipient_country': ['country', false],
      },
    },
    'common_fields': {
      'expected_on': ['date', false],
    },
    'field_labels': {
      'sales_by_jurisdiction': _words('Sales in each place', 'المبيعات في كل مكان'),
      'costs_by_jurisdiction': _words('Costs there in a year', 'التكاليف هناك في السنة'),
      'licence_fee': _words('Cost of the licence', 'تكلفة الرخصة'),
      'exchange_rate': _words('Exchange rate', 'سعر الصرف'),
      'currency': _words('Currency', 'العملة'),
      'product_kind': _words('What is sold', 'ما الذي يُباع'),
      'activity_codes': _words('Activities', 'الأنشطة'),
      'supposed_turnover': _words('Supposed turnover', 'الإيراد المفترض'),
      'headcount': _words('Employees', 'عدد الموظفين'),
      'from_form': _words('Legal form today', 'الشكل القانوني اليوم'),
      'to_form': _words('Legal form considered', 'الشكل القانوني المقترح'),
      'joins_a_tax_group': _words('It would join a tax group', 'ينضم إلى مجموعة ضريبية'),
      'from_legal_entity_id': _words('Moves from', 'تنتقل من'),
      'to_legal_entity_id': _words('Moves to', 'تنتقل إلى'),
      'moved_share_percent': _words('Share of sales that moves', 'حصة المبيعات المنقولة'),
      'salary_bands': _words('People and salaries', 'الأشخاص والرواتب'),
      'distribution_amount': _words('Amount to distribute', 'المبلغ المراد توزيعه'),
      'recipient_country': _words('Country of the shareholder', 'دولة المساهم'),
      'expected_on': _words('When it would happen', 'متى يحدث ذلك'),
    },
    'categories': {
      'filing': {'en': 'Returns and filings', 'ar': 'الإقرارات'},
      'registration': {'en': 'Registrations', 'ar': 'التسجيل'},
      'employment': {'en': 'Employer duties', 'ar': 'واجبات صاحب العمل'},
      'presence': {'en': 'Taxable presence', 'ar': 'الوجود الضريبي'},
    },
    'charged_on': {
      'profit': {'en': 'the profit', 'ar': 'الربح'},
    },
    'comparison_limit': 5,
    'note': 'A scenario records nothing.',
    'note_ar': 'السيناريو لا يسجّل شيئاً.',
  },
};

final _lebanon = {'value': 'LB', 'label': 'Lebanon', 'label_ar': 'لبنان'};

final choices = {
  'data': {
    'activities': <Object>[],
    'countries': [_lebanon],
    'places': [...places.values],
    'currencies': ['KWD', 'AED'],
  },
};

final levers = {
  'data': [
    {'lever': 'sales_volume', 'modelled': true, 'en': 'Sales volume', 'ar': 'حجم المبيعات'},
    {'lever': 'selling_price', 'modelled': true, 'en': 'Selling price', 'ar': 'سعر البيع'},
  ],
};

Json _code(String code) => {
  'code': code,
  'jurisdiction_ids': [emirates],
  'named_by': <Object>[],
};

/// The codes the rules of the places use, by the question each answers.
final vocabulary = {
  'data': {
    'entity_form': [_code('WLL'), _code('HOLDING')],
    'activity_codes': [_code('4649')],
    'classification_code': <Object>[],
  },
};

// ─── One of them ───

/// A scenario as the server presents one, and what may be done with it.
Json scenario([Json over = const {}]) {
  final kind = kinds[over['scenario_type'] ?? 'hiring']!;

  return {
    'id': 7,
    'name': 'Six people in Dubai',
    'description': null,
    'scenario_type': 'hiring',
    'scenario_type_label': kind['en'],
    'scenario_type_label_ar': kind['ar'],
    'legal_entity_id': null,
    'legal_entity': null,
    'legal_entity_ar': null,
    'is_about_a_prospect': true,
    'places': [places[emirates]],
    'shared': false,
    'is_mine': true,
    'may_edit': true,
    'author': 'Owner',
    'planning_status': 'draft',
    'adoption': {'state': 'not_asked', 'approval_id': null, 'decided_by': null, 'decided_at': null},
    'definition': {
      'as_of': '2026-12-20',
      'jurisdiction_ids': [emirates],
      'stored_definition': {
        'as_of': '2026-12-20',
        'jurisdiction_ids': [emirates],
        'salary_bands': [
          {'headcount': 4, 'annual_salary': '96000'},
        ],
        'currency': 'AED',
        'answers': <String, dynamic>{},
      },
    },
    'financial_definition': {
      'assumptions': [
        {'lever': 'sales_volume', 'change_percent': '0'},
      ],
      'range': {'preset': 'last_month'},
      'currency': null,
    },
    'runnable': true,
    'problems': <Object>[],
    'last_run_at': '2026-12-21T09:00:00Z',
    ...over,
  };
}

Json standing(String state, {int? approval, String? by}) => {
  'state': state,
  'approval_id': approval,
  'decided_by': by,
  'decided_at': by == null ? null : '2026-12-22T08:00:00Z',
};

// ─── What it would bring ───

/// A figure that was supposed, in dirhams unless told otherwise.
Json supposed(String value, [Json over = const {}]) => {
  ...estimate(value, basis: _simulated.$1, basisAr: _simulated.$2),
  'currency': 'AED',
  'decimals': 2,
  ...over,
};

/// What one rule says to what was supposed.
Json duty(int? id, String? title, String? titleAr, [Json over = const {}]) => {
  'jurisdiction_id': emirates,
  'rule_key': 'example.$id',
  'rule_version_id': id,
  'title': title,
  'title_ar': titleAr,
  'kind': 'applicability',
  'category': 'employment',
  'side': null,
  'applies': 'yes',
  'waiting_for': <Object>[],
  ...over,
};

Json question(String input, String en, String ar, [Json over = const {}]) => {
  'jurisdiction_id': emirates,
  'input': input,
  'label': en,
  'label_ar': ar,
  'type': 'boolean',
  'unit': null,
  'values': <Object>[],
  'suggested': <Object>[],
  'reads': 'one',
  'period': null,
  'answerable': true,
  'asked_by': [
    {
      'rule_key': 'example.3',
      'rule_version_id': 3,
      'title': 'A branch is a taxable presence',
      'title_ar': 'الفرع وجود ضريبي',
    },
  ],
  ...over,
};

Json outflow(String key, String en, String ar, Object amount, [Json over = const {}]) => {
  'key': key,
  'label': en,
  'label_ar': ar,
  'amount': amount,
  'on': null,
  'why_undated': 'It is paid through the year.',
  'why_undated_ar': 'يُدفع خلال السنة.',
  'jurisdiction_id': emirates,
  ...over,
};

Json step(String? change, String liability, [Json over = const {}]) => {
  'change_percent': change,
  'value': '1',
  'is_the_assumption': change == '0',
  'liability': supposed(liability),
  'limits_crossed': 0,
  'would_apply': 2,
  ...over,
};

Json moves(String input, String en, String ar, List<Json> points) => {
  'input': input,
  'label': en,
  'label_ar': ar,
  'points': points,
  'reason': null,
  'reason_ar': null,
};

/// One that is this or that, so nothing lies either side of it.
Json fixed(String input, String en, String ar) => {
  ...moves(input, en, ar, const []),
  'reason': 'This is one thing or another, so there is no range around it.',
  'reason_ar': 'هذا إما كذا وإما كذا، فلا مدى حوله.',
};

Json risk([Json over = const {}]) => {
  'title': 'Missing a duty about licensing',
  'title_ar': 'تفويت واجب يخصّ الترخيص',
  'severity': 'medium',
  'severity_note': 'No rule grades it.',
  'severity_note_ar': 'لا قاعدة تدرّجها.',
  'likelihood': null,
  'jurisdiction_id': emirates,
  'potential_penalty': unavailable('no_legal_coverage'),
  'penalties': <Object>[],
  ...over,
};

/// What six people in Dubai would bring.
Json answer([Json over = const {}]) => {
  'scenario_type': 'hiring',
  'as_of': '2026-12-20',
  'basis': _simulated.$1,
  'basis_ar': _simulated.$2,
  'headline': {
    'label': 'Cost to the employer in a year',
    'label_ar': 'التكلفة على صاحب العمل في السنة',
    'figure': supposed('829560.00'),
    'also': <Object>[],
    'beside': [
      {'label': 'Salaries', 'label_ar': 'الرواتب', 'figure': supposed('744000.00')},
      {'label': 'Paid on top', 'label_ar': 'المدفوع فوقها', 'figure': supposed('85560.00')},
    ],
  },
  'ruled_out': [
    {'title': 'Register the branch', 'title_ar': 'سجّل الفرع', 'rule_key': 'example.9'},
  ],
  'comparisons': <Object>[],
  'legal_impact': [
    duty(3, 'A branch is a taxable presence', 'الفرع وجود ضريبي', {
      'category': 'presence',
      'applies': 'unknown',
      'waiting_for': ['is_a_branch'],
    }),
    duty(1, 'Renew the licence', 'جدّد الرخصة', {
      'category': 'filing',
      'form': 'EXAMPLE-RENEWAL',
      'frequency': 'year',
      'note': 'A return is dated from a period that has begun.',
      'note_ar': 'يُحسب موعد الإقرار من مدة بدأت.',
    }),
    duty(2, 'Register as an employer', 'سجّل كصاحب عمل'),
    duty(4, 'Rules for a hundred people', 'قواعد مئة شخص', {'applies': 'no'}),
    duty(null, null, null, {
      'applies': 'unknown',
      'note': 'No approved rule here covers end-of-service pay.',
      'note_ar': 'لا قاعدة معتمدة هنا تتناول مكافأة نهاية الخدمة.',
    }),
  ],
  'penalties_naming_no_duty': <Object>[],
  'risks': [risk()],
  'tax': {'liability': supposed('85560.00')},
  'employment': [
    {
      'jurisdiction_id': emirates,
      'currency': 'AED',
      'headcount': 6,
      'salaries': supposed('744000.00'),
      'employer_contributions': supposed('85560.00'),
      'employer_cost': supposed('829560.00'),
      'contributions': [
        {
          'rule_version_id': 5,
          'title': 'Employer contribution',
          'title_ar': 'اشتراك صاحب العمل',
          'borne_by': 'employer',
          'rate_percent': '11.500',
          'amount': supposed('85560.00'),
        },
      ],
    },
  ],
  'destinations': <Object>[],
  'legs': <Object>[],
  'costs': {'items': <Object>[]},
  'outflows': [
    outflow(
      'employer_contributions',
      'Employer contributions',
      'اشتراكات صاحب العمل',
      supposed('85560.00'),
    ),
  ],
  'researched': <Object>[],
  'assumptions': [
    {
      'input': 'salary_bands',
      'label': 'People and salaries',
      'label_ar': 'الأشخاص والرواتب',
      'kind': 'bands',
      'value': [
        {'headcount': 4, 'annual_salary': '96000'},
        {'headcount': 2, 'annual_salary': '180000'},
      ],
    },
    {
      'input': 'currency',
      'label': 'Currency',
      'label_ar': 'العملة',
      'kind': 'currency',
      'value': 'AED',
    },
  ],
  'answered': <Object>[],
  'taken_as': <Object>[],
  'assumed_answers': <Object>[],
  'open_questions': [question('is_a_branch', 'Opened as a branch', 'مفتوح كفرع')],
  'answers_nobody_asked_for': <Object>[],
  'contested_rules': <Object>[],
  'optimization': {'options': <Object>[]},
  'financial': null,
  'sensitivity': [
    moves('salary_bands', 'People and salaries', 'الأشخاص والرواتب', [
      step('-10', '77004.00'),
      step('0', '85560.00'),
      step('10', '94116.00'),
    ]),
  ],
  ...over,
};

// ─── What it does to profit ───

Json kwd(String value) => supposed(value, {'currency': 'KWD', 'decimals': 3});

/// What a scenario does to one company in Kuwait: a line for each of what is sold, the profit, the tax
/// and what is left, each as it is today, as it would be, and the change.
Json effectOn(List<List<Object?>> lines, [Json over = const {}]) => {
  'whose': 'company',
  'legal_entity_id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
  'jurisdiction_id': kuwait,
  'companies': null,
  'currency': 'KWD',
  'why': null,
  'lines': [
    for (final (at, (key, en, ar)) in const [
      ('sales', 'Sales', 'المبيعات'),
      ('profit', 'Profit before tax', 'الربح قبل الضريبة'),
      ('tax', 'Tax on the profit', 'الضريبة على الربح'),
      ('left', 'Left after tax', 'ما يبقى بعد الضريبة'),
    ].indexed)
      {
        'key': key,
        'label': en,
        'label_ar': ar,
        'before': lines[at][0],
        'after': lines[at][1],
        'change': lines[at][2],
      },
  ],
  'made_of': <Object>[],
  'later': null,
  'taxed_in': kuwait,
  'rates': <Object>[],
  'rules': <Object>[],
  'notes': <Object>[],
  ...over,
};

Json madeOf(String key, String en, String ar, Object amount, String paid, {bool adds = false}) => {
  'key': key,
  'label': en,
  'label_ar': ar,
  'amount': amount,
  'paid': paid,
  'adds': adds,
  'stated_by': 'author',
};

/// A new activity and nothing else, with what it does to the profit.
Json activityWith(Json effect, [Json over = const {}]) => {
  'scenario_type': 'new_activity',
  'headline': {
    'label': 'What would be asked for',
    'label_ar': 'ما الذي يُطلب',
    'figure': null,
    'statement': 'Two duties would follow.',
    'statement_ar': 'يترتب واجبان.',
    'also': <Object>[],
    'beside': <Object>[],
  },
  'employment': <Object>[],
  'risks': <Object>[],
  'sensitivity': <Object>[],
  'outflows': <Object>[],
  'open_questions': <Object>[],
  'effect': {'why': null, 'period': null, 'unknown': <Object>[], 'notes': <Object>[], ...effect},
  ...over,
};

Json outcome([Json over = const {}, Json about = const {}]) => {
  'data': answer(over),
  'meta': {
    'scenario': scenario({'scenario_type': ?over['scenario_type'], ...about}),
    'run': {'id': 31, 'times': 1},
  },
};

Json runOf(int id, String last, {int times = 1, List<Json> rules = const []}) => {
  'id': id,
  'last_ran_at': last,
  'times': times,
  'as_of': '2026-12-20',
  'rule_versions': rules,
};

final runs = {
  'data': [
    runOf(31, '2026-12-21T09:00:00Z'),
    runOf(
      30,
      '2026-12-02T09:00:00Z',
      times: 3,
      rules: [
        {
          'id': 5,
          'rule_key': 'payroll.employer',
          'title': 'Employer contribution',
          'title_ar': 'اشتراك صاحب العمل',
          'pack': 'AE.payroll',
          'pack_version': '2026.01',
        },
      ],
    ),
  ],
  'meta': {'note': 'Only you see when you worked it out.', 'note_ar': 'لا يرى متى حسبته سواك.'},
};

// ─── Side by side ───

Json _line(
  String key,
  String en,
  String ar,
  List<Object> cells, {
  String? group,
  String? whyNot,
  String? whyNotAr,
}) => {
  'key': key,
  'label': en,
  'label_ar': ar,
  'kind': cells.first is num ? 'count' : 'money',
  'cells': cells,
  'group': group,
  'why_not': whyNot,
  'why_not_ar': whyNotAr,
};

final sideBySide = {
  'data': {
    'scenarios': [
      scenario(),
      scenario({
        'id': 8,
        'name': 'In Kuwait instead',
        'places': [places[kuwait]],
      }),
    ],
    'groups': {
      'duties': {'en': 'Duties that would apply', 'ar': 'الواجبات التي تنطبق'},
    },
    'rows': [
      _line(
        'liability',
        'Taxes and contributions this would bring',
        'ما يجلبه من ضرائب واشتراكات',
        [
          supposed('85560.00'),
          supposed('7200.000', {'currency': 'KWD', 'decimals': 3}),
        ],
        whyNot: 'Two currencies are not one figure.',
        whyNotAr: 'العملتان ليستا رقماً واحداً.',
      ),
      _line('cost', 'Researched cost', 'التكلفة المبحوثة', [
        unavailable('not_yet_measured'),
        unavailable('not_yet_measured'),
      ]),
      _line('filing', 'Returns and filings', 'الإقرارات', [2, 0], group: 'duties'),
      _line('employment', 'Employer duties', 'واجبات صاحب العمل', [1, 1], group: 'duties'),
      _line('not_settled', 'Not settled yet', 'لم يُبَتّ فيها', [1, 3]),
    ],
    'note': 'Fewer duties may only mean fewer rules on file.',
    'note_ar': 'قلة الواجبات قد تعني قلة القواعد المسجَّلة فقط.',
  },
};
