/// What one person may do, read and decided on the phone: a decision about one permission keeps the
/// others, one given for a company names it, and what an owner or an adviser may do is not decided
/// here.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/models/user_admin.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/person_permissions_screen.dart';

import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _at = '/admin/users/7';

Json _permission(String key, String label, [Json over = const {}]) => {
  'key': key,
  'group': key.split('.').first,
  'label': label,
  'label_ar': '$label (بالعربية)',
  'description': null,
  'description_ar': null,
  'sensitive': false,
  'from_role': false,
  'override': null,
  'effective': false,
  'inert': null,
  'refines': <String>[],
  'by_company': true,
  'companies': <Json>[],
  'source': 'none',
  'conflict': false,
  ...over,
};

final _held = [
  _permission('finance.view', 'View finance', {
    'from_role': true,
    'effective': true,
    'source': 'role',
  }),
  _permission('tax.view_exposure', 'View amounts of tax', {
    'override': 'granted',
    'effective': true,
    'source': 'override',
    'conflict': true,
  }),
  _permission('tax.prepare_returns', 'Prepare tax returns', {
    'companies': [
      {'id': 1, 'name': 'First Trading'},
    ],
    'source': 'companies',
  }),
  _permission('tax.export', 'Export tax', {'override': 'revoked', 'source': 'override'}),
  _permission('tax.approve_returns', 'Approve tax returns', {'by_an_owner_only': true}),
];

Json _decides(String key, String label, [List<Json> people = const []]) => {
  'key': key,
  'label': label,
  'label_ar': '$label (بالعربية)',
  'description': null,
  'description_ar': null,
  'people': people,
};

Future<LegalScreen> _open(
  WidgetTester tester, {
  Json who = const {},
  List<Json>? rows,
  List<String> grantable = const ['finance.view', 'tax.approve_returns'],
  List<Json> byCompany = const [],
}) => openLegalScreen(
  tester,
  LegalModule.overview,
  permissions: const ['admin.view', 'admin.manage_users'],
  page: (auth, filters) => PersonPermissionsScreen(
    auth: auth,
    person: AdminUser.from({'id': 7, 'name': 'Example colleague', ...who}),
  ),
  answers: {
    '$_at/permissions': {
      'data': {
        'user': {
          'id': 7,
          'name': 'Example colleague',
          'is_owner': false,
          'from_outside': false,
          'role': null,
          ...who,
        },
        'permissions': rows ?? _held,
        'reach': {
          'companies': [
            {'id': 1, 'name': 'First Trading'},
            {'id': 2, 'name': 'Second Trading'},
          ],
          'connections': <Json>[],
          'implicit': false,
        },
      },
      'meta': {
        'counts': {'total': 5, 'held': 2, 'sensitive': 0, 'overridden': 2, 'conflicts': 1},
        'groups': ['finance', 'tax'],
        'grantable': grantable,
        'note': null,
        'note_ar': null,
      },
    },
    '$_at/company-permissions': {
      'data': {'user': <String, dynamic>{}, 'grants': byCompany},
      'meta': {
        'can_give': [
          {
            'key': 'tax.approve_returns',
            'label': 'Approve tax returns',
            'label_ar': 'اعتماد الإقرارات',
            'companies': [
              {'id': 2, 'name': 'Second Trading'},
            ],
          },
        ],
      },
    },
    '/admin/users/who-decides': {
      'data': [
        _decides('legal.approve_actions', 'Approve legal actions', [
          {'id': 3, 'name': 'Example reviewer', 'source': 'role', 'companies': <Json>[]},
          {
            'id': 4,
            'name': 'Example accountant',
            'source': 'companies',
            'companies': [
              {'id': 2, 'name': 'Second Trading'},
            ],
          },
        ]),
        _decides('tax.approve_returns', 'Approve returns of tax'),
      ],
      'meta': {
        'owners': [
          {'id': 1, 'name': 'Example owner'},
        ],
      },
    },
    'PATCH $_at': {
      'data': {'id': 7, 'name': 'Example colleague'},
    },
    'POST $_at/company-permissions': (201, {'data': <Json>[]}),
  },
);

/// How often the words stand there: the page under the sheet names what was decided by the same words, so a choice of
/// the sheet is one more of them.
int _often(LegalScreen page, String words) => page.lines.where((line) => line == words).length;

void main() {
  testWidgets('a decision about one permission is sent with every earlier one', (tester) async {
    final page = await _open(tester);

    await page.tap('Tax');
    expect(page.says('Only for First Trading'), isTrue);

    await page.tap('Approve tax returns');
    await page.tap('For this person');
    await page.tap('Always allow');
    await page.tap('Save changes');

    // What the role answers for, and what was given for one company, is no decision and is not sent.
    expect(page.last(_at).body, {
      'permission_overrides': [
        {'key': 'tax.view_exposure', 'granted': true},
        {'key': 'tax.export', 'granted': false},
        {'key': 'tax.approve_returns', 'granted': true},
      ],
    });
  });

  testWidgets('a permission the reader does not hold is not theirs to give', (tester) async {
    final page = await _open(tester);

    await page.tap('Tax');
    final allows = _often(page, 'Always allow');
    final denies = _often(page, 'Always deny');
    await page.tap('Prepare tax returns');
    await page.tap('For this person');

    expect(_often(page, 'Always deny'), denies + 1);
    expect(_often(page, 'Always allow'), allows);
  });

  testWidgets(
    'one that decides says that only an owner gives it, and who holds it is on the page',
    (tester) async {
      // The reader holds the approval as well as the rest, and passes on only the rest.
      final page = await _open(tester, grantable: const ['finance.view', 'tax.export']);

      expect(page.says('Who may decide today'), isTrue);
      await page.tap('Who may decide today');
      expect(page.says('Every owner holds them all: Example owner.'), isTrue);
      expect(page.says('Example reviewer, with their role'), isTrue);
      expect(page.says('Example accountant, only for Second Trading'), isTrue);
      expect(page.says('Nobody but an owner.'), isTrue);

      await page.tap('Tax');
      expect(page.says('Only an owner gives this permission.'), isTrue);
      final allows = _often(page, 'Always allow');
      final denies = _often(page, 'Always deny');
      await page.tap('Approve tax returns');
      await page.tap('For this person');
      expect(_often(page, 'Always deny'), denies + 1);
      expect(_often(page, 'Always allow'), allows);
    },
  );

  testWidgets(
    'what was given for one company says its days, and can be taken back while it counts',
    (tester) async {
      Json grant(int id, String company, String state, {Json? ended}) => {
        'id': id,
        'permission': {'label': 'Approve tax returns', 'label_ar': 'اعتماد الإقرارات'},
        'company': {'id': id, 'name': company},
        'purpose': null,
        'given_by': 'Example owner',
        'given_at': '2026-01-05T08:00:00Z',
        'from': '2026-01-05T08:00:00Z',
        'until': '2026-06-30T08:00:00Z',
        'state': state,
        'needs': <Json>[],
        'ended': ended,
      };
      final page = await _open(
        tester,
        byCompany: [
          grant(1, 'First Trading Counts', 'counts'),
          grant(2, 'Second Trading Ran', 'ran_out', ended: {'at': '2026-06-30T08:00:00Z'}),
          grant(
            3,
            'Third Trading Taken',
            'taken_back',
            ended: {
              'at': '2026-03-01T08:00:00Z',
              'by': 'Example administrator',
              'reason': 'The work went elsewhere',
              'reason_ar': 'The work went elsewhere',
            },
          ),
        ],
      );

      expect(page.says('First Trading Counts'), isTrue);
      expect(_often(page, 'Take it back'), 1);
      expect(page.says('Second Trading Ran'), isFalse);
      await page.tap('2 that no longer count');
      expect(page.says('Second Trading Ran'), isTrue);
      expect(page.says('Third Trading Taken'), isTrue);
      expect(page.says('The work went elsewhere'), isTrue);
      expect(_often(page, 'Take it back'), 1, reason: 'what is over is not taken back again');
    },
  );

  testWidgets('one is given for the only company it may be given for', (tester) async {
    final page = await _open(tester);

    await page.tap('Give one for some companies');
    await page.tap('Permission');
    await page.tap('Approve tax returns');
    await page.enter('What it is for', 'Approves the returns of this company.');
    await page.tap('Give it');

    // The page reads itself again afterwards, so this is the last thing sent and not the last asked.
    final given = page.asked.lastWhere((one) => one.method == 'POST');
    final sent = given.body! as Map;
    expect(given.path, '$_at/company-permissions');
    expect(sent['permission'], 'tax.approve_returns');
    expect(sent['company_ids'], [2]);
    expect(sent['purpose'], 'Approves the returns of this company.');
  });

  testWidgets('what an owner or an adviser may do is read, and decided elsewhere', (tester) async {
    for (final (who, words) in const [
      ({'is_owner': true}, 'The owner holds everything'),
      ({'from_outside': true}, 'Their engagements decide this'),
    ]) {
      final page = await _open(
        tester,
        who: who,
        rows: [
          _permission('tax.view_exposure', 'View amounts of tax', {'effective': true}),
        ],
      );
      expect(page.says(words), isTrue);
      expect(page.says('Give one for some companies'), isFalse);

      await page.tap('Tax');
      expect(page.says('Allowed'), isTrue);
      await page.tap('View amounts of tax');
      expect(page.says('Save changes'), isFalse, reason: words);
    }
  });
}
