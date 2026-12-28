/// Every page of the legal center on this phone while the server is silent, and after it has said no.
///
/// This opens each of them five times and reads the state it draws, the addresses it asks, and whether
/// everything it says came from the dictionary or from the server, as `pageStates.test.mjs` does on the
/// web. A name or an amount that stands there without an answer was written into the page.
///
/// What a page says when nothing is on record, when nobody knows a figure or when something is still
/// needed from outside depends on the answer. `legal_pages_first_day.dart` reads it over the real
/// server, and each page's own test holds it.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter/widgets.dart' show Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:premier_dashboard/l10n/country_names.dart' show countryNames;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/ui/kit/kit.dart' show Shape;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'adviser_doors.dart';
import 'legal_pages.dart';
import 'legal_screen.dart';

final _directory = legalEntities(const [
  {'source': 'odoo_linked'},
]);
final _pages = legalPages(
  entity: (_directory['data'] as List<Map<String, dynamic>>).first,
  company: 1,
);

/// Everything there is to hold, so that no page leaves a part of itself out.
final _permissions = [
  for (final one in RegExp(
    r"const [A-Z_]+ = '([a-z_]+\.[a-z_]+)';",
  ).allMatches(File('../backend/app/Domain/Access/Permissions.php').readAsStringSync()))
    one[1]!,
];

// ─── What a page may say without an answer ───

final _strings = const Strings(Locale('en'));

/// Every sentence of the dictionary, and what these tests answer with.
final _sentences = <String>{
  for (final file in ['lib/l10n/strings.dart', 'lib/l10n/strategy/lawfind.dart'])
    for (final key in RegExp(
      r"^  '([^']+)':",
      multiLine: true,
    ).allMatches(File(file).readAsStringSync()))
      _strings(key[1]!),
  ..._everyWord(_directory),
  countryNames['KW']!.$1,
  ..._everyWord(engagement()),
  _refusal,
};

/// Sentences with a place for a name or a number, where enough is left of them to be recognised.
final _filled = [
  for (final sentence in _sentences)
    if (sentence.contains(RegExp(r'\{\w+\}')) &&
        sentence.replaceAll(RegExp(r'\{\w+\}'), '').trim().length > 3)
      RegExp('^${sentence.split(RegExp(r'\{\w+\}')).map(RegExp.escape).join('.*')}\$'),
];

Iterable<String> _everyWord(Object? said) => switch (said) {
  final String words => [words],
  final Map<Object?, Object?> all => all.values.expand(_everyWord),
  final List<Object?> all => all.expand(_everyWord),
  _ => const [],
};

/// An amount or a percentage is nobody's but the server's, even where the dictionary says it.
final _amount = RegExp(r'\d[\d.,]*\s?(?:%|[A-Z]{3}\b)');

/// A stretch of the calendar the reader can choose, which this phone names by itself.
final _days = RegExp(r'^(?:Q[1-4] |(?:\d{1,2} )?[A-Z][a-z]+ )?\d{4}$');

/// Whether it is the dictionary's, the server's or a stretch of the calendar, or a few of them set
/// apart by commas.
bool _isAccounted(String said) =>
    !_amount.hasMatch(said) &&
    (_sentences.contains(said) ||
        _days.hasMatch(said) ||
        _filled.any((one) => one.hasMatch(said)) ||
        (said.contains(', ') && said.split(', ').every(_isAccounted)));

// ─── The five times ───

const _refusal = 'The server says why.';

Object _says(int status, String code) => (status, {'error': code, 'message': _refusal});

/// The state a page draws, and what the server does meanwhile.
final _times = <LoadState, Object Function(Completer<Object> later)>{
  LoadState.loading: (later) =>
      (Asked _) => later.future,
  LoadState.forbidden: (_) => _says(403, 'forbidden'),
  LoadState.off: (_) => _says(403, 'not_turned_on'),
  LoadState.offline: (_) =>
      (Asked _) => Future<Object>.error(http.ClientException('No connection')),
  LoadState.error: (_) => _says(500, 'server_error'),
};

Set<LoadState> _drawn(WidgetTester tester) => {
  for (final block in tester.widgetList<StateBlock>(find.byType(StateBlock))) block.state,
  if (find.byType(Shape).evaluate().isNotEmpty) LoadState.loading,
};

void main() {
  test('the pages are read from the document, and none is opened that it does not name', () {
    expect(_pages.length, greaterThan(100));
  });

  test('an amount or a name nobody sent is told apart from what the dictionary says', () {
    const said = ['Try again', 'Q4 2026', 'Gulf Example Trading', '12,500.000 KWD'];
    expect(said.where((words) => !_isAccounted(words)), said.skip(2));
  });

  for (final MapEntry(key: state, value: answering) in _times.entries) {
    testWidgets(
      'every page is drawn as ${state.name}, asks what the server has and says nothing of its own',
      (tester) async {
        final wrong = <String>[];

        for (final (:at, :name, address: _, isLinked: _, :open) in _pages) {
          final later = Completer<Object>();
          final answer = answering(later);
          final page = await openLegalScreen(
            tester,
            LegalModule.overview,
            // Who the companies are is asked before any page can ask about one of them.
            answers: {if (at == LegalModule.entities.address) '/legal/entities': answer},
            otherwise: answer,
            page: (auth, filters) => open(
              auth,
              filters..setAvailable(const [
                Company(id: 1, name: 'First Trading', displayName: 'First Trading'),
              ]),
            ),
            permissions: _permissions,
            companies: const [
              {'id': 1, 'name': 'First Trading', 'currency_code': 'KWD', 'is_selected': true},
            ],
            entities: _directory,
            engagements: at.startsWith('/legal/portal')
                ? [
                    engagement(const {
                      'areas': ['obligations', 'documents', 'reports'],
                    }),
                  ]
                : null,
          );
          if (tester.takeException() case final Object broke) wrong.add('$name breaks: $broke');

          final states = _drawn(tester);
          if (!states.contains(state)) wrong.add('$name draws ${states.map((one) => one.name)}');
          if (state != LoadState.loading && states.contains(LoadState.loading)) {
            wrong.add('$name goes on waiting');
          }
          wrong.addAll([
            for (final line in page.lines.map((line) => line.trim()))
              if (line.isNotEmpty && !_isAccounted(line)) '$name says "$line"',
            for (final one in page.asked)
              if (nameOnTheServer(one.method, one.path) == null)
                '$name asks ${one.method} ${one.path}',
          ]);
          if (!page.asked.any(
            (one) =>
                RegExp('^/(?:legal|tax)/(?!choices)').hasMatch(one.path) &&
                (one.path != '/legal/entities' || at == LegalModule.entities.address),
          )) {
            wrong.add('$name asks nothing of the center');
          }

          if (state.canBeAskedAgain && states.contains(state) && state != LoadState.loading) {
            final before = page.asked.length;
            await page.tap(_strings('app.retry'));
            if (page.asked.length == before) wrong.add('$name does not ask again');
          }
          // Nothing may still be waited for when the page is taken away.
          if (state == LoadState.loading) {
            later.complete(_says(403, 'forbidden'));
            await page.settle();
          }
          if (tester.takeException() case final Object broke) wrong.add('$name breaks: $broke');
        }

        expect(wrong, isEmpty);
      },
    );
  }
}
