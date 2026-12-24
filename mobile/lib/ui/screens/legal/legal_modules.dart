/// The Legal & Compliance Center's pages and the groups they sit in — V4 §3 and the owner's §35.
///
/// The app's menu holds one entry for all of this; every other page is reached from inside. The
/// groups, their order and the names are the web's (`resources/js/lib/legalModules.js`), and
/// `legal_frame_test.dart` holds the two lists to each other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'advisers_screen.dart';
import 'approvals_screen.dart';
import 'audit_screen.dart';
import 'calendar_screen.dart';
import 'cases_screen.dart';
import 'center_settings_screen.dart';
import 'closing_screen.dart';
import 'compliance_screen.dart';
import 'control_tower_screen.dart';
import 'correspondence_screen.dart';
import 'cross_border_screen.dart';
import 'data_rooms_screen.dart';
import 'discovery_screen.dart';
import 'documents_screen.dart';
import 'entities_screen.dart';
import 'expansion_screen.dart';
import 'filings_screen.dart';
import 'governance_screen.dart';
import 'guardrails_screen.dart';
import 'inbox_screen.dart';
import 'industries_screen.dart';
import 'jurisdictions_screen.dart';
import 'monitoring_screen.dart';
import 'officer_screen.dart';
import 'onboarding_screen.dart';
import 'other_taxes_screen.dart';
import 'products_screen.dart';
import 'risks_screen.dart';
import 'rules_screen.dart';
import 'simulator_screen.dart';
import 'sources_screen.dart';
import 'status_screen.dart';
import 'tax_ledger_screen.dart';
import 'tax_position_screen.dart';
import 'tax_registrations_screen.dart';
import 'tax_settings_screen.dart';
import 'thresholds_screen.dart';
import 'workspace_screen.dart';

/// §3's groups, in the order the center draws them. A group with nothing to open is not drawn.
enum LegalGroup {
  overview,
  companies,
  rules,
  tax,
  audit,
  industry,
  crossBorder,
  risks,
  documents,
  work,
  advisors,
  assistant,
  settings,
}

/// One page of the center. Its name is `legal.modules.<name>`, the same key as on the web.
///
/// `permissions` is all the page behind it needs, so the navigation never offers a page that
/// answers with a refusal.
enum LegalModule {
  overview(LegalGroup.overview, ['legal.view']),
  status(LegalGroup.overview, ['legal.view']),
  discovery(LegalGroup.overview, ['legal.view']),

  entities(LegalGroup.companies, ['legal.view']),
  governance(LegalGroup.companies, ['legal.view']),
  onboarding(LegalGroup.companies, ['legal.view', 'legal.manage_entities']),

  jurisdictions(LegalGroup.rules, ['legal.view']),
  rules(LegalGroup.rules, ['legal.view']),
  sources(LegalGroup.rules, ['legal.view']),

  taxPosition(LegalGroup.tax, ['legal.view', 'tax.view_exposure']),
  otherTaxes(LegalGroup.tax, ['legal.view', 'tax.view_exposure']),
  taxLedger(LegalGroup.tax, ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure']),
  taxRegistrations(LegalGroup.tax, ['legal.view', 'tax.view_registrations']),
  thresholds(LegalGroup.tax, ['legal.view']),
  filings(LegalGroup.tax, ['legal.view']),
  tax(LegalGroup.tax, ['finance.view', 'finance.view_tax', 'tax.view_registrations']),

  audit(LegalGroup.audit, ['legal.view']),
  closing(LegalGroup.audit, ['legal.view']),

  industries(LegalGroup.industry, ['legal.view']),
  products(LegalGroup.industry, ['legal.view']),
  technology(LegalGroup.industry, ['legal.view']),

  crossBorder(LegalGroup.crossBorder, ['legal.view']),
  expansion(LegalGroup.crossBorder, ['legal.view']),
  simulator(LegalGroup.crossBorder, ['legal.view']),

  risks(LegalGroup.risks, ['legal.view']),
  cases(LegalGroup.risks, ['legal.view']),
  controls(LegalGroup.risks, ['legal.view']),

  documents(LegalGroup.documents, ['legal.view']),
  correspondence(LegalGroup.documents, ['legal.view']),

  calendar(LegalGroup.work, ['legal.view']),
  inbox(LegalGroup.work, ['legal.view']),
  approvals(LegalGroup.work, ['legal.view']),
  monitoring(LegalGroup.work, ['legal.view']),

  advisors(LegalGroup.advisors, ['legal.view', 'legal.manage_advisors']),
  dataRoom(LegalGroup.advisors, ['legal.view', 'legal.manage_advisors']),

  workspace(LegalGroup.assistant, ['legal.view']),
  officer(LegalGroup.assistant, ['legal.view']),

  settings(LegalGroup.settings, ['legal.view', 'legal.manage_settings']),
  guardrails(LegalGroup.settings, ['legal.view']);

  const LegalModule(this.group, this.permissions);

  final LegalGroup group;
  final List<String> permissions;

  /// The part of the center an engagement has to open before an adviser from outside may read this
  /// page. Null for one that no engagement opens: the server refuses it to every one of them.
  String? get engagedArea => switch (this) {
    status || calendar => 'obligations',
    filings => 'filings',
    taxPosition || otherTaxes || taxLedger || taxRegistrations || thresholds => 'tax',
    documents || correspondence => 'documents',
    entities || governance => 'corporate',
    risks || cases => 'cases',
    rules || sources => 'rules',
    _ => null,
  };

  /// The name a page about the whole entity is given to an adviser under. It counts and adds up
  /// everything, so being engaged for its part does not open it. Null for a list of records, which
  /// shows the ones that were given.
  String? get givenAs => switch (this) {
    status => 'compliance_standing',
    taxPosition || otherTaxes || taxLedger => 'tax_position',
    taxRegistrations => 'tax_registrations',
    thresholds => 'tax_thresholds',
    entities => 'corporate_file',
    governance => 'governance',
    rules || sources => 'law',
    _ => null,
  };

  /// What a page that is read in another part than its list is given under.
  static const _wholeOf = {'tax': 'tax_position', 'corporate': 'corporate_file', 'rules': 'law'};

  /// Whether it opens to somebody who holds what [can] says. [engagedFor] is what an adviser from
  /// outside is engaged for, [given] the pages about the whole entity that were given to them by
  /// name, and both are null for whoever works here. A page behind it can be read in another [area],
  /// and [oneRecord] of a kind asks for no page: the server says whether that one was given.
  bool opensTo(
    bool Function(String permission) can,
    List<String>? engagedFor, {
    List<String>? given,
    String? area,
    bool oneRecord = false,
  }) {
    if (!permissions.every(can)) return false;
    if (engagedFor == null) return true;
    final name = area == null || area == engagedArea ? givenAs : _wholeOf[area];

    return engagedFor.contains(area ?? engagedArea) &&
        (oneRecord || name == null || (given ?? const []).contains(name));
  }

  /// The page's address on the web, which is its name with hyphens. `legal_frame_test.dart` holds
  /// it to the web's own list.
  String get address => this == overview
      ? '/legal'
      : '/legal/${name.replaceAllMapped(RegExp('[A-Z]'), (capital) => '-${capital[0]!.toLowerCase()}')}';

  /// The page an address belongs to: its own, or the list the record it names is on.
  static LegalModule? at(String address) => values
      .where(
        (module) =>
            address == module.address ||
            (module != overview && address.startsWith('${module.address}/')),
      )
      .lastOrNull;

  Widget screen(AuthController auth, FiltersController filters) => switch (this) {
    overview => ControlTowerScreen(auth: auth, filters: filters),
    status => StatusScreen(auth: auth, filters: filters),
    discovery => DiscoveryScreen(auth: auth, filters: filters),
    entities => EntitiesScreen(auth: auth, filters: filters),
    governance => GovernanceScreen(auth: auth, filters: filters),
    onboarding => OnboardingScreen(auth: auth, filters: filters),
    jurisdictions => JurisdictionsScreen(auth: auth, filters: filters),
    rules => RulesScreen(auth: auth, filters: filters),
    sources => SourcesScreen(auth: auth, filters: filters),
    taxPosition => TaxPositionScreen(auth: auth, filters: filters),
    otherTaxes => OtherTaxesScreen(auth: auth, filters: filters),
    taxLedger => TaxLedgerScreen(auth: auth, filters: filters),
    taxRegistrations => TaxRegistrationsScreen(auth: auth, filters: filters),
    thresholds => ThresholdsScreen(auth: auth, filters: filters),
    filings => FilingsScreen(auth: auth, filters: filters),
    tax => TaxSettingsScreen(auth: auth, filters: filters),
    audit => AuditScreen(auth: auth, filters: filters),
    closing => ClosingScreen(auth: auth, filters: filters),
    industries => IndustriesScreen(auth: auth, filters: filters),
    products => ProductsScreen(auth: auth, filters: filters),
    risks => RisksScreen(auth: auth, filters: filters),
    cases => CasesScreen(auth: auth, filters: filters),
    documents => DocumentsScreen(auth: auth, filters: filters),
    // One page over two lists of areas; the server says which areas those are.
    technology || controls => ComplianceScreen(workspace: this, auth: auth, filters: filters),
    crossBorder => CrossBorderScreen(auth: auth, filters: filters),
    expansion => ExpansionScreen(auth: auth, filters: filters),
    simulator => SimulatorScreen(auth: auth, filters: filters),
    correspondence => CorrespondenceScreen(auth: auth, filters: filters),
    calendar => CalendarScreen(auth: auth, filters: filters),
    inbox => InboxScreen(auth: auth, filters: filters),
    approvals => ApprovalsScreen(auth: auth, filters: filters),
    monitoring => MonitoringScreen(auth: auth, filters: filters),
    advisors => AdvisersScreen(auth: auth, filters: filters),
    dataRoom => DataRoomsScreen(auth: auth, filters: filters),
    workspace => WorkspaceScreen(auth: auth, filters: filters),
    officer => OfficerScreen(auth: auth, filters: filters),
    settings => CenterSettingsScreen(auth: auth, filters: filters),
    guardrails => GuardrailsScreen(auth: auth, filters: filters),
  };
}

/// The pages of the center that stay on the web, each with its reason.
const legalWebOnly = <String, String>{
  'invitation':
      'An adviser opens it once, from a link somebody passed on to them, to choose the password of '
      'an account they have not signed in to yet. A link that opens in any browser asks nobody to '
      'install an app before they have an account.',
  'room':
      'It is read by somebody who has a link and no account here, and never will have: a bank, a '
      'buyer, another firm. This app begins with signing in. Whoever runs the rooms makes them, '
      'follows them and ends them on this app.',
};

/// What this reader can open, group by group, without the pages that are turned [off] for every
/// company they can open. [engagedFor] and [given] are as in [LegalModule.opensTo].
Map<LegalGroup, List<LegalModule>> legalNavigation(
  bool Function(String permission) can, {
  List<String> off = const [],
  List<String>? engagedFor,
  List<String>? given,
}) {
  final groups = <LegalGroup, List<LegalModule>>{};

  for (final group in LegalGroup.values) {
    final pages = [
      for (final module in LegalModule.values)
        if (module.group == group &&
            !off.contains(module.name) &&
            module.opensTo(can, engagedFor, given: given))
          module,
    ];
    if (pages.isNotEmpty) groups[group] = pages;
  }

  return groups;
}

/// The page the one entry of the main menu leads to: the overview, or for somebody who may not open
/// that the first page of the center they may, as the tax settings are for whoever keeps those and
/// nothing else of it. Null for whoever may open none.
LegalModule? wayIntoTheCenter(
  bool Function(String permission) can, {
  List<String> off = const [],
}) => legalNavigation(can, off: off).values.firstOrNull?.firstOrNull;
