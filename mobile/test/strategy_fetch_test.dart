import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/papers.dart' show asTyped;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/center/sources';
const _day = '2026-06-01T08:00:00+00:00';
const _pages = {'strategy.sources': 'open', 'strategy.site': 'open', 'strategy.readPage': 'open'};

/// A code of the server with its sentence in both languages.
Map<String, String> _word(String code, String en, [String? ar]) => {
  'code': code,
  'en': en,
  'ar': ar ?? 'كلمة',
};

Map<String, dynamic> _way(String key, [Map<String, dynamic> over = const {}]) => {
  'key': key,
  'does': 'search',
  'provider': null,
  'state': 'ready',
  'reason': null,
  'is_on': true,
  'is_held': false,
  'is_paid': false,
  'last_success_at': null,
  'last_error_at': null,
  'last_error': null,
  ...over,
};

Map<String, dynamic> _sources([Map<String, dynamic> over = const {}]) => {
  'data': {
    'is_allowed_here': true,
    'is_paused': false,
    'may_manage': true,
    'adapters': [
      _way('plain', {
        'limits': {'bytes': 4194304, 'seconds': 20, 'seconds_between': 3, 'pages_a_day': 300},
        'read_by_an_older_version': 0,
      }),
      _way('browser', {
        'state': 'not_ready',
        'reason': _word('browser_is_not_set_up', 'No browser is set up on this server.'),
        'limits': {'seconds': 20, 'requests': 120},
      }),
      _way('lists', {
        'state': 'not_ready',
        'reason': _word('no_lists', 'No list has been entered.'),
      }),
      _way('named'),
      _way('service', {
        'is_paid': true,
        'provider': 'Brave Search',
        'service': 'brave',
        'has_key': true,
        'price': '0.005',
        'currency': 'USD',
        'searches_a_day': 50,
        'asked_today': 3,
        'answers_for_it': 'Noura',
        'last_error_at': _day,
        'last_error': _word('not_in_time', 'It did not answer in time.'),
      }),
      _way('model', {
        'state': 'off',
        'is_on': false,
        'is_paid': true,
        'price': null,
        'currency': 'USD',
        'searches_a_day': null,
        'asked_today': 0,
        'answers_for_it': null,
      }),
    ],
    'services': [
      {'key': 'brave', 'name': 'Brave Search', 'terms': 'https://brave.example.test/terms'},
    ],
    'lists': [
      {
        'id': 7,
        'kind': 'feed',
        'name': 'Trade news',
        'address': 'https://news.example.test/feed',
        'language': 'en',
        'country': null,
        'finds': 'news',
        'is_on': true,
        'read_at': _day,
        'state': _word('read', 'Read'),
        'reason': null,
      },
    ],
    'known_lists': [
      {
        'kind': 'open_search',
        'name': 'Open register',
        'address': 'https://register.example.test/find?q={words}',
        'language': 'en',
        'country': 'GB',
        'finds': 'news',
      },
    ],
    'counts': {'hosts': 2, 'pages': 31, 'closed': 1, 'resting': 0, 'visits_in_a_day': 4},
    ...over,
  },
};

final _site = <String, dynamic>{
  'id': 5,
  'host': 'rival.example.test',
  'kind': _word('company_site', 'Site of a business'),
  'publisher': 'Rival',
  'standing': _word('open', 'Read'),
  'because': null,
  'standing_since': null,
  'robots': 'read',
  'pages': 1,
  'last_success_at': _day,
  'last_error_at': null,
  'last_error': null,
  'rests_until': null,
};

final _reasons = [_word('it_asked_us', 'The site asked us')];

Map<String, dynamic> _sites([List<Map<String, dynamic>>? rows]) => {
  'data': rows ?? [_site],
  'meta': {
    'total': 1,
    'current_page': 1,
    'last_page': 1,
    'per_page': 25,
    'kinds': [_site['kind']],
    'reasons': _reasons,
  },
};

final _page = <String, dynamic>{
  'id': 9,
  'address': 'https://rival.example.test/serum',
  'canonical_address': 'https://rival.example.test/serum',
  'title': 'Serum',
  'language': 'en',
  'market': null,
  'state': _word('read', 'Read'),
  'reason': null,
  'access': 'open',
  'visited_at': _day,
  'read_at': _day,
  'changed_at': _day,
};

Map<String, dynamic> _oneSite([Map<String, dynamic> over = const {}]) => {
  'data': {
    ..._site,
    'limits': [_word('own_words', 'It speaks of itself.')],
    'with_subdomains': false,
    'closed_paths': ['/account'],
    'may_render': true,
    'licence': null,
    'terms_address': 'https://rival.example.test/terms',
    'excerpt_length': null,
    'keep_days': 0,
    'keeps_wording': true,
    'seconds_between': null,
    'pages_a_day': 12,
    'kinds': [_site['kind']],
    'reasons': _reasons,
    'visits': [
      {
        'id': 1,
        'what': 'page',
        'state': _word('failed', 'Not read'),
        'reason': null,
        'status': 503,
        'bytes': 900,
        'milliseconds': 80,
        'at': _day,
      },
    ],
    'read_pages': [_page],
    ...over,
  },
};

Map<String, dynamic> _onePage([Map<String, dynamic> over = const {}]) => {
  'data': {
    ..._page,
    'host_id': 5,
    'host': 'rival.example.test',
    'versions': [
      {
        'number': 1,
        'because': 'first',
        'kind': 'html',
        'access': 'open',
        'signs': [_word('orders_to_a_reader', 'It gives orders to its reader.')],
        'published_on': null,
        'modified_on': null,
        'observed_at': _day,
        'digest': 'abc',
      },
    ],
    'facts': [
      {
        'id': 3,
        'item': 1,
        'attribute': _word('price', 'Price', 'السعر'),
        'about': 'Serum 30 ml',
        'value': '18.500',
        'unit': null,
        'currency': 'KWD',
        'place': null,
        'language': 'en',
        'excerpt': 'KD 18.500',
        'method': _word('json_ld', 'Structured data', 'بيانات منظمة'),
        'nature': _word('claim', 'Said by the publisher', 'ادعاء من الناشر'),
        'doubts': [_word('another_price', 'The page shows another price')],
        'happened_on': null,
        'published_on': null,
        'observed_on': '2026-06-01',
        'valid_until': null,
        'translations': [
          {'language': 'ar', 'words': 'دك 18.500', 'by': 'Noura', 'on': '2026-06-02'},
        ],
      },
    ],
    'facts_in_all': 1,
    ...over,
  },
};

const _rights = [
  'strategy.view',
  'strategy.view_sources',
  'strategy.manage_research',
  'strategy.use_ai',
];

Map<String, Object> _answers() => {
  _at: _sources(),
  '$_at/sites': _sites(),
  '$_at/sites/5': _oneSite(),
  '$_at/pages/9': _onePage(),
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _rights,
  String locale = 'en',
  Size size = const Size(390, 7000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  permissions: permissions,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at) in const [
      ('strategy.sources', <String, String>{}),
      ('strategy.site', {'host': '5'}),
      ('strategy.readPage', {'page': '9'}),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        locale: 'ar',
        size: const Size(320, 14000),
        textScale: 1.6,
        brightness: Brightness.dark,
      );
      expect(tester.takeException(), isNull, reason: page);
      expect(screen.driftingFigures(), isEmpty, reason: page);
      for (final line in screen.lines) {
        // An open search carries the place of its words in its address.
        final said = line.replaceAll('q={words}', '');
        expect(said, isNot(matches(RegExp(r'strategy\.\w+\.|\bnull\b|\{\w+\}'))), reason: page);
      }
    }
  });

  group('the sources', () {
    testWidgets('say how each way stands, what it costs and why it is not ready', (tester) async {
      final screen = await _open(tester, 'strategy.sources');

      expect(screen.lines, contains('No browser is set up on this server.'));
      expect(screen.lines, contains('31'));
      expect(screen.lines, contains('rival.example.test'));
      // A row says its day without the year while that year runs, and with it afterwards.
      final read = asTyped(const Formats('en').momentInList('2026-06-01T08:00:00Z'));
      expect(read, anyOf('1 Jun, 11:00', '1 Jun 2026, 11:00'));
      expect(screen.lines, contains('1 page, last read: $read'));

      await screen.tap('Search service');
      await screen.settle();
      expect(screen.lines, contains('0.005 USD for each search'));
      expect(screen.lines, contains('3 of 50 searches today'));
      expect(screen.lines, contains('Entered, and shown to nobody'));
      expect(screen.says('It did not answer in time.'), isTrue);
    });

    testWidgets('say of a list that it leads to what public bodies publish', (tester) async {
      for (final (locale, words) in const [
        ('en', 'What public bodies publish'),
        ('ar', 'ما تنشره الجهات العامة'),
      ]) {
        final now = _sources()['data'] as Map<String, dynamic>;
        Map<String, dynamic> found(String list, String finds) => {
          ...(now[list] as List).single as Map<String, dynamic>,
          'finds': finds,
        };
        final screen = await _open(
          tester,
          'strategy.sources',
          answers: {
            _at: _sources({
              'lists': [found('lists', 'official'), found('lists', 'news')],
              'known_lists': [found('known_lists', 'official'), found('known_lists', 'pages')],
            }),
          },
          locale: locale,
        );
        expect(screen.lines.where((line) => line == words), hasLength(2));
      }
    });

    testWidgets('are held with one press, which cannot be pressed twice', (tester) async {
      final answer = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.sources',
        answers: {'PUT $_at/pause': (Asked _) => answer.future},
      );
      await tester.tap(find.text('Stop all reading'));
      await tester.pump();
      await tester.tap(find.text('Stop all reading'));
      await screen.settle();

      expect(_sent(screen).map((one) => one.body), [
        {'paused': true},
      ]);
      answer.complete(_sources({'is_paused': true}));
      await screen.settle();
    });

    testWidgets('are turned on one by one, the model among them', (tester) async {
      final screen = await _open(
        tester,
        'strategy.sources',
        answers: {'PUT $_at/adapters/model': _sources()},
      );
      await screen.tap('Model that searches the web');
      await screen.tap('Turn on');

      final sent = _sent(screen).single;
      expect(sent.path, '$_at/adapters/model');
      expect(sent.body, {'is_on': true});
    });

    testWidgets(
      'show nothing to change, and ask for no site, where the reader may not manage them',
      (tester) async {
        final screen = await _open(
          tester,
          'strategy.sources',
          permissions: const ['strategy.view', 'strategy.view_sources'],
          answers: {
            _at: _sources({'may_manage': false, 'known_lists': <dynamic>[]}),
          },
        );

        expect(screen.asked.map((one) => one.path), isNot(contains('$_at/sites')));
        for (final act in const ['Stop all reading', 'Turn off', 'Turn on', 'Actions', 'Add']) {
          expect(screen.lines, isNot(contains(act)));
        }
      },
    );

    testWidgets('that nobody counted are not nought, and a server that reads nothing says so', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.sources',
        answers: {
          _at: _sources({
            'is_allowed_here': false,
            'counts': {'hosts': null, 'pages': 31, 'closed': 1, 'resting': 0, 'visits_in_a_day': 4},
          }),
        },
      );

      expect(screen.lines, contains('Not known'));
      expect(screen.says('Reading the web is turned off on this server.'), isTrue);
      expect(screen.lines, isNot(contains('Stop all reading')));
    });

    testWidgets('close a site that was never read, with its reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.sources',
        answers: {'POST $_at/sites': _oneSite()},
      );
      await screen.tap('Close a site');
      await screen.enter('Site', 'other.example.test');
      await screen.tap('Reason');
      await screen.tap('The site asked us');
      await screen.tap('Exclude the site');

      expect(_sent(screen).single.body, {
        'host': 'other.example.test',
        'because': 'it_asked_us',
        'with_subdomains': true,
        'standing': 'excluded',
      });
    });
  });

  group('one site', () {
    testWidgets('tells its own rules from those that hold everywhere', (tester) async {
      final screen = await _open(tester, 'strategy.site', at: const {'host': '5'});
      await screen.tap('Rules');
      await screen.tap('Each visit by itself');

      expect(screen.lines, contains('Read, and followed'));
      expect(screen.lines, contains('As for every site'));
      expect(screen.lines, contains('0 days'));
      expect(screen.lines, contains('12'));
      expect(screen.lines, contains('It speaks of itself.'));
      expect(screen.says('The site answered 503'), isTrue);
    });

    testWidgets('is opened again, and says why the server would not', (tester) async {
      final screen = await _open(
        tester,
        'strategy.site',
        at: const {'host': '5'},
        answers: {
          '$_at/sites/5': _oneSite({
            'standing': _word('excluded', 'Excluded'),
            'because': _reasons.single,
            'standing_since': _day,
          }),
          'PUT $_at/sites/5/standing': (
            422,
            {
              'message': 'Refused',
              'problems': ['never_read'],
              'details': [
                {'en': 'This site is never read.', 'ar': 'لا يُقرأ هذا الموقع.'},
              ],
            },
          ),
        },
      );
      expect(screen.lines, contains('The site asked us'));
      expect(screen.lines, isNot(contains('Exclude')));

      await screen.tap('Read it again');
      expect(_sent(screen).single.body, {'standing': 'open'});
      expect(screen.lines, contains('This site is never read.'));
    });

    testWidgets('that is not there says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.site',
        at: const {'host': '5'},
        answers: {'$_at/sites/5': 404},
      );

      expect(screen.lines, contains('This is not here'));
    });
  });

  group('one page that was read', () {
    testWidgets('shows each fact with its words, its doubt and its translation', (tester) async {
      final screen = await _open(tester, 'strategy.readPage', at: const {'page': '9'});

      expect(screen.lines, contains('Serum 30 ml'));
      expect(screen.lines, contains('18.500 KWD'));
      expect(screen.lines, contains('The page shows another price'));
      expect(screen.lines, contains('Translated by Noura, 2 Jun 2026'));
      expect(screen.lines, contains('It gives orders to its reader.'));
      expect(screen.lines, contains('The page has said the same since it was first read.'));
    });

    testWidgets('says that it holds no fact, and offers no translation of nothing', (tester) async {
      final screen = await _open(
        tester,
        'strategy.readPage',
        at: const {'page': '9'},
        answers: {
          '$_at/pages/9': _onePage({
            'facts': <dynamic>[],
            'facts_in_all': 0,
            'versions': <dynamic>[],
            'read_at': null,
            'reason': _word('needs_a_browser', 'It is empty without its script.'),
          }),
        },
      );

      expect(screen.says('Nothing on this page is marked as a fact.'), isTrue);
      expect(screen.lines, contains('It is empty without its script.'));
      expect(screen.lines, contains('Not read yet'));
      expect(screen.lines, isNot(contains('Translate the words')));
    });
  });

  testWidgets('a list that is on says so until the day it was read says it', (tester) async {
    for (final read in [null, _day]) {
      final list = ((_sources()['data'] as Map)['lists'] as List).single as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'strategy.sources',
        answers: {
          _at: _sources({
            'lists': [
              {...list, 'read_at': read},
            ],
          }),
        },
      );
      expect(screen.says('Searched'), read == null);
    }
  });
}
