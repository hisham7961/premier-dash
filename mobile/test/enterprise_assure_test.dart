/// One improvement and one amount that seems to be missing, on the phone.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/assure/begin_improvement_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/assure/improvement_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/assure/leak_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1';

final _oneCompany = enterpriseCenterAnswer(companies: const [{}]);

_Json _say(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};

_Json _money(String value) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'unit': 'money',
  'decimals': 3,
};

_Json _value(String kind, String amount, [_Json over = const {}]) => {
  'kind': kind,
  'version': 1,
  'amount': _money(amount),
  'cost': {'state': 'unavailable', 'value': null},
  'net': {'state': 'unavailable', 'value': null},
  'from': amount,
  'to': amount,
  'cost_said': null,
  'from_day': '2026-04-01',
  'until_day': '2026-04-30',
  'ground': {'by': 'person'},
  'beside': null,
  'note': null,
  'by': 'First Person',
  'at': '2026-04-02T09:00:00Z',
  'moved': null,
  ...over,
};

_Json _improvement({_Json over = const {}, List<_Json> values = const []}) => {
  'data': {
    'id': 3,
    'kind': 'saving',
    'cause': 'paid_without_use',
    'about': 'Example seats',
    'title': _say('Seats nobody opens'),
    'stage': 'discovered',
    'areas': ['technology'],
    'from_day': '2026-04-01',
    'until_day': '2026-04-30',
    'found': null,
    'options': null,
    'recommended': null,
    'measure': null,
    'currency': 'KWD',
    'owner': {'id': 1, 'name': 'First Person'},
    'assignee': null,
    'asked': null,
    'values': [
      for (final kind in ['estimated', 'approved', 'carried_out', 'measured', 'verified'])
        values.where((one) => one['kind'] == kind).firstOrNull ?? {'kind': kind, 'amount': null},
    ],
    'earlier': <Object>[],
    'links': <Object>[],
    'overlaps': <Object>[],
    'steps': [
      {'what': 'opened', 'by': 'First Person', 'why': null, 'at': '2026-04-02T09:00:00Z'},
    ],
    'lesson': null,
    'before': <Object>[],
    'joined_to': null,
    'may': <Object>[],
    'lock_version': 4,
    ...over,
  },
};

_Json _leak([_Json over = const {}]) => {
  'data': {
    'id': 9,
    'kind': 'bill_unpaid',
    'title': _say('Bill not paid'),
    'place': 'collected',
    'about': {'source': 'Example books', 'period': null},
    'state': 'open',
    'reason': 'suspected',
    'expected': _money('100.000'),
    'observed': _money('0.000'),
    'exposure': _money('100.000'),
    'suspected': null,
    'recovered': null,
    'evidence': [
      {'label': _say('Bill'), 'value': _say('B-1')},
    ],
    'on_day': '2026-04-01',
    'due_on': '2026-05-01',
    'followed': null,
    'waits': null,
    'lock_version': 2,
    'may': <Object>[],
    ...over,
  },
};

const _Json _choices = {
  'data': {
    'causes': ['slow', 'other'],
    'areas': ['excellence', 'treasury'],
    'kinds': ['saving', 'revenue', 'leak'],
    'currency': 'KWD',
    'figures': <Object>[],
    'people': <Object>[],
    'others': <Object>[],
  },
};

void main() {
  Future<LegalScreen> improvement(WidgetTester tester, _Json told, [_Json more = const {}]) =>
      openEnterprise(
        tester,
        page: (auth, filters) => ImprovementScreen(3, auth: auth, filters: filters),
        center: _oneCompany,
        answers: {'$_at/improvements/3': told, ...more},
      );

  testWidgets('the five words stand apart, a cost nobody knows is said, and so is a moved ground', (
    tester,
  ) async {
    final screen = await improvement(
      tester,
      _improvement(
        over: {'stage': 'verified', 'outcome': 'lost'},
        values: [
          _value('estimated', '50.000'),
          _value('verified', '-20.000', {
            'by': 'Second Person',
            'note': 'Bills compared',
            'moved': {'at': '2026-05-04T00:00:00Z', 'amount': _money('-25.000')},
          }),
        ],
      ),
    );
    for (final words in [
      'Estimated',
      'Carried out',
      'Not said yet',
      'not known',
      'A loss',
      'Why: Bills compared',
      'The figure behind it says something else now',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    for (final act in ['Drop it', 'Add a record', 'Write down what was found']) {
      expect(screen.says(act), isFalse, reason: act);
    }
  });

  testWidgets('what is done goes with the state that was read', (tester) async {
    final screen = await improvement(
      tester,
      _improvement(
        over: {
          'may': ['find', 'drop'],
        },
      ),
      {'POST $_at/improvements/3/found': _improvement()},
    );
    await screen.tap('Write down what was found');
    await screen.enter('What was found', 'Half never sign in');
    await screen.send('Write down what was found');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'found': 'Half never sign in',
      'lock_version': 4,
    });
  });

  testWidgets('what the center saw comes filled in, and nothing begins before it is sent', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BeginImprovementScreen(
        auth: auth,
        filters: filters,
        seen: const {'title': 'Returns wait', 'cause': 'slow', 'about': 'returns'},
      ),
      center: _oneCompany,
      answers: {'$_at/improvements/choices': _choices},
    );
    expect(screen.says('Returns wait'), isTrue);
    await screen.tap('Write it down');
    expect(screen.says('Takes too long'), isTrue);
    // Where it was seen has to be said, and until then nothing can be begun.
    await screen.send('Write it down');
    expect(screen.says('Begin it'), isFalse);
    expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
  });

  testWidgets('what was said in three parts is begun in one', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BeginImprovementScreen(
        auth: auth,
        filters: filters,
        seen: const {
          'title': 'Returns wait',
          'cause': 'slow',
          'about': 'returns',
          'area': 'treasury',
        },
      ),
      center: _oneCompany,
      answers: {
        '$_at/improvements/choices': _choices,
        '$_at/improvements/3': _improvement(),
        'POST $_at/improvements': _improvement(),
      },
    );
    await screen.tap('Write it down');
    for (final label in ['First day', 'Last day']) {
      await screen.tap(label);
      await tester.tap(find.byType(TextButton).last);
      await screen.settle();
    }
    await screen.send('Write it down');
    await screen.tap('Begin it');
    final body = screen.asked.lastWhere((one) => one.method == 'POST').body! as Map;
    expect(body.keys, {'kind', 'title', 'about', 'cause', 'area', 'from_day', 'until_day'});
  });

  testWidgets('missing money is suspected and not proven, and is let go only with why', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => LeakScreen(9, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/leaks/9': _leak({
          'may': ['follow', 'accept'],
        }),
        'POST $_at/leaks/9/accept': _leak(),
      },
    );
    for (final words in [
      'Suspected and not proven, until somebody looked at it.',
      'Example books',
      'B-1',
      'Nothing is claimed from anybody here, and no bill is written.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Let it go');
    await screen.enter('Why', 'Agreed on the phone');
    await screen.send('Let it go');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'why': 'Agreed on the phone',
      'lock_version': 2,
    });
  });

  testWidgets('what is explained is not called suspected', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => LeakScreen(9, auth: auth, filters: filters),
      center: _oneCompany,
      locale: 'ar',
      answers: {
        '$_at/leaks/9': _leak({
          'state': 'explained',
          'reason': 'grace',
          'followed': {'title': null, 'stage': null, 'link': null},
        }),
      },
    );
    expect(screen.says('ضمن الأيام المتفق عليها'), isTrue);
    expect(screen.says('هناك من يتابعه.'), isTrue);
    expect(screen.says('مشتبه به'), isFalse);

    // Settled leads, and the row still says that it is who follows it.
    final settled = await openEnterprise(
      tester,
      page: (auth, filters) => LeakScreen(9, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/leaks/9': _leak({
          'state': 'settled',
          'followed': {'title': null, 'stage': null, 'link': null},
        }),
      },
    );
    expect(settled.says('Followed by'), isTrue);
  });
}
