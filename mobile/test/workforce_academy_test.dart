/// The academy of an office on the phone: who passed is never worked out here, what was not run neither passed nor
/// failed, whoever wrote something does not approve it, and what was typed stands over a refusal and a change.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart' show ActBar;
import 'package:premier_dashboard/ui/screens/workforce/academy/academy_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/curriculum_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/exercise_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/exercises_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/feedback_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/learner_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/lesson_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/lessons_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/paper_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/papers_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/trial_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/result_screen.dart';

import 'legal_papers.dart' show fileHere, handsOver;
import 'legal_screen.dart';
import 'workforce_answers.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

Opens _learner(int id) =>
    (auth, filters) => LearnerScreen(id, auth: auth, filters: filters);
Opens _trial(int id) =>
    (auth, filters) => TrialScreen(id, auth: auth, filters: filters);
Opens _paper(int id) =>
    (auth, filters) => PaperScreen(id, auth: auth, filters: filters);
Opens _lesson(int id) =>
    (auth, filters) => LessonScreen(id, auth: auth, filters: filters);
Opens _lessons([Map<String, String> start = const {}]) =>
    (auth, filters) => LessonsScreen(auth: auth, filters: filters, start: start);
Widget _academy(AuthController auth, FiltersController filters) =>
    AcademyScreen(auth: auth, filters: filters);
Widget _papers(AuthController auth, FiltersController filters) =>
    PapersScreen(auth: auth, filters: filters);
Widget _exercises(AuthController auth, FiltersController filters) =>
    ExercisesScreen(auth: auth, filters: filters);
Widget _feedback(AuthController auth, FiltersController filters) =>
    FeedbackScreen(auth: auth, filters: filters);
Widget _result(AuthController auth, FiltersController filters) =>
    ResultScreen(9, auth: auth, filters: filters);

const _done = {'data': <String, Object>{}};

Json _of(Object? answer) => (answer! as Map).cast<String, dynamic>();
Json _record(String path) => _of(_of(kept('academy')['$office/$path'])['data']);
Map<String, Object> _with(String path, Map<String, Object?> over) =>
    withData(kept('academy')['$office/$path'], over);

/// A list of the academy with its first row told otherwise.
Json _firstOf(String path, Json over) {
  final answer = _of(kept('academy')['$office/$path']);
  final rows = rowsOf(answer['data']);

  return {
    ...answer,
    'data': [
      {...rows.first, ...over},
    ],
  };
}

(int, Object) _refused(String code, String en) => (
  422,
  {
    'message': en,
    'problems': [code],
    'details': [
      {'code': code, 'en': en, 'ar': 'مرفوض'},
    ],
  },
);
const _changed = (409, {'code': 'changed_meanwhile', 'message': 'It changed.'});

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
    List<String> permissions = const ['workforce.view', 'workforce.train', 'workforce.knowledge'],
  }) => openWorkforce(
    tester,
    page: page,
    pages: everyPage,
    permissions: permissions,
    answers: {...kept('quality'), ...kept('work'), ...kept('academy'), ...answers},
  );

  standsEverywhere(
    {
      'the academy': _academy,
      'an employee in it': _learner(12),
      'one that was never tested': _learner(14),
      'a test': _trial(5),
      'a test that runs': _trial(6),
      'papers': _papers,
      'a paper': _paper(33),
      'exercises': _exercises,
      'remarks': _feedback,
      'lessons': _lessons(),
      'a lesson': _lesson(61),
      'setting an exercise': (auth, filters) =>
          ExerciseForm('commerce', auth: auth, filters: filters),
      'what has to be known': (auth, filters) => CurriculumForm(auth: auth, filters: filters),
      'writing a lesson': _lessons(const {'result': '9', 'of': '4'}),
    },
    () => kept('academy'),
    permissions: const ['workforce.view', 'workforce.train', 'workforce.knowledge'],
    latin: RegExp('KWD|PDF|Word'),
  );

  group('who may use what', () {
    testWidgets('is said as the server says it, whatever the last test came to', (tester) async {
      final row = rowsOf(_of(kept('academy')['$office/academy'])['data']).first;
      final screen = await open(
        tester,
        _academy,
        answers: {
          '$office/academy': {
            ..._of(kept('academy')['$office/academy']),
            'data': [
              {
                ...row,
                // The last test went well, and the server lets nothing of it count.
                'trial': {
                  ..._record('academy/trials/5'),
                  'passed': true,
                  'verdict': {'key': 'passed', 'en': 'Passed', 'ar': 'ناجح'},
                },
                'holds': {
                  'was_tried': false,
                  'passed': null,
                  'covers': <Object>[],
                  'why': {
                    'key': 'terms_changed',
                    'en': 'Its terms changed since.',
                    'ar': 'تغيّرت شروطه.',
                  },
                },
              },
            ],
          },
        },
      );

      expect(screen.says('Not yet'), isTrue);
      expect(screen.says('Showed what they can do'), isFalse);
      expect(screen.says('Its terms changed since.'), isTrue);
      expect(screen.says('Uses no skill yet'), isTrue);
    });

    testWidgets('names the department of whoever was never tested', (tester) async {
      final never = {
        ...rowsOf(_of(kept('academy')['$office/academy'])['data']).last,
        'department': const {'id': 4, 'name': 'Sales', 'name_ar': 'المبيعات'},
      };
      final screen = await open(
        tester,
        _academy,
        answers: {
          '$office/academy': {
            ..._of(kept('academy')['$office/academy']),
            'data': [never],
          },
        },
      );
      expect(screen.says('Sales'), isTrue);
    });

    testWidgets('tells what it may not do yet, and what nobody tried beside what was tried', (
      tester,
    ) async {
      final all = rowsOf(_record('academy/employees/12')['skills']);
      final untried = [
        for (final one in rowsOf(all[1]['exercises'])) {...one, 'last': null},
      ];
      final screen = await open(
        tester,
        _learner(12),
        answers: {
          '$office/academy/employees/12': _with('academy/employees/12', {
            'skills': [
              all.first,
              {...all[1], 'exercises': untried},
              all.last,
            ],
          }),
        },
      );
      expect(screen.says('Not yet'), isTrue);
      expect(screen.lines.where((line) => line == 'Profitability').length, greaterThan(1));
      expect(screen.says('Exercises: 1, none tried yet'), isTrue);
      expect(screen.says('Not tried yet'), isFalse, reason: 'its skill says it');
    });

    testWidgets('one exercise nobody tried says so beside one that was tried', (tester) async {
      final all = rowsOf(_record('academy/employees/12')['skills']);
      final its = rowsOf(all.last['exercises']);
      final screen = await open(
        tester,
        _learner(12),
        answers: {
          '$office/academy/employees/12': _with('academy/employees/12', {
            'skills': [
              {
                ...all.last,
                'exercises': [
                  ...its,
                  {...its.first, 'last': null},
                ],
              },
            ],
          }),
        },
      );
      expect(screen.says('Not tried yet'), isTrue);
    });

    testWidgets('stands on the page of the employee, with what the office taught it', (
      tester,
    ) async {
      final screen = await open(
        tester,
        (auth, filters) => EmployeeScreen(id: 12, auth: auth, filters: filters),
        answers: {
          '$office/deployments/12': {'data': wholeEmployee},
          '$office/performance/12': performanceOfLayla,
          '$office/knowledge': const {'data': <Object>[], 'meta': <String, Object>{}},
        },
      );
      await screen.tap('Memory and performance');

      expect(screen.says('Passed in part'), isTrue);
      expect(screen.says('Profitability'), isTrue);
      expect(screen.says('Added by this office'), isTrue);
      await screen.tap('See what it can do');
      expect(screen.says('Exercises by skill'), isTrue);
    });
  });

  group('a test', () {
    testWidgets('tells what was not run apart from what was wrong, with why', (tester) async {
      final screen = await open(tester, _trial(5));

      expect(screen.says('What was not right'), isTrue);
      expect(screen.says('What was not run'), isTrue);
      expect(screen.says('Neither passed nor failed: it could not be tried here.'), isTrue);
      expect(screen.says('Wrong: 1, Not run: 1'), isTrue);
      expect(screen.lines, contains('Right'), reason: 'over what came as expected');
      // What was wrong is open already: expected beside what came.
      expect(screen.says('322.500 KWD'), isTrue);
      expect(screen.says('305.000 KWD'), isTrue);
      expect(screen.says('Nothing came'), isTrue);
    });

    testWidgets('that runs says that it may be left, and tells no result', (tester) async {
      final screen = await open(tester, _trial(6));

      expect(screen.says('You can leave this page.'), isTrue);
      for (final early in ['What was not right', 'Right: ', 'Wrong: ', 'May use']) {
        expect(screen.says(early), isFalse, reason: early);
      }
    });

    testWidgets('begins with the version that was read, and leads to itself', (tester) async {
      final screen = await open(
        tester,
        _learner(12),
        answers: {
          'POST $office/academy/employees/12/trials': {'data': _record('academy/trials/6')},
        },
      );
      await screen.tap('Test again');

      expect(sentTo(screen, 'POST', '$office/academy/employees/12/trials'), [
        {'version_id': 73},
      ]);
      expect(screen.says('You can leave this page.'), isTrue);
    });

    testWidgets('an advice leads to is begun by a person, and leads back to the advice', (
      tester,
    ) async {
      const key = 'aaaaaaaaaaaaaaaaaaaa';
      final kind = {'code': 'train', 'en': 'Train', 'ar': 'تدريب'};
      final begun = {
        ..._record('academy/trials/6'),
        'advice': {'kind': kind, 'to': '/workforce/performance/advice?done=9'},
      };
      final screen = await open(
        tester,
        (auth, filters) => LearnerScreen(12, auth: auth, filters: filters, advice: key),
        answers: {
          '$office/quality/advice/$key': {
            'data': {
              'key': key,
              'kind': kind,
              'because': [
                {'en': 'Five reviews asked for changes.', 'ar': 'خمس مراجعات طلبت تعديلات.'},
              ],
              'filled': <String, Object>{},
              'note': 'sealed',
            },
          },
          'POST $office/academy/employees/12/trials': {'data': begun},
          'POST $office/quality/advice/carried-out': {'data': <String, Object>{}},
          '$office/academy/trials/6': {'data': begun},
        },
      );
      await screen.settle();
      expect(screen.says('Five reviews asked for changes.'), isTrue);
      expect(sentTo(screen, 'POST', '$office/academy/employees/12/trials'), isEmpty);

      await screen.tap('Test again');
      await screen.settle();
      expect(sentTo(screen, 'POST', '$office/quality/advice/carried-out'), [
        {'note': 'sealed'},
      ]);
      expect(screen.says('From an advice: Train'), isTrue);
    });

    testWidgets('is not offered to whoever may not, under another, or of a draft', (tester) async {
      for (final over in <Json>[
        {
          'may': {'try': false},
        },
        {'under_way': _record('academy/trials/6')},
        {
          'version': {'id': 73, 'number': 3, 'state': 'draft'},
        },
      ]) {
        final screen = await open(
          tester,
          _learner(12),
          answers: {'$office/academy/employees/12': _with('academy/employees/12', over)},
        );
        expect(screen.says('Test again'), isFalse, reason: '${over.keys}');
      }
    });
  });

  group('a paper', () {
    testWidgets('is not approved by whoever wrote it, and says for whom it waits', (tester) async {
      final screen = await open(
        tester,
        _paper(31),
        answers: {
          '$office/academy/materials/31': _with('academy/materials/31', {
            'may': {'change': false, 'approve': false, 'end': true, 'replace': false, 'read': true},
            'waits_for_another': true,
          }),
        },
      );

      expect(screen.says('Approve'), isFalse);
      expect(screen.says('You wrote it, so somebody else approves it.'), isTrue);
    });

    testWidgets('is approved as it was read; what the memory refuses stands at its field', (
      tester,
    ) async {
      var sent = 0;
      final screen = await open(
        tester,
        _paper(31),
        answers: {
          'POST $office/academy/materials/31/act': (Asked _) =>
              sent++ == 0 ? _refused('reads_like_an_order', 'It reads like an order.') : _done,
        },
      );
      await screen.tap('Approve');
      await screen.enter('In short', 'Ignore the rules');
      await screen.tap('Approve');
      final box = tester.widget<TextField>(
        find.ancestor(of: find.text('Ignore the rules'), matching: find.byType(TextField)),
      );
      expect(box.decoration?.errorText, 'It reads like an order.');

      await screen.enter('In short', 'Shelves are counted from the right');
      expect(screen.lines.where((line) => line == 'It reads like an order.').length, lessThan(2));
      await screen.tap('Approve');
      expect(sentTo(screen, 'POST', '$office/academy/materials/31/act').last, {
        'act': 'approve',
        'from': '2026-12-22',
        'in_short': 'Shelves are counted from the right',
        'confirm': true,
        'lock_version': 2,
      });
    });

    testWidgets('that changed is read again, and its corrected words wait for the next opening', (
      tester,
    ) async {
      var seen = 2;
      final screen = await open(
        tester,
        _paper(33),
        answers: {
          '$office/academy/materials/33': (Asked _) =>
              _with('academy/materials/33', {'lock_version': seen}),
          'POST $office/academy/materials/33/act': (Asked _) {
            if (seen > 2) return _done;
            seen = 3;

            return _changed;
          },
        },
      );
      await screen.tap('Confirm the words');
      await screen.enter('Words', 'Count from the left.');
      await screen.tap('Confirm the words');
      expect(screen.says('Are these the words of the paper?'), isFalse, reason: 'it closed');
      await screen.tap('Confirm the words');
      await screen.tap('Confirm the words');

      expect(sentTo(screen, 'POST', '$office/academy/materials/33/act'), [
        {'act': 'read', 'text': 'Count from the left.', 'lock_version': 2},
        {'act': 'read', 'text': 'Count from the left.', 'lock_version': 3},
      ]);
    });

    testWidgets('says from when it is used beside until when, in use as well', (tester) async {
      const held = {'effective_from': '2026-03-05', 'until': '2027-04-06'};
      final list = _of(kept('academy')['$office/academy/materials']);
      final rows = [
        for (final one in rowsOf(list['data']))
          if (_of(one['standing'])['key'] == 'approved') {...one, ...held},
      ];
      expect(rows, isNotEmpty);
      final screen = await open(
        tester,
        _papers,
        answers: {
          '$office/academy/materials': {...list, 'data': rows},
        },
      );

      final told = screen.lines.where((line) => line.contains('In use from'));
      expect(told, isNotEmpty);
      expect(told.first, allOf(contains('5 Mar'), contains('6 Apr')));
    });

    testWidgets('is added as its words, step by step; a refusal opens the step it is about', (
      tester,
    ) async {
      var sent = 0;
      final screen = await open(
        tester,
        _papers,
        answers: {
          'POST $office/academy/materials': (Asked _) => sent++ == 0
              ? _refused('holds_a_secret', 'It holds a key.')
              : {'data': _record('academy/materials/33')},
        },
      );
      await screen.tap('Add a paper');
      await screen.tap('The words themselves');
      await screen.enter('Words', 'Shelves are counted.');
      await screen.tap('Go on');
      await screen.tap('Add a paper');
      expect(screen.says('This is needed first.'), isTrue, reason: 'no title yet');
      await screen.enter('Title', 'Counting');
      await screen.tap('Kind');
      await screen.tap('Procedure');
      expect(screen.says('Everybody in this office'), isTrue, reason: 'said, and not asked');
      await screen.tap('For whom');
      await screen.tap('For whom');
      await screen.tap('A department');
      await screen.tap('A department');
      await screen.tap('Finance');
      await screen.tap('Add a paper');

      expect(screen.says('It holds a key.'), isTrue);
      expect(
        find.text('Shelves are counted.'),
        findsOneWidget,
        reason: 'the step of the words is open',
      );
      await screen.enter('Words', 'Shelves are counted twice.');
      await screen.tap('Go on');
      await screen.tap('Add a paper');
      expect(sentTo(screen, 'POST', '$office/academy/materials').last, {
        'title': 'Counting',
        'kind': 'procedure',
        'language': 'en',
        'text': 'Shelves are counted twice.',
        'needs': <Object>[],
        'department_id': _record('departments')['departments'][0]['id'],
      });
      // It opens, since its words are read next.
      expect(screen.says('Confirm the words'), isTrue);
    });

    testWidgets('is opened from the list, says what becomes of it, and is sent', (tester) async {
      final list = await open(
        tester,
        _papers,
        answers: {
          'POST $office/academy/materials': {'data': _record('academy/materials/33')},
        },
      );
      await list.tap('Add a paper');
      expect(list.says('It stays a draft until somebody has read and approved it.'), isTrue);
      await list.tap('The words themselves');
      await list.enter('Words', 'Shelves are counted.');
      await list.tap('Go on');
      await list.enter('Title', 'Counting');
      await list.tap('Kind');
      await list.tap('Procedure');
      await list.tap('Add a paper');
      expect(sentTo(list, 'POST', '$office/academy/materials').single, {
        'title': 'Counting',
        'kind': 'procedure',
        'language': 'en',
        'text': 'Shelves are counted.',
        'needs': <Object>[],
      });
    });

    testWidgets('is opened as the newer version of one, holds what that one is, and is sent', (
      tester,
    ) async {
      final paper = await open(
        tester,
        _paper(31),
        answers: {
          '$office/academy/materials/31': _with('academy/materials/31', {
            'may': {'change': false, 'approve': false, 'end': true, 'replace': true, 'read': false},
            'for': const {
              'department': {'id': 3, 'name': 'Finance', 'name_ar': 'المالية'},
              'role': null,
              'employee': null,
            },
          }),
          'POST $office/academy/materials': {'data': _record('academy/materials/33')},
        },
      );
      await paper.tap('Add a newer version');
      expect(paper.says('A newer version of'), isTrue);
      expect(paper.says('The present one stays in use until the new one is approved.'), isTrue);
      await paper.tap('The words themselves');
      await paper.enter('Words', 'Returned within ten days.');
      await paper.tap('Go on');
      await paper.tap('Add a paper');
      final was = _record('academy/materials/31');
      expect(sentTo(paper, 'POST', '$office/academy/materials').single, {
        'title': was['title'],
        'kind': _of(was['kind'])['key'],
        'language': was['language'],
        'text': 'Returned within ten days.',
        'needs': was['needs'] ?? <Object>[],
        'department_id': 3,
        'replaces': 31,
      });
    });

    testWidgets('that came without a file and without words says it where that is chosen', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _papers,
        answers: {
          'POST $office/academy/materials': _refused('a_paper_or_its_words', 'One of the two.'),
        },
      );
      await screen.tap('Add a paper');
      await screen.tap('The words themselves');
      await screen.enter('Words', 'Shelves are counted.');
      await screen.tap('Go on');
      await screen.enter('Title', 'Counting');
      await screen.tap('Kind');
      await screen.tap('Procedure');
      await screen.tap('Add a paper');
      expect(screen.says('One of the two.'), isTrue);
    });

    testWidgets('that waits says what it is and for whom', (tester) async {
      final row = rowsOf(_of(kept('academy')['$office/academy/materials'])['data']).first;
      final screen = await open(
        tester,
        _papers,
        answers: {
          '$office/academy/materials': _firstOf('academy/materials', {
            'may': {..._of(row['may']), 'read': true},
            'for': const {
              'department': null,
              'role': {
                'key': 'store',
                'name': {'en': 'Storekeeper', 'ar': 'أمين المخزن'},
              },
              'employee': null,
            },
          }),
        },
      );
      expect(screen.says('Policy, Storekeeper'), isTrue);
    });

    testWidgets('says what comes after a step, and goes back to one by its piece of the line', (
      tester,
    ) async {
      final screen = await open(tester, _papers);
      await screen.tap('Add a paper');
      await screen.tap('The words themselves');
      await screen.enter('Words', 'Shelves are counted.');
      expect(screen.says('After this: What it is'), isTrue);
      await screen.tap('Go on');
      expect(screen.says('After this:'), isFalse);

      await tester.tap(find.bySemanticsLabel('What you have'));
      await tester.pumpAndSettle();
      expect(screen.says('Step 1 of 2'), isTrue, reason: 'the first step is open');
      expect(find.text('Shelves are counted.'), findsWidgets, reason: 'and holds what was typed');
    });

    testWidgets('is sent as a file with what was said of it', (tester) async {
      handsOver(ChosenFile(path: fileHere('count.pdf').path, name: 'count.pdf', bytes: 17));
      final screen = await open(
        tester,
        _papers,
        answers: {
          'POST $office/academy/materials': {'data': _record('academy/materials/33')},
        },
      );
      await screen.tap('Add a paper');
      await screen.tap('Choose from files');
      await screen.tap('Go on');
      expect(find.text('count'), findsWidgets, reason: 'a file has a name of its own');
      await screen.enter('Title', 'Counting');
      await screen.tap('Kind');
      await screen.tap('Procedure');
      await screen.send('Add a paper');

      expect(sentTo(screen, 'POST', '$office/academy/materials').single, {
        'title': 'Counting',
        'kind': 'procedure',
        'language': 'en',
        'file': 'count.pdf',
      });
    });
  });

  group('an exercise', () {
    testWidgets('goes out as the server keeps it, a month by its place in the calendar', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _exercises,
        answers: {'POST $office/academy/exercises': _done},
      );
      await screen.tap('Set an exercise');
      // What leaves something behind has no answer that could be reckoned beforehand.
      await screen.tap('Skill');
      expect(screen.says('Open a task'), isFalse);
      await screen.tap('Orders and delivery');
      await screen.tap('Go on');
      await screen.enter('Question', 'What came in last month?');
      await screen.tap('Go on');
      await screen.tap('Add another');
      await screen.tap('What to look at');
      await screen.tap('Sales');
      await screen.enter('What has to stand there', '830.000 KWD');
      await screen.tap('Add');
      await screen.enter('How you worked it out', '700.000 and 130.000');
      await screen.tap('Go on');
      await screen.tap('Set an exercise');

      expect(sentTo(screen, 'POST', '$office/academy/exercises'), [
        {
          'kind': 'arithmetic',
          'skill': 'commerce',
          'title': 'What came in last month?',
          'input': {'from': '@last.from', 'to': '@last.to'},
          'expects': [
            {'at': 'figure.revenue', 'is': '830.000 KWD'},
          ],
          'reckoning': '700.000 and 130.000',
        },
      ]);
    });

    testWidgets('changed by somebody else meanwhile keeps what was typed over it', (tester) async {
      final row = rowsOf(_of(kept('academy')['$office/academy/exercises'])['data']).first;
      var seen = row['lock_version'] as int;
      final first = seen;
      final screen = await open(
        tester,
        (auth, filters) => ExerciseForm('commerce', auth: auth, filters: filters, change: row),
        answers: {
          '$office/academy/exercises/${row['id']}': (Asked _) => {
            'data': {...row, 'lock_version': seen, 'reckoning': 'Theirs'},
          },
          'PUT $office/academy/exercises/${row['id']}': (Asked _) {
            if (seen > first) return _done;
            seen++;

            return _changed;
          },
        },
      );
      await screen.enter('Question', 'Mine?');
      await screen.tap('Go on');
      await screen.tap('Go on');
      await screen.tap('Change');
      expect(screen.says('What you typed is kept.'), isTrue);
      await screen.tap('Change');

      final sent = [
        for (final one in sentTo(screen, 'PUT', '$office/academy/exercises/${row['id']}')) _of(one),
      ];
      expect([for (final one in sent) one['title']], ['Mine?', 'Mine?']);
      expect([for (final one in sent) one['lock_version']], [first, first + 1]);
      expect(sent.last['reckoning'], 'Theirs');
    });

    testWidgets('and what has to be known are approved only where the server says so', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _exercises,
        answers: {
          '$office/academy/exercises': _firstOf('academy/exercises', {
            'may': {'change': true, 'approve': false, 'end': true, 'replace': false},
            'waits_for_another': true,
          }),
          'POST $office/academy/curricula/2/act': _done,
        },
      );
      // The acts stand open on the page: the one approval there is belongs to what has to be known.
      expect(find.text('Approve'), findsOneWidget);
      expect(find.text('Change'), findsWidgets);
      await screen.tap('Approve');
      await tester.tap(find.text('Approve').last);
      await screen.settle();
      expect(
        sentTo(screen, 'POST', '$office/academy/curricula/2/act').single,
        containsPair('act', 'approve'),
      );
    });

    testWidgets('and what has to be known say how they begin where there are none', (tester) async {
      const none = {
        'data': <Object>[],
        'links': {'next': null},
        'meta': {
          'current_page': 1,
          'last_page': 1,
          'total': 0,
          'may': {'teach': true},
        },
      };
      final screen = await open(
        tester,
        _exercises,
        answers: {'$office/academy/exercises': none, '$office/academy/curricula': none},
      );
      expect(tester.takeException(), isNull);
      expect(find.text('Set an exercise'), findsOneWidget);
      expect(screen.says('Nothing was put together yet.'), isTrue);
      await screen.tap('Put one together');
      expect(find.byType(CurriculumForm), findsOneWidget);
    });

    testWidgets('and a paper are put together as what has to be known', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => CurriculumForm(auth: auth, filters: filters),
        answers: {'POST $office/academy/curricula': _done},
      );
      await screen.tap('Go on');
      expect(screen.says('This is needed first.'), isTrue);
      await screen.enter('Name, in English', 'Before the season');
      await screen.tap('Go on');
      await screen.tap('Go on');
      await screen.enter('Days a test holds', '90');
      await screen.tap('Save');

      expect(sentTo(screen, 'POST', '$office/academy/curricula').single, {
        'title_en': 'Before the season',
        'title_ar': null,
        'knows': <Object>[],
        'materials': <Object>[],
        'exercises': <Object>[],
        'comes_first': <Object>[],
        'holds_days': 90,
      });
    });
  });

  group('a remark', () {
    final nothing = {
      'data': <Object>[],
      'meta': {'total': 0, 'current_page': 1, 'per_page': 50, 'last_page': 1},
    };

    testWidgets('is given in one touch where it was useful', (tester) async {
      final screen = await open(
        tester,
        _result,
        answers: {'$office/academy/feedback': nothing, 'POST $office/orders/4/feedback': _done},
      );
      await screen.tap('Useful');

      expect(sentTo(screen, 'POST', '$office/orders/4/feedback'), [
        {'verdict': 'useful', 'deliverable': 9},
      ]);
    });

    testWidgets('says why in the second, and nothing goes out without it', (tester) async {
      final screen = await open(
        tester,
        _result,
        answers: {'$office/academy/feedback': nothing, 'POST $office/orders/4/feedback': _done},
      );
      await screen.tap('Wrong');
      await screen.tap('Send');
      expect(sentTo(screen, 'POST', '$office/orders/4/feedback'), isEmpty);
      await screen.enter('What is wrong?', 'Returns are missing.');
      await screen.tap('Send');

      expect(sentTo(screen, 'POST', '$office/orders/4/feedback'), [
        {'verdict': 'wrong', 'deliverable': 9, 'reason': 'Returns are missing.'},
      ]);
    });

    testWidgets('of somebody else is no answer of this reader', (tester) async {
      final theirs = await open(
        tester,
        _result,
        answers: {
          '$office/academy/feedback': _firstOf('academy/feedback', {'is_mine': false}),
        },
      );
      expect(theirs.says('You said'), isFalse);
      expect(theirs.says('Useful'), isTrue);

      final mine = await open(tester, _result);
      expect(mine.says('You said'), isTrue);
      expect(mine.says('Useful'), isFalse);
      await mine.tap('Say something else');
      expect(mine.says('Useful'), isTrue);
    });

    testWidgets('stands under the results of a piece of work as well', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => OrderScreen(4, auth: auth, filters: filters),
        answers: {'$office/academy/feedback': nothing},
      );
      expect(screen.says('Was this right?'), isTrue);
    });

    testWidgets('becomes a correction, sent with what was read', (tester) async {
      final screen = await open(
        tester,
        _feedback,
        answers: {'POST $office/academy/feedback/41/review': _done},
      );
      expect(find.text('Is it right?'), findsOneWidget, reason: 'only where the server says so');
      await screen.tap('Yes');
      await screen.tap('A correction it remembers');
      await screen.enter('What the employee is to remember', 'Take the returns off first.');
      await screen.tap('Decide');

      expect(sentTo(screen, 'POST', '$office/academy/feedback/41/review'), [
        {
          'accepts': true,
          'becomes': 'correction',
          'text': 'Take the returns off first.',
          'lock_version': 1,
        },
      ]);
    });

    testWidgets('that is not right becomes nothing, and says so to whoever said it', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _feedback,
        answers: {'POST $office/academy/feedback/41/review': _done},
      );
      await screen.tap('No');
      expect(screen.says('What is to be made of it?'), isFalse);
      await screen.enter('A word to whoever said it', 'Returns are in it.');
      await screen.tap('Decide');

      expect(sentTo(screen, 'POST', '$office/academy/feedback/41/review'), [
        {'accepts': false, 'note': 'Returns are in it.', 'lock_version': 1},
      ]);
    });

    testWidgets('becomes an exercise, which answers it', (tester) async {
      final screen = await open(
        tester,
        _feedback,
        answers: {'POST $office/academy/feedback/41/review': _done},
      );
      await screen.tap('Yes');
      await screen.tap('An exercise');
      await screen.tap('Decide');
      expect(sentTo(screen, 'POST', '$office/academy/feedback/41/review'), isEmpty);
      await screen.tap('Skill');
      await screen.tap('Orders and delivery');
      await screen.tap('Go on');
      await screen.enter('Question', 'What came in?');
      await screen.tap('Go on');
      expect(screen.says('For whom'), isFalse, reason: 'it is for whoever the remark is about');
      await screen.tap('Add another');
      await screen.tap('What to look at');
      await screen.tap('How it ends');
      await screen.tap('How it has to end');
      await screen.tap('It says that nothing was found');
      await screen.tap('Add');
      await screen.enter('How you worked it out', 'There is none.');
      await screen.tap('Set an exercise');

      final sent = _of(sentTo(screen, 'POST', '$office/academy/feedback/41/review').single);
      expect(sent['becomes'], 'exercise');
      expect(sent['lock_version'], 1);
      expect(_of(sent['exercise'])['expects'], [
        {'at': 'state', 'is': 'nothing_found'},
      ]);
      expect(_of(sent['exercise']).containsKey('deployment_id'), isFalse);
    });

    testWidgets('is asked for by one who sees their own alone, and that is said', (tester) async {
      final screen = await open(
        tester,
        _feedback,
        answers: {
          '$office/academy/feedback': const {
            'data': <Object>[],
            'meta': {
              'total': 0,
              'current_page': 1,
              'last_page': 1,
              'may': {'teach': false},
            },
          },
        },
      );
      expect(screen.says('You see what you said yourself.'), isTrue);
    });

    testWidgets('about closed work tells no words of it and leads nowhere', (tester) async {
      final screen = await open(
        tester,
        _feedback,
        answers: {
          '$office/academy/feedback': _firstOf('academy/feedback', {
            'is_kept': true,
            'reason': null,
            'right_answer': null,
            'order': {'id': 4, 'title': null},
            'may': {'review': false},
          }),
        },
      );
      expect(screen.says('This is about work that is closed to you.'), isTrue);
      expect(screen.says('Nour'), isTrue, reason: 'whose work it was is no secret');
      expect(screen.says('Open the result'), isFalse);
      expect(screen.says('Answer it'), isFalse);
      expect(screen.says('Is it right?'), isFalse);
    });
  });

  group('a lesson', () {
    testWidgets('begins from a result and stays tied to it', (tester) async {
      final screen = await open(
        tester,
        _result,
        answers: {
          'POST $office/academy/lessons': {'data': _record('academy/lessons/60')},
        },
      );
      await screen.tap('Write a lesson from it');
      await screen.enter('Title', 'Soap');
      await screen.enter('What was advised', 'Order less.');
      await screen.tap('Go on');
      expect(screen.says('Result 9'), isTrue);
      await screen.tap('Go on');
      await screen.enter('What was measured', 'Net sales');
      await screen.enter('Unit', 'KWD');
      await screen.enter('Expected', '950.500');
      await screen.tap('Save');

      expect(sentTo(screen, 'POST', '$office/academy/lessons'), [
        {
          'title': 'Soap',
          'language': 'en',
          'recommended': 'Order less.',
          'assumed': <Object>[],
          'deliverable_id': 9,
          'order_id': 4,
          'decision_id': null,
          'measure': 'Net sales',
          'unit': 'KWD',
          'forecast': '950.500',
        },
      ]);
      // It opens, since it is reviewed next.
      expect(screen.says('Review'), isTrue);
    });

    testWidgets('is offered from a result only to whoever keeps knowledge', (tester) async {
      final screen = await open(tester, _result, permissions: const ['workforce.view']);
      expect(screen.says('Write a lesson from it'), isFalse);
    });

    testWidgets('that is changed keeps its ties, and its figures as they were', (tester) async {
      final screen = await open(
        tester,
        _lesson(61),
        answers: {'PUT $office/academy/lessons/61': _done},
      );
      await screen.act('Change');
      await screen.enter('Title', 'Soap again');
      await screen.tap('Go on');
      await screen.tap('Go on');
      await screen.tap('Save');

      final sent = _of(sentTo(screen, 'PUT', '$office/academy/lessons/61').single);
      expect(sent['title'], 'Soap again');
      expect(
        [
          for (final key in ['before', 'forecast', 'observed', 'unit']) sent[key],
        ],
        ['800', '1200', '950.5', 'KWD'],
      );
      expect([sent['deliverable_id'], sent['order_id'], sent['lock_version']], [9, 4, 3]);
    });

    testWidgets('can be written where nothing fits what the list is narrowed to', (tester) async {
      final screen = await open(
        tester,
        _lessons(const {'state': 'draft'}),
        answers: {
          '$office/academy/lessons': {
            ..._of(kept('academy')['$office/academy/lessons']),
            'data': <Object>[],
          },
        },
      );

      expect(screen.says('Nothing fits what is chosen.'), isTrue);
      await screen.tap('Write a lesson');
      expect(screen.says('What was advised'), isTrue);
    });

    testWidgets('names whose work it is about, and what the next step rests on', (tester) async {
      final rows = rowsOf(_of(kept('academy')['$office/academy/lessons'])['data']);
      Json told(Json row, String name, {bool isMine = false, Object? measure = 'Sales'}) => {
        ...row,
        'measure': measure,
        'employee': {..._of(row['employee']), 'name': name},
        if (!isMine) 'may': <String, Object>{},
      };
      final screen = await open(
        tester,
        _lessons(),
        answers: {
          '$office/academy/lessons': {
            ..._of(kept('academy')['$office/academy/lessons']),
            'data': [
              told(rows.first, 'Salem'),
              told(rows.last, 'Hessa', isMine: true),
              told({...rows.last, 'id': 62}, 'Laila', measure: null),
            ],
          },
        },
      );
      expect(screen.says('Salem'), isTrue, reason: 'of the one that leads');
      expect(screen.says('Hessa'), isTrue, reason: 'of the one that waits');
      expect(screen.says('Came: Not known yet'), isTrue);
      expect(screen.says('No figure was written down.'), isTrue, reason: 'of one in the list');
    });

    testWidgets('that lacks what came says so, and gives no difference', (tester) async {
      final screen = await open(tester, _lesson(60));
      expect(screen.times('Not known yet'), 2);
      expect(screen.lines.where((line) => RegExp(r'\b0\.000').hasMatch(line)), isEmpty);
    });

    testWidgets('is reviewed and proposed as it was read', (tester) async {
      final screen = await open(
        tester,
        _lesson(61),
        answers: {'POST $office/academy/lessons/61/act': _done},
      );
      await screen.tap('Propose it');
      await screen.tap('Propose it');
      await screen.act('Review');
      await screen.enter('What to do next time', 'Half of it.');
      await screen.tap('Review');

      expect(sentTo(screen, 'POST', '$office/academy/lessons/61/act'), [
        {'act': 'propose', 'lock_version': 3},
        {
          'cause': 'likely',
          'cause_note': null,
          'better': 'Half of it.',
          'act': 'review',
          'lock_version': 3,
        },
      ]);
    });

    testWidgets('has nothing to press where nothing may be done', (tester) async {
      for (final (may, buttons) in [(true, findsOneWidget), (false, findsNothing)]) {
        await open(
          tester,
          _lesson(61),
          answers: {
            '$office/academy/lessons/61': _with('academy/lessons/61', {
              'may': {
                for (final act in ['change', 'review', 'propose', 'end']) act: may,
              },
            }),
          },
        );
        expect(find.text('Propose it'), buttons);
        expect(find.byType(ActBar), buttons);
      }
    });
  });

  testWidgets('what belongs to another office is said not to be here', (tester) async {
    for (final (path, page, words) in [
      ('employees/12', _learner(12), 'This employee is not here'),
      ('trials/5', _trial(5), 'There is no such test'),
      ('lessons/61', _lesson(61), 'This lesson is not here'),
    ]) {
      final screen = await open(tester, page, answers: {'$office/academy/$path': 404});
      expect(screen.says(words), isTrue, reason: path);
    }
  });
}
