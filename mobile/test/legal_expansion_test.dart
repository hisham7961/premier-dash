/// Where to open next, on a handset: the studies, one comparison, a subject read whole, and what a
/// person writes into them.
///
/// What has to hold: a place nobody has reviewed is named and never set beside the others, no row
/// says which place is better, a rule that is silent is not a tax of nought, a cost under other
/// conditions says so, and nothing is converted, added or put in order here. What to find out next
/// names what it rests on, and a correction loses neither what an answer assumes nor its text.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _kuwait = 1, _dubai = 3, _oman = 4;
const _studies = '/legal/expansion-studies';
const _writesStudies = [
  'legal.view',
  'legal.view_financial_exposure',
  'legal.manage_entities',
  'legal.manage_jurisdictions',
];

Json _place(int id, String name, String nameAr, {bool covered = true, String? within}) => {
  'id': id,
  'name': name,
  'name_ar': nameAr,
  'within': within,
  'within_ar': within == null ? null : 'الإمارات العربية المتحدة',
  'is_covered': covered,
};

final _places = [
  _place(_kuwait, 'Kuwait', 'الكويت'),
  _place(_dubai, 'Dubai', 'دبي', within: 'United Arab Emirates'),
  _place(_oman, 'Oman', 'عُمان', covered: false),
];

Json _country(String code, String name, String nameAr) => {
  'code': code,
  'name': name,
  'name_ar': nameAr,
};
final _iraq = _country('IQ', 'Iraq', 'العراق');

Json _study([Json over = const {}]) => {
  'id': 2,
  'title': 'Where to open next',
  'title_ar': 'أين نفتح بملكية 100%',
  'legal_entity_id': null,
  'legal_entity': null,
  'legal_entity_ar': null,
  'is_about_a_prospect': true,
  'revises_id': 1,
  'jurisdiction_ids': [_kuwait, _dubai, _oman],
  'places': _places,
  'reporting_currency': 'KWD',
  'version': 2,
  'profile': {
    'activities': ['medical_supplies_wholesale'],
    'target_markets': ['IQ'],
    'owner_nationalities': ['LB'],
    'intended_ownership_percent': '100',
    'headcount': 9,
    'residence_needed': true,
    'premises_needed': false,
    'warehousing_needed': false,
    'turnover_band': {'low': '120000', 'high': '300000'},
  },
  'named': {
    'activities': [
      {
        'code': 'medical_supplies_wholesale',
        'name': 'Medical supplies',
        'name_ar': 'مستلزمات طبية',
      },
    ],
    'target_markets': [_iraq],
    'owner_nationalities': [_country('LB', 'Lebanon', 'لبنان')],
  },
  'author': 'Owner',
  'recorded_at': '2026-12-22T09:00:00Z',
  ...over,
};

Json _version(int id, int number, {bool isThis = false, List<String> changed = const []}) => {
  'id': id,
  'version': number,
  'is_this': isThis,
  'changed': changed,
  'author': 'Owner',
  'recorded_at': '2026-12-0${number}T09:00:00Z',
};

Json _one([Json over = const {}]) => {
  'data': {
    ..._study(),
    'runnable': true,
    'details': <Json>[],
    'versions': [
      _version(1, 1),
      _version(2, 2, isThis: true, changed: ['jurisdiction_ids', 'headcount']),
    ],
    ...over,
  },
};

const _labels = {
  'risks': ('Potential risks', 'المخاطر المحتملة'),
  'foreign_ownership': ('Foreign ownership', 'الملكية الأجنبية'),
  'formation_cost': ('Formation cost', 'تكلفة التأسيس'),
  'dissolution': ('Dissolution', 'التصفية'),
  'taxes': ('Taxes', 'الضرائب'),
  'reliefs': ('Reliefs and exemptions', 'الإعفاءات والحوافز'),
  'import_export': ('Import and export', 'الاستيراد والتصدير'),
  'banking': ('Banking', 'الخدمات المصرفية'),
};

/// One place's answer on one subject: nothing on file unless told otherwise.
Json _cell(String subject, [Json over = const {}]) => {
  'dimension': subject,
  'label': _labels[subject]!.$1,
  'label_ar': _labels[subject]!.$2,
  'needs_expert_verification': true,
  'unavailable': unavailable('not_yet_measured'),
  ...over,
};

Json _found(String subject, String statement, [Json over = const {}]) => _cell(subject, {
  'statement': statement,
  'statement_ar': 'يجوز تملّك 49% من الشركة.',
  'as_of': '2026-08-24',
  'provenance': 'observed',
  'source_locator': 'Example schedule, page 4',
  'needs_expert_verification': false,
  'unavailable': null,
  ...over,
});

/// A subject with the answers of Kuwait and Dubai. Nobody has reviewed Oman.
Json _row(String subject, String group, String shape, Json kuwait, Json dubai, {String? apart}) => {
  'dimension': subject,
  'group': group,
  'shape': shape,
  'cells': {
    '$_kuwait': kuwait,
    '$_dubai': dubai,
    '$_oman': _cell(subject, {'unavailable': unavailable('no_legal_coverage')}),
  },
  'comparability': {
    'state': apart == null ? 'same_conditions' : 'conditions_differ',
    'note': apart,
    'note_ar': apart == null ? null : 'تصحّ بشروط مختلفة.',
  },
};

Json _under(String zone, String says, String saysAr) => {
  'applicability': {'zone': zone},
  'holds_under': [
    {'key': 'zone', 'label': 'Where', 'label_ar': 'أين', 'says': says, 'says_ar': saysAr},
  ],
};

Json _tax(String key, String label, String labelAr, {String? rate}) => {
  'tax': key,
  'label': label,
  'label_ar': labelAr,
  'state': rate == null ? 'silent' : 'stated',
  'not_settled': <Json>[],
  'lines': [
    if (rate != null)
      {
        'title': 'Example profit rule',
        'title_ar': 'قاعدة أرباح مثال',
        'rate': rate,
        'unit': 'percent',
        'charged_on': {'label': 'the profit', 'label_ar': 'الربح'},
        'depends_on': <Json>[],
      },
  ],
};

Json _topic(String topic, String label, String labelAr, int rules) => {
  'topic': topic,
  'label': label,
  'label_ar': labelAr,
  'rules': rules,
};

Json _column(Json place, {int onSales = 0, bool contributes = true}) => {
  ...place,
  'contributes': contributes,
  'topics': [
    if (contributes) ...[
      _topic('vat', 'Tax on sales', 'ضريبة المبيعات', onSales),
      _topic('privacy', 'Data and privacy', 'البيانات والخصوصية', 0),
    ],
  ],
};

final _formation = _row(
  'formation_cost',
  'cost',
  'money',
  _found('formation_cost', 'A licence and a notary.', {
    // Two parts that do not come to it, so that whatever a page adds up itself is seen.
    'figure': estimate('1450.000'),
    ..._under('mainland', 'On the mainland', 'في البرّ الرئيسي'),
    'breakdown': {
      'total': estimate('1450.000'),
      'items': [
        {
          'label': 'Licence',
          'label_ar': 'رخصة',
          'native_amount': '900.0000',
          'native_currency': 'KWD',
          'native_figure': money('900.000'),
          'as_of': '2026-05-26',
        },
        {
          'label': 'Notary',
          'label_ar': 'كاتب عدل',
          'native_amount': '125.5000',
          'native_currency': 'KWD',
          'native_figure': money('125.500'),
          'as_of': '2026-08-24',
        },
      ],
      'unpriceable': <Json>[],
    },
  }),
  _found('formation_cost', 'A free-zone package.', {
    'figure': estimate('1171.314'),
    'native_figure': money('14000.00', {'currency': 'AED', 'decimals': 2}),
    ..._under('free_zone', 'In a free zone', 'في منطقة حرة'),
  }),
  apart: 'These hold under different conditions.',
);

Json _comparison([Json over = const {}]) => {
  'data': {
    'study_id': 2,
    'reporting_currency': 'KWD',
    'converted_with': 'First Trading',
    'rules_as_of': '2026-12-22',
    'jurisdictions': [
      _column(_places[0], onSales: 2),
      _column(_places[1]),
      _column(_places[2], contributes: false),
    ],
    'dimensions': [
      _formation,
      _row(
        'dissolution',
        'cost',
        'money',
        _cell('dissolution'),
        _found('dissolution', 'Closing through an agent.', {
          'figure': unavailable('missing_exchange_rate', 'A long generic sentence.'),
          'native_figure': money('1900.00', {'currency': 'GBP', 'decimals': 2}),
          'needs_expert_verification': true,
        }),
      ),
      _row(
        'foreign_ownership',
        'eligibility',
        'permission',
        _found('foreign_ownership', 'Up to 49% without a licence for more.', {
          'outcome': 'capped',
          'cap_percent': '49.0000',
          'for_this_study': {
            'outcome': 'capped',
            'reason': 'The intended 100% is above the 49% limit.',
            'reason_ar': 'نسبة 100% تتجاوز حدّ 49%.',
          },
        }),
        _found('foreign_ownership', 'It depends on the authority.', {
          'outcome': 'unknown',
          'for_this_study': {
            'outcome': 'unknown',
            'reason': 'The general position is not known.',
            'reason_ar': 'الوضع العام غير معروف.',
          },
        }),
      ),
      _row(
        'taxes',
        'tax',
        'percentage',
        _cell('taxes', {
          'unavailable': null,
          'rules': {
            'groups': [
              _tax('corporate_tax', 'Tax on profits', 'ضريبة الأرباح', rate: '9'),
              _tax('excise', 'Excise', 'الضريبة الانتقائية'),
            ],
          },
        }),
        _cell('taxes', {
          'rules': {
            'groups': [_tax('corporate_tax', 'Tax on profits', 'ضريبة الأرباح')],
          },
        }),
      ),
      _row(
        'reliefs',
        'tax',
        'requirement',
        _cell('reliefs', {
          'rules': {'groups': <Json>[]},
        }),
        _cell('reliefs', {
          'rules': {'groups': <Json>[]},
        }),
      ),
      _row(
        'import_export',
        'trade',
        'requirement',
        _found('import_export', 'Importers register first.', {
          'for_these_markets': {
            'requirements': [
              {
                'statement': 'A certificate of origin.',
                'statement_ar': 'شهادة منشأ.',
                'triggered_by_named': [_iraq],
                'applies_to_all_markets': false,
              },
            ],
            'set_aside': 1,
            'set_aside_named': [_country('IR', 'Iran', 'إيران')],
          },
        }),
        _cell('import_export'),
      ),
      _row('banking', 'operations', 'requirement', _cell('banking'), _cell('banking')),
    ],
    'notice': 'This is not advice and guarantees nothing.',
    'notice_ar': 'هذه ليست استشارة ولا تضمن شيئاً.',
    ...over,
  },
};

/// The text a finding was read in, waiting for somebody to accept it.
Json _law([Json over = const {}]) => {
  'source_version_id': 31,
  'name': 'Example company law',
  'name_ar': 'قانون الشركات (مثال)',
  'version': '2025',
  'document': null,
  'article': 'Article 9',
  'published_on': null,
  'read_on': null,
  'to': '/legal/sources/12',
  'is_accepted': false,
  'standing': {'code': 'draft', 'en': 'Waiting to be accepted', 'ar': 'بانتظار الاعتماد'},
  ...over,
};

/// What follows for each place, as the server words it. Dubai has nothing left open, and nobody has
/// reviewed Oman.
Json _next([Json over = const {}]) => {
  'data': {
    'state': 'not_about_an_entity',
    'reason': 'Nothing on file.',
    'reason_ar': 'لا شيء على الملف.',
    'recommendations': <Json>[],
    'about_the_places': {
      'rules_as_of': '2026-12-22',
      'together': <Json>[],
      'places': [
        {
          'id': _kuwait,
          'name': 'Kuwait',
          'name_ar': 'الكويت',
          'remarks': [
            {
              'key': 'ask_how_to_hold_the_share',
              'subjects': ['foreign_ownership'],
              'statement':
                  'The owners want to hold 100%, and what is on file for Kuwait stops at 49%.',
              'statement_ar': 'يريد المُلّاك امتلاك 100%، والمسجَّل عن الكويت يقف عند 49%.',
              'rests_on': [
                {
                  'kind': 'asked',
                  'field': 'intended_ownership_percent',
                  'label': 'Share they want to hold',
                  'label_ar': 'النسبة التي يريدون امتلاكها',
                  'says': '100%',
                  'says_ar': '100%',
                },
                {
                  'kind': 'finding',
                  'jurisdiction_id': _kuwait,
                  'place': null,
                  'place_ar': null,
                  'dimension': 'foreign_ownership',
                  'label': 'Foreign ownership',
                  'label_ar': 'الملكية الأجنبية',
                  'says': 'Up to 49% without a licence for more.',
                  'says_ar': 'يجوز تملّك 49% من الشركة.',
                  'read_on': '2026-08-24',
                  'read_in': 'Example schedule, page 4',
                  'provenance': 'observed',
                  'is_checked': false,
                  'source': _law(),
                },
                {
                  'kind': 'rule',
                  'rule_version_id': 5,
                  'title': 'Example ownership rule',
                  'title_ar': 'قاعدة ملكية (مثال)',
                  'version': '2026.1',
                  'effective_from': '2026-01-01',
                  'texts': [
                    _law({'standing': null, 'is_accepted': null}),
                  ],
                },
              ],
            },
          ],
        },
        {'id': _dubai, 'name': 'Dubai', 'name_ar': 'دبي', 'remarks': <Json>[]},
        {
          'id': _oman,
          'name': 'Oman',
          'name_ar': 'عُمان',
          'remarks': [
            {
              'key': 'have_the_rules_reviewed',
              'subjects': <String>[],
              'statement': 'Nobody has reviewed what is on file for Oman.',
              'statement_ar': 'لم يراجع أحد المسجَّل عن عُمان.',
              'rests_on': [
                {
                  'kind': 'place',
                  'jurisdiction_id': _oman,
                  'name': 'Oman',
                  'name_ar': 'عُمان',
                  'is_covered': false,
                },
              ],
            },
          ],
        },
      ],
    },
    ...over,
  },
  'meta': {
    'places_note': 'Each of these follows from what is on file about the place.',
    'places_note_ar': 'كل بند هنا مبنيّ على المسجَّل عن المكان.',
  },
};

/// What a study may ask about, and what can be written down about a place.
final _choices = {
  '/legal/expansion-choices': {
    'data': {
      'activities': [
        {
          'value': 'medical_supplies_wholesale',
          'label': 'Medical supplies',
          'label_ar': 'مستلزمات طبية',
        },
      ],
      'countries': [
        for (final (code, name, nameAr) in const [
          ('IQ', 'Iraq', 'العراق'),
          ('LB', 'Lebanon', 'لبنان'),
        ])
          {'value': code, 'label': name, 'label_ar': nameAr},
      ],
      'places': _places,
      'currencies': ['AED', 'KWD'],
    },
  },
  '/legal/expansion-dimensions': {
    'data': {
      for (final (key, shape, group) in const [
        ('foreign_ownership', 'permission', 'eligibility'),
        ('formation_cost', 'money', 'cost'),
        ('taxes', 'percentage', 'tax'),
        ('banking', 'requirement', 'operations'),
      ])
        key: {'shape': shape, 'group': group, 'en': _labels[key]!.$1, 'ar': _labels[key]!.$2},
    },
  },
};

final _answers = <String, Object>{
  _studies: {
    'data': [
      _study(),
      _study({
        'id': 3,
        'title': 'The Levant company',
        'title_ar': 'شركة بلاد الشام',
        'legal_entity_id': 1,
        'legal_entity': 'First Trading Company W.L.L.',
        'legal_entity_ar': 'شركة الأولى للتجارة ذ.م.م',
        'is_about_a_prospect': false,
        'places': [_places[2]],
        'version': 1,
      }),
    ],
  },
  '$_studies/2': _one(),
  '$_studies/2/comparison': _comparison(),
  '$_studies/2/recommendations': _next(),
  ..._choices,
};

Future<LegalScreen> _list(
  WidgetTester tester, {
  Map<String, Object> more = const {},
  List<String> permissions = _writesStudies,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.expansion,
  answers: {..._answers, ...more},
  permissions: permissions,
  locale: locale,
  textScale: textScale,
  brightness: brightness,
);

/// Opens the one study by pressing it, and then one of its subjects.
Future<LegalScreen> _opened(
  WidgetTester tester, {
  String? subject,
  Map<String, Object> more = const {},
  List<String> permissions = _writesStudies,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) async {
  final page = await _list(
    tester,
    more: more,
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    brightness: brightness,
  );
  await page.tap(locale == 'ar' ? 'أين نفتح بملكية 100%' : 'Where to open next');
  if (subject != null) {
    final (en, ar) = _labels[subject]!;
    await page.tap(locale == 'ar' ? ar : en);
  }

  return page;
}

Object? _sent(LegalScreen page) => page.asked.lastWhere((one) => one.method != 'GET').body;

void main() {
  // ─── The studies ───

  testWidgets('each study says what it is about and which places nobody has reviewed', (
    tester,
  ) async {
    final page = await _list(tester);

    expect(
      page.reads([
        'Where to open next',
        'A company not yet formed',
        'Kuwait',
        'Dubai',
        'Oman',
        'one has no reviewed rules',
      ]),
      isTrue,
    );
    expect(page.says('Version 2'), isTrue);
    expect(
      page.reads([
        'The Levant company',
        'First Trading Company W.L.L.',
        'Oman',
        'No place here has reviewed rules on file',
      ]),
      isTrue,
    );
    // What can be compared at all leads, and the place both of them wait for stands beside it.
    expect(page.reads(['Places compared', '2 of 3', 'places with reviewed rules']), isTrue);
    expect(
      page.reads([
        'No reviewed rules yet',
        'Oman',
        '2 studies wait for them: Where to open next and The Levant company',
        'Open the place',
      ]),
      isTrue,
    );
  });

  testWidgets('a place chosen in the list stays chosen in the study, and is let go in either', (
    tester,
  ) async {
    final page = await _list(tester);
    // Once as a study of its own, and once among those that wait for Oman.
    expect(page.times('The Levant company'), 2);
    await page.tap('Every place');
    await page.tap('Dubai (United Arab Emirates)');
    expect(page.times('The Levant company'), 1);

    await page.tap('Where to open next');
    expect(page.says('In a free zone'), isTrue);
    expect(page.says('On the mainland'), isFalse);
    // One place's answer is set against nobody's.
    expect(page.says('These hold under different conditions.'), isFalse);

    await page.tap('Dubai', first: true);
    await page.tap('Every place');
    expect(page.says('On the mainland'), isTrue);
  });

  testWidgets('a line of the drawing narrows the studies, and lets go of them again', (
    tester,
  ) async {
    final page = await _list(tester);
    final line = find.bySemanticsLabel('Dubai: 1 study, Reviewed rules on file');

    await tester.tap(line);
    await tester.pumpAndSettle();
    expect(page.times('The Levant company'), 1);

    await tester.tap(line);
    await tester.pumpAndSettle();
    expect(page.times('The Levant company'), 2);
  });

  testWidgets('who may not review a place is not sent to it from here', (tester) async {
    final page = await _list(tester, permissions: const ['legal.view']);

    expect(page.says('No reviewed rules yet'), isTrue);
    expect(page.says('Open the place'), isFalse);
  });

  testWidgets('a new study is sent as the question it asks and nothing else, and then opened', (
    tester,
  ) async {
    final page = await _list(
      tester,
      more: {
        'POST $_studies': (201, {'data': _study()}),
      },
    );
    await page.tap('Start a study');
    await page.enter('Name of the study, in English', 'Where to open next');
    await page.enter('Name of the study, in Arabic', 'أين نفتح بملكية 100%');
    await page.tap('Places to compare');
    // A place nobody reviewed is offered like any other, and said to be that.
    expect(page.says('No reviewed rules on file'), isTrue);
    await page.tap('Dubai (United Arab Emirates)');
    await page.tap('Kuwait');
    await page.tap('Apply');
    await page.tap('What the company would do');
    await page.tap('Medical supplies');
    await page.tap('Apply');
    await page.tap('Nationalities of the owners');
    await page.tap('Lebanon');
    await page.tap('Apply');
    await page.enter('Share they want to hold', '١٠٠');
    await page.tap('Compare costs in');
    await page.tap('KWD');
    await page.enter('Lowest turnover expected a year', '120,000');
    await page.enter('Highest turnover expected a year', '300,000');
    await page.tap('What it needs there');
    await page.tap('Residence');
    await page.tap('Apply');
    await page.tap('Save the study');

    final body = _sent(page)! as Map<String, dynamic>;
    expect(body.remove('jurisdiction_ids'), unorderedEquals([_kuwait, _dubai]));
    expect(body, {
      'title': 'Where to open next',
      'title_ar': 'أين نفتح بملكية 100%',
      'reporting_currency': 'KWD',
      'legal_entity_id': null,
      'profile': {
        'activities': ['medical_supplies_wholesale'],
        'owner_nationalities': ['LB'],
        'target_markets': <String>[],
        'intended_ownership_percent': '100',
        'headcount': null,
        'residence_needed': true,
        'premises_needed': false,
        'warehousing_needed': false,
        'turnover_band': {'low': '120000', 'high': '300000'},
      },
    });
    expect(
      page.says('Reviewed rules are on file for 2 places of 3'),
      isTrue,
      reason: 'the new study is not opened',
    );
  });

  testWidgets('a form whose choices cannot be fetched says so and does not stay silent', (
    tester,
  ) async {
    final page = await _list(tester, more: {'/legal/expansion-choices': 500});
    await page.tap('Start a study');

    expect(page.says('This could not be done. Try again in a moment.'), isTrue);
  });

  testWidgets('a reader who may not write is offered no form that would be refused', (
    tester,
  ) async {
    final page = await _opened(
      tester,
      subject: 'foreign_ownership',
      permissions: const ['legal.view'],
    );
    expect(page.says('It depends on the authority.'), isTrue);

    for (final act in [
      'Start a study',
      'Change the question',
      'Record what was found',
      'Correct this',
    ]) {
      expect(page.says(act), isFalse, reason: act);
    }
  });

  // ─── One study ───

  testWidgets('a place nobody has reviewed is named as that and never set beside the others', (
    tester,
  ) async {
    final page = await _opened(tester);

    expect(page.says('Reviewed rules are on file for 2 places of 3'), isTrue);
    expect(
      page.says(
        'Nothing is said about Oman. Nobody has reviewed the rules there, which makes them neither '
        'better nor worse than the others.',
      ),
      isTrue,
    );
    // What to do next names it once more: to have it reviewed.
    expect(
      page.lines
          .takeWhile((line) => line != 'What to find out or do next')
          .where((line) => line.contains('Oman')),
      hasLength(1),
      reason: 'an unreviewed place has an answer',
    );
    expect(page.says('No reviewed rules on file'), isFalse);
  });

  testWidgets('what decides whether it can be done comes before what it costs', (tester) async {
    final page = await _opened(tester);

    expect(page.lines.indexOf('Foreign ownership'), lessThan(page.lines.indexOf('Formation cost')));
    expect(
      page.reads(['Kuwait', 'Dubai', 'Answered']),
      isTrue,
      reason: 'the places stand over their answers',
    );
    expect(page.reads(['Foreign ownership', 'Above the limit', 'Not known']), isTrue);
    expect(page.says('This is not advice and guarantees nothing.'), isTrue);
    expect(
      page.lines.where((line) => RegExp('cheap|better place|recommend').hasMatch(line)),
      isEmpty,
    );
  });

  testWidgets('answers beside each other say what they cannot be read without', (tester) async {
    final page = await _opened(
      tester,
      more: {
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            _row(
              'foreign_ownership',
              'eligibility',
              'permission',
              _found('foreign_ownership', 'Up to 49%.', {
                'outcome': 'capped',
                'for_this_study': {'outcome': 'capped'},
              }),
              _found('foreign_ownership', 'All of it.', {
                'outcome': 'permitted',
                'for_this_study': {'outcome': 'permitted'},
                'needs_expert_verification': true,
                ..._under('free_zone', 'In a free zone', 'في منطقة حرة'),
              }),
              apart: 'These hold under different conditions.',
            ),
          ],
        }),
      },
    );

    expect(
      page.reads([
        'Foreign ownership',
        'Above the limit',
        'Within the rules',
        'These hold under different conditions.',
      ]),
      isTrue,
    );
    expect(page.says('in a free zone, not checked by an expert'), isTrue);

    // One place's answer is set against nobody's.
    await page.tap('Every place');
    await page.tap('Dubai');
    expect(page.says('These hold under different conditions.'), isFalse);
  });

  testWidgets('what the rules say of each form of company stands beside the answers', (
    tester,
  ) async {
    Json form(String name, String says) => {
      'name': name,
      'name_ar': name,
      'answer': {'code': 'fits', 'en': says, 'ar': says},
    };
    final page = await _opened(
      tester,
      more: {
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            _row(
              'foreign_ownership',
              'eligibility',
              'permission',
              _found('foreign_ownership', 'Up to 49%.', {
                'outcome': 'capped',
                'for_this_study': {'outcome': 'capped'},
                'by_form': {
                  'forms': [form('Example W.L.L.', 'The share you intend is above the limit.')],
                  'unsettled': <Json>[],
                },
              }),
              // Nobody has answered for the place, and its rules answer for two forms.
              _cell('foreign_ownership', {
                'for_this_study': {'outcome': 'unknown'},
                'by_form': {
                  'forms': [form('Example FZ', 'The share you intend is within the limit.')],
                  'unsettled': [
                    {'title': 'Example rule on branches', 'title_ar': 'قاعدة'},
                  ],
                },
              }),
            ),
          ],
        }),
      },
    );

    expect(page.reads(['Foreign ownership', 'Above the limit', 'By form of company']), isTrue);
    expect(page.says('Kuwait, Example W.L.L.: The share you intend is above the limit.'), isTrue);
    expect(page.says('Dubai, Example FZ: The share you intend is within the limit.'), isTrue);
    expect(page.says('Example rule on branches'), isTrue);
  });

  testWidgets('a comparison that cannot be read leaves the study and its question', (tester) async {
    final page = await _opened(tester, more: {'$_studies/2/comparison': 500});

    expect(page.says('Reviewed rules are on file for'), isTrue);
    expect(page.says('Try again'), isTrue);
    await page.tap('Change the question');
    expect(page.says('Save'), isTrue);
  });

  testWidgets('costs under different conditions are not set against each other', (tester) async {
    final page = await _opened(tester);

    expect(
      page.reads([
        'Formation cost',
        'These hold under different conditions.',
        'Kuwait',
        '1,450.000',
        'Estimate',
        'On the mainland',
        'Dubai',
        '1,171.314',
        'Estimate',
        'In a free zone',
      ]),
      isTrue,
    );
    expect(
      page.says('converted at the exchange rates of First Trading, each on the day it was read'),
      isTrue,
    );
  });

  testWidgets(
    'a rule that is silent is not a tax of nought, and what nobody looked up is said once',
    (tester) async {
      final page = await _opened(tester);

      expect(
        page.reads(['Tax on profits', 'Kuwait', '9% on the profit', 'Dubai', 'Says nothing']),
        isTrue,
      );
      // A nought of its own, and not the end of 100%.
      expect(page.lines.where((line) => RegExp(r'(?<!\d)0%').hasMatch(line)), isEmpty);
      expect(
        page.says(
          'Nobody has looked these up for any of the places: Banking. That does not mean there is no '
          'requirement.',
        ),
        isTrue,
      );
      expect(
        page.says(
          'say nothing here about: Reliefs and exemptions. Whether the law does is not known.',
        ),
        isTrue,
      );

      await page.tap('What the rules on file cover');
      expect(page.reads(['Tax on sales', 'Kuwait', '2 rules', 'Dubai', 'Says nothing']), isTrue);
      expect(page.says('None of these places has an approved rule on: Data and privacy.'), isTrue);
    },
  );

  testWidgets('an older version says so, and only the latest can be changed', (tester) async {
    final page = await _opened(
      tester,
      more: {
        '$_studies/2': _one({
          'versions': [
            _version(1, 1),
            _version(2, 2, isThis: true),
            _version(5, 3, changed: ['title']),
          ],
        }),
      },
    );

    expect(page.says('This is version 2. The question has changed since.'), isTrue);
    expect(page.says('Open the latest version'), isTrue);
    expect(page.says('Change the question'), isFalse);
  });

  testWidgets('changing the question saves a new version that keeps what was not touched', (
    tester,
  ) async {
    final page = await _opened(
      tester,
      more: {
        'POST $_studies': (
          201,
          {
            'data': _study({'id': 8}),
          },
        ),
        '$_studies/8': _one({'id': 8, 'title': 'The question as it is now'}),
        '$_studies/8/comparison': _comparison(),
        '$_studies/8/recommendations': _next(),
      },
    );
    await page.tap('Change the question');
    await page.enter('Employees expected', '20');
    await page.tap('Save as a new version');

    final body = _sent(page)! as Map<String, dynamic>;
    final profile = body['profile'] as Map<String, dynamic>;
    expect(body['revises_id'], 2);
    expect(body['title'], 'Where to open next');
    expect(body['jurisdiction_ids'], [_kuwait, _dubai, _oman]);
    expect(profile['headcount'], '20');
    expect(profile['residence_needed'], isTrue);
    expect(profile['turnover_band'], {'low': '120000', 'high': '300000'});
    expect(page.says('The question as it is now'), isTrue);

    // The question it took the place of is among the versions, and not behind the back button.
    await tester.pageBack();
    await page.settle();
    expect(page.says('Studies'), isTrue);
  });

  testWidgets('a study about a company on file says what that file has on it', (tester) async {
    final page = await _opened(
      tester,
      more: {
        '$_studies/2': _one({
          'is_about_a_prospect': false,
          'legal_entity_id': 1,
          'legal_entity': 'First Trading Company W.L.L.',
        }),
        '$_studies/2/recommendations': _next({
          'state': 'derived',
          'recommendations': [
            {
              'key': 'registrations',
              'statement': 'The company is already registered for tax in Kuwait.',
              'statement_ar': 'الشركة مسجَّلة ضريبياً في الكويت.',
              'rests_on': [
                {
                  'legal_entity_fact_id': 8,
                  'fact_key': 'tax_classification',
                  'provenance': 'asserted',
                  'is_sensitive': false,
                },
              ],
            },
          ],
        }),
      },
    );

    expect(page.says('The company is already registered for tax in Kuwait.'), isTrue);

    // Which fact it rests on and how that is known, and never what the fact holds. The company's
    // file stands under the places.
    await page.tap('What this rests on');
    expect(page.reads(['Company file', 'Tax classification', 'Told to us']), isTrue);
  });

  testWidgets('a company not yet formed is told what to find out about each place, and on what', (
    tester,
  ) async {
    final page = await _opened(tester, more: {'/legal/sources/12': 404});

    expect(
      page.reads([
        'What to find out first',
        'Kuwait',
        'The owners want to hold 100%, and what is on file for Kuwait stops at 49%.',
        'What this rests on',
        'Record what was found',
      ]),
      isTrue,
    );
    expect(page.times('The owners want to hold 100%'), 1);
    expect(
      page.reads([
        'What to find out or do next',
        'Each of these follows from what is on file about the place.',
        // Nothing left open is not a place approved of.
        'Dubai',
        'That does not mean the company would be allowed or safe there.',
        'Record what was found about Dubai',
        'Oman',
        'Nobody has reviewed what is on file for Oman.',
        'What this rests on',
      ]),
      isTrue,
    );
    expect(page.says('Record what was found about Oman'), isFalse);
    expect(page.says('From the company\'s own file'), isFalse);

    final first = find.text('What this rests on').first;
    await tester.ensureVisible(first);
    await tester.tap(first);
    await page.settle();
    expect(
      page.reads([
        'This study',
        'Share they want to hold',
        '100%',
        'Found',
        'Foreign ownership: Up to 49% without a licence for more.',
        'Read on 24 Aug 2026 in Example schedule, page 4',
        'Not checked by an expert',
        'Example company law, 2025, Article 9',
        'Waiting to be accepted',
        'Approved rule',
        'Example ownership rule',
        'Version 2026.1, in force since 1 Jan 2026',
        'Example company law, 2025, Article 9',
      ]),
      isTrue,
    );

    await page.tap('Example company law, 2025, Article 9');
    expect(page.asked.last.path, '/legal/sources/12', reason: 'the text is not opened');
  });

  testWidgets('where one place is read alone, so is what follows for it', (tester) async {
    final page = await _list(tester);
    await page.tap('Every place');
    await page.tap('Dubai (United Arab Emirates)');
    await page.tap('Where to open next');

    expect(page.says('What is on file leaves nothing open here'), isTrue);
    expect(page.says('The owners want to hold 100%'), isFalse);
    expect(page.says('Nobody has reviewed what is on file for Oman.'), isFalse);
  });

  // ─── One subject, whole ───

  testWidgets('an answer says why, what it rests on and where it was read', (tester) async {
    final page = await _opened(tester, subject: 'foreign_ownership');

    expect(
      page.reads(['Kuwait', 'Above the limit', 'The intended 100% is above the 49% limit.']),
      isTrue,
    );
    expect(
      page.reads(['What was found', 'Kuwait', 'Up to 49% without a licence for more.', 'Read in']),
      isTrue,
    );
    expect(page.says('Example schedule, page 4'), isTrue);
    expect(page.says('24 Aug 2026'), isTrue);
    // Where the place itself gives no answer, what was found stands and not a sentence about it.
    expect(page.reads(['Not known', 'It depends on the authority.']), isTrue);
  });

  testWidgets('a converted cost says what was quoted, and its parts are not added up here', (
    tester,
  ) async {
    final page = await _opened(tester, subject: 'formation_cost');

    expect(page.reads(['1,171.314', 'Estimate', 'Quoted as', '14,000.00']), isTrue);
    expect(page.reads(['Licence', '900.000', 'Read on 26 May 2026']), isTrue);
    expect(page.says('1,025.500'), isFalse);
  });

  testWidgets('a cost no rate converts is shown as it was quoted, with the reason', (tester) async {
    final page = await _opened(tester, subject: 'dissolution');

    expect(
      page.reads([
        '1,900.00',
        'No exchange rate is on file for 24 Aug 2026, so it is shown as quoted.',
        'Not checked by an expert',
      ]),
      isTrue,
    );
    expect(page.reads(['What was found', 'Dubai', 'Closing through an agent.']), isTrue);
    // A place nobody looked into is named with the reason, and handed over to whoever may write it down.
    expect(page.reads(['Kuwait', 'Nobody has looked this up']), isTrue);
    expect(page.reads(['What to find out first', 'Kuwait', 'Record what was found']), isTrue);
    expect(page.says('A long generic sentence.'), isFalse);
  });

  testWidgets('a requirement names the market that calls for it, and those set aside are counted', (
    tester,
  ) async {
    final page = await _opened(tester, subject: 'import_export');

    expect(page.reads(['A certificate of origin.', 'For Iraq']), isTrue);
    expect(
      page.says('One more requirement concerns markets this study does not name: Iran.'),
      isTrue,
    );
  });

  testWidgets('the way out is told step by step and in days, and a risk with how bad it is', (
    tester,
  ) async {
    final comparison = _comparison()['data'] as Map<String, dynamic>;
    final subjects = comparison['dimensions'] as List<dynamic>;
    final page = await _opened(
      tester,
      subject: 'dissolution',
      more: {
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            for (final one in subjects)
              if ((one as Map<String, dynamic>)['dimension'] != 'dissolution')
                one
              else
                _row(
                  'dissolution',
                  'cost',
                  'money',
                  _found('dissolution', 'The register strikes it off.', {
                    'steps': [
                      {
                        'label': 'Appoint a liquidator',
                        'label_ar': 'تعيين مصفٍّ',
                        'days': 10,
                        'as_of': '2026-08-24',
                        'cost': money('350.000'),
                      },
                      {
                        'label': 'Notice to the creditors',
                        'label_ar': 'إخطار الدائنين',
                        'days': null,
                        'as_of': '2026-08-24',
                        'cost': unavailable('not_yet_measured'),
                      },
                    ],
                    'breakdown': {'total': unavailable('not_yet_measured'), 'items': <Json>[]},
                    'risks': [
                      {
                        'severity': 'critical',
                        'category_label': 'Licensing',
                        'category_label_ar': 'الترخيص',
                        'statement': 'Selling before the permit.',
                        'statement_ar': 'البيع قبل التصريح.',
                        'source_locator': 'Example guide, page 43',
                      },
                    ],
                  }),
                  _cell('dissolution'),
                ),
          ],
        }),
      },
    );

    expect(page.reads(['1', 'Appoint a liquidator', '350.000']), isTrue);
    expect(page.says('10 days, read on 24 Aug 2026'), isTrue);
    expect(page.reads(['2', 'Notice to the creditors', 'Cost not known']), isTrue);
    expect(page.reads(['Critical', 'Licensing', 'Selling before the permit.']), isTrue);
    expect(page.says('Example guide, page 43'), isTrue);
  });

  testWidgets('a risk says where it holds', (tester) async {
    final page = await _opened(
      tester,
      subject: 'risks',
      more: {
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            _row(
              'risks',
              'risk',
              'risk_list',
              _cell('risks'),
              _found('risks', 'Selling before the permit.', {
                ..._under('free_zone', 'In a free zone', 'في منطقة حرة'),
                'risks': [
                  {
                    'severity': 'critical',
                    'category_label': 'Licensing',
                    'category_label_ar': 'الترخيص',
                    'statement': 'Selling before the permit.',
                    'statement_ar': 'البيع قبل التصريح.',
                  },
                ],
              }),
            ),
          ],
        }),
      },
    );

    expect(page.reads(['Dubai', 'Critical', 'In a free zone']), isTrue);
  });

  // ─── What was found ───

  testWidgets('what was found is written down with the day and where it was read', (tester) async {
    const path = '/legal/jurisdictions/$_dubai/research/formation_cost';
    final page = await _opened(tester, more: {'PUT $path': <String, dynamic>{}});
    await page.tap('Record what was found');
    await page.tap('Place');
    await page.tap('Dubai');
    await page.tap('Subject');
    // A tax is the rules' to state and nobody's to type: the one on the page behind is the only one.
    expect(page.lines.where((line) => line == 'Taxes'), hasLength(1));
    await page.tap('Formation cost');
    await page.enter('What was found, in English', 'A free-zone package.');
    await page.enter('What was found, in Arabic', 'باقة منطقة حرة.');
    await page.tap('How the cost is known');
    await page.tap('From one amount to another');
    await page.enter('From', '14,000');
    await page.enter('To', '22,000');
    await page.tap('KWD');
    await page.tap('AED');
    await page.tap('Where in the country it holds');
    await page.tap('In a free zone');
    await page.enter('Where it was read', 'Example schedule, page 4');
    await page.tap('How it is known');
    await page.tap('Read in the source itself');
    final before = page.asked.length;
    await page.tap('Save');

    final body = _sent(page)! as Map<String, dynamic>;
    expect(body.remove('as_of'), matches(r'^\d{4}-\d\d-\d\d$'));
    expect(body, {
      'statement': 'A free-zone package.',
      'statement_ar': 'باقة منطقة حرة.',
      'amount_low': '14000',
      'amount_high': '22000',
      'currency': 'AED',
      'zone': 'free_zone',
      'source_locator': 'Example schedule, page 4',
      'provenance': 'observed',
      'needs_expert_verification': true,
    });
    expect(
      page.asked.skip(before).map((one) => one.path),
      contains('$_studies/2/comparison'),
      reason: 'the page goes on showing what was there before',
    );
  });

  testWidgets('a finding can say what it assumes and which official text it was read in', (
    tester,
  ) async {
    const path = '/legal/jurisdictions/$_dubai/research/banking';
    final page = await _opened(
      tester,
      more: {
        'PUT $path': <String, dynamic>{},
        '/legal/choices/accepted-texts': {
          'data': [
            {
              'id': 44,
              'name': 'Example banking circular',
              'name_ar': 'تعميم مصرفي (مثال)',
              'version_label': '2026',
              'country_code': 'AE',
              'effective_from': null,
            },
          ],
          'meta': {'has_more': false},
        },
      },
    );
    await page.tap('Record what was found about Dubai');
    await page.tap('Subject');
    await page.tap('Banking');
    await page.enter('What was found, in English', 'A resident manager is asked for.');
    await page.enter('What was found, in Arabic', 'يُطلب مدير مقيم.');
    await page.tap('What can be added later');
    await page.tap('Add an assumption');
    await page.enter('It assumes that, in English', 'One owner.');
    await page.enter('It assumes that, in Arabic', 'مالك واحد.');
    await page.tap('Add');
    await page.enter('Where it was read', 'Page 2');
    await page.tap('Official text it was read in');
    await page.tap('Example banking circular');
    await page.tap('How it is known');
    await page.tap('Read in the source itself');
    await page.tap('Save');

    final put = page.asked.lastWhere((one) => one.method == 'PUT');
    final body = put.body! as Map<String, dynamic>;
    expect(put.path, path, reason: 'the place it was begun from is not the one it is kept for');
    expect(body['assumptions'], [
      {'en': 'One owner.', 'ar': 'مالك واحد.'},
    ]);
    expect(body['legal_source_version_id'], 44);
  });

  // The server keeps an answer whole as it is sent, so correcting one word used to erase both.
  testWidgets('a correction keeps what the answer assumes and the text it was read in', (
    tester,
  ) async {
    const path = '/legal/jurisdictions/$_kuwait/research/foreign_ownership';
    final page = await _opened(
      tester,
      subject: 'foreign_ownership',
      more: {
        'PUT $path': <String, dynamic>{},
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            _row(
              'foreign_ownership',
              'eligibility',
              'permission',
              _found('foreign_ownership', 'Up to 49% without a licence for more.', {
                'outcome': 'capped',
                'cap_percent': '49.0000',
                'for_this_study': {
                  'outcome': 'capped',
                  'reason': 'The intended 100% is above the 49% limit.',
                  'reason_ar': 'نسبة 100% تتجاوز حدّ 49%.',
                },
                'assumptions': [
                  {'en': 'No licence for more.', 'ar': 'دون ترخيص إضافي.'},
                ],
                'legal_source_version_id': 31,
                'source': _law(),
              }),
              _cell('foreign_ownership'),
            ),
          ],
        }),
      },
    );
    expect(
      page.reads(['Assumes: No licence for more.', 'Read in: Example schedule, page 4']),
      isTrue,
    );
    expect(
      page.reads([
        'Official text',
        'Example company law, 2025, Article 9',
        'Waiting to be accepted',
      ]),
      isTrue,
    );

    await page.tap('Correct this');
    await page.enter('What was found, in English', 'Up to 49%.');
    await page.tap('Save');

    final body = _sent(page)! as Map<String, dynamic>;
    expect(body['statement'], 'Up to 49%.');
    expect(body['assumptions'], [
      {'en': 'No licence for more.', 'ar': 'دون ترخيص إضافي.'},
    ]);
    expect(body['legal_source_version_id'], 31);
  });

  testWidgets('correcting a cost starts from what is on file, part by part', (tester) async {
    const path = '/legal/jurisdictions/$_kuwait/research/formation_cost';
    final page = await _opened(
      tester,
      subject: 'formation_cost',
      more: {'PUT $path': <String, dynamic>{}},
    );
    // Both places have one; the last is Dubai's.
    final correct = find.text('Correct this');
    expect(correct, findsNWidgets(2));
    await tester.tap(correct.first);
    await page.settle();
    expect(page.says('Formation cost, Kuwait.'), isTrue);

    await page.tap('Notary');
    await page.enter('Amount', '140');
    // The sheet of the part, and not the one under it.
    await page.tap('Save');
    await page.tap('Save');

    final body = _sent(page)! as Map<String, dynamic>;
    expect(body['items'], [
      {
        'label': 'Licence',
        'label_ar': 'رخصة',
        'as_of': '2026-05-26',
        'amount': '900',
        'currency': 'KWD',
      },
      {
        'label': 'Notary',
        'label_ar': 'كاتب عدل',
        'as_of': '2026-08-24',
        'amount': '140',
        'currency': 'KWD',
      },
    ]);
    expect(body['zone'], 'mainland');
    expect(body['needs_expert_verification'], isFalse);
    expect(body.containsKey('currency'), isFalse);
  });

  testWidgets('a cost this reader may not see is withheld once and is not theirs to rewrite', (
    tester,
  ) async {
    final hidden = {
      'figure': unavailable('not_permitted'),
      'unavailable': unavailable('not_permitted'),
      'native_figure': null,
      'breakdown': null,
    };
    final cells = _formation['cells'] as Map<String, dynamic>;
    final page = await _opened(
      tester,
      permissions: const ['legal.view', 'legal.manage_jurisdictions'],
      more: {
        '$_studies/2/comparison': _comparison({
          'dimensions': [
            {
              ..._formation,
              'cells': {
                for (final MapEntry(:key, :value) in cells.entries)
                  key: {...value as Map<String, dynamic>, if (key != '$_oman') ...hidden},
              },
            },
          ],
        }),
      },
    );
    expect(page.times('Your role does not include the financial exposure'), 1);
    expect(page.says('1,450'), isFalse);

    await page.tap('Formation cost');
    expect(page.says('A licence and a notary.'), isTrue);
    expect(page.says('Correct this'), isFalse);
  });

  // ─── Both languages, both themes, and large type ───

  testWidgets('in Arabic nothing is left in English and no figure drifts', (tester) async {
    final page = await _opened(tester, locale: 'ar', brightness: Brightness.dark);

    expect(page.says('لدى مكانين من أصل 3 قواعد مُراجَعة مسجَّلة'), isTrue);
    expect(page.says('9% على الربح'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(
      page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)),
      // The name of the books.
      everyElement(contains('First Trading')),
    );
    final rests = find.text('ما يستند إليه هذا').first;
    await tester.ensureVisible(rests);
    await tester.tap(rests);
    await page.settle();
    expect(page.says('قُرئ بتاريخ'), isTrue);
    expect(page.driftingFigures(), isEmpty);

    final one = await _opened(tester, subject: 'dissolution', locale: 'ar');
    expect(one.says('1,900.00'), isTrue);
    expect(one.driftingFigures(), isEmpty);
  });

  testWidgets('nothing is cut short in either language and either theme, in large type', (
    tester,
  ) async {
    for (final locale in ['en', 'ar']) {
      for (final brightness in Brightness.values) {
        final where = '$locale, ${brightness.name}';
        await _list(tester, locale: locale, textScale: 1.5, brightness: brightness);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: where);

        for (final subject in [null, 'foreign_ownership', 'formation_cost', 'taxes']) {
          await _opened(
            tester,
            subject: subject,
            locale: locale,
            textScale: 1.5,
            brightness: brightness,
          );
          expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: '$where, $subject');
        }
      }
    }
  });
}
