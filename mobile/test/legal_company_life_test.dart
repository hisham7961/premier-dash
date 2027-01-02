/// A company from the decision to form it to the day it is struck off, on a handset: where each
/// step stands, what shows that it was done, what may be done about it, and everything that happened.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show ExpansionTile;

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

const _at = '/legal/entities/1';

const _planned = <String, dynamic>{
  'kind': 'planned',
  'source': 'planned',
  'registration_number': null,
  'company_links': <Json>[],
};

Json _stage(int id, Json name, String status, Json statusName, [Json over = const {}]) => {
  'id': id,
  ...name,
  'status': status,
  'status_name': statusName,
  'is_settled': false,
  'needs': null,
  'may_be_left_out': true,
  'waits_for': const <Json>[],
  'task': null,
  'settled_on': null,
  'settled_by': null,
  'note': null,
  'evidence': null,
  'decision': null,
  'registration': null,
  'bank_opening': null,
  ...over,
};

final _forming = {
  'id': 7,
  'kind': 'incorporation',
  ...called('Forming the company', 'تأسيس الشركة'),
  'state': 'open',
  'state_name': called('Under way', 'جارٍ'),
  'opened_on': '2026-11-12',
  'note': null,
  'closed_on': null,
  'closing_note': null,
  'finished': 1,
  'stages': [
    _stage(1, called('Name reserved', 'حجز الاسم'), 'done', called('Done', 'تمت'), {
      'is_settled': true,
      'settled_on': '2026-12-02',
      'settled_by': 'First Clerk',
      'evidence': {'title': 'Reservation letter', 'title_ar': 'خطاب الحجز', 'title_masked': false},
    }),
    _stage(
      2,
      called('Memorandum and articles', 'عقد التأسيس'),
      'in_progress',
      called('Under way', 'جارية'),
      {
        'task': {'owner': 'First Clerk', 'due_on': '2026-12-19', 'is_late': true},
        'needs': said('The signed memorandum.', 'عقد التأسيس الموقَّع.'),
      },
    ),
    _stage(
      3,
      called('Capital deposited', 'إيداع رأس المال'),
      'waiting',
      called('Not started', 'لم تبدأ'),
      {
        'waits_for': [called('Memorandum and articles', 'عقد التأسيس')],
      },
    ),
    _stage(4, called('Licence issued', 'إصدار الرخصة'), 'blocked', called('Held up', 'متعثرة'), {
      'task': {
        'owner': null,
        'due_on': null,
        'is_late': false,
        'blocked_reason': 'The authority asked for a lease',
      },
    }),
  ],
};

/// What shows that a step was done, as the server says it.
Json _needs(String key, String text, [List<String> decisions = const []]) => {
  'key': key,
  ...said(text),
  'decisions': decisions,
};

/// A step nobody has started on, that a document shows.
final _memorandum = _stage(
  2,
  called('Memorandum and articles', 'عقد التأسيس'),
  'waiting',
  called('Not started', 'لم تبدأ'),
  {'needs': _needs('paper', 'A document that shows it was done')},
);

/// The one the whole work is for, that the decision to form the company shows.
final _entry = _stage(
  2,
  called('Entered in the commercial register'),
  'waiting',
  called('Not started'),
  {
    'may_be_left_out': false,
    'needs': _needs('registered_decision', 'The decision, registered by its authority', [
      'incorporation',
    ]),
  },
);

/// The work of forming a company, with only these steps in it.
Json _work(List<Json> stages, [Json over = const {}]) => {..._forming, 'stages': stages, ...over};

final _plan = {
  'kind': 'incorporation',
  ...called('Forming the company', 'تأسيس الشركة'),
  'steps': [
    for (final (key, name, mayBeLeftOut) in const [
      ('name_reservation', 'Name reserved', true),
      ('licence', 'Licence issued', true),
      ('commercial_registration', 'Entered in the commercial register', false),
    ])
      {'key': key, ...called(name), 'may_be_left_out': mayBeLeftOut},
  ],
};

/// One company in the place of another, told from this company's side.
Json _passed(int id, String side, [Json over = const {}]) => {
  'id': id,
  'side': side,
  'company': called('Second Company'),
  'withheld': false,
  'structure': called('Merger'),
  'effective_on': '2026-06-30',
  'effect': said('What the two agreed. Nothing here shows that it has effect in law.'),
  'decision': null,
  'consideration': null,
  'conditions': <String>[],
  'withdrawn_at': null,
  'withdrawal_reason': null,
  ...over,
};

final _second = {...companyOf(), ...called('Second Company')};

Json _event(String on, String name, String title, [Json over = const {}]) => {
  'on': on,
  ...called(name),
  'about': const {'type': 'registration', 'id': 1},
  'masked': false,
  'title': title,
  'title_ar': null,
  ...over,
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester, {
    Json company = const {},
    List<Json> others = const [],
    Json life = const {},
    List<Json> plans = const [],
    List<Json> successions = const [],
    Json timeline = const {'events': <Json>[], 'undated': <Json>[]},
    List<Json> acts = const [],
    Map<String, Object> more = const {},
    List<String> then = const [],
    List<String> permissions = writer,
    String locale = 'en',
    double textScale = 1,
  }) => openCompany(
    tester,
    recordOf(
      company: company,
      life: life,
      plans: plans,
      successions: successions,
      timeline: timeline,
      acts: acts,
      more: more,
    ),
    company: company,
    others: others,
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    then: [if (locale == 'ar') 'مسيرة الشركة' else 'Lifecycle', ...then],
  );

  group('The steps of forming a company', () {
    testWidgets('each says where it stands, who has it and what shows it, in either language', (
      tester,
    ) async {
      final english = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
      );
      english.inOrder(['Forming the company', 'Steps finished', 'of 4', 'Started on 12 Nov 2026']);
      english.inOrder(['Name reserved', 'Ended on 2 Dec 2026']);
      english.inOrder(['Memorandum and articles', 'Late', 'First Clerk, was due on 19 Dec 2026']);
      english.inOrder(['Capital deposited', 'Not started', 'Nobody has it']);
      english.inOrder(['Licence issued', 'Held up', 'Nobody has it']);

      for (final step in ['Name reserved', 'Memorandum and articles', 'Licence issued']) {
        await english.tap(step);
      }
      english.inOrder(['Document', 'Reservation letter']);
      english.inOrder(['What it needs', 'The signed memorandum.']);
      english.inOrder(['Held up by', 'The authority asked for a lease']);

      final arabic = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
        locale: 'ar',
      );
      arabic.inOrder(['تأسيس الشركة', 'حجز الاسم', 'انتهت', 'عقد التأسيس', 'متأخرة', 'لم تبدأ']);
      expect(arabic.driftingFigures(), isEmpty);
    });

    testWidgets('following the work forms nothing, and what is still missing is said', (
      tester,
    ) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'formation': {
            'ready': false,
            'decision': null,
            'reasons': [said('There is no decision on record to form this company.')],
          },
        },
      );

      expect(page.says('Following the work forms nothing by itself.'), isTrue);
      expect(page.says('There is no decision on record to form this company.'), isTrue);
      expect(page.says('It can be entered as a registered company.'), isFalse);
      expect(page.says('Mergers and takeovers'), isFalse);
    });
  });

  group('What may be done about it', () {
    const outcome = '$_at/lifecycle/stages/2/outcome';
    const papers = {
      '$_at/documents': {
        'data': [
          {'id': 12, 'title': 'Signed memorandum', 'masked': false, 'issued_on': '2026-12-10'},
        ],
      },
    };

    testWidgets('is offered only to whoever may write in the record', (tester) async {
      const acts = {
        'Correct this step',
        'Finish this step',
        'Change who or when',
        'Give up this work',
        'Enter as registered',
      };

      for (final (permissions, offered) in [
        (writer, acts),
        (const ['legal.view'], const <String>{}),
      ]) {
        final page = await open(
          tester,
          company: _planned,
          life: {
            'cases': [_forming],
            'formation': {'ready': true, 'decision': null, 'proof': null, 'reasons': <Json>[]},
          },
          permissions: permissions,
          then: ['Name reserved', 'Memorandum and articles'],
        );

        expect(page.lines.toSet().intersection(acts), offered);
        expect(page.written, isEmpty);
        expect(find.byType(EditableText), findsNothing);
      }
    });

    testWidgets('a step that a document shows is not finished without it', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [
            _work([_memorandum]),
          ],
        },
        more: {'POST $outcome': taken, ...papers},
        then: ['Memorandum and articles', 'Finish this step', 'How it ended', 'Done', 'Save'],
      );
      expect(page.says('What it needs: A document that shows it was done.'), isTrue);
      expect(page.says('Still needed: Document.'), isTrue);
      expect(page.written, isEmpty);

      await page.tap('Document');
      await page.tap('Signed memorandum');
      await page.tap('Save');

      expect(page.sent(outcome), {
        'outcome': 'done',
        'settled_on': today,
        'evidence_document_id': 12,
      });
      expect(page.says('Save'), isFalse, reason: 'the form is done with');
    });

    testWidgets('one that a decision shows waits until that is on record', (tester) async {
      Future<LegalScreen> ending(Json stage, List<Json> acts, List<String> then) => open(
        tester,
        company: _planned,
        life: {
          'cases': [
            _work([stage]),
          ],
        },
        acts: acts,
        more: {'POST $outcome': taken},
        then: ['Entered in the commercial register', 'Finish this step', 'How it ended', ...then],
      );

      final lacking = await ending(_entry, [actOf()], const []);
      expect(lacking.says('No such decision is on record yet, so it cannot be finished.'), isTrue);
      expect(lacking.lines, contains('Refused'));
      expect(lacking.lines, isNot(contains('Done')));
      expect(lacking.lines, isNot(contains('Not needed')), reason: 'the work is for this step');

      final decided = [
        actOf({'kind': 'incorporation', 'title': 'Form the company'}),
      ];
      final early = await ending(
        {
          ..._entry,
          'waits_for': [called('Capital deposited')],
        },
        decided,
        const [],
      );
      expect(early.says('Waits for: Capital deposited.'), isTrue);
      expect(early.lines, isNot(contains('Done')));

      final ready = await ending(_entry, decided, [
        'Done',
        'Decision behind it',
        'Form the company',
        'Save',
      ]);
      expect(ready.sent(outcome), {
        'outcome': 'done',
        'settled_on': today,
        'legal_governance_act_id': 71,
      });
    });

    testWidgets('one that a tax registration shows takes one in force, and names a withheld one', (
      tester,
    ) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [
            _work([
              _stage(2, called('Registered for taxes'), 'waiting', called('Not started'), {
                'needs': _needs('registration', 'The tax registration it led to'),
              }),
            ]),
          ],
        },
        more: {
          '$_at/registrations': {
            'data': [
              registrationOf(),
              registrationOf({'id': 42, 'number': 'EXAMPLE-VAT-0', 'status': 'deregistered'}),
              registrationOf({
                'id': 43,
                'kind_name': called('Chamber of commerce'),
                'is_tax': false,
              }),
              {
                ...registrationWithheld(const {'en': 'You may not see which.', 'ar': 'محجوب.'}),
                'id': 44,
              },
            ],
          },
          'POST $outcome': taken,
        },
        then: [
          'Registered for taxes',
          'Finish this step',
          'How it ended',
          'Done',
          'Tax or official registration',
        ],
      );
      page.inOrder(['Value added tax, EXAMPLE-VAT-1', 'Tax registration, Withheld']);
      expect(page.says('EXAMPLE-VAT-0'), isFalse, reason: 'it is no longer in force');
      expect(page.says('Chamber of commerce'), isFalse, reason: 'it is for no tax');

      await page.tap('Value added tax, EXAMPLE-VAT-1');
      await page.tap('Save');
      expect(page.sent(outcome), {
        'outcome': 'done',
        'settled_on': today,
        'legal_entity_registration_id': 41,
      });
    });

    testWidgets('a finished one is only corrected, with a reason, and keeps what shows it', (
      tester,
    ) async {
      final reserved = _stage(2, called('Name reserved'), 'done', called('Done'), {
        'is_settled': true,
        'outcome': 'done',
        'settled_on': '2026-12-02',
        'needs': _needs('paper', 'A document that shows it was done'),
        'evidence': {'id': 12, 'title': 'Reservation letter', 'title_masked': false},
      });
      Future<LegalScreen> ended(Json over, List<String> then) => open(
        tester,
        life: {
          'cases': [
            _work([reserved], over),
          ],
        },
        more: {'POST $outcome': taken},
        then: ['Name reserved', ...then],
      );

      final page = await ended(
        {'state': 'finished', 'state_name': called('Every step finished')},
        ['Correct this step', 'Save'],
      );
      expect(page.says('Still needed: Why.'), isTrue);
      expect(page.written, isEmpty);

      await page.enter('Why', 'The letter carries another day');
      await page.day('On', '12/01/2026');
      await page.tap('Save');
      expect(page.sent(outcome), {
        'outcome': 'done',
        'settled_on': '2026-12-01',
        'evidence_document_id': 12,
        'note': 'The letter carries another day',
        'correction': true,
      });

      final stopped = await ended({'state': 'given_up', 'state_name': called('Stopped')}, const []);
      expect(stopped.says('Correct this step'), isFalse, reason: 'it stays as it was left');
    });

    testWidgets(
      'what the server does not take is said beside its box, in Arabic to an Arabic reader',
      (tester) async {
        const why = 'لم يحن هذا اليوم بعد.';
        final page = await open(
          tester,
          company: _planned,
          life: {
            'cases': [
              _work([_memorandum]),
            ],
          },
          more: {'POST $outcome': refusal('not_yet:settled_on', 'This day has not come yet.', why)},
          locale: 'ar',
          then: ['عقد التأسيس', 'إنهاء هذه الخطوة', 'كيف انتهت', 'رُفضت'],
        );
        await page.enter('السبب', 'طلبت الجهة عقد إيجار');
        await page.tap('حفظ');

        expect(page.says(why), isTrue);
        expect(page.says('راجِع: التاريخ.'), isTrue);
        expect(page.says('This day'), isFalse);
        expect(find.text('طلبت الجهة عقد إيجار'), findsOneWidget, reason: 'what was typed stays');
        expect(page.driftingFigures(), isEmpty);
      },
    );

    testWidgets('one is given to somebody, and held up only with a reason', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [
            _work([_memorandum]),
          ],
        },
        more: {
          'PATCH $_at/lifecycle/stages/2': taken,
          '/legal/tasks/people': const {
            'data': [
              {'id': 5, 'name': 'Second Clerk', 'sign_in': 'clerk@example.test'},
            ],
          },
        },
        then: [
          'Memorandum and articles',
          'Give it to somebody',
          'Who has it',
          'Second Clerk',
          'Where it stands',
          'Held up',
          'Save',
        ],
      );
      expect(page.says('Still needed: Why.'), isTrue);

      await page.enter('Why', 'The authority asked for a lease');
      await page.tap('Save');
      expect(page.sent('$_at/lifecycle/stages/2'), {
        'owner_id': 5,
        'state': 'blocked',
        'reason': 'The authority asked for a lease',
      });
    });

    testWidgets('the work starts with the steps this company needs, and keeps the one it is for', (
      tester,
    ) async {
      final page = await open(
        tester,
        company: _planned,
        plans: [_plan],
        more: {'POST $_at/lifecycle/cases': taken},
        then: ['Start', 'Steps this company needs'],
      );
      expect(page.times('Cannot be left out'), 1);

      await page.tap('Licence issued');
      await page.tap('Entered in the commercial register');
      await page.tap('Apply');
      await page.tap('Start');
      expect(page.sent('$_at/lifecycle/cases'), {
        'opened_on': today,
        'steps': ['name_reservation', 'commercial_registration'],
        'kind': 'incorporation',
      });
    });

    testWidgets('the work is given up only with a reason', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [
            _work([_memorandum]),
          ],
        },
        plans: [_plan],
        more: {'POST $_at/lifecycle/cases/7/give-up': taken},
        then: ['Give up this work', 'Give up this work'],
      );
      expect(
        page.lines.where((line) => line.contains('Start') && !line.startsWith('Started on ')),
        isEmpty,
        reason: 'it is under way already',
      );
      expect(page.written, isEmpty);

      await page.enter('Why', 'The owners chose another country');
      await page.tap('Give up this work');
      expect(page.sent('$_at/lifecycle/cases/7/give-up'), {
        'reason': 'The owners chose another country',
      });
    });

    testWidgets('a company is entered as registered once its registrar\u2019s word is on file', (
      tester,
    ) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'formation': {
            'ready': true,
            'decision': {'id': 71},
            'proof': {'registered_on': '2026-12-10'},
            'reasons': <Json>[],
          },
        },
        more: {'POST $_at/promotion': taken},
        then: ['Enter as registered', 'Enter as registered'],
      );
      expect(page.says('Still needed: Registration number.'), isTrue);
      expect(page.says('Tax number'), isFalse, reason: 'that is for whoever keeps the taxes');

      await page.enter('Registration number', 'EXAMPLE-7');
      await page.tap('Enter as registered');
      expect(page.sent('$_at/promotion'), {
        'registration_number': 'EXAMPLE-7',
        'formation_date': '2026-12-10',
        'entity_form': 'W.L.L.',
      });
    });
  });

  group('Closing one', () {
    final waiting = {
      'registrations': [
        {'id': 41, 'kind_name': called('Value added tax'), 'number': 'EXAMPLE-VAT-1'},
      ],
      'stages': <Json>[],
    };

    testWidgets('what stands in the way is named, and only while somebody is closing it', (
      tester,
    ) async {
      final closing = await open(tester, life: {'status': 'liquidating', 'closing': waiting});
      closing.inOrder(['Registrations to end first', 'Value added tax', 'EXAMPLE-VAT-1']);

      final running = await open(tester, life: {'closing': waiting});
      expect(running.says('Registrations to end first'), isFalse);
    });

    testWidgets('one that is struck off keeps everything that was on record', (tester) async {
      final over = {
        ..._forming,
        'kind': 'dissolution',
        ...called('Closing the company'),
        'state': 'finished',
        'state_name': called('Finished on'),
        'closed_on': '2026-12-20',
      };
      final page = await open(
        tester,
        life: {
          'status': 'dissolved',
          'cases': [over],
        },
        timeline: {
          'events': [
            _event('2026-12-20', 'The company was dissolved', 'First Trading'),
            _event('2020-03-01', 'The company was formed', 'First Trading'),
          ],
          'undated': <Json>[],
        },
      );

      page.inOrder(['The company was dissolved', 'The company was formed', 'Closing the company']);
      expect(page.says('Finished on 20 Dec 2026'), isTrue);
    });
  });

  group('Everything that happened', () {
    testWidgets('it opens with the latest, and the rest is asked for', (tester) async {
      final page = await open(
        tester,
        timeline: {
          'events': [
            for (var i = 12; i >= 1; i--)
              _event('2026-01-${'$i'.padLeft(2, '0')}', 'A registration began', 'EXAMPLE-$i'),
          ],
          'undated': [_event('2026-01-01', 'A place opened', 'Old store')..['on'] = null],
        },
      );
      expect(page.says('EXAMPLE-12'), isTrue);
      expect(page.lines, isNot(contains('EXAMPLE-2')));

      await page.tap('Show 3 earlier events');
      expect(page.lines, containsAll(['EXAMPLE-2', 'EXAMPLE-1']));
      page.inOrder(['No date', 'Old store', 'A place opened']);
    });

    testWidgets('what was taken back stays and says so, and a decision opens', (tester) async {
      final page = await open(
        tester,
        acts: [actOf()],
        timeline: {
          'events': [
            _event('2026-05-12', 'A decision was taken', 'Appoint a representative', {
              'about': {'type': 'act', 'id': 71},
              'record_state': 'withdrawn',
            }),
            _event('2026-05-01', 'A decision was taken', '', {
              'about': {'type': 'act', 'id': 72},
              'masked': true,
              'title': null,
            }),
          ],
          'undated': <Json>[],
        },
      );
      page.inOrder(['Appoint a representative', 'Taken back', 'Withheld', 'A decision was taken']);

      await page.tap('Open the decision');
      expect(page.says('This is our own record of a decision'), isTrue);
    });

    testWidgets('one event alone still says what is left out beside it', (tester) async {
      final page = await open(
        tester,
        more: {
          '/legal/entities/1/timeline': {
            'data': {
              'events': [_event('2026-05-12', 'A place opened', 'Main store')],
              'undated': <Json>[],
            },
            'meta': {
              'shown': 1,
              'total': 1,
              'taxes_withheld_because': {'en': 'You may not see taxes.', 'ar': 'لا ترى الضرائب.'},
            },
          },
        },
      );
      expect(page.says('Main store'), isTrue);
      expect(page.says('Tax registrations are left out here. You may not see taxes.'), isTrue);
      expect(page.says('Nothing is on record yet.'), isFalse);
    });

    testWidgets('nothing on record is said, and not drawn as an empty list', (tester) async {
      expect((await open(tester)).says('Nothing is on record yet.'), isTrue);
    });
  });

  testWidgets('a merger is told from this company\u2019s side, and one out of reach is not named', (
    tester,
  ) async {
    final page = await open(
      tester,
      successions: [
        _passed(1, 'predecessor', {
          'consideration': {'amount': '250000', 'currency': 'KWD'},
        }),
        _passed(2, 'successor', {'company': null, 'withheld': true}),
      ],
      then: ['Second Company'],
    );

    page.inOrder(['Second Company', 'Taken over by this company on 30 Jun 2026', 'Merger']);
    page.inOrder(['In law', 'Nothing here shows that it has effect in law.', '250,000 KWD']);
    page.inOrder(['A company your account does not include', 'Took this company over on 30 Jun']);
  });

  group('A takeover', () {
    const path = '$_at/successions';

    testWidgets('comes of a decision, which is written first where there is none', (tester) async {
      final page = await open(
        tester,
        others: [_second],
        then: ['Record a takeover or merger', 'Write down a decision'],
      );

      page.inOrder(['Reorganisation', 'Save the draft']);
      expect(page.written, isEmpty);
    });

    testWidgets('names the other company, how, since when and by which decision', (tester) async {
      final page = await open(
        tester,
        others: [_second],
        acts: [
          actOf({'kind': 'reorganisation', 'title': 'Take over the second company'}),
        ],
        more: {'POST $path': taken},
        then: [
          'Record a takeover or merger',
          'What happened',
          'This company took over another',
          'The other company',
          'Second Company',
          'How',
          'Merger by absorption',
          'Decision behind it',
          'Take over the second company',
        ],
      );
      await page.day('True since', '11/30/2026');
      await page.tap('Save');

      expect(page.sent(path), {
        'predecessor_id': 2,
        'structure': 'merger_by_absorption',
        'effective_on': '2026-11-30',
        'caused_by_act_id': 71,
      });
    });

    testWidgets('that was never true is set aside with a reason', (tester) async {
      final page = await open(
        tester,
        successions: [_passed(4, 'predecessor')],
        more: {'POST $path/4/withdraw': taken},
        then: ['Second Company', 'Set aside', 'Set aside'],
      );
      expect(page.written, isEmpty);

      await page.enter('Why', 'Entered on the wrong company');
      await page.tap('Set aside');
      expect(page.sent('$path/4/withdraw'), {'reason': 'Entered on the wrong company'});
    });
  });

  testWidgets('a page that is refused says so, and one that broke offers to try again', (
    tester,
  ) async {
    final refused = await open(tester, more: {'/legal/entities/1/lifecycle': 403});
    expect(refused.says('Not permitted'), isTrue);
    expect(refused.says('Nothing is on record yet.'), isFalse);

    final broken = await open(tester, more: {'/legal/entities/1/timeline': 500});
    expect(broken.says('Not permitted'), isFalse);
    expect(broken.says('Try again'), isTrue);
  });

  for (final locale in const ['ar', 'en']) {
    testWidgets('nothing is cut at one and a half times the text size ($locale)', (tester) async {
      final page = await open(
        tester,
        company: _planned,
        life: {
          'cases': [_forming],
        },
        locale: locale,
        textScale: 1.5,
      );
      for (final row in find.byType(ExpansionTile).evaluate().toList()) {
        await tester.tap(find.byWidget(row.widget));
      }
      await page.settle();

      expect(tester.takeException(), isNull);
      expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
    });
  }
}
