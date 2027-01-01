// A row of work on the line from the day it was asked to the day it is wanted by.
//
// Everything here is invented. No company, person or figure in it exists.

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show LifeLine;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/work_pieces.dart';

import 'legal_screen.dart';

Future<LegalScreen> _work(WidgetTester tester, String wanted) => openLegalScreen(
  tester,
  LegalModule.cases,
  answers: const {},
  page: (auth, _) => Scaffold(
    body: WorkHeld({
      'id': 1,
      'title': {'name': 'File the return', 'name_ar': 'قدّم الإقرار'},
      'state': {'code': 'open', 'name': 'Open', 'name_ar': 'مفتوح'},
      'holder': {'id': 2, 'name': 'Example holder'},
      'asked_by': {'id': 1, 'name': 'Example owner'},
      'asked_at': '2026-06-01T08:00:00Z',
      'target_on': wanted,
    }, auth: auth),
  ),
);

void main() {
  testWidgets('work that is late runs on to today, and the day it was wanted by is said', (
    tester,
  ) async {
    final page = await _work(tester, '2026-06-20');
    final line = tester.widget<LifeLine>(find.byType(LifeLine));

    expect((line.ends, line.on, line.late), ('Today', null, DateTime(2026, 6, 20)));
    expect(page.says('20 Jun 2026'), isTrue);
  });

  testWidgets('work that has time left ends with its day, which is said once', (tester) async {
    final page = await _work(tester, '2099-06-20');
    final line = tester.widget<LifeLine>(find.byType(LifeLine));

    expect(line.late, isNull);
    expect(line.on, isNotNull);
    expect(page.lines.where((line) => line.contains('20 Jun 2099')), hasLength(1));
  });
}
