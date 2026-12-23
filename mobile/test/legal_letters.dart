/// Letters to and from an authority, and what a page about them asks for, in the shapes the server
/// sends. Everything in them is invented. The web's are in `resources/js/testing/legalPapers.mjs`.
library;

import 'legal_papers.dart';

final _letterWords = {
  'data': {
    'directions': ['incoming', 'outgoing'],
    'classifications': ['information_request', 'penalty_notice', 'other'],
    'classification_labels': {
      'information_request': both('Information request', 'طلب معلومات'),
      'penalty_notice': both('Penalty notice', 'إشعار غرامة'),
      'other': both('Other', 'أخرى'),
    },
    'severities': ['critical', 'high', 'medium', 'low', 'none'],
    'severity_labels': {
      'critical': both('Critical', 'حرجة'),
      'high': both('High', 'عالية'),
      'medium': both('Medium', 'متوسطة'),
      'low': both('Low', 'منخفضة'),
      'none': both('None', 'لا شيء'),
    },
    'states': [
      ...['internal_draft', 'approved', 'sent', 'received'],
      ...['rejected', 'accepted', 'closed', 'withdrawn'],
    ],
    'state_labels': {
      'internal_draft': both('Internal draft', 'مسوّدة داخلية'),
      'approved': both('Approved', 'مُعتمدة'),
      'sent': both('Sent', 'مُرسلة'),
      'received': both('Received', 'مُستلمة'),
      'rejected': both('Rejected', 'مرفوضة'),
      'accepted': both('Accepted', 'مقبولة'),
      'closed': both('Closed', 'مغلقة'),
      'withdrawn': both('Withdrawn', 'مسحوبة'),
    },
    'external_states': ['sent', 'received', 'rejected', 'accepted'],
    'due_soon_days': 14,
  },
  'meta': {'transmission': 'blocked'},
};

/// Where a letter stands in time: `due('2027-01-09', 18)`, or `due(null, null, 'not_read')`.
Json due(String? on, int? days, [String? position, Json over = const {}]) => {
  'position': position ?? ((days ?? 0) < 0 ? 'overdue' : 'due'),
  'on': on,
  'zone': on == null ? null : 'Asia/Kuwait',
  'counted': null,
  'days_remaining': days == null ? uncounted : {'state': 'ok', 'value': '$days'},
  ...over,
};

/// A row of the inbox.
Json letterRow([Json over = const {}]) => {
  'id': 1,
  'legal_entity_id': 1,
  'company_id': null,
  'jurisdiction_id': 1,
  'authority_id': 2,
  'jurisdiction': place,
  'authority': authority,
  'direction': 'incoming',
  'classification': 'information_request',
  'subject': 'Audited statements',
  'subject_ar': 'القوائم المدققة',
  'authority_reference': 'EX/2026/0412',
  'masked': false,
  'received_on': '2026-12-19',
  'issued_on': '2026-12-16',
  'requested_action': 'Please provide the audited statements.',
  'requested_action_ar': null,
  'requested_action_places': [
    {'page': 2, 'line': 1},
  ],
  'requested_action_reviewed_at': '2026-12-20T09:00:00+00:00',
  'demand_actionable': true,
  'response_due_state': 'computed_from_receipt',
  'response_due_at': '2027-01-09T00:00:00+00:00',
  'response_due_zone': 'Asia/Kuwait',
  'response_due_places': [
    {'page': 2, 'line': 3},
  ],
  'response_due_reviewed_at': '2026-12-20T09:00:00+00:00',
  'deadline_actionable': true,
  'deadline': due('2027-01-09', 18, 'due', {
    'counted': {'days': 21, 'day_type': 'unstated', 'runs_from': 'receipt', 'from': '2026-12-19'},
  }),
  'answered': false,
  'stated_amount': null,
  'stated_amount_withheld': false,
  'severity': 'low',
  'severity_reason': 'Graded from the kind of letter.',
  'severity_reason_ar': 'قُدِّرت من نوع الرسالة.',
  'state': 'received',
  'legal_document_id': 12,
  'replies_to_id': null,
  ...over,
};

/// The inbox's answer. [next] is the letter to answer first.
Json letters(List<Json> rows, {Json summary = const {}, Json? next, Json meta = const {}}) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'total': rows.length,
    'per_page': 25,
    'current_page': 1,
    'last_page': 1,
    'withheld_count': 0,
    'not_searched_count': 0,
    'without_words_count': 0,
    'parties_visible': true,
    'transmission': 'blocked',
    'summary': {
      'total': rows.length,
      'unanswered': rows.length,
      'overdue': 0,
      'due_soon': 0,
      'deadline_not_settled': 0,
      'replies_in_preparation': 0,
      ...summary,
    },
    'next_to_answer': next == null
        ? null
        : {
            for (final name in const [
              ...['id', 'legal_entity_id', 'authority', 'subject', 'subject_ar'],
              ...['masked', 'deadline', 'severity'],
            ])
              name: next[name],
          },
    ...meta,
  },
};

Json mailboxes([List<Json> rows = const [], Json over = const {}]) => {
  'data': rows,
  'meta': {
    'connected': false,
    'blocked_by': 'not_connected:mailbox',
    'may_authorise': true,
    'note': 'No mail service is connected.',
    'note_ar': 'لا توجد خدمة بريد مرتبطة.',
    ...over,
  },
};

/// What every page about letters asks for besides its own.
final aroundLetters = <String, Object>{
  ...aroundPapers,
  '/legal/correspondence-vocabulary': _letterWords,
  '/legal/mailboxes': mailboxes(),
};

const greeting = {
  'kind': 'wording',
  'text': 'With reference to your letter.',
  'text_ar': 'بالإشارة إلى كتابكم.',
  'rests_on': <Json>[],
  'supported': null,
  'unsupported_because': <Json>[],
};

final statement = {
  'kind': 'statement',
  'text': 'Our licence is enclosed.',
  'text_ar': 'نرفق رخصتنا.',
  'supported': true,
  'unsupported_because': <Json>[],
  'rests_on': [
    {
      'kind': 'document',
      'document_id': 1,
      'version': 1,
      'sha256': 'ab' * 32,
      'page': 1,
      'line': 2,
      'quote': 'Licence No: EX-1234567',
      'title': 'Trade licence',
      'title_ar': 'الرخصة التجارية',
    },
  ],
};

/// One saved version of our answer, as the letter carries it.
Json answerDraft([Json over = const {}]) {
  final latest = {
    'version': 1,
    'method': 'written',
    'author': 'Example officer',
    'by_the_officer': false,
    'authored_at': '2026-12-21T09:00:00+00:00',
    'text_sha256': 'cd' * 32,
    'unsupported': 0,
    'gaps': 0,
    'masked': false,
    'paragraphs': [greeting, statement],
    ...over,
  };

  return {
    'versions': [
      {
        for (final name in const [
          'version',
          'method',
          'author',
          'by_the_officer',
          'authored_at',
          'unsupported',
          'gaps',
        ])
          name: latest[name],
      },
    ],
    ...latest,
  };
}

/// What somebody was asked to approve, as the letter carries it.
Json askedApproval([Json over = const {}]) => {
  'id': 19,
  'operation': 'legal.correspondence.send',
  'status': 'pending',
  'payload_digest': 'ef' * 32,
  'covers_this_letter': true,
  'requested_by': 'Example officer',
  'requested_at': '2026-12-21T10:00:00+00:00',
  'request_note': 'Checked against the licence.',
  'decided_by': null,
  'decided_at': null,
  'decision_note': null,
  'expires_at': null,
  'has_lapsed': false,
  'consumed_at': null,
  'may_decide': false,
  'needs_a_recent_password': true,
  ...over,
};

/// The same request as whoever decides it opens it, with the words it is about.
Json approvalRequest([Json over = const {}]) => {
  ...askedApproval({'may_decide': true}),
  'operation_label': 'Send a letter to an authority',
  'subject_type': r'App\Models\LegalCorrespondence',
  'subject_id': 2,
  'record': '/legal/correspondence/2?entity=1',
  'subject_version': 'text 1',
  'legal_entity_id': 1,
  'is_mine': false,
  'needs_a_stated_qualification': false,
  'needs_a_second_person': false,
  'payload_withheld_because': null,
  'events': [
    {
      'action': 'requested',
      'actor': 'Example officer',
      'note': null,
      'at': '2026-12-21T10:00:00+00:00',
    },
  ],
  'payload': {
    'correspondence_id': 2,
    'legal_entity_id': 1,
    'authority_id': 2,
    'authority_reference': 'EX/2026/0412',
    'replies_to_id': 1,
    'direction': 'outgoing',
    'classification': 'information_request',
    'subject': 'Reply: Audited statements',
    'subject_ar': 'رد: القوائم المدققة',
    'requested_action': null,
    'text': {
      'version': 1,
      'sha256': 'cd' * 32,
      'unsupported': 0,
      'paragraphs': [
        {'en': 'Our licence is enclosed.', 'ar': 'نرفق رخصتنا.', 'supported': true},
      ],
    },
    'attachments': [
      {'document_id': 1, 'version': 1, 'sha256': 'ab' * 32},
    ],
  },
  ...over,
};

/// A letter from an authority as its own page gets it.
Json letter([Json over = const {}]) {
  final row = letterRow(over);

  return {
    'data': {
      ...row,
      'requirements': <Json>[],
      'checklist': {
        'required': 0,
        'satisfied': 0,
        'missing': 0,
        'outstanding': 0,
        'complete': null,
      },
      'draft': null,
      'approval': null,
      'enclosures': <Json>[],
      'tasks': <Json>[],
      'evidence': <Json>[],
      'letters': [
        {
          for (final name in const [
            'id',
            'direction',
            'state',
            'subject',
            'subject_ar',
            'replies_to_id',
          ])
            name: row[name],
        },
      ],
      'timeline': [arrived],
      'next_deadline': null,
      'history': <Json>[],
      'available_transitions': ['rejected', 'accepted', 'closed'],
      'transmission': 'blocked',
      'paper': row['legal_document_id'] == null ? null : theirPaper(),
      ...over,
    },
  };
}

/// The first thing that happened to a letter from an authority.
const arrived = {
  'kind': 'moved',
  'correspondence_id': 1,
  'at': '2026-12-19T08:00:00+00:00',
  'by': 'Owner',
  'from': null,
  'to': 'received',
  'approval_id': null,
  'proof_kind': 'document',
  'proof_document_id': 12,
  'proof_received_on': null,
};

/// The paper a letter came on, and what was read off it. [over] changes the paper itself.
Json theirPaper([Json over = const {}]) => {
  'document': paperRow({
    'id': 12,
    'classification': 'government_correspondence',
    'title': 'Audited statements',
    'title_ar': 'القوائم المدققة',
    ...over,
  }),
  'reading': null,
  'demands': [
    readClause({
      'id': 9,
      'clause': 'demand',
      'quote': 'Please provide the audited statements.',
      'cited_page': 2,
      'cited_line': 1,
      'cited_section': null,
    }),
  ],
  'deadlines': [
    readValue({
      'id': 26,
      'key': 'document_period',
      'kind': 'response',
      'value': {'days': 21, 'day_type': 'unstated', 'runs_from': 'receipt'},
      'quote': 'Please reply within 21 days of receipt.',
      'cited_page': 2,
      'cited_line': 3,
    }),
  ],
  'amounts': const <Json>[],
};

/// Our answer to letter 1, as its own page gets it.
Json ourLetter([Json over = const {}]) => letter({
  'id': 2,
  'direction': 'outgoing',
  'subject': 'Reply: Audited statements',
  'subject_ar': 'رد: القوائم المدققة',
  'state': 'internal_draft',
  'replies_to_id': 1,
  'legal_document_id': null,
  'received_on': null,
  'issued_on': null,
  'severity': null,
  'severity_reason': null,
  'severity_reason_ar': null,
  'requested_action': null,
  'requested_action_places': <Json>[],
  'requested_action_reviewed_at': null,
  'response_due_state': 'unknown',
  'response_due_at': null,
  'response_due_reviewed_at': null,
  'deadline': due(null, null, 'not_ours'),
  'draft': answerDraft(),
  'letters': [
    {
      'id': 1,
      'direction': 'incoming',
      'state': 'received',
      'subject': 'Audited statements',
      'subject_ar': 'القوائم المدققة',
      'replies_to_id': null,
    },
    {
      'id': 2,
      'direction': 'outgoing',
      'state': over['state'] ?? 'internal_draft',
      'subject': 'Reply: Audited statements',
      'subject_ar': 'رد: القوائم المدققة',
      'replies_to_id': 1,
    },
  ],
  'timeline': <Json>[],
  'next_deadline': {'correspondence_id': 1, 'deadline': due('2027-01-09', 18)},
  'available_transitions': ['approved', 'withdrawn'],
  ...over,
});

/// One item that has to go with the answer.
Json requirement([Json over = const {}]) => {
  'id': 7,
  'title': 'Audited statements',
  'title_ar': 'القوائم المدققة',
  'is_required': true,
  'state': 'outstanding',
  'is_answered': false,
  'document': null,
  'note': null,
  'quote': null,
  'cited_page': null,
  'cited_line': null,
  'decided_by': null,
  'decided_at': null,
  ...over,
};

/// Work somebody was given because of a letter.
Json task([Json over = const {}]) => {
  'id': 3,
  'title': 'Ask the auditor',
  'detail': null,
  'masked': false,
  'state': 'open',
  'is_settled': false,
  'blocked_reason': null,
  'assigned_to': 5,
  'assignee_name': 'Example officer',
  'target_on': '2026-12-31',
  'statutory_due_on': null,
  'deadline_absence': null,
  'target_misses_the_deadline': false,
  'completed_at': null,
  'completion_note': null,
  'completion_document_id': null,
  ...over,
};
