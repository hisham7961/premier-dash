/// From a provider in the catalogue to an account that reads by itself: every account is counted, what was begun
/// is told beside it, and each step of the way sends what it says it sends.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/catalogue_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/connect_parts.dart' show SeenPage;
import 'package:premier_dashboard/ui/screens/enterprise/connect/connect_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/hosts_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/provider_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/sockets.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/way_there.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show LegalScreen;

final _told = jsonDecode(
  File('../backend/resources/js/testing/enterpriseConnect.json').readAsStringSync(),
) as Map<String, dynamic>;

const _at = '/enterprise/companies/1';
const _sees = ['enterprise.view'];
const _connects = [..._sees, 'enterprise.connect'];

Map<String, dynamic> _copy(Object? one) => jsonDecode(jsonEncode(one)) as Map<String, dynamic>;

/// The answers of the server; of the accounts only [accounts], where they are named.
Map<String, Object> _answers({Set<int>? accounts, Map<String, Object> over = const {}}) {
  final held = _copy(_told['accounts']);
  if (accounts != null) {
    (held['data'] as List).removeWhere((one) => !accounts.contains((one as Map)['id']));
  }

  return {
    for (final MapEntry(:key, :value) in _told.entries)
      if (!key.contains(' ') && !key.contains('?') && key != 'view') '$_at/$key': value as Object,
    '$_at/accounts': held,
    ...over,
  };
}

String _words(WidgetTester tester) => [
  for (final one in tester.widgetList<Text>(find.byType(Text)))
    one.data ?? one.textSpan?.toPlainText() ?? '',
].join('\n').replaceAll(RegExp('[\u2066-\u2069\u200e\u200f]'), '');

Future<LegalScreen> _catalogue(
  WidgetTester tester,
  Map<String, Object> answers, {
  List<String> as = _connects,
}) => openEnterprise(
  tester,
  page: (auth, filters) => CatalogueScreen(auth: auth, filters: filters),
  permissions: as,
  answers: answers,
);

Future<LegalScreen> _way(WidgetTester tester, int id, [Map<String, Object> over = const {}]) =>
    openEnterprise(
      tester,
      page: (auth, filters) => ConnectScreen(id, auth: auth, filters: filters),
      permissions: _connects,
      answers: _answers(over: over),
    );

void main() {
  testWidgets('every account of a provider is counted, with what was only begun beside it', (
    tester,
  ) async {
    await _catalogue(tester, _answers(accounts: {1, 2}));
    expect(_words(tester), contains('2 accounts connected, 1 of them begun and not finished'));
  });

  testWidgets('one in draft is counted like every other', (tester) async {
    await _catalogue(tester, _answers(accounts: {2}));
    expect(_words(tester), contains('1 account connected, begun, not finished'));
  });

  testWidgets('an area pressed among the sockets narrows the list to it, and back', (tester) async {
    await _catalogue(tester, _answers(accounts: const {}));
    final names = [
      for (final one in (_told['connectors'] as Map)['data'] as List)
        ((one as Map)['area'], one['name'] as String),
    ];
    final own = names.firstWhere((one) => one.$1 == 'own').$2;
    final other = names.firstWhere((one) => one.$1 == 'marketing').$2;
    expect(_words(tester), allOf(contains(own), contains(other)));

    final area = tester
        .widgetList<SocketRow>(find.byType(SocketRow))
        .firstWhere((one) => one.name == 'Advertising and visits');
    await tester.tap(find.byWidget(area));
    await tester.pumpAndSettle();
    expect(_words(tester), isNot(contains(own)));
    expect(_words(tester), contains(other));

    await tester.ensureVisible(find.byType(SocketRow).first);
    await tester.tap(
      find.byWidgetPredicate((one) => one is SocketRow && one.isChosen),
      warnIfMissed: false,
    );
    await tester.pumpAndSettle();
    expect(_words(tester), contains(own));
  });

  testWidgets('what was begun stands on the catalogue as rows that lead to their steps', (
    tester,
  ) async {
    await _catalogue(tester, _answers(accounts: {1, 2}));
    expect(_words(tester), contains('Begun, not finished'));
    await tester.tap(find.textContaining('Draft').first);
    await tester.pumpAndSettle();
    expect(find.byType(ConnectScreen), findsOneWidget);
  });

  testWidgets('the beginning of an account is sent with its provider, its name and what it needs', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ProviderScreen('shape_shop', auth: auth, filters: filters),
      permissions: _connects,
      answers: _answers(
        accounts: const {},
        over: {'POST $_at/accounts': _copy(_told['accounts/3'])},
      ),
    );
    await tester.tap(find.widgetWithText(FilledButton, 'Begin'));
    await tester.pumpAndSettle();
    final boxes = find.byType(TextField);
    await tester.enterText(boxes.at(0), 'Salmiya store');
    await tester.enterText(boxes.at(1), 'salmiya');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Begin').last);
    await tester.pumpAndSettle();

    final sent = screen.asked.lastWhere(
      (one) => one.method == 'POST' && one.path != '/client-errors',
    );
    expect(sent.path, endsWith('$_at/accounts'));
    expect(sent.body, {
      'provider': 'shape_shop',
      'name': 'Salmiya store',
      'settings': {'shop': 'salmiya'},
    });
  });

  testWidgets('who may not connect is told so, and begins nothing', (tester) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => ProviderScreen('shape_shop', auth: auth, filters: filters),
      permissions: _sees,
      answers: _answers(accounts: const {}),
    );
    expect(find.text('Begin'), findsNothing);
    expect(find.text('Begin another account'), findsNothing);
    expect(find.byType(FilledButton), findsNothing);
  });

  testWidgets('the way says how far it is, and a finger on it says what each step is', (
    tester,
  ) async {
    await _way(tester, 5);
    final steps = (((_told['accounts/5/life'] as Map)['data'] as Map)['steps'] as List).cast<Map>();
    final at = steps.indexWhere((one) => one['state'] == 'now');
    expect(_words(tester), contains('Step ${at + 1} of ${steps.length}'));

    final way = tester.getRect(find.byType(WayThere));
    await tester.tapAt(way.topLeft + const Offset(14, 32));
    await tester.pumpAndSettle();
    expect(
      find.descendant(
        of: find.byType(WayThere),
        matching: find.text('1. ${(steps.first['title'] as Map)['en']}'),
      ),
      findsOneWidget,
    );
  });

  testWidgets('one page is read, stands to be looked at, and that it is right is sent', (
    tester,
  ) async {
    final tried = _copy(_told['POST accounts/7/test']);
    final screen = await _way(tester, 6, {
      'POST $_at/accounts/6/test': tried,
      'POST $_at/accounts/6/proof': _copy(_told['accounts/6']),
    });
    await tester.tap(find.widgetWithText(FilledButton, 'Read one page'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Read one page').last);
    await tester.pumpAndSettle();
    expect(
      screen.asked.lastWhere((one) => one.method == 'POST' && one.path != '/client-errors').body,
      {'dataset': 'orders'},
    );

    expect(find.byType(SeenPage), findsOneWidget);
    final said = _words(tester);
    // All that was told of the first row stands open, what is of a person closed, and what never came is named.
    expect(said, allOf(contains('Dubai'), contains('Shipped'), contains('1234567890123.123456')));
    expect(said, contains('Of a person, not shown'));
    expect(said, contains('Places that held nothing, fields it does not tell'));

    await tester.ensureVisible(find.widgetWithText(FilledButton, 'This is right'));
    await tester.tap(find.widgetWithText(FilledButton, 'This is right'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'This is right').last);
    await tester.pumpAndSettle();
    final sent = screen.asked.lastWhere(
      (one) => one.method == 'POST' && one.path != '/client-errors',
    );
    expect(sent.path, endsWith('/accounts/6/proof'));
    expect(sent.body, {'change': tried['change'], 'is_trial': false});
    expect(find.text('This is right'), findsNothing);
  });

  testWidgets('a page that brought one row says so in the words of one', (tester) async {
    final tried = _copy(_told['POST accounts/7/test']);
    tried['page'] = {
      ...tried['page'] as Map,
      'came': 1,
      'taken': 1,
      'refused_all': 0,
      'refused': <Object>[],
    };
    await _way(tester, 6, {'POST $_at/accounts/6/test': tried});
    await tester.tap(find.widgetWithText(FilledButton, 'Read one page'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Read one page').last);
    await tester.pumpAndSettle();
    expect(_words(tester), contains('One row came: 1 fit, 0 refused.'));
  });

  testWidgets(
    'where there is room for two the steps stand under the cable, and what came beside it',
    (tester) async {
      final tried = _copy(_told['POST accounts/7/test']);
      final first = ((tried['page'] as Map)['rows'] as List).first as Map;
      tried['page'] = {
        ...tried['page'] as Map,
        'came': 2,
        'taken': 2,
        'rows': [
          first,
          {...first, 'key': '1004'},
        ],
      };
      await _way(tester, 6, {'POST $_at/accounts/6/test': tried});
      await tester.tap(find.widgetWithText(FilledButton, 'Read one page'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Read one page').last);
      await tester.pumpAndSettle();
      // A row that is closed tells its day as a list does, and what it says after it goes on in the line.
      expect(_words(tester), contains('shipped, not paid'));

      final came = find.byType(SeenPage);
      final steps = find.text('Steps');
      expect(tester.getTopLeft(steps).dy, greaterThan(tester.getBottomLeft(came).dy));

      tester.view.physicalSize = Size(1024, 4000) * tester.view.devicePixelRatio;
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(came).dx, greaterThan(tester.getBottomRight(steps).dx));
      expect(tester.getTopLeft(steps).dy, lessThan(tester.getBottomLeft(came).dy));
    },
  );

  testWidgets('at the end of the way it is said that it reads, and the account is one press away', (
    tester,
  ) async {
    await _way(tester, 1);
    expect(_words(tester), contains('It is switched on.'));
    expect(find.text('Look at the account'), findsOneWidget);
  });

  testWidgets('a server that nobody approved yet says who decides and leads to the servers', (
    tester,
  ) async {
    final told = _copy(_told['accounts/3/life']);
    final steps = (told['data'] as Map)['steps'] as List;
    for (final one in steps) {
      if ((one as Map)['state'] == 'now') one['state'] = 'later';
    }
    steps.insert(1, {
      'key': 'server',
      'state': 'now',
      'title': {'en': 'Let your server through', 'ar': 'السماح بالخادم'},
      'says': {'en': 'Nothing goes to this server yet.', 'ar': 'لا يُرسل شيء بعد.'},
    });
    await _way(tester, 3, {'$_at/accounts/3/life': told});
    expect(_words(tester), contains('Somebody else who may approve servers decides on it.'));
    await tester.tap(find.text('Look at the servers'));
    await tester.pumpAndSettle();
    expect(find.byType(HostsScreen), findsOneWidget);
  });
}
