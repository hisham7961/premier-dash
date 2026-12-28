/// What is agreed on how work runs in a company on the phone, its targets, and what somebody thinks is behind it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ops/agreed_work.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ops/processes_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

typedef _Json = Map<String, dynamic>;

_Json _name(String key, String text) => {'key': key, 'text': text, 'text_ar': 'ع $text'};
_Json _word(String key, String text) => {'key': key, 'title': _name(key, text)};

_Json _version([_Json over = const {}]) => {
  'id': 3,
  'version': 1,
  'state': 'approved',
  'name': null,
  'definition': {
    'agreed': [
      {'from': '*', 'to': '*', 'hours': '24', 'in': 'hours'},
    ],
  },
  'why': 'Carriers promise a day',
  'said': [
    {
      'label': 'Agreed times',
      'lines': ['The whole case: 24 hours'],
    },
  ],
  'proposed_by': 'Invented Person',
  'proposed_at': '2026-05-01T08:00:00Z',
  'approved_by': 'Second Person',
  'approved_at': '2026-05-02T08:00:00Z',
  ...over,
};

_Json _process([_Json over = const {}]) => {
  'key': 'fulfilment',
  'name': _name('fulfilment', 'Delivery to customers'),
  'is_told': false,
  'steps': [_word('sent', 'Sent'), _word('delivered', 'Delivered')],
  'stands': _version(),
  'waits': null,
  'before': <Object>[],
  ...over,
};

const _target = <String, dynamic>{
  'id': 9,
  'process': 'fulfilment',
  'measure': 'hours',
  'state': 'approved',
  'says': 'At most 24 hours',
  'was': '31 hours',
  'was_from': '2026-02-01',
  'was_to': '2026-05-01',
  'owner': 'Invented Person',
  'from_day': '2026-05-01',
  'until_day': null,
  'why': 'Invented reason',
  'exceptions': <Object>[],
};

_Json _told([_Json over = const {}]) => {
  'data': {
    'processes': [_process()],
    'closed': 0,
    'targets': [_target],
    'measures': [_word('hours', 'Usual hours'), _word('cost_each', 'Cost of one')],
    'people': [
      {'id': 2, 'name': 'Invented Person'},
    ],
    'currency': 'KWD',
    'may_improve': true,
    'least_people': 5,
    ...over,
  },
};

final _thought = <String, dynamic>{
  'id': 4,
  'process': _process(),
  'state': 'open',
  'thought': 'The late pickup makes it slow',
  'test': 'Two weeks of an earlier pickup',
  'result': null,
  'evidence': [
    {
      'side': 'against',
      'said': 'Slow on Sundays as well',
      'by': 'Second Person',
      'at': '2026-05-04T08:00:00Z',
    },
  ],
  'said_by': 'Invented Person',
  'said_at': '2026-05-03T08:00:00Z',
  'lock_version': 2,
};

const _at = '/enterprise/companies/1/operations';

Future<LegalScreen> _open(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  Map<String, String> start = const {},
  String locale = 'en',
}) => openEnterprise(
  tester,
  page: (auth, filters) => ProcessesScreen(auth: auth, filters: filters, start: start),
  locale: locale,
  center: enterpriseCenterAnswer(companies: const [{}]),
  answers: {
    '$_at/agreements': _told(),
    '$_at/hypotheses': {
      'data': [_thought],
    },
    ...answers,
  },
);

void main() {
  testWidgets('what is agreed, what it should come to and what could be behind it', (tester) async {
    final screen = await _open(tester);
    for (final words in [
      'The whole case: 24 hours',
      'Second Person',
      'At most 24 hours',
      '31 hours',
      'The late pickup makes it slow',
      'Slow on Sundays as well',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
  });

  testWidgets('it is read in Arabic', (tester) async {
    final screen = await _open(tester, locale: 'ar');
    expect(screen.says('المتفق عليه'), isTrue);
    expect(screen.says('What is agreed'), isFalse);
  });

  testWidgets('nothing agreed is said, and what waits is not proposed over', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/agreements': _told({
          'processes': [
            _process({
              'stands': null,
              'waits': _version({'approved_by': null}),
            }),
          ],
          'targets': <Object>[],
        }),
      },
    );
    expect(screen.says('Nothing is agreed on this process.'), isTrue);
    expect(screen.says('It waits for a second person.'), isTrue);
    expect(screen.says('Propose what is agreed'), isFalse);
  });

  testWidgets('one a link named and that is not there is said to be missing', (tester) async {
    final screen = await _open(tester, start: const {'process': 'told:line'});
    expect(screen.says('This process is not among those'), isTrue);
    expect(screen.says('At most 24 hours'), isFalse);
  });

  testWidgets('whoever only reads is offered nothing', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/agreements': _told({'may_improve': false, 'closed': 1}),
      },
    );
    expect(screen.says('1 process is not shown'), isTrue);
    for (final words in ['Propose a change', 'Propose a target', 'Say how it came out']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });

  testWidgets('a change is proposed with its reason, and what was agreed stays in it', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      answers: {
        'POST $_at/processes': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Propose a change');
    await screen.enter('Why', 'Carriers changed');
    await screen.send('Propose what is agreed');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'process': 'fulfilment',
      'why': 'Carriers changed',
      'definition': {
        'optional': <Object>[],
        'agreed': [
          {'from': '*', 'to': '*', 'hours': '24', 'in': 'hours'},
        ],
        'is': <String, Object>{},
        'teams': <String, Object>{},
        'fixed': null,
      },
    });
  });

  testWidgets('a thought is kept with how it can be tried', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        'POST $_at/hypotheses': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Say what could be behind it');
    await screen.enter('What you think', 'Too few cars');
    await screen.enter('How it can be tried', 'One more car');
    await screen.send('Say what could be behind it');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'process': 'fulfilment',
      'thought': 'Too few cars',
      'test': 'One more car',
    });
  });

  test('what a form does not ask for stays as it was', () {
    final its = _process({
      'is_told': true,
      'stands': _version({
        'definition': {
          'steps': ['in', 'made', 'out'],
          'starts': ['in'],
          'ends': [
            ['made', 'out'],
          ],
          'is': {'in>made': 'wait'},
          'teams': {'Packing': 7},
        },
      }),
    });
    final steps = [
      for (final key in ['in', 'made', 'out']) (key, key, null),
    ];
    final again = asDefinition(its, asAnswers(its, steps), const {});
    expect(again['steps'], ['in', 'made', 'out']);
    expect(again['starts'], ['in']);
    expect(again['ends'], [
      ['made', 'out'],
    ]);
    expect(again['is'], {'in>made': 'wait'});
    expect(again['teams'], {'Packing': 7});
  });

  test('how many people a team has goes as it was typed', () {
    final asked = asDefinition(const {}, {
      'teams': [
        {'team': 'pack', 'people': '3'},
        {'team': 'ship', 'people': '2.5'},
      ],
    }, const {});

    expect(asked['teams'], {'pack': 3, 'ship': '2.5'});
  });
}
