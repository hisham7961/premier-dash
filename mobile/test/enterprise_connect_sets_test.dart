/// What is set beside the accounts of a company, on the phone: who holds which right, whose servers may be asked,
/// how long things are kept and what was told to stop, over the answers the web is tested with.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' hide Asked;
import 'package:premier_dashboard/ui/screens/enterprise/connect/holders_screen.dart';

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
}
