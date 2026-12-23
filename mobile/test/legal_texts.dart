/// Official sources, their texts and the changes in them, as the server answers about them.
///
/// Every name, law and rate here is invented.
library;

import 'package:premier_dashboard/models/papers.dart' show Json;

import 'legal_duties.dart';

typedef _Words = Map<String, (String, String)>;

const _kinds = {
  'tax_authority': ('Tax authority', 'جهة ضريبية'),
  'ministry': ('Ministry', 'وزارة'),
  'official_gazette': ('Official gazette', 'جريدة رسمية'),
};
const _tiers = {
  'official': ('Official', 'رسمي'),
  'secondary': ('Reported by somebody else', 'منقول عن غيره'),
};
const _reviews = {
  'proposed': ('Nobody has accepted it yet', 'لم يعتمده أحد بعد'),
  'accepted': ('Accepted as a source', 'معتمد مصدرًا'),
  'rejected': ('Refused as a source', 'رُفض مصدرًا'),
  'retired': ('No longer used', 'لم يعد مستخدمًا'),
};
const _health = {
  'current': ('Read on time', 'قُرئ في موعده'),
  'overdue': ('Not read in time', 'لم يُقرأ في موعده'),
  'out_of_reach': ('Could not be read', 'تعذّرت قراءته'),
  'not_watched': ('Not watched', 'لا يُراقَب'),
};
const _texts = {
  'draft': ('Draft', 'مسودة'),
  'accepted': ('Accepted', 'معتمد'),
  'rejected': ('Refused', 'مرفوض'),
  'withdrawn': ('Taken back', 'مسحوب'),
};
const _checked = {
  'human_verified': ('A person compared it with the official text.', 'قارنه شخص بالنص الرسمي.'),
  'unverified': ('Nobody has compared it with the official text.', 'لم يقارنه أحد بالنص الرسمي.'),
};
const _copies = {
  'read': ('The words were read and are kept.', 'قُرئت الكلمات وحُفظت.'),
  'not_kept': (
    'Its terms do not allow a copy, so only its fingerprint is kept.',
    'لا تسمح شروطه بنسخة، فلا تُحفظ إلا بصمته.',
  ),
  'no_words': (
    'It is a picture of a page, and nothing can be read from it.',
    'هو صورة صفحة، ولا يمكن أن يُقرأ منها شيء.',
  ),
};
const _changes = {
  'open': ('Waiting for a decision', 'بانتظار قرار'),
  'accepted': ('Accepted as a change in the law', 'اعتُمد تغييرًا في القانون'),
  'refused': ('Not a change in the law', 'ليس تغييرًا في القانون'),
};
const _means = {
  'unclassified': ('Nobody has read it yet', 'لم يقرأه أحد بعد'),
  'amendment': ('The text was amended', 'عُدّل النص'),
  'future_effective': ('Announced, and not in force yet', 'أُعلن ولم يبدأ العمل به بعد'),
};
const _steps = {
  'review_rule': ('Read this rule again', 'اقرأ هذه القاعدة من جديد'),
  'amend_rule': ('Change this rule', 'عدّل هذه القاعدة'),
  'end_rule': ('End this rule', 'أنهِ العمل بهذه القاعدة'),
  'new_rule': ('Write a new rule', 'اكتب قاعدة جديدة'),
  'record_text': (
    'Record the new text as a version of the source',
    'سجّل النص الجديد نسخةً من المصدر',
  ),
};
const _decided = {
  'proposed': ('Proposed', 'مقترحة'),
  'accepted': ('Followed', 'أُخذ بها'),
  'rejected': ('Left', 'تُركت'),
};
const _signed = {
  'unknown': ('Nothing on record', 'لا شيء مسجَّل'),
  'uncertified': ('Not signed', 'غير موقَّع'),
  'certified': ('Signed', 'موقَّع'),
  'lapsed': ('Signed, and changed since', 'وُقّع ثم تغيّر'),
};

Json _word(_Words table, String code) => both(table[code]!.$1, table[code]!.$2, code);
List<Json> _all(_Words table) => [for (final code in table.keys) _word(table, code)];

const _place = {
  'id': 1,
  'code': 'KW',
  'level': 'country',
  'name': 'Kuwait',
  'name_ar': 'الكويت',
  'country_code': 'KW',
};

// ─── Sources ───

Json sourceRow({
  String kind = 'tax_authority',
  String review = 'accepted',
  String health = 'current',
  Json over = const {},
}) => {
  'id': 21,
  'country_code': 'KW',
  'kind': kind,
  'name': 'Example Revenue Office: sales tax law',
  'name_ar': 'مكتب الإيرادات التجريبي: قانون ضريبة المبيعات',
  'url': 'https://tax.example.gov/kw/sales-tax',
  'fetch_host': 'tax.example.gov',
  'fetch_allowed': true,
  'access': both('It is read at its own address.', 'يُقرأ في عنوانه.', 'network'),
  'document_identifier': null,
  'original_language': 'en',
  'trust_tier': 'official',
  'is_authoritative': true,
  'text_is_permitted': true,
  'terms_note': null,
  'monitoring_state': 'healthy',
  'staleness_days': 30,
  'reading': {'why_not': null, 'is_under_way': false, 'asked': null},
  'last_checked_at': '2026-12-22T08:00:00+00:00',
  'last_succeeded_at': '2026-12-22T08:00:00+00:00',
  'consecutive_failures': 0,
  'last_failure_reason': null,
  'is_stale': health == 'overdue',
  'worded': {
    'kind': _word(_kinds, kind),
    'trust_tier': _word(_tiers, 'official'),
    'review_state': _word(_reviews, review),
    'health': _word(_health, health),
  },
  'health': both('Sentence about $health.', 'جملة عن حاله.', health),
  'undecided_changes': 0,
  'reader': null,
  'review_state': review,
  'review_note': null,
  'reviewed_at': null,
  'is_citable': review == 'accepted',
  'versions_count': 1,
  'jurisdiction': _place,
  'authority': null,
  ...over,
};

final _worded = {
  'kinds': _all(_kinds),
  'trust_tiers': _all(_tiers),
  'review_states': _all(_reviews),
  'health': _all(_health),
};

Json sourceList(List<Json> rows) => {
  'data': rows,
  'meta': {'worded': _worded, 'health': _all(_health)},
};

/// A text on record.
Json lawText({
  String status = 'accepted',
  String checked = 'human_verified',
  Json over = const {},
}) => {
  'id': 31,
  'version_label': 'Example law 7 of 2025',
  'article_section': null,
  'original_text': 'Article 2. The rate of the tax is 5 percent.',
  'evidence_reference': null,
  'interpretation': null,
  'translation': null,
  'translation_language': null,
  'applicability_note': null,
  'exceptions_note': null,
  'confidence': null,
  'comparison': null,
  'is_verified': checked == 'human_verified',
  'published_on': null,
  'effective_from': '2026-01-01',
  'effective_to': null,
  'status': status,
  'verification_state': checked,
  'is_frozen': status == 'accepted',
  'worded': {
    'status': _word(_texts, status),
    'verification_state': _word(_checked, checked),
    'text_came_from': null,
  },
  'request': null,
  ...over,
};

/// `GET /legal/sources/{id}`
Json wholeSource({
  List<Json>? texts,
  String review = 'accepted',
  String health = 'current',
  Json over = const {},
}) => {
  'data': {
    ...sourceRow(review: review, health: health, over: over),
    'versions': texts ?? [lawText()],
  },
  'meta': {
    'worded': _worded,
    'verification_states': _all(_checked),
    'version_kinds': [
      both('The first text of it', 'أول نص له', 'initial'),
      both('An amendment', 'تعديل', 'amendment'),
    ],
  },
};

/// A copy that came in.
Json copyOf({String state = 'read', Json over = const {}}) => {
  'id': 3,
  'came_from': 'fetched',
  'from': both('Read from its address', 'قُرئ من عنوانه', 'fetched'),
  'obtained_at': '2026-12-22T08:00:00+00:00',
  'original_name': null,
  'content_type': 'text/html',
  'bytes': 562,
  'pages': null,
  'state': _word(_copies, state),
  'truncated': false,
  'flags': <String>[],
  'addresses_an_assistant': false,
  'is_intact': true,
  ...over,
};

Json copyList(List<Json> rows, {bool allowed = true}) => {
  'data': rows,
  'meta': {
    'text_is_permitted': allowed,
    'accepted_types': ['txt', 'pdf', 'docx'],
  },
};

Json look([Json over = const {}]) => {
  'id': 5,
  'checked_at': '2026-12-22T08:00:00+00:00',
  'outcome': 'changed',
  'succeeded': true,
  'said': both(
    'It says something other than what is on record.',
    'يقول غير ما هو مسجَّل.',
    'changed',
  ),
  ...over,
};

/// One country or place, and who signed for what is on record about it.
Json placeOnRecord({
  String state = 'uncertified',
  Json sources = const {},
  Json texts = const {},
  Json over = const {},
}) => {
  'jurisdiction': _place,
  'state': both('Sentence about $state.', 'جملة عنه.', state),
  'worded': {'state': _word(_signed, state)},
  'certification': null,
  'request': null,
  'sources': {'total': 2, 'accepted': 2, 'stale': 0, 'not_watched': 0, ...sources},
  'texts': {
    'unverified': 1,
    'machine_checked': 0,
    'human_verified': 1,
    'disputed': 0,
    'unknown': 0,
    ...texts,
  },
  'changes_waiting': 0,
  'texts_asked_for': 0,
  'rules_on_uncompared_texts': 0,
  ...over,
};

// ─── Changed texts ───

/// One changed text as a list names it. Nobody has read it.
Json changeRow({String state = 'open', String kind = 'unclassified', Json over = const {}}) => {
  'id': 5,
  'source': {
    'id': 21,
    'name': 'Example Revenue Office: sales tax law',
    'name_ar': 'مكتب الإيرادات التجريبي: قانون ضريبة المبيعات',
    'country_code': 'KW',
    'is_authoritative': true,
    'jurisdiction': _place,
  },
  'detected_at': '2026-12-22T08:00:00+00:00',
  'found_by': both('The scheduled reading found it.', 'وجدته القراءة المجدولة.', 'monitoring'),
  'before_version': {
    'id': 31,
    'version_label': 'Example law 7 of 2025',
    'effective_from': '2026-01-01',
  },
  'size': {'changed': 1, 'added': 1, 'removed': 0},
  'kind': _word(_means, kind),
  'takes_effect_on': null,
  'reading_note': null,
  'read_by': null,
  'read_at': null,
  'state': _word(_changes, state),
  'approval': null,
  'decided_by': null,
  'decided_at': null,
  'decision_note': null,
  'task': {
    'id': 1,
    'state': 'open',
    'target_on': '2026-12-29',
    'assignee': {'id': 1, 'name': 'Example owner'},
  },
  'entities_concerned': 1,
  ...over,
};

/// What a changed text gains once somebody has said what it is.
const readByNow = {
  'takes_effect_on': '2027-04-01',
  'reading_note': 'The rate goes up for goods.',
  'read_by': 'Example reader',
  'read_at': '2026-12-22T09:00:00+00:00',
};

/// Something that could follow from it.
Json step({String kind = 'review_rule', String state = 'proposed', Json over = const {}}) {
  final aboutTheText = kind == 'record_text';

  return {
    'id': aboutTheText ? 1 : 2,
    'kind': _word(_steps, kind),
    'state': _word(_decided, state),
    'from': both(
      'Worked out from which rules quote the text',
      'استُخرج من القواعد التي تستشهد بالنص',
      'derived',
    ),
    'confidence': null,
    'rule': aboutTheText
        ? null
        : {
            'id': 7,
            'key': 'vat.standard',
            'title': 'Standard rate of sales tax (example)',
            'title_ar': 'النسبة الأساسية لضريبة المبيعات (مثال)',
            'version_id': 70,
            'version_label': '2026.01',
            'status': 'active',
            'rate': '5',
          },
    'article': aboutTheText ? null : 'Article 2',
    'what': null,
    'proposed': null,
    'proposed_by': null,
    'decided_by': null,
    'decided_at': null,
    'decision_note': null,
    'drafted_version_id': null,
    'drafted': null,
    ...over,
  };
}

const passages = [
  {
    'kind': 'changed',
    'label': 'Article 2.',
    'before': 'Article 2. The rate is 5 percent.',
    'after': 'Article 2. The rate is 7 percent.',
    'parts': [
      {'do': 'same', 'words': 'Article 2. The rate is'},
      {'do': 'removed', 'words': '5'},
      {'do': 'added', 'words': '7'},
      {'do': 'same', 'words': 'percent.'},
    ],
  },
  {
    'kind': 'added',
    'label': 'Article 6.',
    'before': null,
    'after': 'Article 6. A late return costs 100 dinars.',
    'parts': <dynamic>[],
  },
];

/// `GET /legal/changes/{id}`. Nobody may decide on a change that nobody has read, or a second time.
Json wholeChange({
  String state = 'open',
  String kind = 'unclassified',
  bool compared = true,
  List<Json>? steps,
  Json? may,
  Json over = const {},
}) => {
  'data': {
    ...changeRow(state: state, kind: kind),
    'comparison': compared
        ? {
            'unit': 'articles',
            'passages': passages,
            'changed': 1,
            'added': 1,
            'removed': 0,
            'same': 3,
            'shortened': false,
          }
        : null,
    'before': copyOf(over: {'id': 2}),
    'after': copyOf(over: {'id': 3}),
    'suggestion': null,
    'recorded_version_id': null,
    'recommendations': steps ?? [step(kind: 'record_text'), step()],
    'looked_at_again': <dynamic>[],
    'may': may ?? {'read': state == 'open', 'decide': state == 'open' && over['read_at'] != null},
    ...over,
  },
  'meta': {
    'kinds': [
      for (final one in _all(_means))
        if (one['code'] != 'unclassified') one,
    ],
    'recommendations': _all(_steps),
    'verification_states': _all(_checked),
  },
};

/// `GET /legal/changes/{id}/impact`
Json impact([Json? figure]) => {
  'data': {
    'entities': [
      {
        'entity': {'id': 1, 'name': 'First Trading', 'name_ar': 'الأولى للتجارة'},
        'activities': <dynamic>[],
        'rule_version_ids': [70],
        'reasons': [
          both(
            'The entity is present where this law applies.',
            'للكيان وجود حيث يسري هذا القانون.',
            'in_the_jurisdiction',
          ),
        ],
      },
    ],
    'activities': <dynamic>[],
    'figure': figure,
  },
};
