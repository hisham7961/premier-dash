/// How the business runs the center, on a handset: what a guardrail is to do, what is said about a
/// company's tax, which decisions take two people, and what each account of the books is for.
///
/// What is sent is held here, and to whom it is offered: a wrong word in any of these lets something
/// through, stops it, or changes what a check reads.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/center_settings.dart';
import 'package:premier_dashboard/models/papers.dart' show rowsOf;
import 'package:premier_dashboard/ui/screens/legal/account_roles_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart' show RefusalNote;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'legal_guardrails.dart';
import 'legal_papers.dart';
import 'legal_screen.dart';

const _guardrails = '/legal/guardrails';
const _policy2 = '$_guardrails/policies/2';
const _writer = ['legal.view', 'legal.manage_settings'];
const _taxReader = ['legal.view', 'finance.view', 'finance.view_tax', 'tax.view_registrations'];

List<Asked> _written(LegalScreen page) =>
    page.asked.where((request) => request.method != 'GET').toList();

Future<LegalScreen> _policy(
  WidgetTester tester,
  Json answer, [
  Map<String, Object> more = const {},
]) => openLegalScreen(
  tester,
  LegalModule.guardrails,
  answers: {'/legal/guardrail-vocabulary': vocabulary, _policy2: answer, ...more},
  page: (auth, filters) => legalRecord(Uri.parse(_policy2), auth, filters)!,
  permissions: _writer,
);

/// What the form of [version] says where nobody changed anything.
const _asItIs = {
  'mode': 'approval',
  'advice': 'observe',
  'trigger': 'on_finding',
  'title': 'Files wait',
  'title_ar': 'الملفات تنتظر',
  'rationale': 'Somebody should look first.',
  'on_missing_evidence': 'proceed',
  'on_stale_rule': 'proceed',
  'on_integration_unavailable': 'proceed',
  'on_outage': 'hold',
  'escalate_after_hours': 8,
};

/// `GET /tax/settings` for one company, whose tax this reader may change as [may] says.
Json _taxOf({
  required Json may,
  List<Json> waiting = const [],
  List<Json> taxes = const [],
  Json meta = const {},
}) => {
  'data': [
    {
      'company_id': 1,
      'company': 'First Trading',
      'currency': 'KWD',
      'country': 'KW',
      'settings': {
        'registration_state': 'registered',
        'registered_from': '2025-01-01',
        'registered_until': null,
        'registration_number': 'EX-100',
        'enabled_categories': ['standard'],
        'reports_visible': true,
        'note': null,
        'configured': true,
      },
      'registration_kind': {'label': 'In force', 'label_ar': 'سارٍ'},
      'on_record': null,
      'earlier_registrations': <Json>[],
      'may': may,
      'waiting': waiting,
      'taxes': taxes,
    },
  ],
  'meta': {
    'withheld': <Json>[],
    'withheld_because': null,
    'waits': null,
    'states': ['unknown', 'not_registered', 'registered'],
    'categories': [
      {'id': 'standard', 'label': 'Example line', 'label_ar': 'بند مثال'},
    ],
    'note': 'Nothing here changes an amount.',
    'note_ar': 'لا يغيّر هذا أي مبلغ.',
    ...meta,
  },
};

const _agreement = {'data': <Json>[], 'meta': <String, dynamic>{}};

Json _change({bool mayDecide = true}) => {
  'id': 61,
  'operation': 'legal.tax_settings.change',
  'operation_label': both('Change what is said about a tax', 'تغيير ما سُجِّل عن ضريبة'),
  'status': 'pending',
  'payload_digest': 'digest-on-the-page',
  'summary': [
    {
      'kind': 'typed',
      'label': both('Registration number', 'رقم التسجيل'),
      'text': both('EX-200', 'EX-200'),
    },
  ],
  'requested_by': 'Example clerk',
  'requested_at': '2026-12-21T09:12:00Z',
  'request_note': null,
  'is_mine': false,
  'may_decide': mayDecide,
  'needs_somebody_else': false,
  'why_not_yours': mayDecide
      ? null
      : both('It takes the approval of tax settings.', 'يتطلب صلاحية الموافقة على الإعدادات.'),
};

/// `GET /legal/modules/taxLedger/stays`: one company owes one period, and one tax whose registration
/// ended is still estimated.
const _staysOwed = {
  'data': {
    'entities': [
      {
        'entity': {'id': 1, 'name': 'First Trading Company W.L.L.', 'name_ar': null},
        'books': [
          {
            'company': {'id': 1, 'name': 'First Trading', 'currency': 'KWD'},
            'owed': [
              {
                'place': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
                'label': 'Example tax',
                'label_ar': 'ضريبة مثال',
                'period': {'from': '2026-07-01', 'to': '2026-09-30'},
                'owed_on': null,
                'kind': {'label': 'Return filed', 'label_ar': 'إقرار مقدَّم'},
                'outstanding': _owed,
              },
            ],
            'owed_in_all': _owed,
            'estimates': [
              {
                'place': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
                'label': 'Second example tax',
                'label_ar': 'ضريبة مثال ثانية',
                'may_stop': true,
                'because': {
                  'en': 'Its registration is on record as ended on 30 June 2026.',
                  'ar': 'تسجيلها مسجَّل أنه انتهى في 30 يونيو 2026.',
                },
              },
            ],
          },
        ],
        'registrations': {'active': 1, 'inactive': 1},
        'returns': 1,
        'is_whole': true,
      },
    ],
    'not_listed': 0,
    'may_stop_estimates': true,
    'notes': [
      {'text': 'Each stays until it is paid.', 'text_ar': 'يبقى كل منها حتى يُسدَّد.'},
    ],
  },
};

const _owed = {'state': 'ok', 'value': '1250.000', 'currency': 'KWD', 'decimals': 3};

Json _account(int id, String name, String group, [String? role]) => {
  'account_id': id,
  'code': '$id',
  'name': name,
  'group': group,
  'role': role,
  'note': null,
};

void main() {
  // ─── A policy of the guardrails ───

  testWidgets('a policy refuses nothing before its operation and its rule are named', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.guardrails,
      answers: guardrailsAnswers({
        '$_guardrails/policy-form': policyForm(),
        'POST $_guardrails/policies': {
          'data': policy({'id': 12}),
        },
        '$_guardrails/policies/12': policyAnswer(policy({'id': 12})),
      }),
      permissions: _writer,
    );
    await page.tap('Write a policy');
    expect(page.times('Choose one operation first.'), 2, reason: 'to ask for a person, or refuse');

    await page.tap('Operation');
    await page.tap('Producing a file from a report');
    await page.tap('Refuses');
    expect(page.says('The rule is not in force.'), isTrue, reason: 'why one cannot be chosen');
    await page.tap('Propose it');
    expect(_written(page), isEmpty);
    expect(page.says('This is needed first.'), isTrue, reason: 'whose operations these are');

    await page.tap('Whose operations');
    await page.tap('First Trading Company W.L.L. (legal entity)');
    await page.tap('Propose it');
    expect(_written(page), isEmpty, reason: 'a refusal rests on a rule');

    await page.tap('The rule it rests on');
    expect(page.says('Not reviewed yet'), isFalse, reason: 'that one may refuse nothing');
    await page.tap('Keep the books ($rule)');
    await page.enter('Name (In English)', 'No files');
    await page.enter('Why it is needed', 'Nothing leaves while the ledger is incomplete.');
    await page.tap('Propose it');

    expect(_written(page).single.path, '$_guardrails/policies');
    expect(_written(page).single.body, {
      'scope_kind': 'legal_entity',
      'company_id': null,
      'legal_entity_id': 1,
      'operation': 'export.produce',
      'jurisdiction_id': null,
      'activity_code': null,
      'violation_type': null,
      'severity': null,
      'legal_rule_version_id': 13,
      'mode': 'enforcement',
      'advice': 'observe',
      'trigger': 'on_finding',
      'title': 'No files',
      'title_ar': null,
      'rationale': 'Nothing leaves while the ledger is incomplete.',
      'on_missing_evidence': 'proceed',
      'on_stale_rule': 'proceed',
      'on_integration_unavailable': 'proceed',
      'on_outage': 'proceed',
      'escalate_after_hours': null,
    });
    expect(page.last('$_guardrails/policies/12').method, 'GET', reason: 'its page opens');
  });

  testWidgets('a change starts from what the policy says, and is tried before it is proposed', (
    tester,
  ) async {
    final page = await _policy(tester, policyAnswer(policy()), {
      '$_guardrails/policy-form': policyForm(),
      'POST $_guardrails/dry-run': trial(),
      'POST $_policy2/versions': {'data': policy()},
    });
    await page.tap('Propose a change');
    await page.tap('Try it');
    expect(_written(page).single.path, '$_guardrails/dry-run', reason: 'which saves nothing');
    expect(_written(page).single.body, {..._asItIs, 'days': 90, 'policy_id': 2});

    await page.enter('Why it is needed', 'It happened twice.');
    await page.tap('Propose it');
    expect(_written(page).last.path, '$_policy2/versions');
    // Whose operations it is about, and which, is not up for change.
    expect(_written(page).last.body, {..._asItIs, 'rationale': 'It happened twice.'});
  });

  testWidgets('an earlier version is proposed again by its number, and an end for a reason', (
    tester,
  ) async {
    final first = version({
      'id': 1,
      'version_number': 1,
      'title': 'Say so',
      'posture': 'warn',
      'state': 'superseded',
      'in_force_until': '2026-12-08T17:00:00Z',
    });
    final page = await _policy(
      tester,
      policyAnswer(
        policy({
          'versions': [version(), first],
        }),
      ),
      {
        'POST $_policy2/rollback': {'data': policy()},
        'POST $_policy2/ending': {'data': policy()},
      },
    );
    // The versions stand folded under how many there are, each with what may be done with it.
    await page.tap('Every version');
    await page.tap('Go back to this');
    await page.tap('Go back to this');
    expect(_written(page).single.path, '$_policy2/rollback');
    expect(_written(page).single.body, {'version_number': 1});

    await page.tap('End this policy');
    await page.enter('Reason', 'Too short');
    await page.tap('End this policy');
    expect(_written(page), hasLength(1));

    await page.enter('Reason', 'The ledger is complete again.');
    await page.tap('End this policy');
    expect(_written(page).last.path, '$_policy2/ending');
    expect(_written(page).last.body, {'reason': 'The ledger is complete again.'});
  });

  testWidgets('words are put in force by whoever may, once somebody agreed to them', (
    tester,
  ) async {
    Future<LegalScreen> open(String status, {bool mayWrite = true}) => _policy(
      tester,
      policyAnswer(
        policy({
          'proposed': proposal({
            'approval': {
              'id': 25,
              'status': status,
              'needs': {'second_person': true, 'qualification': false},
            },
          }),
        }),
        {'may_write': mayWrite},
      ),
      {
        '/legal/approvals/25': request({'may_decide': false}),
        'POST $_guardrails/versions/5/activation': {'data': policy()},
      },
    );

    expect((await open('pending')).says('Put it in force'), isFalse);
    expect((await open('rejected')).says('Put it in force'), isFalse);
    expect((await open('approved', mayWrite: false)).says('Put it in force'), isFalse);

    final page = await open('approved');
    expect(page.says('End this policy'), isFalse, reason: 'one proposal at a time');
    await page.tap('Put it in force');
    await page.tap('Put it in force');
    expect(_written(page).single.path, '$_guardrails/versions/5/activation');
  });

  // ─── What is said about a company's tax ───

  testWidgets(
    'the registration is asked for by one permission, and how tax is divided by another',
    (tester) async {
      const always = {'registration_state': 'registered', 'reports_visible': true};
      for (final (may, asked, kept, sent) in const [
        (
          {'registrations': true, 'settings': false},
          'Registration number',
          'Return lines in use',
          {...always, 'registration_number': 'EX-100', 'registered_from': '2025-01-01'},
        ),
        (
          {'registrations': false, 'settings': true},
          'Return lines in use',
          'Registration number',
          {
            ...always,
            'enabled_categories': ['standard'],
          },
        ),
      ]) {
        final page = await openLegalScreen(
          tester,
          LegalModule.tax,
          permissions: _taxReader,
          answers: {
            '/tax/settings': _taxOf(may: may),
            '/tax/consistency': _agreement,
            'PUT /tax/settings/1': (
              202,
              _taxOf(
                may: may,
                waiting: [_change(mayDecide: false)],
                meta: {
                  'waits': {'text': 'It waits for somebody else.', 'text_ar': 'ينتظر شخصاً آخر.'},
                },
              ),
            ),
          },
        );
        final before = (page.times(asked), page.times(kept));
        await page.tap('Edit');
        expect(page.times(asked), greaterThan(before.$1));
        expect(page.times(kept), before.$2, reason: 'that is not theirs to change');

        await page.tap('Save');
        expect(_written(page).single.path, '/tax/settings/1');
        expect(_written(page).single.body, sent);
        expect(page.says('It waits for somebody else.'), isTrue);
        expect(page.lines, isNot(contains('Saved')), reason: 'nothing has changed yet');
      }

      final reader = await openLegalScreen(
        tester,
        LegalModule.tax,
        permissions: _taxReader,
        answers: {
          '/tax/settings': _taxOf(may: const {'registrations': false, 'settings': false}),
          '/tax/consistency': _agreement,
        },
      );
      expect(reader.lines, isNot(contains('Edit')));
    },
  );

  testWidgets('who may change nothing reads that nobody has set a company up', (tester) async {
    final told = _taxOf(may: const {'registrations': false, 'settings': false});
    final company = (told['data'] as List).single as Json;
    final page = await openLegalScreen(
      tester,
      LegalModule.tax,
      permissions: _taxReader,
      answers: {
        '/tax/settings': {
          ...told,
          'data': [
            {
              ...company,
              'settings': {
                ...company['settings'] as Json,
                'registration_state': 'unknown',
                'configured': false,
              },
            },
          ],
        },
        '/tax/consistency': _agreement,
      },
    );

    expect(page.says('Never configured'), isTrue, reason: '${page.lines}');
  });

  testWidgets('a tax with no line stands first and is decided from the piece that waits', (
    tester,
  ) async {
    Json tax(int id, String name, String? line) => {
      'id': id,
      'name': name,
      'rate': '5.0000',
      'amount_type': 'percent',
      'type_tax_use': 'sale',
      'category': line,
      'category_candidates': ['standard'],
      'active': true,
    };
    Future<LegalScreen> open({bool mayDivide = true}) => openLegalScreen(
      tester,
      LegalModule.tax,
      permissions: _taxReader,
      answers: {
        '/tax/settings': _taxOf(
          may: {'registrations': false, 'settings': mayDivide},
          taxes: [tax(1, 'Settled tax', 'standard'), tax(2, 'Open tax', null)],
        ),
        '/tax/consistency': _agreement,
        'PUT /tax/taxes/2/category': {'data': <String, dynamic>{}},
      },
    );

    final page = await open();
    for (final words in [
      'Registered for tax',
      'EX-100',
      'One tax has no line decided',
      'Return lines in use',
      'reported on: Example line',
      'Nothing here changes an amount.',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
    expect(
      page.lines.lastIndexOf('Open tax'),
      lessThan(page.lines.lastIndexOf('Settled tax')),
      reason: 'the one that waits comes first',
    );

    await page.tap('Decide: Open tax');
    await page.tap('Save');
    expect(_written(page).single.path, '/tax/taxes/2/category');
    expect(_written(page).single.body, {'category': null});

    final reader = await open(mayDivide: false);
    expect(reader.says('One tax has no line decided'), isTrue);
    expect(reader.says('Decide: Open tax'), isFalse);
  });

  testWidgets('a change of tax that waits is decided where it stands, over what was read', (
    tester,
  ) async {
    const may = {'registrations': true, 'settings': true};
    final page = await openLegalScreen(
      tester,
      LegalModule.tax,
      permissions: _taxReader,
      answers: {
        '/tax/settings': _taxOf(may: may, waiting: [_change()]),
        '/tax/consistency': _agreement,
        '/tax/changes/61': {
          'data': {
            ..._change(),
            'operation_label': 'Change what is said about a tax',
            'payload': {'registration_number': 'EX-200'},
            'payload_digest': 'digest-in-the-request',
            'events': <Json>[],
          },
        },
        'POST /tax/changes/61/approval': {'data': <String, dynamic>{}},
      },
    );
    expect(page.says('EX-100'), isTrue, reason: 'what holds now stands beside it');
    expect(page.says('EX-200'), isTrue);

    await page.tap('Read and decide');
    await page.tap('Approve');
    expect(_written(page).single.path, '/tax/changes/61/approval');
    expect(_written(page).single.body, {'seen_digest': 'digest-in-the-request'});

    final reader = await openLegalScreen(
      tester,
      LegalModule.tax,
      permissions: _taxReader,
      answers: {
        '/tax/settings': _taxOf(may: may, waiting: [_change(mayDecide: false)]),
        '/tax/consistency': _agreement,
      },
    );
    expect(reader.lines, isNot(contains('Read and decide')));
    expect(reader.says('It takes the approval of tax settings.'), isTrue);
  });

  // ─── The settings of the center ───

  test('the decisions that take two people are sent whole, and those that always do never', () {
    final now = {
      'decisions': [
        {'code': 'always', 'needs_two': true, 'always_needs_two': true, 'who_may_decide': 3},
        {'code': 'two', 'needs_two': true, 'who_may_decide': 3},
        {'code': 'one', 'needs_two': false, 'who_may_decide': 3},
        {'code': 'alone', 'needs_two': false, 'who_may_decide': 1},
      ],
      'subjects': [
        {
          'subject': {'code': 'sales'},
          'cadence': {'code': 'daily'},
        },
      ],
      'paid_research': {'on': false},
    };
    final decisions = rowsOf(now['decisions']);
    const none = CenterWishes();
    expect(none.against(now).count, 0);
    expect(none.against(now).body, isEmpty);

    final (:count, :body) = none.askTwoFor('one', true).lookAt('sales', 'weekly').against(now);
    expect(count, 2);
    expect(body, {
      'two_people_for': ['two', 'one'],
      'cadences': {'sales': 'weekly'},
    }, reason: 'what costs money was not touched, so nothing is said about it');

    final back = none.askTwoFor('one', true).askTwoFor('one', false).against(now);
    expect(back.count, 0, reason: 'turned on and off again is no change');

    // Nobody would be left to agree. One that asks already can still be turned off.
    expect(cannotAskTwo(decisions.last, on: false), isTrue);
    expect(cannotAskTwo(decisions.last, on: true), isFalse);
    expect(cannotAskTwo(decisions[2], on: false), isFalse);
  });

  testWidgets('what stays owed and is not known says why, and which of the taxes it is', (
    tester,
  ) async {
    const why = 'One payment has no exchange rate.';
    final stays = jsonDecode(jsonEncode(_staysOwed)) as Json;
    final data = stays['data'] as Json;
    final book = rowsOf(rowsOf(data['entities']).first['books']).first;
    final owed = rowsOf(book['owed']).first;
    (book['owed'] as List).add({
      ...owed,
      'label': 'Third example tax',
      'outstanding': unavailable('missing_exchange_rate', why),
    });
    book['owed_in_all'] = unavailable('missing_exchange_rate', why);
    const part = {
      'key': 'taxLedger',
      'name': 'Example register',
      'name_ar': 'سجل مثال',
      'may_be_turned_off': true,
      'keeps_its_records': true,
      'on': true,
      'decided': {'everywhere': null, 'places': <Json>[], 'entities': <Json>[]},
      'waiting': <Json>[],
      'needs': <Json>[],
    };
    final page = await openLegalScreen(
      tester,
      LegalModule.settings,
      permissions: _writer,
      answers: {
        '/legal/settings': const {
          'data': {
            'decisions': <Json>[],
            'subjects': <Json>[],
            'cadences': <Json>[],
            'paid_research': {'on': false, 'could_be_turned_on': false},
          },
        },
        '/legal/modules': const {
          'data': [part],
        },
        '/legal/choices/view': legalChoices(),
        '/legal/modules/taxLedger/stays': stays,
      },
    );
    await page.tap('Turn a part on or off');
    await page.tap('Example register');
    await page.tap('What to do');
    await page.tap('Turn it off');

    expect(
      page.says('On record as owed by First Trading and Third example tax, Kuwait: $why'),
      isTrue,
    );
  });

  testWidgets('a tax register is turned off for a reason, over what stays owed, and then waits', (
    tester,
  ) async {
    const register = '/legal/modules/taxLedger';
    const waits = {'text': 'It waits for somebody else.', 'text_ar': 'ينتظر شخصاً آخر.'};
    const part = {
      'key': 'taxLedger',
      'name': 'Example register',
      'name_ar': 'سجل مثال',
      'may_be_turned_off': true,
      'keeps_its_records': true,
      'on': true,
      'decided': {'everywhere': null, 'places': <Json>[], 'entities': <Json>[]},
      'waiting': <Json>[],
      'needs': <Json>[],
    };
    final page = await openLegalScreen(
      tester,
      LegalModule.settings,
      permissions: _writer,
      answers: {
        '/legal/settings': const {
          'data': {
            'decisions': <Json>[],
            'subjects': <Json>[],
            'cadences': <Json>[],
            'paid_research': {'on': false, 'could_be_turned_on': false},
          },
        },
        '/legal/modules': const {
          'data': [part],
        },
        '/legal/choices/view': legalChoices(),
        '$register/stays': _staysOwed,
        'PUT $register': (
          202,
          const {
            'data': [part],
            'meta': {'waits': waits},
          },
        ),
      },
    );
    await page.tap('Turn a part on or off');
    await page.tap('Example register');
    expect(page.says('What stays owed'), isFalse, reason: 'nobody said yet that it is turned off');

    await page.tap('What to do');
    await page.tap('Turn it off');
    expect(page.last('$register/stays').query, isEmpty, reason: 'it is asked for everybody');
    expect(page.says('1,250.000'), isTrue);
    await page.tap('Save');
    expect(_written(page), isEmpty, reason: 'whoever reads the register is told why');

    await page.enter('Why', 'The branch is closed.');
    await page.tap('What has not come yet');
    await page.tap(
      'Do not estimate a period that begins after today for a tax whose registration is on record '
      'as ended',
    );
    await page.tap('Save');
    expect(_written(page).single.path, register);
    expect(_written(page).single.body, {
      'reason': 'The branch is closed.',
      'on': false,
      'stops_estimates': true,
    });
    expect(page.says('It waits for somebody else.'), isTrue);
    expect(page.lines, isNot(contains('Saved')), reason: 'nothing has changed yet');
  });

  // ─── What each account is for ───

  testWidgets('a role several accounts have asks which of them, a long chart is read in parts and a refusal stands on '
      'the board', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.audit,
      page: (auth, filters) => AccountRolesScreen(auth: auth, filters: filters, companyId: 1),
      permissions: const ['legal.view', 'admin.view', 'admin.manage_settings'],
      answers: {
        '/admin/account-roles': {
          'data': {
            'company_id': 1,
            'company_name': 'First Trading',
            'accounts': [
              for (var at = 1; at <= 3; at++)
                _account(310 + at, 'Capital of partner $at', 'equity', 'owner_capital'),
              for (var at = 1; at <= 40; at++) _account(600 + at, 'Costs $at', 'expense'),
            ],
            'books_kept_here': <Object>[],
          },
          'meta': {
            'roles': [
              for (final (id, label) in const [
                ('owner_capital', "Owners' capital"),
                ('dividends', 'Dividends'),
              ])
                {
                  'id': id,
                  'label': label,
                  'label_ar': label,
                  'description': 'What $label means.',
                  'description_ar': 'معنى الدور.',
                  'groups': ['equity'],
                  'opens_with': null,
                },
            ],
            'named': 3,
          },
        },
        'PATCH /admin/account-roles/311': {'data': <String, dynamic>{}},
        'PATCH /admin/account-roles/312': 422,
      },
    );

    // Forty are drawn, and the rest when they are asked for.
    expect(page.says('Costs 37'), isTrue);
    expect(page.says('Costs 38'), isFalse);
    await page.tap('Load more');
    expect(page.says('Costs 40'), isTrue);

    Future<void> moveTo(String account, String role) async {
      // The accounts that have the role name it too; the first is its field on the board.
      await page.tap("Owners' capital", first: true);
      await page.tap(account);
      await page.tap('What $role means.');
    }

    await moveTo('Capital of partner 1', 'Dividends');
    expect(_written(page).single.path, '/admin/account-roles/311');
    expect(_written(page).single.body, {'role': 'dividends'});
    expect(find.byType(RefusalNote), findsNothing);

    await moveTo('Capital of partner 2', 'Dividends');
    expect(_written(page).last.path, '/admin/account-roles/312');
    expect(find.byType(RefusalNote), findsOneWidget);
  });

  testWidgets('an account is offered the roles its part of the chart allows, and gives one back', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.audit,
      page: (auth, filters) => AccountRolesScreen(auth: auth, filters: filters, companyId: 1),
      permissions: const ['legal.view', 'admin.view', 'admin.manage_settings'],
      answers: {
        '/admin/account-roles': {
          'data': {
            'company_id': 1,
            'company_name': 'First Trading',
            'accounts': [
              _account(310, 'Partner account', 'liability'),
              _account(320, 'Bank facility', 'liability', 'loan_received'),
            ],
            'books_kept_here': [
              {
                'entity_id': 4,
                'entity_name': 'Kept By Hand',
                'closed_accounts': [
                  {
                    'id': 1,
                    'code': null,
                    'name': 'Salaries',
                    'marked_by': 'Mona',
                    'marked_at': null,
                  },
                ],
                'accounts': <Object>[],
              },
            ],
          },
          'meta': {
            'roles': [
              for (final (id, label, groups) in const [
                ('owner_current_account', 'Owner or partner current account', ['liability']),
                ('loan_received', 'Loan received', ['liability']),
                ('stock_valuation', 'Stock valuation', ['asset']),
              ])
                {
                  'id': id,
                  'label': label,
                  'label_ar': 'دور ${id.length}',
                  'description': 'What $label means.',
                  'description_ar': 'معنى الدور.',
                  'groups': groups,
                  'opens_with': id == 'loan_received'
                      ? {'name': 'See owners and loans', 'name_ar': 'رؤية الملّاك والقروض'}
                      : null,
                },
            ],
            'named': 1,
            'note': 'Never written to Odoo.',
            'note_ar': 'لا يُكتب في Odoo.',
          },
        },
        'PATCH /admin/account-roles/310': {'data': <String, dynamic>{}},
        'PATCH /admin/account-roles/320': {'data': <String, dynamic>{}},
      },
    );
    expect(page.last('/admin/account-roles').query['company_id'], '1');
    expect(page.says('Accounts with a role: 1 of 2.'), isTrue);

    await page.tap('Partner account');
    expect(page.says('What Loan received means.'), isTrue);
    expect(page.says('What Stock valuation means.'), isFalse, reason: 'that is an asset');
    await page.tap('What Owner or partner current account means.');
    expect(_written(page).single.path, '/admin/account-roles/310');
    expect(_written(page).single.body, {'role': 'owner_current_account'});

    await page.tap('Bank facility');
    expect(page.says('Their entries take “See owners and loans”.'), isTrue);
    await page.tap('No role');
    expect(_written(page).last.path, '/admin/account-roles/320');
    expect(_written(page).last.body, {'role': null});

    // The same from the side of the role: pressed on the board, it is offered the accounts that can take it.
    await page.tap('Owner or partner current account');
    expect(page.says('Give “Owner or partner current account” to'), isTrue);
    expect(page.says('Liabilities, Loan received'), isTrue, reason: 'the role it would lose');
    await page.tap('Bank facility');
    expect(_written(page).last.path, '/admin/account-roles/320');
    expect(_written(page).last.body, {'role': 'owner_current_account'});

    // The accounts of books kept here have no role, and are marked on this page all the same.
    await page.tap('Kept By Hand');
    expect(page.says('Salaries'), isTrue);
  });
}
