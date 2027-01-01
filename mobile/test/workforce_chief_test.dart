/// The Chief of Staff on the phone: a request is a plan before anything is kept, one question at a time, and a
/// project offers exactly what the server lets.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/ask_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/plan_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/project_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/projects_screen.dart';

import 'legal_screen.dart';
import 'workforce_answers.dart' show wholeEmployee;
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _office = '/workforce/offices/21';

Widget _ask(AuthController auth, FiltersController filters) =>
    AskScreen(auth: auth, filters: filters);
Opens _project(int id) =>
    (auth, filters) => ProjectScreen(id, auth: auth, filters: filters);

final _pages = <String, Opens>{
  'asking': _ask,
  'projects': (auth, filters) => ProjectsScreen(auth: auth, filters: filters),
  'a project that waits': _project(4),
  'a project under way': _project(5),
  'a version': (auth, filters) => PlanVersionScreen(4, 1, auth: auth, filters: filters),
};

Map<String, Object> _projectWith(Json over) => {
  '$_office/projects/4': withData(kept('chief')['$_office/projects/4'], over),
};

void main() {
  final plan = kept('chief')['$_office/ask']!;
  final asks = kept('chief')['$_office/ask?question']!;

  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
  }) => openWorkforce(
    tester,
    page: page,
    pages: everyPage,
    answers: {...kept('chief'), 'POST $_office/ask': plan, ...answers},
    permissions: const ['workforce.view', 'workforce.assign'],
    size: const Size(390, 9000),
  );

  standsEverywhere(
    _pages,
    () => kept('chief'),
    permissions: const ['workforce.view', 'workforce.assign'],
    latin: RegExp(r'Project \d|Assess launching[^\n]*|Test reader|usual'),
  );

  group('asking', () {
    testWidgets('shows the plan and keeps nothing before it is asked for', (tester) async {
      final screen = await open(
        tester,
        _ask,
        answers: {
          'POST $_office/projects': (
            201,
            {'data': mapOf(kept('chief')['$_office/projects/4'])['data']},
          ),
        },
      );

      await screen.tap('Show the plan');
      expect(screen.says('Write what you need first.'), isTrue);
      await tester.enterText(find.byType(EditableText).first, 'Launch hair care');
      await screen.tap('Show the plan');

      expect(sentTo(screen, 'POST', '$_office/ask'), [
        {'request': 'Launch hair care'},
      ]);
      expect(sentTo(screen, 'POST', '$_office/projects'), isEmpty);
      await screen.tap('What was understood');
      expect(screen.says('You said it'), isTrue, reason: 'where it is known from');
      expect(screen.says('Nobody has the role Opportunity Scout'), isTrue);
      expect(screen.says('Waits for: What is known of the market'), isTrue);
      expect(screen.says('No cost: only the built-in engines work'), isTrue);
      // What bounds it and what it will not do lie under the line that says the cost.
      await screen.tap('Cost and limits');
      expect(screen.says('It pays nothing.'), isTrue);

      await screen.tap('Send the request');
      expect(sentTo(screen, 'POST', '$_office/projects'), [
        {'request': 'Launch hair care', 'known': <String, Object>{}},
      ]);
      expect(find.byType(ProjectScreen), findsOneWidget);
    });

    testWidgets('says the hour or the event it began by, as far as that is open', (tester) async {
      final came = {
        'kind': 'schedule',
        'names': {'en': 'Every Sunday at 08:00', 'ar': 'كل أحد الساعة 08:00'},
        'at': '2026-12-20T05:00:00+00:00',
        'to': null,
      };
      final screen = await open(tester, _project(4), answers: _projectWith({'came_from': came}));
      expect(screen.says('Came from'), isTrue);
      expect(screen.says('Every Sunday at 08:00'), isTrue);

      final closed = await open(
        tester,
        _project(4),
        answers: _projectWith({
          'came_from': {...came, 'kind': 'event', 'names': null},
        }),
      );
      expect(closed.says('Something this office heard of'), isTrue);
    });

    testWidgets('says what will not happen before anything is opened', (tester) async {
      final asking = await open(tester, _ask);
      await asking.tap('Will we be short of cash in the next two months?');
      expect(asking.times('It orders nothing.'), 1);
      await asking.tap('What was understood');
      expect(asking.times('It orders nothing.'), 1, reason: 'once, and not under the fold again');

      final project = await open(tester, _project(4));
      expect(project.says('Asked for, and it will not happen'), isTrue);
      expect(project.says('It orders nothing.'), isTrue);
    });

    testWidgets('gives a part to somebody else only by a press', (tester) async {
      final screen = await open(tester, _ask);

      await screen.tap('Will we be short of cash in the next two months?');
      await screen.tap('Give it to Sami');
      expect(sentTo(screen, 'POST', '$_office/ask').last, {
        'request': 'Will we be short of cash in the next two months?',
        'known': {
          'who': {'demand': 'd49'},
        },
      });
    });

    testWidgets('asks one question and takes its answer along', (tester) async {
      var told = false;
      final screen = await open(
        tester,
        _ask,
        answers: {
          'POST $_office/ask': (Asked request) {
            told = mapOf(request.body).containsKey('known');

            return told ? plan : asks;
          },
        },
      );

      await screen.tap('Assess launching a hair care brand in Saudi Arabia');
      expect(screen.says('One question first'), isTrue);
      expect(screen.says('Send the request'), isFalse);
      await screen.tap('Answer');
      expect(screen.says('Choose or write an answer.'), isTrue);
      await screen.tap('Which countries are meant?');
      await screen.tap('Kuwait');
      await screen.tap('Apply');
      await screen.tap('Answer');

      expect(told, isTrue);
      expect(mapOf(sentTo(screen, 'POST', '$_office/ask').last)['known'], {
        'countries': ['KW'],
      });
      expect(screen.says('One question first'), isFalse);
    });

    testWidgets('a model reads the request only behind its own button', (tester) async {
      final screen = await open(tester, _ask);

      await screen.tap('Will we be short of cash in the next two months?');
      expect(sentTo(screen, 'POST', '$_office/ask').map((one) => '$one'), isNot(contains('model')));
      await screen.tap('What was understood');
      await screen.tap('Try with an AI model');
      expect(mapOf(sentTo(screen, 'POST', '$_office/ask').last)['known'], {'model': true});
    });

    testWidgets('whoever may only read finds no field', (tester) async {
      final screen = await open(
        tester,
        _ask,
        answers: {
          '$_office/playbooks': {
            ...mapOf(kept('chief')['$_office/playbooks']),
            'meta': {'may': <String>[]},
          },
        },
      );

      expect(find.byType(EditableText), findsNothing);
      expect(screen.says('Show the plan'), isFalse);
    });
  });

  group('a project', () {
    testWidgets('begins by a yes to the version that was read', (tester) async {
      final screen = await open(
        tester,
        _project(4),
        answers: {
          'POST $_office/projects/4/accept': const {'data': <String, Object>{}},
        },
      );

      await screen.tap('Approve and begin');
      expect(
        screen.says('The parts are given to those named in it and the first begin at once.'),
        isTrue,
      );
      await screen.tap('Approve and begin');
      expect(sentTo(screen, 'POST', '$_office/projects/4/accept'), [
        {'number': 1, 'seen': 3},
      ]);
    });

    testWidgets('offers exactly what the server lets', (tester) async {
      final screen = await open(tester, _project(4), answers: _projectWith({'may': <String>[]}));

      for (final act in [
        'Approve and begin',
        'Ask for approval',
        'Refuse the plan',
        'Change the plan',
        'Call it off',
        'Leave it out',
        'Give it to Sami',
      ]) {
        expect(screen.lines, isNot(contains(act)));
      }
      expect(screen.says('It waits for somebody who may approve plans.'), isTrue);
    });

    testWidgets('that is decided on the board has no decision of its own', (tester) async {
      final screen = await open(
        tester,
        _project(4),
        answers: _projectWith({
          'state': 'to_decide',
          'proposed': null,
          'lies_with': {'kind': 'board', 'to': '/strategy/decisions/3'},
          'may': ['decide', 'cancel'],
        }),
      );

      expect(
        screen.says('The decision is taken on the decision board, and this page follows it.'),
        isTrue,
      );
      expect(screen.says('Accept the result'), isFalse);
      expect(screen.says('Do not accept it'), isFalse);
    });

    testWidgets('that changed meanwhile is read again and keeps what was typed', (tester) async {
      var seen = 3;
      final screen = await open(
        tester,
        _project(4),
        answers: {
          '$_office/projects/4': (Asked _) => withData(kept('chief')['$_office/projects/4'], {
            'may': ['refuse'],
            'seen': seen,
          }),
          'POST $_office/projects/4/refuse': (Asked _) {
            if (seen == 7) return const {'data': <String, Object>{}};
            seen = 7;

            return (
              409,
              {
                'message': 'It changed.',
                'details': [
                  {'en': 'It changed meanwhile.', 'ar': 'تغيّر في هذه الأثناء.'},
                ],
              },
            );
          },
        },
      );

      await screen.tap('Refuse the plan');
      await tester.enterText(find.byType(EditableText).last, 'Too dear');
      await screen.tap('Refuse the plan');
      expect(screen.says('It changed meanwhile.'), isTrue);
      expect(find.text('Too dear'), findsOneWidget);
      await screen.tap('Refuse the plan');

      expect(sentTo(screen, 'POST', '$_office/projects/4/refuse'), [
        {'number': 1, 'why': 'Too dear', 'seen': 3},
        {'number': 1, 'why': 'Too dear', 'seen': 7},
      ]);
    });

    testWidgets('names the Chief of Staff who follows it, with the way to them', (tester) async {
      final chief = mapOf(mapOf((kept('chief')['$_office/projects/5']! as Map)['data'])['chief']);
      final screen = await open(
        tester,
        _project(5),
        answers: {
          '$_office/deployments/${'${chief['id']}'.substring(1)}': {'data': wholeEmployee},
          '$_office/performance/12': {'data': <String, Object>{}},
          for (final rest in const ['orders', 'results']) '$_office/$rest': {'data': <Object>[]},
        },
      );
      await screen.tap('${chief['name']}');

      expect(find.byType(EmployeeScreen), findsOneWidget);
    });

    testWidgets('under way tells each part by its piece of work alone', (tester) async {
      final screen = await open(tester, _project(5));

      expect(screen.says('1 of 3'), isTrue);
      expect(screen.says('Left out'), isTrue);
      expect(screen.lines.where((line) => line.contains('%')), isEmpty);
    });
  });

  testWidgets('projects say how many are open and over', (tester) async {
    final screen = await open(tester, _pages['projects']!);

    expect(screen.says('Open (2)'), isTrue);
    expect(screen.says('Over (2)'), isTrue);
    expect(screen.says('no plan is in force yet'), isTrue);
    expect(screen.says('Ask for something'), isTrue);
    await screen.tap('Over (2)');
    expect(screen.asked.lastWhere((one) => one.path == '$_office/projects').query['state'], 'over');
  });

  testWidgets('a press on where projects stand shows those alone', (tester) async {
    final screen = await open(tester, _pages['projects']!);
    final stop = find.byWidgetPredicate(
      (one) => one is InkWell && one.onTap != null && '${one.key}'.contains('state:'),
    );
    final state = '${tester.widget(stop.first).key}'
        .split('state:')
        .last
        .replaceAll(RegExp("[^a-z_]"), '');

    expect(screen.says('Comes first'), isTrue);
    await tester.ensureVisible(stop.first);
    await tester.tap(stop.first);
    await tester.pumpAndSettle();
    expect(screen.asked.lastWhere((one) => one.path == '$_office/projects').query['state'], state);
    // In what was looked for the order says nothing.
    expect(screen.says('Comes first'), isFalse);
  });

  group('what goes along with a request', () {
    test('is put over what was settled before, one by one', () {
      expect(
        andKnown(
          {
            'who': {'a': 'd1', 'b': 'd2'},
            'without': ['c'],
            'fields': {
              'a': {'x': 1},
            },
          },
          {
            'who': {'b': 'd3'},
            'without': ['c', 'd'],
            'fields': {
              'a': {'y': 2},
            },
          },
        ),
        {
          'who': {'a': 'd1', 'b': 'd3'},
          'without': ['c', 'd'],
          'fields': {
            'a': {'x': 1, 'y': 2},
          },
        },
      );
    });

    test('is left behind where the words of a project are others', () {
      final project = mapOf(mapOf(kept('chief')['$_office/projects/4'])['data']);

      expect(changeFrom(project, {'request': wordsOfProject(project)}), isNull);
      expect(changeFrom(project, {'request': 'Another aim', 'because': ' New facts '}), {
        'request': 'Another aim',
        'because': 'New facts',
      });
      expect(
        mapOf(
          changeFrom(project, {
            'add': [
              {'method': 'market_picture', 'title': ''},
              {'method': 'market_picture', 'title': 'Prices'},
            ],
          })!['known'],
        )['add'],
        [
          {'key': 'added_1', 'method': 'market_picture'},
          {'key': 'added_2', 'method': 'market_picture', 'title': 'Prices'},
        ],
      );
    });
  });
}
