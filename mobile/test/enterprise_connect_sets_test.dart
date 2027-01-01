/// What is set beside the accounts of a company, on the phone: who holds which right, whose servers may be asked,
/// how long things are kept and what was told to stop, over the answers the web is tested with.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' hide Asked;
import 'package:premier_dashboard/ui/screens/enterprise/connect/holders_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/hosts_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/keeping_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/stops_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show LegalScreen;

final _told = jsonDecode(
  File('../backend/resources/js/testing/enterpriseConnect.json').readAsStringSync(),
) as Map<String, dynamic>;

const _at = '/enterprise/companies/1';
const _all = ['enterprise.view', 'enterprise.connect', 'enterprise.administer'];

Map<String, dynamic> _copy(Object? one) => jsonDecode(jsonEncode(one)) as Map<String, dynamic>;

void main() {
  testWidgets('each person is a line of the rights there are, and opens on theirs and the rest', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HoldersScreen(auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 6000),
      answers: {'$_at/holders': _told['holders'] as Object},
    );
    final rights = (_told['holders']['data']?['rights'] ?? _told['holders']['rights']) as List;
    final held = <Object?, int>{};
    for (final right in rights) {
      for (final one in right['people'] as List) {
        held.update(one['id'], (count) => count + 1, ifAbsent: () => 1);
      }
    }
    expect(screen.says('They hold every right.'), isTrue);
    for (final MapEntry(key: id, value: count) in held.entries) {
      final row = find.byKey(ValueKey('holder.$id'));
      expect(find.descendant(of: row, matching: find.text('$count')), findsOneWidget);
      expect(
        tester
            .widgetList<RightMark>(find.descendant(of: row, matching: find.byType(RightMark)))
            .where((one) => one.isHeld),
        hasLength(count),
      );
    }

    // A right nobody asks about says who holds it once it is opened, and what it means.
    await screen.tap('Connect accounts of providers');
    final connect = rights.firstWhere((one) => one['key'] == 'enterprise.connect');
    expect(screen.says('${connect['says']}'), isTrue);

    final first = held.entries.first;
    await tester.tap(find.byKey(ValueKey('holder.${first.key}')));
    await tester.pumpAndSettle();
    expect(screen.says('${first.value} rights of ${rights.length}'), isTrue);
    expect(find.text('Does not hold it'), findsNWidgets(2));
  });

  testWidgets('the sensitive rights are shown alone, and all of them again', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HoldersScreen(auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 6000),
      answers: {'$_at/holders': _told['holders'] as Object},
    );
    final rights = (_told['holders']['data']?['rights'] ?? _told['holders']['rights']) as List;
    final sensitive = rights.where((one) => one['is_sensitive'] == true).length;
    expect(find.byType(FoldRow), findsNWidgets(rights.length));
    await screen.tap('Sensitive $sensitive');
    expect(find.byType(FoldRow), findsNWidgets(sensitive));
    await screen.tap('All ${rights.length}');
    expect(find.byType(FoldRow), findsNWidgets(rights.length));
  });

  testWidgets('where nobody else holds a right the owners are the answer', (tester) async {
    final told = _copy(_told['holders']);
    final held = (told['data'] ?? told) as Map<String, dynamic>;
    for (final right in held['rights'] as List) {
      right['people'] = <Object>[];
    }
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HoldersScreen(auth: auth, filters: filters),
      permissions: _all,
      answers: {'$_at/holders': told},
    );
    expect(screen.says('Nobody beside the owners'), isTrue);
    expect(find.byType(RightMark), findsNothing);
    expect(tester.takeException(), isNull);
  });

  Map<String, Object> stopsWith({List<Object> now = const [], List<Object> before = const []}) => {
    '$_at/accounts': _told['accounts'] as Object,
    '$_at/reading-stops': {
      ..._copy(_told['reading-stops']),
      'data': now,
      'before': before,
      'everywhere': <Object>[],
    },
  };

  testWidgets('what is to be stopped is chosen on the page and sent with its reason', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.connect'],
      size: const Size(390, 6000),
      answers: {
        ...stopsWith(),
        'POST $_at/reading-stops': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('Nothing is stopped. Everything reads by its rhythm.'), isTrue);
    expect(find.text('Stop for every company'), findsNothing);
    await screen.tap('Everything of this company');
    expect(screen.says('Days that are missed are read when it goes on.'), isTrue);
    await screen.enter('Why', 'The books are closed');
    await screen.send('Stop reading');
    final sent = screen.asked.where((one) => one.method == 'POST').single;
    expect(sent.path, '$_at/reading-stops');
    expect('${sent.body}', '{scope: company, why: The books are closed}');
  });

  testWidgets('a stop says how long it has held, what is behind, and goes on with a reason', (
    tester,
  ) async {
    final stop = _copy((_told['reading-stops']['data'] as List).first);
    final id = stop['id'];
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.connect'],
      size: const Size(390, 6000),
      answers: {
        ...stopsWith(
          now: [stop],
          before: [
            {
              ...stop,
              'id': 90,
              'scope': {'code': 'area', 'en': 'One area', 'ar': 'مجال واحد'},
              'account': null,
              'area': {'code': 'banking', 'en': 'Banks and wallets', 'ar': 'البنوك والمحافظ'},
              'stopped_at': '2026-12-01T08:00:00Z',
              'lifted_at': '2026-12-05T08:00:00Z',
              'lifted_by': {'id': 2, 'name': 'Noor'},
              'lifted_why': 'The certificates are new',
            },
          ],
        ),
        '$_at/reading-stops/$id/look': {
          'data': [
            {'count': 3, 'label': 'Three days are behind', 'label_ar': 'ثلاثة أيام متأخرة'},
            {'count': 0, 'label': 'No message waits', 'label_ar': 'لا رسالة تنتظر'},
          ],
        },
        'POST $_at/reading-stops/$id/end': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('${stop['why']}'), isTrue);
    expect(screen.says('Stopped by Noor'), isTrue);
    expect(screen.says('4 days'), isTrue);
    await screen.tap('Banks and wallets');
    expect(screen.says('The certificates are new'), isTrue);
    // What is not read stands among the first few, whatever its place in the answer.
    for (final one in _told['accounts']['data'] as List) {
      if (one['stands']['code'] == 'halted' && one['state'] != 'disconnected') {
        expect(find.byKey(ValueKey('account.${one['id']}')), findsOneWidget);
      }
    }

    await screen.tap('Let it go on');
    expect(screen.says('Three days are behind'), isTrue);
    expect(screen.says('No message waits'), isFalse);
    await screen.enter('Why', 'It is counted');
    await screen.send('Let it go on');
    final sent = screen.asked.where((one) => one.method == 'POST').single;
    expect((sent.path, '${sent.body}'), ('$_at/reading-stops/$id/end', '{why: It is counted}'));
  });

  testWidgets('a reader who may stop nothing sees what stands still and no act', (tester) async {
    final stop = _copy((_told['reading-stops']['data'] as List).first)..['may'] = <Object>[];
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: stopsWith(now: [stop]),
    );
    expect(screen.says('Stopped now'), isTrue);
    expect(find.text('Let it go on'), findsNothing);
    expect(find.text('Everything of this company'), findsNothing);
    expect(
      tester.widgetList<Tile>(find.byType(Tile)).where((one) => one.rank == Rank.signal),
      isEmpty,
    );
  });

  testWidgets('a kind somebody cut is in sight with its days, and is changed from its row', (
    tester,
  ) async {
    final told = _copy(_told['keeping']);
    final rows = told['data'] as List;
    for (final row in rows) {
      row.addAll(<String, dynamic>{'days': null, 'whose': null, 'chosen': null, 'chosen_by': null});
    }
    final orders = rows.firstWhere((one) => one['dataset'] == 'orders') as Map;
    orders.addAll(<String, dynamic>{
      'days': 730,
      'whose': 'company',
      'chosen': 730,
      'chosen_by': 'Noor',
      'chosen_at': '2026-12-20T08:00:00Z',
    });
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => KeepingScreen(auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 6000),
      answers: {
        '$_at/keeping': told,
        'PUT $_at/keeping/orders': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('1 kind ends'), isTrue);
    expect(screen.says('730 days'), isTrue);
    expect(screen.says('Chosen by Noor'), isTrue);
    for (final row in rows.where((one) => one['dataset'] == 'charges')) {
      expect(find.text('${row['name']}'), findsNothing);
      await screen.tap('Money');
      expect(find.byKey(const ValueKey('kind.charges')), findsOneWidget);
    }

    await screen.tap('${orders['name']}');
    await screen.enter('Days', '365');
    await screen.enter('Why', 'A year is enough');
    await screen.send('Save');
    final sent = screen.asked.where((one) => one.method == 'PUT').single;
    expect(
      (sent.path, '${sent.body}'),
      ('$_at/keeping/orders', '{days: 365, why: A year is enough}'),
    );
  });

  testWidgets('where nobody chose an end everything is kept, and a person can be forgotten', (
    tester,
  ) async {
    final told = _copy(_told['keeping']);
    for (final row in told['data'] as List) {
      row.addAll(<String, dynamic>{'days': null, 'whose': null, 'chosen': null, 'chosen_by': null});
    }
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => KeepingScreen(auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 6000),
      answers: {'$_at/keeping': told},
    );
    expect(find.text('Without an end'), findsOneWidget);
    expect(screen.says('Stays in any case'), isTrue);
    await tester.tap(find.widgetWithText(FilledButton, 'Forget a person'));
    await screen.settle();
    expect(screen.says('This cannot be undone.'), isTrue);
  });

  Map<String, dynamic> server(
    int id,
    String host,
    String state, {
    List<String> may = const [],
    String? decidedBy,
  }) => {
    ..._copy((_told['hosts']['data'] as List).first),
    'id': id,
    'host': host,
    'why': 'What $host is for',
    'state': state,
    'state_label': switch (state) {
      'asked' => 'Waits for a second person',
      'approved' => 'Approved',
      _ => 'Declined',
    },
    'may': may,
    'decided_by': decidedBy,
    'decided_at': decidedBy == null ? null : '2026-12-28T05:14:08.000000Z',
  };

  Future<LegalScreen> openHosts(
    WidgetTester tester,
    List<Object> hosts, {
    List<String> permissions = _all,
    Map<String, Object> also = const {},
  }) => openEnterprise(
    tester,
    page: (auth, filters) => HostsScreen(auth: auth, filters: filters),
    permissions: permissions,
    size: const Size(390, 6000),
    answers: {
      '$_at/hosts': {'data': hosts},
      ...also,
    },
  );

  testWidgets('every server is a way to the gate, and says who named it and who decided', (
    tester,
  ) async {
    final screen = await openHosts(tester, [
      server(1, 'prices.own.example', 'asked', may: ['approve', 'refuse', 'take_back']),
      server(2, 'store.own.example', 'approved', may: ['take_back'], decidedBy: 'Huda'),
      server(3, 'old.own.example', 'refused', decidedBy: 'Huda'),
    ]);
    expect(screen.says('May be asked'), isTrue);
    expect(screen.says('of 3 named'), isTrue);
    for (final state in ['Waits for a second person 1', 'Approved 1', 'Declined 1']) {
      expect(screen.says(state), isTrue, reason: state);
    }
    // What waits for the reader is told in full without a press.
    expect(screen.says('Waits for your word'), isTrue);
    expect(screen.says('What prices.own.example is for'), isTrue);
    expect(screen.says('Named by Salem, 27 Dec 2026'), isTrue);

    expect(screen.says('What store.own.example is for'), isFalse);
    await screen.tap('store.own.example');
    expect(screen.says('What store.own.example is for'), isTrue);
    expect(screen.says('Decided by Huda, 28 Dec 2026'), isTrue);
    expect(find.text('Take away'), findsNWidgets(2));
    await screen.tap('old.own.example');
    expect(find.text('Take away'), findsNWidgets(2));
  });

  testWidgets('a server is approved, declined and taken away by the answer it is asked for', (
    tester,
  ) async {
    const may = ['approve', 'refuse', 'take_back'];
    for (final (act, says, method, path, body) in const [
      ('Approve', 'Accounts of this company may be asked', 'PUT', '/7/decision', '{approve: true}'),
      ('Decline', 'is asked nothing', 'PUT', '/7/decision', '{approve: false}'),
      ('Take away', 'Nothing is asked there from then on.', 'DELETE', '/7', 'null'),
    ]) {
      final screen = await openHosts(
        tester,
        [server(7, 'prices.own.example', 'asked', may: may)],
        also: {
          'PUT $_at/hosts/7/decision': {'data': <String, Object>{}},
          'DELETE $_at/hosts/7': {'data': <String, Object>{}},
        },
      );
      await screen.tap(act);
      expect(screen.says(says), isTrue, reason: act);
      expect(screen.asked.where((one) => one.method != 'GET'), isEmpty, reason: act);
      await screen.send(act);
      final sent = screen.asked.where((one) => one.method != 'GET').single;
      expect(sent.method, method);
      expect(sent.path, '$_at/hosts$path');
      expect('${sent.body}', body);
    }
  });

  testWidgets('a server is named with what it is for, also as the first of them', (tester) async {
    final screen = await openHosts(
      tester,
      const [],
      also: {
        'POST $_at/hosts': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('No server was named yet.'), isTrue);
    expect(screen.says('only after a second person has approved it'), isTrue);
    await screen.tap('Name a server');
    expect(screen.says('It is asked nothing until a second person has approved it.'), isTrue);
    await screen.enter('Server', ' prices.shop.example ');
    await screen.enter('What for', 'Our price list');
    await screen.send('Name a server');
    final sent = screen.asked.where((one) => one.method == 'POST').single;
    expect(sent.path, '$_at/hosts');
    expect('${sent.body}', '{host: prices.shop.example, why: Our price list}');
  });

  testWidgets('whoever may only look sees what waits for somebody else and no act', (tester) async {
    final screen = await openHosts(
      tester,
      [server(1, 'prices.own.example', 'asked')],
      permissions: const ['enterprise.view'],
    );
    expect(screen.says('Waits for somebody else'), isTrue);
    expect(screen.says('Named by Salem'), isTrue);
    for (final act in ['Approve', 'Decline', 'Take away', 'Name a server']) {
      expect(find.text(act), findsNothing, reason: act);
    }
  });

  testWidgets('somebody is forgotten though what is kept could not be read', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => KeepingScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.connect'],
      answers: {'$_at/keeping': 500},
    );
    expect(screen.lines, contains('Try again'));
    await tester.tap(find.byType(FilledButton).first);
    await tester.pumpAndSettle();
    expect(find.byType(BottomSheet), findsOneWidget);
  });
}
