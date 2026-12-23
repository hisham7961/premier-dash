/// Duties as the server answers about them, for the tests of the pages that show them.
///
/// Every law, rule and authority here is invented.
library;

Map<String, dynamic> both(String en, String ar, [String? code]) => {
  'code': ?code,
  'en': en,
  'ar': ar,
};

const _names = {
  'compliant': ('Compliant', 'ملتزم'),
  'at_risk': ('At risk', 'معرّض للمخالفة'),
  'non_compliant': ('Non-compliant', 'مخالف'),
  'unknown': ('Unknown', 'غير معروف'),
  'under_review': ('Under review', 'قيد المراجعة'),
  'pending': ('Pending', 'لم يُستوفَ بعد'),
  'not_applicable': ('Not applicable', 'لا ينطبق'),
};

/// A line of the status report.
Map<String, dynamic> dutyRow(int id, String status, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'title': both('Example return $id', 'إقرار المثال $id'),
  'topic': 'value_added_tax',
  'jurisdiction': {'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت'},
  'period_key': '2026-Q4',
  'due_on': '2027-01-30',
  'lifecycle_state': 'draft',
  'applicability': 'yes',
  'owner': null,
  'status': status,
  'label': both(_names[status]!.$1, _names[status]!.$2),
  'because': both('The reason of $id.', 'سبب الالتزام $id.', 'example'),
  'since': '2026-12-01T09:00:00+00:00',
  'worked_out_status': status,
  'override': null,
  'rests_on': null,
  'evidence_awaiting': 0,
  'missing': <dynamic>[],
  ...over,
};

/// Evidence as the report names it beside a duty.
Map<String, dynamic> resting([Map<String, dynamic> over = const {}]) => {
  'id': 5,
  'kind': 'filing_receipt',
  'shows': 'fulfilment',
  'provenance': 'observed',
  'occurred_on': '2026-10-14',
  'valid_until': null,
  'standing': both('Accepted, and still proves it.', 'مقبول، وما زال يُثبت الوفاء.', 'stands'),
  'freshness': {'age_days': 69, 'days_left': null, 'running_out': false},
  ...over,
};

Map<String, dynamic> confirmed(List<Map<String, dynamic>> items, {int? count}) => {
  'count': count ?? items.length,
  'listed': items.length,
  'items': items,
  'what_it_is': both('What is confirmed wrong.', 'ما ثبت أنه خطأ.'),
};

Map<String, dynamic> breach(int id, [Map<String, dynamic> over = const {}]) => {
  'kind': 'obligation',
  'id': id,
  'legal_entity': {
    'id': 1,
    'name': 'First Trading Company W.L.L.',
    'name_ar': 'شركة الأولى للتجارة ذ.م.م',
  },
  'jurisdiction': 'KW',
  'place': {'name': 'Kuwait', 'name_ar': 'الكويت'},
  'title': both('Example return $id', 'إقرار المثال $id'),
  'period_key': '2026-Q3',
  'due_on': '2026-10-30',
  'since': '2026-12-01T09:00:00+00:00',
  'because': both(
    'Accepted evidence shows that the duty was not met.',
    'دليل مقبول يُظهر أن الالتزام لم يُوفَّ به.',
    'accepted_evidence_shows_it_was_not_met',
  ),
  ...over,
};

Map<String, dynamic> missingPiece([Map<String, dynamic> over = const {}]) => {
  'stops': 'applicability',
  'input': 'staff',
  'fact_key': 'employee_count',
  'derived_key': null,
  'called': null,
  'why': both('Nobody has recorded it.', 'لم يسجّله أحد.', 'not_recorded'),
  'remediation': {
    ...both('Record it on the entity.', 'سجّله على الكيان.', 'record_the_fact'),
    'path': '/legal/entities/1/who',
  },
  ...over,
};

/// The answer about one entity. Its counts are of [rows].
Map<String, dynamic> statusReport(
  List<Map<String, dynamic>> rows, {
  List<Map<String, dynamic>> wrong = const [],
  Map<String, dynamic>? score,
  Map<String, int> counts = const {},
  List<Map<String, dynamic>> missing = const [],
  List<Map<String, dynamic>> uncovered = const [],
  Map<String, dynamic>? earlier,
  int? total,
}) {
  int of(String status) => rows.where((row) => row['status'] == status).length;

  return {
    'data': {
      'confirmed_critical': confirmed(wrong),
      'legal_entity': {'id': 1, 'name': 'First Trading Company W.L.L.', 'planned': false},
      'today': '2026-12-22',
      'timezone': {'zone': 'Asia/Kuwait', 'from': 'jurisdiction'},
      'counts': {
        'total': rows.length,
        'applicable': rows.length - of('not_applicable'),
        for (final status in _names.keys) status: of(status),
        ...counts,
      },
      'score':
          score ??
          {
            'state': 'ok',
            'value': '50.00',
            'meta': {
              'method': {
                'how_this_was_measured': both(
                  'Duties met, divided by those that apply.',
                  'الالتزامات المستوفاة مقسومة على المنطبقة.',
                ),
              },
            },
          },
      'topics': ['value_added_tax', 'employment'],
      'total': total ?? rows.length,
      'rows': rows,
      'missing': {'items': missing},
      'earlier': earlier,
      'uncovered': {
        'jurisdictions': uncovered,
        'subjects_uncovered': [for (final place in uncovered) ...place['topics'] as List].length,
        'note': both(
          'That does not mean nothing is owed.',
          'وهذا لا يعني أنه لا يترتب على الكيان شيء.',
        ),
      },
    },
    'meta': {
      'boundary': both('Where a risk ends and a breach begins.', 'أين ينتهي الخطر وتبدأ المخالفة.'),
      'steps': [both('How a duty is met.', 'كيف يُستوفى الالتزام.')],
      'limit': 200,
    },
  };
}

/// `GET /legal/status`: a line each.
Map<String, dynamic> everyEntity(List<(int, String, String, int, int, int)> rows) => {
  'data': {
    'confirmed_critical': confirmed(const []),
    'entities': [
      for (final (id, name, arabic, wrong, risky, unknown) in rows)
        {
          'id': id,
          'name': name,
          'name_ar': arabic,
          'planned': false,
          'confirmed': wrong,
          'counts': {'total': wrong + risky + unknown, 'at_risk': risky, 'unknown': unknown},
          'score': {'state': 'ok', 'value': '40.00'},
        },
    ],
  },
  'meta': <String, dynamic>{},
};

/// One duty with everything its page asks for.
Map<String, dynamic> dutyAnswer(
  String status, {
  Map<String, dynamic> over = const {},
  Map<String, dynamic> standing = const {},
  Map<String, dynamic>? trust,
}) => {
  'data': {
    'id': 12,
    'legal_entity_id': 1,
    'legal_entity': 'First Trading Company W.L.L.',
    'legal_entity_ar': 'شركة الأولى للتجارة ذ.م.م',
    'jurisdiction_name': 'Kuwait',
    'jurisdiction_name_ar': 'الكويت',
    'title': both('Example return', 'إقرار المثال'),
    'period_key': '2026-Q3',
    'origin': 'derived',
    'applicability': 'yes',
    'lifecycle_state': 'in_progress',
    'status': {
      'status': status,
      'label': both(_names[status]!.$1, _names[status]!.$2),
      'because': both('Why it stands so.', 'لماذا هو كذلك.', 'example'),
      'since': '2026-12-01T09:00:00+00:00',
      'worked_out_status': status,
      'worked_out_because': both('Why it stands so.', 'لماذا هو كذلك.', 'example'),
      'override': null,
      'rule_approval_state': both('Approved, and in force.', 'معتمدة ونافذة.', 'in_force'),
      ...standing,
    },
    'due_on': '2026-12-28',
    'due_from': {
      'anchor': both('The end of the period', 'نهاية الفترة', 'period_end'),
      'on': '2026-09-30',
    },
    'due_by_rule': {'title': 'Example date rule', 'title_ar': 'قاعدة موعد المثال'},
    'due_by_version': {'id': 81, 'version_label': '2026.2'},
    'due_day': {
      'day': {...both('Working day', 'يوم عمل', 'working'), 'holiday': null},
      'moved_from': null,
      'says': null,
    },
    'is_overdue': false,
    'owner': null,
    'missing': <dynamic>[],
    'evidence': <dynamic>[],
    'overrides': <dynamic>[],
    'escalations': <dynamic>[],
    'assignees': <dynamic>[],
    'next_steps': ['submitted'],
    'exceptions': <dynamic>[],
    'applies_because': both('The rule names everybody.', 'القاعدة تنطبق على الجميع.', 'everybody'),
    'contributions': [
      {
        'id': 1,
        'rule': {'key': 'example', 'title': 'Example rule', 'title_ar': 'قاعدة المثال'},
        'rule_version': {'version_label': '2026.1'},
        'sources': [
          {
            'article_note': 'Article 7',
            'source_version': {
              'source': {'name': 'Example law', 'name_ar': 'قانون المثال'},
            },
          },
        ],
        'applies_because': both('The rule names everybody.', 'القاعدة تنطبق على الجميع.'),
      },
    ],
    'closure_reason': null,
    ...over,
  },
  'meta': {
    'today': '2026-12-22',
    'evidence_kinds': ['filing_receipt', 'document', 'source_version'],
    'evidence_provenances': ['observed', 'asserted', 'ai_extracted'],
    'evidence_shows': ['fulfilment', 'failure'],
    'override_may_say': ['pending', 'at_risk', 'non_compliant', 'under_review'],
    'boundary': both('Where a risk ends.', 'أين ينتهي الخطر.'),
    'rule_trust':
        trust ??
        {
          'verification': both(
            'Compared with the official text.',
            'قورن بالنص الرسمي.',
            'verified',
          ),
          'is_stale': false,
          'has_undecided_change': false,
        },
  },
};

Map<String, dynamic> evidence(int id, String state, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'kind': 'filing_receipt',
  'shows': 'fulfilment',
  'provenance': 'observed',
  'occurred_on': '2026-10-14',
  'valid_until': null,
  'standing': switch (state) {
    'awaiting' => both('Waiting for a decision.', 'بانتظار قرار.', 'awaiting_a_decision'),
    'accepted' => both('Accepted, and still proves it.', 'مقبول، وما زال يُثبت الوفاء.', 'stands'),
    _ => both('Refused.', 'مرفوض.', 'refused'),
  },
  'freshness': {'age_days': 69, 'days_left': null, 'running_out': false},
  'review_state': state,
  'reviewed_by': state == 'awaiting' ? null : 'Fixture Reviewer',
  'reviewed_at': state == 'awaiting' ? null : '2026-10-16T09:00:00+00:00',
  'accepted_by_its_recorder': false,
  'reference': 'EX-RECEIPT-$id',
  'description': null,
  'recorded_at': '2026-10-15T09:00:00+00:00',
  'recorded_by': 'Fixture Clerk',
  'legal_hold': false,
  'legal_hold_reason': null,
  ...over,
};
