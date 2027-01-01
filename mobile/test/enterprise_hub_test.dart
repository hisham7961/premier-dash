/// What happened on the phone: the list with what came of each, playing again once it is said what would come of it,
/// one event from its message to its end, and the addresses of providers.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/ui/screens/enterprise/hub/event_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/hub/events_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/hub/follows_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/hub/messages_screen.dart';

import 'enterprise_screen.dart';

Map<String, dynamic> _w(String code, String en) => {'code': code, 'en': en, 'ar': 'ع $en'};

Map<String, dynamic> _turn(String state, String words, [Map<String, dynamic> over = const {}]) => {
  'hearer': _w('guardians', 'The guardians'),
  'state': _w(state, words),
  'why': null,
  'came': null,
  'tries': 0,
  'next_at': null,
  'ended_at': null,
  ...over,
};

Map<String, dynamic> _event(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'type': _w('order.new', 'A new order'),
  'severity': _w('info', 'For information'),
  'occurred_at': '2026-12-20T08:00:00+00:00',
  'received_at': '2026-12-20T08:01:00+00:00',
  'source': {'id': 3, 'name': 'Store of invention'},
  'about': _w('commerce.orders', 'Orders'),
  'about_key': 'INV-$id',
  'is_withheld': false,
  'facts': [
    {
      'key': 'amount',
      'name': _w('amount', 'Amount'),
      'kind': 'amount',
      'value': '12.500000',
      'currency': 'KWD',
      'decimals': 3,
      'words': null,
    },
  ],
  'turns': [_turn('done', 'Heard')],
  ...over,
};

const _at = '/enterprise/companies/1';
const _view = ['enterprise.view', 'enterprise.reprocess', 'enterprise.connect'];

void main() {
  testWidgets('what happened is played again once it is said what would come of it', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventsScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/events': {
          'data': [
            _event(1),
            _event(2, {
              'turns': [_turn('done', 'Heard'), _turn('set_aside', 'Set aside')],
            }),
          ],
          'meta': {
            'current_page': 1,
            'last_page': 1,
            'total': 2,
            'types': [_w('order.new', 'A new order')],
            'severities': [_w('info', 'For information')],
            'sources': <Object>[],
            'turns': [_w('set_aside', 'Set aside')],
            'hearers': [_w('guardians', 'The guardians')],
            'health': {
              'state': 'aside',
              'minutes': 0,
              'turned_away': 1,
              'aside': 1,
              'held_back': 2,
            },
            'may': ['again'],
          },
        },
        'POST $_at/events/foresee': {
          'data': {
            'happens': 1,
            'each': [
              {
                'event_id': 2,
                'hearer': _w('guardians', 'The guardians'),
                'what': _w('heard_again', 'Hears it again'),
              },
            ],
          },
        },
        'POST $_at/events/again': {
          'data': {'id': 1},
        },
      },
    );

    for (final words in [
      'Orders INV-1',
      '12.500',
      'Set aside',
      '1 was set aside',
      '2 are held back',
      'Messages of a provider are turned away',
      'For information',
      'Store of invention',
      'Heard',
      '2 events',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await tester.ensureVisible(find.byType(Checkbox).at(1));
    await tester.tap(find.byType(Checkbox).at(1));
    await screen.settle();
    expect(screen.says('1 event chosen'), isTrue);
    await screen.tap('Play again');
    expect(screen.says('1 effect would come of it.'), isTrue);
    await screen.enter('Why', 'The rule was corrected');
    await screen.send('Play again');

    final sent = screen.asked.lastWhere((one) => one.path.endsWith('/events/again')).body! as Map;
    expect(sent['events'], [2]);
    expect(sent['why'], 'The rule was corrected');

    // What was set aside is one press away: the list is asked for it by the name the server knows.
    await screen.tap('Look at those set aside');
    expect(
      screen.asked.lastWhere((one) => one.path.endsWith('/events')).query['turn'],
      'set_aside',
    );
  });

  testWidgets('a reader who may not play again chooses nothing, and is told what is held back', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/events': {
          'data': [
            _event(1, {'turns': <Object>[]}),
            _event(2, {'occurred_at': '2026-12-19T08:00:00+00:00', 'is_withheld': true}),
          ],
          'meta': {
            'current_page': 1,
            'last_page': 1,
            'total': 2,
            'severities': [_w('info', 'For information')],
            'hearers': [_w('guardians', 'The guardians')],
            'health': {
              'state': 'behind',
              'minutes': 12,
              'turned_away': 0,
              'aside': 1,
              'held_back': 0,
            },
            'may': <Object>[],
          },
        },
      },
    );

    for (final words in [
      'The oldest that is due has waited for 12 minutes',
      '1 was set aside',
      'Written down only',
      'What it says is for those',
      '19 Dec',
      '20 Dec',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(find.byType(Checkbox), findsNothing);
    await screen.tap('1 event');
    final asked = screen.asked.lastWhere((one) => one.path.endsWith('/events')).query;
    expect((asked['from'], asked['to']), ('2026-12-20', '2026-12-20'));
  });

  testWidgets('what a link keeps the events to is asked for before the choices are known', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) =>
          EventsScreen(auth: auth, filters: filters, start: const {'severity': 'info'}),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/events': {
          'data': [
            _event(1, {'turns': <Object>[]}),
          ],
          'meta': {
            'current_page': 1,
            'last_page': 1,
            'total': 1,
            'severities': [_w('info', 'For information')],
            'hearers': <Object>[],
            'health': {
              'state': 'flowing',
              'minutes': 0,
              'turned_away': 0,
              'aside': 0,
              'held_back': 0,
            },
            'may': <Object>[],
          },
        },
      },
    );
    final asked = screen.asked.firstWhere((one) => one.path.endsWith('/events'));
    expect(asked.query['severity'], 'info');
    expect(screen.says('For information'), isTrue);
  });

  testWidgets('a row of an event is one sentence, and its days leave out the year that runs', (
    tester,
  ) async {
    final day = DateTime.now()
        .subtract(const Duration(days: 20))
        .toIso8601String()
        .substring(0, 10);
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventsScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/events': {
          'data': [
            _event(1, {
              'facts': [
                {
                  'key': 'due',
                  'name': _w('due', 'Expected on'),
                  'kind': 'day',
                  'value': day,
                  'words': null,
                },
                {
                  'key': 'before',
                  'name': _w('before', 'Before that on'),
                  'kind': 'day',
                  'value': '2019-03-15',
                  'words': null,
                },
              ],
            }),
          ],
          'meta': {
            'current_page': 1,
            'last_page': 1,
            'total': 1,
            'types': <Object>[],
            'severities': <Object>[],
            'sources': <Object>[],
            'turns': <Object>[],
            'hearers': <Object>[],
            'health': {'state': 'fine', 'minutes': 0, 'turned_away': 0, 'aside': 0, 'held_back': 0},
            'may': <Object>[],
          },
        },
      },
    );

    final said = screen.lines.join('\n').replaceAll('\u00A0', ' ');
    final short = const Formats('en').dayInList(day).replaceAll(RegExp('[\u2066-\u2069]'), '');
    expect(short, isNot(contains(day.substring(0, 4))));
    expect(
      said,
      contains('For information, orders INV-1, expected on: $short, before that on: 15 Mar 2019'),
    );
  });

  testWidgets('before anything happened the list says so, and how it stands', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventsScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/events': {
          'data': <Object>[],
          'meta': {
            'current_page': 1,
            'last_page': 1,
            'total': 0,
            'health': {
              'state': 'nothing_yet',
              'minutes': 0,
              'turned_away': 0,
              'aside': 0,
              'held_back': 0,
            },
            'may': ['again'],
          },
        },
        '$_at/event-follows': {
          'data': <Object>[],
          'choices': <Object>[],
          'severities': <Object>[],
          'may': <Object>[],
        },
      },
    );
    expect(screen.says('Nothing happened yet.'), isTrue);
    expect(screen.says('Nothing has come in yet'), isTrue);
    await screen.tap('What follows');
    expect(screen.asked.last.path, contains('event-follows'));
  });

  testWidgets('one event says how it came, who heard of it, and what is withheld', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventScreen(2, auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/events/2': {
          'data': _event(2, {
            'facts': <Object>[],
            'is_withheld': true,
            'about_key': null,
            'run_id': null,
            'message': {
              'id': 5,
              'kind': 'orders/create',
              'state': _w('done', 'Worked off'),
              'received_at': '2026-12-20T08:00:30+00:00',
              'times': 2,
              'read': [
                {..._w('new', 'New'), 'count': 1},
              ],
            },
            'together': 1,
            'hearers': <Object>[],
            'may': <Object>[],
            'again': <Object>[],
            'turns': [
              _turn('set_aside', 'Set aside', {
                'why': _w('keeps_failing', 'It kept failing'),
                'tries': 7,
              }),
            ],
          }),
        },
      },
    );

    for (final words in [
      'What it says is for those',
      'A message of the provider',
      'arrived 2 times',
      'New: 1',
      '1 more event came the same way',
      'It kept failing',
      'after 7 failures',
      'A new order',
      'For information',
      'It happened',
      'orders/create',
      'worked off',
      'Set aside',
      'Store of invention',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // A record says its days whole, as the release before did.
    for (final at in const ['2026-12-20T08:00:00+00:00', '2026-12-20T08:00:30+00:00']) {
      expect(screen.says(const Formats('en').dateTime(at)), isTrue, reason: at);
    }
    expect(const Formats('en').dateTime('2026-12-20T08:00:00+00:00'), contains('2026'));
    expect(screen.says('Play again'), isFalse);
  });

  testWidgets(
    'one that was set aside is played again from its own page, and what was done before stands there',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => EventScreen(2, auth: auth, filters: filters),
        permissions: _view,
        answers: {
          '$_at/events/2': {
            'data': _event(2, {
              'run_id': 9,
              'message': null,
              'together': 0,
              'facts': [
                ..._event(2)['facts'] as List,
                {
                  'key': 'reason',
                  'name': _w('reason', 'Reason'),
                  'kind': 'code',
                  'value': 'late',
                  'currency': null,
                  'decimals': null,
                  'words': _w('late', 'It came late'),
                },
              ],
              'hearers': [_w('guardians', 'The guardians')],
              'may': ['again'],
              'turns': [
                _turn('set_aside', 'Set aside', {'why': _w('keeps_failing', 'It kept failing')}),
                _turn('working', 'Under way', {
                  'hearer': _w('employees', 'AI employees'),
                  'tries': 1,
                  'next_at': '2026-12-20T10:00:00+00:00',
                }),
              ],
              'again': [
                {
                  'id': 1,
                  'why': 'The rule was wrong',
                  'by': {'id': 1, 'name': 'Noor of invention'},
                  'at': '2026-12-20T09:00:00+00:00',
                  'each': [
                    {
                      'hearer': _w('guardians', 'The guardians'),
                      'what': _w('heard_again', 'Heard it again'),
                      'came': _w('woken', 'They were woken'),
                    },
                    {
                      'hearer': _w('employees', 'AI employees'),
                      'what': _w('had_its_effect', 'Had its effect'),
                      'came': _w('unchanged', 'Nothing changed'),
                    },
                  ],
                },
              ],
            }),
          },
          'POST $_at/events/foresee': {
            'data': {
              'happens': 1,
              'each': [
                {
                  'event_id': 2,
                  'hearer': _w('guardians', 'The guardians'),
                  'what': _w('heard_again', 'Hears it again'),
                },
              ],
            },
          },
          'POST $_at/events/again': {
            'data': {'id': 1},
          },
        },
      );

      for (final words in [
        '12.500',
        'Orders INV-2',
        'A reading',
        'It was found while the source was read',
        'Reason',
        'It came late',
        'Under way',
        'after 1 failure',
        'Next try at',
        'Played again',
        'The rule was wrong',
        'Noor of invention',
        'Heard it again',
        'They were woken',
        'Had its effect',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
      expect(screen.says('Nothing changed'), isFalse);

      await screen.tap('Play again');
      expect(screen.says('1 effect would come of it.'), isTrue);
      await screen.enter('Why', 'The rule was corrected');
      await screen.send('Play again');
      final sent = screen.asked.lastWhere((one) => one.path.endsWith('/events/again')).body! as Map;
      expect(sent['events'], [2]);
      expect(sent['why'], 'The rule was corrected');
      // The page is read again after it.
      expect(screen.asked.where((one) => one.path.endsWith('/events/2')).length, greaterThan(1));
    },
  );

  testWidgets('a kind nobody hears of is only written down', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => EventScreen(2, auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/events/2': {
          'data': _event(2, {
            'facts': <Object>[],
            'run_id': null,
            'message': null,
            'together': 0,
            'hearers': <Object>[],
            'may': ['again'],
            'turns': <Object>[],
            'again': <Object>[],
          }),
        },
      },
    );

    expect(screen.says('Nobody hears of this kind. It is only written down.'), isTrue);
    expect(screen.says('Orders INV-2'), isTrue);
    expect(screen.says('Play again'), isFalse);
  });

  testWidgets('what follows of a kind goes back to what is usual', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FollowsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.administer'],
      answers: {
        '$_at/event-follows': {
          'data': [
            {
              'type': _w('order.new', 'A new order'),
              'usually': _w('info', 'For information'),
              'follows': <Object>[],
              'from': 'info',
              'usual': ['guardians'],
              'is_chosen': true,
            },
          ],
          'choices': [_w('guardians', 'The guardians')],
          'severities': [_w('info', 'For information')],
          'may': ['choose'],
        },
        'PUT $_at/event-follows/order.new': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('Written down only'), isTrue);
    expect(screen.says('Chosen here'), isTrue);
    expect(screen.says('Of 1 kinds, 1 were changed for this company.'), isTrue);
    await screen.tap('As usual again');
    await screen.send('As usual again');
    final sent = screen.asked.lastWhere((one) => one.path.contains('event-follows/')).body! as Map;
    expect(sent, {'follows': null});
  });

  testWidgets('the kinds that set off the same stand together, and one is changed from its row', (
    tester,
  ) async {
    Map<String, dynamic> kind(String code, String name, String severity, List<String> follows) => {
      'type': _w(code, name),
      'usually': _w(severity, severity == 'critical' ? 'Critical' : 'Information'),
      'follows': follows,
      'from': 'info',
      'usual': follows,
      'is_chosen': false,
    };
    Map<String, Object> answers(List<String> may) => {
      '$_at/event-follows': {
        'data': [
          kind('order.new', 'A new order', 'info', []),
          kind('service.down', 'Service down', 'critical', ['finding', 'brief']),
        ],
        'choices': [_w('finding', 'Guardians look into it'), _w('brief', 'It stands in the brief')],
        'severities': [_w('info', 'Information'), _w('critical', 'Critical')],
        'may': may,
      },
      'PUT $_at/event-follows/service.down': {'data': <String, Object>{}},
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FollowsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.administer'],
      answers: answers(['choose']),
    );

    for (final words in [
      'Kinds of event',
      'All 2 kinds follow the usual rule; none was changed here.',
      'Guardians look into it, it stands in the brief',
      'From: Information',
      'Service down',
      'Usually critical',
      'Written down only',
      'A new order',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('As usual again'), isFalse);

    await tester.ensureVisible(find.byKey(const ValueKey('kind.service.down')));
    await tester.tap(find.byKey(const ValueKey('kind.service.down')));
    await screen.settle();
    expect(screen.says('What follows of: Service down'), isTrue);
    expect(screen.says('Less grave ones are only written down.'), isTrue);
    await screen.send('Save');
    final sent = screen.asked.lastWhere((one) => one.path.endsWith('event-follows/service.down'));
    expect(sent.body, {
      'follows': ['finding', 'brief'],
      'from': 'info',
    });
  });

  testWidgets('a reader who may not choose reads what follows and opens no form', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FollowsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/event-follows': {
          'data': [
            {
              'type': _w('order.new', 'A new order'),
              'usually': _w('info', 'For information'),
              'follows': ['brief'],
              'from': 'info',
              'usual': <Object>[],
              'is_chosen': true,
            },
          ],
          'choices': [_w('brief', 'It stands in the brief')],
          'severities': [_w('info', 'For information')],
          'may': <Object>[],
        },
      },
    );

    expect(screen.says('Chosen here'), isTrue);
    expect(screen.says('It stands in the brief'), isTrue);
    expect(screen.says('As usual again'), isFalse);
    await tester.ensureVisible(find.byKey(const ValueKey('kind.order.new')));
    // The row takes no touch at all.
    await tester.tap(find.byKey(const ValueKey('kind.order.new')), warnIfMissed: false);
    await screen.settle();
    expect(screen.says('What follows of'), isFalse);
  });

  testWidgets('a message keeps back what it is about from whoever may not read its area', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/hooks': {'refused_days': 7, 'data': <Object>[]},
        '$_at/messages': {
          'data': [
            {
              'id': 5,
              'kind': 'orders/create',
              'state': _w('done', 'Worked off'),
              'why': null,
              'dataset': _w('orders', 'Orders'),
              'key': null,
              'is_withheld': true,
              'read': <Object>[],
              'received_at': '2026-12-20T08:00:30Z',
              'may': <Object>[],
              'source': {'id': 3, 'name': 'Store of invention'},
            },
          ],
          'meta': {'current_page': 1, 'last_page': 1, 'total': 1, 'states': <Object>[]},
        },
      },
    );
    expect(screen.says('for those who may read this area'), isTrue);
  });

  testWidgets('an address is paused here and made on a wider screen', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/hooks': {
          'refused_days': 7,
          'data': [
            {
              'source': {'id': 3, 'name': 'Store of invention'},
              'tells': [_w('commerce.orders', 'Orders')],
              'may': <Object>[],
              'hook': {
                'id': 4,
                'state': _w('open', 'Open'),
                'why_not': null,
                'lock_version': 2,
                'before_until': null,
                'last_at': null,
                'is_quiet': true,
                'refused': [
                  {..._w('too_old', 'Too old'), 'times': 12, 'off_by': 3600},
                ],
                'may': ['secret', 'pause', 'close'],
              },
            },
          ],
        },
        '$_at/messages': {
          'data': <Object>[],
          'meta': {'current_page': 1, 'last_page': 1, 'total': 0, 'states': <Object>[]},
        },
        'PUT $_at/hooks/4/state': {'data': <String, Object>{}},
      },
    );
    for (final words in [
      'no message told of',
      'Too old: 12',
      'off by 60 minutes',
      'None yet',
      'on a wider screen',
      'No message came yet.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    for (final words in [
      'Open',
      'Tells of: Orders',
      'Turned away in the last 7 days',
      '12',
      'messages were turned away',
      'Store of invention went quiet',
      'Close for good',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // The only address stands open, with what can be done with it.
    await screen.tap('Pause');
    expect(screen.says('Nobody is let in until you open it again'), isTrue);
    await screen.send('Pause');
    final sent = screen.asked.lastWhere((one) => one.path.endsWith('/state')).body! as Map;
    expect(sent, {'state': 'paused', 'lock_version': 2});
  });

  Map<String, dynamic> door(int id, String name, {Map<String, dynamic>? hook, List<String>? may}) =>
      {
        'source': {'id': id, 'name': name},
        'tells': [_w('commerce.orders', 'Orders'), _w('commerce.products', 'Products')],
        'may': may ?? <Object>[],
        'hook': hook == null
            ? null
            : {
                'id': id + 1,
                'state': _w('open', 'Open'),
                'why_not': null,
                'lock_version': 2,
                'before_until': null,
                'last_at': '2026-12-20T08:00:30Z',
                'is_quiet': false,
                'refused': <Object>[],
                'may': <Object>[],
                ...hook,
              },
      };
  Map<String, dynamic> message(int id, String state, String said, {List<String> may = const []}) =>
      {
        'id': id,
        'kind': 'orders/create',
        'state': _w(state, said),
        'why': state == 'set_aside'
            ? _w('not_there', 'The source has nothing under this number')
            : null,
        'dataset': _w('orders', 'Orders'),
        'key': 'INV-$id',
        'is_withheld': false,
        'tries': state == 'set_aside' ? 3 : 0,
        'next_at': null,
        'read': state == 'done'
            ? [
                {..._w('new', 'New'), 'count': 2},
              ]
            : <Object>[],
        'received_at': '2026-12-${id + 10}T08:00:30Z',
        'may': may,
        'source': {'id': 3, 'name': 'Store of invention'},
      };
  Map<String, dynamic> messages(List<Map<String, dynamic>> all, [int? total]) => {
    'data': all,
    'meta': {
      'current_page': 1,
      'last_page': 1,
      'total': total ?? all.length,
      'states': [
        _w('waiting', 'Waits for its turn'),
        _w('done', 'Done'),
        _w('set_aside', 'Set aside'),
      ],
    },
  };

  testWidgets('what was set aside is one press away and is worked off once more from its row', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/hooks': {
          'refused_days': 7,
          'data': [
            door(3, 'Store of invention', hook: const {}),
            door(5, 'Courier of invention', hook: const {'last_at': null}),
          ],
        },
        '$_at/messages': messages([
          message(9, 'done', 'Done'),
          message(8, 'set_aside', 'Set aside', may: ['again']),
          message(7, 'done', 'Done'),
          message(6, 'done', 'Done'),
        ]),
        'POST $_at/messages/8/again': {'data': <String, Object>{}},
      },
    );
    for (final words in [
      'What came',
      'Set aside 1',
      'Done 3',
      'What is in the way',
      'message was set aside',
      'Orders INV-8',
      'The source has nothing under this number',
      'orders/create',
      'New: 2',
      'State: Done',
      'Source: Store of invention',
      '4 messages',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }

    await screen.tap('Look at those set aside');
    final asked = screen.asked.lastWhere((one) => one.path.endsWith('/messages'));
    expect(asked.query['state'], 'set_aside');
    // The threads still show all that came.
    expect(screen.says('Done 3'), isTrue);

    await screen.tap('Work it off once more');
    expect(screen.says('Work this message off once more'), isTrue);
    await screen.enter('Why', 'It was restored there');
    await screen.send('Work it off once more');
    final sent = screen.asked.lastWhere((one) => one.path.endsWith('/messages/8/again')).body;
    expect(sent, {'why': 'It was restored there'});
  });

  testWidgets('a link names the state, and a reader without the right is given no act', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) =>
          MessagesScreen(auth: auth, filters: filters, start: const {'state': 'set_aside'}),
      permissions: _view,
      answers: {
        '$_at/hooks': {
          'refused_days': 7,
          'data': [door(3, 'Store of invention', hook: const {})],
        },
        '$_at/messages': messages([message(8, 'set_aside', 'Set aside')]),
      },
    );
    final asked = screen.asked.firstWhere((one) => one.path.endsWith('/messages'));
    expect(asked.query['state'], 'set_aside');
    expect(screen.says('The source has nothing under this number'), isTrue);
    for (final words in ['Work it off once more', 'Pause', 'Close for good', 'on a wider screen']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });

  testWidgets('an address that waits for its secret says so first, and a paused one is opened', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/hooks': {
          'refused_days': 7,
          'data': [
            door(
              3,
              'Store of invention',
              hook: {
                'state': _w('paused', 'Paused'),
                'why_not': _w('source_taken_away', 'The source was taken away'),
                'before_until': '2026-12-21T08:00:00Z',
                'may': ['open', 'close'],
              },
            ),
            door(
              5,
              'Bank of invention',
              hook: {
                'state': _w('waits', 'Waits for its secret'),
                'last_at': null,
                'may': ['secret'],
              },
            ),
            door(6, 'Courier of invention', may: ['make']),
          ],
        },
        '$_at/messages': messages([]),
        'PUT $_at/hooks/4/state': {'data': <String, Object>{}},
      },
    );
    for (final words in [
      'No message came yet.',
      'Bank of invention waits for its secret',
      'nothing is let in at its address',
      'on a wider screen',
      'Courier of invention can tell by itself',
      'No address yet',
      'Paused',
      'The source was taken away',
      'None yet',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await tester.ensureVisible(find.textContaining('Store of invention').first);
    await tester.tap(find.textContaining('Store of invention').first);
    await screen.settle();
    expect(screen.says('The secret before holds until'), isTrue);
    expect(screen.says('Tells of: Orders'), isTrue);
    await screen.tap('Open again');
    await screen.send('Open again');
    final sent = screen.asked.lastWhere((one) => one.path.endsWith('/hooks/4/state')).body;
    expect(sent, {'state': 'open', 'lock_version': 2});
  });

  testWidgets(
    'the messages of another company are asked for, and those of the one before are gone',
    (tester) async {
      const other = '/enterprise/companies/2';
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
        permissions: _view,
        answers: {
          '$_at/hooks': {'refused_days': 7, 'data': <Object>[]},
          '$_at/messages': messages([message(9, 'done', 'Done')]),
          '$other/hooks': {'refused_days': 7, 'data': <Object>[]},
          '$other/messages': messages([]),
        },
      );
      expect(screen.says('INV-9'), isTrue);

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(screen.asked.where((one) => one.path.endsWith('$other/messages')), hasLength(1));
      expect(screen.says('INV-9'), isFalse);
      expect(screen.says('None of the sources of this company can tell by itself.'), isTrue);
    },
  );

  testWidgets('before any source can tell the page says so once', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MessagesScreen(auth: auth, filters: filters),
      permissions: _view,
      answers: {
        '$_at/hooks': {'refused_days': 7, 'data': <Object>[]},
        '$_at/messages': messages([]),
      },
    );
    expect(screen.says('None of the sources of this company can tell by itself.'), isTrue);
    expect(screen.says('Until then everything comes by reading.'), isTrue);
    expect(screen.says('No message came yet.'), isFalse);
  });

  testWidgets('how it stands and what follows stand where no event fits and where none came', (
    tester,
  ) async {
    const health = {'state': 'behind', 'minutes': 12, 'turned_away': 0, 'aside': 0, 'held_back': 2};
    for (final isMissing in const [false, true]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) =>
            EventsScreen(start: const {'from': '2026-12-01'}, auth: auth, filters: filters),
        permissions: const [..._view, 'enterprise.administer'],
        answers: {
          '$_at/events': isMissing
              ? 500
              : {
                  'data': <Object>[],
                  'meta': {
                    'current_page': 1,
                    'last_page': 1,
                    'total': 0,
                    'health': health,
                    'may': <Object>[],
                  },
                },
          '/enterprise/center/hub-health': {
            'data': {...health, 'held_back': 5},
          },
          '$_at/event-follows': {
            'data': <Object>[],
            'choices': <Object>[],
            'severities': <Object>[],
            'may': <Object>[],
          },
        },
      );
      expect(screen.lines.contains('Try again'), isMissing);
      expect(screen.says('What came in'), isTrue);
      expect(screen.says('In all companies: '), isTrue);
      await screen.tap('What follows');
      expect(screen.asked.last.path, contains('event-follows'));
    }
  });
}
