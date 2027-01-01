import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow, FoldRow;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _company = '/strategy/companies/1';
const _center = '/strategy/center/research';
const _pages = {'strategy.budget': 'open', 'strategy.sources': 'open'};
const _rights = ['strategy.view', 'strategy.view_sources', 'strategy.manage_research', 'ai.manage'];

Map<String, dynamic> _model(int id, String name, String share) => {
  'id': id,
  'name': name,
  'name_ar': name,
  'answers': 40,
  'quality': {'state': 'ok', 'share': share, 'of': 40},
  'measured_on': '2026-12-01',
};

final _advice = {
  'data': [
    {
      'profile': {'id': 3, 'name': 'Chat', 'name_ar': 'المحادثة'},
      'state': 'proposes',
      'now': _model(1, 'Model One', '72.5'),
      'proposed': _model(2, 'Model Two', '95.0'),
      'better_in': ['quality', 'cost'],
      'said': 'x',
      'said_ar': 'x',
    },
    {
      'profile': {'id': 4, 'name': 'Reports', 'name_ar': 'التقارير'},
      'state': 'cannot_say',
      'now': null,
      'proposed': null,
      'better_in': <String>[],
      'said': 'No model was measured on this work.',
      'said_ar': 'لم يُقَس أي نموذج على هذا العمل.',
    },
  ],
};

const _tooEarly = {
  'state': 'unavailable',
  'reason': 'too_early',
  'detail': 'Too few days have passed to say.',
  'detail_ar': 'لم تمض أيام كافية.',
};

/// The budget as the server sends it, with parts of it put in another state.
Map<String, dynamic> _budget([void Function(Map<String, dynamic> now)? change]) {
  final answer = jsonDecode(jsonEncode(centerAnswer('budget'))) as Map<String, dynamic>;
  change?.call(answer['data'] as Map<String, dynamic>);

  return answer;
}

Map<String, Object> _answers() => {
  '$_company/budget': _budget(),
  '/strategy/group/budget': centerAnswer('group-budget'),
  _center: centerAnswer('center-research'),
  '/ai/profiles/advice': _advice,
};

Future<LegalScreen> _open(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  List<String> permissions = _rights,
  List<int> group = const [],
  String locale = 'en',
  Size size = const Size(390, 12000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) {
    if (group.isNotEmpty) {
      filters.strategy
        ..remember(mapOf(strategyCompanies()['data']))
        ..chooseGroup(group);
    }

    return strategyModule('strategy.budget')!.opens(auth, filters, const {});
  },
  pages: _pages,
  permissions: [
    ...permissions,
    if (group.isNotEmpty) ...['strategy.view_portfolio', 'reports.view_combined'],
  ],
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

/// Opens every part that is folded, so that what it holds is read as well.
Future<void> _unfold(WidgetTester tester) async {
  // What opens holds others: they stand after it, and are come to in their turn.
  for (var part = 0; part < find.byType(FoldRow).evaluate().length; part++) {
    if (tester.widget<FoldRow>(find.byType(FoldRow).at(part)).isOpen) continue;
    final tile = find.descendant(
      of: find.byType(FoldRow).at(part),
      matching: find.byType(EntryRow),
    );
    await tester.ensureVisible(tile.first);
    await tester.tap(tile.first);
    await tester.pumpAndSettle();
  }
}

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

void main() {
  testWidgets('the page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final group in const [
      <int>[],
      [1, 2],
    ]) {
      final screen = await _open(
        tester,
        group: group,
        locale: 'ar',
        size: const Size(320, 24000),
        textScale: 1.6,
        brightness: Brightness.dark,
      );
      await _unfold(tester);
      expect(tester.takeException(), isNull);
      expect(screen.driftingFigures(), isEmpty);
      for (final line in screen.lines) {
        expect(line, isNot(matches(RegExp(r'strategy\.\w+\.|\bnull\b|\{\w+\}'))));
      }
    }
  });

  testWidgets('says what is left, what it cost and what is expected', (tester) async {
    final screen = await _open(tester);

    expect(screen.lines, contains('Left to spend this month'));
    expect(screen.says('Of 50.38 USD, with 11 days left in the month.'), isTrue);
    expect(screen.says('About 9.766 KWD at the rate of today.'), isTrue);
    expect(screen.lines, containsAll(['Pages read', '769 of 6,000']));

    await _unfold(tester);
    expect(screen.lines, contains('769 of 6,000'));
    expect(screen.says('2.4 GB of 15 GB'), isTrue);
    expect(screen.lines, contains('1,194'));
    expect(screen.says('At most: 60 in one run, 400 in a day, 6,000 in a month'), isTrue);
    expect(screen.lines, contains('Answered from copies kept'));
    expect(screen.lines, contains('1,840,200'));
    expect(screen.says('18.64 USD since 1 Jan 2027'), isTrue);
  });

  testWidgets('says that nothing is paid, and never nought, where no budget holds', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_company/budget': _budget((now) {
          mapOf(now['money']).addAll({
            'is_allowed': false,
            'limit': null,
            'left': null,
            'left_here': null,
            'spent_here': null,
            'spent': {'state': 'ok', 'value': '0.00', 'currency': 'USD', 'decimals': 2},
          });
          now['budgets'] = {
            'in_force': <dynamic>[],
            'waiting': <dynamic>[],
            'earlier': <dynamic>[],
          };
          for (final unit in now['units'] as List) {
            mapOf(unit)['expected'] = _tooEarly;
          }
          mapOf(((now['units'] as List).first as Map)['month']).addAll({'taken': 6000, 'left': 0});
        }),
      },
    );
    await _unfold(tester);

    expect(screen.lines, contains('Nothing is paid. Free sources only.'));
    expect(screen.lines, isNot(contains('Spent')));
    expect(screen.lines, isNot(contains('Cost by day, this month')));
    expect(screen.lines, contains('Too few days have passed to say.'));
    expect(screen.lines, contains('Left this month: 0'));
    expect(screen.says('No budget was approved.'), isTrue);
  });

  testWidgets('says what failed over the fold, and nothing where nothing did', (tester) async {
    final failed = await _open(
      tester,
      answers: {'$_company/budget': _budget((now) => mapOf(now['told'])['failures'] = 2)},
    );
    expect(failed.says('Failures: 2'), isTrue);

    final none = await _open(
      tester,
      answers: {'$_company/budget': _budget((now) => mapOf(now['told'])['failures'] = 0)},
    );
    expect(none.says('Failures: 0'), isFalse);
  });

  testWidgets('says by which method the others are expected where one is too young', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      answers: {
        '$_company/budget': _budget((now) {
          ((now['units'] as List).first as Map)['expected'] = _tooEarly;
        }),
      },
    );
    await _unfold(tester);

    expect(
      screen.says(
        'What was used so far, and for the 11 days left the average of the last 19 days.',
      ),
      isTrue,
    );
    expect(screen.says('Too few days have passed to say.'), isFalse);
  });

  testWidgets('says which money it cannot be shown in', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_company/budget': _budget(
          (now) => mapOf(now['money'])['left_here'] = {
            'state': 'unavailable',
            'value': null,
            'currency': 'KWD',
          },
        ),
      },
    );

    expect(screen.says('No exchange rate to KWD is on record'), isTrue);
  });

  testWidgets('a budget that waits is approved as it was read', (tester) async {
    final screen = await _open(tester, answers: {'POST $_company/budgets/5/approve': _budget()});
    expect(screen.says('More watchlists for the new season'), isTrue);

    await screen.tap('Approve');
    expect(find.text('Approve this budget?'), findsOneWidget);
    await screen.enter('Note', 'For this season');
    await tester.tap(find.text('Approve').last);
    await screen.settle();

    final sent = _sent(screen).single;
    expect(sent.path, '$_company/budgets/5/approve');
    expect((sent.body! as Map)['note'], 'For this season');
    expect('${(sent.body! as Map)['digest']}', hasLength(64));
  });

  testWidgets('a budget somebody else answered says so, and the page is read again', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      answers: {
        'POST $_company/budgets/5/refuse': (
          422,
          {
            'message': 'Refused',
            'problems': ['not_waiting'],
            'details': [
              {'en': 'This request was answered already.', 'ar': 'تم الرد على هذا الطلب.'},
            ],
          },
        ),
      },
    );
    int reads() => screen.asked.where((one) => one.path == '$_company/budget').length;
    final before = reads();
    await screen.tap('Refuse');
    await tester.tap(find.text('Refuse').last);
    await screen.settle();

    expect(screen.lines, contains('This request was answered already.'));
    expect(reads(), before + 1);
  });

  testWidgets('offers no act to somebody who may only read', (tester) async {
    final screen = await _open(
      tester,
      permissions: const ['strategy.view', 'strategy.view_sources'],
      answers: {
        '$_company/budget': _budget((now) {
          now['may'] = {'manage': false, 'at_once': false, 'administer': false};
          final waiting = ((now['budgets'] as Map)['waiting'] as List).first as Map;
          mapOf(waiting['approval']).addAll({'may_answer': false, 'may_take_back': false});
        }),
        _center: {
          'data': {
            ...(centerAnswer('center-research')['data'] as Map),
            'ceilings': <dynamic>[],
            'may': {'administer': false, 'set_ceilings': false, 'reach_all': false},
          },
        },
      },
    );

    expect(screen.lines, contains('Waits for an answer'));
    for (final act in const [
      'Approve',
      'Refuse',
      'End this budget',
      'Pause research',
      'Let it go on',
      'Common ceilings',
      'Limits of free reading, for every company',
      'Which model is asked first',
    ]) {
      expect(screen.lines, isNot(contains(act)), reason: act);
    }
    expect(screen.asked.map((one) => one.path), isNot(contains('/ai/profiles/advice')));
  });

  testWidgets('research is paused with its reason, and goes on with one press', (tester) async {
    final screen = await _open(
      tester,
      answers: {'PUT $_company/research-pause': _budget(), 'PUT $_center/pause': _budget()},
    );
    expect(screen.says('The budget for Watchlists is used up.'), isTrue);
    await screen.tap('Let it go on');
    expect(_sent(screen).single.body, {'what': null});

    await screen.tap('Pause for every company');
    await screen.enter('Why', 'The office is closed');
    await screen.tap('Pause research');
    expect(_sent(screen).last.path, '$_center/pause');
    expect(_sent(screen).last.body, {'what': 'research', 'because': 'The office is closed'});
  });

  testWidgets('several companies stand beside one another and are never added up', (tester) async {
    final screen = await _open(tester, group: const [1, 2]);

    expect(screen.lines, contains('Quiet Studio'));
    expect(screen.lines, contains('A budget waits'));
    await _unfold(tester);
    expect(screen.says('Free only, Pages this month: 12 of 6,000'), isTrue);
    expect(screen.lines, isNot(contains('Left to spend this month')));
  });

  testWidgets('a proposed model is asked first once somebody accepts it', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        'POST /ai/profiles/3/advice': {'data': <String, dynamic>{}},
      },
    );
    await _unfold(tester);
    expect(screen.says('95.0% right in 40 answers'), isTrue);
    expect(screen.lines, contains('No model was measured on this work.'));

    await screen.tap('Ask it first');
    expect(_sent(screen), isEmpty);
    await tester.tap(find.text('Ask it first').last);
    await screen.settle();
    expect(_sent(screen).single.body, {'model_id': 2});
  });

  testWidgets('work no model was measured on is named once under its reason', (tester) async {
    Map<String, dynamic> untold(int id, String purpose) => {
      'profile': {'id': id, 'name': 'One model', 'name_ar': 'نموذج واحد', 'purpose': purpose},
      'state': 'cannot_say',
      'now': null,
      'proposed': null,
      'better_in': <String>[],
      'said': 'No model was measured on this work.',
      'said_ar': 'لم يُقَس أي نموذج على هذا العمل.',
    };
    final screen = await _open(
      tester,
      answers: {
        '/ai/profiles/advice': {
          'data': [untold(1, 'chat'), untold(2, 'report')],
        },
      },
    );

    // Profiles of one name are told apart by what they are for, without opening anything.
    expect(screen.says('Conversation and Reports'), isTrue);
    expect(
      screen.lines.where((line) => line.contains('No model was measured on this work.')),
      hasLength(1),
    );
  });

  testWidgets('what does not answer says so in its place', (tester) async {
    final screen = await _open(tester, answers: {_center: 500});

    expect(screen.lines, contains('Left to spend this month'));
    expect(
      find.byType(FilledButton).evaluate().length + find.byType(OutlinedButton).evaluate().length,
      isPositive,
    );
    expect(screen.lines, isNot(contains('Common ceilings')));
  });
}
