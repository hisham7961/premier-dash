/// How a tax was worked out: what it comes to over the way there, its parts line by line, keeping it, and a kept one done
/// again.
library;

import 'dart:ui' show Size;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_working_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_workings_screen.dart';

import 'legal_screen.dart';

Map<String, dynamic> _line(
  String level,
  String key,
  String label, {
  Map<String, dynamic>? amount,
  Map<String, dynamic>? base,
  String? rate,
  String? how,
  Map<String, dynamic>? working,
  Map<String, int>? madeOf,
}) => {
  'level': level,
  'key': key,
  'label': label,
  'label_ar': label,
  'amount': amount,
  'base': base,
  'rate': rate,
  'how': how,
  'how_ar': how,
  'working': working,
  'made_of': madeOf,
};

const _reads = [
  'legal.view',
  'legal.view_financial_exposure',
  'finance.view_tax',
  'tax.view_exposure',
];

const _rules = [
  {
    'title': 'Example taxes',
    'title_ar': 'ضرائب المثال',
    'version': '2026.01',
    'rules': [
      {'title': 'Tax on sales (example)', 'title_ar': 'ضريبة المبيعات (مثال)'},
    ],
  },
];

Map<String, dynamic> _working({bool isKnown = true}) => {
  'kind': 'vat_return',
  'from': '2026-10-01',
  'to': '2026-12-31',
  'currency': 'KWD',
  'refused': null,
  'not_applicable': null,
  'place': null,
  'places': [
    {'id': 7, 'name': 'Example Land', 'name_ar': 'بلد المثال'},
  ],
  'rules': _rules,
  'lines': [
    _line('heading', 'sales', 'Tax on sales'),
    _line(
      'line',
      'sales:0',
      'Devices',
      amount: estimate('30.000'),
      base: money('600.000'),
      rate: '5',
      how: '600.000 KWD at 5% by the example.',
      working: {
        'rounding': {'places': 3},
        'records': {'count': 12},
      },
    ),
    _line(
      'line',
      'sales:1',
      'Services',
      amount: isKnown
          ? estimate('50.000')
          : unavailable('rate_not_settled', 'Two rules answer for these.'),
      base: money('1000.000'),
      rate: isKnown ? '5' : null,
    ),
    _line('line', 'sales:2', 'Sales abroad', amount: money('0.000'), base: money('40.000')),
    _line('memo', 'sales:recorded', 'As recorded in the books', amount: money('78.000')),
    _line(
      'total',
      'output_tax',
      'Output tax',
      amount: isKnown
          ? estimate('80.000')
          : unavailable('worked_out_from_an_unknown', 'One line has no figure.'),
    ),
    _line('total', 'input_tax', 'Input tax', amount: estimate('20.000')),
    _line(
      'total',
      'net_tax',
      'Net payable',
      amount: isKnown
          ? estimate('60.000')
          : unavailable('worked_out_from_an_unknown', 'The output tax is not settled.'),
      madeOf: {'output_tax': 1, 'input_tax': -1},
    ),
  ],
};

Map<String, dynamic> _refused() => {
  ..._working(),
  'lines': <dynamic>[],
  'rules': <dynamic>[],
  'refused': {'en': 'The books say nothing of December.', 'ar': 'لا تذكر الدفاتر ديسمبر.'},
};

const _one = {
  'id': 4,
  'kind': 'vat_return',
  'company_id': 1,
  'from': '2026-07-01',
  'to': '2026-09-30',
  'place': null,
  'kept_at': '2026-12-31T08:00:00Z',
  'kept_by': 'Example accountant',
};

Map<String, dynamic> _kept({bool isSame = true, bool mayExport = true}) => {
  'data': {
    ..._one,
    'legal_entity': {'id': 1, 'name': 'First Trading W.L.L.', 'name_ar': 'الأولى'},
    'working': _working(),
    'rules': _rules,
    'again': {
      'output_tax': {'kept': '80.000', 'again': isSame ? '80.000' : '81.000', 'agrees': isSame},
      'net_tax': {'kept': '60.000', 'again': '60.000', 'agrees': true},
    },
    'may_export': mayExport,
    'export_needs': mayExport ? null : {'en': 'It takes another right.', 'ar': 'يحتاج صلاحية.'},
  },
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, dynamic> working, {
    List<Map<String, dynamic>> kept = const [_one],
    bool mayKeep = true,
    double textScale = 1,
    String locale = 'en',
    Map<String, dynamic>? entities,
  }) => openLegalScreen(
    tester,
    LegalModule.taxPosition,
    entities: entities,
    permissions: [..._reads, if (mayKeep) 'tax.prepare_calculations'],
    answers: {
      '/legal/entities/1/tax-working': {'data': working},
      '/legal/entities/1/tax-workings': {'data': kept},
      '/legal/tax-workings/4': _kept(),
      'POST /legal/entities/1/tax-workings': {'data': _one},
    },
    page: (auth, filters) => TaxWorkingsScreen(
      auth: auth,
      filters: filters
        ..setAvailable([
          const Company(id: 1, name: 'First Trading', displayName: 'First Trading'),
          if (entities != null)
            const Company(id: 2, name: 'Second Trading', displayName: 'Second Trading'),
        ]),
      now: DateTime.utc(2026, 11, 14),
    ),
    locale: locale,
    textScale: textScale,
  );

  Future<LegalScreen> openKept(WidgetTester tester, Map<String, dynamic> answer) => openLegalScreen(
    tester,
    LegalModule.taxPosition,
    permissions: _reads,
    answers: {'/legal/tax-workings/4': answer},
    page: (auth, filters) => TaxWorkingScreen(auth: auth, filters: filters, id: 4),
  );

  Future<void> press(WidgetTester tester, Finder what) async {
    await tester.ensureVisible(what);
    await tester.pumpAndSettle();
    await tester.tap(what);
    await tester.pumpAndSettle();
  }

  Finder row(String name) => find.byWidgetPredicate((one) => one is FoldRow && one.name == name);

  testWidgets('what it comes to leads over the totals it is made of', (tester) async {
    final page = await open(tester, _working());

    expect(page.lines, containsAllInOrder(['Value added tax', '60.000 KWD', 'Estimate']));
    expect(page.times('Kept workings'), 1);
    final way = tester.widget<Falls>(find.byType(Falls)).falls;
    expect([for (final one in way) one.name], ['Output tax', 'Input tax', 'What it comes to']);
    expect([for (final one in way) '${one.value}'], ['80.000', '-20.000', '60.000']);
  });

  testWidgets('a part has its total at its head and its steps by their size', (tester) async {
    final page = await open(tester, _working());

    expect(
      page.lines,
      containsAllInOrder(['Tax on sales', 'Output tax', '80.000 KWD', 'Services', 'Devices']),
    );
    expect(page.lines, containsAllInOrder(['As recorded in the books', '78.000 KWD']));
    expect(page.says('Sales abroad'), isFalse);
    await press(tester, row('Lines with no amount'));
    expect(page.says('Sales abroad'), isTrue);

    await press(tester, row('Devices'));
    expect(page.lines, containsAllInOrder(['Charged on', '600.000 KWD']));
    expect(page.says('600.000 KWD at 5% by the example.'), isTrue);
    expect(page.says('12 records read.'), isTrue);

    expect(page.says('Example taxes'), isTrue, reason: 'folded, it names what lies in it');
    await press(tester, row('Rules behind it'));
    expect(page.says('Example taxes, version 2026.01'), isTrue, reason: '${page.lines}');
    expect(page.says('Tax on sales (example)'), isTrue);
    await press(tester, find.text('How these figures are worked out'));
    expect(page.says('Each line is rounded once, at the end, to 3 places.'), isTrue);
  });

  testWidgets('a total nobody knows says so, over the line that holds it up', (tester) async {
    final page = await open(tester, _working(isKnown: false));

    expect(
      page.lines,
      containsAllInOrder(['Not known', 'The output tax is not settled.', 'Services']),
    );
    expect(page.says('Two rules answer for these.'), isTrue);
    expect(find.byType(Falls), findsNothing);
  });

  testWidgets(
    'one set of books is named with the tax, and the rate stands where its base is not known',
    (tester) async {
      final page = await open(tester, {
        ..._working(isKnown: false),
        'lines': [
          _line('heading', 'tax', 'Tax'),
          _line(
            'line',
            'charge',
            'Tax on the profit',
            amount: unavailable('worked_out_from_an_unknown', 'The profit is not settled.'),
            rate: '15',
          ),
          _line(
            'total',
            'net_tax',
            'Net payable',
            amount: unavailable('worked_out_from_an_unknown', 'The profit is not settled.'),
          ),
        ],
      });

      expect(page.says('First Trading'), isTrue, reason: '${page.lines}');
      expect(page.says('15%'), isTrue, reason: '${page.lines}');
    },
  );

  testWidgets('it is kept as it stands once that is confirmed', (tester) async {
    final page = await open(tester, _working());

    await press(tester, find.text('Keep this working').last);
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);
    await press(tester, find.text('Keep this working').last);
    final sent = page.asked.singleWhere((one) => one.method == 'POST');
    expect(sent.path, endsWith('/legal/entities/1/tax-workings'));
    expect(sent.body, containsPair('kind', 'vat_return'));
    expect(sent.body, containsPair('company_id', 1));
  });

  testWidgets('a reader who may not keep one is not offered it', (tester) async {
    final page = await open(tester, _working(), mayKeep: false);

    expect(page.says('Keep this working'), isFalse);
    expect(page.lines, contains('60.000 KWD'));
  });

  testWidgets('another tax and another place are asked for by themselves', (tester) async {
    final page = await open(tester, _working());

    Map<String, String> last() =>
        page.asked.lastWhere((one) => one.path.endsWith('/tax-working')).query;

    await press(tester, find.text('This entity’s own country'));
    await press(tester, find.text('Example Land'));
    expect(last(), containsPair('place', '7'));
    await press(tester, find.text('Value added tax').first);
    await press(tester, find.text('Sales tax'));
    expect(last(), containsPair('kind', 'sales_tax'));
    expect(last().containsKey('place'), isFalse);
  });

  testWidgets('with two sets of books the pick of them stands in sight beside tax and place', (
    tester,
  ) async {
    tester.view
      ..physicalSize = const Size(390, 844)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final page = await open(
      tester,
      _working(),
      entities: legalEntities([
        {
          'company_links': [
            {'id': 1, 'company_id': 1, 'company_name': 'First Trading', 'link_state': 'verified'},
            {'id': 2, 'company_id': 2, 'company_name': 'Second Trading', 'link_state': 'verified'},
          ],
        },
      ]),
    );

    Finder holds(String words) =>
        find.ancestor(of: find.textContaining(words), matching: find.byType(ScopePick));
    for (final pick in ['Value added tax', 'This entity’s own country', 'First Trading']) {
      final at = tester.getRect(holds(pick));
      expect(at.left, greaterThanOrEqualTo(0), reason: pick);
      expect(at.right, lessThanOrEqualTo(390), reason: pick);
    }
    await press(tester, holds('First Trading'));
    await press(tester, find.textContaining('Second Trading').last);
    final asked = page.asked.lastWhere((one) => one.path.endsWith('/tax-working'));
    expect(asked.query, containsPair('company_id', '2'));
  });

  testWidgets('one that cannot be worked out says why, and the kept ones open', (tester) async {
    final page = await open(tester, _refused());

    expect(
      page.lines,
      containsAllInOrder([
        'It cannot be worked out',
        'The books say nothing of December.',
        'Kept workings',
      ]),
    );
    expect(page.times('Kept workings'), 1);
    await press(tester, find.textContaining('Value added tax, '));
    expect(find.byType(TaxWorkingScreen), findsOneWidget);
  });

  testWidgets('with nothing kept that is said once', (tester) async {
    final page = await open(tester, _refused(), kept: const []);

    expect(page.times('No working is kept yet.'), 1);
  });

  testWidgets('large letters and Arabic break nothing', (tester) async {
    await open(tester, _working(), textScale: 1.5, locale: 'ar');
    expect(tester.takeException(), isNull);
  });

  testWidgets('a kept one that comes to the same offers its workpaper', (tester) async {
    final page = await openKept(tester, _kept());

    expect(page.says('Done again from its own steps, it comes to the same figures.'), isTrue);
    expect(page.times('Make a workpaper'), 2);
    expect(page.says('First Trading W.L.L.'), isTrue);
    expect(page.says('A working as it was kept. The figures here do not change.'), isTrue);
  });

  testWidgets('one that does not says which figure moved, and who may take no file', (
    tester,
  ) async {
    final page = await openKept(tester, _kept(isSame: false, mayExport: false));

    expect(
      page.says('do not come out the same') || page.says('does not come out the same'),
      isTrue,
    );
    expect(find.text('Differs'), findsOneWidget);
    expect(page.says('It takes another right.'), isTrue);
    expect(page.says('Make a workpaper'), isFalse);
  });
}
