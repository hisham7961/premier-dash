import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/workforce/academy/lessons_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/cost_parts.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/cost_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/health_words.dart' show soLong;
import 'package:premier_dashboard/ui/screens/workforce/parts/amounts.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/moments.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show ProgressBar;
import 'package:premier_dashboard/ui/screens/workforce/parts/states.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/ways_out.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/who.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/work.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/quality_words.dart' show fewerSaid;
import 'package:premier_dashboard/ui/screens/workforce/talk/talk_words.dart' show CameOut;
import 'package:premier_dashboard/ui/widgets/states.dart' show PressedMark;
import 'package:premier_dashboard/theme/app_theme.dart';

import 'legal_screen.dart';
import 'workforce_screen.dart';

const _en = Strings(Locale('en'));
const _ar = Strings(Locale('ar'));

const _layla = {
  'id': 'd12',
  'being': 'ai',
  'name': 'Layla',
  'name_ar': 'ليلى',
  'title': 'Accountant',
  'title_ar': 'محاسبة',
  'department': 'Finance',
  'department_ar': 'المالية',
  'look': {'cast': 'w01'},
  'to': '/workforce/employees/12?office=21',
};

const _huda = {'id': 'u7', 'being': 'human', 'name': 'هدى سالم', 'name_ar': null};

void main() {
  Future<LegalScreen> draw(
    WidgetTester tester,
    List<Widget> parts, {
    String locale = 'en',
    double textScale = 1,
    Size size = const Size(390, 4000),
    Brightness brightness = Brightness.light,
  }) => openWorkforce(
    tester,
    locale: locale,
    textScale: textScale,
    size: size,
    brightness: brightness,
    page: (_, _) => Scaffold(
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: parts),
      ),
    ),
  );

  group('said as the web says it', () {
    test('a limit is written as it was set, and what took no second is less than one', () {
      expect(digitsOfLimit('0.055', const ['0.02']), 3);
      expect(digitsOfLimit('4.00', const ['1.20']), 2);
      expect(soLong(_en, 0), 'less than a second');
      expect(soLong(_en, 3), contains('3'));
    });

    test(
      'below how many results no share is told is said once, and not where nothing was counted',
      () {
        const few = {'share': null, 'denominator': 3, 'least_sample': 10};
        expect(fewerSaid(_en, const [few, few]), contains('10'));
        expect(
          fewerSaid(_en, [
            {...few, 'denominator': 0},
            {...few, 'share': 1},
          ]),
          isEmpty,
        );
      },
    );

    testWidgets('a task in the hands of a person names them, and its day is late in words', (
      tester,
    ) async {
      const order = {
        'order': 4,
        'title': 'Count the store',
        'stage': 'queued',
        'due_on': '2026-12-20',
      };
      final screen = await draw(tester, [
        WaitingOrder({...order, 'person': 'Huda', 'is_overdue': true}, tap: (_) => null),
        WaitingOrder({...order, 'due_on': null}, tap: (_) => null, isStaged: true),
      ]);

      expect(screen.says('Huda'), isTrue);
      expect(screen.says('Overdue since'), isTrue);
      expect(screen.says(costSay(_en, 'waits.nobody')), isTrue);
      expect(screen.says(costSay(_en, 'waits.noDue')), isTrue);
    });

    testWidgets('steps nobody counted are told only of work that is under way', (tester) async {
      const order = {'id': 4, 'title': 'Cash plan', 'who': _layla, 'stage': 'in_review'};
      expect((await draw(tester, const [OrderRow(order)])).says('teps'), isFalse);
      final running = await draw(tester, [
        OrderRow({...order, 'stage': 'running'}),
      ]);
      expect(running.says('Steps not known yet'), isTrue);
    });

    testWidgets(
      'what came out says a sentence once, and its first alone where several stand together',
      (tester) async {
        Map<String, Object> said(String words) => {'en': words, 'ar': words};
        final came = {
          'lines': [said('Cash: 4 KWD.'), said('Owed: 5 KWD.'), said('Owed: 5 KWD.')],
          'sources': 2,
          'unknown': 1,
          'to': '/workforce/results/9',
        };
        final one = await draw(tester, [CameOut(came, tap: (_) => () {})]);
        expect(one.says('Owed: 5 KWD.'), isTrue);
        expect(one.says('Show all'), isFalse);

        final several = await draw(tester, [CameOut(came, tap: (_) => () {}, isOfSeveral: true)]);
        expect(several.says('Cash: 4 KWD.'), isTrue);
        expect(several.says('Owed: 5 KWD.'), isFalse);
        for (final words in ['2 sources', 'One point is not known', 'Open the result']) {
          expect(several.says(words), isTrue, reason: words);
        }
        await several.tap('Show all 2');
        expect(several.says('Owed: 5 KWD.'), isTrue);
      },
    );

    testWidgets('a way out says what it is for where it does not serve all that is missing', (
      tester,
    ) async {
      const group = {'text': 'Several companies', 'open': 'Open where it is set', 'to': '/a'};
      const voice = {'text': 'A voice service', 'open': 'Open where it is set', 'to': '/b'};
      Future<LegalScreen> ways(List<Map<String, String>> all) =>
          draw(tester, [WaysOut(all, tap: (_) => () {}, onlyTheWay: true)]);

      expect((await ways([group])).says('Several companies'), isFalse);
      final both = await ways([group, voice]);
      expect(both.says('Several companies'), isTrue);
      expect(both.says('A voice service'), isTrue);
    });

    testWidgets('the mark of a press is heard, and turns only for whoever wants movement', (
      tester,
    ) async {
      for (final isStill in [true, false]) {
        await tester.pumpWidget(
          MaterialApp(
            theme: AppTheme.light(),
            home: MediaQuery(
              data: MediaQueryData(disableAnimations: isStill),
              child: const PressedMark(),
            ),
          ),
        );
        await tester.pump(const Duration(seconds: 2));
        final said = Strings.of(tester.element(find.byType(PressedMark)))('app.loading');
        expect(find.bySemanticsLabel(said), findsOneWidget);
        expect(tester.binding.hasScheduledFrame, !isStill);
      }
    });

    testWidgets('between two shares lie points, and no growth by per cent', (tester) async {
      final screen = await draw(tester, const [
        WhatCame({
          'measure': 'Paid in time',
          'forecast': {'value': '55', 'unit': '%'},
          'observed': {'value': '61', 'unit': '%'},
          'difference': {'value': '6', 'unit': '%'},
        }),
      ]);
      expect(screen.says('percentage points'), isTrue);
    });
  });

  group('who somebody is', () {
    test('is read in either way the server says it, and nobody is taken for another', () {
      final byEvent = Somebody.from(_layla)!;
      final byRegistry = Somebody.from(const {'kind': 'employee', 'id': 12, 'name': 'Layla'})!;
      final person = Somebody.from(const {'kind': 'person', 'id': 7, 'name': 'Huda'})!;

      expect((byEvent.isAi, byRegistry.isAi, person.isAi), (true, true, false));
      expect(byEvent.to, '/workforce/employees/12?office=21');
      expect(byRegistry.to, '/workforce/employees/12');
      expect(person.to, '/workforce/people/7');
      expect(Somebody.from(null), isNull);
      expect(
        Somebody.from(const {'id': 7, 'name': 'Huda'}),
        isNull,
        reason: 'whoever does not say what they are is not guessed',
      );
    });

    test('is told by two letters that make no word of their own', () {
      expect(initialsOf('Huda Al Salem'), 'HS');
      expect(initialsOf('layla'), 'L');
      expect(initialsOf('هدى السالم'), 'ه\u200cس');
      expect(initialsOf(''), '');
    });

    testWidgets('differs by shape and by word', (tester) async {
      final screen = await draw(tester, const [WhoLine(_layla), WhoLine(_huda), WhoLine(null)]);

      expect(screen.says('AI employee, Accountant, Finance'), isTrue);
      expect(screen.says('Colleague'), isTrue);
      expect(screen.says(_en('workforce.parts.nobody')), isTrue);
      final mark = find.byIcon(Signs.sparkle);
      expect(find.descendant(of: find.byType(WhoLine).first, matching: mark), findsOneWidget);
      expect(find.descendant(of: find.byType(WhoLine).at(1), matching: mark), findsNothing);
    });
  });

  group('a state', () {
    test('is known here as it is on the web, and has its word in both languages', () {
      final web = File('../backend/resources/js/lib/workforce/states.js');
      if (!web.existsSync()) return markTestSkipped('the states of the web are not in this tree');
      final said = web.readAsStringSync();

      for (final of in StateOf.values) {
        final block = RegExp(
          '^    ${of.name}: \\{(.*?)\\}',
          multiLine: true,
          dotAll: true,
        ).firstMatch(said)?[1];
        final there = {for (final one in RegExp(r'(\w+): \[').allMatches(block ?? '')) one[1]!}
          ..remove('unknown');
        final here = [for (final (state, _, _) in stateChoices(_en, of)) state];
        expect(here.toSet(), there, reason: of.name);
        for (final state in [...here, 'unknown']) {
          for (final strings in const [_en, _ar]) {
            expect(
              stateWord(strings, of, state),
              isNot(contains('workforce.')),
              reason: '${of.name} $state',
            );
          }
        }
      }
    });

    test('nobody here has heard of is told as not known, and never as the nearest', () {
      expect(stateWord(_en, StateOf.order, 'teleported'), 'Not known');
    });
  });

  group('what nobody has counted', () {
    testWidgets('is said to be not known, and is no nought', (tester) async {
      final screen = await draw(tester, const [
        StepsDone(done: 2, known: 5),
        StepsDone(done: null, known: null),
        LimitLine('Pages', used: null, limit: null),
        LimitLine('Tokens', used: 10, limit: 10),
        LimitLine('Money', used: '1.50', limit: '3.00', currency: 'USD', isEstimated: true),
        SinceWhen(),
      ]);

      expect(screen.says(_en('workforce.parts.steps.unknown')), isTrue);
      expect(screen.says(_en('workforce.parts.limit.unknown')), isTrue);
      expect(screen.says(_en('workforce.parts.limit.none')), isTrue);
      expect(screen.times(_en('workforce.parts.limit.over')), 1);
      expect(screen.says(_en('workforce.parts.limit.estimated')), isTrue);
      expect(screen.says(_en('workforce.parts.when.unknown')), isTrue);
    });

    testWidgets('how far work is has an edge that can be seen, by day and at night', (
      tester,
    ) async {
      double ratio(Color one, Color two) {
        final (a, b) = (one.computeLuminance(), two.computeLuminance());
        return (a > b ? a + 0.05 : b + 0.05) / (a > b ? b + 0.05 : a + 0.05);
      }

      for (final brightness in Brightness.values) {
        await draw(tester, const [StepsDone(done: 2, known: 5)], brightness: brightness);
        final bar = find.descendant(
          of: find.byType(ProgressBar),
          matching: find.byType(DecoratedBox),
        );
        final edges = tester
            .widgetList<DecoratedBox>(bar)
            .map((one) => (one.decoration as BoxDecoration).border)
            .whereType<Border>();
        final theme = Theme.of(tester.element(find.byType(ProgressBar)));
        expect(edges, isNotEmpty);
        for (final ground in [theme.colorScheme.surface, theme.scaffoldBackgroundColor]) {
          expect(
            ratio(edges.first.top.color, ground),
            greaterThanOrEqualTo(3),
            reason: '$brightness',
          );
        }
      }
    });

    testWidgets('leaves what was charged, estimated and held apart', (tester) async {
      final screen = await draw(tester, const [
        SpentParts({'charged': '1.00', 'estimated': '0.50', 'held': '0.25', 'total': '1.75'}),
        SpentParts({'charged': '4.00'}),
      ]);

      expect(screen.says('Held for calls under way'), isTrue);
      expect(screen.times('Estimated'), 1, reason: 'a part the server did not give is not nought');
    });

    test('is a level that is not known', () {
      expect(levelTold(_en, null), _en('workforce.parts.level.unknown'));
      expect(levelTold(_en, 9), _en('workforce.parts.level.unknown'));
      for (final level in const [1, 2, 3, 4]) {
        expect(levelTold(_ar, level), isNot(contains('workforce.')));
      }
    });
  });

  group('a piece of work, a result and an approval', () {
    final order = {
      'id': 5,
      'title': 'Compare the bank',
      'title_ar': 'مقارنة البنك',
      'who': _layla,
      'stage': 'running',
      'steps_done': 2,
      'steps_known': 4,
      'due': '2026-12-20',
      'is_overdue': true,
      'priority': 'urgent',
      'to': '/workforce/work/5?office=21',
    };
    final result = {
      'title': 'Aged debts',
      'title_ar': 'ديون متأخرة',
      'summary': 'Three are late.',
      'summary_ar': 'ثلاثة متأخرة.',
      'by': _layla,
      'made_at': '2026-12-24T08:00:00+00:00',
      'version': 2,
      'coverage': 80,
      'unknown': <Object>[],
      'review': null,
      'evidence': null,
      'to': null,
    };
    final approval = {
      'id': 3,
      'title': 'Buy a report',
      'title_ar': 'شراء تقرير',
      'status': 'pending',
      'by': _layla,
      'on_behalf_of': 'هدى',
      'risk': 'sensitive',
      'amount': '12.00',
      'currency': 'USD',
      'asked_at': '2026-12-24T08:00:00+00:00',
      'expires_at': '2026-12-26T08:00:00+00:00',
      'may_decide': true,
    };
    List<Widget> parts() => [
      OrderRow(order),
      ResultCard(result),
      OfficeApprovalRow(approval, onOpen: () {}),
      const EventLine([
        {
          'seq': 1,
          'type': 'order.stage',
          'at': '2026-12-24T08:00:00+00:00',
          'who': _layla,
          'facts': {'stage': 'completed'},
        },
        {'seq': 2, 'type': 'something.new', 'at': '2026-12-24T07:00:00+00:00', 'who': null},
      ]),
    ];

    testWidgets('say who, where it stands, until when, and that nobody has looked', (tester) async {
      final screen = await draw(tester, parts());

      expect(screen.says('Layla'), isTrue);
      expect(screen.says(_en('workforce.parts.priority.urgent')), isTrue);
      expect(screen.says(_en('workforce.parts.states.verdict.none')), isTrue);
      expect(screen.says(_en('workforce.parts.risk.sensitive')), isTrue);
      expect(screen.says(_en('workforce.parts.approval.decide')), isTrue);
      expect(screen.says(_en('workforce.parts.events.other')), isTrue);
      expect(screen.lines.where((line) => line.contains('workforce.')), isEmpty);
    });

    testWidgets('stand in Arabic, dark, narrow and in large text', (tester) async {
      final screen = await draw(
        tester,
        parts(),
        locale: 'ar',
        textScale: 2,
        size: const Size(320, 6000),
        brightness: Brightness.dark,
      );

      expect(tester.takeException(), isNull);
      expect(screen.driftingFigures(), isEmpty);
      expect(
        screen.lines.where((line) => RegExp('[A-Za-z]{2}').hasMatch(line.replaceAll('USD', ''))),
        isEmpty,
      );
    });
  });
}
