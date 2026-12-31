/// Who opens one legal entity's records, on a handset: read, given and taken back.
///
/// What is given by name reaches one entity and ends. The page has to say what somebody really
/// loses when it is taken back, because a person who also holds a company of the entity loses
/// nothing they can see.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/legal/entity_access_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_company.dart' show openCompany, recordOf;
import 'legal_papers.dart';
import 'legal_screen.dart';

const _path = '/legal/entities/1/access';
const _all = ['legal.view', 'legal.manage_entities', 'legal.manage_advisors'];

String _day(DateTime day) => day.toIso8601String().substring(0, 10);

/// The picker reads the clock, so the furthest day an adviser may have is counted from today.
final _latest = DateTime.now().toUtc().add(const Duration(days: 200));

Json _person([Json over = const {}]) => {
  'id': 8,
  'name': 'Example planner',
  'you': false,
  'opens_the_centre': true,
  ...over,
};

Json _grant([Json over = const {}]) => {
  'id': 11,
  'person': _person(),
  'kind': 'colleague',
  'purpose': 'Following the ledger',
  'given_by': 'Example owner',
  'given_at': '2026-12-17T16:00:00Z',
  'expires_at': null,
  'stands': true,
  'ended': null,
  'replaces': null,
  ...over,
};

final _kinds = {
  'colleague': both('Somebody who works here', 'شخص يعمل هنا'),
  'advisor': both('An adviser from outside', 'مستشار من الخارج'),
};

Json _access([Json over = const {}, List<String> may = const ['colleague', 'advisor']]) => {
  'data': {
    'entity': {'id': 1, 'name': 'Example Trading Company', 'name_ar': 'شركة المثال التجارية'},
    'owners': [
      _person({'id': 1, 'name': 'Example owner', 'you': true}),
    ],
    'companies': [
      {
        'company': {'id': 1, 'name': 'Example Trading'},
        'people': [
          _person({'id': 5, 'name': 'Example clerk'}),
          _person({'id': 6, 'name': 'Example reviewer'}),
        ],
      },
    ],
    'companies_not_named': 0,
    'grants': [_grant()],
    ...over,
  },
  'meta': {
    'as_of': '2026-12-22T09:00:00Z',
    'kinds': [
      for (final key in may) {'key': key, ..._kinds[key]!},
    ],
    'words': _kinds,
    'latest_end_for_an_advisor': _day(_latest),
  },
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.entities,
  answers: {_path: answer, ...more},
  page: (auth, _) => EntityAccessScreen(auth: auth, id: 1),
  permissions: _all,
  locale: locale,
  textScale: textScale,
);

List<Asked> _written(LegalScreen page) =>
    page.asked.where((request) => request.method != 'GET').toList();

/// Answers a question about a day by typing it into the calendar.
Future<void> _choose(LegalScreen page, String label, DateTime day) async {
  await page.tap(label);
  await page.tester.tap(find.byTooltip('Switch to input'));
  await page.settle();
  await page.tester.enterText(
    find.descendant(of: find.byType(DatePickerDialog), matching: find.byType(TextField)),
    '${'${day.month}'.padLeft(2, '0')}/${'${day.day}'.padLeft(2, '0')}/${day.year}',
  );
  await page.tap('Take this day');
}

void main() {
  testWidgets('the way to it is on the entity’s page, for whoever may let somebody in', (
    tester,
  ) async {
    for (final (permissions, offered) in const [
      (['legal.view', 'legal.manage_entities'], true),
      (['legal.view', 'legal.manage_advisors'], true),
      (['legal.view', 'legal.approve_actions'], false),
    ]) {
      final page = await openCompany(tester, {
        ...recordOf(),
        _path: _access(),
      }, permissions: permissions);
      expect(page.says('Who can open it'), offered, reason: '$permissions');
      if (!offered) continue;

      await page.tap('Who can open it');
      expect(page.says('Who can open Example Trading Company'), isTrue);
    }
  });

  testWidgets('everybody who reaches the entity is on the page, with how they reach it', (
    tester,
  ) async {
    final page = await _open(tester, _access());

    expect(
      page.reads([
        'Example planner',
        'Following the ledger',
        'Somebody who works here\nNo last day',
      ]),
      isTrue,
    );
    expect(page.reads(['Owners', '1', 'Example owner (you)']), isTrue);
    // A line each, so that a name in the other alphabet is not broken by the ones beside it.
    expect(page.reads(['Example Trading', '2', 'Example clerk', 'Example reviewer']), isTrue);
    for (final unsaid in ['Not recorded', 'no permission', 'more compan', 'ended']) {
      expect(page.says(unsaid), isFalse, reason: unsaid);
    }
  });

  testWidgets('what is not known, not enough or not told is said', (tester) async {
    final page = await _open(
      tester,
      _access({
        'companies_not_named': 2,
        'companies': <Json>[],
        'owners': <Json>[],
        'grants': [
          _grant({
            'purpose': null,
            'expires_at': '2027-01-31T20:59:59Z',
            'person': _person({'opens_the_centre': false}),
          }),
          _grant({
            'id': 12,
            'stands': false,
            'ended': {'at': '2026-12-01T20:59:59Z', 'by': null, 'reason': null, 'ran_out': true},
          }),
          _grant({
            'id': 13,
            'stands': false,
            'ended': {
              'at': '2026-12-17T16:00:00Z',
              'by': 'Example owner',
              'reason': 'The budget is agreed.',
              'ran_out': false,
            },
          }),
        ],
      }),
    );

    expect(page.says('What it is for: Not recorded'), isTrue);
    expect(page.says('Last day: 31 Jan 2027'), isTrue);
    // How far that is stands between them, and changes with the day of the test.
    expect(
      page.reads(['The first leave to end', '', 'Example planner', 'Last day: 31 Jan 2027']),
      isTrue,
    );
    expect(page.says('Has no permission for the legal pages yet'), isTrue);
    expect(page.reads(['Owners', 'Nobody']), isTrue);
    expect(page.says('2 more companies let people in. They are not among yours'), isTrue);
    expect(page.times('Take it back'), 1, reason: 'what has ended is not ended again');

    await page.tap('2 that have ended');
    expect(page.says('Ran out on 1 Dec 2026'), isTrue);
    expect(
      page.reads([
        'Taken back by Example owner on 17 Dec 2026, 19:00',
        'Example planner',
        'The budget is agreed.',
      ]),
      isTrue,
    );
  });

  testWidgets('an adviser engaged from a later day has not ended, and opens nothing yet', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _access({
        'grants': [
          _grant({'id': 14, 'kind': 'advisor', 'stands': false, 'ended': null}),
        ],
      }),
    );

    expect(page.says('Has not begun yet, and opens nothing until then.'), isTrue);
    expect(page.says('ended'), isFalse);
    expect(page.times('Take it back'), 1);
  });

  testWidgets('somebody is let in for a purpose, and an adviser until a day', (tester) async {
    final page = await _open(
      tester,
      _access({'grants': <Json>[]}),
      more: {
        'POST $_path': (
          201,
          {
            'data': _grant({
              'person': _person({'opens_the_centre': false}),
            }),
          },
        ),
      },
    );
    expect(page.says('Nobody. Whoever opens these records does so as an owner'), isTrue);

    await page.tap('Let somebody in');
    await page.tap('Let them in');
    expect(_written(page), isEmpty, reason: 'nobody was named, and for nothing');

    await page.enter('The name they sign in with', ' planner@example.test ');
    await page.tap('Who they are');
    await page.tap('An adviser from outside');
    await page.enter('What it is for', 'Reading the ledger of last year');
    await page.tap('Let them in');
    expect(_written(page), isEmpty, reason: 'no last day');

    await _choose(page, 'Last day', _latest);
    await page.enter('What it is for', 'Too short');
    await page.tap('Let them in');
    expect(_written(page), isEmpty, reason: 'nine letters say nothing');

    await page.enter('What it is for', 'Reading the ledger of last year');
    await page.tap('Let them in');

    expect(_written(page).single.path, _path);
    expect(_written(page).single.body, {
      'sign_in_name': 'planner@example.test',
      'kind': 'advisor',
      'purpose': 'Reading the ledger of last year',
      'until': _day(_latest),
    });
    expect(
      page.says('Example planner was let in, and still needs a permission for the legal pages'),
      isTrue,
    );
    expect(page.asked.where((one) => one.path == _path && one.method == 'GET'), hasLength(2));
  });

  testWidgets('a day that suits a colleague is taken away where an adviser may not have it', (
    tester,
  ) async {
    final page = await _open(tester, _access());
    await page.tap('Let somebody in');
    await page.enter('The name they sign in with', 'planner@example.test');
    await page.enter('What it is for', 'Reading the ledger of last year');
    await page.tap('Who they are');
    await page.tap('Somebody who works here');
    await _choose(page, 'Last day', _latest.add(const Duration(days: 30)));

    await page.tap('Who they are');
    await page.tap('An adviser from outside');
    expect(page.says('At the latest '), isTrue);
    await page.tap('Let them in');
    expect(_written(page), isEmpty, reason: 'the adviser has no last day now');
    expect(page.says('This is needed first.'), isTrue);
  });

  testWidgets('whoever may let in one kind of person is not asked which, and is told', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _access(const {}, const ['colleague']),
      more: {
        'POST $_path': (
          422,
          {
            'message': 'Refused',
            'details': [
              {'key': 'no_such_person', ...both('Nobody signs in with that name.', 'لا أحد.')},
            ],
          },
        ),
      },
    );
    await page.tap('Let somebody in');
    expect(page.says('Works here and holds no company of this entity.'), isTrue);
    expect(page.says('Who they are'), isFalse);

    await page.enter('The name they sign in with', 'nobody@example.test');
    await page.enter('What it is for', 'Following the ledger');
    await page.tap('Let them in');
    expect((_written(page).single.body! as Json)['kind'], 'colleague');
    expect((_written(page).single.body! as Json)['until'], isNull);
    expect(page.says('Nobody signs in with that name.'), isTrue);
    expect(find.text('nobody@example.test'), findsOneWidget, reason: 'what was typed stays');

    final reader = await _open(tester, _access(const {}, const []));
    expect(reader.says('Let somebody in'), isFalse);
  });

  testWidgets('taking it back says what the person really loses', (tester) async {
    for (final (over, said) in <(Json, String)>[
      (const {}, 'Example planner loses these records at once: pages, files'),
      (const {'companies_not_named': 1}, 'loses these records at once, unless one of the'),
      (
        {
          'grants': [
            _grant({
              'person': _person({'id': 5, 'name': 'Example clerk'}),
            }),
          ],
        },
        'Example clerk goes on reaching these records through Example Trading.',
      ),
    ]) {
      final page = await _open(
        tester,
        _access(over),
        more: {
          'POST $_path/11/revocation': {'data': _grant()},
        },
      );
      await page.tap('Take it back');
      expect(page.says(said), isTrue, reason: said);

      await page.tap('Take it back');
      expect(_written(page), isEmpty, reason: 'nobody said why');

      await page.enter('Reason', 'The work is done.');
      await page.tap('Take it back');
      expect(_written(page).single.path, '$_path/11/revocation');
      expect(_written(page).single.body, {'reason': 'The work is done.'});
      expect(page.says('Taken back.'), isTrue);
    }
  });

  testWidgets('an entity this reader does not reach is one that is not here', (tester) async {
    final page = await _open(tester, 404);

    expect(page.says('This legal entity does not exist, or you do not reach it.'), isTrue);
  });

  testWidgets('in Arabic nothing is left in English, turned round or cut, at large text', (
    tester,
  ) async {
    void sound(LegalScreen page) {
      expect(page.driftingFigures(), isEmpty);
      expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
      expect(
        {
          for (final line in page.lines)
            for (final found in RegExp(r'[A-Za-z][A-Za-z ]*[A-Za-z]').allMatches(line)) found[0]!,
        }.difference({
          ...['Example owner', 'Example clerk', 'Example reviewer', 'Example planner'],
          ...['Example Trading', 'Following the ledger'],
        }),
        isEmpty,
      );
      expect(clippedIn(tester, find.byType(MaterialApp)), isEmpty);
    }

    final page = await _open(
      tester,
      _access({
        'companies_not_named': 3,
        'grants': [
          _grant({'purpose': null, 'expires_at': '2027-01-31T20:59:59Z'}),
          _grant({
            'id': 12,
            'stands': false,
            'ended': {'at': '2026-12-01T20:59:59Z', 'by': null, 'reason': null, 'ran_out': true},
          }),
        ],
      }),
      locale: 'ar',
      textScale: 1.5,
    );
    await page.tap('إذن واحد انتهى');
    sound(page);

    await page.tap('السماح لشخص');
    sound(page);
  });
}
