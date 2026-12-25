import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/amounts.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/moments.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/states.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/who.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/work.dart';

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
      final mark = find.byIcon(Icons.auto_awesome_outlined);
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
