/// How a company is governed, on a handset. What a body decided and what an authority did about it
/// are two things, and no word on these pages lets the first stand for the second. Whoever asks for
/// one to be put on record and whoever agrees to it are two people.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show ExpansionTile;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

const _at = '/legal/entities/1';

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Map<String, Object> answers, {
    Json company = const {},
    List<String> then = const [],
    String locale = 'en',
    double textScale = 1,
    Brightness brightness = Brightness.light,
    List<String> permissions = writer,
  }) => openCompany(
    tester,
    answers,
    module: LegalModule.governance,
    company: company,
    then: then,
    locale: locale,
    textScale: textScale,
    brightness: brightness,
    permissions: permissions,
  );

  final registered = actOf({
    'id': 72,
    'kind': 'constitutional_amendment',
    'title': 'Move the registered address',
    'title_ar': 'تغيير العنوان المسجَّل',
    'effect': {
      'state': 'registered',
      ...said('An authority has registered this.', 'سجلته جهة رسمية.'),
    },
    'registrations': [proofOf()],
  });

  group('What a decision is said to be', () {
    testWidgets('one on record here is not called registered', (tester) async {
      final page = await open(tester, recordOf(acts: [actOf()]));
      page.inOrder(['Decisions', 'Appoint a representative', 'On record here']);

      await page.tap('Appoint a representative');
      expect(page.says('This is our own record of a decision'), isTrue);
      expect(page.lines.join(' '), isNot(contains('Registered')));
      expect(page.says('Not registered'), isFalse, reason: 'nobody expects it to be');
    });

    testWidgets('and in Arabic it does not carry the word for registered', (tester) async {
      final page = await open(tester, recordOf(acts: [actOf()]), locale: 'ar');
      page.inOrder(['القرارات', 'تعيين ممثل', 'مدوَّن هنا']);

      await page.tap('تعيين ممثل');
      expect(page.says('هذا تدويننا لقرار'), isTrue);
      // The word for registered with an authority, on a decision none has registered.
      expect(page.lines.where((line) => line.contains('مسجَّل')), isEmpty);
    });

    testWidgets('one that waits for the registrar says that it waits', (tester) async {
      final page = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'effect': {'state': 'awaiting_registration', ...said('It has no effect in law yet.')},
            }),
          ],
        ),
      );

      page.inOrder(['Appoint a representative', 'Not registered yet']);
    });

    testWidgets('one an authority registered names the authority and its proof', (tester) async {
      final page = await open(tester, recordOf(acts: [registered]));
      page.inOrder(['Move the registered address', 'Registered by the authority']);

      await page.tap('Move the registered address');
      page.inOrder(['What the authority did', 'Registered with Example Registry', '2 Jun 2026']);
      await page.tap('Registered with Example Registry');
      page.inOrder(['Filed on', '20 May 2026', 'Its number there', 'EXAMPLE-REF-1']);
    });

    testWidgets('a proof that was taken back does not stand', (tester) async {
      final page = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'registrations': [
                proofOf({
                  'withdrawn_at': '2026-07-01T09:00:00Z',
                  'withdrawal_reason': 'Copied from another filing',
                }),
              ],
            }),
          ],
        ),
        then: ['Appoint a representative'],
      );

      expect(page.says('Nothing an authority did about it is on record here.'), isTrue);
      expect(page.says('Registered with'), isFalse);

      await page.tap('1 earlier record');
      page.inOrder(['Registered with Example Registry', 'Taken back']);
    });

    testWidgets('a duty to register that nobody has settled is not a no', (tester) async {
      Future<LegalScreen> read(String requirement) => open(
        tester,
        recordOf(
          acts: [
            actOf({
              'registrations': [
                proofOf({'outcome': 'filed', 'registered_on': null, 'requirement': requirement}),
              ],
            }),
          ],
        ),
        then: ['Appoint a representative', 'Filed, no answer yet'],
      );

      final unknown = await read('unknown');
      expect(unknown.says('Nobody has established whether it has to be registered'), isTrue);
      expect(unknown.says('does not have to be registered'), isFalse);
      expect((await read('required')).says('It has to be registered'), isTrue);
    });

    testWidgets('a term is the decision\u2019s own and not an effect in law', (tester) async {
      final page = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'kind': 'delegation_of_authority',
              'operative_from': '2026-06-01',
              'operative_to': '2027-05-31',
            }),
          ],
        ),
        then: ['Appoint a representative'],
      );

      // The day it ends leads, and the day it began stands under it.
      page.inOrder(['Its term ends', '31 May 2027', 'Its term begins', '1 Jun 2026']);
      expect(page.lines.join(' '), isNot(matches(RegExp('in force|in effect'))));
    });

    testWidgets('one that takes an authority back names it, and each opens the other', (
      tester,
    ) async {
      final given = actOf({
        'id': 81,
        'kind': 'signatory_authority',
        'title': 'Signs for the branch',
        'operative_from': '2024-01-10',
        'operative_to': '2026-12-31',
      });
      final back = actOf({
        'id': 82,
        'kind': 'authority_revocation',
        'title': 'No longer signs',
        'operative_from': '2024-06-15',
        'supersedes': given,
      });
      final page = await open(
        tester,
        recordOf(
          acts: [
            back,
            {...given, 'ended_by': back},
          ],
        ),
        then: ['No longer signs'],
      );
      // A row is named by the other decision, and says under it how the two are connected.
      page.inOrder(['First day without it', '15 Jun 2024', 'Signs for the branch', 'Takes back']);
      expect(page.says('Its term begins'), isFalse, reason: 'what ends one has no term');

      await page.tap('Signs for the branch');
      page.inOrder(['Its term begins', 'Its term ends', 'No longer signs', 'Taken back by']);
    });

    testWidgets('every kind, body and state is a word and never a key', (tester) async {
      final kinds = [
        ('incorporation', 'recorded', 'On record here'),
        ('share_transfer', 'drafted', 'Draft'),
        ('name_change', 'superseded', 'Replaced'),
      ];
      final page = await open(
        tester,
        recordOf(
          acts: [
            for (final (index, (kind, state, word)) in kinds.indexed)
              actOf({
                'id': index + 1,
                'kind': kind,
                'title': 'Decision ${index + 1}',
                'record_state': state,
                'stage': {'key': state, ...called(word)},
              }),
          ],
        ),
      );

      page.inOrder(['Formation of the company', 'Transfer of shares', 'Change of name']);
      for (final (kind, _, word) in kinds) {
        expect(page.says(word), isTrue);
        expect(page.says(kind), isFalse);
      }
      expect(page.lines.where((line) => line.contains('_') || line.contains('legal.')), isEmpty);

      await page.tap('Decision 1');
      page.inOrder(['Decided by', 'The board', 'How it was decided', 'At a meeting']);
    });

    testWidgets('one that names people keeps its shape and gives up no word of them', (
      tester,
    ) async {
      final page = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'kind': 'share_transfer',
              'sensitive': true,
              'masked': true,
              'title': null,
              'title_ar': null,
            }),
          ],
        ),
      );
      page.inOrder(['Title withheld', 'On record here', 'Transfer of shares, 12 May 2026']);

      await page.tap('Title withheld');
      expect(page.says('Its details are withheld.'), isTrue);
      page.inOrder(['Decided on', '12 May 2026']);
    });
  });

  group('What a decision says', () {
    testWidgets('its details carry their currency, and its changes the name of what they change', (
      tester,
    ) async {
      final page = await open(
        tester,
        recordOf(
          facts: [
            holding('Owner One', '60', {'id': 501}),
          ],
          acts: [
            actOf({
              'details': [
                fieldOf('declared_amount', 'Amount declared', 'amount', {'value': '12500.75'}),
                fieldOf('currency', 'Currency', 'currency', {'value': 'KWD'}),
                fieldOf('changes', 'What it changes', 'changes', {
                  'choices': [
                    {'key': 'name', ...called('The name')},
                  ],
                  'value': [
                    {'field': 'name', 'to': 'Example Trading'},
                  ],
                }),
              ],
              'meeting': {
                'held_on': '2026-05-12',
                'notice_on': null,
                'notice_days': null,
                'represented': {'percentage': '60.000000', 'because': null},
                'quorum': {
                  ...said('Whether there was a quorum is not known'),
                  'because': said('No approved rule says how many it takes.'),
                },
                'notice': {
                  ...said('Whether notice was given in time is not known'),
                  'because': said('No approved rule says how much notice is needed.'),
                },
                'attendance': [
                  {
                    'name': null,
                    'holding': holding('Owner One', '60', {'id': 501}),
                    'percentage': '60.000000',
                    'represented_by': 'Example Attorney',
                  },
                ],
              },
            }),
          ],
        ),
        then: ['Appoint a representative'],
      );

      page.inOrder(['Amount declared', '12,500.75 KWD', 'What it changes']);
      expect(page.says('The name: Example Trading'), isTrue);
      expect(page.lines, isNot(contains('Currency')));
      page.inOrder(['Shares represented', '60%', 'Were enough shares present?']);
      page.inOrder([
        'Whether there was a quorum is not known',
        'No approved rule says how many it takes.',
      ]);
      page.inOrder(['Present', 'Owner One', 'represented by Example Attorney', '60%']);
    });

    testWidgets('what it replaced opens on its own page', (tester) async {
      final page = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'supersedes': {'id': 72, ...registered}..remove('registrations'),
            }),
            registered,
          ],
        ),
        then: ['Appoint a representative'],
      );
      page.inOrder(['Connected with it', 'Move the registered address', 'Replaces']);

      await page.tap('Move the registered address');
      expect(page.says('An authority has registered this.'), isTrue);
    });
  });

  group('Where the company stands', () {
    const noMove = 'no_lifecycle_act_for_this_move';
    Json held(List<String> problems) => {'ready': false, 'act_id': null, 'problems': problems};

    testWidgets('one with nothing behind its existence says so, and why', (tester) async {
      final page = await open(
        tester,
        recordOf(standing: standingOf(problems: ['no_authority_has_registered_it'])),
      );

      page.inOrder([
        'The proof that it was formed is not on record',
        'No authority is on record as having registered it.',
      ]);
    });

    testWidgets('one reason that holds for every change of standing is said once', (tester) async {
      final page = await open(
        tester,
        recordOf(
          standing: standingOf(
            moves: {
              for (final status in ['active', 'dormant', 'suspended', 'liquidating', 'dissolved'])
                status: held([noMove]),
            },
          ),
        ),
      );

      await page.tap('Changes of standing it could make');
      expect(page.times('No decision on record names such a change.'), 1);
      expect(page.says('Dormant'), isFalse);
    });

    testWidgets('two reasons are each said of what they hold for', (tester) async {
      final page = await open(
        tester,
        recordOf(
          standing: standingOf(
            moves: {
              'dormant': held([noMove]),
              'suspended': held([noMove]),
              'dissolved': held(['a_dissolution_needs_the_registrar_and_not_only_the_board']),
              'liquidating': {'ready': true, 'act_id': 3, 'problems': <String>[]},
            },
          ),
        ),
      );

      await page.tap('Changes of standing it could make');
      page.inOrder([
        'Changes of standing it could make',
        'In liquidation',
        'A decision on record names this.',
        'Dormant and Suspended',
        'No decision on record names such a change.',
        'Dissolved',
        'A company is dissolved when the registrar strikes it off',
      ]);
    });

    testWidgets('one nobody has formed has no standing to change', (tester) async {
      final planned = {'kind': 'planned', 'source': 'planned', 'company_links': <Json>[]};
      final page = await open(
        tester,
        recordOf(
          company: planned,
          standing: standingOf(
            problems: ['no_incorporation_act'],
            moves: {
              'dormant': held([noMove]),
            },
          ),
        ),
        company: planned,
      );

      expect(page.says('Changes of standing'), isFalse);
      expect(page.says('Active'), isFalse);
      expect(page.says('Planned company'), isTrue);
    });
  });

  group('Who owns it, who may sign and what it is licensed for', () {
    final owners = [holding('Owner One', '60.000000'), holding('Owner Two', '25.000000')];
    final signer = authorityOf();

    testWidgets('each owner carries a per-cent sign, and what is not known is said', (
      tester,
    ) async {
      final page = await open(
        tester,
        recordOf(
          ownership: {
            'state': 'incomplete',
            'classes': [classOf('incomplete', '85', '15', owners)],
          },
        ),
      );

      expect(page.says('85% of the company is recorded. Who holds the other 15%'), isTrue);
      page.inOrder(['Owner One', '60%', 'Owner Two', '25%']);
      expect(page.lines, isNot(contains('60')));
    });

    testWidgets('who may sign says how, up to what, and opens nothing here', (tester) async {
      final page = await open(tester, recordOf(authorities: [signer]), then: ['Example Director']);

      expect(page.says('It gives nobody access to this platform.'), isTrue);
      page.inOrder(['Covers', 'All contracts', 'Signs', 'Together with somebody else']);
      page.inOrder(['Together with', 'Example Chair', 'Up to', '5,000 KWD']);
    });

    testWidgets('a licence says the day it ends, and one that is over is not listed', (
      tester,
    ) async {
      Json held(String name, String on, String state) => factOf(
        'licence',
        {'label': name, 'expires_on': on},
        {
          'state': state,
          'expiry': {'on': on, 'state': 'current'},
        },
      );
      final page = await open(
        tester,
        recordOf(
          kinds: [licence],
          facts: [
            held('Trade licence', '2099-01-31', 'in_force'),
            held('Old licence', '2020-01-31', 'ended'),
          ],
        ),
      );

      page.inOrder(['Licences and certificates', 'Trade licence', 'Valid until 31 Jan 2099']);
      expect(page.says('Old licence'), isFalse);
    });

    testWidgets('withheld owners and signatories keep their place', (tester) async {
      final page = await open(
        tester,
        recordOf(
          ownership: {'withheld': true, 'state': 'withheld'},
          authorities: [
            {...signer, 'holder': null, 'role': null, 'scope': null, 'masked': true},
          ],
        ),
      );

      expect(page.says('Who owns it is withheld.'), isTrue);
      page.inOrder(['Who may sign for it', 'Name withheld', 'May sign']);
    });

    testWidgets('who may not sign yet is told so, with a name and without', (tester) async {
      final coming = {
        ...signer,
        'state': 'not_yet',
        'state_name': called('Not in force yet', 'لم يسرِ بعد'),
      };
      final named = await open(tester, recordOf(authorities: [coming]));
      named.inOrder(['Who may sign for it', 'Example Director', 'Not in force yet', 'May sign']);

      final withheld = await open(
        tester,
        recordOf(
          authorities: [
            {...coming, 'holder': null, 'role': null, 'scope': null, 'masked': true},
          ],
        ),
      );
      withheld.inOrder(['Who may sign for it', 'Name withheld', 'Not in force yet', 'May sign']);
    });

    testWidgets('who may no longer sign is not listed with those who may', (tester) async {
      final over = {
        ...signer,
        'holder': 'Example Treasurer',
        'to': '2025-01-31',
        'state': 'ended',
        'state_name': called('Ended', 'انتهى'),
      };
      final page = await open(tester, recordOf(authorities: [over, signer]));

      page.inOrder(['Who may sign for it', 'Example Director', 'May sign', '1 earlier record']);
      expect(page.says('Not in force yet'), isFalse, reason: 'one may sign and the other did');
      expect(page.says('Example Treasurer'), isFalse);

      await page.tap('1 earlier record');
      page.inOrder(['1 earlier record', 'Example Treasurer', 'Ended']);
    });
  });

  group('What the page asks and offers', () {
    testWidgets('it opens with the record, and asks for no form before somebody writes', (
      tester,
    ) async {
      final page = await open(tester, recordOf(acts: [registered]));
      expect(
        {for (final one in page.asked) one.path},
        {
          '/legal/entities',
          '$_at/governance-standing',
          '$_at/ownership',
          '$_at/authorities',
          '$_at/facts',
          '/legal/fact-keys',
          '$_at/governance-acts',
        },
      );
      expect(page.asked.expand((one) => one.query.keys), isNot(contains('companies')));
      expect(page.asked.map((one) => one.method).toSet(), {'GET'});
    });

    testWidgets('what may be done is offered only to whoever may do it', (tester) async {
      const byAWriter = {
        'Write down a decision',
        'Take this authority back',
        'Ask for approval',
        'Change',
        'Delete the draft',
        'Write one that replaces it',
        'Take this decision back',
        'Enter an answer',
      };
      // What an authority did is taken back only by somebody who may also say that it did it.
      const byAnApprover = {...byAWriter, 'Take this answer back'};

      for (final (permissions, offered) in [
        (const ['legal.view', 'legal.view_sensitive_parties'], const <String>{}),
        (writer, byAWriter),
        (trusted, byAnApprover),
      ]) {
        final seen = <String>{};
        for (final then in const [
          ['Example Director'],
          ['Appoint a representative'],
          ['Move the registered address', 'Registered with Example Registry'],
        ]) {
          final page = await open(
            tester,
            recordOf(authorities: [authorityOf()], acts: [draftOf(), registered]),
            permissions: permissions,
            then: then,
          );
          seen.addAll(page.lines);
          expect(page.written, isEmpty);
        }

        expect(seen.intersection(byAnApprover), offered, reason: '$permissions');
      }
    });

    testWidgets('one part that is refused says so, and the others stand', (tester) async {
      final page = await open(tester, {
        ...recordOf(acts: [registered]),
        '$_at/ownership': 403,
      });

      expect(page.says('Not permitted'), isTrue);
      expect(page.says('Nobody has recorded who owns this company.'), isFalse);
      expect(page.says('Move the registered address'), isTrue);
    });

    testWidgets('with no legal entity it is a page that says so, and asks for no register', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.governance,
        answers: const {},
        entities: const {
          'data': <Json>[],
          'meta': {'registered': 0, 'planned': 0},
        },
      );

      expect(page.says('No legal entity'), isTrue);
      expect(page.asked.map((one) => one.path), everyElement('/legal/entities'));
    });
  });

  group('A decision that is written down', () {
    // Any decision is begun beside the decisions. Lower down, who may sign has a button of the same words for its own kinds.
    Future<void> writeOne(LegalScreen page, List<String> then) async {
      await page.tester.tap(find.text('Write down a decision').first);
      await page.settle();
      for (final press in then) {
        await page.tap(press);
      }
    }

    const acts = '$_at/governance-acts';
    const title = 'Appoint a representative';

    testWidgets('is a draft first, and opens on its own page', (tester) async {
      final page = await open(tester, {
        ...recordOf(),
        'POST $acts': (201, {'data': draftOf()}),
        '$acts/71': {'data': draftOf()},
      });
      await writeOne(page, const ['Another decision', 'Save the draft']);
      expect(page.says('Still needed: Title, in English, Decided by'), isTrue);
      expect(page.written, isEmpty);

      await page.enter('Title, in English', title);
      for (final press in ['Decided by', 'The board', 'How it was decided', 'At a meeting']) {
        await page.tap(press);
      }
      await page.day('Decided on', '12/01/2026');
      await page.enter('What was decided', 'Somebody to speak for the company in Kuwait');
      await page.tap('Save the draft');

      expect(page.sent(acts), {
        'title': title,
        'decided_by_body': 'board',
        'decision_mode': 'meeting',
        'decided_on': '2026-12-01',
        'kind': 'resolution_other',
        'particulars': {'business': 'Somebody to speak for the company in Kuwait'},
      });
      page.inOrder([title, 'Another decision', 'A draft. It decides nothing.', 'Ask for approval']);
    });

    testWidgets('asks first for what decides, and names what can be added later', (tester) async {
      final page = await open(tester, {
        ...recordOf(),
        'POST $acts': (201, {'data': draftOf()}),
        '$acts/71': {'data': draftOf()},
      });
      await writeOne(page, const ['Another decision']);
      expect(page.says('What can be added later'), isTrue);
      expect(page.says('Title, in Arabic, number in the minutes'), isTrue);

      await page.enter('Title, in English', title);
      for (final press in ['Decided by', 'The board', 'How it was decided', 'At a meeting']) {
        await page.tap(press);
      }
      await page.day('Decided on', '12/01/2026');
      await page.enter('What was decided', 'Somebody to speak for the company in Kuwait');
      await page.tap('What can be added later');
      await page.enter('Number in the minutes', 'B-7');
      await page.tap('What can be added later');
      expect(
        page.says('Number in the minutes: B-7'),
        isTrue,
        reason: 'it is read with the line shut',
      );
      await page.tap('Save the draft');

      expect(page.sent(acts), containsPair('minute_reference', 'B-7'));
    });

    testWidgets('of a meeting keeps each line of it, and who was there', (tester) async {
      final page = await open(tester, {
        ...recordOf(
          facts: [
            holding('Owner One', '60', {'id': 501}),
          ],
        ),
        'POST $acts': (201, {'data': draftOf()}),
        '$acts/71': {'data': draftOf()},
      });
      await writeOne(page, const [
        'Shareholders\u2019 meeting',
        'Decided by',
        'An extraordinary general meeting',
        'How it was decided',
        'At a meeting',
      ]);
      await page.enter('Title, in English', 'Meeting of the year');
      await page.day('Decided on', '12/01/2026');
      await page.enter('What was decided', 'The accounts of the year');
      await page.tap('Add a line');
      await page.enter('Item', 'Approve the accounts');
      await page.tap('Add');
      for (final press in ['Add somebody', 'Shareholder', 'Owner One']) {
        await page.tap(press);
      }
      await page.enter('Represented by', 'Example Attorney');
      await page.tap('Add');
      await page.tap('Save the draft');

      expect(page.sent(acts), containsPair('kind', 'shareholder_meeting'));
      expect(
        page.sent(acts),
        containsPair('particulars', {
          'business': 'The accounts of the year',
          'agenda': ['Approve the accounts'],
          'attendance': [
            {'holding_id': 501, 'represented_by': 'Example Attorney'},
          ],
        }),
      );
    });

    testWidgets('can be changed as a draft, and keeps what no box shows', (tester) async {
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              draftOf(null, {
                'body_detail': 'Audit committee',
                'particulars': {'business': 'One of them'},
              }),
            ],
          ),
          'PATCH $acts/71': taken,
        },
        then: [title, 'Change'],
      );
      await page.enter('Title, in English', 'Appoint two representatives');
      await page.enter('What was decided', 'Two of them');
      await page.tap('Save');

      expect(page.sent('$acts/71'), {
        'body_detail': 'Audit committee',
        'title': 'Appoint two representatives',
        'title_ar': 'تعيين ممثل',
        'decided_by_body': 'board',
        'decision_mode': 'meeting',
        'decided_on': '2026-05-12',
        'minute_reference': 'EXAMPLE-MIN-3',
        'kind': 'resolution_other',
        'particulars': {'business': 'Two of them'},
      });
    });

    testWidgets('can be deleted as a draft, and its page goes with it', (tester) async {
      final page = await open(
        tester,
        {
          ...recordOf(acts: [draftOf()]),
          'DELETE $acts/71': taken,
        },
        then: [title, 'Delete the draft'],
      );
      int lists() => page.asked.where((one) => one.path == acts).length;
      final before = lists();
      expect(page.written, isEmpty);

      await page.tap('Delete the draft');
      expect(page.written, ['DELETE $acts/71']);
      expect(page.says('Who may sign for it'), isTrue, reason: 'back among the decisions');
      expect(page.lines, isNot(contains('Delete the draft')));
      expect(lists(), before + 1, reason: 'the list is asked for again');
    });

    testWidgets('goes on record once a second person agreed to the words it has now', (
      tester,
    ) async {
      Future<LegalScreen> draft(Json? asked, [List<String> then = const []]) => open(
        tester,
        {
          ...recordOf(acts: [draftOf(asked)]),
          'POST $acts/71/recording': (202, taken),
          'POST $acts/71/record': taken,
        },
        then: [title, ...then],
      );
      Json asked(String status, {bool isThisVersion = true}) => {
        'approval_id': 9,
        'status': status,
        'is_this_version': isThisVersion,
      };

      final nobody = await draft(null, ['Ask for approval']);
      expect(nobody.lines, isNot(contains('Put on record')));
      expect(nobody.written, isEmpty);
      await nobody.tap('Ask for approval');
      expect(nobody.written, ['POST $acts/71/recording']);

      final waiting = await draft(asked('pending'));
      expect(waiting.says('Request 9 is waiting for a decision.'), isTrue);
      expect(waiting.lines, isNot(contains('Put on record')));
      expect(waiting.lines, isNot(contains('Ask for approval')));

      final agreed = await draft(asked('approved'), ['Put on record']);
      expect(agreed.says('Request 9 was approved.'), isTrue);
      expect(agreed.written, isEmpty);
      await agreed.tap('Put on record');
      expect(agreed.sent('$acts/71/record'), {'approval_id': 9});

      final changed = await draft(asked('approved', isThisVersion: false));
      expect(changed.lines, contains('Ask for approval'), reason: 'they agreed to other words');
      expect(changed.lines, isNot(contains('Put on record')));
    });

    testWidgets('is refused in the server\u2019s own words, in Arabic to an Arabic reader', (
      tester,
    ) async {
      const why = 'تغيّر ما كان هذا سيحلّ محلّه منذ طُلب. ارفضه واطلبه من جديد.';
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              draftOf({'approval_id': 9, 'status': 'approved', 'is_this_version': true}),
            ],
          ),
          'POST $acts/71/record': refusal(
            'changed_since_it_was_asked',
            'What it would replace has changed since this was asked for.',
            why,
          ),
        },
        locale: 'ar',
        then: ['تعيين ممثل', 'تدوين القرار', 'تدوين القرار'],
      );

      expect(page.says(why), isTrue);
      expect(page.says('What it would replace'), isFalse);
      expect(page.says('تدوين هذا القرار'), isTrue, reason: 'the question stays open');
      expect(page.driftingFigures(), isEmpty);
    });
  });

  group('What an authority did', () {
    const proofs = '$_at/governance-acts/71/registrations';
    const title = 'Appoint a representative';

    testWidgets('is entered whole, and a second person is asked to hold it against its document', (
      tester,
    ) async {
      final page = await open(
        tester,
        {
          ...recordOf(acts: [actOf()]),
          'POST $proofs/attestation': (202, taken),
        },
        then: [title, 'Enter an answer', 'What it did', 'Registered', 'Ask for approval'],
      );
      expect(
        page.says(
          'Still needed: Authority, Filed on, Registered on, Its number there and What it issued.',
        ),
        isTrue,
      );
      expect(page.written, isEmpty);

      await page.enter('Authority', 'Example Registry');
      await page.day('Filed on', '12/01/2026');
      await page.day('Registered on', '12/10/2026');
      await page.enter('Its number there', 'EXAMPLE-REF-2');
      for (final press in ['What it issued', 'Certificate', 'Ask for approval']) {
        await page.tap(press);
      }
      expect(page.sent('$proofs/attestation'), {
        'outcome': 'registered',
        'external_party': 'Example Registry',
        'filed_on': '2026-12-01',
        'registered_on': '2026-12-10',
        'authority_reference': 'EXAMPLE-REF-2',
        'instrument_kind': 'certificate',
        'requirement': 'unknown',
      });
    });

    testWidgets('names the certificate it replaces, and only the later one speaks', (tester) async {
      final later = proofOf({
        'id': 82,
        'authority_reference': 'EXAMPLE-REF-2',
        'supersedes_registration_id': 81,
      });
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({
                'registrations': [proofOf()],
              }),
            ],
          ),
          'POST $proofs/attestation': (202, taken),
        },
        then: [title, 'Enter an answer', 'What it did', 'Registered'],
      );
      await page.enter('Authority', 'Example Registry');
      await page.day('Filed on', '12/01/2026');
      await page.day('Registered on', '12/10/2026');
      await page.enter('Its number there', 'EXAMPLE-REF-2');
      for (final press in [
        'What it issued',
        'Certificate',
        'It takes the place of',
        'Example Registry, EXAMPLE-REF-1',
        'Ask for approval',
      ]) {
        await page.tap(press);
      }
      final sent = page.sent('$proofs/attestation')! as Json;
      expect(sent['supersedes_registration_id'], 81);

      final read = await open(
        tester,
        recordOf(
          acts: [
            actOf({
              'registrations': [proofOf(), later],
            }),
          ],
        ),
        then: [title],
      );
      expect(read.times('Replaced'), 1);
    });

    testWidgets('counts once it was agreed to, and what it changed on the record is said', (
      tester,
    ) async {
      const enter = 'Enter what the authority did';
      const applied = 'The company\u2019s record now says what was registered.';
      Future<LegalScreen> agreed(List<String> permissions, [List<String> then = const []]) => open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({
                'requests': [
                  requestOf('attest', {
                    'says': proofOf({'authority_reference': 'EXAMPLE-REF-2'}),
                  }),
                ],
              }),
            ],
          ),
          'POST $proofs/attest': (
            201,
            {
              'data': <String, dynamic>{},
              'meta': {
                'applied': {'state': 'applied', ...said(applied), 'reasons': <Json>[]},
              },
            },
          ),
        },
        permissions: permissions,
        then: [title, ...then],
      );

      final page = await agreed(trusted, [enter]);
      page.inOrder(['Example Registry', 'EXAMPLE-REF-2', 'Request 31 was approved.']);
      expect(page.written, isEmpty);
      await page.tap(enter);
      expect(page.sent('$proofs/attest'), {'approval_id': 31});
      expect(page.says(applied), isTrue);

      final unable = await agreed(writer);
      expect(unable.says('Request 31 was approved.'), isTrue);
      expect(unable.times(enter), 1, reason: 'it is named, and not offered');
    });

    testWidgets('is taken back with a reason, and what that costs is said when it is asked', (
      tester,
    ) async {
      const cost = 'This was the last proof that the company exists.';
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({
                'registrations': [proofOf()],
              }),
            ],
          ),
          'POST $proofs/81/withdrawal': (
            202,
            {
              'data': <String, dynamic>{},
              'meta': {
                'reasons': [said(cost)],
              },
            },
          ),
        },
        permissions: trusted,
        then: [
          title,
          'Registered with Example Registry',
          'Take this answer back',
          'Ask for approval',
        ],
      );
      expect(page.says('Still needed: Why.'), isTrue);
      expect(page.written, isEmpty);

      await page.enter('Why', 'Copied from another filing');
      await page.tap('Ask for approval');
      expect(page.sent('$proofs/81/withdrawal'), {'reason': 'Copied from another filing'});
      page.inOrder(['Sent for approval', cost]);
    });
  });

  group('What becomes of a decision on record', () {
    const act = '$_at/governance-acts/71';
    const title = 'Appoint a representative';

    testWidgets('it is taken back by two people, and with a reason', (tester) async {
      const back = 'Take this decision back';
      Future<LegalScreen> open71(List<Json> requests, List<String> then) => open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({'requests': requests}),
            ],
          ),
          'POST $act/withdrawal': (202, taken),
          'POST $act/withdraw': taken,
        },
        then: [title, ...then],
      );

      final page = await open71(const [], [back, 'Ask for approval']);
      expect(page.says('Still needed: Why.'), isTrue);
      await page.enter('Why', 'It was never taken');
      await page.tap('Ask for approval');
      expect(page.sent('$act/withdrawal'), {'reason': 'It was never taken'});

      final waiting = await open71([
        requestOf('withdraw', {'status': 'pending', 'reason': 'It was never taken'}),
      ], const []);
      expect(waiting.says('Request 31 is waiting for a decision.'), isTrue);
      expect(waiting.times(back), 1, reason: 'it is asked for already, and not offered again');

      final agreed = await open71(
        [
          requestOf('withdraw', {'reason': 'It was never taken'}),
        ],
        [back],
      );
      expect(agreed.written, isEmpty);
      await agreed.tap(back);
      expect(agreed.sent('$act/withdraw'), {'approval_id': 31});
    });

    testWidgets('another is written in its place with its words, and with days of its own', (
      tester,
    ) async {
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({
                'particulars': {'business': 'One of them'},
              }),
            ],
          ),
          'POST $_at/governance-acts': (
            201,
            {
              'data': draftOf(null, {'id': 73}),
            },
          ),
          '$_at/governance-acts/73': {
            'data': draftOf(null, {'id': 73}),
          },
        },
        then: [title, 'Write one that replaces it', 'Save the draft'],
      );
      expect(page.says('Still needed: Decided on.'), isTrue);

      await page.day('Decided on', '12/01/2026');
      await page.tap('Save the draft');
      expect(page.sent('$_at/governance-acts'), {
        'supersedes_act_id': 71,
        'title': title,
        'title_ar': 'تعيين ممثل',
        'decided_by_body': 'board',
        'decision_mode': 'meeting',
        'decided_on': '2026-12-01',
        'kind': 'resolution_other',
        'particulars': {'business': 'One of them'},
      });
    });

    testWidgets('the one written in its place ends it, with a reason', (tester) async {
      final page = await open(
        tester,
        {
          ...recordOf(
            acts: [
              actOf({
                'supersedes': {...registered}..remove('registrations'),
              }),
              registered,
            ],
          ),
          'POST $_at/governance-acts/72/supersession': taken,
        },
        then: [title, 'Replace the earlier one'],
      );
      await page.enter('Why', 'The address has changed again');
      await page.tap('Replace the earlier one');

      expect(page.sent('$_at/governance-acts/72/supersession'), {
        'successor_act_id': 71,
        'reason': 'The address has changed again',
      });
    });

    testWidgets('a decision to expand names the one thing it led to', (tester) async {
      final page = await open(
        tester,
        {
          ...recordOf(
            places: [placeOf()],
            registrations: [registrationOf()],
            acts: [
              actOf({'kind': 'expansion_decision'}),
            ],
          ),
          'POST $act/outcome': taken,
        },
        then: [title, 'Name what it led to', 'It led to', 'Head office', 'Save'],
      );

      expect(page.sent('$act/outcome'), {'vehicle': 'establishment', 'id': 31});
    });

    testWidgets('an authority is taken back by a decision that names it', (tester) async {
      final page = await open(
        tester,
        {
          ...recordOf(authorities: [authorityOf()], acts: [actOf()]),
          'POST $_at/governance-acts': (
            201,
            {
              'data': draftOf(null, {'id': 73}),
            },
          ),
          '$_at/governance-acts/73': {
            'data': draftOf(null, {'id': 73}),
          },
        },
        then: ['Example Director', 'Take this authority back', 'Save the draft'],
      );
      expect(page.says('First day without it'), isTrue);
      expect(page.written, isEmpty);

      await page.enter('Title, in English', 'No longer signs');
      for (final press in ['Decided by', 'The board', 'How it was decided', 'At a meeting']) {
        await page.tap(press);
      }
      await page.day('Decided on', '12/01/2026');
      await page.day('First day without it', '12/02/2026');
      await page.enter('What was revoked', 'Signing for the company');
      await page.tap('Save the draft');

      expect(page.sent('$_at/governance-acts'), {
        'supersedes_act_id': 71,
        'title': 'No longer signs',
        'decided_by_body': 'board',
        'decision_mode': 'meeting',
        'decided_on': '2026-12-01',
        'operative_from': '2026-12-02',
        'kind': 'authority_revocation',
        'particulars': {'what_was_revoked': 'Signing for the company'},
      });
    });
  });

  group('In both languages and both themes', () {
    final everything = recordOf(
      standing: standingOf(
        problems: ['no_incorporation_act'],
        moves: {
          'dormant': {
            'ready': false,
            'act_id': null,
            'problems': ['no_lifecycle_act_for_this_move'],
          },
        },
      ),
      ownership: {
        'state': 'incomplete',
        'classes': [
          classOf('incomplete', '60.5', '39.5', [
            holding('Example Holding Company for General Trading', '60.5'),
          ]),
        ],
      },
      acts: [actOf(), registered],
    );

    testWidgets('in Arabic no figure is turned round and no English is left', (tester) async {
      final page = await open(tester, everything, locale: 'ar');

      expect(page.says('المدوَّن 60.5% من الشركة'), isTrue);
      expect(page.driftingFigures(), isEmpty);
      // What is left in English is a name somebody wrote in English.
      final english = page.lines.where((line) => RegExp('[a-z]{4,}').hasMatch(line));
      expect(english, everyElement(anyOf(contains('Example Holding'), contains('First Trading'))));

      await page.tap('تغيير العنوان المسجَّل');
      expect(page.says('مسجَّل لدى Example Registry'), isTrue);
      expect(page.driftingFigures(), isEmpty);
    });

    for (final (locale, title) in const [
      ('ar', 'تغيير العنوان المسجَّل'),
      ('en', 'Move the registered address'),
    ]) {
      testWidgets('nothing is cut at one and a half times the text size ($locale)', (tester) async {
        for (final then in [
          <String>[],
          [title],
        ]) {
          final page = await open(
            tester,
            // Every fold is opened, and so what each part of the center needs is asked for too.
            {
              ...everything,
              '/legal/modules': const {'data': <dynamic>[]},
            },
            locale: locale,
            textScale: 1.5,
            then: then,
          );
          for (final row in find.byType(ExpansionTile).evaluate().toList()) {
            await tester.tap(find.byWidget(row.widget));
          }
          await page.settle();

          expect(tester.takeException(), isNull, reason: '$then');
          expect(clippedIn(tester, find.byType(Navigator)), isEmpty, reason: '$then');
        }
      });
    }

    testWidgets('a dark page says the same as a light one', (tester) async {
      final light = await open(tester, everything);
      final dark = await open(tester, everything, brightness: Brightness.dark);

      expect(dark.lines, light.lines);
      expect(dark.lines, isNotEmpty);
    });
  });
}
