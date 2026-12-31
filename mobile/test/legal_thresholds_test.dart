/// Registration limits on a handset — V4 §10.
///
/// Two kinds of fact share each limit and they are not even the same disclosure: an approved limit
/// is public legal knowledge, and the figure beside it is this business's turnover. Every test
/// here asks whether one of four things still holds.
///
/// **The screen never says registered.** A figure over a limit means the figure is over the
/// limit, and the sentence saying so is the server's rather than one composed here.
///
/// **A projected month is an estimate**, marked as one, from a question of its own whose silence
/// takes nothing from what the books measured.
///
/// **A limit with no comparison shows no bar.** One drawn at nought would say the business is
/// comfortably clear of a limit nobody compared it against.
///
/// **A withheld figure takes the crossing with it.** One bit saying a business is over 375,000 is
/// the same disclosure in one character.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, ActKind;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/thresholds_screen.dart';

import 'layout_fit.dart';
import 'legal_screen.dart';

Map<String, dynamic> _limit([Map<String, dynamic> over = const {}]) => {
  'rule_key': 'vat.registration',
  'rule_version_id': 411,
  'pack_version': '2026.01',
  'title': 'VAT registration',
  'title_ar': 'التسجيل في ضريبة القيمة المضافة',
  'amount': '375000',
  'currency': 'KWD',
  'decimals': 3,
  'measured_over': 'rolling_12_months',
  'measures': 'taxable_turnover',
  'measures_name': {'en': 'Taxable turnover', 'ar': 'المبيعات الخاضعة للضريبة'},
  'window_from': '2025-12-23',
  'window_to': '2026-12-22',
  'figure': money('412880.000'),
  'crossed': true,
  'position': 'crossed',
  'share_used': '110.1',
  'headroom': '-37880.000',
  'tax': {'key': 'vat', 'label': 'Value added tax', 'label_ar': 'ضريبة القيمة المضافة'},
  'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
  'reason': null,
  'reason_ar': null,
  ...over,
};

final _relief = _limit({
  'rule_key': 'corporate.small_business',
  'rule_version_id': 413,
  'title': 'Small business relief',
  'title_ar': 'إعفاء المنشآت الصغيرة',
  'amount': '1000000',
  'measures': 'turnover',
  'measures_name': {'en': 'Turnover', 'ar': 'إجمالي المبيعات'},
  'figure': money('612300.000'),
  'crossed': false,
  'position': 'below',
  'share_used': '61.2',
  'headroom': '387700.000',
  'tax': null,
});

Map<String, dynamic> _uncompared(Map<String, dynamic> figure, String reason, String reasonAr) =>
    _limit({
      'figure': figure,
      'crossed': null,
      'position': 'unknown',
      'share_used': null,
      'headroom': null,
      'window_from': null,
      'window_to': null,
      'reason': reason,
      'reason_ar': reasonAr,
    });

Map<String, dynamic> _position([
  List<Map<String, dynamic>>? limits,
  Map<String, dynamic> over = const {},
]) => {
  'data': {
    'companies_counted': 3,
    'companies_excluded_unverified': 1,
    'thresholds': limits ?? [_relief, _limit()],
    'rules_ambiguous': <dynamic>[],
    'problem': null,
    'problem_ar': null,
    ...over,
  },
  'meta': {
    'crossing_note': 'A figure over a limit means the figure is over the limit.',
    'near_from': 80,
    'near_note': 'A limit is called near once 80% of it is used, which is our own mark.',
  },
};

Map<String, dynamic> _forecast(Map<String, dynamic> row) => {
  'data': {
    'forecasts': [
      {
        'rule_version_id': 411,
        'projection': {
          'available': true,
          'methodology': 'A mean of months.',
          'methodology_ar': 'متوسط الأشهر.',
          'caveat': 'It knows nothing of a won tender.',
          'caveat_ar': 'لا يعرف شيئاً عن مناقصة فُزت بها.',
        },
        'reason': null,
        'reason_ar': null,
        ...row,
      },
    ],
  },
  'meta': {'estimate_note': 'A projected month is not a legal date.'},
};

final _quiet = _forecast({
  'crossing': {'crosses': false, 'months_examined': 12},
});

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, dynamic> position, {
    Object? forecast,
    String locale = 'en',
    Map<String, dynamic>? entities,
    double textScale = 1,
    Brightness brightness = Brightness.light,
  }) => openLegalScreen(
    tester,
    LegalModule.thresholds,
    answers: {
      '/legal/entities/1/thresholds': position,
      '/legal/entities/1/thresholds/forecast': forecast ?? _quiet,
    },
    // Whoever may read the figures the projection is made of.
    permissions: const ['legal.view', 'finance.view'],
    locale: locale,
    entities: entities,
    textScale: textScale,
    brightness: brightness,
  );

  group('The nearest limit', () {
    testWidgets('leads, with what this business has done against it', (tester) async {
      final page = await open(tester, _position());

      final lead = page.lines.indexOf('Taxable turnover, the last 12 months');
      expect(page.lines.sublist(lead, lead + 3), [
        'Taxable turnover, the last 12 months',
        '412,880.000 KWD',
        // The bar stops at its end and the figure beside it does not: one that stopped with it
        // would say the business is *at* the limit when it is a tenth past it.
        '110.1% of the limit',
      ]);
      expect(page.lines, containsAllInOrder(['VAT registration', 'Limit reached']));
      expect(page.lines, containsAllInOrder(['Limit', '375,000.000 KWD']));
      // Which rules it was read in stands with how the figures are worked out.
      await page.tap('How these figures are worked out');
      expect(page.lines, contains('From rule pack 2026.01'));
    });

    testWidgets('labels the gap by its sign rather than printing a negative room left', (
      tester,
    ) async {
      // "Room left: −37,880" reads as a subtraction a reader has to perform.
      final passed = await open(tester, _position([_limit()]));
      expect(passed.lines, containsAllInOrder(['Passed by', '37,880.000 KWD']));
      expect(passed.says('\u2212'), isFalse);

      final under = await open(tester, _position([_relief]));
      expect(under.lines, containsAllInOrder(['Room left', '387,700.000 KWD']));
      expect(under.says('Passed by'), isFalse);
    });

    testWidgets('names the figure it is measured on from the server catalogue', (tester) async {
      // So a figure this build has never heard of still has a name.
      final page = await open(tester, _position());

      expect(page.says('Taxable turnover'), isTrue);
      expect(page.lines, contains('Taxable turnover, the last 12 months'));
    });

    testWidgets('prints the window as one run, in the reader’s own words for a date', (
      tester,
    ) async {
      final page = await open(tester, _position(), locale: 'ar');

      // One isolate around both dates. Isolating each separately leaves the order of the two to
      // the paragraph direction, and the window then reads from its end to its start.
      expect(find.textContaining('\u206823 ديسمبر 2025 – 22 ديسمبر 2026'), findsWidgets);
      expect(page.driftingFigures(), isEmpty);
    });

    testWidgets('and the others are beneath it, each with its own state', (tester) async {
      final page = await open(tester, _position());
      List<String> rest() => page.lines.skip(page.lines.indexOf('Other limits')).toList();

      expect(rest(), containsAllInOrder(['Small business relief', '612,300.000 KWD']));
      expect(rest(), contains('61.2% of the limit'));
      expect(rest(), containsAllInOrder(['Small business relief', 'Under the limit']));
      // What the limit is and what hangs on it opens beneath the row.
      await page.tap('Small business relief');
      expect(rest(), containsAllInOrder(['Limit', '1,000,000.000 KWD']));
      expect(rest(), contains('Turnover, the last 12 months'));
    });
  });

  testWidgets('a figure over a limit is never called a duty to register', (tester) async {
    final page = await open(tester, _position());

    expect(page.says('means the figure is over the limit'), isTrue);
    for (final forbidden in ['must register', 'You are registered', 'liable']) {
      expect(page.says(forbidden), isFalse, reason: forbidden);
    }
  });

  testWidgets('a limit that is near says whose mark that is, and of which tax and place it is', (
    tester,
  ) async {
    final page = await open(
      tester,
      _position([
        _limit({
          'figure': money('374999.999'),
          'crossed': false,
          'position': 'approaching',
          'share_used': '99.9',
          'headroom': '0.001',
        }),
      ]),
    );

    expect(page.lines, containsAllInOrder(['VAT registration', 'Near the limit']));
    expect(page.lines, contains('Value added tax, Kuwait'));
    expect(page.lines, contains('99.9% of the limit'));
    expect(page.says('which is our own mark'), isTrue);
    expect(page.says('Limit reached'), isFalse, reason: 'near a limit is not at it');
  });

  group('When it is projected to be reached', () {
    testWidgets('is a month marked as an estimate', (tester) async {
      final page = await open(
        tester,
        _position([
          _limit({
            'figure': money('300000.000'),
            'crossed': false,
            'position': 'approaching',
            'share_used': '80.0',
            'headroom': '75000.000',
          }),
        ]),
        forecast: _forecast({
          'crossing': {'crosses': true, 'bucket': '2027-03', 'months_examined': 3},
        }),
      );

      expect(
        page.lines,
        containsAllInOrder([
          'At the pace of the past months it is reached in March 2027.',
          'Estimate',
        ]),
      );
    });

    testWidgets('or a reason there is no month, which is not an estimate', (tester) async {
      final page = await open(
        tester,
        _position([_limit()]),
        forecast: _forecast({
          'projection': {'available': false},
          'crossing': null,
          'reason': 'Eight months are needed and five are measured.',
        }),
      );

      expect(page.says('Eight months are needed and five are measured.'), isTrue);
      expect(page.lines, isNot(contains('Estimate')));
    });

    testWidgets('and what it does not know is there for whoever asks', (tester) async {
      final page = await open(tester, _position());

      expect(page.says('It knows nothing of a won tender.'), isFalse);
      await page.tap('How these figures are worked out');
      for (final note in [
        '3 companies counted',
        '1 left out: linked and not yet verified',
        'A mean of months.',
        'It knows nothing of a won tender.',
        'A projected month is not a legal date.',
      ]) {
        expect(page.says(note), isTrue, reason: note);
      }
    });

    testWidgets('takes nothing from the limits when it is refused or fails', (tester) async {
      final refused = await open(tester, _position(), forecast: 403);
      expect(refused.says('110.1% of the limit'), isTrue);
      expect(refused.says('At the pace'), isFalse);
      expect(refused.says('could not be loaded'), isFalse, reason: 'a refusal is not a failure');

      final failed = await open(tester, _position(), forecast: 500);
      expect(failed.says('110.1% of the limit'), isTrue);
      expect(failed.lines, contains('The projection could not be loaded.'));
    });
  });

  group('A limit with no comparison', () {
    testWidgets('shows the limit, the reason once, and no bar', (tester) async {
      const reason = 'This limit does not say which figure it is measured on.';
      final page = await open(
        tester,
        _position([
          _uncompared(
            unavailable('data_not_available', reason),
            reason,
            'لا يحدّد رقماً يُقاس عليه.',
          ),
        ]),
      );

      expect(page.says('375,000.000 KWD'), isTrue);
      expect(page.lines, contains('Not compared'));
      expect(page.says('of the limit'), isFalse);
      expect(find.byKey(const ValueKey('way.gone')), findsNothing);
      expect(find.byKey(const ValueKey('way.open')), findsOneWidget, reason: 'hatched as unknown');
      expect(page.times(reason), 1);
    });

    testWidgets('is what a reader without finance sees: neither the figure nor the crossing', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position([
          _uncompared(
            unavailable('not_permitted', 'This figure needs the finance.view permission.'),
            'What this business has done against it needs permission to view finance.',
            'ما حقّقته هذه المنشأة مقابله يتطلب صلاحية عرض المالية.',
          ),
        ]),
        forecast: 403,
      );

      expect(page.says('375,000.000 KWD'), isTrue, reason: 'the law itself is public');
      expect(page.lines, contains('Not compared'));
      expect(page.says('Limit reached'), isFalse);
      expect(find.byKey(const ValueKey('way.gone')), findsNothing);
      expect(find.byKey(const ValueKey('way.open')), findsOneWidget, reason: 'hatched as unknown');
      expect(page.times('finance.view'), 1);
    });
  });

  group('A limit that was passed', () {
    final day = {
      'on': '2026-06-20',
      'is_exact': true,
      'because': null,
      'because_ar': null,
      'figure': money('375200.000'),
      'at_least': false,
      'limit': null,
      'earlier': <dynamic>[],
    };
    final duty = {
      'id': 11,
      'link': '/legal/status/11?entity=1',
      'applicability': 'applicable',
      'due_on': '2026-07-20',
      'no_date': null,
      'is_done': false,
    };

    testWidgets('says on which day, what it came to then and by when to register', (tester) async {
      final page = await open(
        tester,
        _position([
          _limit({'passed': day, 'duty': duty}),
        ]),
      );

      expect(
        page.lines,
        containsAllInOrder([
          'Passed on',
          '20 Jun 2026',
          'What it came to then',
          '375,200.000 KWD',
          'Last day to register',
          '20 Jul 2026',
          'Open the duty to register',
        ]),
      );
    });

    testWidgets('waits on the signal for whoever registers the company, and for nobody else', (
      tester,
    ) async {
      Future<ActKind?> kindFor(List<String> permissions, {String? since}) async {
        await openLegalScreen(
          tester,
          LegalModule.thresholds,
          answers: {
            '/legal/entities/1/thresholds': _position([
              _limit({
                'passed': day,
                'duty': duty,
                if (since != null) 'registered': {'since': since},
              }),
            ]),
            '/legal/entities/1/thresholds/forecast': _quiet,
          },
          permissions: permissions,
        );

        return tester.widget<Act>(find.widgetWithText(Act, 'Open the duty to register')).kind;
      }

      expect(
        await kindFor(['legal.view', 'finance.view', 'tax.manage_registrations']),
        ActKind.main,
      );
      expect(await kindFor(['legal.view', 'finance.view']), ActKind.usual);
      expect(
        await kindFor([
          'legal.view',
          'finance.view',
          'tax.manage_registrations',
        ], since: '2026-07-01'),
        ActKind.usual,
        reason: 'registered already',
      );
    });

    testWidgets('names the passing the time to register counts from', (tester) async {
      const why = 'It was first passed on 20 June 2026 and stayed so until 1 August 2026.';
      final page = await open(
        tester,
        _position([
          _limit({
            'crossed': false,
            'passed': {
              ...day,
              'on': null,
              'figure': null,
              'asks': {
                'on': '2026-06-20',
                'is_exact': true,
                'ended_on': '2026-08-01',
                'en': why,
                'ar': '',
              },
            },
            'duty': duty,
          }),
        ]),
      );

      expect(
        page.lines,
        containsAllInOrder([
          'First passed on',
          '20 Jun 2026',
          why,
          'Last day to register',
          '20 Jul 2026',
        ]),
      );
    });

    testWidgets('names no last day where the day itself is not certain, nor for whoever is '
        'registered', (tester) async {
      final unsure = await open(
        tester,
        _position([
          _limit({
            'passed': {
              ...day,
              'is_exact': false,
              'because': 'Some customers have no country.',
              'at_least': true,
              'earlier': [
                {
                  'from': '2025-02-03',
                  'to': '2025-05-01',
                  'from_is_exact': true,
                  'to_is_exact': false,
                },
              ],
            },
            'duty': {
              ...duty,
              'due_on': null,
              'no_date': {'code': 'x', 'en': 'The limit may have been passed earlier.', 'ar': ''},
            },
          }),
        ]),
      );
      expect(
        unsure.lines,
        containsAllInOrder([
          'Passed on or before',
          'Some customers have no country.',
          'What it came to then, at least',
          'Over it before',
          'Last day to register',
          'The limit may have been passed earlier.',
        ]),
      );
      expect(unsure.says('1 May 2025'), isTrue);
      expect(unsure.says('20 Jul 2026'), isFalse);

      final registered = await open(
        tester,
        _position([
          _limit({
            'passed': day,
            'duty': duty,
            'registered': {'since': '2026-07-01'},
          }),
        ]),
      );
      expect(registered.lines, containsAllInOrder(['Registered since', '1 Jul 2026']));
      expect(registered.says('Last day to register'), isFalse);
    });
  });

  testWidgets('a limit elsewhere says why it is listed, and what is left out or may be missing is '
      'said', (tester) async {
    final there = {'id': 2, 'name': 'United Arab Emirates', 'name_ar': 'الإمارات'};
    final sells = {
      'code': 'its_books_show_customers_there',
      'en': 'Its books show customers there.',
      'ar': 'تُظهر دفاترها عملاء فيه.',
    };
    final page = await open(
      tester,
      _position(
        [
          _limit({'jurisdiction': there, 'known_from': sells}),
        ],
        {
          'left_out': [
            {
              'rule_key': 'a.whole',
              'title': 'A limit on everything sold',
              'jurisdiction': there,
              'known_from': sells,
              'because': {'code': 'y', 'en': 'It does not go by what is sold there.', 'ar': ''},
            },
          ],
          'may_miss': {'code': 'z', 'en': 'A limit may be missing here.', 'ar': ''},
        },
      ),
    );

    expect(
      page.lines,
      contains('Value added tax, United Arab Emirates. Its books show customers there.'),
    );
    expect(page.lines, contains('A limit may be missing here.'));
    expect(
      page.lines.skip(page.lines.indexOf('Limits this business is not held against')),
      containsAllInOrder([
        'A limit on everything sold',
        'United Arab Emirates',
        'It does not go by what is sold there.',
      ]),
    );
  });

  testWidgets('whoever may not see tax registrations is told that it is not said here', (
    tester,
  ) async {
    const kept =
        'Whether the company is registered already is not said here. It needs a permission.';
    final page = await open(
      tester,
      _position(
        [
          _limit({'registered': null}),
        ],
        {
          'registrations_withheld': {'en': kept, 'ar': 'لا يُذكر هنا. يحتاج إلى صلاحية.'},
        },
      ),
    );

    expect(page.lines, contains(kept));
    expect(page.says('Registered since'), isFalse);
  });

  testWidgets('no limit on record says which of the reasons it is', (tester) async {
    final page = await open(
      tester,
      _position(const [], {
        'problem': 'No approved rule states a registration limit.',
        'problem_ar': 'لا قاعدة معتمدة تضع حدّاً للتسجيل.',
      }),
    );

    expect(
      page.lines,
      containsAllInOrder([
        'No registration limit on record',
        'No approved rule states a registration limit.',
      ]),
    );
  });

  group('In Arabic', () {
    testWidgets('every sentence is Arabic, with its figures in place', (tester) async {
      final page = await open(tester, _position(), locale: 'ar');

      for (final said in [
        'المبيعات الخاضعة للضريبة',
        'التسجيل في ضريبة القيمة المضافة',
        'بُلغ الحدّ',
        'إعفاء المنشآت الصغيرة',
      ]) {
        expect(page.says(said), isTrue, reason: said);
      }
      expect(page.driftingFigures(), isEmpty);
      for (final english in ['Estimate', 'Limit', 'turnover', 'At the pace']) {
        expect(page.says(english), isFalse, reason: english);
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
        expect(clippedIn(tester, find.byType(ThresholdsScreen)), isEmpty);
      }
    });
  });

  testWidgets('books in another currency say at which exchange rate they were compared', (
    tester,
  ) async {
    Map<String, dynamic> converted(String en, {Object? rates}) => {
      'conversion': 'authority_named_day',
      'day': '2026-11-20',
      'en': en,
      'ar': 'يُحوَّل المجموع بسعر الجهة.',
      'rates': rates,
    };
    final page = await open(
      tester,
      _position([
        _limit({
          'converted': converted(
            'The total is brought in at the rate the authority publishes for 20 November 2026.',
            rates: [
              {
                'does': 'divides',
                'currency': 'KWD',
                'per': 'AED',
                'units': '100',
                'rate': '8.7',
                'published_on': '2026-11-01',
                'list_id': 7,
                'source_id': 21,
              },
            ],
          ),
        }),
        // Each amount at the rate of its own day has no one rate to show.
        _limit({
          'rule_version_id': 412,
          'title': 'Another registration',
          'share_used': '3.0',
          'position': 'below',
          'headroom': '1.000',
          'converted': converted('Each amount is brought in at the rate of its own day.'),
        }),
      ]),
      forecast: _quiet,
    );

    expect(
      page.says(
        'for 20 November 2026. That rate is 8.7 KWD for 100 AED, published by the authority from',
      ),
      isTrue,
    );
    await page.tap('Another registration');
    expect(page.lines, contains('Each amount is brought in at the rate of its own day.'));
    expect((await open(tester, _position(), forecast: _quiet)).says('That rate is'), isFalse);
  });

  testWidgets('with no legal entity it is a different screen, not limits nobody is measured '
      'against', (tester) async {
    final page = await open(tester, _position(), entities: legalEntities(const []));

    expect(page.lines, contains('No legal entity for these companies'));
    expect(page.lines, isNot(contains('Limit')));
  });

  testWidgets('it asks two questions, once each, with no period and no company selection', (
    tester,
  ) async {
    final page = await open(tester, _position());

    // Each rule states its own window, and which companies count is the server's answer.
    expect(
      [
        for (final request in page.asked)
          if (request.path.contains('thresholds')) (request.path, request.query.length),
      ],
      [('/legal/entities/1/thresholds', 0), ('/legal/entities/1/thresholds/forecast', 0)],
    );
  });
}
