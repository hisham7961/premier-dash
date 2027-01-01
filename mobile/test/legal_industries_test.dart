/// What a business does and what that asks of it, on a handset: that a licence is not a practice,
/// that every requirement names the activity and the rules behind it, and that what nobody has
/// researched never reads as something that does not apply.
///
/// The answers are the ones the web's `industryPages.test.mjs` reads.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/activity_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/industry_coverage_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

const _owner = ['legal.view', 'legal.manage_entities'];
const _kuwait = {'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت'};
const _listed = <Json>[
  {'code': 'trading', 'label': 'Trading', 'label_ar': 'التجارة'},
  {'code': 'cosmetics', 'label': 'Cosmetics', 'label_ar': 'مستحضرات التجميل'},
  {'code': 'import_export', 'label': 'Import and export', 'label_ar': 'الاستيراد والتصدير'},
];

// ─── What the server answers ───

Json _fact(int id, String kind, [Json over = const {}]) => {
  'id': id,
  'kind': kind,
  'value': {'code': 'cosmetics', 'label': 'Cosmetics'},
  'provenance': 'verified',
  'is_confirmed': true,
  'effective_from': '2026-01-01',
  'effective_to': null,
  'recorded_at': null,
  'verified_at': null,
  'source_note': 'Licence SYN-1',
  ...over,
};

const _none = {'yes': 0, 'unknown': 0, 'exempt': 0, 'no': 0};

Json _covered(String reason, [int approved = 0, int? recorded]) => {
  'jurisdiction_id': 1,
  'coverage': reason == 'rules_approved' ? 'rules_approved' : 'none',
  'reason': reason,
  'recorded': recorded ?? approved,
  'sourced': approved,
  'approved': approved,
};

Json _activity(String code, [Json over = const {}]) => {
  ..._listed.firstWhere((one) => one['code'] == code),
  'is_listed': true,
  'standing': 'licensed_and_carried_on',
  'licensed': [_fact(1, 'licensed_activity')],
  'actual': [_fact(2, 'actual_activity')],
  'topics': <String>[],
  'requirement_ids': <int>[],
  'counts': _none,
  'coverage': [_covered('no_rules_researched')],
  ...over,
};

Json _rule(int id, String title, [Json over = const {}]) => {
  'rule_id': id,
  'rule_version_id': id,
  'version_label': '2026.$id',
  'effective_from': '2026-01-01',
  'effective_to': null,
  'title': title,
  'title_ar': 'القاعدة $id',
  'kind': 'filing_requirement',
  'applicability': 'yes',
  'asks_for': <String>[],
  'leaves_out': <String>[],
  'activities': <String>[],
  'in_force': true,
  ...over,
};

Json _requirement(int id, [Json over = const {}]) => {
  'obligation_id': id,
  'jurisdiction_id': 1,
  'jurisdiction': _kuwait,
  'reached_through': <String>[],
  'topic': 'sector_specific',
  'title': 'Requirement $id',
  'title_ar': 'المتطلب $id',
  'kind': 'filing_requirement',
  'group': 'brought_by_activity',
  'activities': ['cosmetics'],
  'applicability': 'yes',
  'compliance_status': 'pending',
  'lifecycle_state': 'draft',
  'period_start': '2026-10-01',
  'period_end': '2026-12-31',
  'due_on': null,
  'rules': [
    _rule(id, 'Rule $id', {
      'asks_for': ['cosmetics'],
      'activities': ['cosmetics'],
    }),
  ],
  'exemptions': <Json>[],
  ...over,
};

Json _scope([Json over = const {}]) => {
  'data': {
    'legal_entity': {'id': 1, 'name': 'First Trading Company W.L.L.', 'name_ar': 'شركة الأولى'},
    'activities': [
      _activity('cosmetics', {
        'requirement_ids': [10],
        'counts': {..._none, 'yes': 1},
        'coverage': [_covered('rules_approved', 1)],
      }),
    ],
    'markets': <Json>[],
    'requirements': [_requirement(10)],
    'jurisdictions': [
      {
        'id': 1,
        'level': 'country',
        ..._kuwait,
        'reached_through': <String>[],
        'rules_for_everybody': 3,
        'topics_in_force': <String>[],
      },
    ],
    'dashboard': {'is_set': false, 'only_on_the_dashboard': <Json>[]},
    ...over,
  },
  'meta': {
    'as_of': '2026-12-22',
    'activities': _listed,
    'kinds': <String>[],
    'note': 'A country with none has not been researched.',
    'note_ar': 'البلد الذي لا قواعد له لم يُبحث بعد.',
  },
};

final Json _coverage = {
  'data': [
    {
      'id': 1,
      'level': 'country',
      ..._kuwait,
      'rules_for_everybody': 3,
      'topics_in_force': <String>[],
      'activities': {
        'trading': _covered('no_rules_researched'),
        'cosmetics': _covered('rules_approved', 2, 3),
        'import_export': _covered('rules_recorded_and_not_in_force', 0, 1),
      },
    },
    {
      'id': 2,
      'level': 'country',
      'code': 'OM',
      'name': 'Oman',
      'name_ar': 'عُمان',
      'rules_for_everybody': 0,
      'topics_in_force': <String>[],
      'activities': {for (final one in _listed) '${one['code']}': _covered('no_rules_researched')},
    },
  ],
  'meta': {
    'as_of': '2026-12-22',
    'activities': _listed,
    'total': 2,
    'per_page': 50,
    'current_page': 1,
    'last_page': 1,
    'note': 'Approved means one rule at least.',
    'note_ar': 'معتمدة تعني قاعدة واحدة على الأقل.',
  },
};

// ─── Opening them ───

const _path = '/legal/entities/1/activities';

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  List<String> permissions = _owner,
}) => openLegalScreen(
  tester,
  LegalModule.industries,
  answers: {_path: answer, '/legal/product-priorities': productPriorities(), ...more},
  permissions: permissions,
);

List<Asked> _written(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method != 'GET') one,
];

void _inOrder(LegalScreen page, List<String> words) {
  var from = 0;
  for (final said in words) {
    final at = page.lines.indexWhere((line) => line.contains(said), from);
    expect(
      at,
      isNonNegative,
      reason: '"$said" is not there after what comes before it:\n${page.lines.join('\n')}',
    );
    from = at + 1;
  }
}

void main() {
  testWidgets(
    'a requirement names what brings it and every rule that asks for it, and counts once',
    (tester) async {
      final page = await _open(
        tester,
        _scope({
          'requirements': [
            _requirement(10, {
              'activities': ['cosmetics', 'import_export'],
              'due_on': '2027-01-22',
              'rules': [
                _rule(1, 'Quarterly return', {
                  'asks_for': ['import_export'],
                }),
                _rule(2, 'Supplements annex', {
                  'asks_for': ['cosmetics'],
                  'leaves_out': ['trading'],
                }),
              ],
            }),
          ],
        }),
      );
      _inOrder(page, ['Requirements its activities bring', '1', 'Read from']);
      _inOrder(page, [
        'Because of what it does',
        'Requirement 10',
        'Kuwait, because of Cosmetics and Import and export',
      ]);
      _inOrder(page, ['Requirement 10', '22 Jan 2027', 'Due']);

      await page.tap('Requirement 10');
      _inOrder(page, [
        'Applies',
        'Quarterly return',
        'Version 2026.1, in force since 1 Jan 2026',
        'Asks about Import and export.',
        'Supplements annex',
        'Asks about Cosmetics. Leaves out Trading.',
      ]);
      expect(page.times('Requirement 10'), 1);
    },
  );

  testWidgets('a licence and a practice are two records, and the one that is missing is said', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _scope({
        'activities': [
          _activity('cosmetics', {'standing': 'no_licence_on_record', 'licensed': <Json>[]}),
          _activity('trading', {'standing': 'licensed_only', 'actual': <Json>[]}),
          _activity('import_export', {
            'standing': 'not_confirmed',
            'licensed': <Json>[],
            'actual': [
              _fact(5, 'actual_activity', {'provenance': 'asserted', 'is_confirmed': false}),
            ],
          }),
        ],
        'requirements': <Json>[],
      }),
    );
    // Two were checked, and the third is waited for and read by no rule.
    expect(page.says('Read from 2 confirmed activities and 1 country.'), isTrue);
    // The one that waits stands by itself, before those that are settled.
    _inOrder(page, [
      'Activities to confirm',
      'Import and export',
      'What it does',
      'Cosmetics',
      'No licence on record',
      'Trading',
      'Licensed, not carried on',
    ]);

    await page.tap('Cosmetics');
    _inOrder(page, [
      'No licence on record',
      // The two as lanes over the same days, then the one that is missing with its step, then what is on record.
      'On the licence',
      'In practice',
      'On the licence',
      'No licence that names it is recorded.',
      'Record its licence',
      'On record',
      'Carried on',
      'Since 1 Jan 2026, Confirmed\nLicence SYN-1',
    ]);
    expect(page.times('No licence that names it is recorded.'), 1);
    expect(page.says('Record that it is carried on'), isFalse);
  });

  testWidgets('what no rule was approved for is not researched, and is never called inapplicable', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _scope({
        'activities': [_activity('cosmetics')],
        'requirements': <Json>[],
        'markets': [
          _fact(9, 'supplier_country', {
            'value': {'country': 'VN'},
            'jurisdiction_id': null,
          }),
        ],
      }),
    );
    expect(page.says('No approved rule brings it a requirement'), isTrue);
    expect(
      page.says(
        'No approved rule brings a requirement because of what this business is recorded as doing.',
      ),
      isTrue,
    );
    _inOrder(page, [
      'Vietnam',
      'Has suppliers there, since 1 Jan 2026, confirmed\n'
          'Nobody has researched the rules of this country here yet, so it brings no requirement.',
    ]);
    expect(
      page.lines.where((line) => RegExp('Does not apply|compliant|allowed').hasMatch(line)),
      isEmpty,
    );

    await page.tap('Cosmetics');
    _inOrder(page, ['Rules about it', 'Kuwait', 'Not researched']);
  });

  testWidgets('an exemption stands beside the requirement it lets off, and says when it ended', (
    tester,
  ) async {
    const letOff = {
      'title': 'Small importers',
      'title_ar': 'صغار المستوردين',
      'kind': 'exemption',
      'rule_version_id': 30,
      'version_label': '1',
      'scope': 'importers',
      'is_full': true,
      'activity': 'import_export',
      'effective_from': '2026-01-01',
      'effective_to': null,
      'ended_on': null,
      'ended_because': null,
    };
    final page = await _open(
      tester,
      _scope({
        'requirements': [
          _requirement(11, {
            'group': 'regardless',
            'activities': <String>[],
            'applicability': 'exempt',
            'exemptions': [letOff],
          }),
          _requirement(12, {
            'group': 'regardless',
            'activities': <String>[],
            'exemptions': [
              {...letOff, 'ended_on': '2026-06-30'},
            ],
          }),
        ],
      }),
    );
    _inOrder(page, ['Exempt from', '1', 'Whatever it does', 'Requirement 11', 'Exempt']);

    await page.tap('Requirement 11');
    await page.tap('Requirement 12');
    _inOrder(page, [
      'Requirement 11',
      'Small importers',
      'Exempt for importers',
      'since 1 Jan 2026',
      'Requirement 12',
      'ended on 30 Jun 2026',
    ]);
  });

  testWidgets('one known only by the words of a licence is matched to the list, words and all', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _scope({
        'activities': [
          _activity('trading', {
            'code': null,
            'label': 'General contracting',
            'label_ar': 'General contracting',
            'is_listed': false,
            'standing': 'not_confirmed',
            'actual': <Json>[],
            'coverage': <Json>[],
          }),
        ],
      }),
      more: {
        'POST $_path': {'data': _fact(20, 'licensed_activity')},
      },
    );
    expect(page.says('On a licence only, by a name no rule reads'), isTrue);

    await page.tap('General contracting');
    expect(page.says('Rules find an activity by its name on the list'), isTrue);
    await page.tap('Record it by its name on the list');
    await page.tap('Activity');
    await page.tap('Trading');
    await page.tap('Since');
    await page.tap('Take this day');
    await page.tap('Save');

    final [sent] = _written(page);
    expect(sent.path, _path);
    expect(sent.body, {
      'kind': 'licensed_activity',
      'code': 'trading',
      'label': 'General contracting',
      'effective_from': isA<String>(),
    });
    // And the reader is back where the matched one now stands.
    _inOrder(page, ['Activities to confirm', 'General contracting', 'What is asked of it']);
  });

  testWidgets('a record is confirmed with what it was checked against, and ended on its last day', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _scope({
        'activities': [
          _activity('cosmetics', {
            'standing': 'not_confirmed',
            'licensed': <Json>[],
            'actual': [
              _fact(5, 'actual_activity', {'provenance': 'asserted', 'is_confirmed': false}),
            ],
          }),
        ],
      }),
      more: {
        'POST $_path/5/confirmation': {'data': _fact(5, 'actual_activity')},
        'POST $_path/5/end': {'data': _fact(5, 'actual_activity')},
      },
    );
    await page.tap('Cosmetics');
    expect(page.says('Stated, not confirmed'), isTrue);

    await page.tap('Confirm');
    await page.tap('Confirm');
    expect(_written(page), isEmpty, reason: 'nothing says yet what it was checked against');
    await page.enter('Checked against', 'Inspection SYN-3');
    await page.tap('Confirm');

    await page.tap('End');
    await page.tap('End');

    final [confirmed, ended] = _written(page);
    expect(confirmed.path, '$_path/5/confirmation');
    expect(confirmed.body, {'checked_against': 'Inspection SYN-3'});
    expect(ended.path, '$_path/5/end');
    expect(ended.body, {'last_day': matches(r'^\d{4}-\d\d-\d\d$')});
  });

  testWidgets('a country it deals with is recorded, with how it deals with it', (tester) async {
    final page = await _open(
      tester,
      _scope(),
      more: {
        'POST $_path': {'data': _fact(21, 'market')},
      },
    );
    await page.tap('Record a country');
    await page.tap('Country');
    await page.enter('Search', 'Emirates');
    await page.tap('United Arab Emirates');
    await page.tap('What it is');
    await page.tap('It sells there');
    await page.tap('Since');
    await page.tap('Take this day');
    await page.tap('Save');

    expect(_written(page).single.body, {
      'country': 'AE',
      'kind': 'market',
      'effective_from': isA<String>(),
    });
    expect(page.says('Recorded.'), isTrue);
  });

  testWidgets('what only the dashboard shows decides nothing, and a reader has nothing to press', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _scope({
        'dashboard': {
          'is_set': true,
          'only_on_the_dashboard': [
            {..._listed.first, 'is_listed': true},
          ],
        },
      }),
      permissions: const ['legal.view'],
    );
    expect(page.says('The dashboard is set to show Trading for this business'), isTrue);
    expect(page.says('The dashboard decides nothing about requirements.'), isTrue);
    expect(page.lines, isNot(contains('Record an activity')));
    expect(page.lines, isNot(contains('Record a country')));

    await page.tap('Cosmetics');
    expect(find.byType(OutlinedButton), findsNothing);
    expect(find.byType(FilledButton), findsNothing);
    expect(page.lines, isNot(contains('End')));
  });

  testWidgets('where nobody has confirmed any activity, another can still be recorded', (
    tester,
  ) async {
    const onlyShown = {
      'is_set': true,
      'only_on_the_dashboard': [
        {'code': 'trading', 'label': 'Trading', 'label_ar': 'التجارة', 'is_listed': true},
      ],
    };
    final waiting = _activity('cosmetics', {'standing': 'not_confirmed'});

    for (final activities in [
      [waiting],
      <Json>[],
    ]) {
      final page = await _open(tester, _scope({'activities': activities, 'dashboard': onlyShown}));
      expect(page.says('The dashboard is set to show Trading for this business'), isTrue);
      expect(page.times('Record an activity'), 1);
    }
  });

  testWidgets('a reader who cannot confirm is told why an activity is not read yet', (
    tester,
  ) async {
    const told = 'A rule reads an activity once somebody has confirmed it.';
    final waiting = _activity('cosmetics', {'standing': 'not_confirmed'});
    final page = await _open(
      tester,
      _scope({
        'activities': [waiting],
      }),
      permissions: const ['legal.view'],
    );
    expect(page.times(told), 1);
    expect(page.lines, isNot(contains('Record an activity')));

    final read = await _open(tester, _scope(), permissions: const ['legal.view']);
    expect(read.says(told), isFalse);
  });

  testWidgets('one that has ended since is said to have, and is not shown as it was', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.industries,
      page: (auth, filters) => ActivityScreen(
        auth: auth,
        filters: filters,
        entity: 1,
        code: 'trading',
        label: 'Trading',
      ),
      answers: {_path: _scope()},
    );
    expect(page.says('Nothing is on record about this activity now'), isTrue);
  });

  testWidgets('a business the reader may not see is not shown as one that does nothing', (
    tester,
  ) async {
    final page = await _open(tester, 404);

    expect(page.says('No activity is recorded'), isFalse);
    expect(page.says('Requirements its activities bring'), isFalse);
  });

  testWidgets('the products to see to first are those of the business, unless it is without them', (
    tester,
  ) async {
    final page = await _open(tester, _scope());
    final asked = page.asked.lastWhere((one) => one.path == '/legal/product-priorities');
    expect(asked.query, {'legal_entity_id': '1'});
    expect(page.says('What to see to first'), isTrue);

    final without = await openLegalScreen(
      tester,
      LegalModule.industries,
      answers: {_path: _scope()},
      entities: legalEntities([
        {
          'parts_off': ['products'],
        },
      ]),
    );
    expect(without.says('What to see to first'), isFalse);
  });

  // ─── Country by country ───

  Future<LegalScreen> countries(WidgetTester tester) => openLegalScreen(
    tester,
    LegalModule.industries,
    page: (auth, filters) => IndustryCoverageScreen(auth: auth, filters: filters),
    answers: {'/legal/activity-coverage': _coverage, '/legal/choices/view': legalChoices()},
  );

  testWidgets('before the first country one piece says so and leads to where one is added', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.industries,
      page: (auth, filters) => IndustryCoverageScreen(auth: auth, filters: filters),
      answers: {
        '/legal/activity-coverage': {..._coverage, 'data': <Json>[]},
        '/legal/choices/view': legalChoices(),
      },
    );

    expect(page.times('No country is on record yet.'), 1);
    expect(page.lines, isNot(contains('0')));
    expect(find.text('Countries & places'), findsOneWidget);
  });

  testWidgets('a country with nothing researched is listed like the others and says so', (
    tester,
  ) async {
    final page = await countries(tester);
    _inOrder(page, [
      'Countries with approved rules about an activity',
      '1',
      'Out of 2 countries on record.',
      'Kuwait',
      '3 rules for every business, approved rules about 1 activity',
      'Not researched in any country',
      '2',
      'Trading and Import and export',
      // Said over the countries it is true of, and not again in each.
      'No activity researched',
      'It does not mean that nothing applies.',
      'Oman',
      '0 rules for every business',
    ]);

    await page.tap('Kuwait');
    _inOrder(page, [
      'Cosmetics',
      'Rules approved',
      '3 recorded, 2 with a source, 2 approved',
      'Import and export',
      'Recorded, none in force',
      '1 recorded, 0 with a source, 0 approved',
    ]);
  });

  testWidgets('one activity is read across every country', (tester) async {
    final page = await countries(tester);
    await page.tap('Every country');
    await page.tap('Every activity');
    await page.tap('Import and export');
    await page.tap('Apply');

    _inOrder(page, [
      'Countries with approved rules about Import and export',
      '0',
      'Kuwait',
      'Recorded, none in force',
      'Oman',
      'Not researched',
    ]);
  });

  // ─── In Arabic, at large text ───

  group('in Arabic nothing is left in English, turned round or cut, at large text', () {
    final pages = {
      'the business': (null, 'المتطلب 10', 'الكويت، بسبب مستحضرات التجميل'),
      'an activity': (
        (dynamic auth, dynamic filters) => ActivityScreen(
          auth: auth,
          filters: filters,
          entity: 1,
          code: 'cosmetics',
          label: 'Cosmetics',
        ) as Widget,
        null,
        'يترتب عليه متطلب واحد',
      ),
      'the countries': (
        (dynamic auth, dynamic filters) =>
            IndustryCoverageScreen(auth: auth, filters: filters) as Widget,
        'الكويت',
        '3 مسجَّلة، 2 لها مصدر، 2 معتمدة',
      ),
    };

    for (final MapEntry(key: name, value: (page, part, says)) in pages.entries) {
      testWidgets(name, (tester) async {
        final opened = await openLegalScreen(
          tester,
          LegalModule.industries,
          page: page,
          answers: {
            _path: _scope(),
            '/legal/activity-coverage': _coverage,
            '/legal/product-priorities': productPriorities(),
          },
          permissions: _owner,
          locale: 'ar',
          textScale: 1.5,
        );
        if (part != null) await opened.tap(part);

        expect(opened.says(says), isTrue, reason: opened.lines.join('\n'));
        expect(opened.driftingFigures(), isEmpty);
        expect(opened.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
        // The books' own name, and what a licence says as it was written.
        expect(
          opened.lines.where((line) => RegExp('[A-Za-z]{2}').hasMatch(line)).toSet(),
          switch (name) {
            'the business' => {'أرقامه من دفاتر First Trading.'},
            'an activity' => {'مرخَّص باسم Cosmetics', 'منذ 1 يناير 2026، مؤكَّد\nLicence SYN-1'},
            _ => isEmpty,
          },
        );
        expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
      });
    }
  });
}
