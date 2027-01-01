/// The books held against the rules: by how much they are apart, over the way from the one to the other, what is still
/// owed, and each measure with both its sides.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_ledger_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_reconciliation_screen.dart';

import 'legal_screen.dart';

Map<String, dynamic> _measure(
  String key,
  String label,
  Map<String, dynamic> recorded, {
  Map<String, dynamic>? restated,
  Map<String, dynamic>? modelled,
  Map<String, dynamic>? difference,
}) => {
  'key': key,
  'label': label,
  'label_ar': label,
  'note': 'What $key counts.',
  'note_ar': 'What $key counts.',
  'recorded': recorded,
  'restated': restated,
  'modelled': modelled,
  'difference': difference,
};

final _unknown = unavailable('missing', 'The output tax is not settled.');

Map<String, dynamic> _book({bool isKnown = true, bool isRestated = false, int? company = 1}) {
  final restated = isRestated ? money('100.000') : null;

  return {
    'company': {'id': company, 'name': 'Example Books', 'name_ar': 'Example Books'},
    'currency': 'KWD',
    'tax': {'key': 'vat', 'label': 'Value added tax', 'label_ar': 'VAT', 'currency': 'KWD'},
    'measures': [
      _measure(
        'charged',
        'Tax on sales',
        company == null ? _unknown : money('150.000'),
        restated: restated,
        modelled: isKnown ? estimate('190.000') : _unknown,
        difference: isKnown ? estimate('40.000') : unavailable('nothing_to_compare'),
      ),
      _measure('collected', 'Of it, paid by customers', money('90.000')),
      _measure(
        'recoverable',
        'Tax that may be recovered',
        money('50.000'),
        modelled: estimate('60.000'),
        difference: estimate('10.000'),
      ),
      _measure(
        'net',
        'Liability for the period',
        money('100.000'),
        restated: restated,
        modelled: isKnown ? estimate('130.000') : _unknown,
        difference: isKnown ? estimate('30.000') : unavailable('nothing_to_compare'),
      ),
      _measure('paid', 'Paid to the authority', money('20.000')),
      _measure(
        'outstanding',
        'Still owed',
        money('80.000'),
        modelled: isKnown ? estimate('110.000') : _unknown,
      ),
    ],
    'on_purchases': [
      {
        'key': 'a',
        'label': 'Declared recoverable',
        'label_ar': 'a',
        'amount': company == null ? _unknown : money('45.000'),
      },
      {
        'key': 'b',
        'label': 'Withheld from suppliers',
        'label_ar': 'b',
        'amount': company == null ? _unknown : unavailable('missing', 'No document says it.'),
      },
    ],
    'accounts': [
      {'account': 1, 'code': '201700', 'name': 'VAT payable', 'balance': '80.000'},
    ],
  };
}

Future<LegalScreen> _open(
  WidgetTester tester,
  List<Map<String, dynamic>> books, {
  bool isWhole = true,
  double textScale = 1,
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.taxPosition,
  page: (auth, filters) =>
      TaxReconciliationScreen(auth: auth, filters: filters, now: DateTime(2026, 11, 5)),
  answers: {
    '/legal/entities/1/tax-reconciliation': {
      'data': {
        'every_book_is_here': isWhole,
        'what_this_is': {'en': 'Two questions.', 'ar': 'سؤالان.'},
        'books': books,
      },
      'meta': {'worked_out_at': '2026-11-05T08:00:00+00:00'},
    },
  },
  permissions: [
    'legal.view',
    'legal.view_financial_exposure',
    'finance.view_tax',
    'tax.view_exposure',
  ],
  textScale: textScale,
  locale: locale,
);

void main() {
  Future<void> press(WidgetTester tester, Finder what) async {
    await tester.ensureVisible(what);
    await tester.pumpAndSettle();
    await tester.tap(what);
    await tester.pumpAndSettle();
  }

  Finder row(String name) => find.byWidgetPredicate((one) => one is FoldRow && one.name == name);

  testWidgets('the difference leads over the way from the books to the rules', (tester) async {
    final page = await _open(tester, [_book()]);

    expect(
      page.lines,
      containsAllInOrder(['Worked out, less what the books recorded', '+30.000 KWD', 'Estimate']),
    );
    final way = tester.widget<Falls>(find.byType(Falls)).falls;
    expect(
      [for (final one in way) (one.name, '${one.value}')],
      [
        ('In the books', '100.000'),
        ('Tax on sales', '40.000'),
        ('Tax that may be recovered', '-10.000'),
        ('By the approved rules', '130.000'),
      ],
    );
  });

  testWidgets('what is still owed stands with what was paid and leads to the ledger', (
    tester,
  ) async {
    final page = await _open(tester, [_book()]);

    expect(
      page.lines,
      containsAllInOrder([
        'Still owed',
        '110.000 KWD',
        'In the books',
        '80.000 KWD',
        'Paid to the authority',
        '20.000 KWD',
      ]),
    );
    await press(tester, find.text('Open what is owed and paid'));
    expect(find.byType(TaxLedgerScreen), findsOneWidget);
  });

  testWidgets('each measure has both its sides, and what it counts under it', (tester) async {
    final page = await _open(tester, [_book()]);

    expect(
      page.lines,
      containsAllInOrder([
        'Side by side',
        'Liability for the period',
        '+30.000 KWD',
        'Difference',
        '100.000 KWD',
        '130.000 KWD',
        'Tax on sales',
        '+40.000 KWD',
        'Of it, paid by customers',
        '90.000 KWD',
        'Not worked out',
      ]),
    );
    await press(tester, row('Of it, paid by customers'));
    expect(page.says('What collected counts.'), isTrue);
    expect(page.says('Two questions.'), isTrue);
  });

  testWidgets('the tax on purchases by its parts, and the accounts that hold it', (tester) async {
    final page = await _open(tester, [_book()], isWhole: false);

    expect(page.lines, containsAllInOrder(['Declared recoverable', '45.000 KWD']));
    expect(page.says('Withheld from suppliers'), isTrue);
    expect(page.says('No document says it.'), isTrue);
    await press(tester, row('The accounts that hold it'));
    expect(page.says('201700'), isTrue);
    expect(page.says('80.000 KWD'), isTrue);
    await press(tester, find.text('How these figures are worked out'));
    expect(page.says('What paid counts.'), isTrue);
    expect(page.says('Some companies behind this entity'), isTrue);
  });

  testWidgets('with one side missing both stand on one scale and the reason is said once', (
    tester,
  ) async {
    final page = await _open(tester, [_book(isKnown: false)]);

    expect(find.byType(Falls), findsNothing);
    expect(
      page.lines,
      containsAllInOrder([
        'Not available',
        'Liability for the period',
        'In the books',
        '100.000 KWD',
        'By the approved rules',
        'Not available',
        'The output tax is not settled.',
      ]),
    );
    expect(page.times('The output tax is not settled.'), 1);
  });

  testWidgets('books kept in another money are drawn in that of the law', (tester) async {
    final page = await _open(tester, [_book(isRestated: true)]);

    expect(find.byType(Falls), findsNothing);
    expect(page.lines, containsAllInOrder(['+30.000 KWD', 'In KWD']));
  });

  testWidgets('a company’s own books say nothing of tax: one reason and nothing to compare', (
    tester,
  ) async {
    final page = await _open(tester, [_book(company: null)]);

    expect(page.times('The output tax is not settled.'), 1);
    expect(page.says('Side by side'), isFalse);
    expect(page.says('Still owed'), isFalse);
    expect(page.says('Open what is owed and paid'), isTrue);
  });

  testWidgets('without books that is said, and several stand one after another', (tester) async {
    final none = await _open(tester, const []);
    expect(none.says('Open what is owed and paid'), isTrue);

    final page = await _open(tester, [
      _book(),
      {
        ..._book(),
        'company': {'id': 2, 'name': 'Second Books', 'name_ar': 'Second Books'},
      },
    ]);
    expect(page.says('Second Books'), isTrue);
    expect(find.byType(Falls), findsNWidgets(2));
  });

  testWidgets('large letters and Arabic break nothing', (tester) async {
    await _open(tester, [_book()], textScale: 1.5, locale: 'ar');
    expect(tester.takeException(), isNull);
  });
}
