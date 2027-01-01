/// The pages of the office on the phone: who works, waits and failed, in the picture, the plan and the list; the
/// acts of whoever is chosen; who sits where; the versions of the house; and how somebody looks.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/plan.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/office/office_kit.dart';
import 'package:premier_dashboard/ui/office/office_stage.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/look_screens.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_list.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_people.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_plan.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/rooms_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/versions_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'office_people.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

final _law =
    jsonDecode(File('../backend/tests/fixtures/office-layouts.json').readAsStringSync()) as Json;
final _houses = kept('houses');
final _furniture = Furniture(
  jsonDecode(File('assets/office/furniture.json').readAsStringSync()) as Json,
);

/// The house of the common file with everybody of the kept answer in it, and the next answers that say the same.
Map<String, Object> _answers({Json now = const {}, Map<String, Object> more = const {}}) {
  final told = {
    ...mapOf(mapOf(kept('office')['$office/now'])['data']),
    'layout': _law['layout'],
    ...now,
  };
  final house = mapOf(kept('house')['$office/layout'])['data'] as Json;

  return {
    ...kept('office'),
    ...kept('house'),
    '$office/now': {'data': told},
    '$office/events': {
      'data': {
        'office_id': 21,
        'as_of': told['as_of'],
        'seq': told['seq'],
        'known': told['known'],
        'resync': false, //
        'gone': <Object>[],
        'events': <Object>[],
        'gatherings': told['gatherings'],
        'counts': told['counts'],
      },
    },
    '$office/layout': {
      'data': {...house, 'layout': _law['layout']},
    },
    '$office/layout/compare': {
      'data': {
        'from': {
          'version': {'number': 1},
          'layout': _law['layout'],
        },
        'to': {
          'version': {'number': 3},
          'layout': _law['layout'],
        },
        'floors': {'added': <Object>[], 'removed': <Object>[]},
        'building': ['measures'],
        'rooms': [
          {
            'room': 'r2',
            'changes': ['moved', 'grown'],
            'desks': {'from': 3, 'to': 4},
          },
        ],
      },
    },
    '$office/deployments/13': {
      'data': {
        'id': 13,
        'kind': 'shared',
        'name': 'Majed',
        'name_ar': 'ماجد',
        'title': 'Accountant',
        'title_ar': 'محاسب', //
        'look': {'cast': 'm07', 'cloth': 'ivory', 'accent': 'teal'}, 'lock_version': 6,
      },
    },
    '/workforce/mine/look': {
      'data': {
        'who': {'name': 'Omar Saleh', 'name_ar': 'عمر صالح'},
        'offices': [
          {
            'office': {'id': 21, 'name': 'Harbour', 'name_ar': 'الميناء'}, 'person': 4, //
            'look': {'cast': 'm02', 'cloth': 'navy', 'accent': 'white'}, 'chosen': false,
          },
        ],
      },
    },
    ...more,
  };
}

Widget _office(AuthController auth, FiltersController filters) =>
    OfficeScreen(auth: auth, filters: filters);
Widget _rooms(AuthController auth, FiltersController filters) =>
    RoomsScreen(auth: auth, filters: filters);
Widget _versions(AuthController auth, FiltersController filters) =>
    VersionsScreen(auth: auth, filters: filters);
Widget _look(AuthController auth, FiltersController filters) =>
    EmployeeLookScreen(auth: auth, filters: filters, deployment: 13);
Widget _mine(AuthController auth, FiltersController filters) =>
    MyLookScreen(auth: auth, filters: filters);

Future<LegalScreen> _open(
  WidgetTester tester,
  Opens page, {
  Map<String, Object>? answers,
  Size size = const Size(390, 4000),
  Map<String, String>? pages,
}) => openWorkforce(
  tester,
  page: page,
  pages: pages ?? everyPage,
  answers: answers ?? _answers(),
  size: size,
);

/// The pictures are read from the disk, which the clock of a test never reaches.
Future<void> _untilDrawn(WidgetTester tester) async {
  for (var n = 0; n < 150 && (n < 20 || find.byType(OfficeStage).evaluate().isEmpty); n++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 60)));
    await tester.pump(const Duration(milliseconds: 50));
  }
}

Future<void> _full(WidgetTester tester, LegalScreen screen) async {
  await tester.ensureVisible(find.byTooltip('Full screen'));
  await tester.tap(find.byTooltip('Full screen'));
  await screen.settle();
}

/// Presses somebody in the list, whose name stands with what they are.
Future<void> _choose(WidgetTester tester, LegalScreen screen, String name) async {
  final found = find
      .descendant(of: find.byType(OfficeList), matching: find.textContaining(name))
      .first;
  await tester.ensureVisible(found);
  await tester.tap(found);
  await screen.settle();
}

void main() {
  // Outside the clock of a test, which would never see it finished.
  setUpAll(OfficeKit.shared);

  standsEverywhere(
    {
      'the office': _office,
      'who sits where': _rooms,
      'the versions of the office': _versions,
      'the appearance of an employee': _look,
      'the appearance of the reader': _mine,
    },
    _answers,
    latin: RegExp(
      r'\p{L}+-ع|Week of the bank|Close the month|Margin of the quarter|Law sits beside finance|AI',
      unicode: true,
    ),
  );

  group('the office', () {
    testWidgets(
      'says how many work, who needs somebody and how everybody stands, as the server counts',
      (tester) async {
        final screen = await _open(tester, _office);
        // The figure stands large before its words, and is heard with them as the one sentence.
        expect(find.bySemanticsLabel('1 of 5 are at work now'), findsOneWidget);
        final lead = find.byType(AtWorkNow);
        expect(find.descendant(of: lead, matching: find.text('1')), findsOneWidget);
        expect(screen.says('of 5 are at work now'), isTrue);
        for (final said in ['Omar', 'Huda']) {
          expect(screen.says(said), isTrue, reason: said);
        }
        // One floor is the house: there is nothing to choose between.
        expect(find.text('The whole house'), findsNothing);
        expect(find.byType(OfficeStage), findsOneWidget);
      },
    );

    testWidgets('draws the floor with everybody in it, and whoever is chosen says what they do', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        _office,
        answers: _answers(
          more: {
            'POST $office/orders/31/cancel': {'data': <String, Object>{}},
          },
        ),
      );
      await _untilDrawn(tester);
      expect(tester.takeException(), isNull);
      await screen.tap('Management view');
      await _choose(tester, screen, 'Layla');
      expect(screen.says('Week of the bank'), isTrue);
      expect(screen.says('3 of 5 steps'), isTrue);
      expect(screen.asked.where((one) => one.path == '$office/figures/d1'), hasLength(1));
      for (final act in ['Talk', 'Give work', 'Pause', 'Stop this work']) {
        expect(find.text(act), findsWidgets, reason: act);
      }
      await screen.tap('Stop this work');
      expect(
        sentTo(screen, 'POST', '$office/orders/31/cancel'),
        isEmpty,
        reason: 'asked for first',
      );
      await screen.enter('Reason', 'The month is closed');
      await screen.tap('Stop this work');
      expect(sentTo(screen, 'POST', '$office/orders/31/cancel'), [
        {'seen': 6, 'why': 'The month is closed'},
      ]);
    });

    testWidgets('offers to stop a piece of work only where the server allows it', (tester) async {
      final one = mapOf(mapOf(kept('office')['$office/figures/d1'])['data']);
      final figures = [
        for (final figure in listOf(mapOf(mapOf(kept('office')['$office/now'])['data'])['figures']))
          {
            ...mapOf(figure),
            'may': <Object>['talk'],
          },
      ];
      final screen = await _open(
        tester,
        _office,
        answers: _answers(
          now: {'figures': figures},
          more: {
            '$office/figures/d1': {
              'data': {
                ...one,
                'work': {...mapOf(one['work']), 'may': <Object>[]},
                'figure': {
                  ...mapOf(one['figure']),
                  'may': ['talk'],
                },
              },
            },
          },
        ),
      );
      await screen.tap('Management view');
      await _choose(tester, screen, 'Layla');
      expect(find.text('Talk'), findsWidgets);
      for (final act in ['Give work', 'Pause', 'Stop this work', 'Pause this work']) {
        expect(find.text(act), findsNothing, reason: act);
      }
    });

    testWidgets('says of nobody that nothing is in hand but of an employee who is free', (
      tester,
    ) async {
      final screen = await _open(tester, _office);
      await screen.tap('Management view');
      expect(find.byType(OfficeList), findsOneWidget);
      // Of the five only Amal is available, and an employee.
      expect(screen.times('Nothing in hand'), 1);
    });

    testWidgets('keeps what is not the reader’s closed, and says so', (tester) async {
      final now = mapOf(mapOf(kept('office')['$office/now'])['data']);
      final figures = [
        for (final one in listOf(now['figures']))
          if (mapOf(one)['id'] == 'd1')
            {...mapOf(one), 'doing': null, 'is_withheld': true}
          else
            one,
      ];
      final screen = await _open(tester, _office, answers: _answers(now: {'figures': figures}));
      expect(screen.says('is not yours to read'), isTrue);
      expect(screen.says('Week of the bank'), isFalse);
      await screen.tap('Management view');
      expect(screen.says('Not open to you'), isTrue);
    });

    testWidgets('an office whose house is being built says so', (tester) async {
      final screen = await _open(tester, _office, answers: _answers(now: {'layout': null}));
      expect(tester.takeException(), isNull);
      expect(find.byType(OfficeStage), findsNothing);
      expect(screen.lines.where((line) => line.contains('workforce.')), isEmpty);
    });

    testWidgets(
      'the plan is read out by its rooms and people, and gives every act of the picture',
      (tester) async {
        final semantics = tester.ensureSemantics();
        final now = mapOf(
          peopled(mapOf(_houses['group']), _furniture, many: 12, floor: 'f1')['data'],
        );
        final screen = await _open(tester, _office, answers: _answers(now: now));
        await _untilDrawn(tester);
        await tester.ensureVisible(find.byTooltip('Plan'));
        for (final act in [
          'Nearer',
          'Further',
          'See the whole of it',
          'Show all names',
          'Full screen',
        ]) {
          expect(find.byTooltip(act), findsOneWidget, reason: act);
        }
        final chip = find.ancestor(
          of: find.textContaining('Growth'),
          matching: find.byType(ChoiceChip),
        );
        await tester.ensureVisible(chip.first);
        await tester.pump();
        await tester.tap(chip.first);
        await screen.settle();
        await tester.tap(find.byTooltip('Plan'));
        await screen.settle();
        for (final one in listOf(now['figures']).cast<Json>().take(4)) {
          final said = '${mapOf(one['said'])['en']}';
          final read = find.descendant(
            of: find.byType(OfficePlan),
            matching: find.bySemanticsLabel(RegExp('${one['name']}.*$said')),
          );
          expect(read, findsWidgets, reason: '${one['name']}: $said');
        }
        expect(find.bySemanticsLabel(RegExp('Marketing')), findsWidgets);
        semantics.dispose();
      },
    );

    testWidgets(
      'says who meets without a desk in the house, on another floor too, and leads there',
      (tester) async {
        final now = mapOf(peopled(mapOf(_houses['company']), _furniture, many: 30)['data']);
        final floors = listOf(mapOf(now['layout'])['floors']).map(mapOf).toList();
        final upstairs = floors
            .skip(1)
            .expand((floor) => listOf(floor['rooms']).map(mapOf))
            .firstWhere((room) => const {'meeting', 'board'}.contains(room['kind']))['id'];
        final screen = await _open(
          tester,
          _office,
          answers: _answers(
            now: {
              ...now,
              'gatherings': [
                {
                  'id': 'm5',
                  'meeting': 5,
                  'room': upstairs,
                  'figures': <Object>[],
                  'others': {
                    'count': 1,
                    'names': ['Sara Noor'],
                  },
                  'speaking': null,
                  'since': '2026-12-25T08:10:00Z',
                  'since_there': '2026-12-25T12:10',
                  'subject': 'Margin of the quarter',
                  'to': null,
                },
              ],
            },
          ),
        );
        await _untilDrawn(tester);
        final marked = find.ancestor(
          of: find.textContaining('Meeting now'),
          matching: find.byType(ChoiceChip),
        );
        expect(marked, findsOneWidget);
        expect(find.descendant(of: marked, matching: find.byIcon(Signs.talk)), findsOneWidget);
        await tester.ensureVisible(marked);
        await tester.pump();
        await tester.tap(marked);
        await screen.settle();
        expect(tester.widget<ChoiceChip>(marked).selected, isTrue);

        await _untilDrawn(tester);
        await tester.ensureVisible(find.textContaining('Margin of the quarter').last);
        await tester.pump();
        await tester.tap(find.textContaining('Margin of the quarter').last);
        await screen.settle();
        expect(screen.says('1 takes part without a desk in this house: Sara Noor'), isTrue);
        expect(screen.says('Nobody meets here now'), isFalse);
      },
    );

    testWidgets('rests once everybody is where they belong, whichever way it is looked at', (
      tester,
    ) async {
      final screen = await _open(tester, _office);
      await _untilDrawn(tester);
      Future<int> frames() async {
        var drawn = 0;
        for (var n = 0; n < 120; n++) {
          if (tester.binding.hasScheduledFrame) drawn++;
          await tester.pump(const Duration(milliseconds: 100));
        }
        return drawn;
      }

      await screen.settle();
      final counts = <int>[await frames()];
      await tester.tap(find.byTooltip('Plan'));
      await screen.settle();
      counts.add(await frames());
      expect(
        counts,
        everyElement(lessThan(8)),
        reason: 'an answer may be drawn once, and nothing between them',
      );
    });

    testWidgets('asks and draws nothing while the app is away, and looks at once when it is back', (
      tester,
    ) async {
      final screen = await _open(tester, _office);
      await _untilDrawn(tester);
      int asked() => screen.asked.where((one) => one.path == '$office/events').length;
      for (final state in [
        AppLifecycleState.inactive,
        AppLifecycleState.hidden,
        AppLifecycleState.paused,
      ]) {
        tester.binding.handleAppLifecycleStateChanged(state);
      }
      final before = asked();
      await tester.pump(const Duration(minutes: 2));
      expect(asked(), before);
      expect(tester.binding.hasScheduledFrame, isFalse);
      for (final state in [
        AppLifecycleState.hidden,
        AppLifecycleState.inactive,
        AppLifecycleState.resumed,
      ]) {
        tester.binding.handleAppLifecycleStateChanged(state);
      }
      await screen.settle();
      expect(asked(), before + 1);
    });

    testWidgets('a house of several floors stands as its front, and a floor is chosen by name', (
      tester,
    ) async {
      final now = mapOf(peopled(mapOf(_houses['company']), _furniture, many: 30)['data']);
      final screen = await _open(tester, _office, answers: _answers(now: now));
      await _untilDrawn(tester);
      expect(tester.takeException(), isNull);
      expect(find.text('The whole house'), findsOneWidget);
      final chip = find.ancestor(
        of: find.textContaining('First floor'),
        matching: find.byType(ChoiceChip),
      );
      final name = tester.widget<Text>(
        find.descendant(of: chip.first, matching: find.byType(Text)).first,
      );
      expect(name.semanticsLabel, matches(r'\d+ of \d+'), reason: 'its plate is only drawn');
      await tester.ensureVisible(chip.first);
      await tester.pump();
      await tester.tap(chip.first);
      await screen.settle();
      expect(tester.widget<ChoiceChip>(chip.first).selected, isTrue);
      expect(
        find.descendant(of: chip.first, matching: find.textContaining(RegExp(r'\d+ of \d+'))),
        findsOneWidget,
        reason: 'how many are at work there',
      );
      await tester.ensureVisible(find.text('All houses'));
      await tester.pump();
      await tester.tap(find.text('All houses'));
      await screen.settle();
      expect(
        find.descendant(of: chip.first, matching: find.textContaining(RegExp(r'\d+ of \d+'))),
        findsOneWidget,
        reason: 'among the houses no plate says it',
      );
    });

    testWidgets(
      'a press on somebody goes to their floor and to them, and buttons go nearer and back',
      (tester) async {
        final now = mapOf(peopled(mapOf(_houses['company']), _furniture, many: 30)['data']);
        final waiting = listOf(now['figures'])
            .cast<Json>()
            .firstWhere((one) => mapOf(one['desk'])['floor'] == 'f2' && one['state'] == 'failed');
        final screen = await _open(
          tester,
          _office,
          size: const Size(390, 2400),
          answers: _answers(
            now: now,
            more: {
              '$office/figures/${waiting['id']}': {
                'data': {
                  ...mapOf(mapOf(kept('office')['$office/figures/d1'])['data']),
                  'figure': waiting,
                },
              },
            },
          ),
        );
        await _untilDrawn(tester);
        await tester.tap(find.textContaining('${waiting['name']}').first);
        await screen.settle();
        await _untilDrawn(tester);
        // A machine with much to do draws the new floor later than that, and only then is there somebody to go to.
        bool isNear() =>
            tester.stateList<OfficeStageState>(find.byType(OfficeStage)).any((one) => one.isNear);
        for (var n = 0; n < 150 && !isNear(); n++) {
          await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 60)));
          await tester.pump(const Duration(milliseconds: 50));
        }
        final chip = find.ancestor(
          of: find.textContaining('First floor'),
          matching: find.byType(ChoiceChip),
        );
        expect(tester.widget<ChoiceChip>(chip.first).selected, isTrue);
        expect(screen.says('${mapOf(waiting['said'])['en']}'), isTrue);

        final stage = tester.state<OfficeStageState>(find.byType(OfficeStage));
        expect(stage.isNear, isTrue, reason: 'to them, and not only to their floor');
        await tester.tap(find.byTooltip('See the whole of it'));
        await screen.settle();
        expect(stage.isNear, isFalse);
        await tester.tap(find.byTooltip('Nearer'));
        await screen.settle();
        expect(stage.isNear, isTrue);
        await tester.tap(find.byTooltip('Further'));
        await screen.settle();
        expect(stage.isNear, isFalse);
      },
    );

    /// The next answer after [now], a few seconds later.
    Map<String, Object> then(
      Json now, {
      String known = 'k1',
      List<Json> figures = const [],
      List<Json> errands = const [],
    }) => {
      'data': {
        for (final key in const ['office_id', 'as_of', 'seq', 'gatherings', 'counts'])
          key: now[key],
        'known': known, 'resync': false, 'gone': <Object>[], 'events': <Object>[], //
        'errands': errands, 'figures': figures, 'poll_after': 5,
      },
    };
    Json told([Json over = const {}]) => {
      ...mapOf(mapOf(_answers()['$office/now'])['data']),
      'poll_after': 5,
      ...over,
    };

    testWidgets(
      'an answer that says who stands how leaves the house, the walks and the nearness as they are',
      (tester) async {
        final house = HousePlan(mapOf(_law['layout']), _furniture);
        final desks = [
          for (final seat in house.seats.values)
            if (seat.kind == 'work' && seat.floor == house.floors.first.id) seat,
        ];
        final now = told({
          'figures': [for (var n = 0; n < 3; n++) figureAt(n, desks[n])],
          'gatherings': <Object>[],
        });
        Object answer = then(now);
        Object whole = {'data': now};
        final screen = await _open(
          tester,
          _office,
          answers: _answers(
            more: {
              '$office/now': (Asked _) async => whole,
              '$office/events': (Asked _) async => answer,
            },
          ),
        );
        await _untilDrawn(tester);
        OfficeStage stage() => tester.widget<OfficeStage>(find.byType(OfficeStage));
        final its = tester.state<OfficeStageState>(find.byType(OfficeStage))..nearer(2);
        await screen.settle();
        final (drawn, life) = (stage().house, stage().life);
        expect(its.isNear, isTrue);

        Future<void> next(Object told) async {
          answer = told;
          await tester.pump(const Duration(seconds: 6));
          await tester.pump(const Duration(milliseconds: 300));
        }

        await next(
          then(
            now,
            known: 'k2',
            figures: [figureAt(1, desks[1], as: states[2])],
          ),
        );
        expect(identical(stage().house, drawn) && identical(stage().life, life), isTrue);
        expect(life.isAnybodyWalking, isFalse);

        await next(then(now, known: 'k3', figures: [figureAt(0, desks.last)]));
        expect(stage().life.isAnybodyWalking, isTrue, reason: 'another place is walked to');
        await tester.pump(const Duration(seconds: 17));

        await next(
          then(
            now,
            known: 'k4',
            errands: [
              {'id': 'e9', 'from': 'd1', 'to': 'd2', 'thing': 'folder'},
            ],
          ),
        );
        expect(life.isAnybodyWalking, isTrue);
        await next(
          then(
            now,
            known: 'k5',
            figures: [figureAt(2, desks[2], as: states[4])],
          ),
        );
        expect((identical(stage().life, life), life.isAnybodyWalking), (true, true));
        expect(its.isNear, isTrue);

        // Everything asked for anew, and the house is the same.
        whole = {
          'data': jsonDecode(jsonEncode({...now, 'known': 'k6'})),
        };
        await next({
          'data': {...mapOf(then(now)['data']), 'resync': true},
        });
        expect((identical(stage().house, drawn), its.isNear), (true, true));
      },
    );

    testWidgets(
      'the full screen goes with the right to the office, and what is said can be pressed',
      (tester) async {
        final now = told();
        Object answer = then(now);
        Object whole = {'data': now};
        final screen = await _open(
          tester,
          _office,
          answers: _answers(
            more: {
              '$office/now': (Asked _) async => whole,
              '$office/events': (Asked _) async => answer,
            },
          ),
        );
        await _untilDrawn(tester);
        await _full(tester, screen);
        expect(find.byTooltip('Leave full screen'), findsWidgets);
        answer = whole = 403;
        await tester.pump(const Duration(seconds: 6));
        await screen.settle();
        expect(screen.says('Not permitted'), isTrue);
        expect(tester.state<NavigatorState>(find.byType(Navigator).last).canPop(), isFalse);
        expect(find.byType(IconButton).hitTestable(), findsWidgets);

        answer = then(now);
        whole = {'data': now};
        SectionedPage.refresh(
          tester.element(find.byWidgetPredicate((one) => one is AsyncSection).last),
        ).ignore();
        await screen.settle();
        await _untilDrawn(tester);
        expect(find.byTooltip('Full screen').hitTestable(), findsOneWidget);
      },
    );

    testWidgets('the full screen goes with the page beneath it', (tester) async {
      late FiltersController its;
      final screen = await _open(tester, (auth, filters) {
        its = filters;
        return _office(auth, filters);
      }, answers: _answers(more: {'/workforce/offices/22/now': 404}));
      await _untilDrawn(tester);
      await _full(tester, screen);
      expect(find.byTooltip('Leave full screen'), findsWidgets);
      its.workforce.choose('22');
      await screen.settle();
      expect(find.byTooltip('Leave full screen'), findsNothing);
      expect(tester.state<NavigatorState>(find.byType(Navigator).last).canPop(), isFalse);
    });

    testWidgets('a meeting says how many sit in it', (tester) async {
      final screen = await _open(tester, _office);
      await _untilDrawn(tester);
      expect(screen.says('2 take part'), isTrue);
    });

    testWidgets('whoever is open is asked about again at the first change, and at each after it', (
      tester,
    ) async {
      final now = told();
      final one = mapOf(listOf(now['figures']).firstWhere((one) => mapOf(one)['id'] == 'd1'));
      Object answer = then(now);
      final screen = await _open(
        tester,
        _office,
        answers: _answers(
          more: {
            '$office/now': {'data': now},
            '$office/events': (Asked _) async => answer,
          },
        ),
      );
      await _untilDrawn(tester);
      int asked() => screen.asked.where((one) => one.path == '$office/figures/d1').length;
      tester.widget<OfficeStage>(find.byType(OfficeStage)).onChoose('d1');
      await tester.pump(const Duration(milliseconds: 50));
      await tester.pump(const Duration(milliseconds: 50));
      expect(asked(), 1);
      for (final (n, since) in ['2026-12-25T10:00:00Z', '2026-12-25T10:05:00Z'].indexed) {
        answer = then(
          now,
          known: 'k${n + 2}',
          figures: [
            {...one, 'since': since},
          ],
        );
        await tester.pump(const Duration(seconds: 6));
        await screen.settle();
        expect(asked(), n + 2);
      }
    });

    testWidgets('its hours are those of its own clock', (tester) async {
      final now = told();
      final screen = await _open(
        tester,
        _office,
        answers: _answers(
          now: {
            'figures': [
              for (final one in listOf(now['figures']))
                {
                  ...mapOf(one),
                  // Half past midnight in Kuwait, an hour later in Dubai.
                  'since': '2026-12-25T21:30:00Z', 'since_there': '2026-12-26T01:30',
                  'last_heard': '2026-12-25T20:10:00Z', 'last_heard_there': '2026-12-26T00:10',
                },
            ],
          },
        ),
      );
      await _untilDrawn(tester);
      tester.widget<OfficeStage>(find.byType(OfficeStage)).onChoose('d1');
      await screen.settle();
      expect(screen.says('26 Dec 2026, 01:30'), isTrue);
      expect(screen.says('26 Dec 2026, 00:10'), isTrue);
      expect(screen.says('00:30'), isFalse);
      expect(screen.says('25 Dec 2026, 12:01'), isTrue, reason: 'what happened, too');
    });

    testWidgets('sixty people on one floor stand there, each in one place', (tester) async {
      final now = mapOf(
        peopled(mapOf(_houses['group']), _furniture, many: 60, floor: 'f1')['data'],
      );
      expect(listOf(now['figures']), hasLength(60));
      await _open(tester, _office, answers: _answers(now: now));
      await _untilDrawn(tester);
      expect(tester.takeException(), isNull);
    });
  });

  group('who sits where', () {
    testWidgets('names the desk of everybody, and sends the furniture to the web', (tester) async {
      final screen = await _open(tester, _rooms);
      for (final said in ['Majed', 'Layla', 'Omar Saleh', 'No desk', 'Chosen by hand']) {
        expect(screen.says(said), isTrue, reason: said);
      }
      // What a press does is said once over the rows, and to whoever hears them in each.
      expect(screen.times('Press somebody to give them another desk.'), 1);
      expect(
        find.byWidgetPredicate(
          (one) => one is Semantics && '${one.properties.hint}'.startsWith('Another desk for '),
        ),
        findsAtLeastNWidgets(3),
      );
      expect(screen.says('on the web'), isTrue);
    });

    testWidgets('gives another desk, a free one or that of somebody else', (tester) async {
      final house = {
        'data': {...mapOf(mapOf(_answers()['$office/layout'])['data'])},
      };
      final screen = await _open(
        tester,
        _rooms,
        answers: _answers(
          more: {'PUT $office/layout/seats': house, 'POST $office/layout/seats/exchange': house},
        ),
      );
      // The first of them: Majed, who has a desk already.
      final desks = screen.times('desk 1,');
      await tester.tap(find.text('Majed').first);
      await screen.settle();
      // The sheet says where he sits now, for his row lies under it.
      expect(screen.times('desk 1,'), desks + 1);
      await screen.tap('Desk');
      await screen.tap('Whichever the office chooses');
      await screen.tap('Give this desk');
      expect(sentTo(screen, 'PUT', '$office/layout/seats'), [
        {'who': 'd13', 'seat': null},
      ]);
    });

    testWidgets('whoever may not arrange is told so', (tester) async {
      final house = mapOf(mapOf(_answers()['$office/layout'])['data']);
      final screen = await _open(
        tester,
        _rooms,
        answers: _answers(
          more: {
            '$office/layout': {
              'data': {
                ...house,
                'may': {'arrange': false},
              },
            },
          },
        ),
      );
      expect(screen.says('You cannot arrange this office'), isTrue);
      expect(find.textContaining('another desk'), findsNothing);
      expect(find.text('Majed'), findsNothing);
    });
  });

  testWidgets('two versions are compared, and going back is left to the web', (tester) async {
    final screen = await _open(tester, _versions);
    // An earlier one opens where it stands, on what changed from it to now.
    expect(screen.says('Compare with now'), isFalse);
    await tester.tap(find.text('1'));
    await screen.settle();
    expect(screen.says('Compare with now'), isTrue);
    expect(screen.asked.lastWhere((one) => one.path == '$office/layout/compare').query, {
      'from': '1',
      'to': '3',
    });
    for (final said in ['The building changed its size', 'moved', 'desks 3 to 4']) {
      expect(screen.says(said), isTrue, reason: said);
    }
    expect(find.text('Go back to this'), findsNothing);
  });

  group('how somebody looks', () {
    testWidgets('an employee is given another figure, with what was read last', (tester) async {
      final screen = await _open(
        tester,
        _look,
        answers: _answers(
          more: {
            'PUT $office/deployments/13/look': {'data': <String, Object>{}},
          },
        ),
      );
      await screen.tap('Save');
      expect(sentTo(screen, 'PUT', '$office/deployments/13/look'), [
        {
          'lock_version': 6,
          'look': {'cast': 'm07', 'cloth': 'ivory', 'accent': 'teal'},
        },
      ]);
    });

    testWidgets('oneself', (tester) async {
      final screen = await _open(
        tester,
        _mine,
        answers: _answers(
          more: {
            'PUT /workforce/mine/look': {'data': <String, Object>{}},
          },
        ),
      );
      await screen.tap('Save');
      expect(sentTo(screen, 'PUT', '/workforce/mine/look'), [
        {
          'look': {'cast': 'm02', 'cloth': 'navy', 'accent': 'white'},
        },
      ]);
    });
  });
}
