/// The skills on the phone: what there is and whether it can be used here, one of them, and what waits for
/// somebody to read it.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart' show rowsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/skills/reviews_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/skills/skill_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/skills/skills_screen.dart';

import 'legal_screen.dart' show Asked, LegalScreen;
import 'workforce_screen.dart';
import 'workforce_skills_answers.dart';

const _pages = {
  'workforce.skills': 'open',
  'workforce.skill': 'open',
  'workforce.skillReviews': 'open',
  'workforce.employee': 'open',
};

Future<LegalScreen> library(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  Map<String, String> pages = _pages,
  Map<String, String> start = const {},
  String locale = 'en',
}) => openWorkforce(
  tester,
  page: (auth, filters) => SkillsScreen(auth: auth, filters: filters, start: start),
  pages: pages,
  answers: {...skillsAnswers(), ...answers},
  locale: locale,
);

Future<LegalScreen> skill(
  WidgetTester tester,
  String key, {
  Map<String, Object> answers = const {},
}) => openWorkforce(
  tester,
  page: (auth, filters) => SkillScreen(auth: auth, filters: filters, skill: key),
  pages: _pages,
  answers: {...skillsAnswers(), ...answers},
);

Future<LegalScreen> reviews(WidgetTester tester, {Map<String, Object> answers = const {}}) =>
    openWorkforce(
      tester,
      page: (auth, filters) => SkillReviewsScreen(auth: auth, filters: filters),
      pages: _pages,
      answers: {...skillsAnswers(), ...answers},
    );

final _screens = <String, Widget Function(AuthController, FiltersController)>{
  'the skills': (auth, filters) => SkillsScreen(auth: auth, filters: filters),
  'a skill': (auth, filters) =>
      SkillScreen(auth: auth, filters: filters, skill: 'financial_analysis'),
  'the reviews': (auth, filters) => SkillReviewsScreen(auth: auth, filters: filters),
};

void main() {
  for (final MapEntry(key: name, value: page) in _screens.entries) {
    testWidgets('the page of $name stands in both languages, light and dark, narrow and wide', (
      tester,
    ) async {
      for (final (locale, size, textScale, brightness) in const [
        ('en', Size(390, 5200), 1.0, Brightness.light),
        ('ar', Size(320, 9000), 2.0, Brightness.dark),
        ('ar', Size(1100, 4200), 1.0, Brightness.light),
      ]) {
        final screen = await openWorkforce(
          tester,
          page: page,
          pages: _pages,
          answers: skillsAnswers(),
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

  group('the library', () {
    testWidgets('says of each skill whether it can be used here, and why not', (tester) async {
      final screen = await library(tester);
      expect(screen.says('Financial analysis'), isTrue);
      expect(screen.says('Not permitted'), isTrue);
      expect(screen.says('An office of several companies'), isTrue);
      expect(screen.says('2 employees'), isTrue);
    });

    testWidgets('counts under each standing what the other filters leave', (tester) async {
      final screen = await library(tester);
      await screen.tap('Whether it can be used here');
      expect(screen.says('All (6)'), isTrue);
      await screen.tap('Not on (3)');
      expect(screen.says('Open a task'), isTrue);
      expect(screen.says('Financial analysis'), isFalse);
    });

    testWidgets('is searched in either language', (tester) async {
      final screen = await library(tester, start: const {'q': 'محفظة'});
      expect(screen.says('Group portfolio'), isTrue);
      expect(screen.says('Open a task'), isFalse);
      await screen.tap('Whether it can be used here');
      expect(screen.says('All (1)'), isTrue);
    });

    testWidgets('leads to what waits only whoever may review', (tester) async {
      final screen = await library(tester, pages: const {'workforce.skills': 'open'});
      expect(screen.says('waiting skill'), isFalse);
      final other = await library(tester);
      expect(other.says('Review 2 waiting skills'), isTrue);
    });

    testWidgets('an empty library and a search without a find are two sentences', (tester) async {
      final none = await library(tester, start: const {'q': 'zzz'});
      expect(none.says('No skill fits what is chosen above.'), isTrue);
      final screen = await library(
        tester,
        answers: {
          '/workforce/offices/21/skills': {
            'data': {'skills': <Object>[], 'departments': <Object>[]},
          },
        },
      );
      expect(screen.says('The library holds no skill yet.'), isTrue);
    });
  });

  group('one skill', () {
    testWidgets('tells who has it, in which version, and how it was used', (tester) async {
      final screen = await skill(tester, 'financial_analysis');
      expect(screen.says('It can be used here now, under your rights.'), isTrue);
      expect(screen.says('Layla'), isTrue);
      expect(screen.says('1.2'), isTrue);
      await screen.tap('Versions and review');
      expect(screen.says('Omar Saleh'), isTrue);
    });

    testWidgets('says what it always asks for, and that a time is not known', (tester) async {
      final known = mapOf(
        mapOf(skillsAnswers()['/workforce/offices/21/skills/financial_analysis'])['data'],
      );
      final screen = await skill(
        tester,
        'financial_analysis',
        answers: {
          '/workforce/offices/21/skills/financial_analysis': {
            'data': {
              ...known,
              'takes': const [
                {'name': 'Period', 'name_ar': 'الفترة', 'required': true},
                {'name': 'One company', 'name_ar': 'شركة واحدة', 'required': false},
              ],
              'uses': {
                ...mapOf(known['uses']),
                'recent': [
                  {...rowsOf(mapOf(known['uses'])['recent']).first, 'took_ms': null},
                ],
              },
            },
          },
        },
      );
      expect(screen.says('Period (always)'), isTrue);
      expect(screen.says('One company (always)'), isFalse);
      expect(screen.says('Took'), isTrue);
      expect(screen.says('Not known'), isTrue);
    });

    testWidgets('names what can be used instead of one that is refused', (tester) async {
      final screen = await skill(
        tester,
        'receivables_review',
        answers: {'/workforce/center/skills/receivables_review': librarySkills.values.first},
      );
      expect(screen.says('View receivables'), isTrue);
      expect(screen.says('What can be used instead'), isTrue);
    });

    testWidgets('is put on with a note, in the version that was read', (tester) async {
      final screen = await skill(
        tester,
        'decision_draft',
        answers: {
          'POST /workforce/center/skills/reviews': {'data': <String, Object>{}},
        },
      );
      await screen.tap('Put on');
      await screen.enter('What you looked at', 'Read whole.');
      await screen.tap('Put on');
      final body = mapOf(screen.asked.lastWhere((one) => one.method == 'POST').body);
      expect(body['note'], 'Read whole.');
      expect(mapOf(listOf(body['skills']).single)['version'], 1);
    });

    testWidgets('one that is off already is not turned off again', (tester) async {
      final screen = await skill(tester, 'open_task');
      expect(screen.says('Turn off'), isFalse);
    });

    testWidgets('a skill nobody knows is said to be none', (tester) async {
      final screen = await skill(
        tester,
        'no_such',
        answers: {
          '/workforce/offices/21/skills/no_such': 404,
          '/workforce/center/skills/no_such': 404,
        },
      );
      expect(screen.says('There is no such skill'), isTrue);
    });
  });

  group('what waits for a review', () {
    testWidgets('is put on only after it was opened and ticked', (tester) async {
      final screen = await reviews(
        tester,
        answers: {
          'POST /workforce/center/skills/reviews': {'data': <String, Object>{}},
          // The next one lies open once the first was read.
          '/workforce/center/skills/plan_draft': {
            'data': {...mapOf(librarySkills['decision_draft']!['data']), 'key': 'plan_draft'},
          },
        },
      );
      // It stands open to be read, and nothing is put on before it was ticked.
      expect(screen.says('Put on'), isFalse);
      await screen.tap('I have read it');
      await screen.tap('Put on');
      await screen.enter('What you looked at', 'Read it whole.');
      await screen.tap('Put on');
      final body = mapOf(screen.asked.lastWhere((one) => one.method == 'POST').body);
      expect(mapOf(listOf(body['skills']).single)['key'], 'decision_draft');
    });

    testWidgets('another version than the listed one is not ticked', (tester) async {
      final known = mapOf(librarySkills['decision_draft']!['data']);
      final screen = await reviews(
        tester,
        answers: {
          '/workforce/center/skills/decision_draft': (Asked _) => {
            'data': {...known, 'version': 2},
          },
        },
      );
      expect(screen.says('Looks at the result'), isTrue);
      expect(screen.says('I have read it'), isFalse);
    });

    testWidgets('is read and not ticked where somebody else decides about it', (tester) async {
      final known = mapOf(librarySkills['decision_draft']!['data']);
      final screen = await reviews(
        tester,
        answers: {
          '/workforce/center/skills/decision_draft': (Asked _) => {
            'data': {...known, 'may': <Object>[]},
          },
        },
      );
      expect(screen.says('Looks at the result'), isTrue);
      expect(screen.says('I have read it'), isFalse);
      expect(screen.says('or governs every office, puts it on.'), isTrue);
    });

    testWidgets('what was turned off is no skill that waits', (tester) async {
      final listed = rowsOf(
        mapOf(mapOf(skillsAnswers()['/workforce/center/skills/reviews'])['data'])['skills'],
      );
      final screen = await reviews(
        tester,
        answers: {
          '/workforce/center/skills/reviews': {
            'data': {
              'skills': [
                {...listed.first, 'on': false, 'why': 'skill_is_off'},
              ],
            },
          },
        },
      );
      expect(screen.says('Nothing waits for a review.'), isTrue);
      expect(screen.lines, isNot(contains('Waiting')));
    });

    testWidgets('nothing to review is said', (tester) async {
      final screen = await reviews(
        tester,
        answers: {
          '/workforce/center/skills/reviews': {
            'data': {'skills': <Object>[]},
          },
        },
      );
      expect(screen.says('Nothing waits for a review.'), isTrue);
    });
  });
}
