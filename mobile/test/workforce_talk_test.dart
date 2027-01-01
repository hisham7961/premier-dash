/// Messages, meetings, the assistant of the reader and the talk with an AI employee on the phone: a message is about
/// something, the minutes say who said what with which source, and an employee is spoken with in the one conversation
/// of the app.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/answer_offer.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/person_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/project_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/call_meeting.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/meeting_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/meetings_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/message_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/messages_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/my_assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/talk/talk_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _all = ['workforce.view', 'workforce.view_costs', 'workforce.use_ai', 'ai.use'];

final _pages = <String, Opens>{
  'messages': _messages,
  'one message': _message,
  'meetings': _meetings,
  'one meeting': _meeting,
  'calling a meeting': (auth, filters) => CallMeetingScreen(auth: auth, filters: filters),
  'my assistant': _assistant,
  'the talk with an employee': _employee,
};

Widget _messages(AuthController auth, FiltersController filters) =>
    MessagesScreen(auth: auth, filters: filters);
Widget _message(AuthController auth, FiltersController filters) =>
    MessageScreen(51, auth: auth, filters: filters);
Widget _meetings(AuthController auth, FiltersController filters) =>
    MeetingsScreen(auth: auth, filters: filters);
Widget _meeting(AuthController auth, FiltersController filters) =>
    MeetingScreen(70, auth: auth, filters: filters);
Widget _assistant(AuthController auth, FiltersController filters) =>
    MyAssistantScreen(auth: auth, filters: filters);
Widget _employee(AuthController auth, FiltersController filters) =>
    EmployeeScreen(auth: auth, filters: filters, id: 12, part: 'talk');

Map<String, Object> _answers() => {
  ...kept('people'),
  ...kept('talk'),
  '$office/deployments/12': withData(kept('people')['$office/deployments/13'], {
    'id': 'd12',
    'assistant_of': null,
  }),
  '/ai/status': {
    'data': {'ready': false, 'blockers': <Object>[]},
  },
};

/// What people wrote stands in the language they wrote it in.
final _written = () {
  final found = <String>{};
  void read(Object? some, [String? key]) {
    if (some is Map) {
      for (final MapEntry(:key, :value) in some.entries) {
        // What is said in both languages has to be read in that of the reader.
        if (key != 'en') read(value, some['${key}_ar'] == null ? '$key' : 'both');
      }
    } else if (some is List) {
      for (final one in some) {
        read(one, key);
      }
    } else if (some is String && key != 'both' && (key == 'agenda' || some.contains(' '))) {
      found.addAll([some, beginningOf(some)]);
    }
  }

  read(_answers());

  return RegExp(
    [
      for (final words in found.toList()..sort((one, other) => other.length - one.length))
        RegExp.escape(words),
    ].join('|'),
  );
}();

/// The answers with some of the meeting said otherwise, and of its minutes.
Map<String, Object> _meetingWith(Json over, [Json minutes = const {}]) {
  final told = kept('talk')['$office/meetings/70'];
  final its = mapOf(mapOf(mapOf(told)['data'])['minutes']);

  return {
    '$office/meetings/70': withData(told, {
      ...over,
      'minutes': {...its, ...minutes},
    }),
  };
}

Future<LegalScreen> _open(
  WidgetTester tester,
  Opens page, {
  Map<String, Object> also = const {},
  List<String> permissions = _all,
  String locale = 'en',
  Size size = const Size(390, 9000),
}) => openWorkforce(
  tester,
  page: page,
  pages: everyPage,
  answers: {..._answers(), ...also},
  permissions: permissions,
  locale: locale,
  size: size,
);

/// One turn of a talk: what was asked, and what the server says to it.
Map<String, Object> _answered(List<Object> blocks) => {
  'data': {
    'conversation': {'id': 8, 'title': 'Prices', 'message_count': 2},
    'question': {'id': 80, 'role': 'user', 'status': 'answered', 'content': 'x'},
    'message': {
      'id': 81,
      'role': 'assistant',
      'status': 'answered',
      'content': 'Out of my records.',
      'blocks': blocks,
    },
  },
};

void main() {
  standsEverywhere(_pages, _answers, permissions: _all, latin: _written);

  group('messages', () {
    testWidgets('each says who wrote for whom, and what it is about opens with one step', (
      tester,
    ) async {
      final screen = await _open(tester, _messages);

      expect(screen.says('Rana Example to Test Reader'), isTrue);
      expect(screen.says('Nour (AI employee) for Test Reader to Salem (AI employee)'), isTrue);
      expect(screen.says('Unread (1)'), isTrue);
      expect(screen.says('You are mentioned'), isTrue);
      expect(screen.says('One record is withheld from you.'), isTrue);
      expect(find.text('About: \u2068Compare the glove suppliers\u2069'), findsWidgets);
    });

    testWidgets('an empty box says so in its own words, and a refusal is no empty box', (
      tester,
    ) async {
      Object told = {
        'data': <Object>[],
        'meta': {'total': 0, 'page': 1, 'pages': 1, 'inbox': 0, 'unread': 0, 'may': <Object>[]},
      };
      final screen = await _open(tester, _messages, also: {'$office/messages': (Asked _) => told});

      expect(screen.says('Nobody has written to you yet.'), isTrue);
      expect(screen.says('Write a message'), isFalse);
      await screen.tap('Sent');
      expect(screen.says('You have not written anything yet.'), isTrue);
      expect(screen.asked.last.query['box'], 'sent');
      told = 403;
      await screen.tap('Mentions');
      expect(screen.says('Nobody has mentioned you yet.'), isFalse);
      expect(screen.says('Your account does not have access to this.'), isTrue);
    });

    testWidgets('opening one reads what was unread and nothing else', (tester) async {
      final screen = await _open(
        tester,
        _message,
        also: {'POST $office/messages/51/read': (204, <String, Object>{})},
      );

      expect(
        [
          for (final one in screen.asked)
            if (one.method == 'POST') one.path,
        ],
        ['$office/messages/51/read'],
      );
      await screen.tap('In 2 inboxes');
      expect(screen.says('has not opened it') || screen.says('opened it, '), isTrue);
      expect(screen.says('About this work'), isTrue);
    });

    testWidgets('an answer goes to the person who wrote last, about the same work', (tester) async {
      var refused = true;
      final screen = await _open(
        tester,
        _message,
        also: {
          'POST $office/messages': (Asked _) => refused
              ? (
                  422,
                  {
                    'message': 'No',
                    'errors': {
                      'words': ['It was not sent.'],
                    },
                  },
                )
              : (201, {'data': <String, Object>{}}),
        },
      );

      await screen.tap('Answer');
      expect(screen.says('About: Compare the glove suppliers'), isTrue);
      await screen.enter('Your message', 'Thank you.');
      await screen.tap('Send the answer');
      expect(screen.says('It was not sent.'), isTrue);
      expect(find.text('Thank you.'), findsOneWidget);
      refused = false;
      await screen.tap('Send the answer');

      final sent = sentTo(screen, 'POST', '$office/messages').map(mapOf).toList();
      expect(sent, hasLength(2));
      expect(sent.first['key'], sent.last['key'], reason: 'one press sent twice is one of it');
      expect({...sent.last}..remove('key'), {
        'kind': 'answer',
        'words': 'Thank you.',
        'about': {'kind': 'order', 'id': 4},
        'to': 'u7',
        'answers': 51,
      });
    });

    testWidgets('writing to an AI employee asks for work, and the page says why', (tester) async {
      final screen = await _open(
        tester,
        (auth, filters) => MessagesScreen(auth: auth, filters: filters, start: const {'to': 'd12'}),
        also: {
          'POST $office/messages': (201, {'data': <String, Object>{}}),
        },
      );

      expect(screen.says('An AI employee does not answer letters.'), isTrue);
      expect(screen.says('Needed by'), isTrue);
      await screen.tap('What it is');
      await screen.tap('Note');
      expect(screen.says('An AI employee does not answer a message.'), isTrue);
      expect(screen.says('Needed by'), isFalse);
      await screen.tap('Note');
      await screen.tap('Request');
      await screen.enter('Your message', 'Compare the freight costs.');
      await screen.tap('Or a department');
      await screen.tap('Finance');
      await screen.tap('Send');

      expect({...mapOf(sentTo(screen, 'POST', '$office/messages').single)}..remove('key'), {
        'kind': 'request',
        'words': 'Compare the freight costs.',
        'about': {'kind': 'department', 'id': 3},
        'to': 'd12',
      });
    });

    testWidgets('another office has its own, and those of the one before are gone', (tester) async {
      final told = mapOf(kept('talk')['$office/messages']);
      final screen = await _open(
        tester,
        _messages,
        also: {
          '/workforce/offices/22/messages': {...told, 'data': <Object>[]},
        },
      );
      final first = '${mapOf(rowsOf(told['data']).first['from'])['name']}';
      expect(screen.says(first), isTrue, reason: first);

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(
        screen.asked.where((one) => one.path.endsWith('/workforce/offices/22/messages')),
        isNotEmpty,
      );
      expect(screen.says(first), isFalse);
    });

    testWidgets('whoever may not give work is not offered to ask for it', (tester) async {
      final told = mapOf(kept('talk')['$office/messages']);
      final screen = await _open(
        tester,
        _messages,
        also: {
          '$office/messages': {
            ...told,
            'meta': {
              ...mapOf(told['meta']),
              'may': ['write'],
            },
          },
        },
      );

      await screen.tap('Write a message');
      await screen.tap('What it is');
      expect(screen.says('Escalation'), isTrue);
      expect(find.text('Request'), findsOneWidget, reason: 'the one in the list beneath');
    });
  });

  group('one meeting', () {
    testWidgets('its minutes say what is open, who said what with which source, and who decided', (
      tester,
    ) async {
      final screen = await _open(tester, _meeting);
      int at(String words) => screen.lines.indexWhere((line) => line.contains(words));

      // What its reader decides stands under the table, then what is to be done, what is still open, where the sources
      // differ, and the record in the order it came.
      final order = [
        at('Order the spring stock'),
        at('Ask the second supplier for a written'),
        at('Can they deliver before the season?'),
        at('Is the quality the same?'),
        at('The price alone does not decide it'),
        at('Two sources give another price'),
        at('We should not depend on one supplier.'),
        at('The signed offer is in the file'),
        at('The second supplier is 4.2% cheaper'),
      ];
      expect(order, isNot(contains(-1)));
      expect([...order]..sort(), order);
      expect(screen.says('3 sources'), isTrue);
      expect(screen.says('One point is not known'), isTrue);
      expect(screen.says('Approved by Test Reader, 21 Dec 2026'), isTrue);
      expect(screen.says('Found between two sources by the work itself'), isTrue);
      // The answer stands beneath its question and not a second time in the record.
      expect(screen.times('Yes, both have the same certificate.'), 1);
    });

    testWidgets('one that was called off says once that nobody of those invited joined', (
      tester,
    ) async {
      final its = mapOf(mapOf(mapOf(kept('talk')['$office/meetings/70'])['data'])['minutes']);
      final invited = rowsOf(its['people'])[2];
      final screen = await _open(
        tester,
        _meeting,
        also: _meetingWith(
          {'state': 'called_off', 'opened_at': null},
          {
            'people': [
              invited,
              {...invited, 'who': mapOf(rowsOf(its['people'])[0]['who'])},
            ],
            'employees': <Object>[],
          },
        ),
      );

      expect(screen.lines.where((line) => line.contains('Invited')), hasLength(1));
    });

    testWidgets(
      'nobody who was only invited is told to have been there, and each stay has its hours',
      (tester) async {
        final its = mapOf(mapOf(mapOf(kept('talk')['$office/meetings/70'])['data'])['minutes']);
        final people = rowsOf(its['people']);
        final screen = await _open(
          tester,
          _meeting,
          also: _meetingWith({}, {
            'people': [
              {
                ...people[0],
                'stays': [
                  {'from': '2026-12-21T08:01:00Z', 'to': '2026-12-21T08:10:00Z'},
                  {'from': '2026-12-21T08:30:00Z', 'to': '2026-12-21T08:30:20Z'},
                  {'from': '2026-12-21T08:40:00Z', 'to': null},
                ],
              },
              people[2],
            ],
          }),
        );

        expect(screen.says('11:01 to 11:10'), isTrue);
        expect(screen.says('at 11:30'), isTrue);
        expect(screen.says('since 11:40'), isTrue);
        final invited = screen.lines.indexOf('Faisal Example');
        expect(screen.lines.sublist(invited, invited + 4).join(' '), contains('Invited'));
        expect(
          screen.lines.sublist(invited, invited + 4).join(' '),
          isNot(matches(RegExp(r'\d\d:\d\d'))),
        );
      },
    );

    testWidgets(
      'whoever joins is asked whether their words may be kept, and a no goes out as a no',
      (tester) async {
        final screen = await _open(
          tester,
          _meeting,
          also: {
            ..._meetingWith({
              'may': ['join'],
            }),
            'POST $office/meetings/70/join': {'data': <String, Object>{}},
          },
        );

        expect(screen.says('Join the meeting to write in it.'), isTrue);
        await screen.tap('Join');
        expect(sentTo(screen, 'POST', '$office/meetings/70/join'), isEmpty);
        await screen.tap('Join');
        expect(sentTo(screen, 'POST', '$office/meetings/70/join'), isEmpty, reason: 'not answered');
        await screen.tap('May your words be kept?');
        await screen.tap('No, they are gone when the meeting ends');
        await screen.tap('Join');
        expect(sentTo(screen, 'POST', '$office/meetings/70/join'), [
          {'agrees_to_keep': false},
        ]);
      },
    );

    testWidgets('a decision goes out as it was read, and a no needs its reason', (tester) async {
      final screen = await _open(
        tester,
        _meeting,
        also: {
          'POST $office/meetings/70/items/20/decide': {'data': <String, Object>{}},
        },
      );

      await screen.tap('Turn down');
      await screen.tap('Turn down');
      expect(sentTo(screen, 'POST', '$office/meetings/70/items/20/decide'), isEmpty);
      await screen.enter('Reason', 'Too soon.');
      await screen.tap('Turn down');
      expect(sentTo(screen, 'POST', '$office/meetings/70/items/20/decide'), [
        {'yes': false, 'seen': 1, 'note': 'Too soon.'},
      ]);
    });

    testWidgets('nobody decides what they proposed, and a strategic one shows only the way', (
      tester,
    ) async {
      final its = mapOf(mapOf(mapOf(kept('talk')['$office/meetings/70'])['data'])['minutes']);
      final [here, approved, elsewhere] = rowsOf(its['decisions']);
      final screen = await _open(
        tester,
        _meeting,
        also: _meetingWith({}, {
          'decisions': [
            {
              ...here,
              'by': {...mapOf(here['by']), 'id': 'u1'},
              'may': <Object>[],
            },
            {...approved, 'is_ones_own': true},
            {
              ...elsewhere,
              'may': ['decide'],
            },
          ],
        }),
      );

      expect(screen.says('You proposed this. Somebody else approves it or turns it down.'), isTrue);
      expect(screen.says('The owner decided it, who had proposed it.'), isTrue);
      expect(screen.says('It is decided on the board of the strategic center.'), isTrue);
      expect(find.text('Approve'), findsNothing);
      expect(find.text('Turn down'), findsNothing);
    });

    testWidgets('what is to be done names who does it', (tester) async {
      final screen = await _open(
        tester,
        _meeting,
        also: {
          'POST $office/meetings/70/items': (201, {'data': <String, Object>{}}),
        },
      );

      await screen.tap('Lay something before the meeting');
      await screen.tap('What it is');
      await screen.tap('To do');
      await screen.tap('Who does it');
      await screen.tap('Nour');
      await tester.enterText(find.byType(EditableText).first, 'Compare the freight.');
      await screen.tap('Add to the minutes');
      expect(sentTo(screen, 'POST', '$office/meetings/70/items'), [
        {'kind': 'action', 'words': 'Compare the freight.', 'to': 'd12'},
      ]);
    });

    testWidgets('no act is drawn that the server did not offer', (tester) async {
      final minutes = mapOf(mapOf(mapOf(kept('talk')['$office/meetings/70'])['data'])['minutes']);
      await _open(
        tester,
        _meeting,
        also: _meetingWith(
          {'may': <Object>[]},
          {
            for (final part in const ['questions', 'said', 'decisions', 'actions'])
              part: [
                for (final one in rowsOf(minutes[part])) {...one, 'may': <Object>[]},
              ],
          },
        ),
      );

      for (final act in const ['Approve', 'Give as work', 'Take back', 'Join', 'Actions']) {
        expect(find.text(act), findsNothing, reason: act);
      }
    });
  });

  group('meetings', () {
    testWidgets('those of others are only counted', (tester) async {
      final now = rowsOf(mapOf(kept('talk')['$office/meetings/now'])['data']);
      final screen = await _open(
        tester,
        _meetings,
        also: {
          '$office/meetings/now': {
            'data': [
              ...now,
              {...now.first, 'meeting': 71, 'subject': null, 'is_yours_to_open': false},
            ],
          },
        },
      );

      expect(screen.says('One more meeting runs now. It is not open to you.'), isTrue);
      expect(screen.says('Asked for by Nour (AI employee)'), isTrue);
    });

    testWidgets(
      'one is called with what each AI employee has to find out, and nothing goes out before',
      (tester) async {
        final screen = await _open(
          tester,
          _pages['calling a meeting']!,
          also: {
            'POST $office/meetings': (
              201,
              {
                'data': {'id': 70},
              },
            ),
          },
        );

        expect(screen.says('Nobody is chosen yet.'), isTrue);
        await screen.tap('Choose who takes part');
        expect(find.text('Salem'), findsNothing, reason: 'it is held and can work on nothing');
        await screen.tap('Nour');
        await screen.tap('Rana Example');
        await screen.tap('Apply');
        await screen.tap('Begin now');
        expect(screen.times('This is needed first.'), 2);
        expect(sentTo(screen, 'POST', '$office/meetings'), isEmpty);
        await screen.enter('Subject', 'Freight');
        await screen.enter('What it should come to', 'To choose the carrier.');
        expect(screen.says('Begins now. Asked in: one person, one AI employee'), isTrue);
        await screen.enter('What should Nour find out?', 'Which carrier is cheaper?');
        await screen.tap('Begin now');

        final sent = mapOf(sentTo(screen, 'POST', '$office/meetings').single);
        expect(sent['key'], startsWith('phone-'));
        expect({...sent}..remove('key'), {
          'subject': 'Freight',
          'aim': 'To choose the carrier.',
          'kind': 'work',
          'keeps_words': false,
          'people': [7],
          'employees': [
            {'id': 12, 'asked_for': 'Which carrier is cheaper?'},
          ],
          'agenda': <Object>[],
        });
        expect(find.byType(MeetingScreen), findsOneWidget);
      },
    );
  });

  group('my assistant', () {
    testWidgets('nobody has one until they ask for it', (tester) async {
      final screen = await _open(
        tester,
        _assistant,
        also: {
          '$office/assistant': withData(kept('talk')['$office/assistant'], {
            'assistant': null,
            'may_ask_for_one': true,
          }),
          'POST $office/assistant': (201, {'data': <String, Object>{}}),
        },
      );

      expect(screen.says('You have no assistant here yet'), isTrue);
      await screen.tap('Ask for an assistant');
      expect(sentTo(screen, 'POST', '$office/assistant'), hasLength(1));
    });

    testWidgets(
      'a tick says what it means, and what taking it away cancels stands before it is saved',
      (tester) async {
        final screen = await _open(
          tester,
          _assistant,
          also: {
            'PUT $office/assistant': {'data': <String, Object>{}},
          },
        );

        expect(screen.says('No language model is ready.'), isTrue);
        expect(screen.says('Every report and its figures.'), isTrue);
        expect(screen.says('Report as a file'), isTrue);
        expect(
          find.bySemanticsLabel(RegExp('It needs this for: .*Report as a file')),
          findsWidgets,
        );
        expect(screen.says('It has no voice of its own.'), isTrue);
        expect(find.text('Save'), findsNothing);
        await screen.tap('View dashboard');
        await screen.tap('View reports');
        expect(screen.says('It may use from now on: View dashboard.'), isTrue);
        expect(screen.says('View reports: 2 pieces of open work are cancelled.'), isTrue);
        expect(sentTo(screen, 'PUT', '$office/assistant'), isEmpty);
        await screen.tap('Save');
        expect(sentTo(screen, 'PUT', '$office/assistant'), [
          {
            'permissions': ['dashboard.view'],
          },
        ]);
      },
    );

    testWidgets('what was ticked and not saved outlasts the page being read again', (tester) async {
      Object? told = kept('talk')['$office/assistant'];
      final screen = await _open(
        tester,
        _assistant,
        also: {'$office/assistant': (Asked _) async => told!},
      );
      List<bool?> ticks() => [
        for (final one in tester.widgetList<CheckboxListTile>(find.byType(CheckboxListTile)))
          one.value,
      ];
      Future<void> again() async {
        SectionedPage.refresh(
          tester.element(find.byWidgetPredicate((one) => one is AsyncSection).last),
        ).ignore();
        await screen.settle();
      }

      expect(ticks(), [true, false, false]);
      await screen.tap('View reports');
      expect(ticks(), [false, false, false]);
      await again();
      expect(ticks(), [false, false, false]);
      expect(find.text('Save'), findsOneWidget);

      // Something else was allowed meanwhile: it stands there now, and so does what the reader took away.
      final mine = mapOf(mapOf(told)['data']);
      final offered = listOf(mine['offered']).map(mapOf).toList();
      offered[1] = {...offered[1], 'allowed': true};
      told = {
        'data': {...mine, 'offered': offered},
      };
      await again();
      expect(ticks(), [false, true, false]);
      await screen.tap('Undo');
      expect(ticks(), [true, true, false]);
    });

    testWidgets('one that is not at work yet says so and cannot be spoken with', (tester) async {
      final screen = await _open(
        tester,
        _assistant,
        also: {
          '$office/assistant': withData(kept('talk')['$office/assistant'], {
            'context': null,
            'is_ready': false,
          }),
        },
      );

      expect(screen.says('It is there and not at work yet.'), isTrue);
      expect(screen.says('Speak with'), isFalse);
      expect(screen.says('View reports'), isTrue);
    });
  });

  group('the talk with an employee', () {
    testWidgets('is the one conversation of the app about this employee', (tester) async {
      final screen = await _open(
        tester,
        _employee,
        size: const Size(390, 3000),
        also: {'POST /ai/conversations/ask': _answered(const [])},
      );

      expect(screen.says('Nour answers out of records only, and offers the rest as work.'), isTrue);
      expect(screen.says('It asks which company you mean.'), isTrue);
      expect(screen.says('Charged: 1.20 USD'), isTrue);
      await screen.send('What holds you up?');
      expect(mapOf(sentTo(screen, 'POST', '/ai/conversations/ask').single), {
        'question': 'What holds you up?',
        'context': {'kind': 'workforce_employee', 'id': '12'},
      });
    });

    testWidgets('says what its answers rest on, what is heard and that nothing is spoken aloud', (
      tester,
    ) async {
      for (final (page, name) in [(_employee, 'Nour'), (_assistant, 'Hala')]) {
        final screen = await _open(
          tester,
          page,
          also: {'POST /ai/conversations/ask': _answered(const [])},
        );
        await screen.tap('Speak with $name');
        expect(screen.says('$name answers out of the records of this office'), isTrue);
        expect(screen.says('Nothing is recorded here. What you write is all'), isTrue);
        expect(screen.says('The platform makes no voice, so nothing is spoken aloud.'), isTrue);
        expect(screen.says('Answers come from your own synchronised data.'), isFalse);
      }

      final screen = await _open(tester, _meeting);
      await screen.tap('Lay something before the meeting');
      expect(screen.says('Nothing is recorded here. What you write is all'), isTrue);
    });

    testWidgets('whoever may not use the assistant is told so', (tester) async {
      final screen = await _open(
        tester,
        _employee,
        permissions: const ['workforce.view', 'workforce.use_ai'],
      );

      expect(screen.says('You do not have the permission to use the assistant'), isTrue);
      expect(screen.says('Speak with'), isFalse);
      expect(screen.asked.where((one) => one.path.startsWith('/ai/')), isEmpty);
    });

    testWidgets('work that is not open to the reader is not told to be none', (tester) async {
      final screen = await _open(
        tester,
        _employee,
        also: {
          '$office/employees/12/talk': withData(kept('talk')['$office/employees/12/talk'], {
            'doing': <Object>[],
            'has_more': ['doing'],
            'may': <Object>[],
            'why_not': {'en': 'You may not give work here.', 'ar': 'لا يحق لك إسناد العمل هنا.'},
          }),
        },
      );

      expect(screen.says('What there is is not open to you.'), isTrue);
      expect(screen.says('Nothing at the moment.'), isFalse);
      expect(screen.says('You may not give work here.'), isTrue);
      expect(find.text('Give work'), findsNothing);
    });

    testWidgets('stands not where the reader may not use it, whatever the link says', (
      tester,
    ) async {
      final screen = await _open(tester, _employee, permissions: const ['workforce.view']);

      expect(find.text('Talk'), findsNothing);
      expect(screen.says('Speak with'), isFalse);
      expect(find.text('Now'), findsOneWidget);
    });

    testWidgets('what an answer offers becomes work only after a press, and once', (tester) async {
      final screen = await _open(
        tester,
        (auth, filters) => Scaffold(
          body: AnswerOffer(
            const {
              'path': '$office/employees/12/work',
              'can_make': true,
              'parameters': {'question': 'What do others pay?'},
            },
            auth: auth,
            filters: filters,
            turn: 81,
          ),
        ),
        also: {
          'POST $office/employees/12/work': (
            201,
            {
              'data': {'id': 9, 'to': '/workforce/work/9?office=21'},
            },
          ),
        },
      );

      expect(screen.says('Can be taken as work'), isTrue);
      expect(screen.says('What do others pay?'), isTrue);
      await screen.tap('Give this as work');
      expect(sentTo(screen, 'POST', '$office/employees/12/work'), [
        {'question': 'What do others pay?', 'offered_in': 81},
      ]);
      expect(screen.says('Given as work'), isTrue);
      expect(find.text('Give this as work'), findsNothing);
      expect(find.text('Open the work'), findsOneWidget);
    });
  });

  group('what was written about something', () {
    for (final (name, page, about) in [
      ('stands on the page of a piece of work', _order, ('order', '4')),
      ('stands on the page of a project', _project, ('project', '4')),
    ]) {
      testWidgets(name, (tester) async {
        final screen = await _open(
          tester,
          page,
          also: {
            ...kept('quality'),
            ...kept('work'),
            ...kept('chief'),
            ...kept('talk'),
            '$office/costs/of/${about.$1}/4': kept('cost')['$office/costs/of/order/39']!,
          },
        );
        final asked = screen.asked.singleWhere((one) => one.path == '$office/messages');

        expect(asked.query, containsPair(about.$1, about.$2));
        expect(screen.says('Messages about this'), isTrue);
        await screen.tap('Write a message');
        expect(find.text('What it is about'), findsNothing);
      });
    }

    testWidgets('a colleague is written to from their page', (tester) async {
      final screen = await _open(
        tester,
        (auth, filters) => PersonScreen(auth: auth, filters: filters, user: 3),
      );

      expect(find.text('Write a message'), findsWidgets);
      expect(screen.says('null'), isFalse);
    });
  });
}

Widget _order(AuthController auth, FiltersController filters) =>
    OrderScreen(4, auth: auth, filters: filters);
Widget _project(AuthController auth, FiltersController filters) =>
    ProjectScreen(4, auth: auth, filters: filters);
