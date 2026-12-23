/// The page of one record, by the address the web gives it, for an alert or a search hit that
/// names one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/tax_repository.dart' show TaxRegister;
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart' show idOf;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'adviser_screen.dart';
import 'advisers_screen.dart';
import 'agreement_screen.dart';
import 'agreements_screen.dart';
import 'approvals_screen.dart';
import 'audit_check_screen.dart';
import 'audit_comparison_screen.dart';
import 'audit_finding_screen.dart';
import 'audit_pieces.dart';
import 'case_screen.dart';
import 'change_screen.dart';
import 'closing_people_screen.dart';
import 'closing_period_screen.dart';
import 'company_day_screen.dart';
import 'company_life_screen.dart';
import 'company_pieces.dart';
import 'compliance_links.dart';
import 'contract_text_screen.dart';
import 'contract_texts_screen.dart';
import 'crossing_screen.dart';
import 'custom_report_screen.dart';
import 'data_room_screen.dart';
import 'data_rooms_screen.dart';
import 'dealings_screen.dart';
import 'decision_screen.dart';
import 'document_screen.dart';
import 'duty_screen.dart';
import 'engagement_screen.dart';
import 'entities_compared_screen.dart';
import 'entity_access_screen.dart';
import 'entity_file_screen.dart';
import 'everybodys_work_screen.dart';
import 'executive_review_screen.dart';
import 'executive_reviews_screen.dart';
import 'expansion_study_screen.dart';
import 'filing_adjustments_screen.dart';
import 'filing_reports_screen.dart';
import 'filing_screen.dart';
import 'guardrail_decision_screen.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_screen.dart';
import 'inbox_screen.dart';
import 'industry_coverage_screen.dart';
import 'jurisdiction_screen.dart';
import 'legal_history_screen.dart';
import 'legal_modules.dart';
import 'letter_screen.dart';
import 'monitoring_screen.dart';
import 'of_entity.dart';
import 'officer_run_screen.dart';
import 'officer_screen.dart';
import 'onboarding_steps_screen.dart';
import 'outside_screen.dart';
import 'pack_screen.dart';
import 'paper_pieces.dart';
import 'presence_screen.dart';
import 'pricing_file_screen.dart';
import 'pricing_files_screen.dart';
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_makers_screen.dart';
import 'product_markets_screen.dart';
import 'redacted_copy_screen.dart';
import 'related_parties_screen.dart';
import 'related_party_screen.dart';
import 'risk_screen.dart';
import 'risks_screen.dart';
import 'rule_version_screen.dart';
import 'scenario_screen.dart';
import 'source_screen.dart';
import 'status_screen.dart';
import 'supply_kinds_screen.dart';
import 'tax_alternatives_screen.dart';
import 'tax_matters_screen.dart';
import 'tax_reconciliation_screen.dart';
import 'tax_register_screen.dart';
import 'tax_standing_screen.dart';
import 'tax_withholding_screen.dart';
import 'tax_working_screen.dart';
import 'tax_workings_screen.dart';
import 'treaties_screen.dart';
import 'treaty_screen.dart';
import 'what_applies_screen.dart';
import 'workspace_screen.dart';

final _numbered = RegExp(r'^(/legal/.+)/(\d+)$');
final _access = RegExp(r'^/legal/entities/(\d+)/access$');
final _life = RegExp(r'^/legal/entities/(\d+)/lifecycle$');
final _onADay = RegExp(r'^/legal/entities/(\d+)/on(?:/(\d{4}-\d{2}-\d{2}))?$');
final _fromFile = RegExp(r'^/legal/entities/(\d+)/from-file(?:/(\w+))?$');
final _entering = RegExp(r'^/legal/onboarding/(\d+)(?:/(\w+))?$');
final _engagement = RegExp(r'^/legal/advisors/(\d+)/engagements/(\d+)$');
final _redacting = RegExp(r'^/legal/documents/(\d+)/redacted-copy$');
final _check = RegExp(r'^/legal/audit/checks/(\w+)$');

/// How a figure was worked out states the rule's side of it and the books', so it takes both.
bool _readsWorkings(AuthController auth) => const [
  'legal.view_financial_exposure',
  'finance.view_tax',
].every((permission) => auth.user?.canSomewhere(permission) ?? false);

/// A page of the tax centre behind one of its leading pages. Null where this reader may see no
/// figures worked out from rules and the page holds nothing else. Whoever may not open the leading
/// page is not sent to one behind it either: the link asks that first.
Widget? _ofTax(Uri address, AuthController auth, FiltersController filters) {
  final register = TaxRegister.values
      .where((one) => address.path == '/legal/tax-ledger/${one.name}')
      .firstOrNull;

  return switch (address.path) {
    '/legal/tax-position/reconciliation' => TaxReconciliationScreen(auth: auth, filters: filters),
    '/legal/other-taxes/withholding' => TaxWithholdingScreen(auth: auth, filters: filters),
    '/legal/tax-registrations/standing' => TaxStandingScreen(auth: auth, filters: filters),
    '/legal/tax-registrations/matters' => TaxMattersScreen(auth: auth, filters: filters),
    '/legal/tax-position/workings' when _readsWorkings(auth) => TaxWorkingsScreen(
      auth: auth,
      filters: filters,
    ),
    _ when !(auth.user?.canSomewhere('legal.view_financial_exposure') ?? false) => null,
    '/legal/tax-position/alternatives' => TaxAlternativesScreen(auth: auth, filters: filters),
    _ when register != null => TaxRegisterScreen(auth: auth, filters: filters, register: register),
    _ => null,
  };
}

/// A page behind the first one of a part, where the web has a tab for it.
Widget? _behind(String path, AuthController auth, FiltersController filters) => switch (path) {
  '/legal/documents/contracts' => ContractTextsScreen(auth: auth, filters: filters),
  '/legal/filings/reports' => FilingReportsScreen(auth: auth, filters: filters),
  '/legal/filings/adjustments' => FilingAdjustmentsScreen(auth: auth, filters: filters),
  '/legal/industries/coverage' => IndustryCoverageScreen(auth: auth, filters: filters),
  '/legal/products/recalls' => ProductRecallsScreen(auth: auth, filters: filters),
  '/legal/products/reports' => ProductReportsScreen(auth: auth, filters: filters),
  '/legal/products/parties' => ProductMakersScreen(auth: auth, filters: filters),
  '/legal/cross-border/classifications' => SupplyKindsScreen(auth: auth, filters: filters),
  '/legal/cross-border/by-country' => DealingsScreen(auth: auth, filters: filters),
  '/legal/cross-border/presence' => PresenceScreen(auth: auth, filters: filters),
  '/legal/cross-border/related-parties' => RelatedPartiesScreen(auth: auth, filters: filters),
  '/legal/cross-border/agreements' => AgreementsScreen(auth: auth, filters: filters),
  '/legal/cross-border/transfer-pricing' => PricingFilesScreen(auth: auth, filters: filters),
  '/legal/cross-border/treaties' => TreatiesScreen(auth: auth, filters: filters),
  '/legal/cross-border/entities' => EntitiesComparedScreen(auth: auth, filters: filters),
  // The engagements stand above the advisers here, on one page.
  '/legal/advisors/engagements' => AdvisersScreen(auth: auth, filters: filters),
  _ => null,
};

/// Null where no page of this phone is about a record at that address, or where it does not say
/// whose record it is and the page has to know.
Widget? legalRecord(Uri address, AuthController auth, FiltersController filters) {
  int? asked(String name) => int.tryParse(address.queryParameters[name] ?? '');
  final entity = asked('entity');

  // A list that opens on the one row the link was about.
  if (asked('task') case final task? when address.path == LegalModule.inbox.address) {
    return InboxScreen(auth: auth, filters: filters, task: task);
  }
  if (address.path == '${LegalModule.inbox.address}/everybody') {
    return EverybodysWorkScreen(
      auth: auth,
      filters: filters,
      only: {
        for (final name in const ['person', 'work', 'due', 'state'])
          name: ?address.queryParameters[name],
      },
    );
  }
  if (asked('treaty') case final treaty? when address.path == '/legal/cross-border/treaties') {
    return TreatyScreen(auth: auth, filters: filters, id: treaty);
  }
  if (asked('request') case final request? when address.path == LegalModule.approvals.address) {
    return ApprovalsScreen(auth: auth, filters: filters, request: request);
  }

  // A list that opens on the part of it a figure counted.
  Map<String, String> only(List<String> names) => {
    for (final name in names) name: ?address.queryParameters[name],
  };
  if (only(const ['status', 'topic', 'due']) case final part
      when part.isNotEmpty && address.path == LegalModule.status.address) {
    return StatusScreen(auth: auth, filters: filters, only: part);
  }
  if (only(const ['severity', 'likelihood', 'determination']) case final part
      when part.isNotEmpty && address.path == LegalModule.risks.address) {
    return RisksScreen(auth: auth, filters: filters, only: part);
  }

  if (asked('document') case final paper? when address.path == LegalModule.dataRoom.address) {
    return DataRoomsScreen(auth: auth, filters: filters, document: paper);
  }

  if (address.path == '${LegalModule.closing.address}/people') {
    return ClosingPeopleScreen(auth: auth, filters: filters);
  }

  if (address.path == '${LegalModule.discovery.address}/duties') {
    return WhatAppliesScreen(auth: auth, filters: filters, only: only(const ['answer', 'topic']));
  }

  if (asked('suggestion') case final put? when address.path == LegalModule.officer.address) {
    return OfficerScreen(auth: auth, filters: filters, suggestion: put);
  }
  if (address.path == '${LegalModule.approvals.address}/outside') {
    return OutsideScreen(
      auth: auth,
      filters: filters,
      attempt: asked('attempt'),
      outcome: asked('outcome'),
    );
  }

  final workspace = LegalModule.workspace.address;
  if (asked('conversation') case final conversation? when address.path == workspace) {
    return WorkspaceScreen(auth: auth, filters: filters, conversation: conversation);
  }
  if (address.path == '$workspace/reviews') {
    return ExecutiveReviewsScreen(auth: auth, filters: filters);
  }
  if (address.path == '$workspace/history') {
    return LegalHistoryScreen(auth: auth, filters: filters);
  }

  // What was looked at belongs to one entity, so without its number there is only the list.
  final subject = address.queryParameters['subject'] ?? '';
  if (address.path == LegalModule.monitoring.address && subject.isNotEmpty) {
    return entity == null
        ? null
        : SubjectScreen(
            desk: Desk(auth: auth, filters: filters, entity: {'id': entity}),
            subject: subject,
          );
  }

  if (_access.firstMatch(address.path)?[1] case final whose?) {
    return EntityAccessScreen(auth: auth, id: int.parse(whose));
  }

  // Drawn with the entity's name, so with its row and not only its number.
  Widget inItsRow(int entity, LegalModule module, Widget Function(Json row) page) => Builder(
    builder: (context) => OfEntity(
      auth: auth,
      filters: filters,
      entityId: entity,
      title: Strings.of(context)('legal.modules.${module.name}'),
      page: page,
    ),
  );
  CompanyDesk company(Json row) => CompanyDesk(
    auth: auth,
    filters: filters,
    company: row,
    companies: rowsOf(filters.legal.directoryFor(filters.companyIds)?['data']),
  );

  if (_life.firstMatch(address.path)?[1] case final whose?) {
    return inItsRow(
      int.parse(whose),
      LegalModule.entities,
      (row) => CompanyLifeScreen(desk: company(row)),
    );
  }

  // The day is in the address, so that a link carries it.
  if (_onADay.firstMatch(address.path) case final match?) {
    return inItsRow(
      int.parse(match[1]!),
      LegalModule.entities,
      (row) => CompanyDayScreen(desk: company(row), day: match[2]),
    );
  }

  if (_fromFile.firstMatch(address.path) case final match?) {
    return inItsRow(
      int.parse(match[1]!),
      LegalModule.entities,
      (row) => EntityFileScreen(
        desk: Desk(auth: auth, filters: filters, entity: row),
        holds: match[2],
      ),
    );
  }

  if (_entering.firstMatch(address.path) case final match?) {
    return OnboardingStepsScreen.of(auth, filters, int.parse(match[1]!), step: match[2]);
  }

  if (_redacting.firstMatch(address.path)?[1] case final paper? when entity != null) {
    return inItsRow(
      entity,
      LegalModule.documents,
      (row) => RedactedCopyScreen(
        desk: Desk(auth: auth, filters: filters, entity: row),
        id: int.parse(paper),
      ),
    );
  }

  // Two numbers: whose engagement it is, and which.
  if (_engagement.firstMatch(address.path) case final match?) {
    return inItsRow(
      int.parse(match[1]!),
      LegalModule.advisors,
      (row) => EngagementScreen(
        desk: Desk(auth: auth, filters: filters, entity: row),
        id: int.parse(match[2]!),
      ),
    );
  }

  if (_ofTax(address, auth, filters) ?? _behind(address.path, auth, filters) case final page?) {
    return page;
  }

  // A check is asked of one company's books, and those name the entity where the address does not.
  final books = asked('company');
  if (_check.firstMatch(address.path)?[1] case final check? when entity != null || books != null) {
    return Builder(
      builder: (context) => OfEntity(
        auth: auth,
        filters: filters,
        entityId: entity,
        booksOf: books,
        title: Strings.of(context)('legal.modules.${LegalModule.audit.name}'),
        page: (row) => AuditCheckScreen(
          books: AuditBooks(
            auth: auth,
            filters: filters,
            entityId: idOf(row['id']),
            companyId: books,
          ),
          check: check,
          year: address.queryParameters['year'],
        ),
      ),
    );
  }

  final match = _numbered.firstMatch(address.path);
  if (match == null) return complianceAt(address, auth: auth, filters: filters);
  final id = int.parse(match[2]!);

  Widget? inTheName(LegalModule module, Widget Function(Desk desk) page) => entity == null
      ? null
      : inItsRow(entity, module, (row) => page(Desk(auth: auth, filters: filters, entity: row)));
  Widget? withItsNumber(Widget Function(int entity) page) => entity == null ? null : page(entity);
  final desk = Desk(auth: auth, filters: filters, entity: {'id': ?entity});
  final guards = GuardrailDesk(auth: auth, filters: filters);

  return switch (match[1]) {
    '/legal/status' => DutyScreen(desk: desk, id: id),
    '/legal/jurisdictions' => JurisdictionScreen(auth: auth, filters: filters, id: id),
    '/legal/rules/packs' => PackScreen(
      desk: desk,
      id: id,
      version: asked('version'),
      rule: asked('rule'),
    ),
    '/legal/rules/versions' => RuleVersionScreen(desk: desk, id: id),
    '/legal/sources' => SourceScreen(desk: desk, id: id),
    '/legal/sources/changes' => ChangeScreen(desk: desk, id: id),
    '/legal/closing' => ClosingPeriodScreen(
      desk: desk,
      id: id,
      view: address.queryParameters['view'],
    ),
    '/legal/filings' => FilingScreen(desk: desk, id: id, view: address.queryParameters['view']),
    '/legal/filings/reports' => CustomReportScreen(desk: desk, id: id),
    '/legal/tax-position/workings' when _readsWorkings(auth) => TaxWorkingScreen(
      auth: auth,
      filters: filters,
      id: id,
    ),
    '/legal/audit/findings' => withItsNumber(
      (entity) => AuditFindingScreen(
        books: AuditBooks(auth: auth, filters: filters, entityId: entity),
        id: id,
      ),
    ),
    '/legal/audit/periods' => withItsNumber(
      (entity) => AuditComparisonScreen(
        books: AuditBooks(auth: auth, filters: filters, entityId: entity),
        run: id,
      ),
    ),
    '/legal/workspace/reviews' => inTheName(
      LegalModule.workspace,
      (desk) => ExecutiveReviewScreen(desk: desk, id: id),
    ),
    '/legal/officer/runs' => OfficerRunScreen(auth: auth, filters: filters, id: id),
    '/legal/products' => ProductMarketsScreen(auth: auth, filters: filters, id: id),
    '/legal/products/files' => ProductFileScreen(auth: auth, filters: filters, id: id),
    '/legal/products/recalls' => ProductRecallScreen(auth: auth, filters: filters, id: id),
    '/legal/products/reports' => ProductReportScreen(auth: auth, filters: filters, id: id),
    '/legal/cross-border/documents' || '/legal/cross-border/classes' => withItsNumber(
      (entity) =>
          CrossingScreen(auth: auth, entity: entity, about: address.pathSegments[2], id: id),
    ),
    '/legal/cross-border/related-parties' => withItsNumber(
      (entity) => RelatedPartyScreen(
        auth: auth,
        entity: entity,
        period: filters.legal.periodIn(FilingPeriod.around(Formats.toBusiness(DateTime.now()))),
        id: id,
      ),
    ),
    '/legal/cross-border/agreements' => withItsNumber(
      (entity) => AgreementScreen(auth: auth, filters: filters, entity: entity, id: id),
    ),
    '/legal/cross-border/transfer-pricing' => withItsNumber(
      (entity) => PricingFileScreen(auth: auth, filters: filters, entity: entity, id: id),
    ),
    '/legal/cross-border/treaties' => TreatyScreen(auth: auth, filters: filters, id: id),
    '/legal/governance' when entity != null => inItsRow(
      entity,
      LegalModule.governance,
      (row) => DecisionScreen(desk: company(row), id: id),
    ),
    '/legal/risks' => inTheName(LegalModule.risks, (desk) => RiskScreen(desk: desk, id: id)),
    '/legal/cases' => inTheName(LegalModule.cases, (desk) => CaseScreen(desk: desk, id: id)),
    '/legal/documents' => inTheName(
      LegalModule.documents,
      (desk) => DocumentScreen(desk: desk, id: id),
    ),
    '/legal/documents/contracts' => inTheName(
      LegalModule.documents,
      (desk) => ContractTextScreen(desk: desk, id: id),
    ),
    '/legal/correspondence' => inTheName(
      LegalModule.correspondence,
      (desk) => LetterScreen(desk: desk, id: id),
    ),
    '/legal/advisors' => AdviserScreen(auth: auth, filters: filters, id: id),
    '/legal/data-room' => inTheName(
      LegalModule.dataRoom,
      (desk) => DataRoomScreen(desk: desk, id: id),
    ),
    '/legal/expansion' => ExpansionStudyScreen(auth: auth, filters: filters, id: id),
    '/legal/simulator' => ScenarioScreen(auth: auth, filters: filters, id: id),
    '/legal/guardrails/decisions' => GuardrailDecisionScreen(desk: guards, id: id),
    '/legal/guardrails/policies' => GuardrailPolicyScreen(desk: guards, id: id),
    _ => complianceAt(address, auth: auth, filters: filters),
  };
}
