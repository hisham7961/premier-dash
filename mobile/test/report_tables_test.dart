/// A report as somebody reads it on a phone: a statement with its lines under their headings, a
/// ledger account by account, a list of records, and the page that lists the files made of them.
/// The web reads the same rows in `pages/reportCentre.test.mjs`.
library;

import 'package:flutter/widgets.dart' show Size;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show Scaffold;
import 'package:premier_dashboard/models/exports.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/models/reports.dart';
import 'package:premier_dashboard/ui/screens/exports_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/pricing_file_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

typedef _Json = Map<String, dynamic>;

const _formats = ['csv', 'xlsx', 'pdf', 'xml', 'json'];

_Json _column(String id, String type, String label, {bool localised = false, bool leads = false}) =>
    {
      'id': id,
      'type': type,
      'label': label,
      'label_ar': '$label ع',
      'localised': localised,
      'leads': leads,
      'currency_from': type == 'money' ? 'currency' : null,
    };

_Json _report(String id, String label, List<_Json> columns) => {
  'id': id,
  'category': 'finance',
  'label': label,
  'label_ar': '$label ع',
  'description': '$label in a line.',
  'description_ar': '$label في سطر.',
  'kind': 'records',
  'available': true,
  'formats': _formats,
  'columns': columns,
  'filters': ['period', 'companies'],
};

final _line = _column('line', 'text', 'Line', localised: true);
final _note = _column('note', 'text', 'Note', localised: true);
final _company = _column('company', 'text', 'Company');
final _currency = _column('currency', 'text', 'Currency');

final _profit = _report('profit_and_loss', 'Profit and loss', [
  _company,
  _column('account', 'text', 'Account'),
  _line,
  _column('amount', 'money', 'This period'),
  _column('prior', 'money', 'Period before'),
  _currency,
  _note,
]);
final _return = _report('vat_return', 'VAT return', [
  _company,
  _line,
  _column('base', 'money', 'On'),
  _column('rate', 'decimal', 'Rate, %'),
  _column('amount', 'money', 'Amount'),
  _currency,
  _column('rule', 'text', 'Rule', localised: true),
  _column('rule_version', 'text', 'Version'),
  _note,
]);
final _ledger = _report('general_ledger', 'General ledger', [
  _company,
  _column('account', 'text', 'Account'),
  _column('account_name', 'text', 'Account name'),
  _column('date', 'date', 'Date'),
  _column('entry', 'text', 'Entry'),
  _column('description', 'text', 'Description', leads: true),
  _column('counterparty', 'text', 'Counterparty'),
  _column('journal', 'text', 'Journal', localised: true),
  _column('debit', 'money', 'Debit'),
  _column('credit', 'money', 'Credit'),
  _column('balance', 'money', 'Balance after'),
  _currency,
]);
final _documents = _report('tax_documents', 'Tax documents', [
  _company,
  _column('document', 'text', 'Document', leads: true),
  _column('tax', 'money', 'Tax'),
  _currency,
]);

final _pricing = _report('transfer_pricing', 'Transfer pricing', [
  _company,
  _line,
  _column('kind', 'text', 'Transaction', localised: true),
  _column('date', 'date', 'Date'),
  _column('amount', 'money', 'Amount'),
  _currency,
  _column('method', 'text', 'Method', localised: true),
  _column('evidence', 'text', 'Evidence', localised: true),
  _column('conclusion', 'text', 'Conclusion', localised: true),
  _column('review', 'text', 'Reviewer’s note'),
  _note,
]);
const _twoSentences = '\u2068التكلفة مضافاً إليها هامش.\u2069 \u2068Nothing is added there.\u2069';
final _dealings = _report('related_party', 'Dealings with related parties', [
  _company,
  _column('party', 'text', 'Related party', localised: true),
  _column('basis', 'text', 'Why they are related', localised: true),
  _column('kind', 'text', 'Transaction', localised: true),
  _column('date', 'date', 'Date'),
  _column('document', 'text', 'Document', localised: true, leads: true),
  _column('amount', 'money', 'Amount'),
  _currency,
  _note,
]);

_Json _said(String company, String level, String name, [_Json over = const {}]) => {
  'company': company,
  'level': level,
  'account': null,
  'line': name,
  'line_ar': '$name ع',
  'amount': null,
  'prior': null,
  'currency': null,
  'note': null,
  'note_ar': null,
  ...over,
};

final _profitRows = [
  _said('First Trading', 'heading', 'Income'),
  _said('First Trading', 'account', 'Product sales', {
    'account': '4000',
    'amount': '451371.854',
    'prior': '728923.681',
    'currency': 'KWD',
  }),
  _said('First Trading', 'total', 'Net profit', {
    'amount': '370075.154',
    'currency': 'KWD',
    'note': 'Period before: no cost of sales was posted.',
    'note_ar': 'الفترة السابقة: لم تُرحَّل تكلفة.',
  }),
  _said('First Trading', 'memo', 'Compared with October 2026'),
  _said('Second Trading', 'heading', 'Income'),
  _said('Second Trading', 'account', 'Product sales', {
    'account': '4000',
    'amount': '3329262.67',
    'prior': '2114000.10',
    'currency': 'AED',
  }),
];

_Json _posted([_Json over = const {}]) => {
  'company': 'First Trading',
  'account': '1010',
  'account_name': 'Bank',
  'date': '2026-11-26',
  'entry': 'PAY/7',
  'description': 'Payment received',
  'counterparty': 'Example Buyer',
  'journal': 'Bank journal',
  'journal_ar': 'دفتر البنك',
  'debit': '15421.178',
  'credit': '0.000',
  'balance': '4315997.030',
  'currency': 'KWD',
  ...over,
};

final _postings = [
  _posted(),
  _posted({
    'date': '2026-11-27',
    'entry': 'PAY/8',
    'description': 'Supplier paid',
    'debit': '0.000',
    'credit': '43716.214',
    'balance': '4272280.816',
  }),
  _posted({
    'account': '4000',
    'account_name': 'Sales',
    'entry': 'INV/15',
    'description': 'Goods',
    'debit': '0.000',
    'credit': '4548.846',
    'balance': '-4548.846',
    'source': {'type': 'invoice', 'id': 1073},
  }),
  _posted({
    'company': 'Second Trading',
    'balance': null,
    'currency': 'AED',
    'debit': '10.00',
    'credit': '0.00',
  }),
];

/// What the centre asks for as it opens, with one report answered.
Map<String, Object> _centre(_Json report, List<_Json> rows, [_Json meta = const {}]) => {
  '/reports': {
    'data': [
      {
        'id': 'finance',
        'label': 'Finance',
        'label_ar': 'المالية',
        'reports': [_profit, _return, _ledger, _documents, _pricing, _dealings],
      },
    ],
    'meta': <String, dynamic>{},
  },
  '/reports/${report['id']}': {
    'data': {'columns': report['columns'], 'rows': rows, 'totals': <String, dynamic>{}},
    'meta': {
      'report': report['id'],
      'kind': 'records',
      'available': true,
      'formats': _formats,
      'total': rows.length,
      'per_page': 25,
      'current_page': 1,
      'last_page': 1,
      ...meta,
    },
  },
};

const _one = [Company(id: 1, name: 'First Trading', displayName: 'First Trading', currency: 'KWD')];
const _two = [
  ..._one,
  Company(id: 2, name: 'Second Trading', displayName: 'Second Trading', currency: 'AED'),
];

Future<LegalScreen> _open(
  WidgetTester tester,
  _Json report,
  Map<String, Object> answers, {
  List<Company> companies = _two,
  String locale = 'en',
  List<String> permissions = const ['reports.view', 'reports.export', 'finance.view'],
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.filings,
  answers: answers,
  page: (auth, filters) => ReportsScreen(
    auth: auth,
    filters: filters
      ..setAvailable(companies)
      ..setCompanies({for (final company in companies) company.id}),
    opening: '${report['id']}',
  ),
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// Each of [words] stands on the page after the one before it.
void _inOrder(LegalScreen page, List<String> words) {
  final all = page.lines.join('\n');
  var at = 0;
  for (final one in words) {
    final found = all.indexOf(one, at);
    expect(found, greaterThanOrEqualTo(0), reason: '"$one" does not follow in:\n$all');
    at = found + one.length;
  }
}

void main() {
  test('a report is read as the paper it is, whatever its columns are called', () {
    ReportShape shape(_Json report) =>
        ReportInfo.from({...report, 'dimensions': const <String>[]}).shape;

    expect(shape(_profit), ReportShape.statement);
    expect(shape(_ledger), ReportShape.ledger);
    expect(shape(_documents), ReportShape.records);
  });

  testWidgets(
    'a statement names each company and its currency once, and a heading is not a figure nobody has',
    (tester) async {
      final page = await _open(tester, _profit, _centre(_profit, _profitRows));
      _inOrder(page, [
        'First Trading',
        'KWD',
        'This period',
        'Income',
        '4000',
        'Product sales',
        '451,371.854',
        'Period before',
        '728,923.681',
        'Net profit',
        '370,075.154',
        'Period before',
        'Not available',
        'Period before: no cost of sales was posted.',
        'Compared with October 2026',
        'Second Trading',
        'AED',
        '3,329,262.67',
      ]);
      for (final once in ['First Trading', 'Second Trading', 'KWD', 'AED']) {
        expect(page.times(once), 1, reason: once);
      }
      // The figure of the period before is the one thing that is missing here, and it is missing
      // once.
      expect(page.times('Not available'), 1);

      final arabic = await _open(tester, _profit, _centre(_profit, _profitRows), locale: 'ar');
      _inOrder(arabic, ['First Trading', 'KWD', 'Income ع', '451,371.854', 'لم تُرحَّل تكلفة']);
      expect(arabic.driftingFigures(), isEmpty);
    },
  );

  testWidgets('a statement in two currencies says the currency beside each figure', (tester) async {
    final page = await _open(
      tester,
      _profit,
      _centre(_profit, [
        _profitRows[1],
        {
          ..._profitRows[1],
          'line': 'Sales abroad',
          'amount': '12.50',
          'prior': '3.25',
          'currency': 'USD',
        },
      ]),
    );
    _inOrder(page, ['451,371.854 KWD', '728,923.681 KWD', '12.50 USD', '3.25 USD']);
  });

  testWidgets('a tax line names the rule that made it, and says why where there is no figure', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _return,
      _centre(_return, [
        _said('First Trading', 'line', 'Ordinary sales', {
          'base': '1000.000',
          'rate': '5',
          'amount': '50.000',
          'currency': 'KWD',
          'rule': 'Value added tax',
          'rule_ar': 'ضريبة القيمة المضافة',
          'rule_version': '7',
        }),
        _said('First Trading', 'line', 'Exports', {
          'currency': 'KWD',
          'note': 'No approved rule says how exports are taxed.',
        }),
        _said('First Trading', 'total', 'Net payable', {'currency': 'KWD'}),
      ]),
      companies: _one,
    );
    _inOrder(page, [
      'Ordinary sales',
      '50.000',
      'On',
      '1,000.000',
      'Rate, %',
      '5',
      'By Value added tax, version 7',
      'Exports',
      'No approved rule says how exports are taxed.',
      'Net payable',
      'Not available',
    ]);
    // The reason stands where the figure would have, and only the total is left without one.
    expect(page.times('Not available'), 1);
    await page.tap('Export');
    for (final format in _formats) {
      expect(page.times(format.toUpperCase()), 1, reason: format);
    }
  });

  testWidgets('a ledger is read account by account, with each entry on the side it stands on', (
    tester,
  ) async {
    final page = await _open(tester, _ledger, _centre(_ledger, _postings));
    _inOrder(page, [
      'First Trading',
      'KWD',
      '1010',
      'Bank',
      '26 Nov 2026',
      'Payment received',
      'PAY/7',
      'Example Buyer',
      'Debit',
      '15,421.178',
      'Balance after',
      '4,315,997.030',
      'Supplier paid',
      'Credit',
      '43,716.214',
      '4000',
      'Sales',
      'Goods',
      'INV/15',
      '4,548.846',
      'Second Trading',
      'AED',
      'not read back to their beginning',
      '10.00',
    ]);
    expect(page.times('1010'), 2, reason: 'an account heads its entries once in each company');
    expect(page.times('0.000'), 0, reason: 'the side an entry does not stand on is blank');
    expect(page.times('Not available'), 0);
    expect(page.times('not read back'), 1);

    final arabic = await _open(tester, _ledger, _centre(_ledger, _postings), locale: 'ar');
    _inOrder(arabic, ['Bank', 'دفتر البنك', 'Debit ع', 'لم تُقرأ هذه الدفاتر من بدايتها']);
    expect(arabic.driftingFigures(), isEmpty);
  });

  testWidgets('an entry opens the invoice it came from, for a reader who may see invoices', (
    tester,
  ) async {
    final invoice = {
      '/invoices/1073': {'data': <String, dynamic>{}},
    };
    final page = await _open(tester, _ledger, {..._centre(_ledger, _postings), ...invoice});
    await page.tap('Goods');
    expect(find.byType(RecordDetailScreen), findsOneWidget);
    expect(page.asked.last.path, '/invoices/1073');

    // Reading a report of the ledger does not open the invoice behind it.
    final reader = await _open(
      tester,
      _ledger,
      _centre(_ledger, _postings),
      permissions: const ['reports.view'],
    );
    await reader.tap('Goods');
    expect(find.byType(RecordDetailScreen), findsNothing);
  });

  testWidgets('a list about one company does not repeat it on every row', (tester) async {
    final rows = [
      {'company': 'First Trading', 'document': 'INV/15', 'tax': '227.442', 'currency': 'KWD'},
      {
        'company': 'First Trading',
        'level': 'total',
        'document': 'Total',
        'tax': '227.442',
        'currency': 'KWD',
      },
    ];
    final one = await _open(tester, _documents, _centre(_documents, rows), companies: _one);
    expect(one.times('First Trading'), 0);
    // What all the figures are is said once, over them.
    _inOrder(one, ['Tax', 'INV/15', '227.442 KWD', 'Total', '227.442 KWD']);

    final several = await _open(tester, _documents, _centre(_documents, rows));
    expect(several.times('First Trading'), 2);
  });

  final priced = [
    _said('First Trading', 'heading', 'Goods with Example Sister', {
      'method': '\u2068Cost plus.\u2069 \u2068Nothing is added there.\u2069',
      'method_ar': _twoSentences,
      'evidence': 'An invented study of 2026.',
      'evidence_ar': 'An invented study of 2026.',
      'note': 'Version 1, a draft.',
      'note_ar': 'الإصدار 1، مسودة.',
      'source': {'type': 'page', 'page': '/legal/cross-border/transfer-pricing/4?entity=1'},
    }),
    _said('First Trading', 'account', 'INV/15', {
      'kind': 'Sold',
      'date': '2026-11-26',
      'amount': '4200.000',
      'currency': 'KWD',
      'source': {'type': 'invoice', 'id': 1073},
    }),
    _said('First Trading', 'total', 'Total sold', {
      'kind': 'Sold',
      'amount': '4200.000',
      'currency': 'KWD',
    }),
    _said('First Trading', 'account', 'Loan with Example Sister', {'note': 'Agreement: a loan'}),
  ];

  testWidgets('what was argued about a price stands once over what it covers, and opens its file', (
    tester,
  ) async {
    const reader = ['reports.view', 'finance.view', 'legal.view'];
    final page = await _open(
      tester,
      _pricing,
      {..._centre(_pricing, priced), '/legal/entities/1/transfer-pricing/4': 404},
      companies: _one,
      permissions: reader,
    );

    _inOrder(page, [
      'Goods with Example Sister',
      'Version 1, a draft.',
      'Method',
      'Cost plus. Nothing is added there.',
      'Evidence',
      'An invented study of 2026.',
      'INV/15',
      '4,200.000',
      'Date',
      '26 Nov 2026',
      'Total sold',
      '4,200.000',
      'Loan with Example Sister',
      'Agreement: a loan',
    ]);
    // A point nobody made has no line, a total has no date, and what it adds up is in its name.
    for (final words in ['Conclusion', 'Reviewer’s note', 'Transaction', 'Not available']) {
      expect(page.times(words), 0, reason: words);
    }
    expect(page.times('Date'), 1);
    expect(page.driftingFigures(), isEmpty);

    await page.tap('Goods with Example Sister');
    expect(find.byType(PricingFileScreen), findsOneWidget);
    expect(page.asked.last.path, '/legal/entities/1/transfer-pricing/4');

    final arabic = await _open(
      tester,
      _pricing,
      _centre(_pricing, priced),
      companies: _one,
      permissions: reader,
      locale: 'ar',
    );
    _inOrder(arabic, ['الإصدار 1، مسودة.', 'Method ع', 'التكلفة مضافاً إليها هامش.']);
    // One fence around both would lay them out left to right, the second sentence first.
    expect(find.text(_twoSentences), findsOneWidget);
    expect(arabic.driftingFigures(), isEmpty);
  });

  _Json dealing(String company, _Json over) => {
    'company': company,
    'party': 'Example Sister',
    'party_ar': 'الشقيقة',
    'basis': 'Common ownership',
    'basis_ar': 'ملكية مشتركة',
    'kind': 'Sold',
    'currency': 'KWD',
    'level': 'account',
    ...over,
  };
  final dealt = [
    dealing('First Trading', {
      'date': '2026-11-26',
      'document': 'INV/15',
      'document_ar': 'INV/15',
      'amount': '4200.000',
      'source': {'type': 'invoice', 'id': 1073},
    }),
    dealing('First Trading', {
      'date': '2026-11-28',
      'document': 'RINV/2',
      'document_ar': 'RINV/2',
      'amount': '-200.000',
      'note': 'Credit note given',
      'note_ar': 'إشعار دائن صادر',
    }),
    dealing('First Trading', {
      'document': 'Total sold',
      'document_ar': 'إجمالي البيع',
      'amount': '4000.000',
      'level': 'total',
    }),
    {
      'company': 'First Trading',
      'party': 'Example Holding',
      'party_ar': 'القابضة',
      'basis': 'Control',
      'basis_ar': 'سيطرة',
      'note': 'No contact is chosen for this party.',
      'note_ar': 'لم تُختر جهة اتصال لهذا الطرف.',
      'level': 'memo',
    },
    // The same party, of another company's.
    dealing('Second Trading', {
      'date': '2026-11-30',
      'document': 'BILL/7',
      'document_ar': 'BILL/7',
      'amount': '10.000',
    }),
    {
      'company': 'Third Trading',
      'note': 'Nobody has confirmed whose books these are.',
      'note_ar': 'لم يؤكد أحد لمن هذه الدفاتر.',
      'level': 'memo',
    },
  ];

  testWidgets(
    'what was done with a party stands under its name, and what is not covered beside it',
    (tester) async {
      final page = await _open(tester, _dealings, _centre(_dealings, dealt));

      _inOrder(page, [
        'First Trading',
        'Example Sister',
        'Common ownership',
        'INV/15',
        '4,200.000',
        'Date',
        '26 Nov 2026',
        'RINV/2',
        '−200.000',
        'Credit note given',
        'Total sold',
        '4,000.000',
        'Example Holding',
        'Control',
        'No contact is chosen for this party.',
        'Second Trading',
        'Example Sister',
        'Common ownership',
        'BILL/7',
        '10.000',
        'Third Trading',
        'Nobody has confirmed whose books these are.',
      ]);
      // Once for each company it is a party to, and never on the lines.
      expect(page.times('Example Sister'), 2);
      for (final words in [
        'Related party',
        'Why they are related',
        'Transaction',
        'Not available',
      ]) {
        expect(page.times(words), 0, reason: words);
      }
      expect(page.driftingFigures(), isEmpty);

      final arabic = await _open(tester, _dealings, _centre(_dealings, dealt), locale: 'ar');
      _inOrder(arabic, [
        'الشقيقة',
        'ملكية مشتركة',
        'INV/15',
        'إشعار دائن صادر',
        'إجمالي البيع',
        'القابضة',
        'لم تُختر جهة اتصال لهذا الطرف.',
      ]);
    },
  );

  testWidgets('a statement is read whole, and a list grows under what is being read', (
    tester,
  ) async {
    String? perPage(LegalScreen page, String report) =>
        page.asked.firstWhere((one) => one.path == '/reports/$report').query['per_page'];

    expect(
      perPage(await _open(tester, _profit, _centre(_profit, _profitRows)), 'profit_and_loss'),
      '100',
    );

    final answers = _centre(_ledger, _postings);
    final page = await _open(tester, _ledger, {
      ...answers,
      '/reports/general_ledger': (Asked asked) {
        final second = asked.query['page'] == '2';
        final (_Json data, _Json meta) = switch (answers['/reports/general_ledger']) {
          {'data': final _Json data, 'meta': final _Json meta} => (data, meta),
          _ => throw StateError('no answer'),
        };

        return {
          'data': {
            ...data,
            'rows': second
                ? [
                    _posted({'description': 'The day after', 'entry': 'PAY/9'}),
                  ]
                : [_posted()],
          },
          'meta': {...meta, 'total': 2, 'last_page': 2, 'current_page': second ? 2 : 1},
        };
      },
    });
    expect(perPage(page, 'general_ledger'), '25');
    expect(page.says('Showing 1 of 2.'), isTrue);
    await page.tap('Load more');
    _inOrder(page, ['1010', 'Payment received', 'The day after', 'Showing 2 of 2.']);
    expect(page.times('1010'), 1, reason: 'the account went on from one page to the next');
    expect(page.says('Load more'), isFalse);
  });

  testWidgets('a period that cannot be answered leaves no figures of the last one behind', (
    tester,
  ) async {
    var refused = false;
    final answers = _centre(_profit, _profitRows);
    late void Function() later;
    final page = await openLegalScreen(
      tester,
      LegalModule.filings,
      answers: {
        ...answers,
        '/reports/profit_and_loss': (Asked _) => refused
            ? (
                422,
                {
                  'error': 'period_required',
                  'message': 'Choose the period first.',
                  'message_ar': 'اختر الفترة أولاً.',
                },
              )
            : answers['/reports/profit_and_loss']!,
      },
      page: (auth, filters) {
        later = () => filters.setPreset('last_year');

        return ReportsScreen(
          auth: auth,
          filters: filters..setAvailable(_two),
          opening: 'profit_and_loss',
        );
      },
      permissions: const ['reports.view'],
      locale: 'ar',
    );
    expect(page.says('451,371.854'), isTrue);

    refused = true;
    later();
    await page.settle();
    expect(page.says('451,371.854'), isFalse);
    expect(page.says('اختر الفترة أولاً.'), isTrue);
  });

  for (final locale in ['en', 'ar']) {
    testWidgets('statements and ledgers fit at one and a half times the text size ($locale)', (
      tester,
    ) async {
      for (final (report, rows) in [
        (_profit, _profitRows),
        (_ledger, _postings),
        (_pricing, priced),
        (_dealings, dealt),
      ]) {
        await _open(tester, report, _centre(report, rows), locale: locale, textScale: 1.5);
        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      }
    });
  }

  group('files', () {
    _Json file(int id, [_Json over = const {}]) => {
      'id': id,
      'report': 'products',
      'name': 'Product catalogue',
      'name_ar': 'قائمة المنتجات',
      'format': 'csv',
      'status': 'completed',
      'row_count': 12,
      'artifact_class': 'management_report',
      'artifact_class_label': 'Management report',
      'artifact_class_label_ar': 'تقرير إداري',
      'created_at': '2026-12-10T06:00:00Z',
      'download_url': 'https://fixtures.test/api/v1/exports/download/t$id',
      ...over,
    };

    Map<String, Object> files([List<_Json> recent = const []]) => {
      '/exports': {
        'data': {
          'reports': [
            {
              'key': 'products',
              'name': 'Product catalogue',
              'name_ar': 'قائمة المنتجات',
              'description': 'What is sold.',
              'formats': ['csv', 'xlsx', 'pdf'],
            },
            {
              'key': 'trial_balance',
              'name': 'Trial balance',
              'name_ar': 'ميزان المراجعة',
              'description': 'Every account.',
              'formats': _formats,
              'needs_period': true,
            },
            {
              'key': 'deliveries',
              'name': 'Deliveries',
              'formats': ['csv'],
              'available': false,
              'unavailable_reason': 'No delivery was ever imported.',
            },
          ],
          'recent': recent,
        },
        'meta': {'retention_hours': 48},
      },
      'POST /exports': {'data': file(9)},
    };

    Future<LegalScreen> open(
      WidgetTester tester,
      Map<String, Object> answers, {
      String locale = 'en',
      double textScale = 1,
      Size size = const Size(390, 6000),
    }) => openLegalScreen(
      tester,
      LegalModule.filings,
      answers: answers,
      page: (auth, filters) => ExportsScreen(auth: auth, filters: filters),
      permissions: const ['reports.export'],
      locale: locale,
      textScale: textScale,
      size: size,
    );

    testWidgets('a report is chosen first, and offered in its own formats for the period chosen', (
      tester,
    ) async {
      final page = await open(tester, files());
      expect(page.says('CSV'), isFalse, reason: 'a format was offered of no report');

      await page.tap('Choose a report');
      await page.tap('Trial balance');
      expect([for (final format in _formats) page.times(format.toUpperCase())], everyElement(1));
      await page.tap('XML');
      final sent = page.asked.lastWhere((one) => one.method == 'POST').body! as _Json;
      expect(
        [sent['report'], sent['format'], sent['range']],
        ['trial_balance', 'xml', 'last_30_days'],
      );

      // One nobody can answer says why instead of making an empty file.
      await page.tap('Trial balance');
      await page.tap('Deliveries');
      expect(page.says('No delivery was ever imported.'), isTrue);
      expect(page.says('XML'), isFalse);
    });

    final recent = [
      file(1),
      file(2, {
        'report': 'trial_balance',
        'name': 'Trial balance',
        'name_ar': 'ميزان المراجعة',
        'artifact_class': 'accounting_statement',
        'artifact_class_label': 'Accounting statement, not audited',
        'artifact_class_label_ar': 'قائمة محاسبية غير مدقَّقة',
      }),
      file(3, {
        'report': 'filing_document',
        'name': 'Filing',
        'name_ar': 'الإقرار',
        'format': 'ixbrl',
        'artifact_class': 'draft',
        'artifact_class_label': 'Draft, not filed with anybody',
        'artifact_class_label_ar': 'مسوّدة لم تُقدَّم إلى أي جهة',
        'held': true,
      }),
      file(4, {
        'report': 'analytics.view',
        'name': 'Tax by company',
        'name_ar': 'Tax by company',
        'download_url': null,
        'revoked': 'entity_revoked',
      }),
    ];

    testWidgets('where no file was made yet, it still says how long one will be kept', (
      tester,
    ) async {
      final page = await open(tester, files());

      expect(page.says('No report has been run from this account yet.'), isTrue);
      expect(page.says('can be downloaded for 48 hours'), isTrue);
    });

    testWidgets('a file is listed by its name and what it is, with why it is kept or withheld', (
      tester,
    ) async {
      final page = await open(tester, files(recent));
      _inOrder(page, [
        'Product catalogue',
        'CSV',
        'Trial balance',
        'Accounting statement, not audited',
        'Filing',
        'Draft, not filed with anybody',
        'Kept without a time limit',
        'Tax by company',
        'About a legal entity you no longer have access to',
      ]);
      // What most files are is not worth a line under every name.
      expect(page.times('Management report'), 0);
      expect(page.times('Kept without a time limit'), 1);

      final arabic = await open(tester, files(recent), locale: 'ar', textScale: 1.5);
      _inOrder(arabic, [
        'قائمة المنتجات',
        'ميزان المراجعة',
        'قائمة محاسبية غير مدقَّقة',
        'الإقرار',
      ]);
      expect(arabic.driftingFigures(), isEmpty);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
    });

    test('a page with facts in it is kept as a page the handset can open', () {
      expect(ExportRecord.from(recent[2]).filename, 'filing_document-2026-12-10.xhtml');
      expect(ExportRecord.from(recent[1]).filename, 'trial_balance-2026-12-10.csv');
    });
  });
}
