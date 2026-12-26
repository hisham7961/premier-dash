/// What the pages of the law, the strategy and the assistant say of the workforce behind them.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/behind_it.dart';

import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _layla = {
  'id': 'd12',
  'being': 'ai',
  'name': 'Layla',
  'name_ar': 'ليلى',
  'title': 'Analyst',
  'title_ar': 'محللة',
  'to': '/workforce/employees/12',
};
const _work = {
  'id': 44,
  'title': null,
  'title_ar': null,
  'stage': 'completed',
  'to': '/workforce/work/44',
  'result': '/workforce/results/9',
};

void main() {
  testWidgets(
    'a list of tasks says which an employee has, with the ways to the work and its result',
    (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: everyPage,
        page: (auth, filters) => Scaffold(
          body: BehindIt.tasks(
            const [
              {'id': 1, 'title': 'Read the notice'},
              {'id': 4, 'title': 'Send the papers'},
            ],
            auth: auth,
            filters: filters,
            child: const Text('The list'),
          ),
        ),
        answers: {
          '/workforce/mine/work-behind': {
            'data': [
              {'task': 4, 'who': _layla, 'office_id': 21, 'work': _work},
            ],
          },
        },
      );
      for (final words in [
        'The list',
        'In the hands of the AI workforce',
        'Layla',
        'Send the papers',
        'Open the work',
        'Open the result',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
      expect(screen.says('Read the notice'), isFalse);
    },
  );

  testWidgets('a record names who opened it, and asks nothing where the workforce is closed', (
    tester,
  ) async {
    Widget page(auth, filters) => Scaffold(
      body: BehindIt.of('plan', 3, auth: auth, filters: filters, child: const Text('The plan')),
    );
    final answers = {
      '/workforce/mine/who-works-on': {
        'data': [
          {
            ..._layla,
            'office': {'id': 21, 'name': 'First Trading', 'name_ar': 'الأولى'},
            'work': _work,
          },
        ],
      },
    };
    final screen = await openWorkforce(tester, pages: everyPage, page: page, answers: answers);
    expect(screen.says('AI employees on this'), isTrue);
    expect(screen.says('Open the work'), isTrue);
    expect(
      screen.asked.last.query,
      allOf(containsPair('kind', 'plan'), containsPair('which', '3')),
    );

    final closed = await openWorkforce(tester, page: page, answers: answers);
    expect(closed.says('The plan'), isTrue);
    expect(closed.says('AI employees on this'), isFalse);
    expect(closed.asked.where((one) => one.path.startsWith('/workforce/mine')), isEmpty);
  });
}
