/// What the pages about the guardrails are answered with in a test: one entity, one policy that
/// holds files, one record it is about. Every name is made up. The web's are in
/// `resources/js/testing/guardrails.mjs`.
library;

import 'dart:math';

import 'legal_papers.dart';

/// `GET /legal/guardrail-vocabulary`, with the words a page reads and no others.
final vocabulary = {
  'data': {
    'words': {
      'posture': {
        'observe': both('Watches', 'تتابع'),
        'warn': both('Warns', 'تنبّه'),
        'hold': both('Asks for a person', 'تطلب موافقة شخص'),
        'block': both('Refuses', 'ترفض'),
      },
      'effect': {
        'proceeded': both('Went ahead', 'مضت'),
        'warned': both('Went ahead with a warning', 'مضت مع تنبيه'),
        'released': both('Released', 'أُذن بها'),
        'held': both('Held', 'معلَّقة'),
        'blocked': both('Refused', 'رُفضت'),
      },
      'would': {
        'proceeded': both('Would go ahead', 'ستمضي'),
        'warned': both('Would go ahead with a warning', 'ستمضي مع تنبيه'),
        'held': both('Would wait for a person', 'ستنتظر موافقة شخص'),
        'blocked': both('Would be refused', 'ستُرفض'),
      },
      'finding': {
        'violation': both('An established breach', 'مخالفة ثابتة'),
        'evidence_missing': both('No proof on record', 'لا إثبات في السجلات'),
        'proposed': both('Only suggested', 'مقترح فقط'),
        'none': both('Nothing', 'لا شيء'),
      },
      'what_to_do': {
        'violation': both(
          'Put right what it names and close it with proof.',
          'صحّح ما تذكره، ثم أغلقها بما يثبت ذلك.',
        ),
      },
      'trigger': {
        'on_finding': both('When something is on record', 'عند وجود شيء في السجلات'),
        'every_time': both('Every time', 'في كل مرة'),
      },
      'behaviour': {
        'proceed': both('Let it go ahead, and say so', 'تمضي العملية مع التنبيه'),
        'hold': both('Ask for a person', 'تُطلب موافقة شخص'),
        'block': both('Refuse', 'تُرفض'),
      },
      'situation': {
        'missing_evidence': both(
          'When nothing on record shows a duty was met',
          'إذا لم يكن في السجلات ما يثبت أداء واجب',
        ),
        'stale_rule': both(
          'When the rule can no longer be relied on',
          'إذا لم تعد القاعدة صالحة للاعتماد عليها',
        ),
        'integration_unavailable': both(
          'When the accounts stop arriving',
          'إذا توقّف وصول الحسابات',
        ),
        'outage': both('When the registers cannot be read', 'إذا تعذّرت قراءة السجلات'),
      },
      'violation_type': {'incomplete_records': both('Incomplete records', 'سجلات ناقصة')},
      'severity': {'high': both('High', 'عالية')},
      'severity_threshold': {'high': both('High or worse', 'العالية فما فوق')},
      'scope_kind': {
        'global': both('The whole group', 'المجموعة كلها'),
        'legal_entity': both('A legal entity', 'كيان قانوني'),
      },
      'dimension': {
        'scope': both('Whose operation', 'لمن العملية'),
        'severity': both('How severe', 'شدتها'),
        'operation': both('Which operation', 'أي عملية'),
      },
      'dimension_state': {'not_asked': both('Any', 'أياً كان')},
      'because': {
        'the_closest_of_several': both(
          'It is the closest of the policies that cover this.',
          'هي الأقرب بين السياسات التي تشملها.',
        ),
      },
      'closer_by': {'scope': both('is closer to this entity', 'أقرب إلى هذا الكيان')},
      'release_kind': {
        'override': both('Override', 'إذن مؤقت'),
        'correction': both('Correction', 'تصحيح'),
        'emergency': both('Emergency release', 'إذن طارئ'),
      },
      'made_by': {'person': both('A person', 'شخص'), 'schedule': both('A schedule', 'جدولة')},
      'policy_state': {
        'in_force': both('In force', 'سارية'),
        'waiting_for_approval': both('Waiting for approval', 'بانتظار الموافقة'),
        'ended': both('Ended', 'انتهت'),
        'cannot_run': both('Not applied', 'لا تُطبَّق'),
      },
      'source': {'risk': both('Risk register', 'سجل المخاطر')},
      'missing': {
        'proof_the_duty_was_met': both('Proof that the duty was met', 'ما يثبت أداء الواجب'),
      },
    },
    'operations': [
      {'key': 'export.produce', ...both('Producing a file from a report', 'إخراج ملف من تقرير')},
      {
        'key': 'closing.advance',
        ...both('Moving a closing period forward', 'نقل فترة إقفال إلى المرحلة التالية'),
      },
    ],
    'behaviours_allowed': {
      for (final (mode, most) in const [('advisory', 1), ('approval', 2), ('enforcement', 3)])
        mode: {
          for (final (situation, some) in const [
            ('missing_evidence', 2),
            ('stale_rule', 3),
            ('integration_unavailable', 3),
            ('outage', 3),
          ])
            situation: const ['proceed', 'hold', 'block'].take(min(most, some)).toList(),
        },
    },
    'longest_release_hours': {'override': 168, 'correction': 720, 'emergency': 24},
  },
  'meta': {
    'sentences': {
      'without_a_policy': both(
        'Where no policy is written the platform only advises.',
        'حيث لا توجد سياسة مكتوبة تكتفي المنصة بالتنبيه.',
      ),
      'reaches_only_this_platform': both(
        'Guardrails act on this platform’s own operations.',
        'تعمل الضوابط على عمليات هذه المنصة وحدها.',
      ),
      'overrides_end': both('A release has a reason and an end.', 'لكل إذن سبب ونهاية.'),
      'policy_waits': both('Nothing has changed yet.', 'لم يتغيّر شيء بعد.'),
      'enforcement_waits': both(
        'Turning a refusal on waits for a qualified second person.',
        'تفعيل الرفض ينتظر شخصاً ثانياً مؤهلاً.',
      ),
      'dry_run_changes_nothing': both('Nothing was decided.', 'لم يُتَّخذ قرار.'),
      'dry_run_reads_today': both(
        'Past operations are measured against today’s records.',
        'تُقاس العمليات السابقة بسجلات اليوم.',
      ),
      'dry_run_ignores_arrivals': both(
        'Arrivals are not replayed.',
        'لا يُعاد تمثيل وصول الحسابات.',
      ),
      'dry_run_counts_the_assistant': both(
        'The assistant is counted and not listed.',
        'عمليات المساعد تُحصى ولا تُعرض.',
      ),
      'company_without_a_person': both(
        'A company matched to no legal entity is watched only.',
        'الشركة التي لا يقابلها كيان قانوني تبقى تحت المتابعة.',
      ),
    },
  },
};

const entity = {
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
};
const otherEntity = {
  'id': 2,
  'name': 'Second Trading Company W.L.L.',
  'name_ar': 'شركة الثانية للتجارة ذ.م.م',
};
const company = {'id': 1, 'name': 'First Trading', 'name_ar': 'الأولى للتجارة'};

const rule = 'records.example 2026.01.13';
const holdsFiles = {
  'id': 2,
  'version_id': 3,
  'version_number': 2,
  'title': 'Files wait',
  'title_ar': 'الملفات تنتظر',
  'posture': 'hold',
  'scope_kind': 'legal_entity',
};

/// One record a policy read.
Json readRecord([Json over = const {}]) => {
  'kind': 'violation',
  'source': 'risk',
  'id': 7,
  'violation_type': 'incomplete_records',
  'severity': 'high',
  'rule_version_label': rule,
  'missing': <String>[],
  'since': '2026-11-26',
  'jurisdiction': place,
  'counted_as': 'violation',
  'posture': 'hold',
  'policy_id': 2,
  ...over,
};

/// What one operation meets, as the standing, a decision and a trial all give it.
Json meets([Json over = const {}]) => {
  'entity': entity,
  'companies': [company],
  'companies_not_named': 0,
  'effect': 'held',
  'finding': 'violation',
  'posture': 'hold',
  'detail': null,
  'policy': holdsFiles,
  'because': 'the_closest_of_several',
  'dimensions': [
    {'key': 'scope', 'state': 'matched', 'wanted': null, 'had': null},
    {
      'key': 'severity',
      'state': 'matched',
      'wanted': both('High or worse', 'العالية فما فوق'),
      'had': both('High', 'عالية'),
    },
    {
      'key': 'operation',
      'state': 'not_asked',
      'wanted': null,
      'had': both('Producing a file from a report', 'إخراج ملف من تقرير'),
    },
  ],
  'overruled': [
    {
      'policy_id': 1,
      'version_number': 1,
      'title': 'Say so',
      'title_ar': 'التنبيه',
      'scope_kind': 'global',
      'posture': 'warn',
      'firmer': false,
      'because': 'scope',
    },
  ],
  'softens_a_firmer_policy': false,
  'rule_version': rule,
  'governing_record': null,
  'considered': [readRecord()],
  'considered_total': 1,
  'could_not_be_run': <Json>[],
  ...over,
};

/// What an operation meets where no policy covers it.
final uncovered = meets({
  'effect': 'proceeded',
  'finding': 'none',
  'posture': 'observe',
  'policy': null,
  'because': 'no_policy_covers_this',
  'dimensions': <Json>[],
  'overruled': <Json>[],
  'considered': <Json>[],
  'considered_total': 0,
  'rule_version': null,
});

Json counts([Json over = const {}]) => {
  'proceeded': 0,
  'warned': 0,
  'released': 0,
  'held': 0,
  'blocked': 0,
  ...over,
};

/// `GET /legal/entities/1/guardrails`: files wait, and nothing covers a closing.
Json standing([Json over = const {}]) => {
  'data': {
    'entity': entity,
    'waiting': 1,
    'policies_not_applied': <Json>[],
    'operations': [
      {
        'operation': 'export.produce',
        'answers': [meets()],
        'decided': counts({'held': 5, 'released': 2}),
      },
      {
        'operation': 'closing.advance',
        'answers': [uncovered],
        'decided': counts(),
      },
    ],
    ...over,
  },
  'meta': {'as_of': '2026-12-22T09:00:00Z', 'days': 30},
};

/// The same where nobody has written a policy yet.
Json nothingCovered() => standing({
  'waiting': 0,
  'operations': [
    for (final operation in ['export.produce', 'closing.advance'])
      {
        'operation': operation,
        'answers': [uncovered],
        'decided': counts(),
      },
  ],
});

/// One operation a policy stopped, as a row of what was decided.
Json decision([Json over = const {}]) => {
  'id': 3,
  'decided_at': '2026-12-18T11:38:37Z',
  'operation': 'export.produce',
  'subject': 'report:invoices',
  'summary': {'from': '2026-11-01', 'to': '2026-11-30', 'format': 'xlsx', 'report': 'invoices'},
  'what': both('Invoice register', 'سجل الفواتير'),
  'made_by': 'person',
  'actor': {'id': 6, 'name': 'Example clerk'},
  'effect': 'held',
  'finding': 'violation',
  'posture': 'hold',
  'reason_en':
      'The policy “\u2068Files wait\u2069” holds this while an established breach of '
      '\u2068$rule\u2069 is on record.',
  'reason_ar':
      'تعلّق سياسة «\u2068الملفات تنتظر\u2069» هذه العملية ما دامت مخالفة ثابتة للقاعدة '
      '\u2068$rule\u2069 في السجلات.',
  'policy': holdsFiles,
  'rule_version': rule,
  'entity': entity,
  'companies': [company],
  'companies_not_named': 0,
  'releases': <Json>[],
  ...over,
};

/// The same while it waits, and what this reader may answer to it.
Json waiting([Json over = const {}, Json may = const {}]) => decision({
  'asked': {'approval_id': 31, 'seen_digest': 'digest-31', 'asked_at': '2026-12-18T11:38:37Z'},
  'may': {
    'release': true,
    'override': true,
    'correct': true,
    'emergency': false,
    'own': false,
    ...may,
  },
  'escalates_at': null,
  'escalated': false,
  ...over,
});

/// The same on its own page: how it was reached, and what people did about it.
Json opened([Json over = const {}, Json may = const {}]) => {
  'data': waiting({
    'trace': meets(),
    'approvals': [
      {
        'id': 31,
        'status': 'pending',
        'asked_at': '2026-12-18T11:38:37Z',
        'decided_at': null,
        'decided_by': null,
      },
    ],
    ...over,
  }, may),
};

/// What a person gave to let an operation go ahead.
Json release([Json over = const {}]) => {
  'id': 8,
  'kind': 'override',
  'reason': 'The auditor is waiting for this file.',
  'basis': null,
  'granted_by': {'id': 1, 'name': 'Example owner'},
  'granted_to': {'id': 6, 'name': 'Example clerk'},
  'granted_at': '2026-12-22T08:00:00Z',
  'expires_at': '2026-12-23T08:00:00Z',
  'revoked_at': null,
  'revoked_by': null,
  'revoked_reason': null,
  'standing': true,
  ...over,
};

Json holds([List<Json>? rows, Json meta = const {}]) => {
  'data': rows ?? [waiting()],
  'meta': {
    'as_of': '2026-12-22T09:00:00Z',
    'may_decide': true,
    'companies_without_an_entity': <Json>[],
    ...meta,
  },
};

Json decisions([List<Json>? rows, Json meta = const {}]) => {
  'data': rows ?? [decision()],
  'meta': {'total': rows?.length ?? 1, 'page': 1, 'per_page': 25, 'last_page': 1, ...meta},
};

/// One version of a policy: the words, who proposed them, and where they stand.
Json version([Json over = const {}]) => {
  'id': 3,
  'version_number': 2,
  'mode': 'approval',
  'advice': 'observe',
  'posture': 'hold',
  'trigger': 'on_finding',
  'title': 'Files wait',
  'title_ar': 'الملفات تنتظر',
  'rationale': 'Somebody should look first.',
  'on_outage': 'hold',
  'on_stale_rule': 'proceed',
  'on_integration_unavailable': 'proceed',
  'on_missing_evidence': 'proceed',
  'escalate_after_hours': 8,
  'ends_policy': false,
  'state': 'live',
  'restores_version': null,
  'proposed_by': {'id': 9, 'name': 'Example officer'},
  'proposed_at': '2026-12-08T15:00:00Z',
  'in_force_from': '2026-12-08T17:00:00Z',
  'in_force_until': null,
  'put_in_force_by': {'id': 1, 'name': 'Example owner'},
  'approval': {
    'id': 24,
    'status': 'approved',
    'decided_by': {'id': 1, 'name': 'Example owner'},
    'decided_at': '2026-12-08T16:00:00Z',
    'needs': {'second_person': true, 'qualification': false},
  },
  ...over,
};

Json proposal([Json over = const {}]) => version({
  'id': 5,
  'version_number': 3,
  'state': 'proposed',
  'in_force_from': null,
  'put_in_force_by': null,
  'approval': {
    'id': 25,
    'status': 'pending',
    'decided_by': null,
    'decided_at': null,
    'needs': {'second_person': true, 'qualification': false},
  },
  ...over,
});

/// `GET /legal/guardrails/policies/2`, or a row of the list of them.
Json policy([Json over = const {}, Json about = const {}]) {
  final live = over.containsKey('in_force') ? over['in_force'] : version();

  return {
    'id': 2,
    'about': {
      'scope_kind': 'legal_entity',
      'company': null,
      'entity': entity,
      'operation': 'export.produce',
      'jurisdiction': null,
      'violation_type': null,
      'severity': 'high',
      'activity': null,
      'activity_code': null,
      'rule_version': null,
      ...about,
    },
    'state': 'in_force',
    'in_force': live,
    'proposed': null,
    'cannot_run_because': null,
    'versions': [?over['proposed'], ?live],
    ...over,
  };
}

const _mayAll = {
  'as_of': '2026-12-22T09:00:00Z',
  'may_write': true,
  'may_agree_to_refusals': true,
  'is_owner': true,
};
Json policyAnswer(Json policy, [Json meta = const {}]) => {
  'data': policy,
  'meta': {..._mayAll, ...meta},
};
Json policies([List<Json>? rows, Json meta = const {}]) => {
  'data': rows ?? [policy()],
  'meta': {..._mayAll, ...meta},
};

/// `GET /legal/guardrails/policy-form`: what a new policy can be about. One of its two rules may not
/// refuse anything.
Json policyForm() => {
  'data': {
    'group': true,
    'companies': [company],
    'entities': [entity],
    'places': [place],
    'activities': <Json>[],
    'rule_versions': [
      {
        'id': 13,
        'label': rule,
        'title': 'Keep the books',
        'title_ar': 'الاحتفاظ بالدفاتر',
        'may_refuse': true,
        'why_not': <Json>[],
      },
      {
        'id': 14,
        'label': 'draft.example 2026.01.14',
        'title': 'Not reviewed yet',
        'title_ar': 'لم تُراجع بعد',
        'may_refuse': false,
        'why_not': [both('The rule is not in force.', 'القاعدة غير سارية.')],
      },
    ],
  },
};

/// `GET /legal/approvals/25`: what the reader has to have seen, and what they may do about it.
Json request([Json over = const {}]) => {
  'data': {
    'id': 25,
    'payload_digest': 'digest-25',
    'may_decide': true,
    'is_mine': false,
    'needs_a_second_person': true,
    'needs_a_stated_qualification': false,
    'needs_a_recent_password': true,
    ...over,
  },
  'meta': <String, dynamic>{},
};

/// What trying a policy on the past answers.
Json trial([Json past = const {}, List<Json>? now]) => {
  'data': {
    'now':
        now ??
        [
          {'operation': 'export.produce', ...meets()},
        ],
    'past': {
      'from': '2026-09-23',
      'to': '2026-12-22',
      'days': 90,
      'looked_at': 12,
      'left_out': 0,
      'different': 2,
      'not_listed': 0,
      'by_operation': [
        {
          'operation': 'export.produce',
          'looked_at': 12,
          'now': counts({'proceeded': 12}),
          'tried': counts({'proceeded': 10, 'held': 2}),
        },
      ],
      'answers': [
        {
          'at': '2026-12-10T09:00:00Z',
          'operation': 'export.produce',
          'summary': <String, dynamic>{},
          'what': both('Invoice register', 'سجل الفواتير'),
          'before': 'proceeded',
          ...meets(),
        },
      ],
      ...past,
    },
  },
  'meta': {'as_of': '2026-12-22T09:00:00Z'},
};

/// What the guardrails page asks for, whatever else is on it.
Map<String, Object> guardrailsAnswers([Map<String, Object> over = const {}]) => {
  '/legal/guardrail-vocabulary': vocabulary,
  '/legal/entities/1/guardrails': standing(),
  '/legal/guardrails/holds': holds(),
  '/legal/guardrails/policies': policies(),
  '/legal/guardrails/decisions': decisions(),
  ...over,
};
