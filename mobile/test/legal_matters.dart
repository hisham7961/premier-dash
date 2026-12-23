/// Risks and cases as the server sends them, for the tests that open their pages.
///
/// Every matter here is invented.
library;

import 'package:premier_dashboard/models/papers.dart';

import 'legal_screen.dart';

const risksPath = '/legal/entities/1/risks';
const casesPath = '/legal/entities/1/cases';

const seesMoney = ['legal.view', 'legal.view_financial_exposure', 'legal.view_sensitive_parties'];
const worksOnThem = [...seesMoney, 'legal.manage_obligations'];

/// What a rule would charge and nobody has imposed, unless [over] says otherwise.
Json penalty(String amount, {String basis = 'expected'}) => {
  'figure': basis == 'actual' ? money(amount) : estimate(amount),
  'amount': amount,
  'currency': 'KWD',
  'basis': basis,
  'is_band': false,
  'is_imposed': basis == 'actual',
};

Json riskRow([Json over = const {}]) => {
  'id': 1,
  'legal_entity_id': 1,
  'jurisdiction_id': 2,
  'jurisdiction': 'Kuwait',
  'jurisdiction_ar': 'الكويت',
  'title': 'Tax was paid short',
  'title_ar': 'سُدِّدت ضريبة 5% ناقصة',
  'description': 'The return and the ledger differ.',
  'description_ar': 'يختلف الإقرار عن الدفاتر بنسبة 12%.',
  'masked': false,
  'severity': 'high',
  'likelihood': 'likely',
  'confidence': null,
  'determination': 'established',
  'provenance': 'observed',
  'is_proposal': false,
  'is_settled': true,
  'penalty': penalty('736.000'),
  'financial_impact': null,
  'exposure_withheld': false,
  'detected_on': '2026-11-21',
  'statutory_deadline': '2027-01-15',
  'is_overdue': false,
  'remediation_state': 'open',
  'is_closed': false,
  'responsible': null,
  'responsible_user_id': null,
  'evidence_count': 0,
  ...over,
};

/// The breach every filter leaves in sight.
final criticalRow = riskRow({
  'id': 9,
  'title': 'The return went in late',
  'title_ar': 'قُدِّم 50% من الإقرارات متأخراً',
  'severity': 'critical',
  'likelihood': 'almost_certain',
  'determination': 'determined',
  'penalty': penalty('4500.000', basis: 'actual'),
  'statutory_deadline': '2026-12-10',
  'is_overdue': true,
});

Json register(List<Json> rows, [Json meta = const {}]) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'count': rows.length,
    'may_read_financial_exposure': true,
    'may_read_parties': true,
    'always_shown': <Json>[],
    'critical_elsewhere': <Json>[],
    'note': 'A register holds what somebody recorded.',
    'note_ar': 'يضم السجل ما سجّله أحد.',
    ...meta,
  },
};

/// What the open risks come to. The parts deliberately do not add up to the whole: a page that
/// summed them itself would print a third figure.
Json exposure([Json over = const {}]) => {
  'data': {
    'potential': {
      'state': 'range',
      'value': null,
      'low': '5856.000',
      'high': '7792.000',
      'currency': 'KWD',
      'decimals': 3,
      'basis': 'What approved rules would charge.',
      'basis_ar': 'ما تفرضه القواعد المعتمدة.',
    },
    'imposed': money('4500.000'),
    'counted': 16,
    'excluded': {
      'unverified': 1,
      'closed': 0,
      'no_amount': {'no_rate_rule_in_force': 2},
      'mutually_exclusive': <Json>[],
    },
    'by_jurisdiction': <Json>[],
    'caveat': 'No authority has imposed the first figure.',
    'caveat_ar': 'لم تفرض أي جهة الرقم الأول.',
    'may_read_financial_exposure': true,
    ...over,
  },
};

Json gridCell(String severity, String likelihood, int count, [Json over = const {}]) => {
  'severity': severity,
  'axis': likelihood,
  'count': count,
  'settled': 0,
  'overdue': 0,
  'proposed': 0,
  'filter': {
    'severity': severity,
    'likelihood': likelihood,
    'detected_from': '2000-01-01',
    'detected_to': '2026-12-22',
    'open': 1,
  },
  ...over,
};

Json grid([List<Json>? cells, Json over = const {}]) => {
  'data': {
    'against': 'likelihood',
    'severities': ['critical', 'high', 'medium', 'low'],
    'axis_values': [
      for (final one in const ['almost_certain', 'likely', 'possible', 'unlikely', 'rare'])
        {'key': one},
    ],
    'cells':
        cells ??
        [
          gridCell('critical', 'almost_certain', 1, {'overdue': 1}),
          gridCell('high', 'likely', 7),
        ],
    'counted': 8,
    'overdue': 1,
    'proposed': 0,
    'note': 'A blank cell means that nothing was recorded there.',
    'note_ar': 'الخانة الفارغة تعني أنه لم يُسجَّل فيها شيء.',
    ...over,
  },
};

final forecast = {
  'data': {
    'series': {'2026-08': '120.000', '2026-11': '360.000'},
    'currency': 'KWD',
    'currency_decimals': 3,
    'projection': {
      'available': true,
      'method': 'mean',
      'points': [
        {'bucket': '2026-12-01', 'value': '240.000', 'lower': '10.000', 'upper': '470.000'},
      ],
      'considered': [
        {
          'method': 'mean',
          'label': 'The average month',
          'label_ar': 'متوسط الشهر',
          'accuracy': {'mae': '35.000'},
        },
      ],
      'methodology': 'The average of the months on record.',
      'methodology_ar': 'متوسط الأشهر المسجَّلة.',
      'interval_basis': 'As wide as the months were apart.',
      'interval_basis_ar': 'بقدر تباعد الأشهر.',
    },
    'unavailable_reason': null,
    'exposure_withheld': false,
    'unpriceable': 0,
    'banded_buckets': <String>[],
    'rules': <Json>[],
    'caveat': 'Arithmetic over amounts already recorded.',
    'caveat_ar': 'حساب على مبالغ مسجَّلة.',
  },
};

/// Everything the register page asks for besides the register.
Map<String, Object> aroundRisks([Map<String, Object> over = const {}]) => {
  '/legal/entities/1/penalty-exposure': exposure(),
  '/legal/entities/1/risk-heatmap': grid(),
  '/legal/entities/1/penalty-forecast': forecast,
  ...over,
};

const notAskedToClose = {
  'state': 'not_asked',
  'approval_id': null,
  'payload_digest': null,
  'close_as': null,
  'note': null,
  'note_withheld': false,
  'evidence': null,
  'moved': null,
  'you_asked': false,
  'may_decide': false,
};

/// A risk nobody has tied to a rule.
const noRuleNamed = {
  'rule': null,
  'answer': null,
  'on': null,
  'on_because': null,
  'checked_at': null,
  'trace': null,
  'missing': <Json>[],
  'asks': <Json>[],
  'may_change': true,
};

/// A risk no authority has decided a fine for.
const noFine = {
  'standing': null,
  'waiting': null,
  'earlier': <Json>[],
  'left': null,
  'payments': <Json>[],
  'withheld': false,
  'may': {'record': false, 'pay': false, 'loosen': false, 'put_on_its_tax': false},
};

/// One risk with everything the page of one says about it.
Json oneRisk([Json over = const {}, Json closure = const {}]) => {
  'data': {
    ...riskRow(),
    'applicability': noRuleNamed,
    'citations': <Json>[],
    'remediation_plan': null,
    'closure_note': null,
    'required_closure_documents': <String>[],
    'evidence': <Json>[
      {
        'id': 1,
        'kind': 'calculation',
        'reference': 'EXAMPLE-1',
        'description': 'Line by line.',
        'provenance': 'observed',
        'recorded_at': '2026-12-22T16:52:48.000000Z',
        'recorded_by': 'Second reader',
        'content_digest': null,
        'document': null,
        'affects': <Json>[],
      },
    ],
    'tied_papers': <Json>[],
    'obligation': null,
    'fine': noFine,
    'corrective_actions': <Json>[],
    'cases': <Json>[],
    'may_move_to': ['in_hand', 'awaiting_review'],
    'may_promote_to': ['determined'],
    'closure': {...notAskedToClose, ...closure},
    ...over,
  },
  'meta': {'legal_entity_id': 1, 'may_read_financial_exposure': true, 'may_read_parties': true},
};

/// What the page of one risk asks for besides it: its history, what was worked out about it, and who
/// could be given the work.
Map<String, Object> aroundRisk(int id, [Map<String, Object> over = const {}]) => {
  '$risksPath/$id/history': {
    'data': [
      {
        'id': 1,
        'action': 'legal.risk_recorded',
        'actor': 'person',
        'actor_name': 'Second reader',
        'at': '2026-12-22T16:52:48.000000Z',
        'changes': {
          'determination': {'from': null, 'to': 'possible'},
        },
      },
    ],
  },
  '$risksPath/$id/penalty-estimates': {'data': <Json>[], 'meta': <String, Object?>{}},
  '/legal/tasks/people': {
    'data': [
      {'id': 5, 'name': 'Second reader'},
    ],
  },
  ...over,
};

Json caseRow([Json over = const {}]) => {
  'id': 3,
  'legal_entity_id': 1,
  'type': 'appeal',
  'forum': 'court',
  'posture': 'brought_by_us',
  'stage': 'lodged',
  'is_closed': false,
  'is_proposal': false,
  'title': 'Appeal against the refusal',
  'title_ar': 'استئناف رفض خصم 15%',
  'counterparty': 'Example Tax Authority',
  'masked': false,
  'jurisdiction_id': 2,
  'jurisdiction': 'Kuwait',
  'jurisdiction_ar': 'الكويت',
  'authority': null,
  'authority_ar': null,
  'forum_name': null,
  'reference': 'EXAMPLE-APP-8',
  'filed_on': '2026-12-17',
  'hearing_on': null,
  'decision_on': null,
  'action_deadline': '2027-01-03',
  'is_overdue': false,
  'contests_case_id': 2,
  'responsible': null,
  'responsible_user_id': null,
  'risk_count': 1,
  ...over,
};

Json caseFile(List<Json> rows, [Json meta = const {}]) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'count': rows.length,
    'open': 3,
    'overdue': 1,
    'no_deadline': 0,
    'proposals': 0,
    'may_read_financial_exposure': true,
    'may_read_parties': true,
    ...meta,
  },
};

/// A violation, the penalty it brought, the objection to it, and the appeal this case is.
final _wholeMatter = <Json>[
  {
    'step': 'case',
    'is_this': false,
    'id': 1,
    'type': 'violation',
    'stage': 'decided',
    'is_closed': true,
    'is_proposal': false,
    'title': 'Notice of the late return',
    'title_ar': 'إشعار الإقرار المتأخر',
    'masked': false,
    'decision_on': '2026-10-23',
  },
  {
    'step': 'penalty',
    // The same number as the violation: a case and a risk are numbered apart.
    'id': 1,
    'title': 'The return went in late',
    'title_ar': 'قُدِّم 50% من الإقرارات متأخراً',
    'masked': false,
    'severity': 'critical',
    'determination': 'determined',
    'is_contested': true,
    'penalty': {'figure': money('4500.000'), 'basis': 'actual'},
    'exposure_withheld': false,
  },
  {
    'step': 'case',
    'is_this': false,
    'id': 2,
    'type': 'objection',
    'stage': 'decided',
    'is_closed': true,
    'is_proposal': false,
    'title': 'Objection to the amount',
    'title_ar': 'اعتراض على غرامة 25%',
    'masked': false,
    'decision_on': '2026-12-04',
  },
  {...caseRow(), 'step': 'case', 'is_this': true},
];

Json oneCase([Json over = const {}]) => {
  'data': {
    ...caseRow(),
    'description': 'The objection was refused.',
    'description_ar': 'رُفض الاعتراض على 25%.',
    'decision_summary': null,
    'decision_summary_ar': null,
    'decision_document': null,
    'authority_id': null,
    'fines': <Json>[],
    'fine_on': <Json>[],
    'chain': {
      'contests': <Json>[],
      'contested_by': <Json>[],
      'risks': [
        {'link': 'contests_penalty', 'risk_id': 1, 'note': null, 'risk': null},
      ],
      'whole': _wholeMatter,
    },
    'may_move_to': ['under_review', 'awaiting_decision'],
    ...over,
  },
  'meta': {'legal_entity_id': 1, 'may_read_financial_exposure': true, 'may_read_parties': true},
};

Map<String, Object> aroundCase(int id) => {
  '$casesPath/$id/history': {'data': <Json>[]},
};
