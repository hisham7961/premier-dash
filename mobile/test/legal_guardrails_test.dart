/// The guardrails on a handset: what waits for a person, what each operation would meet and why, and
/// answering one.
///
/// Four things have to hold whatever else changes. A check that could not be read is never a page
/// with nothing waiting on it. Nothing is chosen for whoever answers. An agreement is sent with the
/// fingerprint of the words that were read. And writing a policy, putting one in force or ending one
/// is offered to whoever may and to nobody else; what is sent then is in
/// `legal_settings_test.dart`.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/legal/guardrail_why.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'layout_fit.dart';
import 'legal_guardrails.dart';
import 'legal_papers.dart';
import 'legal_screen.dart';

const _at = '/legal/guardrails';
const _one = '$_at/decisions/3';
const _approver = ['legal.view', 'legal.approve_actions'];
const _owner = [..._approver, 'legal.manage_settings', 'legal.manage_obligations'];

Future<LegalScreen> _page(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  String locale = 'en',
  List<String> permissions = _owner,
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.guardrails,
  answers: guardrailsAnswers(answers),
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

/// The page of one operation, or of one policy, opened as an alert opens it: by its address.
Future<LegalScreen> _record(
  WidgetTester tester,
  String address,
  Map<String, Object> answers, {
  String locale = 'en',
  List<String> permissions = _owner,
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.guardrails,
  answers: {'/legal/guardrail-vocabulary': vocabulary, ...answers},
  page: (auth, filters) => legalRecord(Uri.parse(address), auth, filters)!,
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

Future<LegalScreen> _decision(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  String locale = 'en',
  List<String> permissions = _owner,
  double textScale = 1,
}) => _record(
  tester,
  '$_one?entity=1',
  {_one: answer, ...more},
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

Future<LegalScreen> _policy(
  WidgetTester tester,
  Json answer, {
  Map<String, Object> more = const {},
  String locale = 'en',
  List<String> permissions = _owner,
  double textScale = 1,
}) => _record(
  tester,
  '$_at/policies/2',
  {'$_at/policies/2': answer, ...more},
  locale: locale,
  permissions: permissions,
  textScale: textScale,
);

List<Asked> _written(LegalScreen page) =>
    page.asked.where((request) => request.method != 'GET').toList();

/// The button at the foot of a sheet: pressed, it does nothing until there is something to do.
bool _ready(LegalScreen page, String label) =>
    page.tester.widget<ButtonStyleButton>(find.widgetWithText(FilledButton, label).last).enabled;

void main() {
  // ─── The page ───

  testWidgets('the page opens on what waits, and says what each operation would meet', (
    tester,
  ) async {
    final page = await _page(tester);

    expect(page.reads(['Operations waiting for a person', '1', 'The oldest has waited']), isTrue);
    expect(page.says('The oldest has waited since 18 Dec 2026, 14:38.'), isTrue);
    expect(
      page.reads(['Would wait for a person', 'Producing a file from a report', 'Files wait']),
      isTrue,
    );
    expect(
      page.reads(['Would go ahead', 'Moving a closing period forward', 'No policy']),
      isTrue,
      reason: 'an operation nothing covers is said to be covered by nothing',
    );
    expect(page.last('$_at/decisions').query['entity'], '1');

    // What it met of late stands with why it would meet what it would meet now.
    await page.tap('Would wait for a person');
    expect(page.says('In the last 30 days: Held 5, Released 2'), isTrue);
  });

  testWidgets('a check that could not be read is never a page with nothing waiting', (
    tester,
  ) async {
    var failing = true;
    final page = await _page(tester, answers: {'$_at/holds': (Asked _) => failing ? 500 : holds()});

    expect(page.says('Something went wrong'), isTrue);
    expect(page.says('Operations waiting for a person'), isFalse);
    expect(page.says('Files wait'), isTrue, reason: 'the policies were read and are shown');

    failing = false;
    await page.tap('Try again');
    expect(page.says('Operations waiting for a person'), isTrue);
  });

  testWidgets('where no policy covers anything the page says that the platform only advises', (
    tester,
  ) async {
    final page = await _page(
      tester,
      answers: {
        '/legal/entities/1/guardrails': nothingCovered(),
        '$_at/holds': holds([]),
        '$_at/policies': policies([]),
        '$_at/decisions': decisions([]),
      },
    );

    expect(page.reads(['No policy', 'Nothing is waiting for a person here.']), isTrue);
    expect(page.says('Where no policy is written the platform only advises.'), isTrue);
    expect(page.says('Operations waiting for a person'), isFalse);
    expect(page.says('Waiting for an answer'), isFalse);
    expect(page.says('Nothing has been recorded for this entity yet.'), isTrue);

    // There is nothing to explain, so there is nothing to open.
    await page.tap('Would go ahead');
    await page.tap('Moving a closing period forward');
    expect(find.byType(WhyScreen), findsNothing);
  });

  testWidgets('one reason stands over everybody it stopped, and other entities are kept apart', (
    tester,
  ) async {
    final page = await _page(
      tester,
      answers: {
        '$_at/holds': holds([
          waiting({'escalates_at': '2026-12-19T00:04:00Z'}),
          waiting({
            'id': 4,
            'what': both('Receivables ageing', 'أعمار الذمم المدينة'),
            'escalated': true,
          }),
          waiting(
            {
              'id': 5,
              'what': both('Financial summary', 'الملخص المالي'),
              'actor': {'id': 7, 'name': 'Example buyer'},
            },
            {'release': false, 'override': false, 'correct': false, 'own': true},
          ),
          waiting({
            'id': 6,
            'entity': otherEntity,
            'escalates_at': '2099-01-01T00:00:00Z',
            'actor': null,
            'made_by': 'schedule',
          }),
        ]),
      },
    );

    expect(page.times('holds this while an established breach'), 2, reason: 'one for each list');
    expect(page.times('A schedule'), 1, reason: 'another entity’s is not in this one’s list');
    expect(page.says('Was due to go to more people at 19 Dec 2026, 03:04.'), isTrue);
    expect(
      page.reads([
        'Receivables ageing',
        'Example clerk\nSince 18 Dec 2026, 14:38\nPut in front of more people.',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'Financial summary',
        'Example buyer\nSince 18 Dec 2026, 14:38\nSomebody else has to answer',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'Waiting for an answer in other entities',
        'Producing a file from a report\nThe policy “Files wait” holds this',
        'Invoice register',
        'Second Trading Company W.L.L.\nA schedule\nSince 18 Dec 2026, 14:38\n'
            'Goes to more people at 1 Jan 2099, 03:00 if nobody answers.',
      ]),
      isTrue,
    );
  });

  testWidgets('a policy that is not being applied is said first, and why', (tester) async {
    final page = await _page(
      tester,
      answers: {
        '/legal/entities/1/guardrails': standing({
          'policies_not_applied': [
            {
              'policy_id': 4,
              'version_number': 1,
              'title': 'No closing',
              'title_ar': 'لا إقفال',
              'reason': both('Its rule was withdrawn.', 'سُحبت القاعدة التي تستند إليها.'),
            },
          ],
        }),
        '$_at/holds': holds([], {
          'companies_without_an_entity': [
            {'id': 7, 'name': 'Loose Trading', 'name_ar': null},
          ],
        }),
      },
    );

    expect(page.reads(['No closing is not being applied', 'Its rule was withdrawn.']), isTrue);
    expect(
      page.says('A company matched to no legal entity is watched only. Loose Trading'),
      isTrue,
    );
  });

  testWidgets('a policy about this entity comes before the others, and one that is over is last', (
    tester,
  ) async {
    Json named(int id, String title, [Json over = const {}, Json about = const {}]) => policy({
      'id': id,
      'in_force': version({'title': title}),
      ...over,
    }, about);
    final page = await _page(
      tester,
      permissions: _approver,
      answers: {
        '$_at/policies': policies(
          [
            named(1, 'Over and done', {'state': 'ended'}),
            named(2, 'About another', const {}, {'entity': otherEntity}),
            named(3, 'About this one', {'proposed': proposal()}),
          ],
          {'may_write': false},
        ),
      },
    );

    await page.tap('Ended');
    final order = [
      for (final line in page.lines)
        if (const ['Over and done', 'About another', 'About this one'].contains(line)) line,
    ];
    expect(order, ['About this one', 'About another', 'Over and done']);
    expect(
      page.reads([
        'About this one',
        'Asks for a person: Producing a file from a report\n'
            'First Trading Company W.L.L.\n'
            'A change is waiting',
      ]),
      isTrue,
    );
    expect(page.says('Write a policy'), isFalse, reason: 'this reader writes none');
  });

  testWidgets('a policy says since when it is in force, where no change of it waits', (
    tester,
  ) async {
    final page = await _page(
      tester,
      permissions: _approver,
      answers: {
        '$_at/policies': policies([policy()], {'may_write': false}),
      },
    );

    expect(page.says('Since 8 Dec 2026'), isTrue);
  });

  testWidgets('what was decided is narrowed by asking the server, and widened again', (
    tester,
  ) async {
    final page = await _page(
      tester,
      answers: {
        '$_at/decisions': (Asked request) => request.query['effect'] == 'blocked'
            ? decisions([])
            : decisions([
                decision({'effect': 'released'}),
              ]),
      },
    );
    expect(page.reads(['What was decided', 'Filters', 'Invoice register', 'Released']), isTrue);

    await page.tap('Filters');
    await page.tap('Outcome');
    await page.tap('Refused');
    await page.tap('Apply');

    expect(page.last('$_at/decisions').query, containsPair('effect', 'blocked'));
    expect(page.last('$_at/decisions').query, containsPair('entity', '1'));
    expect(page.says('Nothing matches these filters.'), isTrue);

    await page.tester.tap(find.byTooltip('Clear'));
    await page.settle();
    expect(page.says('Nothing matches these filters.'), isFalse);
    expect(page.reads(['Invoice register', 'Released']), isTrue);
  });

  testWidgets('only what a decision can have found is offered to look for', (tester) async {
    final page = await _page(tester);
    await page.tap('Filters');
    await page.tap('What was found');

    expect(page.says('An established breach'), isTrue);
    expect(page.says('No proof on record'), isTrue);
    // What was only suggested is on no decision.
    expect(page.says('Only suggested'), isFalse);
  });

  // ─── Why ───

  testWidgets('an operation opens on the policy that speaks, over what, and why no other does', (
    tester,
  ) async {
    final page = await _page(
      tester,
      answers: {
        '/legal/entities/1/guardrails': standing({
          'operations': [
            {
              'operation': 'export.produce',
              'answers': [
                meets({
                  'softens_a_firmer_policy': true,
                  'considered': [
                    for (var id = 1; id <= 6; id++)
                      readRecord({
                        'id': id,
                        'since': '2026-11-0$id',
                        if (id == 1) ...{
                          'counted_as': 'evidence_missing',
                          'missing': ['proof_the_duty_was_met'],
                        },
                      }),
                  ],
                  'considered_total': 9,
                }),
              ],
              'decided': counts(),
            },
          ],
        }),
      },
    );
    await page.tap('Would wait for a person');
    expect(find.byType(WhyScreen), findsOneWidget);

    expect(
      page.reads([
        'Producing a file from a report',
        'First Trading',
        'Would wait for a person',
        'Put right what it names and close it with proof.',
        'If tried now',
        'Files wait',
        'Asks for a person',
        'It is the closest of the policies that cover this.',
        'An established breach',
      ]),
      isTrue,
    );
    expect(page.says('A firmer policy covers this too'), isTrue);
    expect(page.says('Not on record: Proof that the duty was met'), isTrue);
    expect(page.says('Risk register, Kuwait, records.example 2026.01.13'), isTrue);

    // Three of the six that came, then all of them, and how many more there were.
    expect(page.times('Incomplete records'), 3);
    expect(page.says('more records were read'), isFalse);
    await page.tap('Show all 6');
    expect(page.times('Incomplete records'), 6);
    expect(page.says('3 more records were read.'), isTrue);

    await page.tap('What the policy asks for, and what was there');
    expect(
      page.reads(['How severe', 'The policy asks for: High or worse\nThis operation']),
      isTrue,
    );
    expect(page.reads(['Any', 'Which operation']), isTrue, reason: 'what it leaves open is last');
    await page.tap('Policies that cover this and do not apply');
    expect(
      page.reads([
        'Say so',
        'Warns\nDoes not speak here, because the other one is closer to this entity.',
      ]),
      isTrue,
    );
  });

  testWidgets('a record that was read opens where it is kept, of the entity it belongs to', (
    tester,
  ) async {
    for (final (source, id, path) in const [
      ('risk', 7, '/legal/entities/1/risks/7'),
      ('obligation', 8, '/legal/obligations/8'),
    ]) {
      final page = await _page(
        tester,
        answers: {
          '/legal/entities/1/guardrails': standing({
            'operations': [
              {
                'operation': 'export.produce',
                'answers': [
                  meets({
                    'considered': [
                      readRecord({'id': id, 'source': source}),
                    ],
                  }),
                ],
                'decided': counts(),
              },
            ],
          }),
          // Whether they may see it is for that page to say.
          for (final asked in ['', '/history', '/penalty-estimates', '/evaluations'])
            '$path$asked': 404,
          '/legal/tasks/people': 404,
        },
      );
      await page.tap('Would wait for a person');
      page.asked.clear();
      await page.tap('Incomplete records');

      expect(page.asked.map((one) => one.path), contains(path), reason: source);
    }
  });

  // ─── One operation ───

  testWidgets('an operation is read from what was recorded, with what people did about it since', (
    tester,
  ) async {
    final page = await _decision(
      tester,
      opened(
        {
          'effect': 'released',
          'asked': null,
          'releases': [
            release(),
            release({
              'id': 9,
              'kind': 'correction',
              'granted_to': null,
              'standing': false,
              'revoked_at': '2026-12-22T08:30:00Z',
              'revoked_by': {'id': 1, 'name': 'Example owner'},
              'revoked_reason': 'The record was right after all.',
            }),
            release({'id': 10, 'kind': 'emergency', 'standing': false}),
          ],
        },
        const {'release': false, 'override': false, 'correct': false},
      ),
    );

    expect(page.reads(['Invoice register', 'Producing a file from a report']), isTrue);
    expect(
      page.reads([
        'The policy “Files wait” holds this while an established breach',
        'Put right what it names and close it with proof.',
      ]),
      isTrue,
    );
    expect(page.reads(['Period', '1 Nov 2026']), isTrue);
    expect(page.reads(['Format', 'XLSX', 'Who', 'Example clerk']), isTrue);

    expect(
      page.reads([
        'Override',
        'Still in effect',
        'The auditor is waiting for this file.',
        'Given by Example owner to Example clerk on 22 Dec 2026, 11:00, until 23 Dec 2026, 11:00.',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'Correction',
        'Taken back',
        'The auditor is waiting for this file.',
        'Given by Example owner to everybody on',
        'Taken back by Example owner on 22 Dec 2026, 11:30:',
        'The record was right after all.',
      ]),
      isTrue,
    );
    expect(page.reads(['Emergency release', 'Over']), isTrue);
    expect(page.times('Take it back'), 1, reason: 'only what still lasts can be taken back');
    expect(page.says('Answer'), isFalse, reason: 'there is nothing left to answer');
  });

  testWidgets('an operation that is not this reader’s to see is one that is not here', (
    tester,
  ) async {
    final page = await _decision(tester, 404);

    expect(page.says('Not here'), isTrue);
    expect(page.says('Something went wrong'), isFalse);
  });

  testWidgets('nothing is chosen for whoever answers, and only what they may do is offered', (
    tester,
  ) async {
    final page = await _decision(tester, opened());
    await page.tap('Answer');

    expect(page.says('Let it go ahead once'), isTrue);
    expect(page.says('Let this person through for a time'), isTrue);
    expect(page.says('The decision is wrong'), isTrue);
    expect(page.says('Do not let it go ahead'), isTrue);
    expect(page.says('while the check is not working'), isFalse, reason: 'the check worked');
    expect(_ready(page, 'Choose an answer'), isFalse);

    final own = await _decision(
      tester,
      opened(const {}, const {'release': false, 'override': false, 'correct': false, 'own': true}),
    );
    expect(own.lines, isNot(contains('Answer')));
    expect(own.says('Somebody else has to answer your own request.'), isTrue);
  });

  testWidgets(
    'what closes the one request stands before what reaches past it, and the chosen answer asks under itself',
    (tester) async {
      final page = await _decision(tester, opened());
      await page.tap('Answer');
      await page.tap('Let it go ahead once');

      final high = [
        for (final words in const [
          'Let it go ahead once',
          'Note',
          'Do not let it go ahead',
          'Beyond this one time',
          'Let this person through for a time',
          'The decision is wrong',
        ])
          tester.getTopLeft(find.text(words).last).dy,
      ];
      expect(high, [...high]..sort());

      // Somebody who may not answer the request reads no second heading over nothing.
      final other = await _decision(tester, opened(const {}, const {'release': false}));
      await other.tap('Answer');
      expect(other.says('Let it go ahead once'), isFalse);
      expect(other.says('What should happen'), isTrue);
      expect(other.says('Beyond this one time'), isFalse);
    },
  );

  testWidgets('letting one go ahead sends the fingerprint of what was read', (tester) async {
    var answered = false;
    final page = await _decision(
      tester,
      (Asked _) => opened({'effect': answered ? 'released' : 'held'}),
      more: {
        'POST /legal/approvals/31/approval': (Asked _) {
          answered = true;

          return {'data': <String, dynamic>{}};
        },
      },
    );
    await page.tap('Answer');
    await page.tap('Let it go ahead once');
    await page.enter('Note', 'Read with the auditor.');
    await page.tap('Let it go ahead');

    expect(_written(page).single.path, '/legal/approvals/31/approval');
    expect(_written(page).single.body, {
      'seen_digest': 'digest-31',
      'note': 'Read with the auditor.',
    });
    expect(page.says('Released. The person can go ahead now.'), isTrue);
    expect(page.asked.where((one) => one.path == _one), hasLength(2), reason: 'read again');
  });

  testWidgets('not allowing it closes the request, over the same words', (tester) async {
    final page = await _decision(
      tester,
      opened(),
      more: {
        'POST /legal/approvals/31/refusal': {'data': <String, dynamic>{}},
      },
    );
    await page.tap('Answer');
    await page.tap('Do not let it go ahead');
    await page.tap('Do not allow it');

    expect(_written(page).single.path, '/legal/approvals/31/refusal');
    expect((_written(page).single.body! as Json)['seen_digest'], 'digest-31');
  });

  testWidgets('a release that lasts needs a reason and an end, and says when that is', (
    tester,
  ) async {
    for (final (choice, act, path, longest) in const [
      ('Let this person through for a time', 'Let them through', '$_one/override', '7 days, until'),
      ('The decision is wrong', 'Correct it', '$_one/correction', '30 days, until'),
      (
        'Let it through while the check is not working',
        'Release in an emergency',
        '$_one/emergency-release',
        '24 hours, until',
      ),
    ]) {
      final page = await _decision(
        tester,
        opened(const {}, const {'emergency': true}),
        more: {
          'POST $path': {'data': release()},
        },
      );
      await page.tap('Answer');
      await page.tap(choice);
      await page.enter('Reason', 'Too short');
      await page.tap('Until when');
      final lengths = page.lines.where((line) => line.contains(', until ')).toList();
      expect(lengths.first, startsWith('1 hour, until'));
      expect(lengths.last, startsWith(longest), reason: 'no longer than the server allows');

      await page.tap(lengths[1]);
      await page.tap(act);
      expect(_written(page), isEmpty, reason: '$choice: a reason of nine letters');

      await page.enter('Reason', 'The auditor is waiting for this file.');
      await page.tap(act);
      expect(_written(page).single.path, path);
      expect(_written(page).single.body, {
        'reason': 'The auditor is waiting for this file.',
        'hours': 4,
      });
    }
  });

  testWidgets('an end chosen for one answer is not carried over to another', (tester) async {
    final page = await _decision(tester, opened(const {}, const {'emergency': true}));
    await page.tap('Answer');
    await page.tap('The decision is wrong');
    await page.enter('Reason', 'The auditor is waiting for this file.');
    await page.tap('Until when');
    await page.tap(page.lines.lastWhere((line) => line.startsWith('30 days, until')));

    await page.tap('Let it through while the check is not working');
    await page.tap('Release in an emergency');
    expect(_written(page), isEmpty, reason: 'thirty days are not an emergency');
    expect(page.says('This is needed first.'), isTrue);
  });

  testWidgets('an answer a policy itself holds is told why, and what was typed stays', (
    tester,
  ) async {
    final page = await _decision(
      tester,
      opened(),
      more: {
        'POST /legal/approvals/31/approval': (
          409,
          {
            'error': 'guardrail_held',
            'message': 'Held.',
            'guardrail': {
              'decision_id': 12,
              'effect': 'held',
              'reason_en': 'The policy “Two people” holds this.',
              'reason_ar': 'تعلّق سياسة «شخصان» هذه العملية.',
            },
          },
        ),
      },
    );
    await page.tap('Answer');
    await page.tap('Let it go ahead once');
    await page.enter('Note', 'Read with the auditor.');
    await page.tap('Let it go ahead');

    expect(page.says('The policy “Two people” holds this.'), isTrue);
    expect(find.text('Read with the auditor.'), findsOneWidget);
    expect(page.says('Released.'), isFalse);
  });

  testWidgets('whoever may, and nobody else, puts one that waits in front of more people', (
    tester,
  ) async {
    var asked = false;
    Json answer(Asked _) => opened({'escalates_at': '2099-01-01T00:00:00Z', 'escalated': asked});
    final page = await _decision(
      tester,
      answer,
      more: {
        'POST $_one/escalation': (Asked _) {
          asked = true;

          return {'data': <String, dynamic>{}};
        },
      },
    );
    expect(page.says('Goes to more people at 1 Jan 2099, 03:00 if nobody answers.'), isTrue);

    await page.tap('Ask more people');
    expect(_written(page).single.path, '$_one/escalation');
    expect(page.says('Put in front of more people.'), isTrue);
    expect(page.says('Ask more people'), isFalse, reason: 'they have been asked');

    asked = false;
    final reader = await _decision(tester, answer, permissions: const ['legal.view']);
    expect(reader.says('Goes to more people at'), isTrue);
    expect(reader.says('Ask more people'), isFalse);
  });

  testWidgets('a release is taken back for a reason, by whoever may', (tester) async {
    final answer = opened(
      {
        'effect': 'released',
        'asked': null,
        'releases': [release()],
      },
      const {'release': false, 'override': false, 'correct': false},
    );
    final page = await _decision(
      tester,
      answer,
      more: {
        'POST $_at/releases/8/revocation': {'data': <String, dynamic>{}},
      },
    );
    await page.tap('Take it back');
    await page.enter('Reason', 'Too short');
    await page.tap('Take it back');
    expect(_written(page), isEmpty);

    await page.enter('Reason', 'The file went to the wrong person.');
    await page.tap('Take it back');
    expect(_written(page).single.path, '$_at/releases/8/revocation');
    expect(_written(page).single.body, {'reason': 'The file went to the wrong person.'});

    final reader = await _decision(tester, answer, permissions: const ['legal.view']);
    expect(reader.says('Take it back'), isFalse);
  });

  // ─── One policy ───

  testWidgets('a policy says what it does, who wrote it, agreed to it and put it in force', (
    tester,
  ) async {
    final page = await _policy(tester, policyAnswer(policy()));

    expect(page.reads(['Files wait', 'In force', 'Asks for a person']), isTrue);
    expect(page.says('What it is about'), isTrue);
    expect(page.says('In force, 8 Dec 2026'), isTrue, reason: 'since when, before it is opened');
    await page.tap('State');
    expect(
      page.reads([
        '8 Dec 2026, 18:00',
        'Written',
        'Example officer',
        '8 Dec 2026, 19:00',
        'Agreed to',
        'Example owner',
        '8 Dec 2026, 20:00',
        'In force',
        'Example owner',
      ]),
      isTrue,
    );
    await page.tap('When something is missing or not working');
    expect(page.reads(['When the registers cannot be read', 'Ask for a person']), isTrue);
    expect(page.reads(['If nobody answers', 'More people are asked after 8 hours']), isTrue);
    expect(page.reads(['Whose operations', 'First Trading Company W.L.L.']), isTrue);
    expect(page.reads(['Severity of the breach', 'High or worse']), isTrue);
    expect(page.says('Changes'), isFalse, reason: 'nothing is proposed');

    for (final act in const ['Propose a change', 'End this policy']) {
      expect(page.says(act), isTrue, reason: act);
    }
    final reader = await _policy(
      tester,
      policyAnswer(policy(), const {'may_write': false}),
      permissions: _approver,
    );
    for (final act in const ['Propose a change', 'End this policy']) {
      expect(reader.says(act), isFalse, reason: act);
    }
  });

  testWidgets('the business a policy is about is said by its name, or by its code', (tester) async {
    for (final (activity, said) in [('Wholesale of tea', 'Wholesale of tea'), (null, '46.30')]) {
      final about = {'activity': activity, 'activity_code': '46.30'};
      final page = await _policy(tester, policyAnswer(policy(const {}, about)));

      expect(page.reads(['Activity', said]), isTrue);
      expect(page.times('46.30'), activity == null ? 1 : 0);
    }
  });

  testWidgets('a proposal is agreed to over its own words, with what changes marked', (
    tester,
  ) async {
    final proposed = proposal({
      'posture': 'block',
      'rationale': 'It happened twice.',
      'approval': {
        'id': 25,
        'status': 'pending',
        'needs': {'second_person': true, 'qualification': true},
      },
    });
    final page = await _policy(
      tester,
      policyAnswer(policy({'proposed': proposed})),
      more: {
        '/legal/approvals/25': request({'needs_a_stated_qualification': true}),
        'POST /legal/approvals/25/approval': {'data': <String, dynamic>{}},
      },
    );

    expect(page.says('Turning a refusal on waits for a qualified second person.'), isTrue);
    expect(page.reads(['Not agreed to yet', 'Not in force yet']), isTrue);
    expect(page.times('Changes'), 2, reason: 'what it does, and why it is needed');
    expect(
      page.reads([
        'What it does',
        'Changes',
        'In force now',
        'Asks for a person',
        'Proposed',
        'Refuses',
      ]),
      isTrue,
    );

    await page.tap('Agree');
    await page.tap('Agree');
    expect(_written(page), isEmpty, reason: 'who agrees says by what right');

    await page.enter('Your qualification to decide this', 'Chartered accountant');
    await page.tap('Agree');
    expect(_written(page).single.path, '/legal/approvals/25/approval');
    expect(_written(page).single.body, containsPair('seen_digest', 'digest-25'));
    expect(_written(page).single.body, containsPair('qualification', 'Chartered accountant'));
  });

  testWidgets('whoever proposed it waits for somebody else, and may take it back', (tester) async {
    final page = await _policy(
      tester,
      policyAnswer(
        policy({'state': 'waiting_for_approval', 'in_force': null, 'proposed': proposal()}),
      ),
      more: {
        '/legal/approvals/25': request({'may_decide': false, 'is_mine': true}),
        'POST /legal/approvals/25/withdrawal': {'data': <String, dynamic>{}},
      },
    );

    expect(page.says('You proposed it, so somebody else has to agree.'), isTrue);
    expect(page.says('Agree'), isFalse);
    expect(page.says('In force now'), isFalse, reason: 'there is nothing to compare it with');

    await page.tap('Withdraw it');
    await page.tap('Withdraw it');
    expect(_written(page).single.path, '/legal/approvals/25/withdrawal');
  });

  testWidgets('trying a policy asks about the days chosen, and claims nothing for what it is', (
    tester,
  ) async {
    final page = await _policy(
      tester,
      policyAnswer(policy({'proposed': proposal()})),
      more: {
        '/legal/approvals/25': request(),
        '$_at/versions/5/dry-run': trial({'not_listed': 1, 'different': 3}),
      },
    );
    expect(page.asked.where((one) => one.path.endsWith('dry-run')), isEmpty);

    await page.tap('Try it');
    expect(page.last('$_at/versions/5/dry-run').query['days'], '90');
    expect(page.says('Nothing was decided.'), isTrue);
    expect(page.reads(['Producing a file from a report', 'Would wait for a person']), isTrue);
    expect(page.says('12 operations were done. 3 of them would have ended differently.'), isTrue);
    expect(
      page.reads([
        'Producing a file from a report',
        'As things are: Would go ahead 12\n'
            'With this policy: Would wait for a person 2, Would go ahead 10',
        '12',
        'Done',
      ]),
      isTrue,
    );

    await page.tap('Which ones');
    expect(
      page.reads([
        'Invoice register',
        'Would wait for a person\nAs things are: Would go ahead\n10 Dec 2026',
      ]),
      isTrue,
    );
    expect(
      page.says('2 more are counted and not listed.'),
      isTrue,
      reason: 'three differ and one is listed',
    );

    await page.tap('365 days');
    expect(page.last('$_at/versions/5/dry-run').query['days'], '365');
  });

  testWidgets('a policy that cannot be applied or is over is neither tried nor said to speak', (
    tester,
  ) async {
    final broken = await _policy(
      tester,
      policyAnswer(
        policy({
          'state': 'cannot_run',
          'cannot_run_because': both('Its rule was withdrawn.', 'سُحبت القاعدة.'),
        }),
      ),
    );
    expect(broken.reads(['This policy is not being applied', 'Its rule was withdrawn.']), isTrue);
    expect(broken.says('Try it'), isFalse);

    final over = version({'id': 9, 'version_number': 3, 'ends_policy': true});
    final page = await _policy(
      tester,
      policyAnswer(
        policy({
          'state': 'ended',
          'in_force': over,
          'versions': [over, version()],
        }),
      ),
    );
    expect(page.reads(['Ended', 'Stops applying']), isTrue);
    expect(page.says('Try it'), isFalse);
  });

  // ─── In Arabic, and large ───

  testWidgets('in Arabic nothing is left in English, turned round or cut, at large text', (
    tester,
  ) async {
    void sound(LegalScreen page, Set<String> latin) {
      expect(page.driftingFigures(), isEmpty);
      expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
      expect(
        {
          for (final line in page.lines)
            for (final found in RegExp(r'[A-Za-z][A-Za-z. ]*[A-Za-z]').allMatches(line)) found[0]!,
        }.difference(latin),
        isEmpty,
      );
      expect(clippedIn(tester, find.byType(MaterialApp)), isEmpty);
    }

    // The books, the people and a rule go by the names somebody gave them.
    const names = {'First Trading', 'Example clerk', 'records.example'};
    sound(await _page(tester, locale: 'ar', textScale: 1.5), names);

    final page = await _decision(
      tester,
      opened({'escalates_at': '2026-12-19T00:04:00Z', 'releases': <Json>[]}),
      locale: 'ar',
      textScale: 1.5,
    );
    sound(page, {...names, 'XLSX'});
    await page.tap('الرد');
    await page.tap('السماح لهذا الشخص مدة محددة');
    sound(page, {...names, 'XLSX'});

    sound(
      await _policy(
        tester,
        policyAnswer(
          policy({
            'proposed': proposal({'posture': 'block', 'title_ar': 'الملفات تُرفض'}),
          }),
        ),
        more: {'/legal/approvals/25': request()},
        locale: 'ar',
        textScale: 1.5,
      ),
      {'Somebody should look first', 'Example officer', 'Example owner'},
    );
  });
}
