/// What the form of a rule says, against what a rule holds: a rule that is opened and saved with
/// nothing changed has to come out as it went in. Every rule and figure here is invented.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/law.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/models/rule_writing.dart';

Json _word(String code) => {'code': code, 'en': code, 'ar': code};

final Json _rate = {
  ..._word('rate'),
  'fields': [
    {'field': 'rate', 'type': 'decimal', 'required': true},
    {'field': 'unit', 'type': 'unit', 'required': true},
    {'field': 'tax', 'type': 'tax_type', 'list': 'tax_type'},
    {
      'field': 'share_of',
      'type': 'share_of',
      'list': 'rate_share',
      'writes': ['taxable_base', 'basis'],
    },
  ],
};

final Json _offers = {
  'kinds': [_rate],
  'types': [_word('decimal'), _word('country_code'), _word('boolean'), _word('string')],
  'sources': [_word('fact'), _word('supplied')],
  'readings': [_word('one'), _word('set')],
  'units': [_word('percent')],
  'records': {
    'fact': [
      {
        ..._word('example_turnover'),
        'types': [_word('decimal')],
      },
    ],
  },
  'forms': [
    {..._word('example_form'), 'country': 'XA', 'is_invented': false},
    {..._word('invented_form'), 'country': 'XA', 'is_invented': true},
    {..._word('form_elsewhere'), 'country': 'XB', 'is_invented': false},
  ],
  'lists': {
    'rate_share': [
      {
        ..._word('sale_price'),
        'taxes': ['vat'],
        'in': 'percent',
        'sets': {'taxable_base': 'sale_price'},
      },
      {
        ..._word('band'),
        'taxes': ['corporate_income'],
        'in': 'percent',
        'sets': {'taxable_base': 'taxable_profit:{from}-{to}:{currency}'},
      },
    ],
  },
};

const Json _turnover = {
  'source': 'fact',
  'fact_key': 'example_turnover',
  'type': 'decimal',
  'unit': 'currency:XTS',
};
const Json _goods = {
  'source': 'supplied',
  'type': 'string',
  'label': 'What does it sell?',
  'label_ar': 'ماذا تبيع؟',
  'values': ['bread', 'milk'],
  'reads': 'set',
};
const Json _asked = {
  'source': 'supplied',
  'type': 'boolean',
  'label': 'Is it new?',
  'label_ar': 'هل هي جديدة؟',
};

const Json _expression = {
  'any': [
    {
      'compare': {'input': 'turnover', 'op': '>=', 'value': '1000.50'},
    },
    {
      'not': {
        'all': [
          {
            'any_in': {
              'input': 'goods',
              'values': ['bread'],
            },
          },
          {
            'compare': {'input': 'is_new', 'op': '=', 'value': true},
          },
        ],
      },
    },
  ],
};

Json _into({bool invented = false}) => {
  'country_code': 'XA',
  'is_invented': invented,
  'version': {'id': 5, 'version_label': '2027', 'effective_from': '2027-01-01'},
  'rules': [
    {'rule_id': 3, 'key': 'example.rate'},
    {'rule_id': 4, 'key': 'example.other'},
  ],
};

Json _sheet() => {
  'rule': {
    'id': 3,
    'key': 'example.rate',
    'title': 'Example rate',
    'title_ar': 'نسبة المثال',
    'kind': _word('rate'),
  },
  'version': {
    'id': 9,
    'version_label': '2027',
    'effective_from': '2027-01-01',
    'expression': _expression,
    'inputs': {'turnover': _turnover, 'goods': _goods, 'is_new': _asked},
    'outcome': {
      'rate': '5',
      'unit': 'percent',
      'tax': 'corporate_income',
      'taxable_base': 'taxable_profit:100-200:XTS',
    },
    'cases': const <Json>[],
  },
};

void main() {
  test('conditions that were not touched are saved as they were', () {
    final draft = RuleDraft.opened({'offers': _offers}, _into(), _sheet());

    expect(conditionOf(draft.root, draft.reads), _expression);
  });

  test('no condition is everybody, and a group of one is that one', () {
    final root = RulePart.group('all');
    expect(conditionOf(root, const []), {'always': true});

    root.parts.add(RulePart.condition(const {'input': 'turnover', 'op': 'known'}, not: true));
    expect(conditionOf(root, const []), {
      'not': {
        'known': {'input': 'turnover'},
      },
    });
  });

  test('what a rate is a share of is asked in parts and kept in one', () {
    final outcome = mapOf(mapOf(_sheet()['version'])['outcome']);
    final held = outcomeHeld(_rate, outcome, _offers);

    expect(held['share_of'], 'band');
    expect([held['share_from'], held['share_to'], held['share_currency']], ['100', '200', 'XTS']);
    expect(outcomeOf(_rate, held, _offers), outcome);
  });

  test('a unit of money keeps its currency', () {
    final held = inputHeld(_turnover);

    expect([held['unit'], held['unit_currency']], ['currency', 'XTS']);
    expect(inputOf(_offers, held), _turnover);
    expect(inputOf(_offers, inputHeld(_goods)), _goods);
  });

  test('a new thing it looks at takes a name no other has', () {
    expect(nameFor(_asked, const []), 'is_it_new');
    expect(nameFor(_asked, const ['is_it_new']), 'is_it_new_2');
    expect(nameFor(const {'source': 'supplied', 'label': 'ماذا؟'}, const []), 'answer');
  });

  test('what no condition looks at is no part of the rule, nor of its cases', () {
    final draft = RuleDraft.opened({'offers': _offers}, _into(), _sheet());
    draft.root.parts.removeLast();
    draft.cases = [
      {
        'name': 'A small shop',
        'expects': 'no',
        'evidence': {
          'turnover': {'value': '10', 'unit': 'currency:XTS'},
          'is_new': true,
        },
      },
    ];

    final body = draft.body(const {}, const {});

    expect(mapOf(body['inputs']).keys, ['turnover']);
    expect(mapOf(mapOf((body['cases'] as List).single)['evidence']).keys, ['turnover']);
  });

  test('a case is opened with the facts it supposes', () {
    final draft = RuleDraft.opened({'offers': _offers}, _into(), _sheet());
    final Json one = {
      'name': 'A bakery',
      'name_ar': 'مخبز',
      'expects': 'yes',
      'evidence': {
        'turnover': {'value': '2000', 'unit': 'currency:XTS'},
        'is_new': false,
        'goods': {
          'members': ['bread'],
          'completeness': 'the_caller_states_it_is_the_whole_list',
        },
      },
      'gives': {'of': '100', 'comes_to': '5'},
    };
    final held = caseHeld(one, draft.reads);

    expect(caseOf(held, evidenceOf(draft.reads, held)), one);
  });

  test('forms of company are those of the country, and invented ones only for an invented law', () {
    List<Object?> forms(Json into) => [
      for (final form in rowsOf(RuleDraft.opened({'offers': _offers}, into).offers['forms']))
        form['code'],
    ];

    expect(forms(_into()), ['example_form']);
    expect(forms(_into(invented: true)), ['example_form', 'invented_form']);
  });

  test('a new rule starts on the day of the version it goes into', () {
    final draft = RuleDraft.opened({'offers': _offers}, _into());

    expect(draft.days['effective_from'], '2027-01-01');
    expect(draft.siblings, hasLength(2));
  });
}
