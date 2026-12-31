/// What an area of the compliance pages shows beside its registers, on a handset: the checks, the
/// entity's file, the reports and the search.
///
/// Each of them can come back with nothing, and nothing means something else in every one: nothing
/// was tested, nobody determined it, it was not searched, you may not see it. The tests hold each
/// page to saying which.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'compliance_answers.dart';
import 'compliance_pages.dart';
import 'legal_screen.dart';
import 'legal_texts.dart' show changeRow;

const _notConnected = {
  'key': 'example_source',
  'configured': false,
  'detail': 'No register is connected, so a person checked this.',
  'detail_ar': 'لا يوجد سجل متصل، لذا تحقق من هذا شخص.',
};

/// What keeps a figure or a name together in a line of the other direction.
final _marks = RegExp('[\u2066-\u2069]');

Json _duty(String key, String label, String arabic, List<String> panels, [Json over = const {}]) =>
    area(
      over: {
        'key': key,
        'label': label,
        'label_ar': arabic,
        'panels': panels,
        'record_kinds': <String>[],
        ...over,
      },
    );

// ─── Controls ───

final _controlWords = {
  'frequencies': wordList([('quarterly', 'Every quarter', 'كل ربع سنة')]),
  'results': wordList([
    ('effective', 'It worked', 'فعّال'),
    ('ineffective', 'It did not work', 'غير فعّال'),
  ]),
  'severities': wordList([('high', 'High', 'عالية'), ('low', 'Low', 'منخفضة')]),
  'exception_states': wordList([
    ('open', 'Not put right yet', 'لم يُعالَج بعد'),
    ('closed', 'Put right', 'عولج'),
  ]),
  'parts': wordList([('owner', 'Who is responsible for it', 'المسؤول عنه')]),
};

Json _control({bool complete = true, bool mayClose = false}) => {
  'id': 1,
  'control_key': 'PAY-1',
  'title': 'Two people release a payment',
  'title_ar': 'شخصان لإطلاق كل دفعة',
  'objective': 'No payment leaves on one signature.',
  'objective_ar': 'لا تخرج دفعة بتوقيع واحد.',
  'missing': [if (!complete) 'owner'],
  'complete': complete,
  'obligation': null,
  'risk': {'id': 4, 'withheld': true},
  'owner': {'id': 1, 'name': 'Example Reviewer'},
  'required_evidence': ['Payment log'],
  'test_frequency': 'quarterly',
  'tests': [
    {
      'id': 3,
      'result': 'ineffective',
      'tested_on': '2026-12-12',
      'tested_by': 'Test reader',
      'period_start': '2026-09-14',
      'period_end': '2026-12-12',
      'examined': [
        {'what': 'Payment log', 'document': null},
      ],
      'note': null,
    },
  ],
  'exceptions': [
    {
      'id': 6,
      'state': 'open',
      'severity': 'high',
      'description': 'One payment left on one signature.',
      'description_ar': 'خرجت دفعة بتوقيع واحد.',
      'owner': null,
      'remediation_plan': null,
      'target_date': '2027-01-03',
      'overdue': false,
      'closed_by': null,
      'closed_at': null,
      'may_close': mayClose,
    },
  ],
};

Map<String, Object> _controls(List<Json> rows, {required Json coverage}) => panelOf(
  _duty('internal_controls', 'Internal controls', 'الضوابط الداخلية', const ['controls']),
  {
    '$of/internal-controls': {
      'data': rows,
      'meta': {'coverage': coverage, 'words': _controlWords},
    },
  },
);

final _nothingToMeasure = unavailable(
  'no_activity',
  'No control is fully described yet.',
  'لا يوجد ضابط مكتمل التعريف بعد.',
);

// ─── The entity's own file ───

Json _file(Json onFile) => {'on_file': onFile};

final _regime = _duty(
  'privacy',
  'Privacy',
  'حماية البيانات',
  const ['regime'],
  {
    ..._file(const {
      'regime': {
        'state': 'undetermined',
        'label': 'Nobody has determined whether it applies',
        'label_ar': 'لم يحدد أحد بعد هل تنطبق',
        'basis': null,
        'basis_ar': null,
        'determined_by': null,
        'determined_on': null,
        'record_id': null,
        'rules_available': false,
      },
    }),
  },
);

/// Four markets: one with rules, one nobody has looked into, one whose rules nobody has worked
/// through and one nobody has verified.
final _markets = _duty(
  'e_commerce',
  'Selling online',
  'البيع عبر الإنترنت',
  const ['markets'],
  {
    'follows_the_market': true,
    'coverage': [
      country(
        'Kuwait',
        'الكويت',
        rows: [
          requirement(status: 'met'),
          requirement(status: 'not_met', over: {'id': 3}),
          requirement(over: {'id': 4}),
          requirement(asks: 'contract', over: {'id': 5}),
        ],
      ),
      country(
        'Germany',
        'ألمانيا',
        state: 'no_approved_rule_version',
        drafts: 12,
        rows: [
          requirement(asks: 'contract', status: 'met', over: {'id': 6}),
        ],
      ),
      country('France', 'فرنسا'),
      country('Oman', 'عُمان', state: 'market_not_verified'),
      country(
        'Bahrain',
        'البحرين',
        state: 'approved_versions_disagree',
        rows: [
          requirement(status: 'met', over: {'id': 7}),
        ],
      ),
    ],
  },
);

final _parties = _duty(
  'banking_kyc',
  'Banking, KYC and KYB',
  'البنوك واعرف عميلك',
  const ['registrations', 'parties'],
  {
    'external_source_state': _notConnected,
    ..._file(const {
      'registrations': [
        {
          'label': 'Chamber of commerce',
          'label_ar': 'غرفة التجارة',
          'number': 'CR-77',
          'authority': 'Example Registry',
          'authority_ar': 'السجل التجريبي',
          'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
          'registered_on': '2020-03-01',
          'ends_on': null,
          'lapsed': false,
        },
      ],
      'parties': [
        {
          'label': 'Shareholder',
          'label_ar': 'مساهم',
          'name': '•••',
          'withheld': true,
          'verified': false,
          'verified_by': null,
          'verified_at': null,
          'since': '2024-01-01',
        },
        {
          'label': 'Director',
          'label_ar': 'عضو إدارة',
          'name': 'Example Director',
          'withheld': false,
          'verified': true,
          'verified_by': 'Example Reviewer',
          'verified_at': '2026-12-01T09:00:00+00:00',
          'since': '2024-01-01',
        },
      ],
      'party_documents': [
        {
          'id': 5,
          'title': 'Bank mandate',
          'title_ar': 'تفويض البنك',
          'withheld': false,
          'version': 2,
          'expires_on': null,
        },
      ],
    }),
  },
);

// ─── Invoices, cases and changed texts ───

final _invoicing = _duty(
  'e_invoicing',
  'E-invoicing',
  'الفوترة الإلكترونية',
  const ['invoice_readiness'],
  const {'external_source_state': _notConnected},
);

Json _detail(String key, String label, String arabic, {bool? required, int blank = 0}) => {
  'field': key,
  'label': label,
  'label_ar': arabic,
  'required': required,
  'blank': blank,
  'not_known': 0,
};

final _invoices = {
  '$of/invoice-readiness': {
    'data': {
      'from': '2026-10-01',
      'to': '2026-12-31',
      'companies_not_verified': 1,
      'withheld_companies': 0,
      'checked': 59,
      'ready': const {'state': 'ok', 'value': 37},
      'mandates': [
        {
          'requirement_id': 12,
          'title': 'Issue invoices in an electronic format',
          'title_ar': 'إصدار الفواتير بصيغة إلكترونية',
          'jurisdiction': const {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
          'applicability': 'applies',
          'in_force_from': '2026-01-01',
        },
      ],
      'fields': [
        _detail('invoice_number', 'Invoice number', 'رقم الفاتورة'),
        _detail(
          'buyer_tax_number',
          'Tax number of the buyer',
          'الرقم الضريبي للمشتري',
          required: true,
          blank: 22,
        ),
      ],
      'invoices': {
        'data': [
          {
            'id': 9,
            'number': 'INV/2026/00267',
            'date': '2026-12-20',
            'company': const {'id': 1, 'name': 'First Trading'},
            'blank': ['buyer_tax_number'],
            'not_known': <String>[],
          },
        ],
        'total': 22,
      },
    },
    'meta': const {'legal_entity_id': 1},
  },
};

final _cases = _duty(
  'legal_cases',
  'Legal cases',
  'القضايا',
  const ['cases'],
  {
    'serves_every_entity': true,
    ..._file(const {
      'cases': {'open': 1, 'next_hearing_on': '2027-01-20', 'next_deadline': null},
    }),
  },
);

const _openCases = {
  'data': [
    {
      'id': 3,
      'masked': true,
      'title': null,
      'title_ar': null,
      'jurisdiction': 'Kuwait',
      'jurisdiction_ar': 'الكويت',
      'action_deadline': null,
      'hearing_on': '2027-01-20',
      'responsible': null,
    },
  ],
};

final _changes = tool('regulatory_change_impact', 'Changes in the law', 'تغيّر القوانين', const [
  'changes',
]);

final _changedTexts = {
  'data': [
    changeRow(
      over: {
        'source': {
          'id': 21,
          'name': 'Example Gazette',
          'name_ar': 'الجريدة التجريبية',
          'country_code': 'KW',
          'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
        },
      },
    ),
  ],
  'meta': {'total': 2, 'unread': 1},
};

// ─── Search and reports ───

final _search = tool('legal_knowledge_search', 'Search the law', 'البحث في القوانين', const [
  'knowledge',
]);

const _nothingFound = {
  'data': {
    'law': <Object>[],
    'rules': <Object>[],
    'documents': <Object>[],
    'not_searched': [
      {
        'what': 'inside_files',
        'en': 'Documents were searched by title, not by what is written inside them.',
        'ar': 'جرى البحث في المستندات بالعنوان، لا بما هو مكتوب داخلها.',
      },
    ],
  },
};

final _reports = tool('compliance_reports', 'Reports', 'التقارير', const ['reports']);

final _reportColumns = [
  {'key': 'title', 'type': 'text', 'label': 'Requirement', 'label_ar': 'المتطلب'},
  {'key': 'status', 'type': 'text', 'label': 'Status', 'label_ar': 'الحالة'},
  {'key': 'due_on', 'type': 'date', 'label': 'Due on', 'label_ar': 'تاريخ الاستحقاق'},
];

final _reportAnswers = {
  '/legal/compliance-modules': areas([area()]),
  '$of/compliance-reports': {
    'data': {
      'reports': [
        {
          'key': 'requirements',
          'label': 'Requirements',
          'label_ar': 'المتطلبات',
          'about': 'What is required, and where each stands.',
          'about_ar': 'ما هو مطلوب، وحالة كل متطلب.',
          'columns': _reportColumns,
          'statuses': wordList([
            ('unknown', 'Not assessed', 'لم يُقيَّم'),
            ('met', 'Met', 'مستوفى'),
          ]),
          'period': 'Only what falls due in the period.',
          'period_ar': 'ما يستحق خلال الفترة فقط.',
          'counts_documents': true,
        },
        {
          'key': 'dates',
          'label': 'Dates to meet',
          'label_ar': 'مواعيد يجب الالتزام بها',
          'about': 'What expires or falls due.',
          'about_ar': 'ما ينتهي أو يستحق.',
          'columns': _reportColumns,
          'statuses': <Json>[],
          'period': 'Only dates inside the period.',
          'period_ar': 'المواعيد الواقعة ضمن الفترة فقط.',
          'counts_documents': false,
        },
      ],
      'saved': <Json>[],
    },
    'meta': {
      'formats': ['csv'],
      'documents': wordList([
        ('with', 'With documents', 'لها مستندات'),
        ('without', 'Without any document', 'بلا أي مستند'),
      ]),
    },
  },
  '$of/compliance-reports/requirements': {
    'data': {
      'dataset': 'requirements',
      'columns': _reportColumns,
      'rows': [
        [
          {'en': 'Hold a storage permit', 'ar': 'حيازة تصريح تخزين'},
          {'en': 'Not assessed', 'ar': 'لم يُقيَّم'},
          '2027-01-31',
        ],
      ],
    },
    'meta': {'total': 1, 'withheld': 2, 'undated': 1},
  },
  '$of/compliance-reports/dates': {
    'data': {'dataset': 'dates', 'columns': _reportColumns, 'rows': <Object>[]},
    'meta': {'total': 0, 'withheld': 0, 'undated': 0},
  },
};

void main() {
  group('the controls the business runs on itself', () {
    testWidgets('one that is not fully described is neither working nor failing', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('internal_controls'),
        answers: _controls([_control(complete: false)], coverage: _nothingToMeasure),
      );

      inOrder(page, const ['Controls that worked when last tested', 'No control is fully']);
      expect(page.says('0%'), isFalse, reason: 'nothing measured is not nothing working');
      expect(page.says('1 is not fully described, and counts neither as'), isTrue);
      expect(page.lines.expand((line) => line.split('\n')), contains('Not fully described'));
      expect(page.says('Still missing: Who is responsible for it.'), isTrue);
      // What it answers for lies under its line, which opens there.
      await page.tap('Two people release a payment');
      expect(page.says('a risk whose title is withheld'), isTrue);
    });

    testWidgets('a fault is closed on proof, and not by whoever ran the test', (tester) async {
      final coverage = const {'state': 'ok', 'value': '0.00'};
      final theirs = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('internal_controls'),
        permissions: writer,
        answers: _controls([_control()], coverage: coverage),
      );

      expect(theirs.says('One payment left on one signature.'), isTrue);
      expect(theirs.says('1 fault found by a test is still open.'), isTrue);
      expect(theirs.says('Somebody other than whoever ran the test closes it.'), isTrue);
      expect(theirs.lines, contains('Plan the remedy'));
      expect(theirs.lines, isNot(contains('Close the fault')));

      final another = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('internal_controls'),
        permissions: writer,
        answers: {
          ..._controls([_control(mayClose: true)], coverage: coverage),
          'POST $of/internal-controls/exceptions/6/closure': {'data': <String, Object>{}},
        },
      );

      // It stands on the fault itself, over the list of the controls.
      await another.tap('Close the fault');
      await another.tap('Save');
      expect(writesOf(another), isEmpty, reason: 'not without proof');
      await another.choose('Proof that it was put right', 'Hosting agreement');
      await another.tap('Save');
      expect(writesOf(another).single.body, {'remediation_document_id': 7});
    });
  });

  group('what is on the entity’s file', () {
    testWidgets('whether a regulation reaches it is recorded by a person and never guessed', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.technology,
        page: areaOf('privacy'),
        answers: panelOf(_regime, const {}),
      );

      expect(page.lines, contains('Nobody has determined whether it applies'));
      expect(page.says('It is not guessed from an address or a language.'), isTrue);
      expect(page.says('No approved rule of that regulation is on file'), isTrue);
    });

    testWidgets(
      'each market says what it asks for, and one nobody has a rule for is not left out',
      (tester) async {
        final page = await openLegalScreen(
          tester,
          LegalModule.technology,
          page: areaOf('e_commerce'),
          answers: panelOf(_markets, const {}),
        );
        String below(String market) => page.lines[page.lines.indexOf(market) + 1];

        expect(below('Kuwait'), 'Law: 1 of 3 met, Not assessed: 1, Not met: 1');
        expect(page.lines, contains('Contract: 0 of 1 met, Not assessed: 1'));
        inOrder(page, const [
          'Germany',
          'Contract: 1 of 1 met',
          'No approved rule covers this market, so what its law asks is not known. Drafts waiting for approval: 12.',
          'France',
        ]);
        expect(
          below('France'),
          'Approved rules cover this market. Nothing has been listed from them yet.',
        );
        expect(
          below('Oman'),
          'Nobody has verified that the business sells here, so its rules are not applied.',
        );
        inOrder(page, const [
          'Bahrain',
          'Law: 1 of 1 met',
          'Two approved versions of one rule are both in force today, so nothing is concluded from either.',
        ]);
        expect(
          page.lines,
          isNot(contains('By country and activity')),
          reason: 'the same thing is not said twice on the page',
        );
      },
    );

    testWidgets('a name is withheld as a name, and nobody unverified is called verified', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('banking_kyc'),
        answers: panelOf(_parties, const {}),
      );

      expect(page.says('No register is connected, so a person checked this.'), isTrue);
      inOrder(page, const ['Chamber of commerce', 'CR-77', 'No end recorded']);
      inOrder(page, const ['Name withheld', 'Not verified', 'Example Director', 'Verified']);
      expect(page.says('•••'), isFalse);
    });

    testWidgets('a case whose title is withheld is counted, and a day nobody noted is said', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('legal_cases'),
        answers: panelOf(_cases, const {'$of/cases': _openCases}),
      );

      expect(page.lines[page.lines.indexOf('Open cases') + 1], '1');
      expect(page.says('Next answer due: Not recorded'), isTrue);
      expect(page.lines, contains('Title withheld'));
      expect(page.asked.last.query, {'open': '1'});
    });
  });

  group('what was read, and what was not', () {
    testWidgets('a complete invoice is only complete, and what no rule asks is not known', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('e_invoicing'),
        answers: panelOf(_invoicing, _invoices),
      );

      expect(page.lines[page.lines.indexOf('Invoices with every required detail') + 1], '37');
      expect(page.says('59 invoices were read.'), isTrue);
      expect(page.says('1 linked company is not verified, and its invoices are left out.'), isTrue);
      inOrder(page, const ['Tax number of the buyer', 'Empty: 22', 'Invoice number']);
      // What no invoice lacks is one line of names, and each says there whether a rule asks for it.
      await page.tap('Empty: 0');
      expect(page.says('Required: Not known'), isTrue);
      expect(page.says('The first 1 of 22.'), isTrue);
      expect(
        page.lines.where((line) => RegExp('cleared|accepted|submitted').hasMatch(line)),
        isEmpty,
      );
      final asked = page.asked.firstWhere((one) => one.path.endsWith('invoice-readiness'));
      expect(asked.query.keys, containsAll(['from', 'to']));
    });

    testWidgets('a text that reads differently is not yet called a change in the law', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('regulatory_change_impact'),
        answers: panelOf(_changes, {'/legal/changes': _changedTexts}),
      );

      inOrder(page, const [
        'Changed texts nobody has read again',
        '1 more has been read and waits for a decision.',
        'A page that reads differently is not yet a change in the law.',
        'Example Gazette',
      ]);
      expect(page.asked.lastWhere((one) => one.path == '/legal/changes').query, {
        'state': 'open',
        'module': 'regulatory_change_impact',
      });
    });

    testWidgets('a search that finds nothing says what it did not look through', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('legal_knowledge_search'),
        answers: panelOf(_search, const {'$of/legal-knowledge': _nothingFound}),
      );

      await page.enter('A word or a phrase', 'l');
      await page.tap('Search');
      expect(
        page.asked.map((one) => one.path),
        isNot(contains('$of/legal-knowledge')),
        reason: 'one letter is in everything',
      );

      await page.enter('A word or a phrase', ' lease ');
      await page.tap('Search');
      expect(page.asked.last.query, {'q': 'lease'});
      inOrder(page, const [
        'Nothing found for lease',
        'Nothing found is not the same as nothing written.',
        'Not searched',
        'not by what is written inside them',
      ]);
    });
  });

  group('a report', () {
    testWidgets('asks the server for what it was narrowed to, and says what is withheld', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_reports'),
        permissions: writer,
        answers: panelOf(_reports, _reportAnswers),
      );

      expect(page.says('2 lines are withheld from you.'), isTrue);
      expect(page.says('Hold a storage permit'), isTrue);
      expect(page.lines, contains('Keep this report'));
      expect(page.says('Download as'), isFalse, reason: 'a file needs its own permission');

      await page.tap('Filters');
      expect(page.lines, isNot(contains('Other legal entities')), reason: 'there is nobody to add');
      await page.choose('Status', 'Met');
      await page.choose('Columns to show', 'Due on');
      await page.tap('Apply');
      await page.tap('Apply');
      final asked = page.asked.last;
      expect(asked.path, '$of/compliance-reports/requirements');
      expect(asked.query['status'], 'met');
      expect(page.says('Met, Columns: 2 of 3'), isTrue);
    });

    testWidgets('is asked about a period and by its papers, and says what it could not place', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_reports'),
        permissions: writer,
        answers: panelOf(_reports, _reportAnswers),
      );
      Future<void> pick(String field, String day) async {
        await page.tap(field);
        await page.tap(day);
        await page.tap('Take this day');
      }

      expect(
        page.says('1 line carries no day that would place it in the period, and is left out.'),
        isTrue,
      );

      await page.tap('Filters');
      expect(page.says('Only what falls due in the period.'), isTrue);
      await page.choose('Documents', 'Without any document');
      await pick('From', '20');
      await pick('Until', '10');
      final before = page.asked.length;
      await page.tap('Apply');
      expect(page.says('This day comes before the first one.'), isTrue);
      expect(page.asked, hasLength(before), reason: 'a period turned around is no question');

      await pick('Until', '25');
      await page.tap('Apply');
      final asked = page.asked.last;
      expect(asked.path, '$of/compliance-reports/requirements');
      expect(asked.query['documents'], 'without');
      expect(asked.query['from'], endsWith('-20'));
      expect(asked.query['to'], endsWith('-25'));

      // The other report keeps the period, and is not asked for papers it knows nothing of.
      await page.choose('Report', 'Dates to meet');
      final other = page.asked.last;
      expect(other.path, '$of/compliance-reports/dates');
      expect(other.query, isNot(contains('documents')));
      expect(other.query['from'], asked.query['from']);
    });

    testWidgets('about several entities is asked at their own address and says whose a line is', (
      tester,
    ) async {
      const together = '/legal/compliance-reports/dates';
      final one = {'en': 'First Trading LLC', 'ar': 'الشركة الأولى للتجارة'};
      final two = {'en': 'Second Trading LLC', 'ar': 'الشركة الثانية للتجارة'};
      final own = mapOf(_reportAnswers['$of/compliance-reports']);
      Json kept(int id, String name, Json filters, int closed) => {
        'id': id,
        'name': name,
        'dataset': 'dates',
        'columns': ['title', 'status', 'due_on'],
        'filters': filters,
        'entities_left_out': closed,
      };
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_reports'),
        permissions: writer,
        answers: panelOf(_reports, {
          ..._reportAnswers,
          '$of/compliance-reports': {
            'data': {
              ...mapOf(own['data']),
              'saved': [
                kept(4, 'Both of us', {
                  'entities': [1, 2],
                }, 0),
                kept(5, 'The whole group', const {}, 2),
              ],
            },
            'meta': {
              ...mapOf(own['meta']),
              'entities': [
                {'id': 2, 'label': two['en'], 'label_ar': two['ar']},
              ],
            },
          },
          together: {
            'data': {
              'dataset': 'dates',
              'columns': [
                {
                  'key': 'entity',
                  'type': 'text',
                  'label': 'Legal entity',
                  'label_ar': 'الكيان القانوني',
                },
                ..._reportColumns,
              ],
              'rows': [
                [
                  one,
                  {'en': 'Early permit', 'ar': 'تصريح أول'},
                  null,
                  '2027-01-10',
                ],
                [
                  two,
                  {'en': 'Later permit', 'ar': 'تصريح لاحق'},
                  null,
                  '2027-01-20',
                ],
              ],
            },
            'meta': {'total': 2, 'withheld': 0, 'undated': 0},
          },
          'POST $of/compliance-reports/saved': {'data': <String, Object>{}},
        }),
      );

      await page.tap('Kept reports');
      expect(page.says('It also covers 2 legal entities that are not open to you.'), isTrue);
      expect(page.asked.map((asked) => asked.path), isNot(contains(together)));

      await page.tap('Both of us');
      expect(page.asked.last.path, together);
      expect(page.asked.last.query, containsPair('entities[]', '2'));
      expect(page.says('Later permit'), isTrue, reason: 'a line is called by what it is about');
      // A line leaves out the year that runs, and says that of any other.
      final due = const Formats('en').dayInList('2027-01-20').replaceAll(_marks, '');
      expect(page.says('Due on $due, Second Trading LLC'), isTrue);

      // Kept again, the question names this entity as well as the other one.
      await page.tap('Keep this report');
      await page.enter('Name', 'Ours');
      await page.tap('Save');
      expect(mapOf(writesOf(page).single.body)['entities'], [1, 2]);

      // Without the other one the question is this entity's own, and goes to its own address.
      await page.tap('Filters');
      await page.choose('Other legal entities', 'Second Trading LLC');
      await page.tap('Apply');
      await page.tap('Apply');
      expect(page.asked.last.path, '$of/compliance-reports/dates');
      expect(page.asked.last.query, isNot(contains('entities[]')));
    });

    testWidgets('on the papers relied on says what each was relied on for', (tester) async {
      const mandate = {'en': 'Bank mandate', 'ar': 'تفويض البنك'};
      const payment = {'en': 'Two people release a payment', 'ar': 'شخصان لإطلاق كل دفعة'};
      const area = {'en': 'Internal controls', 'ar': 'الضوابط الداخلية'};
      Json column(String key, String label) => {
        'key': key,
        'type': 'text',
        'label': label,
        'label_ar': label,
      };
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_reports'),
        permissions: writer,
        answers: panelOf(_reports, {
          ..._reportAnswers,
          '$of/compliance-reports/requirements': {
            'data': {
              'dataset': 'requirements',
              'columns': [
                column('document', 'Document'),
                column('supports', 'What it supports'),
                column('supports_a', 'Relied on for'),
                column('module', 'Area'),
              ],
              'rows': [
                [
                  mandate,
                  payment,
                  {'en': 'A test of a control', 'ar': 'اختبار ضابط'},
                  area,
                ],
                [
                  mandate,
                  payment,
                  {'en': 'A failure put right', 'ar': 'معالجة إخفاق'},
                  area,
                ],
              ],
            },
            'meta': {'total': 2, 'withheld': 0, 'undated': 0},
          },
        }),
      );

      // The same paper about the same control: only this tells one line from the other.
      const about = 'Two people release a payment';
      expect(page.says('$about, a test of a control, internal controls'), isTrue);
      expect(page.says('$about, a failure put right, internal controls'), isTrue);
    });

    testWidgets('is kept as a question and taken as a file by whoever may', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_reports'),
        permissions: [...writer, 'reports.export'],
        answers: panelOf(_reports, {
          ..._reportAnswers,
          'POST $of/compliance-reports/saved': {'data': <String, Object>{}},
        }),
      );

      expect(page.lines, contains('Download as CSV'));
      await page.tap('Keep this report');
      expect(page.says('It keeps the question, not the answer.'), isTrue);
      await page.enter('Name', 'Every requirement');
      await page.tap('Save');
      expect(mapOf(writesOf(page).single.body), containsPair('name', 'Every requirement'));
      expect(mapOf(writesOf(page).single.body), isNot(contains('rows')));
    });
  });

  group('what the registers rest on', () {
    final evidence = tool('compliance_evidence', 'Evidence', 'الأدلة', const ['evidence']);
    Map<String, Object> answers({required bool mayPackage}) => panelOf(evidence, {
      '/legal/compliance-modules': areas([area()]),
      '$of/compliance-reports': {
        'data': {
          'reports': [
            {
              'key': 'evidence',
              'label': 'Evidence',
              'label_ar': 'الأدلة',
              'about': 'The documents relied on.',
              'about_ar': 'المستندات التي جرى الاستناد إليها.',
              'columns': _reportColumns,
              'statuses': <Json>[],
              'counts_documents': false,
            },
          ],
          'saved': <Json>[],
        },
        'meta': {
          'formats': ['csv'],
          'documents': <Json>[],
          'may_package': mayPackage,
        },
      },
      '$of/compliance-reports/evidence': {
        'data': {'dataset': 'evidence', 'columns': _reportColumns, 'rows': <Json>[]},
        'meta': {'total': 0, 'withheld': 0, 'undated': 0},
      },
      'POST $of/compliance-reports/evidence-package': {
        'data': {'id': 7, 'status': 'completed'},
      },
    });

    testWidgets('is taken as one package by whoever may see all of it', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_evidence'),
        permissions: const ['legal.view', 'reports.export'],
        answers: answers(mayPackage: true),
      );

      expect(page.says('The originals stay here.'), isTrue);
      await page.tap('Download the package');
      expect(writesOf(page).single.path, '$of/compliance-reports/evidence-package');
    });

    testWidgets('that takes long says how it stands, and why where it stops', (tester) async {
      var asked = 0;
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_evidence'),
        permissions: const ['legal.view', 'reports.export'],
        answers: {
          ...answers(mayPackage: true),
          'POST $of/compliance-reports/evidence-package': {
            'data': {'id': 7, 'format': 'zip', 'status': 'queued'},
          },
          '/exports/7': (_) => {
            'data': {
              'id': 7,
              'format': 'zip',
              'status': asked++ == 0 ? 'running' : 'failed',
              'progress_rows': 5000,
              'error': 'Your role no longer includes what this file would hold.',
            },
          },
        },
      );

      await page.tap('Download the package');
      expect(page.says('It is waiting its turn.'), isTrue);
      await tester.pump(const Duration(seconds: 3));
      await tester.pump();
      expect(page.says('It is being written. 5,000 rows so far'), isTrue);
      await tester.pump(const Duration(seconds: 3));
      await tester.pump();
      expect(
        page.says('The file was not made. Your role no longer includes what this file would hold.'),
        isTrue,
      );
      expect(writesOf(page), hasLength(1));
    });

    testWidgets('is offered to nobody who could only be given a part', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_evidence'),
        permissions: const ['legal.view', 'reports.export'],
        answers: answers(mayPackage: false),
      );

      expect(page.lines, isNot(contains('Evidence package')));
    });
  });

  group('in both languages', () {
    /// Names, numbers and what somebody typed, which stay as they were written.
    final written = RegExp(
      r'Example (Reviewer|Director|owner)|Test reader|First Trading|Payment log|PAY-1|CR-77|INV/2026/00267|CSV',
    );
    final pages = <String, (String, Map<String, Object>)>{
      'controls': ('internal_controls', _controls([_control()], coverage: _nothingToMeasure)),
      'a regulation': ('privacy', panelOf(_regime, const {})),
      'the people behind an entity': ('banking_kyc', panelOf(_parties, const {})),
      'markets': ('e_commerce', panelOf(_markets, const {})),
      'open cases': ('legal_cases', panelOf(_cases, const {'$of/cases': _openCases})),
      'invoices': ('e_invoicing', panelOf(_invoicing, _invoices)),
      'changed texts': (
        'regulatory_change_impact',
        panelOf(_changes, {'/legal/changes': _changedTexts}),
      ),
      'a search': ('legal_knowledge_search', panelOf(_search, const {})),
      'reports': ('compliance_reports', panelOf(_reports, _reportAnswers)),
    };

    for (final MapEntry(key: name, value: (key, answers)) in pages.entries) {
      readsInBothLanguages(name, areaOf(key), answers, names: written);
    }
  });
}
