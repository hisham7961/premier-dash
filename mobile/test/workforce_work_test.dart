/// The work of an office on the phone: what waits for the reader over all their offices, one piece of work in the
/// order of a person's questions, giving work a question at a time, and a result with what is not known beside it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/plan_words.dart' show answerTo;
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/person_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/give_work.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/mine_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/result_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/results_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/work_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/work_words.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _office = '/workforce/offices/21';

final _pages = <String, Opens>{
  'mine': (auth, filters) => MineScreen(auth: auth, filters: filters),
  'work': (auth, filters) => WorkScreen(auth: auth, filters: filters),
  'all work': (auth, filters) =>
      WorkScreen(auth: auth, filters: filters, start: const {'as': 'list'}),
  'one piece of work': _order,
  'results': (auth, filters) => ResultsScreen(auth: auth, filters: filters),
  'a result': _result,
  'giving work': (auth, filters) => GiveWorkScreen(auth: auth, filters: filters),
};

Widget _board(AuthController auth, FiltersController filters) =>
    WorkScreen(auth: auth, filters: filters);

Widget _order(AuthController auth, FiltersController filters) =>
    OrderScreen(4, auth: auth, filters: filters);
Widget _result(AuthController auth, FiltersController filters) =>
    ResultScreen(9, auth: auth, filters: filters);

/// What an order says once some of it is said otherwise.
Map<String, Object> _orderWith(Json over) => {
  '$_office/orders/4': withData(kept('work')['$_office/orders/4'], over),
};

Json _quality({List<String> may = const []}) => {
  'data': {
    'order': {'look_on': null, 'expected_outcome': null},
    'results': [
      {
        'id': 9,
        'number': 1,
        'made_at': '2026-12-22T09:00:00Z',
        'state': 'passed',
        'to': '/workforce/results/9',
        'checks': <Object>[],
        'reviews': <Object>[],
      },
    ],
    'before': <Object>[],
    'outcomes': <Object>[],
    'may': may,
  },
};

Map<String, Object> _answers() => {
  ...kept('people'),
  ...kept('work'),
  '$_office/orders/4/quality': _quality(),
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
    List<String> permissions = const ['workforce.view', 'workforce.assign'],
    String locale = 'en',
  }) => openWorkforce(
    tester,
    page: page,
    pages: everyPage,
    answers: {
      ..._answers(),
      for (final act in const ['answer', 'details', 'close', 'redirect'])
        'POST $_office/orders/4/$act': const {'data': <String, Object>{}},
      'POST /workforce/offices/22/orders/31/answer': const {'data': <String, Object>{}},
      ...answers,
    },
    permissions: permissions,
    locale: locale,
    size: const Size(390, 7000),
  );

  standsEverywhere(
    _pages,
    _answers,
    permissions: const ['workforce.view', 'workforce.assign'],
    latin: RegExp(r'Work \d+|KWD|PDF|CSV|Excel|Asia/Kuwait|Which supplier|Test reader|\bAI\b'),
  );

  group('what waits for me', () {
    testWidgets('stands in the order of the server, each with its office and the act it asks for', (
      tester,
    ) async {
      final screen = await open(tester, _pages['mine']!);

      expect(screen.lines, contains('Asks you'));
      expect(screen.lines, contains('1'));
      expect(screen.says('Which supplier?'), isTrue);
      await screen.tap('Answer');
      await tester.enterText(find.byType(EditableText).last, 'The one in Shuwaikh');
      final office = mapOf(
        rowsOf(mapOf(mapOf(kept('people')['/workforce/mine/orders'])['data'])['groups']).first,
      );
      final first = rowsOf(office['orders']).first;
      await screen.send('Answer');

      final sent = screen.asked.lastWhere((one) => one.method == 'POST');
      expect(sent.path, '/workforce/offices/${mapOf(first['office'])['id']}/orders/31/answer');
      expect(sent.body, {'answer': 'The one in Shuwaikh', 'seen': 4});
    });

    testWidgets('a group with nothing in it takes no line, and one that is pressed stands alone', (
      tester,
    ) async {
      final screen = await open(tester, _pages['mine']!);
      expect(screen.lines, isNot(contains('Declined')));
      expect(screen.lines, contains('Asks you'));

      final all = screen.lines.length;
      await screen.tap('Asks you');
      expect(screen.lines, contains('Which supplier?'));
      expect(screen.lines.length, lessThan(all));
      await screen.tap('Asks you');
      expect(screen.lines, hasLength(all));
    });
  });

  group('one piece of work', () {
    testWidgets('is read as what, who, how it stands, what came out and what happened', (
      tester,
    ) async {
      final screen = await open(tester, _order);
      final lines = screen.lines;
      int at(String words) => lines.indexWhere((line) => line.contains(words));

      final order = [
        at('أرقام الربع الأخير'),
        at('معرفة سبب انخفاض هامش الربح'),
        at('Nour'),
        at('1 of 3'),
        screen.lines.lastIndexOf('Results'),
        at('What was done and what comes'),
        at('What happened'),
      ];
      expect(order, isNot(contains(-1)), reason: '$order');
      expect(order, [...order]..sort());
      // Who does it is told with what they are.
      expect(screen.lines, contains('Financial analyst'));
    });

    testWidgets('shows no progress the server does not tell', (tester) async {
      final screen = await open(
        tester,
        _order,
        answers: _orderWith({'stage': 'queued', 'run': null, 'steps_known': null}),
      );

      expect(find.byType(LinearProgressIndicator), findsNothing);
      expect(screen.lines.where((line) => RegExp(r'\d+ of \d+|%$').hasMatch(line)), isEmpty);
    });

    testWidgets('says who stopped it, when, why and where that is lifted, to whoever may read it', (
      tester,
    ) async {
      final hold = {
        'is_told': true,
        'asked_at': '2026-12-20T08:00:00Z',
        'to': '/workforce/emergency?office=21',
        'scope': 'office',
        'kind': 'pause',
        'about': null,
        'why': 'The figures are wrong',
        'asked_by': {'id': 'u7', 'being': 'human', 'name': 'Rana Aziz', 'name_ar': 'رنا عزيز'},
      };
      final told = await open(
        tester,
        _order,
        answers: _orderWith({'stage': 'blocked', 'run': null, 'hold': hold}),
      );
      for (final words in ['Rana Aziz', 'The figures are wrong']) {
        expect(told.says(words), isTrue, reason: words);
      }

      final closed = await open(
        tester,
        _order,
        answers: _orderWith({
          'stage': 'blocked',
          'run': null,
          'hold': {'is_told': false, 'asked_at': '2026-12-20T08:00:00Z', 'to': null},
        }),
      );
      expect(closed.says('Rana Aziz'), isFalse);
      expect(closed.says('The figures are wrong'), isFalse);
      expect(closed.lines.where((line) => line.contains('Dec 2026')), isNotEmpty);
    });

    testWidgets('names the right that is missing and leads to where it is given', (tester) async {
      final screen = await open(
        tester,
        _order,
        answers: _orderWith({
          'stage': 'blocked',
          'run': null,
          'hold': null,
          'ways': [
            {
              'key': 'right:sales.view',
              'text': 'Rana Aziz has not got the right to see sales',
              'text_ar': 'ليس لدى رنا عزيز صلاحية عرض المبيعات',
              'open': 'To the budgets',
              'open_ar': 'إلى الميزانيات',
              'to': '/workforce/costs/budgets',
            },
          ],
        }),
      );
      expect(screen.says('Rana Aziz has not got the right to see sales'), isTrue);
      expect(find.textContaining('To the budgets'), findsOneWidget);
    });

    testWidgets('a question is answered in its place, and a change meanwhile keeps the words', (
      tester,
    ) async {
      var seen = 3;
      final asking = {
        'stage': 'needs_answer',
        'run': null,
        'waits_for': {'what': 'answer', 'asked': 'أي شركة تقصد؟', 'at': null},
        'may': ['answer', 'redirect', 'cancel'],
      };
      final screen = await open(
        tester,
        _order,
        answers: {
          '$_office/orders/4': (Asked _) =>
              withData(kept('work')['$_office/orders/4'], {...asking, 'seen': seen}),
          'POST $_office/orders/4/answer': (Asked request) {
            if (seen == 3) {
              seen = 5;

              return (
                409,
                {
                  'message': 'It changed.',
                  'details': [
                    {'en': 'It changed meanwhile.', 'ar': 'تغيّر في هذه الأثناء.'},
                  ],
                },
              );
            }

            return {'data': <String, Object>{}};
          },
        },
      );

      expect(screen.says('أي شركة تقصد؟'), isTrue);
      await screen.tap('Answer');
      expect(screen.says('Write an answer first.'), isTrue);
      await tester.enterText(find.byType(EditableText).first, 'Both');
      await screen.tap('Answer');
      expect(screen.says('It changed meanwhile.'), isTrue);
      expect(find.text('Both'), findsOneWidget);

      await screen.tap('Answer');
      expect(sentTo(screen, 'POST', '$_office/orders/4/answer'), [
        {'answer': 'Both', 'seen': 3},
        {'answer': 'Both', 'seen': 5},
      ]);
    });

    testWidgets('a question that asks for fields is answered field by field', (tester) async {
      final screen = await open(
        tester,
        _order,
        answers: {
          ..._orderWith({
            'stage': 'needs_answer',
            'run': null,
            'waits_for': {'what': 'answer', 'asked': 'Which year?', 'at': null},
            'may': ['answer'],
          }),
          '$_office/orders/4/runs': {
            'data': <Object>[],
            'meta': {
              'asks': {
                'fields': [
                  {
                    'name': 'year',
                    'label': {'en': 'Year', 'ar': 'السنة'},
                    'type': 'number',
                    'choices': <Object>[],
                    'is_needed': true,
                  },
                ],
              },
            },
          },
        },
      );

      await tester.enterText(find.byType(EditableText).first, '2026');
      await screen.tap('Answer');
      expect(sentTo(screen, 'POST', '$_office/orders/4/details'), [
        {
          'answers': {'year': 2026},
          'seen': 3,
        },
      ]);
    });

    testWidgets('handing on, stopping and closing say what follows first', (tester) async {
      final screen = await open(
        tester,
        _order,
        answers: _orderWith({
          'stage': 'completed',
          'run': null,
          'may': ['close', 'reassign', 'cancel'],
        }),
      );

      await screen.tap('Close');
      expect(
        screen.says('Nothing more is expected of it. What was done and its results stay.'),
        isTrue,
      );
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
      await screen.send('Close');
      expect(sentTo(screen, 'POST', '$_office/orders/4/close'), [
        {'seen': 3},
      ]);
    });

    testWidgets('handing on asks who looks at it then', (tester) async {
      final screen = await open(
        tester,
        _order,
        answers: _orderWith({
          'may': ['reassign'],
        }),
      );

      await screen.tap('Hand on');
      expect(screen.says('Who looks at the result'), isTrue);
      expect(
        screen.says(
          'Name a person where the work is sensitive, or where an AI employee was to look at it.',
        ),
        isTrue,
      );
    });

    testWidgets('offers only what the server lets', (tester) async {
      final screen = await open(tester, _order, answers: _orderWith({'may': <String>[]}));

      for (final act in ['Redirect', 'Hand on', 'Pause', 'Stop', 'Close', 'Go on']) {
        expect(find.widgetWithText(FilledButton, act), findsNothing);
        expect(screen.lines, isNot(contains(act)));
      }
    });
  });

  group('giving work', () {
    testWidgets('is one page, says what follows over its button and is sent once with its key', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _pages['giving work']!,
        answers: {
          'POST $_office/orders': (201, {'data': mapOf(kept('work')['$_office/orders/4'])['data']}),
        },
      );

      // Nothing is given before it is said who does it, or that this is left open.
      expect(find.text('Give it'), findsNothing);
      await screen.tap('Everybody, by name');
      expect(screen.says('It is paused.'), isTrue);
      await tester.tap(find.text('Nour').last);
      await tester.pumpAndSettle();
      expect(screen.says('Goes to Nour, without a day'), isTrue);
      await screen.tap('Give it');
      expect(screen.says('Say what is to be done.'), isTrue);
      expect(sentTo(screen, 'POST', '$_office/orders'), isEmpty);
      await tester.enterText(
        find.byType(EditableText).first,
        'Why did the margin fall? Look at delivery.',
      );
      expect(screen.says('By when, and how pressing'), isTrue);
      expect(find.text('Why did the margin fall? Look at delivery.'), findsOneWidget);
      await screen.tap('Give it');

      final [body] = sentTo(screen, 'POST', '$_office/orders');
      final sent = mapOf(body);
      expect(sent['key'], startsWith('phone-'));
      expect({...sent}..remove('key'), {
        'title': 'Why did the margin fall',
        'purpose': 'Why did the margin fall? Look at delivery.',
        'to': 'd12',
        'priority': 'normal',
        'risk': 'routine',
        'expects': {'result': mapOf(sent['expects'])['result']},
      });
      expect(find.byType(OrderScreen), findsOneWidget);
    });

    testWidgets(
      'opened by an address, begins with whom it names, or with the work of another center',
      (tester) async {
        Opens at(Map<String, String> address) =>
            (auth, filters) => workforceModule('workforce.work')!.opens(auth, filters, address);
        final answers = {
          'POST $_office/orders': (201, {'data': mapOf(kept('work')['$_office/orders/4'])['data']}),
        };

        var screen = await open(tester, at(const {'to': 'd12'}), answers: answers);
        expect(find.byType(GiveWorkScreen), findsOneWidget);
        expect(screen.says('Nour'), isTrue);
        await tester.enterText(find.byType(EditableText).first, 'What was sold in May');
        await screen.tap('Give it');
        expect(mapOf(sentTo(screen, 'POST', '$_office/orders').single), containsPair('to', 'd12'));

        // It stays the same task there, under the name it has.
        await tester.pumpWidget(const SizedBox());
        screen = await open(tester, at(const {'task': '9'}), answers: answers);
        // Nobody is named, so that is asked first.
        expect(find.text('Give it'), findsNothing);
        await screen.tap('Nour');
        expect(screen.says('It stays the same work in its own center.'), isTrue);
        await tester.enterText(find.byType(EditableText).first, 'What was sold in May');
        await screen.tap('Give it');
        final sent = mapOf(sentTo(screen, 'POST', '$_office/orders').single);
        expect(sent, containsPair('task', 9));
        expect(sent, isNot(contains('title')));

        // Neither is offered to whoever may not give work, whatever the address says.
        await open(tester, at(const {'to': 'd12'}), permissions: const ['workforce.view']);
        expect(find.byType(GiveWorkScreen), findsNothing);
      },
    );

    testWidgets('a kind of work asks for what it needs before it begins', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => GiveWorkScreen(auth: auth, filters: filters, to: 'd12'),
        answers: {
          'POST $_office/orders': (201, {'data': mapOf(kept('work')['$_office/orders/4'])['data']}),
        },
      );

      await tester.enterText(find.byType(EditableText).first, 'Margins of autumn');
      await screen.tap('Kind of work');
      await screen.tap('Margins of a period');
      expect(screen.says('What this kind of work needs'), isTrue);
      await screen.tap('Give it');
      expect(screen.says('This is needed first.'), isTrue);
      expect(sentTo(screen, 'POST', '$_office/orders'), isEmpty);
      await tester.enterText(find.byType(EditableText).at(1), 'Kuwait');
      await screen.tap('Give it');

      final sent = mapOf(sentTo(screen, 'POST', '$_office/orders').single);
      expect(sent['input'], {
        'method': 'margins',
        'skill': {'market': 'Kuwait'},
      });
    });

    testWidgets('one who cannot have work now is not taken over in silence', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => GiveWorkScreen(auth: auth, filters: filters, to: 'd13'),
      );

      expect(screen.says('Choose who does it'), isTrue);
      expect(screen.says('It is paused.'), isTrue);
      expect(find.text('Give it'), findsNothing);
    });

    testWidgets('a refusal stands at the button, and what was written stays', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => GiveWorkScreen(auth: auth, filters: filters, to: 'd12'),
        answers: {
          'POST $_office/orders': (
            422,
            {
              'error': 'refused',
              'message': 'The office is at its limit.',
              'message_ar': 'بلغ الحد.',
            },
          ),
        },
      );

      await tester.enterText(find.byType(EditableText).first, 'What was sold in May');
      await screen.tap('Give it');
      expect(screen.says('The office is at its limit.'), isTrue);
      expect(find.byType(GiveWorkScreen), findsOneWidget);
      expect(find.text('What was sold in May'), findsOneWidget);
    });

    testWidgets('left open on purpose it names nobody, and a day of the week is one press', (
      tester,
    ) async {
      final screen = await open(
        tester,
        _pages['giving work']!,
        answers: {
          'POST $_office/orders': (201, {'data': mapOf(kept('work')['$_office/orders/4'])['data']}),
        },
      );

      await tester.enterText(find.byType(EditableText).first, 'What was sold in May');
      await screen.tap('Decide later');
      expect(screen.says('Nobody has it yet. It waits until somebody is chosen.'), isTrue);
      final today = Formats.toBusiness(DateTime.now());
      await tester.tap(find.text('${DateTime(today.year, today.month, today.day + 2).day}').first);
      await tester.pumpAndSettle();
      await screen.tap('Give it');

      final sent = mapOf(sentTo(screen, 'POST', '$_office/orders').single);
      expect(sent, isNot(contains('to')));
      expect(sent['due_on'], Formats.apiDate(DateTime(today.year, today.month, today.day + 2)));
    });
  });

  group('a result', () {
    testWidgets(
      'leads with its figure and its answer, then says whether it counts and what is not known',
      (tester) async {
        final screen = await open(tester, _result);
        final lines = screen.lines;
        int at(String words) => lines.indexWhere((line) => line.contains(words));

        expect(at('Net sales'), greaterThan(-1));
        expect(at('Net sales'), lessThan(at('The margin fell by 2.4%.')));
        expect(at('The margin fell by 2.4%.'), lessThan(at('Does it count')));
        expect(at('Does it count'), lessThan(at('What is not known')));
        expect(at('No cost is recorded.'), greaterThan(at('What is not known')));
        expect(lines.where((line) => RegExp(r'(^|\s)0(\.0+)? KWD').hasMatch(line)), isEmpty);
        expect(screen.says('78 of 81 days'), isTrue);
      },
    );

    testWidgets(
      'names what it opened in the other centers, and what is closed is only said to be',
      (tester) async {
        final screen = await open(
          tester,
          _result,
          answers: {
            '$_office/results/9': withData(kept('work')['$_office/results/9'], {
              'opened': [
                {
                  'kind': 'strategy_plan',
                  'title': 'The plan of the year',
                  'title_ar': 'خطة',
                  'to': null,
                },
                {'kind': 'strategy_decision', 'title': null, 'title_ar': null, 'to': null},
              ],
            }),
          },
        );
        expect(screen.says('What it opened in the other centers'), isTrue);
        expect(screen.says('The plan of the year'), isTrue);
        expect(screen.says('It is closed to you.'), isTrue);
      },
    );

    testWidgets('says who made it with their title and department', (tester) async {
      final told = kept('work')['$_office/results/9'];
      final screen = await open(
        tester,
        _result,
        answers: {
          '$_office/results/9': withData(told, {
            'who': {
              ...mapOf(mapOf(mapOf(told)['data'])['who']),
              'department': {'id': 2, 'name': 'Finance', 'name_ar': 'المالية'},
            },
          }),
        },
      );

      expect(screen.says('Financial analyst, Finance'), isTrue);
    });

    testWidgets('is made into a file only for whoever may', (tester) async {
      final screen = await open(
        tester,
        _result,
        answers: {
          '$_office/results/9': withData(kept('work')['$_office/results/9'], {'may': <String>[]}),
        },
      );

      expect(screen.says('Take it as a file'), isFalse);
    });

    testWidgets('the file of a table is asked for in its format', (tester) async {
      final screen = await open(tester, _result, answers: {'POST $_office/results/9/files': 503});

      await screen.tap('Take it as a file');
      await screen.tap('Make the file');
      expect(sentTo(screen, 'POST', '$_office/results/9/files'), [
        {'format': 'pdf'},
      ]);
      // It was not made, and nothing says that it was.
      expect(screen.says('The file was saved.'), isFalse);
    });
  });

  group('on the page of somebody', () {
    testWidgets('an employee shows what it has in hand and lately made, with giving work first', (
      tester,
    ) async {
      final screen = await open(
        tester,
        (auth, filters) => EmployeeScreen(auth: auth, filters: filters, id: 13),
      );

      expect(screen.says('تكلفة التوصيل'), isTrue);
      expect(screen.says('The margin fell by 2.4%.'), isTrue);
      expect(find.widgetWithText(FilledButton, 'Give work'), findsOneWidget);
      expect(
        screen.asked.where((one) => one.path == '$_office/orders').single.query,
        containsPair('who', 'd13'),
      );
    });

    testWidgets('a colleague shows their work, and nobody gives work without the right', (
      tester,
    ) async {
      final screen = await open(
        tester,
        (auth, filters) => PersonScreen(auth: auth, filters: filters, user: 3),
        permissions: const ['workforce.view'],
      );

      expect(screen.says('Work in hand'), isTrue);
      expect(screen.says('Give work'), isFalse);
    });
  });

  test('a title is the beginning of what was written, cut at a word', () {
    expect(titleFrom('Why? Because.'), 'Why');
    expect(titleFrom('${'word ' * 30}end'), endsWith('word…'));
    expect(titleFrom('${'word ' * 30}end').length, lessThanOrEqualTo(81));
  });

  testWidgets('a number is taken in the digits it is typed in', (tester) async {
    final screen = await open(
      tester,
      _order,
      answers: {
        ..._orderWith({
          'stage': 'needs_answer',
          'run': null,
          'waits_for': {'what': 'answer', 'asked': 'How many days?', 'at': null},
          'may': ['answer'],
        }),
        '$_office/orders/4/runs': {
          'data': <Object>[],
          'meta': {
            'asks': {
              'fields': [
                {
                  'name': 'days',
                  'label': {'en': 'Days', 'ar': 'الأيام'},
                  'type': 'number',
                  'is_needed': true,
                },
              ],
            },
          },
        },
      },
    );
    await tester.enterText(find.byType(EditableText).first, '٣٠');
    await screen.tap('Answer');
    expect(sentTo(screen, 'POST', '$_office/orders/4/details'), [
      {
        'answers': {'days': 30},
        'seen': 3,
      },
    ]);

    const asked = {'type': 'number', 'step': 'demand', 'field': 'months'};
    expect(answerTo(asked, '١٢'), {
      'fields': {
        'demand': {'months': 12},
      },
    });
  });

  testWidgets(
    'the board leads to all that waits for the reader where it brings only the first of it',
    (tester) async {
      Json row(int id) => {
        'id': id,
        'title': 'Result $id',
        'title_ar': 'النتيجة $id',
        'stage': 'in_review',
        'to': '/workforce/work/$id',
      };
      Json board(int total) => {
        'data': {
          'yours': [
            {
              'what': 'to_review',
              'label': 'for you to review',
              'label_ar': 'للمراجعة منك',
              'total': total,
              'rows': [for (var id = 1; id <= 8; id++) row(id)],
            },
          ],
          'parts': <Json>[],
        },
        'meta': const {'most': 8, 'may': <String>[]},
      };

      final some = await open(tester, _board, answers: {'$_office/tasks/board': board(11)});
      expect(some.says('Result 8'), isTrue);
      expect(some.lines, contains('See all 11'));

      final all = await open(tester, _board, answers: {'$_office/tasks/board': board(8)});
      expect(all.says('Result 8'), isTrue);
      expect(all.lines, isNot(contains('See all 8')));
    },
  );

  testWidgets('my work says of every kind with nothing in it that it is empty', (tester) async {
    final whole = mapOf(kept('people')['/workforce/mine/orders']);
    final groups = rowsOf(mapOf(whole['data'])['groups']);
    Json none(Json one, String what) => {...one, 'what': what, 'total': 0, 'orders': <Json>[]};
    final screen = await open(
      tester,
      (auth, filters) => MineScreen(auth: auth, filters: filters),
      answers: {
        '/workforce/mine/orders': {
          ...whole,
          'data': {
            'groups': [
              {...groups.first, 'what': 'yours'},
              none(groups.first, 'to_review'),
              none(groups.first, 'declined'),
            ],
          },
        },
      },
    );

    expect(screen.says('Nothing is there to be reviewed. Nothing was declined.'), isTrue);
    expect(screen.says('Nothing is in your hands.'), isFalse);
  });

  testWidgets('work that is not of this office says that it is not here', (tester) async {
    final screen = await open(
      tester,
      _order,
      answers: {'$_office/orders/4': 404, '$_office/orders/4/runs': 404},
    );

    expect(screen.says('This work is not here'), isTrue);
    expect(screen.lines, isNot(contains('Try again')));
  });

  testWidgets(
    'a cell of a table says that it is estimated or not known, and no figure is rounded',
    (tester) async {
      Json column(String key, String label) => {
        'key': key,
        'label': {'en': label, 'ar': label},
        'kind': key == 'name' ? 'text' : 'figure',
      };
      final screen = await open(
        tester,
        _result,
        answers: {
          '$_office/results/9': withData(kept('work')['$_office/results/9'], {
            'figures': [
              {
                'key': 'margin',
                'label': {'en': 'Margin', 'ar': 'الهامش'},
                'value': '36.25',
                'unit': 'percent',
              },
            ],
            'tables': [
              {
                'id': 'rivals',
                'title': {'en': 'Rivals', 'ar': 'المنافسون'},
                'columns': [
                  column('name', 'Name'),
                  column('price', 'Price'),
                  column('sales', 'Sales'),
                ],
                'rows': [
                  {
                    'name': 'Rival A',
                    'price': {
                      'value': '12.50',
                      'currency': 'USD',
                      'unit': 'money',
                      'estimated': true,
                    },
                    'sales': null,
                  },
                ],
              },
            ],
          }),
        },
      );

      expect(screen.lines, contains('36.25%'));
      await screen.tap('Rivals');
      expect(screen.lines, contains('Price'));
      expect(
        screen.lines.where((line) => line.startsWith('12.50 USD')).single,
        endsWith('Estimated'),
      );
      expect(screen.lines, contains('Sales: Not known'));
    },
  );

  testWidgets(
    'work that goes on is asked for while somebody looks, and not while the app is away',
    (tester) async {
      final screen = await open(tester, _order);
      void becomes(List<AppLifecycleState> states) =>
          states.forEach(tester.binding.handleAppLifecycleStateChanged);
      Future<int> reads() async {
        screen.asked.clear();
        for (var i = 0; i < 3; i++) {
          await tester.pump(const Duration(seconds: 6));
          await tester.pump();
        }

        return screen.asked.where((one) => one.path == '$_office/orders/4').length;
      }

      const away = [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused];
      becomes(away);
      expect(await reads(), 0);
      becomes([...away.reversed.skip(1), AppLifecycleState.resumed]);
      expect(await reads(), greaterThan(0));
      await tester.pumpWidget(const SizedBox());
    },
  );

  testWidgets('another office is asked for its own results, and for none of the work that was left', (
    tester,
  ) async {
    late FiltersController filters;
    final results = kept('work')['$_office/results']!;
    final screen = await open(tester, (auth, its) {
      filters = its;

      return ResultsScreen(
        auth: auth,
        filters: its,
        start: const {'order': '4', 'state': 'passed'},
      );
    }, answers: {'/workforce/offices/22/results': results});
    filters.workforce.choose('22');
    await screen.settle();
    // Back in the first one nothing is narrowed anew that the reader has left.
    filters.workforce.choose('21');
    await screen.settle();

    expect(
      [
        for (final one in screen.asked)
          if (one.path.endsWith('/results'))
            '${one.path.split('/')[3]} ${one.url.queryParameters['order']} ${one.url.queryParameters['state']}',
      ],
      ['21 4 passed', '22 null passed', '21 null passed'],
    );
  });
}
