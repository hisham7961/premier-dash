/// The tower, the list behind each of its numbers, the day, the schedules and the health of an office on the phone:
/// what needs somebody first, no unknown told as nought, a schedule as a sentence with its next times by the clock of
/// the place, and an old answer that says how old it is.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/last_answers.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/count_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/day_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/health_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/ops_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/schedule_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/schedules_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/set_schedule.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/tower_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

Widget _tower(AuthController auth, FiltersController filters) =>
    TowerScreen(auth: auth, filters: filters);
Widget _day(AuthController auth, FiltersController filters) =>
    DayScreen(auth: auth, filters: filters);
Widget _schedules(AuthController auth, FiltersController filters) =>
    SchedulesScreen(auth: auth, filters: filters);
Widget _health(AuthController auth, FiltersController filters) =>
    HealthScreen(auth: auth, filters: filters);
Widget _adding(AuthController auth, FiltersController filters) =>
    SetScheduleScreen(auth: auth, filters: filters);
Opens _count(String count) =>
    (auth, filters) => CountScreen(count, auth: auth, filters: filters);
Opens _schedule(int id) =>
    (auth, filters) => ScheduleScreen(id, auth: auth, filters: filters);
Opens _part(String show) =>
    (auth, filters) => SchedulesScreen(auth: auth, filters: filters, start: {'show': show});

Json _of(Object? answer) => (answer! as Map).cast<String, dynamic>();
Json _record(String path) => _of(_of(kept('ops')['$office/$path'])['data']);

/// The tower with some of its numbers told otherwise.
Json _towerWith(Json counts, {Json over = const {}}) {
  final before = _of(_record('tower')['counts']);

  return withData(kept('ops')['$office/tower'], {
    'counts': {
      for (final MapEntry(:key, :value) in before.entries)
        key: {..._of(value), ...?counts[key] as Json?},
    },
    ...over,
  });
}

/// What the web's tests are given, with an empty list behind each number they give none of.
Map<String, Object> _answers() => {
  for (final key in needsSomebody)
    '$office/tower/$key': {
      'data': <Object>[],
      'meta': {
        'count': key,
        'kind': 'work',
        'total': 0,
        'page': 1,
        'pages': 1,
        'as_of': '2026-12-22T09:00:00+00:00',
      },
    },
  '$office/now': kept('office')['$office/now']!,
  ...kept('ops'),
};

/// Every number of what needs somebody at nought.
final _calm = <String, dynamic>{
  for (final key in needsSomebody)
    key.split('.').first: {
      for (final other in needsSomebody)
        if (other.split('.').first == key.split('.').first) other.split('.').last: 0,
    },
};

Future<Object> _offline(Asked _) => Future<Object>.error(http.ClientException('No connection'));

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
    List<String> permissions = const ['workforce.view', 'workforce.schedule'],
    String locale = 'en',
    Map<String, String>? pages,
  }) => openWorkforce(
    tester,
    page: page,
    pages: pages ?? everyPage,
    answers: {..._answers(), ...answers},
    permissions: permissions,
    locale: locale,
    size: const Size(390, 9000),
  );

  /// Asks for the page again, as a pull does.
  Future<void> again(WidgetTester tester, LegalScreen screen) async {
    SectionedPage.refresh(tester.element(find.byWidgetPredicate((one) => one is AsyncSection).last))
        .ignore();
    await screen.settle();
  }

  tearDown(() => LastAnswers.now = DateTime.now);

  standsEverywhere(
    {
      'the tower': _tower,
      'the list behind stuck work': _count('work.stuck'),
      'the list behind the employees': _count('employees.at_work'),
      'the list behind the approvals': _count('approvals.for_you'),
      'the list behind the reviews': _count('quality.for_you'),
      'the day': _day,
      'the schedules': _schedules,
      'the days ahead': _part('coming'),
      'the events': _part('heard'),
      'a schedule that is on': _schedule(4),
      'a schedule that was proposed': _schedule(7),
      'a schedule that was paused': _schedule(5),
      'setting a schedule': _adding,
      'the health': _health,
    },
    _answers,
    permissions: const ['workforce.view', 'workforce.schedule', 'workforce.administer'],
    latin: RegExp(
      r'Compare the prices of three rivals|Cash of the next month|The week of sales|Call the landlord|Read the price lists|Renew the licence|A second shop|What the new rule means|Work of Omar Adel|Nura Salem, version 3|Huda Nasser|Omar Adel|Nura Salem|[A-Z][a-z]+ [A-Z][a-z]+|KWD|Not before the audit|\bHN\b|\bSH\b',
    ),
  );

  group('an open page', () {
    for (final (name, path, page) in [
      ('the tower', '$office/tower', _tower),
      ('the day', '$office/day', _day),
      ('the health', '$office/health', _health),
    ]) {
      testWidgets('of $name is read again each minute, for as long as it is open', (tester) async {
        final screen = await open(tester, page);
        int asked() => screen.asked.where((one) => one.path == path).length;
        for (var minute = 1; minute <= 4; minute++) {
          expect(asked(), minute);
          await tester.pump(const Duration(seconds: 61));
          await screen.settle();
        }
        expect(asked(), 5);
      });
    }
  });

  group('the tower', () {
    testWidgets('begins with what needs somebody, each with its reason, its age and one act', (
      tester,
    ) async {
      const gone = (404, {'message': 'Not here'});
      final screen = await open(
        tester,
        _tower,
        answers: {'$office/approvals/7': gone, '$office/approvals/8': gone},
      );

      expect(
        screen.lines.indexWhere((line) => line == 'Needs somebody now'),
        lessThan(screen.lines.indexWhere((line) => line == 'AI employees')),
      );
      // What only the reader can answer stands before all else.
      expect(
        screen.lines.indexWhere((line) => line.contains('Nura Salem, version 3')),
        lessThan(screen.lines.indexWhere((line) => line == 'Compare the prices of three rivals')),
      );
      expect(screen.says('It waits for your answer.'), isTrue);
      expect(
        screen.lines.where(
          (line) => RegExp(r'\bfor (\d+|an?) ', caseSensitive: false).hasMatch(line),
        ),
        isNotEmpty,
      );
      await screen.tap('Read it and decide');
      expect(screen.asked.last.path, startsWith('$office/'));
      expect(screen.asked.any((one) => one.path.startsWith('$office/approvals/')), isTrue);
    });

    testWidgets(
      'names the first of each number that waits for the reader, and each opens its page',
      (tester) async {
        const gone = (404, {'message': 'Not here'});
        final requests = rowsOf(_of(kept('ops')['$office/tower/approvals.for_you'])['data']);
        final screen = await open(tester, _tower, answers: {'$office/approvals/8': gone});

        expect(requests, hasLength(2));
        for (final one in requests) {
          expect(screen.says('${one['title']}'), isTrue, reason: '${one['title']}');
        }
        expect(screen.says('You were asked to review it.'), isTrue);
        expect(
          screen.asked
              .where((one) => one.path.endsWith('.for_you'))
              .map((one) => one.query['per_page']),
          everyElement('3'),
        );

        await screen.tap('${requests.last['title']}');
        expect(screen.asked.any((one) => one.path == '$office/approvals/8'), isTrue);
      },
    );

    testWidgets('names every request behind the number, and each opens its page', (tester) async {
      const gone = (404, {'message': 'Not here'});
      final requests = rowsOf(_of(kept('ops')['$office/tower/approvals.for_you'])['data']);
      for (final one in requests) {
        final own = '$office/approvals/${one['id']}';
        final screen = await open(tester, _count('approvals.for_you'), answers: {own: gone});

        expect(screen.says('Requests of this office you may answer.'), isTrue);
        await screen.tap('${one['title']}');
        expect(screen.asked.any((asked) => asked.path == own), isTrue);
      }
    });

    testWidgets('reads out the others where one list does not come', (tester) async {
      final screen = await open(
        tester,
        _tower,
        answers: {
          '$office/tower/approvals.for_you': const (403, {'message': 'Refused'}),
        },
      );

      expect(screen.says('Compare the prices of three rivals'), isTrue);
      expect(screen.says('Requests for you to decide'), isTrue);
    });

    testWidgets('leads each number to the list it counts, asked for by the same query', (
      tester,
    ) async {
      final screen = await open(tester, _tower);

      await screen.tap('Stuck');
      expect(
        screen.asked.where((one) => one.path == '$office/tower/work.stuck' && one.query.isEmpty),
        isNotEmpty,
      );
      // As many lines as the number said, that included which the reader may not see.
      expect(screen.lines, contains('3'));
      expect(screen.says('Compare the prices of three rivals'), isTrue);
      expect(screen.says('Cash of the next month'), isTrue);
      expect(screen.says('Work you may not see'), isTrue);
      expect(screen.says('Load more'), isFalse);
    });

    testWidgets('says what nobody counted, and never as nought', (tester) async {
      final screen = await open(
        tester,
        _tower,
        answers: {
          '$office/tower': withData(
            _towerWith({
              'employees': {'at_work': null},
            }),
            {
              'counts': {
                ..._of(_record('tower')['counts']),
                'employees': {
                  ..._of(_of(_record('tower')['counts'])['employees']),
                  'at_work': null,
                },
                'quality': null,
              },
              'not_counted': [
                {
                  'group': 'quality',
                  'why': {
                    'en': 'You may not see reviews.',
                    'ar': 'لا يمكنك الاطلاع على المراجعات.',
                  },
                },
              ],
            },
          ),
        },
      );

      expect(screen.says('You may not see reviews.'), isTrue);
      expect(screen.says('At work: Not known'), isTrue);
      final asked = screen.asked.length;
      await screen.tap('AI employees');
      expect(screen.asked.length, asked, reason: 'what is not known leads to no list');
    });

    testWidgets('says that nothing needs anybody, and gives no mark over all', (tester) async {
      final screen = await open(tester, _tower, answers: {'$office/tower': _towerWith(_calm)});

      expect(screen.says('Nothing is stuck, late or missed, and nothing waits for you.'), isTrue);
      expect(screen.lines.where((line) => line.contains('%')), isEmpty);
    });

    testWidgets('says first that the clock of the server stands', (tester) async {
      final screen = await open(
        tester,
        _tower,
        answers: {
          '$office/tower': _towerWith(
            _calm,
            over: {
              'clock': {'late': true, 'last': '2026-12-22T06:00:00+00:00'},
            },
          ),
        },
      );

      expect(screen.says('Nothing begins by itself until it runs.'), isTrue);
      expect(screen.says('Nothing is stuck'), isFalse);
    });

    testWidgets('does not tell a cost below a cent as nothing', (tester) async {
      final cost = {
        ..._of(_record('tower')['cost_today']),
        'actual': '0.0042',
        'estimated': '0.0000',
        'held': '0.0000',
        'total': '0.0042',
      };
      final screen = await open(
        tester,
        _tower,
        answers: {
          '$office/tower': _towerWith(const {}, over: {'cost_today': cost}),
        },
      );

      expect(screen.says('0.0042'), isTrue);
    });

    testWidgets('names a number nobody counts by this name', (tester) async {
      final screen = await open(
        tester,
        _count('work.invented'),
        answers: {
          '$office/tower/work.invented': const (404, {'message': 'Not here'}),
        },
      );

      expect(screen.says('Nothing is counted by this name.'), isTrue);
    });

    testWidgets('reads on through a long list until all of it is here', (tester) async {
      Json row(int id) => {'id': id, 'title': 'Work $id', 'stage': 'queued', 'to': null};
      final screen = await open(
        tester,
        _count('work.open'),
        answers: {
          '$office/tower/work.open': (Asked one) {
            final page = int.parse(one.query['page'] ?? '1');

            return {
              'data': page == 1 ? [row(1), row(2)] : [row(2), row(3)],
              'meta': {
                'count': 'work.open',
                'kind': 'work',
                'total': 3,
                'page': page,
                'pages': 2,
                'as_of': '2026-12-22T09:00:00+00:00',
              },
            };
          },
        },
      );

      await screen.tap('Load more');
      expect(screen.times('Work 2'), 1);
      expect(screen.says('Work 3'), isTrue);
      expect(screen.lines, contains('3'));
      expect(screen.says('Load more'), isFalse);
    });
  });

  group('the day', () {
    testWidgets('keeps a failure that was put right later, with what was done and how it stands', (
      tester,
    ) async {
      final screen = await open(tester, _day);

      expect(screen.says('It went wrong three times.'), isTrue);
      expect(screen.says('Taken up again by Sara.'), isTrue);
    });

    testWidgets('is told by the clock of the office, with the day before and after', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _day,
        answers: {
          '$office/day': (Asked one) => withData(kept('ops')['$office/day'], {
            'day': one.query['on'] ?? '2026-12-22',
            'is_over': one.query['on'] != null,
          }),
        },
      );

      expect(screen.says('Tuesday, '), isTrue);
      expect(screen.says('Times are by Kuwait Time.'), isTrue);
      expect(screen.says('and 58 more'), isTrue);
      await screen.tap('The day before');
      expect(screen.asked.last.query, {'on': '2026-12-21'});
      expect(screen.says('Monday, '), isTrue);
      expect(screen.says('As it is now, not as it was on that day.'), isTrue);
      await screen.tap('The day after');
      // Today is asked for by no date, for it is another one once it is over.
      expect(screen.asked.last.query, isEmpty);
    });

    testWidgets('that is over says at its foot that the day after it is not kept', (tester) async {
      const why = 'What was set for the day after is not kept.';
      final screen = await open(
        tester,
        _day,
        answers: {
          '$office/day': (Asked one) => withData(kept('ops')['$office/day'], {
            'day': one.query['on'] ?? '2026-12-22',
            'is_over': one.query['on'] != null,
            if (one.query['on'] != null) ...{
              'tomorrow': null,
              'why_no_tomorrow': {'key': 'not_kept', 'en': why, 'ar': why},
            },
          }),
        },
      );
      expect(screen.lines, contains('Tomorrow'));

      await screen.tap('The day before');
      expect(screen.says('The day after it: what was set for the day after is not kept.'), isTrue);
      expect(screen.says(why), isFalse);
      expect(screen.lines, isNot(contains('Tomorrow')));
      expect(screen.says('It went wrong three times.'), isTrue);
    });
  });

  group('the schedules', () {
    testWidgets('are read as sentences, with the days on which nothing comes', (tester) async {
      LastAnswers.now = () => DateTime.utc(2026, 12, 22, 9);
      final screen = await open(tester, _schedules);
      expect(
        screen.lines.where((line) => line.contains(', Kuwait Time, Omar prepares')),
        isNotEmpty,
        reason: 'the one that waits to be turned on',
      );
      expect(screen.says('Every working day'), isTrue);
      expect(screen.says('Every quarter'), isTrue);
      expect(screen.says('Quiet from 22:00 until 06:00'), isTrue);

      await screen.tap('The days ahead');
      expect(screen.says('Tuesday, '), isTrue);
      expect(screen.says('18:00'), isTrue);
      await tester.tap(find.byKey(const ValueKey('day:2026-12-24')));
      await screen.settle();
      expect(screen.says('Thursday, '), isTrue);
      expect(screen.says('Nothing comes on this day.'), isTrue);
      await screen.tap('Events');
      expect(screen.says('A law changed'), isTrue);
      expect(screen.says('Work you may not see'), isTrue);
    });

    testWidgets('open with the hours of the day, what was missed and what waits', (tester) async {
      LastAnswers.now = () => DateTime.utc(2026, 12, 22, 9);
      final screen = await open(tester, _schedules);
      expect(screen.says('Missed their last time'), isTrue);
      expect(screen.says('Nobody looked at that time.'), isTrue);
      expect(screen.says('Waits to be turned on'), isTrue);
      expect(screen.says('Due and not begun'), isFalse, reason: '18:00 is still to come');

      await tester.tap(find.byKey(const ValueKey('hour:08:00')));
      await screen.settle();
      expect(screen.says('Every Sunday, Layla'), isTrue);

      LastAnswers.now = () => DateTime.utc(2026, 12, 22, 16);
      final later = await open(tester, _schedules);
      expect(later.says('Due and not begun'), isTrue);
    });

    testWidgets('offer what would fit, and say at once what stands there', (tester) async {
      final screen = await open(
        tester,
        _schedules,
        answers: {
          'POST $office/schedules': const {'data': <String, Object>{}},
        },
      );
      await screen.tap('A rhythm that would fit');
      expect(screen.says('Set already'), isTrue);

      await screen.tap('Use this');
      expect(screen.says('It would come next'), isTrue);
      expect(sentTo(screen, 'POST', '$office/schedules'), isEmpty);
      await screen.tap('Use this');
      expect(sentTo(screen, 'POST', '$office/schedules').single, containsPair('does', isNotNull));
    });

    testWidgets('are offered to whoever may set them, and one who may not give work is told so', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _adding,
        answers: {
          '$office/schedules/whom': {
            ...(kept('ops')['$office/schedules/whom']! as Map).cast<String, Object>(),
            'meta': const {'may': <String>[]},
          },
        },
      );
      await screen.tap('Continue');
      expect(screen.says('you may not give work in this office'), isTrue);
      expect(screen.says('Layla'), isFalse);
      expect(screen.asked.where((one) => one.path == '$office/whom'), isEmpty);
    });

    testWidgets('are set a question at a time, the next times shown before one is kept', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _adding,
        answers: {
          'POST $office/schedules': const {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Question 1 of 5'), isTrue);
      await screen.tap('Continue');
      await screen.tap('Layla');
      expect(screen.says('What is done each time?'), isTrue);
      await screen.tap('Continue');
      expect(screen.says('Choose a kind of work, or say it in your own words.'), isTrue);
      await screen.enter('In your own words', 'What was paid late?');
      await screen.tap('Continue');
      await screen.tap('How often');
      await screen.tap('Every week');
      await screen.tap('Continue');
      expect(screen.says('When does it come?'), isTrue, reason: 'on which day is not said yet');
      await screen.tap('On');
      await screen.tap('Sunday');
      expect(screen.says('It would come next'), isTrue);
      expect(screen.says('08:00'), isTrue);
      expect(screen.asked.last.path, '$office/schedules/when');
      expect(screen.asked.last.query, containsPair('on_day', '7'));
      await screen.tap('Continue');
      expect(screen.says('What was paid late?'), isTrue);
      expect(sentTo(screen, 'POST', '$office/schedules'), isEmpty);
      await screen.tap('Add');
      expect(sentTo(screen, 'POST', '$office/schedules'), [
        {
          'does': 'work',
          'every': 'week',
          'at': '08:00',
          'on_day': 7,
          'deployment': 12,
          'question': 'What was paid late?',
          'priority': 'normal',
        },
      ]);
    });

    testWidgets('ask for no kinds of work before it is said whose they are', (tester) async {
      final screen = await open(tester, _adding);
      await screen.tap('Continue');
      await screen.tap('Continue');
      expect(screen.says('Question 2 of 5'), isTrue, reason: 'nobody was chosen yet');
      expect(screen.says('This is needed first.'), isTrue);
      expect(screen.asked.where((one) => one.path == '$office/methods'), isEmpty);
      await screen.tap('Layla');
      expect(screen.says('This is needed first.'), isFalse);
      expect(screen.says('What is done each time?'), isTrue);
    });

    testWidgets('begin a project where the Chief of Staff plans what comes again', (tester) async {
      final chief = {
        'id': 'd15',
        'being': 'ai',
        'name': 'Rana',
        'name_ar': 'رنا',
        'title': 'Chief of Staff',
        'title_ar': 'رئيسة المكتب',
        'state': 'active',
        'plans': true,
        'held': null,
        'look': const {'cast': 'w02'},
      };
      final screen = await open(
        tester,
        _adding,
        answers: {
          '$office/schedules/whom': {
            'data': [chief],
            'meta': const {
              'may': ['give'],
            },
          },
          'POST $office/schedules': const {'data': <String, Object>{}},
        },
      );
      await screen.tap('Continue');
      await screen.tap('Rana');
      expect(screen.says('Kind of work'), isTrue);
      await screen.tap('What comes of it');
      await screen.tap('A project with a plan for several');
      expect(screen.says('Kind of work'), isFalse);
      await screen.tap('Continue');
      expect(sentTo(screen, 'POST', '$office/schedules'), isEmpty);
      await screen.enter('What is to be planned', 'Look over the prices');
      await screen.tap('Continue');
      await screen.tap('Continue');
      expect(screen.says('makes a plan of'), isTrue);
      await screen.tap('Add');
      expect(sentTo(screen, 'POST', '$office/schedules'), [
        {
          'does': 'project',
          'every': 'day',
          'at': '08:00',
          'deployment': 15,
          'question': 'Look over the prices',
          'priority': 'normal',
        },
      ]);
    });

    testWidgets('offer by `may` alone', (tester) async {
      final screen = await open(
        tester,
        _schedule(4),
        answers: {
          '$office/schedules/4': withData(kept('ops')['$office/schedules/4'], const {
            'may': <String>[],
          }),
        },
        permissions: const ['workforce.view', 'workforce.schedule', 'workforce.administer'],
      );

      for (final act in const ['Change', 'Pause', 'End', 'Turn on']) {
        expect(find.text(act), findsNothing);
      }
      expect(screen.asked.where((one) => one.path.endsWith('/when')), isEmpty);
    });

    testWidgets('proposed by an employee, begin once a person turns them on', (tester) async {
      final screen = await open(
        tester,
        _schedule(7),
        answers: {
          'POST $office/schedules/7/turn-on': const {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Proposed by the employee'), isTrue);
      expect(screen.says('If it is turned on, it comes next'), isTrue);

      await screen.tap('Turn on');
      expect(screen.says('It is done for you from now on, with your rights at each time.'), isTrue);
      expect(sentTo(screen, 'POST', '$office/schedules/7/turn-on'), isEmpty);
      await screen.tap('Turn on');
      expect(sentTo(screen, 'POST', '$office/schedules/7/turn-on'), [
        {'seen': 3},
      ]);
    });

    testWidgets('say what was missed, and whether it was made up', (tester) async {
      final screen = await open(tester, _schedule(7));

      expect(screen.says('Nobody looked at that time.'), isTrue);
      expect(screen.says('Its last times'), isTrue);
    });

    testWidgets('changed meanwhile are read again, and keep what was typed', (tester) async {
      var seen = 3;
      final screen = await open(
        tester,
        _schedule(7),
        answers: {
          '$office/schedules/7': (Asked _) => withData(kept('ops')['$office/schedules/7'], {
            'seen': seen,
            if (seen == 4) 'at': '09:45',
          }),
          'PATCH $office/schedules/7': (Asked _) {
            if (seen == 3) {
              seen = 4;

              return (409, {'code': 'changed_meanwhile', 'message': 'It changed.'});
            }

            return {'data': <String, Object>{}};
          },
        },
      );

      await screen.act('Change');
      expect(screen.says('When does it come?'), isTrue);
      await screen.tap('How often');
      await screen.tap('Every day');
      await screen.tap('Continue');
      await screen.tap('Continue');
      await screen.tap('Save');
      expect(screen.says('Somebody else changed it meanwhile. What you typed is kept.'), isTrue);
      // The hour somebody else chose is not taken back.
      expect(screen.lines.where((line) => line.startsWith('Every day at 09:45')), isNotEmpty);
      await screen.tap('Save');
      expect(sentTo(screen, 'PATCH', '$office/schedules/7'), [
        {'every': 'day', 'seen': 3},
        {'every': 'day', 'seen': 4},
      ]);
    });

    testWidgets('that are paused say since when by the clock of the place', (tester) async {
      final one = mapOf(mapOf(kept('ops')['$office/schedules/5'])['data']);
      final screen = await open(
        tester,
        _schedule(5),
        answers: {
          '$office/schedules/5': {
            'data': {
              ...one,
              'paused': {
                ...mapOf(one['paused']),
                'since': '2026-12-25T21:30:00Z',
                'there': '2026-12-26T01:30',
              },
            },
          },
        },
      );
      expect(screen.says('Paused since 26 Dec 2026, 01:30'), isTrue);
    });

    testWidgets('are looked through to the last page before one is said to be new', (tester) async {
      final all = mapOf(kept('ops')['$office/schedules']);
      Map<String, Object?> page(int number, List<Object?> rows) => {
        'data': rows,
        'meta': {...mapOf(all['meta']), 'page': number, 'pages': 2},
      };
      final asked = <String?>[];
      final screen = await open(
        tester,
        _adding,
        answers: {
          '$office/schedules': (Asked one) async {
            asked.add(one.query['page']?.toString());
            return one.query['page']?.toString() == '2'
                ? page(2, listOf(all['data']))
                : page(1, const []);
          },
        },
      );
      expect(asked, [null, '2']);
      await screen.tap('Continue');
      await screen.tap('Layla');
      await screen.tap('Kind of work');
      expect(screen.says('set already'), isTrue);
    });

    testWidgets('are paused with a reason', (tester) async {
      final screen = await open(
        tester,
        _schedule(4),
        answers: {
          '$office/schedules/4': withData(kept('ops')['$office/schedules/4'], const {
            'may': ['change', 'pause', 'end'],
            'seen': 2,
          }),
          'POST $office/schedules/4/pause': const {'data': <String, Object>{}},
        },
      );
      await screen.act('Pause');
      await screen.enter('Why', 'The books are closed');
      await screen.tap('Pause');
      expect(sentTo(screen, 'POST', '$office/schedules/4/pause'), [
        {'seen': 2, 'why': 'The books are closed'},
      ]);
    });
  });

  group('the health', () {
    testWidgets('says that everything runs only where nothing stands or rests', (tester) async {
      final screen = await open(tester, _health);

      expect(screen.says('Everything runs.'), isTrue);
      expect(screen.says('Another skill'), isTrue);
    });

    testWidgets('says what stands and since when, what rests until when, and what to do', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _health,
        answers: {
          '$office/health': withData(kept('ops')['$office/health'], {
            'looks': [
              {
                'command': 'premier:workforce-turns',
                'last': '2026-12-22T06:00:00+00:00',
                'late': true,
              },
            ],
            'models': {'state': 'open', 'failures': 5, 'threshold': 5, 'opens_in': 240},
            'left_in_peace': [
              {
                'skill': 'web',
                'names': {'en': 'Reading pages', 'ar': 'قراءة الصفحات'},
                'until': '2026-12-22T09:20:00+00:00',
              },
            ],
            'schedules': {'on': 5, 'due_and_waiting': 0, 'missed': 1},
          }),
        },
      );

      expect(screen.says('Everything runs.'), isFalse);
      expect(screen.says('For 3 hours'), isTrue);
      expect(screen.says('Whoever runs the server has to start its clock again.'), isTrue);
      expect(screen.says('The AI models rest and are asked again in about 4 minutes.'), isTrue);
      expect(screen.says('Reading pages is left in peace until'), isTrue);
      await screen.tap('See which, and why');
      expect(screen.asked.last.path, '$office/tower/schedules.missed');
    });

    testWidgets('of all offices is there for whoever administers, and names no company', (
      tester,
    ) async {
      final plain = await open(tester, _health);
      expect(plain.says('The whole installation'), isFalse);

      final screen = await open(
        tester,
        _health,
        permissions: const ['workforce.view', 'workforce.administer'],
      );
      await screen.tap('The whole installation');
      expect(screen.asked.last.path, '/workforce/center/running');
      expect(screen.says('Numbers over all offices. No company is named.'), isTrue);
    });
  });

  group('without a connection', () {
    testWidgets('the last answer says how old it is, and nothing is done by it', (tester) async {
      var isThere = true;
      final screen = await open(
        tester,
        _schedule(7),
        answers: {
          '$office/schedules/7': (Asked one) =>
              isThere ? kept('ops')['$office/schedules/7']! : _offline(one),
        },
      );
      expect(screen.says('No connection.'), isFalse);
      expect(find.text('Turn on'), findsOneWidget);

      isThere = false;
      LastAnswers.now = () => DateTime.now().add(const Duration(minutes: 12, seconds: 5));
      await again(tester, screen);
      expect(screen.says('No connection. This is how it stood 12 min ago'), isTrue);
      expect(screen.says('Prices of the rivals'), isTrue);
      expect(find.text('Turn on'), findsNothing);

      isThere = true;
      LastAnswers.now = DateTime.now;
      await screen.tap('Try again');
      expect(screen.says('No connection.'), isFalse);
      expect(find.text('Turn on'), findsOneWidget);
    });

    for (final (name, page, path) in [
      ('the tower', _tower, 'tower'),
      ('the day', _day, 'day'),
      ('the health', _health, 'health'),
      ('the schedules', _schedules, 'schedules'),
      ('the days ahead', _part('coming'), 'schedules/coming'),
      ('a list behind a number', _count('work.stuck'), 'tower/work.stuck'),
    ]) {
      testWidgets('$name says so too', (tester) async {
        var isThere = true;
        final screen = await open(
          tester,
          page,
          answers: {
            '$office/$path': (Asked one) => isThere ? kept('ops')['$office/$path']! : _offline(one),
          },
          locale: 'ar',
        );
        isThere = false;
        LastAnswers.now = () => DateTime.now().add(const Duration(hours: 2, seconds: 5));
        await again(tester, screen);
        expect(screen.says('لا اتصال. هكذا كان الوضع قبل ساعتين'), isTrue);
      });
    }

    testWidgets('an answer that was refused since is not shown again', (tester) async {
      Object now = kept('ops')['$office/health']!;
      final screen = await open(
        tester,
        _health,
        answers: {'$office/health': (Asked one) => now is String ? _offline(one) : now},
      );
      now = 403;
      await again(tester, screen);
      now = 'offline';
      await again(tester, screen);
      expect(screen.says('This is how it stood'), isFalse);
    });
  });
}
