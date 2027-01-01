/// What a page of the workforce tells in the states that are rare: work that waits and is late, an account with fewer
/// rights, a value nobody knows, a thing decided elsewhere. Each of these was said before the pages were thought anew,
/// and is said in their own design now.
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/load_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/emergency_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/governance_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/memory_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/memory_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/day_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/health_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/ops_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/schedules_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/tower_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employees_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/people_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/ask_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/projects_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/advice_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/performance_of_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/quality_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/meeting_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/give_work.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/mine_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/result_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/results_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/work_screen.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_memory_answers.dart';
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
  pages: {...everyPage, 'workforce.memory': 'open', 'workforce.memoryItem': 'open'},
  answers: answers,
  permissions: may,
  size: const Size(390, 7000),
);

Strings _english(WidgetTester tester) => Strings.of(tester.element(find.byType(Text).first));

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

    testWidgets('a value of before says itself that it is an estimate', (tester) async {
      final result = _copy(kept('work')['$office/results/9']);
      Json figure(String key, String value, {required bool isEstimate}) => {
        'key': key,
        'part': 'a',
        'label': {'en': 'Cash'},
        'value': value,
        'currency': 'KWD',
        'unit': 'money',
        'as_of': null,
        'unknown': null,
        'estimated': isEstimate,
        'said': null,
      };
      mapOf(result['data']).addAll({
        'figures': [
          figure('cash', '10.000', isEstimate: false),
          figure('cash.before', '75.000', isEstimate: true),
        ],
        'unknown': <Object>[],
      });
      final page = await _open(
        tester,
        (auth, filters) => ResultScreen(9, auth: auth, filters: filters),
        answers({'$office/results/9': result}),
      );

      expect(page.lines.where((one) => one.contains('75')).join('|'), contains('(estimated)'));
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

  group('people', () {
    testWidgets('somebody who reaches no office says so on the wall of all', (tester) async {
      final people = _copy(kept('people')['$office/people']);
      for (final one in rowsOf(mapOf(people['data'])['people'])) {
        mapOf(one['person'])['kind'] = 'person';
        one['reaches_the_office'] = false;
      }
      final page = await _open(
        tester,
        (auth, filters) => PeopleScreen(auth: auth, filters: filters),
        {...kept('people'), '$office/people': people},
      );

      expect(page.says('No longer reaches this office'), isTrue);
    });

    testWidgets('what nearly all of a list are is said where their levels differ', (tester) async {
      final all = _copy(kept('people')['$office/employees']);
      for (final (index, one) in rowsOf(all['data']).indexed) {
        one['level'] = 1 + index % 4;
        one['state'] = 'active';
      }
      final page = await _open(
        tester,
        (auth, filters) => EmployeesScreen(auth: auth, filters: filters),
        {
          ...kept('people'),
          '$office/now': kept('office')['$office/now']!,
          '$office/employees': all,
          '$office/performance': 500,
        },
      );

      expect(page.says('Unless it says otherwise: active'), isTrue);
    });

    testWidgets('what an employee has in hand stays where their measures cannot be read', (
      tester,
    ) async {
      final page = await _open(
        tester,
        (auth, filters) => EmployeeScreen(auth: auth, filters: filters, id: 13),
        {...kept('people'), '$office/performance/13': 500, '$office/performance': 500},
      );

      expect(page.says('Open'), isTrue);
      expect(page.lines, contains('2'));
      expect(page.says('Try again'), isTrue);
    });
  });

  group('operations', () {
    Map<String, Object> answers(Map<String, Object> over) => {
      for (final key in needsSomebody)
        '$office/tower/$key': {
          'data': <Object>[],
          'meta': {'count': key, 'kind': 'work', 'total': 0, 'page': 1, 'pages': 1},
        },
      '$office/now': kept('office')['$office/now']!,
      ...kept('ops'),
      ...over,
    };

    Json towerWith(Map<String, int> counts) {
      final tower = _copy(kept('ops')['$office/tower']);
      final all = mapOf(tower['data'])['counts'] as Map;
      for (final MapEntry(:key, :value) in counts.entries) {
        final [group, name] = key.split('.');
        (all[group] as Map)[name] = value;
      }
      return tower;
    }

    testWidgets('the tower says that nothing of what is wrong waits for the reader', (
      tester,
    ) async {
      final page = await _open(
        tester,
        (auth, filters) => TowerScreen(auth: auth, filters: filters),
        answers({
          '$office/tower': towerWith({'approvals.for_you': 0, 'quality.for_you': 0}),
        }),
      );

      expect(page.lines, contains('Nothing waits for you.'));
    });

    testWidgets('work nobody gave a reason for says in the tower where it stands', (tester) async {
      final stuck = _copy(kept('ops')['$office/tower/work.stuck']);
      rowsOf(stuck['data']).first
        ..['stage'] = 'needs_answer'
        ..['why'] = null;
      final page = await _open(
        tester,
        (auth, filters) => TowerScreen(auth: auth, filters: filters),
        answers({'$office/tower/work.stuck': stuck}),
      );

      expect(page.says('Needs an answer'), isTrue);
    });

    testWidgets('work with a reason of its own says where it stands as well', (tester) async {
      final stuck = _copy(kept('ops')['$office/tower/work.stuck']);
      rowsOf(stuck['data']).first
        ..['stage'] = 'needs_answer'
        ..['why'] = {'text': 'The bank has not written.', 'text_ar': 'لم يكتب المصرف.'};
      final page = await _open(
        tester,
        (auth, filters) => TowerScreen(auth: auth, filters: filters),
        answers({'$office/tower/work.stuck': stuck}),
      );

      expect(page.says('The bank has not written.'), isTrue);
      expect(page.says('needs an answer'), isTrue);
    });

    testWidgets('where only the first of many are read out, that is said', (tester) async {
      for (final (many, isSaid) in const [(4, true), (1, false)]) {
        final page = await _open(
          tester,
          (auth, filters) => TowerScreen(key: ValueKey(many), auth: auth, filters: filters),
          answers({
            '$office/tower': towerWith({
              for (final key in needsSomebody) key: key == 'work.stuck' ? many : 0,
            }),
          }),
        );

        expect(page.says('The first of them. Each number opens all it counted.'), isSaid);
      }
    });

    testWidgets('what was finished with a result opens its list', (tester) async {
      final page = await _open(
        tester,
        (auth, filters) => TowerScreen(auth: auth, filters: filters),
        answers({
          '$office/tower/work.done_with_a_result': kept('ops')['$office/tower/work.stuck']!,
        }),
      );

      await page.tap('4 of them with a result that passed their checks');
      expect(page.asked.any((one) => one.path.endsWith('/tower/work.done_with_a_result')), isTrue);
    });

    testWidgets('what failed today opens its whole list', (tester) async {
      final page = await _open(
        tester,
        (auth, filters) => DayScreen(auth: auth, filters: filters),
        answers(const {}),
      );

      expect(page.times('See all'), 3);
    });

    testWidgets('the health says of what is tried again that nothing stands still', (tester) async {
      final health = _copy(kept('ops')['$office/health']);
      (mapOf(health['data'])['models'] as Map)['state'] = 'closed';
      (health['data'] as Map)['left_in_peace'] = [
        {
          'skill': 'x',
          'names': {'en': 'Read the web', 'ar': 'قراءة الويب'},
          'until': '2026-12-22T10:00:00+00:00',
        },
      ];
      final page = await _open(
        tester,
        (auth, filters) => HealthScreen(auth: auth, filters: filters),
        answers({'$office/health': health}),
      );

      expect(page.lines, contains('Nothing stands still.'));
    });

    testWidgets('an office with no schedule keeps its quiet hours and what would fit it', (
      tester,
    ) async {
      final none = _copy(kept('ops')['$office/schedules']);
      none['data'] = <Object>[];
      (none['meta'] as Map)['total'] = 0;
      final page = await _open(
        tester,
        (auth, filters) => SchedulesScreen(auth: auth, filters: filters),
        answers({'$office/schedules': none}),
        may: const ['workforce.view', 'workforce.schedule'],
      );

      expect(page.says('22:00'), isTrue);
      expect(page.says('Kuwait Time'), isTrue);
      expect(page.says('Change quiet hours'), isTrue);
      expect(page.says('Use'), isTrue);
    });

    testWidgets(
      'a schedule that begins a project says so among those that begin one piece of work',
      (tester) async {
        final schedules = _copy(kept('ops')['$office/schedules']);
        final row = rowsOf(schedules['data']).firstWhere((one) => one['does'] == 'work');
        schedules['data'] = [
          {...row, 'does': 'project'},
          {...row, 'id': 71},
        ];
        final page = await _open(
          tester,
          (auth, filters) => SchedulesScreen(auth: auth, filters: filters),
          answers({'$office/schedules': schedules}),
          may: const ['workforce.view', 'workforce.schedule'],
        );

        expect(page.times('a project with a plan for several'), 1);
      },
    );
  });

  group('quality', () {
    testWidgets('an advice carried out leads, and that no other is there is said under it', (
      tester,
    ) async {
      final advice = _copy(kept('quality')['$office/quality/advice'])..['data'] = <Object>[];
      final page = await _open(
        tester,
        (auth, filters) => AdviceScreen(auth: auth, filters: filters, done: 4),
        {...kept('quality'), '$office/quality/advice': advice},
      );

      expect(page.says('In this office: nothing speaks for a change now. Counted over'), isTrue);
    });

    testWidgets('what was carried out is asked for again alone, and none of it is an answer', (
      tester,
    ) async {
      var asked = 0;
      final page = await _open(
        tester,
        (auth, filters) => AdviceScreen(auth: auth, filters: filters),
        {
          ...kept('quality'),
          '$office/quality/advice/carried-out': (Asked _) =>
              asked++ == 0 ? (500, const {'message': 'Not now.'}) : const {'data': <Object>[]},
        },
      );

      expect(asked, 2);
      expect(page.says('Nothing was carried out about an advice yet.'), isTrue);
    });

    testWidgets('what waits for the reader says which kind it is, why and since when', (
      tester,
    ) async {
      final quality = _copy(kept('quality')['$office/quality']);
      final named = rowsOf(mapOf(quality['data'])['needs_a_look']);
      named.last['kind'] = named.first['kind'];
      final page = await _open(
        tester,
        (auth, filters) => QualityScreen(auth: auth, filters: filters),
        {...kept('quality'), '$office/quality': quality},
      );

      expect(
        page.lines.where((line) => line.contains('Done by') && line.contains('asked for on')),
        isNotEmpty,
      );
      expect(page.says('The longest waiting first. Before it counts'), isTrue);
    });

    testWidgets('the reviews before this one say the reason they share', (tester) async {
      final page = await _open(
        tester,
        (auth, filters) => PerformanceOfScreen(12, auth: auth, filters: filters),
        kept('quality'),
      );

      expect(page.lines.where((line) => line.startsWith('Before it counts')), isNotEmpty);
    });
  });

  group('memory', () {
    const all = '$office/knowledge';
    Json meta(Map<String, int> waiting) => {
      ...knowledgeMeta,
      'total': 0,
      'counts': {
        'holds': {'company': 0, 'work': 0, 'employee': 0},
        'waiting': waiting,
      },
    };
    const none = {'company': 0, 'work': 0, 'employee': 0};

    testWidgets('an office that remembers nothing yet says for whom something can be kept', (
      tester,
    ) async {
      final page = await _open(
        tester,
        (auth, filters) => MemoryScreen(auth: auth, filters: filters),
        {
          ...memoryAnswers(),
          all: {'data': <Object>[], 'meta': meta(none)},
        },
      );

      expect(page.says('Nothing is remembered yet.'), isTrue);
      for (final layer in keptLayers) {
        expect(page.says(memorySay(_english(tester), 'layers.says.$layer')), isTrue, reason: layer);
      }
    });

    testWidgets('what is kept stands where what waits cannot be read', (tester) async {
      final page = await _open(
        tester,
        (auth, filters) => MemoryScreen(auth: auth, filters: filters),
        {
          ...memoryAnswers(),
          all: (Asked asked) => asked.query['view'] == 'waiting'
              ? 500
              : const {'data': knowledge, 'meta': knowledgeMeta},
        },
      );

      expect(page.says('waits for approval'), isTrue);
      expect(page.lines, contains('12'));
    });

    testWidgets('a log in which nobody looked at it yet says what it is and what it is about', (
      tester,
    ) async {
      final page = await _open(
        tester,
        (auth, filters) => MemoryScreen(
          auth: auth,
          filters: filters,
          start: const {'part': 'reads', 'knowledge_id': '7'},
        ),
        {
          ...memoryAnswers(),
          '$all/reads': const {
            'data': <Object>[],
            'meta': {'total': 0, 'current_page': 1, 'per_page': 25, 'last_page': 1},
          },
        },
      );

      expect(page.says('Only what concerns one item is shown.'), isTrue);
    });
  });

  group('the Chief of Staff', () {
    testWidgets('a project that is over says that it was urgent', (tester) async {
      final over = _copy(kept('chief')['$office/projects']);
      over['data'] = [
        {
          ...rowsOf(over['data']).first,
          'state': 'completed',
          'priority': 'urgent',
          'comes_first': {},
        },
      ];
      final page = await _open(
        tester,
        (auth, filters) =>
            ProjectsScreen(auth: auth, filters: filters, start: const {'state': 'over'}),
        {...kept('chief'), '$office/projects': over},
      );

      expect(page.says('urgent'), isTrue);
    });

    testWidgets('what keeps a plan from beginning is told under its question as well', (
      tester,
    ) async {
      final chief = kept('chief');
      final plan = _copy(chief['$office/ask']);
      final data = mapOf(plan['data'])
        ..['can_begin'] = false
        ..['question'] = mapOf(mapOf(chief['$office/ask?question'])['data'])['question'];
      for (final one in rowsOf(data['missing'])) {
        one['needed'] = true;
      }
      final page = await _open(tester, (auth, filters) => AskScreen(auth: auth, filters: filters), {
        ...chief,
        'POST $office/ask': plan,
      });

      await page.tap('Assess launching a hair care brand in Saudi Arabia');
      expect(page.says('One question first'), isTrue);
      expect(page.says('The plan cannot begin without this part.'), isTrue);
    });
  });

  group('costs', () {
    testWidgets('work that is all late is not followed by the word that nothing waits', (
      tester,
    ) async {
      final load = _copy(kept('cost')['$office/costs/load']);
      final data = mapOf(load['data'])..['overdue'] = 2;
      for (final one in rowsOf(data['next'])) {
        one['is_overdue'] = true;
      }
      final page = await _open(
        tester,
        (auth, filters) => LoadScreen(auth: auth, filters: filters),
        {...kept('cost'), '$office/costs/load': load},
      );

      expect(page.says('Nothing waits to begin.'), isFalse);
    });
  });
}
