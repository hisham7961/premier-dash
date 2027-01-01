/// One duty on a handset: how it stands and why, and everything a person may do about it.
///
/// No act here sets a status. Evidence is recorded and decided on, somebody may ask for another
/// reading of it and give a reason, and what the status is afterwards is what the server says.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show FoldRow;
import 'package:premier_dashboard/ui/screens/legal/duty_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _duty = '/legal/obligations/12';
const _reads = ['legal.view'];
const _works = ['legal.view', 'legal.manage_obligations'];
const _approves = [..._works, 'legal.approve_actions'];

const _people = {
  'data': [
    {'id': 5, 'name': 'Fixture Clerk'},
    {'id': 6, 'name': 'Fixture Reviewer'},
  ],
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  List<String> permissions = _works,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Map<String, Object> more = const {},
}) async {
  final page = await openLegalScreen(
    tester,
    LegalModule.status,
    page: (auth, filters) => DutyScreen(
      desk: Desk(auth: auth, filters: filters, entity: const {'id': 1}),
      id: 12,
    ),
    answers: {_duty: answer, ...more},
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    brightness: brightness,
  );
  await _unfold(tester, page);

  return page;
}

/// Opens every line that holds more under it, so that a test reads all there is on the page. How the status came about is
/// asked for only by whoever opens it, and has a test of its own.
Future<void> _unfold(WidgetTester tester, LegalScreen page) async {
  final folds = find.byWidgetPredicate(
    (widget) =>
        widget is FoldRow &&
        !widget.isOpen &&
        !const {'How the status came about', 'كيف وصلت الحالة إلى هنا'}.contains(widget.name),
  );
  for (var at = 0; at < folds.evaluate().length; at++) {
    final name = find.descendant(of: folds.at(at), matching: find.byType(Text)).first;
    await tester.ensureVisible(name);
    await tester.pump();
    await tester.tap(name);
    await page.settle();
  }
}

/// Chooses a value of the list a field opens.
Future<void> _choose(LegalScreen page, String field, String value) async {
  await page.tap(field);
  await page.tap(value);
}

Object? _sent(LegalScreen page, String path) =>
    page.asked.lastWhere((one) => one.method == 'POST' && one.path == '$_duty/$path').body;

Map<String, dynamic> _judgement(String state, [Map<String, dynamic> over = const {}]) => {
  'id': 3,
  'state': state,
  'status': 'under_review',
  'overridden_from': 'at_risk',
  'reason': 'The authority confirmed the later date by telephone.',
  'requested_by': 'Fixture Clerk',
  'requested_at': '2026-12-20T09:00:00+00:00',
  'decided_by': state == 'awaiting' ? null : 'Fixture Reviewer',
  'decided_at': state == 'awaiting' ? null : '2026-12-21T09:00:00+00:00',
  'until': null,
  'ended_because': null,
  ...over,
};

void main() {
  testWidgets('a duty says how it stands, why, by when, and under which rule and text', (
    tester,
  ) async {
    final page = await _open(tester, dutyAnswer('under_review'), permissions: _reads);

    expect(page.says('Example return'), isTrue);
    expect(page.says('Kuwait, Q3 2026'), isTrue);
    expect(page.says('Under review'), isTrue);
    expect(page.says('Why it stands so.'), isTrue);
    expect(page.says('28 Dec 2026'), isTrue);
    expect(page.says('In 6 days'), isTrue);
    expect(page.reads(['Counted from', 'The end of the period, 30 Sep 2026']), isTrue);
    expect(page.reads(['Dated by', 'Example date rule, version 2026.2']), isTrue);
    expect(page.says('Moved from'), isFalse);
    expect(page.says('Version 2026.1. It rests on Article 7 of Example law'), isTrue);
    expect(page.says('Approved, and in force. Compared with the official text.'), isTrue);
  });

  testWidgets('a rule whose text moved or was not read in time says so', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'under_review',
        trust: {
          'verification': both('Nobody compared it.', 'لم يقارنه أحد.', 'unverified'),
          'is_stale': true,
          'has_undecided_change': true,
        },
      ),
      permissions: _reads,
    );

    expect(page.says('Nobody compared it.'), isTrue);
    expect(page.says('was not read in time'), isTrue);
    expect(page.says('changed'), isTrue);
  });

  testWidgets('a date that passed is late only while nothing shows that the duty was met', (
    tester,
  ) async {
    final late = {'due_on': '2026-12-13', 'is_overdue': true};
    final open = await _open(tester, dutyAnswer('at_risk', over: late), permissions: _reads);
    expect(open.says('9 days ago'), isTrue);

    final met = await _open(tester, dutyAnswer('compliant', over: late), permissions: _reads);
    expect(met.says('days ago'), isFalse);
  });

  testWidgets('a date its rule moved says from which day off, and one left there says so', (
    tester,
  ) async {
    final holiday = {
      ...both('Official holiday', 'عطلة رسمية', 'holiday'),
      'holiday': {'name': 'Example holiday', 'name_ar': 'عطلة المثال'},
    };
    final moved = {
      'due_day': {
        'day': both('Working day', 'يوم عمل', 'working'),
        'moved_from': {'on': '2026-12-27', 'day': holiday},
        'says': both('Its rule moves it.', 'تنقله قاعدته.', 'moved_on'),
      },
    };

    final page = await _open(tester, dutyAnswer('pending', over: moved), permissions: _reads);
    expect(page.says('Its rule moves it.'), isTrue);
    expect(page.reads(['Moved from', 'Example holiday, 27 Dec 2026']), isTrue);

    final arabic = await _open(
      tester,
      dutyAnswer('pending', over: moved),
      permissions: _reads,
      locale: 'ar',
    );
    expect(arabic.reads(['نُقل من', 'عطلة المثال، 27 ديسمبر 2026']), isTrue);

    final kept = await _open(
      tester,
      dutyAnswer(
        'pending',
        over: {
          'due_day': {
            'day': holiday,
            'moved_from': null,
            'says': both('Its rule does not say.', 'لا تقول قاعدته.', 'stays'),
          },
        },
      ),
      permissions: _reads,
    );
    expect(kept.says('Its rule does not say.'), isTrue);
    expect(kept.says('Moved from'), isFalse);
  });

  testWidgets('a duty with no date says why it has none, and what is missing', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'unknown',
        over: {
          'due_on': null,
          'missing': [
            missingPiece({
              'stops': 'date',
              'input': '',
              'fact_key': null,
              'why': both(
                'Its rule names no date.',
                'لا تذكر قاعدته موعداً.',
                'rule_names_no_date',
              ),
              'remediation': {
                ...both('Correct the rule.', 'صحّح القاعدة.', 'correct_the_rule'),
                'path': null,
              },
            }),
          ],
        },
      ),
      permissions: _reads,
    );

    expect(page.says('No date'), isTrue);
    expect(page.says('Its rule names no date.'), isTrue);
    expect(page.says('Correct the rule.'), isTrue);
    // Nothing on this phone leads to where a rule is written.
    expect(page.says('Open the'), isFalse);
  });

  testWidgets('whoever may only read is offered nothing to press that would be refused', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'under_review',
        over: {
          'evidence': [evidence(4, 'awaiting'), evidence(5, 'accepted')],
          'overrides': [_judgement('awaiting')],
        },
      ),
      permissions: _reads,
    );

    for (final act in [
      'Accept',
      'Refuse',
      'Record evidence',
      'Take back',
      'Approve',
      'Ask for another status',
      'Give it to somebody',
      'Close the duty',
    ]) {
      expect(page.lines, isNot(contains(act)));
    }
    expect(page.says('EX-RECEIPT-4'), isTrue, reason: 'what is on record is there to be read');
  });

  testWidgets('evidence is recorded with what it is, what it shows and where it comes from', (
    tester,
  ) async {
    var met = false;
    final page = await _open(
      tester,
      (Asked _) => dutyAnswer(met ? 'under_review' : 'pending'),
      more: {
        'POST $_duty/evidence': (Asked _) {
          met = true;

          return (201, <String, dynamic>{});
        },
      },
    );
    expect(page.says('Without accepted evidence a duty is never shown as met.'), isTrue);

    await page.tap('Record evidence');
    // Whoever types it in cannot say that the assistant read it, nor pass it off as a law.
    await page.tap('What it is');
    expect(page.says('Official text'), isFalse);
    await page.tap('Filing receipt');
    await page.enter('Reference', 'EX-2026-0042');
    await page.tap('Record it');

    expect(_sent(page, 'evidence'), {
      'kind': 'filing_receipt',
      'reference': 'EX-2026-0042',
      'shows': 'fulfilment',
      'provenance': 'observed',
    });
    expect(page.says('Under review'), isTrue, reason: 'the duty is read again after the act');
  });

  testWidgets('evidence that waits is accepted, or refused with a reason', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'under_review',
        over: {
          'evidence': [evidence(4, 'awaiting')],
        },
      ),
      more: {
        'POST $_duty/evidence/4/accept': <String, dynamic>{},
        'POST $_duty/evidence/4/reject': <String, dynamic>{},
      },
    );

    await page.tap('Refuse');
    await page.tap('Refuse');
    expect(
      page.asked.where((one) => one.method == 'POST'),
      isEmpty,
      reason: 'a refusal with no reason is not sent',
    );
    await page.enter('Reason', 'It is for another period.');
    await page.tap('Refuse');
    expect(_sent(page, 'evidence/4/reject'), {'reason': 'It is for another period.'});

    // Agreeing may be left unexplained.
    await page.tap('Accept');
    await page.tap('Accept');
    expect(_sent(page, 'evidence/4/accept'), isEmpty);
  });

  testWidgets('what was accepted is corrected by a new version, and while held only released', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'compliant',
        over: {
          'evidence': [evidence(4, 'accepted')],
        },
      ),
      more: {'POST $_duty/evidence': (201, <String, dynamic>{})},
    );

    await page.tap('Correct it');
    expect(page.says('The version on record is kept and marked as replaced.'), isTrue);
    await page.enter('Reference', 'EX-RECEIPT-4B');
    await page.tap('Record it');
    expect(_sent(page, 'evidence'), containsPair('replaces_id', 4));
    expect(_sent(page, 'evidence'), containsPair('reference', 'EX-RECEIPT-4B'));

    final held = await _open(
      tester,
      dutyAnswer(
        'compliant',
        over: {
          'evidence': [
            evidence(4, 'accepted', {'legal_hold': true, 'legal_hold_reason': 'A court asked'}),
          ],
        },
      ),
    );
    expect(held.says('Under legal hold'), isTrue);
    expect(held.lines, contains('Lift the hold'));
    expect(held.lines, isNot(contains('Correct it')));
    expect(held.lines, isNot(contains('Take back')));
  });

  testWidgets('a person who accepted their own evidence is named as both', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'compliant',
        over: {
          'evidence': [
            evidence(4, 'accepted', {'accepted_by_its_recorder': true}),
          ],
        },
      ),
      permissions: _reads,
    );

    expect(page.says('by the person who recorded it'), isTrue);
  });

  testWidgets('another status is asked for with a reason, and nobody can ask for "Compliant"', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer('at_risk'),
      more: {'POST $_duty/overrides': (201, <String, dynamic>{})},
    );

    await page.tap('Ask for another status');
    await page.tap('It should read');
    expect(page.lines, isNot(contains('Compliant')));
    // Nor for what it reads already: the word stands on the page and is not offered again.
    expect(page.times('At risk'), 1);
    await page.tap('Under review');
    await page.enter('Why', 'The authority confirmed the later date.');
    await page.tap('Ask for approval');

    expect(_sent(page, 'overrides'), {
      'judged_as': 'under_review',
      'override_reason': 'The authority confirmed the later date.',
    });
  });

  testWidgets(
    'a judgement is approved only by whoever may approve, and one is asked for at a time',
    (tester) async {
      final answer = dutyAnswer(
        'at_risk',
        over: {
          'overrides': [_judgement('awaiting')],
        },
      );
      final clerk = await _open(tester, answer);
      expect(clerk.says('"Under review" in place of "At risk"'), isTrue);
      expect(clerk.lines, isNot(contains('Approve')));
      expect(clerk.lines, isNot(contains('Ask for another status')));

      final page = await _open(
        tester,
        answer,
        permissions: _approves,
        more: {'POST $_duty/overrides/3/approve': <String, dynamic>{}},
      );
      await page.tap('Approve');
      expect(page.says('The duty will read "Under review"'), isTrue);
      await page.tap('Approve');
      expect(page.asked.map((one) => one.path), contains('$_duty/overrides/3/approve'));
    },
  );

  testWidgets('a judged status says who judged it, why, and what the record says', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'under_review',
        standing: {
          'worked_out_status': 'at_risk',
          'override': {
            'state': 'in_force',
            'status': 'under_review',
            'requested_by': 'Fixture Clerk',
            'decided_at': '2026-12-21T09:00:00+00:00',
            'reason': 'The authority confirmed the later date.',
            'until': '2027-01-15',
          },
        },
        over: {
          'overrides': [
            _judgement('in_force', {'until': '2027-01-15'}),
          ],
        },
      ),
    );

    expect(
      page.says(
        'Judged by Fixture Clerk on 21 Dec 2026: "The authority confirmed the later date."',
      ),
      isTrue,
    );
    expect(page.says('Worked out from the record it would read "At risk".'), isTrue);
    expect(page.lines, contains('End it'));
  });

  testWidgets('it is given only to somebody who may open it, and says how far along it is', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer('pending'),
      more: {
        '/legal/tasks/people': _people,
        'POST $_duty/assign': <String, dynamic>{},
        'POST $_duty/progress': <String, dynamic>{},
      },
    );
    expect(page.reads(['Held by', 'Nobody']), isTrue);

    await page.tap('Give it to somebody');
    await _choose(page, 'To', 'Fixture Clerk');
    await page.tap('Give it to somebody');
    expect(_sent(page, 'assign'), {'owner_id': 5});

    await page.tap('Say how far along it is');
    expect(page.says('It files nothing and changes no status.'), isTrue);
    await _choose(page, 'It is now', 'Handed in');
    await page.tap('Save');
    expect(_sent(page, 'progress'), {'lifecycle_state': 'submitted'});
  });

  testWidgets('somebody is asked to step in, and only the person asked can answer', (tester) async {
    Map<String, dynamic> call(int to) => {
      'id': 8,
      'raised_by': 'Fixture Clerk',
      'raised_to': 'Reader',
      'raised_to_id': to,
      'raised_at': '2026-12-20T09:00:00+00:00',
      'reason': 'The figures are not ready.',
      'answered_at': null,
      'answered_by': null,
    };

    final other = await _open(
      tester,
      dutyAnswer(
        'at_risk',
        over: {
          'escalations': [call(9)],
        },
      ),
    );
    expect(other.says('Fixture Clerk asked Reader to step in on 20 Dec 2026'), isTrue);
    expect(other.lines, isNot(contains('Answer that you are on it')));

    // The reader of these tests is user 1.
    final page = await _open(
      tester,
      dutyAnswer(
        'at_risk',
        over: {
          'escalations': [call(1)],
        },
      ),
      more: {'POST $_duty/escalations/8/answer': <String, dynamic>{}},
    );
    await page.tap('Answer that you are on it');
    await page.tap('Answer that you are on it');
    expect(page.asked.map((one) => one.path), contains('$_duty/escalations/8/answer'));
  });

  testWidgets('asking somebody to step in sends whom and why, and the work itself is handed on', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'at_risk',
        over: {
          'assignees': [
            {
              'task_id': 31,
              'kind': 'obligation_filing',
              'title': 'File the return',
              'name': 'Fixture Reviewer',
              'assigned_to': 6,
              'target_on': '2026-12-28',
              'may_hand_on': true,
            },
          ],
        },
      ),
      more: {
        '/legal/tasks/people': _people,
        'POST $_duty/escalate': <String, dynamic>{},
        'POST /legal/tasks/31/assignment': <String, dynamic>{},
      },
    );

    await page.tap('Ask somebody to step in');
    await page.tap('Ask them');
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);
    await _choose(page, 'To', 'Fixture Clerk');
    await page.enter('Reason', 'The figures are not ready.');
    await page.tap('Ask them');
    expect(_sent(page, 'escalate'), {'raised_to': 5, 'reason': 'The figures are not ready.'});

    await page.tap('Give to somebody else');
    await _choose(page, 'Who does it', 'Fixture Clerk');
    await page.tap('Give it to them');
    expect(page.asked.lastWhere((one) => one.path == '/legal/tasks/31/assignment').body, {
      'assigned_to': 5,
    });
  });

  testWidgets('closing needs a reason and says that it is not the same as meeting the duty', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer('at_risk'),
      more: {'POST $_duty/close': <String, dynamic>{}},
    );

    await page.tap('Close the duty');
    expect(page.says('It does not say that the duty was met.'), isTrue);
    await page.enter('Reason', 'The branch was closed.');
    await page.tap('Close the duty');
    expect(_sent(page, 'close'), {'reason': 'The branch was closed.'});

    final closed = await _open(
      tester,
      dutyAnswer(
        'at_risk',
        over: {'lifecycle_state': 'closed', 'closure_reason': 'The branch was closed.'},
      ),
    );
    expect(closed.says('The branch was closed.'), isTrue);
    expect(closed.lines, isNot(contains('Give it to somebody')));
    expect(closed.lines, isNot(contains('Record evidence')));
  });

  testWidgets('what the server refuses is said in its own words, and what was typed stays', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer('at_risk'),
      more: {
        'POST $_duty/close': (
          422,
          {
            'message': 'The obligation could not be closed.',
            'refusals': [both('Two people are needed for this.', 'يلزم شخصان لذلك.', 'needs_two')],
          },
        ),
      },
    );

    await page.tap('Close the duty');
    await page.enter('Reason', 'The branch was closed.');
    await page.tap('Close the duty');

    expect(page.says('Two people are needed for this.'), isTrue);
    expect(find.text('The branch was closed.'), findsOneWidget);
  });

  testWidgets('an old answer is worked out again from what was kept with it', (tester) async {
    final page = await _open(
      tester,
      dutyAnswer('at_risk'),
      permissions: _reads,
      more: {
        '$_duty/evaluations': {
          'data': [
            {
              'id': 31,
              'status': 'pending',
              'because': both('Its date is still to come.', 'لم يحن موعده بعد.', 'still_to_come'),
              'judged_on': '2026-11-02',
              'cause': 'scheduled',
              'caused_by': null,
              'evaluated_at': '2026-11-02T02:00:00+00:00',
            },
          ],
        },
        '$_duty/evaluations/31/replay': {
          'data': {'said': both('The same rule still gives it.', 'ما زالت القاعدة تعطيه.')},
        },
      },
    );
    expect(page.asked.map((one) => one.path), isNot(contains('$_duty/evaluations')));

    await page.tap('How the status came about');
    expect(page.says('Pending, as of 2 Nov 2026'), isTrue);
    expect(page.says('Its date is still to come.'), isTrue);

    await page.tap('Work it out again');
    expect(page.says('The same rule still gives it.'), isTrue);
  });

  testWidgets('a duty that is not there, or not theirs to see, says so', (tester) async {
    final page = await _open(tester, 404);

    expect(page.says('This duty is not here'), isTrue);
    expect(page.says('It may belong to another legal entity'), isTrue);
  });

  testWidgets('in Arabic a duty is Arabic, with Western digits that stay where they belong', (
    tester,
  ) async {
    final page = await _open(
      tester,
      dutyAnswer(
        'under_review',
        over: {
          'is_overdue': true,
          'due_on': '2026-12-13',
          'evidence': [
            evidence(4, 'awaiting', {'reference': 'إيصال 4', 'recorded_by': 'كاتب المثال'}),
          ],
          'overrides': [
            _judgement('awaiting', {
              'reason': 'أكدت الجهة الموعد اللاحق.',
              'requested_by': 'كاتب المثال',
            }),
          ],
          'contributions': <dynamic>[],
        },
      ),
      locale: 'ar',
      permissions: _approves,
    );

    expect(page.says('إقرار المثال'), isTrue);
    expect(page.says('قيد المراجعة'), isTrue);
    expect(page.says('منذ 9 أيام'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(page.lines.where((line) => RegExp(r'[A-Za-z]{3,}').hasMatch(line)), isEmpty);
  });

  for (final locale in ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('it fits a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        await _open(
          tester,
          dutyAnswer(
            'under_review',
            over: {
              'evidence': [evidence(4, 'awaiting'), evidence(5, 'accepted')],
              'overrides': [_judgement('awaiting')],
            },
          ),
          locale: locale,
          textScale: 1.5,
          brightness: brightness,
          permissions: _approves,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      });
    }
  }

  testWidgets('a duty recorded from a paper says which in the reader’s language, and leads to it', (
    tester,
  ) async {
    Map<String, dynamic> byHand(Map<String, dynamic> over) => dutyAnswer(
      'pending',
      over: {
        'origin': 'manual',
        'recorded_by': 'Fixture Clerk',
        'manual_provenance': 'Renewal of document 37, version 1.',
        'contributions': <dynamic>[],
        ...over,
      },
    );
    final from = byHand({
      'came_from': {
        'en': 'It rests on document 37, which ends on 28 February 2027.',
        'ar': 'يستند إلى المستند رقم 37، وآخر يوم فيه 28 فبراير 2027.',
        'link': '/legal/documents/37?entity=1',
      },
    });

    final page = await _open(
      tester,
      from,
      // Where the page leads. What is on the paper is the paper's own test.
      more: {
        for (final path in [
          '/legal/entities/1/documents/37',
          '/legal/document-vocabulary',
          '/legal/authorities',
          '/legal/jurisdictions',
        ])
          path: 404,
      },
    );
    expect(page.says('Renewal of document 37'), isFalse, reason: 'the stored note repeats it');
    await page.tap('It rests on document 37, which ends on 28 February 2027.');
    expect(page.asked.any((one) => one.path == '/legal/entities/1/documents/37'), isTrue);

    final arabic = await _open(tester, from, locale: 'ar');
    expect(arabic.says('يستند إلى المستند رقم 37، وآخر يوم فيه 28 فبراير 2027.'), isTrue);
    expect(arabic.says('Renewal'), isFalse);

    // One read off the company's own record was recorded by nobody, and no empty name is printed.
    final read = await _open(
      tester,
      byHand({
        'recorded_by': null,
        'came_from': {
          'en': 'It rests on a licence on the company\'s own record.',
          'ar': 'يستند إلى ترخيص في سجل الشركة.',
          'link': '/legal/entities/1',
        },
      }),
    );
    expect(read.says('It rests on a licence on the company\'s own record.'), isTrue);
    expect(read.says('Recorded by'), isFalse);

    // What a person wrote about it is shown as they wrote it.
    final said = await _open(
      tester,
      byHand({'came_from': null, 'manual_provenance': 'Asked for by the landlord.'}),
    );
    expect(said.says('Asked for by the landlord.'), isTrue);
  });
}
