/// What the server says about a compliance area, in the least a page can be drawn from: the web's
/// `testing/compliance.mjs`, so that both clients are tested against the same answers.
///
/// The shapes are the server's own; the words are invented. A test names only what it is about.
library;

typedef Json = Map<String, dynamic>;

Json _requirementCounts([Json over = const {}]) => {
  'unknown': 0,
  'needs_review': 0,
  'met': 0,
  'not_met': 0,
  'blocked': 0,
  'not_applicable': 0,
  ...over,
};

Json _entryCounts([Json over = const {}]) => {
  'live': 0,
  'expired': 0,
  'expiring': 0,
  'not_counted': 0,
  'ended': 0,
  ...over,
};

List<Json> wordList(List<(String, String, String)> words) => [
  for (final (value, label, arabic) in words) {'value': value, 'label': label, 'label_ar': arabic},
];

const undecided = {
  'state': 'unknown',
  'basis': 'Nothing on record decides this yet.',
  'basis_ar': 'لا يوجد في السجل ما يحسم ذلك بعد.',
  'evidence': <String>[],
};

const ruled = {
  'state': 'applicable',
  'basis': 'An approved rule applies: Example rule.',
  'basis_ar': 'تنطبق قاعدة معتمدة: قاعدة تجريبية.',
  'evidence': ['rule_version:12'],
};

/// One area as the index and its own page both say it.
Json area({
  Json over = const {},
  Json requirements = const {},
  Json entries = const {},
  Json waiting = const {},
}) => {
  'key': 'licences_permits',
  'label': 'Licences and permits',
  'label_ar': 'الرخص والتصاريح',
  'about': 'What the business is allowed to do.',
  'about_ar': 'ما يُسمح للمنشأة به.',
  'workspaces': ['controls'],
  'serves_every_entity': false,
  'record_kinds': ['permit'],
  'panels': ['required_and_held'],
  'permitted': true,
  'required_permission': 'legal.view',
  'applicability': ruled,
  'standing': {
    'requirements': _requirementCounts(requirements),
    'entries': _entryCounts(entries),
    'waiting': {'names': 0, 'faults': 0, ...waiting},
  },
  ...over,
};

/// An area this reader may not open: that it exists, and nothing of what is in it.
Json closedArea([Json over = const {}]) => {
  ...area(
    over: {
      'permitted': false,
      'required_permission': 'legal.view_sensitive_parties',
      'applicability': null,
      ...over,
    },
  ),
  'standing': null,
};

/// A tool every entity uses, which keeps no entries of its own.
Json tool(String key, String label, String arabic, List<String> panels) => area(
  over: {
    'key': key,
    'label': label,
    'label_ar': arabic,
    'serves_every_entity': true,
    'record_kinds': <String>[],
    'panels': panels,
    'applicability': {...ruled, 'evidence': <String>[]},
  },
);

Json areas(List<Json> modules) => {
  'data': {
    'legal_entity_id': 1,
    'modules': modules,
    'decided_share': {'state': 'estimated', 'value': '5.26'},
  },
  'meta': {
    'absence_note': 'An area with nothing in it says so.',
    'absence_note_ar': 'المجال الذي لا شيء فيه يذكر ذلك.',
    'applicability_note': 'An area nobody researched is not known.',
    'applicability_note_ar': 'المجال الذي لم يبحثه أحد غير معروف.',
  },
};

final askingWords = {
  'source_classes': wordList([
    ('statute', 'Law', 'قانون'),
    ('contract', 'Contract', 'عقد'),
    ('platform_rule', 'Platform rule', 'قاعدة منصة'),
    ('internal_policy', 'Our own policy', 'سياسة داخلية'),
    ('guidance', 'Guidance, not binding', 'إرشاد غير ملزم'),
  ]),
  'statuses': wordList([
    ('unknown', 'Not assessed', 'لم يُقيَّم'),
    ('needs_review', 'Needs review', 'يحتاج مراجعة'),
    ('met', 'Met', 'مستوفى'),
    ('not_met', 'Not met', 'غير مستوفى'),
    ('blocked', 'Blocked', 'متوقف'),
    ('not_applicable', 'Does not apply', 'لا ينطبق'),
  ]),
  'applicability': wordList([
    ('applies', 'Applies', 'ينطبق'),
    ('does_not_apply', 'Does not apply', 'لا ينطبق'),
    ('undecided', 'Not known whether it applies', 'لا يُعرف إن كان ينطبق'),
  ]),
  'platforms': wordList([
    ('apple', 'Apple App Store', 'متجر تطبيقات Apple'),
    ('google', 'Google Play', 'متجر Google Play'),
  ]),
};

String _label(String list, String value, [String key = 'label']) =>
    '${askingWords[list]!.firstWhere((one) => one['value'] == value, orElse: () => {key: value})[key]}';

const _sources = {
  'statute': {
    'rule_version_id': 12,
    'rule_version': '2026.01',
    'effective_from': '2026-01-01',
    'obligation_id': null,
    'citations': [
      {
        'source': 'Example Gazette',
        'source_ar': 'الجريدة التجريبية',
        'version': '2026.01',
        'article': 'Article 4',
      },
    ],
  },
  'contract': {
    'counterparty': 'Example Hosting Ltd',
    'counterparty_withheld': false,
    'document': {'id': 7, 'title': 'Hosting agreement', 'title_ar': 'اتفاقية الاستضافة'},
    'document_version': 1,
    'clause': '8.2',
  },
  'platform_rule': {
    'platform': 'apple',
    'document_reference': 'example-guideline-5',
    'document_title': 'Example guideline',
    'document_version': '7',
    'document_dated_on': null,
    'document_retrieved_on': '2026-12-01',
  },
  'internal_policy': {
    'approved_by_name': 'Example Board',
    'approved_on': '2026-11-01',
    'policy': null,
  },
  'guidance': {'issuer': 'Example Association'},
};

/// One thing that is asked of the business.
Json requirement({
  String asks = 'statute',
  String status = 'unknown',
  String applicability = 'applies',
  Json over = const {},
}) => {
  'id': 2,
  'module': 'licences_permits',
  'module_label': 'Licences and permits',
  'module_label_ar': 'الرخص والتصاريح',
  'title': 'Hold a storage permit',
  'title_ar': 'حيازة تصريح تخزين',
  'source_class': asks,
  'source_label': _label('source_classes', asks),
  'source_label_ar': _label('source_classes', asks, 'label_ar'),
  'binding': asks != 'guidance',
  'origin': asks == 'statute' ? 'derived' : 'entered',
  'about': null,
  'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
  'activity_codes': <String>[],
  'applicability': applicability,
  'applicability_label': _label('applicability', applicability),
  'applicability_label_ar': _label('applicability', applicability, 'label_ar'),
  'applicability_reason': 'An approved rule applies to this business.',
  'applicability_reason_ar': 'تنطبق قاعدة معتمدة على هذه المنشأة.',
  'missing_facts': null,
  'missing_facts_ar': null,
  'status': status,
  'status_label': _label('statuses', status),
  'status_label_ar': _label('statuses', status, 'label_ar'),
  'status_reason': null,
  'status_reason_ar': null,
  'owner': null,
  'due_on': null,
  'due_is_set_by_law': false,
  'last_reviewed_on': null,
  'next_review_on': null,
  'source': _sources[asks],
  'controls': {
    'state': 'unknown',
    'label': 'No control is linked, so this is not known',
    'label_ar': 'لا يوجد ضابط مرتبط، فالأمر غير معروف',
    'controls': <Json>[],
  },
  'retired_at': null,
  'retired_because': null,
  'retired_because_ar': null,
  ...over,
};

/// The same with what only its own page says.
Json requirementPage({
  String asks = 'statute',
  String status = 'unknown',
  String applicability = 'applies',
  Json over = const {},
}) => {
  'data': {
    ...requirement(asks: asks, status: status, applicability: applicability),
    'detail': null,
    'detail_ar': null,
    'evidence': <Json>[],
    'assessments': <Json>[],
    ...over,
  },
  'meta': {'legal_entity_id': 1, 'words': askingWords},
};

/// How each kind of thing that asks stands, counted the way the server does.
List<Json> _bySource(List<Json> rows) => [
  for (final source in askingWords['source_classes']!)
    if ([
          for (final row in rows)
            if (row['source_class'] == source['value'] && row['retired_at'] == null) row,
        ]
        case final own when own.isNotEmpty)
      {
        'source_class': source['value'],
        'label': source['label'],
        'label_ar': source['label_ar'],
        'total': own.length,
        'by_status': _requirementCounts({
          for (final status in askingWords['statuses']!)
            '${status['value']}': own.where((row) => row['status'] == status['value']).length,
        }),
      },
];

Json requirements(List<Json> rows) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'count': rows.length,
    'total': rows.length,
    'by_source': _bySource(rows),
    'by_status': _requirementCounts(),
    'words': askingWords,
  },
};

Json field(String key, String type, String label, String arabic, [Json over = const {}]) => {
  'key': key,
  'type': type,
  'label': label,
  'label_ar': arabic,
  'required': false,
  'completes': false,
  'personal': false,
  'record_kind': null,
  'help': null,
  'help_ar': null,
  'options': <Json>[],
  ...over,
};

/// A register as the server declares it: here the one licences are kept in.
Json permits({Json entries = const {}, Json over = const {}}) => {
  'key': 'permit',
  'module': 'licences_permits',
  'label': 'Licence or permit',
  'label_ar': 'رخصة أو تصريح',
  'plural': 'Licences and permits',
  'plural_ar': 'الرخص والتصاريح',
  'about': 'A permission an authority gave.',
  'about_ar': 'إذن منحته جهة رسمية.',
  'parent': null,
  'names_people': false,
  'versioned': false,
  'decided': false,
  'expires': true,
  'has_a_clock': false,
  'needs_an_applicable_rule': false,
  'in_one_country': false,
  'extractable': false,
  'notices': <Json>[],
  'holds_personal_data': false,
  'statuses': wordList([
    ('active', 'In use', 'قيد الاستخدام'),
    ('retired', 'No longer used', 'لم يعد مستخدماً'),
  ]),
  'dates': {
    'ends_on': {'label': 'Expires on', 'label_ar': 'تاريخ الانتهاء'},
  },
  'fields': [
    field('permit_type', 'choice', 'Type', 'النوع', {
      'required': true,
      'options': wordList([
        ('trade_licence', 'Trade licence', 'رخصة تجارية'),
        ('storage', 'Storage permit', 'تصريح تخزين'),
      ]),
    }),
    field('permit_number', 'text', 'Permit number', 'رقم التصريح', {'completes': true}),
    field('starts_on', 'date', 'Valid from', 'ساري من'),
    field('ends_on', 'date', 'Expires on', 'تاريخ الانتهاء', {'completes': true}),
  ],
  ..._entryCounts(entries),
  ...over,
};

/// One entry of that register.
Json permit({Json values = const {}, Json over = const {}}) {
  final held = <String, dynamic>{
    'permit_type': 'trade_licence',
    'permit_number': 'TL-7',
    'starts_on': '2026-01-01',
    'ends_on': '2027-12-31',
    ...values,
  };

  return {
    'id': 5,
    'module': 'licences_permits',
    'kind': 'permit',
    'kind_label': 'Licence or permit',
    'kind_label_ar': 'رخصة أو تصريح',
    'label': 'Trade licence 2026',
    'label_ar': 'الرخصة التجارية 2026',
    'names_people': false,
    'reference': held['permit_number'],
    'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
    'activity_code': null,
    'status': 'active',
    'status_label': 'In use',
    'status_label_ar': 'قيد الاستخدام',
    'standing': 'current',
    'standing_label': 'Current',
    'standing_label_ar': 'سارٍ',
    'days_left': 374,
    'missing': <String>[],
    'counts': true,
    'findings': <Json>[],
    'starts_on': held['starts_on'],
    'ends_on': held['ends_on'],
    'due_on': null,
    'review_on': null,
    'occurred_at': null,
    'known_at': null,
    'owner': null,
    'awaits_confirmation': false,
    'decision': null,
    'version': 1,
    'parent_record_id': null,
    'fields': [
      for (final MapEntry(:key, :value) in held.entries)
        {'key': key, 'value': value, 'withheld': false, 'erased': false},
    ],
    ...over,
  };
}

/// The same with what only its own page says.
Json recordPage({Json? definition, Json? notices, Json values = const {}, Json over = const {}}) =>
    {
      'data': {
        ...permit(values: values),
        'module_label': 'Licences and permits',
        'module_label_ar': 'الرخص والتصاريح',
        'authority': null,
        'document': null,
        'evidence': <Json>[],
        'provenance': 'entered',
        'citation': null,
        'confidence': null,
        'confirmed_by': null,
        'confirmed_at': null,
        'decided': null,
        'rule': null,
        'deadlines': <Json>[],
        'retain_until': null,
        'personal_data_erased_at': null,
        'supersedes_id': null,
        'superseded_by_id': null,
        'recorded_by': 'Test reader',
        'recorded_at': '2026-12-01T09:00:00+00:00',
        'definition': definition ?? permits(),
        'registers_under': <Json>[],
        'under_it': <Json>[],
        'requirements': <Json>[],
        'notices': <Json>[],
        'may': {
          'revise': true,
          'supersede': false,
          'confirm': false,
          'ask_for_decision': false,
          'move_to': ['retired'],
          'draft_notice': <String>[],
        },
        ...over,
      },
      'meta': {
        'legal_entity_id': 1,
        'may_read_people': true,
        'may_read_money': true,
        'notices': notices,
        'words': askingWords,
      },
    };

Json records(List<Json> rows, [Json meta = const {}]) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'total': rows.length,
    'page': 1,
    'per_page': 25,
    'pages': 1,
    'live': rows.length,
    'ended': 0,
    'expired': 0,
    'may_read_people': true,
    'may_read_money': true,
    ...meta,
  },
};

/// What one country asks for in an area: [rows] where it has approved rules, or why nothing is known
/// of it.
Json country(
  String name,
  String arabic, {
  String state = 'covered',
  List<Json> rows = const [],
  int drafts = 0,
}) => {
  'jurisdiction': {'id': null, 'name': name, 'name_ar': arabic},
  'state': state,
  'rule_version_ids': <int>[],
  'contested': <Json>[],
  'drafts': drafts,
  'by_source': _bySource(rows),
};

/// One area's own page. [rows] are the requirements it is asked for, so its totals agree with them.
Json areaPage({
  Json over = const {},
  List<Json> registers = const [],
  List<Json> rows = const [],
  List<Json> held = const [],
}) => {
  'data': {
    ...area(over: over),
    'legal_entity_id': 1,
    'applicability_lines': <Json>[],
    'coverage': over['coverage'] ?? <Json>[],
    'requirements': {
      'total': rows.length,
      'by_status': _requirementCounts(),
      'by_source': _bySource(rows),
    },
    'registers': registers,
    'required_and_held': held,
    'on_file': over['on_file'] ?? <Json>[],
  },
  'meta': {
    'absence_note': 'An area with nothing in it says so.',
    'absence_note_ar': 'المجال الذي لا شيء فيه يذكر ذلك.',
    'held_states': wordList([
      ('missing', 'Missing', 'غير موجود'),
      ('lapsed', 'Lapsed', 'منتهٍ'),
      ('unknown', 'Not known', 'غير معروف'),
      ('held', 'Held', 'موجود'),
    ]),
    'requirement_statuses': askingWords['statuses'],
  },
};

Json dueItem([Json over = const {}]) => {
  'key': 'record:5:ends_on',
  'subject': 'record',
  'subject_id': 5,
  'module': 'licences_permits',
  'module_label': 'Licences and permits',
  'module_label_ar': 'الرخص والتصاريح',
  'kind': 'permit',
  'title': 'Trade licence 2026',
  'title_ar': 'الرخصة التجارية 2026',
  'reference': 'TL-7',
  'event': 'Expires on',
  'event_ar': 'تاريخ الانتهاء',
  'due_on': '2026-12-07',
  'days_left': -15,
  'overdue': true,
  'timezone': 'Asia/Kuwait',
  'set_by_law': false,
  'rule_version_id': null,
  'owner': {'id': 1, 'name': 'Example Reviewer'},
  ...over,
};

Json dueItems([List<Json> items = const [], Json meta = const {}]) => {
  'data': items,
  'meta': {
    'legal_entity_id': 1,
    'within_days': 90,
    'count': items.length,
    'overdue': items.where((item) => item['overdue'] == true).length,
    'withheld': 0,
    'not_confirmed': 0,
    ...meta,
  },
};

/// What a form of these pages chooses from.
const choices = {
  '/legal/entities/1/responsible-people': {
    'data': [
      {'id': 1, 'name': 'Example Reviewer'},
    ],
  },
  '/legal/entities/1/documents': {
    'data': [
      {
        'id': 7,
        'title': 'Hosting agreement',
        'title_ar': 'اتفاقية الاستضافة',
        'state': 'active',
        'superseded_by_id': null,
      },
      {
        'id': 6,
        'title': 'Hosting agreement, first draft',
        'title_ar': 'اتفاقية الاستضافة، المسودة الأولى',
        'state': 'active',
        'superseded_by_id': 7,
      },
    ],
  },
  '/legal/jurisdictions': {
    'data': [
      {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
    ],
  },
};

/// A refusal in the server's own sentences: each a code, what it is about, and both languages.
(int, Json) refusal(List<(String code, String? field, String en, String ar)> reasons) => (
  422,
  {
    'error': 'unprocessable',
    'message': reasons.first.$3,
    'message_ar': reasons.first.$4,
    'problems': [for (final (code, _, _, _) in reasons) code],
    'details': [
      for (final (code, field, en, ar) in reasons)
        {'code': code, 'field': field, 'en': en, 'ar': ar},
    ],
  },
);

/// Notices of a register that has them, as `meta.notices` sends them.
final noticeWords = {
  'delivery_note': 'Nothing is delivered from here.',
  'delivery_note_ar': 'لا يُسلَّم شيء من هنا.',
  'means': wordList([('email', 'Email', 'بريد إلكتروني'), ('hand', 'By hand', 'باليد')]),
  'purposes': wordList([('authority', 'Notice to the authority', 'إخطار الجهة المختصة')]),
};

/// A letter somebody drafted about an entry.
Json notice([Json over = const {}]) => {
  'id': 3,
  'purpose': 'authority',
  'purpose_label': 'Notice to the authority',
  'purpose_label_ar': 'إخطار الجهة المختصة',
  'state': 'draft',
  'state_label': 'Draft',
  'state_label_ar': 'مسودة',
  'language': 'en',
  'jurisdiction': null,
  'authority': null,
  'recipient': 'Example Authority',
  'body': 'A laptop was lost.',
  'withheld': false,
  'erased_at': null,
  'approval': null,
  'given_at': null,
  'given_by_name': null,
  'given_how': null,
  'given_reference': null,
  'proof': null,
  'withdrawn_at': null,
  'withdrawn_because': null,
  'drafted_by': 'Example Reviewer',
  'drafted_at': '2026-12-20T09:00:00+00:00',
  ...over,
};
