/// Every page of the legal center on this phone on the first day of an installation, over its real
/// server. The phone's half of `tools/legal-pages/open.mjs`.
///
///   cd mobile && LEGAL_PAGES_DATABASE=NAME flutter test test/legal_pages_first_day.dart
///
/// `LEGAL_PAGES_DATABASE`  one that `php artisan migrate` and `php artisan db:seed` have just made. It is
///                         read and left as it was (`tools/legal-pages/answer.php`)
/// `LEGAL_PAGES_ONLY`      a pattern the address has to fit, as `^/legal/tax`; every page otherwise
///
/// Each page is opened with no company in the platform, with one that has nothing on record, and where
/// this phone offers it to somebody from outside also by an adviser who was engaged for that company this
/// morning. A record in an address is one that is not there. What it prints is the web's table: the
/// page, what it asks as it opens, what it says where there is nothing or nobody knows, and how many
/// things from outside it still needs. An adviser's own pages open to nobody else here.
///
/// It fails on what can be faulted without eyes: a page that breaks, waits for ever or says that
/// something went wrong, an answer of the server that is an error of its own, anything an adviser's page
/// asks that no engagement opens, a word nobody wrote, English on an Arabic page, and a figure an Arabic
/// sentence would rearrange.
///
/// Not named `*_test.dart`, because it needs PHP and a database, and takes some minutes.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/services.dart' show MethodChannel;
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Shape;
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/what_it_needs.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_pages.dart';
import 'legal_screen.dart';

final _database = Platform.environment['LEGAL_PAGES_DATABASE'];
final _only = RegExp(Platform.environment['LEGAL_PAGES_ONLY'] ?? '');

const _nobodyHasThis = 999999;

/// The server, for one reader in one language. It is another program, which the clock of a widget test
/// never reaches: what a page asks is kept until [answer] is called off that clock.
class _Installation {
  _Installation._(this._process)
    : _said = StreamIterator(
        _process.stdout.transform(utf8.decoder).transform(const LineSplitter()),
      );

  static Future<_Installation> of(String who, String language) async {
    final process = await Process.start('php', [
      '../tools/legal-pages/answer.php',
      _database!,
      who,
      language,
    ]);
    process.stderr.transform(utf8.decoder).listen(stderr.write);
    final server = _Installation._(process);
    server.entity = (await server._next())['entity'] as int?;

    return server;
  }

  final Process _process;
  final StreamIterator<String> _said;
  final _asked = <(Asked, Completer<Object>)>[];

  /// The one legal entity there is, if there is one.
  late final int? entity;

  Future<Map<String, dynamic>> _next() async {
    while (await _said.moveNext()) {
      if (_said.current.startsWith('{')) return jsonDecode(_said.current) as Map<String, dynamic>;
      stderr.writeln(_said.current);
    }
    throw StateError('The server ended before it answered.');
  }

  Future<Object> ask(Asked request) {
    final answer = Completer<Object>();
    _asked.add((request, answer));

    return answer.future;
  }

  /// Answers what was asked since, and says whether there was anything.
  Future<bool> answer() async {
    if (_asked.isEmpty) return false;

    for (final (request, answer) in [..._asked]) {
      _asked.remove((request, answer));
      _process.stdin.writeln(
        jsonEncode({
          'id': 1,
          'method': request.method,
          'path': request.path,
          'query': request.url.query,
          'body': request.body,
        }),
      );
      await _process.stdin.flush();
      final said = await _next();
      final body = said['body'] as String;
      answer.complete((said['status'] as int, body.isEmpty ? '' : jsonDecode(body) as Object));
    }

    return true;
  }

  /// What one address says, for whoever stands outside a test.
  Future<Object> tell(String path) async {
    final told = ask((
      method: 'GET',
      path: path,
      query: const {},
      body: null,
      url: Uri(path: path),
    ));
    await answer();

    return told;
  }

  Future<void> close() async {
    await _process.stdin.close();
    await _process.exitCode;
  }
}

// ─── English on an Arabic page ───

String _plain(String words) =>
    words.replaceAll(RegExp('[\u2060\u2066-\u2069]'), '').replaceAll(RegExp(r'\s+'), ' ').trim();

/// What is said in English where the same thing is written, or was sent, in Arabic as well.
final Map<String, String> _twins = {
  for (final key in RegExp(
    r"^  '([^']+)':",
    multiLine: true,
  ).allMatches(File('lib/l10n/strings.dart').readAsStringSync()))
    if ((_plain(const Strings(Locale('en'))(key[1]!)), _plain(const Strings(Locale('ar'))(key[1]!)))
        case (final english, final arabic) when english != arabic)
      english: arabic,
};

void _pair(Object? from, Object? other) {
  if (from is String && other is String && _plain(from) != _plain(other)) {
    _twins[_plain(from)] = _plain(other);
  } else if (from is Map && other is Map) {
    for (final key in from.keys) {
      _pair(from[key], other[key]);
    }
  } else if (from is List && other is List) {
    for (final (index, one) in from.indexed) {
      _pair(one, other.elementAtOrNull(index));
    }
  }
}

/// A company is shown under both of its names on its own page.
void _wasSent(Object? answer) {
  if (answer is List) return answer.forEach(_wasSent);
  if (answer is! Map) return;
  _pair(answer['en'], answer['ar']);
  for (final MapEntry(:key, :value) in answer.entries) {
    if (key != 'name') _pair(value, answer['${key}_ar']);
    _wasSent(value);
  }
}

// ─── What is read on a page ───

/// How a page says of one thing that nobody has recorded it, or that nobody can tell.
final _unknown = RegExp(
  r'^(?:Not (?:available|known|known yet|recorded|covered|looked at yet)|Unknown|None recorded|It cannot be worked out)$',
);
final _nobodyWrote = RegExp(r'\bnull\b|\bNaN\b|\bInstance of\b|\{\w+\}|^[a-z]\w*(?:\.\w+){2,}$');

typedef _Row = ({Set<String> asked, Map<String, String> says, Set<int> needs});

final _table = <String, _Row>{};

final _isNothing = RegExp(r'^(?:No|None|Nobody|Nothing|There (?:is|are) no)\b');

/// Where the page says that there is nothing, or that nobody knows, in its own words.
String _nothing(WidgetTester tester, LegalScreen page) {
  final instead = {
    for (final block in tester.widgetList<StateBlock>(find.byType(StateBlock))) ...[
      _plain(block.title ?? ''),
      _plain(block.body ?? ''),
    ],
  };
  final said = <String>{};
  final untold = <String, int>{};
  for (final line in page.lines.map(_plain)) {
    if (_unknown.hasMatch(line)) {
      untold[line] = (untold[line] ?? 0) + 1;
    } else if (instead.contains(line) || _isNothing.hasMatch(line)) {
      said.add(line);
    }
  }

  return [
    ...said,
    for (final MapEntry(:key, :value) in untold.entries) '$key ($value)',
  ].join(' / ');
}

void main() {
  if (_database == null) {
    test('says how it is asked', () => fail('The head of this file says how it is asked.'));

    return;
  }

  for (final language in const ['en', 'ar']) {
    for (final who in const ['nobody', 'newcomer', 'adviser']) {
      group('$who in $language', () {
        late final _Installation server;
        late final List<PageHere> pages;
        // Who is signed in is asked before a page is there to wait for it.
        final signingIn = <String, Object>{};

        setUpAll(() async {
          server = await _Installation.of(who, language);
          signingIn['/auth/me'] = await server.tell('/auth/me');
          final entity = switch (await server.tell('/legal/entities')) {
            (200, {'data': [final Map<String, dynamic> only, ...]}) => only,
            _ => null,
          };
          final company = switch (entity?['company_links']) {
            [{'company_id': final int books}, ...] => books,
            _ => null,
          };
          pages = legalPages(entity: entity, company: company, record: _nobodyHasThis);
        });
        tearDownAll(() => server.close());

        testWidgets('every page opens and says what is so', (tester) async {
          final faults = <String>{};
          // A page that can read aloud silences the phone's voice when it is left.
          tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
            const MethodChannel('flutter_tts'),
            (_) async => null,
          );

          for (final (:at, :name, :address, isLinked: _, :open) in pages) {
            if (!_only.hasMatch(at)) continue;
            // An adviser's own pages open to nobody else.
            if (address.startsWith('/legal/portal') && who != 'adviser') continue;
            void fault(String what) => faults.add('$name: $what');
            var offered = true;

            Future<Object> ask(Asked request) async {
              if (request.path == '/client-errors') fault('breaks, and reports ${request.body}');
              final answer = await server.ask(request);
              if (answer case (final int status, final Object body)) {
                _wasSent(body);
                if (status >= 500 || (who == 'adviser' && status == 403)) {
                  fault('${request.method} ${request.path} answered $status, $body');
                }
              }

              return answer;
            }

            final page = await openLegalScreen(
              tester,
              LegalModule.overview,
              answers: {...signingIn, '/legal/entities': ask},
              otherwise: ask,
              locale: language,
              page: (auth, filters) {
                final reader = auth.user!;
                if (!reader.fromOutside) {
                  filters.setAvailable(reader.companies, landing: reader.selectedCompanyIds);
                }

                return Builder(
                  builder: (context) {
                    final link = Uri(
                      path: address,
                      queryParameters: {'entity': '${server.entity}'},
                    );
                    offered =
                        !reader.fromOutside ||
                        legalLink(context, '$link', auth: auth, filters: filters) != null;

                    return offered ? open(auth, filters) : const SizedBox.shrink();
                  },
                );
              },
            );
            Future<void> arrive() async {
              while (await tester.runAsync(server.answer) ?? false) {
                await page.settle();
              }
            }

            await arrive();
            if (tester.takeException() case final Object broke) fault('breaks: $broke');
            if (!offered) continue;

            final row = _table.putIfAbsent(name, () => (asked: {}, says: {}, needs: {}));
            row.asked.addAll([
              for (final one in page.asked)
                '`${one.method} ${one.path.replaceAll(RegExp(r'/\d+(?=/|$)'), '/…')}`',
            ]);
            if (language == 'en') row.says[who] = _nothing(tester, page);

            for (final block in tester.widgetList<StateBlock>(find.byType(StateBlock))) {
              final isRight = switch (block.state) {
                LoadState.empty || LoadState.unknown => true,
                // A link about a company nobody here has says so in words of its own.
                LoadState.forbidden => block.title != null,
                _ => false,
              };
              if (!isRight) fault('draws ${block.state.name}');
            }
            if (find.byType(StaleNotice).evaluate().isNotEmpty) fault('shows an answer of before');
            if (find.byType(Shape).evaluate().isNotEmpty) fault('goes on waiting');

            final lines = page.lines.map(_plain).toList();
            for (final said in lines) {
              if (_nobodyWrote.hasMatch(said)) fault('says "$said"');
              if (language == 'ar' &&
                  _twins.containsKey(said) &&
                  RegExp('[A-Za-z]{3}').hasMatch(said) &&
                  !lines.contains(_twins[said])) {
                fault('says "$said" and not "${_twins[said]}"');
              }
            }
            if (language == 'ar') {
              for (final figure in page.driftingFigures()) {
                fault('lets "$figure" drift');
              }
            }

            // What a page waits for from outside is asked for when a reader opens that part of it.
            if (find.byType(WhatItNeeds).evaluate().isNotEmpty) {
              await page.tap(Strings(Locale(language))('legal.needs.title'));
              await arrive();
              row.needs.add(find.byType(NeedStanding).evaluate().length);
              if (tester.takeException() case final Object broke) fault('breaks: $broke');
            }
          }

          expect(faults, isEmpty);
        }, timeout: Timeout.none);
      });
    }
  }

  tearDownAll(() {
    final table = StringBuffer(
      '| Page | What it asks as it opens | With no company | With nothing on record | Needs from outside |\n|---|---|---|---|---|\n',
    );
    for (final MapEntry(key: name, value: (:asked, :says, :needs)) in _table.entries) {
      String told(String who) => says[who] == '' ? 'the page itself' : says[who] ?? '';
      final own = name.startsWith('/legal/portal');
      table.writeln(
        '| `$name` | ${asked.join(', ')} | ${told('nobody')} | ${told(own ? 'adviser' : 'newcomer')} | ${needs.difference({0}).join(', ')} |',
      );
    }
    // ignore: avoid_print
    print('$table\n${_table.length} pages.');
  });
}
