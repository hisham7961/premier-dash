/// What the center looks at without anybody asking, on a handset.
///
/// A look that did not finish knows nothing, and never reads as one that found nothing; and what a
/// look could not see stands beside what it found.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/monitoring_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _subjects = '/legal/monitoring/subjects';
const _runs = '/legal/monitoring/runs';

const _named = {
  'regulatory_changes': ('Changes in the law', 'تغييرات القانون'),
  'sales': ('Sales', 'المبيعات'),
  'missing_invoices': ('Missing invoices', 'الفواتير الناقصة'),
  'financial_readiness': ('Financial readiness', 'الجاهزية المالية'),
  'annual_audit': ('Annual audit', 'التدقيق السنوي'),
  're_evaluation': ('What it owes, worked out again', 'إعادة حساب ما عليه'),
};
const _cadences = {
  'daily': ('Every day', 'كل يوم'),
  'weekly': ('Every week', 'كل أسبوع'),
  'monthly': ('Every month', 'كل شهر'),
};
const _states = {
  'running': ('Running', 'جارٍ'),
  'finished': ('Finished', 'اكتمل'),
  'failed': ('Did not finish', 'لم يكتمل'),
  'refused': ('Was not allowed to run', 'لم يُسمح بتشغيله'),
};

Json _word(Map<String, (String, String)> table, String code) =>
    both(table[code]!.$1, table[code]!.$2, code);

/// Orders nobody invoiced, some of them already there at the look before.
Json _found([Json over = const {}]) => {
  'id': 7,
  'what': both(
    'Confirmed orders with no invoice',
    'طلبات مؤكدة بلا فاتورة',
    'orders_wait_to_be_invoiced',
  ),
  'how_many': 12,
  'how_many_new': 3,
  'company': {'id': 1, 'name': 'First company'},
  'about': [
    {'id': 16, 'kind': 'sales_order'},
  ],
  'link': '/legal/status/16?entity=1',
  ...over,
};

/// A look that finished, saw everything and found what it is given.
Json _look(
  String subject, {
  String state = 'finished',
  List<Json> findings = const [],
  Json over = const {},
}) => {
  'id': 12,
  'entity': {'id': 1, 'name': 'First Trading', 'name_ar': 'الأولى للتجارة'},
  'subject': _word(_named, subject),
  'cause': both('On schedule', 'في موعده', 'schedule'),
  'state': _word(_states, state),
  'why': null,
  'found': findings.length,
  'touched': <dynamic>[],
  'research': both(
    'Paid research is turned off, so no model was asked and nothing was spent.',
    'البحث المدفوع متوقف، فلم يُسأل أي نموذج ولم يُنفق شيء.',
    'off',
  ),
  'started_at': '2026-12-22T09:43:56+00:00',
  'finished_at': '2026-12-22T09:43:58+00:00',
  'findings': findings,
  'findings_withheld': 0,
  'companies_read': [
    {'id': 1, 'name': 'First company'},
  ],
  'companies_read_count': 1,
  'left_out': <dynamic>[],
  'not_looked': <dynamic>[],
  'told': {'notices': 0, 'people': 0, 'attempts': 0, 'receipts': 0},
  ...over,
};

/// What a look had to leave out.
Json _gap([Json over = const {}]) => {
  'why': both(
    'Orders have never been read from Odoo for this company.',
    'لم تُقرأ طلبات هذه الشركة من Odoo قط.',
    'orders_were_never_read',
  ),
  'company': {'id': 1, 'name': 'First company'},
  'is_company_withheld': false,
  ...over,
};

Json _row(String subject, {String cadence = 'daily', String? next = '2026-12-23', Json? last}) => {
  'subject': _word(_named, subject),
  'cadence': _word(_cadences, cadence),
  'next_on': next,
  'last': last,
};

Json _watched(List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'meta': {'is_watched': true, 'paid_research': false, 'may_change': false, ...over},
};

Json _looks(List<Json> rows, [int? total]) => {
  'data': rows,
  'meta': {'total': total ?? rows.length, 'current_page': 1, 'last_page': 1},
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  Object? looks,
  String? subject,
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.monitoring,
  page: subject == null
      ? null
      : (auth, filters) => SubjectScreen(
          desk: Desk(auth: auth, filters: filters, entity: const {'id': 1}),
          subject: subject,
        ),
  answers: {_subjects: answer, _runs: ?looks, ...more},
  locale: locale,
  textScale: textScale,
  brightness: brightness,
);

/// The day as a row says it: its year only where that is not the one that runs.
String _listed(String day) =>
    const Formats('en').dayInList(day).replaceAll(RegExp('[\u2066-\u2069]'), '');

void main() {
  testWidgets('the page counts the subjects where something was found, and names what was missed', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _watched([
        _row('regulatory_changes', last: _look('regulatory_changes')),
        _row('sales'),
        _row(
          'missing_invoices',
          cadence: 'weekly',
          next: '2026-12-26',
          last: _look(
            'missing_invoices',
            findings: [
              _found(),
              _found({
                'id': 8,
                'what': both('Goods received with no bill', 'بضائع مستلمة بلا فاتورة مورّد'),
                'how_many': 2,
                'how_many_new': 2,
              }),
            ],
          ),
        ),
        _row(
          'financial_readiness',
          cadence: 'monthly',
          last: _look(
            'financial_readiness',
            over: {
              'not_looked': [_gap()],
            },
          ),
        ),
        _row('annual_audit', last: _look('annual_audit', state: 'failed')),
      ]),
    );

    expect(page.last(_subjects).query['entity'], '1');
    expect(
      page.reads([
        'Subjects where something was found',
        '1',
        // They were looked at on one day, so it is said once and not in every row.
        'Out of 5 that are watched, last on ${_listed('2026-12-22')}',
      ]),
      isTrue,
    );
    // Each rhythm with the day it comes round next.
    expect(page.reads(['Every day', _listed('2026-12-23')]), isTrue);
    expect(
      page.reads([
        '1 look did not finish',
        '1 look could not see everything',
        '1 subject has not been looked at yet',
        'Paid research is turned off',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'What it found',
        'Missing invoices',
        'Every week',
        'Confirmed orders with no invoice\n3 of them new',
        '12',
        'Goods received with no bill\nAll of them new',
        '2',
      ]),
      isTrue,
    );
    expect(page.reads(['Not looked at yet', 'Sales', 'Every day']), isTrue);
    // What there is something to read about comes first.
    expect(
      page.lines.indexOf('Missing invoices'),
      lessThan(page.lines.indexOf('Changes in the law')),
    );
  });

  testWidgets('nothing found is said only of a look that finished, beside what it could not see', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _watched([
        _row('regulatory_changes', last: _look('regulatory_changes', state: 'failed')),
        _row('sales', last: _look('sales', state: 'refused')),
        _row(
          'financial_readiness',
          last: _look(
            'financial_readiness',
            over: {
              'not_looked': [_gap(), _gap()],
            },
          ),
        ),
        _row(
          'missing_invoices',
          last: _look('missing_invoices', over: {'found': 2, 'findings_withheld': 2}),
        ),
      ]),
    );

    expect(page.reads(['Changes in the law', 'Every day', 'Did not finish']), isTrue);
    expect(page.reads(['Sales', 'Every day', 'Was not allowed to run']), isTrue);
    expect(
      page.reads([
        'Financial readiness',
        'Every day',
        'Nothing found',
        '2 things could not be looked at',
      ]),
      isTrue,
    );
    // What a reader may not see is not nothing.
    expect(
      page.reads(['Missing invoices', 'Every day', '2 findings are withheld from you']),
      isTrue,
    );
    expect(page.times('Nothing found'), 1);
  });

  testWidgets('a subject opens on its last look: what it found, what it missed, who was told', (
    tester,
  ) async {
    final last = _look(
      'missing_invoices',
      findings: [_found()],
      over: {
        'left_out': [
          _gap({'why': both('The company is not active in Odoo.', 'الشركة غير نشطة في Odoo.')}),
        ],
        'told': {'notices': 4, 'people': 2, 'attempts': 3, 'receipts': 1},
      },
    );
    final before = _look('missing_invoices', over: {'id': 5, 'started_at': '2026-12-15T09:00:00Z'});
    final page = await _open(
      tester,
      _watched([_row('missing_invoices', cadence: 'weekly', next: '2026-12-26', last: last)]),
      looks: _looks([last, before], 61),
      more: {'/legal/obligations/16': dutyAnswer('non_compliant')},
    );
    await page.tap('Missing invoices');

    expect(page.last(_runs).query, containsPair('subject', 'missing_invoices'));
    expect(page.says('Every week, last on 22 Dec 2026, next on 26 Dec 2026'), isTrue);
    expect(
      page.reads([
        'What it found',
        'Confirmed orders with no invoice: 12, 3 of them new',
        'First company',
        'What it could not see',
        'First company: The company is not active in Odoo.',
      ]),
      isTrue,
    );
    // Written, tried and arrived are three counts, and none of them stands for another.
    expect(
      page.reads([
        'Who was told',
        'People told',
        '2',
        'Notices written',
        '4',
        'Attempts to deliver',
        '3',
        'Deliveries confirmed',
        '1',
      ]),
      isTrue,
    );
    expect(page.reads(['Why it ran', 'On schedule', 'How it ended', 'Finished']), isTrue);
    expect(page.reads(['Books it read', 'First company']), isTrue);
    expect(page.says('Paid research'), isFalse, reason: 'this look could not have asked a model');
    expect(
      page.reads([
        'Earlier looks',
        'The latest 2 of 61 looks.',
        _listed('2026-12-15'),
        'Nothing found',
      ]),
      isTrue,
    );

    await page.tap(_listed('2026-12-15'));
    expect(page.says('No notice was written.'), isTrue);
    await page.tester.pageBack();
    await page.settle();

    await page.tap('Confirmed orders with no invoice: 12, 3 of them new');
    expect(page.lines, contains('Duty'), reason: 'a finding opens what it is about');
  });

  testWidgets('a company the reader may not name is counted and not named', (tester) async {
    final last = _look(
      'missing_invoices',
      over: {
        'companies_read_count': 3,
        'not_looked': [
          _gap({'company': null, 'is_company_withheld': true}),
        ],
      },
    );
    final page = await _open(
      tester,
      _watched([_row('missing_invoices', last: last)]),
      subject: 'missing_invoices',
      looks: _looks([last]),
    );

    expect(page.reads(['Books it read', 'First company and 2 more withheld from you']), isTrue);
    expect(page.says('A company withheld from you: Orders have never been read'), isTrue);
  });

  testWidgets('a look that did not finish says that nothing is known, not that nothing was found', (
    tester,
  ) async {
    final last = _look(
      'missing_invoices',
      state: 'failed',
      over: {
        'finished_at': null,
        'why': both(
          'It stopped before it finished. Nothing it would have found is known.',
          'توقف قبل أن يكتمل، فلا يُعرف شيء مما كان سيجده.',
        ),
      },
    );
    final page = await _open(
      tester,
      _watched([_row('missing_invoices', last: last)]),
      subject: 'missing_invoices',
      looks: _looks([last]),
    );

    expect(
      page.reads([
        'What it found',
        'Did not finish',
        'It stopped before it finished.',
        'Who was told',
      ]),
      isTrue,
    );
    expect(page.says('Nothing found'), isFalse);
  });

  testWidgets('statuses worked out again say how many of them moved', (tester) async {
    Json again([Json over = const {}]) => _look(
      're_evaluation',
      over: {
        'cause': both('A rule was put in force or taken back', 'بدأ العمل بقاعدة أو سُحبت'),
        ...over,
      },
    );
    final page = await _open(
      tester,
      _watched([_row('sales')]),
      looks: _looks([
        again({
          'touched': [
            {'kind': 'legal_obligation', 'id': 4},
            {'kind': 'legal_obligation', 'id': 6},
          ],
        }),
        again({'id': 3, 'started_at': '2026-12-21T09:00:00Z'}),
      ]),
    );
    await page.tap('Statuses worked out again');

    expect(page.last(_runs).query, containsPair('subject', 're_evaluation'));
    expect(page.reads(['What it found', '2 statuses were worked out again and moved']), isTrue);
    expect(page.reads(['Why it ran', 'A rule was put in force or taken back']), isTrue);
    expect(
      page.reads([_listed('2026-12-21'), 'Every status was worked out again and none moved']),
      isTrue,
    );
  });

  testWidgets('a notice about a look opens on its subject, for the entity it names', (
    tester,
  ) async {
    final last = _look('missing_invoices', findings: [_found()]);
    final page = await openLegalScreen(
      tester,
      LegalModule.monitoring,
      page: (auth, filters) => Builder(
        builder: (context) => TextButton(
          onPressed: legalLink(
            context,
            '/legal/monitoring?entity=1&subject=missing_invoices',
            auth: auth,
            filters: filters,
          ),
          child: const Text('Open it'),
        ),
      ),
      answers: {
        _subjects: _watched([_row('missing_invoices', cadence: 'weekly', last: last)]),
        _runs: _looks([last]),
      },
    );
    await page.tap('Open it');

    expect(
      page.reads(['Missing invoices', 'First Trading, Every week, last on 22 Dec 2026']),
      isTrue,
      reason: 'nothing else on the page says whose it is',
    );
    expect(page.last(_runs).query, containsPair('entity', '1'));
  });

  testWidgets('a subject nobody has looked at yet says so', (tester) async {
    final page = await _open(tester, _watched([_row('sales')]), looks: _looks([]));
    await page.tap('Sales');

    expect(page.says('Nobody has looked at this yet'), isTrue);
    expect(page.says('Its first look is still to come.'), isTrue);
  });

  testWidgets('an entity for which nothing is watched says why, not that nothing was found', (
    tester,
  ) async {
    final page = await _open(tester, _watched([_row('sales', next: null)], {'is_watched': false}));

    expect(page.says('Nothing is watched for this entity'), isTrue);
    expect(page.says('It is planned or has been wound up, so no look is scheduled.'), isTrue);
    expect(page.says('Subjects where something was found'), isFalse);
  });

  testWidgets('a refusal says who can help, and a failure offers another try', (tester) async {
    final refused = await _open(tester, 403);
    expect(refused.says('Your account does not have access to this.'), isTrue);
    expect(refused.lines, isNot(contains('Try again')));

    final failed = await _open(tester, 500);
    expect(failed.lines, contains('Try again'));
  });

  testWidgets('the way to where the rhythm is changed is offered only to whoever may change it', (
    tester,
  ) async {
    for (final may in const [true, false]) {
      final page = await _open(tester, _watched([_row('sales')], {'may_change': may}));

      expect(page.says('Change how often'), may);
    }
  });

  testWidgets('in Arabic the monitoring is Arabic, with Western digits that stay in place', (
    tester,
  ) async {
    final last = _look(
      'missing_invoices',
      findings: [_found()],
      over: {
        'not_looked': [_gap()],
      },
    );
    final page = await _open(
      tester,
      _watched([_row('missing_invoices', cadence: 'weekly', next: '2026-12-26', last: last)]),
      looks: _looks([last]),
      locale: 'ar',
    );

    void sound() {
      expect(page.driftingFigures(), isEmpty);
      for (final line in page.lines) {
        expect(line, isNot(matches(RegExp('[٠-٩]'))));
        expect(
          line.replaceAll(RegExp('First (Trading( Company)?|company)|Odoo'), ''),
          isNot(matches(RegExp('[A-Za-z]{4,}'))),
        );
      }
    }

    expect(
      page.reads(['طلبات مؤكدة بلا فاتورة\nمنها 3 جديدة', '12', 'أمر واحد تعذّر فحصه']),
      isTrue,
    );
    sound();

    await page.tap('الفواتير الناقصة');
    expect(page.says('كل أسبوع، آخر فحص في 22 ديسمبر 2026، والقادم في 26 ديسمبر 2026'), isTrue);
    sound();
  });

  for (final locale in const ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('it fits a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        final last = _look(
          'missing_invoices',
          findings: [_found()],
          over: {
            'not_looked': [_gap()],
            'told': {'notices': 4, 'people': 2, 'attempts': 3, 'receipts': 1},
          },
        );
        final page = await _open(
          tester,
          _watched([_row('missing_invoices', cadence: 'weekly', last: last), _row('sales')]),
          looks: _looks([
            last,
            _look('missing_invoices', over: {'id': 5}),
          ]),
          locale: locale,
          textScale: 1.5,
          brightness: brightness,
        );
        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);

        await page.tap(locale == 'ar' ? 'الفواتير الناقصة' : 'Missing invoices');
        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
      });
    }
  }
}
