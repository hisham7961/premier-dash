/// What a page of the workforce tells in the states that are rare: work that waits and is late, an account with fewer
/// rights, a value nobody knows, a thing decided elsewhere. Each of these was said before the pages were thought anew,
/// and is said in their own design now.
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/emergency_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/governance_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/meeting_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/give_work.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/mine_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/result_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/results_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/work_screen.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

/// An answer as it was kept, to be changed by hand before a page reads it.
Json _copy(Object? answer) => mapOf(jsonDecode(jsonEncode(answer)));

Future<LegalScreen> _open(
  WidgetTester tester,
  Opens page,
  Map<String, Object> answers, {
  List<String> may = const ['workforce.view', 'workforce.assign'],
}) => openWorkforce(
  tester,
  page: page,
  pages: everyPage,
  answers: answers,
  permissions: may,
  size: const Size(390, 7000),
);

void main() {
  group('work', () {
    Map<String, Object> answers(Map<String, Object> over) => {
      ...kept('people'),
      ...kept('work'),
      '$office/orders/4/quality': const {
        'data': {'order': <String, Object>{}, 'results': <Object>[], 'before': <Object>[]},
      },
      ...over,
    };

    testWidgets(
      'the piece that leads the board says where it stands, how it presses and since when it is late',
      (tester) async {
        final board = _copy(kept('work')['$office/tasks/board']);
        mapOf(rowsOf(rowsOf(mapOf(board['data'])['yours']).first['rows']).first['order'])
            .addAll({'is_overdue': true, 'priority': 'urgent', 'steps_done': 2, 'steps_known': 5});
        final page = await _open(
          tester,
          (auth, filters) => WorkScreen(auth: auth, filters: filters),
          answers({'$office/tasks/board': board}),
        );

        expect(page.says('Urgent, Overdue since'), isTrue);
        expect(page.says('2 of 5'), isTrue);
      },
    );

    testWidgets(
      'what is asked first says which kind it is, how it presses and when it was taken on',
      (tester) async {
        final mine = _copy(kept('people')['/workforce/mine/orders']);
        rowsOf(rowsOf(mapOf(mine['data'])['groups']).first['orders']).first.addAll({
          'priority': 'high',
          'accepted_at': '2026-12-21T08:00:00Z',
          'why': {'key': 'held_by_law', 'text': 'The law holds it.', 'text_ar': null},
        });
        final page = await _open(
          tester,
          (auth, filters) => MineScreen(auth: auth, filters: filters),
          answers({'/workforce/mine/orders': mine}),
        );

        expect(page.says('Asks you, Needs an answer, High'), isTrue);
        expect(page.says('The law holds it.'), isTrue, reason: 'the note does not take its place');
        expect(page.says('Which supplier?'), isTrue);
        expect(page.says('Accepted '), isTrue);
      },
    );

    testWidgets(
      'a result that waits says that it was made for a former aim, and why it stands so',
      (tester) async {
        final results = _copy(kept('work')['$office/results']);
        rowsOf(results['data'])[1].addAll({
          'state': 'in_review',
          'to_review': '/workforce/approvals/8',
          'is_of_a_former_aim': true,
          'why': {'key': 'checks', 'text': 'One check did not hold.', 'text_ar': null},
        });
        final page = await _open(
          tester,
          (auth, filters) => ResultsScreen(auth: auth, filters: filters),
          answers({'$office/results': results}),
        );

        expect(page.says('Of an earlier aim'), isTrue);
        expect(page.says('One check did not hold.'), isTrue);
      },
    );

    testWidgets('a question says who asked it and when', (tester) async {
      final order = _copy(kept('work')['$office/orders/4']);
      final told = mapOf(mapOf(order['data'])['order']).isEmpty
          ? mapOf(order['data'])
          : mapOf(mapOf(order['data'])['order']);
      told.addAll({
        'stage': 'needs_answer',
        'waits_for': {'what': 'answer', 'asked': 'Which quarter?'},
        'said': [
          {
            'id': 1,
            'kind': 'question',
            'by': {'id': 'd19', 'being': 'ai', 'name': 'Selma'},
            'said': 'Which quarter?',
            'open': null,
            'at': '2026-12-19T08:30:00Z',
          },
        ],
      });
      final page = await _open(
        tester,
        (auth, filters) => OrderScreen(4, auth: auth, filters: filters),
        answers({'$office/orders/4': order}),
      );

      expect(page.says('Which quarter?'), isTrue);
      expect(page.says('Selma'), isTrue);
    });

    testWidgets('a value of before keeps its name where one of the two is not known', (
      tester,
    ) async {
      final result = _copy(kept('work')['$office/results/9']);
      Json figure(String key, String label, String? value) => {
        'key': key,
        'part': 'a',
        'label': {'en': label},
        'value': value,
        'currency': 'KWD',
        'unit': 'money',
        'as_of': null,
        'unknown': value == null ? 'not_read' : null,
        'estimated': false,
        'said': null,
      };
      mapOf(result['data']).addAll({
        'figures': [
          figure('cash', 'Cash', '10.000'),
          figure('cash.before', 'Cash, the period before', null),
          figure('debt', 'Debt', null),
          figure('debt.before', 'Debt, the period before', '75.000'),
        ],
        'unknown': <Object>[],
      });
      final page = await _open(
        tester,
        (auth, filters) => ResultScreen(9, auth: auth, filters: filters),
        answers({'$office/results/9': result}),
      );

      expect(page.says('Cash, the period before'), isTrue);
      expect(page.says('Debt, the period before'), isTrue);
      expect(page.says('75.000'), isTrue);
      expect(page.says('Not known'), isTrue);
    });

    testWidgets('somebody who cannot take it is told with their post, beside the reason', (
      tester,
    ) async {
      final whom = _copy(kept('work')['$office/whom']);
      rowsOf(whom['data']).first.addAll({
        'title': 'Night clerk',
        'title_ar': null,
        'held': {'text': 'On a pause.', 'text_ar': null},
      });
      final page = await _open(
        tester,
        (auth, filters) => GiveWorkScreen(auth: auth, filters: filters),
        answers({'$office/whom': whom}),
      );
      await page.tap('Everybody, by name');

      expect(page.says('On a pause.'), isTrue);
      expect(page.says('Night clerk'), isTrue);
    });
  });

  group('talk', () {
    testWidgets('a meeting nobody is asked to says so', (tester) async {
      final meeting = _copy(kept('talk')['$office/meetings/70']);
      final minutes = mapOf(meeting['data'])['minutes'] as Map;
      minutes['people'] = <Object>[];
      minutes['employees'] = <Object>[];
      final page = await _open(
        tester,
        (auth, filters) => MeetingScreen(70, auth: auth, filters: filters),
        {...kept('talk'), '$office/meetings/70': meeting},
      );

      expect(page.says('Nobody'), isTrue);
    });
  });

  group('governance', () {
    testWidgets('the only switch there is says that it is on', (tester) async {
      final now = _copy(kept('gov')['$office/emergency']);
      final data = now['data'] as Map;
      final one = {...mapOf(rowsOf(data['switches']).first), 'on': true, 'stopped': null};
      data['switches'] = [one];
      final page = await _open(
        tester,
        (auth, filters) => EmergencyScreen(auth: auth, filters: filters),
        {...kept('gov'), '$office/emergency': now},
      );

      expect(page.lines.any((line) => line.length < 5 && line.endsWith('On')), isTrue);
    });

    testWidgets('rights that are lent without an end say that they hold', (tester) async {
      final now = _copy(kept('gov')['$office/governance']);
      final data = now['data'] as Map;
      final one = mapOf(rowsOf(data['grants']).first);
      data['grants'] = [
        {
          ...one,
          'state': {'key': 'in_force', 'name': 'In force'},
          'ends_at': null,
        },
      ];
      final page = await _open(
        tester,
        (auth, filters) => GovernanceScreen(auth: auth, filters: filters),
        {...kept('gov'), '$office/governance': now},
      );

      expect(page.says('In force'), isTrue);
    });
  });
}
