/// What an entity has met, on what evidence, and what nobody knows, on a handset.
///
/// Three things have to hold whatever else changes. What is confirmed wrong stands above every
/// share. A duty nobody can judge is never drawn as one that was met. And a figure opens the
/// duties it counted.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _one = '/legal/status/1';
const _all = '/legal/status';

final _alone = everyEntity([
  (1, 'First Trading Company W.L.L.', 'شركة الأولى للتجارة ذ.م.م', 0, 0, 0),
]);

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  Object? entities,
  String locale = 'en',
  List<String> permissions = const ['legal.view'],
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Map<String, Object> more = const {},
}) => openLegalScreen(
  tester,
  LegalModule.status,
  answers: {_one: answer, _all: entities ?? _alone, ...more},
  entities: legalEntities([
    {},
    {'name': 'Second Trading Company W.L.L.', 'name_ar': 'شركة الثانية للتجارة ذ.م.م'},
  ]),
  locale: locale,
  permissions: permissions,
  textScale: textScale,
  brightness: brightness,
);

/// Which duties the page asked for last.
Map<String, String> _narrowedBy(LegalScreen page) => {
  for (final MapEntry(:key, :value) in page.last(_one).query.entries)
    if (const {'status', 'topic'}.contains(key)) key: value,
};

/// Every state a duty can be in, once each.
final _oneOfEach = [
  dutyRow(1, 'non_compliant', {'due_on': '2026-10-30', 'period_key': '2026-Q3'}),
  dutyRow(2, 'at_risk', {'due_on': '2026-12-13'}),
  dutyRow(3, 'unknown', {'due_on': null}),
  dutyRow(4, 'under_review', {'evidence_awaiting': 1}),
  dutyRow(5, 'pending'),
  dutyRow(6, 'compliant', {'rests_on': resting()}),
];

void main() {
  testWidgets('what is confirmed wrong stands above the share, however good the share is', (
    tester,
  ) async {
    final page = await _open(
      tester,
      statusReport(
        [dutyRow(1, 'non_compliant'), dutyRow(6, 'compliant')],
        wrong: [breach(1)],
        score: {'state': 'ok', 'value': '98.00'},
      ),
    );

    final lines = page.lines;
    final wrong = lines.indexWhere((line) => line.contains('Confirmed breaches'));
    final share = lines.indexWhere((line) => line.contains('98'));
    expect(wrong, isNonNegative);
    expect(share, greaterThan(wrong));
    expect(page.says('Accepted evidence shows that the duty was not met.'), isTrue);

    // It stays there while the list under it is narrowed to something else.
    await tester.ensureVisible(find.text('Non-compliant').first);
    await tester.tap(find.text('Non-compliant').first);
    await page.settle();
    expect(_narrowedBy(page), {'status': 'non_compliant'});
    expect(page.says('Confirmed breaches'), isTrue);
  });

  testWidgets('each count opens the duties it counted, and they can all be shown again', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (Asked request) => request.query['status'] == 'at_risk'
          ? statusReport([_oneOfEach[1]])
          : statusReport(_oneOfEach),
    );
    expect(_narrowedBy(page), isEmpty);

    await tester.tap(find.text('At risk').first);
    await page.settle();

    expect(_narrowedBy(page), {'status': 'at_risk'});
    expect(page.says('Example return 2'), isTrue);
    expect(page.says('Example return 6'), isFalse);
    // What is true of the entity is not narrowed with the list.
    expect(page.says('Duties shown to be met'), isTrue);
    expect(page.says('6 duties that apply'), isTrue);

    await page.tap('Any status');
    expect(page.says('Example return 6'), isTrue);
  });

  testWidgets('what nothing is recorded about is in no share and is not called late', (
    tester,
  ) async {
    final untold = dutyRow(9, 'unknown', {
      'period_key': '2025-Q1',
      'due_on': '2025-04-30',
      'because': both(
        'Nothing is recorded about it.',
        'لا شيء مسجَّل عنه.',
        'nothing_is_recorded_about_it',
      ),
    });
    const counts = {'total': 3, 'applicable': 3, 'unknown': 1, 'nothing_recorded': 1};
    final earlier = {
      'state': 'looked',
      'from': '2024-12-01',
      'looked_at': '2026-12-21T01:10:00+00:00',
      'months': 24,
      'nothing_recorded': 1,
      'could_not_tell': 3,
      'gaps': [both('What the example rule asks about is not on record.', 'غير مسجّل.', 'gap')],
    };
    final page = await _open(
      tester,
      (Asked request) => statusReport(
        request.query['due'] == 'nothing_recorded'
            ? [untold]
            : [dutyRow(5, 'pending'), dutyRow(6, 'compliant')],
        counts: counts,
        earlier: earlier,
      ),
    );

    expect(page.says('2 duties that apply'), isTrue);
    // How many there are stands on its line, and what it means behind it.
    await page.tap('Earlier periods');
    expect(page.says('Nothing is recorded about 1 duty of an earlier period.'), isTrue);
    expect(page.says('For 3 more, nobody can say whether they were asked for.'), isTrue);
    expect(page.says('Example return 9'), isFalse);

    await page.tap('Open the list');
    expect(page.last(_one).query['due'], 'nothing_recorded');
    expect(page.says('Example return 9'), isTrue);
    expect(page.says('Passed'), isFalse);
  });

  testWidgets('a duty says how it stands and why, by when, and what it rests on', (tester) async {
    final page = await _open(
      tester,
      statusReport([
        dutyRow(2, 'at_risk', {'due_on': '2026-12-13'}),
        dutyRow(3, 'unknown', {'due_on': null}),
        dutyRow(4, 'under_review', {'evidence_awaiting': 1}),
        dutyRow(6, 'compliant', {'rests_on': resting()}),
        dutyRow(7, 'compliant', {
          'rests_on': resting({
            'freshness': {'age_days': 340, 'days_left': 12, 'running_out': true},
          }),
        }),
        dutyRow(8, 'pending', {
          'rests_on': resting({
            'standing': both(
              'It ran out on 1 December 2026.',
              'انتهى في 1 ديسمبر 2026.',
              'expired',
            ),
          }),
        }),
      ]),
    );

    expect(page.says('The reason of 2.'), isTrue);
    expect(page.says('13 Dec 2026'), isTrue);
    expect(page.times('9 days ago'), 2, reason: 'the row, and the piece that leads with it');
    expect(page.times('days ago'), 2, reason: 'a date still to come has not passed');
    expect(page.says('No date'), isTrue);
    expect(page.says('1 waits for a decision'), isTrue);
    expect(page.says('Rests on: Filing receipt, 14 Oct 2026'), isTrue);
    // How long it still lasts is said only once it is running out, and what ran out says so.
    expect(page.says('Runs out in 12 days'), isTrue);
    expect(page.times('Runs out'), 1);
    expect(page.says('It ran out on 1 December 2026.'), isTrue);
  });

  testWidgets('a judgement somebody asked for is said to be only that', (tester) async {
    final page = await _open(
      tester,
      statusReport([
        dutyRow(2, 'at_risk', {
          'override': {'state': 'awaiting', 'status': 'under_review'},
        }),
      ]),
    );

    expect(page.says('Somebody asked for it to read "Under review"'), isTrue);
  });

  testWidgets(
    'a piece nobody recorded is named once, with what it holds up and where to record it',
    (tester) async {
      final page = await _open(
        tester,
        statusReport(
          [dutyRow(3, 'unknown')],
          missing: [
            missingPiece({
              'obligations': [
                {'id': 3, 'title': both('Example return 3', 'إقرار المثال 3')},
                {'id': 9, 'title': both('Example register', 'سجل المثال')},
              ],
            }),
          ],
        ),
      );

      expect(page.says('What nobody has recorded'), isTrue);
      await page.tap('What nobody has recorded');
      expect(page.says('Nobody has recorded it. Record it on the entity.'), isTrue);
      expect(page.says('Holds up Example return 3 and Example register.'), isTrue);
      expect(page.says('Open the entity'), isTrue);
    },
  );

  testWidgets('subjects with no approved rule are listed as unknown and never as met', (
    tester,
  ) async {
    final page = await _open(
      tester,
      statusReport(
        [dutyRow(6, 'compliant')],
        uncovered: [
          {
            'id': 1,
            'code': 'KW',
            'name': 'Kuwait',
            'name_ar': 'الكويت',
            'topics': [
              {'topic': 'employment', 'why': 'no_approved_rules', 'periods': <dynamic>[]},
              {
                'topic': 'corporate_tax',
                'why': 'part_of_the_year',
                'periods': [
                  {'from': '2026-01-01', 'to': '2026-06-30'},
                ],
              },
            ],
          },
        ],
      ),
    );

    // How many there are is said beside the share they are missing from.
    expect(page.says('2 subjects have no approved rule'), isTrue);

    await page.tap('Subjects with no approved rule');
    expect(page.says('That does not mean nothing is owed.'), isTrue);
    expect(page.says('Employment and Corporate tax (1 Jan 2026 – 30 Jun 2026)'), isTrue);
  });

  testWidgets('an entity nothing was worked out for is unknown, with nothing to try again', (
    tester,
  ) async {
    final page = await _open(tester, statusReport(const []));

    expect(page.says('Nobody can say yet'), isTrue);
    expect(page.says('That is not the same as owing nothing.'), isTrue);
    expect(page.says('Try again'), isFalse);
    expect(page.says('Duties shown to be met'), isFalse, reason: 'there is no share of nothing');
  });

  testWidgets('a refusal says who can help, and a failure offers another try', (tester) async {
    var answer = 403 as Object;
    final page = await _open(tester, (Asked _) => answer);
    expect(page.says('Your account does not have access to this.'), isTrue);
    expect(page.says('Try again'), isFalse);

    answer = 500;
    final again = await _open(tester, (Asked _) => answer);
    expect(again.says('Something went wrong'), isTrue);

    answer = statusReport(_oneOfEach);
    await again.tap('Try again');
    expect(again.says('Duties shown to be met'), isTrue);
  });

  testWidgets('every entity has a line, what is confirmed wrong first, and opens the page on it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      statusReport(_oneOfEach),
      entities: everyEntity([
        (1, 'First Trading Company W.L.L.', 'شركة الأولى للتجارة ذ.م.م', 0, 1, 0),
        (2, 'Second Trading Company W.L.L.', 'شركة الثانية للتجارة ذ.م.م', 2, 0, 0),
      ]),
      more: {
        '/legal/status/2': statusReport([dutyRow(21, 'pending')]),
      },
    );

    final lines = page.lines;
    final from = lines.indexWhere((line) => line == 'Every entity');
    expect(
      lines.indexWhere((line) => line.startsWith('Second Trading'), from),
      lessThan(lines.indexWhere((line) => line.startsWith('First Trading'), from)),
    );

    await page.tap('Second Trading Company W.L.L.');
    await page.tap('Open its own list');
    expect(page.says('Example return 21'), isTrue);
    expect(page.says('Example return 1'), isFalse, reason: 'nothing of the first one stays');
  });

  testWidgets('an entity nothing was worked out for has no counts, not a row of zeros', (
    tester,
  ) async {
    final page = await _open(
      tester,
      statusReport(_oneOfEach),
      entities: everyEntity([
        (1, 'First Trading Company W.L.L.', 'شركة الأولى للتجارة ذ.م.م', 0, 1, 0),
        (2, 'Second Trading Company W.L.L.', 'شركة الثانية للتجارة ذ.م.م', 0, 0, 0),
      ]),
    );

    final lines = page.lines.skipWhile((line) => line != 'Every entity').toList();
    // Those are one line that says so and names them.
    final at = lines.indexWhere((line) => line.startsWith('Second Trading'));
    final second = lines.sublist(at);
    expect(lines[at - 1], 'Nobody can say yet');
    expect(second.where((line) => line.contains('Confirmed breaches')), isEmpty);
  });

  testWidgets('the control tower lists what is confirmed wrong above its score, and whose it is', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      answers: {
        '/legal/control-tower': {
          'data': {
            'confirmed_critical': confirmed([
              breach(12),
              breach(4, {'kind': 'risk', 'title': null, 'due_on': null}),
            ]),
            'scope': {'jurisdictions_without_a_pack': <dynamic>[]},
            'figures': {
              'legal_entities_live': {'state': 'ok', 'value': 1},
              'compliance_score': {
                'state': 'ok',
                'value': '98.00',
                'meta': {'uncovered': 3},
              },
            },
          },
        },
        '/legal/obligations/12': dutyAnswer('non_compliant'),
      },
    );

    final lines = page.lines;
    final wrong = lines.indexWhere((line) => line.contains('Confirmed breaches'));
    expect(wrong, isNonNegative);
    expect(lines.indexWhere((line) => line.contains('98')), greaterThan(wrong));
    expect(page.times('First Trading Company W.L.L.'), greaterThanOrEqualTo(2));
    // A risk's own words can name people. They are read where the reader's permissions are asked.
    expect(page.says('Critical risk'), isTrue);
    expect(page.says('3 duties rest on rules nobody has approved, or that have ended'), isTrue);

    await page.tap('Example return 12');
    expect(page.says('Why it stands so.'), isTrue);
  });

  testWidgets('a duty opens, and the list is read again on the way back', (tester) async {
    final page = await _open(
      tester,
      statusReport([dutyRow(12, 'pending')]),
      more: {'/legal/obligations/12': dutyAnswer('pending')},
    );
    final before = page.asked.where((one) => one.path == _one).length;

    await page.tap('Example return 12');
    expect(page.says('Why it stands so.'), isTrue);

    await tester.pageBack();
    await page.settle();
    expect(page.asked.where((one) => one.path == _one).length, greaterThan(before));
  });

  testWidgets('in Arabic the page is Arabic, with Western digits that stay where they belong', (
    tester,
  ) async {
    final page = await _open(
      tester,
      statusReport(
        _oneOfEach,
        wrong: [breach(1)],
        missing: [
          missingPiece({
            'obligations': [
              {'id': 3, 'title': both('Example return 3', 'إقرار المثال 3')},
            ],
          }),
        ],
      ),
      locale: 'ar',
    );

    expect(page.says('مخالفات مؤكدة'), isTrue);
    expect(page.says('إقرار المثال 1'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(
      // The frame names the books the figures come from as the books are named.
      page.lines.where((line) => RegExp(r'[A-Za-z]{3,}').hasMatch(line) && !line.contains('دفاتر')),
      isEmpty,
      reason: 'every sentence has its Arabic',
    );
  });

  for (final locale in ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('it fits a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        await _open(
          tester,
          statusReport(_oneOfEach, wrong: [breach(1)]),
          entities: everyEntity([
            (1, 'First Trading Company W.L.L.', 'شركة الأولى للتجارة ذ.م.م', 0, 1, 0),
            (2, 'Second Trading Company W.L.L.', 'شركة الثانية للتجارة ذ.م.م', 2, 0, 0),
          ]),
          locale: locale,
          textScale: 1.5,
          brightness: brightness,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      });
    }
  }
}
