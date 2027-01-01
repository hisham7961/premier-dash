/// Products and their markets on a handset: that nothing reads as allowed which nobody recorded,
/// that a proposal is not a verdict, and that a person's details stay with those who may see them.
///
/// The answers are the ones the web's `productPages.test.mjs` reads.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, ActKind;
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/product_cases_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/product_file_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/product_makers_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/product_markets_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

const _owner = [
  'legal.view',
  'legal.manage_documents',
  'legal.manage_obligations',
  'legal.approve_actions',
  'legal.view_sensitive_parties',
  'legal.view_adverse_events',
];

const _kuwait = {'id': 1, 'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت'};
const _oman = {'id': 2, 'code': 'OM', 'name': 'Oman', 'name_ar': 'عُمان'};

// ─── What the server answers ───

Json _status([Json over = const {}]) => {
  'status': 'registered',
  'permits_marketing': true,
  'reason': 'An approved registration is in force.',
  'reason_ar': 'يوجد تسجيل معتمد نافذ.',
  'caveats': <Json>[],
  'expires_on': '2028-02-15',
  'holder_name': 'Example holder',
  'holder_is_recorded': true,
  ...over,
};

Json _asks([Json over = const {}]) => {
  'rule_id': 1,
  'rule_key': 'fixture.product.first',
  'rule_version_id': 11,
  'title': 'Registration before sale',
  'title_ar': 'التسجيل قبل البيع',
  'subject': 'registration',
  'requirement': 'market_registration',
  'names': null,
  'limit': null,
  'unit': null,
  'state': 'met',
  'finding_text': 'The document is in the file.',
  'finding_text_ar': 'الوثيقة في الملف.',
  ...over,
};

Json _requirements(List<Json> rows, {bool researched = true, int outstanding = 0}) => {
  'researched': researched,
  'rows': rows,
  'outstanding': outstanding,
  'ambiguous': <Json>[],
};

const _safetyKinds = [
  'safety_assessment',
  'safety_data_sheet',
  'stability_report',
  'challenge_test',
  'clinical_evidence',
  'hazard_and_warning_data',
  'product_information_file',
];

Json _file([Json over = const {}]) => {
  'data': {
    'id': 7,
    'product_id': 39,
    'company_id': 1,
    'legal_entity_id': 1,
    'legal_entity': 'First Trading Company W.L.L.',
    'role': 'importer',
    'market': _kuwait,
    'status': _status(),
    'supports_selling': 'yes',
    'restrictions': <Json>[],
    'classification': {
      'scheme': 'EXAMPLE',
      'code': 'EX-1',
      'source_version_id': 3,
      'source': 'Example text',
    },
    'classifications': [
      {
        'id': 11,
        'scheme': 'EXAMPLE',
        'code': 'EX-1',
        'source_version_id': 3,
        'source': 'Example text',
        'effective_from': null,
        'effective_to': null,
        'standing': 'now',
        'replaced_by_id': null,
        'taken_back_because': null,
      },
    ],
    'schemes_asked_for': <String>[],
    'research': {
      'state': 'researched',
      'note': 'Read in the example register.',
      'note_ar': 'قُرئ في السجل.',
    },
    'requirements': _requirements([_asks()]),
    'documents': <Json>[],
    'parties': <Json>[],
    'site_certification': {
      'state': 'not_recorded',
      'finding_text': 'No site.',
      'finding_text_ar': 'لا موقع.',
      'certificates': <Json>[],
    },
    'formulation': null,
    'label': {
      'edition': null,
      'languages': <String>[],
      'describes_the_current_formulation': null,
      'reviewed_against': 0,
      'faces': <Json>[],
    },
    'claims': <Json>[],
    'safety': [
      for (final kind in _safetyKinds) {'kind': kind, 'state': 'absent', 'required_by': null},
    ],
    'expiry': <Json>[],
    'tasks': <Json>[],
    'parties_withheld': false,
    'product': {'id': 39, 'name': 'Example Hand Gel 50ml', 'reference': 'EX-39'},
    ...over,
  },
};

Json _summary([Json over = const {}]) => {
  'data': {
    'as_of': '2026-12-22',
    'products': 84,
    'products_on_file': 1,
    'files': 1,
    'statuses': {'registered': 1},
    'expiring': <Json>[],
    'expiring_total': 0,
    'expiring_within_days': 90,
    'open_recalls': 0,
    'open_reports': 0,
    ...over,
  },
};

const Json _paging = {'total': 2, 'per_page': 25, 'current_page': 1, 'last_page': 1};

const Json _products = {
  'data': [
    {
      'id': 39,
      'name': 'Example Hand Gel 50ml',
      'reference': 'EX-39',
      'markets': [
        {'jurisdiction_id': 1, 'state': 'registered', 'files': <Json>[]},
        {'jurisdiction_id': 2, 'state': 'not_recorded', 'files': <Json>[]},
      ],
    },
    {
      'id': 40,
      'name': 'Example Gauze',
      'reference': 'EX-40',
      'markets': [
        {'jurisdiction_id': 1, 'state': 'not_recorded', 'files': <Json>[]},
        {'jurisdiction_id': 2, 'state': 'not_recorded', 'files': <Json>[]},
      ],
    },
  ],
  'meta': {
    ..._paging,
    'markets': [_kuwait, _oman],
    'markets_total': 2,
  },
};

Json _offer(Json? approval) => {
  'id': 5,
  'verdict': 'prohibited',
  'state': 'suggested',
  'provenance': 'ai_proposed',
  'reasoning': 'It names the same words.',
  'rule_version_id': 13,
  'rule_title': 'Claims about germs',
  'rule_title_ar': 'ادعاءات عن الجراثيم',
  'approval': approval,
};

/// A file with one claim, and one proposed verdict on it unless [proposed] is false.
Json _claimed(Json? approval, {bool proposed = true}) => _file({
  'requirements': _requirements([
    _asks({
      'rule_version_id': 13,
      'title': 'Claims about germs',
      'title_ar': 'ادعاءات عن الجراثيم',
      'subject': 'claim',
      'requirement': 'prohibited',
      'state': 'for_a_person',
    }),
  ]),
  'claims': [
    {
      'claim_id': 3,
      'text': 'Kills germs',
      'text_ar': 'يقتل الجراثيم',
      'verdict': 'not_researched',
      'in_force': null,
      'suggested': [if (proposed) _offer(approval)],
    },
  ],
});

Json _version(int number) => {
  'id': number,
  'version': number,
  'reason': number == 1 ? null : 'Less fragrance.',
  'recorded_at': '2026-03-01T09:00:00+00:00',
  'recorded_by': 'Owner',
  'is_current': number == 2,
  'ingredients': [
    {
      'name': 'Example fragrance',
      'identifier': null,
      'purpose': null,
      'percentage': number == 1 ? '1.200000' : '0.800000',
    },
  ],
};

final Json _whole = {
  'data': {
    'id': 39,
    'name': 'Example Hand Gel 50ml',
    'reference': 'EX-39',
    'brand': null,
    'category': 'Consumables',
    'company_id': 1,
    'files': [
      {
        'id': 7,
        'role': 'importer',
        'legal_entity': 'First Trading',
        'market': _kuwait,
        'status': _status(),
        'next_expiry': {
          'what': 'safety_document',
          'id': 1,
          'kind': 'safety_data_sheet',
          'on': '2026-12-02',
          'days': -20,
        },
      },
    ],
    'formulations': [_version(2), _version(1)],
    'claims': [
      {
        'id': 3,
        'text': 'Gentle on the skin',
        'text_ar': 'لطيف على البشرة',
        'retired_at': null,
        'markets': [
          {'file_id': 7, 'jurisdiction_id': 1, 'verdict': 'not_researched'},
        ],
      },
    ],
    'adverse_events': <Json>[],
    'recalls': <Json>[],
  },
};

Json _batches([Json over = const {}]) => {
  'data': {
    'state': 'tracked',
    'state_text': null,
    'state_text_ar': null,
    'batches': [
      {
        'id': 1,
        'name': 'LOT-1',
        'expires_on': '2027-08-23',
        'on_hand': '1719.0000',
        'places': [
          {'location': 'WH2/Returns', 'quantity': '1719.0000'},
        ],
        'recalls': <Json>[],
      },
    ],
    'history': {
      'available': false,
      'text': 'How a batch moved is not copied here.',
      'text_ar': 'لا يُنسخ هنا مسار الدفعة.',
    },
    ...over,
  },
};

const _withheld = '•••';

Json _report([Json over = const {}]) => {
  'data': {
    'id': 1,
    'reference': 'AE-2026-0001',
    'legal_entity_id': 1,
    'product_id': 39,
    'product': 'Example Hand Gel 50ml',
    'market': 'Kuwait',
    'market_ar': 'الكويت',
    'reported_on': '2026-12-13',
    'occurred_on': null,
    'source': 'consumer',
    'severity': 'serious',
    'state': 'under_assessment',
    'batch': 'LOT-1',
    'personal': {
      'reporter_name': 'Example Reporter',
      'reporter_contact': 'x@example.test',
      'patient_description': null,
      'narrative': 'An invented account.',
      'assessment': null,
    },
    'personal_withheld': false,
    'may_move_to': ['assessed', 'closed'],
    'recalls': <Json>[],
    ...over,
  },
};

Json _recall([Json over = const {}]) => {
  'data': {
    'id': 1,
    'reference': 'RC-2026-0001',
    'legal_entity_id': 1,
    'company_id': 1,
    'product_id': 39,
    'product': 'Example Hand Gel 50ml',
    'kind': 'recall',
    'title': 'A torn seal',
    'state': 'investigating',
    'is_settled': false,
    'opened_at': '2026-12-22T10:00:00+00:00',
    'markets': [_kuwait],
    'batches': [
      {'batch': 'LOT-1', 'in_the_books': true},
      {'batch': 'LOT-9', 'in_the_books': false},
    ],
    'reason': 'An invented reason.',
    'may_move_to': ['acting', 'not_needed'],
    'adverse_event': null,
    'history': [
      {
        'action': 'opened',
        'from_state': null,
        'to_state': 'open',
        'note': 'An invented reason.',
        'by': 'First Person',
        'at': '2026-12-22T10:00:00+00:00',
      },
      {
        'action': 'moved',
        'from_state': 'open',
        'to_state': 'investigating',
        'note': 'Held back.',
        'by': 'Second Person',
        'at': '2026-12-22T11:00:00+00:00',
      },
    ],
    'tasks': <Json>[],
    'texts': [
      {
        'id': 4,
        'audience': 'customers',
        'language': 'en',
        'body': 'Please stop using it.',
        'state': 'draft',
        'approved_by': null,
        'approved_at': null,
        'approval': null,
      },
    ],
    'transmission_note': 'This platform sends nothing.',
    'transmission_note_ar': 'هذه المنصة لا ترسل شيئاً.',
    ...over,
  },
};

Json _maker([Json over = const {}]) => {
  'id': 1,
  'name': 'Example Manufacturing GmbH',
  'country_code': 'DE',
  'registration_number': 'EX-HRB-1',
  'withheld': false,
  'legal_entity_id': 1,
  'company_id': 1,
  'sites': [
    {
      'id': 2,
      'product_party_id': 1,
      'name': 'Example plant 2',
      'address': 'Example street 2',
      'country_code': 'DE',
      'withheld': false,
      'certificates': [
        {
          'id': 4,
          'kind': 'good_manufacturing_practice',
          'standard_reference': 'EXAMPLE-GMP',
          'number': 'GMP-77',
          'issued_by': 'Example body',
          'scope': null,
          'issued_on': null,
          'expires_on': '2027-02-18',
          'withdrawn_on': null,
          'in_force': true,
        },
      ],
    },
  ],
  ...over,
};

Json _makers(List<Json> rows, {bool withheld = false}) => {
  'data': rows,
  'meta': {..._paging, 'total': rows.length, 'names_withheld': withheld},
};

// ─── Opening them ───

typedef _Page = Widget Function(AuthController auth, FiltersController filters);

Widget _theFile(AuthController auth, FiltersController filters) =>
    ProductFileScreen(auth: auth, filters: filters, id: 7);
Widget _theProduct(AuthController auth, FiltersController filters) =>
    ProductMarketsScreen(auth: auth, filters: filters, id: 39);
Widget _theRecall(AuthController auth, FiltersController filters) =>
    ProductRecallScreen(auth: auth, filters: filters, id: 1);
Widget _theReport(AuthController auth, FiltersController filters) =>
    ProductReportScreen(auth: auth, filters: filters, id: 1);
Json _lack([Json over = const {}]) => {
  'file_id': 7,
  'market': _kuwait,
  'what': 'registration',
  'status': 'no_record_held',
  'state': null,
  'expires_on': null,
  'rule': null,
  ...over,
};

Json _outlook([Json over = const {}]) => {
  'company_id': 1,
  'company': 'First Trading',
  'per_day': '9.677',
  'unit': 'boxes',
  'order': '46.774',
  'order_by': '2026-12-22',
  'runs_out_on': '2026-12-28',
  ...over,
};

Json _selling([Json over = const {}]) => {
  'id': 39,
  'name': 'Example Hand Gel 50ml',
  'reference': 'EX-39',
  'sales': {'rank': 5, 'share': '6.9767'},
  'running_low': false,
  'outlook': <Json>[],
  'lacks': <Json>[],
  ...over,
};

/// One to order now, the one that sells most, and one that sells with no file at all.
Json _lacking([Json over = const {}]) => productPriorities([
  {
    'on_file': {
      'total': 7,
      'rows': [
        _selling({
          'outlook': [_outlook()],
          'lacks': [
            _lack(),
            _lack({
              'what': 'licence',
              'status': null,
              'state': 'not_recorded',
              'rule': {'title': 'Example licence rule', 'title_ar': null, 'version_id': 3},
            }),
          ],
        }),
        _selling({
          'id': 40,
          'name': 'Example Gauze',
          'reference': null,
          'sales': {'rank': 1, 'share': '38.7597'},
          'outlook': [
            _outlook({
              'per_day': '0.323',
              'order': null,
              'order_by': '2027-02-01',
              'runs_out_on': null,
            }),
          ],
          'lacks': [
            _lack({'file_id': 8, 'status': 'registration_incomplete', 'expires_on': '2026-03-31'}),
          ],
        }),
      ],
    },
    'without_a_file': {
      'total': 1,
      'rows': [
        _selling({
          'id': 41,
          'name': 'Example Balm',
          'reference': null,
          'sales': {'rank': 3, 'share': '15.5039'},
          'running_low': true,
        }),
      ],
    },
    ...over,
  },
]);

Widget _theMakers(AuthController auth, FiltersController filters) =>
    ProductMakersScreen(auth: auth, filters: filters);

Future<LegalScreen> _open(
  WidgetTester tester,
  _Page page,
  Map<String, Object> answers, {
  List<String> permissions = _owner,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.products,
  page: page,
  answers: answers,
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

Future<LegalScreen> _openFile(
  WidgetTester tester,
  Json file, {
  Map<String, Object> more = const {},
  List<String> permissions = _owner,
}) => _open(tester, _theFile, {'/legal/product-files/7': file, ...more}, permissions: permissions);

Object? _sent(LegalScreen page) => page.asked.lastWhere((one) => one.method != 'GET').body;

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

void main() {
  // ─── The list ───

  Future<LegalScreen> list(
    WidgetTester tester, {
    Json? summary,
    Object? products,
    Object? first,
    List<String> permissions = _owner,
    String locale = 'en',
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.products,
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    answers: {
      '/legal/product-summary': summary ?? _summary(),
      '/legal/product-priorities': first ?? productPriorities(),
      '/legal/choices/view': legalChoices(),
      '/legal/products': products ?? _products,
    },
  );

  testWidgets('a product nobody opened a file for is not recorded, and that is no permission', (
    tester,
  ) async {
    final page = await list(tester);

    _inOrder(page, ['Products with a market file', '1', 'Of 84 active products']);
    expect(
      page.says('83 are not recorded in any market. That does not mean they may be sold.'),
      isTrue,
    );
    // One is registered in one of two markets, and the other one nowhere.
    _inOrder(page, ['Example Hand Gel 50ml', 'Kuwait: Registered', 'Example Gauze']);
    // Which markets were looked at is said once under the rows, and what a missing name means with it.
    expect(page.says('The markets looked at are Kuwait'), isTrue);
    expect(page.times('Not recorded'), 0);
    expect(page.lines.where((line) => RegExp('allowed|compliant').hasMatch(line)), isEmpty);
  });

  testWidgets('where no market was looked at, a product without one is said to be not recorded', (
    tester,
  ) async {
    final page = await list(
      tester,
      products: {
        ..._products,
        'data': [
          {'id': 40, 'name': 'Example Gauze', 'reference': 'EX-40', 'markets': <Json>[]},
        ],
        'meta': {..._paging, 'markets': <Json>[], 'markets_total': 0},
      },
    );
    expect(page.says('A market nobody has opened a file for reads as not recorded.'), isTrue);
  });

  testWidgets('the list is searched, narrowed and asked for by the page on the server', (
    tester,
  ) async {
    final page = await list(
      tester,
      products: (Asked request) => {
        ..._products,
        'meta': {
          ..._products['meta'] as Json,
          'total': 84,
          'last_page': 4,
          'current_page': int.parse(request.query['page']!),
        },
      },
    );
    Map<String, String> last() =>
        page.asked.lastWhere((one) => one.path == '/legal/products').query;

    await page.tap('Load more');
    expect(last()['page'], '2');

    await page.tap('Search');
    await tester.enterText(find.byType(TextField).first, 'gel');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect((last()['search'], last()['page']), ('gel', '1'));

    // One question of yes and no is answered over the rows, and asks for no sheet.
    await page.tap('Only with a file');
    expect((last()['search'], last()['on_file'], last()['page']), ('gel', '1', '1'));
    await page.tap('Only with a file');
    expect(last().containsKey('on_file'), isFalse);

    await page.tap('Every country');
    await page.tap('Every country');
    await page.tap('Oman');
    await page.tap('Apply');
    expect((last()['jurisdiction_id'], last()['page']), ('2', '1'));
    // What leads the page is about the same country as the list under it.
    for (final path in const ['/legal/product-summary', '/legal/product-priorities']) {
      expect(
        page.asked.lastWhere((one) => one.path == path).query['jurisdiction_id'],
        '2',
        reason: path,
      );
    }
  });

  // ─── Whose missing paper comes first ───

  testWidgets('what has to be ordered now comes first, and each says why and what it lacks', (
    tester,
  ) async {
    final page = await list(tester, first: _lacking());

    _inOrder(page, [
      'What to see to first',
      'What has to be ordered now comes first, then what sells most.',
      'Example Hand Gel 50ml',
      'To be ordered now: 46.774 boxes',
      'Expected to sell about 9.677 boxes a day',
      'The stock lasts until 28 Dec 2026',
      'Number 5 of 5 by sales, 6.98% of them',
      'Kuwait: Market registration',
      'No registration on file',
      'Kuwait: Health licence',
      'Not on file',
      'Example licence rule',
      // The period stands over the bars that are drawn of it.
      'Sales are the confirmed orders from 23 Dec 2025 to 22 Dec 2026.',
      'Example Gauze',
      // Why it stands there is one text under its name, a reason to a line.
      'Number 1 of 5 by sales, 38.76% of them\nNext order around 1 Feb 2027',
      'Incomplete',
      'Valid until 31 Mar 2026',
      'Sold or running low, without a market file',
      'What a market asks of them is not known.',
      'Example Balm',
      'At or below its stock threshold',
    ]);

    // The rest is asked for from the server, and the rows stay while it answers.
    await page.tap('Load more');
    expect(
      page.asked.lastWhere((one) => one.path == '/legal/product-priorities').query['limit'],
      '50',
    );
  });

  testWidgets('a reader who may not see the figures is told so, and nothing explains the order by '
      'them', (tester) async {
    const withheld = {
      'en': 'What sells most is not shown to you here. It needs the permission \u201cView sales\u201d.',
      'ar': 'لا يظهر لك هنا أي المنتجات أكثر مبيعاً.',
    };
    final page = await list(
      tester,
      permissions: const ['legal.view'],
      first: _lacking({
        'sales': {
          'from': '2025-12-23',
          'to': '2026-12-22',
          'ranked': 0,
          'read_from': null,
          'withheld': withheld,
        },
        'purchases': {'withheld': withheld},
        'on_file': {
          'total': 1,
          'rows': [
            _selling({
              'sales': null,
              'running_low': null,
              'lacks': [_lack()],
            }),
          ],
        },
        'without_a_file': null,
      }),
    );

    _inOrder(page, [
      'What is furthest from being in order comes first.',
      'Example Hand Gel 50ml',
      'No registration on file',
      withheld['en']!,
      'Products that sell without a market file are left out',
    ]);
    expect(page.times(withheld['en']!), 1);
    for (final words in const ['by sales', 'No confirmed order', 'without a market file.']) {
      expect(page.says(words), isFalse, reason: words);
    }
  });

  testWidgets('two Odoo accounts are two lists, and one company of several is named', (
    tester,
  ) async {
    final page = await list(
      tester,
      first: productPriorities([
        {
          'on_file': {
            'total': 1,
            'rows': [
              _selling({
                'lacks': [_lack()],
              }),
            ],
          },
        },
        {
          'companies': ['Second Company', 'Third Company'],
          'on_file': {
            'total': 1,
            'rows': [
              _selling({
                'id': 51,
                'name': 'Example Mask',
                'outlook': [
                  _outlook({'company': 'Third Company'}),
                ],
                'lacks': [_lack()],
              }),
            ],
          },
        },
      ]),
    );

    _inOrder(page, [
      'Example account 1: First Trading',
      'Example Hand Gel 50ml',
      'Example account 2: Second Company, Third Company',
      'Example Mask',
      'Third Company',
      'To be ordered now',
    ]);
  });

  // ─── One market file ───

  testWidgets('a file leads with how it stands and why, and says whether it supports selling', (
    tester,
  ) async {
    final good = await _openFile(tester, _file());
    _inOrder(good, [
      'How it stands',
      'Registered',
      'The file supports selling it here.',
      'An approved registration is in force.',
    ]);

    final waiting = await _openFile(
      tester,
      _file({
        'supports_selling': 'no',
        'status': _status({
          'status': 'registration_in_progress',
          'permits_marketing': false,
          'reason': 'The authority has not decided.',
          'expires_on': null,
        }),
      }),
    );
    _inOrder(waiting, [
      'With the authority',
      'The file does not support selling it here.',
      'The authority has not decided.',
    ]);
    expect(waiting.says('The file supports selling'), isFalse);
  });

  testWidgets('the folded classes name the one that holds today and none that was put right', (
    tester,
  ) async {
    Json held(int id, String code, String standing) => {
      ...((_file()['data'] as Json)['classifications'] as List).first as Json,
      'id': id,
      'code': code,
      'standing': standing,
    };
    final page = await _openFile(
      tester,
      _file({
        'classifications': [held(12, 'EX-2', 'now'), held(11, 'EX-1', 'put_right')],
      }),
    );

    expect(page.says('EXAMPLE EX-2'), isTrue);
    expect(page.says('EXAMPLE EX-1'), isFalse);
    await page.tap('How it is classed here');
    expect(page.says('EXAMPLE EX-1'), isTrue);
  });

  testWidgets('a recall without a text for outside still says that nothing is sent from here', (
    tester,
  ) async {
    final page = await _open(tester, _theRecall, {
      '/legal/product-recalls/1': _recall({'texts': <Json>[]}),
    });

    expect(page.says('This platform sends nothing.'), isTrue);
  });

  testWidgets('a registration alone does not make the page say that the file supports selling', (
    tester,
  ) async {
    final open = await _openFile(
      tester,
      _file({
        'supports_selling': 'not_yet',
        'requirements': _requirements([
          _asks({'state': 'not_met'}),
        ], outstanding: 2),
      }),
    );
    _inOrder(open, [
      'Registered',
      '2 things this market asks for are still open, so the file does not support selling it here yet.',
    ]);

    final unread = await _openFile(
      tester,
      _file({
        'supports_selling': 'unknown',
        'requirements': _requirements(const [], researched: false),
      }),
    );
    _inOrder(unread, [
      'Registered',
      'What else this market asks for is not known, so the file cannot say that it may be sold here.',
    ]);
    expect(open.says('The file supports selling'), isFalse);
    expect(unread.says('The file supports selling'), isFalse);
  });

  testWidgets('what is still open comes first, and a market without a rule is unknown', (
    tester,
  ) async {
    final page = await _openFile(
      tester,
      _file({
        'requirements': _requirements([
          _asks(),
          _asks({
            'rule_version_id': 12,
            'title': 'Arabic on the label',
            'subject': 'label_language',
            'names': 'ar',
            'state': 'not_met',
            'finding_text': 'The label does not carry that language.',
          }),
        ], outstanding: 1),
      }),
    );
    _inOrder(page, ['One is still open.', 'Arabic on the label', 'Registration before sale']);

    final unread = await _openFile(
      tester,
      _file({'requirements': _requirements(const [], researched: false)}),
    );
    expect(
      unread.says('what it asks for is unknown. That is not the same as asking for nothing'),
      isTrue,
    );
    expect(unread.says('Nothing is open'), isFalse);
  });

  testWidgets('a limit on importing stands above a status that would otherwise read as clear', (
    tester,
  ) async {
    final page = await _openFile(
      tester,
      _file({
        'restrictions': [
          {
            'id': 1,
            'kind': 'quota',
            'summary': 'Up to 20 a year',
            'summary_ar': 'حتى 20 في السنة',
            'quota_quantity': '20.0000',
            'quota_unit': 'boxes',
            'effective_from': '2026-01-01',
            'effective_to': null,
            'in_force': true,
            'rule_version_id': 9,
            'rule_title': 'Import quota',
            'rule_title_ar': 'حصة',
          },
        ],
      }),
    );

    _inOrder(page, ['Up to 20 a year', 'How it stands']);
  });

  testWidgets('an approval with no expiry on record does not read as one that never ends', (
    tester,
  ) async {
    const paper = {
      'id': 1,
      'kind': 'market_registration',
      'status': 'approved',
      'number': 'EX-REG-1',
      'authority': 'Example authority',
      'authority_ar': 'هيئة',
      'expires_on': null,
      'matches_the_current_version': 'version_binding_unknown',
      'document': null,
    };
    final page = await _openFile(
      tester,
      _file({
        'documents': [
          paper,
          {...paper, 'id': 2, 'status': 'submitted', 'number': 'EX-REG-2'},
        ],
      }),
    );
    await page.tap('Registrations and certificates');

    expect(page.times('No expiry recorded'), 1);
    expect(page.times('It does not say which version'), 2);
  });

  testWidgets('a proposed verdict is not the verdict, whoever or whatever proposed it', (
    tester,
  ) async {
    final page = await _openFile(tester, _claimed(null));
    await page.tap('Claims here');

    _inOrder(page, [
      'Kills germs',
      'Not decided here',
      'Suggested: Prohibited',
      'Suggested by a model',
    ]);
    expect(page.says('Ask for approval'), isTrue);
    // Carrying it out is not offered before somebody else has agreed.
    expect(page.lines, isNot(contains('Approve')));
  });

  testWidgets('an approval is carried out by its own number, and while it waits only leads there', (
    tester,
  ) async {
    final waiting = await _openFile(tester, _claimed({'id': 47, 'status': 'pending'}));
    await waiting.tap('Claims here');
    expect(waiting.says('Request 47 is waiting for a decision.'), isTrue);
    expect(waiting.lines, isNot(contains('Ask for approval')));

    final page = await _openFile(
      tester,
      _claimed({'id': 47, 'status': 'approved'}),
      more: {'POST /legal/product-files/7/verdicts/5/approve': _file()},
    );
    await page.tap('Claims here');
    await page.tap('Approve');
    await page.tap('Approve');

    expect(_sent(page), {'approval_id': 47});
    // The answer left out which product it is about, which the page still knows.
    expect(page.says('Example Hand Gel 50ml'), isTrue);
    expect(page.says('Request 47'), isFalse);
  });

  testWidgets('a verdict is what the chosen rule says, and cannot be typed', (tester) async {
    final page = await _openFile(
      tester,
      _claimed(null, proposed: false),
      more: {'POST /legal/product-files/7/claims/3/verdicts': _file()},
    );
    await page.tap('Claims here');
    await page.tap('Propose a verdict');
    await page.tap('Rule, and what it says');
    expect(page.lines, contains('Prohibited'));
    await page.tap('Claims about germs');
    await page.enter('Reasoning', 'The same words.');
    await page.tap('Save');

    expect(_sent(page), {
      'legal_rule_version_id': 13,
      'reasoning': 'The same words.',
      'verdict': 'prohibited',
    });
  });

  testWidgets('without a rule about it neither a verdict nor a limit can be recorded', (
    tester,
  ) async {
    final page = await _openFile(
      tester,
      _file({
        'claims': [
          {
            'claim_id': 3,
            'text': 'Kills germs',
            'text_ar': 'يقتل الجراثيم',
            'verdict': 'not_researched',
            'in_force': null,
            'suggested': <Json>[],
          },
        ],
      }),
    );
    await page.tap('Claims here');
    await page.tap('Import limits');

    expect(page.says('No approved rule in force here decides on claims'), isTrue);
    expect(page.says('no approved rule in force here limits imports'), isTrue);
    expect(page.says('Propose a verdict'), isFalse);
    expect(page.says('Record a limit'), isFalse);
  });

  testWidgets('who may only read is offered nothing to press, and is told once what is withheld', (
    tester,
  ) async {
    Json held(int id, String role, String? country) => {
      'id': id,
      'role': role,
      'in_force': true,
      'effective_from': '2025-01-01',
      'effective_to': null,
      'party': {
        'id': id,
        'name': _withheld,
        'country_code': country,
        'registration_number': null,
        'withheld': true,
      },
      'site': null,
      'document': null,
    };
    final page = await _openFile(
      tester,
      _file({
        'parties_withheld': true,
        'status': _status({'holder_name': _withheld}),
        'parties': [held(1, 'manufacturer', 'DE'), held(2, 'authorised_representative', null)],
        'claims': (_claimed(null)['data'] as Json)['claims'],
      }),
      permissions: const ['legal.view'],
    );
    for (final part in [
      'Registrations and certificates',
      'Who answers for it here',
      'Label',
      'Claims here',
      'Safety file',
      'Import limits',
    ]) {
      await page.tap(part);
    }

    // The country, and that a holder is on record, stay. The mask itself is nothing to read.
    _inOrder(page, ['Registration holder', 'Withheld', 'Manufacturer', 'Germany', 'Withheld']);
    expect(page.times('Names are withheld.'), 1);
    expect(page.lines.where((line) => line.contains('•')), isEmpty);
    expect(find.byType(FilledButton), findsNothing);
    expect(find.byType(OutlinedButton), findsNothing);
  });

  testWidgets('a label is added to the edition there is or begins the next, and a refusal stays', (
    tester,
  ) async {
    final page = await _openFile(
      tester,
      _file({
        'label': {
          'edition': 2,
          'languages': ['en'],
          'describes_the_current_formulation': false,
          'reviewed_against': 1,
          'faces': [
            {
              'id': 1,
              'language': 'en',
              'elements': ['product_name'],
              'text': 'Example',
              'product_formulation_id': null,
            },
          ],
        },
      }),
      more: {
        '/legal/products/39': _whole,
        'POST /legal/product-files/7/labels': (
          422,
          {
            'message': 'This was not saved.',
            'message_ar': 'لم يُحفظ.',
            'problems': ['say_what_the_label_shows'],
            'details': [
              {
                'code': 'say_what_the_label_shows',
                'en': 'Tick what the label shows or type its words.',
                'ar': 'حدد ما يظهر على الملصق أو اكتب نصه.',
              },
            ],
          },
        ),
      },
    );
    expect(page.says('Edition 2'), isTrue);
    await page.tap('Label');
    expect(page.says('It describes an earlier composition than the current one.'), isTrue);

    await page.tap('Record a label');
    await page.tap('Save');
    expect(page.says('This is needed'), isTrue);
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.tap('Edition');
    await page.tap('Start edition 3');
    await page.tap('Language');
    await page.tap('Arabic');
    await page.tap('Save');

    expect(_sent(page), {'version': 3, 'language': 'ar'});
    expect(page.says('Tick what the label shows or type its words.'), isTrue);
  });

  testWidgets('a file of another company says that it is not here', (tester) async {
    final page = await _open(tester, _theFile, {'/legal/product-files/7': 404});

    expect(page.says('This market file is not here'), isTrue);
    expect(page.says('a company that is not selected above'), isTrue);
  });

  // ─── One product, and the businesses behind it ───

  testWidgets('one product shows its markets, what it is made of now and before, and its batches', (
    tester,
  ) async {
    final page = await _open(tester, _theProduct, {
      '/legal/products/39': _whole,
      '/legal/products/39/batches': _batches(),
    });
    _inOrder(page, [
      'Example Hand Gel 50ml',
      'Markets',
      'Kuwait',
      'Registered',
      'Ran out: Safety data sheet, 20 days ago',
    ]);

    for (final part in ['Composition', 'Version 1', 'Claims', 'Batches']) {
      await page.tap(part);
    }
    _inOrder(page, ['Version 2', 'Example fragrance', '0.8%', 'Version 1', '1.2%']);
    _inOrder(page, ['Gentle on the skin', 'Kuwait', 'Not decided here']);
    _inOrder(page, ['How a batch moved is not copied here.', 'LOT-1', '1,719', 'WH2/Returns']);
  });

  testWidgets(
    'where a country without a file has its own act, the one for any market says another',
    (tester) async {
      Json withLines(List<Json> lines) => {
        'data': {
          ..._whole['data']! as Json,
          'trade': {'countries': lines},
        },
      };
      const bare = {
        'company_id': 1,
        'country': {'id': 2, 'code': 'AE', 'name': 'United Arab Emirates'},
        'quantity': '61.0000',
        'flag': 'no_file',
        'file': null,
      };
      for (final (lines, own, another) in const [
        ([bare], 1, 1),
        (<Json>[], 1, 0),
      ]) {
        final page = await _open(tester, _theProduct, {
          '/legal/products/39': withLines(lines),
          '/legal/products/39/batches': _batches(),
        });
        expect(page.lines.where((words) => words == 'Open a market file'), hasLength(own));
        expect(
          page.lines.where((words) => words == 'Open another market file'),
          hasLength(another),
        );
      }
    },
  );

  testWidgets(
    'a product with no file anywhere says so beside where it is sold, and an unknown country is none',
    (tester) async {
      Json line(Json? country, String? flag) => {
        'company_id': 1,
        'country': country,
        'quantity': '61.0000',
        'flag': flag,
        'file': null,
      };
      final page = await _open(tester, _theProduct, {
        '/legal/products/39': {
          'data': {
            ..._whole['data']! as Json,
            'files': <Json>[],
            'trade': {
              'countries': [
                line(const {'id': 2, 'code': 'AE', 'name': 'United Arab Emirates'}, 'no_file'),
                line(null, null),
              ],
            },
          },
        },
        '/legal/products/39/batches': _batches(),
      });
      expect(
        page.lines,
        contains(
          'No market file yet, so this product is not recorded anywhere. That is not permission to sell it.',
        ),
      );
      _inOrder(page, ['1', 'Countries it is sold to']);
      expect(page.lines, isNot(contains('2')));
    },
  );

  testWidgets('where every case is open the folded history stands only for who may record one', (
    tester,
  ) async {
    Json withCases(List<Json> reports) => {
      'data': {..._whole['data']! as Json, 'recalls': <Json>[], 'adverse_events': reports},
    };
    const open = {
      'id': 5,
      'reference': 'R-5',
      'severity': 'serious',
      'state': 'received',
      'reported_on': '2026-11-02',
    };
    for (final (reports, permissions, stands) in [
      (const [open], const ['legal.view'], isFalse),
      (const [open], _owner, isTrue),
      (const <Json>[], const ['legal.view'], isTrue),
    ]) {
      final page = await _open(tester, _theProduct, {
        '/legal/products/39': withCases(reports),
        '/legal/products/39/batches': _batches(),
      }, permissions: permissions);
      expect(page.lines.contains('Recalls and reports of harm'), stands);
    }
  });

  testWidgets('an account that does not track batches says so, and not that there are none', (
    tester,
  ) async {
    final page = await _open(tester, _theProduct, {
      '/legal/products/39': _whole,
      '/legal/products/39/batches': _batches({
        'state': 'batch_tracking_is_not_enabled_for_this_account',
        'state_text': 'Batches are not switched on in these books.',
        'state_text_ar': 'تتبع الدفعات غير مفعَّل في هذه الدفاتر.',
        'batches': <Json>[],
      }),
    });
    await page.tap('Batches');

    expect(page.says('Batches are not switched on in these books.'), isTrue);
  });

  testWidgets('a new version starts from the one before it, and says why it changed', (
    tester,
  ) async {
    final page = await _open(tester, _theProduct, {
      '/legal/products/39': _whole,
      '/legal/products/39/batches': _batches(),
      'POST /legal/products/39/formulations': {
        'data': {'id': 3, 'version': 3},
      },
    });
    await page.tap('Composition');
    await page.tap('Record a version');
    await page.tap('Example fragrance');
    await page.enter('Share in percent', '0.5');
    await page.tap('Save');
    await page.tap('Add an ingredient');
    await page.enter('Ingredient', 'Example water');
    await page.tap('Add');
    await page.enter('Why it changed', 'Gentler.');
    await page.tap('Save');

    expect(_sent(page), {
      'legal_entity_id': 1,
      'company_id': 1,
      'ingredients': [
        {'name': 'Example fragrance', 'percentage': '0.5'},
        {'name': 'Example water'},
      ],
      'reason': 'Gentler.',
    });
  });

  testWidgets('a claim is recorded in the language it is made in, and not without its words', (
    tester,
  ) async {
    final page = await _open(tester, _theProduct, {
      '/legal/products/39': _whole,
      '/legal/products/39/batches': _batches(),
      'POST /legal/products/39/claims': {
        'data': {'id': 4},
      },
    });
    await page.tap('Claims');
    await page.tap('Record a claim');
    await page.tap('Save');
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.enter('Claim (In Arabic)', 'لطيف');
    await page.tap('Save');
    expect(_sent(page), {'legal_entity_id': 1, 'company_id': 1, 'text_ar': 'لطيف'});
  });

  testWidgets('a maker is one record with its sites and what each is certified for', (
    tester,
  ) async {
    final page = await _open(tester, _theMakers, {
      '/legal/product-parties': _makers([_maker()]),
    });
    // What is in force leads, along the day it ends, and into it the country the site stands in.
    _inOrder(page, [
      'Site certificates in force',
      '1',
      'EXAMPLE-GMP',
      'Where the sites are',
      'Germany',
    ]);
    // How many are on record stands over them, for the figure that leads counts something else.
    _inOrder(page, [
      'Parties',
      'One recorded',
      'Example Manufacturing GmbH',
      'Germany, EX-HRB-1',
      'One site',
    ]);
    await page.tap('Germany, EX-HRB-1');

    _inOrder(page, [
      'One site',
      'Example plant 2',
      'Example street 2',
      'EXAMPLE-GMP',
      'In force',
      'GMP-77',
    ]);
    // What nobody wrote down is left out and not drawn as an empty line.
    expect(page.lines, isNot(contains('Scope')));
  });

  testWidgets(
    'a list with nothing in it says what it is for, and its first one is what the page asks for',
    (tester) async {
      Act adds(WidgetTester tester) =>
          tester.widget<Act>(find.widgetWithText(Act, 'Record a party'));
      final page = await _open(tester, _theMakers, {'/legal/product-parties': _makers(const [])});
      _inOrder(page, [
        'Nobody is recorded yet.',
        'Who makes, imports and represents your products',
        'Record a party',
      ]);
      expect(adds(tester).kind, ActKind.main);

      // Who records nobody is told the same and offered nothing.
      final reading = await _open(
        tester,
        _theMakers,
        {'/legal/product-parties': _makers(const [])},
        permissions: const ['legal.view'],
      );
      expect(reading.lines, contains(contains('Nobody is recorded yet.')));
      expect(reading.lines, isNot(contains('Record a party')));

      // With somebody on record it is one act among others.
      await _open(tester, _theMakers, {
        '/legal/product-parties': _makers([_maker()]),
      });
      expect(adds(tester).kind, ActKind.bone);
    },
  );

  testWidgets('a party is looked for by its name, and where nobody has it that is said', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theMakers,
      {
        '/legal/product-parties': (Asked request) =>
            _makers([if (!request.query.containsKey('search')) _maker()]),
      },
      permissions: const ['legal.view', 'legal.view_sensitive_parties'],
    );

    await page.tap('Search');
    await page.enter('Search by name', 'Somebody else');
    await page.tap('Search');
    final asked = page.asked.lastWhere((one) => one.path == '/legal/product-parties');
    expect(asked.query['search'], 'Somebody else');
    expect(page.lines, contains('Nobody matches.'));
  });

  testWidgets('a site with nothing in force asks for its certificate, of whoever may record one', (
    tester,
  ) async {
    final site = (_maker()['sites'] as List).single as Json;
    final bare = {
      '/legal/product-parties': _makers([
        _maker({
          'sites': [
            {...site, 'certificates': <Json>[]},
          ],
        }),
      ]),
    };
    final page = await _open(tester, _theMakers, bare);
    _inOrder(page, [
      'Site certificates in force',
      '0',
      'No certificate in force',
      'Example plant 2',
      'Add a certificate',
      'Where the sites are',
    ]);

    final reading = await _open(tester, _theMakers, bare, permissions: const ['legal.view']);
    expect(reading.says('No certificate in force'), isTrue);
    expect(reading.says('Add a certificate'), isFalse);
  });

  testWidgets(
    'a maker whose name is withheld is known by its country, and not looked for by name',
    (tester) async {
      final site = (_maker()['sites'] as List).single as Json;
      final page = await _open(
        tester,
        _theMakers,
        {
          '/legal/product-parties': _makers([
            _maker({
              'name': _withheld,
              'registration_number': _withheld,
              'withheld': true,
              'sites': [
                {...site, 'name': _withheld, 'address': _withheld, 'withheld': true},
              ],
            }),
            _maker({
              'id': 9,
              'name': _withheld,
              'country_code': null,
              'registration_number': null,
              'withheld': true,
              'sites': <Json>[],
            }),
          ], withheld: true),
        },
        permissions: const ['legal.view'],
      );
      await page.tap('Germany');

      _inOrder(page, [
        'Germany',
        'Site in Germany',
        'EXAMPLE-GMP',
        'Withheld',
        'Names are withheld.',
      ]);
      expect(page.lines.where((line) => line.contains('•')), isEmpty);
      expect(find.byType(TextField), findsNothing);
      expect(page.says('Add a site'), isFalse);
    },
  );

  // ─── What went wrong ───

  testWidgets('a report exists for everybody, and who it is about only for those who may know', (
    tester,
  ) async {
    final shown = await _open(tester, _theReport, {'/legal/product-adverse-events/1': _report()});
    _inOrder(shown, [
      'Report AE-2026-0001',
      'Serious',
      // The day it was told of carries its own name: a duty is counted from it, and not from the day it was recorded.
      'Reported: 13 Dec 2026',
      'Recorded',
      'Being assessed',
      'Next step',
      'Assessed or closed',
      'Move it on',
      'What happened',
      'An invented account.',
      // What nobody recorded is one line, and not a row for each of them.
      'Not recorded',
      'Who was affected, Conclusion',
    ]);
    expect(shown.times('Not recorded'), 2);
    expect(shown.says('Move it on'), isTrue);

    final withheld = await _open(
      tester,
      _theReport,
      {
        '/legal/product-adverse-events/1': _report({
          'personal': {
            for (final name in [
              'reporter_name',
              'reporter_contact',
              'patient_description',
              'narrative',
              'assessment',
            ])
              name: _withheld,
          },
          'personal_withheld': true,
        }),
      },
      permissions: const ['legal.view', 'legal.manage_obligations'],
    );
    expect(withheld.says('Report AE-2026-0001'), isTrue);
    expect(withheld.says('every opening is logged'), isTrue);
    expect(withheld.lines.where((line) => line.contains('•')), isEmpty);
    expect(withheld.says('Move it on'), isFalse);
  });

  testWidgets('a recall opened from a report brings the product, the batch and the report', (
    tester,
  ) async {
    final page = await _open(tester, _theReport, {
      '/legal/product-adverse-events/1': _report(),
      '/legal/jurisdictions': {
        'data': [_kuwait, _oman],
      },
      'POST /legal/product-recalls': (201, _recall()),
      '/legal/product-recalls/1': _recall(),
    });
    await page.tap('Open a recall');
    await page.tap('Kind');
    await page.tap('Take back');
    await page.enter('Title', 'A torn seal');
    await page.enter('Reason', 'Two buyers saw it.');
    await page.tap('Markets');
    await page.tap('Oman');
    await page.tap('Kuwait');
    await page.tap('Apply');
    await page.tap('Open it');

    expect(_sent(page), {
      'legal_entity_id': 1,
      'company_id': 1,
      'product_id': 39,
      'kind': 'recall',
      'title': 'A torn seal',
      'reason': 'Two buyers saw it.',
      'jurisdiction_ids': [1, 2],
      'batches': ['LOT-1'],
      'product_adverse_event_id': 1,
    });
    // And the case is what the reader is then on.
    expect(page.says('Case RC-2026-0001'), isTrue);
  });

  testWidgets('a case names a batch the books do not hold, and says that nothing is sent', (
    tester,
  ) async {
    final page = await _open(tester, _theRecall, {'/legal/product-recalls/1': _recall()});

    expect(page.says('The books hold no batch named LOT-9 for this product.'), isTrue);
    expect(page.says('no batch named LOT-1 '), isFalse);
    expect(page.says('This platform sends nothing.'), isTrue);
    expect(page.lines, isNot(contains('Send')));

    await page.tap('Decisions');
    // The latest decision first.
    _inOrder(page, [
      'Second Person',
      'Moved from Open to Investigating',
      'Held back.',
      'First Person',
    ]);
  });

  testWidgets('work goes only to those who can open the case, and a closed case takes no more', (
    tester,
  ) async {
    final page = await _open(tester, _theRecall, {
      '/legal/product-recalls/1': _recall(),
      '/legal/tasks/people': (Asked request) {
        expect((request.query['kind'], request.query['company']), ('recall_action', '1'));

        return {
          'data': [
            {'id': 8, 'name': 'Third Person'},
          ],
        };
      },
      'POST /legal/product-recalls/1/tasks': _recall(),
    });
    await page.tap('Add a task');
    await page.enter('Task', 'Call the distributor');
    await page.tap('Responsible');
    await page.tap('Third Person');
    await page.tap('Save');
    expect(_sent(page), {'title': 'Call the distributor', 'responsible_user_id': 8});

    final closed = await _open(tester, _theRecall, {
      '/legal/product-recalls/1': _recall({
        'is_settled': true,
        'state': 'closed',
        'may_move_to': <String>[],
      }),
    });
    for (final act in ['Add a task', 'Draft a text', 'Move the case on', 'Ask for approval']) {
      expect(closed.says(act), isFalse, reason: act);
    }
  });

  testWidgets('a report is moved on with what its assessment came to', (tester) async {
    final page = await _open(tester, _theReport, {
      '/legal/product-adverse-events/1': _report(),
      'PATCH /legal/product-adverse-events/1': _report(),
    });
    await page.tap('Move it on');
    await page.tap('Next step');
    await page.tap('Assessed');
    expect(page.says('Needed to finish or close the assessment.'), isTrue);
    await page.enter('Conclusion', 'Not caused by the gel.');
    await page.tap('Move it on');
    expect(_sent(page), {'state': 'assessed', 'assessment': 'Not caused by the gel.'});
  });

  testWidgets('work on a report of harm is sent to the report, to one who can open it', (
    tester,
  ) async {
    final page = await _open(tester, _theReport, {
      '/legal/product-adverse-events/1': _report({'company_id': 1}),
      '/legal/tasks/people': (Asked request) {
        expect((request.query['kind'], request.query['company']), ('report_action', '1'));

        return {
          'data': [
            {'id': 8, 'name': 'Third Person'},
          ],
        };
      },
      'POST /legal/product-adverse-events/1/tasks': _report(),
    });
    await page.tap('Add a task');
    await page.enter('Task', 'Call the clinic');
    await page.enter('Detail', 'Ask which batch it was.');
    await page.tap('Responsible');
    await page.tap('Third Person');
    await page.tap('Target date');
    await page.tap('Take this day');
    await page.tap('Save');
    expect(_sent(page), {
      'title': 'Call the clinic',
      'detail': 'Ask which batch it was.',
      'responsible_user_id': 8,
      'target_on': matches(r'^\d{4}-\d{2}-\d{2}$'),
    });
  });

  testWidgets('the register opens on what is still open, and shows the rest when asked', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (auth, filters) => ProductReportsScreen(auth: auth, filters: filters),
      {
        '/legal/product-adverse-events': (Asked request) => {
          'data': [if (request.query['open'] == null) _report()['data']],
          'meta': {..._paging, 'total': request.query['open'] == null ? 1 : 0},
        },
      },
      permissions: const ['legal.view'],
    );
    _inOrder(page, ['Open reports of harm', '0', 'No report of harm is open.']);
    expect(page.says('Record a report'), isFalse);

    await page.tap('All');
    _inOrder(page, [
      'One recorded',
      'Example Hand Gel 50ml',
      'AE-2026-0001, Kuwait, 13 Dec 2026',
      'Serious',
      'Being assessed',
    ]);
  });

  // ─── On the product's own page, and from an alert ───

  Future<LegalScreen> ownPage(WidgetTester tester, List<Object?> files, List<String> permissions) =>
      _open(
        tester,
        (auth, filters) =>
            RecordDetailScreen.product(auth: auth, id: 39, title: 'Gel', filters: filters),
        {
          '/products/39': {
            'data': {
              'id': 39,
              'name': 'Example Hand Gel 50ml',
              'sku': 'EX-39',
              'active': true,
              'currency': 'KWD',
              'performance': {'state': 'unavailable', 'reason': 'not_permitted'},
            },
            'meta': <String, Object>{},
          },
          if (permissions.contains('legal.view'))
            '/legal/products/39': {
              'data': {...(_whole['data'] as Json), 'files': files},
            },
        },
        permissions: permissions,
      );

  testWidgets("a product's own page says where it stands in each market", (tester) async {
    final held = await ownPage(tester, (_whole['data'] as Json)['files'] as List, const [
      'products.view',
      'legal.view',
    ]);
    _inOrder(held, ['Markets', 'Kuwait', 'Registered', 'Importer', 'Market files']);

    final unknown = await ownPage(tester, const [], const ['products.view', 'legal.view']);
    expect(
      unknown.says(
        'This product is not recorded in any market. That does not mean it may be sold.',
      ),
      isTrue,
    );

    final outside = await ownPage(tester, const [], const ['products.view']);
    expect(outside.asked.where((one) => one.path.startsWith('/legal/')), isEmpty);
    expect(outside.says('not recorded in any market'), isFalse);
  });

  testWidgets('a product leads back to its sales and stock, for who may open them', (tester) async {
    final page = await _open(
      tester,
      _theProduct,
      {
        '/legal/products/39': _whole,
        '/legal/products/39/batches': _batches(),
        '/products/39': {
          'data': {
            'id': 39,
            'name': 'Example Hand Gel 50ml',
            'active': true,
            'currency': 'KWD',
            'performance': {'state': 'unavailable', 'reason': 'not_permitted'},
          },
          'meta': <String, Object>{},
        },
      },
      permissions: const ['legal.view', 'products.view'],
    );
    await page.tap('Sales and stock');
    expect(page.asked.map((one) => one.path), contains('/products/39'));

    final outside = await _open(
      tester,
      _theProduct,
      {'/legal/products/39': _whole, '/legal/products/39/batches': _batches()},
      permissions: const ['legal.view'],
    );
    expect(outside.says('Sales and stock'), isFalse);
  });

  testWidgets('an address that names a record opens the page of that record', (tester) async {
    late AuthController known;
    late FiltersController chosen;
    final page = await _open(
      tester,
      (auth, filters) {
        (known, chosen) = (auth, filters);

        return _theFile(auth, filters);
      },
      {
        '/legal/product-files/7': _file(),
        '/legal/products/39': _whole,
        '/legal/product-recalls/1': 404,
      },
    );
    final here = tester.element(find.byType(ProductFileScreen));
    VoidCallback? link(String address) => legalLink(here, address, auth: known, filters: chosen);

    for (final (address, screen) in const [
      ('/legal/products/files/7', ProductFileScreen),
      ('/legal/products/39', ProductMarketsScreen),
      ('/legal/products/recalls/1?entity=1', ProductRecallScreen),
    ]) {
      link(address)!();
      await page.settle();
      expect(find.byType(screen), findsOneWidget, reason: address);
      Navigator.of(here).pop();
      await page.settle();
    }
    expect(link('/legal/elsewhere/3'), isNull);
  });

  // ─── In Arabic, at large text ───

  group('in Arabic nothing is left in English, turned round or cut, at large text', () {
    final pages = <String, (_Page?, Map<String, Object>, List<String>, String)>{
      'the list': (
        null,
        {
          '/legal/product-priorities': _lacking(),
          '/legal/product-summary': _summary({
            'expiring': [
              {
                'what': 'document',
                'id': 1,
                'kind': 'market_registration',
                'on': '2026-12-10',
                'days': -12,
                'file_id': 7,
                'product': 'Example Hand Gel 50ml',
                'market': 'Kuwait',
                'market_ar': 'الكويت',
              },
            ],
            'expiring_total': 1,
          }),
          '/legal/products': _products,
        },
        const [],
        'منذ 12 يوماً',
      ),
      'a file': (
        _theFile,
        {
          '/legal/product-files/7': {
            'data': {
              ...(_claimed(null)['data'] as Json),
              'requirements': _requirements([
                _asks({
                  'subject': 'ingredient',
                  'names': 'Example fragrance',
                  'limit': '1.000000',
                  'unit': 'percent',
                }),
              ], outstanding: 2),
            },
          },
        },
        const ['الادعاءات هنا', 'ملف السلامة'],
        'مطلبان ما زالا مفتوحين',
      ),
      'a product': (
        _theProduct,
        {'/legal/products/39': _whole, '/legal/products/39/batches': _batches()},
        const ['التركيبة', 'الدفعات'],
        'الإصدار 2',
      ),
      'a case': (
        _theRecall,
        {'/legal/product-recalls/1': _recall()},
        const ['القرارات'],
        'لا توجد في الدفاتر دفعة باسم LOT-9 لهذا المنتج',
      ),
      'a report': (
        _theReport,
        {'/legal/product-adverse-events/1': _report()},
        const [],
        'البلاغ AE-2026-0001',
      ),
      'the makers': (
        _theMakers,
        {
          '/legal/product-parties': _makers([_maker()]),
        },
        const ['Example Manufacturing GmbH'],
        'سارية',
      ),
    };

    for (final MapEntry(key: name, value: (page, answers, parts, says)) in pages.entries) {
      testWidgets(name, (tester) async {
        final opened = await openLegalScreen(
          tester,
          LegalModule.products,
          page: page,
          answers: answers,
          permissions: _owner,
          locale: 'ar',
          textScale: 1.5,
        );
        for (final part in parts) {
          await opened.tap(part);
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
                    RegExp(r'Example[\w ,-]*|EX[A-Z]*-[\w-]+|[A-Z]+-\d[\d-]*|WH2/Returns'),
                    '',
                  ),
                ),
          ),
          unorderedEquals([
            if (name == 'a case') ...[
              'A torn seal',
              'An invented reason.',
              'An invented reason.',
              'Held back.',
              'Please stop using it.',
            ],
            if (name == 'a file') ...['EXAMPLE EX-1', 'It names the same words.'],
            if (name == 'a report') ...['An invented account.', 'x@example.test'],
            if (name == 'a product') 'Consumables',
          ]),
        );
        expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
      });
    }
  });
}
