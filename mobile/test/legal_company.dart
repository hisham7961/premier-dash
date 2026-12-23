/// A company's record in the shapes the server sends, for the tests of the pages that show it.
/// Every name, number and document in it is invented.
library;

import 'package:flutter/widgets.dart' show Brightness, Size;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show DatePickerDialog, TextField;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

typedef Json = Map<String, dynamic>;

/// What the server puts where a value is withheld.
const mask = '\u2022\u2022\u2022';

const writer = [
  'legal.view',
  'legal.manage_entities',
  'tax.view_registrations',
  'tax.manage_registrations',
];

/// Keeps the company's file, and its standing with a tax authority as well.
const taxWriter = [...writer, 'tax.manage_registrations'];

Json called(String english, [String? arabic]) => {'name': english, 'name_ar': arabic};

Json said(String english, [String? arabic]) => {'text': english, 'text_ar': arabic ?? english};

const _kuwait = {'id': 2, 'code': 'KW', 'level': 'country', 'name': 'Kuwait', 'name_ar': 'الكويت'};

Json linkOf([Json over = const {}]) => {
  'id': 5,
  'company_id': 11,
  'company_name': 'First Trading',
  'odoo_connection_id': 3,
  'connection_name': 'Example connection',
  'link_state': 'verified',
  'verified_at': '2026-02-01T00:00:00Z',
  'unlinked_at': null,
  'reason': null,
  ...over,
};

/// The row of `GET /legal/entities` a page opens on.
Json companyOf([Json over = const {}]) => {
  'source': 'odoo_linked',
  'jurisdiction': _kuwait,
  'entity_form': 'W.L.L.',
  'registration_number': 'EXAMPLE-1',
  'tax_identification_number': null,
  'formation_date': '2020-03-01',
  'dissolution_date': null,
  'tax_residency_country': null,
  'company_links': [linkOf()],
  ...over,
};

// ─── The twin ───

Json sectionOf(String key, String name, String state, [Json over = const {}]) => {
  'key': key,
  ...called(name),
  'state': state,
  'on_record': 0,
  'to_check': 0,
  'not_recorded': 0,
  'withheld': 0,
  'falls_short': 0,
  'findings': const <Json>[],
  ...over,
};

Json findingOf(String name, String why, [Json over = const {}]) => {
  'state': 'unknown',
  'because': 'nothing_recorded',
  ...called(name),
  ...said(why),
  ...over,
};

/// What `/legal/entities/1/footprint` answers for a company no Odoo company was confirmed for.
Json footprintOf() => const {
  'from': '2025-12-23',
  'to': '2026-12-22',
  'books': {'linked': 0, 'to_confirm': 0, 'out_of_reach': 0},
  'sides': [
    {
      'about': 'customer_country',
      'name': 'Countries of its customers',
      'name_ar': 'دول عملائها',
      'observed': {
        'state': 'unknown',
        'metrics': ['invoice_count', 'customer_count'],
        'rows': <Json>[],
        'companies': <Json>[],
      },
      'seen_and_not_stated': null,
      'stated_and_not_seen': null,
    },
  ],
};

Json twinOf([Json over = const {}]) => {
  'as_of': '2026-12-22',
  'position': {
    'figures': const <Json>[],
    'tax': null,
    'companies_counted': 0,
    'companies_to_confirm': 0,
    'own_books': const {'state': 'none', 'currencies': <Json>[]},
  },
  'obligations': const {
    'on_record': 0,
    'counts': <String, int>{},
    'next_due_on': null,
    'places_without_rules': <Json>[],
    'unanswered': 0,
  },
  'evidence': const {'recorded': 4, 'with_a_paper': 1, 'checked': 2, 'proposed_by_a_model': 0},
  'records': const <String, List<Json>>{},
  'sections': const <Json>[],
  ...over,
  'record': {
    'on_record': 0,
    'to_check': 0,
    'not_recorded': 0,
    'withheld': 0,
    'falls_short': 0,
    ...?over['record'] as Json?,
  },
};

// ─── What a form is made of ───

Json fieldOf(String key, String name, String type, [Json over = const {}]) => {
  'key': key,
  ...called(name),
  'type': type,
  'required': false,
  'choices': const <Json>[],
  ...over,
};

Json kindOf(String key, String name, String section, List<Json> fields, [Json over = const {}]) => {
  'key': key,
  ...called(name),
  'section': section,
  'evidence': 'paper',
  'sensitive': false,
  'one_state': false,
  'fields': fields,
  ...over,
};

final shareholder = kindOf(
  'shareholder',
  'Shareholders',
  'ownership',
  [
    fieldOf('name', 'Name', 'text', {'required': true}),
    fieldOf('percentage', 'Percentage', 'percentage', {'required': true}),
    fieldOf('is_entity', 'It is a company', 'yes_no'),
    fieldOf('holder_entity_id', 'Company on this platform', 'entity'),
    fieldOf('rule_version_id', 'Rule', 'rule_version'),
  ],
  {'sensitive': true},
);

final licence = kindOf('licence', 'Licences', 'licences', [
  fieldOf('label', 'Name', 'text', {'required': true}),
  fieldOf('number', 'Number', 'text'),
  fieldOf('expires_on', 'Runs out on', 'date'),
]);

final market = kindOf('market', 'Markets it sells in', 'activities', [
  fieldOf('country', 'Country', 'country', {'required': true}),
  fieldOf('since', 'Since', 'date'),
]);

final activity = kindOf('actual_activity', 'What it actually does', 'activities', [
  fieldOf('label', 'Name', 'text', {'required': true}),
  fieldOf('code', 'Code', 'text'),
]);

/// What `/legal/fact-keys` answers.
Json catalogueOf([List<Json> kinds = const []]) => {
  'data': kinds,
  'meta': {
    'establishment_kinds': [
      {'key': 'office', ...called('Office', 'مكتب')},
      {'key': 'warehouse', ...called('Warehouse', 'مستودع')},
    ],
    'registration_kinds': [
      {'key': 'trade_licence', ...called('Commercial licence', 'رخصة تجارية'), 'is_tax': false},
      {'key': 'vat', ...called('Value added tax', 'ضريبة القيمة المضافة'), 'is_tax': true},
      {
        'key': 'chamber_of_commerce',
        ...called('Chamber of commerce', 'غرفة التجارة'),
        'is_tax': false,
      },
    ],
    'registration_statuses': [
      {'key': 'active', ...called('Active', 'سارٍ')},
      {'key': 'deregistered', ...called('Deregistered', 'مشطوب')},
    ],
    'decided_by': {
      'establishment': ['expansion'],
      'registration': <String>[],
      'particulars': ['amendment'],
    },
  },
};

// ─── Records ───

Json factOf(String key, Json value, [Json over = const {}]) => {
  'id': 90,
  'fact_key': key,
  'masked': false,
  'source_note_masked': false,
  'value': value,
  'names': const <dynamic>[],
  'state': 'in_force',
  'expiry': null,
  'provenance': 'asserted',
  'effective_from': '2024-01-01',
  'effective_to': null,
  'recorded_at': '2026-11-30T09:00:00Z',
  'recorded_by': 'First Clerk',
  'verified_at': null,
  'verified_by': null,
  'source_note': null,
  'evidence': null,
  'withdrawn_at': null,
  'closing_note': null,
  'closing_note_masked': false,
  ...over,
};

Json holding(String name, String share, [Json over = const {}]) =>
    factOf('shareholder', {'name': name, 'percentage': share}, over);

Json placeOf([Json over = const {}]) => {
  'id': 31,
  'kind': 'office',
  'kind_name': called('Office', 'مكتب'),
  ...called('Head office', 'المركز الرئيسي'),
  'jurisdiction_id': 2,
  'jurisdiction': _kuwait,
  'country_code': 'KW',
  'licence_number': null,
  'address': 'Example Street 1',
  'warehouse_id': null,
  'warehouse': null,
  'warehouse_withheld': false,
  'opened_on': '2021-01-01',
  'closed_on': null,
  'is_open': true,
  'provenance': 'asserted',
  'verified_at': null,
  'verified_by': null,
  'evidence': null,
  ...over,
};

Json registrationOf([Json over = const {}]) => {
  'id': 41,
  'kind': 'vat',
  'kind_is_known': true,
  'kind_name': called('Value added tax', 'ضريبة القيمة المضافة'),
  'is_tax': true,
  'masked': false,
  'withheld_because': null,
  'number': 'EXAMPLE-VAT-1',
  'status': 'active',
  'status_name': called('Active', 'سارٍ'),
  'jurisdiction_id': 2,
  'jurisdiction': _kuwait,
  'authority_id': null,
  'authority': null,
  'registered_on': '2023-01-01',
  'effective_from': '2023-01-01',
  'effective_to': null,
  'filing_period_days': null,
  'group_registration': false,
  'notes': null,
  'provenance': 'asserted',
  'verified_at': null,
  'verified_by': null,
  'evidence': null,
  ...over,
};

/// `GET /legal/entities/{entity}/registrations`, as somebody who holds [permissions] reads it.
Json registrationsFor(List<String> permissions, List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'meta': {
    'taxes': const ['vat', 'withholding'],
    'may': {
      'keep': permissions.contains('legal.manage_entities'),
      'keep_taxes': permissions.contains('tax.manage_registrations'),
    },
    'taxes_withheld_because': null,
    'waiting': const <Json>[],
    ...over,
  },
};

/// One for a tax, as it goes out to somebody who may not see which.
Json registrationWithheld(Json why) => {
  for (final key in registrationOf().keys) key: null,
  'id': 41,
  'is_tax': true,
  'kind_is_known': true,
  'kind_name': called('Tax registration', 'تسجيل ضريبي'),
  'masked': true,
  'withheld_because': why,
};

/// A change that was asked for and holds nothing yet, on the page of what it would change.
Json waitingOf([Json over = const {}]) => {
  'id': 61,
  'operation': 'legal.tax_registration.change',
  'operation_label': const {
    'en': 'Change a registration with a tax authority',
    'ar': 'تغيير تسجيل لدى جهة ضريبية',
  },
  'subject_id': 41,
  'status': 'pending',
  'payload_digest': 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90',
  'summary': const [
    {
      'label': {'en': 'Takes effect on', 'ar': 'يسري اعتباراً من'},
      'kind': 'day',
      'on': '2027-01-01',
    },
  ],
  'requested_by': 'First Clerk',
  'requested_at': '2026-12-20T09:12:00+03:00',
  'request_note': null,
  'is_mine': false,
  'may_decide': false,
  'may_withdraw': false,
  'needs_somebody_else': false,
  ...over,
};

Json ownershipOf([Json over = const {}]) => {
  'withheld': false,
  'state': 'unknown',
  'classes': const <Json>[],
  'chain': const <Json>[],
  ...over,
};

/// One class of shares and how much of it is accounted for.
Json classOf(String state, String total, String unknown, List<Json> holders, [String? name]) => {
  'class': name,
  'state': state,
  'total': total,
  'unknown': unknown,
  'holders': holders,
};

// ─── Decisions ───

Json actOf([Json over = const {}]) => {
  'id': 71,
  'kind': 'resolution_other',
  'sensitive': false,
  'masked': false,
  'title': 'Appoint a representative',
  'title_ar': 'تعيين ممثل',
  'record_state': 'recorded',
  'stage': {'key': 'recorded', ...called('On record here', 'مدوَّن هنا')},
  'effect': {
    'state': 'no_registration_expected',
    ...said(
      'This is our own record of a decision, and it proves nothing to an authority.',
      'هذا تدويننا لقرار، ولا يثبت شيئاً لدى أي جهة.',
    ),
  },
  'decided_by_body': 'board',
  'body_detail': null,
  'decision_mode': 'meeting',
  'decided_on': '2026-05-12',
  'decided_on_is_unknown': false,
  'operative_from': null,
  'operative_to': null,
  'minute_reference': 'EXAMPLE-MIN-3',
  'asked': null,
  'settled_reason': null,
  'documents': const <Json>[],
  'registrations': const <Json>[],
  'details': const <Json>[],
  'meeting': null,
  'supersedes': null,
  'ended_by': null,
  'superseded_by': null,
  'authorised_by': null,
  'carried_out_by': const <Json>[],
  'outcome': null,
  ...over,
};

Json proofOf([Json over = const {}]) => {
  'id': 81,
  'outcome': 'registered',
  'requirement': null,
  'requirement_basis': null,
  'external_party': 'Example Registry',
  'filed_on': '2026-05-20',
  'registered_on': '2026-06-02',
  'authority_reference': 'EXAMPLE-REF-1',
  'instrument_kind': null,
  'evidence': null,
  'withdrawn_at': null,
  'withdrawal_reason': null,
  ...over,
};

Json standingOf({List<String> problems = const [], Json moves = const {}}) => {
  'existence': {'ready': problems.isEmpty, 'supported': problems.isEmpty, 'problems': problems},
  'lifecycle': moves,
};

Json lifeOf([Json over = const {}]) => {
  'data': {
    'kind': 'registered',
    'status': 'active',
    'formation': null,
    'closing': null,
    'cases': const <Json>[],
    'bank_openings': const <Json>[],
    ...over,
  },
  'meta': {'plans': const <Json>[], 'note': said('Following the work forms nothing by itself.')},
};

// ─── Entering one ───

/// What `/legal/onboarding` answers: the companies being entered, those of Odoo that have no record,
/// and the ways one can come in.
Json enteringOf({List<Json> unfinished = const [], List<Json> companies = const []}) => {
  'data': {'unfinished': unfinished, 'companies': companies},
  'meta': {
    'ways': [
      {
        'key': 'in_odoo',
        ...called('It runs on Odoo here', 'تعمل على أودو هنا'),
        ...said('Choose the company in Odoo.', 'اختر الشركة في أودو.'),
      },
      {
        'key': 'without_odoo',
        ...called('It is not on Odoo', 'ليست على أودو'),
        ...said('Its books are kept somewhere else.', 'دفاترها محفوظة في مكان آخر.'),
      },
      {
        'key': 'planned',
        ...called('It does not exist yet', 'لم تتأسس بعد'),
        ...said('It is being formed.', 'الشركة قيد التأسيس.'),
      },
    ],
  },
};

// ─── Opening them ───

/// Everything the pages about one company ask for, empty but for what a test says.
Map<String, Object> recordOf({
  Json company = const {},
  Json twin = const {},
  List<Json> sections = const [],
  List<Json> kinds = const [],
  List<Json> facts = const [],
  List<Json> places = const [],
  List<Json> warehouses = const [],
  List<Json> registrations = const [],
  List<Json> waiting = const [],
  Json ownership = const {},
  List<Json> authorities = const [],
  Json? standing,
  List<Json> acts = const [],
  Json life = const {},
  List<Json> successions = const [],
  Json formAsks = const {'asks': <Json>[], 'offered': <Json>[], 'unsettled': <Json>[]},
  Json timeline = const {'events': <Json>[], 'undated': <Json>[]},
  Map<String, Object> more = const {},
}) {
  const at = '/legal/entities/1';

  return {
    at: {
      'data': (legalEntities([companyOf(company)])['data'] as List<Json>).single,
    },
    '$at/twin': {
      'data': twinOf({'sections': sections, ...twin}),
    },
    '$at/form-of-company': {'data': formAsks},
    '/legal/fact-keys': catalogueOf(kinds),
    '$at/footprint': {'data': footprintOf()},
    '$at/facts': {'data': facts},
    '$at/establishments': {
      'data': places,
      'meta': {'warehouses': warehouses},
    },
    '$at/registrations': {
      'data': registrations,
      'meta': {
        'as_of': null,
        'taxes': const ['vat'],
        'taxes_withheld_because': null,
        'waiting': waiting,
      },
    },
    '$at/ownership': {'data': ownershipOf(ownership)},
    '$at/authorities': {'data': authorities},
    '$at/governance-standing': {'data': standing ?? standingOf()},
    '$at/governance-acts': {'data': acts},
    for (final act in acts) '$at/governance-acts/${act['id']}': {'data': act},
    '$at/lifecycle': lifeOf(life),
    '$at/successions': {'data': successions},
    '$at/timeline': {
      'data': timeline,
      'meta': {'total': 0, 'shown': 0},
    },
    '/legal/onboarding': enteringOf(),
    '/legal/tasks/people': const {'data': <Json>[]},
    '$at/documents': const {'data': <Json>[]},
    '/legal/jurisdictions': {
      'data': [
        {..._kuwait, 'parent': null},
      ],
    },
    ...more,
  };
}

/// The overview of the company, or what opens once these labels are pressed one after another.
Future<LegalScreen> openCompany(
  WidgetTester tester,
  Map<String, Object> answers, {
  LegalModule module = LegalModule.entities,
  Json company = const {},
  List<Json> others = const [],
  Json meta = const {},
  List<String> then = const [],
  String locale = 'en',
  List<String> permissions = const ['legal.view'],
  double textScale = 1,
  Size size = const Size(390, 6000),
  Brightness brightness = Brightness.light,
}) async {
  final directory = legalEntities([companyOf(company), ...others]);
  const kept = '/legal/entities/1/registrations';
  final page = await openLegalScreen(
    tester,
    module,
    answers: {
      ...answers,
      // What may be kept of them is the server's to say, and follows from who reads.
      if (answers[kept] case {'data': final List<Json> rows, 'meta': null})
        kept: registrationsFor(permissions, rows),
    },
    entities: {
      ...directory,
      'meta': {...directory['meta'] as Json, ...meta},
    },
    locale: locale,
    permissions: permissions,
    textScale: textScale,
    size: size,
    brightness: brightness,
  );
  for (final label in then) {
    await page.tap(label);
  }

  return page;
}

extension ReadingARecord on LegalScreen {
  /// These words stand on the page in this order.
  void inOrder(List<String> words) {
    var from = 0;
    for (final one in words) {
      final at = lines.indexWhere((line) => line.contains(one), from);
      expect(at, isNonNegative, reason: '"$one" does not follow "${words.first}" in\n$lines');
      from = at;
    }
  }

  /// What was sent to this path, the last time.
  Object? sent(String path) =>
      asked.lastWhere((one) => one.path == path && one.method != 'GET').body;

  /// Answers a question about a day by typing it into the calendar.
  Future<void> day(String label, String written) async {
    await tap(label);
    await tester.tap(find.byTooltip('Switch to input'));
    await settle();
    await tester.enterText(
      find.descendant(of: find.byType(DatePickerDialog), matching: find.byType(TextField)),
      written,
    );
    await tap('OK');
  }
}
