/// The taxes that are not the sales tax, on a handset — V4 §10.
///
/// Only withholding can be worked out from this platform's records, and the figure nobody has is
/// this screen's whole subject. Every test here asks whether one of four things still holds.
///
/// **No tax vanishes and none of them reads as nought.** A tax absent from a screen is one a reader
/// believes is not owed, and a nought beside it is a figure nobody computed.
///
/// **A refusal is about one thing at a time.** What this platform cannot measure, what no approved
/// rule covers and what this reader may not see are three different sentences.
///
/// **The base says what it leaves out.** Suppliers with no recorded country are counted on the
/// screen, whether or not they can be added up.
///
/// **The estimate is an estimate.** It is badged, and its basis says that a country is not a tax
/// residence.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/other_taxes_screen.dart';

import 'layout_fit.dart';
import 'legal_credits.dart';
import 'legal_screen.dart';

final _notMirrored = unavailable(
  'base_not_mirrored',
  'This platform holds no records of this kind.',
  'لا سجلات من هذا النوع.',
);

final _unclassified = unavailable(
  'data_not_available',
  'Nobody has said which services were supplied online.',
  'لم يحدد أحد الخدمات التي قُدِّمت عبر الإنترنت.',
);

Map<String, dynamic> _withheld(String permission) => unavailable(
  'not_permitted',
  'This figure needs the $permission permission.',
  'يتطلب هذا الرقم صلاحية $permission.',
);

Map<String, dynamic> _rule(String key, String title, String titleAr, String rate) => {
  'key': key,
  'rule_version_id': 4711,
  'title': title,
  'title_ar': titleAr,
  'pack_version': '2026.01',
  'rate': rate,
  'from': '2026-10-01',
  'to': '2026-12-31',
  'applies': 'yes',
};

final _services = _rule('withholding.services', 'Services from abroad', 'خدمات من الخارج', '10');
final _social = _rule('payroll.social', 'Social security', 'التأمينات الاجتماعية', '5');

Map<String, dynamic> _tax([Map<String, dynamic> over = const {}]) => {
  'base': _notMirrored,
  'estimated': _notMirrored,
  'credits': {'counted': <dynamic>[], 'review_required': <dynamic>[], 'excluded': <dynamic>[]},
  'rules_in_force': <dynamic>[],
  'rules_ambiguous': <dynamic>[],
  'rate_changed_on': <String>[],
  'excluded_for_unknown_residence': null,
  ...over,
};

Map<String, dynamic> _withholding([Map<String, dynamic> over = const {}]) => _tax({
  'base': estimate(
    '1000.000',
    basis: 'Country is a proxy for tax residence, not the legal test.',
    basisAr: 'الدولة مؤشِّر على الإقامة الضريبية لا الاختبار القانوني.',
  ),
  'estimated': estimate(
    '100.000',
    basis: 'The approved rate applied to that base.',
    basisAr: 'النسبة المعتمدة مطبَّقة على ذلك الوعاء.',
  ),
  'rules_in_force': [_services],
  ...over,
});

/// `taxes` replaces rows by name; a null is a tax the server forgot.
Map<String, dynamic> _position([Map<String, Map<String, dynamic>?> taxes = const {}]) => {
  'data': {
    'currency': 'KWD',
    'taxes': {
      'withholding': _withholding(),
      'payroll': _tax({
        'rules_in_force': [_social],
      }),
      'customs': _tax(),
      'corporate_income': _tax(),
      'digital_services': _tax({'base': _unclassified}),
      ...taxes,
    },
    'sales_tax_is_elsewhere': {
      'note': 'The sales tax has its own position.',
      'note_ar': 'لضريبة المبيعات موقفها الخاص.',
    },
  },
  'meta': {
    'estimate_note': 'It is this platform’s arithmetic over approved rules, not a return.',
    'unmeasured_note': 'No sync has failed: these records are not kept here.',
    'withholding_note': 'A supplier abroad may still be resident here.',
  },
};

Map<String, dynamic> _leftOut(int documents, Map<String, dynamic> amount) => {
  'documents': documents,
  'amount': amount,
  'reason': 'Their country is not recorded, so nothing says whether they are resident.',
  'reason_ar': 'دولتهم غير مسجَّلة، فلا يُعرف إن كانوا مقيمين.',
};

Future<void> _howWorkedOut(WidgetTester tester, String words) async {
  await tester.ensureVisible(find.text(words));
  await tester.tap(find.text(words));
  await tester.pumpAndSettle();
}

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, dynamic> position, {
    String locale = 'en',
    Map<String, dynamic>? entities,
    double textScale = 1,
    Brightness brightness = Brightness.light,
  }) => openLegalScreen(
    tester,
    LegalModule.otherTaxes,
    permissions: const ['legal.view', 'tax.view_exposure'],
    answers: {'/legal/entities/1/other-taxes': position},
    // A test states the period it means and does not depend on the day it runs.
    page: (auth, filters) =>
        OtherTaxesScreen(auth: auth, filters: filters, now: DateTime.utc(2026, 11, 14)),
    locale: locale,
    entities: entities,
    textScale: textScale,
    brightness: brightness,
  );

  /// A whole figure and not a substring: `1,000.000 KWD` ends in `0.000 KWD`.
  final nought = RegExp(r'(^|[^\d.,])0(\.0+)?\s*KWD');

  group('Every tax is on the screen', () {
    testWidgets('including the ones this platform cannot measure, each with its own reason', (
      tester,
    ) async {
      final page = await open(tester, _position());

      for (final (tax, why) in [
        ('Payroll tax', 'Charged on wages.'),
        ('Customs duty', 'Charged on the customs value of imports.'),
        ('Corporate income tax', 'Charged on taxable profit'),
        ('Digital services tax', 'Nobody has said which services were supplied online.'),
      ]) {
        final at = page.lines.indexOf(tax);
        expect(at, isNot(-1), reason: tax);
        expect(page.lines[at + 1], startsWith(why));
      }
    });

    testWidgets('and not one of them reads as nought', (tester) async {
      final page = await open(tester, _position());

      expect(page.lines.where(nought.hasMatch), isEmpty);
    });

    testWidgets('a tax the payload omits says so rather than vanishing', (tester) async {
      final page = await open(tester, _position({'customs': null}));

      expect(page.lines, contains('Customs duty'));
      expect(page.says('The server sent nothing about this tax'), isTrue);
    });
  });

  testWidgets('a rule with nothing to be applied to is not the same silence as no rule at all', (
    tester,
  ) async {
    final page = await open(tester, _position());

    // Payroll has a rate and nothing to apply it to: the rate stands at the end of its row, and the law opens under it.
    expect(page.lines, containsAllInOrder(['Payroll tax', '5%']));
    expect(page.lines, isNot(contains('Social security')));
    await tester.ensureVisible(find.text('Payroll tax'));
    await tester.tap(find.text('Payroll tax'));
    await tester.pumpAndSettle();
    expect(page.lines, containsAllInOrder(['Payroll tax', '5%', 'Social security']));
    expect(
      page.says('for: Customs duty, Corporate income tax and Digital services tax.'),
      isTrue,
      reason: 'and for these there is no rate either',
    );
  });

  testWidgets('a tax each country works out by itself keeps their figures apart', (tester) async {
    Map<String, dynamic> of(String name, String base, String tax) => {
      'jurisdiction': {'id': name.length, 'name': name, 'name_ar': name},
      'base': estimate(base),
      'estimated': estimate(tax),
      'after_credits': null,
    };
    final several = unavailable('mixed_currency', 'Each country works out its own.');
    final page = await open(
      tester,
      _position({
        'corporate_income': _tax({
          'base': several,
          'estimated': several,
          'places': [of('Kuwait', '8000.000', '1200.000'), of('Oman', '3000.000', '450.000')],
        }),
      }),
    );

    expect(
      page.lines,
      containsAllInOrder(['Kuwait', '1,200.000 KWD', 'Charged on', '8,000.000 KWD']),
    );
    expect(page.lines, containsAllInOrder(['Oman', '450.000 KWD', 'Charged on', '3,000.000 KWD']));
    expect(page.says('1,650.000'), isFalse, reason: 'nobody owes the two together');
  });

  testWidgets('what waits for a word from this reader stands on the signal once, with its act', (
    tester,
  ) async {
    final page = await open(
      tester,
      _position({
        'digital_services': _tax({
          'base': _unclassified,
          'waiting_for': [
            {
              'key': 'unclassified_services',
              'text': '17 documents sell a service nobody has classified.',
              'text_ar': '17 مستنداً تبيع خدمة لم يصنّفها أحد.',
            },
          ],
        }),
      }),
    );

    expect(page.times('17 documents sell a service nobody has classified.'), 1);
    expect(page.lines.where((line) => line == 'Digital services tax'), hasLength(1));
    expect(
      page.lines.indexOf('Say what these services are'),
      lessThan(page.lines.indexOf('Taxes with no figure here')),
    );
    expect(tester.widget<Act>(find.byType(Act).first).onPressed, isNotNull);
    expect(find.text('Withholding by document'), findsOneWidget);
  });

  group('The lead figure', () {
    testWidgets('is the withholding estimate, in full, beside what it was charged on', (
      tester,
    ) async {
      final page = await open(tester, _position());

      final lead = page.lines.indexOf('Withholding tax');
      expect(page.lines.sublist(lead, lead + 3), ['Withholding tax', '100.000 KWD', 'Estimate']);
      expect(page.lines, containsAllInOrder(['Charged on', '1,000.000 KWD', 'Estimate']));
      // The sentences that stop the estimate being read as a determination, with how the figures are worked out.
      await _howWorkedOut(tester, 'How these figures are worked out');
      expect(page.times('The approved rate applied to that base.'), 1);
      expect(page.times('proxy for tax residence'), 1);
    });

    testWidgets('keeps its place when nothing can be estimated, and says why once', (tester) async {
      final none = unavailable('data_not_available', 'This legal entity records no country.');
      final page = await open(
        tester,
        _position({
          'withholding': _tax({'base': none, 'estimated': none}),
        }),
      );

      final lead = page.lines.indexOf('Withholding tax');
      expect(page.lines[lead + 1], 'Not available');
      expect(page.times('This legal entity records no country.'), 1);
      expect(page.says('No approved rule states a rate for this tax over this period.'), isTrue);
    });

    testWidgets('shows what the credits on the register do to it, and only where one is held', (
      tester,
    ) async {
      expect((await open(tester, _position())).says('Tax credits'), isFalse);

      final page = await open(
        tester,
        _position({
          'withholding': _withholding({
            'credits': {
              'counted': [
                {'id': 1},
              ],
              'credits_applied': estimate('30.000'),
              'liability_after_credits': estimate('70.000'),
              'credit_unused': estimate('0.000'),
            },
          }),
        }),
      );

      expect(page.lines, containsAllInOrder(['Credits applied', '30.000 KWD']));
      expect(page.lines, containsAllInOrder(['After credits', '70.000 KWD']));
    });

    testWidgets('draws the credits of another tax under that tax’s own name', (tester) async {
      final page = await open(
        tester,
        _position({
          'corporate_income': _tax({
            'base': money('12000.000'),
            'estimated': estimate('1200.000'),
            'credits': creditsOfATax(),
          }),
        }),
      );

      expect(page.says('Tax credits, Corporate income tax'), isTrue);
      expect(page.lines, isNot(contains('Tax credits')), reason: 'the tax that leads has none');
      expect(page.says('Tax paid in Exampleland'), isTrue);
      expect(page.says('Limit for Exampleland'), isTrue);
      expect(page.says('300.000 KWD'), isTrue);
    });
  });

  group('Suppliers left out for an unrecorded country', () {
    testWidgets('are counted on the screen, with their amount and its currency', (tester) async {
      final page = await open(
        tester,
        _position({
          'withholding': _withholding({
            'excluded_for_unknown_residence': _leftOut(3, money('400.000')),
          }),
        }),
      );

      expect(page.lines, containsAllInOrder(['3 supplier documents are left out.', '400.000 KWD']));
      expect(page.says('nothing says whether they are resident'), isTrue);
    });

    testWidgets('keep their count when their amount could not be added up', (tester) async {
      final page = await open(
        tester,
        _position({
          'withholding': _withholding({
            'excluded_for_unknown_residence': _leftOut(
              2,
              unavailable('missing_exchange_rate', 'Missing USD exchange rates.'),
            ),
          }),
        }),
      );

      expect(
        page.lines,
        containsAllInOrder(['2 supplier documents are left out.', 'Not available']),
      );
      expect(page.times('Missing USD exchange rates.'), 1);
      expect(page.lines.where(nought.hasMatch), isEmpty);
    });

    testWidgets('are absent entirely when the server sent none', (tester) async {
      final page = await open(tester, _position());

      // No exclusion is not an exclusion of nought.
      expect(page.says('left out'), isFalse);
    });
  });

  testWidgets('a reader without the figure permissions is told which, and nothing reads as '
      'unmeasurable', (tester) async {
    final page = await open(
      tester,
      _position({
        'withholding': _withholding({
          'base': _withheld('finance.view_tax'),
          'estimated': _withheld('legal.view_financial_exposure'),
          'excluded_for_unknown_residence': _leftOut(1, _withheld('finance.view_tax')),
        }),
      }),
    );

    expect(page.says('1,000.000'), isFalse);
    // Both grants, because the two halves cost different ones; and each once.
    expect(page.times('finance.view_tax'), 1);
    expect(page.times('legal.view_financial_exposure'), 1);

    // Withholding leads although it is refused: it is not one of the taxes nobody can measure.
    final rest = page.lines.skip(page.lines.indexOf('Taxes with no figure here'));
    expect(rest, isNot(contains('Withholding tax')));
  });

  group('In Arabic', () {
    testWidgets('every sentence is Arabic, with its figures in place, in the dark too', (
      tester,
    ) async {
      final page = await open(
        tester,
        _position({
          'withholding': _withholding({
            'excluded_for_unknown_residence': _leftOut(3, money('400.000')),
          }),
        }),
        locale: 'ar',
        brightness: Brightness.dark,
      );

      await _howWorkedOut(tester, 'كيف تُحسب هذه الأرقام');
      await tester.ensureVisible(find.text('ضريبة الرواتب'));
      await tester.tap(find.text('ضريبة الرواتب'));
      await tester.pumpAndSettle();

      for (final said in [
        'ضريبة الاستقطاع',
        'الدولة مؤشِّر على الإقامة الضريبية',
        'استُبعدت 3 مستندات موردين.',
        'تُحتسب على الأجور',
        'التأمينات الاجتماعية',
        'لضريبة المبيعات موقفها الخاص.',
      ]) {
        expect(page.says(said), isTrue, reason: said);
      }

      expect(page.driftingFigures(), isEmpty);
      for (final english in ['Not available', 'Estimate', 'Charged', 'left out', 'proxy']) {
        expect(page.says(english), isFalse, reason: english);
      }
    });

    for (final locale in ['en', 'ar']) {
      testWidgets('nothing is cut at one and a half times the text size, $locale', (tester) async {
        await open(
          tester,
          _position({
            'withholding': _withholding({
              'excluded_for_unknown_residence': _leftOut(3, money('400.000')),
            }),
          }),
          textScale: 1.5,
          locale: locale,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(OtherTaxesScreen)), isEmpty);
      });
    }
  });

  testWidgets('it asks for one stated period and sends no company selection', (tester) async {
    final page = await open(tester, _position());

    // The server requires both dates and defaults neither, and which companies count is its answer.
    expect(page.asked.last.query, {'from': '2026-10-01', 'to': '2026-12-31'});
  });

  testWidgets(
    'with no legal entity it is a different screen, not taxes nobody is measured against',
    (tester) async {
      final page = await open(tester, _position(), entities: legalEntities(const []));

      expect(page.lines, contains('No legal entity for these companies'));
      expect(page.lines, isNot(contains('Withholding tax')));
    },
  );
}
