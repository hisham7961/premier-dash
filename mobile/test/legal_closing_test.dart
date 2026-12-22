/// Closing the books of a period on a handset.
///
/// What has to hold: the filing that waits on open books comes first, a check nobody could make is
/// never among the clean ones, balances are said to be the ledger's own, a signature covers what was
/// on the screen and nothing later, and nobody is offered an act the server would refuse.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart' show ChosenFile;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'layout_fit.dart';
import 'legal_closing.dart';
import 'legal_papers.dart' show Reading, fileHere, handsOver;
import 'legal_screen.dart';

const _worksOnThem = ['legal.view', 'legal.manage_obligations'];

Future<LegalScreen> _list(
  WidgetTester tester, {
  Object? answer,
  Map<String, Object> more = const {},
  List<String> permissions = _worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.closing,
  answers: {
    closingPath: answer ?? closingList([september, november, october]),
    ...more,
  },
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// Opens November by pressing its row, and the part of it named [part].
Future<LegalScreen> _period(
  WidgetTester tester,
  Object answer, {
  String? part,
  Map<String, Object> more = const {},
  List<String> permissions = _worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) async {
  final arabic = locale == 'ar';
  final page = await _list(
    tester,
    more: {'$closingPath/11': answer, ...closingFigures(11), ...more},
    permissions: permissions,
    locale: locale,
    textScale: textScale,
  );
  await page.tap(arabic ? 'نوفمبر 2026' : 'November 2026');
  if (part != null) {
    await page.tap(arabic ? 'قائمة الإقفال' : 'Checklist');
    await page.tap(part);
  }

  return page;
}

void main() {
  group('the periods', () {
    testWidgets('lead with the filing whose books are still open', (tester) async {
      final page = await _list(tester);

      expect(page.reads(['Next filing', '30 Jan 2099']), isTrue, reason: '${page.lines}');
      expect(page.says('October 2026 and November 2026'), isTrue);
      expect(page.says('3 steps'), isTrue);
      expect(page.says('Every step is done'), isTrue);
      // What is signed is under what is not, with who signed it.
      expect(
        page.lines.lastIndexOf('September 2026') > page.lines.indexOf('Approved'),
        isTrue,
        reason: '${page.lines}',
      );
      expect(page.says('Example owner'), isTrue);
      expect(page.says('A finished checklist is not a filing.'), isTrue);
    });

    testWidgets('say so when every one is approved, and when there is none', (tester) async {
      final signed = await _list(tester, answer: closingList([september]));
      expect(
        signed.says('Every period opened here is approved'),
        isTrue,
        reason: '${signed.lines}',
      );

      final none = await _list(tester, answer: closingList([]));
      expect(none.says('30 Jan 2099'), isFalse);
      expect(none.says('Open a period'), isTrue);
    });

    testWidgets('are opened by whoever may, in the one set of books there is', (tester) async {
      final page = await _list(
        tester,
        more: {
          '/legal/closing/catalogue': closingCatalogue,
          'POST $closingPath': (Asked _) => (201, {'data': november}),
          '$closingPath/11': wholePeriod(november),
        },
      );
      await page.tap('Open a period');
      await page.tap('Open the period');

      expect((page.last(closingPath).body! as Map)['scope'], 'month');
      expect(page.asked.last.path, '$closingPath/11', reason: 'the period it made is what opens');

      final reader = await _list(tester, permissions: const ['legal.view']);
      expect(reader.says('Open a period'), isFalse);
    });
  });

  group('one period', () {
    testWidgets('says where it stands, why, and which filing waits on it', (tester) async {
      final page = await _period(tester, wholePeriod(november));

      expect(page.says('Not ready for review'), isTrue);
      expect(page.says('2 things are holding it.'), isTrue);
      expect(page.reads(['Example tax return']), isTrue);
      expect(page.says('Nobody is named'), isTrue);
      expect(page.says('A finished checklist is not a filing.'), isTrue);
      // The books are nobody's step, so they stand apart from the steps.
      expect(page.reads(['In the books']), isTrue);
      expect(page.says('The books were never read.'), isTrue);
      expect(page.says('A step is open.'), isFalse, reason: 'its own row says that');
      expect(page.says('Ask for a review'), isFalse);
    });

    testWidgets('a step is marked as done with what shows it', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        more: {
          'PUT $closingPath/11/checklist/stock': {'data': <String, Object>{}},
        },
      );
      expect(page.says('1 of 2 done'), isTrue);
      expect(page.says('Done by Example accountant, 12 Dec 2026'), isTrue, reason: '${page.lines}');

      await page.tap('Stock is counted');
      await page.enter('Where the evidence is', 'Folder 14');
      await page.tap('Mark as done');

      expect(page.last('$closingPath/11/checklist/stock').body, {
        'evidence_reference': 'Folder 14',
      });
      expect(page.asked.last.path, '$closingPath/11', reason: 'the period is read again');
    });

    testWidgets('a step the server does not offer is not a button', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november, may: {'work': false, 'steps': <String>[]}),
        permissions: const ['legal.view'],
      );
      await page.tap('Stock is counted');

      expect(page.says('Mark as done'), isFalse);
      expect(page.says('Ask for something'), isFalse);
      expect(page.says('Record the answer'), isFalse);
    });

    testWidgets('what is asked for holds the close unless it can do without it', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        more: {
          'POST $closingPath/11/missing-data': (201, {'data': <String, Object>{}}),
          'POST /legal/closing/missing-data/41': {'data': <String, Object>{}},
        },
      );
      expect(page.says('Holds the close'), isTrue);
      expect(page.says('Late: it was needed by 1 Dec 2026'), isTrue, reason: '${page.lines}');

      await page.tap('Record the answer');
      await page.enter('The answer', 'It was paid in October.');
      await page.tap('Record the answer');
      expect(page.last('/legal/closing/missing-data/41').body, {
        'status': 'answered',
        'answer': 'It was paid in October.',
      });

      await page.tap('Ask for something');
      final fields = find.byType(TextField);
      await tester.enterText(fields.at(0), 'The stock count');
      await tester.enterText(fields.at(1), 'جرد المخزون');
      await tester.enterText(fields.at(2), 'The cost of sales');
      await tester.enterText(fields.at(3), 'تكلفة المبيعات');
      await page.tap('Add to the list');

      final sent = page.last('$closingPath/11/missing-data').body! as Map;
      expect(sent['blocking'], isTrue);
      expect(sent['subject_ar'], 'جرد المخزون');
      expect(sent.containsKey('requested_from'), isFalse, reason: 'nobody said who has it');
    });

    testWidgets('one that is not there says so', (tester) async {
      final page = await _period(tester, 404);

      expect(page.says('This closing period is not here'), isTrue, reason: '${page.lines}');
    });
  });

  group('its figures', () {
    testWidgets('a check nobody could make is not among the clean ones', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          reconciliation: {
            'not_checked': [
              {
                'key': 'rates',
                'label': 'Exchange rates',
                'label_ar': 'أسعار الصرف',
                'reason': 'No rate is recorded.',
                'reason_ar': 'لا سعر مسجَّلاً.',
                'nothing_to_check': false,
              },
            ],
          },
        ),
        part: 'Figures',
      );

      expect(page.reads(['Exchange rates', 'Not checked', 'No rate is recorded.']), isTrue);
      expect(page.reads(['The other checks', 'Nothing found', '1 check']), isTrue);
      expect(page.reads(['Invoices without tax', '2 found', 'Together 1,250.500 KWD']), isTrue);
    });

    testWidgets('a balance is the ledger and a missing one says why', (tester) async {
      final page = await _period(tester, wholePeriod(november), part: 'Figures');

      expect(page.says('No bank statement was compared with them.'), isTrue);
      expect(page.reads(['Balance in the books', '1,300.000']), isTrue, reason: '${page.lines}');
      expect(page.says('Matching is not read.'), isTrue);
      expect(page.says('No approved rule governs it.'), isTrue);
      expect(page.says('Difference'), isFalse, reason: 'there is nothing to compare with');
      expect(page.says('Open every line'), isFalse, reason: 'it needs the right to read reports');
    });

    testWidgets('a figure this reader may not see is said to be withheld, once', (tester) async {
      final shut = {
        'state': 'unavailable',
        'value': null,
        'reason': 'not_permitted',
        'detail': 'Your role does not open tax figures.',
        'detail_ar': 'دورك لا يفتح أرقام الضريبة.',
      };
      final page = await _period(
        tester,
        wholePeriod(november),
        part: 'Figures',
        more: {
          '$closingPath/11/tax': {
            'data': {
              'legal_entity': null,
              'recorded': {
                for (final key in ['charged', 'collected', 'recoverable', 'paid', 'outstanding'])
                  key: shut,
              },
              'modelled': {'output_tax': shut},
              'difference': {'output_tax': shut},
            },
          },
        },
      );

      expect(page.times('Your role does not open tax figures.'), 1, reason: '${page.lines}');
      expect(page.says('Charged to customers'), isFalse);
      expect(page.says('Open the tax position'), isFalse);
    });

    testWidgets('a finding is answered for as it was read', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        part: 'Figures',
        more: {
          'PUT $closingPath/11/findings/invoice_without_tax/explanation': {
            'data': <String, Object>{},
          },
        },
      );
      await page.tap('Invoices without tax');
      expect(page.reads(['EX/2026/001', '1,000.500']), isTrue, reason: '${page.lines}');
      expect(page.says('No line carries tax.'), isTrue);

      await page.tap('Explain it');
      await page.enter('Explanation', 'Both are exempt sales.');
      await page.tap('Explain it');

      expect(page.last('$closingPath/11/findings/invoice_without_tax/explanation').body, {
        'finding_digest': 'd1',
        'explanation': 'Both are exempt sales.',
      });
      expect(page.asked.last.path, '$closingPath/11');
    });
  });

  testWidgets('a document is attached to the step it shows', (tester) async {
    final file = fileHere('count.pdf');
    final offered = handsOver(
      ChosenFile(path: file.path, name: 'count.pdf', bytes: file.lengthSync()),
    );
    final page = await _period(
      tester,
      wholePeriod(november),
      part: 'Documents',
      more: {
        '/legal/closing/catalogue': closingCatalogue,
        '$closingPath/11/documents': {
          'data': [
            {
              'id': 5,
              'name': 'statement.pdf',
              'withheld': false,
              'item_key': 'bank',
              'bytes': 2048,
              'attached_by': 'Example accountant',
              'attached_at': '2026-12-12T06:00:00Z',
            },
            {'id': 6, 'name': null, 'withheld': true, 'item_key': 'stock'},
            {
              'id': 7,
              'name': 'count.xlsx',
              'withheld': false,
              'set_aside': true,
              'item_key': 'stock',
              'bytes': 2048,
              'attached_by': 'Example accountant',
              'attached_at': '2026-12-12T06:00:00Z',
            },
          ],
        },
        'POST $closingPath/11/documents': (201, {'data': <String, Object>{}}),
      },
    );
    expect(page.reads(['statement.pdf', 'The bank agrees']), isTrue, reason: '${page.lines}');
    expect(page.says('Withheld from your role'), isTrue);
    expect(page.says('A malware scan set it aside'), isTrue, reason: '${page.lines}');
    expect(page.times('Download'), 1, reason: 'one that was set aside is not handed over');
    expect(page.times('Remove'), 2, reason: 'a withheld one is not theirs to remove');

    await page.tap('Attach a document');
    await page.tap('Choose from files');
    expect(offered.offered, ['pdf', 'xlsx', 'jpg']);
    await page.tap('The period as a whole');
    await page.tap('Stock is counted');
    await page.send('Attach a document');

    expect(page.last('$closingPath/11/documents').method, 'GET', reason: 'the list is read again');
    expect(page.asked.lastWhere((one) => one.method == 'POST').body, {
      'item_key': 'stock',
      'file': 'count.pdf',
    });
  });

  group('signing', () {
    const asked = {
      'id': 90,
      'stage': 'approval',
      'digest': 'abc',
      'requested_by': 'Example accountant',
      'requested_at': '2026-12-14T06:00:00Z',
      'overtaken': false,
      'may_decide': true,
    };

    testWidgets('covers what is on the screen', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november, readiness: {'state': 'review_recorded'}, waiting: asked),
        more: {
          'POST $closingPath/11/approval/decision': {'data': <String, Object>{}},
        },
      );
      expect(page.says('Example accountant asked for the final approval on 14 Dec 2026.'), isTrue);

      await page.tap('Approve the period');
      await page.enter('You sign as', 'Managing partner');
      await page.tap('Approve the period');

      expect(page.last('$closingPath/11/approval/decision').body, {
        'decision': 'approve',
        'seen_digest': 'abc',
        'qualification': 'Managing partner',
      });
    });

    testWidgets('names what a later change undid, a review or the approval after it', (
      tester,
    ) async {
      final approval = {
        ...signedOff,
        'operation': 'legal.closing_period.approve',
        'decided_by': 'Example owner',
      };
      final review = {...signedOff, 'operation': 'legal.closing_period.review'};
      Future<LegalScreen> fallen(List<Object> chain) => _period(
        tester,
        wholePeriod(
          november,
          readiness: {'state': 'approval_invalidated'},
          approval: {'invalidated': true, 'chain': chain},
        ),
      );

      var page = await fallen([review]);
      expect(page.says('The review no longer stands'), isTrue, reason: '${page.lines}');
      expect(page.says('${review['decided_by']} reviewed it on'), isTrue);
      expect(page.says('approval no longer stands'), isFalse, reason: 'nobody had approved it');

      page = await fallen([approval, review]);
      expect(page.says('The approval no longer stands'), isTrue);
      expect(page.says('Example owner approved it on'), isTrue);
    });

    testWidgets('is not offered over figures that have moved since', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {'state': 'review_recorded'},
          waiting: {...asked, 'overtaken': true},
        ),
      );

      expect(page.says('Approve the period'), isFalse);
      expect(page.says('Send it back'), isTrue);
    });

    testWidgets('is waited for by whoever may not give it', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {'state': 'review_recorded'},
          waiting: {...asked, 'may_decide': false},
        ),
      );

      expect(page.says('Approve the period'), isFalse);
      expect(page.says('Send it back'), isFalse);
      expect(page.says('asked for the final approval'), isTrue);
    });

    testWidgets('shows what was signed, and says which package cannot be made', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          approval: {
            'standing': signedOff,
            'chain': [signedOff],
            'reviewer': {
              'id': 3,
              'name': 'Example reviewer',
              'assigned_by': 'Example accountant',
              'assigned_at': '2026-12-12T06:00:00Z',
            },
          },
        ),
        part: 'Signing',
        more: {
          '$closingPath/11/packages': {
            'data': {
              'may_be_made': [
                {
                  'kind': 'audit_package',
                  'label': 'Audit package',
                  'label_ar': 'ملف التدقيق',
                  'problems': ['books_never_read'],
                  'details': [
                    {'en': 'The books were never read.', 'ar': 'لم تُقرأ الدفاتر.'},
                  ],
                },
                {
                  'kind': 'annual_report',
                  'label': 'Annual report',
                  'label_ar': 'التقرير السنوي',
                  'problems': ['not_a_year'],
                  'details': [
                    {'en': 'It is not a year.', 'ar': 'ليست سنة.'},
                  ],
                },
              ],
              'packages': <Object>[],
            },
          },
        },
      );

      expect(page.says('Signed as Finance manager'), isTrue, reason: '${page.lines}');
      expect(page.says('Covers the period as it stands now'), isTrue);
      expect(page.says('Checked against the ledger.'), isTrue);
      expect(page.says('Audit package: The books were never read.'), isTrue);
      expect(page.says('It is not a year.'), isFalse);
      expect(page.says('Make the audit package'), isFalse);
    });
  });

  testWidgets('an address opens the part it names', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.closing,
      answers: {'$closingPath/11': wholePeriod(november), ...closingFigures(11)},
      page: (auth, filters) =>
          legalRecord(Uri.parse('/legal/closing/11?view=figures'), auth, filters)!,
    );

    expect(page.says('Checks on the books'), isTrue);
  });

  for (final part in ['قائمة الإقفال', 'الأرقام']) {
    testWidgets('is whole in Arabic: $part', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        part: part == 'الأرقام' ? part : null,
        locale: 'ar',
      );

      expect(page.driftingFigures(), isEmpty);
      expect(
        page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)),
        // Names, which are names in either language.
        everyElement(anyOf(contains('First Trading'), contains('Example '), contains('Folder 12'))),
      );
      expect(page.says('ليست إقراراً'), isTrue);
    });
  }

  testWidgets('nothing is cut short for somebody who reads in large type', (tester) async {
    for (final locale in ['en', 'ar']) {
      for (final part in [null, locale == 'ar' ? 'الأرقام' : 'Figures']) {
        final page = await _period(
          tester,
          wholePeriod(november),
          part: part,
          locale: locale,
          textScale: 1.5,
        );
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: '$locale $part');
        expect(page.driftingFigures(), isEmpty);
      }
    }
  });
}
