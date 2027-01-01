import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/fold.dart' show FoldRow;
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/compare_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/look_field.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/new_employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/preview_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/studio_drawings.dart'
    show VersionsMeet;
import 'package:premier_dashboard/ui/screens/workforce/studio/studio_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/templates_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/studio/version_screen.dart';

import 'legal_screen.dart';
import 'workforce_screen.dart';
import 'workforce_studio_answers.dart';

const _pages = {
  'workforce.studio': 'open',
  'workforce.studio.new': 'open',
  'workforce.studio.templates': 'open',
  'workforce.studio.template': 'open',
  'workforce.studio.version': 'open',
  'workforce.studio.preview': 'open',
  'workforce.studio.compare': 'open',
  'workforce.employees': 'open',
  'workforce.employee': 'open',
};

final _screens = <String, Widget Function(AuthController, FiltersController)>{
  'studio': (auth, filters) => StudioScreen(auth: auth, filters: filters),
  'new': (auth, filters) => NewEmployeeScreen(auth: auth, filters: filters),
  'who': (auth, filters) =>
      NewEmployeeScreen(auth: auth, filters: filters, from: beginsWith('role:inventory_monitor')),
  'where': (auth, filters) =>
      NewEmployeeScreen(auth: auth, filters: filters, from: beginsWith('shared:4')),
  'templates': (auth, filters) => TemplatesScreen(auth: auth, filters: filters),
  'template': (auth, filters) => TemplateScreen(auth: auth, filters: filters, template: 4),
  'version': (auth, filters) => VersionScreen(auth: auth, filters: filters, version: dana),
  'step': (auth, filters) =>
      VersionScreen(auth: auth, filters: filters, version: reem, step: 'skills'),
  'preview': (auth, filters) => PreviewScreen(auth: auth, filters: filters, version: reem),
  'compare': (auth, filters) => CompareScreen(auth: auth, filters: filters, version: later),
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Widget Function(AuthController, FiltersController) page, {
    Map<String, Object> answers = const {},
    Object? offices,
    String locale = 'en',
    double textScale = 1,
    Size size = const Size(420, 4000),
    Brightness brightness = Brightness.light,
  }) => openWorkforce(
    tester,
    pages: _pages,
    offices: offices,
    locale: locale,
    textScale: textScale,
    size: size,
    brightness: brightness,
    answers: {...studioAnswers(), ...answers},
    page: page,
  );
  Json sent(LegalScreen screen, String method, String path) => mapOf(
    screen.asked.lastWhere((one) => one.method == method && one.path == '$studioOffice$path').body,
  );
  int times(LegalScreen screen, String method, String path) =>
      screen.asked.where((one) => one.method == method && one.path == '$studioOffice$path').length;

  for (final MapEntry(key: name, value: page) in _screens.entries) {
    testWidgets('the page of $name stands in both languages, light and dark, narrow and wide', (
      tester,
    ) async {
      for (final (locale, size, textScale, brightness) in const [
        ('en', Size(390, 5200), 1.0, Brightness.light),
        ('ar', Size(320, 9000), 2.0, Brightness.dark),
        ('ar', Size(1100, 4200), 1.0, Brightness.light),
      ]) {
        final screen = await open(
          tester,
          page,
          locale: locale,
          size: size,
          textScale: textScale,
          brightness: brightness,
        );
        expect(tester.takeException(), isNull, reason: '$locale $size');
        expect(screen.lines.where((line) => line.contains('workforce.')), isEmpty);
        expect(screen.lines.where((line) => line.contains('null')), isEmpty);
        expect(screen.driftingFigures(), isEmpty, reason: locale);
      }
    });
  }

  test('the faces and colours are those of the office', () {
    final cast = mapOf(
      jsonDecode(File('../backend/resources/office/cast.json').readAsStringSync()),
    );
    expect(
      {
        for (final MapEntry(:key, value: (shape, dress, cloth, accent)) in officeCast.entries)
          key: [shape, dress, cloth, accent],
      },
      {
        for (final MapEntry(:key, :value) in mapOf(cast['cast']).entries)
          key: [value['shape'], value['dress'], ...value['usual'] as List],
      },
    );
    expect([officeCloths, officeAccents], [cast['cloths'], cast['accents']]);
  });

  test('an address says whom to begin with, and nobody where it says nothing known', () {
    expect(beginsWith('role:cfo', whose: 7), {'role': 'cfo', 'for_user_id': 7});
    expect(beginsWith('copy:12'), {'copy_of_deployment_id': 12});
    expect(beginsWith('own'), <String, dynamic>{});
    expect([beginsWith(null), beginsWith('copy:x'), beginsWith('other:1')], [null, null, null]);
  });

  group('the studio', () {
    testWidgets('opens at the first stage with somebody, and says what each waits for', (
      tester,
    ) async {
      final screen = await open(tester, _screens['studio']!);
      expect(find.bySemanticsLabel('Draft (2)'), findsOneWidget);
      expect(screen.says('Ready to be handed in for its tests'), isTrue);
      expect(screen.says('Name at least one duty. 2 things are missing in all.'), isTrue);

      await tester.tap(find.bySemanticsLabel('Being tested (0)'));
      await screen.settle();
      expect(screen.says('Nobody is being tested.'), isTrue);
    });

    testWidgets('puts a proposal aside with a reason', (tester) async {
      final screen = await open(
        tester,
        _screens['studio']!,
        answers: {'POST $studioOffice/studio/proposals/put-aside': 204},
      );
      await tester.tap(find.byType(FoldRow).first);
      await screen.settle();
      await screen.tap('Put aside');
      await screen.enter('Why', 'Omar does it already');
      await screen.tap('Put aside');
      expect(sent(screen, 'POST', '/studio/proposals/put-aside'), {
        'key': 'appoint:receivables_analyst',
        'because': 'Omar does it already',
      });
    });

    testWidgets('has the version drafted that a role has grown to', (tester) async {
      final screen = await open(
        tester,
        _screens['studio']!,
        answers: {
          '$studioOffice/studio/proposals': {
            'data': {
              'proposals': [
                proposal({
                  'key': 'renew:cmo:7',
                  'kind': {
                    'key': 'renew',
                    'name': 'Give what it learned',
                    'name_ar': 'منح ما تعلّمه',
                  },
                  'employees': [
                    {'id': 12, 'name': 'Mariam', 'name_ar': 'مريم'},
                  ],
                  'may': ['renew', 'put_aside'],
                }),
              ],
              'more': 0,
              'put_aside': const <Object>[],
            },
          },
          'POST $studioOffice/studio/proposals/renew': 204,
        },
      );
      await tester.tap(find.byType(FoldRow).first);
      await screen.settle();
      await screen.tap('Draft the version');
      expect(times(screen, 'POST', '/studio/proposals/renew'), 0);
      await screen.tap('Draft the version');
      expect(sent(screen, 'POST', '/studio/proposals/renew'), {'key': 'renew:cmo:7'});
    });

    testWidgets('writes a new version for somebody at work', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => StudioScreen(auth: auth, filters: filters, change: 13),
        answers: {
          'POST $studioOffice/deployments/13/versions': {
            'data': {'id': reem},
          },
        },
      );
      expect(screen.says('Write a new version'), isTrue);
      await screen.tap('Write it');
      expect(sent(screen, 'POST', '/deployments/13/versions'), {
        'lock_version': 4,
        'terms': <String, dynamic>{},
      });
      expect(screen.says('Next: it is tested'), isTrue);
    });

    testWidgets('offers nothing to whoever only reads', (tester) async {
      final screen = await open(
        tester,
        _screens['studio']!,
        answers: {
          '$studioOffice/studio': {
            'data': {...studioRecord('studio'), 'may': <String>[]},
          },
        },
      );
      expect(screen.says('Take in an employee'), isFalse);
      expect(screen.says('Who could help'), isFalse);
    });

    testWidgets('one part that fails leaves the others standing', (tester) async {
      final screen = await open(
        tester,
        _screens['studio']!,
        answers: {'$studioOffice/studio/proposals': 500},
      );
      expect(screen.says('Reem'), isTrue);
      expect(screen.says('Who approves sensitive roles'), isTrue);
      expect(screen.says('Try again'), isTrue);
    });
  });

  group('taking somebody in', () {
    final made = {
      'POST $studioOffice/employees': {
        'data': {
          'open_version': {'id': reem},
        },
      },
    };

    testWidgets('asks three questions and makes nobody before the last is answered', (
      tester,
    ) async {
      final screen = await open(tester, _screens['new']!, answers: made);
      expect(screen.says('Whom do you need?'), isTrue);
      await screen.tap('Financial Analyst');
      expect(screen.says('Question 2 of 3'), isTrue);
      // What it will do, see and cost lies folded beneath, before anything is answered.
      await screen.tap('What it will do, see and cost');
      expect(screen.says('It has no budget, so nothing is paid for its work'), isTrue);
      await screen.enter('Name, in English', 'Salma');
      expect(screen.says('Salma'), isTrue);
      await screen.tap('Go on');
      expect(screen.says('Question 3 of 3'), isTrue);
      expect(times(screen, 'POST', '/employees'), 0);

      // Back finds the answer as it was left.
      await tester.binding.handlePopRoute();
      await screen.settle();
      expect(screen.says('Question 2 of 3'), isTrue);
      expect(find.text('Salma'), findsWidgets);
      await screen.tap('Go on');

      await screen.tap('Department');
      await screen.tap('Finance');
      await screen.tap('Make the draft');
      final body = sent(screen, 'POST', '/employees');
      expect(body['role'], 'financial_analyst');
      expect(body['name_en'], 'Salma');
      expect(body['look'], {'cast': 'm04', 'cloth': 'charcoal', 'accent': 'white'});
      expect(mapOf(body['place'])['department_id'], 15);
      expect(mapOf(body['place'])['manager_user_id'], isNull);
      expect(body['terms'], {'activities': <Object>[], 'brands': <Object>[]});
      expect(screen.says('Next: it is tested'), isTrue);
    });

    testWidgets('a name in one of the two languages is enough, and none is not', (tester) async {
      final screen = await open(tester, _screens['who']!);
      await screen.enter('Name, in English', '');
      await screen.enter('Name, in Arabic', '');
      await screen.tap('Go on');
      expect(screen.says('Question 2 of 3'), isTrue);
      await screen.enter('Name, in Arabic', 'سلمى');
      await screen.tap('Go on');
      expect(screen.says('Question 3 of 3'), isTrue);
    });

    testWidgets(
      'an empty name is asked for at its field, and the usual name that is taken is called so',
      (tester) async {
        final beginning = studioRecord('beginning');
        for (final step in rowsOf(beginning['steps'])) {
          if (step['key'] == 'who') {
            step['words'] = {...mapOf(step['words']), 'name_en': null, 'name_ar': null};
          }
        }
        final screen = await open(
          tester,
          _screens['who']!,
          answers: {
            '$studioOffice/studio/beginning': {
              'data': {
                ...beginning,
                'name': [
                  {
                    'code': 'name_is_taken',
                    'en': 'This name is used in this office already.',
                    'ar': 'هذا الاسم مستخدم في هذا المكتب.',
                  },
                ],
              },
            },
          },
        );
        const usual =
            'The name that usually comes with it is taken in this office. Give another one.';
        expect(screen.says(usual), isTrue);
        expect(screen.says('This name is used in this office already.'), isFalse);
        await screen.tap('Go on');
        expect(screen.says('Question 2 of 3'), isTrue);
        expect(screen.says('This is needed first.'), isTrue);
        await screen.enter('Name, in English', 'Salma');
        expect(screen.says(usual), isFalse);
        expect(screen.says('This is needed first.'), isFalse);
      },
    );

    testWidgets('a refusal stands over the button, and what was written stays', (tester) async {
      final screen = await open(
        tester,
        _screens['who']!,
        answers: {
          'POST $studioOffice/employees': (
            422,
            {
              'message': 'The name is taken.',
              'problems': ['name_is_taken'],
              'details': [
                {'en': 'Somebody here has this name already.', 'ar': 'الاسم مستخدم.'},
              ],
            },
          ),
        },
      );
      await screen.enter('Name, in English', 'Reem');
      await screen.tap('Go on');
      await screen.tap('Make the draft');
      expect(screen.says('Somebody here has this name already.'), isTrue);
      await screen.tap('Back');
      expect(find.text('Reem'), findsWidgets);
    });

    testWidgets('an assistant asks first whose it is to be', (tester) async {
      final screen = await open(tester, _screens['new']!);
      await screen.tap('Personal Assistant');
      expect(screen.says('Whose assistant?'), isTrue);
      await screen.tap('Person');
      await screen.tap('Huda Salem');
      await screen.tap('Go on');
      final asked = screen.asked.lastWhere((one) => one.path.endsWith('/studio/beginning'));
      expect(asked.query, containsPair('for_user_id', '295'));
      expect(asked.query, containsPair('role', 'personal_assistant'));
    });

    testWidgets('a role is found by a word without its marks', (tester) async {
      final screen = await open(tester, _screens['new']!, locale: 'ar');
      await tester.enterText(find.byType(TextField).first, 'محللة');
      await tester.pump(const Duration(seconds: 1));
      await screen.settle();
      expect(screen.says('لا يطابق'), screen.says('مدير المكتب التنفيذي') ? isFalse : anything);
      expect(screen.says('مدير المكتب التنفيذي'), isFalse);
    });

    testWidgets('a department is opened where it is missing, and chosen', (tester) async {
      var isOpen = false;
      final choices = studioRecord('choices');
      final screen = await open(
        tester,
        _screens['where']!,
        answers: {
          'POST $studioOffice/departments': (Asked asked) {
            isOpen = true;

            return {'data': <Object>[]};
          },
          '$studioOffice/studio/choices': (Asked _) => {
            'data': {
              ...choices,
              'departments': [
                for (final one in rowsOf(choices['departments']))
                  one['key'] == 'direction' && isOpen ? {...one, 'open': true, 'id': 31} : one,
              ],
            },
          },
          ...made,
        },
      );
      await screen.tap('The department is not in the list?');
      // What can be opened stands in sight, without a second list to open.
      await screen.tap('Executive office');
      await screen.tap('Open a department');
      expect(sent(screen, 'POST', '/departments'), {
        'keys': ['direction'],
      });
      expect(screen.says('Executive office'), isTrue);
      await screen.tap('Make the draft');
      expect(mapOf(sent(screen, 'POST', '/employees')['place'])['department_id'], 31);
    });
  });

  group('a version', () {
    testWidgets('is handed in once nothing is in its way', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => VersionScreen(auth: auth, filters: filters, version: reem),
        answers: {
          'POST $studioOffice/versions/$reem/moves': {'data': <String, Object>{}},
        },
      );
      await screen.tap('Hand in for its tests');
      expect(screen.says('Hand in Reem for its tests?'), isTrue);
      await screen.tap('Hand in for its tests');
      expect(sent(screen, 'POST', '/versions/$reem/moves'), {'to': 'testing', 'lock_version': 1});
    });

    testWidgets('leads from what is missing to its question', (tester) async {
      final screen = await open(tester, _screens['version']!);
      expect(screen.says('Before it is tested'), isTrue);
      expect(screen.says('Hand in for its tests'), isFalse);
      await tester.tap(find.text('Settle it').first);
      await screen.settle();
      expect(screen.says('What is it there for?'), isTrue);
      expect(screen.says('Step 3 of 10'), isTrue);
    });

    testWidgets('is approved as it was read, or refused with a reason', (tester) async {
      final record = studioRecord('reviewed');
      final screen = await open(
        tester,
        (auth, filters) => VersionScreen(auth: auth, filters: filters, version: bilal),
        answers: {
          'POST $studioOffice/versions/$bilal/approve': {'data': <String, Object>{}},
          'POST $studioOffice/versions/$bilal/moves': {'data': <String, Object>{}},
        },
      );
      final seen = mapOf(record['employee'])['lock_version'];
      await screen.tap('Approve');
      await screen.tap('Approve');
      expect(sent(screen, 'POST', '/versions/$bilal/approve'), {
        'digest': mapOf(record['version'])['digest'],
        'lock_version': seen,
      });
      await screen.tap('Refuse');
      await screen.enter('Why', 'The duties are too wide');
      await screen.tap('Refuse');
      expect(sent(screen, 'POST', '/versions/$bilal/moves'), {
        'to': 'refused',
        'lock_version': seen,
        'reason': 'The duties are too wide',
      });
    });

    testWidgets('tells whoever only reads which of its steps nobody wrote for it', (tester) async {
      final record = studioRecord('builder');
      final screen = await open(
        tester,
        _screens['version']!,
        answers: {
          '$studioOffice/versions/$dana/builder': {
            'data': {
              ...record,
              'version': {
                ...mapOf(record['version']),
                'id': dana,
                'state': 'draft',
                'may': <String>[],
              },
              'steps': [
                for (final (at, one) in rowsOf(record['steps']).indexed)
                  {
                    ...one,
                    'missing': <Object>[],
                    'thoughts': <Object>[],
                    'state': switch (at) {
                      1 => 'as_it_began',
                      2 => 'as_usual',
                      _ => 'changed',
                    },
                  },
              ],
            },
          },
        },
      );
      expect(screen.says('an empty one is as it began'), isTrue);
      expect(screen.times('The usual for anybody new'), 1);
    });

    testWidgets('that is not there says so', (tester) async {
      final screen = await open(
        tester,
        (auth, filters) => VersionScreen(auth: auth, filters: filters, version: 9),
        answers: {'$studioOffice/versions/9/builder': 404},
      );
      expect(screen.says('There is no such version'), isTrue);
    });
  });

  group('a step', () {
    Future<LegalScreen> step(
      WidgetTester tester,
      String key, {
      Map<String, Object> answers = const {},
    }) => open(
      tester,
      (auth, filters) => VersionScreen(auth: auth, filters: filters, version: reem, step: key),
      answers: {
        'PUT $studioOffice/versions/$reem': {
          'data': {'lock_version': 2},
        },
        ...answers,
      },
    );

    testWidgets('is saved by itself and leads to the next', (tester) async {
      final screen = await step(tester, 'level');
      await screen.tap('Answers');
      expect(screen.says('so its times are taken away when you save'), isTrue);
      await screen.tap('Save and go on');
      final terms = mapOf(sent(screen, 'PUT', '/versions/$reem')['terms']);
      expect(terms['level'], 1);
      expect(terms['schedules'], isEmpty);
      expect(mapOf(terms['limits']), containsPair('at_once', 1));
      expect(mapOf(terms['limits']), containsPair('depth', null));
      expect(screen.says('Step 6 of 10'), isTrue);
    });

    testWidgets('shows what somebody else saved meanwhile and keeps what was typed', (
      tester,
    ) async {
      var tries = 0;
      final record = studioRecord('builder');
      final screen = await step(
        tester,
        'duties',
        answers: {
          '$studioOffice/versions/$reem/builder': (Asked _) => {
            'data': tries == 0
                ? record
                : {
                    ...record,
                    'employee': {...mapOf(record['employee']), 'lock_version': 8},
                    'steps': [
                      for (final one in rowsOf(record['steps']))
                        one['key'] == 'duties'
                            ? {
                                ...one,
                                'terms': {
                                  'duties': [
                                    {'en': 'Count the stock', 'ar': 'جرد المخزون'},
                                  ],
                                  'goals': <Object>[],
                                },
                              }
                            : one,
                    ],
                  },
          },
          'PUT $studioOffice/versions/$reem': (Asked asked) => tries++ == 0
              ? (
                  409,
                  {
                    'message': 'It was changed.',
                    'problems': ['changed_meanwhile'],
                    'details': [
                      {'en': 'Somebody changed this meanwhile.', 'ar': 'غيّره أحدهم.'},
                    ],
                  },
                )
              : {
                  'data': {'lock_version': 9},
                },
        },
      );
      await screen.tap('Add a duty');
      await screen.enter('In English', 'Tell the owner first');
      await screen.tap('Add');
      await screen.tap('Save and go on');
      expect(screen.says('Somebody else saved this meanwhile. It now says:'), isTrue);
      expect(screen.says('Count the stock'), isTrue);
      expect(screen.says('Tell the owner first'), isTrue);

      await screen.tap('Save and go on');
      final body = sent(screen, 'PUT', '/versions/$reem');
      expect(body['lock_version'], 8);
      expect(jsonEncode(mapOf(body['terms'])['duties']), contains('Tell the owner first'));
      expect(screen.says('Step 4 of 10'), isTrue);
    });

    testWidgets('gives in one press what its skills read beyond what it may see', (tester) async {
      final record = studioRecord('builder');
      final screen = await step(
        tester,
        'skills',
        answers: {
          '$studioOffice/versions/$reem/builder': {
            'data': {
              ...record,
              'steps': [
                for (final one in rowsOf(record['steps']))
                  one['key'] == 'skills'
                      ? {
                          ...one,
                          'terms': {...mapOf(one['terms']), 'permissions': <String>[]},
                        }
                      : one,
              ],
            },
          },
        },
      );
      expect(screen.says('are refused without it'), isTrue);
      await screen.tap('Allow it');
      expect(screen.says('are refused without it'), isFalse);
      await screen.tap('Save and go on');
      final terms = mapOf(sent(screen, 'PUT', '/versions/$reem')['terms']);
      expect(terms['permissions'], isNotEmpty);
      expect(rowsOf(terms['skills']).first, {'key': 'financial_analysis'});
    });

    testWidgets('of a budget sends amounts only where something may be paid', (tester) async {
      final screen = await step(tester, 'costs');
      await screen.tap('No, nothing that is paid for');
      await screen.tap('Yes, within a budget');
      await screen.enter('At most in a month', '20');
      await screen.tap('Save and go on');
      expect(mapOf(sent(screen, 'PUT', '/versions/$reem')['terms'])['budget'], {
        'month': '20',
        'day': null,
        'run': null,
        'currency': 'USD',
      });
    });

    testWidgets('keeps the name of a time that stands and gives a new one its own', (tester) async {
      final screen = await step(tester, 'rhythm');
      await screen.tap('Add a time');
      await screen.tap('How often');
      await screen.tap('Every week');
      await screen.tap('On');
      await screen.tap('Sunday');
      await screen.tap('09:00'.replaceFirst('09', '08'));
      await screen.tap('Add');
      await screen.tap('Save and go on');
      final rows = rowsOf(mapOf(sent(screen, 'PUT', '/versions/$reem')['terms'])['schedules']);
      expect(rows.first['key'], 'usual');
      expect(rows.last, {'key': 'at_1', 'every': 'week', 'at': '08:00', 'on': 7, 'skill': null});
    });

    testWidgets('offers what somebody can begin at by its name', (tester) async {
      final screen = await step(tester, 'rhythm');
      expect(screen.says('Several at once become one piece of work.'), isTrue);
      await screen.tap('Also when this happens');
      await screen.tap('The books of the day are read');
      await screen.tap('Apply');
      await screen.tap('Add a time');
      await screen.tap('How often');
      await screen.tap('Every quarter');
      await screen.enter('Day of the month', '5');
      await screen.tap('08:00');
      await screen.tap('Add');
      await screen.tap('Save and go on');
      final terms = mapOf(sent(screen, 'PUT', '/versions/$reem')['terms']);
      expect(terms['triggers'], ['sync_done']);
      expect(rowsOf(terms['schedules']).last, {
        'key': 'at_1',
        'every': 'quarter',
        'at': '08:00',
        'on': 5,
        'skill': null,
      });
    });

    testWidgets('draws the answer as it is typed and folds the other language', (tester) async {
      final screen = await step(tester, 'who');
      expect(screen.says('Step 1 of 10'), isTrue);
      expect(screen.says('Then: '), isTrue);
      expect(screen.says('Name, in Arabic'), isFalse);
      await screen.enter('Name, in English', 'Mira');
      // In the field, and on the head that shows whom it makes.
      expect(find.textContaining('Mira'), findsNWidgets(2));
      await screen.tap('In Arabic');
      expect(screen.says('Name, in Arabic'), isTrue);
    });

    testWidgets('asks before what was typed is left behind', (tester) async {
      final screen = await step(tester, 'voice');
      await screen.enter('Instructions of your own', 'Short.');
      await tester.binding.handlePopRoute();
      await screen.settle();
      expect(screen.times('Leave without saving?'), 1);
      expect(screen.says('What you wrote here is not saved and will be lost.'), isTrue);
      expect(times(screen, 'PUT', '/versions/$reem'), 0);
      // Going on is the main way: the question goes, and what was typed still stands in its field.
      await screen.tap('Keep writing');
      expect(screen.says('Leave without saving?'), isFalse);
      expect(find.widgetWithText(TextField, 'Short.'), findsOneWidget);
      expect(times(screen, 'PUT', '/versions/$reem'), 0);
    });
  });

  group('beside another version', () {
    testWidgets('says what differs, what is tested anew and what happened before', (tester) async {
      final screen = await open(
        tester,
        _screens['compare']!,
        answers: {
          '$studioOffice/deployments/${mapOf(studioRecord('compare')['employee'])['id']}/history': (
            Asked asked,
          ) => asked.query['before'] == '4' ? historyAnswer(more: false) : historyAnswer(),
        },
      );
      // Which two they are, and which of them is the one of now.
      final met = find.byType(VersionsMeet);
      final sides = tester.widget<VersionsMeet>(met);
      expect((sides.was, sides.now), ((1, 'Approved'), (2, 'Draft')));
      expect(
        [
          for (final one in tester.widgetList<Text>(
            find.descendant(of: met, matching: find.byType(Text)),
          ))
            ?one.semanticsLabel,
        ],
        ['Version 1', 'Version 2'],
      );
      // Only the older one was approved, and whoever did that stands under it.
      expect(
        tester.getRect(find.textContaining('Approved by')).right,
        lessThan(tester.getCenter(met).dx),
      );
      expect(screen.says('It has to be tested and approved anew.'), isTrue);
      expect(screen.says('Stayed as it was'), isTrue);
      expect(screen.says('from Finance, to Purchasing, another reviewer, level 3'), isTrue);
      expect(screen.says('because a colleague left the office'), isTrue);
      expect(screen.says('صار عملها صحيحاً منذ ربع سنة.'), isTrue);
      await screen.tap('Earlier');
      expect(screen.times('because a colleague left the office'), 2);
      expect(screen.says('Earlier'), isFalse);
    });
  });

  group('a template', () {
    testWidgets('is made from a role with a title in one language', (tester) async {
      final screen = await open(
        tester,
        _screens['templates']!,
        answers: {
          'POST $studioOffice/studio/templates': {
            'data': {'id': 4},
          },
        },
      );
      await screen.tap('Write a template');
      await screen.tap('Begin from');
      await screen.tap('Nothing');
      await screen.enter('Title, in English', 'Careful analyst');
      await screen.tap('Write it');
      expect(sent(screen, 'POST', '/studio/templates'), {
        'title_en': 'Careful analyst',
        'title_ar': null,
        'about_en': null,
        'about_ar': null,
      });
      expect(screen.says('Nobody yet.'), isTrue);
    });

    testWidgets('that is closed says since when, and is offered again from the list', (
      tester,
    ) async {
      final template = {
        ...studioRecord('template'),
        'closed_at': '2026-12-20T09:00:00+00:00',
        'may': ['reopen'],
      };
      final screen = await open(
        tester,
        _screens['templates']!,
        answers: {
          '$studioOffice/studio/templates': {
            'data': [template],
          },
          'POST $studioOffice/studio/templates/4/reopen': 204,
        },
      );
      await screen.tap('Closed');
      expect(screen.says('Closed on 20 Dec 2026. Whoever began from it goes on.'), isTrue);
      expect(screen.says('Write a template'), isFalse);
      await screen.tap('Offer it again');
      await screen.tap('Offer it again');
      expect(sent(screen, 'POST', '/studio/templates/4/reopen'), {'lock_version': 1});
    });

    testWidgets('that is closed says where it belongs as well, each of several', (tester) async {
      final closed = {
        ...studioRecord('template'),
        'closed_at': '2026-12-20T09:00:00+00:00',
        'may': <String>[],
      };
      final screen = await open(
        tester,
        _screens['templates']!,
        answers: {
          '$studioOffice/studio/templates': {
            'data': [
              closed,
              {
                ...closed,
                'id': 5,
                'title': 'Patient buyer',
                'version': 3,
                'department': {'name': 'Warehouse', 'name_ar': 'المستودع'},
              },
            ],
          },
        },
      );
      await screen.tap('Closed');
      expect(screen.says('Patient buyer'), isTrue);
      expect(screen.says('Warehouse'), isTrue);
      expect(screen.says('Version 3'), isTrue);
    });

    testWidgets('holds no place, money or person, and is closed as it was read', (tester) async {
      final screen = await open(
        tester,
        _screens['template']!,
        answers: {'POST $studioOffice/studio/templates/4/close': 204},
      );
      expect(screen.says('Name and look'), isFalse);
      expect(screen.says('Made for'), isTrue);
      await screen.act('Close');
      await screen.tap('Close');
      expect(sent(screen, 'POST', '/studio/templates/4/close'), {'lock_version': 1});
    });
  });

  testWidgets('the page is closed with a sentence where a part of the books is missing', (
    tester,
  ) async {
    final screen = await open(
      tester,
      _screens['new']!,
      offices: workforceOffices(
        offices: const [
          {'why': 'part_of_the_books'},
        ],
      ),
    );
    expect(screen.says('is not open to you here'), isTrue);
    expect(screen.asked.where((one) => one.path.startsWith('/workforce/offices')), isEmpty);
  });

  testWidgets('an answer that comes after another office was chosen is not shown', (tester) async {
    late FiltersController view;
    final late_ = Completer<Object>();
    final screen = await open(
      tester,
      (auth, filters) {
        view = filters;

        return StudioScreen(auth: auth, filters: filters);
      },
      answers: {
        '$studioOffice/studio': (Asked _) => late_.future,
        for (final path in const ['studio', 'studio/proposals', 'studio/approvers'])
          '/workforce/offices/22/$path': (Asked _) => {
            'data': switch (path) {
              'studio' => {
                ...studioRecord('studio'),
                'stages': [
                  {'key': 'draft', 'count': 0, 'employees': <Object>[]},
                ],
              },
              'studio/proposals' => {
                'as_of': '2026-12-22',
                'proposals': <Object>[],
                'more': 0,
                'put_aside': <Object>[],
              },
              _ => studioRecord('approvers'),
            },
          },
      },
    );
    view.workforce.choose('22');
    await screen.settle();
    late_.complete({'data': studioRecord('studio')});
    await screen.settle();
    expect(screen.says('Nobody is being written.'), isTrue);
    expect(screen.says('Reem'), isFalse);
  });

  testWidgets('a field whose approver can approve no more says so before it is opened', (
    tester,
  ) async {
    final known = studioRecord('approvers');
    final [first, ...rest] = rowsOf(known['fields']);
    Json person(String name, {required bool can}) => {
      'person': {'id': 90, 'name': name, 'name_ar': name},
      'because': 'Knows the field.',
      'named_by': {'id': 1, 'name': 'Rana', 'name_ar': 'Rana'},
      'named_at': '2026-12-20T09:00:00+00:00',
      'can': can,
    };
    final screen = await open(
      tester,
      (auth, filters) => StudioScreen(auth: auth, filters: filters),
      answers: {
        '$studioOffice/studio/approvers': {
          'data': {
            ...known,
            'fields': [
              {
                ...first,
                'people': [person('Joud', can: false), person('Hashem', can: true)],
              },
              ...rest,
            ],
          },
        },
      },
    );

    expect(screen.says('Joud: May not approve any more, and counts as not named'), isTrue);
    expect(screen.says('Knows the field.'), isFalse);
  });
}
