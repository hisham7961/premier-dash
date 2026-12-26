// A word is given to what was read. Where the record changed meanwhile the server refuses, the sheet is put away
// and the page is read again: the next word is asked for over what stands now, and what was typed is still there.
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/plan/project_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/review_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/version_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/work/order_screen.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_answers.dart';
import 'workforce_screen.dart';
import 'workforce_studio_answers.dart';

const _changed = (
  409,
  {
    'message': 'Nothing was changed.',
    'details': [
      {'en': 'Somebody changed this meanwhile.', 'ar': 'غيّره أحدهم في هذه الأثناء.'},
    ],
  },
);

/// Takes what goes with [now] and refuses the rest, after which the record has moved on.
Object Function(Asked) _takesOnly(Object now, String by, {required void Function() moves}) =>
    (asked) {
      if (mapOf(asked.body)[by] == now) return const {'data': <String, Object>{}};
      moves();

      return _changed;
    };

const _tall = Size(420, 7000);

bool _sheetIsOpen() => find.byType(BottomSheet).evaluate().isNotEmpty;

void main() {
  testWidgets('a version is approved as it was read, and another one is read first', (
    tester,
  ) async {
    var moved = false;
    final record = studioRecord('reviewed');
    final path = '$studioOffice/versions/$bilal/approve';
    final screen = await openWorkforce(
      tester,
      page: (auth, filters) => VersionScreen(auth: auth, filters: filters, version: bilal),
      pages: {...everyPage, 'workforce.studio.version': 'open'},
      size: _tall,
      answers: {
        ...studioAnswers(),
        '$studioOffice/versions/$bilal/builder': (Asked _) => {
          'data': !moved
              ? record
              : {
                  ...record,
                  'version': {...mapOf(record['version']), 'digest': 'b' * 64},
                  'employee': {...mapOf(record['employee']), 'lock_version': 9},
                },
        },
        'POST $path': _takesOnly('b' * 64, 'digest', moves: () => moved = true),
      },
    );
    List<Object?> digests() => [
      for (final body in sentTo(screen, 'POST', path)) mapOf(body)['digest'],
    ];
    final read = mapOf(record['version'])['digest'];

    await screen.tap('Approve');
    await screen.tap('Approve');
    expect(digests(), [read]);
    expect(_sheetIsOpen(), isFalse, reason: 'what is new stands on the page');
    expect(screen.says('Somebody changed this meanwhile.'), isTrue);

    await screen.tap('Approve');
    expect(digests(), [read], reason: 'it is asked once more first');
    await screen.tap('Approve');
    expect(digests(), [read, 'b' * 64]);
  });

  testWidgets('a result is accepted as it was read, and the note stays for the next one', (
    tester,
  ) async {
    var moved = false;
    final chief = kept('chief');
    final path = '$office/projects/5/decide';
    final screen = await openWorkforce(
      tester,
      page: (auth, filters) => ProjectScreen(5, auth: auth, filters: filters),
      pages: everyPage,
      size: _tall,
      answers: {
        ...chief,
        ...kept('work'),
        '$office/projects/5': (Asked _) => withData(chief['$office/projects/5'], {
          'may': ['decide'],
          'lies_with': null,
          'state': 'to_decide',
          'seen': moved ? 4 : 3,
        }),
        'POST $path': _takesOnly(4, 'seen', moves: () => moved = true),
      },
    );

    await screen.tap('Accept the result');
    await tester.enterText(find.byType(EditableText).last, 'Well done');
    await screen.tap('Accept the result');
    expect(_sheetIsOpen(), isFalse);
    expect(screen.says('Somebody changed this meanwhile.'), isTrue);
    await screen.tap('Accept the result');
    expect(sentTo(screen, 'POST', path), hasLength(1));
    await screen.tap('Accept the result');
    expect(sentTo(screen, 'POST', path), [
      {'yes': true, 'note': 'Well done', 'seen': 3},
      {'yes': true, 'note': 'Well done', 'seen': 4},
    ]);
  });

  testWidgets('a reviewer finds right what they read, and not what was handed in since', (
    tester,
  ) async {
    var moved = false;
    final work = kept('work');
    final path = '$office/orders/4/finish';
    final screen = await openWorkforce(
      tester,
      page: (auth, filters) => OrderScreen(4, auth: auth, filters: filters),
      pages: everyPage,
      size: _tall,
      answers: {
        ...work,
        ...kept('quality'),
        '$office/orders/4': (Asked _) => withData(work['$office/orders/4'], {
          'stage': 'in_review',
          'may': ['finish'],
          'seen': moved ? 5 : 3,
        }),
        'POST $path': _takesOnly(5, 'seen', moves: () => moved = true),
      },
      otherwise: const {'data': <String, Object>{}},
    );

    await screen.tap('It is done');
    await tester.enterText(find.byType(EditableText).last, 'Right');
    await screen.tap('It is done');
    expect(_sheetIsOpen(), isFalse);
    await screen.tap('It is done');
    expect(sentTo(screen, 'POST', path), [
      {'done': 'Right', 'seen': 3},
    ]);
    await screen.tap('It is done');
    expect(sentTo(screen, 'POST', path).last, {'done': 'Right', 'seen': 5});
  });

  testWidgets('checks are set aside after a change with the reason that was written', (
    tester,
  ) async {
    var moved = false;
    final quality = kept('quality');
    final path = '$office/quality/reviews/41/set-aside';
    final screen = await openWorkforce(
      tester,
      page: (auth, filters) => ReviewScreen(41, auth: auth, filters: filters),
      pages: everyPage,
      size: _tall,
      answers: {
        ...quality,
        '$office/quality/reviews/41': (Asked _) => withData(quality['$office/quality/reviews/41'], {
          'may': ['set_aside'],
          'may_be_set_aside': ['is_what_was_asked'],
          'lock_version': moved ? 4 : 3,
        }),
        'POST $path': _takesOnly(4, 'seen', moves: () => moved = true),
      },
    );

    await screen.tap('Set checks aside');
    await screen.enter('Reason', 'I looked');
    await screen.tap('Set checks aside');
    await screen.tap('Set checks aside');
    expect(find.text('I looked'), findsOneWidget);
    await screen.tap('Set checks aside');
    expect(
      [for (final body in sentTo(screen, 'POST', path)) (mapOf(body)['why'], mapOf(body)['seen'])],
      [('I looked', 3), ('I looked', 4)],
    );
  });

  group('an employee that somebody else changed', () {
    Future<LegalScreen> open(WidgetTester tester, Map<String, Object> answers) => openWorkforce(
      tester,
      page: (auth, filters) => EmployeeScreen(id: 12, auth: auth, filters: filters),
      // Writing to it and its appearance have pages of their own, and this reader opens neither: what may be
      // done about the record is all there is.
      pages: {...everyPage}
        ..remove('workforce.messages')
        ..remove('workforce.employee.look'),
      size: _tall,
      answers: {...kept('people'), ...answers},
      otherwise: const {'data': <String, Object>{}},
    );
    Object told(Map<String, Object?> more) => {
      'data': {...wholeEmployee, ...more},
    };

    testWidgets('is renamed over what the other one wrote, and only where it was typed', (
      tester,
    ) async {
      var moved = false;
      final path = '$office/deployments/12';
      final screen = await open(tester, {
        path: (Asked _) => told({
          'may': ['rename'],
          'title': moved ? 'Head of figures' : 'Analyst',
          'lock_version': moved ? 6 : 5,
        }),
        'PUT $path': _takesOnly(6, 'lock_version', moves: () => moved = true),
      });

      await screen.tap('Change name and title');
      await screen.enter('Name, in English', 'Nour Two');
      await screen.tap('Change name and title');
      expect(_sheetIsOpen(), isFalse);
      await screen.tap('Change name and title');
      await screen.tap('Change name and title');
      final sent = mapOf(sentTo(screen, 'PUT', path).last);
      expect(
        (sent['name_en'], sent['title_en'], sent['lock_version']),
        ('Nour Two', 'Head of figures', 6),
      );
    });

    testWidgets('is moved after what that changes was read again, with the reason kept', (
      tester,
    ) async {
      var moved = false;
      final screen = await open(tester, {
        '$office/deployments/12': (Asked _) => told({
          'may': ['limited'],
          'state': 'active',
          'lock_version': moved ? 6 : 5,
        }),
        '$office/deployments/12/moves': {
          'data': {
            'problems': <Object>[],
            'details': <Object>[],
            'open_orders': 0,
            'changes': <Object>[],
            'needs': {'reason': true, 'approval': false, 'held': true},
          },
        },
        'POST $office/deployments/12/moves': _takesOnly(
          6,
          'lock_version',
          moves: () => moved = true,
        ),
      });

      await screen.tap('Let it work with limits');
      await tester.enterText(find.byType(EditableText).last, 'Too dear');
      await screen.tap('Let it work with limits');
      expect(_sheetIsOpen(), isFalse);
      expect(screen.says('Somebody changed this meanwhile.'), isTrue);
      await screen.tap('Let it work with limits');
      expect(find.text('Too dear'), findsOneWidget);
      await screen.tap('Let it work with limits');
      expect(
        [
          for (final body in sentTo(screen, 'POST', '$office/deployments/12/moves'))
            (mapOf(body)['reason'], mapOf(body)['lock_version']),
        ],
        [('Too dear', 5), ('Too dear', 6)],
      );
    });

    testWidgets('and offers no act any more still says why nothing was done', (tester) async {
      var moved = false;
      final screen = await open(tester, {
        '$office/deployments/12': (Asked _) => told({
          'may': moved ? <String>[] : ['rename'],
          'lock_version': 5,
        }),
        'PUT $office/deployments/12': _takesOnly(6, 'lock_version', moves: () => moved = true),
      });

      await screen.tap('Change name and title');
      await screen.enter('Name, in English', 'Nour Two');
      await screen.tap('Change name and title');
      expect(screen.says('Somebody changed this meanwhile.'), isTrue);
      expect(screen.lines, isNot(contains('Change name and title')));
    });
  });
}
