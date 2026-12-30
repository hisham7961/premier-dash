/// The exchange rates the authority of a place publishes, on a handset: read, corrected and decided
/// on. Every place, text and rate is invented.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/jurisdiction_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/published_rates.dart';

import 'layout_fit.dart';
import 'legal_duties.dart' show both;
import 'legal_screen.dart';

const _rates = '/legal/jurisdictions/1/exchange-rates';
const _reads = ['legal.view'];
const _keeps = ['legal.view', 'legal.manage_jurisdictions'];
const _decides = ['legal.view', 'legal.approve_rules'];

Json _list([Json over = const {}]) => {
  'id': 7,
  'state': both('Waiting for a decision', 'بانتظار القرار', 'proposed'),
  'rates': [
    {
      'of_amount': '100',
      'of_currency': 'USD',
      'in_amount': '30.75',
      'in_currency': 'KWD',
      'holds_from': '2026-12-01',
      'holds_to': '2026-12-31',
      'said': {'en': '100 USD = 30.75 KWD in December', 'ar': '100 USD = 30.75 KWD في ديسمبر'},
    },
  ],
  'text': {
    'source_version_id': 31,
    'source_id': 21,
    'name': 'Example customs rates',
    'name_ar': 'أسعار الجمارك التجريبية',
    'version': 'December 2026',
    'is_accepted': true,
    'was_compared': true,
  },
  'source_locator': 'Table 2',
  'recorded_by': 'Example officer',
  'recorded_at': '2026-12-01T08:00:00+00:00',
  'decided_by': null,
  'decided_at': null,
  'decision_note': null,
  'withdrawn_by': null,
  'withdrawn_at': null,
  'withdrawn_because': null,
  'request': null,
  ...over,
};

Json _lists(List<Json> rows, [int pages = 1]) => {
  'data': rows,
  'meta': {'total': rows.length, 'page': 1, 'per_page': 20, 'pages': pages},
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Object rates, {
    List<String> permissions = _reads,
    Map<String, Object> answers = const {},
    String locale = 'en',
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.jurisdictions,
    page: (auth, filters) => JurisdictionScreen(auth: auth, filters: filters, id: 1),
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    answers: {
      // Nobody has searched the web for where the law of this place is published.
      '/legal/jurisdictions/1/source-searches': const {
        'data': <dynamic>[],
        'meta': <String, dynamic>{},
      },
      '/legal/jurisdictions/1': {
        'data': {
          'id': 1,
          'code': 'KW',
          'name': 'Example Land',
          'name_ar': 'بلد المثال',
          'level_name': both('Country', 'دولة', 'country'),
          'lineage': [
            {'id': 1, 'name': 'Example Land', 'name_ar': 'بلد المثال'},
          ],
          'children': const <Json>[],
          'authorities': const <Json>[],
          'is_active': true,
        },
        'meta': const <String, dynamic>{},
      },
      '/legal/jurisdictions/1/coverage': {
        'data': {
          'summary': {'in_force': 0, 'of': 14},
          'support': both('Nothing on record', 'لا شيء مسجَّل', 'none'),
          'topics': const <Json>[],
        },
      },
      '/legal/rules/in-force': {
        'data': {'governing': const <Json>[], 'ambiguous': const <Json>[]},
      },
      '/legal/jurisdictions/1/forms-of-company': {
        'data': {'forms': const <Json>[], 'unsettled': const <Json>[]},
      },
      // What its public bodies publish is a part of the same page.
      '/legal/jurisdictions/1/discoveries': {
        'data': <Object>[],
        'meta': {'total': 0, 'may_ask': false, 'subjects': <Object>[], 'sites': <Object>[]},
      },
      '/legal/jurisdictions/1/rule-research': {
        'data': const <Json>[],
        'meta': {'may_ask': false, 'no_model': null, 'texts': const <Json>[]},
      },
      _rates: rates,
      ...answers,
    },
  );

  testWidgets('the rates are shown as printed, with their text and who decided', (tester) async {
    final page = await open(
      tester,
      _lists([
        _list({
          'state': both('In use', 'مستخدم', 'approved'),
          'decided_by': 'Example reviewer',
          'decided_at': '2026-12-02T08:00:00+00:00',
        }),
      ]),
    );

    // Nothing in them waits, so they lie under their name.
    await page.tap('Exchange rates it publishes');
    for (final said in [
      'Exchange rates it publishes',
      'Example customs rates December 2026',
      '100 USD = 30.75 KWD in December',
      'Found at Table 2',
      'Recorded by Example officer',
      'Approved by Example reviewer',
      'In use',
    ]) {
      expect(page.says(said), isTrue, reason: said);
    }
    // Somebody who reads writes nothing and decides nothing.
    expect(page.says('Record exchange rates'), isFalse);
    expect(page.lines, isNot(contains('Take back')));
  });

  testWidgets('with none on record a reader is shown nothing, and its keeper what that means', (
    tester,
  ) async {
    expect(
      (await open(tester, _lists(const []))).says('Used only where a rule asks for the rate'),
      isFalse,
    );

    final kept = await open(tester, _lists(const []), permissions: _keeps);
    await kept.tap('Exchange rates it publishes');
    expect(kept.says('None is on record.'), isTrue);
    expect(kept.lines, contains('Record exchange rates'));
  });

  testWidgets('a waiting list says what stands before its approval and is corrected as a whole', (
    tester,
  ) async {
    final page = await open(
      tester,
      _lists([
        _list({
          'text': {...(_list()['text'] as Json), 'was_compared': false},
        }),
      ]),
      permissions: _keeps,
      answers: {
        'PUT $_rates/7': {'data': _list()},
      },
    );

    expect(page.says('Nobody has compared the text with its original yet.'), isTrue);
    expect(page.lines, isNot(contains('Approve')));

    await page.tap('Correct');
    await page.enter('Where in that text', 'Table 3');
    await page.tap('Save');

    final sent = page.asked.lastWhere((one) => one.method == 'PUT');
    expect(sent.path, '$_rates/7');
    expect(sent.body, {
      'legal_source_version_id': 31,
      'source_locator': 'Table 3',
      'rates': [
        {
          'of_amount': '100',
          'of_currency': 'USD',
          'in_amount': '30.75',
          'in_currency': 'KWD',
          'holds_from': '2026-12-01',
          'holds_to': '2026-12-31',
        },
      ],
    });
  });

  testWidgets('a list is refused with a reason, and one in use is taken back with a reason', (
    tester,
  ) async {
    final waiting = await open(
      tester,
      _lists([_list()]),
      permissions: _decides,
      answers: {
        'POST $_rates/7/refuse': {'data': _list()},
        'POST $_rates/7/approve': {'data': _list()},
      },
    );
    await waiting.tap('Refuse');
    await waiting.enter('Why', 'It is the table of November.');
    await waiting.tap('Refuse');
    expect(waiting.asked.last.method, 'GET', reason: 'the lists are read again');
    expect(waiting.asked.lastWhere((one) => one.method == 'POST').body, {
      'reason': 'It is the table of November.',
    });

    await waiting.tap('Approve');
    await waiting.tap('Approve');
    expect(waiting.asked.lastWhere((one) => one.method == 'POST').path, '$_rates/7/approve');

    final used = await open(
      tester,
      _lists([
        _list({'state': both('In use', 'مستخدم', 'approved')}),
      ]),
      permissions: _decides,
      answers: {
        'POST $_rates/7/withdraw': {'data': _list()},
      },
    );
    await used.tap('Exchange rates it publishes');
    await used.tap('Take back');
    await used.enter('Why', 'A figure was misread.');
    await used.tap('Exchange rates it publishes');
    await used.tap('Take back');
    expect(used.asked.lastWhere((one) => one.method == 'POST').path, '$_rates/7/withdraw');
  });

  testWidgets('it fits, and no figure drifts in Arabic', (tester) async {
    final page = await open(
      tester,
      _lists([_list()]),
      permissions: [..._keeps, ..._decides],
      locale: 'ar',
      textScale: 1.6,
    );

    expect(page.driftingFigures(), isEmpty);
    expect(clippedIn(tester, find.byType(PublishedRates)), isEmpty);
  });
}
