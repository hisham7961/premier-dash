/// The sheet of the law and what is being prepared beside it, on a handset: each is an answer of its own,
/// and one that does not come takes nothing from the other.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/data/file_source.dart' show ChosenFile;
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_advice.dart' show en;
import 'legal_papers.dart' show both, fileHere, handsOver;
import 'legal_screen.dart';

const _kuwait = {'id': 1, 'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت', 'level': 'country'};

const Json _onRecord = {
  'data': [
    {
      'id': 3,
      'title': 'Example taxes',
      'title_ar': 'ضرائب للمثال',
      'jurisdiction': _kuwait,
      'standing': {'code': 'in_force', 'en': 'In force', 'ar': 'سارية'},
    },
  ],
};

const Json _inHand = {
  'data': [
    {
      'pack': {'id': 4, 'title': 'Example deposits', 'title_ar': 'ودائع للمثال'},
      'version': {'id': 41, 'version_label': '2027'},
      'place': _kuwait,
      'waiting': <Json>[],
    },
  ],
  'meta': {'total': 1},
};

void main() {
  testWidgets(
    'the sheet stands where what is being prepared did not come, and asks for that alone',
    (tester) async {
      Object inHand = 500;
      final page = await openLegalScreen(
        tester,
        LegalModule.rules,
        answers: {'/legal/packs': _onRecord, '/legal/packs/in-hand': (_) => inHand},
      );

      expect(page.says('Kuwait'), isTrue);
      expect(page.lines, containsAllInOrder([en('legal.law.onRecord'), '1']));
      expect(page.lines, containsAllInOrder([en('legal.law.inHand'), en('state.error')]));
      expect(page.says(en('legal.law.nothingInHand')), isFalse);

      inHand = _inHand;
      await page.tap(en('app.retry'));
      expect(page.says('Example deposits'), isTrue);
      expect(page.says(en('state.error')), isFalse);
    },
  );

  testWidgets('nobody preparing a rule is an answer, under the name of the piece', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.rules,
      answers: const {
        '/legal/packs': _onRecord,
        '/legal/packs/in-hand': {
          'data': <Json>[],
          'meta': {'total': 0},
        },
      },
    );

    expect(page.lines, containsAllInOrder([en('legal.law.inHand'), en('legal.law.nothingInHand')]));
  });

  testWidgets('a file is read first and shown, and the same file is brought in as a draft', (
    tester,
  ) async {
    const content = {
      'format': 'invented',
      'version': {'label': '2027'},
    };
    final file = fileHere('pack.json')..writeAsStringSync(jsonEncode(content));
    handsOver(ChosenFile(path: file.path, name: 'pack.json', bytes: file.lengthSync()));
    final page = await _withFile(tester, {
      'POST /legal/packs/import/preview': _found(),
      'POST /legal/packs/import': (201, _found()),
      '/legal/packs/5': {
        'data': {
          'id': 5,
          'title': 'Example savings',
          'title_ar': 'ادخار للمثال',
          'jurisdiction': _kuwait,
          'standing': {'code': 'nothing', ...both('Nothing on record', 'لا شيء مسجَّل')},
          'versions': <Json>[],
        },
      },
    });

    await page.tap(en('legal.law.bringIn'));
    await page.tap('Choose from files');
    expect(_sent(page), isEmpty, reason: 'choosing a file sends it nowhere');

    await page.send(en('legal.law.readFile'));
    expect(_sent(page).single.path, '/legal/packs/import/preview');
    expect(_sent(page).single.body, {'file': content});
    expect(page.says('Rate on deposits'), isTrue);
    expect(page.says('Added'), isTrue);

    await page.send(en('legal.law.bringInIt'));
    expect(_sent(page).last.path, '/legal/packs/import');
    expect(_sent(page).last.body, {'file': content});
    // Its subject opens once it is in.
    expect(page.asked.last.path, '/legal/packs/5');
    expect(page.says('Example savings'), isTrue);
  });

  testWidgets('a file with a rule that is refused says which and why, and is not brought in', (
    tester,
  ) async {
    final file = fileHere('pack.json')..writeAsStringSync('{}');
    handsOver(ChosenFile(path: file.path, name: 'pack.json', bytes: file.lengthSync()));
    final page = await _withFile(tester, {
      'POST /legal/packs/import/preview': (
        422,
        _found(
          refused: [
            {
              'key': 'deposit_rate',
              'title': 'Rate on deposits',
              'title_ar': 'نسبة الودائع',
              'problems': [both('It names no text of the law.', 'لا تذكر نصاً من القانون.')],
            },
          ],
        ),
      ),
    });

    await page.tap(en('legal.law.bringIn'));
    await page.tap('Choose from files');
    await page.send(en('legal.law.readFile'));

    expect(page.times('Rate on deposits'), 1);
    expect(page.says(en('legal.law.refused')), isTrue);
    expect(page.says('It names no text of the law.'), isTrue);
    expect(page.says(en('legal.law.bringInIt')), isFalse);
    expect(_sent(page).map((one) => one.path), ['/legal/packs/import/preview']);
  });
}

Iterable<Asked> _sent(LegalScreen page) => page.asked.where((one) => one.method == 'POST');

/// The page of the rules for whoever may write one, with these answers to a file.
Future<LegalScreen> _withFile(WidgetTester tester, Map<String, Object> answers) => openLegalScreen(
  tester,
  LegalModule.rules,
  permissions: const ['legal.view', 'legal.manage_jurisdictions'],
  answers: {'/legal/packs': _onRecord, '/legal/packs/in-hand': _inHand, ...answers},
);

/// What a file was found to hold: one rule that is new.
Json _found({List<Json> refused = const []}) => {
  'data': {
    'place': _kuwait,
    'pack': {'id': 5, 'title': 'Example savings', 'title_ar': 'ادخار للمثال', 'is_new': true},
    'version': {'id': 51, 'version_label': '2027', 'effective_from': '2027-01-01'},
    'compared_with': null,
    'rules': [
      {
        'key': 'deposit_rate',
        'title': 'Rate on deposits',
        'title_ar': 'نسبة الودائع',
        'kind': both('A rate', 'نسبة'),
        'change': {'code': 'added', ...both('Added', 'أُضيفت')},
      },
    ],
    'refused': refused,
    'texts_not_here': const <Object>[],
    'proposed_by_a_model': 0,
  },
  'meta': {'may_be_brought_in': refused.isEmpty},
};
