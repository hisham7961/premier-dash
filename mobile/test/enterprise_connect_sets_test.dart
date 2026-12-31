/// What is set beside the accounts of a company, on the phone: who holds which right, whose servers may be asked,
/// how long things are kept and what was told to stop, over the answers the web is tested with.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' hide Asked;
import 'package:premier_dashboard/ui/screens/enterprise/connect/holders_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/keeping_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/stops_screen.dart';

import 'enterprise_screen.dart';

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
    expect(screen.says('Nothing is stopped.'), isTrue);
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
}
