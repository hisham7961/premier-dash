/// The memory on the phone: what is kept and how it stands, what is known about a question, what would be told of
/// it, and what may be done with one item.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart' show rowsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/item_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/memory_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/memory_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/preferences_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/public_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/memory/wishes.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/amounts.dart' show CountedDisc;

import 'legal_screen.dart' show Asked, LegalScreen;
import 'workforce_memory_answers.dart';
import 'workforce_screen.dart';

const _pages = {
  'workforce.memory': 'open',
  'workforce.memoryItem': 'open',
  'workforce.preferences': 'open',
  'workforce.publicKnowledge': 'open',
};
const _kept = '/workforce/offices/21/knowledge';
const _done = {'data': <String, Object>{}};

Future<LegalScreen> memory(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  Map<String, String> start = const {},
}) => openWorkforce(
  tester,
  page: (auth, filters) => MemoryScreen(auth: auth, filters: filters, start: start),
  pages: _pages,
  answers: {...memoryAnswers(), ...answers},
);

/// The page of the item `7`, changed as a test needs it.
Future<LegalScreen> item(
  WidgetTester tester, {
  Map<String, Object?> over = const {},
  Map<String, Object> answers = const {},
}) => openWorkforce(
  tester,
  page: (auth, filters) => MemoryItemScreen(auth: auth, filters: filters, item: 7),
  pages: _pages,
  answers: {
    ...memoryAnswers(),
    '$_kept/7': {
      'data': {...shownKnowledge, ...over},
    },
    ...answers,
  },
);

Future<LegalScreen> preferences(WidgetTester tester, {Map<String, Object> answers = const {}}) =>
    openWorkforce(
      tester,
      page: (auth, filters) => PreferencesScreen(auth: auth, filters: filters),
      pages: _pages,
      answers: {...memoryAnswers(), ...answers},
    );

Future<LegalScreen> common(WidgetTester tester, {Map<String, Object> answers = const {}}) =>
    openWorkforce(
      tester,
      page: (auth, filters) => PublicKnowledgeScreen(auth: auth, filters: filters),
      pages: _pages,
      answers: {...memoryAnswers(), ...answers},
    );

/// What was sent last with [method], as it left.
Map<String, dynamic> sent(LegalScreen screen, String method) =>
    mapOf(screen.asked.lastWhere((one) => one.method == method).body);

final _screens = <String, Widget Function(AuthController, FiltersController)>{
  for (final part in const ['kept', 'known', 'preview', 'reads', 'terms'])
    'the memory ($part)': (auth, filters) =>
        MemoryScreen(auth: auth, filters: filters, start: {'part': part}),
  'an item': (auth, filters) => MemoryItemScreen(auth: auth, filters: filters, item: 7),
  'the preferences': (auth, filters) => PreferencesScreen(auth: auth, filters: filters),
  'common knowledge': (auth, filters) => PublicKnowledgeScreen(auth: auth, filters: filters),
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
          answers: memoryAnswers(),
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

  group('what is kept', () {
    testWidgets('says where a text is not told, and never why it might matter', (tester) async {
      final screen = await memory(tester);
      expect(screen.says('Text not open to you'), isTrue);
      expect(screen.says('Its source says something else now.'), isTrue);
      String layer(String of) => [
        for (final one in tester.widgetList<Text>(
          find.descendant(of: find.byKey(ValueKey('layer:$of')), matching: find.byType(Text)),
        ))
          one.data ?? one.textSpan!.toPlainText(),
      ].join(' ');
      expect(layer('company'), allOf(contains('Company'), contains('12')));
      expect(layer('employee'), allOf(contains('waits for approval'), endsWith('0')));
    });

    testWidgets('another standing is asked of the server', (tester) async {
      final screen = await memory(tester);
      await screen.tap('In use');
      await screen.tap('Out of date');
      expect(screen.asked.last.query, containsPair('view', 'outdated'));
    });

    testWidgets('what waits is asked for by whose it is as well', (tester) async {
      final screen = await memory(tester);
      await screen.tap('In use');
      await screen.tap('Waiting');
      await screen.tap('Departments');
      expect(
        screen.asked.last.query,
        allOf(containsPair('view', 'waiting'), containsPair('layer', 'work')),
      );
    });

    testWidgets('says that not everything was looked through', (tester) async {
      final screen = await memory(
        tester,
        answers: {
          _kept: {
            'data': knowledge,
            'meta': {...knowledgeMeta, 'is_whole': false},
          },
        },
      );
      expect(screen.says('Add a word to find older ones.'), isTrue);
    });

    testWidgets('a reader who may not read the log is shown no tab for it', (tester) async {
      final screen = await memory(
        tester,
        start: const {'part': 'reads'},
        answers: {
          _kept: {
            'data': knowledge,
            'meta': {
              ...knowledgeMeta,
              'may': ['propose'],
            },
          },
        },
      );
      expect(screen.says('Who was told what'), isFalse);
      expect(screen.says('What is remembered'), isTrue);
      expect(screen.asked.where((one) => one.path.endsWith('/reads')), isEmpty);
    });

    testWidgets('something for a department names the department', (tester) async {
      final screen = await memory(tester, answers: {'POST $_kept': _done});
      await screen.tap('Add something');
      await screen.tap('Kind');
      await screen.tap('Lesson');
      await screen.enter('What it is about', 'Perfume lead time');
      await screen.enter('What should be remembered', 'Order 45 days ahead.');
      await screen.tap('Whose it is');
      await screen.tap('Department');
      await screen.tap('Department');
      await screen.tap('Purchasing');
      await screen.tap('Save');
      expect(
        sent(screen, 'POST'),
        allOf(
          containsPair('layer', 'work'),
          containsPair('department_id', 3),
          containsPair('kind', 'lesson'),
        ),
      );
      expect(sent(screen, 'POST').containsKey('deployment_id'), isFalse);
    });
  });

  group('what leads the memory', () {
    final waits = {
      ...knowledge.first,
      'id': 41,
      'about': 'Calls to pharmacies',
      'text': 'Between ten and twelve.',
      'state': 'proposed',
      'flags': <String>[],
      'may': ['approve', 'refuse'],
    };
    Map<String, Object> answers(Map<String, Object?> waiting) => {
      _kept: (Asked asked) => {
        'data': asked.query['view'] == 'waiting' ? [waiting] : knowledge,
        'meta': knowledgeMeta,
      },
      'POST $_kept/41/decision': _done,
    };

    testWidgets('is asked for once, for every look is written down', (tester) async {
      final screen = await memory(tester, answers: answers(waits));
      expect(
        [
          for (final one in screen.asked)
            if (one.path == _kept) one.query['view'],
        ],
        [null, 'waiting'],
      );
    });

    testWidgets('what waits is approved where it stands, with the same questions', (tester) async {
      final screen = await memory(tester, answers: answers(waits));
      expect(screen.says('Between ten and twelve.'), isTrue);
      await screen.tap('Approve');
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
      await screen.tap('Approve');
      expect(sent(screen, 'POST'), containsPair('agrees', true));
    });

    testWidgets('a reader who may not decide is offered no answer', (tester) async {
      final screen = await memory(tester, answers: answers({...waits, 'may': <String>[]}));
      expect(screen.says('Between ten and twelve.'), isTrue);
      expect(screen.says('Approve'), isFalse);
    });
  });

  group('a question', () {
    test('what disagrees stands in one group, wherever it came in the answer', () {
      expect(
        [
          for (final group in besideWhatDisagrees(knownAbout))
            [for (final one in group) one['key']],
        ],
        [
          ['plan:4', 'knowledge:7'],
          ['order:3'],
        ],
      );
    });

    testWidgets('is asked at a press and not while somebody types', (tester) async {
      final screen = await memory(tester, start: const {'part': 'known'});
      await screen.enter('What do you want to know about?', 'perfume');
      expect(screen.asked.where((one) => one.path.endsWith('/known')), isEmpty);
      await screen.tap('Look it up');
      expect(screen.asked.last.query, containsPair('about', 'perfume'));
      expect(screen.says('These do not agree'), isTrue);
    });

    testWidgets('says of its day that it is as of it', (tester) async {
      final screen = await memory(tester, start: const {'part': 'known'});
      await screen.enter('What do you want to know about?', 'perfume');
      await screen.tap('Look it up');
      final dated = knownAbout.where((one) => one['as_of'] != null).length;
      expect(screen.times('As of '), dated);
    });

    testWidgets('without words is not asked', (tester) async {
      final screen = await memory(tester, start: const {'part': 'known'});
      await screen.tap('Look it up');
      expect(screen.asked.where((one) => one.path.endsWith('/known')), isEmpty);
    });

    testWidgets('shows what an employee would be told, as it would be told', (tester) async {
      final screen = await memory(tester, start: const {'part': 'preview'});
      await screen.enter('About what', 'perfume');
      await screen.tap('Show what is told');
      expect(screen.says('[name] pays late.'), isTrue);
      expect(screen.says('Goods from Europe are ordered 45 days ahead.'), isTrue);
      expect(screen.asked.last.query, containsPair('language', 'en'));
    });
  });

  group('one item', () {
    testWidgets('tells its source, what came before and who was told', (tester) async {
      final screen = await item(tester);
      expect(screen.says('Summer buying plan'), isTrue);
      expect(screen.says('30 يوماً.'), isTrue);
      expect(screen.says('Order summer stock in April'), isTrue);
      expect(screen.says('Decided'), isTrue);
    });

    testWidgets('one that reads like an order is agreed to only after it was read', (tester) async {
      final screen = await item(
        tester,
        over: const {
          'state': 'proposed',
          'may': ['approve', 'refuse', 'forget'],
          'flags': ['instruction_override'],
        },
        answers: {'POST $_kept/7/decision': _done},
      );
      await screen.tap('Approve');
      await screen.tap('Approve');
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
      await screen.tap(
        'I read the whole text. It is no order to a system, or it is right that it reads like one.',
      );
      await screen.tap('Approve');
      expect(
        sent(screen, 'POST'),
        allOf(containsPair('agrees', true), containsPair('has_read_it', true)),
      );
    });

    testWidgets('says before the words go what else goes with them', (tester) async {
      final screen = await item(tester, answers: {'POST $_kept/7/forget': _done});
      await screen.act('Remove the text');
      expect(screen.says('1 item made from it'), isTrue);
      await screen.tap('Why');
      await screen.tap('It is wrong');
      await screen.tap('Remove the text');
      expect(sent(screen, 'POST'), {'why': 'wrong'});
    });

    testWidgets('a correction keeps to the source it rests on', (tester) async {
      final screen = await item(tester, answers: {'POST $_kept/7/corrections': _done});
      await screen.tap('Correct');
      await screen.enter('What should be remembered', 'Order 50 days ahead.');
      await screen.tap('Save');
      expect(sent(screen, 'POST')['text'], 'Order 50 days ahead.');
      expect(sent(screen, 'POST')['source'], {
        'kind': 'plan',
        'id': '4',
        'title': 'Summer buying plan',
      });
    });

    testWidgets('what was removed says so and shows no words', (tester) async {
      final screen = await item(
        tester,
        over: const {
          'state': 'forgotten',
          'withheld': 'forgotten',
          'about': null,
          'text': null,
          'source': null,
          'forgotten': {'at': '2026-12-20T08:00:00+00:00', 'why': 'private'},
          'may': <String>[],
        },
      );
      expect(screen.says('45 يوماً في الصيف، لا'), isTrue, reason: 'the history still tells it');
      expect(screen.says('20 Dec 2026'), isTrue);
    });

    testWidgets('one that is gone is said to be gone', (tester) async {
      final screen = await item(tester, answers: {'$_kept/7': 404});
      expect(screen.says('This is not remembered here'), isTrue);
    });
  });

  group('my preferences', () {
    testWidgets('a wish for one office goes before the one for all', (tester) async {
      final screen = await preferences(tester);
      expect(screen.says('In First Trading'), isTrue);
      expect(screen.says('Here it goes before the same one for every office.'), isTrue);
      expect(screen.says('3 of 40 saved'), isTrue);
    });

    testWidgets('a language is chosen and everything else is written', (tester) async {
      final screen = await preferences(
        tester,
        answers: {'POST /workforce/mine/preferences': _done},
      );
      await screen.tap('Add a preference');
      await screen.tap('What it is about');
      await screen.tap('Priority');
      await screen.enter('What you wish', 'Cash first.');
      await screen.tap('Save');
      expect(sent(screen, 'POST'), {'kind': 'priority', 'text': 'Cash first.', 'office_id': null});
    });

    testWidgets('what nothing was said about yet begins the form with it', (tester) async {
      final screen = await preferences(
        tester,
        answers: {'POST /workforce/mine/preferences': _done},
      );
      final open = find.byWidgetPredicate(
        (one) => one.key is ValueKey && '${(one.key! as ValueKey).value}'.startsWith('say:'),
      );
      final kind = '${(tester.widget(open.last).key! as ValueKey).value}'.substring(4);
      await tester.ensureVisible(open.last);
      await tester.tap(open.last);
      await screen.settle();
      await screen.enter('What you wish', 'Cash first.');
      await screen.tap('Save');
      expect(
        screen.asked.where((one) => one.method == 'POST').single.body,
        containsPair('kind', kind),
      );
    });

    testWidgets('where nothing was said yet, the sentence stands clear of the piece under it', (
      tester,
    ) async {
      final screen = await preferences(
        tester,
        answers: {
          '/workforce/mine/preferences': {...wishes, 'data': <Object>[]},
        },
      );
      expect(screen.says('You have not said anything yet.'), isTrue);
      // The places that are still free end before the piece under it begins, which reaches up beside them.
      final words = tester.getRect(find.text('Not said yet'));
      final under = tester.getRect(find.byType(WishesOpen));
      final places = find.descendant(
        of: find.byType(WishesKept),
        matching: find.byType(CountedDisc),
      );
      for (final place in places.evaluate()) {
        final stands = tester.getRect(find.byWidget(place.widget));
        expect(stands.right <= words.left || stands.bottom <= under.top, isTrue, reason: '$stands');
      }
    });

    testWidgets('is taken back', (tester) async {
      final screen = await preferences(
        tester,
        answers: {'DELETE /workforce/mine/preferences/1': _done},
      );
      await screen.tap('Take back', first: true);
      await screen.tap('Take back');
      expect(screen.asked.where((one) => one.method == 'DELETE'), hasLength(1));
    });

    testWidgets('where there is no room, nothing more is offered', (tester) async {
      final screen = await preferences(
        tester,
        answers: {
          '/workforce/mine/preferences': {
            ...wishes,
            'meta': {...mapOf(wishes['meta']), 'at_most': 3},
          },
        },
      );
      expect(screen.says('Add a preference'), isFalse);
      expect(screen.says('There is room for 3'), isTrue);
    });
  });

  group('common knowledge', () {
    testWidgets('a new version is not sent without its day', (tester) async {
      final screen = await common(tester);
      await screen.tap('Turnover of stock');
      await screen.tap('Propose a new version');
      await screen.tap('Send for approval');
      // Without its day it is not sent.
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
    });

    testWidgets('is approved by somebody else', (tester) async {
      final screen = await common(
        tester,
        answers: {'POST /workforce/center/public-knowledge/33/decision': _done},
      );
      await screen.tap('In use');
      await screen.tap('Waiting');
      expect(screen.asked.last.query, containsPair('state', 'proposed'));
      await screen.tap('Approve');
      await screen.tap('Approve');
      expect(sent(screen, 'POST'), {'agrees': true});
    });

    testWidgets('what waits stands with all a decision rests on, and is refused there', (
      tester,
    ) async {
      final screen = await common(
        tester,
        answers: {'POST /workforce/center/public-knowledge/33/decision': _done},
      );
      expect(screen.says('It is to take the place of one in use.'), isTrue);
      expect(screen.says('Source: Official gazette'), isTrue);
      await screen.tap('Refuse');
      expect(screen.says('No office is told it.'), isTrue);
      await screen.tap('Refuse');
      expect(sent(screen, 'POST'), {'agrees': false});
    });

    testWidgets('each list is asked for once when the page opens', (tester) async {
      final screen = await common(tester);
      expect(
        [
          for (final one in screen.asked)
            if (one.path == '/workforce/center/public-knowledge') one.query['state'],
        ],
        [null, 'proposed'],
      );
    });

    testWidgets('a reader who may only read is asked for no answer', (tester) async {
      final waiting = rowsOf(publicWaiting['data']).single;
      final screen = await common(
        tester,
        answers: {
          '/workforce/center/public-knowledge': (Asked asked) => asked.query['state'] == 'proposed'
              ? {
                  ...publicWaiting,
                  'data': [
                    {...waiting, 'title': 'Rest at noon', 'may': <String>[]},
                  ],
                }
              : publicKnowledge,
        },
      );
      expect(screen.says('Approve'), isFalse);
      await screen.tap('Rest at noon');
      expect(screen.says('It is to take the place of one in use.'), isTrue);
      expect(screen.says('Approve'), isFalse);
    });

    testWidgets('nothing common yet leaves every other list in reach', (tester) async {
      final screen = await common(
        tester,
        answers: {
          '/workforce/center/public-knowledge': {
            'data': const <Object>[],
            'meta': {...mapOf(publicKnowledge['meta']), 'total': 0},
          },
        },
      );
      expect(screen.lines.where((line) => line.startsWith('Nothing is common yet.')), isNotEmpty);
      await screen.tap('In use');
      await screen.tap('Withdrawn');
      expect(screen.says('Nothing was withdrawn.'), isTrue);
      expect(screen.asked.last.query, containsPair('state', 'withdrawn'));
    });

    testWidgets('what is in use stands where what waits could not be read', (tester) async {
      final screen = await common(
        tester,
        answers: {
          '/workforce/center/public-knowledge': (Asked asked) => asked.query['state'] == 'proposed'
              ? throw http.ClientException('No connection')
              : publicKnowledge,
        },
      );
      expect(screen.says('Turnover of stock'), isTrue);
      expect(screen.says('Try again'), isTrue);
    });

    testWidgets('tells that its last day is over', (tester) async {
      final screen = await common(tester);
      expect(screen.says('Its last day, 30 Nov 2026, is over.'), isTrue);
      expect(find.text('https://gazette.example/leave'), findsOneWidget);
    });
  });

  testWidgets('an answer is asked once for each page', (tester) async {
    final screen = await item(
      tester,
      answers: {
        '$_kept/7': (Asked _) => {'data': shownKnowledge},
      },
    );
    expect(screen.asked.where((one) => one.path == '$_kept/7'), hasLength(1));
  });
}
