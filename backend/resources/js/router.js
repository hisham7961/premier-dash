/*
 * Which component belongs to which page.
 *
 * A route's name is the id the server has for the page, in `app/Domain/Navigation/PageRegistry.php`.
 * What a page asks of its reader stands there and nowhere here: `/auth/me` says which pages are
 * theirs, and the guard below, the menus, the searches and every link are drawn from that answer.
 *
 * It is a courtesy and not a lock. The server asks for the permission again at each request.
 */

import { createRouter, createWebHistory } from 'vue-router';
import { holdWayBack } from './lib/legalTrail.js';
import { useAuthStore } from './stores/auth.js';
import { useFilterStore } from './stores/filters.js';
import { IN_NO_TABLE } from './lib/pages.js';
import { strategyRoutes } from './lib/strategy/center.js';
import { enterpriseRoutes } from './lib/enterprise/center.js';
import { workforceRoutes } from './lib/workforce/center.js';
import { engagementFor, entityNamed, wayIn } from './lib/outsider.js';

export const routes = [
    { path: '/login', name: 'login', component: () => import('./pages/LoginPage.vue'), meta: { guest: true, layout: 'bare' } },
    {
        path: '/password',
        name: 'password',
        component: () => import('./pages/ForcePasswordPage.vue'),
        meta: { layout: 'bare' },
    },

    { path: '/', name: 'dashboard', component: () => import('./pages/DashboardPage.vue') },
    {
        path: '/statistics',
        name: 'statistics',
        component: () => import('./pages/StatisticsPage.vue'),
    },
    {
        path: '/explorer',
        name: 'explorer',
        component: () => import('./pages/ExplorerPage.vue'),
    },
    {
        path: '/outlook',
        name: 'outlook',
        component: () => import('./pages/OutlookPage.vue'),
    },
    {
        path: '/insights',
        name: 'insights',
        component: () => import('./pages/InsightsPage.vue'),
    },
    /*
     * §39's decision workspace. Behind `dashboard.view` and nothing narrower, like the findings
     * themselves: a decision stores a finding's identity and the reader's own note, never a
     * figure, so whoever may read the findings may decide about them.
     */
    {
        path: '/insights/decisions',
        name: 'decisions',
        component: () => import('./pages/DecisionsPage.vue'),
    },
    {
        path: '/abc',
        name: 'abc',
        component: () => import('./pages/AbcPage.vue'),
    },
    { path: '/sales', name: 'sales', component: () => import('./pages/SalesPage.vue') },
    {
        path: '/subscriptions',
        name: 'subscriptions',
        component: () => import('./pages/SubscriptionsPage.vue'),
    },
    // The server links here (`RecordPage`), and so does the page that says how good the data is.
    { path: '/finance/account-kinds', name: 'account-kinds', component: () => import('./pages/AccountKindsPage.vue') },
    { path: '/finance', name: 'finance', component: () => import('./pages/FinancePage.vue') },
    /*
     * Groups of companies whose books are added together. It is a workspace of its own beside the
     * finance pages, with a permission of its own: no page of those adds the companies of two Odoo
     * accounts together, and none of these opens them.
     *
     * Every address is written out, because the server links to them (`RecordPage`).
     */
    {
        path: '/finance/consolidation',
        component: () => import('./pages/consolidation/GroupCenter.vue'),
        children: [
            { path: '/finance/consolidation', name: 'consolidation', component: () => import('./pages/consolidation/GroupsPage.vue') },
            { path: '/finance/consolidation/:group(\\d+)', name: 'consolidation.group', component: () => import('./pages/consolidation/GroupOverviewPage.vue'), meta: { label: 'consolidation.trail.group' } },
            { path: '/finance/consolidation/:group(\\d+)/reports', name: 'consolidation.reports', component: () => import('./pages/consolidation/GroupReportsPage.vue'), meta: { label: 'consolidation.tabs.reports' } },
            { path: '/finance/consolidation/:group(\\d+)/reports/:report(\\d+)', name: 'consolidation.report', component: () => import('./pages/consolidation/GroupReportPage.vue'), meta: { within: 'consolidation.reports', label: 'consolidation.trail.report' } },
            { path: '/finance/consolidation/:group(\\d+)/reports/:report(\\d+)/lines/:line(\\d+)', name: 'consolidation.line', component: () => import('./pages/consolidation/GroupLinePage.vue'), meta: { within: 'consolidation.report', label: 'consolidation.trail.line' } },
            { path: '/finance/consolidation/:group(\\d+)/reports/:report(\\d+)/parts/:part(\\d+)', name: 'consolidation.part', component: () => import('./pages/consolidation/GroupPartPage.vue'), meta: { within: 'consolidation.report', label: 'consolidation.trail.part' } },
            { path: '/finance/consolidation/:group(\\d+)/matches', name: 'consolidation.matches', component: () => import('./pages/consolidation/GroupMatchesPage.vue'), meta: { label: 'consolidation.tabs.matches' } },
            { path: '/finance/consolidation/:group(\\d+)/entries', name: 'consolidation.entries', component: () => import('./pages/consolidation/GroupEntriesPage.vue'), meta: { label: 'consolidation.tabs.entries' } },
            { path: '/finance/consolidation/:group(\\d+)/entries/:paper(\\d+)', name: 'consolidation.entry', component: () => import('./pages/consolidation/PaperPage.vue'), props: { kind: 'entries' }, meta: { within: 'consolidation.entries', label: 'consolidation.trail.entry' } },
            { path: '/finance/consolidation/:group(\\d+)/structures', name: 'consolidation.structures', component: () => import('./pages/consolidation/VersionsPage.vue'), props: { kind: 'structures' }, meta: { label: 'consolidation.tabs.structures' } },
            { path: '/finance/consolidation/:group(\\d+)/structures/:paper(\\d+)', name: 'consolidation.structure', component: () => import('./pages/consolidation/PaperPage.vue'), props: { kind: 'structures' }, meta: { within: 'consolidation.structures', label: 'consolidation.trail.structure' } },
            { path: '/finance/consolidation/:group(\\d+)/policies', name: 'consolidation.policies', component: () => import('./pages/consolidation/VersionsPage.vue'), props: { kind: 'policies' }, meta: { label: 'consolidation.tabs.policies' } },
            { path: '/finance/consolidation/:group(\\d+)/policies/:paper(\\d+)', name: 'consolidation.policy', component: () => import('./pages/consolidation/PaperPage.vue'), props: { kind: 'policies' }, meta: { within: 'consolidation.policies', label: 'consolidation.trail.policy' } },
            { path: '/finance/consolidation/:group(\\d+)/charts', name: 'consolidation.charts', component: () => import('./pages/consolidation/VersionsPage.vue'), props: { kind: 'charts' }, meta: { label: 'consolidation.tabs.charts' } },
            { path: '/finance/consolidation/:group(\\d+)/charts/:paper(\\d+)', name: 'consolidation.chart', component: () => import('./pages/consolidation/PaperPage.vue'), props: { kind: 'charts' }, meta: { within: 'consolidation.charts', label: 'consolidation.trail.chart' } },
        ],
    },
    {
        path: '/cash-flow',
        name: 'cash-flow',
        component: () => import('./pages/CashFlowPage.vue'),
    },
    {
        path: '/budgets',
        name: 'budgets',
        component: () => import('./pages/BudgetsPage.vue'),
    },
    {
        path: '/what-if',
        name: 'what-if',
        component: () => import('./pages/WhatIfPage.vue'),
    },
    { path: '/inventory', name: 'inventory', component: () => import('./pages/InventoryPage.vue') },
    {
        path: '/reorder',
        name: 'reorder',
        component: () => import('./pages/ReorderPage.vue'),
    },

    { path: '/orders', name: 'orders', component: () => import('./pages/OrdersPage.vue') },
    { path: '/orders/:id', name: 'order', component: () => import('./pages/OrderDetailPage.vue') },
    { path: '/customers', name: 'customers', component: () => import('./pages/CustomersPage.vue') },
    { path: '/customers/:id', name: 'customer', component: () => import('./pages/CustomerDetailPage.vue') },
    { path: '/purchase-orders', name: 'purchase-orders', component: () => import('./pages/PurchaseOrdersPage.vue') },
    { path: '/purchase-orders/:id', name: 'purchase-order', component: () => import('./pages/PurchaseOrderDetailPage.vue') },
    { path: '/suppliers', name: 'suppliers', component: () => import('./pages/SuppliersPage.vue') },
    { path: '/suppliers/:id', name: 'supplier', component: () => import('./pages/SupplierDetailPage.vue') },
    { path: '/invoices', name: 'invoices', component: () => import('./pages/InvoicesPage.vue') },
    { path: '/invoices/:id', name: 'invoice', component: () => import('./pages/InvoiceDetailPage.vue') },
    { path: '/payments', name: 'payments', component: () => import('./pages/PaymentsPage.vue') },
    { path: '/payments/:id', name: 'payment', component: () => import('./pages/PaymentDetailPage.vue') },
    { path: '/deliveries', name: 'deliveries', component: () => import('./pages/DeliveriesPage.vue') },
    { path: '/deliveries/:id', name: 'delivery', component: () => import('./pages/DeliveryDetailPage.vue') },
    { path: '/products', name: 'products', component: () => import('./pages/ProductsPage.vue') },
    { path: '/products/:id', name: 'product', component: () => import('./pages/ProductDetailPage.vue') },
    { path: '/stock', name: 'stock', component: () => import('./pages/StockPage.vue') },

    {
        path: '/reports',
        name: 'reports',
        component: () => import('./pages/ReportsPage.vue'),
    },

    { path: '/targets', name: 'targets', component: () => import('./pages/TargetsPage.vue') },
    { path: '/exports', name: 'exports', component: () => import('./pages/ExportsPage.vue') },
    {
        path: '/assistant',
        name: 'assistant',
        component: () => import('./pages/AssistantPage.vue'),
    },
    { path: '/notifications', name: 'notifications', component: () => import('./pages/NotificationsPage.vue') },
    { path: '/definitions', name: 'definitions', component: () => import('./pages/DefinitionsPage.vue') },
    { path: '/settings', name: 'settings', component: () => import('./pages/SettingsPage.vue') },

    {
        path: '/dashboards',
        name: 'dashboards',
        component: () => import('./pages/DashboardBuilderPage.vue'),
    },
    { path: '/admin/users', name: 'admin.users', component: () => import('./pages/admin/UsersPage.vue') },
    {
        path: '/admin/permissions',
        name: 'admin.permissions',
        component: () => import('./pages/admin/PermissionCenterPage.vue'),
    },
    /*
     * Letting a colleague back in who lost their phone and their recovery codes. A key of its own,
     * which no role has as shipped: whoever looks after accounts does not let people into them by that.
     */
    { path: '/admin/recoveries', name: 'admin.recoveries', component: () => import('./pages/admin/RecoveriesPage.vue') },
    { path: '/admin/recoveries/:recovery(\\d+)', name: 'admin.recovery', component: () => import('./pages/admin/RecoveryPage.vue') },
    // Whoever decides about a file a malware scan found something in may reach none of the businesses.
    { path: '/admin/files', name: 'admin.files', component: () => import('./pages/admin/FilesSetAsidePage.vue') },
    { path: '/admin/roles', name: 'admin.roles', component: () => import('./pages/admin/RolesPage.vue') },
    { path: '/admin/companies', name: 'admin.companies', component: () => import('./pages/admin/CompaniesPage.vue') },
    { path: '/admin/odoo', name: 'admin.odoo', component: () => import('./pages/admin/OdooPage.vue') },
    { path: '/admin/sync', name: 'admin.sync', component: () => import('./pages/admin/SyncPage.vue') },
    { path: '/admin/brands', name: 'admin.brands', component: () => import('./pages/admin/BrandsPage.vue') },
    { path: '/admin/thresholds', name: 'admin.thresholds', component: () => import('./pages/admin/ThresholdsPage.vue') },
    /*
     * V4 §3's compatibility redirect. The tax screen's canonical home is inside the Legal &
     * Compliance Center; §3 asks to "migrate navigation/deep links with compatibility redirects
     * rather than removing existing tax functionality", so every saved bookmark, every link in
     * an old email and the browser history all still arrive — at the new address.
     *
     * A redirect rather than a second route onto the same component: two live paths to one
     * screen is the duplicated module §3 forbids, and it would mean the strip inside the center
     * could never tell which of them the reader is on.
     *
     * The requirement is unchanged by the move, and `redirect` carries no `meta`, so the guard
     * evaluates the destination's — which is the same pair this row declared before V4. §3 is a
     * navigation change; it does not decide who may read tax.
     */
    { path: '/admin/tax', redirect: { name: 'legal.tax' } },
    { path: '/admin/ai', name: 'admin.ai', component: () => import('./pages/admin/AiPage.vue') },
    {
        path: '/admin/benchmarks',
        name: 'admin.benchmarks',
        component: () => import('./pages/admin/BenchmarksPage.vue'),
    },
    /*
     * §30 and §31, beside the sync health they read from. Reading each sits behind the sync
     * health permission; starting a reconciliation needs the one for running a sync, which the
     * page checks before offering the button and the server checks again.
     */
    {
        path: '/admin/data-quality',
        name: 'admin.dataQuality',
        component: () => import('./pages/admin/DataQualityPage.vue'),
    },
    {
        path: '/admin/reconciliation',
        name: 'admin.reconciliation',
        component: () => import('./pages/admin/ReconciliationPage.vue'),
    },
    {
        path: '/admin/accounts',
        name: 'admin.accounts',
        component: () => import('./pages/admin/AccountCategoriesPage.vue'),
    },
    { path: '/admin/audit', name: 'admin.audit', component: () => import('./pages/admin/AuditLogPage.vue') },

    /*
     * V4-OPS: the owner's own fault explorer and the integration vault behind it.
     *
     * Two routes and two different keys, because they are two different authorities.
     * `admin.view_errors` reads what broke. `admin.manage_integrations` decides that customer data
     * may leave the building — which is deliberately NOT `admin.manage_settings`: a person who may
     * set a default currency is not thereby a person who may connect this platform to somebody
     * else's server.
     */
    { path: '/admin/errors', name: 'admin.errors', component: () => import('./pages/admin/ErrorsPage.vue') },
    { path: '/admin/integrations', name: 'admin.integrations', component: () => import('./pages/admin/IntegrationsPage.vue') },

    /*
     * V4 §3: precisely one main navigation destination for legal, regulatory, tax-compliance and
     * governance functions, with everything else as internal pages inside it. `/legal` is that
     * destination and the Global Legal Control Tower (§4) is its landing view.
     *
     * `/legal/tax` is the pre-V4 tax screen at its new address. What it asks for is what the owner
     * divided tax into, and no longer the administration pair it had at `/admin/tax`.
     *
     * Every page of the center is a child of the one record below, with its whole address. `lib/legalModules.js` lists them for the center's navigation, and
     * `legalModules.test.mjs` holds the two lists together: a page is added to both.
     *
     * §3 also requires that "a direct route must revalidate permissions; saved URLs do not grant
     * access". `permissionGuard` runs on every navigation including a direct one, and the server
     * checks again on each request, which is where the decision actually lives.
     *
     * The page of one record says in its `meta` which list it is `within`, and what it is called on
     * the way back to it (`label`), as a page that only a module's own tabs lead to does. A form that
     * is `passing` is never what somebody goes back to. `lib/legalTrail.js` reads all three.
     */
    {
        path: '/legal',
        component: () => import('./pages/legal/LegalCenter.vue'),
        children: [
            {
                path: '/legal',
                name: 'legal.overview',
                component: () => import('./pages/legal/ControlTowerPage.vue'),
            },
            /* Every duty of an entity with what it rests on, and one duty with everything behind it. */
            {
                path: '/legal/status',
                name: 'legal.status',
                component: () => import('./pages/legal/StatusPage.vue'),
            },
            {
                path: '/legal/status/:duty(\\d+)',
                name: 'legal.duty',
                component: () => import('./pages/legal/DutyPage.vue'),
                meta: { within: 'legal.status', label: 'legal.trail.duty', record: { kind: 'obligation', in: 'duty' } },
            },
            /* Which duties the rules put on whom and why: every company, then one company's duties. */
            {
                path: '/legal/discovery',
                name: 'legal.discovery',
                component: () => import('./pages/legal/DiscoveryPage.vue'),
            },
            {
                path: '/legal/discovery/duties',
                name: 'legal.discovery.duties',
                component: () => import('./pages/legal/WhatAppliesPage.vue'),
                meta: { label: 'legal.trail.applies' },
            },
            /* Every date on record, and the days nobody works. */
            {
                path: '/legal/calendar',
                name: 'legal.calendar',
                component: () => import('./pages/legal/CalendarPage.vue'),
            },
            /* What waits for the reader, and who has everything else. The notifications page keeps what they were told. */
            {
                path: '/legal/inbox',
                name: 'legal.inbox',
                component: () => import('./pages/legal/InboxPage.vue'),
            },
            {
                path: '/legal/inbox/everybody',
                name: 'legal.inbox.everybody',
                component: () => import('./pages/legal/EverybodysWorkPage.vue'),
                meta: { label: 'legal.trail.everybodysWork' },
            },
            /* What is looked at without anybody asking, and how the center is run. */
            {
                path: '/legal/monitoring',
                name: 'legal.monitoring',
                component: () => import('./pages/legal/MonitoringPage.vue'),
            },
            {
                path: '/legal/settings',
                name: 'legal.settings',
                component: () => import('./pages/legal/SettingsPage.vue'),
            },
            /* Each country's law: the places, one of them, the rules, one subject of a place and one rule. */
            {
                path: '/legal/jurisdictions',
                name: 'legal.jurisdictions',
                component: () => import('./pages/legal/JurisdictionsPage.vue'),
            },
            {
                path: '/legal/jurisdictions/:place(\\d+)',
                name: 'legal.jurisdiction',
                component: () => import('./pages/legal/JurisdictionPage.vue'),
                meta: { within: 'legal.jurisdictions', label: 'legal.trail.place' },
            },
            {
                path: '/legal/rules',
                name: 'legal.rules',
                component: () => import('./pages/legal/RulesPage.vue'),
            },
            {
                path: '/legal/rules/packs/:pack(\\d+)',
                name: 'legal.pack',
                component: () => import('./pages/legal/PackPage.vue'),
                meta: { within: 'legal.rules', label: 'legal.trail.pack' },
            },
            {
                path: '/legal/rules/packs/:pack(\\d+)/write',
                name: 'legal.rule.write',
                component: () => import('./pages/legal/WriteRulePage.vue'),
                // A rule is written into one version of the law, which is chosen on the law's own page.
                beforeEnter: ({ params, query }) => (query.version || query.correct ? true : { name: 'legal.pack', params }),
                meta: { within: 'legal.pack', label: 'legal.trail.ruleForm', passing: true },
            },
            {
                path: '/legal/rules/versions/:version(\\d+)',
                name: 'legal.rule',
                component: () => import('./pages/legal/RuleVersionPage.vue'),
                meta: { within: 'legal.rules', label: 'legal.trail.rule', record: { kind: 'rule_version', in: 'version', orAll: 'law' } },
            },
            /* Where the law is published, one source, and one text that changed. */
            {
                path: '/legal/sources',
                name: 'legal.sources',
                component: () => import('./pages/legal/SourcesPage.vue'),
            },
            {
                path: '/legal/sources/:source(\\d+)',
                name: 'legal.source',
                component: () => import('./pages/legal/SourcePage.vue'),
                meta: { within: 'legal.sources', label: 'legal.trail.source' },
            },
            {
                path: '/legal/sources/changes/:change(\\d+)',
                name: 'legal.change',
                component: () => import('./pages/legal/ChangePage.vue'),
                meta: { within: 'legal.sources', label: 'legal.trail.change' },
            },
            /*
             * What the owner recorded about each company's tax registration. It is read with the
             * permission to see tax registrations and settings. Changing them, and agreeing to a
             * change, are permissions of their own, which the page asks for beside each button.
             */
            {
                path: '/legal/tax',
                name: 'legal.tax',
                component: () => import('./pages/legal/TaxPage.vue'),
            },
            /*
             * §§10 and 12's tax position, which is a different screen from `/legal/tax` and not a tab of
             * it: that one is what the owner recorded about each company's tax registration, this one is
             * what the books recorded as tax over a filing period against what an approved rule says it
             * should have been. `tax.view_exposure` opens every page with an amount of tax on it, and
             * only with one of the two it refines: `finance.view_tax` for the record or
             * `legal.view_financial_exposure` for the estimate. The server gates the two halves
             * individually, and a reader holding one of them has a screen worth opening.
             */
            {
                path: '/legal/tax-position',
                name: 'legal.taxPosition',
                component: () => import('./pages/legal/TaxPositionPage.vue'),
            },
            /*
             * §10's other tax types — withholding, payroll and customs. A separate screen from the tax
             * position and not a tab of it, because it answers a different kind of question: the sales tax
             * has a recorded figure to compare its estimate against and these three have none, so most of
             * what this screen shows is an honest unavailable with the reason named.
             *
             * The same guard, for the same reason as the tax position: the server gates the figures
             * individually, `finance.view_tax` for the base and `legal.view_financial_exposure` for the
             * estimate.
             */
            {
                path: '/legal/other-taxes',
                name: 'legal.otherTaxes',
                component: () => import('./pages/legal/OtherTaxesPage.vue'),
            },
            /* What is owed and paid, and the registers beside the books. All of it is worked out or kept by the rules. */
            { path: '/legal/tax-ledger', name: 'legal.taxLedger', component: () => import('./pages/legal/TaxLedgerPage.vue') },
            { path: '/legal/tax-position/reconciliation', name: 'legal.taxReconciliation', component: () => import('./pages/legal/TaxReconciliationPage.vue'), meta: { label: 'legal.trail.reconciliation' } },
            { path: '/legal/tax-position/workings', name: 'legal.taxWorkings', component: () => import('./pages/legal/TaxWorkingsPage.vue'), meta: { label: 'legal.trail.workings' } },
            { path: '/legal/tax-position/workings/:working(\\d+)', name: 'legal.taxWorking', component: () => import('./pages/legal/TaxWorkingPage.vue'), meta: { within: 'legal.taxWorkings', label: 'legal.trail.working' } },
            { path: '/legal/tax-position/alternatives', name: 'legal.taxAlternatives', component: () => import('./pages/legal/TaxAlternativesPage.vue'), meta: { label: 'legal.taxWork.tabs.alternatives' } },
            { path: '/legal/other-taxes/withholding', name: 'legal.withholding', component: () => import('./pages/legal/TaxWithholdingPage.vue'), meta: { label: 'legal.taxWork.tabs.withholding' } },
            { path: '/legal/tax-registrations', name: 'legal.taxRegistrations', component: () => import('./pages/legal/TaxRegistrationsPage.vue') },
            { path: '/legal/tax-registrations/standing', name: 'legal.taxStanding', component: () => import('./pages/legal/TaxStandingPage.vue'), meta: { label: 'legal.trail.taxStanding' } },
            { path: '/legal/tax-registrations/matters', name: 'legal.taxMatters', component: () => import('./pages/legal/TaxMattersPage.vue'), meta: { label: 'legal.taxRegister.tabs.matters' } },
            { path: '/legal/tax-ledger/:register(credits|provisions|results)', name: 'legal.taxLedger.register', component: () => import('./pages/legal/TaxLedgerRegisterPage.vue'), meta: { label: 'legal.taxLedger.tabs.:register' } },
            /*
             * The companies, and each one's own page. `legal.view` opens both, like every other read in
             * the module: the server withholds a protected value inside them by the reader's own
             * permission, and gates every write by itself.
             */
            {
                path: '/legal/entities',
                name: 'legal.entities',
                component: () => import('./pages/legal/EntitiesPage.vue'),
                // A link that names one company opens that company.
                beforeEnter: ({ query }) => (Number(query.entity) > 0 ? { name: 'legal.entity', params: { entity: query.entity } } : true),
            },
            {
                path: '/legal/entities/:entity(\\d+)/:part?',
                name: 'legal.entity',
                component: () => import('./pages/legal/EntityPage.vue'),
                meta: { within: 'legal.entities', label: 'legal.trail.company' },
            },
            {
                path: '/legal/onboarding',
                name: 'legal.onboarding',
                component: () => import('./pages/legal/OnboardingPage.vue'),
            },
            {
                path: '/legal/onboarding/:entity(\\d+)/:step?',
                name: 'legal.onboarding.steps',
                component: () => import('./pages/legal/OnboardingStepsPage.vue'),
                meta: { within: 'legal.onboarding', label: 'legal.trail.newCompany' },
            },
            { path: '/legal/entities/:entity(\\d+)/from-file/:holds(facts|evidence|duties)?', name: 'legal.entity-file', component: () => import('./pages/legal/EntityFilePage.vue'), meta: { within: 'legal.entity', label: 'legal.trail.fromFile' } },
            // The company as it stood on a day. The day is in the address, so that a link carries it.
            { path: '/legal/entities/:entity(\\d+)/on/:day(\\d{4}-\\d{2}-\\d{2})?', name: 'legal.entity-day', component: () => import('./pages/legal/EntityDayPage.vue'), meta: { within: 'legal.entity', label: 'legal.trail.onADay' } },
            { path: '/legal/entities/:entity(\\d+)/access', name: 'legal.entity-access', component: () => import('./pages/legal/EntityAccessPage.vue'), meta: { within: 'legal.entity', label: 'legal.trail.access' } },
            { path: '/legal/risks', name: 'legal.risks', component: () => import('./pages/legal/RisksPage.vue') },
            { path: '/legal/risks/:risk(\\d+)', name: 'legal.risk', component: () => import('./pages/legal/RiskPage.vue'), meta: { within: 'legal.risks', label: 'legal.trail.risk', record: { kind: 'risk', in: 'risk' } } },
            { path: '/legal/cases', name: 'legal.cases', component: () => import('./pages/legal/CasesPage.vue') },
            { path: '/legal/cases/:case(\\d+)', name: 'legal.case', component: () => import('./pages/legal/CasePage.vue'), meta: { within: 'legal.cases', label: 'legal.trail.case', record: { kind: 'case', in: 'case' } } },
            { path: '/legal/expansion', name: 'legal.expansion', component: () => import('./pages/legal/ExpansionPage.vue') },
            { path: '/legal/expansion/:study(\\d+)', name: 'legal.expansionStudy', component: () => import('./pages/legal/ExpansionStudyPage.vue'), meta: { within: 'legal.expansion', label: 'legal.trail.study' } },
            { path: '/legal/simulator', name: 'legal.simulator', component: () => import('./pages/legal/SimulatorPage.vue') },
            { path: '/legal/simulator/compare/:scenarios([\\d,]+)', name: 'legal.scenarioCompare', component: () => import('./pages/legal/ScenarioComparePage.vue'), meta: { within: 'legal.simulator', label: 'legal.trail.scenarios' } },
            { path: '/legal/simulator/:scenario(\\d+)', name: 'legal.scenario', component: () => import('./pages/legal/ScenarioPage.vue'), meta: { within: 'legal.simulator', label: 'legal.trail.scenario' } },
            /*
             * §4's approval queue. `legal.view` alone opens it: reading what is waiting is not deciding
             * it, and a reader who may open the centre may see that something needs a decision. The
             * authority to decide is the one each operation names, which the server checks per request —
             * a route guard here would be a second, coarser gate that could only disagree with it.
             */
            {
                path: '/legal/approvals',
                name: 'legal.approvals',
                component: () => import('./pages/legal/ApprovalsPage.vue'),
            },
            { path: '/legal/approvals/outside', name: 'legal.outside', component: () => import('./pages/legal/OutsidePage.vue'), meta: { label: 'legal.trail.outside' } },
            {
                path: '/legal/workspace',
                name: 'legal.workspace',
                component: () => import('./pages/legal/WorkspacePage.vue'),
                // Whoever may not ask the assistant still reads the reviews and the legal history.
                beforeEnter: ({ query }) => (useAuthStore().pageOf('assistant') !== null ? true : { name: 'legal.reviews', query: { entity: query.entity } }),
            },
            { path: '/legal/workspace/reviews', name: 'legal.reviews', component: () => import('./pages/legal/ReviewsPage.vue'), meta: { label: 'legal.trail.reviews' } },
            { path: '/legal/workspace/reviews/:review(\\d+)', name: 'legal.review', component: () => import('./pages/legal/ReviewPage.vue'), meta: { within: 'legal.reviews', label: 'legal.trail.review' } },
            { path: '/legal/workspace/history', name: 'legal.legalHistory', component: () => import('./pages/legal/HistoryPage.vue'), meta: { label: 'legal.trail.legalHistory' } },
            { path: '/legal/officer', name: 'legal.officer', component: () => import('./pages/legal/OfficerPage.vue') },
            { path: '/legal/officer/runs/:run(\\d+)', name: 'legal.officerRun', component: () => import('./pages/legal/OfficerRunPage.vue'), meta: { within: 'legal.officer', label: 'legal.trail.officerRun' } },
            /*
             * §10's registration thresholds. `legal.view` alone, because the limits themselves are
             * public legal knowledge already readable through the rule registry; the figure beside each
             * costs `finance.view` and the server withholds it by name, so a reader without it still has
             * a screen worth opening — which limits exist, and what each says.
             */
            {
                path: '/legal/thresholds',
                name: 'legal.thresholds',
                component: () => import('./pages/legal/ThresholdsPage.vue'),
            },
            /*
             * §18's governance register. `legal.view` alone opens it, as every other read in the centre
             * does: the server masks the twelve sensitive kinds by `legal.view_sensitive_parties` and gates
             * every write by its own permission, so a reader with `legal.view` has a screen worth opening —
             * the register, the dates, and what stands behind the company's existence.
             */
            {
                path: '/legal/governance',
                name: 'legal.governance',
                component: () => import('./pages/legal/GovernancePage.vue'),
            },
            {
                path: '/legal/governance/:act(\\d+)',
                name: 'legal.decision',
                component: () => import('./pages/legal/DecisionPage.vue'),
                meta: { within: 'legal.governance', label: 'legal.trail.decision' },
            },
            /*
             * What this platform holds back, and why. Reading it is reading the centre; releasing an
             * operation and agreeing to a policy cost what the server asks for each. Only the form
             * asks for more here, because a reader who cannot propose anything has no use for it.
             */
            { path: '/legal/guardrails', name: 'legal.guardrails', component: () => import('./pages/legal/GuardrailsPage.vue') },
            { path: '/legal/guardrails/decisions/:decision(\\d+)', name: 'legal.guardrail-decision', component: () => import('./pages/legal/GuardrailDecisionPage.vue'), meta: { within: 'legal.guardrails', label: 'legal.trail.operation' } },
            { path: '/legal/guardrails/policies/:policy(\\d+)', name: 'legal.guardrail-policy', component: () => import('./pages/legal/GuardrailPolicyPage.vue'), meta: { within: 'legal.guardrails', label: 'legal.trail.policy' } },
            { path: '/legal/guardrails/policies/:policy(\\d+|new)/write', name: 'legal.guardrail-policy-write', component: () => import('./pages/legal/GuardrailPolicyForm.vue'), meta: { within: 'legal.guardrails', label: 'legal.trail.policyForm', passing: true } },
            /*
             * The papers the center keeps and the letters it answers, each as a list and a record.
             * Reading costs `legal.view`. The server withholds what names a party this reader may not
             * see and refuses the acts they may not take, so the guard asks for nothing further.
             */
            {
                path: '/legal/documents',
                name: 'legal.documents',
                component: () => import('./pages/legal/DocumentsPage.vue'),
            },
            {
                path: '/legal/documents/:document(\\d+)',
                name: 'legal.document',
                component: () => import('./pages/legal/DocumentPage.vue'),
                meta: { within: 'legal.documents', label: 'legal.trail.document', record: { kind: 'document', in: 'document' } },
            },
            {
                path: '/legal/correspondence',
                name: 'legal.correspondence',
                component: () => import('./pages/legal/CorrespondencePage.vue'),
            },
            {
                path: '/legal/correspondence/:letter(\\d+)',
                name: 'legal.letter',
                component: () => import('./pages/legal/LetterPage.vue'),
                meta: { within: 'legal.correspondence', label: 'legal.trail.letter', record: { kind: 'letter', in: 'letter' } },
            },
            { path: '/legal/documents/contracts', name: 'legal.contractTexts', component: () => import('./pages/legal/ContractTextsPage.vue'), meta: { within: 'legal.documents', label: 'legal.trail.contractTexts' } },
            { path: '/legal/documents/contracts/:text(\\d+)', name: 'legal.contractText', component: () => import('./pages/legal/ContractTextPage.vue'), meta: { within: 'legal.contractTexts', label: 'legal.trail.contractText' } },
            { path: '/legal/documents/:document(\\d+)/redacted-copy', name: 'legal.redacted-copy', component: () => import('./pages/legal/RedactedCopyPage.vue'), meta: { within: 'legal.document', label: 'legal.trail.redactedCopy', passing: true } },
            /*
             * The audit of the books, and the records it is made of: one check, one finding, one past
             * year, and one comparison of past periods with their law. `legal.view` opens them all. What
             * a check reads has a permission of its own, which the server asks for check by check, and a
             * reader without it is told the check's name.
             */
            {
                path: '/legal/audit',
                name: 'legal.audit',
                component: () => import('./pages/legal/AuditPage.vue'),
            },
            {
                path: '/legal/audit/checks/:check',
                name: 'legal.audit.check',
                component: () => import('./pages/legal/AuditCheckPage.vue'),
                meta: { within: 'legal.audit', label: 'legal.trail.check' },
            },
            {
                path: '/legal/audit/findings/:finding(\\d+)',
                name: 'legal.audit.finding',
                component: () => import('./pages/legal/AuditFindingPage.vue'),
                meta: { within: 'legal.audit', label: 'legal.trail.finding' },
            },
            {
                path: '/legal/audit/years/:year(\\d{4})',
                name: 'legal.audit.year',
                component: () => import('./pages/legal/AuditYearPage.vue'),
                meta: { within: { name: 'legal.audit', query: { view: 'years' } }, label: 'legal.trail.year' },
            },
            {
                path: '/legal/audit/periods/:run(\\d+)',
                name: 'legal.audit.comparison',
                component: () => import('./pages/legal/AuditComparisonPage.vue'),
                meta: { within: { name: 'legal.audit', query: { view: 'periods' } }, label: 'legal.trail.periods' },
            },
            /*
             * The registers and what is asked of the business, in two workspaces over one set of
             * pages: the server says which modules each holds. `legal.view` opens them, and a module
             * that needs more is refused by the server, which the page then says.
             */
            {
                path: '/legal/controls',
                name: 'legal.controls',
                component: () => import('./pages/legal/ComplianceWorkspacePage.vue'),
                props: { workspace: 'controls' },
            },
            {
                path: '/legal/technology',
                name: 'legal.technology',
                component: () => import('./pages/legal/ComplianceWorkspacePage.vue'),
                props: { workspace: 'technology' },
            },
            ...['controls', 'technology'].flatMap((workspace) => [
                [':module', 'module', `legal.${workspace}`, 'register', () => import('./pages/legal/ComplianceModulePage.vue')],
                [':module/records/:record(\\d+)', 'record', `legal.${workspace}.module`, 'entry', () => import('./pages/legal/ComplianceRecordPage.vue')],
                [':module/requirements/:requirement(\\d+)', 'requirement', `legal.${workspace}.module`, 'requirement', () => import('./pages/legal/ComplianceRequirementPage.vue')],
            ].map(([place, name, within, called, component]) => ({
                path: `/legal/${workspace}/${place}`,
                name: `legal.${workspace}.${name}`,
                component,
                props: { workspace },
                meta: { within, label: `legal.trail.${called}` },
            }))),
            // Products in their markets: the list, one product, one market file, and the cases beside them.
            { path: '/legal/products', name: 'legal.products', component: () => import('./pages/legal/ProductsPage.vue') },
            { path: '/legal/products/:id(\\d+)', name: 'legal.product', component: () => import('./pages/legal/ProductMarketsPage.vue'), meta: { within: 'legal.products', label: 'legal.trail.product' } },
            { path: '/legal/products/files/:file(\\d+)', name: 'legal.product-file', component: () => import('./pages/legal/ProductFilePage.vue'), meta: { within: 'legal.products', label: 'legal.trail.marketFile', ofOneCompany: true } },
            { path: '/legal/products/recalls', name: 'legal.product-recalls', component: () => import('./pages/legal/ProductRecallsPage.vue'), meta: { label: 'legal.products.tabs.recalls' } },
            { path: '/legal/products/recalls/:recall(\\d+)', name: 'legal.product-recall', component: () => import('./pages/legal/ProductRecallPage.vue'), meta: { within: 'legal.product-recalls', label: 'legal.trail.recall', ofOneCompany: true } },
            { path: '/legal/products/reports', name: 'legal.product-reports', component: () => import('./pages/legal/ProductReportsPage.vue'), meta: { label: 'legal.products.tabs.reports' } },
            { path: '/legal/products/reports/:report(\\d+)', name: 'legal.product-report', component: () => import('./pages/legal/ProductReportPage.vue'), meta: { within: 'legal.product-reports', label: 'legal.trail.harm', ofOneCompany: true } },
            { path: '/legal/products/parties', name: 'legal.product-parties', component: () => import('./pages/legal/ProductPartiesPage.vue'), meta: { label: 'legal.products.tabs.parties' } },
            // What a business does and what that asks of it, and which countries have been researched for it.
            { path: '/legal/industries', name: 'legal.industries', component: () => import('./pages/legal/IndustriesPage.vue') },
            { path: '/legal/industries/coverage', name: 'legal.industry-coverage', component: () => import('./pages/legal/IndustryCoveragePage.vue'), meta: { label: 'legal.industries.tabs.coverage' } },
            // Business across borders: what crosses them, who is there, who is related, and what was agreed.
            { path: '/legal/cross-border', name: 'legal.cross-border', component: () => import('./pages/legal/CrossingsPage.vue') },
            { path: '/legal/cross-border/documents/:id(\\d+)', name: 'legal.crossing-document', component: () => import('./pages/legal/CrossingPage.vue'), meta: { within: 'legal.cross-border', label: 'legal.trail.supply', about: 'documents' } },
            { path: '/legal/cross-border/classes/:id(\\d+)', name: 'legal.crossing-class', component: () => import('./pages/legal/CrossingPage.vue'), meta: { within: 'legal.cross-border', label: 'legal.trail.goods', about: 'classes' } },
            { path: '/legal/cross-border/classifications', name: 'legal.supply-kinds', component: () => import('./pages/legal/SupplyKindsPage.vue'), meta: { label: 'legal.trail.supplyKinds' } },
            { path: '/legal/cross-border/by-country', name: 'legal.by-country', component: () => import('./pages/legal/DealingsPage.vue'), meta: { label: 'legal.crossBorder.tabs.dealings' } },
            { path: '/legal/cross-border/by-country/records', name: 'legal.by-country-records', component: () => import('./pages/legal/DealingRecordsPage.vue'), meta: { within: 'legal.by-country', label: 'legal.trail.dealingRecords' } },
            { path: '/legal/cross-border/presence', name: 'legal.presence', component: () => import('./pages/legal/PresencePage.vue'), meta: { label: 'legal.crossBorder.tabs.presence' } },
            { path: '/legal/cross-border/related-parties', name: 'legal.related-parties', component: () => import('./pages/legal/RelatedPartiesPage.vue'), meta: { label: 'legal.crossBorder.tabs.parties' } },
            { path: '/legal/cross-border/related-parties/:id(\\d+)', name: 'legal.related-party', component: () => import('./pages/legal/RelatedPartyPage.vue'), meta: { within: 'legal.related-parties', label: 'legal.trail.party' } },
            { path: '/legal/cross-border/agreements', name: 'legal.agreements', component: () => import('./pages/legal/AgreementsPage.vue'), meta: { label: 'legal.crossBorder.tabs.agreements' } },
            { path: '/legal/cross-border/agreements/:id(\\d+)', name: 'legal.agreement', component: () => import('./pages/legal/AgreementPage.vue'), meta: { within: 'legal.agreements', label: 'legal.trail.agreement' } },
            { path: '/legal/cross-border/transfer-pricing', name: 'legal.transfer-pricing', component: () => import('./pages/legal/PricingFilesPage.vue'), meta: { label: 'legal.crossBorder.tabs.pricing' } },
            { path: '/legal/cross-border/transfer-pricing/:id(\\d+)', name: 'legal.pricing-file', component: () => import('./pages/legal/PricingFilePage.vue'), meta: { within: 'legal.transfer-pricing', label: 'legal.trail.pricingFile' } },
            { path: '/legal/cross-border/entities', name: 'legal.entities-compared', component: () => import('./pages/legal/GroupComparisonPage.vue'), meta: { label: 'legal.crossBorder.tabs.entities' } },
            { path: '/legal/cross-border/treaties', name: 'legal.treaties', component: () => import('./pages/legal/TreatiesPage.vue'), meta: { label: 'legal.crossBorder.tabs.treaties' } },
            /*
             * People from outside the business: who they are, what each is engaged for with one entity,
             * and the rooms of papers for somebody who has no account at all. Every address behind these
             * asks for the permission to run them.
             */
            { path: '/legal/advisors', name: 'legal.advisors', component: () => import('./pages/legal/AdvisorsPage.vue') },
            { path: '/legal/advisors/:advisor(\\d+)', name: 'legal.advisor', component: () => import('./pages/legal/AdvisorPage.vue'), meta: { within: 'legal.advisors', label: 'legal.trail.adviser' } },
            { path: '/legal/advisors/engagements', name: 'legal.engagements', component: () => import('./pages/legal/EngagementsPage.vue'), meta: { label: 'legal.adviser.tabs.engagements' } },
            { path: '/legal/advisors/:entity(\\d+)/engagements/:engagement(\\d+)', name: 'legal.engagement', component: () => import('./pages/legal/EngagementPage.vue'), meta: { within: 'legal.engagements', label: 'legal.trail.engagement' } },
            { path: '/legal/data-room', name: 'legal.data-rooms', component: () => import('./pages/legal/DataRoomsPage.vue') },
            { path: '/legal/data-room/:room(\\d+)', name: 'legal.data-room', component: () => import('./pages/legal/DataRoomPage.vue'), meta: { within: 'legal.data-rooms', label: 'legal.trail.room' } },
            /*
             * The same part from the other side: an adviser's own pages about one engagement of theirs,
             * named by `?entity=`. They are for somebody from outside and for nobody else, which is not a
             * permission: the guard asks who the reader is.
             */
            { path: '/legal/portal', name: 'legal.portal', component: () => import('./pages/legal/PortalPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.start' } },
            { path: '/legal/portal/reviews', name: 'legal.portal.reviews', component: () => import('./pages/legal/PortalReviewsPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.reviews' } },
            { path: '/legal/portal/reviews/:review(\\d+)', name: 'legal.portal.review', component: () => import('./pages/legal/PortalReviewPage.vue'), meta: { fromOutside: true, within: 'legal.portal.reviews', label: 'legal.trail.question' } },
            { path: '/legal/portal/requests', name: 'legal.portal.requests', component: () => import('./pages/legal/PortalRequestsPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.requests' } },
            { path: '/legal/portal/notes', name: 'legal.portal.notes', component: () => import('./pages/legal/PortalNotesPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.notes' } },
            { path: '/legal/portal/papers', name: 'legal.portal.papers', component: () => import('./pages/legal/PortalPapersPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.papers' } },
            { path: '/legal/portal/rooms/:room(\\d+)', name: 'legal.portal.room', component: () => import('./pages/legal/PortalRoomPage.vue'), meta: { fromOutside: true, within: 'legal.portal', label: 'legal.trail.room', record: { kind: 'data_room', in: 'room' } } },
            { path: '/legal/portal/reports', name: 'legal.portal.reports', component: () => import('./pages/legal/PortalReportsPage.vue'), meta: { fromOutside: true, ofAPart: true, label: 'legal.portal.tabs.reports' } },
            { path: '/legal/portal/log', name: 'legal.portal.log', component: () => import('./pages/legal/PortalLogPage.vue'), meta: { fromOutside: true, label: 'legal.portal.tabs.log' } },
            /*
             * The closing of the books, period by period. `legal.view` opens both: what holds a period is
             * for everybody who may see the center, and the server withholds each figure by its own key.
             */
            { path: '/legal/closing', name: 'legal.closing', component: () => import('./pages/legal/ClosingPage.vue') },
            { path: '/legal/closing/people', name: 'legal.closing.people', component: () => import('./pages/legal/ClosingPeoplePage.vue'), meta: { label: 'legal.closing.tabs.people' } },
            { path: '/legal/closing/:period(\\d+)', name: 'legal.closing.period', component: () => import('./pages/legal/ClosingPeriodPage.vue'), meta: { within: 'legal.closing', label: 'legal.trail.closingPeriod', ofOneCompany: true } },
            /*
             * What is filed with each authority. Where a filing stands is for everybody who may see the
             * center; what it says is for those who may read the reports its figures come from.
             */
            { path: '/legal/filings', name: 'legal.filings', component: () => import('./pages/legal/FilingsPage.vue') },
            { path: '/legal/filings/reports', name: 'legal.filing.reports', component: () => import('./pages/legal/FilingReportsPage.vue'), meta: { label: 'legal.filing.tabs.reports' } },
            { path: '/legal/filings/reports/:report(\\d+)', name: 'legal.filing.report', component: () => import('./pages/legal/CustomReportPage.vue'), meta: { within: 'legal.filing.reports', label: 'legal.trail.report' } },
            { path: '/legal/filings/adjustments', name: 'legal.filing.adjustments', component: () => import('./pages/legal/FilingAdjustmentsPage.vue'), meta: { label: 'legal.filing.tabs.adjustments' } },
            { path: '/legal/filings/forms', name: 'legal.filing.forms', component: () => import('./pages/legal/FilingFormsPage.vue'), meta: { label: 'legal.filing.tabs.forms' } },
            { path: '/legal/filings/forms/:form(\\d+)', name: 'legal.filing.form', component: () => import('./pages/legal/FilingFormPage.vue'), meta: { within: 'legal.filing.forms', label: 'legal.trail.form' } },
            { path: '/legal/filings/layouts/:layout(\\d+)', name: 'legal.filing.layout', component: () => import('./pages/legal/FilingLayoutPage.vue'), meta: { within: 'legal.filing.forms', label: 'legal.trail.layout' } },
            { path: '/legal/filings/taxonomies', name: 'legal.filing.taxonomies', component: () => import('./pages/legal/FilingTaxonomiesPage.vue'), meta: { label: 'legal.filing.tabs.taxonomies' } },
            { path: '/legal/filings/taxonomies/:taxonomy(\\d+)', name: 'legal.filing.taxonomy', component: () => import('./pages/legal/FilingTaxonomyPage.vue'), meta: { within: 'legal.filing.taxonomies', label: 'legal.trail.taxonomy' } },
            { path: '/legal/filings/connections', name: 'legal.filing.connections', component: () => import('./pages/legal/FilingConnectionsPage.vue'), meta: { label: 'legal.filing.tabs.connections' } },
            { path: '/legal/filings/:filing(\\d+)', name: 'legal.filing', component: () => import('./pages/legal/FilingPage.vue'), meta: { within: 'legal.filings', label: 'legal.trail.filing', record: { kind: 'filing', in: 'filing' } } },
        ],
    },

    /* The Strategic Intelligence Center. Its pages are listed by the pieces they belong to, in `lib/strategy/pages`. */
    { path: '/strategy', component: () => import('./pages/strategy/StrategyCenter.vue'), children: strategyRoutes() },
    /* The AI Workforce Center, listed in the same way in `lib/workforce/pages`. */
    { path: '/workforce', component: () => import('./pages/workforce/WorkforceCenter.vue'), children: workforceRoutes() },
    // And that of connectivity and operational intelligence, whose pages each piece lists beside its own.
    { path: '/enterprise', component: () => import('./pages/enterprise/EnterpriseCenter.vue'), children: enterpriseRoutes() },

    /*
     * Where the guard sends a reader who may not open a page. Not the not-found page: a page
     * the reader cannot see is not a page that does not exist, and `StateBlock`'s own note
     * says a forbidden page "explains the missing permission instead of pretending the page is
     * missing". `next` carries what they asked for, so the explanation can name it.
     */
    { path: '/unreached', name: 'unreached', component: () => import('./pages/UnreachedPage.vue'), meta: { layout: 'bare' } },
    { path: '/forbidden', name: 'forbidden', component: () => import('./pages/ForbiddenPage.vue') },

    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('./pages/NotFoundPage.vue') },
];

export const router = createRouter({
    history: createWebHistory('/'),
    routes,
    scrollBehavior: placeAfter,
});

/**
 * Where a reader stands after a navigation: back where they were, at the part the address names, or
 * at the top of another page.
 *
 * A filter lives in the address too, and choosing one is not going anywhere: the list it narrows
 * stays under the reader's eyes. Turning a page starts at the top again.
 */
export function placeAfter(to, from, saved) {
    if (saved) return saved;
    if (to.hash) return { el: to.hash, top: 72 };

    return to.path === from.path && to.query.page === from.query.page ? false : { top: 0 };
}

/** Open to every account, and no place to be sent to on arrival. */
const OF_ANY_ACCOUNT = ['notifications', 'definitions', 'settings'];

/**
 * Where somebody starts whose role has no dashboard: the legal center where it is theirs, for that
 * is what an outside adviser was let in for, or else the first page of the table that is.
 */
function startWithoutDashboard(auth) {
    const pages = routes.flatMap((route) => [route, ...(route.children ?? [])]);
    const theirs = ({ path, name, redirect }) => redirect === undefined && !path.includes(':')
        && !OF_ANY_ACCOUNT.includes(name) && auth.pageOf(name) !== null;
    const start = [...pages.filter(({ name }) => name === 'legal.overview'), ...pages].find(theirs);

    return start ? { name: start.name } : null;
}

/**
 * The one global guard, exported so it can be held to the table it reads.
 *
 * Order matters and is the server's: who you are, then whether you must change your password,
 * then what you may see. The permission check is last because it is the only one that needs a
 * reader — the other three answer for a session rather than for a page.
 *
 * @param {{name: ?string, fullPath: string, meta: object}} to the navigation being attempted
 * @returns {Promise<true|object>} true to proceed, or where to go instead
 */
export async function permissionGuard(to) {
    const auth = useAuthStore();

    if (auth.status === 'unknown') {
        await auth.bootstrap();
    }

    if (to.meta.guest) {
        return auth.isAuthenticated ? { name: 'dashboard' } : true;
    }

    if (auth.status === 'unreached') {
        return to.name === 'unreached' ? true : { name: 'unreached', query: to.fullPath === '/' ? {} : { next: to.fullPath } };
    }

    if (to.name === 'unreached') {
        const { next } = to.query;

        return typeof next === 'string' && /^\/(?!\/|unreached)/.test(next) ? next : '/';
    }

    if (!auth.isAuthenticated) {
        return { name: 'login', query: to.fullPath === '/' ? {} : { next: to.fullPath } };
    }

    // A forced password change blocks every other page, exactly as the API does.
    if (auth.mustChangePassword && to.name !== 'password') {
        return { name: 'password' };
    }

    if (!auth.mustChangePassword && to.name === 'password') {
        return { name: 'dashboard' };
    }

    // Somebody from outside opens what their engagement opens, whatever its permissions would match here.
    if (auth.isFromOutside) {
        const engagements = auth.user.engagements ?? [];
        const filters = useFilterStore();
        const named = entityNamed(to);
        // Before the page asks for anything, because its requests name the entity its address names.
        if (named !== null && engagementFor(engagements, named)) filters.setEntity(named);

        return wayIn(to, engagements, filters.entity) ?? { name: 'forbidden', query: { next: to.fullPath } };
    }

    // An adviser's own pages, followed by somebody who works here: they read the same from the other side.
    if (to.meta.fromOutside) {
        return { name: 'legal.engagements', query: to.query };
    }

    // One given for a named company opens the page as well: which company it is about is not known yet,
    // and it is the page that says where it stays closed.
    if (!IN_NO_TABLE.includes(to.name) && auth.pageOf(to.name) === null) {
        const start = to.name === 'dashboard' ? startWithoutDashboard(auth) : null;

        return start ?? { name: 'forbidden', query: { next: to.fullPath } };
    }

    // A record is looked for in the companies chosen at the top. Opened in a new window, it brings its own.
    const company = Number(to.query?.company);
    if (Object.keys(to.params ?? {}).length > 0 && auth.companies.some(({ id }) => id === company)) {
        useFilterStore().bringIntoView([company]);
    }

    return true;
}

router.beforeEach(permissionGuard);

// After it, so that only a page that opens is given the way back.
router.beforeResolve(holdWayBack(router));
