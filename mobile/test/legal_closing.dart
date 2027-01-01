/// Closing periods as the server sends them, for the tests of the pages they are on.
///
/// Everything in them is invented: the companies, the people, the amounts and the duty.
library;

import 'legal_screen.dart';

const closingPath = '/legal/closing/periods';

const disclaimer = {
  'en': 'A finished checklist is not a filing.',
  'ar': 'القائمة المكتملة ليست إقراراً.',
};

const taxReturn = {
  'due_on': '2099-01-30',
  'obligation_id': 7,
  'title': 'Example tax return',
  'title_ar': 'إقرار ضريبي مثال',
};

/// One period as a list names it. The rest of it is [wholePeriod].
Map<String, dynamic> closingPeriod(
  int id,
  String name,
  String nameAr, [
  Map<String, dynamic> over = const {},
]) => {
  'id': id,
  'company_id': 1,
  'company': 'First Trading',
  'scope': 'month',
  'label': 'M$id',
  'name': name,
  'name_ar': nameAr,
  'period_start': '2026-${'$id'.padLeft(2, '0')}-01',
  'period_end': '2026-${'$id'.padLeft(2, '0')}-28',
  'status': 'in_progress',
  'status_label': 'In progress',
  'status_label_ar': 'قيد العمل',
  'opened_by': 'Example accountant',
  'opened_at': '2026-12-11T06:00:00Z',
  'reopened_at': null,
  'reopen_reason': null,
  'source_fingerprint': 'f$id',
  'next_filing': null,
  'open_work': {'steps': 0, 'missing': 0},
  'waiting': null,
  'version': 1,
  'approved': null,
  ...over,
};

final october = closingPeriod(10, 'October 2026', 'أكتوبر 2026', {'next_filing': taxReturn});

final november = closingPeriod(11, 'November 2026', 'نوفمبر 2026', {
  'next_filing': taxReturn,
  'open_work': {'steps': 3, 'missing': 1},
});

final september = closingPeriod(9, 'September 2026', 'سبتمبر 2026', {
  'status': 'approved',
  'status_label': 'Approved',
  'status_label_ar': 'معتمدة',
  'open_work': null,
  'approved': {'by': 'Example owner', 'with': null, 'at': '2026-10-12T06:00:00Z'},
});

/// The periods, and for which companies this reader may open another.
Map<String, dynamic> closingList(
  List<Map<String, dynamic>> periods, [
  Map<String, dynamic> meta = const {},
]) => {
  'data': {'periods': periods},
  'meta': {
    'total': periods.length,
    'may_open_for': [1],
    'disclaimer': disclaimer,
    ...meta,
  },
};

const closingCatalogue = {
  'data': {
    'scopes': [
      {'scope': 'month', 'label': 'Month', 'label_ar': 'شهر'},
      {'scope': 'quarter', 'label': 'Quarter', 'label_ar': 'ربع سنة'},
    ],
  },
  'meta': {
    'accepted_extensions': ['pdf', 'xlsx', 'jpg'],
  },
};

Map<String, dynamic> closingStep(
  String key,
  String label,
  String labelAr, [
  Map<String, dynamic> over = const {},
]) => {
  'key': key,
  'label': label,
  'label_ar': labelAr,
  'evidence': 'What shows $label.',
  'evidence_ar': 'ما يثبت $labelAr.',
  'responsibility': 'accountant',
  'blocking': true,
  'complete': false,
  'completed_by': null,
  'completed_at': null,
  'evidence_reference': null,
  'note': null,
  ...over,
};

final countStock = closingStep('stock', 'Stock is counted', 'جُرد المخزون');

final matchBank = closingStep('bank', 'The bank agrees', 'طابق البنك', {
  'complete': true,
  'completed_by': 'Example accountant',
  'completed_at': '2026-12-12T06:00:00Z',
  'evidence_reference': 'Folder 12',
});

const question = {
  'id': 41,
  'subject': 'Rent invoice for November',
  'subject_ar': 'فاتورة إيجار نوفمبر',
  'affects': 'The costs of the month',
  'affects_ar': 'مصاريف الشهر',
  'requested_from': 'Example landlord',
  'asked_of': null,
  'due_on': '2026-12-01',
  'status': 'open',
  'blocking': true,
  'raised_by': 'Example accountant',
  'raised_at': '2026-11-28T06:00:00Z',
  'answered_by': null,
  'answered_at': null,
  'answer': null,
  'work': null,
  'may_answer': true,
  'may_withdraw': true,
  'why_not': null,
};

/// The same, asked of whoever is reading: a piece of work on their own list.
final askedOfTheReader = {
  ...question,
  'requested_from': null,
  'asked_of': 'Test reader',
  'work': {
    'id': 81,
    'what': {
      'code': 'closing_information',
      'en': 'Information a closing waits for',
      'ar': 'معلومة ينتظرها إقفال',
    },
    'title': {'en': 'Rent invoice for November', 'ar': 'فاتورة إيجار نوفمبر'},
    'is_title_withheld': false,
    'state': {'code': 'open', 'en': 'Not started', 'ar': 'لم يبدأ'},
    'holder': 'Test reader',
    'asked_by': 'Example accountant',
    'asked_at': '2026-11-28T06:00:00Z',
    'hand_on': null,
  },
  'may_withdraw': false,
};

/// What an adviser from outside asked for, which the period waits for.
Map<String, dynamic> adviceFor(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'title': 'Lease of the warehouse',
  'is_title_withheld': false,
  'asked_by': 'Lantern Adviser',
  'asked_at': '2026-12-11T06:00:00Z',
  'needed_on': '2099-01-20',
  'state': 'open',
  'state_said': {'en': 'Waiting for the business', 'ar': 'بانتظار المنشأة'},
  'answered_by': null,
  'answered_at': null,
  'work': null,
  'link': null,
  'may_untie': false,
  ...over,
};

/// A check that found two documents nobody has answered for yet.
const missingTax = {
  'key': 'invoice_without_tax',
  'label': 'Invoices without tax',
  'label_ar': 'فواتير بلا ضريبة',
  'method': 'Every invoice of the period is read with its lines.',
  'method_ar': 'تُقرأ كل فاتورة في الفترة مع بنودها.',
  'severity': 'high',
  'status': 'found',
  'examined': 120,
  'affected': 2,
  'amount': '1250.500',
  'currency': 'KWD',
  'decimals': 3,
  'evidence': [
    {
      'reference': 'EX/2026/001',
      'date': '2026-11-04',
      'amount': '1000.500',
      'currency': 'KWD',
      'decimals': 3,
      'detail': 'No line carries tax.',
      'detail_ar': 'لا بند عليه ضريبة.',
    },
    {
      'reference': 'EX/2026/002',
      'date': '2026-11-09',
      'amount': '250.000',
      'currency': 'KWD',
      'decimals': 3,
    },
  ],
  'evidence_capped': false,
  'finding_digest': 'd1',
  'explanation': null,
  'explained_before': null,
};

const cleanCheck = {
  'key': 'one_side_only',
  'label': 'Entries with one side',
  'label_ar': 'قيود بطرف واحد',
  'method': 'Debits and credits of each entry are added.',
  'method_ar': 'يُجمع مدين كل قيد ودائنه.',
  'status': 'clean',
  'examined': 340,
  'affected': 0,
  'evidence': <Object>[],
};

const signedOff = {
  'id': 81,
  'operation': 'legal.closing_period.review',
  'label': 'Review',
  'label_ar': 'المراجعة',
  'about': 'legal.closing_period.review',
  'beside': null,
  'approvers': 1,
  'status': 'approved',
  'requested_by': 'Example accountant',
  'requested_at': '2026-12-13T06:00:00Z',
  'decided_by': 'Example reviewer',
  'decided_at': '2026-12-14T06:00:00Z',
  'qualification': 'Finance manager',
  'note': 'Checked against the ledger.',
  'taken_back': null,
  'binds_current_state': true,
};

/// The final approval of a period whose review is [signedOff].
final approvedOff = <String, Object?>{
  ...signedOff,
  'id': 82,
  'operation': 'legal.closing_period.approve',
  'label': 'Final approval',
  'label_ar': 'الاعتماد النهائي',
  'about': 'legal.closing_period.approve',
  'decided_by': 'Example owner',
  'qualification': 'Owner',
  'note': null,
};

/// Why somebody who prepared a period is kept from the rest of it.
const preparedItYourself = {
  'code': 'you_prepared_it',
  'en': 'You prepared this period, so somebody else has to do this.',
  'ar': 'أنت من أعدّ هذه الفترة، فيقوم بهذا شخص غيرك.',
};

/// One of the three parts of a period: whose it is, and why this reader may not take it.
Map<String, dynamic> closingPart(
  String step,
  String state, [
  Map<String, dynamic> over = const {},
]) => {
  'step': step,
  'state': state,
  'takes': 1,
  'done_by': <Object>[],
  'named': null,
  'could': <Object>[],
  'why_not': null,
  ...over,
};

/// The parts of a period that the reader is still working on.
final closingParts = [
  closingPart('prepare', 'now', {
    'done_by': [
      {'name': 'Example accountant', 'at': null, 'qualification': null},
    ],
    'could': ['Example accountant'],
  }),
  closingPart('review', 'later', {
    'could': ['Example reviewer'],
    'why_not': preparedItYourself,
  }),
  closingPart('approve', 'later', {
    'could': ['Example owner'],
    'why_not': preparedItYourself,
  }),
];

/// The whole of one period, as its page asks for it.
Map<String, dynamic> wholePeriod(
  Map<String, dynamic> period, {
  Map<String, dynamic> readiness = const {},
  Map<String, dynamic> approval = const {},
  Map<String, dynamic> reconciliation = const {},
  Map<String, dynamic> may = const {},
  Map<String, dynamic>? waiting,
  List<Object> versions = const [],
  List<Map<String, dynamic>>? steps,
  Map<String, dynamic>? next = const {
    'act': 'work',
    'who': ['Example accountant'],
  },
}) => {
  'data': {
    ...period,
    'versions': versions,
    'steps': steps ?? closingParts,
    'next': next,
    'readiness': {
      'state': 'blocked',
      'holding_the_close': [
        {
          'reason': 'checklist_item_outstanding',
          'subject': 'stock',
          'detail': 'A step is open.',
          'detail_ar': 'خطوة لم تكتمل.',
          'digest': 'h1',
          'may_be_accepted': true,
        },
        {
          'reason': 'books_never_read',
          'subject': 'books',
          'detail': 'The books were never read.',
          'detail_ar': 'لم تُقرأ الدفاتر.',
          'digest': 'h2',
          'may_be_accepted': false,
        },
      ],
      'accepted_as_missing': <Object>[],
      'exceptions': <Object>[],
      'noticed_since_approval': <Object>[],
      'checklist': {
        'items': [matchBank, countStock],
        'retired': <Object>[],
      },
      'missing_data': [question],
      'adviser_requests': <Object>[],
      'adviser_requests_to_tie': <Object>[],
      'reconciliation': {
        'clean': false,
        'checks_run': 2,
        'findings': [missingTax, cleanCheck],
        'not_checked': <Object>[],
        'withheld': <Object>[],
        'gaps': <Object>[],
        'read_at': '2026-12-12T06:00:00Z',
        'reason': null,
        'reason_ar': null,
        ...reconciliation,
      },
      'approval': {
        'standing': null,
        'invalidated': false,
        'chain': <Object>[],
        'reviewer': null,
        ...approval,
      },
      'source_fingerprint': 'f',
      'disclaimer': disclaimer,
      ...readiness,
    },
    'waiting': waiting,
    'may': {
      'work': true,
      'steps': ['stock', 'bank'],
      'request_review': true,
      'request_approval': false,
      'ask_exception': false,
      'reopen': false,
      'take_back': <Object>[],
      ...may,
    },
  },
};

/// What the books speak against in a step, as the step carries it.
const openInTheBooks = {
  'check': 'bank_statement_agreement',
  'detail': 'The bank statement agrees with the books: 1 to look at.',
  'detail_ar': 'كشف البنك يطابق الدفاتر: أمر واحد.',
};

/// The bank's own statement beside the books: an account that is apart, and one without a statement.
final besideTheBank = {
  'state': 'ok',
  'reason': null,
  'reason_ar': null,
  'rows': [
    {
      'journal': 3,
      'code': 'BNK1',
      'name': 'Example Bank',
      'name_ar': 'بنك مثال',
      'on_date': '2026-11-30',
      'bank': money('1290.000'),
      'books': money('1300.000'),
      'difference': money('-10.000'),
      'arose': money('-4.000'),
    },
    {
      'journal': 4,
      'code': 'BNK2',
      'name': 'Second example bank',
      'name_ar': 'بنك المثال الثاني',
      'on_date': '2026-11-30',
      'books': money('75.000'),
      for (final side in ['bank', 'difference', 'arose'])
        side: unavailable(
          'nothing_to_compare',
          'No statement of this account is entered in Odoo for this period.',
          'لا كشف لهذا الحساب في أودو عن هذه الفترة.',
        ),
    },
  ],
};

/// What the figures of a period ask for beside the period itself.
Map<String, Object> closingFigures(int id) => {
  '$closingPath/$id/bank-and-cash': {
    'data': {
      'state': 'ok',
      'journals': [
        {
          'journal': 3,
          'code': 'BNK1',
          'name': 'Example Bank',
          'name_ar': 'بنك مثال',
          'opening': money('1000.000'),
          'money_in': money('500.000'),
          'money_out': money('200.000'),
          'recorded_balance': money('1300.000'),
          'not_matched_yet': unavailable(
            'not_mirrored',
            'Matching is not read.',
            'لا تُقرأ المطابقة.',
          ),
        },
      ],
      'what_this_is': {
        'en': 'These are the balances the ledger records, not bank statement balances.',
        'ar': 'هذه أرصدة يسجّلها دفتر الأستاذ، وليست أرصدة كشوف حساب بنكية.',
      },
    },
  },
  '$closingPath/$id/tax': {
    'data': {
      'legal_entity': {'id': 1},
      'recorded': {
        for (final key in ['charged', 'collected', 'recoverable', 'paid', 'outstanding'])
          key: money('50.000'),
      },
      'modelled': {
        'output_tax': unavailable('no_rule', 'No approved rule governs it.', 'لا قاعدة معتمدة له.'),
      },
      'difference': {'output_tax': unavailable('no_rule')},
    },
  },
  '$closingPath/$id/tax-working-paper': {
    'data': {
      'state': 'ok',
      'lines': [
        {
          'tax': 'Example tax 5%',
          'direction': 'collected',
          'recorded_rate': '5%',
          'base': money('1000.000'),
          'amount': money('50.000'),
          'postings': 12,
        },
      ],
      'totals': {'tax_net': money('50.000')},
      'lines_agree_with_totals': true,
      'register': {'report': 'tax_register', 'from': '2026-11-01', 'to': '2026-11-30'},
    },
  },
};
