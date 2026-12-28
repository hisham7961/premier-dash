/// Connectors written here, on the phone: what waits, what is in force and what is written on the web, and one version
/// with whom it asks first and what a person may do about it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/builder/connectors_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/builder/version_screen.dart';

import 'enterprise_screen.dart';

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
      'Shop of invention, version 2',
      'Waiting for approval',
      'Shop of invention, version 1',
      'Second shop',
      '2 proposed lines wait for you',
      'Connectors are written on a wide screen',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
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
      'api.shop.example',
      'read:orders',
      'GET /orders',
      'Servers of the shop',
      '2 came, 1 fitted, 1 did not',
      'Changed since the try',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Stop');
    expect(screen.says('Nothing is read by it from now on'), isTrue);
  });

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
