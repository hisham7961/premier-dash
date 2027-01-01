/// The matters of tax: how many an approved rule answers for, over the board of all of them, what a missing record holds up,
/// each matter with its rules and its page, and the forms the rules ask for.
library;

import 'package:flutter/widgets.dart' show Widget;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/other_taxes_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_matters_screen.dart';

import 'legal_screen.dart';

Map<String, dynamic> _matter(
  String domain,
  String group,
  String label,
  String state, {
  String? why,
  int rules = 0,
  bool contested = false,
}) => {
  'domain': domain,
  'group': group,
  'label': label,
  'label_ar': label,
  'state': state,
  'why': why,
  'why_ar': why,
  'rules': [
    for (var one = 1; one <= rules; one++)
      {
        'title': 'Rule $one',
        'title_ar': 'Rule $one',
        'place': 'Example Land',
        'place_ar': 'Example Land',
        'contested': contested,
      },
  ],
};

Map<String, dynamic> _form(String title, String applies, {List<String> needs = const []}) => {
  'form': 'EX-1',
  'title': title,
  'title_ar': title,
  'place': 'Example Land',
  'place_ar': 'Example Land',
  'frequency': 'year',
  'applies': applies,
  'needs': [
    for (final one in needs) {'label': one, 'label_ar': one},
  ],
};

final _all = [
  _matter('vat', 'taxes', 'Value added tax', 'rule_in_force', rules: 2, contested: true),
  _matter('gst', 'taxes', 'Goods and services tax', 'not_covered'),
  _matter('customs', 'taxes', 'Customs duties', 'no_source', why: 'No declarations are read.'),
  _matter('payroll', 'taxes', 'Payroll taxes', 'no_source', why: 'No payroll is connected.'),
  _matter('federal', 'levels', 'Federal tax', 'not_covered'),
  _matter('state', 'levels', 'State tax', 'not_covered'),
  _matter('credits', 'reliefs', 'Tax credits', 'on_record'),
  _matter('residency', 'standing', 'Tax residency', 'nothing_recorded'),
];

void main() {
  Future<LegalScreen> open(
    WidgetTester tester, {
    List<Map<String, dynamic>>? matters,
    List<Map<String, dynamic>> forms = const [],
    bool asksUs = false,
    Map<String, dynamic>? us,
    bool mayRecord = true,
    double textScale = 1,
    String locale = 'en',
  }) => openLegalScreen(
    tester,
    LegalModule.taxRegistrations,
    page: (auth, filters) => TaxMattersScreen(auth: auth, filters: filters),
    answers: {
      '/legal/entities/1/tax-registrations': {
        'data': {'domains': matters ?? _all, 'forms': forms, 'us_classification': us},
        'meta': {
          'as_of': '2026-11-05',
          'coverage_note': 'Not covered is not nothing.',
          'coverage_note_ar': 'Not covered is not nothing.',
          'asks_us_classification': asksUs,
        },
      },
    },
    permissions: [
      'legal.view',
      'legal.view_financial_exposure',
      'finance.view_tax',
      'tax.view_registrations',
      'tax.view_exposure',
      if (mayRecord) 'tax.prepare_calculations',
    ],
    otherwise: const {'data': <String, dynamic>{}, 'meta': <String, dynamic>{}},
    textScale: textScale,
    locale: locale,
  );

  Future<void> press(WidgetTester tester, Finder what) async {
    await tester.ensureVisible(what);
    await tester.pumpAndSettle();
    await tester.tap(what);
    await tester.pumpAndSettle();
  }

  Finder signal() => find.byWidgetPredicate((Widget one) => one is Tile && one.rank == Rank.signal);

  testWidgets('how many an approved rule covers leads, with each state counted', (tester) async {
    final page = await open(tester);

    expect(page.says('1 of 8 matters'), isTrue);
    expect(page.lines, containsAllInOrder(['Covered', '1', 'On record', '1']));
    expect(page.lines, containsAllInOrder(['A record is missing', '2', 'Not covered', '3']));
    expect(page.says('Not covered is not nothing.'), isTrue);
    expect(page.says('As of'), isTrue);
  });

  testWidgets('a state pressed keeps the matters that stand there, and lets go again', (
    tester,
  ) async {
    final page = await open(tester);

    await press(tester, find.text('On record').first);
    expect(page.says('Tax credits'), isTrue);
    expect(page.says('Value added tax'), isFalse);
    await press(tester, find.text('On record').first);
    expect(page.says('Value added tax'), isTrue);
  });

  testWidgets('what a missing record holds up leads to its page', (tester) async {
    final page = await open(tester);

    expect(signal(), findsOneWidget);
    expect(page.times('No declarations are read.'), 1);
    expect(page.times('No payroll is connected.'), 1);
    await press(tester, find.text('Customs duties').first);
    expect(find.byType(OtherTaxesScreen), findsOneWidget);
  });

  testWidgets('a reader who may record nothing sees it without the signal', (tester) async {
    final page = await open(tester, mayRecord: false);

    expect(signal(), findsNothing);
    expect(page.says('No declarations are read.'), isTrue);
  });

  testWidgets('a matter has its rules under it, and a state all of a kind have is said once', (
    tester,
  ) async {
    final page = await open(tester);

    expect(
      page.lines,
      containsAllInOrder(['Taxes by level of government', 'Not covered', 'Federal tax']),
    );
    await press(tester, find.text('2 approved rules'));
    expect(page.says('Example Land, two versions are in force'), isTrue);
  });

  testWidgets('the forms: what is not known first with its reason, the others by a word', (
    tester,
  ) async {
    final page = await open(
      tester,
      forms: [
        _form('Yearly return', 'yes'),
        _form('Staff report', 'unknown', needs: ['Headcount']),
        _form('Trade licence', 'no'),
      ],
    );

    expect(
      page.lines,
      containsAllInOrder(['Forms the rules ask for', 'Staff report', 'Yearly return', 'Applies']),
    );
    expect(page.says('Whether it applies is not known: Headcount is not recorded.'), isTrue);
    await press(tester, find.text('Does not apply'));
    expect(page.times('Trade licence'), 1);
  });

  testWidgets('without a form that is said', (tester) async {
    expect((await open(tester)).says('No approved rule names a form.'), isTrue);
  });

  testWidgets('the classification in the United States stands where it is asked for', (
    tester,
  ) async {
    final page = await open(
      tester,
      matters: _all.take(2).toList(),
      asksUs: true,
      us: {
        'label': 'Disregarded entity',
        'label_ar': 'x',
        'since': '2026-01-01',
        'verified': false,
        'basis': 'Form box 6.',
      },
    );

    for (final words in ['Disregarded entity', 'Recorded and not checked.', 'Form box 6.']) {
      expect(page.says(words), isTrue, reason: words);
    }
    expect(page.says('Record it on the company’s file'), isTrue);

    final none = await open(tester, asksUs: true);
    expect(none.says('Not recorded'), isTrue);
  });

  testWidgets('large letters and Arabic break nothing', (tester) async {
    await open(tester, forms: [_form('Yearly return', 'yes')], textScale: 1.5, locale: 'ar');
    expect(tester.takeException(), isNull);
  });
}
