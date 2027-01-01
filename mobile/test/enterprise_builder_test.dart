/// Connectors written here, on the phone: what waits, what is in force and what is written on the web, and one version
/// with whom it asks first and what a person may do about it.
library;

import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/builder/connectors_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/builder/version_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show Asked;

Map<String, dynamic> _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};

const _at = '/enterprise/companies/1/builder';
const _may = ['enterprise.view', 'enterprise.approve_connectors', 'legal.view'];

Map<String, dynamic> _version(String state, {List<String> may = const []}) => {
  'id': state == 'waiting' ? 3 : 2,
  'key': 'own1_shop',
  'names': {'en': 'Shop of invention', 'ar': 'متجر مخترع'},
  'version': state == 'waiting' ? 2 : 1,
  'state': state,
  'state_label': _said(state == 'waiting' ? 'Waiting for approval' : 'In force'),
  'datasets': [
    {'key': 'orders', 'label': _said('Orders of a store')},
  ],
  'is_own': true,
  'is_shared': false,
  'because': 'The shop asks by another word now',
  'written_by': 'Noor',
  'written_at': '2026-05-20T08:00:00Z',
  'decided_by': null,
  'decided_at': null,
  'may': may,
};

void main() {
  testWidgets('what waits, what is in force and how far the others are stands in one list', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectorsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/versions': {
          'data': [_version('waiting'), _version('in_force')],
          'meta': {'sees_writing': true, 'may_write': false},
        },
        '$_at/versions/3': {
          'data': {..._version('waiting'), 'asks': <String, Object>{}, 'difference': <Object>[]},
        },
        '$_at/proposals': {
          'data': [
            {
              'id': 5,
              'names': {'en': 'Second shop', 'ar': 'متجر ثان'},
              'state': 'open',
              'state_label': _said('Being written'),
              'came_from': _said('Written by hand'),
              'datasets': <Object>[],
              'follows': null,
              'waiting': 2,
            },
          ],
          'meta': {'may_write': false},
        },
      },
    );
    for (final words in [
      'Shop of invention',
      'Waiting for your approval',
      'Version 2',
      'In force',
      'Version 1',
      'Orders of a store',
      'The shop asks by another word now',
      'Noor, 20 May',
      'Nothing is read by these until somebody other than the writer has said yes.',
      'Being written',
      'Second shop',
      'Written by hand',
      '2 proposed lines wait for you',
      'Connectors are written on a wide screen',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }

    // What waits for this reader stands before what is in force, and each leads to its version.
    expect(
      tester.getTopLeft(find.text('Waiting for your approval')).dy,
      lessThan(tester.getTopLeft(find.text('In force')).dy),
    );
    expect(find.byKey(const ValueKey('connector.2')), findsOneWidget);
    await screen.tap('Read what it asks');
    expect(screen.asked.where((one) => one.path.endsWith('$_at/versions/3')), isNotEmpty);
  });

  testWidgets('whoever wrote a version is not told to decide on it, and the others are told', (
    tester,
  ) async {
    Map<String, dynamic> another(int id, String name, Map<String, dynamic> its) => {
      ..._version('waiting', may: ['withdraw']),
      'id': id,
      'names': {'en': name, 'ar': 'متجر $id'},
      ...its,
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectorsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/versions': {
          'data': [
            another(7, 'First of two', const {}),
            another(8, 'Second of two', const {'is_shared': true}),
            another(9, 'Turned away', {
              'version': 4,
              'state': 'refused',
              'state_label': _said('Refused'),
              'is_own': false,
            }),
          ],
          'meta': {'sees_writing': false, 'may_write': false},
        },
      },
    );
    expect(screen.says('Waiting for your approval'), isFalse);
    for (final words in [
      'No connector of your own is in force. Ready ones stand in the integrations.',
      'Waiting for approval',
      'First of two',
      'Waiting as well',
      'Second of two, version 2',
      'Other companies of the center may read by it',
      'One earlier version',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Being written'), isFalse);
    await screen.tap('One earlier version');
    for (final words in ['Turned away, version 4', 'Refused', 'Shared by another company']) {
      expect(screen.says(words), isTrue, reason: words);
    }
  });

  testWidgets('before the first connector the page says what it is for and who begins one', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectorsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/versions': {
          'data': <Object>[],
          'meta': {'sees_writing': true, 'may_write': false},
        },
        '$_at/proposals': {
          'data': <Object>[],
          'meta': {'may_write': false},
        },
      },
    );
    for (final words in [
      'No connector of your own was written yet.',
      'For a system nobody has a ready connector for',
      'Whoever may write connectors begins one.',
      'Connectors are written on a wide screen',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Being written'), isFalse);
  });

  testWidgets('where several wait for this reader, all of them stand clear of what is in force', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => ConnectorsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/versions': {
          'data': [
            _version('waiting'),
            {
              ..._version('waiting'),
              'id': 8,
              'names': {'en': 'Second of two', 'ar': 'متجر 8'},
              'because': 'The last thing said of it',
            },
            _version('in_force'),
          ],
          'meta': {'sees_writing': false, 'may_write': false},
        },
      },
    );
    final last = tester.getRect(find.textContaining('The last thing said of it'));
    final next = tester.getRect(find.text('In force'));
    expect(last.bottom, lessThan(next.top));
    expect(tester.getRect(find.text('Open Approvals')).top, greaterThan(last.bottom));
  });

  testWidgets('a version that can be gone on from says where the next one is written', (
    tester,
  ) async {
    for (final (may, isSaid) in [
      (const ['go_on'], true),
      (const <String>[], false),
    ]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => VersionScreen(2, auth: auth, filters: filters),
        permissions: _may,
        answers: {
          '$_at/versions/2': {
            'data': {
              ..._version('in_force', may: may),
              'asks': <String, Object>{},
              'difference': <Object>[],
            },
          },
        },
      );
      expect(screen.says('The next version is written on a wide screen'), isSaid);
    }
  });

  testWidgets('a version says whom it asks and what is new, and stops only on a yes', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => VersionScreen(2, auth: auth, filters: filters),
      permissions: _may,
      answers: {
        'POST $_at/versions/2/stop': const {'data': <String, Object>{}},
        '$_at/versions/2': {
          'data': {
            ..._version('in_force', may: ['stop']),
            'asks': {
              'hosts': ['api.shop.example'],
              'rights': ['read:orders'],
              'questions': ['GET /orders'],
            },
            'follows': null,
            'difference': [
              {
                'what': 'host',
                'what_label': _said('Server'),
                'change': 'added',
                'change_label': _said('New'),
                'at': 'hosts.0',
                'where': _said('Servers of the shop'),
                'before': null,
                'now': 'api.shop.example',
              },
            ],
            'proven': [
              {
                'dataset': 'orders',
                'label': _said('Orders of a store'),
                'came': 2,
                'taken': 1,
                'refused': 1,
                'at': '2026-05-20T08:00:00Z',
                'still_holds': false,
              },
            ],
          },
        },
      },
    );
    for (final words in [
      'Shop of invention',
      'Version 1',
      'In force',
      'The shop asks by another word now',
      'Noor\n20 May',
      'api.shop.example',
      'With the right',
      'read:orders',
      'GET /orders',
      'What is new',
      'One thing',
      'Server',
      'Servers of the shop',
      '2 came, 1 fitted, 1 did not',
      'Changed since the try',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Stop');
    expect(screen.says('Nothing is read by it from now on'), isTrue);
    expect(screen.says('Shop of invention, version 1'), isTrue);
    bool stops(Asked one) => one.path.endsWith('$_at/versions/2/stop');
    expect(screen.asked.where(stops), isEmpty);
    await tester.tap(find.text('Stop').last);
    await screen.settle();
    expect(screen.asked.where(stops), hasLength(1));
  });

  testWidgets(
    'a version that goes on from another says what stood there, and the yes is this reader\'s',
    (tester) async {
      Map<String, dynamic> differs(
        String what,
        String label,
        int n, {
        Object? before,
        Object? now,
      }) => {
        'what': what,
        'what_label': _said(label),
        'change': 'changed',
        'change_label': _said('Changed'),
        'at': 'datasets.orders.$what.$n',
        'where': _said('Orders of a store: Place $n'),
        'before': before,
        'now': now,
        'is_part': n == 1,
      };
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => VersionScreen(3, auth: auth, filters: filters),
        permissions: _may,
        answers: {
          '$_at/versions/3': {
            'data': {
              ..._version('waiting'),
              'asks': {
                'hosts': ['{own:shop}'],
                'rights': <Object>[],
                'questions': <Object>[],
              },
              'follows': 1,
              'not_shown': 7,
              'difference': [
                for (var n = 1; n <= 7; n++) differs('meaning', 'Meaning', n, now: 'word $n'),
                differs(
                  'question',
                  'Question',
                  1,
                  before: '/v1/orders',
                  now: '{"since":"{since}","limit":"100"}',
                ),
              ],
              'proven': <Object>[],
            },
          },
        },
      );
      for (final words in [
        'Yours to decide',
        'Waiting for approval',
        'Somebody other than the writer has to approve it.',
        'Open Approvals',
        'A server named for each account',
        '{own:shop}',
        'No right is told',
        'It asks nothing yet.',
        'It was not tried on any answer yet.',
        'Different from version 1',
        '8 things',
        'Servers, questions and rights stand first',
        'Further differences that are not listed here: 7.',
        '/v1/orders',
        'limit: 100',
        'It is long: only the part that differs is shown.',
        'Orders of a store: Place 1, changed',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
      // What a value means is counted, and opens by the kind of data.
      expect(screen.says('word 3'), isFalse);
      await screen.tap('Meaning');
      expect(screen.says('word 3'), isFalse);
      await screen.tap('Orders of a store');
      expect(screen.says('word 3'), isTrue);
      expect(
        tester.getTopLeft(find.text('Question')).dy,
        lessThan(tester.getTopLeft(find.text('Meaning')).dy),
      );
    },
  );

  testWidgets('what waits leads whoever has no legal center to what waits for them in the tower', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectorsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.approve_connectors'],
      answers: {
        '$_at/versions': {
          'data': [_version('waiting')],
          'meta': {'sees_writing': false, 'may_write': false},
        },
      },
      otherwise: 404,
    );
    await screen.tap('Open Approvals');
    expect(screen.says('Enterprise Control Tower'), isTrue);
  });
}
