/// Government filings on a handset.
///
/// What has to hold: the next one to hand in comes first and only an open original can be late, an
/// approval covers the document it was given for, nothing says that approving sends anything, what
/// a role does not open is said to be withheld, and nobody is offered an act the server would
/// refuse.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/data/file_source.dart' show ChosenFile;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/filings.dart' show stepsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/filing_adjustments_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/filing_pieces.dart' show versionName;
import 'package:premier_dashboard/ui/screens/legal/filing_reports_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'layout_fit.dart';
import 'legal_filings.dart';
import 'legal_papers.dart' show Reading, fileHere, handsOver;
import 'legal_screen.dart';

const _worksOnThem = ['legal.view', 'tax.prepare_returns', 'legal.manage_documents'];

const _needsAmounts = {
  'en': 'It needs the permission “View amounts of tax”.',
  'ar': 'يحتاج إلى صلاحية «عرض المبالغ الضريبية».',
};

Future<LegalScreen> _register(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  List<String> permissions = _worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.filings,
  answers: {filingsPath: answer, ...more},
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// Opens a filing as an address names it, and the part of it named [view].
Future<LegalScreen> _filing(
  WidgetTester tester,
  Object answer, {
  int id = 1,
  String? view,
  Map<String, Object> more = const {},
  List<String> permissions = _worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.filings,
  answers: {'$filingsPath/$id': answer, '$filingsPath/$id/submission': gate(), ...more},
  page: (auth, filters) => legalRecord(
    Uri.parse('/legal/filings/$id${view == null ? '' : '?view=$view'}'),
    auth,
    filters,
  )!,
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// What the page sent, and where to.
List<List<Object?>> _sent(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method != 'GET') ['${one.method} ${one.path}', one.body],
];

void _inOrder(LegalScreen page, List<String> words) {
  var from = 0;
  for (final word in words) {
    final at = page.lines.indexWhere((line) => line.contains(word), from);
    expect(at, isNot(-1), reason: '"$word" does not come after line $from of ${page.lines}');
    from = at;
  }
}

/// Without the marks that set a name or a day apart, as a reader reads it.
String plain(String said) => said.replaceAll(RegExp('[\u2066-\u2069]'), '');

void main() {
  test('a filing goes five steps, and the one it stands on is not taken yet', () {
    List<String> at(String? standing) => [for (final step in stepsOf(standing)) step.name];

    expect(at(null), everyElement('open'));
    expect(at('draft'), ['now', 'open', 'open', 'open', 'open']);
    expect(at('approved'), ['done', 'done', 'done', 'now', 'open']);
    expect(at('invalidated'), at('draft'), reason: 'what was signed no longer stands');
    expect(at('accepted'), everyElement('done'));
    expect(at('rejected').last, 'bad');
  });

  group('the register', () {
    final rows = [
      filingRow(1, 'draft'),
      filingRow(2, 'approved', {'version': 2, 'due_on': '2026-01-30'}),
      filingRow(3, 'accepted', {'due_on': '2026-04-30'}),
    ];

    testWidgets('leads with the next one to hand in, and only an open original can be late', (
      tester,
    ) async {
      final page = await _register(tester, filingRegister(rows));

      _inOrder(page, [
        'Next to hand in',
        '30 Jan 2099',
        'Prepared',
        'Answered',
        'Draft',
        'Example return',
        'October to December 2098',
        'Open the filing',
        'Every filing: 3',
        // All three are the same return to the same authority, which is said over them and in none.
        'Example return, Example Returns Office',
        'Version 2, an amendment has no date of its own',
        plain(const Formats('en').dayInList('2026-04-30')),
        'Accepted by the authority',
        'Approving a filing here sends it to nobody.',
      ]);
      expect(page.says('ago'), isFalse, reason: '${page.lines}');
      expect(page.says('late'), isFalse);
    });

    testWidgets('with no company to file for, none can be opened and the first step is a company', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.filings,
        answers: const {},
        entities: legalEntities(const []),
        permissions: _worksOnThem,
      );

      expect(page.lines, contains('No legal entity for these companies'));
      expect(find.text('Entities'), findsOneWidget);
      expect(find.text('Open a filing'), findsNothing);
    });

    testWidgets('narrows to one stage, and what is next stays where it is', (tester) async {
      final page = await _register(
        tester,
        (Asked asked) => asked.query['status'] == 'accepted'
            ? filingRegister([rows.last], {'next': rows.first})
            : filingRegister(rows),
      );
      await page.tap(const Strings(Locale('en'))('filters.title'));
      await page.tap('Accepted by the authority');

      expect(page.last(filingsPath).query['status'], 'accepted');
      expect(page.says('30 Jan 2099'), isTrue);
      expect(page.says('Version 2'), isFalse, reason: '${page.lines}');
    });

    testWidgets('names the books that are not chosen, and a reader opens none', (tester) async {
      final page = await _register(
        tester,
        filingRegister(
          [filingRow(3, 'accepted')],
          {
            'books_not_shown': ['Second Trading'],
          },
        ),
        permissions: const ['legal.view'],
      );

      expect(page.says('Everything opened here has been handed in'), isTrue);
      expect(page.says('Filings from the books of Second Trading are not listed'), isTrue);
      expect(page.says('Open a filing'), isFalse);
      expect(page.says('Tax adjustments'), isFalse, reason: 'their role does not open them');
      expect(page.says('Reports'), isFalse);
      expect(page.says('are kept on the web dashboard'), isTrue);
    });

    testWidgets('says that filings from books closed to the reader are not among these', (
      tester,
    ) async {
      const closed = 'Filings from books that are not open to you are not listed.';

      final some = await _register(
        tester,
        filingRegister([filingRow(3, 'accepted')], {'books_closed': 1}),
      );
      expect(some.times(closed), 1);

      final page = await _register(
        tester,
        filingRegister([], {'books_closed': 1}),
        more: {
          '/legal/entities/1/filing-options': {
            'data': {
              'planned': false,
              'books': <Object>[],
              'books_not_shown': <String>[],
              'books_closed': 1,
              'obligations': <Object>[],
            },
          },
        },
      );
      expect(page.times(closed), 1);
      expect(page.says('No filing has been opened'), isFalse, reason: 'one may be there');

      await page.tap('Open a filing');
      expect(page.says('books are not open to you'), isTrue);
      expect(page.says('No company’s books are confirmed'), isFalse);
    });

    testWidgets('one is opened from what is owed, and each choice narrows the next', (
      tester,
    ) async {
      final page = await _register(
        tester,
        filingRegister([]),
        more: {
          '/legal/entities/1/filing-options': {
            'data': {
              'planned': false,
              'books': [
                {'id': 1, 'name': 'First Trading'},
              ],
              'books_not_shown': <String>[],
              'obligations': [
                owedDuty(7, 'Example return'),
                owedDuty(8, 'Already open', {
                  'filings': [
                    {'id': 2, 'company_id': 1},
                  ],
                }),
              ],
            },
          },
          'POST $filingsPath': (Asked _) => (
            201,
            {
              'data': {'id': 11},
            },
          ),
          '$filingsPath/11': wholeFiling(11, 'draft'),
        },
      );
      expect(page.says('No filing has been opened for this entity yet'), isTrue);
      await page.tap('Open a filing');

      expect(page.says('Already open'), isFalse);
      expect(page.says('From whose books'), isFalse, reason: 'one set of books is not a choice');
      await page.tap('Authority');
      await page.tap('Example Registry');
      expect(page.says('Nobody has described this authority’s form here'), isTrue);
      await page.tap('Example Registry');
      await page.tap('Example Returns Office');
      await page.tap('Open the filing');

      expect(_sent(page), [
        [
          'POST $filingsPath',
          {'legal_obligation_id': 7, 'authority_id': 4, 'company_id': 1, 'form_definition_id': 3},
        ],
      ]);
      expect(page.asked.last.path, '$filingsPath/11', reason: 'the one it made is what opens');
    });
  });

  group('one that is being prepared', () {
    testWidgets('says what it needs with a way to each thing, and then what it says', (
      tester,
    ) async {
      final page = await _filing(tester, draftFiling());

      _inOrder(page, [
        'Example return',
        'October to December 2098',
        'First Trading W.L.L.',
        'Not ready for review',
        '4 things are still missing.',
        '30 Jan 2099',
        'What it needs',
        'Every field is settled',
        '1 field is still open.',
        'No document has been made from it yet.',
        'No close has been opened for December 2098.',
        'October 2098',
        'In review',
        'Tax for the period',
        'Tax on sales',
        '73,115.884 KWD',
        'Each kind of sale at its approved rate.',
        'Tax to recover',
        'Not available',
        'No approved rule says how much.',
        'Name of the person declaring',
        'Not filled in',
        'Example position',
        'Approving a filing here sends it to nobody.',
      ]);
      expect(page.says('There is no document to check yet'), isFalse, reason: 'it is said once');
      expect(page.says('And much more'), isFalse, reason: 'a close speaks for itself');
      expect(page.says('November 2098'), isFalse, reason: 'a close that stands holds nothing');
    });

    testWidgets('one the legal officer opened says so, and names nobody for opening it', (
      tester,
    ) async {
      final mark = fromTheOfficer(
        because: const {
          'code': 'filings',
          'en': 'Filings to prepare',
          'ar': 'إقرارات يلزم تجهيزها',
        },
      );
      final page = await _filing(
        tester,
        draftFiling(over: {'opened_by': null, 'from_the_officer': mark}),
      );

      expect(
        page.says(
          'Made by the legal officer on 20 Dec 2026, while it went through: Filings to prepare.',
        ),
        isTrue,
      );
      expect(page.says('11 Dec 2026'), isTrue);
      expect(page.says('11 Dec 2026, by'), isFalse);

      final theirs = await _filing(tester, draftFiling());
      expect(theirs.says('11 Dec 2026, by Example accountant'), isTrue);
    });

    testWidgets('the answers only a person can give are filled in together', (tester) async {
      final page = await _filing(
        tester,
        draftFiling(),
        more: {
          'PUT $filingsPath/1/answers': {'data': <String, Object>{}},
        },
      );
      await page.tap('Fill in the answers');
      expect(page.times('Tax on sales'), 1, reason: 'a figure is not typed in');
      await page.enter('Name of the person declaring', 'Example Signatory');
      await page.tap('Save');

      expect(_sent(page), [
        [
          'PUT $filingsPath/1/answers',
          {
            'answers': {'C1': 'Example Signatory', 'C2': 'Example position'},
          },
        ],
      ]);
    });

    testWidgets('a document in a taxonomy names an approved version of the right year', (
      tester,
    ) async {
      Map<String, Object?> version(int id, String year, String status, [String? until]) => {
        'id': id,
        'title': 'Example taxonomy',
        'title_ar': 'تصنيف مثال',
        'version': year,
        'status': status,
        'effective_from': '2097-01-01',
        'effective_to': until,
      };
      final page = await _filing(
        tester,
        draftFiling(),
        view: 'documents',
        more: {
          '/legal/taxonomies': {
            'data': [
              version(2, '2098', 'approved'),
              version(3, '2099', 'draft'),
              version(4, '2097', 'approved', '2097-12-31'),
            ],
          },
          'POST $filingsPath/1/documents': (Asked _) => (201, {'data': <String, Object>{}}),
        },
      );
      expect(page.says('No document has been made from this filing yet'), isTrue);
      await page.tap('Make a document');
      await page.tap('PDF');
      await page.tap('XBRL');
      expect(page.says('Example taxonomy, version 2098'), isTrue, reason: '${page.lines}');
      await page.tap('Make a document');

      expect(_sent(page), [
        [
          'POST $filingsPath/1/documents',
          {'format': 'xbrl', 'taxonomy_id': 2},
        ],
      ]);
    });

    test('a version that was made up says so with its name, wherever it is chosen', () {
      const version = {'title': 'Example return', 'title_ar': 'إقرار مثال', 'version': '2026.1'};

      expect(
        plain(versionName(const Strings(Locale('en')), {...version, 'test_only': true})),
        'Example return, version 2026.1, invented for trying the software',
      );
      expect(
        plain(versionName(const Strings(Locale('ar')), {...version, 'test_only': true})),
        'إقرار مثال، الإصدار 2026.1، مخترع لتجربة البرنامج',
      );
      expect(
        plain(versionName(const Strings(Locale('en')), {...version, 'test_only': false})),
        'Example return, version 2026.1',
      );
    });

    testWidgets('every document says what it is and what its checks found', (tester) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'draft',
          over: {
            'documents': [
              filingDocument(9, {'is_approved': true}),
              filingDocument(8, {
                'format': 'ixbrl',
                'language': 'ar',
                'is_current': false,
                'taxonomy': 'Example taxonomy, version 2098',
                'taxonomy_ar': 'تصنيف مثال',
                'validation': {
                  'outcome': 'invalid',
                  'outcome_label': 'Failed a check',
                  'outcome_label_ar': 'لم يجتز فحصاً',
                  'checked_by': 'Premier 1',
                  'findings': [
                    {
                      'rule': 'sum',
                      'message': 'The parts do not add up to the total.',
                      'message_ar': 'لا يساوي مجموع الأجزاء الإجمالي.',
                    },
                  ],
                },
              }),
              filingDocument(7, {
                'format': 'csv',
                'is_current': false,
                'withheld': true,
                'withheld_because': _needsAmounts,
                'download_url': null,
              }),
              filingDocument(6, {'format': 'xlsx', 'is_current': false, 'download_url': null}),
            ],
          },
        ),
        view: 'documents',
      );

      _inOrder(page, [
        'PDF, in English',
        'Approved',
        'Draft, not filed with anybody',
        '55 KB',
        'Every field is filled',
        'iXBRL, in Arabic',
        'An earlier one',
        'Written in Example taxonomy, version 2098',
        'Failed a check',
        'The parts do not add up to the total.',
        'CSV',
        'It holds figures your role does not open',
        'View amounts of tax',
        'XLSX',
        'The file is no longer kept',
      ]);
      expect(page.times('Download'), 2, reason: 'only what can be downloaded offers to be');
    });
  });

  group('signing', () {
    final waiting = {
      'id': 40,
      'operation': 'legal.filing.review',
      'digest': 'd' * 64,
      'requested_by': 'Example accountant',
      'requested_at': '2026-12-13T06:00:00Z',
      'may_decide': true,
    };
    Map<String, dynamic> asked({bool mayDecide = true}) => wholeFiling(
      1,
      'in_review',
      over: {
        'waiting': {...waiting, 'may_decide': mayDecide},
        'documents': [filingDocument(9)],
      },
    );

    testWidgets('covers the document that was shown, or sends it back with a reason', (
      tester,
    ) async {
      final page = await _filing(
        tester,
        asked(),
        more: {
          'POST $filingsPath/1/review/decision': {'data': <String, Object>{}},
        },
      );
      expect(page.says('Waiting for the review'), isTrue);
      expect(page.says('asked for the review on 13 Dec 2026'), isTrue, reason: '${page.lines}');

      await page.tap('Record the review');
      await page.enter('You sign as', 'Finance manager');
      await page.tap('Record the review');
      await page.tap('Send it back');
      await page.enter('What has to change', 'The name is wrong.');
      await page.tap('Send it back');

      expect(_sent(page), [
        [
          'POST $filingsPath/1/review/decision',
          {'decision': 'approve', 'seen_digest': 'd' * 64, 'qualification': 'Finance manager'},
        ],
        [
          'POST $filingsPath/1/review/decision',
          {'decision': 'refuse', 'seen_digest': 'd' * 64, 'note': 'The name is wrong.'},
        ],
      ]);
    });

    testWidgets('what was signed is named over the signatures, and not where there is none', (
      tester,
    ) async {
      final signed = await _filing(
        tester,
        wholeFiling(
          1,
          'approved',
          over: {
            'requests': [filingRequest(41, 'legal.filing.approve', 'approved')],
          },
        ),
        view: 'signing',
      );
      _inOrder(signed, ['What has been signed', 'Final approval', 'Asked by']);
      expect(
        tester.getTopLeft(find.text('Final approval').last).dx,
        tester.getTopLeft(find.text('What has been signed')).dx,
        reason: 'a signature stands at the edge of the words over it',
      );

      final none = await _filing(tester, wholeFiling(1, 'draft'), view: 'signing');
      expect(none.says('What has been signed'), isFalse, reason: '${none.lines}');
    });

    testWidgets('is waited for by whoever may not give it', (tester) async {
      final page = await _filing(tester, asked(mayDecide: false), permissions: ['legal.view']);

      expect(page.says('Waiting for the review'), isTrue);
      expect(page.says('Record the review'), isFalse);
      expect(page.says('Send it back'), isFalse);
    });

    testWidgets('is not given by whoever prepared it, who is told so', (tester) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'in_review',
          over: {
            'waiting': {...waiting, 'may_decide': false, 'you_prepared_it': true},
            'documents': [filingDocument(9)],
          },
        ),
      );

      expect(page.says('You prepared this, so somebody else has to decide it.'), isTrue);
      expect(page.says('Record the review'), isFalse);
    });

    testWidgets('a review can be asked for while the books are open, an approval says it waits', (
      tester,
    ) async {
      final closes = {
        'checks': [
          for (final key in ['fields', 'document', 'validation']) need(key),
          need('closes', [
            ('never_closed', 'No close has been opened for December 2098.', 'لم يُفتح إقفال.'),
          ]),
        ],
        'holding': ['closes'],
      };
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'draft',
          readiness: {
            ...closes,
            'may_ask': ['legal.filing.review'],
          },
          may: {'change': true, 'request_review': true},
          over: {
            'documents': [filingDocument(9)],
          },
        ),
        more: {
          'POST $filingsPath/1/review': (Asked _) => (201, {'data': <String, Object>{}}),
        },
      );
      expect(page.says('Ready for review'), isTrue);
      expect(page.says('The final approval also waits for the books behind it'), isTrue);
      await page.tap('Ask for a review');
      await page.tap('Ask for a review');
      expect(_sent(page).map((one) => one.first), ['POST $filingsPath/1/review']);

      final reviewed = await _filing(
        tester,
        wholeFiling(
          1,
          'in_review',
          readiness: closes,
          over: {
            'documents': [filingDocument(9)],
            'requests': [filingRequest(41, 'legal.filing.review', 'approved')],
          },
        ),
        view: 'signing',
      );
      _inOrder(reviewed, [
        'Reviewed, not ready to approve',
        'Signing',
        'Review',
        'Signed',
        'Covers the document the filing has now',
      ]);
      expect(reviewed.says('Finance manager'), isTrue);
    });

    testWidgets('an approval that something changed under is said to be gone', (tester) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'approved',
          readiness: {
            'checks': [
              need('fields'),
              need('document', [
                ('figures_moved', 'The figures changed. Make it again.', 'تغيّرت الأرقام.'),
              ]),
              need('validation'),
              need('closes'),
            ],
            'holding': ['document'],
            'figures_moved': true,
          },
          may: {'change': true, 'make_document': true, 'record_submission': true},
          over: {
            'requests': [
              filingRequest(41, 'legal.filing.approve', 'approved', {'stands': false}),
            ],
          },
        ),
      );

      expect(page.says('The approval no longer stands'), isTrue);
      expect(page.says('Something changed after'), isTrue);
      expect(page.says('The figures changed. Make it again.'), isTrue);
      expect(page.says('Make a document'), isTrue);

      await page.tap('The authority');
      expect(page.says('What was approved has changed since'), isTrue, reason: '${page.lines}');
      expect(page.says('It is approved'), isFalse, reason: 'it was, and is not now');
    });
  });

  group('with the authority', () {
    Map<String, Object> papers([List<Object> kept = const []]) => {
      '/legal/entities/1/documents': {'data': kept, 'meta': <String, Object>{}},
      '/legal/document-vocabulary': {
        'data': {
          'accepted_extensions': ['pdf', 'jpg'],
        },
      },
      'POST /legal/entities/1/documents': (Asked _) => (
        201,
        {
          'data': {'id': 90},
        },
      ),
    };

    testWidgets('a paper that was added is not added twice when what it was for is refused', (
      tester,
    ) async {
      final file = fileHere('receipt 77.pdf');
      handsOver(ChosenFile(path: file.path, name: 'receipt 77.pdf', bytes: file.lengthSync()));
      var tries = 0;
      final page = await _filing(
        tester,
        approvedFiling(),
        view: 'authority',
        more: {
          ...papers(),
          'POST $filingsPath/1/submissions': (Asked _) => tries++ == 0
              ? (
                  422,
                  {
                    'message': 'No.',
                    'details': [
                      {
                        'code': 'submitted_in_the_future',
                        'en': 'That day has not come yet.',
                        'ar': 'لم يأتِ ذلك اليوم بعد.',
                      },
                    ],
                  },
                )
              : (201, {'data': <String, Object>{}}),
        },
      );
      expect(page.says('Approved, not submitted'), isTrue);
      expect(page.says('Nobody has recorded handing it in'), isTrue);
      expect(page.says('Sending filings is switched off.'), isTrue);
      expect(page.says('Versions'), isFalse, reason: 'one version is nothing to list');
      expect(page.times('Record that it was handed in'), 1, reason: 'the act is offered once');

      await page.tap('Record that it was handed in');
      await page.enter('Reference', 'EX-77');
      await page.tap('Choose from files');
      await page.enter('What to call it, in Arabic', 'إيصال 77');
      await page.send('Record that it was handed in');
      expect(page.says('That day has not come yet.'), isTrue, reason: '${page.lines}');
      await page.send('Record that it was handed in');

      final sent = _sent(page);
      expect(sent.map((one) => one.first), [
        'POST /legal/entities/1/documents',
        'POST $filingsPath/1/submissions',
        'POST $filingsPath/1/submissions',
      ]);
      expect(sent.first.last, {
        'classification': 'government_correspondence',
        'title': 'receipt 77',
        'title_ar': 'إيصال 77',
        'file': 'receipt 77.pdf',
      });
      final recorded = sent.last.last! as Map;
      expect(recorded['submission_reference'], 'EX-77');
      expect(recorded['receipt_document_id'], 90);
      expect(recorded.containsKey('document_id'), isFalse, reason: 'there is one it can be');
    });

    testWidgets('whoever has neither a number nor a receipt says so before it is recorded', (
      tester,
    ) async {
      const neither = 'I have neither a number from the authority nor its receipt';
      final page = await _filing(
        tester,
        approvedFiling(),
        view: 'authority',
        more: {
          ...papers(),
          'POST $filingsPath/1/submissions': (Asked _) => (201, {'data': <String, Object>{}}),
        },
      );

      await page.tap('Record that it was handed in');
      expect(page.says(neither), isTrue);
      await page.send('Record that it was handed in');
      expect(_sent(page), isEmpty, reason: 'a day alone shows nothing');
      expect(page.says('This is needed first.'), isTrue);

      await page.enter('Reference', 'EX-77');
      expect(page.says(neither), isFalse, reason: 'the number is enough');
      await page.enter('Reference', '');
      await page.tap(neither);
      await page.send('Record that it was handed in');

      final recorded = _sent(page).single.last! as Map;
      expect(recorded['nothing_to_show'], isTrue);
      expect(recorded.containsKey('submission_reference'), isFalse);
    });

    testWidgets('what was recorded on somebody’s word says so, once', (tester) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'submitted',
          readiness: {'state': 'handed_in'},
          over: {
            'lines_are': 'as_filed',
            'submissions': [
              handedIn({'reference': null, 'nothing_to_show': true}),
            ],
          },
        ),
        view: 'authority',
      );

      expect(page.says('they had neither a number nor a receipt'), isTrue);
      expect(page.says('No receipt is recorded'), isFalse);
      expect(page.says('No reference is recorded'), isFalse);
    });

    testWidgets('a rejection needs the reason, and the paper unless somebody was only told', (
      tester,
    ) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'submitted',
          readiness: {'state': 'handed_in'},
          may: {'record_outcome': true, 'amend': true},
          over: {
            'lines_are': 'as_filed',
            'documents': [
              filingDocument(9, {'is_approved': true}),
            ],
            'submissions': [handedIn()],
          },
        ),
        view: 'authority',
        more: {
          ...papers([
            {'id': 80, 'title': 'Answer to EX-77', 'title_ar': 'الرد على EX-77'},
          ]),
          'PUT $filingsPath/submissions/5/outcome': {'data': <String, Object>{}},
        },
      );
      _inOrder(page, [
        'Submitted, no answer yet',
        'handed it in on 15 Dec 2026',
        'Handed in on 15 Dec 2026',
        'outside this platform',
        'EX-77',
        'No receipt is recorded',
        'The authority has not answered yet',
      ]);
      expect(page.says('Sending it from here'), isFalse, reason: 'it has gone already');

      await page.tap('Record the answer');
      await page.tap('The answer');
      await page.tap('Rejected');
      await page.tap('Record the answer');
      expect(_sent(page), isEmpty, reason: 'neither the reason nor the paper is there');
      await page.enter('The reason the authority gave', 'The name is wrong.');
      await page.tap('From the authority’s own document');
      await page.tap('Somebody was told');
      expect(page.says('The authority’s document'), isFalse, reason: '${page.lines}');
      await page.tap('Record the answer');

      final [where, body] = _sent(page).single;
      expect(where, 'PUT $filingsPath/submissions/5/outcome');
      expect((body! as Map)..remove('outcome_on'), {
        'outcome': 'rejected',
        'outcome_reason': 'The name is wrong.',
        'source': 'manual_entry',
      });
    });

    final versions = [
      filingVersion(1, 1, 'rejected'),
      filingVersion(2, 2, 'draft', 'The office asked for another name.'),
    ];

    testWidgets('what was answered says how it is known, and what the books say since', (
      tester,
    ) async {
      final first = wholeFiling(
        1,
        'rejected',
        readiness: {'state': 'handed_in', 'figures_moved': true},
        over: {
          'lines_are': 'as_filed',
          'versions': versions,
          'amended_by_id': 2,
          'lines': [
            filingLine('B1', 'Tax on sales', 'الضريبة على المبيعات', '120.000', {
              'differs_from': {'state': 'filled', 'value': '130.000', 'currency': 'KWD'},
            }),
          ],
          'documents': [
            filingDocument(9, {'is_approved': true}),
          ],
          'submissions': [
            handedIn({
              'receipt': {'id': 81, 'title': 'Receipt', 'title_ar': 'إيصال'},
              'outcome': 'rejected',
              'outcome_on': '2026-12-20',
              'outcome_reason': 'The name is wrong.',
              'outcome_source': 'authority_evidence',
              'outcome_paper': {'id': 80, 'title': 'Answer to EX-77', 'title_ar': 'الرد'},
              'outcome_recorded_by': 'Example accountant',
              'outcome_recorded_at': '2026-12-21T06:00:00Z',
            }),
          ],
        },
      );
      final page = await _filing(tester, first);
      _inOrder(page, [
        'Rejected by the authority',
        'The name is wrong.',
        'The books have changed since it was handed in.',
        'A later version replaces this one.',
        'As it was handed in.',
        '120.000 KWD',
        'The books now say 130.000 KWD',
      ]);

      final amendment = wholeFiling(
        2,
        'draft',
        may: {'change': true},
        over: {
          'version': 2,
          'versions': versions,
          'supersedes_id': 1,
          'amendment_reason': 'The office asked for another name.',
        },
      );
      final answered = await _filing(
        tester,
        first,
        view: 'authority',
        more: {'$filingsPath/2': amendment},
      );
      _inOrder(answered, [
        'Rejected, with an answer dated 20 Dec 2026',
        'Read from the authority’s own document: Answer to EX-77',
        'Version 2',
        'An amendment, opened on 12 Dec 2026',
        'The office asked for another name.',
        'Version 1',
        'The original, opened on 11 Dec 2026',
        'The one you are reading',
      ]);
      await answered.tap('Version 2');
      expect(answered.says('It replaces an earlier version, because:'), isTrue);
      expect(answered.says('30 Jan 2099'), isFalse, reason: 'the date was for the original');
    });

    testWidgets('it is amended with a reason, and the new version is opened', (tester) async {
      final page = await _filing(
        tester,
        wholeFiling(
          1,
          'accepted',
          readiness: {'state': 'handed_in'},
          may: {'amend': true},
          over: {
            'submissions': [
              handedIn({
                'outcome': 'accepted',
                'outcome_on': '2026-12-20',
                'outcome_source': 'manual_entry',
                'outcome_recorded_by': 'Example accountant',
                'outcome_recorded_at': '2026-12-21T06:00:00Z',
              }),
            ],
          },
        ),
        view: 'authority',
        more: {
          'POST $filingsPath/1/amendments': (Asked _) => (
            201,
            {
              'data': {'id': 2},
            },
          ),
          '$filingsPath/2': wholeFiling(2, 'draft', over: {'version': 2}),
        },
      );
      expect(page.says('Written down as told, without the authority’s document'), isTrue);
      await page.tap('Amend it');
      await page.enter('Why it is amended', 'An invoice was posted late.');
      await page.tap('Amend it');

      expect(_sent(page), [
        [
          'POST $filingsPath/1/amendments',
          {'reason': 'An invoice was posted late.'},
        ],
      ]);
      expect(page.asked.last.path, startsWith('$filingsPath/2'), reason: 'the new one is open');
    });

    testWidgets('sending asks once more before it goes, and needs an approval of its own', (
      tester,
    ) async {
      const approves = [..._worksOnThem, 'tax.approve_returns'];
      const sends = [...approves, 'legal.approve_actions'];
      final asks = await _filing(
        tester,
        approvedFiling(),
        view: 'authority',
        more: {
          '$filingsPath/1/submission': gate([
            ('sending_not_approved', 'Nobody has approved sending it.', 'لم يوافق أحد على إرساله.'),
          ]),
          'POST $filingsPath/1/external-approval': (Asked _) => (201, {'data': <String, Object>{}}),
        },
        permissions: approves,
      );
      await asks.tap('Ask for approval to send it');
      expect(_sent(asks).map((one) => one.first), ['POST $filingsPath/1/external-approval']);

      final open = {'$filingsPath/1/submission': gate(const [])};
      // It leaves this platform, which takes more than the permission to approve returns.
      for (final short in [
        _worksOnThem,
        approves,
        [..._worksOnThem, 'legal.approve_actions'],
      ]) {
        final reader = await _filing(
          tester,
          approvedFiling(),
          view: 'authority',
          more: open,
          permissions: short,
        );
        expect(reader.says('Everything sending needs is in place.'), isTrue);
        expect(reader.says('Send it to the authority'), isFalse, reason: '$short');
      }

      final page = await _filing(
        tester,
        approvedFiling(),
        view: 'authority',
        more: {
          ...open,
          'POST $filingsPath/1/submit': (Asked _) => (201, {'data': <String, Object>{}}),
        },
        permissions: sends,
      );
      await page.tap('Send it to the authority');
      expect(_sent(page), isEmpty, reason: 'it has asked, and nothing has left');
      await page.tap('Send it to the authority');
      expect(_sent(page).map((one) => one.first), ['POST $filingsPath/1/submit']);
    });

    testWidgets('why an answer was not taken for a decision is said once, by the filing', (
      tester,
    ) async {
      const en = 'Its answer could not be read.', ar = 'تعذّرت قراءة ردّها.';
      const closed = 'Sending is turned off.';
      var asked = false;
      Map<String, dynamic> sent(bool answered) => wholeFiling(
        1,
        'submitted',
        readiness: {'state': 'handed_in'},
        over: {
          'submissions': [
            handedIn({
              'channel': 'connector',
              'asking': {
                'may_ask': true,
                'asked_at': answered ? '2026-12-20T06:00:00Z' : null,
                'asked_by': answered ? 'Example accountant' : null,
                'came_to': answered ? 'unread' : null,
                'came_to_label': answered ? 'It answered, and somebody has to read it.' : null,
                'came_to_label_ar': answered ? 'ردّت، ولا بد أن يقرأه أحدكم.' : null,
                'ask_again_at': null,
                'heard': answered
                    ? {
                        'at': '2026-12-20T06:00:00Z',
                        'said': 'QUEUED-7',
                        'dated': null,
                        'reason': null,
                        'not_recorded_because': [
                          {'code': 'answer_not_understood', 'message': en, 'message_ar': ar},
                        ],
                      }
                    : null,
              },
            }),
          ],
        },
      );
      (int, Object) refused(String code, String en, String ar) => (
        422,
        {
          'error': 'unprocessable',
          'problems': [code],
          'details': [
            {'code': code, 'en': en, 'ar': ar},
          ],
        },
      );

      for (final (locale, why) in [('en', en), ('ar', ar)]) {
        asked = false;
        final page = await _filing(
          tester,
          (Asked _) => sent(asked),
          view: 'authority',
          locale: locale,
          more: {
            'POST $filingsPath/submissions/5/check': (Asked _) {
              asked = true;

              return refused('answer_not_understood', en, ar);
            },
          },
        );
        await page.tap(locale == 'en' ? 'Ask what became of it' : 'سؤال الجهة عن مصيره');

        expect(page.says('QUEUED-7'), isTrue, reason: 'what it answered is shown as it came');
        expect(page.times(why), 1);
      }

      // What the filing does not say is said where the button is.
      final page = await _filing(
        tester,
        sent(true),
        view: 'authority',
        more: {
          'POST $filingsPath/submissions/5/check': (Asked _) =>
              refused('sending_is_off', closed, 'الإرسال موقف.'),
        },
      );
      await page.tap('Ask what became of it');

      expect(page.times(closed), 1);
      expect(page.times(en), 1);
    });
  });

  group('who may see what', () {
    testWidgets(
      'figures a role does not open are said to be withheld, and where it stands is not',
      (tester) async {
        final page = await _filing(
          tester,
          draftFiling(
            may: {},
            readiness: {
              'checks': [
                need('fields', [
                  ('unavailable:B2', 'Tax to recover', 'ضريبة تُسترد'),
                  ('unanswered:C1', 'Name of the person declaring', 'اسم المُقِر'),
                ]),
                need('document'),
                need('validation'),
                need('closes'),
              ],
              'holding': ['fields'],
              'closes': <Object>[],
            },
            over: {
              'lines': null,
              'withheld': {
                'en': 'Your role does not include the figures in this filing.',
                'ar': 'لا يتضمن دورك الأرقام الواردة في هذا الإقرار.',
              },
            },
          ),
          permissions: const ['legal.view'],
        );

        _inOrder(page, [
          'Not ready for review',
          'Tax to recover',
          'Name of the person declaring',
          'What it says',
          'Your role does not include the figures in this filing.',
        ]);
        for (final kept in ['73,115.884', 'Fill in the answers', 'Make a document']) {
          expect(page.says(kept), isFalse, reason: kept);
        }
      },
    );

    testWidgets('a filing of a company the reader is not looking at is not here', (tester) async {
      final page = await _filing(tester, 404);

      expect(page.says('This filing is not here'), isTrue, reason: '${page.lines}');
      expect(page.says('It belongs to a company you are not looking at'), isTrue);
    });
  });

  group('an entity none of whose companies is open to the reader', () {
    final pages = {
      'there is nothing to report from': (AuthController auth, FiltersController filters) =>
          FilingReportsScreen(auth: auth, filters: filters),
      'there is no profit to adjust': (AuthController auth, FiltersController filters) =>
          FilingAdjustmentsScreen(auth: auth, filters: filters),
    };
    Map<String, dynamic> entity(String state) => legalEntities([
      {
        // The link is told, and whose it is is not.
        'company_links': [
          {'id': 1, 'company_id': 8, 'company_name': null, 'link_state': state},
        ],
      },
    ]);

    for (final MapEntry(key: none, value: screen) in pages.entries) {
      testWidgets('is not said to have none: "$none"', (tester) async {
        Future<LegalScreen> open(String state, {String locale = 'en'}) => openLegalScreen(
          tester,
          LegalModule.filings,
          entities: entity(state),
          answers: {
            customPath: {'data': <Object>[]},
          },
          page: screen,
          permissions: const [
            'legal.view',
            'legal.view_financial_exposure',
            'tax.view_exposure',
            'reports.view',
          ],
          locale: locale,
        );

        final closed = await open('verified');
        expect(closed.times('books are not open to you'), 2, reason: '${closed.lines}');
        // The name of the company has it in a word.
        expect(closed.says('books not open to you'), isTrue);
        expect(closed.says(none), isFalse);
        expect(closed.says('No Odoo company is linked'), isFalse);
        expect((await open('verified', locale: 'ar')).times('دفاتر هذا الكيان غير متاحة لك'), 2);

        final without = await open('proposed');
        expect(without.says('No Odoo company is linked'), isTrue);
        expect(without.says(none), isTrue);
        expect(without.says('no books'), isTrue);
      });
    }
  });

  group('tax adjustments', () {
    Future<LegalScreen> open(
      WidgetTester tester,
      Object answer, {
      Map<String, Object> more = const {},
      List<String> permissions = const [
        'legal.view',
        'legal.view_financial_exposure',
        'tax.view_exposure',
        'tax.prepare_calculations',
      ],
      String locale = 'en',
      double textScale = 1,
    }) => openLegalScreen(
      tester,
      LegalModule.filings,
      answers: {adjustmentsPath: answer, ...more},
      page: (auth, filters) =>
          FilingAdjustmentsScreen(auth: auth, filters: filters..setAvailable(theCompanies)),
      permissions: permissions,
      locale: locale,
      textScale: textScale,
    );

    testWidgets(
      'one with no rule or no amount, and a rule nobody answered, leave the profit open',
      (tester) async {
        final page = await open(tester, taxAdjustments());

        _inOrder(page, [
          '2 still unsettled',
          'the taxable profit is unknown',
          // Both sides of the books, each with what it comes to and the act that adds to it.
          'Left out of the profit',
          'Dividends received',
          'Not answered',
          'Record one left out',
          'Put back into the profit',
          'Donations',
          '1,250.000',
          'Record one put',
          'Recorded for other periods:',
          'The year 2001',
          // What its reader can answer here goes before what waits for a rule.
          'Not settled',
          'Dividends received',
          'If it comes to nothing, record nought.',
          'Record it',
          'Put back into the profit',
          'Donations',
          'Under: Donations. 50% of it counts.',
          '1,250.000',
          'Entertainment',
          'No approved rule is named for it',
          'Nobody has put an amount to it',
          'Left out of the profit',
          'Dividends received',
          'If it comes to nothing, record nought.',
        ]);

        final none = await open(
          tester,
          taxAdjustments({
            'adjustments': <Object>[],
            'elsewhere': <Object>[],
            'rules': {'added_back': <Object>[], 'left_out': <Object>[]},
          }),
        );
        expect(none.says('Nothing recorded for this period'), isTrue);
        expect(none.says('Nothing is put back'), isTrue);
        // What each side is for is said where nothing stands in it, too.
        expect(none.says('Costs in the books that the rules do not accept as costs.'), isTrue);
        expect(none.says('Income in the books that the rules do not tax.'), isTrue);

        final reader = await open(
          tester,
          taxAdjustments(),
          permissions: const ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
        );
        expect(reader.says('No approved rule is named for it'), isTrue);
        for (final act in ['Record it', 'Record one', 'Take it out']) {
          expect(reader.says(act), isFalse, reason: act);
        }
      },
    );

    testWidgets('one is recorded under the rule it answers, and taken out with a reason', (
      tester,
    ) async {
      final page = await open(
        tester,
        taxAdjustments(),
        more: {
          'POST $adjustmentsPath': (Asked _) => (
            201,
            {
              'data': {'id': 3},
            },
          ),
          'DELETE /legal/tax-adjustments/1': (204, <String, Object>{}),
          'DELETE /legal/tax-adjustments/2': (204, <String, Object>{}),
        },
      );
      final asked = page.last(adjustmentsPath).query;
      // The last button that says so is the rule nobody has answered, below what is put back.
      await page.tap('Record it');
      await page.enter('Amount (KWD)', '٠');
      await page.enter('What it rests on', 'No dividends were received.');
      await page.tap('Record it');
      await page.tap('Take it out');
      await page.enter('Why', 'Entered twice by mistake.');
      await page.tap('Take it out');

      expect(_sent(page), [
        [
          'POST $adjustmentsPath',
          {
            'company_id': 1,
            'period_from': asked['from'],
            'period_to': asked['to'],
            'direction': 'left_out',
            'name': 'Dividends received',
            'basis': 'No dividends were received.',
            'amount': '0',
            'rule_key': 'profit.dividends',
            'jurisdiction_id': 2,
          },
        ],
        [
          'DELETE /legal/tax-adjustments/2',
          {'reason': 'Entered twice by mistake.'},
        ],
      ]);
    });

    testWidgets('each place that taxes the profit says its rule, its figures and what is missing', (
      tester,
    ) async {
      final page = await open(
        tester,
        taxAdjustments({'places': placesOfAProfit, 'measures': taxMeasures}),
        more: {
          'POST $placeFiguresPath': (Asked _) => (
            201,
            {
              'data': {'id': 6},
            },
          ),
          'DELETE /legal/tax-place-figures/5': (204, <String, Object>{}),
        },
      );

      _inOrder(page, [
        'Where the profit is taxed',
        'Example North',
        'Under: Division (example)',
        'divided by sales (1 of 2)',
        'Sales',
        '9,000.000',
        'Out of 20,000.000 KWD in all places together',
        'People employed',
        'If there was nothing, record nought.',
        'Example South',
        'No approved rule says how the profit is divided.',
      ]);

      final asked = page.last(adjustmentsPath).query;
      final of = {
        'company_id': 1,
        'period_from': asked['from'],
        'period_to': asked['to'],
        'jurisdiction_id': 21,
      };
      await page.tap('Correct it');
      await page.enter('In Example North (KWD)', '10000');
      await page.enter('Why', 'The first figure left out a month.');
      await page.tap('Save');

      expect(_sent(page), [
        [
          'POST $placeFiguresPath',
          {
            ...of,
            'measure': 'sales',
            'here': '10000',
            'everywhere': '20000.000',
            'basis': 'Orders delivered there',
            'instead_of': 5,
            'reason': 'The first figure left out a month.',
          },
        ],
      ]);
    });

    testWidgets('the places of a profit are whole in Arabic and in large type', (tester) async {
      final page = await open(
        tester,
        taxAdjustments({'places': placesOfAProfit, 'measures': taxMeasures}),
        locale: 'ar',
        textScale: 1.5,
      );

      _inOrder(page, [
        'الشمال المثال',
        'التقسيم (مثال)',
        'المبيعات',
        'الجنوب المثال',
        'لا قاعدة معتمدة',
      ]);
      expect(page.driftingFigures(), isEmpty);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
    });

    testWidgets('what the law at home makes of a profit taxed abroad stands with its place', (
      tester,
    ) async {
      final answer = taxAdjustments({
        'places': [
          {
            'id': 23,
            'name': 'Exampleland',
            'name_ar': 'بلد المثال',
            'why': 'It taxes what is earned there.',
            'why_ar': 'يخضع هناك ما كُسب فيه.',
            'is_open': true,
            'rule': null,
            'figures': <Object>[],
            'also': [
              {
                'en': 'The tax paid there comes off the tax here, up to 300.000 KWD.',
                'ar': 'تُخصم الضريبة المدفوعة هناك من الضريبة هنا في حدود 300.000 KWD.',
                'is_open': false,
              },
              {
                'en': 'The profit earned there is not recorded, so nothing comes off yet.',
                'ar': 'الربح المحقَّق هناك غير مسجَّل، فلا يُخصم شيء بعد.',
                'is_open': true,
              },
            ],
          },
        ],
        'measures': taxMeasures,
      });

      _inOrder(await open(tester, answer), [
        'Exampleland',
        'It taxes what is earned there.',
        'The tax paid there comes off the tax here, up to 300.000 KWD.',
        'The profit earned there is not recorded, so nothing comes off yet.',
      ]);

      final arabic = await open(tester, answer, locale: 'ar', textScale: 1.5);
      expect(arabic.says('الربح المحقَّق هناك غير مسجَّل'), isTrue);
      expect(arabic.driftingFigures(), isEmpty);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
    });

    testWidgets('are whole in Arabic and in large type', (tester) async {
      final page = await open(tester, taxAdjustments(), locale: 'ar', textScale: 1.5);

      _inOrder(page, ['غير محسومين', 'ما يُضاف إلى الربح', 'ويُحتسب منه', 'ما يُستبعد من الربح']);
      expect(page.driftingFigures(), isEmpty);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
    });
  });

  group('reports', () {
    Future<LegalScreen> open(
      WidgetTester tester, {
      Map<String, Object> more = const {},
      List<Object> own = const [],
      List<String> permissions = const ['legal.view', 'reports.view', 'reports.export'],
      String locale = 'en',
      double textScale = 1,
    }) => openLegalScreen(
      tester,
      LegalModule.filings,
      answers: {
        '/reports': reportsOfTheCentre,
        customPath: {'data': own},
        ...more,
      },
      page: (auth, filters) =>
          FilingReportsScreen(auth: auth, filters: filters..setAvailable(theCompanies)),
      permissions: permissions,
      locale: locale,
      textScale: textScale,
    );

    testWidgets('say what kind of document each is, and open in the report centre', (tester) async {
      late FiltersController scope;
      final page = await openLegalScreen(
        tester,
        LegalModule.filings,
        answers: {
          '/reports': reportsOfTheCentre,
          customPath: {
            'data': [
              customReport(),
              customReport({
                'id': 5,
                'name': 'Stopped',
                'mine': false,
                'may_be_run': false,
                'problems': [
                  {
                    'code': 'x',
                    'message': 'A figure it was made of is gone.',
                    'message_ar': 'زال رقم.',
                  },
                ],
              }),
            ],
          },
          '/reports/saved': {'data': <Object>[]},
          '/reports/schedules': {'data': <Object>[]},
          '/reports/vat_return': {'data': <String, Object>{}, 'meta': <String, Object>{}},
        },
        page: (auth, filters) {
          scope = filters..setAvailable(theCompanies);

          return FilingReportsScreen(auth: auth, filters: filters);
        },
        permissions: const ['legal.view', 'reports.view'],
      );
      _inOrder(page, [
        'Drafts of returns',
        'Making the file files nothing.',
        'VAT return',
        'Sales tax',
        'Not available',
        'Statements from the books',
        'Trial balance',
        'CSV, XLSX, PDF, XML and JSON',
        'Put together here',
        'Tax by company',
        'Everybody who may read reports can open it.',
        'Stopped',
        'A figure it was made of is gone.',
      ]);
      expect(page.says('Sales orders'), isFalse, reason: 'no authority’s program reads it');
      final asked = page.last('/reports').query;
      expect((asked['companies'], asked['range']), ('1', 'custom'));

      await page.tap('VAT return');
      expect(scope.companyIds, {1});
      expect(page.asked.any((one) => one.path == '/reports/vat_return'), isTrue);
      final ran = page.last('/reports/vat_return').query;
      expect((ran['start'], ran['end']), (asked['start'], asked['end']));
    });

    testWidgets('one put together here shows its days and rows, and says where it stops', (
      tester,
    ) async {
      final page = await open(
        tester,
        own: [customReport()],
        more: {'$customPath/4/run': customRun()},
      );
      await page.tap('Tax by company');

      _inOrder(page, [
        'Tax by company',
        'For the chamber',
        '1 Jul 2026 – 30 Sep 2026',
        'the first 2 rows of 340',
        'First Trading',
        '12',
        '1,250.500 KWD',
        'Second Trading',
        'No rate is on record for this day.',
        '—',
        // What it is made of and who put it together stand behind what it says.
        'Tax, by Company',
        'Example accountant',
      ]);
      expect(page.says('Nothing has been filed from here.'), isTrue);
      expect(page.says('Save it as XLSX'), isTrue);

      final theirs = await open(
        tester,
        own: [customReport()],
        more: {
          '$customPath/4/run': customRun({'mine': false}),
        },
        permissions: const ['legal.view', 'reports.view'],
      );
      await theirs.tap('Tax by company');
      for (final act in ['Save it as XLSX', 'Change the report', 'Delete the report']) {
        expect(theirs.says(act), isFalse, reason: act);
      }
    });

    testWidgets('the figure that is chosen stands at the end of every row', (tester) async {
      final page = await open(
        tester,
        own: [customReport()],
        more: {'$customPath/4/run': customRun()},
      );
      await page.tap('Tax by company');
      expect(page.says('Orders \u206812\u2069') || page.says('Orders 12'), isTrue);

      await page.tap('Tax');
      await page.tap('Orders');

      _inOrder(page, ['First Trading', 'Tax', '1,250.500 KWD', '12', 'Second Trading']);
      expect(page.says('Orders \u206812\u2069') || page.says('Orders 12'), isFalse);
    });

    testWidgets('one that holds tax is taken as a file only by whoever may export tax', (
      tester,
    ) async {
      final page = await open(
        tester,
        own: [customReport()],
        more: {
          '$customPath/4/run': customRun({
            'file_needs': {
              'en': 'It needs the permission “Export tax information”.',
              'ar': 'يحتاج إلى صلاحية «تصدير المعلومات الضريبية».',
            },
          }),
        },
      );
      await page.tap('Tax by company');

      expect(page.says('1,250.500 KWD'), isTrue, reason: 'it is still read here');
      expect(page.says('Save it as XLSX'), isFalse);
      expect(page.says('You cannot take this in a file. It needs the permission'), isTrue);
    });

    testWidgets('what one can be split by follows from the figures chosen for it', (tester) async {
      final page = await open(
        tester,
        more: {
          '/analytics/metrics': figuresOnOffer,
          '/analytics/dimensions': splitsOnOffer,
          'POST $customPath': (Asked _) => (201, {'data': customReport()}),
          '$customPath/4/run': customRun(),
        },
      );
      await page.tap('Put a report together');
      expect(page.says('Split by'), isFalse, reason: 'nothing is chosen that could be split');
      await page.enter('What to call it', 'Tax by company');
      await page.tap('Figures');
      await page.tap('Orders');
      await page.tap('Apply');
      await page.tap('Split by');
      await page.tap('Product');
      await page.tap('Apply');
      await page.tap('Orders');
      await page.tap('Tax');
      await page.tap('Apply');
      expect(page.says('Product'), isFalse, reason: 'tax is not recorded by product');
      await page.tap('Save the report');

      expect(_sent(page), [
        [
          'POST $customPath',
          {
            'name': 'Tax by company',
            'description': '',
            'figures': ['tax', 'orders'],
            'grouping': <String>[],
            'grain': null,
            'range': 'last_quarter',
            'start': null,
            'end': null,
            'format': 'pdf',
            'shared': false,
          },
        ],
      ]);
      expect(page.asked.any((one) => one.path == '$customPath/4/run'), isTrue);
    });
  });

  for (final (view, words) in [
    (null, 'لا قاعدة معتمدة تبيّن المقدار.'),
    ('documents', 'أعدّه'),
    ('signing', 'المراجعة'),
    ('authority', 'لا يمكن إرسال هذا الإقرار'),
  ]) {
    testWidgets('one is whole in Arabic and in large type: ${view ?? 'says'}', (tester) async {
      final page = await _filing(
        tester,
        draftFiling(
          over: {
            'documents': [filingDocument(9)],
            'requests': [filingRequest(41, 'legal.filing.review', 'approved')],
          },
        ),
        view: view,
        locale: 'ar',
        textScale: 1.5,
      );

      expect(page.says(words), isTrue, reason: '${page.lines}');
      expect(page.driftingFigures(), isEmpty);
      expect(
        page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)),
        everyElement(
          anyOf([
            for (final name in ['First Trading', 'Example ', 'Premier 1', 'Finance manager'])
              contains(name),
          ]),
        ),
      );
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
    });
  }

  testWidgets('the register is whole in Arabic and in large type', (tester) async {
    final page = await _register(
      tester,
      filingRegister([
        filingRow(1, 'draft'),
        filingRow(2, 'approved', {'version': 2}),
      ]),
      permissions: const [
        ..._worksOnThem,
        'reports.view',
        'legal.view_financial_exposure',
        'tax.view_exposure',
      ],
      locale: 'ar',
      textScale: 1.5,
    );

    _inOrder(page, ['أقرب إقرار للتقديم', 'إقرار مثال', 'كل الإقرارات', 'أكتوبر إلى ديسمبر 2098']);
    expect(page.driftingFigures(), isEmpty);
    expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
  });
}
