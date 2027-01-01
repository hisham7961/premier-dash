/// The law as it is looked for by itself: what was found, one found page, the walks through the public
/// bodies of a place, what may be read in a day and what one company wants. Every record is invented.
library;

import 'dart:async';
import 'dart:convert';

import 'package:material_ui/material_ui.dart'
    show Brightness, Offset, Scrollable, Size, TextField, Widget;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/change_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/company_law_search_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/found_pages_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/jurisdiction_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/law_search_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:premier_dashboard/ui/screens/legal/source_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/sources_screen.dart';

import 'legal_screen.dart';
import 'legal_texts.dart';
import 'strategy_screen.dart' show centerAnswer;

const _found = '/legal/observed-sources';
const _rules = '/legal/law-research';
const _walks = '/legal/jurisdictions/1/discoveries';
const _reads = ['legal.view'];
const _keeps = ['legal.view', 'legal.manage_jurisdictions', 'legal.manage_settings'];
const _nothing = {'data': <dynamic>[], 'meta': <String, dynamic>{}};
const _place = {
  'id': 1,
  'name': 'Example Land',
  'name_ar': 'بلد المثال',
  'level': 'country',
  'country_code': 'KW',
};

/// An answer with parts of its `data` and its `meta` put in another state.
Json _answer(String name, [Json over = const {}, Json meta = const {}]) {
  final answer = jsonDecode(jsonEncode(centerAnswer('lawfind-$name'))) as Json;
  final data = answer['data'];

  return {
    'data': data is Map ? {...data, ...over} : data,
    'meta': {...mapOf(answer['meta']), ...meta},
  };
}

Json _seen([Json over = const {}]) => {
  ...mapOf((centerAnswer('lawfind-found')['data'] as List).first),
  ...over,
};

Json _list(List<Json> rows, [Json meta = const {}]) => {
  'data': rows,
  'meta': {...mapOf(centerAnswer('lawfind-found')['meta']), 'total': rows.length, ...meta},
};

Json _source([Json over = const {}]) => wholeSource(
  texts: const [],
  review: 'proposed',
  over: {
    'id': 41,
    'name': 'Act on value added tax',
    'name_ar': null,
    'review_state': 'observed',
    'found_by_itself': true,
    'jurisdiction': _place,
    ...over,
  },
);

const _rejected = {'code': 'rejected', 'en': 'Refused as a source', 'ar': 'رُفض مصدراً'};
const _aside = {
  'review_state': _rejected,
  'standing': null,
  'set_aside': {
    'by': 'Example officer',
    'at': '2026-12-21T08:00:00+00:00',
    'why': 'A summary, and not the act.',
  },
};

Map<String, Object> get _answers => {
  '/legal/sources': sourceList([sourceRow()]),
  '/legal/sources/coverage': {
    'data': [
      {...placeOnRecord(), 'jurisdiction': _place},
    ],
  },
  '/legal/sources/41': _source(),
  '/legal/sources/41/texts': _nothing,
  '/legal/sources/41/checks': _nothing,
  '/legal/changes': _nothing,
  '/legal/authorities': _nothing,
  _found: centerAnswer('lawfind-found'),
  '$_found/41': centerAnswer('lawfind-seen'),
  _rules: centerAnswer('lawfind-rules'),
  '/legal/entities/1/law-research': centerAnswer('lawfind-company'),
  for (final MapEntry(:key, :value) in centerAnswer('lawfind-place').entries) key: value,
  _walks: centerAnswer('lawfind-walks'),
  '$_walks/7': centerAnswer('lawfind-walk'),
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Widget Function(AuthController auth, FiltersController filters) page, {
  Map<String, Object> more = const {},
  List<String> permissions = _reads,
  List<Map<String, dynamic>>? engagements,
  String locale = 'en',
  Size size = const Size(390, 9000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.sources,
  page: (auth, filters) => page(auth, filters),
  answers: {..._answers, ...more},
  otherwise: _nothing,
  permissions: permissions,
  engagements: engagements,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Widget _pages(AuthController auth, FiltersController filters) =>
    FoundPagesScreen(auth: auth, filters: filters);
Widget _looking(AuthController auth, FiltersController filters) =>
    LawSearchScreen(auth: auth, filters: filters);
Widget _company(AuthController auth, FiltersController filters) =>
    CompanyLawSearchScreen(auth: auth, filters: filters);
Widget _one(AuthController auth, FiltersController filters) => SourceScreen(
  desk: Desk(auth: auth, filters: filters, entity: const {}),
  id: 41,
);
Widget _land(AuthController auth, FiltersController filters) =>
    JurisdictionScreen(auth: auth, filters: filters, id: 1);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

void main() {
  testWidgets('every part reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final page in [_pages, _looking, _company, _one, _land]) {
      final screen = await _open(
        tester,
        page,
        permissions: _keeps,
        locale: 'ar',
        size: const Size(320, 24000),
        textScale: 1.6,
        brightness: Brightness.dark,
      );
      expect(tester.takeException(), isNull);
      expect(screen.driftingFigures(), isEmpty);
      for (final line in screen.lines) {
        expect(line, isNot(matches(RegExp(r'legal\.\w+\.|\bnull\b|\{\w+\}'))));
      }
    }
  });

  // ─── What was found ───

  testWidgets('what was found stands apart from the sources and says it is only observed', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      (auth, filters) => SourcesScreen(auth: auth, filters: filters),
      more: {
        _found: _list([
          _seen({
            'open_changes': 1,
            'not_read': {'code': 'robots', 'en': 'The site does not want it read.', 'ar': 'لا'},
          }),
        ]),
      },
    );
    expect(screen.lines, isNot(contains('Act on value added tax')));
    expect(screen.asked.any((one) => one.path == _found), isFalse);

    await screen.tap('Found by itself');
    expect(screen.asked.lastWhere((one) => one.path == _found).query['state'], 'observed');
    expect(screen.lines, contains('Only observed'));
    expect(screen.says('No rule and no answer rests on it until a person has taken it up'), isTrue);
    expect(screen.says('Not read: The site does not want it read.'), isTrue);
    expect(screen.lines, contains('1 change in it waits'));

    await screen.tap('Act on value added tax');
    expect(screen.asked.any((one) => one.path == '$_found/41'), isTrue);
  });

  testWidgets('each state is asked for by itself, and an answer to the one before is dropped', (
    tester,
  ) async {
    final first = Completer<Object>();
    final screen = await _open(
      tester,
      _pages,
      more: {
        _found: (Asked asked) => switch (asked.query['state']) {
          'observed' => first.future,
          'set_aside' => _list([_seen(_aside)]),
          _ => _list(const []),
        },
      },
    );
    await screen.tap('Set aside');
    first.complete(
      _list([
        _seen({'name': 'An act that came late'}),
      ]),
    );
    await screen.settle();

    expect(screen.lines, isNot(contains('An act that came late')));
    expect(screen.says('Set aside by Example officer'), isTrue);
    expect(screen.lines, contains('A summary, and not the act.'));
    expect(
      screen.lines.where((line) => line == 'Only observed'),
      hasLength(1),
      reason: 'the name of the state to choose, and no word about this one',
    );

    await screen.tap('Taken up');
    expect(screen.lines, contains('None has been taken up yet.'));
  });

  testWidgets('a list that failed is no empty one, and the rest of a long one is asked for', (
    tester,
  ) async {
    var screen = await _open(tester, _pages, more: {_found: 500});
    expect(screen.says('Nothing has been found yet'), isFalse);

    screen = await _open(
      tester,
      _pages,
      more: {
        _found: (Asked asked) => _list(
          [
            _seen(asked.query['page'] == '2' ? {'id': 42, 'name': 'Another act'} : const {}),
          ],
          {'total': 2, 'last_page': 2, 'current_page': int.parse(asked.query['page']!)},
        ),
      },
    );
    await screen.tap('Load more');
    expect(screen.lines, containsAll(['Act on value added tax', 'Another act']));
  });

  testWidgets('somebody from outside is shown none of it, and none of it is asked for', (
    tester,
  ) async {
    final engagements = [
      {
        'legal_entity_id': 1,
        'name': 'First Trading',
        'scopes': ['rules'],
        'pages': ['legal.sources', 'legal.jurisdiction'],
      },
    ];
    for (final page in [
      _pages,
      _looking,
      _land,
      (AuthController auth, FiltersController filters) =>
          SourcesScreen(auth: auth, filters: filters),
    ]) {
      final screen = await _open(tester, page, engagements: engagements);
      expect(screen.lines, isNot(contains('Found by itself')));
      expect(
        screen.asked.where(
          (one) =>
              one.path.contains('observed') ||
              one.path.contains('law-research') ||
              one.path.contains('discoveries'),
        ),
        isEmpty,
      );
    }
  });

  // ─── One of them ───

  testWidgets('four days stay four days, and one the text does not give is said to be missing', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _one,
      more: {
        '$_found/41': _answer('seen', const {}, {'may_decide': false}),
      },
    );
    final lines = screen.lines;
    String after(String label) => lines[lines.lastIndexOf(label) + 1];

    expect(after('Published'), '3 Feb 2026');
    expect(after('Changed by its publisher'), 'The text does not say');
    expect(after('Takes effect'), '1 Mar 2026');
    expect(after('Read here'), startsWith('20 Dec 2026'));
    expect(screen.lines, contains('This Act takes effect on 1 March 2026.'));
    expect(screen.says('nothing is cited from it'), isTrue);
    // It is no source of the law, so nothing on its page says that it is watched, reviewed or in force.
    for (final part in const ['Whether it was read in time', 'Accept', 'Record a text']) {
      expect(lines, isNot(contains(part)));
    }
    expect(
      screen.lines,
      isNot(contains('Take it up as a source')),
      reason: 'a reader decides nothing',
    );
  });

  testWidgets('a day that is not plain is not settled, with the sentence that speaks of it', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _one,
      more: {
        '$_found/41': _answer('seen', {
          'effective_on': null,
          'effective_quote': 'It takes effect ninety days after 1 March 2026.',
          'effective_doubt': {
            'code': 'counted_from_another_day',
            'en': 'The day is counted from another one.',
            'ar': 'يُحسب اليوم من يوم آخر.',
          },
          'language_was_said': false,
          'words': null,
          'versions': <Object>[],
        }),
      },
    );

    expect(screen.lines, contains('Not settled'));
    expect(screen.lines, contains('The day is counted from another one.'));
    expect(screen.lines, contains('This is the sentence that speaks of it'));
    expect(screen.lines, contains('No words of it are held here.'));
    await screen.tap('How it was found');
    expect(screen.says('This is a guess from its words.'), isTrue);
    expect(screen.says('Read in 0 versions'), isFalse);
  });

  testWidgets('a source nobody has taken up still names a change that waits to be read', (
    tester,
  ) async {
    final row = changeRow();
    final screen = await _open(
      tester,
      _one,
      more: {
        '/legal/sources/41': _source({'undecided_changes': 1}),
        '/legal/changes': {
          'data': [row],
          'meta': {'total': 1, 'last_page': 1},
        },
      },
    );

    expect(screen.lines, contains('Changes found in it'));
  });

  testWidgets('the words open on a page that says they are only observed, and that they are cut', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _one,
      more: {
        '$_found/41': _answer('seen', {'words_are_cut': true}),
      },
    );
    await screen.tap('Read');

    expect(screen.says('Only the beginning is shown.'), isTrue);
    expect(screen.says('nothing is cited from it'), isTrue);
  });

  testWidgets('taking one up makes a proposal of it, and says nothing of its address or place', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _one,
      permissions: _keeps,
      more: {'POST $_found/41/take-up': _answer('seen')},
    );
    await screen.tap('Take it up as a source');
    expect(screen.says('Somebody still has to accept it before anything rests on it.'), isTrue);
    await screen.tap('What a citation from it weighs');
    await screen.tap('Official');
    await screen.enter('Days between readings', '٣٠');
    await screen.tap('Take it up as a source');

    final body = _sent(screen).single.body as Map;
    expect(
      [body['name'], body['kind'], body['trust_tier'], body['original_language']],
      ['Act on value added tax', 'other_official', 'official', 'en'],
    );
    expect(body['staleness_days'], '30');
    expect(body.containsKey('url') || body.containsKey('jurisdiction_id'), isFalse);
  });

  testWidgets('setting one aside asks why, a refusal stands there, and it can be put back', (
    tester,
  ) async {
    var screen = await _open(
      tester,
      _one,
      permissions: _keeps,
      more: {
        'POST $_found/41/set-aside': (
          409,
          {
            'message': 'Somebody decided on it already.',
            'message_ar': 'قرر فيه أحدهم من قبل.',
            'problems': ['not_observed'],
          },
        ),
      },
    );
    await screen.tap('Set aside');
    await screen.enter('Why', 'Not for us');
    await screen.tap('Set aside');
    expect(_sent(screen).single.body, {'why': 'Not for us'});
    expect(screen.lines, contains('Somebody decided on it already.'));

    screen = await _open(
      tester,
      _one,
      permissions: _keeps,
      more: {
        '/legal/sources/41': _source({'review_state': 'rejected'}),
        '$_found/41': _answer('seen', _aside),
        'POST $_found/41/put-back': _answer('seen'),
      },
    );
    expect(screen.says('Set aside by Example officer'), isTrue);
    expect(
      screen.lines,
      isNot(contains('Accept')),
      reason: 'it goes back before anybody accepts it',
    );
    await screen.tap('Put it back');
    expect(_sent(screen).single.path, '$_found/41/put-back');
  });

  testWidgets('a change in one that is only observed says why nothing can be accepted from it', (
    tester,
  ) async {
    final row = changeRow();
    final observed = {
      ...row,
      'source': {
        ...mapOf(row['source']),
        'review_state': {'code': 'observed', 'en': 'Observed', 'ar': 'مرصود'},
      },
    };
    final screen = await _open(
      tester,
      (auth, filters) => ChangeScreen(
        desk: Desk(auth: auth, filters: filters, entity: const {}),
        id: 5,
      ),
      more: {
        '/legal/changes/5': {
          'data': {...observed, 'work': <Object>[]},
          'meta': <String, dynamic>{},
        },
      },
    );

    expect(screen.lines, contains('Only observed'));
    expect(screen.says('This text is only observed.'), isTrue);
  });

  // ─── The public bodies of a place ───

  testWidgets('a walk says what it read, what was new, known and refused, and why', (tester) async {
    final screen = await _open(
      tester,
      _land,
      more: {
        _walks: _answer('walks', const {}, {'may_ask': false}),
      },
    );

    expect(screen.lines, contains('What its public bodies publish'));
    await screen.tap('What its public bodies publish');
    expect(screen.says('12 pages read'), isTrue);
    expect(screen.lines, containsAll(['New, and only observed', 'Known already', 'Not kept']));
    expect(screen.says('Nobody has said that a public body publishes on this site.'), isTrue);
    expect(screen.lines, isNot(contains('Search now')), reason: 'a list with no right to ask');
  });

  testWidgets('what a company asked for is on its account, and is no walk that read nothing', (
    tester,
  ) async {
    final company = {
      'cause': {'code': 'company', 'en': 'A company asked', 'ar': 'طلبته شركة'},
      'asked_by': null,
      'pages': 0,
      'searches': 0,
      'sites_known': 3,
      'sites_not_read': 2,
      'left_over': 1,
      'finds': <Object>[],
    };
    final screen = await _open(tester, _land, more: {'$_walks/7': _whole(company)});

    await screen.tap('What its public bodies publish');
    expect(screen.says('on the account of the company it was asked for'), isTrue);
    expect(screen.says('0 pages read'), isFalse);
    expect(screen.says('2 of 3 sites were not read'), isTrue);
    expect(screen.lines, contains('1 page it knows of was left for a later search'));
    expect(screen.lines, contains('It turned up nothing on this.'));
  });

  testWidgets('a place with no known site leads to naming one, and a search is asked for once', (
    tester,
  ) async {
    var screen = await _open(
      tester,
      _land,
      permissions: _keeps,
      more: {
        _walks: {
          'data': <Object>[],
          'meta': {
            ...mapOf(centerAnswer('lawfind-walks')['meta']),
            'sites': <Object>[],
            'total': 0,
          },
        },
      },
    );
    expect(screen.says('No site of a public body of this place is known.'), isTrue);
    expect(screen.lines, isNot(contains('Search now')));
    await screen.tap('What its public bodies publish');
    await screen.tap('Name a site');
    expect(screen.asked.any((one) => one.path == _rules), isTrue);

    screen = await _open(
      tester,
      _land,
      permissions: _keeps,
      more: {
        'POST $_walks': (
          409,
          {
            'message': 'They are being searched already.',
            'message_ar': 'يجري البحث فيها.',
            'problems': ['looked_for_already'],
          },
        ),
      },
    );
    await screen.tap('What its public bodies publish');
    await screen.tap('Search now');
    await screen.tap('Search now');
    expect(_sent(screen).single.body, isEmpty, reason: 'no subject is every subject');
    expect(screen.lines, contains('They are being searched already.'));
  });

  testWidgets('a link opens the walk it names, and one that is gone says so', (tester) async {
    final screen = await _open(
      tester,
      (auth, filters) => legalRecord(Uri.parse('/legal/jurisdictions/1?walk=3'), auth, filters)!,
      more: {'$_walks/3': 404},
    );

    expect(screen.asked.any((one) => one.path == '$_walks/3'), isTrue);
    expect(screen.lines, contains('This search is no longer on record.'));
    expect(screen.lines, contains('law.example.test'), reason: 'its sites stand all the same');
  });

  testWidgets('a draft stands beside the approved rule, and a comparison that failed says so', (
    tester,
  ) async {
    const runs = '/legal/jurisdictions/1/rule-research';
    const run = {
      'id': 4,
      'topic_name': {'en': 'Tax on sales', 'ar': 'ضريبة المبيعات'},
      'state': {'code': 'done', 'en': 'Finished', 'ar': 'انتهى'},
      'why': null,
      'is_under_way': false,
      'asked_by': 'Example officer',
      'asked_at': '2026-12-20T07:59:00+00:00',
    };
    final drafts = {
      runs: {
        'data': [run],
        'meta': {'may_ask': false, 'no_model': null, 'texts': <Object>[], 'subjects': <Object>[]},
      },
      '$runs/4': {
        'data': {
          ...run,
          'written': [
            {
              'version_id': 31,
              'title': 'Rate of the tax',
              'title_ar': null,
              'status': 'draft',
              'worded': {'code': 'draft', 'en': 'Draft', 'ar': 'مسودة'},
              'kind_name': {'en': 'A rate', 'ar': 'نسبة'},
              'provenance': 'ai_proposed',
              'confidence': '0.9',
              'gives': <String, Object>{},
              'stands_on': {'passage': 'The rate is seven percent.'},
            },
          ],
          'read': <Object>[],
          'not_written': <Object>[],
        },
      },
    };
    var screen = await _open(
      tester,
      _land,
      more: {
        ...drafts,
        '$runs/4/comparison': {
          'data': [
            {
              'draft': {'version_id': 31, 'title': 'Rate of the tax', 'title_ar': null},
              'approved': {
                'version_id': 12,
                'title': 'Rate in force',
                'title_ar': null,
                'effective_from': '2026-01-01',
              },
              'others': [
                {
                  'version_id': 13,
                  'title': 'A later rate',
                  'title_ar': null,
                  'effective_from': null,
                },
              ],
              'says': {
                'code': 'differs',
                'en': 'It says something else than the approved rule',
                'ar': 'يقول غير ما تقوله القاعدة',
              },
              'differs': [
                {
                  'code': 'rate',
                  'label': {'en': 'Rate', 'ar': 'النسبة'},
                  'was': [
                    {'en': '5%', 'ar': '5%'},
                  ],
                  'now': [
                    {'en': '7%', 'ar': '7%'},
                  ],
                },
              ],
              'passages': {
                'passages': [
                  {
                    'kind': 'changed',
                    'label': null,
                    'before': 'five',
                    'after': 'seven',
                    'parts': [
                      {'do': 'same', 'words': 'The rate is'},
                      {'do': 'removed', 'words': 'five'},
                      {'do': 'added', 'words': 'seven'},
                    ],
                  },
                ],
                'same': 2,
                'shortened': false,
              },
            },
          ],
        },
      },
    );
    expect(screen.lines, contains('It says something else than the approved rule'));
    expect(screen.lines, contains('Beside the approved rule Rate in force, 1 Jan 2026'));
    expect(screen.lines, contains('Also approved: A later rate'));
    expect(screen.says('5%') && screen.says('7%'), isTrue);
    await screen.tap('Compare the two passages');
    expect(screen.says('seven'), isTrue);

    screen = await _open(tester, _land, more: {...drafts, '$runs/4/comparison': 500});
    expect(screen.lines, contains('Rate of the tax'));
    expect(
      screen.lines,
      contains('How these stand beside the approved rules could not be loaded.'),
    );
  });

  // ─── Where it is looked for ───

  testWidgets('the limits stand beside what today has taken, and only changes are sent', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _looking,
      permissions: _keeps,
      more: {
        _rules: _answer('rules', {
          'only_these_hosts': ['gazette.example.test'],
        }),
        'PUT $_rules': centerAnswer('lawfind-rules'),
      },
    );
    expect(screen.lines, containsAll(['12 of 200 today', '3.5 of 100 today', '7']));
    expect(screen.lines, contains('gazette.example.test'));
    expect(screen.says('Turned off. Only what is free is used.'), isTrue);

    await screen.tap('Change');
    await screen.enter('Pages read in a day', '50');
    await screen.tap('Save');
    expect(_sent(screen).single.body, {
      'is_unattended': true,
      'limits': {'pages_a_day': '50'},
    });
  });

  testWidgets('a limit typed in the digits of an Arabic keyboard is sent as the server reads it', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _looking,
      permissions: _keeps,
      locale: 'ar',
      more: {_rules: centerAnswer('lawfind-rules'), 'PUT $_rules': centerAnswer('lawfind-rules')},
    );
    await screen.tap('غيّر');
    await tester.enterText(find.byType(TextField).first, '٥٠');
    await screen.tap('حفظ');
    expect((_sent(screen).single.body as Map)['limits'], {'pages_a_day': '50'});
  });

  testWidgets('a site is named for a place, and one that is ruled out needs none', (tester) async {
    final screen = await _open(
      tester,
      _looking,
      permissions: _keeps,
      more: {
        'POST $_rules/sites': {'data': <String, Object>{}},
        'DELETE $_rules/sites/5': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Name a site');
    await screen.enter('Site', 'shop.example.test');
    await screen.tap('What it is');
    await screen.tap('The law is not read there');
    expect(screen.lines, isNot(contains('Whose law it publishes')));
    await screen.tap('Name a site');
    expect(_sent(screen).single.body, {
      'host': 'shop.example.test',
      'standing': 'refused',
      'with_subdomains': false,
    });

    // Who named it and what can be done with it stand under its line.
    await screen.tap('law.example.test');
    await screen.tap('Take it off');
    expect(screen.says('What was found there stays.'), isTrue);
    await screen.tap('Take it off');
    expect(_sent(screen).last.method, 'DELETE');
  });

  testWidgets('who may not change the rules is offered none of it', (tester) async {
    final screen = await _open(
      tester,
      _looking,
      more: {
        _rules: _answer('rules', const {}, {'may_change': false}),
      },
    );
    for (final act in const ['Change', 'Name a site', 'Take it off']) {
      expect(screen.lines, isNot(contains(act)));
    }
  });

  testWidgets('a company chooses what is looked for, and none chosen is all of them', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      _company,
      more: {
        'PUT /legal/entities/1/law-research': centerAnswer('lawfind-company'),
        'POST /legal/entities/1/law-research/walks': (
          422,
          {
            'message': 'The company does not want it looked for.',
            'message_ar': 'لا تريد الشركة البحث عنه.',
            'problems': ['the_company_does_not_want_it'],
          },
        ),
      },
    );
    expect(screen.lines, containsAll(['Every subject', 'Every language', 'None']));
    expect(screen.says('Tax on sales, its public bodies'), isTrue);
    expect(screen.says('Asked by Example owner'), isTrue);

    await screen.tap('Change');
    await screen.tap('Save');
    expect(_sent(screen).single.body, {
      'is_on': true,
      'may_pay': false,
      'topics': null,
      'languages': null,
      'left_out_places': <Object>[],
    });

    await screen.tap('Search a place');
    await screen.tap('Place');
    await screen.tap('Example Land');
    await screen.tap('Search a place');
    expect(_sent(screen).last.body, {'jurisdiction_id': 1});
    expect(screen.lines, contains('The company does not want it looked for.'));
  });

  testWidgets('what a company wants goes from the page once its reader may no longer read it', (
    tester,
  ) async {
    var isTheirs = true;
    final screen = await _open(
      tester,
      _company,
      more: {
        '/legal/entities/1/law-research': (Asked _) => isTheirs
            ? centerAnswer('lawfind-company')
            : (403, const {'message': 'This company is not open to you.', 'code': 'forbidden'}),
      },
    );
    expect(screen.lines, contains('Every subject'));

    isTheirs = false;
    await tester.drag(find.byType(Scrollable).first, const Offset(0, 400));
    await tester.pumpAndSettle();
    expect(screen.lines, isNot(contains('Every subject')));
    expect(screen.says('Asked by Example owner'), isFalse);
    expect(screen.says('not refreshed'), isFalse);
    expect(screen.lines, isNot(contains('Try again')), reason: 'it would be refused again');
  });

  testWidgets('a company that turned it off is not asked for a search on its account', (
    tester,
  ) async {
    final answer = _answer('company');
    mapOf(answer['data']);
    final screen = await _open(
      tester,
      _company,
      more: {
        '/legal/entities/1/law-research': {
          ...answer,
          'data': {
            ...mapOf(answer['data']),
            'preferences': {
              ...mapOf(mapOf(answer['data'])['preferences']),
              'is_on': false,
              'topics': ['employment'],
              'left_out_places': [1],
            },
          },
        },
      },
    );

    expect(screen.lines, contains('No, nothing is looked for on its account'));
    expect(screen.lines, containsAll(['Employment', 'Example Land']));
    expect(screen.lines, isNot(contains('Search a place')));
  });
}

Json _whole(Json over) => {
  'data': {...mapOf(centerAnswer('lawfind-walk')['data']), ...over},
};
