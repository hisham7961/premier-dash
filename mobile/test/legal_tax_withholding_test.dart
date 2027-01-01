/// What is to be held back from suppliers abroad: the figure over whom it is from, the first one whose treaty nobody
/// has asked about, and the documents with what each rests on.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_withholding_screen.dart';

import 'legal_screen.dart';

Map<String, dynamic> _line(
  int id,
  String supplier,
  Map<String, dynamic> tax, {
  String state = 'withheld',
  String label = 'Tax to hold back',
  Map<String, dynamic>? treaty,
}) => {
  'state': state,
  'label': label,
  'label_ar': 'عليه ضريبة تُستقطع',
  'document': {'id': id, 'number': 'BILL/$id', 'date': '2026-10-18', 'is_credit': false},
  'supplier': {'id': id, 'name': supplier, 'name_withheld': false, 'country': 'AE'},
  'base': money('4000.000'),
  'rate': '10',
  'tax': tax,
  'withheld_on_document': money('0.000'),
  'treaty': treaty,
  'paid_for': {'key': 'royalty', 'label': 'Royalty', 'label_ar': 'إتاوة'},
  'why': null,
};

const _unasked = {
  'determination_id': null,
  'rate': null,
  'article': null,
  'label': 'Nobody has asked whether this supplier may claim its rate',
  'label_ar': 'لم يسأل أحد هل يحق لهذا المورّد المطالبة بنسبتها',
};

Map<String, dynamic> _answer({bool mayAsk = true, bool hidesDocuments = false}) => {
  'data': {
    'figures': {
      'to_withhold': estimate('600.000', basis: 'The approved rate on a derived base.'),
      'base': estimate('8000.000', basis: 'Country is a proxy for tax residence.'),
      'withheld_on_documents': money('25.000'),
      'left_out': money('75.000'),
    },
    'states': [
      {'key': 'withheld', 'documents': 2, 'label': 'Tax to hold back', 'label_ar': 'عليه ضريبة'},
      {'key': 'not_settled', 'documents': 1, 'label': 'Not settled', 'label_ar': 'غير محسوم'},
    ],
    'at_home': 9,
    'lines': hidesDocuments
        ? <dynamic>[]
        : [
            _line(1, 'Example Services', estimate('400.000')),
            _line(2, 'Sample Labs', estimate('200.000'), treaty: _unasked),
            _line(
              3,
              'Third Works',
              unavailable('data_not_available', 'No approved rule settles this one.'),
              state: 'not_settled',
              label: 'Not settled',
            ),
          ],
  },
  'meta': {
    'total': hidesDocuments ? 0 : 3,
    'current_page': 1,
    'last_page': 1,
    'names_withheld': false,
    'documents_withheld': hidesDocuments,
    'may_ask': mayAsk,
    'note': 'Nothing is withheld or paid from here.',
    'note_ar': 'لا يُستقطع من هنا شيء.',
  },
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, dynamic> answer, {
    String locale = 'en',
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.otherTaxes,
    permissions: const ['legal.view', 'tax.view_exposure'],
    answers: {'/legal/entities/1/tax-withholding': answer},
    page: (auth, filters) => TaxWithholdingScreen(
      auth: auth,
      filters: filters
        ..setAvailable(const [Company(id: 1, name: 'First Trading', displayName: 'First Trading')]),
      now: DateTime.utc(2026, 11, 14),
    ),
    locale: locale,
    textScale: textScale,
  );

  Future<void> press(WidgetTester tester, Finder what) async {
    await tester.ensureVisible(what);
    await tester.pumpAndSettle();
    await tester.tap(what);
    await tester.pumpAndSettle();
  }

  Finder row(String supplier) =>
      find.byWidgetPredicate((one) => one is FoldRow && one.name.contains(supplier));

  testWidgets('the tax to hold back leads, over what was billed, taken off and left out', (
    tester,
  ) async {
    final page = await open(tester, _answer());

    expect(page.lines, containsAllInOrder(['Tax to hold back', '600.000 KWD', 'Estimate']));
    expect(find.byType(Bodies), findsOneWidget);
    for (final (name, figure) in [
      ('Billed by suppliers abroad', '8,000.000 KWD'),
      ('Left out of the figure', '75.000 KWD'),
      ('Already taken off their documents', '25.000 KWD'),
    ]) {
      expect(page.lines, containsAllInOrder([name, figure]));
    }
    expect(page.lines, containsAllInOrder(['Documents of suppliers at home', '9']));

    await press(tester, find.text('How these figures are worked out'));
    expect(page.times('Country is a proxy for tax residence.'), 1);
    expect(page.says('Nothing is withheld or paid from here.'), isTrue);
  });

  testWidgets('a figure that is missing is named with its reason, and so is what each rests on', (
    tester,
  ) async {
    const why = 'Some invoices have no exchange rate.';
    final answer = _answer();
    final data = answer['data'] as Map<String, dynamic>;
    final page = await open(tester, {
      ...answer,
      'data': {
        ...data,
        'figures': {
          ...data['figures'] as Map<String, dynamic>,
          'left_out': unavailable('missing_exchange_rate', why),
        },
        'lines': [
          _line(
            2,
            'Sample Labs',
            unavailable('no_rate', 'No rate is known yet.'),
            treaty: _unasked,
          ),
        ],
      },
    });

    expect(page.says('Left out of the figure: $why'), isTrue);
    expect(
      find.descendant(
        of: find.ancestor(
          of: find.text('Nobody has asked whether this supplier may claim its rate.'),
          matching: find.byType(Tile),
        ),
        matching: find.textContaining('No rate is known yet.'),
      ),
      findsOneWidget,
    );
    await press(tester, find.text('How these figures are worked out'));
    expect(page.says('Tax to hold back: The approved rate on a derived base.'), isTrue);
    expect(page.says('Billed by suppliers abroad: Country is a proxy for tax residence.'), isTrue);
  });

  testWidgets('the first supplier nobody has asked about waits with the question', (tester) async {
    final page = await open(tester, _answer());

    expect(
      page.lines,
      containsAllInOrder([
        'Sample Labs',
        'Nobody has asked whether this supplier may claim its rate.',
        'Ask about the treaty',
      ]),
    );
    await press(tester, find.text('Ask about the treaty'));
    expect(page.says('What the payment is for'), isTrue);
    expect(page.says('For bills from'), isTrue);
  });

  testWidgets('a reader who may not ask reads of it and is offered no question', (tester) async {
    final page = await open(tester, _answer(mayAsk: false));

    expect(page.says('Ask about the treaty'), isFalse);
    await press(tester, row('Sample Labs'));
    expect(page.times('Nobody has asked whether this supplier may claim its rate.'), 1);
    expect(page.says('Ask about the treaty'), isFalse);
  });

  testWidgets('a document says what is out of the ordinary, and the rest opens under it', (
    tester,
  ) async {
    final page = await open(tester, _answer());

    expect(page.lines, contains('Not settled'));
    expect(page.lines, isNot(contains('10%')));
    await press(tester, row('Third Works'));
    expect(page.lines, containsAllInOrder(['Amount', '4,000.000 KWD', 'Rate', '10%']));
    expect(page.says('For: Royalty.'), isTrue);
    expect(page.times('No approved rule settles this one.'), 1);
  });

  testWidgets('the documents can be narrowed to those of one state', (tester) async {
    final page = await open(tester, _answer());

    await press(tester, find.byWidgetPredicate((one) => one is RoundAct && one.sign == Signs.tune));
    await press(tester, find.textContaining('Not settled (').last);
    expect(page.asked.last.query['state'], 'not_settled');
  });

  testWidgets('documents this reader may not see are named as that', (tester) async {
    final page = await open(tester, _answer(hidesDocuments: true));

    expect(page.lines, contains('Supplier documents'));
    expect(page.says('need the permission to see recorded tax'), isTrue);
  });

  testWidgets('nothing is cut at one and a half times the text size in Arabic', (tester) async {
    final page = await open(tester, _answer(), locale: 'ar', textScale: 1.5);

    expect(tester.takeException(), isNull);
    expect(page.says('Estimate'), isFalse);
    expect(page.driftingFigures(), isEmpty);
  });
}
