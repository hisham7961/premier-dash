/// Government filings as the server sends them, for the tests of the pages they are on.
///
/// Everything in them is invented: the authority, its form, the companies, the people and the
/// amounts.
library;

import 'package:premier_dashboard/models/records.dart' show Company;

const filingsPath = '/legal/filings';

const sentToNobody = {
  'en': 'Approving a filing here sends it to nobody.',
  'ar': 'اعتماد الإقرار هنا لا يرسله إلى أي جهة.',
};

const _statuses = {
  'draft': ('Draft', 'مسوّدة'),
  'in_review': ('In review', 'قيد المراجعة'),
  'approved': ('Approved, not submitted', 'معتمد ولم يُقدَّم'),
  'submitted': ('Submitted, no answer yet', 'قُدِّم ولم يصل رد'),
  'accepted': ('Accepted by the authority', 'قبلته الجهة'),
  'rejected': ('Rejected by the authority', 'رفضته الجهة'),
};

/// One filing as the register names it. The rest of it is [wholeFiling].
Map<String, dynamic> filingRow(int id, String status, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'version': 1,
  'status': status,
  'status_label': _statuses[status]!.$1,
  'status_label_ar': _statuses[status]!.$2,
  'legal_entity_id': 1,
  'legal_entity': 'First Trading W.L.L.',
  'legal_entity_ar': 'الأولى للتجارة ذ.م.م',
  'company_id': 1,
  'company': 'First Trading',
  'jurisdiction_name': 'Exampleland',
  'jurisdiction_name_ar': 'بلد المثال',
  'authority_id': 4,
  'authority': 'Example Returns Office',
  'authority_ar': 'مكتب الإقرارات المثال',
  'legal_obligation_id': 7,
  'obligation': 'Example return',
  'obligation_ar': 'إقرار مثال',
  'due_on': '2099-01-30',
  'form_definition_id': 3,
  'form': 'Example form, version 1',
  'form_ar': 'نموذج مثال، الإصدار 1',
  'form_code': 'EX-1',
  'period_from': '2098-10-01',
  'period_to': '2098-12-31',
  'period': 'October to December 2098',
  'period_ar': 'أكتوبر إلى ديسمبر 2098',
  'supersedes_id': null,
  'amended_by_id': null,
  'amendment_reason': null,
  'opened_by': 'Example accountant',
  'opened_at': '2026-12-11T06:00:00Z',
  ...over,
};

Map<String, dynamic> filingRegister(
  List<Map<String, dynamic>> rows, [
  Map<String, dynamic> meta = const {},
]) => {
  'data': rows,
  'meta': {
    'total': rows.length,
    'per_page': 50,
    'current_page': 1,
    'last_page': 1,
    'books_not_shown': <String>[],
    'books_closed': 0,
    'sending_is_open': false,
    'disclaimer': sentToNobody,
    'statuses': [
      for (final MapEntry(:key, value: (en, ar)) in _statuses.entries)
        {'key': key, 'label': en, 'label_ar': ar},
    ],
    'next': rows
        .where((row) => !const ['submitted', 'accepted', 'rejected'].contains(row['status']))
        .firstOrNull,
    ...meta,
  },
};

/// One of the four things a filing needs, met where nothing is missing from it.
Map<String, dynamic> need(String key, [List<(String, String, String)> missing = const []]) => {
  'key': key,
  'met': missing.isEmpty,
  'reasons': [
    for (final (code, en, ar) in missing) {'code': code, 'message': en, 'message_ar': ar},
  ],
};

Map<String, dynamic> filingLine(
  String key,
  String label,
  String labelAr,
  String? value, [
  Map<String, dynamic> over = const {},
]) => {
  'key': key,
  'label': label,
  'label_ar': labelAr,
  'section': null,
  'section_ar': null,
  'type': 'money',
  'state': 'filled',
  'state_label': null,
  'state_label_ar': null,
  'source': 'figure',
  'required': true,
  'value': value,
  'currency': 'KWD',
  'why': null,
  'why_ar': null,
  'basis': null,
  'basis_ar': null,
  'differs_from': null,
  ...over,
};

final taxOnSales = filingLine('B1', 'Tax on sales', 'الضريبة على المبيعات', '73115.884', {
  'section': 'Tax for the period',
  'section_ar': 'ضريبة الفترة',
  'basis': 'Each kind of sale at its approved rate.',
  'basis_ar': 'كل نوع بنسبته المعتمدة.',
});

final taxToRecover = filingLine('B2', 'Tax to recover', 'ضريبة تُسترد', null, {
  'section': 'Tax for the period',
  'section_ar': 'ضريبة الفترة',
  'state': 'unavailable',
  'state_label': 'Not available',
  'state_label_ar': 'غير متوفر',
  'why': 'No approved rule says how much.',
  'why_ar': 'لا قاعدة معتمدة تبيّن المقدار.',
});

final whoDeclares = filingLine('C1', 'Name of the person declaring', 'اسم المُقِر', null, {
  'section': 'Declaration',
  'section_ar': 'الإقرار',
  'type': 'text',
  'currency': null,
  'source': 'answer',
  'state': 'unanswered',
  'state_label': 'Not filled in',
  'state_label_ar': 'لم يُعبّأ',
  'why': 'Somebody has to fill this in.',
  'why_ar': 'على أحدهم تعبئة هذه الخانة.',
});

final theirPosition = filingLine('C2', 'Their position', 'منصبه', 'Example position', {
  'section': 'Declaration',
  'section_ar': 'الإقرار',
  'type': 'text',
  'currency': null,
  'source': 'answer',
});

Map<String, dynamic> filingDocument(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'format': 'pdf',
  'language': 'en',
  'class': 'draft',
  'class_label': 'Draft, not filed with anybody',
  'class_label_ar': 'مسوّدة لم تُقدَّم إلى أي جهة',
  'taxonomy': null,
  'taxonomy_ar': null,
  'made_by': 'Example accountant',
  'made_at': '2026-12-12T06:00:00Z',
  'sha256': 'a',
  'bytes': 56160,
  'validation': {
    'outcome': 'complete',
    'outcome_label': 'Every field is filled',
    'outcome_label_ar': 'كل الخانات معبّأة',
    'checked_by': 'Premier 1',
    'findings': <Object>[],
  },
  'download_url': '/x/$id',
  'withheld': false,
  'is_current': true,
  'is_approved': false,
  ...over,
};

Map<String, dynamic> filingRequest(
  int id,
  String operation,
  String status, [
  Map<String, dynamic> over = const {},
]) => {
  'id': id,
  'operation': operation,
  'label': operation,
  'status': status,
  'document_id': 9,
  'requested_by': 'Example accountant',
  'requested_at': '2026-12-13T06:00:00Z',
  'decided_by': 'Example owner',
  'decided_at': '2026-12-14T06:00:00Z',
  'qualification': 'Finance manager',
  'note': null,
  'stands': status == 'approved',
  ...over,
};

Map<String, dynamic> handedIn([Map<String, dynamic> over = const {}]) => {
  'id': 5,
  'document_id': 9,
  'channel': 'manual',
  'submitted_at': '2026-12-15T06:00:00Z',
  'submitted_on': '2026-12-15',
  'submitted_by': 'Example accountant',
  'reference': 'EX-77',
  'receipt': null,
  'note': null,
  'outcome': null,
  'outcome_on': null,
  'outcome_reason': null,
  'outcome_source': null,
  'outcome_paper': null,
  'outcome_recorded_by': null,
  'outcome_recorded_at': null,
  ...over,
};

/// The whole of one filing, as its page asks for it: complete, and with nothing for this reader to
/// do, but for what the test says.
Map<String, dynamic> wholeFiling(
  int id,
  String status, {
  Map<String, dynamic> readiness = const {},
  Map<String, dynamic> may = const {},
  Map<String, dynamic> over = const {},
}) => {
  'data': {
    ...filingRow(id, status),
    'readiness': {
      'state': 'held',
      'may_ask': <String>[],
      'checks': [
        for (final key in ['fields', 'document', 'validation', 'closes']) need(key),
      ],
      'holding': <String>[],
      'closes': <Object>[],
      'figures_moved': false,
      'disclaimer': sentToNobody,
      ...readiness,
    },
    'lines': [filingLine('B1', 'Tax on sales', 'الضريبة على المبيعات', '120.000')],
    'lines_are': 'as_they_are_now',
    'withheld': null,
    'currency': 'KWD',
    'documents': <Object>[],
    'requests': <Object>[],
    'waiting': null,
    'submissions': <Object>[],
    'versions': [filingVersion(id, 1, status)],
    'may': {
      'change': false,
      'make_document': false,
      'request_review': false,
      'request_approval': false,
      'record_submission': false,
      'record_outcome': false,
      'amend': false,
      'formats': ['csv', 'xlsx', 'pdf', 'xml', 'json', 'xbrl', 'ixbrl'],
      'taxonomy_formats': ['xbrl', 'ixbrl'],
      ...may,
    },
    ...over,
  },
};

Map<String, dynamic> filingVersion(int id, int version, String status, [String? reason]) => {
  'id': id,
  'version': version,
  'status': status,
  'status_label': _statuses[status]!.$1,
  'status_label_ar': _statuses[status]!.$2,
  'supersedes_id': version == 1 ? null : id - 1,
  'reason': reason,
  'opened_at': '2026-12-${10 + version}T06:00:00Z',
};

/// One that is being prepared: a field open, one that no rule settles, no document, and books of
/// which one month waits for its approval and another was never closed.
Map<String, dynamic> draftFiling({
  Map<String, dynamic> readiness = const {},
  Map<String, dynamic> may = const {'change': true, 'make_document': true},
  Map<String, dynamic> over = const {},
}) => wholeFiling(
  1,
  'draft',
  readiness: {
    'checks': [
      need('fields', [
        ('unanswered:C1', 'Name of the person declaring: fill it in.', 'اسم المُقِر: عبّئه.'),
      ]),
      need('document', [
        ('no_document', 'No document has been made from it yet.', 'لم يُعد منه مستند بعد.'),
      ]),
      need('validation', [
        ('nothing_to_check', 'There is no document to check yet.', 'لا مستند لفحصه بعد.'),
      ]),
      need('closes', [
        ('close_not_approved', 'October is not approved. And much more.', 'أكتوبر غير معتمد.'),
        (
          'never_closed',
          'No close has been opened for December 2098.',
          'لم يُفتح إقفال لديسمبر 2098.',
        ),
      ]),
    ],
    'holding': ['fields', 'document', 'validation', 'closes'],
    'closes': [
      {
        'id': 21,
        'name': 'October 2098',
        'name_ar': 'أكتوبر 2098',
        'status': 'in_review',
        'status_label': 'In review',
        'status_label_ar': 'قيد المراجعة',
        'stands': false,
        'holds': true,
      },
      {
        'id': 22,
        'name': 'November 2098',
        'name_ar': 'نوفمبر 2098',
        'status': 'approved',
        'status_label': 'Approved',
        'status_label_ar': 'معتمدة',
        'stands': true,
        'holds': false,
      },
    ],
    ...readiness,
  },
  may: may,
  over: {
    'lines': [taxOnSales, taxToRecover, whoDeclares, theirPosition],
    ...over,
  },
);

Map<String, dynamic> approvedFiling([Map<String, dynamic> over = const {}]) => wholeFiling(
  1,
  'approved',
  readiness: {'state': 'ready_to_submit'},
  may: {'change': true, 'record_submission': true},
  over: {
    'documents': [
      filingDocument(9, {'is_approved': true}),
    ],
    'requests': [filingRequest(41, 'legal.filing.approve', 'approved')],
    ...over,
  },
);

/// Why this platform cannot hand a filing over itself.
Map<String, dynamic> gate([
  List<(String, String, String)> missing = const [
    ('sending_is_off', 'Sending filings is switched off.', 'إرسال الإقرارات متوقف.'),
  ],
]) => {
  'data': {
    'may_be_sent': missing.isEmpty,
    'missing': [
      for (final (code, en, ar) in missing) {'code': code, 'message': en, 'message_ar': ar},
    ],
  },
};

/// What is owed, as the form that opens a filing offers it.
Map<String, dynamic> owedDuty(int id, String title, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'title': title,
  'title_ar': title,
  'jurisdiction': 'Exampleland',
  'jurisdiction_ar': 'بلد المثال',
  'applicability': 'yes',
  'period_from': '2098-10-01',
  'period_to': '2098-12-31',
  'period': 'October to December 2098',
  'period_ar': 'أكتوبر إلى ديسمبر 2098',
  'due_on': '2099-01-30',
  'form_code': null,
  'filings': <Object>[],
  'authorities': [
    {
      'id': 4,
      'name': 'Example Returns Office',
      'name_ar': 'مكتب',
      'forms': [
        {
          'id': 3,
          'code': 'EX-1',
          'version': '1',
          'title': 'Example form',
          'title_ar': 'نموذج مثال',
          'effective_from': '2026-01-01',
          'effective_to': null,
        },
      ],
    },
    {'id': 5, 'name': 'Example Registry', 'name_ar': 'سجل', 'forms': <Object>[]},
  ],
  ...over,
};

// ─── What filings are made from ───

/// The companies this reader has, as the app holds them. The entity answers for the first.
const theCompanies = [
  Company(id: 1, name: 'First Trading', displayName: 'First Trading', currency: 'KWD'),
];

const adjustmentsPath = '/legal/entities/1/tax-adjustments';
const placeFiguresPath = '/legal/entities/1/tax-place-figures';

Map<String, dynamic> taxRule(
  String key,
  String title,
  String titleAr, [
  Map<String, dynamic> over = const {},
]) => {
  'key': key,
  'title': title,
  'title_ar': titleAr,
  'rate': '50',
  'place': 'Exampleland',
  'place_ar': 'بلد المثال',
  'jurisdiction_id': 2,
  'why': null,
  'why_ar': null,
  ...over,
};

/// What can be recorded for a place, as the server names it.
const taxMeasures = [
  {
    'code': 'profit',
    'en': 'Profit earned there',
    'ar': 'الربح المحقَّق هناك',
    'has_a_whole': false,
    'is_a_number': false,
  },
  {'code': 'sales', 'en': 'Sales', 'ar': 'المبيعات', 'has_a_whole': true, 'is_a_number': false},
  {
    'code': 'people',
    'en': 'People employed',
    'ar': 'العاملون',
    'has_a_whole': true,
    'is_a_number': true,
  },
];

/// Two invented places that tax one profit: one under a rule with a figure missing, one under none.
const placesOfAProfit = [
  {
    'id': 21,
    'name': 'Example North',
    'name_ar': 'الشمال المثال',
    'why': null,
    'why_ar': null,
    'is_open': true,
    'rule': {
      'title': 'Division (example)',
      'title_ar': 'التقسيم (مثال)',
      'version_id': 9,
      'says': {
        'en': 'The profit is divided by sales (1 of 2), people (1 of 2).',
        'ar': 'يُقسَّم الربح بحسب المبيعات (1 من 2)، العاملين (1 من 2).',
      },
      'counts': null,
    },
    'figures': [
      {
        'measure': 'sales',
        'asked': true,
        'id': 5,
        'here': '9000.000',
        'everywhere': '20000.000',
        'currency': 'KWD',
        'basis': 'Orders delivered there',
        'recorded_by': 'Example accountant',
        'recorded_at': '2026-12-10T06:00:00Z',
      },
      {
        'measure': 'people',
        'asked': true,
        'id': null,
        'here': null,
        'everywhere': null,
        'currency': null,
        'basis': null,
        'recorded_by': null,
        'recorded_at': null,
      },
    ],
  },
  {
    'id': 22,
    'name': 'Example South',
    'name_ar': 'الجنوب المثال',
    'why': 'No approved rule says how the profit is divided.',
    'why_ar': 'لا قاعدة معتمدة تبيّن كيف يُقسَّم الربح.',
    'is_open': true,
    'rule': null,
    'figures': <Object>[],
  },
];

Map<String, dynamic> taxAdjustments([Map<String, dynamic> over = const {}]) => {
  'data': {
    'period': {
      'from': '2026-10-01',
      'to': '2026-12-31',
      'name': 'October to December 2026',
      'name_ar': 'أكتوبر إلى ديسمبر 2026',
    },
    'elsewhere': [
      {
        'from': '2001-01-01',
        'to': '2001-12-31',
        'name': 'The year 2001',
        'name_ar': 'السنة 2001',
        'count': 1,
      },
    ],
    'adjustments': [
      {
        'id': 1,
        'direction': 'added_back',
        'name': 'Donations',
        'rule_key': 'profit.donations',
        'jurisdiction_id': 2,
        'amount': '1250.000',
        'currency': 'KWD',
        'basis': 'Account 6400',
        'recorded_by': 'Example accountant',
        'recorded_at': '2026-12-10T06:00:00Z',
      },
      {
        'id': 2,
        'direction': 'added_back',
        'name': 'Entertainment',
        'rule_key': null,
        'jurisdiction_id': null,
        'amount': null,
        'currency': 'KWD',
        'basis': 'To be looked at',
        'recorded_by': 'Example accountant',
        'recorded_at': '2026-12-11T06:00:00Z',
      },
    ],
    'rules': {
      'added_back': [taxRule('profit.donations', 'Donations', 'التبرعات')],
      'left_out': [taxRule('profit.dividends', 'Dividends received', 'أرباح مقبوضة')],
    },
    ...over,
  },
};

const customPath = '/legal/custom-reports';

Map<String, dynamic> _report(
  String id,
  String label,
  String labelAr,
  String kind, [
  Map<String, dynamic> over = const {},
]) => {
  'id': id,
  'label': label,
  'label_ar': labelAr,
  'description': '$label in a line.',
  'description_ar': '$labelAr في سطر.',
  'category': 'returns',
  'kind': 'records',
  'artifact_class': kind,
  'available': true,
  'formats': ['csv', 'xlsx', 'pdf', 'xml', 'json'],
  ...over,
};

final reportsOfTheCentre = {
  'data': [
    {
      'id': 'returns',
      'label': 'Returns',
      'label_ar': 'الإقرارات',
      'reports': [
        _report('vat_return', 'VAT return', 'إقرار ضريبة القيمة المضافة', 'draft'),
        _report('sales_tax', 'Sales tax', 'ضريبة المبيعات', 'draft', {'available': false}),
      ],
    },
    {
      'id': 'ledger',
      'label': 'Ledger',
      'label_ar': 'الدفتر',
      'reports': [
        _report('trial_balance', 'Trial balance', 'ميزان المراجعة', 'accounting_statement'),
        _report('sales_orders', 'Sales orders', 'أوامر البيع', 'management_report', {
          'formats': ['csv'],
        }),
      ],
    },
  ],
  'meta': {
    'ranges': ['last_month', 'custom'],
  },
};

Map<String, dynamic> customReport([Map<String, dynamic> over = const {}]) => {
  'id': 4,
  'name': 'Tax by company',
  'description': 'For the chamber',
  'shared': true,
  'mine': true,
  'author': 'Example accountant',
  'figures': [
    {'key': 'tax', 'label': 'Tax', 'label_ar': 'الضريبة', 'withheld': false},
  ],
  'grouping': [
    {'key': 'company', 'label': 'Company', 'label_ar': 'الشركة', 'withheld': false},
  ],
  'grain': null,
  'range': 'custom',
  'start': '2026-07-01',
  'end': '2026-09-30',
  'format': 'xlsx',
  'may_be_run': true,
  'problems': <Object>[],
  'last_run_at': null,
  'updated_at': '2026-12-10T06:00:00Z',
  ...over,
};

/// What the report comes to for whoever opens it: a row with its figures, and one that has none.
Map<String, dynamic> customRun([Map<String, dynamic> over = const {}, bool arabic = false]) => {
  'data': {
    'columns': [
      {'key': 'company', 'label': arabic ? 'الشركة' : 'Company', 'type': 'text'},
      {'key': 'tax', 'label': arabic ? 'الضريبة' : 'Tax', 'type': 'money'},
      {'key': 'orders', 'label': arabic ? 'الطلبات' : 'Orders', 'type': 'count'},
    ],
    'rows': [
      ['First Trading', '1250.500', '12'],
      [
        'Second Trading',
        arabic ? 'لا سعر صرف لهذا اليوم.' : 'No rate is on record for this day.',
        null,
      ],
    ],
  },
  'meta': {
    'report': customReport(over),
    'total': 340,
    'period': {'from': '2026-07-01', 'to': '2026-09-30'},
    'currency': 'KWD',
    'artifact_class': 'draft',
  },
};

const figuresOnOffer = {
  'data': [
    {
      'id': 'tax',
      'label': 'Tax',
      'label_ar': 'الضريبة',
      'group': 'tax',
      'aggregation': 'additive',
      'dimensions': ['company'],
    },
    {
      'id': 'orders',
      'label': 'Orders',
      'label_ar': 'الطلبات',
      'group': 'sales',
      'aggregation': 'additive',
      'dimensions': ['company', 'product'],
    },
  ],
};

const splitsOnOffer = {
  'data': [
    {'id': 'company', 'label': 'Company', 'label_ar': 'الشركة', 'available': true},
    {'id': 'product', 'label': 'Product', 'label_ar': 'المنتج', 'available': true},
  ],
  'meta': {
    'grains': [
      {'id': 'month', 'en': 'Month', 'ar': 'شهر'},
    ],
  },
};
