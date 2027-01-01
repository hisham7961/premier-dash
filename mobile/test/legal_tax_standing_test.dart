/// The tax registrations of a company and where it stands before the authorities, read and answered.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_registrations_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_standing_screen.dart';

import 'legal_screen.dart';
import 'legal_tax_register.dart';

const _path = '/legal/entities/1/tax-registrations';
const _rights = [
  'legal.view',
  'legal.view_financial_exposure',
  'tax.view_exposure',
  'tax.view_registrations',
  'tax.manage_registrations',
  'tax.prepare_calculations',
  'tax.approve_treatment',
];

void _inOrder(LegalScreen page, List<String> words) {
  var from = 0;
  for (final word in words) {
    final at = page.lines.indexWhere((line) => line.contains(word), from);
    expect(at, isNot(-1), reason: '"$word" does not come after line $from of ${page.lines}');
    from = at;
  }
}

List<String> _sent(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method != 'GET') '${one.method} ${one.path}',
];

void main() {
  testWidgets('a registration in force leads, what does not agree with Odoo waits beside it', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.taxRegistrations,
      answers: {_path: taxRegister()},
      page: (auth, filters) => TaxRegistrationsScreen(auth: auth, filters: filters),
      permissions: _rights,
    );

    _inOrder(page, [
      '1 registration in force',
      'Value added tax, United Arab Emirates',
      'EXAMPLE-AE-4410',
      'Nobody has checked it against its certificate.',
      'Odoo holds no number for this country.',
      'Record it on the company’s file',
      'What does not agree with Odoo',
      'A setting that is still open',
      'No tax was recorded for a country with a registration',
      'Tax matters',
    ]);
    expect(page.driftingFigures(), isEmpty);

    await page.tap('Where it owes tax');
    expect(page.says('Tax owed through its dealings there'), isTrue);
  });

  testWidgets('where nothing was asked the day up to which that holds is said', (tester) async {
    final told = taxRegister();
    final page = await openLegalScreen(
      tester,
      LegalModule.taxRegistrations,
      answers: {
        _path: {
          ...told,
          'data': {...told['data'] as Map<String, dynamic>, 'determinations': <Object>[]},
          'meta': {...told['meta'] as Map<String, dynamic>, 'as_of': '2026-03-31'},
        },
      },
      page: (auth, filters) => TaxStandingScreen(auth: auth, filters: filters),
      permissions: _rights,
    );

    _inOrder(page, ['No question has been asked', '31 Mar 2026']);
  });

  testWidgets('the question that can go further is open, and is sent for approval from there', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.taxRegistrations,
      answers: {
        _path: taxRegister(),
        'POST /legal/entities/1/tax-standing/3/conclusion-request': (Asked _) =>
            (201, {'data': <String, Object>{}}),
      },
      page: (auth, filters) => TaxStandingScreen(auth: auth, filters: filters),
      permissions: _rights,
    );

    _inOrder(page, [
      'United Arab Emirates',
      'A taxable presence',
      'Kuwait',
      'Tax residence',
      'Indicated by a rule',
      'No answer yet',
      'A rule indicates that it owes tax there',
      'Ask for approval',
      'More than three people there make a taxable presence (example)',
      'Covers this case',
      'Ask about a country',
    ]);
    expect(page.driftingFigures(), isEmpty);

    await page.tap('Ask for approval');
    await page.tap('Conclusion');
    await page.tap('It owes tax there');
    await page.enter('Reasons', 'Four people work there.');
    await page.tap('Send the request');
    expect(_sent(page), ['POST /legal/entities/1/tax-standing/3/conclusion-request']);
    expect(page.asked.lastWhere((one) => one.method != 'GET').body, {
      'conclusion': 'established',
      'why': 'Four people work there.',
    });
  });
}
