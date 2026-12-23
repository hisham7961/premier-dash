/// Every page of the legal center on this phone while the server is silent, and after it has said no.
///
/// `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` lists the pages, and the web's `parityDocument.test.mjs`
/// holds that list to the router and to the screens it names. This opens each of them five times and
/// reads the state it draws, the addresses it asks, and whether everything it says came from the
/// dictionary or from the server, as `pageStates.test.mjs` does on the web. A name or an amount that
/// stands there without an answer was written into the page.
///
/// What a page says when nothing is on record, when nobody knows a figure or when something is still
/// needed from outside depends on the answer, and its own test holds that.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:premier_dashboard/data/tax_repository.dart' show TaxRegister;
import 'package:premier_dashboard/l10n/country_names.dart' show countryNames;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/activity_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/advisers_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/agreements_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_year_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/company_part_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/company_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/dealings_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/entities_compared_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/filing_adjustments_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/filing_reports_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/guardrail_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/guardrail_policy_form.dart';
import 'package:premier_dashboard/ui/screens/legal/industry_coverage_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:premier_dashboard/ui/screens/legal/portal_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/presence_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/pricing_files_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/product_cases_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/product_makers_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/related_parties_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/scenario_compare_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/supply_kinds_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/treaties_screen.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'adviser_doors.dart';
import 'legal_screen.dart';

typedef _Opens = Widget Function(AuthController auth, FiltersController filters);

/// One page: how the document writes its address, and what opens it.
typedef _Page = ({String at, Map<String, _Opens> opens});

final _directory = legalEntities(const [
  {'source': 'odoo_linked'},
]);
final _entity = (_directory['data'] as List<Map<String, dynamic>>).first;

/// Everything there is to hold, so that no page leaves a part of itself out.
final _permissions = [
  for (final one in RegExp(
    r"const [A-Z_]+ = '([a-z_]+\.[a-z_]+)';",
  ).allMatches(File('../backend/app/Domain/Access/Permissions.php').readAsStringSync()))
    one[1]!,
];

CompanyDesk _company(AuthController auth, FiltersController filters) =>
    CompanyDesk(auth: auth, filters: filters, company: _entity, companies: [_entity]);

/// The pages no link opens, because somebody goes to them from the page before.
final Map<String, Map<String, _Opens>> _behind = {
  '/legal/entities/:entity/:part?': {
    // The parts that are read from an address of their own, and one that is not.
    for (final part in const ['identity', 'presence', 'registrations', 'ownership'])
      part: (auth, filters) => CompanyPartScreen(
        desk: _company(auth, filters),
        part: part,
        title: '',
        onWritten: () async {},
      ),
  },
  '/legal/filings/adjustments': {
    '': (auth, filters) => FilingAdjustmentsScreen(auth: auth, filters: filters),
  },
  '/legal/filings/reports': {
    '': (auth, filters) => FilingReportsScreen(auth: auth, filters: filters),
  },
  '/legal/audit/years/:year': {
    '': (auth, filters) => AuditYearScreen(
      books: AuditBooks(auth: auth, filters: filters, entityId: 1, companyId: 1),
      year: '2026',
    ),
  },
  '/legal/industries': {
    '': LegalModule.industries.screen,
    'an activity': (auth, filters) =>
        ActivityScreen(auth: auth, filters: filters, entity: 1, code: 'cosmetics', label: ''),
  },
  '/legal/industries/coverage': {
    '': (auth, filters) => IndustryCoverageScreen(auth: auth, filters: filters),
  },
  '/legal/products/recalls': {
    '': (auth, filters) => ProductRecallsScreen(auth: auth, filters: filters),
  },
  '/legal/products/reports': {
    '': (auth, filters) => ProductReportsScreen(auth: auth, filters: filters),
  },
  '/legal/products/parties': {
    '': (auth, filters) => ProductMakersScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/classifications': {
    '': (auth, filters) => SupplyKindsScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/by-country': {
    '': (auth, filters) => DealingsScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/by-country/records': {
    '': (auth, filters) => DealingRecordsScreen(
      auth: auth,
      entity: 1,
      about: const {'from': '2026-01-01', 'to': '2026-12-31'},
      title: '',
      of: const ['sales'],
    ),
  },
  '/legal/cross-border/presence': {
    '': (auth, filters) => PresenceScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/related-parties': {
    '': (auth, filters) => RelatedPartiesScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/agreements': {
    '': (auth, filters) => AgreementsScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/transfer-pricing': {
    '': (auth, filters) => PricingFilesScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/entities': {
    '': (auth, filters) => EntitiesComparedScreen(auth: auth, filters: filters),
  },
  '/legal/cross-border/treaties': {
    '': (auth, filters) => TreatiesScreen(auth: auth, filters: filters),
  },
  '/legal/simulator/compare/:scenarios': {
    '': (auth, filters) => ScenarioCompareScreen(auth: auth, filters: filters, ids: const [41, 42]),
  },
  // The engagements stand on the page about the advisers.
  '/legal/advisors/engagements': {
    '': (auth, filters) => AdvisersScreen(auth: auth, filters: filters),
  },
  '/legal/guardrails/policies/:policy/write': {
    for (final (name, id) in const [('new', null), ('', 41)])
      name: (auth, filters) => GuardrailPolicyForm(
        desk: GuardrailDesk(auth: auth, filters: filters),
        id: id,
      ),
  },
};

/// What stands in an address for a part that is no number of a record. An empty word leaves it out.
final _words = {
  ':entity': ['1'],
  ':register': [for (final one in TaxRegister.values) one.name],
  ':module': ['licences_permits'],
  ':check': ['unusual_amounts'],
  ':day?': ['', '2026-03-31'],
  ':holds?': ['', 'facts', 'evidence', 'duties'],
  ':step?': ['', 'ownership'],
};

/// The addresses one line of the document stands for.
List<String> _written(String at) => at.split('/').skip(1).fold([''], (all, part) {
  final words = part.startsWith(':') ? _words[part] ?? const ['41'] : [part];

  return [
    for (final before in all)
      for (final word in words) word.isEmpty ? before : '$before/$word',
  ];
});

/// What opens it: the way to it from the page before, or the page an address leads to.
Map<String, _Opens> _opening(String at) {
  if (_behind[at] case final known?) return known;

  return {
    for (final address in _written(at))
      address: (auth, filters) => address.startsWith('/legal/portal')
          ? PortalScreen.pageAt(address, auth: auth, filters: filters)
          : legalRecord(Uri.parse('$address?entity=1'), auth, filters) ??
                LegalModule.values
                    .where((one) => one.address == address)
                    .firstOrNull
                    ?.screen(auth, filters) ??
                (throw StateError('$address has no way to it in _behind')),
  };
}

final List<_Page> _pages = [
  for (final row in RegExp(
    r'^\| `(/legal[^`]*)` \| [^|]*\| [^|]*\.dart`[^|]*\|',
    multiLine: true,
  ).allMatches(File('../docs/v4/LEGAL_NAVIGATION_AND_PARITY.md').readAsStringSync()))
    (at: row[1]!, opens: _opening(row[1]!)),
];

// ─── What a page may say without an answer ───

final _strings = const Strings(Locale('en'));

/// Every sentence of the dictionary, and what these tests answer with.
final _sentences = <String>{
  for (final key in RegExp(
    r"^  '([^']+)':",
    multiLine: true,
  ).allMatches(File('lib/l10n/strings.dart').readAsStringSync()))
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
  if (find.byType(Skeleton).evaluate().isNotEmpty) LoadState.loading,
};

void main() {
  test('the pages are read from the document, and none is opened that it does not name', () {
    expect(_pages.length, greaterThan(100));
    expect({..._behind.keys}.difference({for (final page in _pages) page.at}), isEmpty);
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

        for (final (:at, :opens) in _pages) {
          for (final MapEntry(key: which, value: open) in opens.entries) {
            final name = which.startsWith('/') ? which : '$at $which'.trim();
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
        }

        expect(wrong, isEmpty);
      },
    );
  }
}
