/// What an amount of the control tower is made of: the whole, each part of it, and what stands behind a part.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Bullet;
import 'package:premier_dashboard/ui/screens/legal/amount_parts_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

const _path = '/legal/entities/1/amounts/legal_cost_incurred';

Map<String, dynamic> _part(String name, String amount, String day) => {
  'name': name,
  'on': day,
  'dated': {'en': 'Spent on', 'ar': 'صُرف في'},
  'amount': money(amount),
  'references': {
    'rule_versions': {
      'state': 'named',
      'count': 2,
      'rows': [
        {'title': 'Renewal of a licence', 'to': '/legal/risks/1?entity=1'},
      ],
    },
    'evidence': {'state': 'withheld', 'count': 0, 'note': 'Papers are read with a grant.'},
    'transactions': {'state': 'counted', 'count': 3},
  },
};

Future<LegalScreen> _open(WidgetTester tester, Map<String, dynamic> made) => openLegalScreen(
  tester,
  LegalModule.thresholds,
  answers: {
    _path: {'data': made},
  },
  page: (auth, filters) => AmountPartsScreen(
    auth: auth,
    filters: filters,
    company: const {'id': 1, 'name': 'Example Trading'},
    amount: (key: 'legal_cost_incurred', label: 'costIncurred', part: 'cost_incurred'),
  ),
  permissions: const ['legal.view', 'legal.view_financial_exposure'],
);

void main() {
  testWidgets('the whole leads, and each part begins where the one before it ended', (
    tester,
  ) async {
    final page = await _open(tester, {
      'figure': money('1000.000'),
      'parts': [
        _part('Adviser fee', '700.000', '2026-12-19'),
        _part('Renewal fee', '300.000', '2026-11-01'),
      ],
      'more': 0,
    });

    final lead = page.lines.indexOf('Legal costs spent');
    expect(page.lines[lead + 1], '1,000.000 KWD');
    final steps = tester.widgetList<Bullet>(find.byType(Bullet)).toList();
    // The whole is cut where the parts end, and each of them stands in its place beneath.
    expect(
      [for (final one in steps) (one.from, one.value)],
      [(0, 700), (0, 300), (0, 700), (700, 1000)],
    );
    expect(page.says('Spent on 19 Dec 2026'), isTrue);
  });

  testWidgets('what stands behind a part is named, counted or said to be withheld', (tester) async {
    final page = await _open(tester, {
      'figure': money('700.000'),
      'parts': [_part('Adviser fee', '700.000', '2026-12-19')],
      'more': 4,
    });

    for (final words in ['Rules', 'Renewal of a licence', 'Papers are read with a grant.']) {
      expect(page.says(words), isTrue, reason: words);
    }
    expect(page.says('3'), isTrue, reason: 'the lines of the books are counted');
    expect(page.says('4'), isTrue, reason: 'what is not listed is counted');
  });

  testWidgets('a figure nothing was added to says so', (tester) async {
    final page = await _open(tester, {
      'figure': money('700.000'),
      'parts': const <Map<String, dynamic>>[],
      'more': 0,
    });

    expect(page.says('Nothing on record goes into it.'), isTrue);
  });
}
