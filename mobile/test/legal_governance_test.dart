/// How a company is governed, on a handset. What a body decided and what an authority did about it
/// are two things, and no word on these pages lets the first stand for the second.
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

      page.inOrder(['Its term begins', '1 Jun 2026', 'Its term ends', '31 May 2027']);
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
      page.inOrder(['First day without it', '15 Jun 2024', 'Takes back', 'Signs for the branch']);
      expect(page.says('Its term begins'), isFalse, reason: 'what ends one has no term');

      await page.tap('Signs for the branch');
      page.inOrder(['Its term begins', 'Its term ends', 'Taken back by', 'No longer signs']);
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
      page.inOrder(['Present', 'Owner One', '60%', 'represented by Example Attorney']);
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
      page.inOrder(['Connected with it', 'Replaces', 'Move the registered address']);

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
      expect(page.says('Not formed yet'), isTrue);
    });
  });

  group('Who owns it, who may sign and what it is licensed for', () {
    final owners = [holding('Owner One', '60.000000'), holding('Owner Two', '25.000000')];
    final signer = {
      'act_id': 71,
      'kind': 'signatory_authority',
      'holder': 'Example Director',
      'role': 'Managing director',
      'scope': 'All contracts',
      'signs': 'jointly',
      'signs_name': called('Together with somebody else'),
      'jointly_with': 'Example Chair',
      'limit': {'amount': '5000', 'currency': 'KWD'},
      'from': '2024-01-15',
      'to': null,
      'delegator': null,
      'state': 'in_force',
      'state_name': called('In force'),
      'ended_because': null,
      'masked': false,
    };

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
      page.inOrder(['Who may sign for it', 'Name withheld', 'May sign', 'In force']);
    });
  });

  group('What the page asks and offers', () {
    testWidgets('nothing is written from here, whatever its reader may do', (tester) async {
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

      await page.tap('Move the registered address');
      expect(page.asked.map((one) => one.method).toSet(), {'GET'});
      for (final act in ['Change', 'Add', 'Mark as checked', 'Set aside', 'Save']) {
        expect(page.lines, isNot(contains(act)));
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
          final page = await open(tester, everything, locale: locale, textScale: 1.5, then: then);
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
