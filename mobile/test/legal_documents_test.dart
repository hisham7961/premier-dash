/// The register of papers on a handset, and one paper opened and read.
///
/// Three things have to hold whatever else changes. A day read off a paper is not counted to until
/// a person confirmed it. What a reader may not see is said to be withheld, and said once. And a
/// file that was not scanned, or not read, says that and nothing more comforting.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show LifeLine;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_advice.dart' show en, room;
import 'legal_papers.dart';
import 'legal_screen.dart';

const _list = '/legal/entities/1/documents';
const _one = '$_list/1';
const _clerk = ['legal.view', 'legal.manage_documents', 'legal.view_sensitive_parties'];
const _everything = [..._clerk, 'legal.manage_obligations', 'legal.manage_settings'];

Future<LegalScreen> _register(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  List<String> permissions = _everything,
  double textScale = 1,
  Map<String, Object> more = const {},
}) => openLegalScreen(
  tester,
  LegalModule.documents,
  answers: {...aroundPapers, _list: answer, ...more},
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

/// Opens the paper by pressing it in the list, as a reader gets there.
Future<LegalScreen> _paper(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  List<String> permissions = _everything,
  double textScale = 1,
  Map<String, Object> more = const {},
}) async {
  final page = await _register(
    tester,
    papers([paperRow()]),
    locale: locale,
    permissions: permissions,
    textScale: textScale,
    more: {_one: answer, ...more},
  );
  await page.tap(locale == 'ar' ? 'الرخصة التجارية' : 'Trade licence');

  return page;
}

/// What the register was last asked for, beside what every request of it names.
Map<String, String> _narrowedBy(LegalScreen page) => {
  for (final MapEntry(:key, :value) in page.last(_list).query.entries)
    if (!const {'page', 'per_page'}.contains(key) && !key.startsWith('companies')) key: value,
};

void main() {
  // ─── The register ───

  testWidgets('each figure opens the papers it counted', (tester) async {
    final page = await _register(
      tester,
      papers(
        [paperRow()],
        summary: {'total': 9, 'lapsed': 1, 'lapsing': 2, 'awaiting_review': 4, 'on_hold': 1},
      ),
    );

    expect(_narrowedBy(page), isEmpty);
    expect(page.reads(['To check', '4']), isTrue);

    await page.tap('Ended');
    expect(_narrowedBy(page), {'state': 'active', 'expiry': 'lapsed', 'authoritative_expiry': '1'});
    expect(page.times('Ended'), 2, reason: 'the list says which of the papers it is showing');

    await page.tap('Show all');
    expect(page.says('All documents'), isTrue);
  });

  testWidgets('a register or a paper that could not be read says so, and is asked for again', (
    tester,
  ) async {
    for (final (path, answer, seen) in <(String, Object, String)>[
      (_list, papers([paperRow()]), 'All documents'),
      (_one, paper(), 'Records it belongs to'),
    ]) {
      var failing = true;
      Object now(Asked _) => failing ? 500 : answer;
      final page = path == _list ? await _register(tester, now) : await _paper(tester, now);

      expect(page.says('Something went wrong'), isTrue, reason: path);
      expect(page.says(seen), isFalse);
      expect(page.lines, isNot(contains('0')), reason: 'a count nobody was given');

      failing = false;
      await page.tap('Try again');
      expect(page.says('Something went wrong'), isFalse);
      expect(page.says(seen), isTrue);
    }
  });

  testWidgets('a paper says when it ends only when it is of a kind that ends', (tester) async {
    final page = await _register(
      tester,
      papers([
        paperRow(),
        paperRow({'id': 2, 'title': 'Branch licence', 'expiry': ends()}),
        paperRow({
          'id': 3,
          'title': 'Audit of 2025',
          'classification': 'audit_report',
          'expiry': ends(),
        }),
        paperRow({'id': 4, 'title': 'Old licence', 'expiry': ends('2026-12-10', -12)}),
        paperRow({
          'id': 5,
          'title': 'Read licence',
          'expiry': ends('2027-01-31', null, {'proposed': true, 'provenance': 'ai_proposed'}),
        }),
      ]),
    );

    expect(page.says('In 40 days'), isTrue);
    expect(page.says('12 days ago'), isTrue);
    expect(page.times('no end date'), 1, reason: 'an audit report has no end date to be missing');
    expect(page.says('Read from the document, not confirmed'), isTrue);
  });

  testWidgets('a search waits for the reader to stop, brings its rows, and can be taken off', (
    tester,
  ) async {
    final page = await _register(
      tester,
      (Asked request) => request.query.containsKey('q')
          ? papers([
              paperRow({
                'title': 'Found by its words',
                'matched_in': ['text'],
              }),
            ])
          : papers([paperRow()], summary: {'total': 9}),
    );

    await page.tap('Search');
    await tester.enterText(find.byType(TextField).first, 'renewal notice');
    await tester.pump(const Duration(milliseconds: 100));
    expect(_narrowedBy(page), isEmpty, reason: 'one request for a word and not one for a letter');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await page.settle();

    expect(_narrowedBy(page), {'q': 'renewal notice'});
    expect(page.says('Found by its words'), isTrue);

    await page.tap('Show all');
    expect(page.says('Trade licence'), isTrue);
  });

  testWidgets(
    'an empty register says what would fill it, and a search that found nothing says so',
    (tester) async {
      final empty = await _register(tester, papers([]), permissions: const ['legal.view']);
      expect(empty.says('No documents yet'), isTrue);
      expect(empty.says('Search'), isFalse, reason: 'there is nothing to search');

      final nothing = await _register(
        tester,
        (Asked request) => request.query.containsKey('q')
            ? papers([], summary: {'total': 4})
            : papers([paperRow()], summary: {'total': 4}),
      );
      await nothing.tap('Search');
      await tester.enterText(find.byType(TextField).first, 'zz');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await nothing.settle();
      expect(nothing.says('No document matches'), isTrue);
      expect(nothing.says('No documents yet'), isFalse);
    },
  );

  testWidgets('what was withheld is said once, and only somebody who files papers may add one', (
    tester,
  ) async {
    const hidden = {
      'classification': 'contract',
      'masked': true,
      'title': '•••',
      'title_ar': '•••',
      'reference': '•••',
    };
    final page = await _register(
      tester,
      papers(
        [
          paperRow(hidden),
          paperRow({...hidden, 'id': 2}),
        ],
        meta: {'parties_visible': false, 'not_searched_count': 2, 'withheld_count': 1},
      ),
      permissions: const ['legal.view'],
    );

    expect(page.times('Title withheld'), 2);
    expect(page.times('Titles are withheld where they name a party you may not see.'), 1);
    expect(page.says('2 documents were not searched'), isTrue);
    expect(page.says('1 document belongs to a company you no longer reach'), isTrue);
    expect(page.says('•••'), isFalse);
    expect(page.says('Add a document'), isFalse);
  });

  testWidgets('a search that found nothing says how many papers it could not look through', (
    tester,
  ) async {
    final page = await _register(
      tester,
      papers([], meta: {'without_words_count': 3}, summary: {'total': 9}),
    );

    expect(
      page.says(
        '3 documents have no readable text, so the search covered only their titles, numbers and confirmed values.',
      ),
      isTrue,
    );
  });

  // ─── A file from this phone ───

  testWidgets('a file is chosen before anything is sent, and one too large is refused here', (
    tester,
  ) async {
    final files = handsOver(
      const ChosenFile(path: '/nowhere/scan.pdf', name: 'scan.pdf', bytes: 11 * 1024 * 1024),
    );
    final page = await _register(tester, papers([paperRow()]));

    await page.tap('Add a document');
    await page.tap('Add');
    expect(page.says('Choose a file first.'), isTrue);

    await page.tap('Choose from files');
    expect(files.offered, ['pdf', 'png', 'jpg']);
    expect(page.says('scan.pdf'), isTrue);
    expect(page.lines.any((line) => line.toLowerCase().contains('too large')), isTrue);
    await page.tap('Add');

    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);
  });

  testWidgets('a photograph of a paper is filed with what was written, and leaves this phone', (
    tester,
  ) async {
    final picture = fileHere('page.jpg');
    handsOver(ChosenFile(path: picture.path, name: 'page.jpg', bytes: 17, photographed: true));
    final page = await _register(
      tester,
      papers([paperRow()]),
      more: {
        'POST $_list': paper({'title': 'Northern branch'}),
        _one: paper({'title': 'Northern branch'}),
      },
    );

    await page.tap('Add a document');
    await page.tap('Take a photograph');
    await page.tap('Add the details yourself');
    await page.enter('Title in English', '  Northern branch ');
    await page.send('Add');

    expect(page.asked.firstWhere((one) => one.method == 'POST').body, {
      'file': 'page.jpg',
      'title': 'Northern branch',
    }, reason: 'what was left empty is not sent, so it is read from the paper');
    expect(picture.existsSync(), isFalse, reason: 'the company keeps it now, and not this phone');
    expect(page.says('Northern branch'), isTrue, reason: 'the paper is opened to be checked');
  });

  testWidgets('the same file twice offers the paper it already is', (tester) async {
    handsOver(ChosenFile(path: fileHere('licence.pdf').path, name: 'licence.pdf', bytes: 17));
    final page = await _register(
      tester,
      papers([
        paperRow({'id': 3, 'title': 'Another paper'}),
      ]),
      more: {
        'POST $_list': (
          409,
          {
            'message': 'Already here.',
            'problems': ['duplicate:file'],
            'same_file_as': [
              {'id': 1, 'title': 'Trade licence', 'title_ar': null, 'masked': false},
            ],
          },
        ),
        _one: paper(),
      },
    );

    await page.tap('Add a document');
    await page.tap('Choose from files');
    await page.send('Add');
    expect(page.says('This file is already here'), isTrue);

    await page.tap('Open it: Trade licence');
    expect(page.says('Trade licence'), isTrue);
    expect(page.asked.where((one) => one.path == _one), hasLength(1));
  });

  test('every kind the server takes can be chosen on both platforms', () {
    const taken = [
      ...['csv', 'tsv', 'txt', 'md', 'json', 'xlsx', 'ods', 'docx', 'pdf'],
      ...['png', 'jpg', 'jpeg', 'gif', 'webp', 'heic', 'tif', 'tiff', 'bmp'],
    ];

    for (final extension in taken) {
      final group = FileSource.kindsOf([extension]);
      expect(group.extensions, [extension]);
      expect(group.uniformTypeIdentifiers, isNot(['public.data']), reason: extension);
    }
    expect(FileSource.kindsOf(['zzz']).uniformTypeIdentifiers, ['public.data']);
  });

  // ─── One paper ───

  testWidgets('a date read off a paper is shown and not counted, until somebody confirms it', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'expiry': ends('2027-01-31', null, {'proposed': true, 'provenance': 'ai_proposed'}),
      }),
      more: {'POST $_one/expiry-verification': paper()},
    );

    expect(page.reads(['End date', '31 Jan 2027']), isTrue);
    expect(page.says('40'), isFalse);

    await page.tap('Confirm this date');
    expect(page.last('$_one/expiry-verification').body, {'expires_on': '2027-01-31'});
    expect(page.reads(['Days until it ends', '40']), isTrue);
    expect(page.says('Confirmed by a person'), isTrue);
    expect(page.says('Confirm this date'), isFalse);
  });

  testWidgets('the line of a paper that ended runs on to today, and the day it ended is said', (
    tester,
  ) async {
    LifeLine line() => tester.widget<LifeLine>(find.byType(LifeLine));
    final page = await _paper(tester, paper({'expiry': ends('2026-12-10', -12)}));

    expect(page.reads(['Days since it ended', '12']), isTrue);
    expect(page.reads(['Today', 'End date 10 Dec 2026']), isTrue);
    expect((line().on, line().late), (null, DateTime(2026, 12, 10)));
  });

  testWidgets('the line of a paper that holds ends with its day, and today stands on it', (
    tester,
  ) async {
    final page = await _paper(tester, paper({'expiry': ends('2099-12-10', 900)}));
    final line = tester.widget<LifeLine>(find.byType(LifeLine));

    expect(page.reads(['Days until it ends', '900']), isTrue);
    expect(line.ends, contains('10 Dec 2099'));
    expect(line.late, isNull);
    expect(line.on, isNotNull);
  });

  testWidgets('a value is confirmed with the hash it was shown with, and says who settled it', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'values': [readValue()],
      }),
      more: {
        'POST $_one/values/5/confirmation': paper({
          'values': [
            readValue({
              'state': 'confirmed',
              'decided_by': 'A. Clerk',
              'decided_at': '2026-12-22T09:00:00+00:00',
            }),
          ],
        }),
      },
    );

    expect(page.says('Reading 1. Certainty 90%.'), isTrue);
    expect(page.says('Licence No: EX-1234567'), isTrue);
    expect(page.says('Page 1, line 2'), isTrue);

    await page.tap('Confirm');
    expect(page.last('$_one/values/5/confirmation').body, {'value_sha256': '5a' * 32});
    await page.tap('Licence number');
    expect(page.says('A. Clerk, 22 Dec 2026'), isTrue);
    expect(page.says('Correct'), isFalse);
  });

  testWidgets('a value turned down says why, to whoever may read the line it came from', (
    tester,
  ) async {
    Json turnedDown([Json over = const {}]) => paper({
      'values': [
        readValue({
          'state': 'rejected',
          'decided_by': 'A. Clerk',
          'decided_at': '2026-12-22T09:00:00+00:00',
          'rejection_reason': 'That is last year’s number.',
          ...over,
        }),
      ],
    });

    final page = await _paper(
      tester,
      paper({
        'values': [readValue()],
      }),
      more: {'POST $_one/values/5/rejection': turnedDown()},
    );
    await page.tap('Not right');
    await page.enter('Reason, if it helps the next reader', 'That is last year’s number.');
    await page.tap('Not right');

    expect(page.last('$_one/values/5/rejection').body, {
      'value_sha256': '5a' * 32,
      'reason': 'That is last year’s number.',
    });
    expect(page.says('Marked not right'), isTrue);
    await page.tap('Licence number');
    expect(
      page.reads(['Page 1, line 2', 'That is last year’s number.', 'A. Clerk, 22 Dec 2026']),
      isTrue,
    );

    final reader = await _paper(
      tester,
      turnedDown({'quote': null, 'quote_withheld': true, 'rejection_reason': '•••'}),
      permissions: const ['legal.view'],
    );
    expect(reader.says('•••'), isFalse);
  });

  testWidgets('what the server would not do is said in words, and the button stays', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'values': [readValue()],
      }),
      more: {
        'POST $_one/values/5/confirmation': (
          422,
          {
            'message': 'No.',
            'problems': ['stale:value'],
          },
        ),
      },
    );

    await page.tap('Confirm');
    expect(
      page.says('This changed after you opened it. Look at it again before deciding.'),
      isTrue,
    );
    expect(page.says('stale'), isFalse, reason: 'the server’s own name for it is not for a reader');
    expect(page.says('Confirm'), isTrue);
  });

  testWidgets('a clause is quoted with its place, and only an agreed one becomes a duty', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'classification': 'contract',
        'expires_on': null,
        'expiry': ends(),
        'clauses': [
          readClause(),
          readClause({
            'id': 9,
            'clause': 'penalty',
            'risky': true,
            'review_state': 'confirmed',
            'quote': 'Damages of 2% a week.',
          }),
          readClause({'id': 10, 'clause': 'termination', 'found': false, 'quote': null}),
        ],
      }),
    );

    expect(page.says('Clause 1.2: Page 1, line 8'), isTrue);
    expect(page.says('Period in the clause: 90 days'), isTrue);
    expect(page.says('Possible risk'), isTrue);
    expect(page.says('Searched for and not found: Termination.'), isTrue);
    expect(page.says('Record as an obligation'), isFalse, reason: 'nobody agreed with the first');
    await page.tap('Penalty');
    expect(page.times('Record as an obligation'), 1);
    expect(page.says('End date'), isFalse, reason: 'a contract that states no end lacks nothing');
  });

  testWidgets('somebody who may not see parties reads no name, no value and no quotation', (
    tester,
  ) async {
    const hidden = {
      'value': null,
      'value_sha256': null,
      'masked': true,
      'quote': null,
      'quote_withheld': true,
    };
    final page = await _paper(
      tester,
      paper({
        'classification': 'contract',
        'masked': true,
        'title': '•••',
        'title_ar': '•••',
        'reference': '•••',
        'original_name': '•••',
        'may_download': false,
        'values': [
          readValue(hidden),
          readValue({...hidden, 'id': 6}),
        ],
        'clauses': [
          readClause({
            'quote': null,
            'quote_withheld': true,
            'review_note': '•••',
            'review_state': 'confirmed',
          }),
        ],
      }),
      permissions: const ['legal.view', 'legal.manage_documents'],
    );

    expect(page.says('Title withheld'), isTrue);
    expect(page.times('The words are withheld from you'), 2, reason: 'once in each list');
    await page.tap('Licence number');
    expect(page.says('Page 1, line 2'), isTrue);
    expect(page.says('•••'), isFalse);
    expect(page.lines.contains('Confirm'), isFalse, reason: 'nobody settles what was not shown');
    expect(page.says('Download'), isFalse);
  });

  testWidgets('a file set aside offers no copy and no second reading', (tester) async {
    final page = await _paper(
      tester,
      paper({
        'extraction_state': 'quarantined',
        'scan_state': 'quarantined',
        'may_download': false,
        'file': {
          'state': 'quarantined',
          'readable': false,
          'sentence': 'The scan found something in this file.',
        },
      }),
    );

    expect(
      page.reads(['Set aside by a malware scan', 'The scan found something in this file.']),
      isTrue,
    );
    await page.tap('The file');
    expect(page.says('Download'), isFalse);
    expect(page.says('Read it again'), isFalse);
  });

  testWidgets(
    'a file nobody scanned is not called safe, and one that gives orders is pointed out',
    (tester) async {
      final page = await _paper(
        tester,
        paper({
          'content_flags': ['instruction'],
          'file': {
            'warnings': ['This file contains text that tries to give the assistant instructions.'],
          },
        }),
      );

      expect(page.reads(['Has text written to an assistant', 'This file contains text']), isTrue);
      await page.tap('The file');
      expect(page.says('This file was not scanned for malware.'), isTrue);
      expect(
        page.lines.where((line) => RegExp('safe|clean', caseSensitive: false).hasMatch(line)),
        isEmpty,
      );
    },
  );

  testWidgets('a file whose time ended is said to be gone, and nothing is offered for it', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'retain_until': '2026-12-20',
        'bytes_discarded_at': '2026-12-21T23:35:00+00:00',
        'bytes_available': false,
        'may_download': false,
        'encrypted_at_rest': null,
        'classification_is_suggested': true,
        'values': <Json>[],
        'clauses': [
          readClause({
            'review_state': 'confirmed',
            'quote': null,
            'review_note': 'Read with counsel.',
          }),
        ],
        'file': {
          'state': 'removed',
          'readable': false,
          'sentence': 'What was read from it went with it.',
          'scan': null,
        },
      }),
    );
    expect(page.reads(['File removed', 'What was read from it went with it.']), isTrue);

    await page.tap('Automatic renewal');
    await page.tap('How long the file is kept');
    await page.tap('The file');
    expect(page.says('The file was removed on 22 Dec 2026, when its time ended.'), isTrue);
    // Nothing about it is said as if it were still here, and nothing is offered that would be refused.
    for (final gone in const [
      'Download',
      'Read it again',
      'Place a legal hold',
      'Set the date',
      'Encrypted',
      'No number, date or name',
      'not scanned',
      'quoted from their place',
      'It does not',
      'Confirm the kind',
      'null',
    ]) {
      expect(page.says(gone), isFalse, reason: gone);
    }
    // What a person agreed with stays, and can still become a duty.
    for (final kept in const ['Agreed', 'Read with counsel.', 'Record as an obligation']) {
      expect(page.says(kept), isTrue, reason: kept);
    }
    expect(page.says('Add a newer version'), isTrue);
  });

  testWidgets('lifting a hold says first that the file goes the same night', (tester) async {
    Json held([Json over = const {}]) => paper({
      'legal_hold': true,
      'legal_hold_reason': 'A dispute.',
      'legal_hold_at': '2026-12-01T09:00:00+00:00',
      'legal_hold_by': 'Owner',
      'retain_until': '2026-12-20',
      'removal_waits_for': 'hold',
      ...over,
    });

    final due = await _paper(tester, held());
    await due.tap('How long the file is kept');
    expect(
      due.says(
        'Its time ended on 20 Dec 2026. Once the hold is lifted, the file is removed that night and this record stays.',
      ),
      isTrue,
    );
    expect(due.says('Kept until'), isFalse);
    await due.tap('Lift the legal hold');
    expect(
      due.says(
        'Its time ended on 20 Dec 2026, so the file is removed tonight. To keep it, set a later date first.',
      ),
      isTrue,
    );

    // Neither while its day is ahead, nor while something else keeps it, does lifting the hold cost
    // the file.
    for (final (kept, said) in const [
      ({'retain_until': '2027-12-20', 'removal_waits_for': null}, 'Kept until 20 Dec 2027.'),
      (
        {'removal_waits_for': 'letter'},
        'Its time ended on 20 Dec 2026. The file stays while a letter that needs it is still open.',
      ),
    ]) {
      final page = await _paper(tester, held(kept));
      await page.tap('How long the file is kept');
      expect(page.says(said), isTrue);
      await page.tap('Lift the legal hold');
      expect(page.says('tonight'), isFalse);
    }

    final page = await _paper(tester, held({'legal_hold': false, 'removal_waits_for': 'purge'}));
    expect(
      page.says(
        'Its time ended on 20 Dec 2026. The file is removed tonight and this record stays.',
      ),
      isTrue,
    );
  });

  testWidgets('a hold is lifted with a reason, by whoever keeps the rules', (tester) async {
    final held = {
      'legal_hold': true,
      'legal_hold_reason': 'A dispute with the lender.',
      'legal_hold_at': '2026-12-22T09:00:00+00:00',
      'legal_hold_by': 'Owner',
    };

    final clerk = await _paper(tester, paper(held), permissions: _clerk);
    await clerk.tap('How long the file is kept');
    expect(clerk.says('Placed by Owner: A dispute with the lender.'), isTrue);
    expect(clerk.says('Lift the legal hold'), isFalse);

    final page = await _paper(tester, paper(held), more: {'POST $_one/hold': paper()});
    await page.tap('How long the file is kept');
    await page.tap('Lift the legal hold');
    await page.enter('Reason', 'Settled on 20 December.');
    await page.tap('Lift the legal hold');

    expect(page.last('$_one/hold').body, {
      'legal_hold': false,
      'reason': 'Settled on 20 December.',
    });
    expect(page.says('Place a legal hold'), isTrue);
  });

  testWidgets('a paper says what it was held for before, and who took it out of use', (
    tester,
  ) async {
    Json decided(String by, String at, String? reason, {bool withheld = false}) => {
      'by': by,
      'at': '${at}T09:00:00+00:00',
      'reason': withheld ? null : reason,
      'reason_withheld': withheld,
    };
    Json retired({bool withheld = false}) => paper({
      'state': 'retired',
      'retirement': decided('Clerk', '2027-04-02', 'The branch was closed', withheld: withheld),
      'past_holds': [
        {
          'placed': decided('Owner', '2027-02-10', 'A claim by a supplier', withheld: withheld),
          'lifted': decided('Clerk', '2027-03-05', 'It was settled', withheld: withheld),
          'ended_at': '2027-03-05T09:00:00+00:00',
        },
        {
          'placed': decided('Owner', '2027-01-04', 'An objection', withheld: withheld),
          'lifted': null,
          'ended_at': '2027-02-10T09:00:00+00:00',
        },
      ],
    });

    final page = await _paper(tester, retired());
    expect(page.says('Taken out of use by Clerk on 2 Apr 2027: The branch was closed'), isTrue);
    await page.tap('How long the file is kept');
    expect(
      page.reads([
        'Earlier holds',
        'From 10 Feb 2027 to 5 Mar 2027',
        'Placed by Owner: A claim by a supplier',
        'Lifted by Clerk: It was settled',
        'From 4 Jan 2027 to 10 Feb 2027',
        'Placed by Owner: An objection',
        'Another hold took its place.',
      ]),
      isTrue,
    );

    final reader = await _paper(tester, retired(withheld: true), permissions: const ['legal.view']);
    expect(
      reader.says('Taken out of use by Clerk on 2 Apr 2027. The reason is withheld from you.'),
      isTrue,
    );
    await reader.tap('How long the file is kept');
    expect(
      reader.reads(['Placed by Owner. The reason is withheld from you.', 'Lifted by Clerk.']),
      isTrue,
    );
  });

  testWidgets('a privileged paper says that it is one, why, and for which case', (tester) async {
    final page = await _paper(
      tester,
      paper({
        'is_privileged': true,
        'privilege': {
          'reason': 'Advice on the objection',
          'by': 'Counsel',
          'at': '2027-01-12T09:00:00+00:00',
          'legal_case_id': 12,
        },
      }),
      // Where the page leads. What is on the case is the case's own test.
      more: {'/legal/entities/1/cases/12': 404, '/legal/entities/1/cases/12/history': 404},
    );
    expect(page.says('Only people who may read privileged documents see this one.'), isTrue);
    expect(
      page.says('Marked as privileged by Counsel on 12 Jan 2027: Advice on the objection'),
      isTrue,
    );
    await page.tap('Open its case');
    expect(page.asked.any((one) => one.path == '/legal/entities/1/cases/12'), isTrue);

    expect((await _paper(tester, paper())).says('privileged'), isFalse);

    final listed = await _register(
      tester,
      papers([
        paperRow(),
        paperRow({'id': 2, 'title': 'Advice of counsel', 'is_privileged': true}),
      ]),
    );
    expect(listed.lines.where((line) => line == 'Privileged'), hasLength(1));
  });

  testWidgets('a copy with words taken out says so, and what it was made from', (tester) async {
    Json madeFrom(Json? source, {String? reason}) => paper({
      'title': 'Lease, redacted copy',
      'redacted_from': {
        'document': source,
        'passages': 2,
        'places': 3,
        'kinds': [
          {'key': 'person', 'count': 1, 'name': 'A person', 'name_ar': 'شخص'},
          {'key': 'amount', 'count': 1, 'name': 'An amount', 'name_ar': 'مبلغ'},
        ],
        'reason': reason,
      },
    });
    var page = await _paper(
      tester,
      madeFrom({'id': 6, 'title': 'Lease of the shop'}, reason: 'The rent is not theirs to know'),
      more: {'$_list/6': 404},
    );

    expect(page.says('3 places taken out: a person and an amount'), isTrue);
    expect(page.says('Why: The rent is not theirs to know'), isTrue);
    await page.tap('Made from Lease of the shop');
    expect(page.asked.any((one) => one.path == '$_list/6'), isTrue);

    // Whoever may not know of the original is told that there is one, and not which.
    page = await _paper(tester, madeFrom(null));
    expect(page.says('Made from a document you cannot open'), isTrue);
    expect((await _paper(tester, paper())).says(en('legal.redaction.title')), isFalse);
  });

  testWidgets('a paper names the copies made of it, and the rooms it is in to who keeps them', (
    tester,
  ) async {
    const rooms = '/legal/entities/1/data-rooms';
    final shared = paper({
      'redacted_copies': [
        {'id': 8, 'title': 'Trade licence, redacted copy', 'made_at': '2026-12-20T09:00:00Z'},
      ],
    });

    final page = await _paper(
      tester,
      shared,
      permissions: [..._everything, 'legal.manage_advisors'],
      more: {
        rooms: {
          'data': const <Json>[],
          'meta': {...room()['meta'] as Json, 'total': 0, 'current_page': 1, 'last_page': 1},
        },
      },
    );
    await page.tap(en('legal.redaction.copies'));
    expect(page.says('Trade licence, redacted copy'), isTrue);
    expect(page.says('Made on 20 Dec 2026'), isTrue);

    await page.tap(en('legal.document.links.title'));
    await page.tap(en('legal.room.withThis'));
    expect(page.last(rooms).query['document'], '1');

    expect((await _paper(tester, shared)).says(en('legal.room.withThis')), isFalse);
  });

  testWidgets('a paper of another entity is not here, and one of a company since lost says which', (
    tester,
  ) async {
    final elsewhere = await _paper(tester, 404);
    expect(elsewhere.says('This document is not here'), isTrue);

    final lost = await _paper(tester, (
      403,
      {
        'data': {
          'id': 1,
          'legal_entity_id': 1,
          'state': 'withheld',
          'withheld': true,
          'reason': 'It names a company you no longer reach.',
          'reason_ar': 'يخص شركة لم تعد ضمن صلاحيتك.',
        },
      },
    ), locale: 'ar');
    expect(lost.says('يخص شركة لم تعد ضمن صلاحيتك.'), isTrue);
  });

  testWidgets('a copy the server will not hand over says why, on the page', (tester) async {
    final page = await _paper(tester, paper(), more: {'$_one/download': 403});

    await page.tap('Download');
    expect(page.says('Your role does not allow this.'), isTrue);
  });

  testWidgets('in Arabic nothing is left in English, turned round or cut, at large text', (
    tester,
  ) async {
    final page = await _paper(
      tester,
      paper({
        'renewal': {'obligation_id': 3, 'due_on': '2027-01-10'},
        'classification_is_suggested': true,
        'values': [
          readValue(),
          readValue({
            'id': 6,
            'key': 'document_period',
            'kind': 'response',
            'value': {'days': 21, 'day_type': 'calendar', 'runs_from': 'receipt'},
            'confidence': '0.3000',
            'quote': 'خلال 21 يوماً من تاريخ الاستلام.',
          }),
        ],
        'clauses': [
          readClause({'quote': 'يتجدد هذا العقد ما لم يُخطر أحد الطرفين الآخر قبل 90 يوماً.'}),
        ],
      }),
      locale: 'ar',
      textScale: 1.5,
    );

    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(page.says('رخصة تجارية'), isTrue);
    // On a line of its own there is no Arabic letter beside it to give the trouble away, and its
    // dash still changes ends.
    expect(find.text('\u2068EX-1234567\u2069'), findsNWidgets(2), reason: 'read, and recorded');
    await page.tap('رقم الرخصة');
    // What is in Latin letters is what the paper itself says.
    expect(page.lines.where((line) => RegExp('[A-Za-z]{2}').hasMatch(line)).toSet(), {
      'EX-1234567',
      'Licence No: EX-1234567',
    });
    expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
  });
}
