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

const Json _noRecords = {
  'data': <Json>[],
  'meta': {'total': 0, 'per_page': 25, 'current_page': 1, 'last_page': 1},
};

Json _record(int id, String party, String on, Json country, [Json over = const {}]) => {
  'what': 'document',
  'id': id,
  'name': 'INV/2026/$id',
  'reference': null,
  'on': on,
  'side': 'sold',
  'reverses': false,
  'company': {'id': 1, 'name': 'Cedarline'},
  'party': party,
  'country': country,
  'state': null,
  'customer': 'business',
  'amount': {'state': 'ok', 'value': '$id.500', 'currency': 'SAR', 'decimals': 2},
  ...over,
};

/// Two of one day, one of them taken back, and one from another country than most.
final _threeRecords = {
  'data': [
    _record(91, 'Vitalis', '2026-12-31', _place('KW', 'Kuwait'), {'reference': 'PO-7'}),
    _record(92, 'Delta Care', '2026-12-31', _place('OM', 'Oman')),
    _record(93, 'Crescent', '2026-12-26', _place('KW', 'Kuwait'), {'reverses': true}),
  ],
  'meta': {
    'total': 3,
    'per_page': 25,
    'current_page': 1,
    'last_page': 1,
    'books_are_whole': false,
    'books': {'are_there': true, 'said': 'The books were last read on Monday.'},
    'names_withheld': false,
  },
};

Future<LegalScreen> _open(WidgetTester tester, {Json records = _noRecords, Json? dealings}) =>
    openLegalScreen(
      tester,
      LegalModule.crossBorder,
      answers: {
        _path: dealings ?? _dealings,
        '$_path/traded': _traded,
        _records: records,
        '/legal/entities/1/crossings/documents/91': 403,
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

  testWidgets('a period with nothing in it names what came to nought', (tester) async {
    final data = _dealings['data']! as Json;
    final page = await _open(
      tester,
      dealings: {
        ..._dealings,
        'data': {
          ...data,
          'countries': <Object>[],
          'parts': {
            ...data['parts']! as Json,
            'received': {
              'is_open': true,
              'why': null,
              'abroad': _figure('0.000'),
              'largest': _figure('0.000'),
              'largest_in_cash': _figure('0.000'),
              'unsorted': 0,
            },
          },
        },
      },
    );

    // The piece that grips in is called by the first of them, and the others share one line beneath.
    expect(find.text('Received from abroad'), findsOneWidget);
    expect(page.says('Largest payment received, largest received in cash'), isTrue);
  });

  testWidgets('what is missing beside the first figure is named with its reason', (tester) async {
    const why = 'One payment has no exchange rate.';
    final data = _dealings['data']! as Json;
    final missing = {
      'amount': unavailable('missing_exchange_rate', why),
      'at_least': false,
      'because': null,
    };
    Future<LegalScreen> open(Json received) => _open(
      tester,
      dealings: {
        ..._dealings,
        'data': {
          ...data,
          'parts': {
            ...data['parts']! as Json,
            'received': {'is_open': true, 'why': null, 'unsorted': 0, ...received},
          },
        },
      },
    );

    var page = await open({
      'abroad': _figure('250.000'),
      'largest': missing,
      'largest_in_cash': _figure('0.000'),
    });
    expect(page.says('Largest payment received: $why'), isTrue);

    page = await open({'abroad': missing, 'largest': missing, 'largest_in_cash': _figure('0.000')});
    expect(page.says('Received from abroad and Largest payment received: $why'), isTrue);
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

  testWidgets('the figure that was pressed leads its records, and its neighbours bring theirs', (
    tester,
  ) async {
    final page = await _open(tester, records: _threeRecords);

    await page.tap('Businesses');
    expect(_lastRecords(page), containsPair('customer', 'business'));
    for (final words in [
      '900',
      '3 invoices',
      'Not known',
      'Vitalis',
      'INV/2026/91, PO-7',
      'INV/2026/92, Oman',
      'Taken back',
      'The other party: Kuwait, where nothing else is said.',
      'Each before tax, in its own currency.',
      'The books were last read on Monday.',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
    // Two records of one day have it once, and the count above holds for the list.
    expect(find.text('31'), findsOneWidget);
    expect(find.text('26'), findsOneWidget);
    expect(page.says('3 recorded'), isFalse);
    expect(page.driftingFigures(), isEmpty);

    await tester.tap(find.byKey(const ValueKey('records.not_known')));
    await tester.pumpAndSettle();
    expect(_lastRecords(page), containsPair('customer', 'not_known'));
    expect(find.byKey(const ValueKey('records.business')), findsOneWidget);
    // The figure counts one document and the list three, so the list says its own number.
    expect(page.says('3 recorded'), isTrue);

    await page.tap('Vitalis');
    expect(page.asked.map((one) => one.path), contains(contains('/documents/91')));
  });

  testWidgets('a list with no records says so under its figure', (tester) async {
    final page = await _open(tester);

    await page.tap('Businesses');
    expect(page.says('No record of this kind is in the books you may open.'), isTrue);
    expect(page.says('Each before tax'), isFalse);
  });
}
