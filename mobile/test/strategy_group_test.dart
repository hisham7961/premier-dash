import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/strategy/group/compare_screen.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _group = '/strategy/group';
const _pages = {
  'strategy.portfolio': 'open',
  'strategy.portfolioCompare': 'open',
  'strategy.portfolioCapital': 'open',
  'strategy.portfolioRecords': 'open',
  'strategy.portfolioRecord': 'open',
  'strategy.capitalOptions': 'open',
  'strategy.capitalOption': 'open',
  'strategy.knowledge': 'open',
  'strategy.onboarding': 'open',
};
const _reads = [
  'strategy.view',
  'strategy.view_portfolio',
  'reports.view_combined',
  'strategy.view_finance',
];
const _writes = [..._reads, 'strategy.prepare'];

/// An answer of the server with parts of it put in another state.
Json _answer(String name, [void Function(Json data)? change]) {
  final answer = jsonDecode(jsonEncode(centerAnswer(name))) as Json;
  change?.call(answer);

  return answer;
}

Map<String, Object> _answers() => {
  '$_group/overview': centerAnswer('group-overview'),
  '$_group/ground': centerAnswer('group-ground'),
  '$_group/performance': centerAnswer('group-performance'),
  '$_group/regions': centerAnswer('group-regions'),
  '$_group/ahead': centerAnswer('group-ahead'),
  '$_group/reports': centerAnswer('group-reports'),
  '$_group/capital': centerAnswer('group-capital'),
  'POST $_group/capital/laid': centerAnswer('group-capital-laid'),
  '$_group/records': centerAnswer('group-records'),
  for (final id in const [1, 2, 3, 4]) ...{
    '$_group/records/$id': centerAnswer('group-records-$id'),
    '$_group/records/$id/versions': centerAnswer('group-records-one-versions'),
  },
  '/strategy/companies/7/capital-options': centerAnswer('capital-options'),
  '/strategy/companies/7/capital-options/1': centerAnswer('capital-options-1'),
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _writes,
  List<int> group = const [7, 9, 11, 12],
  String locale = 'en',
  Size size = const Size(390, 16000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Json? companies,
}) => openStrategy(
  tester,
  page: (auth, filters) {
    filters.strategy.remember(mapOf((companies ?? centerAnswer('center-companies'))['data']));
    if (group.length > 1) filters.strategy.chooseGroup(group);
    if (group.length == 1) filters.strategy.chooseCompany(group.single);

    return strategyModule(page)!.opens(auth, filters, at);
  },
  companies: companies ?? centerAnswer('center-companies'),
  pages: _pages,
  permissions: permissions,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) =>
    screen.asked.where((one) => one.method != 'GET' && !one.path.endsWith('/laid'));

Json _optionOf(Json answer, int id) =>
    rowsOf(mapOf(answer['data'])['rows']).firstWhere((row) => mapOf(row['option'])['id'] == id);

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at, group) in const [
      ('strategy.portfolio', <String, String>{}, [7, 9, 11, 12]),
      ('strategy.portfolioCompare', <String, String>{}, [7, 9, 11, 12]),
      ('strategy.portfolioCapital', {'laid': 'KWD', 'available': '45000'}, [7, 9, 11, 12]),
      ('strategy.portfolioRecords', <String, String>{}, [7, 9, 11, 12]),
      ('strategy.portfolioRecord', {'record': '1'}, [7, 9, 11, 12]),
      ('strategy.portfolioRecord', {'record': '2'}, [7, 9, 11, 12]),
      ('strategy.portfolioRecord', {'record': '3'}, [7, 9, 11, 12]),
      ('strategy.portfolioRecord', {'record': '4'}, [7, 9, 11, 12]),
      ('strategy.capitalOptions', <String, String>{}, [7]),
      ('strategy.capitalOption', {'option': '1'}, [7]),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        group: group,
        locale: 'ar',
        size: const Size(320, 40000),
        textScale: 1.6,
        brightness: Brightness.dark,
      );
      expect(tester.takeException(), isNull, reason: '$page $at');
      expect(screen.driftingFigures(), isEmpty, reason: '$page $at');
      for (final line in screen.lines) {
        expect(
          line,
          isNot(matches(RegExp(r'strategy\.\w+\.|\bnull\b|\{\w+\}'))),
          reason: '$page $at',
        );
      }
    }
  });

  // ─── Several companies ───

  testWidgets('names who is in view, who is left out and why, and that nothing is added up', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.portfolio');
    final scope = mapOf(centerAnswer('group-overview')['scope']);

    expect(screen.asked.last.query['entities'], '7,9,11,12');
    for (final one in rowsOf(scope['companies'])) {
      expect(screen.says('${one['name']}'), isTrue);
    }
    await screen.tap('One company is not in this view · How to read it');
    for (final said in [
      mapOf(rowsOf(scope['left_out']).single['said'])['text'],
      for (final one in rowsOf(scope['said'])) one['text'],
    ]) {
      expect(screen.says('$said'), isTrue, reason: '$said');
    }
  });

  testWidgets('a line says for each company what is known of it, and why it is not', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolio',
      answers: {
        '$_group/overview': _answer('group-overview', (answer) {
          final data = mapOf(answer['data']);
          final lines = data['lines'] as List;
          // One company has two books in two accounts, one is known in part, and one kept from the reader.
          final asked = lines.first as Map;
          final of = asked['of'] as List;
          (of[1] as Map)['fact']['figure']
            ..['metric'] = {'state': 'unavailable', 'value': null, 'detail': 'Two accounts.'}
            ..['parts'] = [
              {
                'company_id': 21,
                'name': 'Harbour Dubai',
                'metric': {'state': 'ok', 'value': '10.00', 'currency': 'AED', 'decimals': 2},
              },
              {
                'company_id': 22,
                'name': 'Harbour Riyadh',
                'metric': {'state': 'ok', 'value': '20.00', 'currency': 'SAR', 'decimals': 2},
              },
            ];
          (of[2] as Map)['fact']['why_none'] = {
            'text': 'One of them has no amount.',
            'text_ar': 'أحدها بلا مبلغ.',
          };
          (data['companies'] as List).first
            ..['withheld'] = true
            ..['parts_that_failed'] = 2;
        }),
      },
    );

    expect(screen.lines, contains('Capital asked for'));
    expect(screen.says('28,800.000'), isTrue);
    expect(screen.lines, containsAll(['Harbour Dubai', 'Harbour Riyadh']));
    expect(screen.says('30.00'), isFalse, reason: 'two currencies are never added');
    expect(screen.says('One of them has no amount.'), isTrue);
    expect(screen.says('some of it is not shown to you'), isTrue);
    expect(screen.says('2 parts did not answer'), isTrue);
    // Known of one company alone: the others say why, and none of them says nought.
    expect(screen.lines, contains('The guardians have not looked yet.'));

    // What nobody can answer stands folded, each company with its own reason.
    expect(screen.lines, isNot(contains('Late work')));
    await screen.tap('Not known about any of them');
    expect(screen.lines, contains('Late work'));
    expect(screen.lines, contains('No plan is in force.'));
  });

  testWidgets(
    'of what waits and what goes wrong each company says its day, and why it asks for nothing',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.portfolio',
        answers: {
          '$_group/overview': _answer('group-overview', (answer) {
            for (final line in mapOf(answer['data'])['lines'] as List) {
              final of = (line as Map)['of'] as List;
              if (line['key'] == 'group.capital_asked') {
                (of[1] as Map)
                  ..['fact'] = null
                  ..['why_none'] = {
                    'text': 'No option for capital is asked for.',
                    'text_ar': 'لا يوجد.',
                  };
              }
              if (line['key'] == 'guard.incidents') {
                (of.firstWhere((one) => (one as Map)['fact'] != null) as Map)['fact']
                  ..['as_of'] = '2026-09-03'
                  ..['coverage'] = '40.0';
              }
            }
          }),
        },
      );

      expect(screen.says('No option for capital is asked for.'), isTrue);
      expect(screen.says('as of 3 Sep 2026'), isTrue);
      expect(screen.says('40% of what counts is known'), isTrue);
    },
  );

  testWidgets('a company without a profile is not one that sells nowhere', (tester) async {
    final screen = await _open(tester, 'strategy.portfolio');

    expect(screen.lines, contains('Not known here'));
    expect(screen.lines, contains('planned, not founded yet'));
    expect(screen.lines, contains('Before you plan with them'));
    expect(screen.says('Nothing is written yet under “Activities”.'), isTrue);
  });

  testWidgets('where they meet always says whose profile tells nothing', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolio',
      answers: {
        '$_group/ground': _answer('group-ground', (answer) {
          mapOf(answer['data'])['findings'] = <Object>[];
        }),
      },
    );
    final unknown = rowsOf(mapOf(centerAnswer('group-ground')['data'])['not_known']);

    expect(screen.lines, contains('Nothing they share was found in what is written down.'));
    expect(screen.lines, contains('What is not in this'));
    for (final one in unknown) {
      expect(screen.says('${mapOf(one['said'])['text']}'), isTrue);
    }
  });

  testWidgets('a row opens its own company, and the choice of several stays behind it', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      answers: {'/strategy/companies/7/capital-options/2': centerAnswer('capital-options-2')},
    );
    await screen.tap('Open in Oman through a distributor');
    expect(
      screen.asked.where((one) => one.path == '/strategy/companies/7/capital-options/2'),
      isNotEmpty,
    );
    await tester.pageBack();
    await screen.settle();
    expect(screen.asked.last.query['entities'], '7,9,11,12');
  });

  testWidgets('what was read for one choice of companies is not drawn under another', (
    tester,
  ) async {
    final late_ = Completer<Object>();
    late void Function(Iterable<int>) choose;
    final screen = await openStrategy(
      tester,
      page: (auth, filters) {
        filters.strategy
          ..remember(mapOf(centerAnswer('center-companies')['data']))
          ..chooseGroup([7, 9]);
        choose = filters.strategy.chooseGroup;

        return strategyModule('strategy.portfolio')!.opens(auth, filters, const {});
      },
      companies: centerAnswer('center-companies'),
      pages: _pages,
      permissions: _writes,
      size: const Size(390, 16000),
      answers: {
        ..._answers(),
        '$_group/ground': (Asked asked) => asked.query['entities'] == '7,9'
            ? late_.future
            : _answer('group-ground', (answer) {
                mapOf(answer['data'])['findings'] = <Object>[];
              }),
      },
    );
    choose([11, 12]);
    await screen.settle();
    late_.complete(centerAnswer('group-ground'));
    await screen.settle();

    expect(screen.lines, contains('Nothing they share was found in what is written down.'));
    expect(
      screen.says(
        '${mapOf(rowsOf(mapOf(centerAnswer('group-ground')['data'])['findings']).first['said'])['text']}',
      ),
      isFalse,
    );
  });

  testWidgets('a choice of companies is kept once, by name, and at least two', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolio',
      answers: {
        'POST $_group/records/selection': {
          'data': {'id': 1},
        },
      },
    );
    await screen.tap('Keep this choice');
    await screen.enter('Name', 'The two in Oman');
    await screen.tap('Quiet Studio');
    await screen.tap('Keep');

    final sent = _sent(screen).single;
    expect(sent.query['entities'], '7,9,11,12', reason: 'the server reads it from the address');
    expect(sent.body, containsPair('name', 'The two in Oman'));
    expect((sent.body as Map)['company_ids'], [7, 11, 12]);
    expect(
      (sent.body as Map)['request_key'],
      matches(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')),
    );
    expect(screen.asked.map((one) => one.path), contains('$_group/records/1'));
  });

  testWidgets(
    'whoever was chosen and is off now is asked for, so that the page says why it is not in',
    (tester) async {
      const said = 'Quiet Studio is not in this view because the center is off for it.';
      final onlyOne = _answer('center-companies', (answer) {
        for (final one in rowsOf(mapOf(answer['data'])['companies'])) {
          if (one['id'] != 7) one['is_on'] = false;
        }
      });
      void leftOut(Json answer) => answer['scope'] = {
        'companies': [
          {'id': 7, 'name': 'Rosalie Trading', 'name_ar': 'روزالي'},
        ],
        'left_out': [
          {
            'id': 9,
            'why': 'strategy_is_off',
            'said': {
              'key': 'strategy_group.left_out.strategy_is_off',
              'text': said,
              'text_ar': said,
            },
          },
        ],
        'said': <Object>[],
      };

      for (final (page, asks) in const [
        ('strategy.portfolio', 'overview'),
        ('strategy.portfolioRecords', 'records'),
      ]) {
        final screen = await _open(
          tester,
          page,
          companies: onlyOne,
          answers: {
            for (final name in const ['overview', 'ground', 'records'])
              '$_group/$name': _answer('group-$name', leftOut),
          },
        );
        final asked = screen.asked.firstWhere((one) => one.path.endsWith('/$asks'));
        expect(asked.query['entities'], '7,9,11,12', reason: page);
        expect(screen.lines, contains(said), reason: page);
        expect(screen.lines, isNot(contains('Keep this choice')), reason: 'one is no choice');
      }
    },
  );

  testWidgets('who may only read is offered nothing to write and no file', (tester) async {
    for (final page in const ['strategy.portfolio', 'strategy.portfolioRecords']) {
      final screen = await _open(tester, page, permissions: _reads);
      expect(screen.lines, isNot(contains('Keep this choice')));
      expect(screen.lines, isNot(contains('Download')));
    }
  });

  testWidgets('without the right to several companies the page asks for nothing', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolio',
      permissions: const ['strategy.view', 'strategy.view_finance'],
    );

    expect(screen.asked.where((one) => one.path.startsWith(_group)), isEmpty);
  });

  // ─── Figures ───

  testWidgets('each company is told in its own currency, and what is missing with its reason', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.portfolioCompare');
    final rows = rowsOf(centerAnswer('group-performance')['data']);

    expect(screen.lines, containsAll(['How they did', 'Profit of each 100 in revenue']));
    // The first of them is read, and how it moved is said once beside it.
    expect(screen.says('33.56%'), isTrue);
    expect(screen.says('18.03%'), isTrue);
    expect(screen.says('230,880.000'), isTrue);
    for (final row in rows.where((row) => row['state'] != 'told')) {
      expect(screen.says('${mapOf(row['said'])['text']}'), isTrue);
    }
    // Who is not in it, and what holds for all of them, is one line that opens.
    await screen.tap('One company is not in this view · How to read it');
    expect(screen.says('Each company\'s own. There is none of all together.'), isTrue);
    expect(screen.says('The 4 largest of 11 countries.'), isTrue);
    // A chart is said in words as well.
    expect(screen.lines, contains('September 2026'));
    expect(screen.says('Most likely between'), isTrue);

    // One with two books is read book by book, and nothing is drawn or added over them.
    // Two of the vessels stand empty, and say why once they are pressed.
    expect(screen.times('Not known'), 2);
    await screen.tap('Harbour Dubai', first: true);
    expect(screen.says('230,880.000'), isFalse, reason: 'the other one is read now');
    expect(screen.times('Harbour Riyadh'), greaterThan(1));
    // Why nothing is told over both of them is said once, under the last.
    final apart = mapOf(rows[1]['net_margin'])['detail'];
    expect(screen.times('Profit of each 100 in revenue: $apart'), 1);

    // Of one nobody knows anything about there is a reason, and no nought.
    await screen.tap('Quiet Studio', first: true);
    final why = mapOf(
      mapOf(mapOf(mapOf(rows[2]['figures'])['net_profit'])['figure'])['metric'],
    )['detail'];
    // Once where it is read, and once in each part that has nothing of it, for all it is true of.
    expect(screen.times('$why'), 3);
    await screen.tap('Rosalie Trading', first: true);

    expect(screen.says('Holds: '), isTrue);
    // The newest stands open, one before it opens in its place.
    await screen.tap(screen.lines.firstWhere((line) => line.startsWith('Formal consolidation, ')));
    expect(screen.says('Some figures were missing when it was made.'), isTrue);
  });

  testWidgets('a company without a line still says why it is not added, and until when', (
    tester,
  ) async {
    Future<LegalScreen> with_(String? other) => _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        '$_group/ahead': _answer('group-ahead', (answer) {
          final companies = rowsOf(mapOf(answer['data'])['companies']);
          companies[0]['until'] = '2026-08-31';
          companies[1]
            ..['state'] = 'told'
            ..['until'] = other
            ..['why_not_added'] = {
              'text': 'Its two books are kept in two currencies.',
              'text_ar': 'دفتراها بعملتين.',
            }
            ..['lines'] = <Object>[];
        }),
      },
    );

    // Known up to another day than the others: its own day stands with it.
    final apart = await with_('2026-06-30');
    expect(apart.says('Its two books are kept in two currencies.'), isTrue);
    expect(apart.says('Known up to 30 Jun 2026'), isTrue);

    // Known up to the same day, which is said once for all of them.
    final same = await with_('2026-08-31');
    expect(same.says('Its two books are kept in two currencies.'), isTrue);
    expect(same.times('Known up to'), 1);
  });

  testWidgets('what is not known yet still says what it was', (tester) async {
    final answer = _answer('group-performance', (answer) {
      for (final figure in mapOf(rowsOf(answer['data'])[0]['figures']).values) {
        mapOf(mapOf(figure)['figure'])['metric'] = {
          'state': 'unavailable',
          'value': null,
          'reason': 'not_covered',
          'detail': 'These days go on after the books.',
        };
      }
    });
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {'$_group/performance': answer},
    );

    // The first of them is read: what it earned and what it had in hand a year before.
    expect(screen.says('582,900.000'), isTrue);
    expect(screen.says('198,120.000'), isTrue);
    expect(screen.says('688,020.000'), isFalse);
  });

  testWidgets('other days ask again, and days that are not over are a sentence', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        for (final name in const ['performance', 'regions'])
          '$_group/$name': (Asked asked) => asked.query['from'] == null
              ? centerAnswer('group-$name')
              : (
                  422,
                  {
                    'message': 'These days are not over yet.',
                    'message_ar': 'لم تنته هذه الأيام بعد.',
                    'problems': ['days_not_over'],
                    'details': [
                      {
                        'code': 'days_not_over',
                        'en': 'These days are not over yet.',
                        'ar': 'لم تنته هذه الأيام بعد.',
                      },
                    ],
                  },
                ),
      },
    );
    await screen.tap('12 months');
    await screen.tap('Last whole month');

    final days = wholeMonths(1, DateTime.now().toUtc());
    final asked = screen.asked.lastWhere((one) => one.path.endsWith('/performance')).query;
    expect(asked['from'], days['from']);
    expect(asked['to'], days['to']);
    expect(screen.lines.where((line) => line == 'These days are not over yet.'), hasLength(1));
    expect(screen.lines, isNot(contains('Where they sell')));
    expect(screen.lines, contains('What they expect'), reason: 'the rest of the page stands');
  });

  test('whole months end before this one begins', () {
    expect(wholeMonths(3, DateTime.utc(2026, 1, 15)), {'from': '2025-10-01', 'to': '2025-12-31'});
    expect(wholeMonths(1, DateTime.utc(2026, 3, 31)), {'from': '2026-02-01', 'to': '2026-02-28'});
  });

  testWidgets('reports somebody may not read say so, and are no empty list', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        '$_group/reports': _answer('group-reports', (answer) {
          answer['data'] = {
            'state': 'not_permitted',
            'said': null,
            'needs': {
              'code': 'x',
              'en': 'This takes the right to consolidated figures.',
              'ar': 'يلزم حق الأرقام الموحدة.',
            },
            'reports': <Object>[],
          };
        }),
      },
    );

    expect(screen.says('This takes the right to consolidated figures.'), isTrue);
    expect(screen.lines, isNot(contains('Go to the groups')));
  });

  // ─── Capital ───

  testWidgets('an order is weighed and read, and nothing is written down', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioCapital');
    expect(screen.lines, contains('Asked for and in draft'));
    await screen.tap('Lay in an order');
    await screen.enter('What there is', '45000');
    await screen.tap('Show the order');

    final asked = screen.asked.lastWhere((one) => one.path.endsWith('/laid'));
    expect(asked.query['entities'], '7,9,11,12');
    expect(asked.body, {
      'currency': 'KWD',
      'available': '45000',
      'weights': {
        'worth': '30',
        'worst_case': '25',
        'payback': '20',
        'certainty': '15',
        'law': '10',
      },
    });
    expect(_sent(screen), isEmpty);
    expect(screen.lines, containsAll(['Fits', 'Need not known', 'Too much here']));
    expect(screen.says('90.2'), isTrue);
    expect(screen.says('These two may be one investment written down twice'), isTrue);
    expect(screen.says('Gulf Harbour General Trading and Contracting'), isTrue);
  });

  testWidgets('an order that cannot be laid says why, keeps the page, and can be weighed again', (
    tester,
  ) async {
    const no = 'KWD is not a currency in use here.';
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      answers: {
        'POST $_group/capital/laid': (
          422,
          {
            'message': no,
            'errors': {
              'currency': [no],
            },
          },
        ),
      },
    );
    await screen.tap('Lay in an order');
    await screen.enter('What there is', '٤٥٬٠٠٠');
    await screen.tap('Show the order');

    final asked = screen.asked.lastWhere((one) => one.path.endsWith('/laid'));
    expect((asked.body as Map)['available'], '45000');
    expect(screen.lines, contains(no));
    expect(screen.lines, isNot(contains('Try again')), reason: 'it would be refused again');
    expect(screen.lines, containsAll(['Asked for and in draft', 'Weigh differently']));
  });

  testWidgets('a need nobody knows is no nought, and a share that is not known is no bar', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      at: const {'laid': 'KWD'},
      answers: {
        'POST $_group/capital/laid': _answer('group-capital-laid', (answer) {
          final data = mapOf(answer['data']);
          (answer['data'] as Map)['available'] = null;
          _optionOf(answer, 1)['left'] = null;
          for (final one in data['spread']['company'] as List) {
            (one as Map)['share'] = null;
          }
        }),
      },
    );

    expect(screen.lines, contains('No sum given'));
    expect(screen.lines, contains('What these come to'));
    expect(screen.lines, contains('Nothing in its way'));
    expect(screen.lines, isNot(contains('Fits')));
    expect(screen.lines, isNot(contains('Left after it')));
    expect(screen.lines, contains('Share: Not known'));
  });

  testWidgets('what the center supposes is written down only with a reason, once', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      at: const {'laid': 'KWD', 'available': '45000'},
      answers: {
        'POST $_group/capital/ties': {
          'data': {'id': 9},
        },
        'DELETE $_group/capital/ties/1': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Yes, it is one investment');
    await screen.tap('Save');
    expect(_sent(screen), isEmpty, reason: 'it asks why first');
    await screen.enter('Why', 'The same shop');
    await screen.tap('Save');

    final sent = _sent(screen).single;
    expect(sent.query['entities'], '7,9,11,12');
    expect(sent.body, {
      'option_id': 2,
      'other_option_id': 4,
      'kind': 'same_investment',
      'because': 'The same shop',
      'language': 'en',
    });
  });

  testWidgets('an order is kept with the options that are in it', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      at: const {'laid': 'KWD', 'available': '45000'},
      answers: {
        'POST $_group/records/comparison': {
          'data': {'id': 2},
        },
      },
    );
    await screen.tap('Keep this order');
    await screen.enter('Name', 'Second half');
    await screen.tap('Keep');

    final body = _sent(screen).single.body as Map;
    expect(body['option_ids'], [1, 3, 4, 2, 5]);
    expect(body['currency'], 'KWD');
    expect(body['available'], '45000');
    expect(body.containsKey('weights'), isFalse, reason: 'nobody weighed anything');
  });

  testWidgets('one company opens on what is open and says so', (tester) async {
    final screen = await _open(
      tester,
      'strategy.capitalOptions',
      group: const [7],
      answers: {
        '/strategy/companies/7/capital-options': (Asked asked) => asked.query['state'] == 'open'
            ? centerAnswer('capital-options')
            : {
                'data': <Object>[],
                'meta': {'total': 0, 'current_page': 1, 'per_page': 25, 'last_page': 1},
              },
      },
    );

    expect(screen.asked.last.query['state'], 'open');
    expect(screen.says('They are no figures of the books'), isTrue);
    await screen.tap('Open');
    await screen.tap('Went ahead');
    expect(screen.asked.last.query['state'], 'went_ahead');
    expect(screen.lines, contains('Nothing here is in this state.'));
  });

  testWidgets('a company with no use of capital says once where one is written', (tester) async {
    final screen = await _open(
      tester,
      'strategy.capitalOptions',
      group: const [7],
      answers: {
        '/strategy/companies/7/capital-options': {
          'data': <Object>[],
          'meta': {'total': 0, 'current_page': 1, 'per_page': 25, 'last_page': 1},
        },
      },
    );

    expect(screen.says('Nothing is written down yet.'), isTrue);
    expect(screen.lines.where((line) => line.contains('on the web')), hasLength(1));
  });

  testWidgets('a use of capital says what it takes, at worst, and what the plan makes of it', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.capitalOption',
      at: const {'option': '1'},
      group: const [7],
    );

    expect(screen.says('19,800.000'), isTrue);
    expect(screen.says('25,550.000'), isTrue);
    expect(screen.lines, containsAll(['If it goes worse', 'As planned', 'If it goes better']));
    expect(screen.says('Rent: the plan has nothing for month 24'), isTrue);
    await screen.tap('How it is worked out');
    expect(screen.says('Later money is counted at 9% a year'), isTrue);
  });

  testWidgets('a step that sounds like money says that none moves, and a refusal stands there', (
    tester,
  ) async {
    final option = centerAnswer('capital-options-1');
    final screen = await _open(
      tester,
      'strategy.capitalOption',
      at: const {'option': '1'},
      group: const [7],
      answers: {
        '/strategy/companies/7/capital-options/1': _answer('capital-options-1', (answer) {
          mapOf(answer['data']);
          (answer['data'] as Map)['next'] = ['went_ahead'];
        }),
        'POST /strategy/companies/7/capital-options/1/state': (
          409,
          {
            'message': 'Somebody changed it meanwhile.',
            'message_ar': 'عدّله أحدهم في هذه الأثناء.',
            'problems': ['changed_meanwhile'],
          },
        ),
      },
    );
    await screen.tap('Note that it went ahead');
    expect(screen.says('It pays nothing, reserves nothing and moves no money.'), isTrue);
    await screen.enter('Why', 'Signed today');
    await screen.tap('Note that it went ahead');

    expect(_sent(screen).single.body, {
      'to': 'went_ahead',
      'version': mapOf(option['data'])['version'],
      'because': 'Signed today',
    });
    expect(
      screen.asked.where((one) => one.path.endsWith('/capital-options/1')).length,
      2,
      reason: 'the page is read again behind the reason',
    );
  });

  testWidgets('who may not prepare is offered no step', (tester) async {
    for (final (page, at, group) in const [
      ('strategy.capitalOption', {'option': '1'}, [7]),
      ('strategy.portfolioRecord', {'record': '2'}, [7, 9, 11, 12]),
      ('strategy.portfolioCapital', {'laid': 'KWD'}, [7, 9, 11, 12]),
    ]) {
      final screen = await _open(tester, page, at: at, group: group, permissions: _reads);
      for (final act in const ['Withdraw', 'Turn down', 'Set aside', 'Keep this order', 'Add']) {
        expect(screen.lines, isNot(contains(act)), reason: page);
      }
      expect(find.byIcon(Signs.moreDown), findsNothing, reason: page);
    }
  });

  // ─── What is written down ───

  testWidgets('the list opens on what is in use and says so', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioRecords');

    expect(screen.asked.last.query.containsKey('set_aside'), isFalse);
    expect(screen.lines, contains('In use'));
    expect(screen.says('whoever may see every company in it'), isTrue);
    await screen.tap('Set aside as well');
    expect(screen.asked.last.query['set_aside'], '1');
  });

  testWidgets('a proposal stays as it was, with what is no longer so above it', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioRecord', at: const {'record': '2'});

    expect(screen.lines, containsAll(['As it was proposed', 'As it comes out now']));
    expect(screen.says('was decided or withdrawn'), isTrue);
    expect(screen.says('It stays as it was on that day.'), isTrue);
    expect(screen.says('Points of 100: Not known'), isTrue);
    expect(screen.lines, containsAll(['Reopen as a draft', 'Set aside']));
    expect(screen.lines, isNot(contains('Back to draft')));
  });

  testWidgets('a what if says per company what is not in its sum', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioRecord', at: const {'record': '3'});

    expect(screen.lines, contains('What is not in this sum'));
    expect(screen.says('has only an amount and no plan by months'), isTrue);
    expect(screen.lines, contains('There is no plan by months, only an amount.'));
    expect(screen.lines, contains('All of it together, in AED'));
    expect(screen.lines, containsAll(['Harbour Dubai', 'Harbour Riyadh']));
    expect(
      screen.lines.where(
        (line) => line == 'Nothing chosen would be done here, so this company stays as it is.',
      ),
      hasLength(2),
    );
  });

  testWidgets(
    'a what if names a sum without a plan, an account that did not answer, and its ground',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.portfolioRecord',
        at: const {'record': '3'},
        answers: {
          '$_group/records/3': _answer('group-records-3', (answer) {
            final then = mapOf(answer['data'])['companies_then'] as List;
            final books = (((then[1] as Map)['cash_now'] as Map)['figure'] as Map)['parts'] as List;
            (books.last as Map)['metric'] = {
              'state': 'unavailable',
              'value': null,
              'reason': 'data_not_available',
              'detail': 'These books did not answer.',
              'detail_ar': 'لم تُجب هذه الدفاتر.',
            };
          }),
        },
      );

      expect(
        screen.lines.where((one) => one == 'Open in Oman through a distributor'),
        hasLength(2),
      );
      expect(screen.says('These books did not answer.'), isTrue);
      expect(screen.says('Worked out from the lines of the plan (quoted: 1'), isTrue);
    },
  );

  testWidgets('a figure of a what if that is not there says why, once for all it holds for', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioRecord',
      at: const {'record': '3'},
      answers: {
        '$_group/records/3': _answer('group-records-3', (answer) {
          final then = mapOf(answer['data'])['companies_then'] as List;
          final option = ((then[0] as Map)['options'] as List)[0] as Map;
          for (final key in const ['npv', 'payback']) {
            (option['figures'] as Map)[key] = {
              'state': 'unavailable',
              'value': null,
              'reason': 'data_not_available',
              'detail': 'Nobody gave a rate to discount with.',
              'detail_ar': 'لم يُعطَ معدل خصم.',
            };
          }
        }),
      },
    );

    expect(
      screen.lines.where((one) => one.endsWith(': Nobody gave a rate to discount with.')),
      hasLength(1),
    );
  });

  testWidgets('a sheet over several companies names them under its title', (tester) async {
    for (final (page, act) in const [
      ('strategy.portfolio', 'Download'),
      ('strategy.portfolioCapital', 'Lay in an order'),
    ]) {
      final screen = await _open(
        tester,
        page,
        permissions: const [
          ..._writes,
          'strategy.view_finance',
          'strategy.export',
          'reports.export',
        ],
      );
      final names = [
        for (final one in rowsOf(mapOf(centerAnswer('center-companies')['data'])['companies']))
          if (const [7, 9, 11, 12].contains(one['id'])) '${one['name']}',
      ];
      bool isOfAll(String line) => names.every(line.contains);
      final before = screen.lines.where(isOfAll).length;
      await screen.tap(act);

      expect(screen.lines.where(isOfAll), hasLength(before + 1), reason: page);
    }
  });

  testWidgets('a step names the record it is taken with', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioRecord', at: const {'record': '2'});
    final name = '${mapOf(centerAnswer('group-records-2')['data'])['name']}';
    final before = screen.lines.where((one) => one == name).length;
    await screen.tap('Set aside');

    expect(screen.lines.where((one) => one == name), hasLength(before + 1));
  });

  testWidgets('the companies of a record can be shown where its earlier state did not come', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioRecord',
      at: const {'record': '3'},
      answers: {
        '$_group/records/3/versions': (500, {'message': 'no'}),
      },
    );

    expect(screen.lines, contains('Show these companies'));
  });

  testWidgets('a worst that is no worse is said, and one state of all is named once', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCapital',
      answers: {
        '$_group/capital': _answer('group-capital', (answer) {
          for (final one in rowsOf(mapOf(answer['data'])['options'])) {
            one['state'] = 'draft';
            one['need_at_worst'] = one['need'];
          }
        }),
      },
    );

    expect(screen.says('If it goes worse: '), isTrue);
    expect(screen.lines.where((one) => one == 'Draft'), hasLength(1));
    expect(screen.lines, isNot(contains('Asked for and in draft')));
  });

  testWidgets('a what if says why an amount of it is not known, and which account it is', (
    tester,
  ) async {
    Json lacks(String why) => {
      'state': 'unavailable',
      'value': null,
      'reason': 'lacks',
      'detail': why,
    };
    final answer = _answer('group-records-3', (answer) {
      final data = mapOf(answer['data']);
      final all = rowsOf(data['companies_then']);
      final seven = all.firstWhere((row) => row['company_id'] == 7);
      final eleven = all.firstWhere((row) => row['company_id'] == 11);
      rowsOf(seven['options']).first['need'] = lacks('The plan has no first month.');
      rowsOf(eleven['together']).first['net_cash'] = lacks('One month has no sales.');
      mapOf(mapOf(seven['cash_now'])['figure'])['parts'] = [
        {
          'name': 'First account',
          'metric': {'state': 'ok', 'value': '400000.000', 'currency': 'KWD', 'decimals': 3},
        },
        {'name': 'Second account', 'metric': lacks('The second account was not read.')},
      ];
    });
    final screen = await _open(
      tester,
      'strategy.portfolioRecord',
      at: const {'record': '3'},
      answers: {'$_group/records/3': answer},
    );

    expect(screen.lines, contains('The plan has no first month.'));
    expect(screen.says('Cash left at the end: One month has no sales.'), isTrue);
    expect(screen.says('Second account: The second account was not read.'), isTrue);
  });

  testWidgets('a report names the part of a line that is not known', (tester) async {
    const why = 'One company has not closed the month.';
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        '$_group/reports': _answer('group-reports', (answer) {
          final data = mapOf(answer['data']);
          rowsOf(rowsOf(data['reports']).first['totals']).first['adjustments'] = {
            'state': 'unavailable',
            'value': null,
            'reason': 'lacks',
            'detail': why,
          };
        }),
      },
    );

    expect(screen.says('): $why'), isTrue);
    expect(screen.says('Assets ('), isTrue);
  });

  testWidgets('a use of capital whose need is not known says why beside its plan', (tester) async {
    const why = 'The plan has no first month.';
    final screen = await _open(
      tester,
      'strategy.capitalOption',
      at: const {'option': '1'},
      group: const [7],
      answers: {
        '/strategy/companies/7/capital-options/1': _answer('capital-options-1', (answer) {
          final data = mapOf(answer['data']);
          data['need'] = {'state': 'unavailable', 'value': null, 'reason': 'lacks', 'detail': why};
        }),
      },
    );

    expect(screen.lines, contains(why));
  });

  testWidgets('what two begin together asks why it goes on where the law is not settled', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioRecord',
      at: const {'record': '4'},
      answers: {
        'POST $_group/records/4/state': (
          422,
          {
            'message': 'The law between them is not settled.',
            'message_ar': 'القانون بينها غير محسوم.',
            'problems': ['law_is_not_settled'],
            'details': [
              {
                'code': 'law_is_not_settled',
                'en': 'The law between them is not settled.',
                'ar': 'القانون بينها غير محسوم.',
              },
            ],
          },
        ),
      },
    );
    expect(screen.lines, contains('What the law says between them'));
    await screen.tap('Note that it is agreed');
    expect(screen.says('It signs nothing and moves no money.'), isTrue);
    await screen.tap('Note that it is agreed');

    expect(_sent(screen).single.body, {'to': 'agreed', 'version': 2});
    expect(screen.lines, contains('The law between them is not settled.'));
  });

  testWidgets('a record with a company that is not in view is not here', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioRecord',
      at: const {'record': '4'},
      answers: {'$_group/records/4': 404},
    );

    expect(screen.lines, contains('This is not here'));
    expect(screen.asked.where((one) => one.path.endsWith('/versions')), isEmpty);
  });

  testWidgets('a link names the companies of a record before it opens', (tester) async {
    final screen = await _open(tester, 'strategy.portfolioRecord', at: const {'record': '4'});
    await screen.tap('Show these companies');

    expect(
      screen.asked.lastWhere((one) => one.path.endsWith('/overview')).query['entities'],
      '7,11',
    );
    expect(strategyPageAt('/strategy/portfolio/records/4')?.at, {'record': '4'});
  });

  testWidgets('what could not be read leaves its days, its figure and its months to choose', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        '$_group/performance': (Asked asked) => asked.query['from'] == null
            ? (500, const <String, dynamic>{})
            : centerAnswer('group-performance'),
        '$_group/ahead': (Asked asked) => asked.query['months'] == '6'
            ? centerAnswer('group-ahead')
            : (500, const <String, dynamic>{}),
      },
    );
    expect(screen.times('Try again'), 2);
    expect(screen.lines, containsAll(<String>['How they did', 'What they expect']));
    await screen.tap('3 months');
    await screen.tap('6 months');
    expect(screen.times('Try again'), 1);
    await screen.tap('12 months');
    await screen.tap('Last whole month');
    expect(screen.lines, isNot(contains('Try again')));
  });

  testWidgets('a part of the figures that did not come is called by its name', (tester) async {
    final screen = await _open(
      tester,
      'strategy.portfolioCompare',
      answers: {
        '$_group/regions': (Asked _) => (500, const <String, dynamic>{}),
        '$_group/reports': (Asked _) => (500, const <String, dynamic>{}),
      },
    );
    expect(screen.times('Try again'), 2);
    expect(screen.says('Where they sell'), isTrue);
    expect(screen.says('Added up, from finished reports'), isTrue);
    expect(screen.lines, contains('How they did'));
  });
}
