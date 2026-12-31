/// One subject of one place's law, on a handset: what is in force leads, the version being prepared is answered from the
/// first window by whoever takes its step, and every other version opens in its place.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/kit/kit.dart' show LifeLine;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/pack_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;

import 'legal_screen.dart';

const _write = 'legal.manage_jurisdictions';

const _steps = [
  {
    'step': 'written',
    'state': 'done',
    'permission': _write,
    'by': 'Dana',
    'name': {'en': 'Written', 'ar': 'كُتبت'},
  },
  {
    'step': 'tried_out',
    'state': 'now',
    'permission': _write,
    'name': {'en': 'Tried out', 'ar': 'جُرّبت'},
  },
];
const _next = {
  'step': 'tried_out',
  'permission': _write,
  'en': 'Try the whole version out.',
  'ar': 'جرّب النسخة كاملة.',
};

Json _version(int id, String label, {bool live = false, Json? next}) => {
  'id': id,
  'version_label': label,
  'status': live ? 'active' : 'draft',
  'worded': live ? {'en': 'In force', 'ar': 'سارية'} : {'en': 'Draft', 'ar': 'مسودة'},
  'effective_from': '20$label-01-01',
  'effective_to': null,
  'is_active': live,
  'may_still_change': !live,
  'rule_versions_count': 2,
  'path': {'steps': live ? const <Json>[] : _steps, 'next': next},
};

final _live = _version(1, '20', live: true);
final _coming = _version(2, '90', next: _next);

Json _rule(int id, String name, {String standing = 'draft', String? next}) => {
  'rule_id': id,
  'version_id': id,
  'title': name,
  'title_ar': name,
  'kind': {'en': 'A rate', 'ar': 'نسبة'},
  'cases': 1,
  'standing': {
    'code': standing,
    'en': standing == 'active' ? 'In force' : 'Draft',
    'ar': standing == 'active' ? 'سارية' : 'مسودة',
  },
  'next': next == null ? null : {'en': next, 'ar': next},
};

Json _inFull(Json version, List<Json> rules, {Json? tried}) => {
  'data': {
    'version': version,
    'path': version['path'],
    'rules': rules,
    'forms_of_company': const <Json>[],
    'changes': const <Json>[],
    'compared_with': null,
    'tried_out': tried,
  },
};

Map<String, Object> _answers(List<Json> versions) => {
  '/legal/packs/7': {
    'data': {
      'id': 7,
      'code': 'KW.sales_tax',
      'title': 'Sales tax',
      'title_ar': 'ضريبة البيع',
      'test_only': false,
      'topic_name': {'en': 'Sales tax', 'ar': 'ضريبة البيع'},
      'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
      'standing': versions.isEmpty
          ? {'code': 'none', 'en': 'Nothing on record', 'ar': 'لا شيء مسجَّل'}
          : {'code': 'in_force', 'en': 'In force', 'ar': 'ساري'},
      'versions': versions,
    },
  },
  '/legal/packs/7/versions/1': _inFull(_live, [
    _rule(11, 'Rate on goods', standing: 'active'),
    _rule(12, 'Rate on services', standing: 'active'),
  ]),
  '/legal/packs/7/versions/2': _inFull(
    _coming,
    [
      _rule(21, 'New rate on goods', next: 'Mark it as checked.'),
      _rule(22, 'New rate on services', next: 'Mark it as checked.'),
      _rule(23, 'New rate on rent', next: 'Write a case for it.'),
    ],
    tried: {
      'is_current': true,
      'verdict': 'failed',
      'cases_passed': 5,
      'cases_failed': 1,
      'rules_without_cases': 0,
      'ran_by': 'Dana',
      'ran_at': '2026-12-01T08:00:00+00:00',
      'results': [
        {
          'version_id': 23,
          'title': 'New rate on rent',
          'title_ar': 'نسبة الإيجار',
          'cases': [
            {'name': 'A shop', 'name_ar': 'محل', 'passed': false, 'why': const <Json>[]},
          ],
        },
      ],
    },
  ),
  '/legal/packs/7/merge-reviews': {'data': const <Json>[]},
};

Future<LegalScreen> _open(
  WidgetTester tester,
  List<Json> versions, {
  String locale = 'en',
  List<String> permissions = const ['legal.view'],
  Map<String, Object> more = const {},
}) => openLegalScreen(
  tester,
  LegalModule.rules,
  answers: {..._answers(versions), ...more},
  locale: locale,
  permissions: permissions,
  page: (auth, filters) => PackScreen(
    desk: Desk(auth: auth, filters: filters, entity: const {}),
    id: 7,
  ),
);

void main() {
  testWidgets('what is in force leads, and the version being prepared is answered under it', (
    tester,
  ) async {
    final page = await _open(tester, [_coming, _live], permissions: ['legal.view', _write]);

    expect(page.says('1 Jan 2020'), isTrue);
    expect(page.says('Version 90'), isTrue);
    expect(page.says('Try the whole version out.'), isTrue);
    expect(page.says('Try it out'), isTrue);
    // What most of its rules wait for is said once over them, and the one that waits for something else says so.
    expect(page.times('Mark it as checked.'), 1);
    expect(page.times('Write a case for it.'), 1);
    // The case that came out wrong stands under its rule.
    expect(page.says('A shop'), isTrue);
    expect(page.says('of 6'), isTrue);
    expect(page.driftingFigures(), isEmpty);
  });

  testWidgets('whoever only reads is told what it waits for, and is offered no step', (
    tester,
  ) async {
    final page = await _open(tester, [_coming, _live]);

    expect(page.says('Try the whole version out.'), isTrue);
    expect(page.says('Try it out'), isFalse);
    expect(page.says('New version'), isFalse);
    expect(page.says('Write a rule'), isFalse);
  });

  testWidgets('the version in force is one press away from the first window', (tester) async {
    final page = await _open(tester, [_coming, _live]);

    expect(page.says('Rate on services'), isFalse);
    await page.tap('Open its version');
    expect(page.asked.any((one) => one.path == '/legal/packs/7/versions/1'), isTrue);
    expect(page.says('Rate on services'), isTrue);
    expect(page.says('Try the whole version out.'), isTrue, reason: 'its line still says it');
  });

  testWidgets('with nothing written yet the first version is begun where that is said', (
    tester,
  ) async {
    final page = await _open(tester, const [], locale: 'ar', permissions: ['legal.view', _write]);

    expect(page.says('لا شيء مسجَّل'), isTrue);
    expect(page.times('نسخة جديدة'), 1);
    expect(page.asked.any((one) => one.path == '/legal/packs/7/merge-reviews'), isFalse);
  });

  testWidgets('a new version is sent with its days and what it is about', (tester) async {
    final page = await _open(
      tester,
      const [],
      permissions: ['legal.view', _write],
      more: {
        'POST /legal/packs/7/versions': (
          201,
          {
            'data': {'id': 9},
          },
        ),
      },
    );

    await page.tap('New version');
    // Sent empty it names what it needs, and nothing leaves.
    await page.tap('New version');
    expect(page.asked.any((one) => one.method == 'POST'), isFalse);

    await page.enter('Name of the version', '2027.1');
    for (final day in ['Applies from', 'Applies until']) {
      await page.tap(day);
      await page.tap('Take this day');
    }
    await page.tap('What can be added later');
    await page.tap('Published on');
    await page.tap('Take this day');
    await page.enter('What it is about, in English', 'The rates of the new year.');
    await page.enter('What it is about, in Arabic', 'نسب السنة الجديدة.');
    await page.tap('New version');

    expect(
      page.asked.lastWhere((one) => one.method == 'POST').body,
      allOf(
        containsPair('version_label', '2027.1'),
        containsPair('effective_from', isNotNull),
        containsPair('effective_to', isNotNull),
        containsPair('published_on', isNotNull),
        containsPair('summary', 'The rates of the new year.'),
        containsPair('summary_ar', 'نسب السنة الجديدة.'),
      ),
    );
  });

  testWidgets('a version after the one that is open is sent to follow it, with its own days', (
    tester,
  ) async {
    final page = await _open(
      tester,
      [_live],
      permissions: ['legal.view', _write],
      more: {
        'POST /legal/packs/7/versions/1/next': (
          201,
          {
            'data': {'id': 9},
          },
        ),
      },
    );

    await page.tap('New version');
    await page.enter('Name of the version', '21');
    await page.tap('Applies from');
    await page.tap('Take this day');
    await page.tap('New version');

    final sent = page.asked.lastWhere((one) => one.method == 'POST');
    expect(sent.path, '/legal/packs/7/versions/1/next');
    expect(
      sent.body,
      allOf(containsPair('version_label', '21'), containsPair('effective_from', isNotNull)),
    );
  });

  testWidgets('only a version that came into force, or is still to, has its day on the line', (
    tester,
  ) async {
    // Its day has passed while it was being written: it never began.
    await _open(tester, [_version(2, '21', next: _next)]);
    expect(find.byType(LifeLine), findsNothing);

    await _open(tester, [_version(2, '21', next: _next), _live]);
    expect(tester.widget<LifeLine>(find.byType(LifeLine)).happened, [DateTime(2020)]);

    await _open(tester, [_coming, _live]);
    expect(tester.widget<LifeLine>(find.byType(LifeLine)).awaited, [DateTime(2090)]);
  });

  testWidgets('a version that comes to no amount says why, and that it is no nought', (
    tester,
  ) async {
    final page = await _open(
      tester,
      [_coming, _live],
      permissions: ['legal.view', 'reports.view_combined'],
      more: {
        '/legal/packs/7/versions/2/impact': {
          'data': {
            'looked_at': 1,
            'moved': [
              {
                'entity': {'id': 1, 'name': 'Example Trading'},
                'duties': const <Json>[],
                'figure': {
                  'period': {'from': '2026-01-01', 'to': '2026-12-31'},
                  'total': unavailable(
                    'nothing_to_compare',
                    'No amount is worked out here. That is not a cost of nought.',
                  ),
                  'taxes': const <Json>[],
                  'rules': const <Json>[],
                  'without_an_amount': const <Json>[],
                },
              },
            ],
          },
        },
      },
    );

    await page.tap('Work it out');
    expect(page.says('Example Trading'), isTrue);
    expect(page.says('That is not a cost of nought.'), isTrue);
  });
}
