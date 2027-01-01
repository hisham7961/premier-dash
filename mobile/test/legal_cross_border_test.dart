/// Business across borders on a handset: that an address is not an export, that a rule and not the
/// page answers a question of tax, that two ledgers stand side by side and are never netted, and
/// that a treaty nobody looked for is not a treaty that does not exist.
///
/// The answers are the ones the web's `crossBorderPages.test.mjs` reads.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/filing_period.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/agreement_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/agreements_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/cross_border_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/crossing_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/entities_compared_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/presence_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/pricing_file_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/pricing_files_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/related_parties_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/related_party_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/supply_kinds_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/treaties_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/treaty_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

const _owner = [
  'legal.view',
  'legal.manage_entities',
  'legal.manage_jurisdictions',
  'legal.manage_obligations',
  'legal.approve_actions',
  'legal.approve_rules',
  'legal.view_sensitive_parties',
  'legal.view_financial_exposure',
  'finance.view',
  'tax.view_exposure',
  'tax.prepare_calculations',
  'tax.review_calculations',
];

const _kuwait = <String, dynamic>{
  'id': 1,
  'code': 'KW',
  'level': 'country',
  'country_code': 'KW',
  'name': 'Kuwait',
  'name_ar': 'الكويت',
};
const _emirates = <String, dynamic>{
  'id': 2,
  'code': 'AE',
  'level': 'country',
  'country_code': 'AE',
  'name': 'United Arab Emirates',
  'name_ar': 'الإمارات العربية المتحدة',
};
const _places = <String, Object>{
  '/legal/jurisdictions': {
    'data': [_kuwait, _emirates],
  },
};
const _note = {'note': 'What the page rests on.', 'note_ar': 'ما تستند إليه الصفحة.'};

Json _sum(String amount) => {'amount': amount, 'currency': 'KWD', 'decimals': 3};

Json _stamp([Json over = const {}]) => {
  'provenance': 'verified',
  'is_confirmed': true,
  'effective_from': '2026-01-01',
  'effective_to': null,
  'source_note': null,
  ...over,
};

// ─── What the server answers ───

Json _answered(String question, [Json over = const {}]) => {
  'id': 5,
  'question': question,
  'about': {'type': 'invoice', 'id': 41},
  'status': 'determined',
  'outcome': null,
  'jurisdiction_id': 1,
  'jurisdiction': _kuwait,
  'rule_version_id': 33,
  'treaty_version_id': null,
  'reasons': <Json>[],
  'reviewer': null,
  'rules': <Json>[],
  'facts_used': <Json>[],
  'as_of': '2026-11-10',
  'is_current': true,
  'conclusion': null,
  ...over,
};

const _nowhere = {
  'supplier_country': null,
  'customer_country': null,
  'storage_country': null,
  'dispatch_country': null,
  'destination_country': null,
};

Json _outline(int id, [Json over = const {}]) => {
  'about': 'invoice',
  'id': id,
  'moves': null,
  'direction': 'undetermined',
  'missing': ['supply_kind'],
  'countries': {..._nowhere, 'supplier_country': 'KW', 'customer_country': 'AE'},
  'document': {
    'name': 'INV/SYN/$id',
    'type': 'out_invoice',
    'date': '2026-11-10',
    'company': {'id': 1, 'name': 'First Trading'},
    'counterparty': 'Example Buyer',
    'amount': _sum('1250.500'),
  },
  'is_described': false,
  'is_confirmed': false,
  'answers': <Json>[],
  'obligations': 0,
  ...over,
};

const _crossings = '/legal/entities/1/crossings';

Json _supplies(List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'classes': <Json>[],
  'meta': {
    'total': rows.length,
    'per_page': 25,
    'current_page': 1,
    'last_page': 1,
    'from': '2026-10-01',
    'to': '2026-12-31',
    'directions': {
      'export': 0,
      'import': 0,
      'domestic': 0,
      'between_other_countries': 0,
      'undetermined': rows.length,
    },
    'same_country': 7,
    'companies': 1,
    'books_are_whole': true,
    'names_withheld': false,
    'amounts_withheld': false,
    ..._note,
    ...over,
  },
};

Json _described([Json over = const {}]) => {
  'id': 3,
  'supply_kind': 'goods',
  'supplier_country': 'KW',
  'customer_country': 'AE',
  'storage_country': null,
  'dispatch_country': 'KW',
  'destination_country': null,
  'customer_is_a_business': true,
  'data_category': null,
  'place_of_supply_country': null,
  ..._stamp({'provenance': 'asserted', 'is_confirmed': false}),
  ...over,
};

Json _supply([Json over = const {}]) => {
  'data': {
    ..._outline(41, {
      'moves': 'goods',
      'missing': ['destination_country'],
      'is_described': true,
      'countries': {
        ..._nowhere,
        'supplier_country': 'KW',
        'customer_country': 'AE',
        'dispatch_country': 'KW',
      },
    }),
    'title': null,
    'record_kind': 'supply',
    'on': '2026-11-10',
    'values': [
      {
        'field': 'supply_kind',
        'value': 'goods',
        'source': {'table': 'cross_border_facts', 'id': 3, 'provenance': 'asserted'},
      },
      {
        'field': 'supplier_country',
        'value': 'KW',
        'source': {'table': 'legal_entities', 'id': 1, 'provenance': 'verified'},
      },
      {'field': 'destination_country', 'value': null, 'source': null},
    ],
    'description': _described(),
    'proposals': <Json>[],
    'earlier': <Json>[],
    'products': [_sold(null)],
    'questions': ['place_of_supply', 'customs_and_origin'],
    'answers': [
      _answered('place_of_supply', {
        'outcome': 'KW',
        'rules': [
          {
            'rule_version_id': 33,
            'title': 'Where goods leave from',
            'title_ar': 'من حيث تُشحن',
            'version_label': '2026.1',
            'jurisdiction': _kuwait,
            'answer': 'yes',
            'says': 'dispatch_country',
            'names': null,
            'gaps': <Json>[],
          },
        ],
      }),
      _answered('customs_and_origin', {
        'status': 'undetermined',
        'jurisdiction': null,
        'reasons': [
          {
            'key': 'something_is_not_recorded',
            'names': ['destination_country'],
            'text': 'Not recorded yet: where it was sent to.',
            'text_ar': 'لم يُسجَّل بعد: البلد الذي أُرسل إليه.',
          },
        ],
        'reviewer': {
          'permission': 'legal.manage_obligations',
          'label': 'Manage obligations',
          'label_ar': 'إدارة الالتزامات',
        },
      }),
    ],
    'obligations': <Json>[],
    ...over,
  },
  'meta': {'legal_entity_id': 1, ..._note},
};

Json _sold(Json? classification) => {
  'product_id': 9,
  'name': 'Synthetic Cream 50 ml',
  'reference': 'SYN-9',
  'books_type': 'combo',
  'classification': classification,
};

Json _kinds(List<Json> rows) => {
  'data': rows,
  'meta': {
    'total': rows.length,
    'per_page': 25,
    'current_page': 1,
    'last_page': 1,
    'as_of': '2026-12-22',
    'classified': rows.where((row) => row['classification'] != null).length,
    ..._note,
  },
};

const _presence = '/legal/entities/1/presences';

final _exposed = _answered('permanent_establishment', {
  'id': 8,
  'about': {'type': 'country', 'id': 2},
  'status': 'review_required',
  'outcome': 'exposure_indicated',
  'jurisdiction': _emirates,
  'reasons': [
    {
      'key': 'a_rule_indicates_exposure',
      'names': <String>[],
      'text': 'Whether an establishment exists is for a qualified adviser to say.',
      'text_ar': 'أما وجود منشأة دائمة فيقرره مستشار مؤهل.',
    },
  ],
  'reviewer': {
    'permission': 'legal.approve_actions',
    'label': 'Approve external legal actions',
    'label_ar': 'اعتماد الإجراءات القانونية الخارجية',
  },
  'approval': null,
});

Json _presences(Json? answer) => {
  'data': [
    {
      'jurisdiction': _emirates,
      'presences': [
        {
          'id': 1,
          'jurisdiction_id': 2,
          'kind': 'personnel',
          'description': 'Sales team',
          'has_premises': null,
          'personnel_count': 4,
          'days_present': 190,
          'agent_concludes_contracts': null,
          ..._stamp({'provenance': 'asserted', 'is_confirmed': false}),
        },
      ],
      'premises': <Json>[],
      'answer': answer,
      'obligations': <Json>[],
    },
  ],
  'meta': {
    'as_of': '2026-12-22',
    'countries': 1,
    'not_asked': answer == null ? 1 : 0,
    'to_review': answer == null ? 0 : 1,
    'proposals': <Json>[],
    ..._note,
  },
};

const _parties = '/legal/entities/1/related-parties';

Json _party([Json over = const {}]) => {
  'id': 6,
  'name': 'Second Trading FZ',
  'name_withheld': false,
  'basis': 'common_ownership',
  'basis_note': null,
  'counterparty': {
    'id': 30,
    'name': 'Second Trading FZ',
    'country_code': 'AE',
    'odoo_connection_id': 1,
  },
  'entity': {'id': 2, 'name': 'Second Trading FZ', 'name_ar': 'الثانية للتجارة'},
  'link': {'id': 1, 'state': 'in_force'},
  'legal_document_id': null,
  'stands': true,
  'recorded_by': 'Owner',
  ..._stamp(),
  'facts': [
    {
      'id': 4,
      'kind': 'tax_residency',
      'country_code': 'AE',
      'holds': null,
      'withheld': false,
      'legal_document_id': null,
      ..._stamp(),
    },
  ],
  'dealings': [
    {'flow': 'sold', 'currency': 'KWD', 'count': 2, 'amount': _sum('3150.000')},
  ],
  ...over,
};

Json _register(List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'meta': {
    'from': '2026-10-01',
    'to': '2026-12-31',
    'books_are_whole': true,
    'names_withheld': false,
    'amounts_withheld': false,
    'proposals': <Json>[],
    'bases': <String>[],
    ..._note,
    ...over,
  },
};

const _page = {'total': 0, 'per_page': 25, 'current_page': 1, 'last_page': 1};
const _noDealings = {
  'data': <Json>[],
  'meta': {..._page, ..._note},
};
const _noLinks = {'data': <Json>[], 'meta': _note};

Json _entry(int id, String name, String? amount) => {
  'what': 'document',
  'id': id,
  'name': name,
  'reference': null,
  'on': '2026-11-26',
  'reverses': false,
  'state': 'posted',
  'company': {'id': 1, 'name': 'First Trading'},
  'amount': amount == null ? null : _sum(amount),
};

List<Json> _books(String? recorded, int count) => [
  {
    'odoo_connection': {'id': 1, 'name': 'Primary'},
    'currency': 'KWD',
    'count': count,
    'recorded': recorded == null ? null : _sum(recorded),
    'unmatched_count': 0,
    'unmatched': recorded == null ? null : _sum('0.000'),
  },
];

Json _flow(String name, [Json over = const {}]) => {
  'flow': name,
  'ours': <Json>[],
  'theirs': <Json>[],
  'differences': <Json>[],
  'to_look_at': 0,
  'total': 0,
  'rows': <Json>[],
  ...over,
};

Json _pair(Json? ours, Json? theirs, List<String> why, [String? basis]) => {
  'ours': ours,
  'theirs': theirs,
  'basis': basis,
  'link_id': null,
  'why': why,
};

Json _ledgers({Json sold = const {}, Json over = const {}, bool amountsWithheld = false}) => {
  'data': {
    'other_side': {
      'is_open': true,
      'entity': {'id': 2},
      'link_id': 1,
      'purpose': 'Agree the balances',
      'since': '2026-01-01',
    },
    'not_known': <Json>[],
    'flows': [
      _flow('sold', {
        'ours': _books('4980.000', 2),
        'theirs': _books('1890.000', 1),
        'differences': [
          {'currency': 'KWD', 'difference': money('3090.000')},
        ],
        'to_look_at': 2,
        'total': 3,
        'rows': [
          _pair(_entry(51, 'INV/SYN/51', '3000.000'), null, ['not_found_on_the_other_side']),
          _pair(_entry(52, 'INV/SYN/52', '1980.000'), _entry(72, 'BILL/SYN/72', '1890.000'), [
            'the_amounts_differ',
          ], 'same_reference'),
          _pair(null, _entry(73, 'BILL/SYN/73', '3000.000'), ['not_found_on_this_side']),
        ],
        ...sold,
      }),
      _flow('bought'),
      _flow('received'),
      _flow('paid'),
    ],
    ...over,
  },
  'meta': {
    'from': '2026-10-01',
    'to': '2026-12-31',
    'books_are_whole': true,
    'amounts_withheld': amountsWithheld,
    ..._note,
  },
};

const _agreement = '/legal/entities/1/arrangements/12';
const _noTerms = {
  'principal': null,
  'annual_rate_percent': null,
  'day_count': null,
  'allocation_basis': null,
  'price_basis': null,
  'price_rate_percent': null,
  'declared_on': null,
  'payable_on': null,
  'gross_amount': null,
  'shareholding': null,
};

Json _loan([Json over = const {}]) => {
  'id': 12,
  'kind': 'loan',
  'our_side': 'receiver',
  'title': 'Working capital loan',
  'covers': null,
  'party': {'id': 6, 'name': 'Second Trading FZ'},
  'currency': 'KWD',
  'effective_from': '2026-01-01',
  'effective_to': null,
  'amounts_withheld': false,
  'terms': {
    ..._noTerms,
    'principal': _sum('100000.000'),
    'annual_rate_percent': '4.5000',
    'day_count': 'actual_365',
  },
  'status': 'review_required',
  'reasons': [
    {
      'key': 'no_contract',
      'names': <String>[],
      'text': 'There is no signed agreement on file.',
      'text_ar': 'لا يوجد اتفاق موقَّع محفوظ.',
    },
  ],
  'missing': ['contract', 'rate_benchmark'],
  'workpaper': null,
  'answer': null,
  'entries': [
    {
      'id': 1,
      'kind': 'draw',
      'on': '2026-01-15',
      'period_from': null,
      'period_to': null,
      'amount': _sum('100000.000'),
      'note': null,
      'shares': <Json>[],
    },
  ],
  'may_enter': ['draw', 'repayment'],
  'worked_out': {
    'from': '2026-10-01',
    'to': '2026-12-31',
    'total': estimate(
      '1134.247',
      basis: 'Simple interest at 4.5% a year.',
      basisAr: 'فائدة بسيطة بنسبة \u20684.5%\u2069 سنوياً.',
    ),
    'outstanding': money('100000.000'),
    'stretches': [
      {
        'from': '2026-10-01',
        'to': '2026-12-31',
        'days': 92,
        'balance': _sum('100000.000'),
        'interest': _sum('1134.247'),
      },
    ],
    'charges': <Json>[],
  },
  'evidence': [
    {
      'id': 2,
      'purpose': 'contract',
      'side': 'theirs',
      'what': 'document',
      'withheld': true,
      'target_id': null,
      'name': null,
      'name_ar': null,
      'reference': null,
      'on': null,
      'amount': null,
      'note': null,
    },
  ],
  'withholding': null,
  ...over,
};

Json _withheld([Json over = const {}]) => {
  ..._answered('withholding', {'outcome': 'treaty_rate_applies'}),
  'payment_kind': 'royalty',
  'currency': 'KWD',
  'figures_withheld': false,
  'gross': _sum('1000.000'),
  'withholding': _sum('150.000'),
  'relief': _sum('100.000'),
  'withheld': _sum('50.000'),
  'net': _sum('950.000'),
  'domestic_rate': '15.0000',
  'applied_rate': '5.0000',
  'treaty': {
    'standing': 'applied',
    'title': 'Example treaty',
    'title_ar': 'معاهدة مثال',
    'version_label': '2020',
    'article': '12',
    'residence_relief': {'method': 'credit', 'article': '23'},
  },
  ...over,
};

/// What the country of the one who receives gives back, by an invented rule and in invented amounts.
Json _atHome([Json over = const {}]) => {
  'place': {'id': 1, 'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت'},
  'rule': {
    'version_id': 91,
    'title': 'Credit for tax paid abroad (example)',
    'title_ar': 'ائتمان عن ضريبة دُفعت في الخارج (مثال)',
  },
  'says': {
    'en': 'Tax paid abroad comes off, up to the tax here on the same income.',
    'ar': 'تُخصم ضريبة الخارج بقدر الضريبة هنا على الدخل نفسه.',
  },
  'rate': {
    'version_id': 92,
    'title': 'Tax on profit (example)',
    'title_ar': 'ضريبة الأرباح (مثال)',
  },
  'percent': '10',
  'costs': _sum('400.000'),
  'tax_here': _sum('60.000'),
  'most': _sum('100.000'),
  'given_back': _sum('100.000'),
  'still_due': _sum('0.000'),
  'off_the_rest': _sum('40.000'),
  'not_given_back': _sum('50.000'),
  'reasons': <Json>[],
  'taken_as': {
    'en': 'Taken as part of a profit taxed at one rate.',
    'ar': 'محسوب جزءاً من ربح يخضع لنسبة واحدة.',
  },
  ...over,
};

/// Everything a rule and somebody's figures would have to say, unsaid.
const _nothingSaid = {
  'rule': null,
  'says': null,
  'rate': null,
  'percent': null,
  'costs': null,
  'tax_here': null,
  'most': null,
  'given_back': null,
  'still_due': null,
  'off_the_rest': null,
  'not_given_back': null,
  'taken_as': null,
};

/// An agreement this business is paid under, with what its own country makes of the tax held back.
Json _received(Json atHome, [Json over = const {}]) => _loan({
  'our_side': 'provider',
  'we_pay': false,
  'withholding': _withheld({
    'withheld': _sum('150.000'),
    'net': _sum('850.000'),
    'treaty': {
      ...(_withheld()['treaty'] as Json),
      'residence_relief': {'method': null, 'article': null, 'at_home': atHome},
    },
    ...over,
  }),
});

const _files = '/legal/entities/1/transfer-pricing';

Json _file([Json over = const {}]) => {
  'id': 21,
  'version': 1,
  'state': 'draft',
  'category': 'goods',
  'party': {'id': 6, 'name': 'Second Trading FZ'},
  'arrangement': null,
  'period_from': '2026-10-01',
  'period_to': '2026-12-31',
  'method': 'resale_price',
  'tested_party': null,
  'range_unit': 'percent',
  'range_low': '18.000000',
  'range_high': '26.000000',
  'tested_result': '22.500000',
  'conclusion': null,
  'rule_version_ids': [32],
  'drafted_by': 'Owner',
  'drafted_at': '2026-12-20',
  'approved_by': null,
  'approved_at': null,
  ...over,
};

Json _wholeFile([Json over = const {}]) => {
  'data': {
    ..._file(),
    'method_reason': null,
    'benchmark_source': null,
    'benchmark_document': null,
    'transactions_left_out': 0,
    'amounts_withheld': false,
    'has_drifted': false,
    'approval_id': null,
    'approval': null,
    'transactions': [
      {
        'what': 'document',
        'id': 51,
        'name': 'INV/SYN/51',
        'on': '2026-11-26',
        'flow': 'sold',
        'currency': 'KWD',
        'amount': _sum('3000.000'),
      },
    ],
    'totals': [
      {'flow': 'sold', 'currency': 'KWD', 'count': 1, 'amount': _sum('3000.000')},
    ],
    'rules': [
      {
        'rule_version_id': 32,
        'title': 'A file for related prices',
        'title_ar': 'ملف لأسعار الأطراف المرتبطة',
        'version_label': '2026.1',
        'says': 'documentation_required',
        'names': null,
      },
    ],
    'jurisdiction': _kuwait,
    'versions': [
      {'id': 21, 'version': 1, 'state': 'draft'},
    ],
    ...over,
  },
  'meta': _note,
};

Json _version([Json over = const {}]) => {
  'id': 2,
  'version_label': '2020',
  'state': 'active',
  'effective_from': '2020-01-01',
  'effective_to': null,
  'source': {'legal_source_version_id': 5, 'name': 'Example gazette', 'is_accepted': true},
  'relief_method': 'credit',
  'relief_article': '23',
  'notes': null,
  'rates': [
    {
      'payment_kind': 'dividend',
      'article': '10',
      'rate_percent': '5.0000',
      'minimum_shareholding_percent': '25.0000',
      'requires_beneficial_owner': true,
      'condition_note': null,
    },
  ],
  'approval_id': null,
  'approval': null,
  ...over,
};

Json _treaties(List<Json> versions) => {
  'data': [
    if (versions.isNotEmpty)
      {
        'id': 1,
        'code': 'SYN-1',
        'title': 'Example treaty',
        'title_ar': 'معاهدة مثال',
        'countries': [_kuwait, _emirates],
        'versions': versions,
      },
  ],
  'meta': {'payment_kinds': <String>[], 'relief_methods': <String>[], ..._note},
};

Map<String, Object> _looked(String coverage, List<Json> versions) => {
  ..._places,
  '/legal/treaties/coverage': {
    'data': [
      {'country': _emirates, 'coverage': coverage, 'treaties': <Json>[]},
    ],
    'meta': {
      'country': _kuwait,
      'as_of': '2026-12-22',
      'counts': {'in_force': 0, 'recorded_and_not_in_force': 0, 'none_on_record': 1},
      ..._note,
    },
  },
  '/legal/treaties': _treaties(versions),
};

// ─── Each entity ───

const _sideBySide = '/legal/group-comparison';
Json _counted(int value) => {'state': 'ok', 'value': value};
Json _dirhams(String value) => money(value, {'currency': 'AED', 'decimals': 2});
Json _missing(String reason, String why, String arabic) => {
  'state': 'unavailable',
  'value': null,
  'reason': reason,
  'detail': why,
  'detail_ar': arabic,
};
final _noPayroll = _missing(
  'base_not_mirrored',
  'No payroll is read here.',
  'لا تُقرأ الرواتب هنا.',
);
final _noBooks = _missing(
  'no_company_in_scope',
  'No company’s books are linked to it.',
  'لا دفاتر شركة مربوطة به.',
);

Json _owes(int id, [Json over = const {}]) => {
  'id': id,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
  'country_code': 'KW',
  'currency': 'KWD',
  'sales_tax': {'recorded': money('120.500'), 'estimated': estimate('131.250')},
  'other_taxes': {
    'withholding': estimate('40.000'),
    for (final tax in ['digital_services', 'payroll', 'customs', 'corporate_income'])
      tax: _noPayroll,
  },
  'penalties': {
    'imposed': money('15.000'),
    'potential': {
      'state': 'range',
      'low': '100.000',
      'high': '300.000',
      'currency': 'KWD',
      'decimals': 3,
    },
  },
  'duties': {'in_breach': _counted(1), 'overdue': _counted(0), 'unknown': _counted(4)},
  'questions_open': _counted(2),
  ...over,
};

Json _sister() => _owes(2, {
  'name': 'Second Trading FZ-LLC',
  'name_ar': 'الثانية للتجارة م.م.ح',
  'country_code': 'AE',
  'currency': 'AED',
  'sales_tax': {'recorded': _dirhams('880.25'), 'estimated': _noBooks},
  'penalties': {'imposed': _dirhams('7.00'), 'potential': _dirhams('900.50')},
});

Json _beside(List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'meta': {
    'period': {'from': '2026-10-01', 'to': '2026-12-31'},
    'is_consolidated': false,
    'intercompany_not_eliminated': rows.length > 1,
    ..._note,
    'estimate_note': 'An estimate is not on a return.',
    'estimate_note_ar': 'التقدير ليس في إقرار.',
    'planned_left_out': 1,
    'current_page': 1,
    'last_page': 1,
    'per_page': 5,
    'total': rows.length,
    ...over,
  },
};

Widget _comparedPage(AuthController auth, FiltersController filters) =>
    EntitiesComparedScreen(auth: auth, filters: filters);

typedef _Page = Widget Function(AuthController auth, FiltersController filters);

final _period = FilingPeriod.around(Formats.toBusiness(DateTime.now())).first;

_Page _crossing(String about, int id) =>
    (auth, _) => CrossingScreen(auth: auth, entity: 1, about: about, id: id);
Widget _soldPage(AuthController auth, FiltersController filters) =>
    SupplyKindsScreen(auth: auth, filters: filters);
Widget _presencePage(AuthController auth, FiltersController filters) =>
    PresenceScreen(auth: auth, filters: filters);
Widget _partiesPage(AuthController auth, FiltersController filters) =>
    RelatedPartiesScreen(auth: auth, filters: filters);
Widget _partyPage(AuthController auth, FiltersController filters) =>
    RelatedPartyScreen(auth: auth, entity: 1, period: _period, id: 6);
Widget _agreementsPage(AuthController auth, FiltersController filters) =>
    AgreementsScreen(auth: auth, filters: filters);
Widget _agreementPage(AuthController auth, FiltersController filters) =>
    AgreementScreen(auth: auth, filters: filters, entity: 1, id: 12);
Widget _filesPage(AuthController auth, FiltersController filters) =>
    PricingFilesScreen(auth: auth, filters: filters);
Widget _filePage(AuthController auth, FiltersController filters) =>
    PricingFileScreen(auth: auth, filters: filters, entity: 1, id: 21);
Widget _treatiesPage(AuthController auth, FiltersController filters) =>
    TreatiesScreen(auth: auth, filters: filters);
Widget _treatyPage(AuthController auth, FiltersController filters) =>
    TreatyScreen(auth: auth, filters: filters, id: 1);

Map<String, Object> _registered(
  List<Json> rows, {
  Json meta = const {},
  Object links = _noLinks,
  Object done = _noDealings,
}) => {
  _parties: _register(rows, meta),
  '$_parties/transactions': done,
  '/legal/intercompany-links': links,
};

Map<String, Object> _compared([Json? ledgers, Json? register]) => {
  '$_parties/6/ledgers': ledgers ?? _ledgers(),
  _parties: register ?? _register([_party()]),
};

Json _of(Object data) => {'data': data, 'meta': _note};

Future<LegalScreen> _open(
  WidgetTester tester,
  _Page? page,
  Map<String, Object> answers, {
  List<String> permissions = _owner,
  Map<String, dynamic>? entities,
}) => openLegalScreen(
  tester,
  LegalModule.crossBorder,
  page: page,
  answers: answers,
  permissions: permissions,
  entities:
      entities ??
      legalEntities([
        {'jurisdiction': _kuwait},
      ]),
);

/// What was sent to be written down, in order.
List<List<Object?>> _written(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method != 'GET') ['${one.method} ${one.path}', one.body],
];

void _inOrder(LegalScreen page, List<String> words) {
  var from = 0;
  for (final said in words) {
    final at = page.lines.indexWhere((line) => line.contains(said), from);
    expect(
      at,
      isNonNegative,
      reason: '"$said" is not there after what comes before it:\n${page.lines.join('\n')}',
    );
    from = at + 1;
  }
}

/// Opens the line of one company. It stands above the place where the work begins, which names a company too.
Future<void> _unfold(LegalScreen page, String company) async {
  final line = find.textContaining(company).first;
  await page.tester.ensureVisible(line);
  await page.tester.pump();
  await page.tester.tap(line);
  await page.settle();
}

void main() {
  // ─── What crossed a border ───

  testWidgets(
    'a customer’s address abroad does not make a sale an export, and the rest is counted',
    (tester) async {
      final page = await _open(tester, null, {
        _crossings: _supplies([_outline(41)]),
      });

      // What nobody settled leads, and a direction nothing took is named once and has no nought of its own.
      _inOrder(page, ['Supplies whose direction is not settled', '1', 'Export, import']);
      _inOrder(page, [
        'Documents with a party abroad',
        'Example Buyer',
        'INV/SYN/41, customer invoice, 10 Nov 2026\nBetween Kuwait and United Arab Emirates',
        '1,250.500',
      ]);
      expect(
        page.says('7 more are between two parties in one country and are not listed.'),
        isTrue,
      );
    },
  );

  testWidgets('a period without a document leads to the one before it', (tester) async {
    final page = await _open(tester, null, {
      _crossings: _supplies([], {'total': 0}),
    });
    List<DateTime> begun() => [
      for (final one in page.asked)
        if (one.path == _crossings) DateTime.parse(one.query['from']!),
    ];
    final here = begun().single;
    final before = DateTime(here.year, here.month - 3);

    expect(page.says('No document in this period has a party in another country.'), isTrue);
    await page.tap('Show Q${(before.month - 1) ~/ 3 + 1} ${before.year}');
    // The period of the whole page went back by one, and the next press goes back by one more.
    expect(begun(), [here, before]);
    final next = DateTime(here.year, here.month - 6);
    expect(find.text('Show Q${(next.month - 1) ~/ 3 + 1} ${next.year}'), findsOneWidget);
  });

  testWidgets('a company that is not on Odoo has no document in an earlier period either', (
    tester,
  ) async {
    final page = await _open(tester, null, {
      _crossings: _supplies([], {
        'total': 0,
        'books': {'are_there': false, 'said': 'This company is not on Odoo.'},
      }),
    });

    expect(page.says('This company is not on Odoo.'), isTrue);
    expect(find.textContaining(RegExp(r'^Show Q')), findsNothing);
  });

  testWidgets('the list is searched, narrowed and paged on the server', (tester) async {
    final page = await _open(tester, null, {
      _crossings: (Asked request) => _supplies(
        request.query['page'] == '2'
            ? [for (var id = 66; id < 91; id++) _outline(id)]
            : [for (var id = 41; id < 66; id++) _outline(id)],
        {
          'current_page': request.query['page'] == '2' ? 2 : 1,
          'total': 60,
          'last_page': 3,
          'directions': {'export': 20, 'undetermined': 40},
        },
      ),
    });

    List<(Object?, Object?)> read() => [
      for (final one in page.asked)
        if (one.path == _crossings && one.query['per_page'] != '1')
          (one.query['direction'], one.query['page']),
    ];

    // The window of this test is so tall that a page of rows does not fill it, and the next one comes by itself.
    expect(read(), [(null, '1'), (null, '2')]);
    // In the window of a phone it is read as the reader comes near the last row, and not before.
    tester.view.physicalSize = const Size(390, 844) * tester.view.devicePixelRatio;
    await page.settle();
    // Only the directions something took can be chosen, over the rows.
    await page.tap('Export');
    expect(read(), [(null, '1'), (null, '2'), ('export', '1')]);
    await tester.dragFrom(const Offset(180, 500), const Offset(0, -6000));
    await page.settle();

    // The second page lies under the last row of the first.
    await tester.scrollUntilVisible(
      find.textContaining('INV/SYN/66'),
      120,
      scrollable: find
          .byWidgetPredicate((one) => one is Scrollable && one.axisDirection == AxisDirection.down)
          .first,
    );
    expect(
      tester.getTopLeft(find.textContaining('INV/SYN/65')).dy,
      lessThan(tester.getTopLeft(find.textContaining('INV/SYN/66')).dy),
    );
    expect(read(), [(null, '1'), (null, '2'), ('export', '1'), ('export', '2')]);
  });

  testWidgets('names and amounts somebody may not see are said once to be withheld', (
    tester,
  ) async {
    final page = await _open(tester, null, {
      _crossings: _supplies(
        [
          for (final id in [41, 42])
            _outline(id, {
              'document': {
                ...(_outline(id)['document'] as Json),
                'counterparty': null,
                'amount': null,
              },
            }),
        ],
        {'names_withheld': true, 'amounts_withheld': true},
      ),
    });

    expect(page.times('Names are withheld.'), 1);
    expect(page.times('Amounts are withheld.'), 1);
    expect(page.lines.where(RegExp(r'0\.000|Not recorded').hasMatch), isEmpty);
  });

  testWidgets('each question has its own answer, and an open one says what is missing', (
    tester,
  ) async {
    final page = await _open(tester, _crossing('documents', 41), {
      '$_crossings/documents/41': _supply(),
    });
    await page.tap('Rules asked and what they read');

    _inOrder(page, ['Where it is taxed', 'Settled by the rules', 'Kuwait']);
    _inOrder(page, [
      'Customs and origin',
      'Not settled',
      'No answer yet',
      'Not recorded yet: where it was sent to.',
      'For somebody who may: Manage obligations.',
    ]);
    // Its two ways: what moved with the end nobody knows, and whose it was. Who says a place is told apart by its mark.
    _inOrder(page, [
      'Goods',
      'Sent from',
      'Not known',
      'Sent to',
      'Not known',
      'Supplier in',
      'Kuwait',
      'Customer in',
      'Recorded by a person',
      'From the books',
    ]);
    expect(
      find.bySemanticsLabel(RegExp('Supplier in.*Kuwait.*From the books', dotAll: true)),
      findsOneWidget,
    );
    // The one step it waits for names what is missing.
    _inOrder(page, [
      'Next step',
      'Not recorded: ',
      'This description has not been checked against a document.',
      'Correct the description',
      'Confirm the description',
    ]);
    _inOrder(page, ['Synthetic Cream 50 ml', 'SYN-9. Not classified']);
    expect(
      page.says('None. A duty follows only from an approved rule of the country concerned.'),
      isTrue,
    );
  });

  testWidgets('a description is corrected with what is known, and the rules are asked by somebody', (
    tester,
  ) async {
    final page = await _open(tester, _crossing('documents', 41), {
      '$_crossings/documents/41': _supply(),
      'POST $_crossings/documents/41/description': _supply(),
      'POST $_crossings/documents/41/determination': _supply(),
    });

    await page.tap('Correct the description');
    await page.tap('Sent to');
    await page.enter('Search', 'Emirates');
    await page.tap('United Arab Emirates');
    await page.tap('Save');
    await page.tap('Ask the rules again');

    final [[described, body], [asked, _]] = _written(page);
    expect(described, 'POST $_crossings/documents/41/description');
    // What the books say about the supplier was never typed by anybody, so it is not sent as if it
    // had been.
    expect(body, {'supply_kind': 'goods', 'destination_country': 'AE'});
    expect(asked, 'POST $_crossings/documents/41/determination');
  });

  testWidgets('what a model suggested stands apart, and is accepted or left out by a person', (
    tester,
  ) async {
    final page = await _open(tester, _crossing('documents', 41), {
      '$_crossings/documents/41': _supply({
        'proposals': [
          _described({'id': 8, 'destination_country': 'AE', 'provenance': 'ai_proposed'}),
        ],
      }),
      'POST $_crossings/records/8/confirmation': _supply(),
      'POST $_crossings/records/8/end': _supply(),
    });
    _inOrder(page, [
      'Suggested by a model',
      'No rule reads a suggestion until a person accepts it.',
      'Sent to: United Arab Emirates',
    ]);

    await page.tap('Accept');
    await page.enter('Checked against', 'Bill of lading SYN-2');
    await page.tap('Confirm');
    await page.tap('Leave out');
    await page.tap('Leave out');

    final [accepted, [left, _]] = _written(page);
    expect(accepted, [
      'POST $_crossings/records/8/confirmation',
      {'checked_against': 'Bill of lading SYN-2'},
    ]);
    expect(left, 'POST $_crossings/records/8/end');
  });

  testWidgets('an invoice leads to what crossed a border with it, for who may open the center', (
    tester,
  ) async {
    Future<LegalScreen> open(List<String> permissions, {String state = 'posted'}) => _open(
      tester,
      (auth, filters) =>
          RecordDetailScreen.invoice(auth: auth, id: 41, title: 'INV/SYN/41', filters: filters),
      {
        '/invoices/41': {
          'data': {
            'id': 41,
            'number': 'INV/SYN/41',
            'company_id': 1,
            'state': state,
            'payment_state': 'paid',
            'items': <Json>[],
            'currency': 'KWD',
            'currency_decimals': 3,
          },
        },
        '$_crossings/documents/41': _supply(),
      },
      permissions: permissions,
    );
    const words = 'What crossed a border, and what the rules say';

    final page = await open(['finance.view', 'sales.view', 'legal.view']);
    await page.tap(words);
    expect(page.says('Document INV/SYN/41'), isTrue);

    expect((await open(['finance.view', 'sales.view'])).says(words), isFalse);
    // A draft has crossed nothing yet.
    expect((await open(['finance.view', 'legal.view'], state: 'draft')).says(words), isFalse);
  });

  testWidgets('a period with no row says what it leaves out, and a kind what is missing in it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (auth, filters) => CrossBorderScreen(auth: auth, filters: filters),
      {
        _crossings: {
          ..._supplies(const [], {'names_withheld': true}),
          'classes': [
            {
              'id': 3,
              'title': 'Advice by telephone',
              'direction': 'undetermined',
              'effective_from': '2026-01-01',
              'effective_to': null,
              'countries': _nowhere,
              'missing': ['customer_country'],
            },
          ],
        },
      },
    );
    final said = page.lines.join('\n');
    expect(said, contains('7 more are between two parties in one country and are not listed.'));
    expect(
      said,
      contains('Names are withheld. They need the permission to see sensitive parties.'),
    );
    expect(said, contains('Not recorded: '));
  });

  testWidgets('whether the customer is a business is said to be open where nobody said it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (auth, _) => CrossingScreen(auth: auth, entity: 1, about: 'documents', id: 41),
      {
        '$_crossings/documents/41': _supply({
          'values': [
            {
              'field': 'supply_kind',
              'value': 'goods',
              'source': {'table': 'cross_border_facts', 'id': 3, 'provenance': 'asserted'},
            },
          ],
        }),
      },
    );
    expect(page.lines.join('\n'), contains('The customer is a business: not known'));
  });

  testWidgets('a supply leads back to the document it was read from, for who may open the books', (
    tester,
  ) async {
    Future<LegalScreen> open(List<String> permissions) => _open(
      tester,
      (auth, _) => CrossingScreen(auth: auth, entity: 1, about: 'documents', id: 41),
      {
        '$_crossings/documents/41': _supply(),
        '/invoices/41': {
          'data': {
            'id': 41,
            'number': 'INV/SYN/41',
            'company_id': 1,
            'state': 'posted',
            'payment_state': 'paid',
            'items': <Json>[],
            'currency': 'KWD',
            'currency_decimals': 3,
          },
        },
      },
      permissions: permissions,
    );
    const words = 'The document as the books hold it';

    final page = await open(['legal.view', 'finance.view', 'sales.view']);
    // Two names stand beside each other, and the one that is a company of the house says so.
    expect(page.says('Odoo company: First Trading'), isTrue);
    await page.tap(words);
    expect(page.asked.last.path, '/invoices/41');
    // It does not lead round to where the reader has just come from.
    expect(page.says('What crossed a border'), isFalse);

    expect((await open(['legal.view'])).says(words), isFalse);
  });

  // ─── What is sold ───

  testWidgets('the type in the books is not what something is for tax', (tester) async {
    const path = '$_crossings/classifications';
    final page = await _open(tester, _soldPage, {
      path: _kinds([_sold(null)]),
      'POST $path': _kinds([]),
    });
    _inOrder(page, ['Products with a kind on record', '0']);
    _inOrder(page, ['Synthetic Cream 50 ml', 'SYN-9. In the books: Combination', 'Not classified']);

    await page.tap('Classify');
    await page.tap('For tax and customs');
    await page.tap('Goods');
    await page.enter('Rests on', 'The customs tariff, heading SYN');
    await page.tap('Save');

    final [[address, body as Json]] = _written(page);
    expect(address, 'POST $path');
    expect(
      (body['product_id'], body['kind'], body['basis']),
      (9, 'goods', 'The customs tariff, heading SYN'),
    );
  });

  testWidgets('a company with no product says that, and not that a search found none', (
    tester,
  ) async {
    final page = await _open(tester, _soldPage, {'$_crossings/classifications': _kinds([])});

    _inOrder(page, ['Products with a kind on record', 'No products in its books']);
    expect(page.lines, isNot(contains('Nothing matches this search.')));
  });

  testWidgets('what has a kind is counted among all, narrows the rows, and the first without one '
      'waits only for whoever may say it', (tester) async {
    const path = '$_crossings/classifications';
    final said = {
      'id': 3,
      'kind': 'goods',
      'basis': 'A bottled product.',
      'legal_source_version_id': null,
      'provenance': 'asserted',
      'is_confirmed': false,
      'effective_from': '2026-01-01',
      'effective_to': null,
    };
    final answers = {
      path: _kinds([
        _sold(null),
        {..._sold(said), 'product_id': 10, 'name': 'Synthetic Wash'},
      ]),
    };

    final page = await _open(tester, _soldPage, answers);
    _inOrder(page, ['Products with a kind on record', '1 of 2', 'With a kind', 'Without one']);
    // What nobody confirmed stands open on what it rests on.
    _inOrder(page, ['Synthetic Wash', 'Stated, not confirmed', 'No accepted text cited']);
    expect(find.text('Classify'), findsWidgets);
    await page.tap('Without one');
    expect(page.asked.last.query['only'], 'unclassified');

    final reader = await _open(tester, _soldPage, answers, permissions: const ['legal.view']);
    expect(find.text('Classify'), findsNothing);
    expect(reader.lines, contains('Not classified'));
  });

  testWidgets('what the books call every product alike is said once under the rows', (
    tester,
  ) async {
    final page = await _open(tester, _soldPage, {
      '$_crossings/classifications': _kinds([
        _sold(null),
        {..._sold(null), 'product_id': 10, 'name': 'Synthetic Wash'},
      ]),
    });

    expect(page.lines.where((line) => line.contains('all of these: Combination')).length, 1);
    // The product that waits on the signal says it itself, since its row is not the one asked about there.
    expect(page.lines.where((line) => line.contains('In the books: Combination')).length, 1);
  });

  testWidgets('what the books call most products is said once, and the others say theirs', (
    tester,
  ) async {
    Json sold(int id, String? type) => {
      ..._sold(null),
      'product_id': id,
      'name': 'Product $id',
      'books_type': type,
    };
    Future<List<String>> lines(List<Json> rows) async =>
        (await _open(tester, _soldPage, {'$_crossings/classifications': _kinds(rows)})).lines;

    final most = await lines([sold(1, 'combo'), sold(2, 'combo'), sold(3, 'service')]);
    expect(
      most
          .where((line) => line.contains('In the books: Combination, where nothing else is said.'))
          .length,
      1,
    );
    // The one on the signal, the one that differs, and what holds for the others.
    expect(most.where((line) => line.contains('In the books:')).length, 3);

    // Where the books say nothing of one of them, no row is left to be taken for the usual one.
    final unsaid = await lines([sold(1, 'combo'), sold(2, 'combo'), sold(3, null)]);
    expect(unsaid.any((line) => line.contains('where nothing else is said')), isFalse);
    expect(unsaid.where((line) => line.contains('In the books: Combination')).length, 3);
  });

  // ─── Who is there ───

  testWidgets('a rule indicates exposure and never says that there is an establishment', (
    tester,
  ) async {
    final page = await _open(tester, _presencePage, {_presence: _presences(_exposed)});

    _inOrder(page, ['Countries for an adviser to look at', '1']);
    _inOrder(page, [
      'A taxable presence',
      'Needs a person',
      'A rule indicates exposure',
      'for a qualified adviser to say',
      'On record there',
      'People working there',
      'Sales team\n4 people, 190 days there',
    ]);
    // Nobody recorded whether there are premises or who signs, so neither is said.
    expect(
      page.lines.where(RegExp('No premises|Signs|There is (an|no) establishment').hasMatch),
      isEmpty,
    );
  });

  testWidgets('a party is ended on its last day, and what is learnt of it is sent', (tester) async {
    final page = await _open(tester, _partyPage, {
      ..._compared(
        null,
        _register([
          _party({'facts': <Json>[]}),
        ]),
      ),
      'POST $_parties/6/end': {'data': _party()},
      'POST $_parties/6/facts': {'data': _party()},
    });

    await page.tap('End');
    await page.tap('End');
    await page.tap('Record a fact');
    await page.tap('Kind');
    await page.tap('Whether income is its own');
    await page.tap('Income paid to it is its own');
    await page.tap('Yes');
    await page.tap('Save');

    final day = matches(r'^\d{4}-\d\d-\d\d$');
    expect(_written(page), [
      [
        'POST $_parties/6/end',
        {'last_day': day},
      ],
      [
        'POST $_parties/6/facts',
        {'kind': 'beneficial_owner', 'holds': true, 'effective_from': day},
      ],
    ]);
  });

  testWidgets('a window about one record of several says which one it is', (tester) async {
    Future<void> asks(LegalScreen page, String act, String title, String about) async {
      await page.tap(act);
      expect(page.lines[page.lines.lastIndexOf(title) + 1], about);
    }

    for (final (act, title) in const [
      ('Confirm', 'Confirm what was recorded'),
      ('End', 'End this record'),
    ]) {
      await asks(
        await _open(tester, _presencePage, {_presence: _presences(null)}),
        act,
        title,
        'People working there, Sales team, United Arab Emirates',
      );
      await asks(
        await _open(
          tester,
          _partyPage,
          _compared(
            null,
            _register([
              _party({
                'facts': [
                  {
                    'id': 4,
                    'kind': 'tax_residency',
                    'country_code': 'AE',
                    'holds': null,
                    'withheld': false,
                    'legal_document_id': null,
                    ..._stamp({'provenance': 'asserted', 'is_confirmed': false}),
                  },
                ],
              }),
            ]),
          ),
        ),
        act,
        title,
        'Resident for tax in United Arab Emirates',
      );
    }
  });

  testWidgets('a country nobody asked the rules about is not one with no exposure', (tester) async {
    final page = await _open(tester, _presencePage, {_presence: _presences(null)});

    expect(page.says('Nobody has asked the rules about this yet.'), isTrue);
    expect(page.lines.where(RegExp('no exposure', caseSensitive: false).hasMatch), isEmpty);
  });

  testWidgets(
    'a conclusion is asked for in its own words, and recorded with the approval of those',
    (tester) async {
      const said = {'conclusion': 'not_established', 'why': 'The adviser found no fixed place.'};

      var page = await _open(tester, _presencePage, {
        _presence: _presences(_exposed),
        'POST $_presence/answers/8/conclusion-request': {
          'data': {'approval_id': 77},
        },
      });
      await page.tap('Ask for approval');
      await page.tap('Conclusion');
      await page.tap('There is no establishment');
      await page.enter('Reasons', 'The adviser found no fixed place.');
      await page.tap('Send the request');
      expect(_written(page), [
        ['POST $_presence/answers/8/conclusion-request', said],
      ]);

      page = await _open(tester, _presencePage, {
        _presence: _presences({
          ..._exposed,
          'approval': {'id': 77, 'status': 'approved', 'asked': said},
        }),
        'POST $_presence/answers/8/conclusion': _presences(_exposed),
      });
      await page.tap('Record the conclusion');
      expect(page.says('What was approved: There is no establishment.'), isTrue);
      expect(page.says('The adviser found no fixed place.'), isTrue);
      await page.tap('Record the conclusion');
      expect(_written(page), [
        [
          'POST $_presence/answers/8/conclusion',
          {...said, 'approval_id': 77},
        ],
      ]);
    },
  );

  // ─── Related parties, and the ledger each side keeps ───

  testWidgets('the two ledgers stand side by side, and nothing is taken away from either', (
    tester,
  ) async {
    final page = await _open(tester, _partyPage, _compared());

    _inOrder(page, ['Entries that do not agree', '2']);
    _inOrder(page, [
      'The two ledgers',
      'Sold to them',
      '4,980.000',
      '2 entries',
      '1,890.000',
      '1 entry',
      'Difference',
      '3,090.000',
    ]);
    _inOrder(page, [
      'What does not agree',
      'INV/SYN/51',
      '3,000.000',
      'The other side: not found',
      'Nothing like it was found on the other side.',
      'INV/SYN/52',
      '1,980.000',
      'BILL/SYN/72',
      '1,890.000',
      'The amounts differ.',
      'One quotes the other’s number',
    ]);
    // A movement neither side recorded is not a row of noughts.
    expect(page.says('Bought from them'), isFalse);
    expect(page.says('Paid to them'), isFalse);
  });

  testWidgets('the other end of an entry is chosen by a person among those that miss one', (
    tester,
  ) async {
    final page = await _open(tester, _partyPage, {
      ..._compared(),
      'POST $_parties/6/pairs': _ledgers(),
    });

    // The last to press is the entry of the other side, whose missing end is one of ours.
    await page.tap('Pair it');
    await page.tap('The other end');
    await page.tap('INV/SYN/51, 26 Nov 2026, 3,000.000 KWD');
    await page.tap('Pair it');

    expect(_written(page), [
      [
        'POST $_parties/6/pairs',
        {'what': 'document', 'theirs': 73, 'ours': 51},
      ],
    ]);
  });

  testWidgets('a side that is not open is said once, and nothing of it is shown', (tester) async {
    final page = await _open(
      tester,
      _partyPage,
      _compared(
        _ledgers(
          sold: {
            'ours': _books('3000.000', 1),
            'theirs': null,
            'differences': null,
            'to_look_at': 0,
            'total': 1,
            'rows': [_pair(_entry(51, 'INV/SYN/51', '3000.000'), null, [])],
          },
          over: {
            'other_side': {'is_open': false, 'entity': null, 'link_id': null, 'purpose': null},
            'not_known': [
              {
                'side': 'theirs',
                'key': 'not_open',
                'text': 'The other side is not open to you.',
                'text_ar': 'الطرف الآخر غير متاح لك.',
              },
            ],
          },
        ),
      ),
    );

    _inOrder(page, ['Entries on this side', '1']);
    expect(page.times('The other side is not open to you.'), 1);
    expect(page.says('This entity’s ledger'), isTrue);
    expect(page.lines.where(RegExp('Difference|Not found|do not agree|Pair it').hasMatch), isEmpty);
  });

  testWidgets('a side that is open and names nobody is not known, and not a side with nothing', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _partyPage,
      _compared(
        _ledgers(
          sold: {
            'theirs': null,
            'differences': null,
            'to_look_at': 0,
            'total': 1,
            'rows': [_pair(_entry(51, 'INV/SYN/51', '4980.000'), null, [])],
          },
          over: {
            'not_known': [
              {
                'side': 'theirs',
                'key': 'nobody_is_named',
                'text': 'Nothing in their books names this entity.',
                'text_ar': 'لا يُسمّي أي قيد في دفاترهم هذا الكيان.',
              },
            ],
          },
        ),
      ),
    );

    _inOrder(page, ['The two ledgers', 'Sold to them', '4,980.000', 'Not known']);
    expect(page.says('Nothing in their books names this entity.'), isTrue);
    expect(page.says('Nothing recorded'), isFalse);
  });

  testWidgets('a party is related because somebody declared it, and it says what was checked', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _partiesPage,
      _registered([
        _party({'provenance': 'asserted', 'is_confirmed': false}),
      ]),
    );

    _inOrder(page, [
      'Related parties on the register',
      '1',
      'Second Trading FZ',
      'Common ownership',
      'Sold',
      '3,150.000',
      'Who has not been checked',
      '1 of them has not been checked against a document.',
      'Second Trading FZ',
      'Stated, not confirmed',
    ]);
    expect(
      page.says('No two entities are linked, so each ledger is shown from one side only.'),
      isTrue,
    );
  });

  testWidgets('a link between two entities waits for somebody else, and stands on their approval', (
    tester,
  ) async {
    Map<String, Object> asked(String status) => _registered(
      [_party()],
      links: _of([
        {
          'id': 3,
          'entities': [
            {'id': 1, 'name': 'First', 'name_ar': 'الأولى'},
            {'id': 2, 'name': 'Second', 'name_ar': 'الثانية'},
          ],
          'state': 'requested',
          'purpose': 'Agree the balances',
          'approval_id': 90,
          'approval': {'id': 90, 'status': status},
          'revoked_because': null,
        },
      ]),
    );

    var page = await _open(tester, _partiesPage, asked('pending'));
    _inOrder(page, ['First and Second', 'Waiting for approval', 'Agree the balances']);
    expect(page.says('Put in force'), isFalse);

    page = await _open(tester, _partiesPage, {
      ...asked('approved'),
      'POST /legal/intercompany-links/3/approval': _noLinks,
    });
    await page.tap('Put in force');
    await page.tap('Put in force');
    expect(_written(page), [
      [
        'POST /legal/intercompany-links/3/approval',
        {'approval_id': 90},
      ],
    ]);
  });

  testWidgets('a link can name an entity whose company is not selected', (tester) async {
    final page = await _open(tester, _partiesPage, {
      ..._registered(
        [_party()],
        links: {
          'data': <Json>[],
          'meta': {
            ..._note,
            'entities': [
              {'id': 1, 'name': 'First', 'name_ar': 'الأولى'},
              {'id': 2, 'name': 'Second', 'name_ar': 'الثانية'},
            ],
          },
        },
      ),
      'POST /legal/intercompany-links': (
        202,
        {
          'data': {'id': 4, 'approval_id': 91, 'payload_digest': 'x'},
        },
      ),
    });

    await page.tap('Ask for a link');
    await page.tap('The other');
    await page.tap('Second');
    await page.enter('What the link is for', 'Agree the balances');
    await page.tap('Send the request');

    expect(_written(page), [
      [
        'POST /legal/intercompany-links',
        {'legal_entity_id': 1, 'counterparty_legal_entity_id': 2, 'purpose': 'Agree the balances'},
      ],
    ]);
  });

  // ─── What was agreed ───

  testWidgets('what is still owed under an agreement and is not known says why', (tester) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(
        _loan({
          'worked_out': {
            ..._loan()['worked_out']! as Json,
            'outstanding': unavailable('missing_entry', 'One repayment has no amount.'),
          },
        }),
      ),
    });

    expect(page.says('Still owed at the end: One repayment has no amount.'), isTrue);
  });

  testWidgets('an agreement says what it lacks, what it came to and how, and whose file that is', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {_agreement: _of(_loan())});

    _inOrder(page, [
      'What it came to',
      'Interest for the period',
      '1,134.247',
      'Still owed at the end',
      '100,000.000',
      'What stands behind it',
      'Something is missing',
      'There is no signed agreement on file.',
      'What was agreed',
      '100,000.000 KWD',
      '4.5%',
      'Actual days over 365',
      'How it was worked out',
      'Simple interest at 4.5% a year.',
      '92 days',
      '1,134.247',
    ]);
    _inOrder(page, [
      'What proves it',
      'Signed agreement',
      'Not on file',
      'Attached from the other side, which is not open to you.',
    ]);
    expect(page.says('Nobody has worked it out for this agreement yet.'), isTrue);
    expect(page.says('Nobody has drawn up a file for its price.'), isTrue);
  });

  testWidgets('an amount somebody may not see leaves the entry behind, and is said once', (
    tester,
  ) async {
    final party = _party({
      'dealings': [
        {'flow': 'sold', 'currency': 'KWD', 'count': 2, 'amount': null},
      ],
    });
    final hidden = _entry(51, 'INV/SYN/51', null);
    final pages = <(_Page, Map<String, Object>, String)>[
      (
        _partyPage,
        _compared(
          _ledgers(
            sold: {
              'ours': _books(null, 2),
              'theirs': _books(null, 1),
              'differences': [
                {
                  'currency': 'KWD',
                  'difference': unavailable('permission', 'You may not see it.', 'لا يمكنك رؤيته.'),
                },
              ],
              'to_look_at': 1,
              'total': 1,
              'rows': [
                _pair(hidden, null, ['not_found_on_the_other_side']),
              ],
            },
            amountsWithheld: true,
          ),
          _register([party], {'amounts_withheld': true}),
        ),
        '2 entries',
      ),
      (
        _partiesPage,
        _registered(
          [party],
          meta: {'amounts_withheld': true},
          done: {
            'data': [
              {...hidden, 'flow': 'sold', 'party': _party()},
            ],
            'meta': {..._page, 'total': 1, 'amounts_withheld': true, ..._note},
          },
        ),
        '2 entries',
      ),
      (
        _agreementPage,
        {
          _agreement: _of(
            _loan({
              'amounts_withheld': true,
              'terms': {..._noTerms, 'annual_rate_percent': '4.5000'},
              'entries': [
                {...((_loan()['entries'] as List).first as Json), 'amount': null},
              ],
            }),
          ),
        },
        'Drawn',
      ),
    ];

    for (final (open, answers, stays) in pages) {
      final page = await _open(tester, open, answers);
      expect(page.times('Amounts are withheld.'), 1, reason: page.lines.join('\n'));
      expect(page.says(stays), isTrue);
      expect(
        page.lines.where(RegExp(r'^Withheld$|^Difference$|You may not see it').hasMatch),
        isEmpty,
      );
    }
  });

  testWidgets('nothing recorded under an agreement is not a fee of nought', (tester) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(
        _loan({
          'kind': 'management_fee',
          'terms': {..._noTerms, 'price_basis': 'cost_plus', 'price_rate_percent': '5.0000'},
          'entries': <Json>[],
          'may_enter': ['price_base'],
          'worked_out': {
            'from': '2026-10-01',
            'to': '2026-12-31',
            'total': unavailable(
              'no_activity',
              'Nothing was recorded under it in this period.',
              'لم يُسجَّل شيء بموجبه في هذه الفترة.',
            ),
            'outstanding': null,
            'stretches': <Json>[],
            'charges': <Json>[],
          },
        }),
      ),
    });

    _inOrder(page, ['Fee for the period', 'Not available']);
    expect(page.lines.where(RegExp(r'0\.000').hasMatch), isEmpty);
  });

  testWidgets('tax withheld shows each step to what is paid, with the rate and the article', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(_loan({'withholding': _withheld()})),
    });

    _inOrder(page, [
      'Tax withheld',
      'The treaty rate applies',
      'Before tax',
      '1,000.000',
      '15% of the amount before tax',
      '150.000',
      '100.000',
      'Tax withheld',
      '5% of the amount before tax',
      '50.000',
      'Left to pay',
      '950.000',
      'Example treaty, version 2020, article 12',
      'credits the tax (article 23)',
    ]);
  });

  testWidgets('a payment received says what comes back at home, by which rule, and what is lost', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {_agreement: _of(_received(_atHome()))});

    _inOrder(page, [
      'What Kuwait gives back',
      'Tax on it in Kuwait',
      '60.000',
      '10% of what is left after costs of 400.000 KWD',
      'The most that can come back',
      '100.000',
      'Comes back',
      '100.000',
      'Still due in Kuwait',
      '0.000',
      'Of that, off the tax on the rest of the profit',
      '40.000',
      'Does not come back',
      '50.000',
      'By the approved rule Credit for tax paid abroad (example).',
      'up to the tax here on the same income',
      'Taken as part of a profit taxed at one rate.',
    ]);

    final nothingLost = await _open(tester, _agreementPage, {
      _agreement: _of(
        _received(
          _atHome({'costs': null, 'off_the_rest': _sum('0.000'), 'not_given_back': _sum('0.000')}),
        ),
      ),
    });
    expect(nothingLost.says('10% of the payment'), isTrue);
    expect(nothingLost.says('Does not come back'), isFalse, reason: 'a line for nothing');
    expect(nothingLost.says('off the tax on the rest'), isFalse);
  });

  testWidgets('what nobody can know of it is said with its reason, never as an amount', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(
        _received(
          _atHome({
            ..._nothingSaid,
            'reasons': [
              {
                'key': 'no_approved_rule_gives_it_back',
                'names': <String>[],
                'text': 'No approved rule of Kuwait gives back tax paid in another country.',
                'text_ar': 'لا قاعدة معتمدة في الكويت تعيد ضريبة دُفعت في بلد آخر.',
              },
            ],
          }),
        ),
      ),
    });
    _inOrder(page, [
      'What Kuwait gives back',
      'No approved rule of Kuwait gives back tax paid in another country.',
    ]);
    for (final words in ['Comes back', 'Still due in Kuwait', 'By the approved rule']) {
      expect(page.says(words), isFalse, reason: words);
    }

    // Without the right to estimates the rule stays and its amounts go.
    final reader = await _open(tester, _agreementPage, {
      _agreement: _of(
        _received(
          _atHome({..._nothingSaid, 'rule': _atHome()['rule'], 'says': _atHome()['says']}),
          {'figures_withheld': true, 'gross': null, 'withheld': null, 'net': null},
        ),
      ),
    });
    expect(reader.says('By the approved rule Credit for tax paid abroad (example).'), isTrue);
    expect(reader.says('Comes back'), isFalse);
    expect(reader.says('Taken as part of'), isFalse, reason: 'nothing was worked out');
  });

  testWidgets('what it cost to earn is asked for a payment received, and for no other', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(_received(_atHome())),
      'POST $_agreement/withholding': _of(_received(_atHome())),
    });
    await page.tap('Work it out again');
    await page.enter('Amount before tax (KWD)', '1000');
    await page.enter('What it cost to earn (KWD)', '400');
    await page.tap('Work out the tax');

    final [[address, body as Json]] = _written(page);
    expect(address, 'POST $_agreement/withholding');
    expect((body['gross'], body['costs']), ('1000', '400'));

    for (final ours in [true, null]) {
      final paid = await _open(tester, _agreementPage, {
        _agreement: _of(_loan({'we_pay': ours, 'withholding': _withheld()})),
      });
      await paid.tap('Work it out again');
      expect(paid.says('Amount before tax'), isTrue);
      expect(paid.says('What it cost to earn'), isFalse);
    }
  });

  testWidgets('without an approved rate no tax is stated, and no treaty on record is not none', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(
        _loan({
          'withholding': _withheld({
            for (final figure in ['gross', 'withholding', 'relief', 'withheld', 'net'])
              figure: null,
            'domestic_rate': null,
            'applied_rate': null,
            'status': 'undetermined',
            'outcome': null,
            'reasons': [
              {
                'key': 'no_rate',
                'names': <String>[],
                'text': 'No approved rule gives a rate for this payment.',
                'text_ar': 'لا تنصّ أي قاعدة معتمدة على نسبة لهذه الدفعة.',
              },
            ],
            'treaty': {'standing': 'none_on_record', 'title': null, 'residence_relief': null},
          }),
        }),
      ),
    });

    _inOrder(page, [
      'Tax withheld',
      'Not settled',
      'No answer yet',
      'No approved rule gives a rate for this payment.',
      'No treaty between the two countries is on record here. That does not mean there is none.',
    ]);
    expect(page.lines.where(RegExp('Before tax|Left to pay').hasMatch), isEmpty);
  });

  testWidgets('an entry is a record of what happened, and taking it out is asked twice', (
    tester,
  ) async {
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(_loan()),
      'POST $_agreement/entries': _of(_loan()),
      'DELETE $_agreement/entries/1': _of(_loan()),
    });

    await page.tap('Record an entry');
    await page.tap('Drawn');
    await page.tap('Repaid');
    await page.enter('Amount (KWD)', '20000');
    await page.tap('Save');
    // What can be done to an entry lies under it.
    await page.tap('Drawn');
    await page.tap('Take out');
    expect(_written(page), hasLength(1));
    await page.tap('Take out');

    final [[address, body as Json], [removed, _]] = _written(page);
    expect(address, 'POST $_agreement/entries');
    expect((body['kind'], body['amount']), ('repayment', '20000'));
    expect(removed, 'DELETE $_agreement/entries/1');
  });

  // ─── The file that explains a price ───

  testWidgets('a pricing file explains what the books hold, and what nobody stated is said', (
    tester,
  ) async {
    final list = await _open(tester, _filesPage, {
      _files: _of([
        _file(),
        _file({'id': 20, 'version': 0, 'state': 'superseded'}),
      ]),
    });
    _inOrder(list, [
      'Files nobody has approved',
      '1',
      'Out of 1 file for this period.',
      'Goods',
      'A draft',
      'Second Trading FZ. Version 1',
      'Resale price, 22.5%',
    ]);

    final page = await _open(tester, _filePage, {'$_files/21': _wholeFile()});
    _inOrder(page, [
      'Goods',
      'Second Trading FZ',
      'Result tested',
      '22.5%',
      'Range found',
      'A draft',
      'Version 1. Drawn up by Owner on 20 Dec 2026.',
      'Resale price',
      'Side tested',
      'Not stated',
      'Conclusion',
      'Not stated',
      'Sold',
      '3,000.000',
      '1 entry',
      'INV/SYN/51',
      'A file for related prices',
      'A file is required',
    ]);
    // The range is drawn under the result, and told to whoever hears the page.
    expect(find.bySemanticsLabel(RegExp('18%.*26%', dotAll: true)), findsOneWidget);
  });

  testWidgets('who may only read is told what a pricing file is for, and reads its conclusion', (
    tester,
  ) async {
    final none = await _open(
      tester,
      _filesPage,
      {
        _files: {
          'data': <Json>[],
          'meta': {
            'note': 'It explains a price the books already hold.',
            'note_ar': 'يشرح سعراً موجوداً في الدفاتر.',
          },
        },
      },
      permissions: const ['legal.view'],
    );
    _inOrder(none, [
      'Files nobody has approved',
      'No file covers this period.',
      'Transfer pricing files',
      'It explains a price the books already hold.',
    ]);

    final page = await _open(
      tester,
      _filePage,
      {
        '$_files/21': _wholeFile({'conclusion': 'The price is that of others.'}),
      },
      permissions: const ['legal.view'],
    );
    _inOrder(page, ['Range found', 'Conclusion', 'The price is that of others.', 'A draft']);
  });

  // Whoever typed the name of an agreement often named the other side in it.
  testWidgets('an agreement goes by its kind for who may not be told whom it is with', (
    tester,
  ) async {
    final nameless = _loan({
      'title': null,
      'title_withheld': true,
      'party': {'id': 6, 'name': null},
    });
    final about = {
      'category': 'loan',
      'party': {'id': 6, 'name': null},
      'arrangement': {'id': 12, 'title': null, 'title_withheld': true},
    };

    final list = await _open(tester, _agreementsPage, {
      '/legal/entities/1/arrangements': {
        'data': [nameless],
        'meta': {'to_review': 1, 'names_withheld': true, ..._note},
      },
    });
    _inOrder(list, ['Names are withheld.', 'Loan', 'A related party']);
    expect(list.lines.where((line) => line.contains('null')), isEmpty);

    final files = await _open(tester, _filesPage, {
      _files: _of([_file(about)]),
    });
    _inOrder(files, ['Loan', 'A related party']);
    final file = await _open(tester, _filePage, {'$_files/21': _wholeFile(about)});
    _inOrder(file, ['Loan', 'A related party', 'What it is about', 'Loan']);

    // They may correct the rest of it, and its name stays as it is on record.
    final page = await _open(tester, _agreementPage, {
      _agreement: _of(nameless),
      'PATCH $_agreement': _of(nameless),
      _parties: _register([
        _party({'name': null, 'name_withheld': true, 'entity': null}),
      ]),
      '/legal/entities/1': _of({'id': 1, 'facts': <Json>[]}),
    });
    _inOrder(page, ['Loan', 'What stands behind it']);
    await page.tap('Correct the terms');
    expect(page.says('Name of the agreement'), isFalse);
    await page.enter('Rate a year (%)', '6');
    await page.tap('Save');

    final [[address, body as Json]] = _written(page);
    expect(address, 'PATCH $_agreement');
    expect((body['annual_rate_percent'], body.containsKey('title')), ('6', false));
  });

  testWidgets('a file whose books have moved, or that no rule asks for, says so', (tester) async {
    final page = await _open(tester, _filePage, {
      '$_files/21': _wholeFile({
        'has_drifted': true,
        'rules': <Json>[],
        'transactions': <Json>[],
        'totals': <Json>[],
        'transactions_left_out': 2,
      }),
    });

    _inOrder(page, [
      'The books or the rules have changed since it was drawn up.',
      'No approved rule of this entity’s country asks for a file, so it cannot be approved yet.',
      'Nothing of this kind was recorded with this party in the period.',
      '2 transactions of companies you cannot open are left out.',
    ]);
  });

  testWidgets('a file that has moved is read afresh from the piece that asks for a hand', (
    tester,
  ) async {
    final page = await _open(tester, _filePage, {
      '$_files/21': _wholeFile({'has_drifted': true}),
      'PATCH $_files/21': _wholeFile(),
    });
    expect(find.widgetWithText(FilledButton, 'Change the argument'), findsOneWidget);
    expect(page.says('Ask for approval'), isTrue);

    await page.tap('Change the argument', first: true);
    await page.tap('Save');
    expect(_written(page).single.first, 'PATCH $_files/21');
  });

  testWidgets('what nobody stated of a range is a gap in the argument', (tester) async {
    final page = await _open(tester, _filePage, {
      '$_files/21': _wholeFile({'tested_result': null}),
    });
    _inOrder(page, ['Result tested', 'Not stated', 'The argument', '18% to 26%']);
  });

  testWidgets('a sum of a file is said beside one that is not known', (tester) async {
    final page = await _open(tester, _filePage, {
      '$_files/21': _wholeFile({
        'totals': [
          {'flow': 'sold', 'currency': 'KWD', 'count': 1, 'amount': _sum('4100.000')},
          {'flow': 'bought', 'currency': 'KWD', 'count': 2, 'amount': null},
        ],
      }),
    });

    expect(page.says('4,100.000'), isTrue, reason: '${page.lines}');
    expect(page.says('2 entries'), isTrue);
  });

  testWidgets('files of the same days say them once', (tester) async {
    final page = await _open(tester, _filesPage, {
      _files: _of([
        for (var id = 21; id < 25; id++) _file({'id': id}),
        _file({'id': 25, 'period_from': '2026-07-01', 'period_to': '2026-09-30'}),
      ]),
    });
    int times(String words) => page.lines.where((line) => line.contains(words)).length;

    expect(page.says('Period: 1 Oct 2026 – 31 Dec 2026, where nothing else is said.'), isTrue);
    expect(times('1 Oct 2026'), 2, reason: 'on the first draft, and once over the others');
    expect(times('1 Jul 2026'), 1);
  });

  testWidgets('a file is approved by the number of its own approval, and its argument goes whole', (
    tester,
  ) async {
    final page = await _open(tester, _filePage, {
      '$_files/21': _wholeFile({
        'approval': {'id': 88, 'status': 'approved'},
      }),
      'POST $_files/21/approval': _wholeFile(),
      'PATCH $_files/21': _wholeFile(),
    });

    await page.tap('Record the approval');
    await page.tap('Record the approval');
    await page.tap('Change the argument');
    await page.enter('Conclusion', 'Inside the range.');
    await page.tap('Save');

    final [approved, [changed, body as Json]] = _written(page);
    expect(approved, [
      'POST $_files/21/approval',
      {'approval_id': 88},
    ]);
    expect(changed, 'PATCH $_files/21');
    expect(
      (body['method'], body['tested_result'], body['conclusion']),
      ('resale_price', '22.5', 'Inside the range.'),
    );
  });

  // ─── Treaties ───

  testWidgets('a pair of countries nobody looked at is not a pair without a treaty', (
    tester,
  ) async {
    final page = await _open(tester, _treatiesPage, _looked('none_on_record', []));

    _inOrder(page, [
      'Countries with a treaty in force on record',
      '0',
      'Out of 1 other country on record.',
      'Nobody has looked',
      'United Arab Emirates',
      'What the page rests on.',
      'No treaty is on record.',
      'Record a treaty',
    ]);
    await page.tap('Record a treaty');
    _inOrder(page, ['Title', 'Short code', 'Countries it binds']);
  });

  testWidgets('what is to be done next of the treaties stands where their ways cannot be read', (
    tester,
  ) async {
    var page = await _open(tester, _treatiesPage, {
      ..._looked('none_on_record', []),
      '/legal/treaties/coverage': 500,
    });
    _inOrder(page, ['No treaty is on record.', 'Record a treaty']);
    await page.tap('Record a treaty');
    expect(page.says('Short code'), isTrue);

    page = await _open(tester, _treatiesPage, {
      ..._looked('in_force', [
        _version({'id': 3, 'version_label': '2199', 'state': 'draft'}),
      ]),
      '/legal/treaties/coverage': 500,
    });
    _inOrder(page, ['A draft', '2199', 'Open the treaty', 'Treaties on record']);
  });

  testWidgets('a treaty in force stands with its rates, and the version that waits leads to its '
      'page', (tester) async {
    Map<String, Object> answers() {
      final looked = _looked('in_force', [
        _version(),
        _version({
          'id': 3,
          'version_label': '2199',
          'state': 'draft',
          'effective_from': '2199-01-01',
        }),
      ]);
      final coverage = looked['/legal/treaties/coverage']! as Json;

      return {
        ...looked,
        '/legal/treaties/coverage': {
          'data': [
            {
              'country': _emirates,
              'coverage': 'in_force',
              'treaties': [
                {
                  'treaty_id': 1,
                  'title': 'Example treaty',
                  'title_ar': 'معاهدة مثال',
                  ..._version(),
                },
              ],
            },
          ],
          'meta': {
            ...coverage['meta'] as Json,
            'counts': {'in_force': 1, 'recorded_and_not_in_force': 0, 'none_on_record': 0},
          },
        },
      };
    }

    var page = await _open(tester, _treatiesPage, answers());
    _inOrder(page, [
      'Countries with a treaty in force on record',
      '1',
      'Kuwait',
      'United Arab Emirates',
      'In force',
      'A draft',
      '2199',
      'Example treaty',
      'From 1 Jan 2199',
      'Open the treaty',
      'Treaties on record',
      'Example treaty',
      'Kuwait, United Arab Emirates',
      'Dividend',
      '5%',
      'if at least 25% is held',
      'Record a treaty',
    ]);
    await page.tap('Open the treaty');
    expect(page.says('Mark as checked'), isTrue);

    // The country at the end of the way opens what was agreed with it.
    page = await _open(tester, _treatiesPage, answers());
    await page.tap('United Arab Emirates', first: true);
    expect(page.says('Mark as checked'), isTrue);

    // The country it is seen from is chosen in the frame, and asked about.
    page = await _open(tester, _treatiesPage, answers());
    await page.tap('Kuwait', first: true);
    await page.tap('United Arab Emirates');
    expect(
      page.asked
          .lastWhere((one) => one.path == '/legal/treaties/coverage')
          .query['jurisdiction_id'],
      '2',
    );
  });

  testWidgets('the rates run from version to version, and a payment only one of them knows leaves '
      'its place open', (tester) async {
    final page = await _open(tester, _treatyPage, {
      '/legal/treaties': _treaties([
        _version({
          'id': 3,
          'version_label': '2199',
          'state': 'draft',
          'effective_from': '2199-01-01',
          'rates': [
            {...(_version()['rates'] as List<Json>).single, 'rate_percent': '2.5000'},
            {
              'payment_kind': 'royalty',
              'article': '12',
              'rate_percent': '7.0000',
              'minimum_shareholding_percent': null,
              'requires_beneficial_owner': false,
              'condition_note': null,
            },
          ],
        }),
        _version(),
        _version({'id': 1, 'version_label': '2001', 'state': 'withdrawn', 'notes': 'Taken back.'}),
      ]),
    });

    _inOrder(page, [
      'Example treaty',
      'In force',
      'Since 1 Jan 2020',
      'A draft',
      'From 1 Jan 2199',
      'Dividend',
      'article 10',
      '5%',
      '2.5%',
      'Royalty',
      'article 12',
      '7%',
      'Mark as checked',
      'Change the draft',
      'Versions',
      '2001',
      'Withdrawn',
      'Add a version',
    ]);
    expect(page.says('Taken back.'), isFalse);
    await page.tap('2001');
    expect(page.says('Taken back.'), isTrue);

    await page.tap('Add a version');
    _inOrder(page, ['Example treaty', 'Name of this version', 'Rates', 'Relief and note']);
  });

  testWidgets('an entity in a part of a country is looked at from the whole of it', (tester) async {
    const dubai = <String, dynamic>{
      'id': 3,
      'code': 'AE-DU',
      'level': 'emirate',
      'country_code': 'AE',
      'name': 'Dubai',
      'name_ar': 'دبي',
    };
    final page = await _open(
      tester,
      _treatiesPage,
      {
        ..._looked('none_on_record', [_version()]),
        '/legal/jurisdictions': {
          'data': [
            _kuwait,
            _emirates,
            {...dubai, 'parent': _emirates},
          ],
        },
      },
      entities: legalEntities([
        {'jurisdiction': dubai},
      ]),
    );

    expect(
      [
        for (final one in page.asked)
          if (one.path == '/legal/treaties/coverage') one.query['jurisdiction_id'],
      ],
      ['2'],
    );
  });

  testWidgets('a rate is read with its article and its conditions, from a version that says '
      'how far it has come', (tester) async {
    final page = await _open(tester, _treatyPage, {
      '/legal/treaties': _treaties([
        _version(),
        _version({
          'id': 3,
          'version_label': '2199',
          'state': 'draft',
          'effective_from': '2199-01-01',
          'source': null,
        }),
      ]),
    });

    _inOrder(page, [
      'Example treaty',
      'In force',
      'Since 1 Jan 2020',
      'A draft',
      'From 1 Jan 2199',
      'Dividend',
      'article 10, if at least 25% is held, if the income is the recipient’s own',
      '5%',
      'Tax paid abroad is credited (article 23)',
      '2199',
      'No text cited',
      'Versions',
    ]);
    await page.tap('2020');
    _inOrder(page, [
      'Versions',
      '2020',
      'Since 1 Jan 2020',
      'Example gazette',
      'Tax paid abroad is credited (article 23)',
      'Dividend',
      'article 10, if at least 25% is held, if the income is the recipient’s own',
      '5%',
      'Withdraw',
    ]);
  });

  testWidgets('a version is checked, approved by somebody else and put in force, step by step', (
    tester,
  ) async {
    const steps = '/legal/treaties/1/versions/3';
    Map<String, Object> at(Json over) => {
      '/legal/treaties': _treaties([
        _version({'id': 3, ...over}),
      ]),
    };

    var page = await _open(tester, _treatyPage, {
      ...at({'state': 'draft'}),
      'POST $steps/verification': <String, dynamic>{},
    });
    expect(page.lines.where(RegExp('Put in force|Ask for approval').hasMatch), isEmpty);
    await page.tap('Mark as checked');
    await page.tap('Mark as checked');
    expect(_written(page).single.first, 'POST $steps/verification');

    page = await _open(tester, _treatyPage, {
      ...at({
        'state': 'verified',
        'approval': {'id': 91, 'status': 'approved'},
      }),
      'POST $steps/activation': <String, dynamic>{},
    });
    await page.tap('Put in force');
    await page.tap('Put in force');
    expect(_written(page), [
      [
        'POST $steps/activation',
        {'approval_id': 91},
      ],
    ]);
  });

  testWidgets('each entity owes its own, and nothing is stated for them all', (tester) async {
    final page = await _open(
      tester,
      _comparedPage,
      {
        _sideBySide: _beside([_owes(1), _sister()]),
      },
      permissions: const [..._owner, 'reports.view_combined'],
    );

    expect(page.asked.firstWhere((one) => one.path == _sideBySide).query['entities'], 'all');
    // The one with something late is named again where the work begins, and nowhere else.
    expect(page.times('First Trading Company W.L.L.'), 2);
    expect(page.times('Second Trading FZ-LLC'), 1);
    expect(page.says('One planned entity is not here. It owes nobody anything yet.'), isTrue);
    await page.tap('How to read this page');
    expect(page.says('What the page rests on.'), isTrue);
    await _unfold(page, 'First Trading Company W.L.L.');
    await _unfold(page, 'Second Trading FZ-LLC');
    for (final said in const [
      'Kuwait, KWD',
      'United Arab Emirates, AED',
      '120.500 KWD',
      '880.25 AED',
      '15.000 KWD',
      '7.00 AED',
      '900.50 AED',
      'An estimate is not on a return.',
      'One planned entity is not here. It owes nobody anything yet.',
    ]) {
      expect(page.says(said), isTrue, reason: '$said is not in:\n${page.lines.join('\n')}');
    }
    // A label that calls a figure an estimate is not followed by a mark that says it again.
    // It stands with its figure under the first, and under the second among what is not available.
    expect(page.times('Estimated sales tax'), 2);
    await page.tap('Why some figures are missing');
    expect(page.times('Estimated sales tax'), 3);
    expect(page.lines.contains('Estimate'), isFalse);
    // Neither what the two come to, nor a word for it.
    expect(page.lines.where((line) => RegExp(r'1,000\.75|22\.00|^Total').hasMatch(line)), isEmpty);
  });

  testWidgets('what could not be counted is told from nought, and nobody is said to be in time', (
    tester,
  ) async {
    final uncounted = _missing('not_permitted', 'It needs the permission “View duties”.', '');
    Json none(int id, String name) => _owes(id, {
      'name': name,
      'duties': {'in_breach': _counted(0), 'overdue': _counted(0), 'unknown': _counted(0)},
      'questions_open': _counted(0),
    });
    final unknown = _owes(3, {
      'name': 'Third Trading Company W.L.L.',
      'duties': {'in_breach': uncounted, 'overdue': uncounted, 'unknown': uncounted},
      'questions_open': uncounted,
    });

    final mixed = await _open(tester, _comparedPage, {
      _sideBySide: _beside([none(1, 'First Trading Company W.L.L.'), unknown]),
    });
    expect(mixed.lines.join('|'), contains('First Trading Company W.L.L.|Kuwait, KWD|0|Third'));
    expect(
      mixed.lines.join('|'),
      contains('Third Trading Company W.L.L.|Kuwait, KWD|Not available|'),
    );
    expect(mixed.says('Nothing is late'), isFalse);
    // Beside its name, and where the work would begin.
    expect(mixed.times('Not available'), 2);
    await _unfold(mixed, 'Third Trading Company W.L.L.');
    expect(mixed.times('Not available'), 3);

    final known = await _open(tester, _comparedPage, {
      _sideBySide: _beside([none(1, 'First Trading Company W.L.L.')]),
    });
    expect(known.says('Nothing is late'), isTrue);

    final more = await _open(tester, _comparedPage, {
      _sideBySide: _beside([none(1, 'First Trading Company W.L.L.')], {'last_page': 2}),
    });
    expect(more.says('Nothing is late'), isFalse);
  });

  testWidgets('each reason a figure is missing is said once, when it is asked for', (tester) async {
    final page = await _open(tester, _comparedPage, {
      _sideBySide: _beside([_owes(1), _sister()]),
    });

    // What no entity has a figure for has no line of its own.
    expect(page.lines.where((line) => line.contains('Estimated payroll tax')), isEmpty);
    expect(page.says('No payroll is read here.'), isFalse);

    await page.tap('Why some figures are missing');
    expect(page.times('No payroll is read here.'), 1);
    expect(page.lines.where((line) => line.contains('Estimated payroll tax')), hasLength(1));
    // One that only one of them lacks names it. One they all lack names none of them.
    expect(page.times('No company’s books are linked to it.'), 1);
    expect(page.times('Second Trading FZ-LLC'), 2);
    expect(page.times('First Trading Company W.L.L.'), 2);
  });

  testWidgets('what the reader may not see is said without being asked', (tester) async {
    final page = await _open(tester, _comparedPage, {
      _sideBySide: _beside([
        _owes(1, {
          'sales_tax': {
            'recorded': _missing('not_permitted', 'It needs the permission “View tax”.', ''),
            'estimated': estimate('131.250'),
          },
        }),
      ]),
    });

    expect(page.times('Net sales tax on record'), 1);
    expect(page.times('It needs the permission “View tax”.'), 1);
  });

  testWidgets('without the permission to combine, only what is before the reader is asked for', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _comparedPage,
      {
        _sideBySide: _beside([_owes(1)], {'planned_left_out': 0}),
      },
      permissions: const ['legal.view'],
    );

    expect(
      page.asked.firstWhere((one) => one.path == _sideBySide).query.containsKey('entities'),
      isFalse,
    );
    expect(
      page.says(
        'To set the entities of several companies beside each other takes the permission to combine companies.',
      ),
      isTrue,
    );
    expect(page.lines.where((line) => line.contains('planned')), isEmpty);
  });

  testWidgets('more entities are asked for a page at a time, and a figure opens its own entity', (
    tester,
  ) async {
    final page = await _open(tester, _comparedPage, {
      _sideBySide: (Asked request) => request.query['page'] == '2'
          ? _beside([_sister()], {'current_page': 2, 'last_page': 2, 'total': 2})
          : _beside([_owes(1)], {'last_page': 2, 'total': 2}),
      '/legal/entities/1/tax-position': 403,
    });

    expect(page.says('Second Trading FZ-LLC'), isFalse);
    await page.tap('Load more');
    expect(page.says('Second Trading FZ-LLC'), isTrue);
    expect(page.says('First Trading Company W.L.L.'), isTrue);

    // The company of the second one is not selected, so its page would show another entity.
    await _unfold(page, 'Second Trading FZ-LLC');
    await page.tap('Net sales tax on record');
    expect(page.asked.map((one) => one.path), isNot(contains(endsWith('/tax-position'))));

    await _unfold(page, 'First Trading Company W.L.L.');
    final ours = find.text('Net sales tax on record').first;
    await tester.ensureVisible(ours);
    await tester.tap(ours);
    await page.settle();
    expect(page.asked.map((one) => one.path), contains('/legal/entities/1/tax-position'));
  });

  // ─── Everybody ───

  final everyPage = <String, (_Page?, Map<String, Object>, String)>{
    'the supplies': (
      null,
      {
        _crossings: _supplies([_outline(41)]),
      },
      'توريدات لم يُحسم اتجاهها',
    ),
    'a supply': (
      _crossing('documents', 41),
      {'$_crossings/documents/41': _supply()},
      'الجمارك والمنشأ',
    ),
    'what is sold': (
      _soldPage,
      {
        '$_crossings/classifications': _kinds([_sold(null)]),
      },
      'منتجات سُجِّل نوعها',
    ),
    'presence': (_presencePage, {_presence: _presences(_exposed)}, 'بلدان تحتاج إلى مستشار'),
    'the parties': (_partiesPage, _registered([_party()]), 'أطراف ذات علاقة في السجل'),
    'a party': (_partyPage, _compared(), 'الحسابان جنباً إلى جنب'),
    'the agreements': (
      _agreementsPage,
      {
        '/legal/entities/1/arrangements': {
          'data': [_loan()],
          'meta': {
            'to_review': 1,
            'kinds': <Json>[],
            'names_withheld': false,
            'amounts_withheld': false,
            ..._note,
          },
        },
      },
      'اتفاقات ينقصها شيء',
    ),
    'an agreement': (
      _agreementPage,
      {
        _agreement: _of(_loan({'withholding': _withheld()})),
      },
      'حالة ملفه',
    ),
    'an agreement we are paid under': (
      _agreementPage,
      {
        _agreement: _of(
          _received(
            _atHome({
              'reasons': [
                {
                  'key': 'the_costs_of_earning_it_are_not_given',
                  'names': <String>[],
                  'text': 'Costs of 400.000 KWD are taken off first.',
                  'text_ar': 'تُخصم أولاً تكاليف قدرها 400.000 KWD.',
                },
              ],
            }),
          ),
        ),
      },
      'تُخصم أولاً تكاليف',
    ),
    'the pricing files': (
      _filesPage,
      {
        _files: _of([_file()]),
      },
      'ملفات لم يعتمدها أحد',
    ),
    'a pricing file': (_filePage, {'$_files/21': _wholeFile()}, 'الحجة'),
    'the treaties': (
      _treatiesPage,
      _looked('in_force', [_version()]),
      'بلدان لها معاهدة سارية مسجَّلة',
    ),
    'a treaty': (
      _treatyPage,
      {
        '/legal/treaties': _treaties([
          _version(),
          _version({'id': 3, 'state': 'draft'}),
        ]),
      },
      'تُحتسب الضريبة المدفوعة في الخارج',
    ),
    'the entities compared': (
      _comparedPage,
      {
        _sideBySide: _beside([_owes(1), _sister()]),
      },
      'ما على كل كيان',
    ),
  };

  testWidgets('who may only read is offered nothing to press on any of them', (tester) async {
    final writes = RegExp(
      '^(Describe|Correct|Confirm|Classify|Record (a|an|the) |Ask|Accept|Leave out|End|Declare|'
      'Pair|Undo|Take|Attach|Detach|Work|Draw|Change|Save|Mark|Put|Add|Withdraw|Approve)',
    );

    for (final MapEntry(key: name, value: (page, answers, _)) in everyPage.entries) {
      final opened = await _open(tester, page, answers, permissions: ['legal.view']);
      expect(
        [
          for (final button in tester.widgetList<ButtonStyleButton>(
            find.byWidgetPredicate((widget) => widget is ButtonStyleButton),
          ))
            if (button.child case final Text label when writes.hasMatch('${label.data}'))
              label.data,
        ],
        isEmpty,
        reason: '$name offers something to a reader',
      );
      expect(opened.lines, isNotEmpty);
    }
  });

  testWidgets('who may not open the center is told so, and not that nothing crossed a border', (
    tester,
  ) async {
    final page = await _open(tester, null, {_crossings: 403});

    expect(page.says('Not permitted'), isTrue);
    expect(page.says('No document in this period'), isFalse);
  });

  group('in Arabic nothing is left in English, turned round or cut, at large text', () {
    for (final MapEntry(key: name, value: (page, answers, says)) in everyPage.entries) {
      testWidgets(name, (tester) async {
        final opened = await openLegalScreen(
          tester,
          LegalModule.crossBorder,
          page: page,
          answers: answers,
          permissions: _owner,
          entities: legalEntities([
            {'jurisdiction': _kuwait},
          ]),
          locale: 'ar',
          textScale: 1.5,
        );
        for (final part in const ['القواعد التي سُئلت وما قرأته', 'كيف حُسب']) {
          if (opened.lines.contains(part)) await opened.tap(part);
        }

        expect(opened.says(says), isTrue, reason: opened.lines.join('\n'));
        expect(opened.driftingFigures(), isEmpty);
        expect(opened.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
        // What is in Latin letters is what somebody else wrote, or a number they gave.
        expect(
          opened.lines.where(
            (line) =>
                !RegExp('[\u0600-\u06ff]').hasMatch(line) &&
                RegExp('[A-Za-z]{2}').hasMatch(
                  line.replaceAll(
                    RegExp(
                      r'(INV|BILL)/SYN/\d+|Example \w+|Synthetic Cream 50 ml|SYN-9|KWD|AED|'
                      'Second Trading FZ|First Trading|Working capital loan|Sales team',
                    ),
                    '',
                  ),
                ),
          ),
          isEmpty,
        );
        expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
      });
    }
  });
}
