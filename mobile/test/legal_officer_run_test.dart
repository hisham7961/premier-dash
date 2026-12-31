/// One run of the legal officer on a phone: how it ended over the course of its steps, what it could not do before what it
/// did, and each step with the records it left behind.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/compliance.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/officer_run_screen.dart';

import 'legal_screen.dart';

Json _said(String code, String en, String ar) => {'code': code, 'en': en, 'ar': ar};

Json _item(int id, String part, Json kind, {String? title, Json? standsAs, Json? restsOn}) => {
  'part': {'code': part},
  'kind': kind,
  'id': id,
  'title': title,
  'title_ar': title == null ? null : 'سجل $id',
  'to': null,
  'stands_as': standsAs,
  'rests_on': restsOn,
};

final _suggestion = _said('proposal', 'Suggestion', 'اقتراح');
final _finding = _said('finding', 'Finding in the books', 'ملاحظة على الدفاتر');

Json _step(
  String key,
  Json name,
  Json state, {
  List<Json> seen = const [],
  List<Json> undone = const [],
  Json? why,
  List<Json> items = const [],
  int hidden = 0,
}) => {
  'key': key,
  'name': name,
  'state': state,
  'operation': _said(key, 'Work of $key', 'عمل'),
  'seen': seen,
  'not_done': undone,
  'why': why,
  'items': items,
  'items_not_named': hidden,
};

final _done = _said('done', 'Done', 'تمّت');

Json _run({Json? state, Json? why, List<Json>? steps, int made = 2, int moved = 1}) => {
  'id': 7,
  'cause': _said('asked', 'Somebody asked for it', 'بطلب من شخص'),
  'state':
      state ??
      _said('incomplete', 'Finished, with something left undone', 'اكتمل وبقي ما لم يُنجز'),
  'why': why,
  'started_at': '2026-05-04T09:00:00+00:00',
  'finished_at': '2026-05-04T09:02:00+00:00',
  'late_since': null,
  'on_authority_of': {'id': 1, 'name': 'Owner'},
  'asked_by': {'id': 2, 'name': 'Dana'},
  'times_taken_up': 2,
  'made': made,
  'moved': moved,
  'companies': [
    {'id': 1, 'name': 'Cedarline Medical Supplies'},
  ],
  'companies_not_named': 1,
  'left_out': [
    {
      'company': null,
      'why': _said('closed', 'Its books were closed to it.', 'دفاترها مغلقة أمامه.'),
    },
  ],
  'asked_a_model': false,
  'steps':
      steps ??
      [
        _step(
          'books',
          _said('books', 'What the audits found', 'ما وجده التدقيق'),
          _done,
          seen: [
            {
              ..._said('unexplained', 'Findings nobody has explained', 'نتائج لم يفسّرها أحد'),
              'count': 9,
            },
          ],
          items: [
            for (var id = 1; id <= 5; id++)
              _item(id, 'read', _finding, title: 'Documents left in draft'),
            _item(6, 'read', _finding, title: 'Books agree with the bank'),
          ],
          hidden: 2,
        ),
        _step(
          'filings',
          _said('filings', 'Filings to prepare', 'إقرارات يلزم تجهيزها'),
          _said('partly', 'Partly done', 'تمّ بعضها'),
          undone: [
            {
              ..._said('form', 'The form has not been approved here.', 'النموذج غير معتمد هنا.'),
              'count': 4,
            },
          ],
        ),
        _step(
          'risks',
          _said('risks', 'Which gaps are risks', 'أيّ النواقص يُعدّ خطراً'),
          _done,
          items: [
            _item(11, 'made', _suggestion, title: 'No registration on file', standsAs: _suggestion),
            _item(12, 'made', _suggestion, standsAs: _suggestion),
          ],
        ),
        _step(
          'stages',
          _said('stages', 'How far each duty has got', 'إلى أين وصل كل واجب'),
          _done,
          items: [
            _item(
              21,
              'moved',
              _said('duty', 'Duty', 'واجب'),
              title: 'Return for the first quarter',
              standsAs: _said('begun', 'Begun', 'بدأ العمل عليه'),
              restsOn: {
                ..._said('evidence', 'Evidence', 'دليل'),
                'title': 'Receipt 14',
                'title_ar': 'إيصال 14',
              },
            ),
          ],
        ),
      ],
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.workspace,
  page: (auth, filters) => OfficerRunScreen(auth: auth, filters: filters, id: 7),
  answers: {
    '/legal/officer/runs/7': answer is Json
        ? {
            'data': answer,
            'meta': {
              'note': _said('note', 'A review aid, and no advice.', 'أداة مراجعة وليست استشارة.'),
            },
          }
        : answer,
  },
  locale: locale,
  textScale: textScale,
);

void main() {
  testWidgets('says how it ended, then what it could not do, then its steps', (tester) async {
    final page = await _open(tester, _run());

    expect(page.says('Finished, with something left undone'), isTrue);
    expect(page.says('It made 2 things, for a person to look at.'), isTrue);
    expect(page.says('It moved 1 duty to its next stage.'), isTrue);
    expect(page.says('It was cut off once and went on from there.'), isTrue);

    double top(String words) => tester.getTopLeft(find.textContaining(words).first).dy;
    expect(top('What it could not do'), lessThan(top('Step by step')));
    expect(page.says('The form has not been approved here.'), isTrue);
    // A company the reader may not see is told of without its name.
    expect(page.says('A company withheld from you'), isTrue);
    expect(page.says('Its books were closed to it.'), isTrue);

    expect(page.says('Partly done'), isTrue);
    expect(page.says('Dana'), isTrue);
    expect(page.says('1 more withheld from you'), isTrue);
    expect(page.says('None was asked'), isTrue);
    expect(page.says('A review aid, and no advice.'), isTrue);
  });

  testWidgets('a step opens on what it counted, what it left and what it read', (tester) async {
    final page = await _open(tester, _run());

    await page.tap('Which gaps are risks');
    expect(page.says('Work of risks'), isTrue);
    expect(page.says('No registration on file'), isTrue);
    expect(page.says('Suggestion, title withheld from you'), isTrue);

    await page.tap('How far each duty has got');
    expect(page.says('Return for the first quarter'), isTrue);
    expect(page.says('Begun'), isTrue);
    expect(page.says('Receipt 14'), isTrue);

    await page.tap('What the audits found');
    expect(page.says('Findings nobody has explained'), isTrue);
    expect(page.says('2 more are not open to you'), isTrue);
    await page.tap('The 6 records it read');
    expect(page.says('Books agree with the bank'), isTrue);

    // Five of one name are one line, which opens on each of them.
    expect(find.textContaining('Documents left in draft'), findsOneWidget);
    await page.tap('Documents left in draft');
    expect(find.textContaining('Documents left in draft'), findsNWidgets(6));
  });

  testWidgets('the finger reads a step of the drawing', (tester) async {
    final page = await _open(tester, _run());
    expect(page.says('Highest: Which gaps are risks'), isTrue);

    // The last of the four stands at the right in either language, as days do.
    final drawing = tester.getRect(find.text('4').first);
    await tester.tapAt(drawing.center);
    await tester.pumpAndSettle();
    expect(page.says('Highest'), isFalse);
    expect(find.textContaining('How far each duty has got'), findsNWidgets(2));
    expect(page.says('Begun: 1'), isTrue);
  });

  testWidgets('a run that failed says why, and that it left nothing', (tester) async {
    final page = await _open(
      tester,
      _run(
        state: _said('failed', 'Stopped by a fault', 'أوقفه عطل'),
        why: _said('fault', 'The books did not answer.', 'لم تُجب الدفاتر.'),
        steps: const [],
        made: 0,
        moved: 0,
      ),
    );

    expect(page.says('Stopped by a fault'), isTrue);
    expect(page.says('The books did not answer.'), isTrue);
    expect(page.says('It made nothing and moved nothing on.'), isTrue);
    expect(page.says('Step by step'), isFalse);
  });

  testWidgets('a run that is not on record says so', (tester) async {
    final page = await _open(tester, 404);

    expect(page.says('This run is not on record'), isTrue);
  });

  testWidgets('in Arabic, in large letters, nothing of it is in English or cut', (tester) async {
    final page = await _open(tester, _run(), locale: 'ar', textScale: 1.5);

    expect(page.says('اكتمل وبقي ما لم يُنجز'), isTrue);
    expect(page.says('ما تعذّر عليه'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(tester.takeException(), isNull);

    await page.tap('إلى أين وصل كل واجب');
    expect(page.says('إيصال 14'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(tester.takeException(), isNull);
  });
}
