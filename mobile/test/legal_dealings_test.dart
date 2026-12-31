/// What an entity did with other countries: what crossed its border leads, and every line opens its records.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/dealings_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

const _path = '/legal/entities/1/dealings';
const _records = '$_path/records';

Json _of(String value) => {'state': 'ok', 'value': value, 'currency': 'KWD', 'decimals': 3};
Json _place(String code, String name) => {'code': code, 'en': name, 'ar': name};
Json _cell(String value, int documents, [Json over = const {}]) => {
  'amount': _of(value),
  'documents': documents,
  ...over,
};
Json _figure(String value, {bool atLeast = false}) => {
  'amount': _of(value),
  'at_least': atLeast,
  'because': atLeast
      ? {'code': 'x', 'en': 'Only payments in Odoo.', 'ar': 'دفعات أودو فقط.'}
      : null,
};

final _customers = {
  'business': _cell('900.000', 3, {'invoices': 3}),
  'individual': null,
  'not_known': _cell('100.000', 1, {'invoices': 1}),
};

final _dealings = {
  'data': {
    'currency': 'KWD',
    'home': _place('KW', 'Kuwait'),
    'parts': {
      'sales': {
        'is_open': true,
        'why': null,
        'source': 'Posted invoices.',
        'source_ar': 'فواتير مرحَّلة.',
        'abroad': _figure('400.000'),
        'customers': _customers,
      },
      'received': {
        'is_open': true,
        'why': null,
        'abroad': _figure('250.000', atLeast: true),
        'largest': _figure('200.000', atLeast: true),
        'largest_in_cash': _figure('0.000', atLeast: true),
        'unsorted': 1,
      },
      'paid': {'is_open': false},
      'own_entities': {'is_open': true, 'why': null, 'source': 'Its own books.'},
    },
    'countries': [
      {
        'country': _place('KW', 'Kuwait'),
        'is_home': true,
        'sales': _cell('600.000', 2, {'invoices': 2, 'customers': _customers}),
        'received': null,
      },
      {
        'country': _place('US', 'United States'),
        'is_home': false,
        'sales': _cell('300.000', 2, {
          'invoices': 1,
          'customers': {
            'business': _cell('300.000', 2, {'invoices': 1}),
          },
        }),
        'received': _cell('250.000', 1),
      },
      {
        'country': _place('OM', 'Oman'),
        'is_home': false,
        'sales': _cell('100.000', 1, {'invoices': 1, 'customers': <String, Object?>{}}),
        'received': null,
      },
    ],
    'states': {
      'why': null,
      'rows': [
        {
          'country': _place('US', 'United States'),
          'state': 'Texas',
          ..._cell('300.000', 2, {'invoices': 1}),
        },
      ],
    },
    'own_entities': <Json>[],
  },
  'meta': {'from': '2026-10-01', 'to': '2026-12-31', 'companies': <Json>[], 'note': 'By contact.'},
};

Json _line(String name, Json amount, [Json over = const {}]) => {
  'called': {'en': name, 'ar': name},
  'is_open': true,
  'is_part': false,
  'amount': amount,
  ...over,
};

final _traded = {
  'data': {
    'sold': [
      _line('Turnover', _of('1000.000'), {
        'source': {'en': 'Posted invoices.', 'ar': 'فواتير مرحَّلة.'},
      }),
      _line(
        'Services online',
        {
          'state': 'range',
          'value': null,
          'low': '0.000',
          'high': '80.000',
          'currency': 'KWD',
          'decimals': 3,
        },
        {
          'is_part': true,
          'because': {'en': 'Nobody has said of some services.', 'ar': 'لم يبيَّن.'},
          'to_do': {'en': 'Say it of each.', 'ar': 'اذكره.'},
        },
      ),
    ],
    'bought': [_line('Purchases', _of('0.000')), _line('Imports', _of('0.000'))],
    'categories': {
      'is_open': true,
      'why': null,
      'rows': [
        {'category': 'Devices', 'amount': _of('700.000')},
      ],
    },
  },
  'meta': {'note': 'As described.'},
};

Future<LegalScreen> _open(WidgetTester tester) => openLegalScreen(
  tester,
  LegalModule.crossBorder,
  answers: {
    _path: _dealings,
    '$_path/traded': _traded,
    _records: {
      'data': <Json>[],
      'meta': {'total': 0, 'per_page': 25, 'current_page': 1, 'last_page': 1},
    },
  },
  page: (auth, filters) => DealingsScreen(auth: auth, filters: filters),
  permissions: const ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
);

Map<String, String> _lastRecords(LegalScreen page) => page.asked
    .lastWhere((one) => one.path == _records)
    .query
    .map((key, value) => MapEntry(key, value));

void main() {
  testWidgets('what crossed the border leads, with the countries it went to', (tester) async {
    final page = await _open(tester);

    for (final words in [
      'Sold outside Kuwait',
      'Received from abroad',
      'At least this much',
      'Largest received in cash',
      'Its own country',
      'Businesses',
      'Nothing in this period is with one of your other entities.',
      'Not open to your role: payments made.',
      '1 payment is left out.',
      'For 1 document Odoo does not say',
      'Turnover',
      'Nobody has said of some services. Say it of each.',
      'Purchases, imports',
      'Devices',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
    expect(page.driftingFigures(), isEmpty);
  });

  testWidgets('a part that is touched is read under the drawing and opens its records', (
    tester,
  ) async {
    final page = await _open(tester);
    final drawing = find.byKey(const ValueKey('across.border'));

    // The last country the drawing widens into.
    await tester.tapAt(tester.getBottomRight(drawing) - const Offset(8, 8));
    await tester.pumpAndSettle();
    final read = find.byKey(const ValueKey('across.read'));
    expect(find.descendant(of: read, matching: find.textContaining('Oman')), findsOneWidget);

    await tester.tap(read);
    await tester.pumpAndSettle();
    expect(_lastRecords(page), containsPair('country', 'OM'));
    expect(_lastRecords(page), containsPair('of', 'sales'));
  });

  testWidgets('a country opens on what went each way, whom was sold to and its states', (
    tester,
  ) async {
    final page = await _open(tester);
    final country = find.textContaining('United States').last;

    await tester.ensureVisible(country);
    await tester.tap(country);
    await tester.pumpAndSettle();
    expect(page.says('1 invoice, 1 credit note'), isTrue);
    expect(page.says('Sales by state'), isTrue);

    await page.tap('Texas');
    expect(_lastRecords(page), containsPair('state', 'Texas'));
    expect(_lastRecords(page), containsPair('country', 'US'));
  });
}
