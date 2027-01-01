/// Letters from an authority on a handset, and the answers to them.
///
/// Four things have to hold whatever else changes. Nobody is told how many days are left until a
/// person has confirmed the day. An answer says of each statement what it rests on, or that it rests
/// on nothing. A decision is sent back with the fingerprint of the words that were read. And nothing
/// here says a letter was sent, or a mailbox read, that a person did not record with what shows it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show LifeLine;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart';

import 'layout_fit.dart';
import 'legal_letters.dart';
import 'legal_papers.dart';
import 'legal_screen.dart';

const _list = '/legal/entities/1/correspondence';
const _theirs = '$_list/1';
const _ours = '$_list/2';
const _clerk = ['legal.view', 'legal.manage_documents', 'legal.view_sensitive_parties'];
const _everything = [..._clerk, 'legal.manage_obligations', 'legal.manage_settings'];

Future<LegalScreen> _inbox(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  List<String> permissions = _everything,
  double textScale = 1,
  Map<String, Object> more = const {},
}) => openLegalScreen(
  tester,
  LegalModule.correspondence,
  answers: {...aroundLetters, _list: answer, ...more},
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

/// Opens a letter by pressing it in the inbox, as a reader gets there.
Future<LegalScreen> _open(
  WidgetTester tester,
  String path,
  Object answer, {
  String locale = 'en',
  List<String> permissions = _everything,
  double textScale = 1,
  Map<String, Object> more = const {},
}) async {
  final id = int.parse(path.split('/').last);
  final page = await _inbox(
    tester,
    letters([
      letterRow({'id': id, 'subject': 'The row', 'subject_ar': 'السطر'}),
    ]),
    locale: locale,
    permissions: permissions,
    textScale: textScale,
    more: {path: answer, ...more},
  );
  await page.tap(locale == 'ar' ? 'السطر' : 'The row');

  return page;
}

/// What the inbox was last asked for, beside what every request of it names.
Map<String, String> _narrowedBy(LegalScreen page) => {
  for (final MapEntry(:key, :value) in page.last(_list).query.entries)
    if (!const {'page', 'per_page'}.contains(key) && !key.startsWith('companies')) key: value,
};

List<Asked> _written(LegalScreen page) =>
    page.asked.where((request) => request.method != 'GET').toList();

/// Answers a question about a day by typing it into the calendar.
Future<void> _day(LegalScreen page, String label, String written) async {
  await page.tap(label);
  await page.tester.tap(find.byTooltip('Switch to input'));
  await page.settle();
  await page.tester.enterText(
    find.descendant(of: find.byType(DatePickerDialog), matching: find.byType(TextField)),
    written,
  );
  await page.tap('Take this day');
}

(int, Object) _refused(String problem, [int status = 422]) => (
  status,
  {
    'message': 'No.',
    'message_ar': 'لا.',
    'problems': [problem],
  },
);

void main() {
  // ─── The inbox ───

  testWidgets('the inbox leads with the next letter to answer, and opens it', (tester) async {
    final late = letterRow({
      'subject': 'Late renewal',
      'deadline': due('2026-12-18', -4),
      'severity': 'critical',
    });
    final page = await _inbox(
      tester,
      letters([late], next: late, summary: {'overdue': 1}),
      more: {_theirs: letter()},
    );

    expect(
      page.reads([
        'Days late with the next answer',
        '4',
        'Late renewal',
        'Critical',
        'Example Commercial Registry, answer by 18 Dec 2026',
      ]),
      isTrue,
    );
    expect(page.says('-4'), isFalse, reason: 'a day that has gone is not days that are left');

    await page.tap('Late renewal');
    expect(page.asked.where((one) => one.path == _theirs), hasLength(1));
  });

  testWidgets('an inbox or a letter that could not be read says so, and is asked for again', (
    tester,
  ) async {
    for (final (path, answer, seen) in <(String, Object, String)>[
      (_list, letters([letterRow()]), 'All letters'),
      (_theirs, letter(), 'What it asks for'),
    ]) {
      var failing = true;
      Object now(Asked _) => failing ? 500 : answer;
      final page = path == _list ? await _inbox(tester, now) : await _open(tester, path, now);

      expect(page.says('Something went wrong'), isTrue, reason: path);
      expect(page.says(seen), isFalse);
      expect(page.lines, isNot(contains('0')), reason: 'a count nobody was given');

      failing = false;
      await page.tap('Try again');
      expect(page.says('Something went wrong'), isFalse);
      expect(page.says(seen), isTrue);
    }
  });

  testWidgets('no day is given where nobody has confirmed one', (tester) async {
    final unread = await _inbox(
      tester,
      letters(
        [
          letterRow({'deadline': due('2026-12-31', null, 'unconfirmed')}),
        ],
        summary: {'deadline_not_settled': 1},
      ),
    );

    expect(
      unread.reads(['Letters waiting for an answer', '1', 'None of them has a confirmed day']),
      isTrue,
    );
    expect(unread.reads(['31 Dec 2026', 'Read from the letter, not confirmed']), isTrue);
    expect(unread.says('days left'), isFalse);

    final nothing = await _inbox(
      tester,
      letters(
        [
          letterRow({'answered': true, 'deadline': due(null, null, 'answered')}),
        ],
        summary: {'unanswered': 0},
      ),
    );
    expect(nothing.says('Nothing is waiting for an answer.'), isTrue);
  });

  testWidgets('one of ours, and one already answered, are not said to be late or serious', (
    tester,
  ) async {
    final page = await _inbox(
      tester,
      letters(
        [
          letterRow({
            'id': 2,
            'subject': 'Our reply',
            'direction': 'outgoing',
            'state': 'sent',
            'severity': null,
            'deadline': due(null, null, 'not_ours'),
          }),
          letterRow({
            'id': 3,
            'subject': 'Old request',
            'severity': 'high',
            'answered': true,
            'deadline': due('2026-12-01', null, 'answered'),
          }),
        ],
        summary: {'unanswered': 0},
      ),
    );

    expect(page.reads(['Our reply', 'Information request, From us, Sent']), isTrue);
    expect(page.reads(['Old request', 'Information request, Answered']), isTrue);
    expect(page.says('High'), isFalse);
    expect(page.says('1 Dec 2026'), isFalse);
  });

  testWidgets('each figure opens the letters it counted', (tester) async {
    final page = await _inbox(
      tester,
      letters(
        [letterRow()],
        summary: {
          'total': 9,
          'unanswered': 5,
          'overdue': 1,
          'due_soon': 1,
          'deadline_not_settled': 2,
          'replies_in_preparation': 2,
        },
      ),
    );
    const asks = {
      'Unanswered': {'unanswered': '1'},
      'Overdue': {'deadline': 'overdue'},
      'Due within 14 days': {'deadline': 'due', 'due_within_days': '14'},
      'Day not settled': {'deadline_open': '1'},
      'Replies being written': {'in_preparation': '1'},
    };

    expect(_narrowedBy(page), isEmpty);
    for (final MapEntry(key: name, value: query) in asks.entries) {
      expect(page.times(name), 1, reason: name);
      // What waits stands on a piece of its own, whose button shows its letters.
      await page.tap(name == 'Day not settled' ? 'Show them' : name);
      expect(_narrowedBy(page), query, reason: name);
      expect(page.times(name), 2, reason: 'the list says which letters it holds: $name');
      await page.tap('Show all');
    }
    expect(page.says('All letters'), isTrue);
  });

  testWidgets('an empty inbox says how it fills', (tester) async {
    final page = await _inbox(tester, letters([]));

    expect(page.reads(['No letters yet', 'Record a letter when it arrives.']), isTrue);
    expect(find.byType(TextField), findsNothing, reason: 'there is nothing to search');
  });

  testWidgets('subjects are withheld with one reason, and who may only read records nothing', (
    tester,
  ) async {
    const hidden = {
      'masked': true,
      'subject': '•••',
      'subject_ar': '•••',
      'authority_reference': '•••',
      'requested_action': '•••',
    };
    final page = await _inbox(
      tester,
      letters(
        [
          letterRow(hidden),
          letterRow({...hidden, 'id': 2}),
          {
            'id': 3,
            'legal_entity_id': 1,
            'withheld': true,
            'reason': 'It belongs to a company you no longer reach.',
            'reason_ar': 'تخص شركة لم تعد ضمن صلاحيتك.',
          },
        ],
        meta: {'parties_visible': false, 'withheld_count': 1, 'not_searched_count': 2},
      ),
      permissions: const ['legal.view'],
      more: {
        '/legal/mailboxes': mailboxes([], {'may_authorise': false}),
      },
    );

    expect(page.times('Subject withheld'), 2);
    expect(page.times('Subjects are withheld from you'), 1);
    expect(page.says('It belongs to a company you no longer reach.'), isTrue);
    expect(page.says('2 letters were not searched'), isTrue);
    expect(page.says('•••'), isFalse);
    expect(page.says('Record a letter'), isFalse);
  });

  testWidgets('a search that found nothing says how many letters it could not look through', (
    tester,
  ) async {
    final page = await _inbox(
      tester,
      letters([], meta: {'without_words_count': 2}, summary: {'total': 5}),
    );

    expect(
      page.says(
        '2 letters have no document that could be read, so the search covered only what was written about them.',
      ),
      isTrue,
    );
  });

  testWidgets('no mailbox is said to be read, whatever mailboxes are named', (tester) async {
    const named = {
      'id': 1,
      'company_id': 1,
      'company': 'Example Trading',
      'address': 'letters@example.test',
      'masked': false,
      'state': 'authorised',
      'authorised_by': 'Owner',
      'authorised_at': '2026-12-22T09:00:00+00:00',
      'withdrawn_at': null,
    };
    final page = await _inbox(
      tester,
      letters([letterRow()]),
      more: {
        '/legal/mailboxes': mailboxes([named]),
        'POST /legal/mailboxes/1/withdrawal': {'data': <String, dynamic>{}},
      },
    );

    await page.tap('Company mailboxes');
    expect(
      page.reads([
        'No mail service is connected.',
        'Example Trading',
        'letters@example.test\nAuthorised by Owner, 22 Dec 2026. Not connected.',
      ]),
      isTrue,
    );

    await page.tap('Withdraw');
    expect(_written(page).map((one) => one.path), ['/legal/mailboxes/1/withdrawal']);
    expect(
      page.asked.where((one) => one.path == '/legal/mailboxes'),
      hasLength(2),
      reason: 'the list is read again',
    );
  });

  // ─── Recording a letter ───

  testWidgets('a letter that arrived is not recorded without something that shows it did', (
    tester,
  ) async {
    final page = await _inbox(tester, letters([letterRow()]));

    await page.tap('Record a letter');
    await page.tap('Record it');

    expect(page.says('Choose a file first.'), isTrue);
    expect(page.says('Give it a subject.'), isTrue);
    expect(_written(page), isEmpty);
  });

  testWidgets('a photographed letter is filed first, and the letter then names it', (tester) async {
    final picture = fileHere('page.jpg');
    handsOver(ChosenFile(path: picture.path, name: 'page.jpg', bytes: 17, photographed: true));
    final page = await _inbox(
      tester,
      letters([letterRow()]),
      more: {
        'POST /legal/entities/1/documents': paper({'id': 12}),
        'POST $_list': letter({'id': 44, 'subject': 'Fine for a late return'}),
        '$_list/44': letter({'id': 44, 'subject': 'Fine for a late return'}),
      },
    );

    await page.tap('Record a letter');
    await page.tap('Take a photograph');
    await page.tap('Kind of letter');
    await page.tap('Penalty notice');
    await page.tap('Authority');
    await page.tap('Example Commercial Registry');
    await page.enter('Subject in English', ' Fine for a late return ');
    await page.send('Record it');

    final [filed, recorded] = _written(page);
    expect(filed.body, {
      'file': 'page.jpg',
      'classification': 'government_correspondence',
      'title': 'Fine for a late return',
      'title_ar': 'Fine for a late return',
      'authority_id': '2',
      'jurisdiction_id': '1',
    });
    expect(recorded.path, _list);
    expect(recorded.body, {
      'direction': 'incoming',
      'classification': 'penalty_notice',
      'authority_id': '2',
      'jurisdiction_id': 1,
      'subject': 'Fine for a late return',
      'legal_document_id': 12,
    });
    expect(picture.existsSync(), isFalse, reason: 'the company keeps it now, and not this phone');
    expect(page.says('Fine for a late return'), isTrue, reason: 'it is opened to be checked');
  });

  testWidgets('a letter nobody has a copy of is recorded by its delivery receipt', (tester) async {
    final page = await _inbox(
      tester,
      letters([letterRow()]),
      more: {
        'POST $_list': letter({'id': 44}),
        '$_list/44': letter({'id': 44}),
      },
    );

    await page.tap('Record a letter');
    await page.tap('Proof');
    await page.tap('A receipt number');
    await page.enter('A receipt or tracking number', 'EX-9');
    await page.enter('Who issued it', 'Example Post');
    await _day(page, 'Dated', '12/21/2026');
    await page.tap('Kind of letter');
    await page.tap('Other');
    await page.enter('Subject in Arabic', 'غرامة تأخير');
    await page.tap('Record it');

    expect(page.last(_list).body, {
      'direction': 'incoming',
      'classification': 'other',
      'subject_ar': 'غرامة تأخير',
      'proof_reference': 'EX-9',
      'proof_party': 'Example Post',
      'proof_received_on': '2026-12-21',
    });
  });

  // ─── A letter from an authority ───

  testWidgets('a confirmed day leads with how long is left, and says how it was counted', (
    tester,
  ) async {
    final page = await _open(tester, _theirs, letter());

    expect(
      page.reads(['Days left to answer', '18', 'Arrived 19 Dec 2026', 'Answer by 9 Jan 2027']),
      isTrue,
    );
    await page.tap('Counted as 21 days from the day it was received, 19 Dec 2026.');
    expect(
      page.reads([
        'Counted as 21 days from the day it was received, 19 Dec 2026.',
        'Please reply within 21 days of receipt.',
        'Page 2, line 3',
        'does not say whether these are working days',
        'The day ends on Kuwait time.',
      ]),
      isTrue,
    );

    final late = await _open(tester, _theirs, letter({'deadline': due('2026-12-18', -4)}));
    expect(late.reads(['Days late', '4']), isTrue);
  });

  testWidgets('the line of a letter past its day runs on to today, and says the day under it', (
    tester,
  ) async {
    final late = await _open(
      tester,
      _theirs,
      letter({'received_on': '2026-12-01', 'deadline': due('2026-12-18', -4)}),
    );
    // Its line runs on to today, late from its day on, and that day is said under it.
    final line = tester.widget<LifeLine>(find.byType(LifeLine));
    expect((line.ends, line.on, line.late), ('Today', null, DateTime(2026, 12, 18)));
    expect(late.reads(['Today', 'Answer by 18 Dec 2026']), isTrue);
  });

  testWidgets('a day nobody confirmed is not counted from, and is confirmed as it was shown', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theirs,
      letter({
        'deadline': due('2026-12-31', null, 'unconfirmed'),
        'response_due_state': 'stated',
        'response_due_at': '2026-12-31T00:00:00+00:00',
        'response_due_reviewed_at': null,
      }),
      more: {'POST $_theirs/extraction-review': letter()},
    );

    expect(
      page.reads(['Day to answer by', '31 Dec 2026', 'Read from the letter, not confirmed']),
      isTrue,
    );
    expect(page.says('Days left'), isFalse);

    await page.tap('Confirm this day');
    expect(page.last('$_theirs/extraction-review').body, {
      'field': 'response_due_at',
      'saw_value': '2026-12-31T00:00:00+00:00',
    });
    expect(page.reads(['Days left to answer', '18']), isTrue);
  });

  testWidgets('a period in working days is not counted, and only a person sets its day', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theirs,
      letter({
        'deadline': due(null, null, 'not_counted', {
          'counted': {
            'days': 10,
            'day_type': 'working',
            'runs_from': 'receipt',
            'from': '2026-12-19',
          },
        }),
        'response_due_state': 'unknown',
        'response_due_at': null,
        'response_due_reviewed_at': null,
      }),
      more: {'POST $_theirs/extraction-review': letter()},
    );

    expect(page.says('A period is given, but its last day is not worked out'), isTrue);
    expect(page.says('Confirm this day'), isFalse, reason: 'there is no day to confirm');

    await page.tap('Set the day');
    await page.tap('Save');
    expect(_written(page), isEmpty, reason: 'no day was chosen');

    await _day(page, 'Day to answer by', '1/4/2027');
    await page.tap('Save');
    expect(page.last('$_theirs/extraction-review').body, {
      'field': 'response_due_at',
      'saw_value': null,
      'value': '2027-01-04',
    });
  });

  testWidgets('what it asks for is confirmed as the words that were shown, or said to have moved', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theirs,
      letter({'requested_action_reviewed_at': null}),
      more: {'POST $_theirs/extraction-review': _refused('stale:requested_action')},
    );

    expect(page.says('Copied from the letter. Nobody has confirmed it yet.'), isTrue);
    await page.tap('This is what it asks');
    expect(page.last('$_theirs/extraction-review').body, {
      'field': 'requested_action',
      'saw_value': 'Please provide the audited statements.',
    });
    expect(page.says('This changed after you opened it'), isTrue);
    expect(page.says('stale'), isFalse, reason: 'the server’s own name for it is not for a reader');
    expect(page.says('This is what it asks'), isTrue);
  });

  testWidgets('an item is found only with a paper, and an empty list claims nothing', (
    tester,
  ) async {
    final empty = await _open(tester, _theirs, letter());
    expect(
      empty.says('Nothing is listed yet. That does not mean the letter asks for nothing.'),
      isTrue,
    );

    final page = await _open(
      tester,
      _theirs,
      letter({
        'requirements': [
          requirement(),
          requirement({'id': 8, 'title': 'Contact', 'is_required': false}),
        ],
        'checklist': {
          'required': 1,
          'satisfied': 0,
          'missing': 0,
          'outstanding': 1,
          'complete': false,
        },
      }),
      more: {
        '/legal/entities/1/documents': papers([
          paperRow({'id': 4, 'title': 'Audit report'}),
        ]),
        'PATCH $_theirs/requirements/8': letter(),
      },
    );
    expect(page.says('0 of 1 required items found'), isTrue);

    await page.tap('Contact');
    await page.tap('Choose its document');
    await page.tap('Save');
    expect(_written(page), isEmpty, reason: 'no paper was chosen');

    await page.tap('Document');
    await page.tap('Audit report');
    await page.tap('Save');
    expect(page.last('$_theirs/requirements/8').body, {
      'state': 'satisfied',
      'legal_document_id': 4,
      'note': null,
    });
  });

  testWidgets('an item whose document cannot go with the letter says why where it may', (
    tester,
  ) async {
    Json found(Json? document) => letter({
      'requirements': [
        requirement({'state': 'satisfied', 'document': document}),
      ],
    });

    final counsel = await _open(
      tester,
      _theirs,
      found({
        'id': 4,
        'title': 'Advice of counsel',
        'title_ar': 'رأي المستشار',
        'is_privileged': true,
      }),
    );
    expect(
      counsel.says('The document chosen for it is privileged, so it does not go with the letter.'),
      isTrue,
    );

    // Somebody who is not told about the paper is not told that it is privileged either.
    final clerk = await _open(tester, _theirs, found(null));
    expect(clerk.says('The document chosen for it can no longer go with the letter.'), isTrue);
    expect(clerk.says('privileged'), isFalse);
  });

  testWidgets('an answer is prepared from the step that waits, and opened', (tester) async {
    final page = await _open(
      tester,
      _theirs,
      letter(),
      more: {'POST $_theirs/reply': ourLetter(), _ours: ourLetter()},
    );
    expect(
      page.reads(['The next step', 'A draft tied to this letter is opened. Nothing is sent.']),
      isTrue,
    );

    await page.tap('Prepare an answer');
    expect(page.says('Reply: Audited statements'), isTrue);
    expect(page.says('Our licence is enclosed.'), isTrue);
  });

  testWidgets('an answered letter offers no second answer, and is closed and never accepted', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theirs,
      letter({'answered': true, 'deadline': due(null, null, 'answered')}),
      more: {
        'POST $_theirs/state': letter({'state': 'closed'}),
      },
    );

    expect(page.says('Prepare an answer'), isFalse);
    expect(page.says('accepted it'), isFalse);
    await page.tap('Close it');
    expect(page.says('Nothing more is expected on this letter.'), isTrue);
    await page.tap('Record');
    expect(page.last('$_theirs/state').body, {'to': 'closed'});
  });

  testWidgets(
    'a letter that is finished with says the day it had only where somebody confirmed it',
    (tester) async {
      const counted = {
        'counted': {
          'days': 21,
          'day_type': 'unstated',
          'runs_from': 'receipt',
          'from': '2026-12-19',
        },
      };
      final answered = await _open(
        tester,
        _theirs,
        letter({'answered': true, 'deadline': due('2027-01-09', null, 'answered', counted)}),
      );

      expect(
        answered.reads(['Where it stands', 'Answered', 'It had to be answered by 9 Jan 2027.']),
        isTrue,
      );
      expect(
        answered.says('Counted as 21 days from the day it was received, 19 Dec 2026.'),
        isTrue,
      );

      final closed = await _open(
        tester,
        _theirs,
        letter({
          'state': 'closed',
          'response_due_reviewed_at': null,
          'deadline': due('2027-01-09', null, 'closed', counted),
        }),
      );
      expect(closed.reads(['Where it stands', 'Closed']), isTrue);
      for (final unsaid in const ['9 Jan 2027', 'Counted as', 'The day ends on']) {
        expect(closed.says(unsaid), isFalse, reason: unsaid);
      }
    },
  );

  testWidgets('a task is given to somebody by name, and finished with what was done', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _theirs,
      letter({
        'tasks': [task()],
      }),
      more: {
        '/legal/tasks/people': {
          'data': [
            {'id': 5, 'name': 'A. Clerk'},
          ],
        },
        'POST $_theirs/tasks': letter({
          'tasks': [task()],
        }),
        'PATCH /legal/tasks/3': {
          'data': task({'state': 'done'}),
        },
      },
    );
    expect(page.reads(['Ask the auditor', 'Open', 'Example officer', 'By 31 Dec 2026']), isTrue);

    await page.tap('Give somebody a task');
    // Only whoever could open the letter is offered, so the letter is named to the list.
    final asked = page.last('/legal/tasks/people').query;
    expect([asked['kind'], asked['letter']], ['correspondence_action', '1']);
    await page.enter('Task', 'Collect the signed copy');
    await page.tap('Who does it');
    await page.tap('A. Clerk');
    await page.tap('Give the task');
    expect(page.last('$_theirs/tasks').body, {'title': 'Collect the signed copy', 'assign_to': 5});

    await page.tap('Mark as done');
    await page.tap('Mark as done');
    expect(_written(page), hasLength(1), reason: 'it says neither what was done nor what shows it');

    await page.enter('What was done', 'The signed copy came in.');
    await page.tap('Mark as done');
    expect(page.last('/legal/tasks/3').body, {
      'state': 'done',
      'completion_note': 'The signed copy came in.',
    });
  });

  testWidgets('what happened is told newest first, under the day that comes next', (tester) async {
    final page = await _open(
      tester,
      _theirs,
      letter({
        'next_deadline': {'correspondence_id': 1, 'deadline': due('2027-01-09', 18)},
        'timeline': [
          arrived,
          {
            'kind': 'deadline_settled',
            'correspondence_id': 1,
            'at': '2026-12-20T08:00:00+00:00',
            'by': 'Owner',
            'on': '2027-01-09',
          },
          {
            ...arrived,
            'at': '2026-12-21T08:00:00+00:00',
            'by': null,
            'to': 'closed',
            'proof_kind': 'reference',
            'proof_reference': 'EX-5512',
            'proof_party': 'Example Post',
            'proof_document_id': null,
          },
        ],
      }),
    );

    await page.tap('What happened');
    for (final told in const [
      ['What happened', 'Closed, 21 Dec 2026'],
      ['9 Jan 2027', 'Next deadline in this exchange', '18 days left', '21 Dec 2026'],
      ['Closed', 'Done by the platform\nShown by receipt EX-5512 from Example Post', '20 Dec 2026'],
      ['Deadline settled: 9 Jan 2027', 'Owner', '19 Dec 2026'],
      ['Received', 'Owner\nShown by a document on file'],
    ]) {
      expect(page.reads(told), isTrue, reason: '$told');
    }
  });

  testWidgets('a letter nobody could read, and one that gives orders, both say so', (tester) async {
    final page = await _open(
      tester,
      _theirs,
      letter({
        'paper': theirPaper({
          'extraction_state': 'no_text_layer',
          'content_flags': ['instruction'],
        }),
      }),
    );

    expect(
      page.reads(['A picture, not read', 'The letter is kept, but its words could not be read.']),
      isTrue,
    );
    expect(page.reads(['Has text written to an assistant', 'nothing here follows them']), isTrue);
  });

  testWidgets('a letter whose paper was removed says so, and sends nobody to read it', (
    tester,
  ) async {
    const gone = {
      'bytes_discarded_at': '2026-12-20T23:35:00+00:00',
      'may_download': false,
      'content_flags': ['instruction'],
    };
    final page = await _open(
      tester,
      _theirs,
      letter({
        'paper': theirPaper(gone),
        'evidence': [
          {
            ...paperRow({'id': 12, ...gone}),
            'held_as': ['letter'],
          },
        ],
      }),
    );

    expect(
      page.reads([
        'File removed',
        'Its document was removed when its time ended. What is recorded about the letter stays.',
      ]),
      isTrue,
    );
    expect(page.reads(['File removed', 'The letter']), isTrue);
    for (final untrue in const [
      'Read it yourself',
      'Has text written to an assistant',
      'stays while a letter',
    ]) {
      expect(page.says(untrue), isFalse, reason: untrue);
    }
  });

  testWidgets('a paper whose time ended is said to stay for as long as its letter is open', (
    tester,
  ) async {
    const why = 'A file whose time ended stays while a letter that needs it is still open.';
    Json kept(String? waits) => letter({
      'evidence': [
        for (final (id, purpose) in const [(12, 'letter'), (13, 'enclosure')])
          {
            ...paperRow({'id': id, 'retain_until': '2026-12-20', 'removal_waits_for': waits}),
            'held_as': [purpose],
          },
      ],
    });

    final open = await _open(tester, _theirs, kept('letter'));
    for (final purpose in const ['The letter', 'Enclosure']) {
      expect(open.says('$purpose\nIts time ended on 20 Dec 2026.'), isTrue, reason: purpose);
    }
    expect(open.times(why), 1, reason: 'it is the same for both, and given once');

    final ahead = await _open(tester, _theirs, kept(null));
    expect(ahead.says('Its time ended'), isFalse);
    expect(ahead.says(why), isFalse);
  });

  testWidgets('who may not see names reads the day and the places, and is offered nothing', (
    tester,
  ) async {
    const masked = '•••';
    const nameless = {'masked': true, 'title': masked, 'title_ar': masked, 'may_download': false};
    final page = await _open(
      tester,
      _theirs,
      letter({
        'masked': true,
        'subject': masked,
        'subject_ar': masked,
        'authority_reference': masked,
        'requested_action': masked,
        'paper': null,
        'requirements': [
          requirement({
            'title': masked,
            'title_ar': masked,
            'state': 'satisfied',
            'is_answered': true,
            'document': paperRow({'id': 4, ...nameless}),
          }),
        ],
        'evidence': [
          {
            ...paperRow({'id': 12, ...nameless}),
            'held_as': ['letter', 'proof'],
          },
        ],
        'timeline': [
          {
            'kind': 'item_satisfied',
            'correspondence_id': 1,
            'at': '2026-12-20T08:00:00+00:00',
            'by': 'Owner',
            'title': masked,
            'title_ar': masked,
          },
        ],
      }),
      permissions: const ['legal.view'],
    );

    expect(page.says('Subject withheld'), isTrue);
    expect(page.reads(['Days left to answer', '18']), isTrue);
    await page.tap('Item withheld');
    expect(page.reads(['Item withheld', 'Found', 'Title withheld']), isTrue);
    await page.tap('What happened');
    expect(page.says('Found: withheld from you'), isTrue);
    expect(page.says('The letter, Proof'), isTrue);
    expect(page.says(masked), isFalse);
    for (final act in const [
      ...['Change the day', 'Prepare an answer', 'Add an item'],
      ...['Give somebody a task', 'Edit', 'Close it'],
    ]) {
      expect(page.lines.contains(act), isFalse, reason: '$act is offered to who may only read');
    }
    expect(find.byIcon(Signs.download), findsNothing);
  });

  testWidgets('what is written in a box is sent, and what is emptied is said to be none', (
    tester,
  ) async {
    final page = await _open(tester, _theirs, letter(), more: {'PATCH $_theirs': letter()});

    await page.tap('About this letter');
    await page.tap('Edit');
    await page.enter('Subject in English', '');
    await page.enter('Subject in Arabic', '');
    await page.tap('Save');
    expect(page.says('Give it a subject.'), isTrue);

    await page.enter('Subject in English', 'Statements for 2025');
    await page.enter('Their letter number', '');
    await page.tap('Save');
    expect(page.last(_theirs).method, 'PATCH');
    expect(page.last(_theirs).body, {
      'subject': 'Statements for 2025',
      'subject_ar': null,
      'authority_reference': null,
    });
  });

  // ─── Our answer ───

  testWidgets('an answer shows what each statement rests on, and which rest on nothing', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'draft': answerDraft({
          'unsupported': 1,
          'paragraphs': [
            greeting,
            statement,
            {
              ...statement,
              'text': 'Revenue was 900.',
              'text_ar': 'بلغت الإيرادات 900.',
              'rests_on': <Json>[],
              'supported': false,
              'unsupported_because': [
                {'why': 'no_source'},
              ],
            },
          ],
        }),
      }),
    );

    expect(page.says('1 statement has no valid source'), isTrue);
    await page.tap('Trade licence, version 1');
    expect(
      page.reads([
        'Our licence is enclosed.',
        'Trade licence, version 1',
        'Rests on',
        'Licence No: EX-1234567',
        'Page 1, line 2',
      ]),
      isTrue,
    );
    expect(page.reads(['Revenue was 900.', 'No valid source', 'It names no source.']), isTrue);
    expect(page.says('It is not legal advice.'), isTrue);

    await page.tap('Arabic');
    expect(page.says('نرفق رخصتنا.'), isTrue);
    expect(page.says('Our licence is enclosed.'), isFalse);
  });

  testWidgets('an answer with a place still to be written is written before it is approved', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'draft': answerDraft({
          'gaps': 1,
          'paragraphs': [
            greeting,
            {
              ...greeting,
              'kind': 'gap',
              'text': null,
              'text_ar': null,
              'about': {
                'for': 'missing_item',
                'title': 'Audited statements',
                'title_ar': 'القوائم المدققة',
              },
            },
          ],
        }),
      }),
    );

    expect(page.says('1 place is still to be written'), isTrue);
    expect(page.says('an item that was not found, Audited statements'), isTrue);
    expect(page.says('Ask for approval'), isFalse);
    expect(page.says('Write the answer'), isTrue);
  });

  testWidgets('saving adds to the version that was read, and what was typed outlives a refusal', (
    tester,
  ) async {
    var refuses = true;
    final page = await _open(
      tester,
      _ours,
      ourLetter(),
      more: {
        'POST $_ours/drafts': (Asked _) => refuses
            ? _refused('stale:draft')
            : ourLetter({
                'draft': answerDraft({
                  'version': 2,
                  'paragraphs': [
                    {...greeting, 'text': 'We refer to your letter.'},
                  ],
                }),
              }),
      },
    );

    await page.tap('Write');
    expect(
      find.byType(TextField),
      findsNothing,
      reason: 'the letter is read, and nothing of it is missing',
    );
    // The button keeps to the foot. Once it took the whole screen, and only a picture showed it.
    expect(tester.getSize(find.byType(ReachBar)).height, lessThan(140));
    await page.tap('Save as a new version');
    expect(_written(page), isEmpty, reason: 'nothing has changed yet');

    await page.tap('With reference to your letter.');
    await tester.enterText(
      find.widgetWithText(TextField, 'With reference to your letter.'),
      'We refer to your letter.',
    );
    await page.settle();
    await page.tap('Save as a new version');

    final body = page.last('$_ours/drafts').body as Map<String, dynamic>;
    expect(body['based_on_version'], 1);
    expect(
      [for (final one in body['paragraphs'] as List) (one as Json)['text']],
      ['We refer to your letter.', 'Our licence is enclosed.'],
    );
    expect(((body['paragraphs'] as List)[1] as Json)['rests_on'], [
      {'kind': 'document', 'document_id': 1, 'quote': 'Licence No: EX-1234567'},
    ], reason: 'it says what it rests on, and claims nothing about it');
    expect(page.says('Somebody saved another version while you were writing'), isTrue);
    expect(find.widgetWithText(TextField, 'We refer to your letter.'), findsOneWidget);

    refuses = false;
    await page.tap('Save as a new version');
    expect(find.byType(TextField), findsNothing, reason: 'the letter is shown again');
    expect(page.says('We refer to your letter.'), isTrue);
    expect(page.says('Version 2 by Example officer'), isTrue);
  });

  testWidgets('leaving with words that were not saved asks first', (tester) async {
    final page = await _open(tester, _ours, ourLetter());

    await page.tap('Write');
    await page.tap('With reference to your letter.');
    await tester.enterText(
      find.widgetWithText(TextField, 'With reference to your letter.'),
      'Half a sentence',
    );
    await page.settle();
    await tester.pageBack();
    await page.settle();
    expect(page.says('Leave without saving?'), isTrue);

    await page.tap('Keep writing');
    expect(find.widgetWithText(TextField, 'Half a sentence'), findsOneWidget);

    await tester.pageBack();
    await page.settle();
    await page.tap('Leave without saving');
    expect(find.byType(TextField), findsNothing);
    expect(_written(page), isEmpty);
  });

  testWidgets('a statement is given a source out of the papers of this file', (tester) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter(),
      more: {
        '$_ours/sources': {
          'data': {
            'letter': true,
            'documents': [
              {
                'id': 4,
                'classification': 'audit_report',
                'title': 'Audit report',
                'title_ar': 'تقرير تدقيق',
                'masked': false,
                'version': 1,
                'state': 'active',
              },
            ],
            'rules': <Json>[],
          },
          'meta': {'more_documents': false},
        },
        '/legal/entities/1/documents/4': paper({'id': 4, 'title': 'Audit report'}),
        'POST $_ours/drafts': ourLetter(),
      },
    );

    await page.tap('Write');
    await page.tap('Our licence is enclosed.');
    await page.tap('Say what it rests on');
    // The field and the kind of source are both called a document.
    await tester.tap(find.widgetWithText(PressField, 'Document'));
    await page.settle();
    await page.tap('Audit report');
    await page.enter('The passage, word for word', 'Signed on 3 March 2026');
    await page.tap('Use this source');
    expect(page.says('Audit report, version 1'), isTrue);

    await page.tap('Save as a new version');
    final saved = page.last('$_ours/drafts').body as Map<String, dynamic>;
    expect(((saved['paragraphs'] as List)[1] as Json)['rests_on'], [
      {'kind': 'document', 'document_id': 1, 'quote': 'Licence No: EX-1234567'},
      {'kind': 'document', 'document_id': 4, 'quote': 'Signed on 3 March 2026'},
    ]);
  });

  testWidgets(
    'what is missing is asked for on the signal, and a paragraph taken out can come back',
    (tester) async {
      final page = await _open(
        tester,
        _ours,
        ourLetter({
          'draft': answerDraft({
            'gaps': 1,
            'paragraphs': [
              {...greeting},
              {
                'kind': 'gap',
                'about': {'for': 'item', 'title': 'Lease', 'title_ar': 'عقد الإيجار'},
              },
            ],
          }),
        }),
        more: {'POST $_ours/drafts': ourLetter()},
      );

      await page.tap('Write the answer');
      expect(page.says('1 place is still to be written'), isTrue);
      await tester.enterText(find.widgetWithText(TextField, 'English'), 'The lease follows.');
      await page.settle();
      expect(page.says('1 place is still to be written'), isFalse);
      expect(page.says('1 statement has no valid source'), isTrue, reason: 'it names none yet');

      await tester.tap(find.byTooltip('Remove'));
      await page.settle();
      expect(page.says('The lease follows.'), isFalse);
      await page.tap('Undo');
      await page.tap('Save as a new version');

      final saved = page.last('$_ours/drafts').body as Map<String, dynamic>;
      expect(
        [for (final one in saved['paragraphs'] as List) (one as Json)['text']],
        ['With reference to your letter.', 'The lease follows.'],
      );
    },
  );

  testWidgets('an earlier version is read and not written over', (tester) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'draft': answerDraft({
          'version': 2,
          'versions': [
            for (final version in const [2, 1])
              {
                'version': version,
                'method': 'written',
                'author': 'Example officer',
                'authored_at': '2026-12-21T09:00:00+00:00',
                'unsupported': 0,
                'gaps': 0,
              },
          ],
        }),
      }),
      more: {
        '$_ours/drafts/1': {
          'data': answerDraft({
            'paragraphs': [
              {...greeting, 'text': 'The first words.'},
            ],
          }),
        },
      },
    );

    await page.tap('Earlier versions');
    await page.tap('Read');
    expect(page.says('You are reading version 1. The latest is version 2.'), isTrue);
    expect(page.says('The first words.'), isTrue);
    expect(page.says('Our licence is enclosed.'), isFalse);

    await page.tap('Back to the latest');
    expect(page.says('Our licence is enclosed.'), isTrue);
  });

  testWidgets('one the legal officer drew up says so, and only later versions name a person', (
    tester,
  ) async {
    Json saved(int version, String? author) => {
      'version': version,
      'method': author == null ? 'composed' : 'written',
      'author': author,
      'by_the_officer': author == null,
      'authored_at': '2026-12-${19 + version}T09:00:00+00:00',
      'unsupported': 0,
      'gaps': 0,
    };
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'from_the_officer': fromTheOfficer(),
        'draft': answerDraft({
          'version': 2,
          'versions': [saved(2, 'Example officer'), saved(1, null)],
        }),
      }),
    );

    expect(
      page.says(
        'Made by the legal officer on 20 Dec 2026, while it went through: Letters to answer.',
      ),
      isTrue,
    );
    expect(page.says('Version 2 by Example officer, 21 Dec 2026'), isTrue);
    await page.tap('Earlier versions');
    expect(page.says('Version 1 by the legal officer, 20 Dec 2026'), isTrue);

    final theirs = await _open(tester, _ours, ourLetter());
    expect(theirs.says('the legal officer'), isFalse);
  });

  // ─── Approval, and the record that it was sent ───

  testWidgets(
    'a decision is made on both languages, and sends back the fingerprint that was read',
    (tester) async {
      var decided = false;
      final page = await _open(
        tester,
        _ours,
        (Asked _) => decided
            ? ourLetter({
                'state': 'approved',
                'approval': askedApproval({
                  'status': 'approved',
                  'decided_by': 'Owner',
                  'decided_at': '2026-12-22T09:00:00+00:00',
                }),
              })
            : ourLetter({
                'approval': askedApproval({'may_decide': true}),
              }),
        more: {
          '/legal/approvals/19': {'data': approvalRequest(), 'meta': <String, dynamic>{}},
          'POST /legal/approvals/19/approval': (Asked _) {
            decided = true;

            return {
              'data': approvalRequest({'status': 'approved'}),
            };
          },
        },
      );

      await page.tap('Read it and decide');
      expect(page.says('Send a letter to an authority'), isTrue);
      expect(page.says('نرفق رخصتنا.'), isTrue);
      expect(page.says('Document 1, version 1'), isTrue);
      expect(page.says('Approving asks for your password again.'), isTrue);

      await page.enter('Note', 'Agreed.');
      await page.tap('Approve');
      expect(page.last('/legal/approvals/19/approval').body, {
        'seen_digest': 'ef' * 32,
        'note': 'Agreed.',
      });
      expect(page.says('Approved by Owner'), isTrue);
      expect(page.says('Record that it was sent'), isTrue);
    },
  );

  testWidgets('a decision that was refused says why, and the words stay to be read', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'approval': askedApproval({'may_decide': true}),
      }),
      more: {
        '/legal/approvals/19': {'data': approvalRequest(), 'meta': <String, dynamic>{}},
        'POST /legal/approvals/19/refusal': _refused('not_permitted', 403),
      },
    );

    await page.tap('Read it and decide');
    await page.tap('Refuse');
    expect(page.says('You do not have the authority to decide this.'), isTrue);
    expect(page.says('not_permitted'), isFalse);
    expect(page.says('Document 1, version 1'), isTrue);
  });

  testWidgets('sending is recorded against the approval, and only with what shows it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'state': 'approved',
        'available_transitions': ['sent', 'withdrawn'],
        'approval': askedApproval({
          'status': 'approved',
          'decided_by': 'Owner',
          'decided_at': '2026-12-22T09:00:00+00:00',
        }),
      }),
      more: {
        'POST $_ours/state': ourLetter({
          'state': 'sent',
          'available_transitions': ['received', 'closed'],
        }),
      },
    );

    await page.tap('Record that it was sent');
    expect(page.says('This platform does not send letters. Send it yourself'), isTrue);
    await page.tap('Record');
    expect(_written(page), isEmpty, reason: 'nothing shows it yet');

    await page.tap('Proof');
    await page.tap('A receipt number');
    await page.enter('A receipt or tracking number', 'EX-5512');
    await page.enter('Who issued it', 'Example Post');
    await _day(page, 'Dated', '12/22/2026');
    await page.tap('Record');
    expect(page.last('$_ours/state').body, {
      'to': 'sent',
      'approval_id': 19,
      'proof_reference': 'EX-5512',
      'proof_party': 'Example Post',
      'proof_received_on': '2026-12-22',
    });
    expect(page.says('Record what happened'), isTrue, reason: 'what the authority did comes next');
  });

  testWidgets('an approval that no longer covers the letter does not let it go', (tester) async {
    final strayed = await _open(
      tester,
      _ours,
      ourLetter({
        'state': 'approved',
        'available_transitions': ['sent', 'withdrawn'],
        'approval': askedApproval({
          'status': 'approved',
          'covers_this_letter': false,
          'decided_by': 'Owner',
          'decided_at': '2026-12-22T09:00:00+00:00',
        }),
      }),
      more: {
        'POST $_ours/revision': ourLetter({'id': 3}),
        '$_list/3': ourLetter({'id': 3}),
      },
    );
    expect(strayed.says('Do not send it. The approval no longer covers it.'), isTrue);
    expect(strayed.says('The letter is not what was approved.'), isTrue);
    expect(strayed.says('Send it yourself'), isFalse);
    expect(strayed.says('Record that it was sent'), isFalse);

    await strayed.tap('Change the approved words');
    await strayed.tap('Change the approved words');
    expect(_written(strayed).map((one) => one.path), ['$_ours/revision']);
    expect(strayed.asked.where((one) => one.path == '$_list/3'), hasLength(1));

    final lapsed = await _open(
      tester,
      _ours,
      ourLetter({
        'state': 'approved',
        'approval': askedApproval({
          'status': 'approved',
          'has_lapsed': true,
          'expires_at': '2026-12-21T09:00:00+00:00',
          'decided_by': 'Owner',
          'decided_at': '2026-12-20T09:00:00+00:00',
        }),
      }),
    );
    expect(lapsed.says('Do not send it.'), isTrue);
    expect(lapsed.says('The approval ran out on 21 Dec 2026'), isTrue);
    expect(lapsed.says('Ask for approval'), isTrue);
  });

  testWidgets('somebody who only reads our answer is offered nothing to do with it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'masked': true,
        'subject': '•••',
        'subject_ar': '•••',
        'draft': answerDraft({'masked': true, 'paragraphs': <Json>[]}),
        'approval': askedApproval({'request_note': '•••'}),
      }),
      permissions: const ['legal.view'],
    );

    expect(page.says('The words of this answer are withheld from you.'), isTrue);
    expect(page.says('•••'), isFalse);
    for (final act in const ['Write', 'Ask for approval', 'Read it and decide', 'Withdraw it']) {
      expect(page.lines.contains(act), isFalse, reason: act);
    }
  });

  testWidgets('the list of approvals opens the words of a letter, and the letter itself', (
    tester,
  ) async {
    final row = approvalRequest()
      ..removeWhere((name, _) => const {'payload', 'events'}.contains(name));
    final page = await openLegalScreen(
      tester,
      LegalModule.approvals,
      answers: {
        ...aroundLetters,
        '/legal/approvals': {
          'data': [row],
          'meta': {'note': 'Approving does not carry it out.', 'pending': 1},
        },
        '/legal/approvals/19': {'data': approvalRequest(), 'meta': <String, dynamic>{}},
        _ours: ourLetter(),
      },
      permissions: _everything,
    );
    expect(page.says(r'\Models'), isFalse, reason: 'a reader is not shown the name of a class');

    await page.tap('Read and decide');
    expect(page.says('نرفق رخصتنا.'), isTrue);

    await page.tap('Open the letter');
    expect(page.says('Reply: Audited statements'), isTrue);
  });

  // ─── Arabic, and large text ───

  testWidgets('in Arabic nothing is left in English, turned round or cut, at large text', (
    tester,
  ) async {
    // The names of the company, as somebody wrote them, are in every page's head.
    const books = 'أرقامه من دفاتر First Trading.';
    void sound(LegalScreen page, Set<String> latin) {
      expect(page.driftingFigures(), isEmpty);
      expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
      expect(
        page.lines.where((line) => RegExp('[A-Za-z]{2}').hasMatch(line)).toSet().difference({
          books,
          ...latin,
        }),
        isEmpty,
      );
      expect(clippedIn(tester, find.byType(Scaffold).last), isEmpty);
    }

    final late = letterRow({'deadline': due('2026-12-18', -4), 'severity': 'critical'});
    sound(await _inbox(tester, letters([late], next: late), locale: 'ar', textScale: 1.5), {
      // The number of the letter, on the line of whom it is from.
      'طلب معلومات\nالسجل التجاري المثال، EX/2026/0412',
    });

    sound(
      await _open(
        tester,
        _theirs,
        letter({
          'requirements': [requirement()],
          'checklist': {
            'required': 1,
            'satisfied': 0,
            'missing': 0,
            'outstanding': 1,
            'complete': false,
          },
          'tasks': [
            task({'title': 'سؤال المدقق', 'assignee_name': 'موظف'}),
          ],
          'stated_amount': {'amount': '250.000', 'currency': 'KWD', 'decimals': 3},
          'next_deadline': {'correspondence_id': 1, 'deadline': due('2027-01-09', 18)},
          'timeline': [
            {...arrived, 'by': 'المالك'},
          ],
        }),
        locale: 'ar',
        textScale: 1.5,
      ),
      {
        ...['EX/2026/0412', '250.000 KWD'],
        // What is in Latin letters is what the letter itself says.
        ...['Please reply within 21 days of receipt.', 'Please provide the audited statements.'],
      },
    );

    final page = await _open(
      tester,
      _ours,
      ourLetter({
        'draft': answerDraft({'author': 'موظف'}),
        'approval': askedApproval({
          'may_decide': true,
          'requested_by': 'موظف',
          'request_note': null,
        }),
      }),
      locale: 'ar',
      textScale: 1.5,
      more: {
        '/legal/approvals/19': {
          'data': approvalRequest({
            'operation_label': 'إرسال مراسلة إلى جهة',
            'requested_by': 'موظف',
            'request_note': null,
          }),
          'meta': <String, dynamic>{},
        },
      },
    );
    sound(page, {'EX/2026/0412', 'Licence No: EX-1234567'});

    await page.tap('الكتابة');
    sound(page, {'Licence No: EX-1234567'});
  });
}
