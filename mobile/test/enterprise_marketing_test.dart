/// What a company tried in its advertising, one of them with the steps a person takes, and what its creatives
/// are about, on the phone.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/ui/screens/enterprise/marketing/experiment_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/marketing/experiments_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/marketing/themes_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1';
const _reading = ['enterprise.view', 'enterprise.view_marketing'];
const _writing = [..._reading, 'enterprise.improve'];
const _meta = {'current_page': 1, 'last_page': 1, 'per_page': 25, 'total': 1};

_Json _one([_Json over = const {}]) => {
  'id': 5,
  'title': 'Boxes without a discount',
  'question': 'Do people buy without it?',
  'expected': 'Two of a hundred buy',
  'changed': 'No discount is named',
  'place': 'Kuwait',
  'language': 'en',
  'starts_on': '2026-05-10',
  'ends_on': '2026-05-20',
  'control': 'chance',
  'control_how': 'The platform drew them',
  'left_out_percent': 17,
  'measure': 'bought',
  'state': 'ended',
  'groups': <Object>[],
  'measured': null,
  'result': null,
  'verdict': null,
  'conclusion': null,
  'limits': null,
  'written_by': 'Invented Person',
  'read_by': null,
  'read_at': null,
  'lock_version': 3,
  'decision': null,
  ...over,
};

final _read = _one({
  'state': 'read',
  'groups': [
    {'key': 'shown', 'name': 'Saw it', 'people': 10000, 'results': 300},
    {'key': 'left_out', 'name': 'Did not', 'people': 2000, 'results': 40},
  ],
  'measured': {
    'rate_shown': '3.00',
    'rate_left_out': '2.00',
    'difference': '1.00',
    'from': '0.30',
    'to': '1.70',
    'lift': '50.00',
    'extra': '100.0',
    'draw_held': true,
  },
  'result': 'randomised',
  'verdict': 'more',
  'limits': 'One country',
  'read_at': '2026-05-25T08:00:00Z',
});

void main() {
  testWidgets('what was tried stands with how it was compared', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ExperimentsScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        '$_at/experiments': {
          'data': [_read],
          'meta': _meta,
        },
      },
    );

    for (final words in ['Boxes without a discount', 'More among those who saw it', 'By chance']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Write an experiment'), isFalse, reason: 'who may only read writes none');
  });

  testWidgets('a new one can be written where the list did not come and where none is so narrow', (
    tester,
  ) async {
    for (final answers in [
      <String, Object>{'$_at/experiments': 500},
      <String, Object>{
        '$_at/experiments': {
          'data': <Object>[],
          'meta': {..._meta, 'total': 0},
        },
      },
    ]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) =>
            ExperimentsScreen(auth: auth, filters: filters, start: const {'state': 'drafted'}),
        permissions: _writing,
        answers: answers,
      );
      expect(screen.says('Write an experiment'), isTrue, reason: '${answers.values}');
    }
  });

  testWidgets('one that was read tells its span and its limits', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ExperimentScreen(5, auth: auth, filters: filters),
      permissions: _writing,
      answers: {
        '$_at/experiments/5': {'data': _read},
      },
    );

    for (final words in [
      'Chance decided who was left out',
      '+1.00',
      'of a hundred people',
      '0.30 and 1.70',
      'One country',
      'Bring before the board',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
  });

  testWidgets('where one group alone has a share, its row says it', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ExperimentScreen(5, auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/experiments/5': {
          'data': {
            ..._read,
            'measured': {'rate_shown': '3.00', 'rate_left_out': null, 'difference': null},
          },
        },
      },
    );

    expect(screen.says('Of a hundred: 3.00'), isTrue);
  });

  testWidgets('one that was ended before its planned day says so', (tester) async {
    for (final (planned, isEarly) in [('2026-05-31', true), ('2026-05-20', false)]) {
      final its = {..._read, 'planned_until': planned};
      final list = await openEnterprise(
        tester,
        page: (auth, filters) => ExperimentsScreen(auth: auth, filters: filters),
        permissions: _reading,
        answers: {
          '$_at/experiments': {
            'data': [its],
            'meta': _meta,
          },
        },
      );
      expect(list.says('Ended before its planned day'), isEarly, reason: planned);

      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => ExperimentScreen(5, auth: auth, filters: filters),
        permissions: _reading,
        answers: {
          '$_at/experiments/5': {'data': its},
        },
      );
      expect(screen.says('can take an accident for a result'), isEarly, reason: planned);
      expect(screen.says('Planned last day'), isEarly, reason: planned);
    }
  });

  testWidgets('what was counted goes out as two groups over what was seen', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ExperimentScreen(5, auth: auth, filters: filters),
      permissions: _writing,
      answers: {
        '$_at/experiments/5': {'data': _one()},
        'POST $_at/experiments/5/read': {'data': _read},
      },
    );

    await screen.tap('Enter what was counted');
    final people = find.text('How many people');
    expect(people, findsNWidgets(2));
    await screen.enter('What it does not show', 'One country');
    await screen.send('Compare');
    expect(
      screen.asked.where((one) => one.method == 'POST'),
      isEmpty,
      reason: 'nothing is sent while a count is missing',
    );
  });

  testWidgets('one that still runs ends today and not on a day that was only planned', (
    tester,
  ) async {
    final today = Formats.toBusiness(DateTime.now());
    String on(DateTime day) => day.toIso8601String().substring(0, 10);
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ExperimentScreen(5, auth: auth, filters: filters),
      permissions: _writing,
      answers: {
        '$_at/experiments/5': {
          'data': _one({
            'state': 'running',
            'starts_on': on(today.subtract(const Duration(days: 9))),
            'ends_on': on(today.add(const Duration(days: 9))),
          }),
        },
        'POST $_at/experiments/5/end': {'data': _one()},
      },
    );

    await screen.tap('It is over');
    await screen.send('Mark as over');
    final sent = screen.asked.lastWhere((one) => one.method == 'POST');
    expect(sent.body, containsPair('last_day', on(today)));
  });

  testWidgets('a creative is given a word of the company', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ThemesScreen(auth: auth, filters: filters),
      permissions: _writing,
      answers: {
        '$_at/creative-themes': {
          'data': [
            {
              'source': 4,
              'account': 'Invented account',
              'key': 'k2',
              'headline': null,
              'format': null,
              'theme': null,
            },
          ],
          'themes': ['Gift'],
          'meta': _meta,
        },
        'PUT $_at/creative-themes': {
          'data': {
            'changed': 1,
            'themes': <String>['Price'],
          },
        },
      },
    );

    expect(screen.says('Not said'), isTrue);
    await screen.tap('Give a theme');
    await screen.enter('Theme', 'Price');
    await screen.send('Save');
    expect(screen.asked.lastWhere((one) => one.method == 'PUT').body, {
      'source': 4,
      'creatives': ['k2'],
      'theme': 'Price',
    });
  });

  testWidgets('a word for a text goes to all that carry it, account by account', (tester) async {
    Map<String, Object?> one(int source, String key) => {
      'source': source,
      'account': 'Account $source',
      'key': key,
      'headline': 'One text',
      'format': 'image',
      'theme': null,
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ThemesScreen(auth: auth, filters: filters),
      permissions: _writing,
      answers: {
        '$_at/creative-themes': {
          'data': [one(4, 'k1'), one(4, 'k2'), one(5, 'k3')],
          'themes': <String>[],
          'meta': _meta,
        },
        'PUT $_at/creative-themes': {
          'data': {
            'changed': 1,
            'themes': <String>['Price'],
          },
        },
      },
    );

    await screen.tap('Give a theme');
    await screen.enter('Theme', 'Price');
    await screen.send('Save');
    expect(
      [
        for (final sent in screen.asked)
          if (sent.method == 'PUT') sent.body,
      ],
      [
        {
          'source': 4,
          'creatives': ['k1', 'k2'],
          'theme': 'Price',
        },
        {
          'source': 5,
          'creatives': ['k3'],
          'theme': 'Price',
        },
      ],
    );
  });
}
