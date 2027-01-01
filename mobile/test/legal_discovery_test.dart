/// Which duties the approved rules put on the companies in view, on a handset: that what nobody can
/// decide is never counted as nothing, that each cut says where its answers lie, and that a company
/// opens on its own duties there.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/discovery_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/what_applies_screen.dart';

import 'layout_fit.dart';
import 'legal_advice.dart' show ar, en;
import 'legal_screen.dart';

const _kuwait = {'id': 1, 'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت', 'level': 'country'};
const _oman = {'id': 4, 'code': 'OM', 'name': 'Oman', 'name_ar': 'عُمان', 'level': 'country'};
const _first = {
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
};
const _second = {'id': 2, 'name': 'Second Holding', 'name_ar': 'الثانية القابضة'};

Json _counts({int yes = 0, int unknown = 0, int exempt = 0, int no = 0, int byHand = 0}) => {
  'yes': yes,
  'unknown': unknown,
  'exempt': exempt,
  'no': no,
  'in_all': yes + unknown + exempt + no,
  'by_a_person': byHand,
};

Json _place(Json place, List<Json> companies, Json counts, {int spokenFor = 0}) => {
  'place': place,
  'companies': companies,
  'counts': counts,
  'subjects_spoken_for': spokenFor,
  'is_switched_off': false,
};

Json _company(Json company, Json counts, {int unruled = 0}) => {
  'company': company,
  'places': 1,
  'places_without_rules': unruled,
  'counts': counts,
  'pass': null,
};

Json _answer(
  Json counts,
  List<Json> places,
  List<Json> companies, {
  int never = 0,
  int unruled = 0,
}) => {
  'data': {
    'counts': counts,
    'subjects': 14,
    'companies_never_gone_through': never,
    'places_without_rules': unruled,
    'places': places,
    'companies': companies,
  },
};

final _known = _answer(
  _counts(yes: 17, unknown: 6, exempt: 3, no: 2, byHand: 1),
  [
    _place(_oman, [_second], _counts()),
    _place(
      _kuwait,
      [_first, _second],
      _counts(yes: 17, unknown: 6, exempt: 3, no: 2),
      spokenFor: 9,
    ),
  ],
  [
    _company(_first, _counts(yes: 12, unknown: 5, exempt: 3, no: 2)),
    _company(_second, _counts(yes: 5, unknown: 1), unruled: 1),
  ],
  never: 1,
  unruled: 1,
);

final _firstDay = _answer(
  _counts(),
  [
    _place(_kuwait, [_first], _counts()),
  ],
  [_company(_first, _counts(), unruled: 1)],
  never: 1,
  unruled: 1,
);

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  double? scale,
}) => openLegalScreen(
  tester,
  LegalModule.discovery,
  answers: {'/legal/discovery': answer},
  locale: locale,
  textScale: scale ?? 1,
);

void main() {
  testWidgets('what an exemption let go is said to be that', (tester) async {
    final page = await _open(tester, _known);
    expect(page.lines, containsAllInOrder([en('legal.applies.counts.exempt'), '3']));
  });

  testWidgets('how many apply leads, and what nobody can decide names the companies to ask', (
    tester,
  ) async {
    final page = await _open(tester, _known);

    expect(page.lines, containsAllInOrder(['Duties that apply', '17']));
    expect(page.says('Out of 28 duties on record that are not closed'), isTrue);
    expect(page.lines, containsAllInOrder([en('legal.applies.counts.unknown'), '6']));
    // The company with the most open questions stands first, each with its own number.
    final lines = page.lines;
    final asked = lines.indexOf(en('legal.applies.counts.unknown'));
    expect(
      lines
          .skip(asked)
          .where(
            (line) => ['First Trading Company W.L.L.', '5', 'Second Holding', '1'].contains(line),
          )
          .take(4),
      ['First Trading Company W.L.L.', '5', 'Second Holding', '1'],
    );
    expect(page.says(en('legal.applies.counts.by_a_person')), isTrue);
    expect(page.driftingFigures(), isEmpty);
  });

  testWidgets('a place no approved rule speaks about says so and has no nought', (tester) async {
    final page = await _open(tester, _known);

    final lines = page.lines;
    final kuwait = lines.lastIndexOf('Kuwait');
    final oman = lines.lastIndexOf('Oman');
    expect(kuwait, isNonNegative);
    expect(oman, greaterThan(kuwait), reason: 'the places with duties stand first');
    expect(page.says('Approved rules: 9 of 14 subjects'), isTrue);
    expect(page.says('Approved rules: None'), isTrue);
  });

  testWidgets('a place with several companies opens on them, and one of them on its duties there', (
    tester,
  ) async {
    final page = await _open(tester, _known);
    await page.tap('Kuwait');
    await page.settle();
    expect(find.byType(WhatAppliesScreen), findsNothing);
    expect(page.times('Second Holding'), greaterThan(1));
  });

  testWidgets('the same answers are read by company, with what each still lacks', (tester) async {
    final page = await _open(tester, _known);
    await page.tap(en('legal.applies.byCompany'));

    // None of them was gone through, so it is said once over all of them.
    expect(page.times('Last gone through: Not yet'), 1);
    expect(page.says('No approved rule in 1 of its places'), isTrue);
  });

  testWidgets('before the first duty it says that nothing is known, and never that none applies', (
    tester,
  ) async {
    for (final (locale, t) in [('en', en), ('ar', ar)]) {
      final page = await _open(tester, _firstDay, locale: locale);

      expect(page.says(t('legal.applies.columns.unknown')), isTrue);
      expect(page.lines, isNot(contains('0')));
      expect(page.says(t('legal.applies.placesWithoutRulesOne')), isTrue);
      expect(page.says(t('legal.applies.neverGoneOne')), isTrue);
      // The way to where a rule is approved.
      expect(page.says(t('legal.law.toPlaces')), isTrue);
    }
  });

  testWidgets('with no company there is nothing to count', (tester) async {
    final page = await _open(tester, _answer(_counts(), const [], const []));

    expect(page.says(en('legal.applies.noCompany')), isTrue);
    expect(page.says(en('legal.applies.counts.yes')), isFalse);
    // What begins it is one press away.
    expect(find.text(en(LegalModule.entities.label)), findsOneWidget);
  });

  testWidgets('it is read in Arabic, with large text and on a narrow telephone', (tester) async {
    final page = await _open(tester, _known, locale: 'ar', scale: 1.5);

    expect(page.says(ar('legal.applies.counts.yes')), isTrue);
    expect(page.says('Kuwait'), isFalse);
    expect(page.driftingFigures(), isEmpty);
    expect(clippedIn(tester, find.byType(DiscoveryScreen)), isEmpty);
  });

  testWidgets(
    'for one company, what no rule knows is said once for all the duties that wait for it',
    (tester) async {
      Json duty(int id, String title, String answer, {List<Json> missing = const []}) => {
        'id': id,
        'title': {'en': title, 'ar': title},
        'topic': {'key': 'employment'},
        'place': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
        'period_key': '2026',
        'due_on': answer == 'yes' ? '2026-12-30' : null,
        'answer': answer,
        'because': {'en': 'Why $title.', 'ar': 'Why $title.'},
        'missing': missing,
        'rules': const <Json>[],
      };
      const staff = {
        'called': {'en': 'Number of employees', 'ar': 'عدد الموظفين'},
        'why': {'en': 'Nobody has recorded this.', 'ar': 'لم يسجله أحد.'},
      };
      final page = await openLegalScreen(
        tester,
        LegalModule.discovery,
        page: (auth, filters) => WhatAppliesScreen(auth: auth, filters: filters),
        answers: {
          '/legal/discovery/1': {
            'data': {
              'company': {..._first, 'is_planned': false},
              'today': '2026-12-31',
              'counts': _counts(yes: 1, unknown: 2),
              'topics': const <Json>[],
              'pass': null,
              'not_worked_out': const <Json>[],
              'unspoken': const {'places': <Json>[]},
              'rows': [
                duty(1, 'File the return', 'yes'),
                duty(2, 'Report the staff', 'unknown', missing: const [staff]),
                duty(3, 'Insure the staff', 'unknown', missing: const [staff]),
              ],
            },
            'meta': const {'total': 3, 'current_page': 1, 'last_page': 1},
          },
        },
      );
      final name = page.lines.where((line) => line.contains('mployees')).toList();
      expect(name, hasLength(1), reason: 'two duties wait for the same thing');
      expect(page.says('Why File the return.'), isFalse);
      expect(page.says('Kuwait, 2026, no date'), isTrue);

      await page.tap('File the return');
      expect(page.says('Why File the return.'), isTrue);
      expect(page.lines, contains(en('legal.applies.toDuty')));
    },
  );

  testWidgets(
    'where only the first of the waiting duties were read, no thing is counted over all',
    (tester) async {
      const staff = {
        'called': {'en': 'Number of employees', 'ar': 'عدد الموظفين'},
        'why': {'en': 'Nobody has recorded this.', 'ar': 'لم يسجله أحد.'},
      };
      final page = await openLegalScreen(
        tester,
        LegalModule.discovery,
        page: (auth, filters) => WhatAppliesScreen(auth: auth, filters: filters),
        answers: {
          '/legal/discovery/1': {
            'data': {
              'company': {..._first, 'is_planned': false},
              'today': '2026-12-31',
              'counts': _counts(yes: 1, unknown: 40),
              'topics': const <Json>[],
              'pass': null,
              'not_worked_out': const <Json>[],
              'unspoken': const {'places': <Json>[]},
              'rows': [
                for (final id in [2, 3])
                  {
                    'id': id,
                    'title': {'en': 'Duty $id', 'ar': 'Duty $id'},
                    'topic': const {'key': 'employment'},
                    'place': const {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
                    'period_key': '2026',
                    'answer': 'unknown',
                    'because': const {'en': 'Why.', 'ar': 'Why.'},
                    'missing': const [staff],
                    'rules': const <Json>[],
                  },
              ],
            },
            'meta': const {'total': 41, 'current_page': 1, 'last_page': 21},
          },
        },
      );

      expect(page.lines, contains(en('legal.inbox.firstOnly', {'shown': '2', 'total': '40'})));
      expect(
        page.lines,
        isNot(contains('2')),
        reason: 'two of the two that were read, not of the forty',
      );
    },
  );
}
