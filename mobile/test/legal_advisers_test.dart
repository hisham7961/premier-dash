/// The pages of whoever looks after advisers from outside: inviting and engaging them, and the
/// rooms a paper is shown in to somebody without an account.
///
/// Nothing leaves by itself. A link is made here, shown once and passed on by hand; an engagement
/// opens nothing before somebody else has agreed; and what a room cannot prevent is said before
/// there is a link to it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart' show Strings;
import 'package:premier_dashboard/models/papers.dart' show amidLine;
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart' show FiltersController;
import 'package:premier_dashboard/ui/screens/legal/advice_screens.dart';
import 'package:premier_dashboard/ui/screens/legal/adviser_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/data_room_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/engagement_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;

import 'layout_fit.dart';
import 'legal_advice.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _people = '/legal/advisors';
const _engaged = '/legal/entities/1/engagements';
const _rooms = '/legal/entities/1/data-rooms';
const _entity = {
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
};

Future<LegalScreen> _advisers(
  WidgetTester tester, {
  List<Json> people = const [],
  List<Json> engaged = const [],
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.advisors,
  permissions: looksAfterAdvisers,
  answers: {
    _people: advisers(people),
    _engaged: engagedHere(engaged),
    '$_engaged/4/assignments': assigned(),
    ...more,
  },
  locale: locale,
  textScale: textScale,
);

Future<LegalScreen> _room(
  WidgetTester tester,
  Json answer, {
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.dataRoom,
  permissions: looksAfterAdvisers,
  page: (auth, filters) => DataRoomScreen(
    desk: Desk(auth: auth, filters: filters, entity: _entity),
    id: 3,
  ),
  answers: {'$_rooms/3': answer, ...more},
  locale: locale,
  textScale: textScale,
);

/// An engagement as whoever gave it reads it.
Json _given([Json over = const {}]) => {
  ...engagement(),
  'adviser': {'id': 41, 'name': 'Salem Example'},
  'given_by': 'Reem Example',
  'given_at': '2026-01-01T08:00:00Z',
  'waiting': {'reviews': 0, 'requests': 0},
  ...over,
};

void main() {
  // ─── Inviting and engaging ───

  testWidgets('an invitation is passed on by hand, and its link is said once', (tester) async {
    const link = 'https://fixtures.test/invitation#3f9a51';
    final copied = watchClipboard(tester);
    final page = await _advisers(
      tester,
      more: {
        'POST $_people': (
          201,
          {
            'data': adviser({
              'link': link,
              'invitation': {'state': 'open', 'expires_at': '2026-12-29T08:00:00Z'},
            }),
            'meta': {'note': worded('Nothing was sent to them.', 'لم يُرسل إليه شيء.')},
          },
        ),
      },
    );

    await page.tap(en('legal.adviser.invite.title'));
    await page.enter(en('legal.adviser.invite.name'), 'Salem Example');
    await page.tap(en('legal.adviser.invite.role'));
    await page.tap('External lawyer');
    await page.enter(en('legal.adviser.invite.signIn'), 'salem@adviser.test');
    await page.tap(en('legal.adviser.invite.act'));

    expect(page.sent('POST', _people), {
      'name': 'Salem Example',
      'email': 'salem@adviser.test',
      'role': 'external_lawyer',
      'locale': 'en',
    });
    expect(find.text(link), findsOneWidget);
    expect(page.says('Nothing was sent to them.'), isTrue);

    // Closing it before it was copied would lose it, so that is said first.
    await page.tap(en('app.close'));
    expect(page.says(en('legal.link.uncopied')), isTrue);
    expect(find.text(link), findsOneWidget);

    await page.tap(en('legal.link.copy'));
    expect(copied(), link);
    await page.tap(en('app.close'));
    expect(find.text(link), findsNothing);
  });

  testWidgets('each engagement says its first and its last day, and one ended early who ended it', (
    tester,
  ) async {
    Json held(int id, String from, String until, String state, [Json over = const {}]) =>
        engagement({
          'id': id,
          'from': from,
          'until': until,
          'state': state,
          'state_label': named(state, state),
          ...over,
        });
    final page = await _advisers(
      tester,
      people: [adviser()],
      engaged: [
        held(4, '2026-12-13', '2037-01-09', 'standing'),
        held(5, '2037-02-01', '2037-04-07', 'not_begun'),
        held(6, '2026-10-19', '2037-02-26', 'revoked', {
          'ended_at': '2026-12-10T10:00:00Z',
          'ended_by': 'Huda Example',
          'ended_because': 'The work went to another office.',
          'purpose': 'The yearly return',
          'waiting': {'reviews': 0, 'requests': 2},
        }),
      ],
    );

    expect(page.says('13 Dec 2026 – 9 Jan 2037'), isTrue);
    expect(page.says('1 Feb 2037 – 7 Apr 2037'), isTrue);
    await page.tap(Strings(const Locale('en')).plural('legal.adviser.overCount', 1));
    expect(page.says('19 Oct 2026 – 26 Feb 2037'), isTrue);
    expect(page.says('Huda Example'), isTrue);
    // What it was for, why it ended and what it left open, which nobody at work asks for any more.
    expect(page.says('The yearly return'), isTrue);
    expect(page.says('The work went to another office.'), isTrue);
    expect(page.says(Strings(const Locale('en')).plural('legal.adviser.waitsForUs', 2)), isTrue);
  });

  testWidgets('an account that was not opened says in the list that its link was taken back', (
    tester,
  ) async {
    Json invited(int id, String name, String state, String words) => adviser({
      'id': id,
      'name': name,
      'vouched': false,
      'invitation': {
        'state': state,
        'state_label': named(words, words),
        'expires_at': '2026-12-29T08:00:00Z',
      },
    });
    final page = await _advisers(
      tester,
      people: [
        invited(42, 'Hana Example', 'withdrawn', 'Taken back'),
        invited(43, 'Noor Example', 'expired', 'Ran out'),
        invited(44, 'Dana Example', 'open', 'Not opened yet'),
      ],
    );

    expect(page.says('Taken back'), isTrue);
    expect(page.says('Ran out'), isTrue);
    expect(page.says('Not opened yet'), isFalse);
  });

  testWidgets('engaging somebody says that it opens nothing before a second person agrees', (
    tester,
  ) async {
    final page = await _advisers(
      tester,
      people: [adviser()],
      more: {
        'POST $_engaged': (
          202,
          {
            'data': null,
            'meta': {'waits_for_approval': true, 'approval_id': 88},
          },
        ),
      },
    );
    const why = 'Reading the contracts of the year before they are renewed.';

    await page.tap(en('legal.adviser.engage.title'));
    expect(page.says(en('legal.adviser.engage.second')), isTrue);
    await page.tap(en('legal.adviser.engage.who'));
    await page.tap('Salem Example');
    await page.tap(en('legal.adviser.engage.field'));
    await page.tap('Law');
    await page.enter(en('legal.adviser.engage.purpose'), why);
    await page.tap(en('legal.adviser.engage.until'));
    await page.tap('Take this day');
    await page.tap(en('legal.adviser.engage.ask'));

    // What such an adviser usually reads was filled in, and nothing that is withheld was opened.
    expect(
      page.sent('POST', _engaged),
      allOf(
        containsPair('discipline', 'law'),
        containsPair('purpose', why),
        containsPair('areas', ['documents', 'cases']),
        containsPair('opens', isEmpty),
        containsPair('copies', false),
        containsPair('until', isNotNull),
      ),
    );
    expect(page.says(en('legal.adviser.engage.waits')), isTrue);
  });

  testWidgets('what somebody may not see themselves is not theirs to open to an adviser', (
    tester,
  ) async {
    final page = await _advisers(
      tester,
      people: [adviser()],
      more: {
        _engaged: engagedHere(const [], {
          'beyond_you': ['cases', 'accounting', 'copies'],
        }),
      },
    );

    await page.tap(en('legal.adviser.engage.title'));
    // Beneath each of the two lists it is about, and in place of the answer about copies.
    expect(page.times(en('legal.adviser.engage.beyond')), 2);
    expect(page.says(en('legal.adviser.engage.noCopies')), isTrue);
    expect(
      tester
          .widget<SwitchListTile>(
            find.widgetWithText(SwitchListTile, en('legal.adviser.engage.mayCopy')),
          )
          .onChanged,
      isNull,
    );

    // Such an adviser usually reads the cases as well. They are not filled in here, nor offered.
    await page.tap(en('legal.adviser.engage.field'));
    await page.tap('Law');
    expect(page.says('Documents and letters'), isTrue);
    expect(page.says('Cases and risks'), isFalse);
    await page.tap(en('legal.adviser.engage.parts'));
    expect(page.says('Returns'), isTrue);
    expect(page.says('Cases and risks'), isFalse);
  });

  testWidgets('who waits for us leads the list, and one that has ended is folded away', (
    tester,
  ) async {
    final page = await _advisers(
      tester,
      people: [adviser()],
      engaged: [
        _given({
          'waiting': {'reviews': 1, 'requests': 2},
        }),
        _given({
          'id': 5,
          'state': 'ended',
          'state_label': named('Ended', 'انتهى'),
          'adviser': {'id': 42, 'name': 'Hana Example'},
        }),
      ],
    );

    expect(page.says(enCount('legal.adviser.waitsForUs', 2)), isTrue);
    expect(page.lines.where((line) => line.contains('Hana Example')), isEmpty);

    await page.tap(enCount('legal.adviser.overCount', 1));
    expect(page.says('Hana Example'), isTrue);
  });

  testWidgets('an engagement leads with what the adviser asked for, and says what it opens', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.advisors,
      permissions: looksAfterAdvisers,
      page: (auth, filters) => EngagementScreen(
        desk: Desk(auth: auth, filters: filters, entity: _entity),
        id: 4,
      ),
      answers: {
        '$_engaged/4/assignments': assigned(),
        '$_engaged/4': {
          'data': _given({
            'reviews': const <Json>[],
            'requests': [request()],
            'notes': const <Json>[],
            'documents': const <Json>[],
          }),
          'meta': {'choices': choices, 'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.')},
        },
      },
    );

    expect(page.says('The customs papers of July'), isTrue);
    expect(page.lines, contains(en('legal.adviser.answer.title')));
    expect(page.reads([en('legal.adviser.opens'), 'Documents and letters']), isTrue);
    expect(page.reads([en('legal.adviser.staysClosed'), 'Cases and risks']), isTrue);
  });

  testWidgets('a request that is finished with and has no answer says that nobody answered', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.advisors,
      permissions: looksAfterAdvisers,
      page: (auth, filters) => RequestScreen(
        desk: Desk(auth: auth, filters: filters, entity: _entity),
        id: 21,
        engagement: 4,
      ),
      answers: {
        '$_engaged/4': {
          'data': _given({
            'reviews': const <Json>[],
            'notes': const <Json>[],
            'documents': const <Json>[],
            'requests': [
              {
                ...request(),
                'state': 'closed',
                'state_label': {'name': 'Finished with', 'name_ar': 'انتهى أمره'},
                'answered_at': null,
                'taken_back_because': null,
              },
            ],
          }),
          'meta': {'choices': choices, 'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.')},
        },
      },
    );

    expect(page.says('Nobody has answered yet.'), isTrue);
  });

  testWidgets(
    'the work on a request says of its reason and its day only what the request does not',
    (tester) async {
      final asked = request();
      Future<LegalScreen> open(Json work) => openLegalScreen(
        tester,
        LegalModule.advisors,
        permissions: looksAfterAdvisers,
        page: (auth, filters) => RequestScreen(
          desk: Desk(auth: auth, filters: filters, entity: _entity),
          id: 21,
          engagement: 4,
        ),
        answers: {
          '$_engaged/4': {
            'data': _given({
              'requests': [
                {
                  ...asked,
                  'work': {
                    'id': 9,
                    'what': {
                      'en': 'Answer what an adviser asked for',
                      'ar': 'الرد على ما طلبه المستشار',
                    },
                    'detail': asked['detail'],
                    'holder': 'Reem Example',
                    'asked_by': 'Salem Example',
                    'asked_at': '2026-12-21T08:00:00Z',
                    'target_on': asked['needed_on'],
                    'state': {'code': 'open', 'en': 'Not started', 'ar': 'لم يبدأ'},
                    ...work,
                  },
                },
              ],
              for (final part in ['reviews', 'notes', 'documents']) part: const <Json>[],
            }),
            'meta': {'choices': choices, 'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.')},
          },
        },
      );
      final by = en('legal.duty.work.by', {'date': '27 Dec 2026'});

      var page = await open(const {});
      expect(page.reads([en('legal.workOn.title'), 'Reem Example', 'Not started']), isTrue);
      expect(page.times('${asked['detail']}'), 1);
      expect(page.says(by), isFalse);

      page = await open(const {'detail': 'Ask the carrier first.', 'target_on': '2026-12-26'});
      expect(page.says('Ask the carrier first.'), isTrue);
      expect(page.says(en('legal.duty.work.by', {'date': '26 Dec 2026'})), isTrue);
    },
  );

  Future<LegalScreen> theirPage(
    WidgetTester tester,
    List<Json> rows, {
    Map<String, Object>? more,
  }) => openLegalScreen(
    tester,
    LegalModule.advisors,
    permissions: looksAfterAdvisers,
    page: (auth, filters) => EngagementScreen(
      desk: Desk(auth: auth, filters: filters, entity: _entity),
      id: 4,
    ),
    answers: {
      '$_engaged/4': {
        'data': _given({
          for (final list in const ['reviews', 'requests', 'notes', 'documents'])
            list: const <Json>[],
        }),
        'meta': {'choices': choices, 'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.')},
      },
      '$_engaged/4/assignments': assigned(rows),
      ...?more,
    },
  );

  testWidgets('an engagement that is over says as well that nobody wrote a note', (tester) async {
    final page = await theirPage(
      tester,
      const [],
      more: {
        '$_engaged/4': {
          'data': engagement({
            'state': 'ended',
            'state_label': named('Ended', 'انتهى'),
            'ended_at': '2026-12-20T10:00:00Z',
            'ended_by': 'Huda Example',
            for (final list in const ['reviews', 'requests', 'notes', 'documents'])
              list: const <Json>[],
          }),
          'meta': const <String, Object?>{},
        },
      },
    );

    expect(
      page.reads([
        en('legal.adviser.notes'),
        en('legal.adviser.notesBody'),
        en('legal.adviser.note.none'),
      ]),
      isTrue,
    );
    expect(page.says(en('legal.adviser.note.write')), isFalse);
  });

  testWidgets(
    'an engagement says what the adviser sees, and that it is nothing until it is given',
    (tester) async {
      var page = await theirPage(tester, const []);
      expect(page.says(en('legal.adviser.assign.none')), isTrue);

      page = await theirPage(tester, [
        given(),
        given({'id': 22, 'title': 'The lease', 'state': 'taken_back', 'ended_by': 'Huda Example'}),
      ]);
      expect(page.says('The bank asks for the renewed licence'), isTrue);
      expect(page.says('To draft the reply.'), isTrue);
      // Behind its kind on one line, so it begins small.
      expect(page.says(amidLine(en('legal.adviser.assign.toRead'))), isTrue);
      expect(page.says(en('legal.adviser.assign.overOne')), isTrue);
    },
  );

  testWidgets('what was given for one thing stands together, and each is taken back by its name', (
    tester,
  ) async {
    final page = await theirPage(tester, [
      given(),
      given({'id': 22, 'title': 'The lease'}),
      given({'id': 23, 'title': 'The licence', 'purpose': 'To renew it.'}),
    ]);

    expect(page.times('To draft the reply.'), 1);
    expect(page.times('To renew it.'), 1);
    expect(
      page.lines.indexOf('To draft the reply.'),
      lessThan(page.lines.indexOf('The bank asks for the renewed licence')),
    );

    await page.tap('The lease');
    await page.tap(en('legal.adviser.assign.takeBack'));
    expect(page.says(en('legal.adviser.assign.takeBackBody')), isTrue);
    expect(page.times('The lease'), 2, reason: 'the window names what it takes back');
  });

  testWidgets('a record is given by its name, for a purpose, to read or to take away', (
    tester,
  ) async {
    final page = await theirPage(
      tester,
      const [],
      more: {
        '$_engaged/4/assignable': {
          'data': [
            {'id': 12, 'title': 'The bank asks for the renewed licence', 'title_ar': null},
          ],
        },
        'POST $_engaged/4/assignments': {'data': const <Json>[]},
      },
    );
    await page.tap(en('legal.adviser.assign.act'));
    // A letter is the only kind this engagement names, so it is chosen already.
    expect(page.lines, isNot(contains('A case')));
    expect(page.lines, isNot(contains(en('legal.adviser.assign.page'))));
    await page.tap(en('legal.adviser.assign.which'));
    await page.enter(en('app.search'), 'bank');
    await page.tap('The bank asks for the renewed licence');
    await page.enter(en('legal.adviser.assign.purpose'), 'To draft the reply.');
    await page.tap(en('legal.adviser.assign.send'));

    expect(page.sent('POST', '$_engaged/4/assignments'), {
      'kind': 'letter',
      'subject_ids': [12],
      'purpose': 'To draft the reply.',
      'copies': false,
    });
  });

  testWidgets('an engagement with a company that is not on show opens all the same', (
    tester,
  ) async {
    const second = {'id': 2, 'name': 'Second Trading Company W.L.L.', 'name_ar': 'شركة الثانية'};
    const companies = [
      Company(id: 1, name: 'First Trading', displayName: 'First Trading'),
      Company(id: 2, name: 'Second Trading', displayName: 'Second Trading'),
    ];
    late final FiltersController shown;
    final page = await openLegalScreen(
      tester,
      LegalModule.advisors,
      permissions: looksAfterAdvisers,
      page: (auth, filters) {
        shown = filters..setAvailable(companies, landing: const [1]);
        auth.api.readCompanies = () => filters.companyIds;

        return AdviserScreen(auth: auth, filters: filters, id: 41);
      },
      answers: {
        '$_people/41': {
          'data': adviser({
            'engagements': [
              engagement({'id': 8, 'entity': second}),
            ],
          }),
          'meta': {'choices': choices, 'standing_note': worded('Nobody asked a register.', '')},
        },
        // The entities of the companies asked for, or the one asked for by its number.
        '/legal/entities': (Asked request) => {
          'data': [
            if (request.query['entities[]'] == '2' || request.query['companies[]'] == '2')
              {
                ...second,
                'kind': 'registered',
                'company_links': const [
                  {'company_id': 2, 'company_name': 'Second Trading', 'link_state': 'verified'},
                ],
              },
          ],
          'meta': {'registered': 1, 'planned': 0},
        },
        '/legal/entities/2/engagements/8/assignments': assigned(),
        '/legal/entities/2/engagements/8': {
          'data': _given({
            'id': 8,
            'entity': second,
            for (final part in ['reviews', 'requests', 'notes', 'documents']) part: const <Json>[],
          }),
          'meta': {'choices': choices, 'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.')},
        },
      },
    );

    await page.tap('Second Trading Company W.L.L.');

    // The server looks for an entity among those of the companies a request names.
    expect(shown.companyIds, {2});
    expect(
      [
        for (final one in page.asked)
          if (one.path.endsWith('/engagements/8')) one.query['companies[]'],
      ],
      ['2'],
    );
    expect(page.says('Now showing Second Trading'), isTrue);
  });

  // ─── Whose account it is ───

  Future<LegalScreen> adviserPage(
    WidgetTester tester,
    Object answer, [
    Map<String, Object> more = const {},
  ]) => openLegalScreen(
    tester,
    LegalModule.advisors,
    permissions: looksAfterAdvisers,
    page: (auth, filters) => AdviserScreen(auth: auth, filters: filters, id: 41),
    answers: {'$_people/41': answer, ...more},
  );

  testWidgets('a blocked account says what became of its link, and offers no new one', (
    tester,
  ) async {
    final answer = oneAdviser();
    final page = await adviserPage(tester, {
      ...answer,
      'data': {
        ...answer['data'] as Json,
        'active': false,
        'invitation': {
          'state': 'withdrawn',
          'state_label': named('Taken back', 'سُحب'),
          'invited_at': '2026-12-20T08:00:00Z',
          'expires_at': '2026-12-29T08:00:00Z',
        },
      },
    });

    expect(page.says(en('legal.adviser.blockedBody')), isTrue);
    expect(page.says(en('legal.adviser.invite.withdrawn')), isTrue);
    expect(page.says(en('legal.adviser.invite.again')), isFalse);
  });

  testWidgets(
    'a standing that ran out is on record, and the page says so and not that there is none',
    (tester) async {
      final answer = oneAdviser(given: [worded('Confirmed.', 'أُكِّد.')]);
      final page = await adviserPage(tester, {
        ...answer,
        'data': {
          ...answer['data'] as Json,
          'standings': [
            {
              'id': 7,
              'state': 'ended',
              'state_label': named('Ended', 'انتهت'),
              'body': 'Example Bar',
              'number': 'B-7',
              'valid_from': '2025-01-01',
              'valid_until': '2026-01-01',
              'attested_on': 'The card',
            },
          ],
        },
      });

      expect(page.says(en('legal.adviser.licence.none')), isFalse);
      expect(page.says('Example Bar, Ended'), isTrue);
      expect(page.says(en('legal.adviser.licence.record')), isTrue);
    },
  );

  testWidgets('a colleague says that the account is theirs and how they know, and takes it back', (
    tester,
  ) async {
    const how = 'I rang them at their office, and they said that they had opened it.';
    const linked = 'A Google account that was linked to this one opens it as well.';
    var given = const <Json>[];
    final page = await adviserPage(
      tester,
      (Asked _) => oneAdviser(
        given: given,
        linked: [worded(linked, 'يفتحه حساب آخر.')],
        cannotVouch: [
          if (given.isNotEmpty)
            {'key': 'you_vouch_already', ...worded('You have confirmed this already.', 'أكّدته.')},
        ],
      ),
      {
        'POST $_people/41/vouching': (201, {'data': adviser(), 'meta': const <String, Object?>{}}),
        'POST $_people/41/vouching/withdrawal': {
          'data': adviser({'vouched': false}),
          'meta': const <String, Object?>{},
        },
      },
    );
    // What is missing stands under its name, and why it matters at the foot.
    expect(page.reads([en('legal.adviser.vouch.title'), en('legal.adviser.vouch.none')]), isTrue);
    expect(page.says('A signature rests on it.'), isTrue);
    expect(page.times(linked), 1);
    expect(page.lines, isNot(contains(en('legal.adviser.vouch.takeBack'))));

    await page.tap(en('legal.adviser.vouch.act'));
    // What to ask them stands above the answer, with what else opens the account.
    expect(page.says(en('legal.adviser.vouch.body')), isTrue);
    expect(page.times(linked), 2);
    await page.enter(en('legal.adviser.vouch.how'), how);
    given = [
      {'id': 3, 'by': 'Hana Example', 'at': '2026-12-22T09:00:00Z', 'how': how},
    ];
    await page.tap(en('legal.adviser.vouch.act'));

    expect(page.sent('POST', '$_people/41/vouching'), {'how': how});
    expect(
      page.reads([
        en('legal.adviser.vouch.by', {'who': 'Hana Example'}),
        how,
      ]),
      isTrue,
    );
    // They are not told that they did, and are not asked to do it again.
    expect(page.says('You have confirmed this already.'), isFalse);
    expect(page.lines, isNot(contains(en('legal.adviser.vouch.act'))));

    await page.tap(en('legal.adviser.vouch.takeBack'));
    expect(page.says('Salem Example cannot be asked for a signature'), isTrue);
    await page.enter(en('legal.adviser.why'), 'The number was not theirs.');
    given = const [];
    await page.tap(en('legal.adviser.vouch.takeBack'));

    expect(page.sent('POST', '$_people/41/vouching/withdrawal'), {
      'reason': 'The number was not theirs.',
    });
    expect(page.lines, contains(en('legal.adviser.vouch.act')));
  });

  testWidgets('a standing somebody here was shown is written down with every answer it needs', (
    tester,
  ) async {
    final page = await adviserPage(tester, oneAdviser(), {
      '/legal/jurisdictions': {
        'data': const [
          {'id': 1, 'code': 'KW', 'level': 'country', 'name': 'Kuwait', 'name_ar': 'الكويت'},
        ],
      },
      'POST $_people/41/credentials': (201, {'data': adviser(), 'meta': const <String, Object?>{}}),
    });
    String t(String key) => en('legal.adviser.licence.$key');

    await page.tap(t('record'));
    await page.tap(en('legal.adviser.engage.field'));
    await page.tap('Law');
    await page.tap(t('place'));
    await page.tap('Kuwait');
    await page.enter(t('body'), 'The bar of the example');
    await page.enter(t('numberLabel'), 'EX-7');
    await page.tap(t('from'));
    await page.tap('Take this day');
    await page.enter(t('what'), 'The card itself.');
    await page.tap(en('legal.frame.mayWait'));
    await page.enter(t('bodyAr'), 'نقابة المثال');
    await page.tap(t('save'));

    expect(
      page.sent('POST', '$_people/41/credentials'),
      allOf(
        containsPair('discipline', 'law'),
        containsPair('jurisdiction_id', isNotNull),
        containsPair('body', 'The bar of the example'),
        containsPair('body_ar', 'نقابة المثال'),
        containsPair('number', 'EX-7'),
        containsPair('valid_from', isNotNull),
        containsPair('attested_on', 'The card itself.'),
      ),
    );
  });

  testWidgets('whoever let them in reads why somebody else says it, and what ended the last word', (
    tester,
  ) async {
    final page = await adviserPage(
      tester,
      oneAdviser(
        ended: {
          ...worded('It ended when a new link was made.', 'انتهى حين أُنشئ رابط جديد.'),
          'by': 'Reem Example',
          'at': '2026-12-21T08:00:00Z',
          'why': null,
        },
        cannotVouch: [
          {
            'key': 'you_let_them_in',
            ...worded('You made the link yourself.', 'أنت من أنشأ الرابط.'),
          },
        ],
      ),
    );

    expect(page.reads(['It ended when a new link was made.', 'Reem Example']), isTrue);
    expect(page.says('You made the link yourself.'), isTrue);
    expect(page.lines, isNot(contains(en('legal.adviser.vouch.act'))));
    expect(page.lines, isNot(contains(en('legal.adviser.vouch.takeBack'))));
  });

  testWidgets(
    'the list names an account nobody speaks for, and an unopened one is only waited for',
    (tester) async {
      final page = await _advisers(
        tester,
        people: [
          adviser({'vouched': false}),
          adviser({
            'id': 42,
            'name': 'Hana Example',
            'vouched': false,
            'invitation': {
              'state': 'open',
              'state_label': named('Not opened yet', 'لم يُفتح بعد'),
              'expires_at': '2026-12-29T08:00:00Z',
            },
          }),
          adviser({'id': 43, 'name': 'Noor Example'}),
        ],
      );

      final missing = page.lines.indexWhere(
        (line) => line.contains(en('legal.adviser.vouch.missing')),
      );
      expect(page.times(en('legal.adviser.vouch.missing')), 1);
      // The step an account stands on is the head over those who stand on it.
      final invited = page.lines.indexOf(en('legal.adviser.signs.invited'));
      expect(missing, greaterThan(page.lines.indexOf('Noor Example')));
      expect(page.lines.indexOf('Salem Example'), allOf(greaterThan(missing), lessThan(invited)));
      expect(page.lines.indexOf('Hana Example'), greaterThan(invited));
    },
  );

  testWidgets('the page of an engagement says that a signature cannot be asked for, and leads on', (
    tester,
  ) async {
    const why = 'Nobody has confirmed yet that the account is theirs alone.';
    final page = await openLegalScreen(
      tester,
      LegalModule.advisors,
      permissions: looksAfterAdvisers,
      page: (auth, filters) => EngagementScreen(
        desk: Desk(auth: auth, filters: filters, entity: _entity),
        id: 4,
      ),
      answers: {
        '$_engaged/4/assignments': assigned(),
        '$_engaged/4': {
          'data': _given({
            for (final part in ['reviews', 'requests', 'notes', 'documents']) part: const <Json>[],
          }),
          'meta': {
            'choices': choices,
            'verdicts': worded(whatAVerdictIs, 'رأي لا يحسم شيئاً.'),
            'cannot_sign': [worded(why, 'لم يؤكد أحد بعد أن الحساب له وحده.')],
          },
        },
        '$_people/41': oneAdviser(),
      },
    );

    expect(page.reads([en('legal.adviser.vouch.cannotSign'), why]), isTrue);
    await page.tap(en('legal.adviser.vouch.open'));
    expect(page.says(en('legal.adviser.vouch.none')), isTrue);
  });

  // ─── A room for somebody without an account ───

  testWidgets('what a room cannot prevent stands on its page before there is a link', (
    tester,
  ) async {
    const link = 'https://fixtures.test/room#77c0de';
    final copied = watchClipboard(tester);
    final page = await _room(
      tester,
      room(),
      more: {
        'POST $_rooms/3/links': (
          201,
          {
            'data': {
              'id': 8,
              'holder': 'Noor Example',
              'state': 'standing',
              'expires_at': '2027-01-20T20:59:59Z',
              'link': link,
            },
            'meta': {
              'passing_it_on': worded('Whoever has it can open the room.', 'من يحمله يفتح الغرفة.'),
            },
          },
        ),
      },
    );
    expect(page.reads([en('legal.room.limits'), whatARoomCannotDo]), isTrue);
    expect(page.says(en('legal.room.link.none')), isTrue);

    await page.tap(en('legal.room.link.make'));
    // And again where it is made.
    expect(page.times(whatARoomCannotDo), greaterThan(1));
    await page.enter(en('legal.room.link.holder'), 'Noor Example');
    await page.tap(en('legal.room.link.make'));

    expect(page.sent('POST', '$_rooms/3/links'), {'holder': 'Noor Example'});
    expect(find.text(link), findsOneWidget);
    await page.tap(en('legal.link.copy'));
    expect(copied(), link);
    await page.tap(en('app.close'));
    expect(find.text(link), findsNothing);
  });

  testWidgets(
    'a room somebody else has to agree to says that it waits, in the list and by itself',
    (tester) async {
      final asked = {'asked_by': 'Reem Example', 'asked_at': '2026-12-21T08:00:00Z'};
      final waits = {
        'released_at': null,
        'state': 'preparing',
        'state_label': named('Being prepared', 'قيد الإعداد'),
      };
      final list = await openLegalScreen(
        tester,
        LegalModule.dataRoom,
        permissions: looksAfterAdvisers,
        answers: {
          _rooms: {
            'data': [
              {
                ...room(waits)['data'] as Json,
                'papers': 1,
                'links_standing': 0,
                'waits_for_approval': true,
              },
            ],
            'meta': {...room()['meta'] as Json, 'total': 1, 'current_page': 1, 'last_page': 1},
          },
        },
      );
      expect(list.lines, contains(en('legal.adviser.waitsForApproval')));
      expect(list.lines, isNot(contains('Being prepared')));

      var page = await _room(tester, room({...waits, 'waiting': asked}));
      expect(page.lines, contains(en('legal.adviser.waitsForApproval')));

      // What was agreed to stays open while more is asked for, and both are said.
      page = await _room(tester, room({'waiting': asked}));
      expect(page.lines, contains('Open'));
      expect(page.lines, isNot(contains(en('legal.adviser.waitsForApproval'))));
      expect(page.says('asked for more to be released on'), isTrue);
      expect(page.says('Kuwait Time'), isTrue);
    },
  );

  testWidgets('a paper added later is released by itself, and not the room again', (tester) async {
    final whole = room();
    final papers = (whole['data'] as Json)['documents'] as List;
    final page = await _room(
      tester,
      room({
        'documents': [
          ...papers,
          {...papers.first as Json, 'id': 12, 'document_id': 2, 'released': false},
        ],
      }),
    );

    expect(page.lines, contains(en('legal.room.release.again')));
    expect(page.lines, isNot(contains(en('legal.room.release.title'))));
  });

  testWidgets('a later day that waits is said beside the day that stands', (tester) async {
    final page = await _room(
      tester,
      room({
        'waiting': {
          'asked_by': 'Reem Example',
          'asked_at': '2026-12-21T08:00:00Z',
          'until': '2027-02-20',
        },
      }),
    );

    expect(page.says('for its last day to be 20 Feb 2027'), isTrue);
    expect(page.lines, contains('20 Jan 2027'));
    // Nothing was put in, so nothing is said to have been asked for besides.
    expect(page.says('asked for more to be released on'), isFalse);
  });

  testWidgets('letting more out does not say that the room was closed until now', (tester) async {
    final whole = room();
    final papers = (whole['data'] as Json)['documents'] as List;
    final more = room({
      'documents': [
        ...papers,
        {...papers.first as Json, 'id': 12, 'document_id': 2, 'released': false},
      ],
    });

    for (final (waits, said) in const [(true, 'stays'), (false, 'added')]) {
      final page = await _room(
        tester,
        more,
        more: {
          'POST $_rooms/3/release': {
            ...more,
            'meta': {...more['meta'] as Json, 'waits_for_approval': waits},
          },
        },
      );
      await page.tap(en('legal.room.release.again'));
      await page.tap(en('legal.room.release.ask'));

      expect(page.says(en('legal.room.release.$said')), isTrue, reason: said);
      expect(page.says(en('legal.room.release.done')), isFalse, reason: said);
      expect(page.says(en('legal.room.release.waits')), isFalse, reason: said);
    }
  });

  testWidgets('nobody is given a link to a room that was not agreed to', (tester) async {
    final whole = room();
    final page = await _room(tester, {
      ...whole,
      'data': {
        ...whole['data'] as Json,
        'state': 'preparing',
        'state_label': named('Being prepared', 'قيد الإعداد'),
        'released_at': null,
        'documents': [
          {...((whole['data'] as Json)['documents'] as List).first as Json, 'released': false},
        ],
      },
    });

    expect(page.lines, contains(en('legal.room.release.title')));
    expect(page.lines, contains(en('legal.room.paper.notReleased')));
    expect(page.says(en('legal.room.link.notYet')), isTrue);
    expect(page.lines, isNot(contains(en('legal.room.link.make'))));
  });

  testWidgets('a link that holds back what waits in the room says so, and is taken back there', (
    tester,
  ) async {
    const why = 'Nothing more goes out until the link is taken back.';
    Json link(int id, String holder, [List<Json> inTheWay = const []]) => {
      'id': id,
      'holder': holder,
      'state': 'standing',
      'state_label': named('Works', 'يعمل'),
      'expires_at': '2027-01-20T20:59:59Z',
      'issued_by': 'Reem Example',
      'issued_at': '2026-12-20T10:00:00Z',
      'in_the_way': inTheWay,
    };
    var links = [
      link(9, 'Salem Example'),
      link(8, 'Noor Example', [worded(why, 'لن يخرج شيء آخر حتى يُلغى الرابط.')]),
    ];
    final page = await _room(
      tester,
      room(),
      more: {
        '$_rooms/3': (Asked _) => room({'links': links}),
        'POST $_rooms/3/links/8/revocation': (Asked _) {
          links = [link(9, 'Salem Example')];

          return room({'links': links});
        },
      },
    );

    // Beside that link and no other.
    expect(page.times(why), 1);
    expect(page.lines.skipWhile((line) => !line.contains('Noor Example')), contains(why));

    // What can be done with a link lies under its row.
    await page.tap('Noor Example');
    await page.tap(en('legal.room.link.takeBack'));
    await page.tap(en('legal.room.link.takeBack'));
    expect(page.didAsk('$_rooms/3/links/8/revocation'), isTrue);
    expect(page.says(why), isFalse);
    expect(page.says('Salem Example'), isTrue);
  });

  testWidgets('a room that was ended says who ended it and why, and offers nothing', (
    tester,
  ) async {
    final page = await _room(
      tester,
      room({
        'state': 'ended',
        'state_label': named('Ended', 'أُنهيت'),
        'ended_by': 'Reem Example',
        'ended_at': '2026-12-21T10:00:00Z',
        'ended_reason': 'The bank has what it needed.',
        'links': [
          {
            'id': 8,
            'holder': 'Noor Example',
            'state': 'revoked',
            'state_label': named('Taken back', 'سُحب'),
            'expires_at': '2027-01-20T20:59:59Z',
            'issued_by': 'Reem Example',
            'issued_at': '2026-12-20T10:00:00Z',
            'revoked_by': 'Reem Example',
            'revoked_at': '2026-12-21T10:00:00Z',
          },
        ],
      }),
    );

    expect(page.says('The bank has what it needed.'), isTrue);
    // It stays on record with whoever could open it.
    expect(page.says('Noor Example'), isTrue);
    for (final act in ['link.make', 'link.takeBack', 'paper.putIn', 'end.title']) {
      expect(page.lines, isNot(contains(en('legal.room.$act'))), reason: act);
    }
  });

  testWidgets('a digest is looked up whole or not at all', (tester) async {
    const digest = 'legal.room.proof.digest';
    final page = await _room(
      tester,
      room(),
      more: {
        '$_rooms/3/proof': (Asked asked) => {
          'data': {
            'documents': const <Json>[],
            'asked_about': asked.query['sha256'] == null
                ? null
                : {
                    'sha256': asked.query['sha256'],
                    'says': {
                      'key': 'unknown',
                      ...worded('Nothing on record left with it.', 'لا شيء مسجَّلاً خرج بها.'),
                    },
                  },
          },
          'meta': {'note': worded('Compared with the files on record.', 'قورنت بالملفات.')},
        },
      },
    );
    await page.tap(en('legal.room.proof.title'));

    await page.enter(en(digest), 'not a digest');
    await page.tap(en('legal.room.proof.look'));
    expect(page.says(en('legal.room.proof.notADigest')), isTrue);
    expect(page.asked.where((one) => one.query.containsKey('sha256')), isEmpty);

    await page.enter(en(digest), firstVersion);
    await page.tap(en('legal.room.proof.look'));
    expect(page.last('$_rooms/3/proof').query['sha256'], firstVersion);
    expect(page.says('Nothing on record left with it.'), isTrue);
  });

  // ─── In both languages, and in large type ───

  testWidgets('both pages fit in large type, and no figure drifts in Arabic', (tester) async {
    void sound(LegalScreen page, String locale) {
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);
      expect(page.driftingFigures(), isEmpty, reason: locale);
    }

    for (final locale in ['en', 'ar']) {
      sound(
        await _advisers(
          tester,
          people: [adviser()],
          engaged: [_given()],
          locale: locale,
          textScale: 1.5,
        ),
        locale,
      );
      sound(await _room(tester, room(), locale: locale, textScale: 1.5), locale);
    }
  });
}
