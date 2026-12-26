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
import 'package:premier_dashboard/ui/office/office_kit.dart';
import 'package:premier_dashboard/ui/office/office_stage.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/look_screens.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_list.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_plan.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/office_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/rooms_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/office/versions_screen.dart';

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
        expect(screen.says('1 of 5 are at work now'), isTrue);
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
      await tester.ensureVisible(chip.first);
      await tester.pump();
      await tester.tap(chip.first);
      await screen.settle();
      expect(tester.widget<ChoiceChip>(chip.first).selected, isTrue);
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
      expect(screen.times('Another desk'), greaterThanOrEqualTo(3));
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
      await tester.tap(find.text('Another desk').first);
      await screen.settle();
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
      expect(find.text('Another desk'), findsNothing);
    });
  });

  testWidgets('two versions are compared, and going back is left to the web', (tester) async {
    final screen = await _open(tester, _versions);
    await screen.tap('Compare with now');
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
