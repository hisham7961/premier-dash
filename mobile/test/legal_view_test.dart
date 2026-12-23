/// One country, one activity and one day, chosen once for every register of the center.
///
/// What is held here is that a page sends what its own answer follows and nothing else, says it in
/// words, and never calls an empty list an empty record while something is left out.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/legal_view.dart';
import 'package:premier_dashboard/state/legal_scope.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

const _everything = {ViewPart.place, ViewPart.activity, ViewPart.day};

Map<String, dynamic> _inbox([List<Map<String, dynamic>> items = const []]) => {
  'data': items,
  'meta': {
    'counts': {
      'total': items.length,
      'overdue': 0,
      'today': 0,
      'week': 0,
      'by_kind': <String, int>{},
    },
    'kinds': <dynamic>[],
    'total': items.length,
  },
};

/// No work that comes round again.
const _noRounds = {
  'data': <dynamic>[],
  'meta': {'cadences': <dynamic>[]},
};

void main() {
  group('the scope', () {
    final choices = ViewChoices(legalChoices());

    test('sends the parts a page follows, under the names the server narrows by', () {
      final scope = LegalScope()..setView(place: 3, activity: 'cosmetics', asOf: '2026-06-30');

      expect(scope.viewFor(const {ViewPart.place}), {'jurisdiction_id': '3'});
      expect(scope.viewFor(_everything), {
        'jurisdiction_id': '3',
        'activity_code': 'cosmetics',
        'as_of': '2026-06-30',
      });
      expect((LegalScope()..choosePlace(null)).viewFor(_everything), isEmpty);
    });

    test('a place taken off the register, or an activity off the list, stops being a choice', () {
      final scope = LegalScope()
        ..setView(place: 99, activity: 'taken_off', asOf: '2026-06-30')
        ..rememberChoices({1}, choices);

      expect(scope.viewFor(_everything), {'as_of': '2026-06-30'});
      // Another selection of companies has another list, because their own countries come first.
      expect(scope.choicesFor({1}), choices);
      expect(scope.choicesFor({1, 2}), isNull);
    });

    test('nothing of it outlives the reader who chose it', () {
      final scope = LegalScope()
        ..setView(place: 3, activity: 'cosmetics', asOf: '2026-06-30')
        ..rememberChoices({1}, choices)
        ..reset();

      expect(scope.viewFor(_everything), isEmpty);
      expect(scope.choicesFor({1}), isNull);
    });

    test('a part is known by the country it is in, however deep it lies', () {
      expect(choices.countryOf(5)?['id'], 3);
      expect([for (final place in choices.partsOf(3)) place['id']], [4, 5]);
      expect([for (final place in choices.countries) place['id']], [1, 2, 3]);
      expect(choices.countryOf(99), isNull);
    });
  });

  group('on a page', () {
    testWidgets('a country is chosen once, said in words, and sent with the question', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.inbox,
        answers: {
          '/legal/inbox': _inbox(),
          '/legal/standing-tasks': _noRounds,
          '/legal/choices/view': legalChoices(),
        },
      );
      Map<String, String> last() => page.asked.lastWhere((one) => one.path == '/legal/inbox').query;

      // Nothing is asked about places until somebody wants to choose one.
      expect(page.asked.where((one) => one.path == '/legal/choices/view'), isEmpty);
      expect(page.says('Every country'), isTrue);

      await page.tap('Every country');
      await page.tap('Every country');
      expect(page.says('Your companies have something on record there'), isTrue);
      await page.tap('United Arab Emirates');
      await page.tap('The whole country');
      await page.tap('Dubai');
      await page.tap('Apply');

      expect(last()['jurisdiction_id'], '4');
      expect(
        page.says(
          'What is recorded for the whole country is not counted here: United Arab Emirates.',
        ),
        isTrue,
      );
      expect(page.says('Nothing on record for what was chosen above.'), isTrue);

      await tester.tap(find.byTooltip('Show everything'));
      await page.settle();
      expect(last().containsKey('jurisdiction_id'), isFalse);
      expect(page.says('Nothing on record for what was chosen above.'), isFalse);
    });

    testWidgets('a list that cannot be read says so, and nothing is chosen', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.inbox,
        answers: {
          '/legal/inbox': _inbox(),
          '/legal/standing-tasks': _noRounds,
          '/legal/choices/view': 503,
        },
      );
      await page.tap('Every country');

      expect(page.says('Country'), isFalse);
      expect(page.asked.where((one) => one.path == '/legal/inbox'), hasLength(1));
    });

    testWidgets('in Arabic, at large text, nothing is left in English or turned round', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.inbox,
        answers: {
          '/legal/inbox': _inbox(),
          '/legal/standing-tasks': _noRounds,
          '/legal/choices/view': legalChoices(),
        },
        locale: 'ar',
        textScale: 1.5,
      );
      await page.tap('كل الدول');
      await page.tap('كل الدول');
      await page.tap('الإمارات العربية المتحدة');
      await page.tap('تطبيق');

      expect(page.says('الإمارات العربية المتحدة'), isTrue);
      expect(page.says('لا شيء مسجَّل لما اختير أعلاه.'), isTrue);
      expect(page.driftingFigures(), isEmpty);
    });
  });
}
