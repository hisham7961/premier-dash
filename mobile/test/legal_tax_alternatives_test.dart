/// The reliefs the approved rules name: how many are to be reviewed, what no record shows, and of each what its rule reads,
/// what it covers, what it takes off or would, and where it comes from.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_alternatives_screen.dart';

import 'legal_screen.dart';

Map<String, dynamic> _read(String label, {bool held = true}) => {
  'input': label,
  'label': label,
  'label_ar': label,
  'record': held ? 'on_record' : 'not_on_record',
  'record_label': held ? 'On record' : 'Not on record',
  'record_label_ar': held ? 'On record' : 'Not on record',
};

Map<String, dynamic> _relief(
  String title, {
  required List<Map<String, dynamic>> conditions,
  Map<String, dynamic>? takesOff,
  Map<String, dynamic>? wouldTakeOff,
  Map<String, dynamic>? treaty,
}) => {
  'id': title,
  'kind': 'sales',
  'place': {'id': 1, 'name': 'Example Land', 'name_ar': 'Example Land'},
  'tax': 'vat',
  'tax_label': 'Tax on sales',
  'tax_label_ar': 'Tax on sales',
  'title': title,
  'title_ar': title,
  'scope': 'Sales of $title',
  'treatment': {'key': 'exempt', 'label': 'Exempt', 'label_ar': 'Exempt'},
  'rule': treaty == null ? {'rule_key': 'tax.example', 'rule_version_label': '2026.01'} : null,
  'treaty': treaty,
  'conditions': conditions,
  'standing': takesOff == null ? 'not_established' : 'record_meets_it',
  'standing_label': takesOff == null ? 'Not established' : 'The record meets it',
  'standing_label_ar': takesOff == null ? 'Not established' : 'The record meets it',
  'review': {
    'state': 'review_required',
    'label': 'A qualified person has to review it',
    'label_ar': 'A qualified person has to review it',
  },
  'covers': {'kind': 'sales', 'count': 7, 'kind_not_said': 3},
  'takes_off': takesOff,
  'would_take_off': wouldTakeOff,
  'rests_on': [
    {'en': 'The sales of the period.', 'ar': 'The sales of the period.'},
  ],
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    List<Map<String, dynamic>> reliefs, {
    Map<String, dynamic>? none,
    bool mayRecord = true,
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.taxPosition,
    page: (auth, filters) =>
        TaxAlternativesScreen(auth: auth, filters: filters, now: DateTime(2026, 5, 10)),
    answers: {
      '/legal/entities/1/tax-alternatives': {
        'data': {'alternatives': reliefs, 'none': none},
        'meta': {'note': 'Nothing here is guaranteed.', 'note_ar': 'Nothing here is guaranteed.'},
      },
    },
    permissions: [
      'legal.view',
      'finance.view_tax',
      'tax.view_exposure',
      'legal.view_financial_exposure',
      if (mayRecord) 'tax.prepare_calculations',
    ],
    entities: legalEntities([
      {
        'own_books': {'are_read': true, 'have_entries': true},
      },
    ]),
    textScale: textScale,
  );

  final two = [
    _relief(
      'Sales abroad',
      conditions: [_read('Country of the customer')],
      takesOff: money('412.500'),
    ),
    _relief(
      'Nutrition',
      conditions: [_read('Product category'), _read('Certificate', held: false)],
      wouldTakeOff: unavailable('no_rule', 'Nobody read the documents.'),
      treaty: {
        'version': 'Example 2020',
        'articles': ['12'],
      },
    ),
  ];

  testWidgets('how many there are leads, and what no record shows waits on lime', (tester) async {
    final page = await open(tester, two);

    expect(page.says('2 to review'), isTrue);
    expect(page.says('Nothing here is guaranteed.'), isTrue);
    expect(
      find.descendant(
        of: find.byWidgetPredicate((it) => it is Tile && it.rank == Rank.signal),
        matching: find.text('Certificate'),
      ),
      findsOneWidget,
    );
    expect(page.says('A qualified person has to review it.'), isTrue);
    expect(page.says('The sales of the period.'), isTrue);
  });

  testWidgets('each says what it takes off, reads, covers and comes from', (tester) async {
    final page = await open(tester, two);

    for (final words in [
      'Takes off',
      'Country of the customer: On record.',
      'It covers 7 sales of the period.',
      'Rule tax.example, version 2026.01.',
      'Sales of Sales abroad',
      'The record meets it',
      'Not established',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }

    await page.tap('Nutrition');
    for (final words in [
      'Certificate: Not on record.',
      'Treaty text Example 2020, article 12.',
      'Would take off if it held: Nobody read the documents.',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
  });

  testWidgets('nothing is on lime for whoever only reads', (tester) async {
    final page = await open(tester, two, mayRecord: false);

    expect(find.byWidgetPredicate((it) => it is Tile && it.rank == Rank.signal), findsNothing);
    expect(page.says('Certificate'), isTrue);
  });

  testWidgets('where no rule names one the page says so with the reason', (tester) async {
    final page = await open(
      tester,
      [],
      none: unavailable('no_rule', 'No approved rule names one.'),
    );

    expect(page.says('None named'), isTrue);
    expect(page.says('No approved rule names one.'), isTrue);
    expect(page.says('Not on record'), isFalse);
  });

  testWidgets('large letters break nothing', (tester) async {
    await open(tester, two, textScale: 1.5);
    expect(tester.takeException(), isNull);
  });
}
