/// Every page of the legal center on this phone and what opens it, for whatever goes through them all.
/// The web's `testing/legalPages.mjs` is the same thing there.
///
/// `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` lists the pages, and `parityDocument.test.mjs` holds that
/// list to the router and to the screens it names. So a page nobody opens here is one the document
/// names and this phone has no way to.
library;

import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:premier_dashboard/data/tax_repository.dart' show TaxRegister;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/activity_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_year_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/company_part_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/company_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/dealing_records_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/guardrail_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/guardrail_policy_form.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;
import 'package:premier_dashboard/ui/screens/legal/portal_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/scenario_compare_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/write_rule_screen.dart';

typedef OpensPage = Widget Function(AuthController auth, FiltersController filters);

/// One page: how the document writes its address, how a fault on it is told apart from one on its
/// neighbour, the address itself, and what opens it. [isLinked] where the address alone does, and
/// not only the page before it.
typedef PageHere = ({String at, String name, String address, bool isLinked, OpensPage open});

/// The pages the document gives a screen of this phone, each with the permissions it asks for. They
/// are the router's: `parityDocument.test.mjs` holds them to it.
final Map<String, List<String>> asksFor = {
  for (final row in RegExp(
    r'^\| `(/legal[^`]*)` \| [^|]*\| [^|]*\.dart`[^|]*\| ([^|]*)\|',
    multiLine: true,
  ).allMatches(File('../docs/v4/LEGAL_NAVIGATION_AND_PARITY.md').readAsStringSync()))
    row[1]!: [for (final one in RegExp('`([^`]+)`').allMatches(row[2]!)) one[1]!],
};

/// Each page about [entity] and the books of [company], and each record by the number [record].
///
/// Where there is no entity yet, the pages that are handed one by the page before open nothing: nobody
/// gets to them.
List<PageHere> legalPages({Map<String, dynamic>? entity, int? company, int record = 41}) {
  final whose = (entity?['id'] as num?)?.toInt() ?? record;

  // The pages no address opens on this phone, because somebody goes to them from the page before.
  final behind = <String, Map<String, OpensPage>>{
    '/legal/entities/:entity/:part?': {
      // The parts that are read from an address of their own, and one that is not.
      if (entity != null)
        for (final part in const ['identity', 'presence', 'registrations', 'ownership'])
          part: (auth, filters) => CompanyPartScreen(
            desk: CompanyDesk(auth: auth, filters: filters, company: entity, companies: [entity]),
            part: part,
            title: '',
            onWritten: () async {},
          ),
    },
    '/legal/audit/years/:year': {
      if (entity != null)
        '': (auth, filters) => AuditYearScreen(
          books: AuditBooks(auth: auth, filters: filters, entityId: whose, companyId: company),
          year: '2026',
        ),
    },
    '/legal/rules/packs/:pack/write': {
      '': (auth, filters) => WriteRuleScreen(
        desk: Desk.ofEvery(auth: auth, filters: filters),
        pack: record,
        into: record,
      ),
    },
    '/legal/industries': {
      '': LegalModule.industries.screen,
      'an activity': (auth, filters) =>
          ActivityScreen(auth: auth, filters: filters, entity: whose, code: 'cosmetics', label: ''),
    },
    '/legal/cross-border/by-country/records': {
      if (entity != null)
        '': (auth, filters) => DealingRecordsScreen(
          auth: auth,
          entity: whose,
          about: const {'from': '2026-01-01', 'to': '2026-12-31'},
          title: '',
          of: const ['sales'],
        ),
    },
    '/legal/simulator/compare/:scenarios': {
      '': (auth, filters) =>
          ScenarioCompareScreen(auth: auth, filters: filters, ids: [record, record + 1]),
    },
    '/legal/guardrails/policies/:policy/write': {
      for (final (name, id) in [('new', null), ('', record)])
        name: (auth, filters) => GuardrailPolicyForm(
          desk: GuardrailDesk(auth: auth, filters: filters),
          id: id,
        ),
    },
  };
  if (behind.keys.toSet().difference({...asksFor.keys}) case final unlisted
      when unlisted.isNotEmpty) {
    throw StateError('$unlisted: opened here, and not in the document');
  }

  // What stands in an address for a part that is no number of a record. An empty word leaves it out.
  final words = {
    ':entity': ['$whose'],
    ':register': [for (final one in TaxRegister.values) one.name],
    ':module': ['licences_permits'],
    ':check': ['unusual_amounts'],
    ':day?': ['', '2026-03-31'],
    ':holds?': ['', 'facts', 'evidence', 'duties'],
    ':step?': ['', 'ownership'],
  };

  /// The addresses one line of the document stands for.
  List<String> written(String at) => at.split('/').skip(1).fold([''], (all, part) {
    final of = part.startsWith(':') ? words[part] ?? ['$record'] : [part];

    return [
      for (final before in all)
        for (final word in of) word.isEmpty ? before : '$before/$word',
    ];
  });

  Widget page(String address, AuthController auth, FiltersController filters) =>
      address.startsWith('/legal/portal')
      ? PortalScreen.pageAt(address, auth: auth, filters: filters)
      : legalRecord(Uri.parse('$address?entity=$whose'), auth, filters) ??
            LegalModule.values
                .where((one) => one.address == address)
                .firstOrNull
                ?.screen(auth, filters) ??
            (throw StateError('$address: in the document, and nothing here opens it'));

  return [
    for (final at in asksFor.keys)
      if (behind[at] case final known?)
        for (final MapEntry(key: which, value: open) in known.entries)
          (
            at: at,
            name: '$at $which'.trim(),
            address: written(at).first,
            isLinked: false,
            open: open,
          )
      else
        for (final address in written(at))
          (
            at: at,
            name: address,
            address: address,
            isLinked: true,
            open: (auth, filters) => page(address, auth, filters),
          ),
  ];
}
