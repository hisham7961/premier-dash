/// The sheet of the law and what is being prepared beside it, on a handset: each is an answer of its own,
/// and one that does not come takes nothing from the other.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_advice.dart' show en;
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
}
