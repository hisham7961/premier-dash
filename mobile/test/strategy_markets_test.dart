import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Balance, ChoiceRow, Finger, ScopePick;
import 'package:premier_dashboard/ui/screens/legal/form_asks.dart' show PickSheet;
import 'package:premier_dashboard/ui/screens/strategy/markets/expansion_drawn.dart' show PartsLead;
import 'package:premier_dashboard/ui/screens/strategy/markets/gaps_drawn.dart'
    show FirstGap, GapRow;
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart' show WayThreads;
import 'package:premier_dashboard/ui/screens/strategy/parts/project.dart' show amountSaid;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';

/// Every page of the piece, and those of others it leads to.
const _pages = {
  'strategy.expansion': 'open',
  'strategy.entry': 'open',
  'strategy.markets': 'open',
  'strategy.market': 'open',
  'strategy.gaps': 'open',
  'strategy.partners': 'open',
  'strategy.partner': 'open',
  'strategy.knowledge': 'open',
};

const _all = [
  'strategy.view',
  'strategy.manage_watchlists',
  'strategy.evaluate_sources',
  'strategy.prepare',
];

/// The answers of the server to every page of the piece.
Map<String, Object> _answers() => {
  '$_at/markets/choices': centerAnswer('markets-choices'),
  '$_at/markets': centerAnswer('markets'),
  '$_at/markets/3': centerAnswer('markets-one'),
  '$_at/markets/3/series': centerAnswer('markets-one-series'),
  '$_at/markets/3/facts': centerAnswer('markets-one-facts'),
  '$_at/markets/3/offers': centerAnswer('markets-one-offers'),
  '$_at/markets/3/stock': centerAnswer('markets-one-stock'),
  '$_at/market-comparison': centerAnswer('market-comparison'),
  '$_at/market-entries': centerAnswer('market-entries'),
  '$_at/market-entries/1': centerAnswer('market-entries-one'),
  '$_at/market-entries/1/versions/1': centerAnswer('market-entries-one-versions-one'),
  '$_at/market-gaps': centerAnswer('market-gaps'),
  '$_at/market-gaps/1': centerAnswer('market-gaps-one'),
  '$_at/market-papers': centerAnswer('market-papers'),
  '$_at/partners': centerAnswer('partners'),
  '$_at/partners/2': centerAnswer('partners-one'),
  '$_at/papers': centerAnswer('papers'),
};

Map<String, dynamic> _changed(String name, Map<String, Object?> over) {
  final answer = centerAnswer(name);
  (answer['data'] as Map).addAll(over);

  return answer;
}

Map _data(String name) => centerAnswer(name)['data'] as Map;

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _all,
  String locale = 'en',
  Size size = const Size(390, 9000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  answers: {..._answers(), ...answers},
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

const _everyPage = <(String, Map<String, String>)>[
  ('strategy.markets', {}),
  ('strategy.market', {'market': '3'}),
  ('strategy.expansion', {}),
  ('strategy.entry', {'entry': '1'}),
  ('strategy.entry', {'entry': '1', 'version': '1'}),
  ('strategy.gaps', {}),
  ('strategy.gaps', {'gap': '1'}),
  ('strategy.partners', {}),
  ('strategy.partner', {'party': '2'}),
];

/// A sentence of the pages of markets.
String _said(String key) =>
    Strings(const Locale('en'))('strategy.markets.$key').replaceAll('\u00A0', ' ');

/// The first offer of the market: what is known of it opens under its name.
String _offer(String locale) {
  final offer = ((centerAnswer('markets-one-offers')['data'] as List).first as Map)['offer'] as Map;

  return '${locale == 'ar' ? offer['name_ar'] ?? offer['name'] : offer['name']}';
}

void main() {
  group('every page', () {
    testWidgets('reads from right to left, narrow, with large text and in the dark', (
      tester,
    ) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(
          tester,
          page,
          at: at,
          locale: 'ar',
          size: const Size(320, 24000),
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

    testWidgets('offers nothing to somebody who may only read', (tester) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(tester, page, at: at, permissions: const ['strategy.view']);
        for (final act in const [
          'Actions',
          'Follow',
          'Leave out',
          'Set aside',
          'Write something down',
          'Give out as a task',
          'Add a gap',
          'Confirm',
          'Answer',
          'on the web.',
        ]) {
          expect(
            screen.lines.where((line) => line == act || line.endsWith(' $act')),
            isEmpty,
            reason: '$page $at',
          );
        }
      }
    });

    testWidgets('withheld by the server, it says that and shows nothing of it', (tester) async {
      for (final (page, path) in const [
        ('strategy.markets', 'markets'),
        ('strategy.gaps', 'market-gaps'),
        ('strategy.partners', 'partners'),
      ]) {
        final screen = await _open(tester, page, answers: {'$_at/$path': 403});
        expect(screen.says('No '), isFalse, reason: page);
        expect(screen.says('Nothing'), isFalse, reason: page);
      }
      final screen = await _open(
        tester,
        'strategy.market',
        at: const {'market': '3'},
        answers: {'$_at/markets/3': 404},
      );
      expect(screen.says('Oman'), isFalse);
    });
  });

  group('the markets', () {
    testWidgets('stand under what they are, and a suggestion says why', (tester) async {
      final screen = await _open(tester, 'strategy.markets');

      expect(screen.lines, contains('5 markets'));
      expect(screen.lines, contains('22 entries, 4 gaps'));
      // Nobody wrote anything down for Qatar, and that is said of a suggestion with its gaps.
      expect(screen.lines, contains(endsWith('Nothing yet, 0 gaps')));
      // Nobody wrote anything down for Muscat, and that is no count of nought.
      expect(screen.lines, contains('Followed, nothing known yet'));
      expect(screen.lines, contains('Muscat'));
      expect(screen.says('0 entries'), isFalse);
      expect(
        screen.lines,
        contains('It belongs to Gulf region like Oman, where the company is or wants to be.'),
      );
      expect(screen.says('Official statistics are not read now.'), isTrue);
      expect(screen.lines, isNot(contains('Japan')));
      expect(screen.lines, isNot(contains('Türkiye')));
      await screen.tap('1 market set aside');
      expect(screen.lines, contains('Türkiye'));
    });

    testWidgets('are counted only once all of them are here', (tester) async {
      final answer = centerAnswer('markets');
      (answer['meta'] as Map).addAll(<String, Object?>{'total': 30, 'pages': 2});
      final screen = await _open(
        tester,
        'strategy.markets',
        answers: {
          '$_at/markets': (Asked asked) => '${asked.query['page'] ?? 1}' == '1'
              ? answer
              : <String, dynamic>{'data': <dynamic>[], 'meta': answer['meta']},
        },
      );
      expect(screen.lines, contains('Gulf region'));
      expect(screen.lines, isNot(contains('5 markets')));
      expect(screen.lines, contains('Set aside'));
    });

    testWidgets('say that something of them is withheld', (tester) async {
      final answer = centerAnswer('markets');
      (answer['meta'] as Map)['withheld'] = true;
      final screen = await _open(tester, 'strategy.markets', answers: {'$_at/markets': answer});
      expect(screen.lines, contains('Part of this is not open to you.'));
    });

    testWidgets('are asked for as the link says, and for the page after', (tester) async {
      final screen = await _open(tester, 'strategy.markets', at: const {'relation': 'planned'});
      expect(
        screen.asked.firstWhere((one) => one.path == '$_at/markets').query,
        containsPair('relation', 'planned'),
      );
    });

    testWidgets('are narrowed by region and by words as an address of the web says', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.markets',
        at: const {'region': '4BC5C1A1', 'words': 'gulf', 'offer': 'offer:gone'},
      );
      expect(
        screen.asked.lastWhere((one) => one.path == '$_at/markets').query,
        allOf(
          containsPair('region', '4BC5C1A1'),
          containsPair('words', 'gulf'),
          containsPair('offer', 'offer:gone'),
        ),
      );
      expect(screen.asked.where((one) => one.path == '$_at/markets'), hasLength(1));
      // What it is narrowed by stands over the list, the region by its name once an answer gives it.
      expect(screen.narrowedTo('Region'), 'Gulf region');
      expect(screen.narrowedTo('Our offer'), 'An offer the profile no longer has');
    });

    testWidgets('are followed with one press, and set aside with a reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.markets',
        answers: {
          for (final market in rowsOfState('suggested'))
            'POST $_at/markets/$market/decision': const {'data': <String, dynamic>{}},
        },
      );
      final [first, ...] = rowsOfState('suggested');
      await tester.tap(find.text('Follow').first);
      await screen.settle();
      expect(_sent(screen).single.path, '$_at/markets/$first/decision');
      expect(_sent(screen).single.body, {'decision': 'followed'});

      await tester.tap(find.text('Set aside').first);
      await screen.settle();
      await tester.tap(find.text('Set aside').last);
      await screen.settle();
      expect(_sent(screen), hasLength(1), reason: 'no reason, no decision');
      await screen.enter('Reason', 'Too far');
      await tester.tap(find.text('Set aside').last);
      await screen.settle();
      expect(_sent(screen).last.body, {'decision': 'set_aside', 'because': 'Too far'});
    });
  });

  group('a market', () {
    const at = {'market': '3'};

    testWidgets('shows both of two sources that disagree', (tester) async {
      final screen = await _open(tester, 'strategy.market', at: at);
      expect(screen.lines, containsAll(['7.2%', '9%']));
      // Said once, over the two of them.
      expect(screen.times('Two sources disagree'), 1);
      expect(screen.lines, contains('4,470,000 in 2021, 4,720,000 in 2025.'));
      // Our price is in another currency and there is no rate, so it stands in its own.
      expect(screen.lines, contains('6.000 KWD'));
      expect(screen.lines, contains('Two hundred jars a week'));
    });

    testWidgets('has the years ahead written out, each with its range or that there is none', (
      tester,
    ) async {
      final plain = await _open(tester, 'strategy.market', at: at);
      await plain.tap('Years that were measured');
      expect(plain.times('4,720,000'), greaterThanOrEqualTo(3));
      expect(plain.lines, containsAll(['2026', '2027', '2028']));
      expect(plain.lines, contains('No range can be given for these years.'));

      final answer = centerAnswer('markets-one-series');
      final outlook = ((answer['data'] as Map)['lines'] as List).first['outlook'] as Map;
      (outlook['points'] as List).last.addAll({
        'value': '4810000',
        'lower': '4650000',
        'upper': '4990000',
      });
      final ranged = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {'$_at/markets/3/series': answer},
      );
      expect(ranged.lines, contains('4,810,000'));
      expect(ranged.lines, contains('4,650,000 to 4,990,000'));
      expect(ranged.lines, isNot(contains('No range can be given for these years.')));
    });

    testWidgets('narrows what was heard there by the topic in the address', (tester) async {
      final screen = await _open(
        tester,
        'strategy.market',
        at: const {...at, 'said.topic': 'demand'},
      );
      expect(
        screen.asked.lastWhere((one) => one.path.endsWith('/facts')).query,
        containsPair('topic', 'demand'),
      );
    });

    testWidgets('of which nothing is known says that, with no number', (tester) async {
      final screen = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {
          '$_at/markets/3': _changed('markets-one', {
            'numbers': <dynamic>[],
            'entries': <dynamic>[],
            'has_to_hold': <dynamic>[],
            'withheld': true,
          }),
          '$_at/markets/3/facts': const {
            'data': <dynamic>[],
            'meta': {'total': 0, 'page': 1, 'pages': 1, 'withheld': false},
          },
        },
      );
      expect(screen.lines, contains('Part of this is not open to you.'));
      expect(screen.asked.where((one) => one.path.endsWith('/series')), isEmpty);
      expect(screen.lines.where((line) => line.startsWith('0')), isEmpty);
    });

    testWidgets('says what a number rests on', (tester) async {
      // The one two sources disagree on is read first.
      final fact =
          (_data('markets-one')['numbers'] as List).cast<Map>().firstWhere(
                (number) => number['sources_disagree'] == true,
              )['facts']
              as List;
      final id = (fact.first as Map)['id'];
      final screen = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {
          '$_at/markets/3/facts/$id/evidence': centerAnswer('markets-one-facts-one-evidence'),
        },
      );
      await tester.tap(find.text('What it rests on').first);
      await screen.settle();
      expect(screen.asked.last.path, '$_at/markets/3/facts/$id/evidence');
    });

    testWidgets('shows a number chosen far down where it is read, in the window', (tester) async {
      final screen = await _open(
        tester,
        'strategy.market',
        at: const {'market': '3'},
        size: const Size(390, 700),
      );
      expect(screen.says('of each kind'), isTrue, reason: 'which of its numbers stand here');
      final cost = find.text('Cost of going in');
      await tester.scrollUntilVisible(cost, 200, scrollable: find.byType(Scrollable).first);
      await screen.settle();
      await tester.tap(cost);
      await screen.settle();
      final at = tester.getRect(find.text('Cost of going in'));
      expect(at.top, inInclusiveRange(0, 699));
      expect(
        at.top,
        lessThan(tester.getRect(find.text('Population')).top),
        reason: 'it stands over the numbers it was chosen from',
      );
    });

    testWidgets('takes down what somebody said, with who it was', (tester) async {
      final screen = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {
          'POST $_at/markets/3/facts': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Write something down');
      await screen.enter('In words', 'Nobody delivers on Fridays');
      expect(find.text('Source'), findsNothing);
      await tester.tap(find.text('How it is known').last);
      await screen.settle();
      await tester.tap(find.text('Quoted').last);
      await screen.settle();
      await screen.enter('Source', 'Shop owner');
      await screen.tap('Add');
      final body = _sent(screen).single.body! as Map;
      expect(body, containsPair('basis', 'quoted'));
      expect(body, containsPair('source_name', 'Shop owner'));
      expect(body, containsPair('text', 'Nobody delivers on Fridays'));
      expect(body, isNot(contains('evidence_id')));
    });

    testWidgets('has the warehouse behind an offer looked up only once somebody asks', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.market', at: at);
      Iterable<Asked> looked() => screen.asked.where((one) => one.path == '$_at/markets/3/stock');
      expect(looked(), isEmpty);
      await screen.tap(_offer('en'));
      expect(looked(), isEmpty);
      final offers = screen.lines.where((line) => line == 'Look into the warehouse').length;
      expect(offers, greaterThan(0));

      await screen.tap('Look into the warehouse');
      expect(looked(), hasLength(1));
      expect(looked().single.query.keys, contains('offers[]'));
      expect(screen.says('350'), isTrue);
      expect(screen.says('430'), isTrue);
      expect(screen.says('Used up on 31 Jul 2027'), isTrue);
      // What nobody read is told with its reason, and is no nought.
      expect(
        screen.says('The purchase orders of this company have not been read from Odoo yet.'),
        isTrue,
      );
      expect(screen.lines, contains('What this supposes'));
      expect(screen.says('Stock: read from Odoo on'), isTrue);
      expect(screen.says('Purchase orders: read from Odoo on'), isFalse);

      await screen.tap('Look into the warehouse');
      expect(screen.says('Used up on 31 Jul 2027'), isFalse);
    });

    testWidgets(
      'tells what is old since one time in one line, and what was due before it as such',
      (tester) async {
        final stock = centerAnswer('markets-one-stock');
        final book = ((stock['data'] as List).single as Map)['books'] as List;
        for (final source in ((book.single as Map)['sources'] as List).cast<Map>()) {
          source['read_at'] = '2027-06-14T08:00:00+00:00';
          source['is_old'] = true;
        }
        (((book.single as Map)['products'] as List).first as Map)['next_arrives_on'] = '2027-05-02';
        final offers = centerAnswer('markets-one-offers');
        final ours = (((offers['data'] as List).first as Map)['ours'] as Map);
        final prices = (((offers['data'] as List).first as Map)['prices'] as Map);
        ours['there'] = '9.784968';
        prices['currency'] = 'OMR';
        final screen = await _open(
          tester,
          'strategy.market',
          at: const {'market': '3'},
          answers: {'$_at/markets/3/stock': stock, '$_at/markets/3/offers': offers},
        );
        expect(screen.says('9.785 OMR'), isTrue);
        await screen.tap(_offer('en'));
        await screen.tap('Look into the warehouse');
        expect(screen.times(': last read on'), 1);
        expect(screen.says('Was due on 2 May 2027'), isTrue);
        expect(screen.says('Next due on'), isFalse);
      },
    );

    testWidgets('names the day of an old reading, and how much of an offer was looked at', (
      tester,
    ) async {
      final stock = centerAnswer('markets-one-stock');
      final one = (stock['data'] as List).single as Map;
      one['in_all'] = 40;
      (((one['books'] as List).single as Map)['sources'] as List).cast<Map>().first['is_old'] =
          true;
      final screen = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {'$_at/markets/3/stock': stock},
        locale: 'ar',
      );
      await screen.tap(_offer('ar'));
      await screen.tap('عرض ما في المستودع');
      expect(screen.says('نُظر في 1 من منتجات هذا العرض البالغة 40.'), isTrue);
      expect(screen.says('المخزون: لم تُحدَّث منذ'), isTrue);
    });

    testWidgets('answered after the company changed is left out', (tester) async {
      final late = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.market',
        at: at,
        answers: {
          '$_at/markets/3': (Asked _) => late.future,
          '/strategy/companies/2/markets/choices': centerAnswer('markets-choices'),
          '/strategy/companies/2/markets/3': 404,
        },
      );
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      late.complete(centerAnswer('markets-one'));
      await screen.settle();
      expect(screen.says('Muscat'), isFalse);
      expect(screen.says('National statistics office'), isFalse);
    });
  });

  group('the comparison', () {
    test(
      'an amount worked out at a rate has the places of its currency, a written one its own',
      () {
        final strings = Strings(const Locale('en'));
        String? said(String amount, {bool isWorkedOut = false}) =>
            amountSaid(strings, amount, 'KWD', isWorkedOut: isWorkedOut);

        expect(said('33505473.421844', isWorkedOut: true), contains('33,505,473.422 KWD'));
        expect(said('0.000421', isWorkedOut: true), contains('0.000421 KWD'));
        expect(said('0.421844'), contains('0.421844 KWD'));
        expect(said('4200000.000000'), contains('4,200,000.000 KWD'));
      },
    );

    testWidgets('gives no score to what is too little known, and says why', (tester) async {
      final screen = await _open(
        tester,
        'strategy.expansion',
        permissions: const ['strategy.view'],
      );
      expect(screen.lines, contains('63.6 of 100'));
      // Those nothing is known of stand behind one line that names them.
      await screen.tap('Nothing that counts is known yet of:');
      expect(screen.times('Too little known'), 5);
      expect(screen.says('law: not looked into'), isTrue);
      expect(screen.says('0 of 100'), isFalse);
      expect(
        screen.lines,
        contains(
          'No number is written down yet for Salons that buy for their clients, Muscat and Qatar.',
        ),
      );
      expect(screen.says('In front: Kuwait, 63.6 of 100.'), isTrue);
      await tester.tap(
        find.descendant(of: find.byType(PartsLead), matching: find.textContaining('Kuwait')).first,
      );
      await screen.settle();
      expect(screen.says('Why Kuwait stands where it does'), isTrue);
    });

    testWidgets('and the papers beneath are each narrowed by what the address says of them', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.expansion',
        at: const {'region': 'elsewhere', 'papers.state': 'ready'},
      );
      Map<String, dynamic> asked(String path) =>
          screen.asked.lastWhere((one) => one.path == '$_at/$path').query;
      expect(asked('market-comparison'), containsPair('region', 'elsewhere'));
      expect(asked('market-entries'), containsPair('state', 'ready'));
      expect(screen.lines, contains('Region: as in the link'));
    });

    testWidgets('and what a paper comes to is called an estimate beside its name', (tester) async {
      final screen = await _open(tester, 'strategy.expansion');
      expect(screen.says('Net cash, estimate'), isTrue);
      final lowest = screen.lines.where((one) => one.contains('Lowest cash: '));
      expect(lowest, isNotEmpty);
      expect(lowest, everyElement(contains(', estimate')));
    });

    testWidgets('has nothing to narrow before the first market and the first paper', (
      tester,
    ) async {
      final answer = centerAnswer('market-comparison');
      final screen = await _open(
        tester,
        'strategy.expansion',
        answers: {
          '$_at/market-comparison': {
            ...answer,
            'data': {
              ...answer['data'] as Map<String, dynamic>,
              'markets': <Object>[],
              'order': <Object>[],
            },
          },
          '$_at/market-entries': const {
            'data': <Object>[],
            'meta': {'total': 0, 'page': 1, 'pages': 1},
          },
        },
      );
      expect(screen.lines, isNot(contains('Filters')));
      expect(screen.lines, isNot(contains('State')));
    });

    testWidgets('of chosen markets asks for these alone', (tester) async {
      final screen = await _open(tester, 'strategy.expansion', at: const {'among': '1,3'});
      final asked = screen.asked.lastWhere((one) => one.path == '$_at/market-comparison');
      expect(asked.url.queryParametersAll['markets[]'], ['1', '3']);
      expect(asked.query.keys, isNot(contains('among')));
      expect(screen.lines, contains('Show all'));
    });
  });

  group('a paper on going in', () {
    const at = {'entry': '1'};

    testWidgets('says first what holds it back, and is not ready while it does', (tester) async {
      final screen = await _open(tester, 'strategy.entry', at: at);
      final lines = screen.lines.toList();
      expect(lines.indexOf('Has to be settled first'), lessThan(lines.indexOf('What it comes to')));
      expect(lines, isNot(contains('Make it ready')));
      expect(lines, contains('Not settled yet: Customs.'));
      // A figure that is not known says why, and is no nought.
      expect(lines, contains('The money does not come back within the months of this plan.'));
    });

    testWidgets('says that its money is lowest at the start, where no month is named', (
      tester,
    ) async {
      final answer = centerAnswer('market-entries-one');
      final base = answer['data']['newest']['figures']['cases']['base'] as Map;
      final start = (base['months'] as List).first as Map;
      expect(start['month'], isNull);
      (base['figures'] as Map)['lowest_cash'] = {
        'value': start['cash_so_far'],
        'state': 'estimated',
        'currency': 'KWD',
        'meta': {'month': null, 'number': 0},
      };
      final screen = await _open(
        tester,
        'strategy.entry',
        at: at,
        answers: {'$_at/market-entries/1': answer},
      );
      expect(screen.lines, contains('Lowest cash, at the start'));
    });

    testWidgets('names the case that has no figure, and why its lowest cash is not known', (
      tester,
    ) async {
      const why = 'Nothing is written for the first month.';
      final answer = centerAnswer('market-entries-one');
      final cases = answer['data']['newest']['figures']['cases'] as Map;
      const other = 'Two lines have no month.';
      final figures = (cases['base'] as Map)['figures'] as Map;
      figures['payback_months'] = {
        'value': null,
        'state': 'unavailable',
        'reason': 'lacks',
        'detail': other,
      };
      figures['lowest_cash'] = {
        'value': null,
        'state': 'unavailable',
        'reason': 'lacks',
        'detail': why,
      };
      final screen = await _open(
        tester,
        'strategy.entry',
        at: at,
        answers: {'$_at/market-entries/1': answer},
      );
      expect(screen.says('Lowest cash: $why'), isTrue);
      expect(
        screen.lines,
        contains(why),
        reason: 'the one case without it is told over the reason',
      );
      // Two cases that lack the same figure for two reasons are told apart.
      expect(screen.says('As planned: $other'), isTrue);
      expect(screen.says('If it goes worse: The money does not come back'), isTrue);
    });

    testWidgets('that was set aside still says all that stood in its way', (tester) async {
      final answer = centerAnswer('market-entries-one');
      final data = answer['data'] as Map<String, dynamic>;
      data['state'] = {
        'value': 'set_aside',
        'label': {'key': 'x', 'text': 'Set aside', 'text_ar': 'مستبعدة'},
      };
      final screen = await _open(
        tester,
        'strategy.entry',
        at: at,
        answers: {'$_at/market-entries/1': answer},
      );
      expect(screen.lines, contains('What holds it back'));
      if (find.textContaining('Show all').evaluate().isNotEmpty) await screen.tap('Show all');
      for (final one in (data['holds_back'] as List).cast<Map<String, dynamic>>()) {
        expect(screen.says('${(one['said'] as Map)['text']}'), isTrue);
      }
    });

    for (final cash in ['-1500000', '-15000', '0', '3', '1500000']) {
      testWidgets('draws a handful of lines when its cash goes from -1500000 to $cash', (
        tester,
      ) async {
        final answer = centerAnswer('market-entries-one');
        final months = answer['data']['newest']['figures']['cases']['base']['months'] as List;
        for (final month in months) {
          (month as Map)['cash_so_far'] = cash;
        }
        // The first with a month of its own, since what is spent at the start is not drawn.
        (months.firstWhere((month) => month['month'] != null) as Map)['cash_so_far'] = '-1500000';
        await _open(tester, 'strategy.entry', at: at, answers: {'$_at/market-entries/1': answer});
        final drawn = tester.widget<CustomPaint>(
          find.descendant(of: find.byType(Finger).first, matching: find.byType(CustomPaint)).first,
        );
        final size = tester.getSize(find.byWidget(drawn));
        final canvas = TestRecordingCanvas();
        drawn.painter!.paint(canvas, size);
        final lines = [
          for (final one in canvas.invocations.map((one) => one.invocation))
            if (one.memberName == #drawRect)
              if (one.positionalArguments.first case final Rect box when box.width == size.width)
                box.top,
        ];
        expect(lines, hasLength(inInclusiveRange(2, 5)));
        expect(lines, everyElement(inInclusiveRange(0, size.height)));
      });
    }

    testWidgets('names the cash of its months as estimates, wherever it is read', (tester) async {
      await _open(tester, 'strategy.entry', at: at);
      final said = [
        for (final one in tester.widgetList<Semantics>(find.byType(Semantics)))
          if (one.properties.label case final words?)
            words.replaceAll(RegExp('[\u2066-\u2069]'), ''),
      ];
      expect(said, contains('24 estimated periods'));
      expect(said.where((words) => words.contains('measured')), isEmpty);
      expect(
        tester.widget<Balance>(find.byType(Balance).first).days.every((month) => month.isEstimate),
        isTrue,
        reason: 'every month carries the mark of an estimate',
      );

      // And it is drawn as one: the line over a month is made of dashes, and none runs through as if measured.
      final drawn = find
          .descendant(of: find.byType(Finger).first, matching: find.byType(CustomPaint))
          .first;
      final canvas = TestRecordingCanvas();
      tester.widget<CustomPaint>(drawn).painter!.paint(canvas, tester.getSize(drawn));
      final level = [
        for (final one in canvas.invocations.map((one) => one.invocation))
          if (one.memberName == #drawLine)
            if (one.positionalArguments case [final Offset from, final Offset to, final Paint ink]
                when from.dy == to.dy && ink.strokeWidth > 2)
              to.dx - from.dx,
      ];
      expect(level, isNotEmpty);
      expect(level, everyElement(lessThanOrEqualTo(4.001)));
    });

    testWidgets('is made ready as the version that was read, once', (tester) async {
      final answer = Completer<Object>();
      final ready = centerAnswer('market-entries-one');
      (ready['data'] as Map)['holds_back'] = [
        for (final one in (ready['data'] as Map)['holds_back'] as List)
          if ((one as Map)['is_in_the_way'] != true) one,
      ];
      final screen = await _open(
        tester,
        'strategy.entry',
        at: at,
        answers: {
          '$_at/market-entries/1': ready,
          'POST $_at/market-entries/1/decision': (Asked _) => answer.future,
        },
      );
      const act = 'Make it ready';
      await screen.tap(act);
      await tester.tap(find.text(act).last);
      await tester.pump();
      await tester.tap(find.text(act).last, warnIfMissed: false);
      await screen.settle();
      expect(_sent(screen), hasLength(1));
      expect(_sent(screen).single.body, {'decision': 'ready', 'on_version': 2});

      answer.complete((
        409,
        {
          'message': 'Refused',
          'problems': ['strategy_entry_moved'],
          'details': [
            {'en': 'There is a newer version.', 'ar': 'توجد نسخة أحدث.'},
          ],
        },
      ));
      final before = screen.asked.length;
      await screen.settle();
      expect(screen.lines, contains('There is a newer version.'));
      expect(screen.asked.skip(before).map((one) => one.path), contains('$_at/market-entries/1'));
    });

    testWidgets('of an earlier version decides nothing', (tester) async {
      final screen = await _open(
        tester,
        'strategy.entry',
        at: const {'entry': '1', 'version': '1'},
      );
      expect(screen.lines, contains('Version 1'));
      expect(screen.lines, isNot(contains('Set aside')));
      expect(screen.lines, isNot(contains('Give out as a task')));
    });

    testWidgets('gives an open point out as a task', (tester) async {
      final screen = await _open(
        tester,
        'strategy.entry',
        at: at,
        answers: {
          'POST $_at/market-entries/1/tasks': const {'data': <String, dynamic>{}},
        },
      );
      await tester.tap(find.text('Give out as a task').first);
      await screen.settle();
      await tester.tap(find.text('Open the task').last);
      await screen.settle();
      expect(_sent(screen).single.body, containsPair('ask', 'customs'));
    });
  });

  group('the gaps', () {
    testWidgets('say what speaks against one as well', (tester) async {
      final screen = await _open(tester, 'strategy.gaps', at: const {'of': '3'});
      expect(screen.asked.last.query, containsPair('market', '3'));
      expect(screen.lines, contains('What speaks against it: It rests on one source.'));
    });

    testWidgets('the first that waits stands once, with what its row would say', (tester) async {
      final screen = await _open(tester, 'strategy.gaps');
      final waits = find.byType(FirstGap);
      for (final said in ['Olive soap', 'Kuwait', 'What is asked for: ', 'Last seen: ']) {
        expect(find.descendant(of: waits, matching: find.textContaining(said)), findsWidgets);
      }
      expect(screen.lines.where((line) => line.contains('Olive soap')), hasLength(1));
      expect(tester.widgetList<GapRow>(find.byType(GapRow)).map((row) => row.one['id']), [
        3,
        2,
        1,
        5,
      ]);
    });

    testWidgets('of a market that is no choice any more are its own, under its name', (
      tester,
    ) async {
      final choices = centerAnswer('markets-choices');
      ((choices['data'] as Map)['markets'] as List).removeWhere((one) => one['id'] == 1);
      final screen = await _open(
        tester,
        'strategy.gaps',
        at: const {'of': '1', 'words': 'jar'},
        answers: {
          '$_at/markets/choices': choices,
          'POST $_at/market-gaps': const {'data': <String, dynamic>{}},
        },
      );
      expect(
        screen.asked.lastWhere((one) => one.path == '$_at/market-gaps').query,
        allOf(containsPair('market', '1'), containsPair('words', 'jar')),
      );
      expect(screen.narrowedTo('Market'), 'Kuwait');

      final empty = await _open(
        tester,
        'strategy.gaps',
        at: const {'of': '99'},
        answers: {
          '$_at/market-gaps': const {
            'data': <dynamic>[],
            'meta': {'total': 0, 'page': 1, 'pages': 1, 'withheld': false},
          },
        },
      );
      expect(empty.asked.last.query, containsPair('market', '99'));
      expect(empty.narrowedTo('Market'), 'as in the link');
      expect(empty.says('Nothing fits what is chosen above.'), isTrue);
    });

    testWidgets('are confirmed, and one that nobody weighed says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.gaps',
        at: const {'gap': '1'},
        answers: {
          '$_at/market-gaps/1': _changed('market-gaps-one', {'against': null}),
          'POST $_at/market-gaps/1/decision': const {'data': <String, dynamic>{}},
        },
      );
      expect(screen.says('It would be new to the company.'), isFalse);
      expect(
        screen.lines,
        containsAllInOrder([
          'What speaks against it',
          startsWith('Nobody has written anything against it.'),
          startsWith('Found through: '),
          'Confirm',
        ]),
      );
      await screen.tap('Confirm');
      expect(_sent(screen).single.body, {'decision': 'confirmed'});
    });
  });

  group('the partners', () {
    testWidgets('hang on the way at the place they could take, and an open place narrows nothing', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.partners');
      final way = tester.widget<WayThreads>(find.byType(WayThreads));
      final meant = [
        for (final one in (centerAnswer('partners')['data'] as List).cast<Map>())
          if (!const ['rejected', 'excluded'].contains((one['state'] as Map)['value'])) one,
      ];
      for (final stop in way.stops) {
        expect(stop.beads, hasLength(way.places.length));
        expect(stop.onTap == null, stop.beads.every((some) => some.isEmpty), reason: stop.name);
        final there = [
          for (final one in meant)
            if ((one['roles'] as List).any(
              (role) => ((role as Map)['label'] as Map)['text'] == stop.name,
            ))
              one,
        ];
        expect(stop.about, there.isEmpty ? 'Nobody yet' : isNull, reason: stop.name);
      }
      final taken = way.stops.firstWhere((stop) => stop.onTap != null);
      await tester.tap(find.text(taken.name).first);
      await screen.settle();
      expect(screen.asked.last.query, contains('role'));
    });

    testWidgets('narrow by a country of their own', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partners',
        at: const {'works_in': 'OM', 'words': 'oasis'},
      );
      expect(screen.asked.last.query, containsPair('words', 'oasis'));
      expect(screen.asked.last.query, containsPair('country', 'OM'));
      expect(screen.lines, contains('Works in: Not known'));
      expect(screen.says('0 of 100'), isFalse);
    });

    testWidgets('are never shown a yes whose paper ran out', (tester) async {
      final screen = await _open(tester, 'strategy.partner', at: const {'party': '2'});
      expect(screen.lines, contains('3 of 10 points are settled.'));
      expect(screen.times('Has run out'), 1);
    });

    testWidgets('are excluded with a reason alone', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partner',
        at: const {'party': '2'},
        answers: {
          'POST $_at/partners/2/decision': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Actions');
      await screen.tap('Leave out');
      await tester.tap(find.text('Leave out').last);
      await screen.settle();
      expect(_sent(screen), isEmpty);
      await screen.enter('Reason', 'Sells copies');
      await tester.tap(find.text('Leave out').last);
      await screen.settle();
      expect(_sent(screen).single.body, {'decision': 'exclude', 'because': 'Sells copies'});
    });

    testWidgets('answer a point with yes only on a paper', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partner',
        at: const {'party': '2'},
        answers: {
          'POST $_at/partners/2/checks': const {'data': <String, dynamic>{}},
        },
      );
      await tester.tap(find.text('Answer').at(2));
      await screen.settle();
      await tester.tap(find.text('Not known').last);
      await screen.settle();
      await tester.tap(find.text('Yes').last);
      await screen.settle();
      await screen.tap('Save the answer');
      expect(_sent(screen), isEmpty, reason: 'the paper is missing');
    });

    testWidgets('a paper is found by a word of it, under what kind of paper it is', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partner',
        at: const {'party': '2'},
        answers: {
          for (final check
              in ((centerAnswer('partners-one')['data'] as Map)['checks'] as List).cast<Map>())
            'PUT $_at/partners/2/checks/${check['point']}': const {'data': <String, dynamic>{}},
        },
      );
      await tester.tap(find.text('Answer').at(2));
      await screen.settle();
      await tester.tap(find.text('Not known').last);
      await screen.settle();
      await tester.tap(find.text('Yes').last);
      await screen.settle();
      await tester.tap(find.text('Paper it rests on').last);
      await screen.settle();
      expect(screen.lines, containsAllInOrder(['A paper of the company', '20 Dec 2026']));

      await tester.enterText(find.byType(TextField).last, 'register');
      await tester.pump(const Duration(milliseconds: 500));
      await screen.settle();
      expect(
        screen.asked.lastWhere((one) => one.path == '$_at/market-papers').query,
        containsPair('words', 'register'),
      );
      await tester.tap(find.text('Extract of the trade register'));
      await screen.settle();
      expect(screen.says('Extract of the trade register'), isTrue);
      await screen.tap('Save the answer');
      expect(_sent(screen).single.body, containsPair('evidence_id', 42));
    });

    testWidgets('the countries partners are narrowed to are found by a word', (tester) async {
      final screen = await _open(tester, 'strategy.partners');
      final worksIn = find.byWidgetPredicate((one) => one is ScopePick && one.label == 'Works in');
      await tester.ensureVisible(worksIn);
      await tester.tap(worksIn);
      await screen.settle();
      await tester.enterText(find.byType(TextField).last, 'oman');
      await screen.settle();
      expect(find.widgetWithText(ChoiceRow, 'Iceland'), findsNothing);
      await tester.tap(find.widgetWithText(ChoiceRow, 'Oman'));
      await screen.settle();
      expect(screen.asked.last.query, containsPair('country', 'OM'));
    });

    testWidgets('a country is found in Arabic as it is typed, without its vowels', (tester) async {
      final screen = await _open(tester, 'strategy.partners', locale: 'ar');
      final worksIn = find.byWidgetPredicate((one) => one is ScopePick && one.label == 'تعمل في');
      await tester.ensureVisible(worksIn);
      await tester.tap(worksIn);
      await screen.settle();
      await tester.enterText(find.byType(TextField).last, 'عمان');
      await screen.settle();
      expect(find.widgetWithText(ChoiceRow, 'عُمان'), findsOneWidget);
    });

    testWidgets('a day the sentence of a paper names is not said under it again', (tester) async {
      final papers = centerAnswer('market-papers');
      final first = (papers['data'] as List).first as Map<String, dynamic>;
      const said = 'Read on 20 December 2026 at the register.';
      (first['said'] as Map<String, dynamic>).addAll({'text': said, 'text_ar': said});
      final screen = await _open(
        tester,
        'strategy.partner',
        at: const {'party': '2'},
        answers: {
          '$_at/market-papers': {
            ...papers,
            'data': [first],
          },
        },
      );
      await tester.tap(find.text('Answer').at(2));
      await screen.settle();
      await tester.tap(find.text('Not known').last);
      await screen.settle();
      await tester.tap(find.text('Yes').last);
      await screen.settle();
      await tester.tap(find.text('Paper it rests on').last);
      await screen.settle();
      expect(screen.says(said), isTrue);
      expect(
        screen.lines.skip(screen.lines.indexOf('A paper of the company')),
        isNot(contains('20 Dec 2026')),
      );
    });

    testWidgets(
      'a chosen paper keeps an address in its sentence apart, and no longer says what to look for',
      (tester) async {
        final papers = centerAnswer('market-papers');
        final first = (papers['data'] as List).first as Map<String, dynamic>;
        const said = 'Read on https://old.example.test/. The site did not answer.';
        (first['said'] as Map<String, dynamic>).addAll({'text': said, 'text_ar': said});
        final screen = await _open(
          tester,
          'strategy.partner',
          at: const {'party': '2'},
          answers: {
            '$_at/market-papers': {
              ...papers,
              'data': [first],
            },
          },
        );
        await tester.tap(find.text('Answer').at(2));
        await screen.settle();
        await tester.tap(find.text('Not known').last);
        await screen.settle();
        await tester.tap(find.text('Yes').last);
        await screen.settle();
        expect(screen.says('Type a word of it'), isTrue);
        await tester.tap(find.text('Paper it rests on').last);
        await screen.settle();
        await tester.tap(find.textContaining('The site did not answer.'));
        await screen.settle();
        expect(find.textContaining(isolated('https://old.example.test/')), findsOneWidget);
        expect(screen.says('Type a word of it'), isFalse);
      },
    );
  });

  group('what stays in sight', () {
    Map<String, dynamic> listed(String name, List<Map<String, Object?>> rows) => {
      ...centerAnswer(name),
      'data': rows,
      'meta': {...centerAnswer(name)['meta'] as Map, 'total': rows.length},
    };
    Map<String, Object?> first(String name, [int at = 0]) =>
        Map<String, Object?>.of((centerAnswer(name)['data'] as List)[at] as Map<String, dynamic>);
    Map<String, String> state(String value, String text) => {'value': value, 'text': text};

    testWidgets('markets set aside and those nothing speaks for stand each under their own name', (
      tester,
    ) async {
      Map<String, Object?> market(int id, String name, String is_) => {
        ...first('markets', 7),
        'id': id,
        'name': name,
        'name_ar': null,
        'state': {'value': is_, 'label': state(is_, is_)},
      };
      final screen = await _open(
        tester,
        'strategy.markets',
        answers: {
          '$_at/markets': listed('markets', [
            market(8, 'Lowland', 'set_aside'),
            market(9, 'Highland', 'gone'),
          ]),
        },
      );
      expect(
        screen.lines,
        containsAllInOrder([
          'Set aside',
          'Lowland',
          'Suggestions nothing speaks for any more',
          'Highland',
        ]),
      );
    });

    testWidgets('a market whose place has no region says so', (tester) async {
      final one = first('markets', 4);
      final screen = await _open(
        tester,
        'strategy.markets',
        answers: {
          '$_at/markets': listed('markets', [
            {
              ...one,
              'place': {...one['place']! as Map, 'region': null},
            },
          ]),
        },
      );
      expect(screen.times('o region on record'), 1);
      // Beside others whose region is on record, each that lacks it says so on its own row.
      final among = await _open(
        tester,
        'strategy.markets',
        answers: {
          '$_at/markets': listed('markets', [
            first('markets'),
            for (final id in [7, 9])
              {
                ...one,
                'id': id,
                'place': {...one['place']! as Map, 'region': null},
              },
          ]),
        },
      );
      expect(among.lines, contains('Gulf region'));
      expect(among.times('o region on record'), 2);
    });

    testWidgets('the way to others is there where no partner came, and where none is meant', (
      tester,
    ) async {
      final aside = {
        ...first('partners', 1),
        'state': {'value': 'excluded', 'label': state('excluded', 'Excluded')},
      };
      for (final (what, at, answer) in <(String, Map<String, String>, Object)>[
        ('failed', const {}, 500),
        ('narrowed to none', const {'state': 'excluded'}, listed('partners', const [])),
        ('all put aside', const {}, listed('partners', [aside])),
      ]) {
        final screen = await openStrategy(
          tester,
          page: (auth, filters) => strategyModule('strategy.partners')!.opens(auth, filters, at),
          pages: {..._pages, 'strategy.research': 'open'},
          answers: {..._answers(), '$_at/partners': answer},
          permissions: _all,
          size: const Size(390, 9000),
        );
        expect(screen.times(_said('partners.toResearch')), 1, reason: what);
        expect(screen.times(_said('phone.partnersOnTheWeb')), 1, reason: what);
        if (what == 'all put aside') expect(screen.says(_said('ranking.noScore')), isTrue);
      }
    });

    testWidgets('a gap is entered also while the others could not be read', (tester) async {
      final screen = await _open(tester, 'strategy.gaps', answers: {'$_at/market-gaps': 500});
      expect(screen.lines, contains('Try again'));
      expect(screen.times(_said('gaps.enter')), 1);
      final reads = await _open(
        tester,
        'strategy.gaps',
        answers: {'$_at/market-gaps': 500},
        permissions: const ['strategy.view'],
      );
      expect(reads.says(_said('gaps.enter')), isFalse);
      // Once they are there it stands with them, and not twice.
      final whole = await _open(tester, 'strategy.gaps');
      expect(whole.times(_said('gaps.enter')), 1);
    });

    testWidgets('choosing what stands beside each other opens with all that were chosen', (
      tester,
    ) async {
      final came = centerAnswer('market-comparison');
      final data = came['data'] as Map<String, dynamic>;
      data['markets'] = [
        for (final one in data['markets'] as List)
          if (((one as Map)['market'] as Map)['id'] == 3) one,
      ];
      final screen = await _open(
        tester,
        'strategy.expansion',
        at: const {'among': '1,3', 'relation': 'planned'},
        answers: {'$_at/market-comparison': came},
      );
      await tester.ensureVisible(find.byKey(const ValueKey('beside')));
      await tester.tap(find.byKey(const ValueKey('beside')));
      await screen.settle();
      // Kuwait is not among what is narrowed to, and is still one of the two.
      expect(tester.widget<PickSheet>(find.byType(PickSheet)).chosen, ['1', '3']);
    });

    testWidgets('a source with one year stands beside one that has a course', (tester) async {
      final series = centerAnswer('markets-one-series');
      final lines = (series['data'] as Map)['lines'] as List;
      lines.add({
        ...lines.first as Map<String, dynamic>,
        'source_name': 'Harbour almanac',
        'definition': 'Households only',
        'outlook': {
          'grain': 'year',
          'history': [
            {'bucket': '2023-01-01', 'value': '910000'},
          ],
          'points': <Object>[],
          'projection': null,
        },
      });
      final screen = await _open(
        tester,
        'strategy.market',
        at: const {'market': '3'},
        answers: {'$_at/markets/3/series': series},
      );
      expect(screen.lines, contains('Harbour almanac'));
      expect(screen.says('910,000'), isTrue);
      expect(screen.says('Households only'), isTrue);
      expect(screen.says(_said('phone.oneYear')), isTrue);
    });
  });
}

/// The numbers of the markets in this state, in the order they came.
List<int> rowsOfState(String state) => [
  for (final one in centerAnswer('markets')['data'] as List)
    if (((one as Map)['state'] as Map)['value'] == state) one['id'] as int,
];
