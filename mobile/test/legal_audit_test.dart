/// The audit on a handset, opened and read: what stands open in the books, one check, one finding,
/// the years before, and past periods beside the law of their own time.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/audit.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Bullet;
import 'package:premier_dashboard/ui/screens/legal/audit_check_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_comparison_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_duties_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_finding_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_year_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

const _books = '/legal/entities/1/books-audit';
const _periods = '/legal/entities/1/audit-runs';

const _said = {
  'not_an_audit_opinion': 'A set of checks against recorded data.',
  'not_an_audit_opinion_ar': 'مجموعة فحوص على بيانات مسجَّلة.',
  'source_is_read_only': 'The audit never writes to the source.',
  'source_is_read_only_ar': 'لا يكتب التدقيق في المصدر أبداً.',
  'law_in_force_note': 'Each period is judged on its own rule.',
  'law_in_force_note_ar': 'تُقاس كل فترة بقاعدتها.',
};

Map<String, dynamic> _meta({bool may = true, Map<String, dynamic> over = const {}}) => {
  ..._said,
  'may': {'run': may, 'act': may, 'export': may, 'classify': may},
  ...over,
};

const _company = {'id': 1, 'name': 'First Trading', 'currency_code': 'KWD'};
const _second = {'id': 7, 'name': 'Second Trading', 'currency_code': 'AED'};
const _notHeld = ('Bank statements are not mirrored.', 'كشوف البنك غير منسوخة.');

Map<String, dynamic> _check(String key, [Map<String, dynamic> over = const {}]) => {
  'check': key,
  'title': 'Check $key',
  'title_ar': 'فحص ${key.length}',
  'severity': 'notable',
  'confidence': 'warning',
  'state': 'clean',
  'code': null,
  'reason': null,
  'reason_ar': null,
  'examined': 1200,
  'affected': 0,
  'capped': false,
  'open': 0,
  'explained': 0,
  'new': 0,
  ...over,
};

Map<String, dynamic> _unread(
  String key,
  (String, String) reason, [
  String code = 'source_not_held',
]) => _check(key, {
  'state': 'not_checked',
  'code': code,
  'reason': reason.$1,
  'reason_ar': reason.$2,
  'examined': null,
});

final _checks = [
  _check('possible_duplicates', {
    'state': 'found',
    'affected': 12,
    'open': 9,
    'explained': 1,
    'new': 2,
  }),
  _check('payment_status', {
    'state': 'found',
    'severity': 'urgent',
    'confidence': 'confirmed',
    'affected': 3,
    'open': 3,
  }),
  _check('entries_balance'),
  _unread('bank_statements', _notHeld),
  _unread('fixed_assets', _notHeld),
  _unread('loans', (
    'Nobody has said which accounts are whose.',
    'لم يحدّد أحد غرض الحسابات.',
  ), 'accounts_not_named'),
  _unread('exchange_rates', (
    'Every entry is in the currency of the books.',
    'كل القيود بعملة الدفاتر.',
  ), 'nothing_to_examine'),
];

Map<String, dynamic> _run([Map<String, dynamic> over = const {}]) => {
  'id': 40,
  'company_id': 1,
  'span': 'recent',
  'state': 'complete',
  'from': '2025-12-01',
  'to': '2026-12-22',
  'starts_at': 'usual_window',
  'earliest_record': '2024-10-02',
  'checks_asked': 7,
  'checks_settled': 7,
  'opened_by': null,
  'opened_at': '2026-12-22T02:10:00Z',
  'finished_at': '2026-12-22T02:11:00Z',
  ...over,
};

Map<String, dynamic> _now({Map<String, dynamic> over = const {}, bool may = true}) => {
  'data': {
    'companies': [_company],
    'companies_not_open': 0,
    'company': _company,
    'last_run': _run(),
    'history_run': null,
    'running': <dynamic>[],
    'open': 12,
    'urgent': 3,
    'new': 2,
    'explained': 1,
    'checks': _checks,
    'withheld': <dynamic>[],
    ...over,
  },
  'meta': _meta(may: may),
};

const _about = {
  'check': 'payment_status',
  'title': 'Payment state against what is owed',
  'title_ar': 'حالة السداد مقابل المستحق',
  'severity': 'urgent',
  'confidence': 'confirmed',
  'method': 'Each document is read twice.',
  'method_ar': 'يُقرأ كل مستند مرتين.',
  'remediation': 'Open the document in Odoo and look at its reconciliation.',
  'remediation_ar': 'افتح المستند في أودو وراجع تسويته.',
};

Map<String, dynamic> _line(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'check': 'payment_status',
  'title': _about['title'],
  'title_ar': _about['title_ar'],
  'severity': 'urgent',
  'confidence': 'confirmed',
  'condition': 'settled_but_owed',
  'note': 'It is marked paid and 40.500 is still owed.',
  'note_ar': 'مسجَّل مدفوعاً وما زال 40.500 مستحقاً.',
  'kind': 'invoice',
  'reference': 'INV/2026/$id',
  'date': '2026-03-04',
  'amount': '-40.500000',
  'currency': 'KWD',
  'currency_decimals': 3,
  'affected_periods': ['2026-03'],
  'state': 'open',
  'new': false,
  'first_seen_at': '2026-12-01T02:10:00Z',
  'last_seen_at': '2026-12-22T02:10:00Z',
  'gone_at': null,
  'reopened_at': null,
  'link': {'type': 'invoice', 'id': 900 + id},
  ...over,
};

const _leftOut = [
  {
    'count': 51,
    'en': 'Documents compared by their totals only.',
    'ar': 'مستندات قورنت بإجمالياتها فقط.',
  },
  {
    'count': null,
    'en': 'The time of posting is not copied from Odoo.',
    'ar': 'وقت الترحيل لا يُنسَخ من أودو.',
  },
];

Map<String, dynamic> _ran([Map<String, dynamic> over = const {}]) => {
  'from': '2025-12-01',
  'to': '2026-12-22',
  'finished_at': '2026-12-22T02:11:00Z',
  'state': 'found',
  'code': null,
  'reason': null,
  'reason_ar': null,
  'examined': 1200,
  'unjudged': <dynamic>[],
  ...over,
};

Map<String, dynamic> _list(
  List<Map<String, dynamic>> rows, [
  Map<String, dynamic> over = const {},
]) => {
  'data': rows,
  'meta': _meta(
    over: {
      'check': _about,
      'looked_at': _ran(),
      'company': _company,
      'page': 1,
      'per_page': 25,
      'total': rows.length,
      'last_page': 1,
      ...over,
    },
  ),
};

Map<String, dynamic> _finding({Map<String, dynamic> over = const {}, bool may = true}) => {
  'data': {
    ..._line(1),
    'finding_type': 'payment_status',
    'scope': {'company_id': 1, 'other_company_id': null, 'from': '2026-03-01', 'to': '2026-03-31'},
    'evidence': {
      'kind': 'invoice',
      'reference': 'INV/2026/1',
      'values': [
        {
          'label': 'Total',
          'label_ar': 'الإجمالي',
          'value': '1250.500000',
          'kind': 'money',
          'currency': 'KWD',
          'currency_decimals': 3,
        },
        {'label': 'Quantity', 'label_ar': 'الكمية', 'value': '12.500000', 'kind': 'quantity'},
        {
          'label': 'State',
          'label_ar': 'الحالة',
          'value': 'Paid',
          'value_ar': 'مدفوعة',
          'kind': 'text',
        },
        {'label': 'Salary', 'label_ar': 'الراتب', 'value': null, 'kind': 'money', 'withheld': true},
      ],
    },
    'method': _about['method'],
    'method_ar': _about['method_ar'],
    'remediation': _about['remediation'],
    'remediation_ar': _about['remediation_ar'],
    'party': {'name': 'A customer', 'withheld': false},
    'other_link': null,
    'company': _company,
    'other_company': null,
    'explanation': null,
    'requests': <dynamic>[],
    'may_be_asked': [
      {'id': 5, 'name': 'The bookkeeper'},
    ],
    ...over,
  },
  'meta': _meta(may: may),
};

const _request = {
  'id': 3,
  'state': 'requested',
  'note': 'Match it to its payment.',
  'withheld': false,
  'requested_by': 'The owner',
  'requested_at': '2026-12-20T09:00:00Z',
  'task': {
    'id': 8,
    'state': 'in_progress',
    'assigned_to': 'The bookkeeper',
    'target_on': '2027-01-15',
  },
};

Map<String, dynamic> _lookBack([Map<String, dynamic> over = const {}]) => {
  ..._run({
    'id': 50,
    'span': 'history',
    'from': '2023-01-01',
    'starts_at': 'formation',
    'earliest_record': '2025-10-02',
    ...over,
  }),
  'company': _company,
  'stretches': [
    {'from': '2026-01-01', 'to': '2026-12-22', 'checks': _checks},
    {
      'from': '2023-01-01',
      'to': '2023-12-31',
      'checks': [
        for (final check in _checks)
          _unread('${check['check']}', (
            'No record of these days is held.',
            'لا سجلات محفوظة لهذه الأيام.',
          ), 'outside_coverage'),
      ],
    },
  ],
  'withheld': over['withheld'] ?? <dynamic>[],
};

Map<String, Object> _years({Map<String, dynamic>? run}) => {
  _books: _now(),
  '$_books/sweeps': {
    'data': [if (run != null) _run(run)],
    'meta': _meta(over: {'formed_on': '2023-01-01', 'max_years': 40}),
  },
  if (run != null) '$_books/sweeps/${run['id']}': {'data': run, 'meta': _meta()},
};

Map<String, dynamic> _comparison([Map<String, dynamic> over = const {}]) => {
  'id': 9,
  'subject': 'sales_tax',
  'is_carried': false,
  'waits_for_somebody': false,
  'time': {'spent_seconds': 40, 'left_seconds': null},
  'state': 'complete',
  'period_frequency': 'quarter',
  'from_formation': true,
  'scope': {'from': '2024-01-01', 'to': '2025-12-31', 'company_count': 1, 'currency': 'KWD'},
  'formation_on_record': '2024-01-01',
  'earliest_mirrored_document': '2024-10-02',
  'period_counts': {'total': 8, 'examined': 5, 'not_checked': 3, 'not_attempted': 0},
  'opened_at': '2026-12-20T09:00:00Z',
  'finished_at': '2026-12-20T09:01:00Z',
  ...over,
};

const _before = (
  'This period ends before the earliest document held.',
  'تنتهي هذه الفترة قبل أقدم مستند محفوظ.',
);

Map<String, dynamic> _differs([Map<String, dynamic> over = const {}]) => {
  'id': 71,
  'finding_type': 'recorded_tax_differs_from_rule_in_force',
  'finding_type_description': 'The two figures differ. Neither is said to be right.',
  'finding_type_description_ar': 'يختلف الرقمان، ولا يُقال أيهما الصحيح.',
  'affected_periods': ['2025-Q3'],
  'confidence': 'rule_applied',
  'confidence_description': 'Worked out from an approved rule.',
  'confidence_description_ar': 'محسوب من قاعدة معتمَدة.',
  'remediation': 'Compare it with the return that was filed.',
  'remediation_ar': 'قارِنه بالإقرار المقدَّم.',
  'figures': {
    'tax_recorded': '500.000',
    'tax_estimated': '412.500',
    'difference': '87.500',
    'sales_base': '10000.000',
  },
  'figures_state': 'ok',
  'figures_reason': null,
  'figures_reason_ar': null,
  'currency': 'KWD',
  'currency_decimals': 3,
  'rules': [
    {
      'rule_version_id': 9,
      'title': 'Standard rate',
      'title_ar': 'النسبة الأساسية',
      'version': '2025.01',
      'from': '2025-07-01',
      'to': '2025-09-30',
    },
  ],
  'requests': <dynamic>[],
  ...over,
};

Map<String, dynamic> _compared({Map<String, dynamic> over = const {}, bool may = true}) => {
  'data': {
    ..._comparison(),
    'periods': [
      for (final (at, quarter) in [
        for (final year in ['2024', '2025'])
          for (final part in ['Q1', 'Q2', 'Q3', 'Q4']) '$year-$part',
      ].indexed)
        {'key': quarter, 'state': at < 3 ? 'not_checked' : 'examined', 'findings_count': 0},
    ],
    'findings': [
      _differs(),
      _differs({
        'id': 72,
        'finding_type': 'period_precedes_mirrored_history',
        'affected_periods': ['2024-Q1', '2024-Q2', '2024-Q3'],
        'figures': <String, dynamic>{},
      }),
    ],
    'not_checked': [
      for (final quarter in ['2024-Q1', '2024-Q2', '2024-Q3'])
        {
          'period_key': quarter,
          'unavailable_reason': 'before_coverage',
          'reason': _before.$1,
          'reason_ar': _before.$2,
        },
    ],
    'not_attempted': <dynamic>[],
    'withheld': <dynamic>[],
    ...over,
  },
  'meta': _meta(may: may),
};

const _place = {'id': 3, 'code': 'XA', 'name': 'Exampleland', 'name_ar': 'بلد المثال'};

/// One duty of a past year, a quarterly return that fell due and that nothing shows.
Map<String, dynamic> _duty([Map<String, dynamic> over = const {}]) => {
  'from': '2024-01-01',
  'to': '2024-03-31',
  'happened_on': null,
  'due_on': '2024-04-30',
  'shown_on': null,
  'shown_by': null,
  'stands': 'nothing_on_record',
  'rule_version_id': 9,
  'followed': null,
  'no_date': null,
  'reason': null,
  'missing': <dynamic>[],
  'link': null,
  ...over,
};

/// Two years of what the law asked for: one with something to look at, and one no rule covers.
Map<String, dynamic> _ofDuties({
  Map<String, dynamic> over = const {},
  bool may = true,
}) => _compared(
  may: may,
  over: {
    'subject': 'duties',
    'is_carried': true,
    'period_frequency': 'year',
    'time': {'spent_seconds': 130, 'left_seconds': null},
    'period_counts': {'total': 2, 'examined': 1, 'not_checked': 1, 'not_attempted': 0},
    'periods': [
      {
        'key': '2023',
        'start': '2023-01-01',
        'end': '2023-12-31',
        'state': 'not_checked',
        'reason': 'No approved rule was in force.',
        'reason_ar': 'لم تكن أي قاعدة معتمَدة نافذة.',
        'compared': null,
      },
      {
        'key': '2024',
        'start': '2024-01-01',
        'end': '2024-12-31',
        'state': 'examined',
        'reason': null,
        'reason_ar': null,
        'compared': {
          'counts': {'nothing_on_record': 1, 'on_record': 2, 'not_settled': 1},
          'gaps': 1,
          'taxes': null,
        },
      },
    ],
    'not_checked': [
      {
        'period_key': '2023',
        'unavailable_reason': 'no_rule_in_force',
        'reason': 'No approved rule was in force.',
        'reason_ar': 'لم تكن أي قاعدة معتمَدة نافذة.',
      },
    ],
    'findings': [
      _differs({
        'id': 81,
        'finding_type': 'nothing_shows_a_duty_was_met',
        'finding_type_description': 'Nothing held here shows that it was done.',
        'finding_type_description_ar': 'لا شيء محفوظاً هنا يبيّن أنه أُنجز.',
        'affected_periods': ['2024'],
        'figures': <String, dynamic>{},
        'currency': null,
        'currency_decimals': null,
      }),
    ],
    'opened': {
      'key': '2024',
      'rules': [
        {
          'rule_id': 5,
          'kind': 'filing_requirement',
          'title': 'Quarterly return',
          'title_ar': 'الإقرار الربعي',
          'jurisdiction': _place,
          'counts': {'nothing_on_record': 1, 'on_record': 2, 'not_settled': 1},
          'finding_ids': [81],
          'duties': [
            _duty(),
            _duty({
              'from': '2024-04-01',
              'to': '2024-06-30',
              'due_on': '2024-07-30',
              'shown_on': '2024-07-12',
              'shown_by': 'return',
              'stands': 'on_record',
            }),
            _duty({
              'from': '2024-07-01',
              'to': '2024-09-30',
              'due_on': null,
              'no_date': {'code': 'x', 'en': 'No rule says when.', 'ar': 'لا قاعدة تحدد الموعد.'},
              'stands': 'not_settled',
              'reason': {'code': 'y', 'en': 'Not all is known.', 'ar': 'ليس كل شيء معروفاً.'},
              'missing': [
                {
                  'stops': 'answer',
                  'input': 'employees',
                  'fact_key': null,
                  'derived_key': null,
                  'country': null,
                  'state': null,
                  'called': {'en': 'Number of employees', 'ar': 'عدد الموظفين'},
                  'why': {'code': 'z', 'en': 'Nobody recorded it.', 'ar': 'لم يسجّله أحد.'},
                  'remediation': {'code': 'w', 'en': 'Record it.', 'ar': 'سجّله.', 'path': null},
                },
              ],
            }),
          ],
        },
      ],
      'gaps': [
        {
          'code': 'no_rule_on_file',
          'en': 'No approved rule of this place is on file.',
          'ar': 'لا قاعدة معتمَدة محفوظة لهذا المكان.',
          'jurisdiction': _place,
          'from': '2024-01-01',
          'to': '2024-12-31',
        },
      ],
    },
    ...over,
  },
);

(int, Object) _refused(String code, String english, String arabic) => (
  422,
  {
    'message': 'Refused.',
    'problems': [code],
    'details': [
      {'code': code, 'en': english, 'ar': arabic},
    ],
  },
);

/// Chooses [choice] from the menu labelled [label].
Future<void> _choose(LegalScreen page, String label, String choice) async {
  final menu = find.widgetWithText(InputDecorator, label);
  await page.tester.ensureVisible(menu);
  await page.tester.tap(menu);
  await page.settle();
  await page.tap(choice);
}

List<Asked> _sent(LegalScreen page, [String method = 'GET']) => [
  for (final request in page.asked)
    if (request.method == method && request.path.startsWith('/legal/entities/1/')) request,
];

void main() {
  late FiltersController filters;

  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, Object> answers, {
    Widget Function(AuditBooks books)? page,
    String locale = 'en',
    Map<String, dynamic>? entities,
    Size size = const Size(390, 6000),
    double textScale = 1,
    Brightness brightness = Brightness.light,
    List<String> permissions = const ['legal.view'],
  }) => openLegalScreen(
    tester,
    LegalModule.audit,
    answers: answers,
    permissions: permissions,
    entities: entities,
    locale: locale,
    size: size,
    textScale: textScale,
    brightness: brightness,
    page: (auth, chosen) {
      filters = chosen;
      final books = AuditBooks(auth: auth, filters: chosen, entityId: 1, companyId: 1);

      return page?.call(books) ?? LegalModule.audit.screen(auth, chosen);
    },
  );

  group('What is open now', () {
    testWidgets('leads, the worst of it first, beside what nobody could look at', (tester) async {
      final page = await open(tester, {_books: _now()});

      expect(page.lines, contains('12'));
      expect(page.says('3 of them should not wait.'), isTrue);
      expect(page.says('2 are new since the run before.'), isTrue);
      expect(page.says('3 of 7 checks could be made'), isTrue);
      expect(
        page.lines.indexOf('Check payment_status'),
        lessThan(page.lines.indexOf('Check possible_duplicates')),
        reason: 'the urgent one comes first',
      );
      expect(page.lines, containsAll(['Worth a look', '9', '2 new, 1 explained']));
      expect(
        find.bySemanticsLabel(RegExp('Open: 9')),
        findsOneWidget,
        reason: 'whoever hears the row is told what the figure counts',
      );
      expect(page.says('0 new'), isFalse, reason: 'a check with nothing new does not say so');
      expect(page.lines, contains('None of this is reported as right.'));
      expect(page.lines, contains('Check bank_statements and Check fixed_assets'));
      expect(page.times(_notHeld.$1), 1, reason: 'two checks share the reason, said once');
      expect(page.lines, contains('1 check found nothing'));
      expect(page.lines, contains('1 check had nothing of its kind to look at'));
    });

    testWidgets('a check that was made and left something unjudged says how much of what', (
      tester,
    ) async {
      final partly = [
        for (final check in _checks)
          check['check'] == 'entries_balance' ? {...check, 'unjudged': _leftOut} : check,
      ];
      final page = await open(tester, {
        _books: _now(over: {'checks': partly}),
      });

      expect(page.lines, contains('1 check found nothing'), reason: 'it is still among those');
      await page.tap('1 check left something unjudged');
      expect(
        page.lines,
        containsAllInOrder([
          'Check entries_balance',
          '51',
          'Documents compared by their totals only.',
          'The time of posting is not copied from Odoo.',
        ]),
      );

      final whole = await open(tester, {_books: _now()});
      expect(whole.says('unjudged'), isFalse, reason: 'nothing is said where nothing was left');
    });

    testWidgets('books nobody has looked at do not read as books with nothing open', (
      tester,
    ) async {
      var started = false;
      final untouched = _now(
        over: {
          'last_run': null,
          'open': 0,
          'urgent': 0,
          'new': 0,
          'explained': 0,
          'checks': [
            for (final check in _checks)
              {...check, 'state': 'not_attempted', 'open': 0, 'explained': 0, 'new': 0},
          ],
        },
      );
      final page = await open(tester, {
        _books: (Asked _) => started
            ? _now(
                over: {
                  ...(untouched['data'] as Map<String, dynamic>),
                  'running': [
                    _run({'id': 41, 'state': 'open', 'checks_settled': 2, 'finished_at': null}),
                  ],
                },
              )
            : untouched,
        'POST $_books/sweeps': (Asked _) {
          started = true;

          return {
            'data': _run({'id': 41, 'state': 'open'}),
            'meta': _meta(),
          };
        },
      });

      expect(page.lines, contains('Nobody has looked at these books yet'));
      for (final words in ['0', 'Nothing is open from the checks that could be made.']) {
        expect(page.lines, isNot(contains(words)));
      }
      expect(page.says('found nothing'), isFalse);

      await page.tap('Run the checks now');
      expect(_sent(page, 'POST').single.body, {'company_id': 1, 'span': 'recent'});
      expect(page.lines, contains('The checks are running: 2 of 7 done.'));
      expect(page.lines, isNot(contains('Run the checks now')), reason: 'one run at a time');
    });

    testWidgets('a run under way is followed until it ends, and can be stopped', (tester) async {
      var state = 'open';
      final page = await open(tester, {
        _books: (Asked _) => _now(
          over: {
            'running': [
              if (state == 'open')
                _run({'id': 41, 'state': 'open', 'checks_settled': 4, 'finished_at': null}),
            ],
          },
        ),
        'POST $_books/sweeps/41/stop': (Asked _) {
          state = 'abandoned';

          return {
            'data': _run({'id': 41, 'state': 'abandoned'}),
            'meta': _meta(),
          };
        },
      });

      final before = _sent(page).length;
      await tester.pump(Following.every);
      await page.settle();
      expect(_sent(page).length, before + 1, reason: 'it asks again while a run is going');

      await page.tap('Stop');
      expect(page.says('The checks are running'), isFalse);

      final after = _sent(page).length;
      await tester.pump(Following.every * 3);
      await page.settle();
      expect(_sent(page).length, after, reason: 'and stops asking when none is');
    });

    testWidgets(
      'the last run follows the one under way, and in a window opens the next row beside the findings',
      (tester) async {
        final answers = {
          _books: _now(
            over: {
              'running': [
                _run({'id': 41, 'state': 'open', 'checks_settled': 4, 'finished_at': null}),
              ],
            },
          ),
        };
        final phone = await open(tester, answers);
        expect(
          phone.lines,
          containsAllInOrder([
            'The checks are running: 4 of 7 done.',
            'The last run',
            'Worth a look',
          ]),
        );

        await open(tester, answers, size: const Size(1024, 3000));
        // The heading, and not the same word in the key of the drawing above it.
        Rect of(String words) => tester.getRect(find.text(words).last);
        final last = of('The last run');
        expect(last.top, closeTo(of('Worth a look').top, 2));
        expect(last.left, greaterThan(of('Worth a look').right));
        expect(of('The checks are running: 4 of 7 done.').bottom, lessThan(last.top));
      },
    );

    testWidgets('a reader is offered what they may do and told what their role leaves out', (
      tester,
    ) async {
      final reader = await open(tester, {
        _books: _now(
          may: false,
          over: {
            'withheld': [
              {
                'check': 'owner_movements',
                'title': 'What moved between the company and its owners',
                'title_ar': 'ما انتقل بين الشركة وملاكها',
              },
            ],
          },
        ),
      });

      for (final act in ['Run the checks now', 'Download']) {
        expect(reader.lines, isNot(contains(act)));
      }
      expect(reader.says('Say what each account is for'), isFalse);
      await reader.tap('1 check is not open to your role');
      expect(reader.lines, contains('What moved between the company and its owners'));

      const classify = 'Say what each account is for';
      final owner = await open(tester, {
        _books: _now(
          over: {
            'checks': [
              ..._checks,
              _unread('stock', (
                'No account is named as one for stock.',
                'لم يُسمَّ أي حساب على أنه للمخزون.',
              ), 'accounts_not_named'),
            ],
          },
        ),
      });
      expect(owner.lines, contains('Download'));
      expect(
        owner.times(classify),
        1,
        reason: 'offered to somebody who can settle it, once for them all',
      );

      final elsewhere = await open(tester, {
        _books: _now(
          over: {
            'checks': [
              _check('entries_balance'),
              _unread('related_parties', (
                'No related party is on record.',
                'لا طرف ذا علاقة مسجَّلاً.',
              ), 'not_classified'),
            ],
          },
        ),
      });
      expect(
        elsewhere.says(classify),
        isFalse,
        reason: 'naming accounts settles nothing for a check another thing is missing for',
      );
    });

    testWidgets('one company is read at a time, and the entity’s others are chosen', (
      tester,
    ) async {
      final page = await open(
        tester,
        {
          _books: (Asked request) => request.query['company_id'] == '7'
              ? _now(
                  over: {
                    'companies': [_company, _second],
                    'company': _second,
                    'open': 4,
                  },
                )
              : _now(
                  over: {
                    'companies': [_company, _second],
                    'companies_not_open': 1,
                  },
                ),
        },
        entities: legalEntities([
          {
            'company_links': [
              for (final id in [1, 7])
                {
                  'id': id,
                  'company_id': id,
                  'company_name': 'Company $id',
                  'link_state': 'verified',
                },
            ],
          },
        ]),
      );

      expect(page.lines, contains('1 more company of this entity is not open to you.'));
      await page.tap('${_company['name']}');
      await page.tap('Second Trading');
      expect(page.lines, contains('4'));
      expect(_sent(page).last.query['company_id'], '7');
    });

    testWidgets('an entity with no books says so, and a failure can be tried again', (
      tester,
    ) async {
      final none = await open(tester, {
        _books: _now(
          over: {
            'companies': <dynamic>[],
            'company': null,
            'last_run': null,
            'checks': <dynamic>[],
          },
        ),
      });
      expect(none.lines, contains('No books to look at'));

      var asked = 0;
      final failed = await open(tester, {_books: (Asked _) => ++asked == 1 ? 500 : _now()});
      expect(failed.lines, isNot(contains('12')));
      await failed.tap('Try again');
      expect(failed.lines, contains('12'));
    });

    testWidgets('a kind of file this server cannot make is said in words', (tester) async {
      final page = await open(tester, {
        _books: _now(),
        'POST $_books/export': (
          503,
          {
            'error': 'pdf_unavailable',
            'message': 'No browser.',
            'formats': ['csv', 'xlsx'],
          },
        ),
      });

      await page.tap('Download');
      await page.tap('Explained');
      await page.tap('PDF');
      await page.tap('Download');

      expect(_sent(page, 'POST').single.body, {
        'company_id': 1,
        'format': 'pdf',
        'state': 'explained',
      });
      expect(page.lines, contains('This server cannot make a PDF. Choose Excel or CSV.'));
    });
  });

  group('One check', () {
    Widget page(AuditBooks books) => AuditCheckScreen(books: books, check: 'payment_status');

    testWidgets('says what to do before it lists what it found', (tester) async {
      final screen = await open(tester, {
        '$_books/findings': _list([
          _line(1, {'new': true}),
          _line(2, {'note': 'It is marked unpaid and nothing is owed.'}),
        ]),
      }, page: page);

      final asked = _sent(screen).single.query;
      expect((asked['check'], asked['state']), ('payment_status', 'open'));
      expect(
        screen.lines.indexOf(_about['remediation']!),
        lessThan(screen.lines.indexOf('INV/2026/1')),
      );
      expect(screen.lines, contains('−40.500 KWD'));
      expect(screen.times('New'), 1);
      expect(
        [for (final line in screen.lines) ...line.split('\n')],
        containsAllInOrder([
          'INV/2026/1',
          'It is marked paid and 40.500 is still owed.',
          'INV/2026/2',
          'It is marked unpaid and nothing is owed.',
        ]),
        reason: 'two things were found, so each record says which',
      );
      expect(screen.says('In each of these'), isFalse);
    });

    testWidgets(
      'in a window asks for another period beside the months, and below where none are drawn',
      (tester) async {
        Future<({double again, double found})> tops(List<String> days) async {
          await open(
            tester,
            {
              '$_books/findings': _list([
                for (final (at, day) in days.indexed) _line(at + 1, {'date': day}),
              ]),
            },
            page: page,
            size: const Size(1024, 3000),
          );
          double top(String words) => tester.getRect(find.text(words)).top;

          return (again: top('The same check over another period'), found: top('What was found'));
        }

        final drawn = await tops(['2026-10-05', '2026-12-17']);
        expect(drawn.again, lessThan(drawn.found));
        final plain = await tops(['2026-12-05', '2026-12-17']);
        expect(plain.again, closeTo(plain.found, 2));
      },
    );

    testWidgets('says once what every record of it says, and a finding about no record itself', (
      tester,
    ) async {
      const note = 'The ledger and the invoices differ for this month.';
      final months = await open(tester, {
        '$_books/findings': _list([
          for (final (at, month) in ['2026-03', '2026-04'].indexed)
            _line(at + 1, {
              'note': note,
              'kind': 'month',
              'reference': month,
              'date': '$month-30',
              'link': null,
            }),
        ]),
      }, page: page);
      expect(months.lines, contains('In each of these: $note'));
      expect(months.says(note), isTrue);
      expect(months.lines.where((line) => line.contains(note)), hasLength(1));
      expect(months.lines, containsAllInOrder(['March 2026', 'April 2026']));
      expect(months.says('30 Mar'), isFalse, reason: 'the day a month ends on adds nothing');

      final nameless = await open(tester, {
        '$_books/findings': _list([
          for (final id in [1, 2])
            _line(id, {
              'note': note,
              'kind': 'tax_setting',
              'reference': '',
              'date': null,
              'amount': null,
              'link': null,
            }),
        ]),
      }, page: page);
      expect(nameless.says('In each of these'), isFalse);
      expect(nameless.times(note), 2, reason: 'nothing else tells one row from the other');
    });

    testWidgets('says once what nearly every record says, and the others keep their own words', (
      tester,
    ) async {
      const other = 'It is marked unpaid and nothing is owed.';
      final usual = '${_line(1)['note']}'.replaceFirst(RegExp(r'\.$'), '');
      Future<LegalScreen> shown(List<Map<String, dynamic>> lines) =>
          open(tester, {'$_books/findings': _list(lines)}, page: page);

      final screen = await shown([
        for (var id = 1; id <= 4; id++) _line(id),
        _line(5, {'note': other}),
      ]);
      expect(screen.times(usual), 1, reason: '${screen.lines}');
      expect(screen.says('$usual, where nothing else is said.'), isTrue);
      expect(screen.says(other), isTrue);

      // Two in three is the least that is the usual.
      final bank = await shown([
        for (var id = 1; id <= 4; id++) _line(id),
        for (final id in [5, 6]) _line(id, {'note': other}),
      ]);
      expect(bank.times(usual), 1, reason: '${bank.lines}');
      expect(bank.times(other), 2);

      // Two in four is not the usual, and one that says nothing would be read as saying the same.
      for (final lines in [
        [
          _line(1),
          _line(2),
          _line(3, {'note': other}),
          _line(4, {'note': other}),
        ],
        [
          for (var id = 1; id <= 4; id++) _line(id),
          _line(5, {'note': null, 'note_ar': null}),
        ],
      ]) {
        expect((await shown(lines)).says('where nothing else is said'), isFalse);
      }
    });

    testWidgets('lists one state of it at a time, and another page when asked', (tester) async {
      final screen = await open(
        tester,
        {
          '$_books/findings': (Asked request) =>
              switch ((request.query['state'], request.query['page'])) {
                ('open', '2') => _list([_line(26)], {'page': 2, 'total': 26, 'last_page': 2}),
                ('open', _) => _list(
                  [for (var id = 1; id <= 25; id++) _line(id)],
                  {'total': 26, 'last_page': 2},
                ),
                _ => _list([]),
              },
        },
        page: (books) => AuditCheckScreen(books: books, check: 'payment_status', year: '2026'),
        size: const Size(390, 9000),
      );

      expect(_sent(screen).single.query['from'], '2026-01-01');
      expect(screen.lines, contains('Only what concerns 2026'));
      expect(screen.lines, contains('25 of 26'));

      await screen.tap('Load more');
      expect(screen.lines, contains('INV/2026/26'));
      expect(screen.lines, contains('INV/2026/1'), reason: 'the first page stays');
      expect(screen.says('of 26'), isFalse);

      await screen.tap('Show every year');
      expect(_sent(screen).last.query.containsKey('from'), isFalse);

      await screen.tap('No longer found');
      expect(_sent(screen).last.query['state'], 'gone');
      expect(screen.lines, contains('Nothing this check found has gone since.'));
      expect(screen.lines, contains(_about['title']), reason: 'the page about it stays');
    });

    testWidgets('an empty list is read by what the last run looked at, or why it could not', (
      tester,
    ) async {
      Future<LegalScreen> after(Map<String, dynamic>? lookedAt, [String? year]) => open(tester, {
        '$_books/findings': _list([], {'looked_at': lookedAt}),
      }, page: (books) => AuditCheckScreen(books: books, check: 'payment_status', year: year));

      final looked = await after(_ran({'state': 'clean', 'unjudged': _leftOut}));
      expect(
        looked.lines,
        containsAllInOrder([
          'Nothing is open from this check.',
          'The last run',
          '1,200 looked at.',
          'What it did not judge',
          '51',
          'Documents compared by their totals only.',
          'The time of posting is not copied from Odoo.',
        ]),
      );
      expect(looked.says('22 Dec 2026, over '), isTrue);

      final could = await after(
        _ran({
          'state': 'not_checked',
          'code': 'source_not_held',
          'reason': _notHeld.$1,
          'reason_ar': _notHeld.$2,
          'examined': null,
        }),
      );
      expect(could.lines, containsAllInOrder(['The last run', _notHeld.$1]));
      expect(could.says('looked at.'), isFalse);

      expect(
        (await after(null)).lines,
        containsAllInOrder(['The last run', 'This check has not been made on these books yet.']),
      );

      final then = await after(_ran({'from': '2025-01-01', 'to': '2025-12-31'}), '2025');
      expect(then.says('over 2025'), isTrue);
      expect((await after(null, '2025')).lines, isNot(contains('The last run')));
    });

    testWidgets('says whose amount an account has that was found again in a later year', (
      tester,
    ) async {
      Future<bool> said(List<String> months) async {
        final screen = await open(tester, {
          '$_books/findings': _list([
            {
              ..._line(1),
              'kind': 'account',
              'reference': '690000 Fixture account',
              'affected_periods': months,
            },
          ]),
        }, page: (books) => AuditCheckScreen(books: books, check: 'payment_status', year: '2025'));

        return screen.says('What was found again in a later year shows that year');
      }

      expect(await said(['2025-11', '2026-02']), isTrue);
      expect(await said(['2024-11', '2025-12']), isFalse);
    });

    testWidgets('answers about other days, with its figures month by month', (tester) async {
      final screen = await open(tester, {
        '$_books/findings': _list([]),
        '$_books/checks/payment_status': {
          'data': {
            'company': _company,
            'from': '2026-01-01',
            'to': '2026-02-28',
            'not_checked': <dynamic>[],
            'coverage': null,
            'result': {
              'affected': 2,
              'examined': 2,
              'unjudged': _leftOut,
              'evidence': [
                for (final month in ['2026-01', '2026-02'])
                  {'kind': 'month', 'reference': month, 'note': 'The two differ.', 'link': null},
              ],
              'figures': {
                'table': {
                  'title': 'Sales and the ledger',
                  'title_ar': 'المبيعات والدفتر',
                  'currency': 'KWD',
                  'currency_decimals': 3,
                  'columns': [
                    {'key': 'month', 'label': 'Month', 'label_ar': 'الشهر', 'kind': 'month'},
                    {
                      'key': 'invoiced',
                      'label': 'Invoiced',
                      'label_ar': 'المفوتر',
                      'kind': 'money',
                    },
                    {'key': 'days', 'label': 'Days', 'label_ar': 'الأيام', 'kind': 'count'},
                  ],
                  'rows': [
                    {'month': '2026-02', 'invoiced': '1250.500000', 'days': null},
                  ],
                },
              },
            },
          },
          'meta': _meta(),
        },
      }, page: page);

      await screen.tap('Look');
      final asked = _sent(screen).last.query;
      expect(asked.keys, containsAll(['company_id', 'from', 'to']));
      expect(
        screen.lines,
        contains(
          '2 findings in this period. 2 looked at. '
          'In each of these: The two differ.',
        ),
      );
      expect(screen.times('February 2026'), 1, reason: 'the table names the month already');
      expect(
        screen.lines,
        containsAllInOrder([
          'February 2026',
          'Invoiced',
          '1,250.500 KWD',
          'Days',
          '—',
          'What it did not judge',
          '51',
          'Documents compared by their totals only.',
        ]),
      );
    });

    testWidgets(
      'a period that is too long is refused in words, and nothing stands in for an answer',
      (tester) async {
        final screen = await open(tester, {
          '$_books/findings': _list([]),
          '$_books/checks/payment_status': _refused(
            'period_is_longer_than_months:36',
            'Choose at most 36 months.',
            'اختر 36 شهراً على الأكثر.',
          ),
        }, page: page);

        await screen.tap('Look');
        expect(screen.lines, contains('Choose at most 36 months.'));
        expect(screen.lines, isNot(contains('Nothing was found in this period.')));
      },
    );

    testWidgets('of another role is forbidden, and that is not the same as empty', (tester) async {
      final screen = await open(tester, {'$_books/findings': 403}, page: page);

      expect(screen.says('Nothing is open'), isFalse);
      expect(screen.lines, isNot(contains(_about['title'])));
    });
  });

  group('One finding', () {
    const at = '$_books/findings/1';
    Widget page(AuditBooks books) => AuditFindingScreen(books: books, id: 1);

    testWidgets('shows the record, what the books say, and what to do about it', (tester) async {
      final screen = await open(tester, {at: _finding()}, page: page);

      expect(screen.lines, contains('It is marked paid and 40.500 is still owed.'));
      expect(
        screen.lines,
        containsAllInOrder([
          'Amount',
          '−40.500 KWD',
          'What the books say',
          'Total',
          '1,250.500 KWD',
          'Quantity',
          '12.5',
          'State',
          'Paid',
          'Salary',
          'Your role does not show this',
        ]),
      );
      expect(screen.lines, containsAllInOrder(['Months concerned', 'March 2026']));
      expect(screen.lines, contains(_about['remediation']));
      // The record stands by its name under what was asked of it, with how it stands and its day.
      expect(
        screen.lines,
        containsAllInOrder([
          _about['title'],
          'INV/2026/1',
          'Open',
          '4 Mar 2026',
          'With A customer',
        ]),
      );
    });

    testWidgets('holds two amounts against each other where a third is what lies between them', (
      tester,
    ) async {
      Map<String, dynamic> money(String label, String value, [String currency = 'KWD']) => {
        'label': label,
        'value': value,
        'kind': 'money',
        'currency': currency,
        'currency_decimals': 3,
      };
      Future<LegalScreen> shown(List<Map<String, dynamic>> values, {String? amount}) =>
          open(tester, {
            at: _finding(
              over: {
                'amount': amount,
                'currency': amount == null ? null : 'KWD',
                'evidence': {'values': values},
              },
            ),
          }, page: page);
      final bars = find.byType(Bullet);

      final both = await shown([
        money('In the bank', '100.000000'),
        money('In the books', '140.500000'),
        money('Difference', '-40.500000'),
      ]);
      expect(bars, findsNWidgets(2));
      expect(
        both.lines,
        containsAllInOrder(['Difference', '−40.500 KWD', 'In the bank', 'In the books']),
      );
      expect(both.lines, isNot(contains('What the books say')), reason: 'all of it is above');

      await shown([
        money('Debits', '140.500'),
        money('Credits', '100.000000'),
      ], amount: '40.500000');
      expect(bars, findsNWidgets(2));

      // Another currency, or amounts whose difference nobody states, are read and not drawn.
      for (final other in [money('Credits', '100.000', 'AED'), money('Credits', '101.000')]) {
        final read = await shown([money('Debits', '140.500'), other], amount: '40.500000');
        expect(bars, findsNothing);
        expect(read.lines, containsAllInOrder(['What the books say', 'Debits', 'Credits']));
      }
    });

    testWidgets('an amount goes by the name the books have for it, and is said once', (
      tester,
    ) async {
      final due = {
        'label': 'Still due',
        'value': '40.500000',
        'kind': 'money',
        'currency': 'KWD',
        'currency_decimals': 3,
      };
      final screen = await open(tester, {
        at: _finding(
          over: {
            'evidence': {
              'values': [due],
            },
          },
        ),
      }, page: page);
      expect(screen.lines, containsAllInOrder(['Still due', '40.500 KWD']));
      expect(screen.lines, isNot(contains('What the books say')));

      // The amount of the other record is not what this finding comes to.
      final twice = await open(tester, {
        at: _finding(
          over: {
            'check': 'possible_duplicates',
            'evidence': {
              'values': [
                {...due, 'label': 'Its amount'},
              ],
            },
          },
        ),
      }, page: page);
      expect(
        twice.lines,
        containsAllInOrder(['Amount', '−40.500 KWD', 'What the books say', 'Its amount']),
      );
    });

    testWidgets('names no record where it is about a month, or about none', (tester) async {
      for (final over in [
        {'kind': 'month', 'reference': '2026-03', 'link': null},
        {'kind': 'tax_setting', 'reference': '', 'link': null, 'affected_periods': <dynamic>[]},
      ]) {
        final screen = await open(tester, {at: _finding(over: over)}, page: page);

        expect(screen.lines, isNot(contains('INV/2026/1')), reason: '${over['kind']}');
        expect(screen.says('March 2026'), over['kind'] == 'month', reason: '${over['kind']}');
        expect(screen.says('2026-03'), isFalse, reason: 'a month is read in words');
      }
    });

    testWidgets('a name kept from this reader is said to be kept, and so is one nobody holds', (
      tester,
    ) async {
      final kept = await open(tester, {
        at: _finding(
          over: {
            'party': {'name': null, 'withheld': true},
          },
        ),
      }, page: page);
      expect(kept.lines, contains('Your role does not show who it is with'));

      final unknown = await open(tester, {
        at: _finding(
          over: {
            'party': {'name': null, 'withheld': false},
          },
        ),
      }, page: page);
      expect(unknown.lines, contains('The name is not in the books'));
    });

    testWidgets('asking for it to be put right makes a task, and says who has it', (tester) async {
      var asked = false;
      final screen = await open(tester, {
        at: (Asked _) => _finding(
          over: {
            'requests': [if (asked) _request],
          },
        ),
        'POST $at/remediation-requests': (Asked _) {
          asked = true;

          return {'data': _request, 'meta': _meta()};
        },
      }, page: page);

      await screen.tap('Ask for it to be put right');
      expect(screen.says('Nothing is sent to Odoo'), isTrue);
      await screen.enter('What should be done', 'Match it to its payment.');
      await _choose(screen, 'Who', 'The bookkeeper');
      await screen.tap('Ask for it to be put right');

      expect(_sent(screen, 'POST').single.body, {
        'note': 'Match it to its payment.',
        'assign_to': 5,
      });
      expect(screen.lines, contains('It is a task now.'));
      expect(screen.lines, containsAll(['What has been asked for', 'Under way', 'The bookkeeper']));
      expect(screen.lines, contains('By 15 Jan 2027'));
    });

    testWidgets('a refusal is read in the reader’s language, over what they wrote', (tester) async {
      final screen = await open(
        tester,
        {
          at: _finding(),
          'POST $at/remediation-requests': _refused(
            'the_assignee_may_not_open_this_finding',
            'This person may not open this finding.',
            'لا يحق لهذا الشخص فتح هذه النتيجة.',
          ),
        },
        page: page,
        locale: 'ar',
      );

      await screen.tap('طلب التصحيح');
      await screen.enter('ما الذي ينبغي فعله', 'اربطه بدفعته.');
      await screen.tap('طلب التصحيح');

      expect(screen.lines, contains('لا يحق لهذا الشخص فتح هذه النتيجة.'));
      expect(find.text('اربطه بدفعته.'), findsOneWidget);
    });

    testWidgets('an explanation is recorded, stands for its amount, and is taken back', (
      tester,
    ) async {
      Map<String, dynamic> words({required bool stands}) => {
        'words': 'Paid in cash at the branch.',
        'withheld': false,
        'by': 'The bookkeeper',
        'at': '2026-12-20T09:00:00Z',
        'amount': '-40.500000',
        'stands': stands,
      };
      var now = _finding();
      var changed = 0;
      final screen = await open(tester, {
        at: (Asked _) => now,
        'PUT $at/explanation': (Asked _) =>
            now = _finding(over: {'state': 'explained', 'explanation': words(stands: true)}),
        'DELETE $at/explanation': (Asked _) => now = _finding(),
      }, page: (books) => AuditFindingScreen(books: books, id: 1, onChanged: () => changed++));

      await screen.tap('Say why it is right');
      await screen.enter('Why it is right as it is', 'Paid in cash at the branch.');
      await screen.tap('Say why it is right');
      expect(_sent(screen, 'PUT').single.body, {'explanation': 'Paid in cash at the branch.'});
      expect(screen.lines, contains('The bookkeeper, 20 Dec 2026'));
      expect(screen.lines, isNot(contains('Say why it is right')));

      await screen.tap('Take the explanation back');
      expect(screen.lines, contains('Say why it is right'));
      expect(changed, 2, reason: 'the list it was opened from is told both times');

      final another = await open(tester, {
        at: _finding(over: {'explanation': words(stands: false)}),
      }, page: page);
      expect(
        another.lines,
        contains('This was said of another amount, so the finding is open again.'),
      );
    });

    testWidgets('its record opens on the company it belongs to', (tester) async {
      final screen = await open(
        tester,
        {
          at: _finding(over: {'company': _second}),
          '/invoices/901': 404,
        },
        page: page,
        permissions: ['legal.view', 'finance.view'],
      );
      filters.setCompanies({1});
      await screen.settle();

      await screen.tap('INV/2026/1');
      expect(filters.companyIds, {7});
      expect(screen.asked.last.path, '/invoices/901');
    });

    testWidgets('its record is named, and no link, where the reader may not open it', (
      tester,
    ) async {
      final screen = await open(tester, {at: _finding()}, page: page);

      await screen.tap('INV/2026/1');
      expect(screen.asked.where((one) => one.path.startsWith('/invoices/')), isEmpty);
    });

    testWidgets('a reader who may do nothing is offered nothing', (tester) async {
      final screen = await open(tester, {at: _finding(may: false)}, page: page);

      for (final act in ['Ask for it to be put right', 'Say why it is right']) {
        expect(screen.lines, isNot(contains(act)));
      }
    });
  });

  group('The years before', () {
    testWidgets('the years nothing is held for are named in one sentence, and not listed', (
      tester,
    ) async {
      final page = await open(tester, _years(run: _lookBack()));
      await page.tap('Past years');

      expect(
        [
          for (final request in _sent(page))
            (request.path.replaceFirst(_books, ''), request.query['span']),
        ],
        [('', null), ('/sweeps', 'history'), ('/sweeps/50', null)],
        reason: 'what is open was already in hand',
      );
      expect(page.lines, contains('Starts on the day the entity was formed'));
      expect(page.lines, contains('The first record held is from 2 Oct 2025'));
      expect(
        page.lines,
        containsAllInOrder([
          'Years looked at',
          '1',
          'No records are held for 1 Jan 2023 – 31 Dec 2023, so nothing could be looked at there.',
          'Year by year',
          '1 Jan 2026 – 22 Dec 2026',
        ]),
      );
      expect(page.says('Could not be made 3'), isTrue);
      expect(page.lines, isNot(contains('2023')), reason: 'no row of noughts for it');

      await page.tap('1 Jan 2026 – 22 Dec 2026');
      expect(page.lines, contains('3 of 7 checks could be made in the books of First Trading'));
    });

    testWidgets('a whole year is headed with a word, and says once why nothing was looked at', (
      tester,
    ) async {
      final page = await open(
        tester,
        _years(run: _lookBack()),
        page: (books) => AuditYearScreen(books: books, year: '2023'),
      );

      expect(page.lines, contains('The year 2023'));
      expect(page.lines, contains('0 of 7 checks could be made in the books of First Trading'));
      expect(page.times('No record of these days is held.'), 1);
    });

    testWidgets('a year nothing is held for names the checks kept from the reader', (tester) async {
      final page = await open(
        tester,
        _years(
          run: _lookBack({
            'withheld': [
              {'check': 'payment_status', 'title': 'Payments of vendors', 'title_ar': 'دفعات'},
            ],
          }),
        ),
        page: (books) => AuditYearScreen(books: books, year: '2023'),
      );

      await page.tap('1 check is not open to your role');
      expect(page.lines, contains('Payments of vendors'));
    });

    testWidgets('nobody having looked back is not a year with nothing in it', (tester) async {
      final page = await open(tester, {
        ..._years(),
        'POST $_books/sweeps': _refused(
          'the_window_is_longer_than_years:40',
          'Choose at most 40 years.',
          'اختر 40 سنة على الأكثر.',
        ),
      });
      await page.tap('Past years');

      expect(page.lines, contains('Nobody has looked back yet'));
      await page.tap('Look back');
      expect(page.says('From 1 Jan 2023, the day the entity was formed'), isTrue);
      await page.tap('Look back');
      expect(_sent(page, 'POST').single.body, {'company_id': 1, 'span': 'history'});
      expect(page.lines, contains('Choose at most 40 years.'));
    });

    testWidgets('a year nobody reached says so', (tester) async {
      final page = await open(
        tester,
        _years(run: _lookBack()),
        page: (books) => AuditYearScreen(books: books, year: '2011'),
      );

      expect(page.lines, contains('This year has not been looked at'));
    });
  });

  group('Past periods', () {
    Widget page(AuditBooks books) => AuditComparisonScreen(books: books, run: 9);

    testWidgets('say how many were compared and why the others are not among them', (tester) async {
      final screen = await open(tester, {'$_periods/9': _compared()}, page: page);

      expect(screen.lines, containsAllInOrder(['Past periods compared', '5']));
      expect(screen.lines, contains('3 periods could not be compared.'));
      expect(screen.says('Each period is compared with'), isTrue);
      expect(
        screen.lines,
        containsAllInOrder([
          'Q3 2025',
          '87.500 KWD',
          'The tax on record differs from the rule in force then.',
          'Tax on record',
          '500.000 KWD',
          'By the rule',
          '412.500 KWD',
        ]),
      );
      expect(screen.lines, contains('Q1 2024, Q2 2024 and Q3 2024'));
      expect(screen.times(_before.$1), 1);
      expect(
        screen.lines,
        isNot(contains('It is before the first record held.')),
        reason: 'the periods say that themselves, with their reason',
      );

      await screen.tap('Q3 2025');
      expect(screen.lines, contains('Standard rate'));
      expect(screen.says('Version 2025.01, 1 Jul 2025 – 30 Sep 2025'), isTrue);
      expect(screen.lines, contains('Compare it with the return that was filed.'));
    });

    testWidgets('say once what was found where it is the same in each', (tester) async {
      final screen = await open(tester, {
        '$_periods/9': _compared(
          over: {
            'findings': [
              _differs(),
              _differs({
                'id': 73,
                'affected_periods': ['2025-Q4'],
              }),
            ],
          },
        ),
      }, page: page);

      expect(
        screen.lines,
        containsAllInOrder([
          'In each of these: The tax on record differs from the rule in force then.',
          'Q3 2025',
          'Q4 2025',
        ]),
      );
      expect(
        screen.lines.where((line) => line.contains('The tax on record differs')),
        hasLength(1),
      );
    });

    testWidgets('where none could be compared, no difference is not the answer', (tester) async {
      final none = {
        'period_counts': {'total': 3, 'examined': 0, 'not_checked': 3, 'not_attempted': 0},
      };
      final screen = await open(tester, {
        '$_periods/9': _compared(over: {...none, 'findings': <dynamic>[]}),
      }, page: page);

      expect(screen.lines, containsAllInOrder(['Past periods compared', '0']));
      expect(screen.says('None of the 3 periods could be compared.'), isTrue);
      expect(screen.lines, isNot(contains('What was found')));
      expect(screen.says('No difference was found'), isFalse);

      final listed = await open(tester, {
        _books: _now(),
        _periods: {
          'data': [_comparison(none)],
          'meta': _meta(),
        },
      });
      await listed.tap('Law of past periods');
      expect(listed.says('None of the 3 periods could be compared.'), isTrue);
    });

    testWidgets('their amounts are withheld whole, and it says from whom', (tester) async {
      final screen = await open(tester, {
        '$_periods/9': _compared(
          over: {
            'findings': [
              _differs({
                'figures': null,
                'figures_state': 'not_permitted',
                'figures_reason': 'Seeing them needs two rights.',
                'figures_reason_ar': 'يتطلب عرضها صلاحيتين.',
                'currency': null,
                'currency_decimals': null,
              }),
            ],
          },
        ),
      }, page: page);

      expect(screen.times('Seeing them needs two rights.'), 1);
      expect(screen.says('KWD'), isFalse);
    });

    testWidgets('one asked for carries on by itself, and one opened later waits to be told', (
      tester,
    ) async {
      var left = 3;
      Map<String, dynamic> reached() => _comparison({
        'state': left == 0 ? 'complete' : 'open',
        'period_counts': {
          'total': 4,
          'examined': 4 - left,
          'not_checked': 0,
          'not_attempted': left,
        },
      });
      final answers = <String, Object>{
        _books: _now(),
        _periods: (Asked _) => {
          'data': [reached()],
          'meta': _meta(),
        },
        'POST $_periods': (Asked _) => {'data': reached(), 'meta': _meta()},
        '$_periods/9': (Asked _) =>
            _compared(over: {...reached(), 'not_checked': <dynamic>[], 'findings': <dynamic>[]}),
        'POST $_periods/9/passes': (Asked _) {
          left--;

          return {'data': reached(), 'meta': _meta()};
        },
      };

      final waiting = await open(tester, answers, page: page);
      expect(waiting.lines, contains('Comparing: 1 of 4 periods done.'));
      expect(_sent(waiting, 'POST'), isEmpty);
      await waiting.tap('Carry on');
      expect(left, 0);
      expect(waiting.says('Comparing'), isFalse);
      expect(waiting.lines, contains('No difference was found in the periods that were compared.'));

      left = 3;
      final asked = await open(tester, answers);
      await asked.tap('Law of past periods');
      await asked.tap('Compare past periods');
      await asked.tap('Compare past periods');
      expect(
        _sent(asked, 'POST').first.body,
        allOf(containsPair('subject', 'sales_tax'), containsPair('frequency', 'quarter')),
      );
      expect(left, 0, reason: 'nobody had to press anything else');
    });

    testWidgets('a year says what it asked for beside what is on record, duty by duty', (
      tester,
    ) async {
      final screen = await open(tester, {'$_periods/9': _ofDuties()}, page: page);

      expect(screen.lines, containsAllInOrder(['Duties with nothing on record', '1']));
      expect(screen.says('It took 2 minutes.'), isTrue);
      expect(
        screen.lines,
        containsAllInOrder(['Nothing on record 1', 'Year by year', '2024', 'Could not be asked 1']),
      );
      expect(screen.lines, contains('No approved rule was in force.'));

      await screen.tap('2024');
      expect(_sent(screen).last.query, {'period': '2024'});
      expect(
        screen.lines,
        containsAllInOrder([
          'Quarterly return',
          'Exampleland, nothing on record 1, not settled 1, on record 2',
          'Q1 2024',
          'Nothing on record',
          'Due 30 Apr 2024',
          'Q2 2024',
          'On record',
          'Day on record 12 Jul 2024',
          'Q3 2024',
          'Not settled',
          'No date',
          'Not all is known.',
          'No rule says when.',
        ]),
      );
      expect(screen.lines, contains('What the law of 2024 asked for'));
      expect(screen.lines, contains('No approved rule of this place is on file.'));
      expect(screen.lines, contains('Number of employees'));

      await screen.tap('Nothing on record shows that it was done.');
      expect(screen.lines, contains('Nothing held here shows that it was done.'));
    });

    testWidgets('one with no year read yet counts nothing, and says who carries it on', (
      tester,
    ) async {
      Map<String, dynamic> going({required bool waits}) => {
        'state': 'open',
        'waits_for_somebody': waits,
        'time': {'spent_seconds': 20, 'left_seconds': 170},
        'period_counts': {'total': 2, 'examined': 0, 'not_checked': 0, 'not_attempted': 2},
        'periods': <dynamic>[],
        'not_checked': <dynamic>[],
        'findings': <dynamic>[],
      };
      final screen = await open(tester, {
        '$_periods/9': _ofDuties(over: going(waits: false)),
      }, page: page);

      expect(screen.lines, contains('Nothing has been compared yet'));
      expect(screen.lines, isNot(contains('0')), reason: 'a nought would be an answer');
      expect(screen.says('It has worked for less than a minute so far.'), isTrue);
      expect(screen.says('it needs about 3 minutes more'), isTrue);
      expect(screen.lines, isNot(contains('Carry on')), reason: 'the server carries it');

      final stopped = await open(tester, {
        '$_periods/9': _ofDuties(over: going(waits: true)),
        'POST $_periods/9/passes': {'data': _comparison(), 'meta': _meta()},
      }, page: page);
      expect(stopped.says('It stopped before it was done.'), isTrue);
      await stopped.tap('Carry on');
      expect(_sent(stopped, 'POST'), hasLength(1));
    });

    testWidgets('a tax that agrees says with what, and one that was not settled says why', (
      tester,
    ) async {
      Map<String, dynamic> tax(int company, Map<String, dynamic> over) => {
        'tax': 'corporate_income',
        'stands': 'on_record',
        'beside': 'returns',
        'reason': null,
        'company': {'id': company, 'name': company == 1 ? 'First Trading' : 'Second Trading'},
        'jurisdiction': _place,
        ...over,
      };
      final screen = await open(tester, {
        '$_periods/9': _compared(
          over: {
            'subject': 'profit_tax',
            'is_carried': true,
            'period_frequency': 'financial_year',
            'periods': [
              {
                'key': 'FY2024',
                'start': '2024-04-01',
                'end': '2025-03-31',
                'state': 'examined',
                'reason': null,
                'compared': {
                  'counts': <dynamic>[],
                  'gaps': 0,
                  'taxes': [
                    tax(1, const {}),
                    tax(1, {
                      'stands': 'no_tax_came_out',
                      'beside': null,
                      'jurisdiction': {'id': 4, 'name': 'Otherland', 'name_ar': 'بلد آخر'},
                    }),
                    tax(7, {
                      'stands': 'not_settled',
                      'beside': null,
                      'reason': {
                        'code': 'x',
                        'en': 'Its profit is not known.',
                        'ar': 'ربحه غير معروف.',
                      },
                    }),
                  ],
                },
              },
            ],
            'findings': <dynamic>[],
            'not_checked': <dynamic>[],
          },
        ),
      }, page: page);

      expect(
        screen.lines,
        containsAllInOrder([
          'How the rest stood',
          '1 Apr 2024 – 31 Mar 2025, First Trading, Exampleland',
          'It agrees with the returns on record for the same days.',
          '1 Apr 2024 – 31 Mar 2025, First Trading, Otherland',
          'The rules in force then give no tax for these days, and none is on record.',
          '1 Apr 2024 – 31 Mar 2025, Second Trading, Exampleland',
          'Its profit is not known.',
        ]),
      );
    });

    testWidgets('what the law of each year asked for is begun without a length to choose', (
      tester,
    ) async {
      final screen = await open(tester, {
        _books: _now(),
        _periods: {'data': <dynamic>[], 'meta': _meta()},
        'POST $_periods': {'data': _comparison(), 'meta': _meta()},
        '$_periods/9': _ofDuties(),
      });
      await screen.tap('Law of past periods');
      await screen.tap('Compare past periods');
      expect(screen.lines, contains('What to compare'));
      await screen.tap('What the law of each year asked for');
      expect(screen.lines, isNot(contains('How long is a period')));
      expect(screen.says('It is worked out in the background'), isTrue);
      await screen.tap('Compare past periods');

      final sent = _sent(screen, 'POST').single.body! as Map<String, dynamic>;
      expect(sent, containsPair('subject', 'duties'));
      expect(sent, isNot(contains('frequency')));
    });

    testWidgets('a finding leads with how far its two amounts lie apart', (tester) async {
      final screen = await open(tester, {'$_periods/9': _compared()}, page: page);
      await screen.tap('Q3 2025');

      expect(screen.lines, contains('Q3 2025'), reason: 'the page is called by its period');
      expect(
        screen.lines,
        containsAllInOrder([
          'Difference',
          '87.500 KWD',
          'Tax on record',
          '500.000 KWD',
          'By the rule',
          '412.500 KWD',
          'The tax on record differs from the rule in force then.',
          'What to do',
          'How it was found',
          'Sales of the period',
          '10,000.000 KWD',
          'Rules used',
          'How sure this is',
          'These are checks on what is recorded. They are not an audit opinion.',
        ]),
      );
      final bars = tester.widgetList<Bullet>(find.byType(Bullet)).toList();
      expect([for (final bar in bars) bar.value], [500, 412.5]);
      expect(
        [for (final bar in bars) bar.isNotYet],
        [false, true],
        reason: 'a rule’s is worked out',
      );
      expect([for (final bar in bars) bar.gapTo], everyElement(500));
    });

    testWidgets('amounts a role may not see are said to be withheld, and none is drawn', (
      tester,
    ) async {
      final screen = await open(tester, {
        '$_periods/9': _compared(
          may: false,
          over: {
            'findings': [
              _differs({
                'figures': <String, dynamic>{},
                'figures_state': 'not_permitted',
                'figures_reason': 'Your role does not show these amounts.',
              }),
            ],
          },
        ),
      }, page: page);
      await screen.tap('Q3 2025');

      expect(screen.lines, contains('Your role does not show these amounts.'));
      expect(find.byType(Bullet), findsNothing);
      expect(screen.lines, isNot(contains('Ask for it to be put right')));
    });

    testWidgets('what is in somebody’s hands says whose before what is to be done', (tester) async {
      final screen = await open(tester, {
        '$_periods/9': _compared(
          over: {
            'findings': [
              _differs({
                'requests': [_request],
              }),
            ],
          },
        ),
      }, page: page);
      await screen.tap('Q3 2025');

      expect(
        screen.lines,
        containsAllInOrder([
          'What has been asked for',
          'The bookkeeper',
          'Under way',
          'By 15 Jan 2027',
          'Match it to its payment.',
          'What to do',
          'Ask for it to be put right',
        ]),
      );
    });

    testWidgets('a finding of theirs becomes a task from its own page', (tester) async {
      final screen = await open(tester, {
        '$_periods/9': _compared(),
        'POST /legal/entities/1/audit-findings/71/remediation-requests': {
          'data': _request,
          'meta': _meta(),
        },
      }, page: page);

      await screen.tap('Q3 2025');
      await screen.tap('Ask for it to be put right');
      expect(screen.lines, isNot(contains('Who')), reason: 'nobody in particular is offered here');
      await screen.enter('What should be done', 'Compare it with the return.');
      await screen.tap('Ask for it to be put right');

      expect(_sent(screen, 'POST').single.body, {'note': 'Compare it with the return.'});
      expect(screen.lines, contains('What was found'), reason: 'back on the comparison');
    });
  });

  testWidgets('what the checks find in a company’s own books opens with its records', (
    tester,
  ) async {
    final page = await open(
      tester,
      {
        '/legal/entities/1/books/checks': {
          'data': {
            'from': '2026-01-01',
            'to': '2026-12-22',
            'clean': false,
            'checks_run': 2,
            'lines': 40,
            'findings': [
              {
                'key': 'unbalanced_entries',
                'label': 'Entries that do not balance',
                'label_ar': 'قيود غير متوازنة',
                'status': 'found',
                'affected': 2,
                'amount': '12.500',
                'currency': 'KWD',
                'decimals': 3,
                'method': 'The debits and the credits of each entry are added up.',
                'method_ar': 'يُجمع مدين كل قيد ودائنه.',
                'remediation': 'Correct the entry and bring its month in again.',
                'remediation_ar': 'صحّح القيد وأعد إدخال شهره.',
                'evidence_capped': true,
                'evidence': [
                  {
                    'reference': 'JE-7',
                    'date': '2026-03-31',
                    'amount': '12.500',
                    'currency': 'KWD',
                    'decimals': 3,
                  },
                ],
              },
              {'key': 'future_dated', 'label': 'Entries of days to come', 'status': 'clean'},
            ],
            'not_checked': <dynamic>[],
            'months_missing': null,
            'why_not': null,
          },
          'meta': {'longest_years': 7},
        },
      },
      entities: legalEntities([
        {
          'own_books': {'are_read': true, 'have_entries': true},
        },
      ]),
      permissions: const ['legal.view', 'finance.view'],
    );

    expect(page.says('1 check found something'), isTrue);
    expect(page.says('Together 12.500 KWD'), isTrue, reason: 'its row says what it comes to');
    await page.tap('Entries that do not balance');

    expect(page.says('12.500'), isTrue, reason: 'and its page leads with it');
    expect(page.lines, containsAll(['2 found', 'What it found', 'JE-7', '31 Mar 2026']));
    // How it is made is the same every time, and is folded.
    await page.tap('How it is checked');
    for (final said in [
      'Only the first ones are listed.',
      'The debits and the credits of each entry are added up.',
      'Correct the entry and bring its month in again.',
    ]) {
      expect(page.says(said), isTrue, reason: said);
    }
    expect(_sent(page).where((one) => one.path.endsWith('/checks')), hasLength(1));
    expect(page.asked.where((one) => one.method != 'GET'), isEmpty, reason: 'it is only read here');
  });

  testWidgets('what an old link names is said not to be here, and is no fault', (tester) async {
    final gone = <String, (String, Widget Function(AuditBooks))>{
      'This check is not here': (
        '$_books/findings',
        (books) => AuditCheckScreen(books: books, check: 'payment_status'),
      ),
      'This finding is not here': (
        '$_books/findings/9',
        (books) => AuditFindingScreen(books: books, id: 9),
      ),
      'This comparison is not here': (
        '$_periods/9',
        (books) => AuditComparisonScreen(books: books, run: 9),
      ),
    };

    for (final MapEntry(key: title, value: (at, page)) in gone.entries) {
      final screen = await open(tester, {at: 404}, page: page);
      expect(screen.lines, contains(title));
      expect(screen.lines, isNot(contains('Try again')), reason: title);

      final failed = await open(tester, {at: 500}, page: page);
      expect(failed.lines, isNot(contains(title)), reason: 'a fault does not say that it is gone');
    }
  });

  group('Every page', () {
    final pages = <String, (Map<String, Object>, Widget Function(AuditBooks)?, String?)>{
      'what is open': ({_books: _now()}, null, null),
      'books nobody has looked at': (
        {
          _books: _now(
            over: {'last_run': null, 'open': 0, 'urgent': 0, 'new': 0, 'checks': <dynamic>[]},
          ),
        },
        null,
        null,
      ),
      'one check': (
        {
          '$_books/findings': _list(
            [
              _line(1, {'new': true}),
              _line(2),
            ],
            {
              'looked_at': _ran({'unjudged': _leftOut}),
            },
          ),
        },
        (books) => AuditCheckScreen(books: books, check: 'payment_status', year: '2026'),
        null,
      ),
      'one finding': (
        {
          '$_books/findings/1': _finding(
            over: {
              'requests': [_request],
            },
          ),
        },
        (books) => AuditFindingScreen(books: books, id: 1),
        null,
      ),
      'the years': (_years(run: _lookBack()), null, 'years'),
      'one year': (
        _years(run: _lookBack()),
        (books) => AuditYearScreen(books: books, year: '2026'),
        null,
      ),
      'the comparisons': (
        {
          _books: _now(),
          _periods: {
            'data': [_comparison()],
            'meta': _meta(),
          },
        },
        null,
        'periods',
      ),
      'one comparison': (
        {'$_periods/9': _compared()},
        (books) => AuditComparisonScreen(books: books, run: 9),
        null,
      ),
      'the duties of past years': (
        {'$_periods/9': _ofDuties()},
        (books) => AuditComparisonScreen(books: books, run: 9),
        null,
      ),
      'the duties of one year': (
        {'$_periods/9': _ofDuties()},
        (books) => AuditDutiesScreen(books: books, run: 9, year: '2024'),
        null,
      ),
    };
    const views = {
      'en': {'years': 'Past years', 'periods': 'Law of past periods'},
      'ar': {'years': 'السنوات السابقة', 'periods': 'قانون الفترات السابقة'},
    };

    Future<LegalScreen> at(
      WidgetTester tester,
      String name,
      String locale, {
      Size size = const Size(390, 7000),
      double textScale = 1,
      Brightness brightness = Brightness.light,
    }) async {
      final (answers, page, view) = pages[name]!;
      final screen = await open(
        tester,
        answers,
        page: page,
        locale: locale,
        size: size,
        textScale: textScale,
        brightness: brightness,
      );
      if (view != null) await screen.tap(views[locale]![view]!);

      return screen;
    }

    for (final name in pages.keys) {
      testWidgets('$name says it is no audit opinion and calls nothing sound', (tester) async {
        for (final (locale, standing, never) in [
          (
            'en',
            'These are checks on what is recorded. They are not an audit opinion.',
            RegExp(r'\b(audited|compliant|clean|fraud|certified)\b', caseSensitive: false),
          ),
          (
            'ar',
            'هذه فحوص على ما هو مسجَّل، وليست رأي مدقّق.',
            RegExp('مدقَّقة|ممتثل|نظيف|احتيال|معتمَدة حساباتها'),
          ),
        ]) {
          final screen = await at(tester, name, locale);

          expect(screen.times(standing), 1, reason: locale);
          expect(screen.lines.where(never.hasMatch), isEmpty, reason: locale);
        }
      });

      testWidgets('$name is whole at one and a half times the text size', (tester) async {
        for (final (locale, brightness) in [('ar', Brightness.dark), ('en', Brightness.light)]) {
          final screen = await at(
            tester,
            name,
            locale,
            size: const Size(340, 12000),
            textScale: 1.5,
            brightness: brightness,
          );

          expect(tester.takeException(), isNull, reason: locale);
          expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);
          expect(screen.driftingFigures(), isEmpty, reason: locale);
        }
      });
    }

    testWidgets('has no English left in it in Arabic', (tester) async {
      for (final name in pages.keys) {
        final screen = await at(tester, name, 'ar');
        final english = [
          for (final line in screen.lines)
            // A name and a reference are printed as they were recorded, and a currency by its code.
            if (RegExp('[A-Za-z]{3,}').hasMatch(
              line.replaceAll(
                RegExp(
                  'First Trading|INV|KWD|A customer|The (bookkeeper|owner)|Match it to its payment.',
                ),
                '',
              ),
            ))
              line,
        ];

        expect(english, isEmpty, reason: name);
      }
    });
  });

  group('Reading an answer', () {
    const formats = Formats('en');

    test('three kinds of nothing are kept apart', () {
      final outcomes = Outcomes([
        ..._checks,
        _check('late', {'state': 'not_attempted'}),
      ]);

      expect(
        [
          outcomes.found.length,
          outcomes.clean.length,
          outcomes.nothingOfTheKind.length,
          outcomes.notMade.length,
          outcomes.notReached.length,
          outcomes.made,
        ],
        [2, 1, 1, 3, 1, 3],
      );
    });

    test('a long run of months is told by its first and its last', () {
      const months = ['2025-01', '2025-11', '2025-12', '2026-01', '2026-03', '2026-04'];

      expect(
        monthsLabel(const Strings(Locale('en')), formats, months),
        'January 2025, November 2025 to January 2026, March 2026 and April 2026',
      );
    });

    test('a whole year is its number, and a part of one is its days', () {
      expect(stretchLabel(formats, {'from': '2024-01-01', 'to': '2024-12-31'}), '2024');
      expect(stretchLabel(formats, {'from': '2024-10-06', 'to': '2024-12-31'}), contains('Oct'));
    });

    test('the most urgent leads, and then the one with the most records', () {
      final checks = [
        _check('a', {'severity': 'informational', 'affected': 90}),
        _check('b', {'severity': 'notable', 'affected': 2}),
        _check('c', {'severity': 'notable', 'affected': 5}),
        _check('d', {'severity': 'urgent', 'affected': 1}),
      ];

      expect(
        [
          for (final check in worstFirst(checks, (check) => countOf(check['affected'])))
            check['check'],
        ],
        ['d', 'c', 'b', 'a'],
      );
    });
  });
}
