/// One legal entity's tax position on a handset — V4 §§10 and 12.
///
/// Two kinds of figure share this screen and the whole of its design is about not letting them
/// merge: **what the books recorded** is tax Odoo posted, **what a rule says** is this platform's
/// arithmetic over an approved rule version. Every test here asks whether one of four things
/// still holds.
///
/// **An estimate is never printed as a measurement.** It carries its badge and its basis, and the
/// basis says how much of the period it covers.
///
/// **A withheld figure is named.** A reader who may not see posted tax gets every recorded figure
/// present and refused, not a shorter screen — because a figure that vanishes reads as a figure
/// that is nought.
///
/// **A gap is a sentence, not a blank.** A kind of sale no rate was settled on says which of the
/// three ways it was and what the rules could not answer.
///
/// **The period is a filing period.** A quarter or a year, never an analytics preset, and the
/// year is an identifier rather than a quantity.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_pieces.dart' show eachSentenceOnce;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_position_screen.dart';

import 'layout_fit.dart';
import 'legal_credits.dart';
import 'legal_screen.dart';

Map<String, dynamic> _withheld(String permission) => unavailable(
  'not_permitted',
  'This figure needs the $permission permission.',
  'يتطلب هذا الرقم صلاحية $permission.',
);

Map<String, dynamic> _rate(String key, String title, String titleAr, String rate, [String? to]) => {
  'rule_key': key,
  'rule_version_id': 4711,
  'title': title,
  'title_ar': titleAr,
  'pack_version': '2026.01',
  'rate': rate,
  'from': '2026-10-01',
  'to': to ?? '2026-12-31',
};

final _standard = _rate('vat.standard', 'Standard rate', 'النسبة الأساسية', '5');
final _reduced = _rate('vat.reduced.food', 'Food', 'الأغذية', '2.5');

Map<String, dynamic> _kind({
  required String state,
  Map<String, dynamic> attributes = const {},
  Map<String, dynamic>? base,
  String? rate,
  int lines = 12,
  String? reason,
  String? reasonAr,
  List<String> agreedWith = const [],
  String from = '2026-10-01',
  String to = '2026-12-31',
}) => {
  'attributes': attributes,
  'lines': lines,
  'base': base ?? money('1000.000'),
  'state': state,
  'rate': rate,
  'from': from,
  'to': to,
  'agreed_with': agreedWith,
  'reason': reason,
  'reason_ar': reasonAr,
};

Map<String, dynamic> _position({
  bool mayReadRecorded = true,
  bool mayReadModelled = true,
  Map<String, dynamic> figures = const {},
  Map<String, dynamic> basis = const {},
  List<Map<String, dynamic>>? kinds,
  Map<String, dynamic> over = const {},
}) {
  Map<String, dynamic> recorded(String value) =>
      mayReadRecorded ? money(value) : _withheld('finance.view_tax');

  return {
    'data': {
      'currency': 'KWD',
      'books_currency': 'KWD',
      'in_your_currency': null,
      'missing_data': <dynamic>[],
      ...over,
      'figures': {
        'tax_collected': recorded('18450.500'),
        'tax_paid': recorded('6120.250'),
        'tax_net': recorded('12330.250'),
        'taxable_base': recorded('369010.000'),
        'sales_base': recorded('412880.000'),
        'base_at_a_decided_rate': recorded('369010.000'),
        'base_without_a_decided_rate': recorded('43870.000'),
        'tax_estimated': mayReadModelled
            ? estimate(
                '18450.500',
                basis: 'Each sale at the rate its rule approved, over 1 of the 2 kinds of sale.',
                basisAr: 'كل بيع بالنسبة التي اعتمدتها قاعدته، على 1 من أصل 2 من أنواع البيع.',
              )
            : _withheld('legal.view_financial_exposure'),
        'estimate_difference': mayReadModelled
            ? unavailable(
                'rate_not_settled',
                'No rate was settled on 1 of this period’s 2 kinds of sale.',
                'لم تُحدَّد نسبة لنوع واحد من نوعَي البيع في هذه الفترة.',
              )
            : _withheld('legal.view_financial_exposure'),
        ...figures,
      },
      'basis': {
        'companies_counted': 3,
        'companies_excluded_unverified': 1,
        'rates_in_force': [_standard, _reduced],
        'rate_changed_on': <String>[],
        'rules_ambiguous': <dynamic>[],
        'sale_attributes_read': ['product_category'],
        'sale_shapes': 2,
        'sale_shapes_decided': 1,
        'sale_shapes_undecided': 1,
        'sale_shapes_decided_without_a_value': 0,
        ...basis,
      },
      'classification': mayReadRecorded
          ? {
              'state': 'ok',
              'shapes':
                  kinds ??
                  [
                    _kind(
                      state: 'decided',
                      attributes: {'product_category': 'All / Saleable / Hardware'},
                      rate: '5',
                      agreedWith: ['vat.zero.medical'],
                      base: money('369010.000'),
                      lines: 1284,
                    ),
                    _kind(
                      state: 'not_settled',
                      attributes: {'product_category': null},
                      base: money('43870.000'),
                      lines: 37,
                      reason: 'At least one rule could not be answered about these goods.',
                      reasonAr: 'تعذّرت الإجابة على قاعدة واحدة على الأقل عن هذه السلع.',
                    ),
                  ],
            }
          : {
              'state': 'not_permitted',
              'reason': 'Seeing which goods fell under which rate needs permission to view tax.',
              'reason_ar': 'يتطلب عرض السلع التي خضعت لكل نسبة صلاحية عرض الضريبة.',
              'shapes': <dynamic>[],
            },
    },
    'meta': {
      'recorded_note': 'The recorded figures are tax Odoo posted on documents in this period.',
      'estimate_note': 'It is this platform’s arithmetic over approved rules, not a return.',
      'base_note': 'There are two bases and they are not the same figure.',
    },
  };
}

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, dynamic> position, {
    String locale = 'en',
    List<String> permissions = const ['legal.view', 'tax.view_exposure'],
    Map<String, dynamic>? entities,
    List<Map<String, dynamic>>? engagements,
    List<Map<String, dynamic>> companies = const [],
    Map<String, dynamic> also = const {},
    double textScale = 1,
    Brightness brightness = Brightness.light,
  }) => openLegalScreen(
    tester,
    LegalModule.taxPosition,
    permissions: permissions,
    engagements: engagements,
    companies: companies,
    answers: {'/legal/entities/1/tax-position': position, ...also},
    // A test states the period it means and does not depend on the day it runs.
    page: (auth, filters) =>
        TaxPositionScreen(auth: auth, filters: filters, now: DateTime.utc(2026, 11, 15)),
    locale: locale,
    entities: entities,
    textScale: textScale,
    brightness: brightness,
  );

  group('The tax position', () {
    testWidgets('leads with what the books recorded, in full and with its currency', (
      tester,
    ) async {
      final page = await open(tester, _position());

      // Written in full: a tax figure is one somebody copies onto a return, and `12.3K` is not a
      // number you can copy.
      final lead = page.lines.indexOf('Net tax on record');
      expect(page.lines.sublist(lead, lead + 2), ['Net tax on record', '12,330.250 KWD']);
      expect(page.says('18,450.500 KWD'), isTrue);
    });

    testWidgets('where they recorded no tax the figure of the rules leads, as an estimate', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(
          figures: {
            'tax_collected': money('0.000'),
            'tax_paid': money('0.000'),
            'tax_net': money('0.000'),
          },
        ),
      );

      final lead = page.lines.indexOf('Estimated tax');
      expect(page.lines[lead + 1], endsWith(' KWD'));
      expect(page.lines, contains('Estimate'));
      expect(lead, lessThan(page.lines.indexOf('Tax collected')));
      expect(page.lines, contains('Net tax on record'), reason: 'the nought is said all the same');
    });

    testWidgets('an estimate is badged and says how much of the period it covers', (tester) async {
      final page = await open(tester, _position());

      expect(page.lines, contains('Estimate'));
      // The server's sentence names the coverage, and dropping it would present an estimate over
      // half a period as an estimate of all of it.
      expect(page.times('over 1 of the 2 kinds of sale'), 1);
    });

    testWidgets('a difference no rate was settled for is withheld with its reason', (tester) async {
      final page = await open(tester, _position());

      expect(page.says('Estimate less record'), isTrue);
      expect(page.times('No rate was settled on 1 of this period'), 1);
    });

    testWidgets('one missing exchange rate is one sentence, and nothing it touches is a nought', (
      tester,
    ) async {
      final noRate = unavailable(
        'missing_exchange_rate',
        'Missing USD exchange rate on 2026-10-04.',
      );
      final page = await open(
        tester,
        _position(figures: {'tax_paid': noRate, 'taxable_base': noRate, 'sales_base': noRate}),
      );

      expect(page.times('Missing USD exchange rate on 2026-10-04.'), 1);
      expect(page.lines.where((line) => line.startsWith('0.000')), isEmpty);
    });

    testWidgets('a reason that holds for some of the figures names them', (tester) async {
      const why = 'Missing USD exchange rate on 2026-10-04.';
      final noRate = unavailable('missing_exchange_rate', why);
      final page = await open(
        tester,
        _position(
          figures: {
            'taxable_base': noRate,
            'sales_base': noRate,
            'base_at_a_decided_rate': unavailable('no_base', 'The base is not read yet.'),
          },
        ),
      );

      expect(page.says('Taxable base and Sales in the period: $why'), isTrue);
      expect(page.says(': The base is not read yet.'), isTrue);
      // What the estimate rests on stands by its name: the figure itself is in another piece.
      expect(page.says('Estimated tax: Each sale at the rate its rule approved'), isTrue);
      expect(page.says('Estimate less record: No rate was settled on 1'), isTrue);
    });

    testWidgets('every rate in force is named, whether or not it answered', (tester) async {
      final page = await open(tester, _position());

      // A calculation is reproducible only from every rule that was asked, and not only from the
      // one that won: its name, its dates and the pack it was published in.
      for (final (name, rate) in [('Standard rate', '5%'), ('Food', '2.5%')]) {
        expect(page.lines, containsAllInOrder([rate, name, '1 Oct 2026 – 31 Dec 2026']));
      }
      expect(page.times('From rule pack 2026.01'), 2);
      expect(page.says('4711'), isFalse, reason: 'the number of a row says nothing to a reader');
    });

    testWidgets('a rate that changed is dated, and so is each kind of sale either side of it', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(
          basis: {
            'rates_in_force': [_rate('vat.standard', 'Standard rate', '', '5', '2026-10-31')],
            'rate_changed_on': ['2026-11-01'],
          },
          kinds: [
            _kind(state: 'decided', rate: '5', to: '2026-10-31'),
            _kind(state: 'decided', rate: '7.5', from: '2026-11-01'),
          ],
        ),
      );

      expect(page.says('The rate changed on 1 Nov 2026.'), isTrue);
      expect(page.times('1 Oct 2026 – 31 Oct 2026'), 2, reason: 'the rate, and the sales under it');
      expect(page.times('1 Nov 2026 – 31 Dec 2026'), 1);
    });

    testWidgets('two versions of one rule are named as unsettled', (tester) async {
      final page = await open(
        tester,
        _position(
          basis: {
            'rules_ambiguous': [
              {
                'rule_key': 'vat.reduced',
                'version_ids': [1, 2],
              },
            ],
          },
        ),
      );

      expect(page.says('Not settled: vat.reduced'), isTrue);
    });

    testWidgets('a kind of sale no rate was settled on says so and names the attribute', (
      tester,
    ) async {
      final page = await open(tester, _position());

      expect(page.times('Not settled'), 1);
      // A product nobody classified reads "Not recorded", never an empty cell: a blank where an
      // attribute should be is indistinguishable from an attribute whose value is empty.
      expect(page.says('Product category  Not recorded'), isTrue);
      expect(page.times('At least one rule could not be answered'), 1);
      expect(page.says('Lines: 1,284'), isTrue);
    });

    testWidgets('several rules agreeing are named beside the one that was recorded', (
      tester,
    ) async {
      final page = await open(tester, _position());

      expect(page.says('Also covered, at the same rate, by vat.zero.medical.'), isTrue);
    });

    testWidgets('the denominator is published: how many companies, how many kinds of sale', (
      tester,
    ) async {
      final page = await open(tester, _position(basis: {'sale_shapes_decided_without_a_value': 1}));

      expect(page.lines, contains('3 companies counted'));
      expect(page.says('1 left out: linked and not yet verified'), isTrue);
      expect(page.says('A rate is settled for 1 of 2 kinds of sale'), isTrue);
      expect(page.says('Kinds of sale with no known value: 1'), isTrue);
    });

    testWidgets('the period is a filing period and the year is not a quantity', (tester) async {
      final page = await open(tester, _position());

      expect(page.says('Q4 2026'), isTrue);
      expect(page.says('2,026'), isFalse);
    });

    testWidgets('it asks for exactly the period it shows, and sends no company selection', (
      tester,
    ) async {
      final page = await open(tester, _position());

      expect(page.asked.last.query, {'from': '2026-10-01', 'to': '2026-12-31'});
    });
  });

  group('A tax worked out in the currency the law names', () {
    testWidgets('says which, and gives the same figures in the reader’s own beside it', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(
          over: {
            'currency': 'AED',
            'books_currency': 'KWD',
            'in_your_currency': {
              'currency': 'USD',
              'on': '2026-12-31',
              'figures': {
                'tax_net': money('3360.00', {'currency': 'USD', 'decimals': 2}),
              },
            },
          },
        ),
      );

      expect(
        page.says('Worked out in AED, the currency the rule names. The books are kept in KWD.'),
        isTrue,
      );
      expect(page.lines, containsAllInOrder(['In USD', 'Net tax on record', '3,360.00 USD']));
    });

    testWidgets('and says why one of them is not known in the reader’s own', (tester) async {
      final page = await open(
        tester,
        _position(
          over: {
            'in_your_currency': {
              'currency': 'USD',
              'on': '2026-12-31',
              'figures': {
                'tax_net': unavailable('no_exchange_rate', 'No rate is on record for that day.'),
              },
            },
          },
        ),
      );

      expect(
        page.lines,
        containsAllInOrder(['In USD', 'Net tax on record', 'No rate is on record for that day.']),
      );
    });

    testWidgets('and says nothing of a currency where there is only one', (tester) async {
      final page = await open(tester, _position());

      expect(page.says('the currency the rule names'), isFalse);
      expect(page.says('For reading only'), isFalse);
    });
  });

  testWidgets('a sale the law takes the tax off is answered, and says by which relief', (
    tester,
  ) async {
    final page = await open(
      tester,
      _position(
        figures: {'base_relieved': money('9000.000')},
        kinds: [
          {
            ..._kind(state: 'relieved', rate: '0', base: money('9000.000')),
            'relief': {
              'rule_key': 'vat.zero.export',
              'title': 'Goods sent abroad',
              'title_ar': 'سلع مرسلة إلى الخارج',
              'treatment': 'zero_rated',
            },
          },
        ],
      ),
    );

    expect(page.lines, containsAllInOrder(['Sales with no tax to charge', '9,000.000 KWD']));
    expect(page.lines, contains('No tax to charge'));
    expect(page.says('Taxed at nought: Goods sent abroad.'), isTrue);
    expect(page.says('Not settled'), isFalse);
  });

  testWidgets('a credit is taken off beside the estimate, which stays as it was', (tester) async {
    expect((await open(tester, _position())).says('Tax credits'), isFalse);

    final page = await open(
      tester,
      _position(
        over: {
          'credits': {
            'counted': [
              {'id': 1},
            ],
            'credits_applied': estimate('30.000'),
            'liability_after_credits': estimate('18420.500'),
            'credit_unused': estimate('0.000'),
          },
        },
      ),
    );

    expect(page.lines, containsAllInOrder(['Estimated tax', '18,450.500 KWD']));
    expect(page.lines, containsAllInOrder(['Credits applied', '30.000 KWD']));
    expect(page.lines, containsAllInOrder(['After credits', '18,420.500 KWD']));
  });

  testWidgets('each credit says whether it counts and why, and a limit how it was worked out', (
    tester,
  ) async {
    final page = await open(tester, _position(over: {'credits': creditsOfATax()}));

    expect(page.says('Tax paid in Exampleland'), isTrue);
    expect(page.says('Only a part of it is counted, up to the limit.'), isTrue);
    expect(page.lines, containsAllInOrder(['Counted', 'Not settled', 'Set aside']));
    expect(page.says('Nobody has settled whether it may be taken.'), isTrue);
    expect(page.says('It belongs to other days.'), isTrue);
    expect(page.says('Limit for Exampleland'), isTrue);
    expect(page.says('Claimed 500.000 KWD, counted 300.000 KWD.'), isTrue);
    expect(page.says('The tax here on what was earned there: 3,000.000 KWD at 10%.'), isTrue);

    final together = await open(tester, _position(over: {'credits': creditsOfATax(country: null)}));
    expect(together.says('Limit for all other countries together'), isTrue);

    final arabic = await open(tester, _position(over: {'credits': creditsOfATax()}), locale: 'ar');
    expect(arabic.says('بلد المثال'), isTrue);
    expect(arabic.driftingFigures(), isEmpty);
  });

  group('sales taxed under a registration abroad', () {
    Map<String, dynamic> money(String value, [String currency = 'KWD', int decimals = 3]) => {
      'state': 'estimated',
      'value': value,
      'currency': currency,
      'decimals': decimals,
      'basis': 'By rule.',
    };
    Map<String, dynamic> taxed([Map<String, dynamic> over = const {}]) => {
      'sales_under_another_tax': {
        'state': 'ok',
        'rows': [
          {
            'place': {'id': 9, 'name': 'Otherland', 'name_ar': 'بلاد أخرى'},
            'treatment': 'unsettled',
            'label': {'en': 'Not settled, and still in', 'ar': 'غير محسومة، وما زالت داخلة'},
            'reason': 'no_rule',
            'why': {
              'en': 'No approved rule says whether they stay.',
              'ar': 'لا تقول أي قاعدة هل تبقى.',
            },
            'rules': <Object>[],
            'documents': 1,
            'kinds': [
              {
                'kind': 'goods',
                'label': {'en': 'Goods', 'ar': 'بضائع'},
                'documents': 1,
              },
            ],
            'base': money('200.000'),
            'tax_at_home': money('10.000'),
            'tax_there': money('360.00', 'AED', 2),
            'both': {'en': 'The same sales are in both.', 'ar': 'المبيعات نفسها في التقديرين.'},
            ...over,
          },
        ],
      },
    };

    testWidgets('stand beside the figures, unsettled, with the reason', (tester) async {
      final page = await open(tester, _position(over: taxed()));

      for (final words in [
        'Sales taxed under a registration abroad',
        'Not settled, and still in',
        'No approved rule says whether they stay.',
        '10.000 KWD',
        '360.00 AED',
        'The same sales are in both.',
        'Open country rules',
      ]) {
        expect(page.says(words), isTrue, reason: words);
      }
    });

    testWidgets('lead to the rule that settled them', (tester) async {
      final page = await open(
        tester,
        _position(
          over: taxed({
            'treatment': 'leaves',
            'label': {'en': 'Left out of this estimate', 'ar': 'مستبعدة'},
            'reason': null,
            'both': null,
            'tax_there': null,
            'rules': [
              {'rule_version_id': 77, 'title': 'Sales abroad (example)', 'title_ar': 'مبيعات'},
            ],
          }),
        ),
      );

      expect(page.says('Left out of this estimate'), isTrue);
      expect(page.says('Sales abroad (example)'), isTrue);
      expect(page.says('Open country rules'), isFalse);
    });
  });

  group('Registered for a tax in another country', () {
    const otherland = {
      'id': 9,
      'name': 'Otherland',
      'name_ar': 'بلاد أخرى',
      'country_code': 'YY',
      'registered': {'from': '2026-10-01', 'to': '2026-12-31'},
    };
    const abroad = {
      'registered_abroad': [
        {'kind': 'vat_return', ...otherland},
      ],
    };
    Map<String, dynamic> row([Map<String, dynamic> over = const {}]) => {
      'data': [
        {
          'kind': 'vat_return',
          'tax': 'vat',
          'label': 'Value added tax',
          'label_ar': 'ضريبة القيمة المضافة',
          'place': otherland,
          'company': {'id': 1, 'name': 'First Trading'},
          'currency': 'AED',
          'documents': {
            'sales': 1,
            'open_sales': 2,
            'purchases': 1,
            'open_purchases': 0,
            'said_by': [
              {
                'by': 'recorded_place',
                'sales': 1,
                'label': 'By the place somebody recorded',
                'label_ar': 'بالمكان المسجَّل للبيع نفسه',
              },
            ],
            'why_open': {'en': 'Nobody recorded the place of 2.', 'ar': 'لم يسجّل أحد مكان 2.'},
          },
          'figures': [
            {
              'key': 'output_tax',
              'label': 'Tax worked out on what was sold',
              'label_ar': 'الضريبة المحتسبة على المبيعات',
              'amount': {...estimate('360.00'), 'currency': 'AED', 'decimals': 2},
            },
            {
              'key': 'net_tax',
              'label': 'What the return comes to',
              'label_ar': 'صافي الإقرار',
              'amount': unavailable(
                'worked_out_from_an_unknown',
                'Two of its documents are not placed.',
                'اثنان من مستنداته بلا مكان.',
              ),
            },
          ],
          'refused': null,
          'may_open': false,
          ...over,
        },
      ],
      'meta': {'note': 'Nothing here is added to the figures above.'},
    };

    testWidgets('is asked about only where there is such a registration', (tester) async {
      final page = await open(tester, _position());

      expect(page.asked.any((request) => request.path.endsWith('/taxes-abroad')), isFalse);
      expect(page.says('Registered in other countries'), isFalse);
    });

    testWidgets('has its own figures and currency, and the number nobody could place', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(over: abroad),
        also: {'/legal/entities/1/taxes-abroad': row()},
      );

      final asked = page.asked.singleWhere((request) => request.path.endsWith('/taxes-abroad'));
      expect(asked.query, {'from': '2026-10-01', 'to': '2026-12-31'});
      expect(
        page.lines,
        containsAllInOrder([
          'Registered in other countries',
          'Value added tax in Otherland',
          '360.00 AED',
          'Falls under it',
          'Not settled',
        ]),
      );
      expect(page.says('1 sales document. 1 purchase document.'), isTrue);
      expect(page.says('By the place somebody recorded: 1'), isTrue);
      expect(page.says('Nobody recorded the place of 2.'), isTrue);
      expect(page.says('Two of its documents are not placed.'), isTrue);
      expect(page.says('Nothing here is added to the figures above.'), isTrue);
      // The entity's own country is read as it was.
      expect(page.says('18,450.500 KWD'), isTrue);
    });

    testWidgets('a place whose rules give no answer says why, in the reader’s language', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(over: abroad),
        locale: 'ar',
        also: {
          '/legal/entities/1/taxes-abroad': row({
            'documents': null,
            'refused': {
              'en': 'No approved rule states a rate there.',
              'ar': 'لا قاعدة معتمدة تحدد نسبة هناك.',
            },
          }),
        },
      );

      expect(page.says('ضريبة القيمة المضافة في بلاد أخرى'), isTrue);
      expect(page.says('لا قاعدة معتمدة تحدد نسبة هناك.'), isTrue);
      expect(page.says('360.00'), isFalse);
      expect(page.driftingFigures(), isEmpty);
    });
  });

  testWidgets('what is missing is named, with the books it is missing from', (tester) async {
    final page = await open(
      tester,
      _position(
        over: {
          'missing_data': [
            {
              'what': 'tax_lines',
              'company': 'First Trading',
              'detail': 'No tax line of its documents has been read yet.',
              'detail_ar': 'لم تُقرأ بعد أي سطور ضريبية من مستنداتها.',
            },
          ],
        },
      ),
    );

    expect(
      page.lines,
      containsAllInOrder([
        'What is missing',
        'Tax lines of posted documents',
        'First Trading',
        'No tax line of its documents has been read yet.',
      ]),
    );
  });

  testWidgets('why there is no net tax is said under the figure and not listed once more', (
    tester,
  ) async {
    const why = 'An entry of its books does not say what tax was charged.';
    final page = await open(
      tester,
      _position(
        over: {
          'figures': {
            'tax_net': {
              'state': 'unavailable',
              'value': null,
              'reason': 'data_not_available',
              'detail': why,
            },
          },
          'missing_data': [
            {'what': 'books', 'company': null, 'detail': why},
            {'what': 'tax_lines', 'company': null, 'detail': 'No tax line has been read yet.'},
          ],
        },
      ),
    );

    expect(page.lines.where((line) => line.contains(why)), hasLength(1));
    expect(page.lines, contains('No tax line has been read yet.'));
  });

  test('of reasons that begin alike each sentence is said once', () {
    expect(
      eachSentenceOnce(['Odoo posted no tax.', null, 'Odoo posted no tax. No bill carries one.']),
      ['Odoo posted no tax.', 'No bill carries one.'],
    );
  });

  group('What a reader may not see', () {
    testWidgets('is not offered: the pages of what the rules work out ask for a grant', (
      tester,
    ) async {
      final reader = await open(tester, _position());
      expect(reader.lines, contains('Against the books'));
      expect(reader.lines, isNot(contains('How it was worked out')));
      expect(reader.lines, isNot(contains('Lawful alternatives')));

      final analyst = await open(
        tester,
        _position(),
        permissions: const ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
      );
      expect(analyst.lines, containsAllInOrder(['Against the books', 'Lawful alternatives']));
      // How a figure was worked out states what the books say beside it.
      expect(analyst.lines, isNot(contains('How it was worked out')));

      final accountant = await open(
        tester,
        _position(),
        permissions: const [
          'legal.view',
          'legal.view_financial_exposure',
          'tax.view_exposure',
          'finance.view_tax',
        ],
      );
      expect(
        accountant.lines,
        containsAllInOrder(['Against the books', 'How it was worked out', 'Lawful alternatives']),
      );
    });

    testWidgets('is named rather than dropped, with the grant that would open it', (tester) async {
      final page = await open(tester, _position(mayReadRecorded: false));

      expect(page.lines, containsAll(['Tax collected', 'Taxable base']));
      expect(page.says('finance.view_tax'), isTrue);

      // And the decomposition of the ledger goes with them, in the server's own sentence. It is
      // not an empty period.
      expect(page.says('needs permission to view tax'), isTrue);
      expect(page.says('No posted sales in this period.'), isFalse);
    });

    testWidgets('the estimate alone can be withheld, leaving the record readable', (tester) async {
      final page = await open(tester, _position(mayReadModelled: false));

      expect(page.says('18,450.500 KWD'), isTrue);
      expect(page.times('legal.view_financial_exposure'), 1, reason: 'two figures, one refusal');
    });
  });

  group('In Arabic', () {
    testWidgets('every sentence is Arabic, with its figures in place', (tester) async {
      final page = await open(tester, _position(), locale: 'ar');

      expect(page.says('الربع 4 2026'), isTrue);
      expect(page.says('النسبة الأساسية'), isTrue);
      expect(page.says('تعذّرت الإجابة على قاعدة واحدة على الأقل عن هذه السلع.'), isTrue);
      expect(page.driftingFigures(), isEmpty);

      final outside = page.lines.where((line) => !line.contains('vat.')).join('\n');
      for (final english in ['Not available', 'Estimate', 'Standard', 'settled', 'counted']) {
        expect(outside, isNot(contains(english)));
      }
    });

    testWidgets('nothing is cut on a phone at one and a half times the text size', (tester) async {
      for (final locale in ['ar', 'en']) {
        await open(
          tester,
          _position(),
          locale: locale,
          textScale: 1.5,
          brightness: Brightness.dark,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(TaxPositionScreen)), isEmpty);
      }
    });
  });

  group('An adviser from outside', () {
    testWidgets('reads the books that were opened to them, and no report of the platform', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position(),
        engagements: [
          engagement({
            'areas': ['tax'],
            'opens': ['accounting'],
            'permissions': ['legal.view', 'finance.view_tax', 'tax.view_exposure'],
          }),
        ],
        companies: const [
          {'id': 1, 'name': 'First Trading', 'currency_code': 'KWD'},
        ],
      );

      expect(page.lines, contains('Net tax on record'));
      // The list of reports is of the whole business. Asking for it would be refused and written
      // down, which `openLegalScreen` fails a test for.
      expect(page.lines, isNot(contains(const Strings(Locale('en'))('legal.tax.reports.title'))));
    });
  });

  group('With no legal entity', () {
    testWidgets('it is a different screen, not a position of nought', (tester) async {
      final page = await open(tester, _position(), entities: legalEntities(const []));

      expect(page.lines, contains('No legal entity for these companies'));
      expect(page.lines, isNot(contains('Net tax on record')));
    });
  });
}
