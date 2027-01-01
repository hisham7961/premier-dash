/// The systems a company connects, on the phone, over the answers of the server the web is tested with: every state of
/// an account, the whole way of connecting, what a reader without the right is not offered, and what is set for all.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/compliance_forms.dart' show wholeTyped;
import 'package:premier_dashboard/ui/kit/kit.dart' hide Asked;
import 'package:premier_dashboard/ui/screens/enterprise/connect/account_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/catalogue_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/connect_parts.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/connect_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/holders_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/hosts_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/keeping_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/provider_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/source_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/stops_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/what_passes.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show Asked;

final _told = jsonDecode(
  File('../backend/resources/js/testing/enterpriseConnect.json').readAsStringSync(),
) as Map<String, dynamic>;

const _at = '/enterprise/companies/1';
const _all = ['enterprise.view', 'enterprise.connect', 'enterprise.administer'];

Map<String, dynamic> _copy(Object? one) => jsonDecode(jsonEncode(one)) as Map<String, dynamic>;

/// The addresses the pages ask, answered as the server answered them. With [viewer] as somebody who may only see.
Map<String, Object> _answers({bool viewer = false, Map<String, Object> over = const {}}) => {
  for (final MapEntry(:key, :value) in _told.entries)
    if (!key.contains(' ') && key != 'view')
      '$_at/${key.split('?').first}': (viewer ? _told['VIEWER $key'] : null) ?? value as Object,
  '$_at/runs': _told['runs?account=1'] as Object,
  '$_at/refused-rows': _told['refused-rows?account=1&state=open'] as Object,
  ...over,
};

/// Everything on it, as one text.
String _words(WidgetTester tester) => [
  for (final one in tester.widgetList<Text>(find.byType(Text)))
    one.data ?? one.textSpan?.toPlainText() ?? '',
].join('\n').replaceAll(RegExp('[\u2066-\u2069\u200e\u200f]'), '');

/// A word of the machine. The boxes a provider names `read_orders` and `read_products` are to be ticked there and said as they stand.
final _code = RegExp(
  r'\b(?!read_(?:orders|products)\b)[a-z]+_[a-z_]+\b|enterprise\.[a-zA-Z.]+|\{[a-z]+\}|\bnull\b|T\d\d:\d\d|·|→',
);

Widget _account(int id, dynamic auth, dynamic filters, [String? part]) =>
    AccountScreen(id, auth: auth, filters: filters, part: part);

void main() {
  testWidgets(
    'in large letters a right breaks after a low line alone, and a sentence keeps its own points',
    (tester) async {
      Future<String> said(double scale) async {
        late String words;
        await tester.pumpWidget(
          MediaQuery(
            data: MediaQueryData(textScaler: TextScaler.linear(scale)),
            child: Builder(
              builder: (context) {
                words = inParts(context, 'امنح read_all_orders، من admin.shop.example. ثم 1.5');
                return const SizedBox.shrink();
              },
            ),
          ),
        );
        return words;
      }

      const may = '\u200e\u200b';
      expect(await said(1), 'امنح read_all_orders، من admin.shop.example. ثم 1.5');
      expect(
        await said(1.5),
        'امنح read_${may}all_${may}orders، من admin.${may}shop.${may}example. ثم 1.5',
      );
    },
  );

  for (final locale in const ['en', 'ar']) {
    for (final brightness in Brightness.values) {
      testWidgets('every state of an account is said in words, in $locale and ${brightness.name}', (
        tester,
      ) async {
        for (var id = 1; id <= 14; id++) {
          await openEnterprise(
            tester,
            page: (auth, filters) => _account(id, auth, filters),
            permissions: _all,
            locale: locale,
            brightness: brightness,
            answers: _answers(),
          );
          final account = _told['accounts/$id']['data'];
          final health = _told['accounts/$id/health']['data'];
          final said = _words(tester);
          expect(said, contains('${account['name']}'));
          expect(said, contains('${health['state'][locale]}'));
          if (health['next'] != null) expect(said, contains('${health['next'][locale]}'));
          expect(_code.firstMatch(said)?.group(0), isNull, reason: 'account $id');
          expect(tester.takeException(), isNull);
        }
      });
    }
  }

  for (final locale in const ['en', 'ar']) {
    testWidgets('every part of an account and every page beside it is words, in $locale', (
      tester,
    ) async {
      final pages = <String, Widget Function(dynamic auth, dynamic filters)>{
        for (final part in const ['runs', 'refused', 'right', 'changes'])
          part: (auth, filters) => _account(1, auth, filters, part),
        'catalogue': (auth, filters) => CatalogueScreen(auth: auth, filters: filters),
        'provider': (auth, filters) => ProviderScreen('shape_shop', auth: auth, filters: filters),
        'source': (auth, filters) => SourceScreen(12, auth: auth, filters: filters),
        'hosts': (auth, filters) => HostsScreen(auth: auth, filters: filters),
        'stops': (auth, filters) => StopsScreen(auth: auth, filters: filters),
        'keeping': (auth, filters) => KeepingScreen(auth: auth, filters: filters),
        'holders': (auth, filters) => HoldersScreen(auth: auth, filters: filters),
        for (final id in const [2, 3, 4, 5, 6, 7, 8])
          'connect $id': (auth, filters) => ConnectScreen(id, auth: auth, filters: filters),
      };
      for (final MapEntry(key: name, value: page) in pages.entries) {
        await openEnterprise(
          tester,
          page: page,
          permissions: _all,
          locale: locale,
          size: const Size(390, 6000),
          answers: _answers(),
        );
        final said = _words(tester);
        if (name == 'changes') {
          // A short page: every change stands on it by its name, who made it and on which day.
          for (final one in _told['accounts/1']['data']['changes'] as List) {
            expect(said, contains('${one[locale == 'ar' ? 'label_ar' : 'label']}'), reason: name);
            if (one['by'] != null) expect(said, contains('${one['by']}'), reason: name);
            expect(said, contains('${DateTime.parse('${one['at']}').day} '), reason: name);
          }
        } else {
          expect(said.length, greaterThan(150), reason: name);
        }
        expect(_code.firstMatch(said)?.group(0), isNull, reason: name);
        expect(tester.takeException(), isNull, reason: name);
      }
    });
  }

  testWidgets('a reader without the right to connect sees how it stands and no way to change it', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: const ['enterprise.view'],
      answers: _answers(viewer: true),
    );
    final said = _words(tester);
    expect(said, contains('Avenues store'));
    for (final act in const [
      'Pause',
      'Disconnect',
      'Read now',
      'Change',
      'Take back',
      'Change the right',
    ]) {
      expect(find.text(act), findsNothing, reason: act);
    }

    await openEnterprise(
      tester,
      page: (auth, filters) => ProviderScreen('shape_shop', auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: _answers(viewer: true),
    );
    expect(find.text('Begin'), findsNothing);
  });

  testWidgets('an account that is not there for this company is said to be missing', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(99, auth, filters),
      permissions: _all,
      answers: _answers(
        over: {
          for (final part in const ['', '/life', '/health']) '$_at/accounts/99$part': 404,
        },
      ),
    );
    expect(_words(tester), isNot(contains('Disconnect')));
    expect(find.byType(DaysLine), findsNothing);
  });

  testWidgets('a right about to end is seen a week before, with the way to renew it', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(9, auth, filters),
      permissions: _all,
      answers: _answers(),
    );
    final health = _told['accounts/9/health']['data'];
    expect(_words(tester), contains('${health['why']['en']}'));
    final next = find.widgetWithText(FilledButton, 'Change the right');
    expect(next, findsOneWidget);
  });

  testWidgets('a right about to end can be given again where another step comes first', (
    tester,
  ) async {
    final health = _copy(_told['accounts/9/health']);
    (health['data'] as Map<String, dynamic>).addAll({
      'next': {'code': 'look_into_the_account', 'en': 'Look what it holds.', 'ar': 'انظر ما فيه.'},
      'why': null,
    });
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(9, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(over: {'$_at/accounts/9/health': health}),
    );
    expect(_words(tester), contains('Look what it holds.'));
    expect(_words(tester), contains('It ends within a week.'));
    expect(_words(tester), contains('Change the right'));
  });

  testWidgets('while one right of an account is over, another that is about to end is named too', (
    tester,
  ) async {
    final account = _copy(_told['accounts/9']);
    final right = _copy((account['data']['secrets'] as List).first as Map<String, dynamic>);
    (account['data'] as Map<String, dynamic>)['secrets'] = [
      {
        ...right,
        'is_there': true,
        'until': '2026-12-01T00:00:00Z',
        'is_over': true,
        'ends_soon': false,
      },
      {
        ...right,
        'is_there': true,
        'until': '2027-02-03T00:00:00Z',
        'is_over': false,
        'ends_soon': true,
      },
    ];
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(9, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(over: {'$_at/accounts/9': account}),
    );
    final said = _words(tester).replaceAll(RegExp('[\u2066-\u2069]'), '');
    expect(said, contains('Ended on'));
    expect(said, contains('Ends on 3 Feb 2027'));
    expect(said, contains('It ends within a week.'));
  });

  testWidgets(
    'an account that is given a rest says until when, though all it read before is whole',
    (tester) async {
      final health = _copy(_told['accounts/1/health']);
      (health['data'] as Map<String, dynamic>)['next'] = null;
      (health['data']['evidence'] as Map<String, dynamic>).addAll({
        'whole_at': '2026-12-30T08:00:00Z',
        'failing_since': null,
        'resting_until': '2026-12-31T09:30:00Z',
      });
      await openEnterprise(
        tester,
        page: (auth, filters) => _account(1, auth, filters),
        permissions: _all,
        size: const Size(390, 5000),
        answers: _answers(over: {'$_at/accounts/1/health': health}),
      );
      final said = _words(tester)
          .replaceAll(RegExp('[\u2066-\u2069]'), '')
          .replaceAll('\u00A0', ' ');
      expect(said, contains('Asks again at: 31 Dec 2026'));
    },
  );

  testWidgets('each other part of an account says what it holds and opens on a page of its own', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(),
    );
    bool asksFor(String what) => screen.asked.any((one) => one.path.endsWith(what));
    expect((asksFor('/runs'), asksFor('/refused-rows')), (false, false));

    await tester.tap(find.text('Readings'));
    await tester.pumpAndSettle();
    expect(asksFor('/runs'), isTrue);
    final last = (_told['runs?account=1']['data'] as List).first;
    final said = _words(tester);
    expect(said, contains('${last['dataset']['en']}'));
    expect(said, contains('${last['state']['en']}'));
    // How it was read stands before what came of it, on one line.
    expect(
      said.replaceAll(RegExp('[\u2066-\u2069]'), ''),
      contains('${last['mode']['en']}: ${last['rows']['seen']} seen, ${last['rows']['fresh']} new'),
    );
    expect(said, contains('Avenues store'));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'what passes is counted as the server counts it, and a step of others is not on lime',
    (tester) async {
      final health = _copy(_told['accounts/1/health']);
      (health['data'] as Map<String, dynamic>).addAll({
        'next': {
          'code': 'look_at_the_run',
          'en': 'Open the last reading.',
          'ar': 'افتح آخر قراءة.',
        },
      });
      (health['data']['evidence'] as Map<String, dynamic>).addAll({
        'streams': 9,
        'well': 4,
        'late': 2,
        'with_holes': 0,
        'broken': 1,
        'halted': 0,
      });
      for (final (permissions, rank) in [
        (_all, Rank.signal),
        (const ['enterprise.view'], Rank.usual),
      ]) {
        await openEnterprise(
          tester,
          page: (auth, filters) => _account(1, auth, filters),
          permissions: permissions,
          size: const Size(390, 5000),
          answers: _answers(viewer: permissions != _all, over: {'$_at/accounts/1/health': health}),
        );
        final kinds = find.byType(WhatPasses);
        for (final (word, count) in const [
          ('Complete', '4'),
          ('Late', '2'),
          ('Broke off', '1'),
          ('Nothing came yet', '2'),
        ]) {
          final one = find.ancestor(
            of: find.descendant(of: kinds, matching: find.text(word)),
            matching: find.byType(Row),
          );
          expect(
            tester
                .widgetList<Text>(find.descendant(of: one.first, matching: find.byType(Text)))
                .any((it) => (it.data ?? '').contains(count)),
            isTrue,
            reason: word,
          );
        }
        final step = find.ancestor(
          of: find.text('Open the last reading.'),
          matching: find.byType(Tile),
        );
        expect(tester.widget<Tile>(step.first).rank, rank);
      }
    },
  );

  testWidgets('a right is typed covered, sent once, and stands in no form afterwards', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectScreen(3, auth: auth, filters: filters),
      permissions: _all,
      answers: _answers(over: {'PUT $_at/accounts/3/secrets': _copy(_told['accounts/3'])}),
    );
    await tester.tap(find.widgetWithText(FilledButton, 'Give the right'));
    await tester.pumpAndSettle();
    final field = find.descendant(
      of: find.byType(SecretField).first,
      matching: find.byType(TextField),
    );
    final box = tester.widget<TextField>(field);
    expect((box.obscureText, box.autocorrect, box.enableSuggestions), (true, false, false));
    await tester.enterText(field, 'till-7-key');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Give the right').last);
    await tester.pumpAndSettle();

    final sent = screen.asked.lastWhere((one) => one.method == 'PUT');
    expect(sent.path, endsWith('/accounts/3/secrets'));
    expect((sent.body! as Map)['secrets'], containsPair('token', 'till-7-key'));
    expect((sent.body! as Map)['lock_version'], isNotNull);
    expect(find.text('till-7-key'), findsNothing);
  });

  testWidgets('a gap is one press away, asked for by the days of its source', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(
        over: {
          for (final one in _told['sources/1/streams']['data'] as List)
            'POST $_at/sources/1/streams/${one['dataset']['code']}/runs': <String, Object>{},
        },
      ),
    );
    final stream = (_told['sources/1/streams']['data'] as List).firstWhere(
      (one) => (one['coverage']['holes'] as List).isNotEmpty,
    );
    final hole = (stream['coverage']['holes'] as List).first;
    await tester.tap(find.text('Read what is missing').first);
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Read what is missing').last);
    await tester.pumpAndSettle();

    final asked = screen.asked.lastWhere((one) => one.method == 'POST');
    expect(asked.path, endsWith('/sources/1/streams/${stream['dataset']['code']}/runs'));
    expect(asked.body, {'mode': 'backfill', 'from': hole['first_day'], 'to': hole['last_day']});
  });

  testWidgets('what its connector does not tell any more can only be turned off', (tester) async {
    final streams = _copy(_told['sources/1/streams']);
    ((streams['data'] as List).first as Map<String, dynamic>).addAll({
      'offers': null,
      'every_minutes': null,
      'may': ['choose'],
    });
    (streams['data'] as List).removeRange(1, (streams['data'] as List).length);
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(
        over: {
          '$_at/sources/1/streams': streams,
          'PUT $_at/sources/1/streams/orders': <String, Object>{},
        },
      ),
    );
    // Nobody knows how often it was read, so no rhythm is told of it.
    expect(_words(tester), isNot(contains('Read: ')));
    await tester.tap(find.text('Orders of a store'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Do not read it any more'));
    await tester.pumpAndSettle();
    expect(_words(tester), contains('Its connector does not tell this any more.'));
    await tester.tap(find.widgetWithText(FilledButton, 'Do not read it any more').last);
    await tester.pumpAndSettle();

    final asked = screen.asked.lastWhere((one) => one.method == 'PUT');
    expect(asked.path, endsWith('/sources/1/streams/orders'));
    expect(asked.body, containsPair('is_on', false));
  });

  testWidgets(
    'days are those of the source, and what is handed out whole each time is all there is',
    (tester) async {
      final streams = _copy(_told['sources/12/streams']);
      // Three days in New York, whatever clock the business keeps.
      ((streams['data'] as List).first['coverage'] as Map<String, dynamic>).addAll({
        'state': {'code': 'holes', 'en': 'Days are missing', 'ar': 'تنقصه أيام'},
        'from': '2026-12-01T05:00:00Z',
        'to': '2026-12-23T04:59:59Z',
        'first_day': '2026-12-01',
        'last_day': '2026-12-22',
        'to_there': '2026-12-22T23:59:59-05:00',
        'holes': [
          {
            'from': '2026-12-02T05:00:00Z',
            'to': '2026-12-05T04:59:59Z',
            'first_day': '2026-12-02',
            'last_day': '2026-12-04',
          },
        ],
      });
      await openEnterprise(
        tester,
        page: (auth, filters) => SourceScreen(12, auth: auth, filters: filters),
        permissions: _all,
        size: const Size(390, 5000),
        answers: _answers(over: {'$_at/sources/12/streams': streams}),
      );
      final said = _words(tester);
      for (final day in const ['1 Dec 2026', '22 Dec 2026, 23:59', '2 Dec 2026', '4 Dec 2026']) {
        expect(said, contains(day));
      }
      expect(said, isNot(contains('5 Dec 2026')));
      expect(said, isNot(contains('23 Dec 2026, 07:59')));
      expect(said, contains('Everything there is was read.'));
    },
  );

  testWidgets(
    'a source is complete up to the kind that is furthest behind, and says when it is read next',
    (tester) async {
      Map<String, dynamic> streams({Object? why, String? late, int aside = 0}) {
        final told = _copy(_told['sources/12/streams']);
        final first = (told['data'] as List).first as Map<String, dynamic>;
        told
          ..['data'] = [
            for (final (nth, to) in ['2026-12-22T11:00:00Z', late].indexed)
              {
                ...first,
                'next_at': '2026-12-2${4 + nth}T09:00:00Z',
                'coverage': {
                  ...first['coverage'] as Map<String, dynamic>,
                  'state': {'code': 'whole', 'en': 'Complete', 'ar': 'مكتمل'},
                  'to': to,
                  'to_there': null,
                  'kept_aside': nth == 0 ? aside : 0,
                },
              },
          ]
          ..['why_not'] = why;

        return told;
      }

      Future<String> open(
        Map<String, dynamic> streams, {
        Map<String, Object?> source = const {},
      }) async {
        final told = _copy(_told['sources/12']);
        (told['data'] as Map<String, dynamic>).addAll(source);
        await openEnterprise(
          tester,
          page: (auth, filters) => SourceScreen(12, auth: auth, filters: filters),
          permissions: _all,
          size: const Size(390, 5000),
          answers: _answers(over: {'$_at/sources/12/streams': streams, '$_at/sources/12': told}),
        );

        return _words(tester);
      }

      var said = await open(streams(late: '2026-12-20T11:00:00Z', aside: 3));
      expect(said, contains('Complete up to'));
      expect(find.textContaining('20 Dec 2026'), findsWidgets);
      expect(said, contains('Next reading'));
      expect(said, contains('24 Dec 2026'));
      expect(said, contains('Not taken in 3'));

      said = await open(streams());
      expect(said, contains('Not everything has come yet'));
      expect(said, isNot(contains('Complete up to\n')));

      // What stands in the way takes the place of the next time, with what holds it back and whose account it is unsaid.
      said = await open(
        streams(why: {'code': 'stopped', 'en': 'Somebody stopped it.', 'ar': 'أوقفه شخص.'}),
        source: {
          'account': null,
          'held_back_why': 'Its currency is not known.',
          'held_back_why_ar': 'عملته غير معروفة.',
        },
      );
      for (final words in [
        'Not read now',
        'Somebody stopped it.',
        'Its currency is not known.',
        'another company',
      ]) {
        expect(said, contains(words));
      }
      expect(said, isNot(contains('Next reading')));

      // What comes by hand leads to where files are brought.
      said = await open({
        'data': <Object>[],
        'why_not': {'code': 'brought_by_hand', 'en': 'It comes with files.', 'ar': 'يأتي بملفات.'},
      });
      expect(said, contains('It comes with files.'));
      expect(said, contains('Bring it by file'));

      await tester.tap(find.text('The source itself'));
      await tester.pumpAndSettle();
      final source = _told['sources/12']['data'] as Map<String, dynamic>;
      for (final fact in ['key', 'currency', 'zone']) {
        expect(_words(tester), contains('${source[fact]}'), reason: fact);
      }
      await tester.tap(find.text('Not taken in'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('an account whose sources belong to other companies is not told as never read', (
    tester,
  ) async {
    final health = _copy(_told['accounts/9/health']);
    (health['data'] as Map<String, dynamic>).addAll({
      'why': {'code': 'not_here', 'en': 'No source of it is here.', 'ar': 'لا مصدر منه هنا.'},
      'next': null,
    });
    (health['data']['evidence'] as Map<String, dynamic>).addAll({
      'whole_at': null,
      'is_elsewhere': true,
    });
    await openEnterprise(
      tester,
      page: (auth, filters) => _account(9, auth, filters),
      permissions: _all,
      answers: _answers(over: {'$_at/accounts/9/health': health}),
    );
    expect(_words(tester), contains('No source of it is here.'));
    expect(_words(tester), isNot(contains('Last reading that came to its end')));
  });

  testWidgets('a source that was read before goes on from there when a person says so', (
    tester,
  ) async {
    final source = (_told['accounts/5']['data']['sources'] as List).single;
    final path = '$_at/sources/${source['id']}/company';
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConnectScreen(5, auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 3000),
      answers: _answers(
        over: {
          'PUT $path': (Asked asked) => (asked.body! as Map)['goes_on_from'] != null
              ? <String, Object>{'data': source as Object}
              : (
                  422,
                  {
                    'error': 'was_read_before',
                    'problems': ['was_read_before'],
                    'details': [
                      {
                        'code': 'was_read_before',
                        'en': 'A source like this one was read before.',
                        'ar': 'قُرئ مصدر كهذا من قبل.',
                      },
                    ],
                    'sources': [
                      {'id': 31, 'name': 'Avenues store', 'ended_at': '2026-11-30T09:00:00Z'},
                    ],
                  },
                ),
        },
      ),
    );
    await screen.tap('Say whose');
    await screen.tap('Say whose');
    expect(_words(tester), contains('A source like this one was read before.'));
    await screen.tap('Is it one that was read before');
    await screen.tap('It is Avenues store, read until 30 Nov 2026. It goes on from there.');
    await screen.tap('Say whose');

    final sent = screen.asked.lastWhere((one) => one.method == 'PUT').body! as Map;
    expect((sent['goes_on_from'], sent['is_another']), (31, false));
  });

  testWidgets('a word nobody described is told, and what it means goes into the next version', (
    tester,
  ) async {
    const word = {
      'id': 31,
      'word': 'SENT!',
      'since': '2026-12-23',
      'may_be': 'shipped',
      'can_be_taken': true,
      'says': {'en': '“SENT!” was never seen in “State” before.', 'ar': 'لم ترد «SENT!» من قبل.'},
      'dataset_title': {'en': 'Orders of a store', 'ar': 'طلبات المتجر'},
      'meanings': [
        {
          'value': 'placed',
          'title': {'en': 'Placed', 'ar': 'مسجّل'},
        },
        {
          'value': 'shipped',
          'title': {'en': 'Shipped', 'ar': 'مشحون'},
        },
      ],
    };
    final written = _copy(_told['accounts/1']);
    (written['data'] as Map)['origin'] = 'written';
    final answers = _answers(
      over: {
        '$_at/accounts/1': written,
        '$_at/accounts/1/words': {
          'data': [word],
        },
        'POST $_at/accounts/1/words/31': {
          'data': {'proposal': 9},
        },
      },
    );
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: answers,
    );
    expect(screen.says('What nobody has described'), isTrue);
    // The one thing to do about a word stands with it.
    await screen.tap('Say what it means');
    // What is nearly the same word is offered and not taken: a person looks at it.
    expect(screen.says('Look whether it is meant'), isTrue);
    await screen.send('Take it into the next version');
    final sent = screen.asked.lastWhere((one) => one.method == 'POST');
    expect(sent.path, endsWith('/accounts/1/words/31'));
    expect(sent.body, {'means': 'shipped'});

    // Whoever only reads the account is not asked and not told.
    final reader = await openEnterprise(
      tester,
      page: (auth, filters) => _account(1, auth, filters),
      permissions: const ['enterprise.view'],
      size: const Size(390, 5000),
      answers: answers,
    );
    expect(reader.says('What nobody has described'), isFalse);
    expect(reader.asked.any((one) => one.path.endsWith('/words')), isFalse);
  });

  testWidgets('reading is stopped for every company, and goes on, by whoever administers', (
    tester,
  ) async {
    final stopped = {
      ..._copy(_told['reading-stops']),
      'data': <Object>[],
      'everywhere': [
        {
          'scope': {'code': 'provider', 'en': 'One provider', 'ar': 'مزود واحد'},
          'provider': 'shape_shop',
          'since': '2026-12-23T12:02:00Z',
          'until': null,
        },
      ],
    };
    const everywhere = '/enterprise/center/reading-stops';
    final answers = _answers(
      over: {
        '$_at/reading-stops': stopped,
        'PUT $everywhere': {'data': <Object>[]},
        'DELETE $everywhere': {'data': <Object>[]},
      },
    );
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: _all,
      answers: answers,
    );
    await screen.tap('Stop for every company');
    expect(screen.says('for every company there is and every one that comes'), isTrue);
    await screen.tap('What');
    await screen.tap('Everything');
    await screen.enter('Why', 'Something is wrong with what comes in');
    await screen.send('Stop for every company');
    await screen.tap('Let it go on');
    await screen.send('Let it go on');
    final sent = [
      for (final one in screen.asked)
        if (one.method != 'GET') (one.method, one.path, one.body),
    ];
    expect(sent, hasLength(2));
    expect(
      (sent.first.$1, sent.first.$2, '${sent.first.$3}'),
      ('PUT', everywhere, '{why: Something is wrong with what comes in}'),
    );
    expect(
      (sent.last.$1, sent.last.$2, '${sent.last.$3}'),
      ('DELETE', everywhere, '{provider: shape_shop}'),
    );

    final connects = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.connect'],
      answers: answers,
    );
    expect(connects.says('Whoever administers the platform lets it go on'), isTrue);
    expect(connects.says('Stop for every company'), isFalse);
    expect(connects.says('Let it go on'), isFalse);
  });

  testWidgets('a stop for everybody that ends on a day still says who can lift it before', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => StopsScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: _answers(
        over: {
          '$_at/reading-stops': {
            ..._copy(_told['reading-stops']),
            'data': <Object>[],
            'everywhere': [
              {
                'scope': {'code': 'provider', 'en': 'One provider', 'ar': 'مزود واحد'},
                'provider': 'shape_shop',
                'since': '2026-12-23T12:02:00Z',
                'until': '2027-02-23T12:02:00Z',
              },
            ],
          },
        },
      ),
    );
    expect(screen.says('23 Feb 2027'), isTrue);
    expect(screen.says('Whoever administers the platform lets it go on'), isTrue);
    expect(screen.says('Until somebody lets it go on'), isFalse);
  });

  testWidgets('days that are missing are named to a reader who can ask for none of them', (
    tester,
  ) async {
    final streams = _copy(_told['sources/12/streams']);
    final one = (streams['data'] as List).first as Map<String, dynamic>;
    one['may'] = <Object>[];
    // Read from the beginning: there is no first day, and nothing is drawn.
    (one['coverage'] as Map<String, dynamic>).addAll({
      'state': {'code': 'holes', 'en': 'Days are missing', 'ar': 'تنقصه أيام'},
      'from': null,
      'to': '2026-12-27T21:00:00Z',
      'to_there': null,
      'holes': [
        {
          'from': '2026-11-02T21:00:00Z',
          'to': '2026-11-05T21:00:00Z',
          'first_day': '2026-11-03',
          'last_day': '2026-11-05',
        },
      ],
    });
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SourceScreen(12, auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: _answers(over: {'$_at/sources/12/streams': streams}),
    );
    expect(screen.lines.where((line) => line.startsWith('Missing')), isNotEmpty);
  });

  test('a whole number is sent as one, and anything else as it was typed', () {
    expect(
      [
        for (final typed in <Object?>[null, '', ' ', '365', '٣٦٥', '365.5', '1e'])
          wholeTyped(typed),
      ],
      [null, null, null, 365, 365, '365.5', '1e'],
    );
  });

  testWidgets('a source that is held back says why where what is read could not be asked for', (
    tester,
  ) async {
    final told = _copy(_told['sources/12']);
    (told['data'] as Map<String, dynamic>).addAll({
      'account': null,
      'held_back_why': 'Its currency is not known.',
      'held_back_why_ar': 'عملته غير معروفة.',
    });
    await openEnterprise(
      tester,
      page: (auth, filters) => SourceScreen(12, auth: auth, filters: filters),
      permissions: _all,
      size: const Size(390, 5000),
      answers: _answers(over: {'$_at/sources/12/streams': 500, '$_at/sources/12': told}),
    );
    final said = _words(tester);
    expect(said, contains('Its currency is not known.'));
    expect(said, contains('Not read now'));
    expect(said, contains('Try again'));
  });
}
