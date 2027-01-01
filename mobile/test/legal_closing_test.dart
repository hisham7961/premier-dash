/// Closing the books of a period on a handset.
///
/// What has to hold: the filing that waits on open books comes first, a check nobody could make is
/// never among the clean ones, balances are said to be the ledger's own, a signature covers what was
/// on the screen and nothing later, and nobody is offered an act the server would refuse.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart' show ChosenFile;
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/ui/kit/kit.dart' show CheckSkyline;
import 'package:premier_dashboard/ui/screens/legal/closing_people_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/closing_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'layout_fit.dart';
import 'legal_closing.dart';
import 'legal_papers.dart' show Reading, fileHere, handsOver;
import 'legal_screen.dart';

const _worksOnThem = ['legal.view', 'legal.prepare_closing'];
const _books = [Company(id: 1, name: 'First Trading', displayName: 'First Trading')];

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
  page: (auth, filters) => ClosingScreen(auth: auth, filters: filters..setAvailable(_books)),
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

/// Says in the open form what is missing and what it is for, in both languages.
Future<void> _sayWhat(WidgetTester tester) async {
  final fields = find.byType(TextField);
  await tester.enterText(fields.at(0), 'The stock count');
  await tester.enterText(fields.at(1), 'جرد المخزون');
  await tester.enterText(fields.at(2), 'The cost of sales');
  await tester.enterText(fields.at(3), 'تكلفة المبيعات');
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

    testWidgets(
      'the first to be worked on says what is filed from it where the lead names another',
      (tester) async {
        // The next filing rests on the books of a company this reader does not prepare.
        final other = {
          ...taxReturn,
          'due_on': '2099-03-31',
          'obligation_id': 8,
          'title': 'Accounts',
        };
        Map<String, dynamic> ours(Object? filing) =>
            closingPeriod(12, 'December 2026', 'ديسمبر 2026', {'next_filing': filing});
        final theirs = {...october, 'company_id': 2, 'company': 'Second Trading'};

        final page = await _list(tester, answer: closingList([ours(other), theirs]));
        expect(page.reads(['Next filing', '30 Jan 2099']), isTrue, reason: '${page.lines}');
        expect(page.says('Accounts: 31 Mar 2099'), isTrue, reason: '${page.lines}');

        final none = await _list(tester, answer: closingList([ours(null), theirs]));
        expect(none.says('Next filing: none on record'), isTrue, reason: '${none.lines}');

        // The one the lead names is not said twice.
        final same = await _list(tester, answer: closingList([october]));
        expect(same.says('Example tax return: 30 Jan 2099'), isFalse, reason: '${same.lines}');
      },
    );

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

      final sent = page.last(closingPath).body! as Map;
      expect((sent['scope'], sent['company_id']), ('month', 1));
      expect(page.asked.last.path, '$closingPath/11', reason: 'the period it made is what opens');

      // The server says for whose books: a permission for one company is no permission of the person,
      // and it opens nothing where the reader is looking at another.
      for (final books in [
        <int>[],
        [3],
      ]) {
        final reader = await _list(
          tester,
          answer: closingList([november], {'may_open_for': books}),
          permissions: const ['legal.view'],
        );
        expect(reader.says('Open a period'), isFalse, reason: '$books');
      }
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

    testWidgets('a step is taken back by its name, and says what falls with it', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        more: {
          'DELETE $closingPath/11/checklist/bank': {'data': <String, Object>{}},
        },
      );
      await page.tap('Done');
      int named() => page.lines.where((line) => line.contains('The bank agrees')).length;
      final before = named();

      await page.tap('The bank agrees');
      expect(page.says('Take this step back'), isTrue);
      expect(named(), greaterThan(before), reason: 'the sheet names the step it was opened from');
      expect(page.says('A review or an approval already given no longer stands.'), isTrue);
      await page.tap('Undo');

      expect(page.last('$closingPath/11/checklist/bank').method, 'DELETE');
      expect(page.asked.last.path, '$closingPath/11', reason: 'the period is read again');
    });

    testWidgets('a step the books speak against leads to them and is not ticked', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {
            'checklist': {
              'items': [
                {...countStock, 'held_by': openInTheBooks},
              ],
              'retired': <Object>[],
            },
          },
        ),
      );
      expect(page.says('Still open in the books. The bank statement agrees'), isTrue);

      await page.tap('Stock is counted');
      expect(page.says('Mark as done'), isFalse, reason: 'it cannot be ticked');

      await page.tap('See the checks');
      expect(page.says('Checks on the books'), isTrue, reason: '${page.lines}');
    });

    testWidgets('a step the server does not offer is not a button', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          may: {'work': false, 'steps': <String>[]},
          readiness: {
            'missing_data': [
              {...question, 'may_answer': false, 'may_withdraw': false},
            ],
          },
        ),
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
          '$closingPath/11/missing-data/people': {'data': <Object>[]},
          'POST $closingPath/11/missing-data': (201, {'data': <String, Object>{}}),
          'POST /legal/closing/missing-data/41': {'data': <String, Object>{}},
        },
      );
      expect(page.says('Holds the close'), isTrue);
      expect(page.reads(['1 Dec 2026', 'Late']), isTrue, reason: '${page.lines}');

      await page.tap('Record the answer');
      await page.enter('The answer', 'It was paid in October.');
      await page.tap('Record the answer');
      expect(page.last('/legal/closing/missing-data/41').body, {
        'status': 'answered',
        'answer': 'It was paid in October.',
      });

      await page.tap('Ask for something');
      expect(page.says('Ask a colleague'), isFalse, reason: 'there is nobody to ask here');
      await _sayWhat(tester);
      await page.tap('Add to the list');

      final sent = page.last('$closingPath/11/missing-data').body! as Map;
      expect(sent['blocking'], isTrue);
      expect(sent['subject_ar'], 'جرد المخزون');
      expect(sent.containsKey('requested_from'), isFalse, reason: 'nobody said who has it');
      expect(sent.containsKey('asked_of'), isFalse);
    });

    testWidgets('what nobody needs any more is never counted as answered', (tester) async {
      Map<String, Object?> settled(int id, String status) => {
        ...question,
        'id': id,
        'subject': 'Paper $id',
        'status': status,
      };
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {
            'missing_data': [
              question,
              settled(51, 'answered'),
              settled(52, 'answered'),
              settled(53, 'withdrawn'),
            ],
          },
        ),
      );
      expect(page.reads(['Answered', '2']), isTrue, reason: '${page.lines}');
      expect(page.reads(['No longer needed', '1']), isTrue, reason: '${page.lines}');
      expect(page.says('Paper 53'), isFalse);

      // With nothing waited for, each of them stands there itself.
      final over = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {
            'missing_data': [settled(51, 'answered'), settled(53, 'withdrawn')],
          },
        ),
      );
      expect(over.says('Paper 51'), isTrue, reason: '${over.lines}');
      expect(over.says('Paper 53'), isTrue, reason: '${over.lines}');
    });

    testWidgets('a colleague is asked by name, and nobody else for the same thing', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        more: {
          '$closingPath/11/missing-data/people': {
            'data': [
              {'id': 2, 'name': 'First colleague'},
              {'id': 3, 'name': 'Second colleague'},
            ],
          },
          'POST $closingPath/11/missing-data': (201, {'data': <String, Object>{}}),
        },
      );
      await page.tap('Ask for something');
      expect(page.says('Or who else has it'), isTrue, reason: '${page.lines}');
      await _sayWhat(tester);
      await page.tap('Ask a colleague');
      await page.tap('Second colleague');
      expect(page.says('Or who else has it'), isFalse, reason: 'it is asked of one of them');
      await page.tap('Add to the list');

      final sent = page.last('$closingPath/11/missing-data').body! as Map;
      expect((sent['asked_of'], sent['blocking']), (3, true));
      expect(sent.containsKey('requested_from'), isFalse);
    });

    testWidgets('what somebody was asked for is given to another colleague', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {
            'missing_data': [
              {
                ...askedOfTheReader,
                'work': {
                  'hand_on': {
                    'id': 2,
                    'kind': 'closing_missing_data',
                    'holder': 'First colleague',
                    'entity': null,
                    'company': 1,
                  },
                },
              },
            ],
          },
        ),
        more: {
          '/legal/tasks/people': {
            'data': [
              {'id': 2, 'name': 'First colleague'},
              {'id': 3, 'name': 'Second colleague'},
            ],
          },
          'POST /legal/tasks/2/assignment': <String, dynamic>{},
        },
      );

      await page.tap('Give to somebody else');
      await page.tap('Who does it');
      await page.tap('Second colleague');
      await page.tap('Give it to them');
      expect(page.last('/legal/tasks/2/assignment').body, {'assigned_to': 3});
    });

    testWidgets('whoever was asked answers it, knowing what that gives up', (tester) async {
      Map<String, dynamic> seen(Map<String, dynamic> row) => wholePeriod(
        november,
        steps: [
          for (final part in closingParts) {...part, 'why_not': null},
        ],
        may: {'work': false, 'steps': <String>[]},
        readiness: {
          'missing_data': [row],
        },
      );
      final page = await _period(
        tester,
        seen(askedOfTheReader),
        more: {
          'POST /legal/closing/missing-data/41': {'data': <String, Object>{}},
        },
        permissions: const ['legal.view'],
      );
      expect(page.says('Asked of Test reader'), isTrue, reason: '${page.lines}');
      expect(page.says('No longer needed'), isFalse, reason: 'that is for whoever asked');
      expect(page.says('Ask for something'), isFalse);

      await page.tap('Answer');
      expect(page.says('neither review nor approve it'), isTrue, reason: '${page.lines}');
      await page.enter('The answer', 'It is in folder 12.');
      await page.tap('Answer');
      expect(page.last('/legal/closing/missing-data/41').body, {
        'status': 'answered',
        'answer': 'It is in folder 12.',
      });

      const why = 'You are named as the reviewer of this period, so somebody else answers this.';
      final reviewer = await _period(
        tester,
        seen({
          ...askedOfTheReader,
          'may_answer': false,
          'why_not': {'code': 'you_are_to_review_it', 'en': why, 'ar': 'أنت المراجع المعيّن.'},
        }),
        permissions: const ['legal.view'],
      );
      expect(reviewer.says(why), isTrue, reason: '${reviewer.lines}');
      expect(
        reviewer.lines.contains('Answer'),
        isFalse,
        reason: 'they are told and not offered it',
      );
    });

    testWidgets('what an adviser asked for is waited for until somebody answers', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {
            'missing_data': <Object>[],
            'holding_the_close': [
              {
                'reason': 'adviser_request_unanswered',
                'subject': 'request:21',
                'detail': 'What Lantern Adviser asked for has not been answered.',
                'detail_ar': 'لم يُجب عما طلبه Lantern Adviser.',
                'digest': 'h3',
                'may_be_accepted': true,
              },
            ],
            'adviser_requests': [
              adviceFor(21),
              adviceFor(22, {
                'title': null,
                'is_title_withheld': true,
                'asked_by': 'Birch Adviser',
                'may_untie': true,
              }),
              adviceFor(23, {
                'title': 'Letter of the bank',
                'state': 'answered',
                'state_said': {'en': 'Answered', 'ar': 'رُدَّ عليه'},
                'answered_by': 'Example manager',
                'answered_at': '2026-12-14T06:00:00Z',
              }),
            ],
            'adviser_requests_to_tie': [
              adviceFor(24, {'title': 'Agreement of a loan', 'needed_on': null}),
            ],
          },
        ),
        more: {
          'DELETE $closingPath/11/adviser-requests/22': {'data': <String, Object>{}},
          'PUT $closingPath/11/adviser-requests/24': {'data': <String, Object>{}},
        },
      );

      expect(page.says('What advisers asked for'), isTrue, reason: '${page.lines}');
      expect(page.reads(['Lease of the warehouse']), isTrue);
      expect(page.says('Asked by Lantern Adviser on 11 Dec 2026'), isTrue, reason: '${page.lines}');
      expect(page.says('A request of Birch Adviser'), isTrue);
      expect(page.says('You may not read what was asked for.'), isTrue);
      expect(page.says('Answered by Example manager on 14 Dec 2026'), isTrue);
      expect(page.times('Holds the close'), 2, reason: 'one that was answered holds nothing');
      expect(
        page.says('What Lantern Adviser asked for has not been answered.'),
        isFalse,
        reason: 'its own row says that',
      );
      expect(page.times('Do not wait for it'), 1);

      await page.tap('Do not wait for it');
      await page.tap('Do not wait for it');
      await page.tap('Add what an adviser asked for');
      await page.tap('Wait for it');
      expect(
        [
          for (final one in page.asked)
            if (one.method != 'GET') '${one.method} ${one.path}',
        ],
        ['DELETE $closingPath/11/adviser-requests/22', 'PUT $closingPath/11/adviser-requests/24'],
      );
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

      expect(
        page.reads(['Exchange rates', 'Not checked', 'No rate is recorded.']),
        isTrue,
        reason: '${page.lines}',
      );
      expect(page.reads(['The other checks', 'Nothing found', '1 check']), isTrue);
      expect(page.reads(['Invoices without tax', '2 found', '1,250.500 KWD']), isTrue);
    });

    testWidgets('a balance is the ledger and a missing one says why', (tester) async {
      final page = await _period(tester, wholePeriod(november), part: 'Figures');

      expect(page.says('not bank statement balances'), isTrue);
      expect(
        page.reads(['Bank and cash', 'Balance in the books', 'Example Bank', '1,300.000']),
        isTrue,
        reason: '${page.lines}',
      );
      expect(page.says('Matching is not read.'), isTrue);
      expect(page.says('No approved rule governs it.'), isTrue);
      expect(page.says('Difference'), isFalse, reason: 'there is nothing to compare with');
      expect(page.says('Open every line'), isFalse, reason: 'it needs the right to read reports');
    });

    testWidgets('a finger on the drawing of the checks reads the column under it', (tester) async {
      final page = await _period(tester, wholePeriod(november), part: 'Figures');
      int read(String name) => page.lines.where((line) => line == name).length;
      final before = read('Invoices without tax');
      final drawn = find.descendant(
        of: find.byType(CheckSkyline),
        matching: find.byType(CustomPaint),
      );
      await tester.ensureVisible(find.byType(CheckSkyline));
      await tester.pumpAndSettle();
      final field = tester
          .widgetList<CustomPaint>(drawn)
          .indexed
          .where((one) => '${one.$2.painter.runtimeType}' == '_Skyline')
          .map((one) => tester.getRect(drawn.at(one.$1)))
          .single;
      final finger = await tester.startGesture(Offset(field.left + 8, field.center.dy));
      await tester.pumpAndSettle();

      expect(read('Invoices without tax'), before + 1, reason: '${page.lines}');
      await finger.up();
    });

    testWidgets('a reason that holds for one account alone says which', (tester) async {
      final ledger = closingFigures(11)['$closingPath/11/bank-and-cash']! as Map;
      final books = ledger['data'] as Map;
      final bank = (books['journals'] as List).first as Map;
      final page = await _period(
        tester,
        wholePeriod(november),
        part: 'Figures',
        more: {
          '$closingPath/11/bank-and-cash': {
            'data': {
              ...books,
              'journals': [
                {...bank, 'not_matched_yet': money('2.000')},
                {...bank, 'journal': 4, 'name': 'Example Cash'},
              ],
            },
          },
        },
      );

      expect(
        page.says('Example Cash, not matched yet: Matching is not read.'),
        isTrue,
        reason: '${page.lines}',
      );
    });

    testWidgets('the statement of the bank stands beside the books, and a missing one says so', (
      tester,
    ) async {
      final ledger = closingFigures(11)['$closingPath/11/bank-and-cash']! as Map;
      final page = await _period(
        tester,
        wholePeriod(november),
        part: 'Figures',
        more: {
          '$closingPath/11/bank-and-cash': {
            'data': {...ledger['data'] as Map, 'statements': besideTheBank},
          },
        },
      );

      expect(page.reads(['The bank statement beside the books']), isTrue, reason: '${page.lines}');
      expect(page.reads(['According to the bank', '1,290.000']), isTrue, reason: '${page.lines}');
      expect(page.reads(['Of which arose in that month', '−4.000']), isTrue);
      expect(page.reads(['Second example bank', 'At the end of 30 Nov 2026']), isTrue);
      expect(page.reads(['In the books', '75.000']), isTrue);
      expect(page.times('No statement of this account is entered in Odoo'), 1);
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

    testWidgets('what keeps some of the tax figures back says which of them', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(november),
        part: 'Figures',
        more: {
          '$closingPath/11/tax': {
            'data': {
              'legal_entity': {'id': 1},
              'recorded': {
                for (final key in ['charged', 'collected', 'recoverable']) key: money('50.000'),
                for (final key in ['paid', 'outstanding'])
                  key: unavailable(
                    'no_accounts',
                    'No tax account is named.',
                    'لا حساب ضريبة مسمّى.',
                  ),
              },
              'modelled': {'output_tax': unavailable('no_rule')},
              'difference': {'output_tax': unavailable('no_rule')},
            },
          },
        },
      );
      expect(
        page.says('Paid in the period and Balance on the tax accounts: No tax account is named.'),
        isTrue,
        reason: '${page.lines}',
      );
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
      expect(
        page.reads(['EX/2026/001', '4 Nov 2026', '1,000.500']),
        isTrue,
        reason: '${page.lines}',
      );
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
      'because': null,
      'first_signed': null,
      'may_decide': true,
      'may_send_back': true,
      'why_not': null,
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
      final (approval, review) = (approvedOff, signedOff);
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
          waiting: {
            ...asked,
            'may_decide': false,
            'may_send_back': false,
            'why_not': preparedItYourself,
          },
        ),
      );

      expect(page.says('Approve the period'), isFalse);
      expect(page.says('Send it back'), isFalse);
      expect(page.says('asked for the final approval'), isTrue);
      expect(page.says(preparedItYourself['en']!), isTrue, reason: 'and they are told why');
    });

    testWidgets('of a year is a second name, given where every request is answered', (
      tester,
    ) async {
      final year = {...november, 'scope': 'year', 'scope_label': 'Year', 'scope_label_ar': 'سنة'};
      final page = await _period(
        tester,
        wholePeriod(
          year,
          readiness: {'state': 'review_recorded'},
          waiting: {
            ...asked,
            'id': 91,
            'stage': 'second_approval',
            'first_signed': {
              'by': 'Example owner',
              'at': '2026-12-15T06:00:00Z',
              'qualification': 'Owner',
            },
          },
          next: {
            'act': 'sign_second',
            'who': ['Example director'],
          },
        ),
        more: {
          'POST /legal/approvals/91/approval': {'data': <String, Object>{}},
        },
      );
      expect(page.says('Example owner'), isTrue, reason: 'who signed it first is said');
      expect(page.reads(['Whose turn it is', 'Example director']), isTrue, reason: '${page.lines}');

      await page.tap('Give the second approval');
      await page.enter('You sign as', 'Finance director');
      await page.tap('Give the second approval');

      expect(page.last('/legal/approvals/91/approval').body, {
        'seen_digest': 'abc',
        'qualification': 'Finance director',
      });
      expect(page.asked.last.path, '$closingPath/11', reason: 'the period is read again');
    });

    testWidgets('behind it waits for nobody, and the first of two is no approval yet', (
      tester,
    ) async {
      Object standing(List<Map<String, dynamic>> steps, {Map<String, dynamic>? next}) =>
          wholePeriod(
            {...november, 'status': next == null ? 'approved' : 'in_review'},
            readiness: {
              'state': next == null ? 'approval_recorded' : 'review_recorded',
              'holding_the_close': <Object>[],
            },
            approval: {
              'standing': {...approvedOff, 'second': null},
              'chain': [approvedOff],
            },
            may: {'request_review': false},
            steps: steps,
            next: next,
          );
      final unnamed = closingPart('review', 'done', {
        'could': ['Somebody who could have'],
      });

      // Signed, and nobody is on record for the review: that it is done is all there is to say.
      var page = await _period(
        tester,
        standing([
          closingPart('prepare', 'done'),
          unnamed,
          closingPart('approve', 'done', {
            'done_by': [
              {'name': 'Example owner'},
            ],
          }),
        ]),
      );
      expect(page.says('1 can'), isFalse, reason: '${page.lines}');
      expect(page.says('Nobody can'), isFalse);
      expect(page.says('Whose turn it is'), isFalse, reason: 'it is nobody\'s turn any more');
      expect(
        page.lines.where((line) => line == 'Done'),
        hasLength(3),
        reason: 'the two parts without a name, and the fold of the steps',
      );

      page = await _period(
        tester,
        standing(
          [
            unnamed,
            closingPart('approve', 'now', {
              'done_by': [
                {'name': 'Example owner'},
              ],
            }),
          ],
          next: {
            'act': 'sign_second',
            'who': ['Example director'],
          },
        ),
      );
      expect(page.says('Example owner gave the first of two approvals.'), isTrue);
      expect(page.says('Whose turn it is'), isTrue);
    });

    testWidgets('that may only be opened again says what that takes, and no turn', (tester) async {
      final page = await _period(
        tester,
        wholePeriod(
          {...november, 'status': 'approved'},
          readiness: {'state': 'approval_recorded', 'holding_the_close': <Object>[]},
          approval: {
            'standing': {...approvedOff, 'second': null},
            'chain': [approvedOff],
          },
          may: {'request_review': false, 'reopen': true},
          next: null,
        ),
      );

      expect(page.says('Whose turn it is'), isFalse, reason: '${page.lines}');
      expect(page.says('Two approvers who did not prepare the period have to agree.'), isTrue);
      expect(page.times('Open it again'), 1);
    });

    testWidgets('a single record keeps its amount where no sum was stated, and counts in threes', (
      tester,
    ) async {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          reconciliation: {
            'findings': [
              {
                ...missingTax,
                'affected': 1,
                'amount': '1000.500',
                'currency': null,
                'evidence': [
                  {
                    'reference': 'EX/2026/001',
                    'date': '2026-11-04',
                    'amount': '1000.500',
                    'currency': 'KWD',
                    'decimals': 3,
                    'values': [
                      {
                        'label': 'Entries',
                        'label_ar': 'قيود',
                        'value': '12500',
                        'value_ar': '12500',
                        'kind': 'count',
                        'currency': null,
                      },
                    ],
                  },
                ],
              },
            ],
          },
        ),
        part: 'Figures',
      );
      await page.tap('Invoices without tax');

      expect(page.says('1,000.500'), isTrue, reason: '${page.lines}');
      expect(page.says('12,500'), isTrue, reason: '${page.lines}');
    });

    testWidgets('can be taken back by whoever the server says, with the reason', (tester) async {
      Object answer(List<Object> mayTakeBack) => wholePeriod(
        {...november, 'status': 'approved'},
        readiness: {'state': 'approval_recorded', 'holding_the_close': <Object>[]},
        approval: {
          'standing': {...approvedOff, 'second': null},
          'chain': [approvedOff, signedOff],
        },
        may: {'request_review': false, 'take_back': mayTakeBack},
      );
      const packages = {
        'data': {'may_be_made': <Object>[], 'packages': <Object>[]},
      };
      var page = await _period(
        tester,
        answer(const []),
        part: 'Signing',
        more: {'$closingPath/11/packages': packages},
      );
      expect(page.says('Take it back'), isFalse);

      page = await _period(
        tester,
        answer(const [82]),
        part: 'Signing',
        more: {
          '$closingPath/11/packages': packages,
          'POST /legal/approvals/82/taking-back': {'data': <String, Object>{}},
        },
      );
      expect(page.times('Take it back'), 1, reason: 'one signature of the two is theirs to undo');
      await page.tap('Take it back');
      await page.enter('Why it is taken back', 'A supplier bill arrived late.');
      await page.tap('Take it back');

      expect(page.last('/legal/approvals/82/taking-back').body, {
        'reason': 'A supplier bill arrived late.',
      });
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

      // Who takes which part stands over what was signed, with why it is not this reader's.
      expect(
        // Who worked on it stands in the lead, who can go on with it under its own name.
        page.reads(['Preparing', 'Example accountant']) &&
            page.reads(['Preparing', 'Now', 'Who can: Example accountant']) &&
            page.lines.indexWhere((line) => line == 'Who does what') <
                page.lines.indexWhere((line) => line == 'What has been signed'),
        isTrue,
        reason: '${page.lines}',
      );
      expect(page.says('Worked on by Example accountant'), isTrue);
      expect(
        page.says('Example reviewer was named to review it, by Example accountant on 12 Dec 2026.'),
        isTrue,
      );
      expect(page.times(preparedItYourself['en']!), 2);
      expect(page.says('Signed as Finance manager'), isTrue, reason: '${page.lines}');
      expect(page.says('Covers the period as it stands now'), isTrue);
      expect(page.says('Checked against the ledger.'), isTrue);
      expect(page.says('Audit package: The books were never read.'), isTrue);
      expect(page.says('It is not a year.'), isFalse);
      expect(page.says('Make the audit package'), isFalse);
    });
  });

  const firstVersion = {
    'number': 1,
    'approved_by': [
      {'name': 'Example owner'},
    ],
    'approved_at': '2026-12-15T06:00:00Z',
    'reviewed_by': 'Example reviewer',
    'prepared_by': ['Example accountant'],
    'in_force': true,
    'ended': null,
  };

  testWidgets('a version stands no longer once the lead says that its approval does not', (
    tester,
  ) async {
    for (final (state, word) in [
      ('approval_recorded', 'Stands'),
      ('approval_invalidated', 'No longer stands'),
    ]) {
      final page = await _period(
        tester,
        wholePeriod(
          november,
          readiness: {'state': state},
          approval: {
            'standing': state == 'approval_recorded' ? approvedOff : null,
            'chain': [
              {...approvedOff, 'binds_current_state': state == 'approval_recorded'},
            ],
          },
          versions: [firstVersion],
        ),
        part: 'History',
        more: {
          '$closingPath/11/history': {'data': <Object>[], 'meta': <String, Object>{}},
          '$closingPath/11/versions/1': {
            'data': {...firstVersion, 'signed_on': null},
          },
        },
      );
      final at = page.lines.indexOf('Version 1');
      expect(at, isNot(-1), reason: '${page.lines}');
      expect(page.lines.skip(at).contains(word), isTrue, reason: '$state: ${page.lines}');
      expect(
        page.lines.skip(at).where((line) => line == 'Stands' || line == 'No longer stands'),
        hasLength(1),
        reason: '$state: ${page.lines}',
      );
      expect(page.says('Nothing has been done with it yet.'), isTrue, reason: '${page.lines}');
    }
  });

  testWidgets('what was done to a period is read day by day, and nothing of it is joined away', (
    tester,
  ) async {
    Map<String, Object?> act(
      int id,
      String action,
      String at, {
      String? by = 'Example accountant',
      String? about,
      String? why,
    }) => {
      'id': id,
      'action': action,
      'by': by,
      'at': at,
      'version': 1,
      'why': why,
      'about': [
        if (about != null) {'en': about, 'ar': about},
      ],
    };
    const step = 'legal.closing_item_completed';
    final page = await _period(
      tester,
      wholePeriod(november),
      part: 'History',
      more: {
        '$closingPath/11/history': {
          'data': [
            act(9, 'legal.closing_reopened', '2026-12-16T06:00:00Z', by: null, why: 'A late bill.'),
            act(8, step, '2026-12-14T07:30:00Z', about: 'The stock is counted'),
            act(7, step, '2026-12-14T07:10:00Z', about: 'The bank is reconciled'),
            act(6, 'legal.closing_finding_explained', '2026-12-14T06:00:00Z'),
            act(5, 'legal.closing_finding_explained', '2026-12-14T06:00:00Z'),
            act(4, step, '2026-12-13T06:00:00Z', about: 'Rates are recorded'),
            act(3, step, '2026-12-13T06:00:00Z', about: 'Invoices are issued'),
          ],
          'meta': {'more': true},
        },
      },
    );
    final words = page.lines.join('\n');
    for (final day in ['16 Dec 2026', '14 Dec 2026', '13 Dec 2026']) {
      expect(page.times(day), 1, reason: '$day: ${page.lines}');
    }
    expect(page.says('A late bill.'), isTrue);
    for (final said in [
      'The stock is counted, 10:30',
      'The bank is reconciled, 10:10',
      'Rates are recorded\nInvoices are issued',
    ]) {
      expect(words.contains(said), isTrue, reason: '$said: ${page.lines}');
    }
    // Two that say nothing but that they were done stay two.
    expect(page.times('Finding in a closing explained'), 2, reason: '${page.lines}');
    expect(page.times('Item of a closing completed'), 2, reason: '${page.lines}');
    expect(page.says('Only the latest are listed.'), isTrue);
  });

  testWidgets('a signature over what stood here before says that, and who gave it', (tester) async {
    final page = await _period(
      tester,
      wholePeriod(
        november,
        approval: {
          'standing': null,
          'chain': [
            {...signedOff, 'binds_current_state': false},
          ],
        },
      ),
      part: 'Signing',
      more: {
        '$closingPath/11/packages': {
          'data': {'may_be_made': <Object>[], 'packages': <Object>[]},
        },
      },
    );
    expect(
      page.reads(['Review', 'Covers an earlier state of the period']),
      isTrue,
      reason: '${page.lines}',
    );
    expect(page.says('Signed by Example reviewer, 14 Dec 2026'), isTrue, reason: '${page.lines}');
    expect(page.says('Asked by Example accountant, 13 Dec 2026'), isTrue);
    expect(page.says('Covers the period as it stands now'), isFalse);
  });

  // ─── What a period is closed without, and who may close it ───

  testWidgets('what is missing is accepted by whoever may, as it was asked about', (tester) async {
    const waits = {
      'approval_id': 95,
      'digest': 'e1',
      'first_signed': null,
      'who': ['Example owner', 'Example director'],
      'may_decide': true,
      'may_send_back': true,
      'why_not': null,
    };
    Map<String, dynamic> asked(Map<String, dynamic> waiting) => {
      'id': 12,
      'about': 'checklist_item_outstanding',
      'subject': 'stock',
      'missing': 'Stock is counted',
      'missing_ar': 'جُرد المخزون',
      'because': 'The count is on the second of January.',
      'until': '2099-01-10',
      'state': 'asked',
      'still_missing': true,
      'asked_by': 'Example accountant',
      'asked_at': '2026-12-20T06:00:00Z',
      'accepted_at': null,
      'accepted_by': <Object>[],
      'waiting': waiting,
      'refused_because': null,
      'ended_at': null,
      'ended_by': null,
      'may_take_back': <Object>[],
    };
    final page = await _period(
      tester,
      wholePeriod(
        november,
        readiness: {
          'exceptions': [asked(waits)],
        },
        may: {'ask_exception': true},
      ),
      more: {
        'POST /legal/approvals/95/approval': {'data': <String, Object>{}},
      },
    );
    expect(page.says('Who can accept it: Example owner and Example director'), isTrue);
    expect(page.says('The count is on the second of January.'), isTrue);
    expect(
      page.says('Ask to close without something'),
      isFalse,
      reason: 'the one thing that may be accepted has been asked about',
    );

    await page.tap('Accept it');
    await page.enter('You sign as', 'Owner');
    await page.tap('Accept it');
    expect(page.last('/legal/approvals/95/approval').body, {
      'seen_digest': 'e1',
      'qualification': 'Owner',
    });

    final other = await _period(
      tester,
      wholePeriod(
        november,
        readiness: {
          'exceptions': [
            asked({
              ...waits,
              'may_decide': false,
              'may_send_back': false,
              'why_not': preparedItYourself,
            }),
          ],
        },
      ),
    );
    expect(other.says('Accept it'), isFalse);
    expect(other.says(preparedItYourself['en']!), isTrue, reason: '${other.lines}');
  });

  testWidgets('two people of one name stay two beside the count of them', (tester) async {
    const both = [
      {'name': 'Example owner', 'how': 'role'},
      {'name': 'Example owner', 'how': 'role'},
    ];
    final page = await openLegalScreen(
      tester,
      LegalModule.closing,
      answers: {
        '/legal/closing/authority': {
          'data': {
            'companies': [
              {
                'id': 1,
                'name': 'First Trading',
                'holders': {'prepare': both, 'review': both, 'approve': both},
                'approvers': 2,
              },
            ],
            'delegations': <Object>[],
            'may_give': <Object>[],
          },
          'meta': {'parts': <Object>[], 'approvers_of_a_sensitive_decision': 2},
        },
      },
      page: (auth, filters) =>
          ClosingPeopleScreen(auth: auth, filters: filters..setAvailable(_books)),
    );
    expect(page.times('Example owner'), 2, reason: '${page.lines}');
    expect(
      page.says('It opens nothing in another.'),
      isTrue,
      reason: 'what a permission for a time is stands before the first is given',
    );
  });

  testWidgets('a part of the closing is given for one company and its days, by whoever may', (
    tester,
  ) async {
    const approving = {
      'part': 'approve',
      'key': 'legal.approve_closing',
      'label': 'Approve closings',
      'label_ar': 'اعتماد الإقفالات',
      'description': 'Signs a closed period.',
      'description_ar': 'يوقّع فترة أُقفلت.',
    };
    Map<String, dynamic> people(List<Object> mayGive) => {
      'data': {
        'companies': [
          {
            'id': 1,
            'name': 'First Trading',
            'holders': {
              'prepare': [
                {'name': 'Example accountant', 'how': 'role'},
              ],
              'review': <Object>[],
              'approve': [
                {'name': 'Example owner', 'how': 'owner'},
              ],
            },
            'approvers': 1,
          },
        ],
        'delegations': <Object>[],
        'may_give': mayGive,
      },
      'meta': {
        'parts': [approving],
        'approvers_of_a_sensitive_decision': 2,
      },
    };
    Future<LegalScreen> open(List<Object> mayGive) => openLegalScreen(
      tester,
      LegalModule.closing,
      answers: {
        '/legal/closing/authority': people(mayGive),
        'POST /admin/users/7/company-permissions': (201, {'data': <Object>[]}),
      },
      page: (auth, filters) =>
          ClosingPeopleScreen(auth: auth, filters: filters..setAvailable(_books)),
    );

    final reader = await open(const []);
    expect(reader.says('Only 1 person can approve here, and a year takes two.'), isTrue);
    expect(reader.says('Reviews: Nobody'), isTrue, reason: '${reader.lines}');
    expect(reader.says('Give somebody a part of it'), isFalse);

    final page = await open(const [
      {
        'id': 7,
        'name': 'Example director',
        'sign_in': 'director@example.test',
        'for': {
          'legal.approve_closing': [1],
        },
      },
    ]);
    await page.tap('Give somebody a part of it');
    await page.tap('Person');
    await page.tap('Example director');
    await page.tap('What they may do');
    await page.tap('Approve closings');
    await page.tap('Last day');
    await tester.tap(find.byTooltip('Switch to input'));
    await page.settle();
    await tester.enterText(
      find.descendant(of: find.byType(DatePickerDialog), matching: find.byType(TextField)),
      '01/31/2027',
    );
    await page.tap('Take this day');
    await page.enter('What it is for', 'While the owner is away in January.');
    await page.tap('Give it');

    final sent = page.last('/admin/users/7/company-permissions').body! as Map;
    expect(sent['permission'], 'legal.approve_closing');
    expect(sent['company_ids'], [1]);
    expect(sent['until'], '2027-01-31');
    expect(sent['purpose'], 'While the owner is away in January.');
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
