/// Which pages a reader has, as the server said with `/auth/me`.
///
/// The server names every page that is theirs by an id both clients know it by, and leaves the others
/// out. No screen asks for a permission in order to offer a page: it asks [SessionUser.opens]. Nothing
/// here protects anything, and the server asks for each permission again when it is asked.
///
/// This app keeps what the server does not know: which screen a page is, and in [pageAddresses] where
/// a link the server wrote leads. `reader_pages_test.dart` holds the addresses to the server's table.
library;

import 'json.dart';
import 'enterprise_pages.dart';
import 'strategy_pages.dart';
import 'workforce_pages.dart';

/// One page of a reader.
class OpenPage {
  const OpenPage({
    this.state = open,
    this.companies,
    this.entities,
    this.resting = false,
    this.parts = const [],
  });

  factory OpenPage.from(Map<String, dynamic> said) => OpenPage(
    state: '${said['state'] ?? open}',
    companies: _numbers(said['companies']),
    entities: _numbers(said['entities']),
    resting: said['resting'] == true,
    parts: [for (final part in listOf(said['parts'])) ClosedPart.from(mapOf(part))],
  );

  static const open = 'open';
  static const off = 'off';

  final String state;

  /// The companies its permission is held for. Null for every one of the reader's.
  final Set<int>? companies;

  /// The legal entities whose engagement opens it to an adviser from outside.
  final Set<int>? entities;

  /// It is turned off, and what is recorded there is read all the same.
  final bool resting;

  /// The sections of it that ask for more than the page, and are closed.
  final List<ClosedPart> parts;

  /// The owner turned that part of the center off for every company of this reader.
  bool get isOff => state == off;
}

/// A section of a page that stays closed to a reader who has the page.
class ClosedPart {
  const ClosedPart(this.part, {this.name = const {}, this.needs = const [], this.openFor});

  factory ClosedPart.from(Map<String, dynamic> said) => ClosedPart(
    '${said['part']}',
    name: mapOf(said['name']),
    needs: [for (final one in listOf(said['needs'])) mapOf(mapOf(one)['name'])],
    openFor: _numbers(said['companies']),
  );

  final String part;

  /// What it is called, in both languages. Empty where the server said nothing of it.
  final Map<String, dynamic> name;

  /// The permissions that are missing, each by its name in both languages.
  final List<Map<String, dynamic>> needs;

  /// The companies it is open for.
  final Set<int>? openFor;
}

Set<int>? _numbers(Object? said) => said is List ? {for (final id in said) idOf(id)} : null;

/// Where each page stands on the web, which is what a link names. `:id` is any one record.
const pageAddresses = <String, String>{
  ...strategyAddresses,
  ...workforceAddresses,
  ...enterpriseAddresses,
  'dashboard': '/',
  'statistics': '/statistics',
  'explorer': '/explorer',
  'outlook': '/outlook',
  'insights': '/insights',
  'decisions': '/insights/decisions',
  'abc': '/abc',
  'sales': '/sales',
  'subscriptions': '/subscriptions',
  'account-kinds': '/finance/account-kinds',
  'finance': '/finance',
  'cash-flow': '/cash-flow',
  'budgets': '/budgets',
  'what-if': '/what-if',
  'inventory': '/inventory',
  'reorder': '/reorder',
  'orders': '/orders',
  'order': '/orders/:id',
  'customers': '/customers',
  'customer': '/customers/:id',
  'purchase-orders': '/purchase-orders',
  'purchase-order': '/purchase-orders/:id',
  'suppliers': '/suppliers',
  'supplier': '/suppliers/:id',
  'invoices': '/invoices',
  'invoice': '/invoices/:id',
  'payments': '/payments',
  'payment': '/payments/:id',
  'deliveries': '/deliveries',
  'delivery': '/deliveries/:id',
  'products': '/products',
  'product': '/products/:id',
  'stock': '/stock',
  'reports': '/reports',
  'targets': '/targets',
  'exports': '/exports',
  'assistant': '/assistant',
  'notifications': '/notifications',
  'definitions': '/definitions',
  'settings': '/settings',
  'dashboards': '/dashboards',
  'consolidation': '/finance/consolidation',
  'consolidation.group': '/finance/consolidation/:group',
  'consolidation.reports': '/finance/consolidation/:group/reports',
  'consolidation.report': '/finance/consolidation/:group/reports/:report',
  'consolidation.line': '/finance/consolidation/:group/reports/:report/lines/:line',
  'consolidation.part': '/finance/consolidation/:group/reports/:report/parts/:part',
  'consolidation.matches': '/finance/consolidation/:group/matches',
  'consolidation.entries': '/finance/consolidation/:group/entries',
  'consolidation.entry': '/finance/consolidation/:group/entries/:paper',
  'consolidation.structures': '/finance/consolidation/:group/structures',
  'consolidation.structure': '/finance/consolidation/:group/structures/:paper',
  'consolidation.policies': '/finance/consolidation/:group/policies',
  'consolidation.policy': '/finance/consolidation/:group/policies/:paper',
  'consolidation.charts': '/finance/consolidation/:group/charts',
  'consolidation.chart': '/finance/consolidation/:group/charts/:paper',
  'legal.overview': '/legal',
  'legal.status': '/legal/status',
  'legal.duty': '/legal/status/:duty',
  'legal.discovery': '/legal/discovery',
  'legal.discovery.duties': '/legal/discovery/duties',
  'legal.calendar': '/legal/calendar',
  'legal.inbox': '/legal/inbox',
  'legal.inbox.everybody': '/legal/inbox/everybody',
  'legal.monitoring': '/legal/monitoring',
  'legal.settings': '/legal/settings',
  'legal.jurisdictions': '/legal/jurisdictions',
  'legal.jurisdiction': '/legal/jurisdictions/:place',
  'legal.rules': '/legal/rules',
  'legal.pack': '/legal/rules/packs/:pack',
  'legal.rule.write': '/legal/rules/packs/:pack/write',
  'legal.rule': '/legal/rules/versions/:version',
  'legal.sources': '/legal/sources',
  'legal.source': '/legal/sources/:source',
  'legal.change': '/legal/sources/changes/:change',
  'legal.tax': '/legal/tax',
  'legal.taxPosition': '/legal/tax-position',
  'legal.otherTaxes': '/legal/other-taxes',
  'legal.taxLedger': '/legal/tax-ledger',
  'legal.taxReconciliation': '/legal/tax-position/reconciliation',
  'legal.taxWorkings': '/legal/tax-position/workings',
  'legal.taxWorking': '/legal/tax-position/workings/:working',
  'legal.taxAlternatives': '/legal/tax-position/alternatives',
  'legal.withholding': '/legal/other-taxes/withholding',
  'legal.taxRegistrations': '/legal/tax-registrations',
  'legal.taxStanding': '/legal/tax-registrations/standing',
  'legal.taxMatters': '/legal/tax-registrations/matters',
  'legal.taxLedger.register': '/legal/tax-ledger/:register',
  'legal.entities': '/legal/entities',
  'legal.entity': '/legal/entities/:entity/:part?',
  'legal.onboarding': '/legal/onboarding',
  'legal.onboarding.steps': '/legal/onboarding/:entity/:step?',
  'legal.entity-file': '/legal/entities/:entity/from-file/:holds?',
  'legal.entity-day': '/legal/entities/:entity/on/:day?',
  'legal.entity-access': '/legal/entities/:entity/access',
  'legal.risks': '/legal/risks',
  'legal.risk': '/legal/risks/:risk',
  'legal.cases': '/legal/cases',
  'legal.case': '/legal/cases/:case',
  'legal.expansion': '/legal/expansion',
  'legal.expansionStudy': '/legal/expansion/:study',
  'legal.simulator': '/legal/simulator',
  'legal.scenarioCompare': '/legal/simulator/compare/:scenarios',
  'legal.scenario': '/legal/simulator/:scenario',
  'legal.approvals': '/legal/approvals',
  'legal.outside': '/legal/approvals/outside',
  'legal.workspace': '/legal/workspace',
  'legal.reviews': '/legal/workspace/reviews',
  'legal.review': '/legal/workspace/reviews/:review',
  'legal.legalHistory': '/legal/workspace/history',
  'legal.officer': '/legal/officer',
  'legal.officerRun': '/legal/officer/runs/:run',
  'legal.thresholds': '/legal/thresholds',
  'legal.governance': '/legal/governance',
  'legal.decision': '/legal/governance/:act',
  'legal.guardrails': '/legal/guardrails',
  'legal.guardrail-decision': '/legal/guardrails/decisions/:decision',
  'legal.guardrail-policy': '/legal/guardrails/policies/:policy',
  'legal.guardrail-policy-write': '/legal/guardrails/policies/:policy/write',
  'legal.documents': '/legal/documents',
  'legal.document': '/legal/documents/:document',
  'legal.correspondence': '/legal/correspondence',
  'legal.letter': '/legal/correspondence/:letter',
  'legal.contractTexts': '/legal/documents/contracts',
  'legal.contractText': '/legal/documents/contracts/:text',
  'legal.redacted-copy': '/legal/documents/:document/redacted-copy',
  'legal.audit': '/legal/audit',
  'legal.audit.check': '/legal/audit/checks/:check',
  'legal.audit.finding': '/legal/audit/findings/:finding',
  'legal.audit.year': '/legal/audit/years/:year',
  'legal.audit.comparison': '/legal/audit/periods/:run',
  'legal.controls': '/legal/controls',
  'legal.technology': '/legal/technology',
  'legal.controls.module': '/legal/controls/:module',
  'legal.controls.record': '/legal/controls/:module/records/:record',
  'legal.controls.requirement': '/legal/controls/:module/requirements/:requirement',
  'legal.technology.module': '/legal/technology/:module',
  'legal.technology.record': '/legal/technology/:module/records/:record',
  'legal.technology.requirement': '/legal/technology/:module/requirements/:requirement',
  'legal.products': '/legal/products',
  'legal.product': '/legal/products/:id',
  'legal.product-file': '/legal/products/files/:file',
  'legal.product-recalls': '/legal/products/recalls',
  'legal.product-recall': '/legal/products/recalls/:recall',
  'legal.product-reports': '/legal/products/reports',
  'legal.product-report': '/legal/products/reports/:report',
  'legal.product-parties': '/legal/products/parties',
  'legal.industries': '/legal/industries',
  'legal.industry-coverage': '/legal/industries/coverage',
  'legal.cross-border': '/legal/cross-border',
  'legal.crossing-document': '/legal/cross-border/documents/:id',
  'legal.crossing-class': '/legal/cross-border/classes/:id',
  'legal.supply-kinds': '/legal/cross-border/classifications',
  'legal.by-country': '/legal/cross-border/by-country',
  'legal.by-country-records': '/legal/cross-border/by-country/records',
  'legal.presence': '/legal/cross-border/presence',
  'legal.related-parties': '/legal/cross-border/related-parties',
  'legal.related-party': '/legal/cross-border/related-parties/:id',
  'legal.agreements': '/legal/cross-border/agreements',
  'legal.agreement': '/legal/cross-border/agreements/:id',
  'legal.transfer-pricing': '/legal/cross-border/transfer-pricing',
  'legal.pricing-file': '/legal/cross-border/transfer-pricing/:id',
  'legal.entities-compared': '/legal/cross-border/entities',
  'legal.treaties': '/legal/cross-border/treaties',
  'legal.advisors': '/legal/advisors',
  'legal.advisor': '/legal/advisors/:advisor',
  'legal.engagements': '/legal/advisors/engagements',
  'legal.engagement': '/legal/advisors/:entity/engagements/:engagement',
  'legal.data-rooms': '/legal/data-room',
  'legal.data-room': '/legal/data-room/:room',
  'legal.portal': '/legal/portal',
  'legal.portal.reviews': '/legal/portal/reviews',
  'legal.portal.review': '/legal/portal/reviews/:review',
  'legal.portal.requests': '/legal/portal/requests',
  'legal.portal.notes': '/legal/portal/notes',
  'legal.portal.papers': '/legal/portal/papers',
  'legal.portal.room': '/legal/portal/rooms/:room',
  'legal.portal.reports': '/legal/portal/reports',
  'legal.portal.log': '/legal/portal/log',
  'legal.closing': '/legal/closing',
  'legal.closing.people': '/legal/closing/people',
  'legal.closing.period': '/legal/closing/:period',
  'legal.filings': '/legal/filings',
  'legal.filing.reports': '/legal/filings/reports',
  'legal.filing.report': '/legal/filings/reports/:report',
  'legal.filing.adjustments': '/legal/filings/adjustments',
  'legal.filing.forms': '/legal/filings/forms',
  'legal.filing.form': '/legal/filings/forms/:form',
  'legal.filing.layout': '/legal/filings/layouts/:layout',
  'legal.filing.taxonomies': '/legal/filings/taxonomies',
  'legal.filing.taxonomy': '/legal/filings/taxonomies/:taxonomy',
  'legal.filing.connections': '/legal/filings/connections',
  'legal.filing': '/legal/filings/:filing',
  'admin.users': '/admin/users',
  'admin.permissions': '/admin/permissions',
  'admin.recoveries': '/admin/recoveries',
  'admin.recovery': '/admin/recoveries/:recovery',
  'admin.files': '/admin/files',
  'admin.roles': '/admin/roles',
  'admin.companies': '/admin/companies',
  'admin.odoo': '/admin/odoo',
  'admin.sync': '/admin/sync',
  'admin.brands': '/admin/brands',
  'admin.thresholds': '/admin/thresholds',
  'admin.ai': '/admin/ai',
  'admin.benchmarks': '/admin/benchmarks',
  'admin.dataQuality': '/admin/data-quality',
  'admin.reconciliation': '/admin/reconciliation',
  'admin.accounts': '/admin/accounts',
  'admin.audit': '/admin/audit',
  'admin.errors': '/admin/errors',
  'admin.integrations': '/admin/integrations',
};

final _patterns = {
  for (final MapEntry(key: id, value: address) in pageAddresses.entries)
    id: RegExp(
      '^${address.replaceAll(RegExp(r'/:\w+\?'), r'(?:/[^/]+)?').replaceAll(RegExp(r':\w+'), r'[^/]+')}\$',
    ),
};

final _written = {
  for (final MapEntry(key: id, value: address) in pageAddresses.entries)
    id: address.replaceAll(RegExp(r':\w+\??'), '').length,
};

/// The page an address leads to, whatever it asks for behind a question mark. Null for one that is no
/// page. A page of its own comes before the record it reads like: `/legal/filings/forms` is no filing.
String? pageAt(String? address) {
  final path = Uri.tryParse(address ?? '')?.path ?? '';
  final plain = path.length > 1 && path.endsWith('/') ? path.substring(0, path.length - 1) : path;
  // The more of an address is written out, the less of it is the number of a record.
  int written(String id) => _written[id]!;

  return _patterns.keys
      .where((id) => _patterns[id]!.hasMatch(plain))
      .fold<String?>(null, (best, id) => best == null || written(id) > written(best) ? id : best);
}

/// The part of the legal center a page is in, by the name that part has where it is turned off.
String? capabilityOf(String id) {
  final path = (pageAddresses[id] ?? '').split('/');
  if (path.length < 2 || path[1] != 'legal') return null;

  return path.length < 3
      ? 'overview'
      : path[2].replaceAllMapped(RegExp('-([a-z])'), (one) => one[1]!.toUpperCase());
}

/// What this app asked of a reader before the server said which pages are theirs, and the area of an
/// engagement that opened a page to an adviser.
///
/// Read only where the server is of the release before and says nothing. No page is ever added here: one
/// that is newer than the server's answer is one that server does not have. A page that is not named
/// goes by the nearest one above its address that is.
const askedBefore = <String, ({List<String> asks, String? area})>{
  'dashboard': (asks: ['dashboard.view'], area: null),
  'dashboards': (asks: ['dashboard.view'], area: null),
  'statistics': (asks: ['dashboard.view'], area: null),
  'explorer': (asks: ['dashboard.view'], area: null),
  'outlook': (asks: ['dashboard.view'], area: null),
  'subscriptions': (asks: ['sales.view'], area: null),
  'consolidation': (asks: ['finance.view_consolidation'], area: null),
  'insights': (asks: ['dashboard.view'], area: null),
  'decisions': (asks: ['dashboard.view'], area: null),
  'targets': (asks: ['targets.view'], area: null),
  'cash-flow': (asks: ['finance.view'], area: null),
  'budgets': (asks: ['targets.view'], area: null),
  'what-if': (asks: ['finance.view'], area: null),
  'reorder': (asks: ['inventory.view'], area: null),
  'abc': (asks: ['dashboard.view'], area: null),
  'sales': (asks: ['sales.view'], area: null),
  'finance': (asks: ['finance.view'], area: null),
  'inventory': (asks: ['inventory.view'], area: null),
  'account-kinds': (asks: ['finance.view_expenses'], area: null),
  'orders': (asks: ['sales.view'], area: null),
  'customers': (asks: ['sales.view_customers'], area: null),
  'purchase-orders': (asks: ['purchases.view'], area: null),
  'suppliers': (asks: ['purchases.view'], area: null),
  'invoices': (asks: ['finance.view'], area: null),
  'payments': (asks: ['finance.view'], area: null),
  'products': (asks: ['products.view'], area: null),
  'stock': (asks: ['inventory.view'], area: null),
  'deliveries': (asks: ['inventory.view'], area: null),
  'assistant': (asks: ['ai.use'], area: null),
  'reports': (asks: ['reports.view'], area: null),
  'exports': (asks: ['reports.export'], area: null),
  'notifications': (asks: [], area: null),
  'definitions': (asks: [], area: null),
  'settings': (asks: [], area: null),
  'admin.brands': (asks: ['admin.view', 'products.manage_brands'], area: null),
  'admin.dataQuality': (asks: ['admin.view', 'admin.view_sync_health'], area: null),
  'admin.sync': (asks: ['admin.view', 'admin.view_sync_health'], area: null),
  'admin.reconciliation': (asks: ['admin.view', 'admin.view_sync_health'], area: null),
  'admin.odoo': (asks: ['admin.view', 'admin.manage_odoo'], area: null),
  'admin.errors': (asks: ['admin.view', 'admin.view_errors'], area: null),
  'admin.users': (asks: ['admin.view', 'admin.manage_users'], area: null),
  'admin.permissions': (asks: ['admin.view', 'admin.manage_users'], area: null),
  'admin.recoveries': (asks: ['admin.view', 'admin.recover_accounts'], area: null),
  'admin.files': (asks: ['admin.view', 'admin.decide_files'], area: null),
  'legal.overview': (asks: ['legal.view'], area: null),
  'legal.status': (asks: ['legal.view'], area: 'obligations'),
  'legal.discovery': (asks: ['legal.view'], area: null),
  'legal.entities': (asks: ['legal.view'], area: 'corporate'),
  'legal.governance': (asks: ['legal.view'], area: 'corporate'),
  'legal.onboarding': (asks: ['legal.view', 'legal.manage_entities'], area: null),
  'legal.jurisdictions': (asks: ['legal.view'], area: null),
  'legal.rules': (asks: ['legal.view'], area: 'rules'),
  'legal.sources': (asks: ['legal.view'], area: 'rules'),
  'legal.taxPosition': (asks: ['legal.view', 'tax.view_exposure'], area: 'tax'),
  'legal.otherTaxes': (asks: ['legal.view', 'tax.view_exposure'], area: 'tax'),
  'legal.taxLedger': (
    asks: ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
    area: 'tax',
  ),
  'legal.taxRegistrations': (asks: ['legal.view', 'tax.view_registrations'], area: 'tax'),
  'legal.thresholds': (asks: ['legal.view'], area: 'tax'),
  'legal.filings': (asks: ['legal.view'], area: 'filings'),
  'legal.tax': (asks: ['finance.view', 'finance.view_tax', 'tax.view_registrations'], area: null),
  'legal.audit': (asks: ['legal.view'], area: null),
  'legal.closing': (asks: ['legal.view'], area: null),
  'legal.industries': (asks: ['legal.view'], area: null),
  'legal.products': (asks: ['legal.view'], area: null),
  'legal.technology': (asks: ['legal.view'], area: null),
  'legal.cross-border': (asks: ['legal.view'], area: null),
  'legal.expansion': (asks: ['legal.view'], area: null),
  'legal.simulator': (asks: ['legal.view'], area: null),
  'legal.risks': (asks: ['legal.view'], area: 'cases'),
  'legal.cases': (asks: ['legal.view'], area: 'cases'),
  'legal.controls': (asks: ['legal.view'], area: null),
  'legal.documents': (asks: ['legal.view'], area: 'documents'),
  'legal.correspondence': (asks: ['legal.view'], area: 'documents'),
  'legal.calendar': (asks: ['legal.view'], area: 'obligations'),
  'legal.inbox': (asks: ['legal.view'], area: null),
  'legal.approvals': (asks: ['legal.view'], area: null),
  'legal.monitoring': (asks: ['legal.view'], area: null),
  'legal.advisors': (asks: ['legal.view', 'legal.manage_advisors'], area: null),
  'legal.data-rooms': (asks: ['legal.view', 'legal.manage_advisors'], area: null),
  'legal.workspace': (asks: ['legal.view'], area: null),
  'legal.officer': (asks: ['legal.view'], area: null),
  'legal.settings': (asks: ['legal.view', 'legal.manage_settings'], area: null),
  'legal.guardrails': (asks: ['legal.view'], area: null),
  'legal.taxReconciliation': (asks: ['legal.view', 'tax.view_exposure'], area: 'tax'),
  'legal.taxWorkings': (
    asks: ['legal.view', 'finance.view_tax', 'legal.view_financial_exposure', 'tax.view_exposure'],
    area: 'tax',
  ),
  'legal.taxAlternatives': (
    asks: ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
    area: 'tax',
  ),
  'legal.filing.adjustments': (
    asks: ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'],
    area: 'tax',
  ),
  'legal.filing.reports': (asks: ['legal.view', 'reports.view'], area: null),
  'legal.pack': (asks: ['legal.view'], area: null),
  'legal.jurisdiction': (asks: ['legal.view'], area: 'rules'),
  'legal.treaties': (asks: ['legal.view'], area: 'rules'),
  'legal.contractTexts': (asks: ['legal.view'], area: null),
  'legal.redacted-copy': (asks: ['legal.view', 'legal.manage_documents'], area: null),
  'legal.entity-file': (asks: ['legal.view', 'legal.manage_documents'], area: null),
  'legal.entity-access': (asks: ['legal.view'], area: null),
  'legal.entity-day': (asks: ['legal.view'], area: null),
};

/// The sections that were left out before for want of a permission.
const askedOfAPartBefore = <(String, String), List<String>>{
  ('finance', 'latePayers'): ['finance.view_receivables'],
  ('reports', 'schedules'): ['reports.export'],
};

/// Whose line of [askedBefore] speaks for a page.
String? _before(String id) {
  if (askedBefore.containsKey(id)) return id;
  final path = pageAddresses[id];
  if (path == null) return null;

  return askedBefore.keys
      .where((one) => pageAddresses[one] != '/' && path.startsWith('${pageAddresses[one]}/'))
      .fold<String?>(
        null,
        (best, one) =>
            best == null || pageAddresses[one]!.length > pageAddresses[best]!.length ? one : best,
      );
}

/// What a page asked for before, or null for one nobody was offered.
({List<String> asks, String? area})? askedOfBefore(String id) => askedBefore[_before(id)];
