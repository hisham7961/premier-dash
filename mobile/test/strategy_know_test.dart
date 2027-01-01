import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';

/// Every page of the piece, so that a link of one to another leads there.
const _pages = {
  'strategy.onboarding': 'open',
  'strategy.knowledge': 'open',
  'strategy.assets': 'open',
  'strategy.brands': 'open',
  'strategy.brand': 'open',
};

/// The answers of the server to every page of the piece.
Map<String, Object> _answers() => {
  '$_at/profile/choices': centerAnswer('profile-choices'),
  '$_at/profile': centerAnswer('profile'),
  '$_at/profile/draft': centerAnswer('profile-draft'),
  '$_at/profile/versions': centerAnswer('profile-versions'),
  '$_at/profile/versions/1': centerAnswer('profile-versions-one'),
  '$_at/profile/questions': centerAnswer('profile-questions'),
  '$_at/profile/evidence': centerAnswer('profile-evidence'),
  '$_at/facts': centerAnswer('facts'),
  '$_at/facts/2': centerAnswer('facts-one'),
  '$_at/brands': centerAnswer('brands'),
  '$_at/brands/1': centerAnswer('brands-one'),
  '$_at/offers': centerAnswer('offers'),
  '$_at/offers/4': centerAnswer('offers-one'),
  '$_at/assets': centerAnswer('assets'),
  '$_at/assets/1': centerAnswer('assets-one'),
  '$_at/papers': {'data': <dynamic>[]},
};

/// The names of the codes for somebody who may read and not write.
Map<String, dynamic> _onlyReads() {
  final choices = centerAnswer('profile-choices');
  (choices['data'] as Map)['may'] = {'profile': false, 'assets': false};

  return choices;
}

Map<String, dynamic> _changed(String name, Map<String, Object?> over) {
  final answer = centerAnswer(name);
  (answer['data'] as Map).addAll(over);

  return answer;
}

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  String locale = 'en',
  Size size = const Size(390, 6000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

void main() {
  group('every page', () {
    const pages = <(String, Map<String, String>)>[
      ('strategy.onboarding', {}),
      ('strategy.knowledge', {}),
      ('strategy.knowledge', {'tab': 'waiting'}),
      ('strategy.knowledge', {'tab': 'version'}),
      ('strategy.knowledge', {'fact': '2'}),
      ('strategy.knowledge', {'version': '1'}),
      ('strategy.assets', {}),
      ('strategy.assets', {'by': 'brand'}),
      ('strategy.assets', {'asset': '1'}),
      ('strategy.brands', {}),
      ('strategy.brands', {'tab': 'offers'}),
      ('strategy.brands', {'tab': 'offers', 'offer': '4'}),
      ('strategy.brand', {'brand': '1'}),
    ];

    testWidgets('reads from right to left, narrow, with large text and in the dark', (
      tester,
    ) async {
      for (final (page, at) in pages) {
        final screen = await _open(
          tester,
          page,
          at: at,
          locale: 'ar',
          size: const Size(320, 14000),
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
      for (final (page, at) in pages) {
        final screen = await _open(
          tester,
          page,
          at: at,
          answers: {
            '$_at/profile/choices': {'data': _onlyReads()['data']},
          },
        );
        for (final act in const [
          'Actions',
          'Confirm',
          'Refuse',
          'Archive',
          'Correct',
          'Withdraw',
          'It is so',
          'This is right',
          'Add',
          'Add a statement',
          'Read it now',
          'Read the records',
          'Nobody knows',
          'Your answer',
          'Open the page',
        ]) {
          expect(screen.lines, isNot(contains(act)), reason: '$page $at');
        }
        expect(find.byType(Checkbox), findsNothing, reason: '$page $at');
        expect(find.byTooltip('Actions'), findsNothing, reason: '$page $at');
      }
    });
  });

  group('the profile', () {
    testWidgets('says how complete it is, what waits, and what nobody wrote yet', (tester) async {
      final screen = await _open(tester, 'strategy.knowledge');

      expect(screen.lines, contains('36%'));
      expect(screen.lines, contains('4 of 11 parts are written.'));
      expect(screen.lines, contains('9 statements to confirm'));
      expect(screen.lines, contains('1 matter where sources disagree'));
      expect(screen.says('0 brands to confirm'), isFalse);
      expect(screen.says('Open a second shop in Salmiya'), isTrue);
      expect(screen.lines, contains('Nothing is written yet.'));
    });

    testWidgets('tells what is withheld from what is missing', (tester) async {
      final screen = await _open(
        tester,
        'strategy.knowledge',
        answers: {
          '$_at/profile': _changed('profile', {
            'withheld': ['limits'],
            'how': {...(centerAnswer('profile')['data'] as Map)['how'] as Map, 'percent': null},
          }),
        },
      );

      expect(screen.times('What is here is not open to you.'), 1);
      expect(screen.lines, contains('Not known'));
      expect(screen.lines, isNot(contains('0%')));
    });

    testWidgets('shows what a statement rests on', (tester) async {
      final screen = await _open(tester, 'strategy.knowledge');
      await screen.tap('Retail');
      await screen.tap('What it rests on');

      final asked = screen.asked.last;
      expect(asked.path, '$_at/profile/evidence');
      expect(asked.query, containsPair('section', isNotEmpty));
      expect(asked.query, containsPair('key', isNotEmpty));
      expect(screen.says('Rana Haddad'), isTrue);
    });

    testWidgets('two sources that disagree both stand, and only what has evidence offers it', (
      tester,
    ) async {
      final before = (centerAnswer('profile')['data'] as Map)['sections'] as Map;
      final goal = (before['goals'] as List).single as Map;
      Map<String, Object?> says(String name, String standing, List<int> evidence, String? place) =>
          {
            ...goal,
            'value': {...goal['value'] as Map, 'name': name},
            'standing': standing,
            'evidence_ids': evidence,
            'market': place,
          };
      final screen = await _open(
        tester,
        'strategy.knowledge',
        answers: {
          '$_at/profile': _changed('profile', {
            'sections': {
              ...before,
              'goals': [
                says('A shop in Salmiya', 'owner_stated', [15], null),
                says('A shop in Hawally', 'conflicting', const [], 'KW'),
              ],
            },
          }),
        },
      );
      expect(screen.says('A shop in Salmiya'), isTrue);
      expect(screen.says('A shop in Hawally'), isTrue);
      expect(screen.says('Sources disagree'), isTrue);

      await screen.tap('A shop in Hawally');
      expect(screen.says('Kuwait'), isTrue);
      expect(screen.lines, isNot(contains('What it rests on')));
      await screen.tap('A shop in Salmiya');
      expect(screen.times('What it rests on'), 1);
      await screen.tap('What it rests on');
      expect(screen.asked.last.query, containsPair('key', goal['key']));
    });

    testWidgets('makes a version of what was shown, once, and says why it was refused', (
      tester,
    ) async {
      final answer = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'tab': 'version'},
        answers: {'POST $_at/profile/versions': (Asked _) => answer.future},
      );
      await screen.tap('Make the version');
      await screen.enter('Note', 'The season');
      await tester.tap(find.text('Make the version').last);
      await tester.pump();
      await tester.tap(find.text('Make the version').last, warnIfMissed: false);
      await screen.settle();
      expect(_sent(screen), hasLength(1));
      expect(_sent(screen).single.body, {
        'seal': (centerAnswer('profile-draft')['data'] as Map)['seal'],
        'note': 'The season',
      });

      answer.complete((
        422,
        {
          'message': 'Refused',
          'problems': ['strategy_profile_moved'],
          'details': [
            {'en': 'Something changed since you read this.', 'ar': 'تغيّر شيء منذ قرأت هذا.'},
          ],
        },
      ));
      await screen.settle();
      expect(screen.lines, contains('Something changed since you read this.'));
    });

    testWidgets('closed to this reader, it says that and not that it is empty', (tester) async {
      final screen = await _open(tester, 'strategy.knowledge', answers: {'$_at/profile': 403});

      expect(screen.says('Nothing is written yet.'), isFalse);
      expect(screen.says('%'), isFalse);
    });
  });

  group('the statements', () {
    testWidgets('that wait are asked for first and are decided together', (tester) async {
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'tab': 'waiting'},
        answers: {
          'POST $_at/facts/decisions': {
            'data': {
              'done': [2],
              'refused': [
                {
                  'id': 3,
                  'problems': ['conflict'],
                  'details': [
                    {'en': 'Another source disagrees.', 'ar': 'مصدر آخر يخالف.'},
                  ],
                },
              ],
            },
          },
        },
      );
      expect(screen.asked.last.query, containsPair('state', 'proposed'));

      await tester.tap(find.byType(Checkbox).at(1));
      await tester.pump();
      await tester.tap(find.byType(Checkbox).at(3));
      await tester.pump();
      expect(screen.lines, contains('2 chosen'));
      await screen.tap('Confirm');

      final body = _sent(screen).single.body! as Map;
      expect(body['decisions'], hasLength(2));
      expect((body['decisions'] as List).first, containsPair('is_so', true));
      // What it did not take is said, though it took the other.
      expect(screen.lines, contains('Another source disagrees.'));
      expect(screen.lines, contains('1 confirmed.'));
    });

    testWidgets('that disagree stand side by side, and one of them is right', (tester) async {
      final facts = centerAnswer('facts-conflicts');
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'state': 'conflicts'},
        answers: {
          '$_at/facts': facts,
          'POST $_at/facts/decisions': {
            'data': {
              'done': [1],
              'refused': <dynamic>[],
            },
          },
        },
      );
      expect(screen.asked.last.query, containsPair('state', 'conflicts'));
      expect(screen.times('This is right'), (facts['data'] as List).length);

      await screen.tap('This is right');
      expect((_sent(screen).single.body! as Map)['decisions'], isNotEmpty);
    });

    testWidgets('one of them, refused with a reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'fact': '2'},
        answers: {
          'POST $_at/facts/decisions': {
            'data': {
              'done': [2],
              'refused': <dynamic>[],
            },
          },
        },
      );
      expect(screen.lines, contains('KWD'));
      expect(screen.lines, contains('Currency of the books'));
      expect(screen.lines, contains('Is not named in them.'));

      await screen.tap('Actions');
      await screen.tap('Refuse');
      await screen.enter('Reason', 'The books changed');
      await screen.tap('Refuse');
      expect(_sent(screen).single.body, {
        'decisions': [
          {'id': 2, 'is_so': false},
        ],
        'because': 'The books changed',
      });
    });

    testWidgets('rests on a paper that has a name, by its title or its file', (tester) async {
      Map<String, dynamic> paper(int id, String? title, String? file) => {
        'id': id,
        'title': title,
        'file_name': file,
      };
      final unnamed = paper(3, null, null);
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'fact': '2'},
        answers: {
          '$_at/facts/2': _changed('facts-one', {'state': 'confirmed'}),
          '$_at/papers': {
            'data': [paper(1, 'Trade licence', 'a.pdf'), paper(2, null, 'prices.pdf'), unnamed],
          },
        },
      );
      await screen.tap('Correct');
      await screen.tap('What can be added later');
      await screen.tap('Rests on this paper');
      expect(screen.says('Trade licence'), isTrue);
      expect(screen.says('prices.pdf'), isTrue);
      expect(screen.says('null'), isFalse);
    });

    testWidgets(
      'a limit in money asks for its currency beside it, a market whether it may be named',
      (tester) async {
        final screen = await _open(
          tester,
          'strategy.knowledge',
          answers: {
            'POST $_at/facts': _changed('facts-one', {'id': 77}),
          },
        );
        await screen.tap('Add a statement');
        await screen.tap('Part of the profile');
        await screen.tap('Markets');
        expect(screen.says('May be used in public searches'), isTrue);
        expect(screen.says('What can be added later'), isFalse);

        await screen.tap('Markets');
        await screen.tap('Limits');
        await screen.tap('Kind');
        await screen.tap('Budget for growth');
        await screen.enter('Amount', '60000');
        await screen.enter('Currency', 'kwd');
        await screen.tap('Add it');
        expect(_sent(screen).single.body, {
          'section': 'limits',
          'value': {'kind': 'budget', 'amount': '60000', 'currency': 'KWD'},
        });
      },
    );

    testWidgets('corrected, the one in its place is the one that is read', (tester) async {
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'fact': '2'},
        answers: {
          '$_at/facts/2': _changed('facts-one', {'state': 'confirmed'}),
          'POST $_at/facts': _changed('facts-one', {'id': 77, 'value': 'AED'}),
          '$_at/facts/77': _changed('facts-one', {'id': 77, 'value': 'AED'}),
        },
      );
      await screen.tap('Correct');
      await screen.enter('Currency of the books', 'aed');
      await screen.tap('Correct it');

      expect(
        _sent(screen).single.body,
        allOf(
          containsPair('value', 'AED'),
          containsPair('key', 'currency'),
          containsPair('instead_of', 2),
        ),
      );
      expect(screen.asked.last.path, '$_at/facts/77');
      expect(screen.lines, contains('AED'));
    });

    testWidgets('one that is not there says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'fact': '9'},
        answers: {'$_at/facts/9': 404},
      );

      expect(screen.lines, contains('This is not here'));
    });
  });

  group('the registers', () {
    testWidgets('say what the company is to a brand, and that nothing proves it', (tester) async {
      final screen = await _open(tester, 'strategy.brand', at: const {'brand': '1'});

      expect(screen.lines, contains('Dune Rose'));
      expect(screen.says('Agreed by phone in October'), isTrue);
      expect(screen.lines, contains('No proof named'));
      expect(screen.lines, contains('Not proven'));
    });

    testWidgets('keep what is asked for a product apart from what was paid', (tester) async {
      final screen = await _open(
        tester,
        'strategy.brands',
        at: const {'tab': 'offers', 'offer': '4'},
      );

      expect(screen.says('12.500 KWD per piece'), isTrue);
      expect(screen.lines, contains('Not linked to a product of the books.'));
    });

    testWidgets('empty, and empty because something is chosen, are two things', (tester) async {
      const nothing = {
        'data': <dynamic>[],
        'meta': {'total': 0, 'page': 1, 'pages': 1, 'last_page': 1, 'per_page': 50},
      };
      var screen = await _open(tester, 'strategy.brands', answers: {'$_at/brands': nothing});
      expect(screen.lines, contains('No brand was entered or found yet.'));
      expect(screen.lines, contains('Start the onboarding'));

      screen = await _open(
        tester,
        'strategy.brands',
        at: const {'state': 'refused'},
        answers: {'$_at/brands': nothing},
      );
      expect(screen.lines, contains('No brand fits what is chosen.'));
      expect(screen.asked.last.query, containsPair('state', 'refused'));
    });

    testWidgets(
      'open on what is in use and what waits, and ask for every state once all is shown',
      (tester) async {
        for (final (page, at, register) in const [
          ('strategy.brands', <String, String>{}, 'brands'),
          ('strategy.brands', {'tab': 'offers'}, 'offers'),
          ('strategy.assets', <String, String>{}, 'assets'),
        ]) {
          Iterable<String?> states(LegalScreen screen) => screen.asked
              .where((one) => one.path == '$_at/$register')
              .map((one) => '${one.query['state']}');

          var screen = await _open(tester, page, at: at);
          expect(states(screen), ['alive']);
          expect(screen.narrowedTo('State'), 'In use and waiting');
          await screen.widen('State');
          expect(states(screen), ['alive', 'all']);
          // The choice stays on the line under its own name, so the reader can narrow it again, and it
          // stands for nothing in particular, because it is not narrowed to anything.
          expect(screen.narrowedTo('State'), 'State');

          // What a link asks for holds, and all of it is all of it from there as well.
          screen = await _open(tester, page, at: {...at, 'state': 'refused'});
          expect(states(screen), ['refused']);
          await screen.widen('State');
          expect(states(screen), ['refused', 'all']);
        }
      },
    );

    testWidgets(
      'keep what narrows them where they could not be read, and nothing where they are closed',
      (tester) async {
        var screen = await _open(tester, 'strategy.brands', answers: {'$_at/brands': 500});
        expect(screen.lines, contains('Try again'));
        final asked = screen.asked.where((one) => one.path == '$_at/brands').length;
        await screen.widen('State');
        final after = screen.asked.where((one) => one.path == '$_at/brands');
        expect(after.length, greaterThan(asked));
        expect(after.last.query['state'], 'all');

        screen = await _open(tester, 'strategy.brands', answers: {'$_at/brands': 403});
        expect(screen.lines, contains('Not permitted'));
        expect(screen.says('In use and waiting'), isFalse);
      },
    );

    testWidgets('name the days of what was paid inside the sentence', (tester) async {
      for (final (locale, days, sentence) in const [
        (
          'en',
          {'start': '2026-01-01', 'end': '2026-01-31'},
          'From sales of 1 Jan 2026 – 31 Jan 2026.',
        ),
        ('en', {'start': '2026-01-01', 'end': '2026-01-01'}, 'From sales of 1 Jan 2026.'),
        (
          'ar',
          {'start': '2026-01-01', 'end': '2026-01-31'},
          'من مبيعات 1 يناير 2026 – 31 يناير 2026.',
        ),
        ('ar', {'start': '2026-01-01', 'end': '2026-01-01'}, 'من مبيعات 1 يناير 2026.'),
      ]) {
        final screen = await _open(
          tester,
          'strategy.brands',
          at: const {'tab': 'offers', 'offer': '4'},
          answers: {
            '$_at/offers/4': _changed('offers-one', {
              'realized': {'days': days, 'books': <dynamic>[]},
            }),
          },
          locale: locale,
        );
        expect(screen.says(sentence), isTrue, reason: sentence);
      }
    });

    testWidgets('an address is read again on request and is not opened for it', (tester) async {
      final screen = await _open(
        tester,
        'strategy.assets',
        at: const {'asset': '1'},
        answers: {
          'POST $_at/assets/1/look': {'data': <String, dynamic>{}},
        },
      );
      expect(screen.says('https://www.dunerose.example/kw/'), isTrue);

      await screen.tap('Actions');
      await screen.tap('Read it now');
      expect(_sent(screen).single.path, '$_at/assets/1/look');
      expect(screen.says('The page is being read.'), isTrue);
    });
  });

  group('getting to know the company', () {
    testWidgets('asks what is open first, and that nobody knows is an answer', (tester) async {
      final screen = await _open(
        tester,
        'strategy.onboarding',
        at: const {'question': 'identity.legal_name'},
        answers: {
          'POST $_at/facts': {
            'data': <String, dynamic>{'id': 80},
          },
        },
      );
      expect(screen.lines, contains('8 of 26 questions are settled'));

      await screen.tap('Nobody knows');
      expect(_sent(screen).single.body, {
        'section': 'identity',
        'key': 'legal_name',
        'is_unknown': true,
      });
    });

    testWidgets('a settled question says what was found beside it and nobody has confirmed', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.onboarding');
      expect(screen.lines, contains('4 findings to confirm'));

      await screen.tap('Settled');
      expect(screen.lines, contains('3 findings to confirm'));
    });

    testWidgets('reads the records and says what could not be read', (tester) async {
      final screen = await _open(
        tester,
        'strategy.onboarding',
        answers: {
          'POST $_at/profile/look': {
            'data': {
              'new': 0,
              'known': 12,
              'turned_down': 0,
              'could_not': [
                {'key': 'x', 'text': 'Stock is not open.', 'text_ar': 'المخزون غير متاح.'},
              ],
            },
          },
        },
      );
      await screen.tap('Read the records');

      expect(screen.lines, contains('Nothing new was found. Known already: 12.'));
      expect(screen.says('Stock is not open.'), isTrue);
    });
  });

  group('a record that waits', () {
    testWidgets('is refused on its own page with a reason, and the reason is sent', (tester) async {
      final screen = await _open(
        tester,
        'strategy.brand',
        at: const {'brand': '1'},
        answers: {
          '$_at/brands/1': _changed('brands-one', {'state': 'proposed'}),
          'POST $_at/brands/decisions': {
            'data': {
              'done': [1],
              'refused': <dynamic>[],
            },
          },
        },
      );
      // Why it was found is said where it is asked, and nowhere else.
      expect(screen.times('Sold in the last twelve months'), 1);
      await screen.tap('It is not so');
      expect(_sent(screen), isEmpty);
      await screen.enter('Reason', 'We never sold it');
      await screen.tap('Refuse');
      expect(_sent(screen).single.body, {
        'what': 'refuse',
        'ids': [1],
        'because': 'We never sold it',
      });
    });

    testWidgets('says to who may only read that it waits and why it was found', (tester) async {
      for (final (page, at, path, name) in const [
        ('strategy.brand', {'brand': '1'}, 'brands/1', 'brands-one'),
        ('strategy.brands', {'tab': 'offers', 'offer': '4'}, 'offers/4', 'offers-one'),
        ('strategy.assets', {'asset': '1'}, 'assets/1', 'assets-one'),
      ]) {
        final screen = await _open(
          tester,
          page,
          at: at,
          answers: {
            '$_at/profile/choices': _onlyReads(),
            '$_at/$path': _changed(name, {
              'state': 'proposed',
              'why': [
                {'text': 'It was named on a page.', 'text_ar': 'ذُكر في صفحة.'},
              ],
            }),
          },
        );
        expect(screen.says('Waits for confirmation'), isTrue, reason: page);
        expect(screen.lines, contains('It was named on a page.'), reason: page);
        expect(screen.lines, isNot(contains('It is not so')), reason: page);
      }
    });

    testWidgets('a version leads to the registers it holds nothing of', (tester) async {
      final answer = centerAnswer('profile-versions-one');
      ((answer['data'] as Map)['sections'] as Map)['brands'] = <dynamic>[];
      final screen = await _open(
        tester,
        'strategy.knowledge',
        at: const {'version': '1'},
        answers: {'$_at/profile/versions/1': answer},
      );
      await screen.tap('Parts with nothing in them');
      expect(screen.says('Open the list'), isTrue);
    });

    testWidgets('a company about which nothing waits says so once it has a version', (
      tester,
    ) async {
      for (final (version, isSaid) in [
        (null, false),
        ({'id': 1, 'version': 1, 'made_at': '2026-11-30T08:00:00Z', 'made_by': null}, true),
      ]) {
        final answer = centerAnswer('profile');
        final data = answer['data'] as Map;
        data['version'] = version;
        data['changes_since'] = {'count': 0, 'hidden': 0};
        (data['how'] as Map)['waiting'] = {
          for (final key in ((data['how'] as Map)['waiting'] as Map).keys) key: 0,
        };
        final screen = await _open(tester, 'strategy.knowledge', answers: {'$_at/profile': answer});
        expect(screen.says('Nothing waits. Everything that was found has been decided.'), isSaid);
      }
    });
  });
}
