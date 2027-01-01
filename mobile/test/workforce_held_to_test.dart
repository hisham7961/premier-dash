/// What an advice, a form and a request hold to: the employee they were worked out for, the office they were begun in,
/// and the record as it stands now.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/curriculum_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/exercise_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/feedback_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/lesson_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/lessons_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/exercises_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/paper_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/approval_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/new_employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/studio_screen.dart';

import 'legal_screen.dart';
import 'workforce_answers.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';
import 'workforce_studio_answers.dart' show reem, studioAnswers;

Json _of(Object? a) => (a! as Map).cast<String, dynamic>();
const _finance = {'id': 3, 'name': 'Finance', 'name_ar': 'المالية'};
const _key = 'cccccccccccccccccccc';
Map<String, Object> _advice(Object filled) => {
  '$office/quality/advice/$_key': {
    'data': {
      'key': _key,
      'because': [
        {'en': 'Two skills were never used.', 'ar': 'لم تستخدم مهارتين.'},
      ],
      'filled': filled,
      'note': 'sealed',
    },
  },
  'POST $office/quality/advice/carried-out': {'data': <String, Object>{}},
};

const _done = {'data': <String, Object>{}};
const _refusal = {'message': 'x'};

void main() {
  late FiltersController its;
  Future<LegalScreen> open(
    WidgetTester tester,
    Widget Function(AuthController, FiltersController) page,
    Map<String, Object> answers,
  ) => openWorkforce(
    tester,
    page: (a, f) {
      its = f;
      return page(a, f);
    },
    pages: {
      ...everyPage,
      'workforce.studio': 'open',
      'workforce.studio.new': 'open',
      'workforce.studio.version': 'open',
      'workforce.employee': 'open',
      'workforce.employees': 'open',
    },
    size: const Size(420, 4200),
    permissions: const [
      'workforce.view',
      'workforce.train',
      'workforce.knowledge',
      'workforce.staff',
      'workforce.assign',
    ],
    answers: answers,
  );
  final academy = {...kept('quality'), ...kept('work'), ...kept('academy')};

  /// The same answers for the second office, which has nothing of its own.
  Map<String, Object> second(Map<String, Object> answers) => {
    for (final e in answers.entries)
      if (e.key.contains('/21/')) e.key.replaceFirst('/21/', '/22/'): e.value,
  };
  Json row(String path, Json over) => {
    ...rowsOf(_of(kept('academy')['$office/academy/$path'])['data']).first,
    ...over,
  };
  List<Json> sent(LegalScreen screen, String method, String path) => [
    for (final one in screen.asked)
      if (one.method == method && one.path == path) _of(one.body),
  ];

  group('an advice', () {
    testWidgets(
      'to specialise is written for the employee it was worked out for and offers nobody else',
      (tester) async {
        final studio = studioAnswers();
        final terms = {
          'skills': [
            {'key': 'commerce'},
          ],
        };
        final screen = await open(
          tester,
          (auth, filters) => StudioScreen(auth: auth, filters: filters, change: 13, advice: _key),
          {
            ...studio,
            ..._advice({'terms': terms}),
            '$office/deployments/13': {
              'data': {...wholeEmployee, 'id': 13, 'name': 'Salem', 'lock_version': 6},
            },
            'POST $office/deployments/13/versions': {
              'data': {'id': reem},
            },
          },
        );
        await screen.settle();
        expect(screen.says('Two skills were never used.'), isTrue);
        expect(screen.lines, contains('Salem'));
        expect(screen.lines, isNot(contains('Mariam')));

        await screen.tap('Write it');
        expect(sent(screen, 'POST', '$office/deployments/13/versions').single, {
          'lock_version': 6,
          'terms': terms,
        });
        expect(sent(screen, 'POST', '$office/quality/advice/carried-out').single, {
          'note': 'sealed',
        });
      },
    );

    for (final (what, left, says) in [
      ('says that it is handed over once nothing stays', <Object>[], null),
      (
        'tells which pieces stayed and why',
        <Object>[
          {
            'order': {'title': 'Count the stock', 'title_ar': null},
            'why': [
              {'en': 'It is being worked on right now.', 'ar': 'يُعمل عليه الآن.'},
            ],
          },
        ],
        'It is being worked on right now.',
      ),
    ]) {
      testWidgets('to hand over $what', (tester) async {
        final screen = await open(
          tester,
          (auth, filters) =>
              EmployeeScreen(auth: auth, filters: filters, id: 12, act: 'hand_over', advice: _key),
          {
            ...academy,
            '$office/departments': departmentsAnswer,
            '$office/employees': employeesAnswer,
            '$office/deployments/12': {'data': wholeEmployee},
            '$office/people': peopleAnswer,
            '$office/colleagues/7': wholePerson(),
            '$office/deployments/12/history': historyOfLayla,
            '$office/deployments/12/officer': officerOfLayla,
            '$office/performance/12': performanceOfLayla,
            '$office/knowledge': const {'data': <Object>[], 'meta': <String, Object>{}},
            '$office/people/candidates': candidatesAnswer,
            ..._advice({
              'to': 'u7',
              'orders': [
                {'id': 31, 'title': 'Count the stock', 'title_ar': null, 'ticked': true},
              ],
            }),
            'POST $office/deployments/12/hand-over': {
              'data': {'left': left},
            },
          },
        );
        await screen.settle();
        await screen.enter('What is done so far', 'Half of it');
        await screen.tap('Hand over');
        final bars = [
          for (final bar in tester.widgetList<SnackBar>(find.byType(SnackBar)))
            (bar.content as Text).data,
        ];

        expect(bars, says == null ? ['Handed over'] : isEmpty);
        if (says != null) expect(screen.says(says), isTrue);
        expect(sent(screen, 'POST', '$office/quality/advice/carried-out'), hasLength(1));
      });
    }

    testWidgets('stands on a page for as long as its office is the one in view', (tester) async {
      final studio = studioAnswers();
      final screen = await open(
        tester,
        (auth, filters) => NewEmployeeScreen(
          auth: auth,
          filters: filters,
          from: const {'copy_of_deployment_id': 12},
          advice: _key,
        ),
        {...studio, ...second(studio), ..._advice(<String, Object>{})},
      );
      await screen.settle();
      expect(screen.says('Two skills were never used.'), isTrue);
      expect(its.workforce.office?['id'], 21);

      its.workforce.choose('22');
      await screen.settle();
      expect(screen.says('Two skills were never used.'), isFalse);
      expect([
        for (final one in screen.asked)
          if (one.path.startsWith('/workforce/offices/22/')) '${one.url}',
      ], everyElement(isNot(contains('copy_of_deployment_id'))));
    });
  });

  group('a form', () {
    testWidgets('stays in the office it was begun in with what was typed', (tester) async {
      final one = row('exercises', const {});
      final screen = await open(
        tester,
        (auth, filters) => ExerciseForm('commerce', auth: auth, filters: filters, change: one),
        {
          ...academy,
          ...second(kept('academy')),
          '$office/academy/exercises/${one['id']}': {'data': one},
          'PUT $office/academy/exercises/${one['id']}': _done,
        },
      );
      await screen.enter('Question', 'Typed a long time');
      its.workforce.choose('22');
      await screen.settle();
      expect(screen.says('First Trading'), isTrue);
      expect(screen.says('Second Retail'), isFalse);

      await screen.tap('Go on');
      await screen.tap('Go on');
      await screen.tap('Change');
      expect(
        sent(screen, 'PUT', '$office/academy/exercises/${one['id']}').single['title'],
        'Typed a long time',
      );
      expect(screen.asked.where((one) => one.path.startsWith('/workforce/offices/22/')), isEmpty);
    });

    testWidgets('does not open while the departments cannot be read, and may be tried again', (
      tester,
    ) async {
      final one = row('exercises', {
        'for': {'department': _finance, 'role': null, 'employee': null},
      });
      var isBack = false;
      final screen = await open(
        tester,
        (auth, filters) => ExerciseForm('commerce', auth: auth, filters: filters, change: one),
        {
          ...academy,
          '$office/academy/exercises/${one['id']}': {'data': one},
          '$office/departments': (Asked _) => isBack ? departmentsAnswer : (500, _refusal),
        },
      );
      expect(screen.lines, isNot(contains('Go on')));
      isBack = true;
      await screen.tap('Try again');
      expect(screen.lines, contains('Go on'));
    });

    testWidgets('keeps for whom something is where the reader may not read the departments', (
      tester,
    ) async {
      final paper = {
        ..._of(_of(academy['$office/academy/materials/31'])['data']),
        'for': {'department': _finance, 'role': null, 'employee': null},
        'may': {'replace': true},
      };
      final screen = await open(
        tester,
        (auth, filters) => PaperScreen(31, auth: auth, filters: filters),
        {
          ...academy,
          '$office/academy/materials/31': {'data': paper},
          '$office/departments': (403, _refusal),
          'POST $office/academy/materials': {'data': paper},
        },
      );
      await screen.tap('Add a newer version');
      await screen.tap('The words themselves');
      await screen.enter('Words', 'Salaries are paid on the 25th.');
      await screen.tap('Go on');
      expect(screen.lines, contains('Finance'));
      await screen.tap('Add a paper');
      expect(sent(screen, 'POST', '$office/academy/materials').single['department_id'], 3);
    });

    testWidgets(
      'of what has to be known names a paper that has ended, and says that others are closed',
      (tester) async {
        final one = row('curricula', {
          'materials': [
            {
              'id': 77,
              'title': 'Counting by hand',
              'state': {'key': 'ended', 'en': 'Ended', 'ar': 'انتهى'},
            },
          ],
          'papers_closed_to_you': 2,
          'lock_version': 3,
        });
        final screen = await open(
          tester,
          (auth, filters) => CurriculumForm(auth: auth, filters: filters, change: one),
          {
            ...academy,
            // It stands on no first page, and somebody changed it since.
            '$office/academy/curricula': const {'data': <Object>[], 'meta': <String, Object>{}},
            '$office/academy/curricula/${one['id']}': {
              'data': {...one, 'lock_version': 4},
            },
            'PUT $office/academy/curricula/${one['id']}': _done,
          },
        );
        await screen.tap('Go on');
        expect(screen.says('Counting by hand'), isTrue);
        expect(screen.lines, isNot(contains('77')));
        expect(screen.says('2 more papers that are closed to you belong to it'), isTrue);
        await screen.tap('Go on');
        await screen.tap('Save');
        final said = sent(screen, 'PUT', '$office/academy/curricula/${one['id']}').single;
        expect(
          [said['materials'], said['lock_version']],
          [
            [77],
            4,
          ],
        );
      },
    );

    testWidgets('of a lesson says at the day itself which one is still to come', (tester) async {
      for (final (decided, observed, at) in [
        ('2027-05-01', '2026-12-05', 'Decided on'),
        ('2026-12-05', '2027-05-01', 'Seen on'),
      ]) {
        final one = {
          ..._of(_of(academy['$office/academy/lessons/61'])['data']),
          'decided_on': decided,
          'observed_on': observed,
        };
        final screen = await open(
          tester,
          (auth, filters) => LessonForm(auth: auth, filters: filters, change: 61),
          {
            ...academy,
            '$office/academy/lessons/61': {'data': one},
            'PUT $office/academy/lessons/61': (
              422,
              {
                'message': 'x',
                'problems': ['this_day_is_to_come'],
                'details': [
                  {
                    'code': 'this_day_is_to_come',
                    'en': 'It is still to come.',
                    'ar': 'لم يأتِ بعد.',
                  },
                ],
              },
            ),
          },
        );
        await screen.enter('Title', 'Mine');
        await screen.tap('Go on');
        await screen.tap('Go on');
        await screen.tap('Save');
        final lines = screen.lines;
        expect(screen.says('It is still to come.'), isTrue, reason: at);
        expect(lines.any((line) => line.startsWith(at)), isTrue, reason: '$at: $lines');
      }
    });
  });

  testWidgets('a curriculum says how many of its papers are closed to the reader', (tester) async {
    final screen = await open(
      tester,
      (auth, filters) => ExercisesScreen(auth: auth, filters: filters),
      {
        ...academy,
        '$office/academy/curricula': {
          ..._of(academy['$office/academy/curricula']),
          'data': [
            row('curricula', {'papers_closed_to_you': 1}),
          ],
        },
      },
    );
    expect(screen.says('One more paper that is closed to you belongs to it'), isTrue);
  });

  Json lessonAsked({required bool isTheSame}) {
    final base = _of(_of(kept('gov')['$office/approvals/8'])['data']);
    return {
      ...base,
      'id': 40,
      'operation': {
        'key': 'workforce.lesson.adopt',
        'name': 'Adopt a lesson',
        'name_ar': 'اعتماد درس',
      },
      'title': 'Season stock',
      'asked': [
        {
          'label': {'en': 'Purpose', 'ar': 'اطلب قبل الموسم.'},
          'kind': 'text',
          'text': {'en': 'Order six weeks earlier.', 'ar': 'اطلب قبل الموسم.'},
        },
      ],
      'about': {
        'kind': 'lesson',
        ..._of(_of(kept('academy')['$office/academy/lessons/61'])['data']),
        'is_the_same': isTheSame,
      },
    };
  }

  group('a request to adopt a lesson', () {
    testWidgets('tells the whole lesson, whether it changed since, and the way to it', (
      tester,
    ) async {
      for (final isTheSame in [true, false]) {
        final screen = await open(
          tester,
          (auth, filters) => OfficeApprovalScreen(40, auth: auth, filters: filters),
          {
            ...academy,
            '$office/approvals/40': {'data': lessonAsked(isTheSame: isTheSame)},
          },
        );
        for (final words in [
          'طلب ضعف كمية الصابون.',
          '1,200',
          '950.5',
          'Likely',
          'Open the lesson',
        ]) {
          expect(screen.says(words), isTrue, reason: words);
        }
        expect(
          screen.says('The lesson has changed since this was asked.'),
          !isTheSame,
          reason: 'the same: $isTheSame',
        );
      }
    });

    testWidgets('that changed keeps the reason that was written for turning it down', (
      tester,
    ) async {
      final screen = await open(
        tester,
        (auth, filters) => OfficeApprovalScreen(40, auth: auth, filters: filters),
        {
          ...academy,
          '$office/approvals/40': {'data': lessonAsked(isTheSame: true)},
          'POST $office/approvals/40/refuse': (409, {'code': 'changed_meanwhile', 'message': 'x'}),
        },
      );
      await screen.tap('Turn down');
      await screen.enter('Reason', 'The season is over');
      await screen.tap('Turn down');
      expect(screen.says('It changed since you read it'), isTrue);
      await screen.tap('Turn down');
      expect(find.text('The season is over'), findsOneWidget);
    });
  });

  for (final (name, page) in <(String, Widget Function(AuthController, FiltersController))>[
    (
      'lessons',
      (auth, filters) =>
          LessonsScreen(auth: auth, filters: filters, start: const {'deployment_id': '12'}),
    ),
    (
      'feedback',
      (auth, filters) => FeedbackScreen(
        auth: auth,
        filters: filters,
        start: const {'order': '4', 'deployment_id': '12'},
      ),
    ),
  ]) {
    Iterable<Map<String, String>> asked(LegalScreen screen, int office) => [
      for (final one in screen.asked)
        if (one.path == '/workforce/offices/$office/academy/$name') one.query,
    ];

    testWidgets('$name of one employee are asked for in the office of that employee only', (
      tester,
    ) async {
      final screen = await open(tester, page, {...academy, ...second(kept('academy'))});
      expect(asked(screen, 21).single, containsPair('deployment_id', '12'));
      its.workforce.choose('22');
      await screen.settle();
      expect(
        asked(screen, 22).single.keys,
        isNot(anyOf(contains('deployment_id'), contains('order'))),
      );
    });

    testWidgets('$name of one employee say so, and all of them are one touch away', (tester) async {
      final screen = await open(tester, page, academy);
      await screen.tap('Show everything');
      expect(asked(screen, 21).last.keys, isNot(contains('deployment_id')));
      expect(screen.says('Show everything'), isFalse);
    });

    testWidgets('$name of one employee that cannot be read keep the way to all of them', (
      tester,
    ) async {
      final screen = await open(tester, page, {...academy, '$office/academy/$name': 500});
      await screen.tap('Show everything');
      expect(asked(screen, 21).last.keys, isNot(contains('deployment_id')));
    });
  }
}
