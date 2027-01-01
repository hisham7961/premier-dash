/// The questions of the connectivity center on the what-if page of the phone: what the facts say, what was moved, what is
/// sent of it, and what may be done with one that was kept.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/data/enterprise/what_if_repository.dart';
import 'package:premier_dashboard/ui/screens/enterprise/whatif/business_questions.dart';
import 'package:premier_dashboard/ui/screens/enterprise/whatif/kept_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/whatif/question_screen.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';

import 'enterprise_screen.dart';

Map<String, dynamic> _say(String text, [String? ar]) => {
  'key': 'x',
  'text': text,
  'text_ar': ar ?? text,
};

Map<String, dynamic> _lever(String key, String unit, {Object? now, String? title}) => {
  'key': key,
  'title': _say(title ?? key),
  'unit': unit,
  'least': '0',
  'most': '100',
  'usual': null,
  'is_needed': true,
  'now': now,
};

Map<String, dynamic> _read(String value) => {
  'value': value,
  'state': 'read',
  'from': '2026-05-01',
  'to': '2026-05-31',
  'why': null,
};

final _question = {
  'key': 'marketing_budget',
  'version': 1,
  'title': _say('What does another budget bring?', 'ماذا تجلب ميزانية أخرى؟'),
  'about': _say('Spend and margin.'),
  'takes_several': true,
  'takes_scenarios': false,
  'adds_parts': true,
  'part': _say('Channel'),
  'currency': 'KWD',
  'ground': 'g' * 64,
  'levers': [
    _lever('margin', 'percent', title: 'Margin', now: _read('45')),
    _lever(
      'cash',
      'money',
      title: 'Cash',
      now: {'value': null, 'state': 'not_known', 'why': _say('No bank is read.')},
    ),
  ],
  'levers_of_a_part': [_lever('spend', 'money', title: 'Spend')],
  'parts': [
    {
      'key': 'p1',
      'name': 'Invented account',
      'values': {'spend': _read('50000')},
    },
  ],
  'choices': <Object>[],
  'notes': <Object>[],
};

final _figure = {
  'state': 'estimated',
  'value': '30000',
  'currency': 'KWD',
  'decimals': 3,
  'basis': 'Tried',
  'basis_ar': 'تجربة',
};

final _cases = {
  'kind': 'beside',
  'key': 'cases',
  'title': _say('Three cases'),
  'says': null,
  'things': [
    for (final key in ['careful', 'middle', 'hopeful'])
      {'key': key, 'title': _say(key), 'link': null},
  ],
  'questions': [
    {
      'key': 'after_ads',
      'title': _say('Left after advertising'),
      'values': {'careful': _figure, 'middle': _figure, 'hopeful': _figure},
      'better': null,
    },
  ],
};

Map<String, dynamic> _kept(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'name': 'Kept $id',
  'description': null,
  'model': 'marketing_budget',
  'model_version': 1,
  'question': _question['title'],
  'companies': [1],
  'currency': 'KWD',
  'starts_on': '2026-06-03',
  'ends_on': '2026-06-30',
  'shared': false,
  'is_mine': true,
  'author': 'Amal',
  'is_open': true,
  'closed': null,
  'follows': null,
  ...over,
};

const _at = '/enterprise/views/what-if';
const _may = ['enterprise.view', 'enterprise.simulate', 'strategy.view', 'finance.view'];

void main() {
  test(
    'only what was moved is sent, in digits of any keyboard, and an empty field keeps the facts',
    () {
      expect(['١٢٬٥٠٠٫٥', ' 1,200 ', ''].map(typedNumber), ['12500.5', '1200', '']);

      final form = TriedForm.of(_question)..add('Radio');
      form.whole.addAll({'margin': '٤٠', 'cash': ' '});
      expect(form.body(), {
        'whole': {'margin': '40'},
        'parts': [
          {'key': 'new1', 'name': 'Radio', 'values': <String, String>{}},
        ],
      });
    },
  );

  test(
    'another try begins with what was moved before, and only those of one question are compared',
    () {
      Map<String, dynamic> its(String value, String? was, String by) => {
        'value': value,
        'was': was,
        'by': by,
      };
      final form = TriedForm.of(
        _question,
        kept: {
          'supposed': {
            'middle': {
              'whole': {'margin': its('40', '45', 'person'), 'cash': its('0', null, 'usual')},
              'parts': {
                'p1': {
                  'name': 'Invented account',
                  'values': {'spend': its('50000', '50000', 'read')},
                },
                'new1': {
                  'name': 'Radio',
                  'values': {'spend': its('10', null, 'person')},
                },
              },
            },
          },
        },
      );
      expect(form.whole, {'margin': '40'});
      expect(
        [for (final one in form.parts) (one.key, one.isOwn, one.values.toString())],
        [('p1', false, '{}'), ('new1', true, '{spend: 10}')],
      );

      final all = [
        _kept(1),
        _kept(2),
        _kept(3, {'model': 'commerce'}),
        _kept(4, {'is_open': false}),
      ];
      expect(
        [
          {1},
          {1, 2},
          {1, 3},
          {1, 4},
        ].map((these) => mayCompare(these, all)),
        [false, true, false, false],
      );
    },
  );

  testWidgets('a question is tried, and a change after it is not kept with the old answer', (
    tester,
  ) async {
    final page = await openEnterprise(
      tester,
      permissions: _may,
      page: (auth, filters) =>
          QuestionScreen(auth: auth, filters: filters, model: 'marketing_budget', companies: [1]),
      answers: {
        '$_at/models/marketing_budget': {'data': _question},
        'POST $_at/models/marketing_budget/run': {
          'data': {
            'ground': 'g' * 64,
            'digest': 'd',
            'blocks': [_cases],
            'method': _say('Version 1.'),
          },
        },
      },
    );
    for (final words in [
      'What does another budget bring?',
      '45 %',
      'Not known',
      'No bank is read.',
      'Invented account',
      '50,000 KWD',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }

    await page.tap('Try it');
    final sent = page.asked.lastWhere((one) => one.method == 'POST');
    expect((sent.body! as Map)['companies'], '1');
    expect(sent.query['companies'], '1', reason: 'the server reads them out of the address');
    for (final words in ['Three cases', 'Left after advertising', 'Keep it', 'Version 1.']) {
      expect(page.says(words), isTrue, reason: words);
    }

    await page.enter('Margin (%)', '40');
    await page.settle();
    expect(page.says('Keep it'), isFalse);
    expect(page.driftingFigures(), isEmpty);
  });

  testWidgets('an answer without the three cases can be kept as well', (tester) async {
    final page = await openEnterprise(
      tester,
      permissions: _may,
      page: (auth, filters) =>
          QuestionScreen(auth: auth, filters: filters, model: 'marketing_budget', companies: [1]),
      answers: {
        '$_at/models/marketing_budget': {'data': _question},
        'POST $_at/models/marketing_budget/run': {
          'data': {
            'ground': 'g' * 64,
            'digest': 'd',
            'blocks': <Object>[],
            'method': _say('Version 1.'),
          },
        },
      },
    );
    await page.tap('Try it');
    for (final words in ['What may come of it', 'Keep it', 'Version 1.']) {
      expect(page.says(words), isTrue, reason: words);
    }
    await page.enter('Margin (%)', '40');
    await page.settle();
    expect(page.says('Keep it'), isFalse);
  });

  testWidgets('a refusal is what the server said, in the language of the reader', (tester) async {
    final page = await openEnterprise(
      tester,
      locale: 'ar',
      permissions: _may,
      page: (auth, filters) =>
          QuestionScreen(auth: auth, filters: filters, model: 'marketing_budget', companies: [1]),
      answers: {
        '$_at/models/marketing_budget': {'data': _question},
        'POST $_at/models/marketing_budget/run': (
          422,
          {
            'message': 'x',
            'details': [
              {
                'field': 'margin',
                'code': 'above',
                'en': 'Between 0 and 100.',
                'ar': 'الهامش بين 0 و100.',
              },
            ],
          },
        ),
      },
    );
    await page.tap('جرّب');
    expect(page.says('الهامش بين 0 و100.'), isTrue);
  });

  testWidgets('a kept one says what came of it, and one that is closed only that it is there', (
    tester,
  ) async {
    final page = await openEnterprise(
      tester,
      permissions: _may,
      page: (auth, filters) =>
          KeptScenarioScreen(auth: auth, filters: filters, id: 5, companies: const [1]),
      answers: {
        '$_at/scenarios/5': {
          'data': _kept(5, {
            'came': [
              {
                'kind': 'said',
                'key': 'came',
                'title': _say('What came of it'),
                'says': null,
                'sentences': [
                  {'said': _say('The days end on 30 June.'), 'tone': null, 'link': null},
                ],
              },
            ],
            'blocks': [_cases],
            'decisions': <Object>[],
            'method': _say('Version 1.'),
          }),
        },
      },
    );
    for (final words in [
      'Kept 5',
      'What came of it',
      'The days end on 30 June.',
      'Three cases',
      'Try another from this',
      'Lay before the board',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }

    final closed = await openEnterprise(
      tester,
      permissions: _may,
      page: (auth, filters) =>
          KeptScenarioScreen(auth: auth, filters: filters, id: 6, companies: const [1]),
      answers: {
        '$_at/scenarios/6': {
          'data': _kept(6, {
            'is_open': false,
            'is_mine': false,
            'closed': _say('It rests on figures you may not see.'),
          }),
        },
      },
    );
    expect(closed.says('It rests on figures you may not see.'), isTrue);
    expect(closed.says('Lay before the board'), isFalse);
  });

  testWidgets(
    'the what-if page offers the questions to who may try one, and an address opens one',
    (tester) async {
      final answers = <String, Object>{
        _at: {
          'data': {
            'models': [_question],
            'scenarios': [_kept(1), _kept(2)],
          },
        },
        '$_at/scenarios/compare': {
          'data': {
            'blocks': [_cases],
          },
        },
        '/analytics/what-if/levers': jsonDecode(
          File('../tools/screens/fixtures/what-if-levers.json').readAsStringSync(),
        ) as Object,
      };
      final page = await openEnterprise(
        tester,
        permissions: _may,
        page: (auth, filters) => WhatIfScreen(auth: auth, filters: filters),
        answers: answers,
      );
      for (final words in ['What does another budget bring?', 'Kept 1', 'Kept 2']) {
        expect(page.says(words), isTrue, reason: words);
      }

      final without = await openEnterprise(
        tester,
        permissions: const ['finance.view'],
        page: (auth, filters) {
          expect(
            questionAt(Uri.parse('/what-if?model=commerce&companies=1'), auth, filters),
            isNull,
          );

          return WhatIfScreen(auth: auth, filters: filters);
        },
        answers: answers,
      );
      expect(without.says('What does another budget bring?'), isFalse);
      expect(without.asked.any((one) => one.path.startsWith(_at)), isFalse);

      await openEnterprise(
        tester,
        permissions: _may,
        page: (auth, filters) {
          final asked = questionAt(
            Uri.parse('/what-if?model=commerce&companies=1,2'),
            auth,
            filters,
          );
          expect((asked! as QuestionScreen).companies, [1, 2]);
          expect(
            questionAt(Uri.parse('/what-if?scenario=5&companies=1'), auth, filters),
            isA<KeptScenarioScreen>(),
          );
          expect(questionAt(Uri.parse('/what-if'), auth, filters), isNull);

          return WhatIfScreen(auth: auth, filters: filters);
        },
        answers: answers,
      );
    },
  );
}
