/// A company from the decision to form it to the day it is struck off, on a handset: where each
/// step stands, what shows that it was done, and everything that happened.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show ExpansionTile;

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

const _planned = <String, dynamic>{
  'kind': 'planned',
  'source': 'planned',
  'registration_number': null,
  'company_links': <Json>[],
};

Json _stage(int id, Json name, String status, Json statusName, [Json over = const {}]) => {
  'id': id,
  ...name,
  'status': status,
  'status_name': statusName,
  'is_settled': false,
  'needs': null,
  'waits_for': const <Json>[],
  'task': null,
  'settled_on': null,
  'settled_by': null,
  'note': null,
  'evidence': null,
  'decision': null,
  'registration': null,
  'bank_opening': null,
  ...over,
};

final _forming = {
  'id': 7,
  'kind': 'incorporation',
  ...called('Forming the company', 'تأسيس الشركة'),
  'state': 'open',
  'state_name': called('Under way', 'جارٍ'),
  'opened_on': '2026-11-12',
  'note': null,
  'closed_on': null,
  'closing_note': null,
  'finished': 1,
  'stages': [
    _stage(1, called('Name reserved', 'حجز الاسم'), 'done', called('Done', 'تمت'), {
      'is_settled': true,
      'settled_on': '2026-12-02',
      'settled_by': 'First Clerk',
      'evidence': {'title': 'Reservation letter', 'title_ar': 'خطاب الحجز', 'title_masked': false},
    }),
    _stage(
      2,
      called('Memorandum and articles', 'عقد التأسيس'),
      'in_progress',
      called('Under way', 'جارية'),
      {
        'task': {'owner': 'First Clerk', 'due_on': '2026-12-19', 'is_late': true},
        'needs': said('The signed memorandum.', 'عقد التأسيس الموقَّع.'),
      },
    ),
    _stage(
      3,
      called('Capital deposited', 'إيداع رأس المال'),
      'waiting',
      called('Not started', 'لم تبدأ'),
      {
        'waits_for': [called('Memorandum and articles', 'عقد التأسيس')],
      },
    ),
    _stage(4, called('Licence issued', 'إصدار الرخصة'), 'blocked', called('Held up', 'متعثرة'), {
      'task': {
        'owner': null,
        'due_on': null,
        'is_late': false,
        'blocked_reason': 'The authority asked for a lease',
      },
    }),
  ],
};

Json _event(String on, String name, String title, [Json over = const {}]) => {
  'on': on,
  ...called(name),
  'about': const {'type': 'registration', 'id': 1},
  'masked': false,
  'title': title,
  'title_ar': null,
  ...over,
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester, {
    Json company = const {},
    Json life = const {},
    List<Json> successions = const [],
    Json timeline = const {'events': <Json>[], 'undated': <Json>[]},
    List<Json> acts = const [],
    Map<String, Object> more = const {},
    List<String> then = const [],
    String locale = 'en',
    double textScale = 1,
  }) => openCompany(
    tester,
    recordOf(
      company: company,
      life: life,
      successions: successions,
      timeline: timeline,
      acts: acts,
      more: more,
    ),
    company: company,
    permissions: writer,
    locale: locale,
    textScale: textScale,
    then: [if (locale == 'ar') 'مسيرة الشركة' else 'Lifecycle', ...then],
  );

  group('The steps of forming a company', () {
    testWidgets('each says where it stands, who has it and what shows it, in either language', (
      tester,
    ) async {
      final english = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
      );
      english.inOrder(['Forming the company', '1 of 4 steps finished, started on 12 Nov 2026']);
      english.inOrder(['Name reserved', 'Ended on 2 Dec 2026', 'Done']);
      english.inOrder(['Memorandum and articles', 'First Clerk, was due on 19 Dec 2026', 'Late']);
      english.inOrder(['Capital deposited', 'Nobody has it', 'Not started']);
      english.inOrder(['Licence issued', 'Nobody has it', 'Held up']);

      for (final step in ['Name reserved', 'Memorandum and articles', 'Licence issued']) {
        await english.tap(step);
      }
      english.inOrder(['Document', 'Reservation letter']);
      english.inOrder(['What it needs', 'The signed memorandum.']);
      english.inOrder(['Held up by', 'The authority asked for a lease']);

      final arabic = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
        locale: 'ar',
      );
      arabic.inOrder(['تأسيس الشركة', 'حجز الاسم', 'تمت', 'عقد التأسيس', 'متأخرة', 'لم تبدأ']);
      expect(arabic.driftingFigures(), isEmpty);
    });

    testWidgets('following the work forms nothing, and what is still missing is said', (
      tester,
    ) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'formation': {
            'ready': false,
            'decision': null,
            'reasons': [said('There is no decision on record to form this company.')],
          },
        },
      );

      expect(page.says('Following the work forms nothing by itself.'), isTrue);
      expect(page.says('There is no decision on record to form this company.'), isTrue);
      expect(page.says('It can be entered as a registered company.'), isFalse);
      expect(page.says('Mergers and takeovers'), isFalse);
    });

    testWidgets('a step is finished at a desk, so none is offered here', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
        then: ['Memorandum and articles'],
      );

      expect(page.asked.map((one) => one.method).toSet(), {'GET'});
      expect(find.byType(EditableText), findsNothing);
    });
  });

  group('Closing one', () {
    final waiting = {
      'registrations': [
        {'id': 41, 'kind_name': called('Value added tax'), 'number': 'EXAMPLE-VAT-1'},
      ],
      'stages': <Json>[],
    };

    testWidgets('what stands in the way is named, and only while somebody is closing it', (
      tester,
    ) async {
      final closing = await open(tester, life: {'status': 'liquidating', 'closing': waiting});
      closing.inOrder(['Registrations to end first', 'Value added tax', 'EXAMPLE-VAT-1']);

      final running = await open(tester, life: {'closing': waiting});
      expect(running.says('Registrations to end first'), isFalse);
    });

    testWidgets('one that is struck off keeps everything that was on record', (tester) async {
      final over = {
        ..._forming,
        'kind': 'dissolution',
        ...called('Closing the company'),
        'state': 'finished',
        'state_name': called('Finished on'),
        'closed_on': '2026-12-20',
      };
      final page = await open(
        tester,
        life: {
          'status': 'dissolved',
          'cases': [over],
        },
        timeline: {
          'events': [
            _event('2026-12-20', 'The company was dissolved', 'First Trading'),
            _event('2020-03-01', 'The company was formed', 'First Trading'),
          ],
          'undated': <Json>[],
        },
      );

      page.inOrder(['The company was dissolved', 'The company was formed', 'Closing the company']);
      expect(page.says('Finished on 20 Dec 2026'), isTrue);
    });
  });

  group('Everything that happened', () {
    testWidgets('it opens with the latest, and the rest is asked for', (tester) async {
      final page = await open(
        tester,
        timeline: {
          'events': [
            for (var i = 12; i >= 1; i--)
              _event('2026-01-${'$i'.padLeft(2, '0')}', 'A registration began', 'EXAMPLE-$i'),
          ],
          'undated': [_event('2026-01-01', 'A place opened', 'Old store')..['on'] = null],
        },
      );
      expect(page.says('EXAMPLE-12'), isTrue);
      expect(page.lines, isNot(contains('EXAMPLE-2')));

      await page.tap('Show 3 earlier');
      expect(page.lines, containsAll(['EXAMPLE-2', 'EXAMPLE-1']));
      page.inOrder(['A place opened', 'No date', 'Old store']);
    });

    testWidgets('what was taken back stays and says so, and a decision opens', (tester) async {
      final page = await open(
        tester,
        acts: [actOf()],
        timeline: {
          'events': [
            _event('2026-05-12', 'A decision was taken', 'Appoint a representative', {
              'about': {'type': 'act', 'id': 71},
              'record_state': 'withdrawn',
            }),
            _event('2026-05-01', 'A decision was taken', '', {
              'about': {'type': 'act', 'id': 72},
              'masked': true,
              'title': null,
            }),
          ],
          'undated': <Json>[],
        },
      );
      page.inOrder(['Appoint a representative', 'Taken back', 'A decision was taken', 'Withheld']);

      await page.tap('Appoint a representative');
      expect(page.says('This is our own record of a decision'), isTrue);
    });

    testWidgets('nothing on record is said, and not drawn as an empty list', (tester) async {
      expect((await open(tester)).says('Nothing is on record yet.'), isTrue);
    });
  });

  testWidgets('a merger is told from this company\u2019s side, and one out of reach is not named', (
    tester,
  ) async {
    Json passed(int id, String side, Json over) => {
      'id': id,
      'side': side,
      'company': called('Second Company'),
      'withheld': false,
      'structure': called('Merger'),
      'effective_on': '2026-06-30',
      'effect': said('What the two agreed. Nothing here shows that it has effect in law.'),
      'decision': null,
      'consideration': null,
      'conditions': <String>[],
      'withdrawn_at': null,
      'withdrawal_reason': null,
      ...over,
    };
    final page = await open(
      tester,
      successions: [
        passed(1, 'predecessor', {
          'consideration': {'amount': '250000', 'currency': 'KWD'},
        }),
        passed(2, 'successor', {'company': null, 'withheld': true}),
      ],
      then: ['Second Company'],
    );

    page.inOrder(['Second Company', 'Taken over by this company on 30 Jun 2026', 'Merger']);
    page.inOrder(['In law', 'Nothing here shows that it has effect in law.', '250,000 KWD']);
    page.inOrder(['A company your account does not include', 'Took this company over on 30 Jun']);
  });

  testWidgets('a page that is refused says so, and one that broke offers to try again', (
    tester,
  ) async {
    final refused = await open(tester, more: {'/legal/entities/1/lifecycle': 403});
    expect(refused.says('Not permitted'), isTrue);
    expect(refused.says('Nothing is on record yet.'), isFalse);

    final broken = await open(tester, more: {'/legal/entities/1/timeline': 500});
    expect(broken.says('Not permitted'), isFalse);
    expect(broken.says('Try again'), isTrue);
  });

  for (final locale in const ['ar', 'en']) {
    testWidgets('nothing is cut at one and a half times the text size ($locale)', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
        locale: locale,
        textScale: 1.5,
      );
      for (final row in find.byType(ExpansionTile).evaluate().toList()) {
        await tester.tap(find.byWidget(row.widget));
      }
      await page.settle();

      expect(tester.takeException(), isNull);
      expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
    });
  }
}
