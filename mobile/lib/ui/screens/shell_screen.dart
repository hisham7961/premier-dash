/// The signed-in shell: four tabs along the bottom, a sheet for everything else.
///
/// Four, because a bottom bar with six is a bar nobody can hit. Orders, invoices, products,
/// alerts and settings live behind "More", which is where a reader goes deliberately rather
/// than by accident.
library;

import 'dart:async';
import 'dart:math' show max;

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../widgets/primitives.dart';
import 'account_sync_screen.dart';
import 'analytics_screens.dart';
import 'assistant_screen.dart';
import 'cash_flow_screen.dart';
import 'consolidation/groups_screen.dart';
import 'customers_screen.dart';
import 'dashboard_screen.dart';
import 'dashboards_screen.dart';
import 'data_quality_screen.dart';
import 'legal/control_tower_screen.dart';
import 'legal/legal_modules.dart';
import 'legal/portal_screen.dart';
import 'definitions_screen.dart';
import 'explorer_screen.dart';
import 'insights_screen.dart';
import 'named_pages.dart';
import 'outlook_screen.dart';
import 'exports_screen.dart';
import 'list_screens.dart';
import 'logistics_screens.dart';
import 'notifications_screen.dart';
import 'brands_screen.dart';
import 'budgets_screen.dart';
import 'decisions_screen.dart';
import 'what_if_screen.dart';
import 'comparison_screen.dart';
import 'concentration_screen.dart';
import 'reorder_screen.dart';
import 'reports_screen.dart';
import 'purchase_orders_screen.dart';
import 'search_screen.dart';
import 'errors_screen.dart';
import 'odoo_accounts_screen.dart';
import 'settings_screen.dart';
import 'statistics_screen.dart';
import 'targets_screen.dart';
import 'subscriptions_screen.dart';
import 'suppliers_screen.dart';

class ShellScreen extends StatefulWidget {
  const ShellScreen({super.key, required this.auth, required this.filters, required this.settings});

  final AuthController auth;
  final FiltersController filters;
  final SettingsController settings;

  /// The tabs and the menu around [context], for the search to find by their names. Nothing outside
  /// the shell.
  static List<NamedPage> pagesAt(BuildContext context) =>
      context.findAncestorStateOfType<_ShellScreenState>()?._named() ?? const [];

  @override
  State<ShellScreen> createState() => _ShellScreenState();
}

/// An entry of the shell: its icon, its name, the permission it needs and the page it opens.
typedef _Entry = (IconData, String, String?, Widget Function());

class _ShellScreenState extends State<ShellScreen> {
  /// The tab being read, by its name: which tabs there are follows what the reader may open.
  String? _tab;

  /// The business an adviser from outside is at work for, and whether its engagement stands.
  (int?, bool) get _engagement {
    final reader = widget.auth.user;

    return (reader?.engagedBy, reader?.engagement?['state'] == 'standing');
  }

  late (int?, bool) _engaged;

  @override
  void initState() {
    super.initState();
    _engaged = _engagement;
    widget.auth.addListener(_onReader);
    _loadScope();
    _loadTerminology();
    // The words arrive after the first frame, so the destinations that carry one are rebuilt
    // when they do. Without this a reader who opened "More" before the profile landed would
    // read the default label until they navigated away and back.
    widget.auth.terminology.addListener(_onTerminology);
    // And the words describe the companies in scope, so moving the scope re-asks for them.
    widget.filters.addListener(_onFilters);
    // The shell holds the API client, so the shell is what lets a choice reach the server.
    widget.filters.onCompaniesChosen = _rememberCompanies;
  }

  /// An engagement that ends while a page of it is open takes its adviser back to where they start,
  /// which says who ended it and when. Every page over that one would only be refused.
  void _onReader() {
    final (business, stood) = _engaged;
    _engaged = _engagement;

    if (stood && _engaged == (business, false)) {
      Navigator.of(context).popUntil((route) => route.isFirst);
    }
  }

  @override
  void dispose() {
    widget.auth.removeListener(_onReader);
    widget.auth.terminology.removeListener(_onTerminology);
    widget.filters.removeListener(_onFilters);
    widget.filters.onCompaniesChosen = null;
    super.dispose();
  }

  /// The reader chose companies in the filter sheet, so the server is told.
  ///
  /// The owner's decision of 2026-12-19: a company selection is stored only by a request that
  /// means to store one. `ResolveCompanyContext` used to write it down on any read naming
  /// `companies`, and every scoped read names them once there is a selection — so this app's
  /// polling moved the reader's web tabs, and a web tab moved this app. `PUT
  /// /api/v1/companies/selection` is the only writer now, and this is the one place the app
  /// calls it.
  ///
  /// Failure is not fatal and raises nothing: the filter sheet has already moved the local
  /// selection, every read carries it in its own query, so the figures are right either way.
  /// What a failure costs is stickiness — the next silent request lands where it landed
  /// before — and a combination this reader may not ask for is refused here exactly as it
  /// would be on every read under that scope.
  void _rememberCompanies(Set<int> companyIds) {
    unawaited(() async {
      try {
        await widget.auth.analytics.chooseCompanies(companyIds);
      } catch (_) {
        // Left empty on purpose, for the reason in the docblock.
      }
    }());
  }

  void _onTerminology() {
    // Signing out forgets the words as well. Nobody's pages are drawn, and asked for, after that.
    if (mounted && widget.auth.user != null) setState(() {});
  }

  /// The filter sheet moved. Re-ask for the profile if the companies in it changed.
  ///
  /// Every notification, not only a company one: `TerminologyController.load` compares the
  /// selection against the one it already answered for, so moving the date range costs the
  /// comparison and nothing else.
  void _onFilters() {
    unawaited(_loadTerminology());
  }

  /// What the filter sheet offers, and whether its group control is a control.
  ///
  /// Both come from the session payload — `UserResource`'s `companies`, which is the reader's
  /// GRANT, and its `permissions`. The companies used to come from a silent
  /// `GET /api/v1/companies`, which returns `CompanyContext::companies()`: the RESOLVED scope.
  /// With no `companies` parameter that falls through to `ScopeSelection::remembered()`, which
  /// answers with a single company for any reader without a stored, still-authorised
  /// multi-company choice — so `available.length` was 1, the sheet's whole company section was
  /// hidden behind its `length > 1` gate, and with it the account headings, the select-all and
  /// the filter button's account line. The web switcher reads `auth.companies` from the same
  /// payload for the same reason: a switcher has to offer what the reader may choose, not what
  /// they are currently resolved to.
  ///
  /// `canCombine` is V3 §8's `reports.view_combined`, read from the server's own answer rather
  /// than guessed at here: it is a permission, and the server enforces it on every request.
  /// Nothing in `lib/` set it before, so for a two-company account the select-all was dead
  /// code and the heading was always only a label.
  ///
  /// With the grant comes the company the server answers a silent request for, which is what the
  /// scope control names until the reader chooses.
  Future<void> _loadScope() async {
    final user = widget.auth.user;
    // An adviser from outside reads for one engagement at a time and chooses among no companies.
    if (user?.fromOutside ?? false) return;

    widget.filters.setCanCombine(user?.can('reports.view_combined') ?? false);

    final granted = user?.companies ?? const <Company>[];
    final landing = user?.selectedCompanyIds ?? const <int>[];
    if (granted.isNotEmpty && landing.isNotEmpty) {
      widget.filters.setAvailable(granted, landing: landing);
      return;
    }

    // A server too old to name them still answers `GET /companies` for the companies it resolved
    // a silent request to. A failure leaves the control saying nothing about the scope.
    if (granted.isNotEmpty) widget.filters.setAvailable(granted);
    try {
      final resolved = await widget.auth.analytics.companies();
      if (!mounted) return;
      widget.filters.setAvailable(
        granted.isEmpty ? resolved : granted,
        landing: [for (final company in resolved) company.id],
      );
    } catch (_) {
      // Left as it is on purpose.
    }
  }

  /// What this business calls things — V3 §15. Failure is not fatal: a profile that cannot be
  /// read leaves every label at its default, which is what the navigation read before this.
  ///
  /// Not asked for an adviser from outside: none of the pages it names is theirs.
  Future<void> _loadTerminology() async {
    if (widget.auth.fromOutside) return;

    await widget.auth.loadTerminology(companies: widget.filters.companyIds);
  }

  /// A destination's name, in this business's own word where the profile defines one.
  ///
  /// Only the destinations whose word the registry actually defines are listed. Customers is
  /// deliberately absent: the registry names a customer in the singular ("Shopper",
  /// "Subscriber") and never in the plural, and pluralising المتسوّق is guesswork rather than
  /// translation, so the plural heading keeps the ordinary word.
  String _destination(Strings strings, String key) {
    final fallback = strings(key);

    return switch (key) {
      'nav.orders' => widget.auth.terminology.term('orders', fallback, arabic: strings.isArabic),
      'nav.products' => widget.auth.terminology.term(
        'products',
        fallback,
        arabic: strings.isArabic,
      ),
      _ => fallback,
    };
  }

  /// The first page of the legal center that is this reader's, which is where its one entry leads.
  LegalModule? get _center {
    final user = widget.auth.user;

    return user == null || user.fromOutside
        ? null
        : wayIntoTheCenter(user.canSomewhere, off: user.partsOff);
  }

  /// Everything that is not one of the four tabs, under the web's groups in the web's order, so that
  /// a reader who has learned one client has learned the other, and of that what this reader may open.
  List<(String, List<_Entry>)> _menu() {
    if (widget.auth.fromOutside) return [_forAnAdviser()];

    final groups = <(String, List<_Entry>)>[
      (
        'nav.groupAnalytics',
        [
          (
            Icons.space_dashboard_outlined,
            'nav.dashboards',
            'dashboard.view',
            () => DashboardsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.query_stats_rounded,
            'nav.statistics',
            'dashboard.view',
            () => StatisticsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.insights_outlined,
            'nav.explorer',
            'dashboard.view',
            () => ExplorerScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.trending_up_rounded,
            'nav.outlook',
            'dashboard.view',
            () => OutlookScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Recurring revenue sits with the overview screens, as it does on the web, and
          // directly after sales: it answers the same question about a different book.
          (
            Icons.autorenew_rounded,
            'nav.subscriptions',
            'sales.view',
            () => SubscriptionsScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Beside the finances of one company, as on the web, where finance itself is a tab here.
          (
            Icons.account_tree_outlined,
            'nav.consolidation',
            'finance.view_consolidation',
            () => GroupsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.flag_outlined,
            'nav.insights',
            'dashboard.view',
            () => InsightsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.bookmark_border_rounded,
            'nav.decisions',
            'dashboard.view',
            () => DecisionsScreen(auth: widget.auth),
          ),
          (
            Icons.adjust_rounded,
            'nav.targets',
            'targets.view',
            () => TargetsScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      // One entry for the whole Legal & Compliance Center, directly under the overview, as on the web.
      // Its other pages are reached from inside it, by the navigation `LegalNav` draws at the top of
      // each. [_leadsTo] says where the entry leads for this reader.
      (
        'nav.groupCompliance',
        [
          (
            Icons.balance_rounded,
            'nav.legal',
            'legal.view',
            () => ControlTowerScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      (
        // The screens that answer "what should I do" rather than "what happened". Kept apart
        // from the overview, as the web keeps them, because an owner reaches for them at a
        // different moment.
        'nav.groupPlanning',
        [
          (
            Icons.account_balance_wallet_rounded,
            'nav.cashFlow',
            'finance.view',
            () => CashFlowScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.account_balance_wallet_rounded,
            'nav.budgets',
            'targets.view',
            () => BudgetsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.alt_route_rounded,
            'nav.whatIf',
            'finance.view',
            () => WhatIfScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.inventory_rounded,
            'nav.reorder',
            'inventory.view',
            () => ReorderScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.donut_large_rounded,
            'nav.abc',
            'dashboard.view',
            () => ConcentrationScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      (
        'nav.groupRecords',
        [
          (
            Icons.receipt_long_outlined,
            'nav.orders',
            'sales.view',
            () => OrdersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.people_alt_outlined,
            'nav.customers',
            'sales.view_customers',
            () => CustomersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.shopping_cart_outlined,
            'nav.purchases',
            'purchases.view',
            () => PurchaseOrdersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.local_shipping_outlined,
            'nav.suppliers',
            'purchases.view',
            () => SuppliersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.request_quote_outlined,
            'nav.invoices',
            'finance.view',
            () => InvoicesScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.account_balance_wallet_outlined,
            'nav.payments',
            'finance.view',
            () => PaymentsScreen(auth: widget.auth),
          ),
          (
            Icons.inventory_2_outlined,
            'nav.products',
            'products.view',
            () => ProductsScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Beside products, because that is what a brand is a grouping of. The web keeps it
          // under administration for permission reasons; §46's exception is for sensitive
          // administration, and a brand is a fact about what the owner sells.
          (
            Icons.label_outline_rounded,
            'nav.brands',
            'products.manage_brands',
            () => BrandsScreen(auth: widget.auth),
          ),
          (
            Icons.warehouse_outlined,
            'nav.stock',
            'inventory.view',
            // With no filters the screen draws no company label and, worse, sends no
            // company narrowing at all — so narrowing the sheet to one company still
            // showed every company's shelves. Both halves of note 2's first complaint.
            () => StockScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.local_shipping_rounded,
            'nav.deliveries',
            'inventory.view',
            () => DeliveriesScreen(auth: widget.auth),
          ),
        ],
      ),
      (
        'nav.groupTools',
        [
          // The assistant stays here as well as in every app bar: a reader looking for it in
          // a menu should find it where the web keeps it, not only where it follows them.
          (
            Icons.auto_awesome_outlined,
            'nav.assistant',
            'ai.use',
            () => AssistantScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.search_rounded,
            'nav.search',
            null,
            () => SearchScreen(auth: widget.auth, filters: widget.filters, pages: _named()),
          ),
          (
            Icons.summarize_outlined,
            'nav.reports',
            // What the server gates the reports catalogue on. Offered on `dashboard.view`
            // the entry appeared for readers who met a 403 the moment they opened it.
            'reports.view',
            () => ReportsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.folder_zip_outlined,
            'nav.exports',
            'reports.export',
            () => ExportsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.notifications_none_rounded,
            'nav.notifications',
            null,
            () => NotificationsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.functions_rounded,
            'nav.definitions',
            null,
            () => DefinitionsScreen(auth: widget.auth),
          ),
          // Beside "how figures work", because this is the other half of that question: what
          // in the mirror would make one of those figures wrong, and which figures. §46 names
          // Data Quality in its improve list, and the web-only exception it grants is for
          // sensitive administration — reading the findings writes nothing, starts nothing,
          // and contacts Odoo not at all. Gated on what the server gates the endpoint on.
          (
            Icons.rule_rounded,
            'nav.dataQuality',
            'admin.view_sync_health',
            () => DataQualityScreen(auth: widget.auth, filters: widget.filters),
          ),
          // How the reading of each Odoo account goes, and whether what is kept here says the same
          // as that Odoo.
          (
            Icons.sync_rounded,
            'nav.synchronisation',
            'admin.view_sync_health',
            () => AccountSyncScreen(auth: widget.auth),
          ),
          (
            Icons.compare_arrows_rounded,
            'reconciliation.title',
            'admin.view_sync_health',
            () => ComparisonScreen(auth: widget.auth),
          ),
          // Beside Data Quality, because it answers the question one layer further back: not
          // "what in the mirror is wrong" but "which Odoo account is this mirror of, and is
          // its key about to expire". It is also reachable through Settings, which is where
          // the rest of the administration lives; this entry exists because an expiring key
          // is time-bound and three taps is the wrong distance for it.
          //
          // Gated on both permissions the screen itself is gated on. The screen reads and
          // writes nothing — it cannot even reach the owner's Odoo server — so it is not the
          // sensitive administration §46 keeps off the handset.
          (
            Icons.hub_outlined,
            'nav.odooAccounts',
            'admin.manage_odoo',
            () => OdooAccountsScreen(auth: widget.auth),
          ),

          /*
           * V4-OPS's fault explorer. Here rather than only in Settings for the same reason as the
           * row above: a fault that is breaking somebody's screen right now is time-bound, and
           * three taps is the wrong distance for it.
           *
           * Unlike that row this screen can WRITE — it acknowledges, resolves or sets aside a fault
           * on this platform's own row — and that is deliberate. §46 keeps sensitive administration
           * off the handset, and a state and a note on our own error group is not that: nothing
           * here reaches outside, and triage is exactly the act somebody performs while standing in
           * a warehouse being told their screen is broken. Configuring a provider stays on the web.
           */
          (
            Icons.error_outline_rounded,
            'nav.errors',
            'admin.view_errors',
            () => ErrorsScreen(auth: widget.auth),
          ),
          (
            Icons.settings_outlined,
            'app.settings',
            null,
            () => SettingsScreen(auth: widget.auth, settings: widget.settings),
          ),
        ],
      ),
    ];

    // A screen the role cannot open is absent rather than present and refused, and a group
    // left with nothing in it takes its heading with it — the web navigation does the same.
    return [
      for (final (heading, entries) in groups)
        if ([for (final entry in entries) ?_leadsTo(entry)] case final own when own.isNotEmpty)
          (heading, own),
    ];
  }

  /// An entry as it is for this reader, or null where it is not theirs.
  ///
  /// The legal center is one entry for whoever may open any page of it. It leads to the first of those
  /// that is theirs, which for whoever may read the center is its overview, as the row says.
  _Entry? _leadsTo(_Entry entry) {
    final (icon, key, permission, _) = entry;
    if (key != 'nav.legal') return _allowed(permission) ? entry : null;

    return switch (_center) {
      null => null,
      LegalModule.overview => entry,
      final center => (icon, key, null, () => center.screen(widget.auth, widget.filters)),
    };
  }

  /// All there is beside an adviser's own page. Whatever else this app has would refuse them.
  (String, List<_Entry>) _forAnAdviser() => (
    'nav.groupTools',
    [
      (
        Icons.notifications_none_rounded,
        'nav.notifications',
        null,
        () => NotificationsScreen(auth: widget.auth, filters: widget.filters),
      ),
      (
        Icons.settings_outlined,
        'app.settings',
        null,
        () => SettingsScreen(auth: widget.auth, settings: widget.settings),
      ),
    ],
  );

  /// Two gates for an administration page, not one. `routes/api.php` wraps the whole
  /// `/admin` prefix in `permission:admin.view` and then puts the page's own key on the
  /// route inside it — its own comment says so — and this table stated only the second. A
  /// Manager holds `admin.view_sync_health` without `admin.view`, so Data Quality was
  /// offered to them and answered 403 the moment they opened it, with nothing on screen to
  /// say whether the page was broken or simply not theirs. Derived from the prefix once
  /// here rather than repeated on every admin row, so a new admin destination inherits it.
  bool _allowed(String? permission) {
    if (permission == null) return true;

    final user = widget.auth.user;
    // What an engagement opens to an adviser is opened in the pages of the legal center alone: the
    // figures it lets them read there do not make this app's own finance page theirs.
    if (user == null || user.fromOutside) return false;
    // Brands are named after products and kept under `/admin` all the same.
    if ((permission.startsWith('admin.') || permission == 'products.manage_brands') &&
        !user.can(_adminSection)) {
      return false;
    }

    return user.can(permission);
  }

  /// The page the app opens on, or nothing where one of the other tabs is that page.
  ///
  /// An adviser from outside starts at what they are engaged for. Somebody who works here and whose
  /// role has no dashboard starts where the web starts them: in the legal center where it is
  /// theirs, or else on the first page that is. Only a reader who may open nothing meets the
  /// dashboard's refusal.
  Widget? _home() {
    if (widget.auth.fromOutside) {
      return PortalScreen(auth: widget.auth, filters: widget.filters);
    }
    if (!_allowed('dashboard.view')) {
      if (_center == LegalModule.overview) {
        return LegalModule.overview.screen(widget.auth, widget.filters);
      }
      if (const ['sales.view', 'finance.view', 'inventory.view'].any(_allowed)) return null;

      for (final (_, entries) in _menu()) {
        for (final (_, key, permission, page) in entries) {
          // What everybody may open is nowhere to start.
          if (permission != null || key == 'nav.legal') return page();
        }
      }
    }

    return DashboardScreen(auth: widget.auth, filters: widget.filters);
  }

  void _openMore() {
    final strings = Strings.of(context);
    unawaited(widget.auth.recountWaiting());

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      // So many rows do not fit on a phone, so the sheet is draggable and scrolls inside
      // itself rather than clipping the last group off the bottom.
      isScrollControlled: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.75,
        minChildSize: 0.4,
        maxChildSize: 0.92,
        builder: (context, controller) => SafeArea(
          child: ListView(
            controller: controller,
            padding: const EdgeInsets.only(bottom: 8),
            children: [
              for (final (heading, entries) in _menu()) ...[
                Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(16, 14, 16, 4),
                  child: Text(
                    strings(heading),
                    style: Theme.of(context).textTheme.labelLarge
                        ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                  ),
                ),
                for (final (icon, labelKey, _, builder) in entries)
                  ListTile(
                    // Tighter than a default list row. More than thirty destinations at 71 points
                    // apiece is eight on a phone screen and a scroll for the rest; at 56 it
                    // is twelve, which is most of a group at a time.
                    //
                    // `dense: true` gives 48. `visualDensity: compact` then took 8 off it —
                    // its own `baseSizeAdjustment` — and the comment here accounted only for
                    // the first, so every row in this sheet measured 40.0, tile and InkWell
                    // alike, against the 44x44 docs/DESIGN_SYSTEM.md requires of a hit target
                    // on mobile. This is the only route to most of the app's destinations and
                    // the rows have no separator between them, so a mistap lands on the
                    // neighbouring one. `minTileHeight` keeps the density and restores the
                    // target; test/navigation_test.dart measures it.
                    dense: true,
                    visualDensity: VisualDensity.compact,
                    minTileHeight: 48,
                    minLeadingWidth: 24,
                    leading: UprightIcon(icon, size: 22),
                    title: Text(_destination(strings, labelKey)),
                    trailing: labelKey == 'nav.legal' ? _Waiting(widget.auth.legalWaiting) : null,
                    onTap: () {
                      Navigator.of(sheetContext).pop();
                      Navigator.of(this.context)
                          .push(MaterialPageRoute<void>(builder: (_) => builder()));
                    },
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  /// The tabs, the menu and what only Settings leads to by their names, in the words of this business
  /// where it has its own. The search does not find itself.
  List<NamedPage> _named() {
    final strings = Strings.of(context);
    NamedPage called(String key, String group, void Function(BuildContext context) open) {
      final own = _destination(strings, key);

      return NamedPage.called(
        strings,
        [key],
        within: [group],
        title: own == strings(key) ? null : own,
        open: open,
      );
    }

    void Function(BuildContext) to(Widget Function() page) =>
        (context) => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page()));
    final menu = _menu();
    // Two of them have a row of their own in the menu, under the same name.
    final inTheMenu = {
      for (final (_, entries) in menu)
        for (final (_, key, _, _) in entries) strings(key),
    };

    return [
      for (final (name, _, _, _) in _tabs())
        called(name, 'nav.groupAnalytics', (_) {
          Navigator.of(context).popUntil((route) => route.isFirst);
          setState(() => _tab = name);
        }),
      for (final (group, entries) in menu)
        for (final (_, key, _, page) in entries)
          if (key != 'nav.search') called(key, group, to(page)),
      for (final (_, name, _, page) in administrationPages(widget.auth))
        if (!inTheMenu.contains(strings(name))) called(name, 'settings.administration', to(page)),
    ];
  }

  /// The permission that reaches the administration section at all, whatever is inside it.
  static const String _adminSection = 'admin.view';

  /// How much larger than normal the reader has asked their text to be.
  static double _textScale(BuildContext context) => MediaQuery.textScalerOf(context).scale(12) / 12;

  /// The tabs: the name of each, its page and its two icons.
  List<(String, Widget, Widget, Widget)> _tabs() {
    // A tab the role cannot open is absent, as a row of the menu is.
    final tabs = <(String, Widget, Widget, Widget)>[
      if (_home() case final Widget home)
        (
          'nav.home',
          home,
          const Icon(Icons.space_dashboard_outlined),
          const Icon(Icons.space_dashboard_rounded),
        ),
      if (_allowed('sales.view'))
        (
          'nav.sales',
          SalesScreen(auth: widget.auth, filters: widget.filters),
          // Upright: mirrored, a line that rises becomes a line that falls, over a tab
          // that opens charts still plotting time from left to right.
          const UprightIcon(Icons.trending_up_outlined),
          const UprightIcon(Icons.trending_up_rounded),
        ),
      if (_allowed('finance.view'))
        (
          'nav.finance',
          FinanceScreen(auth: widget.auth, filters: widget.filters),
          const Icon(Icons.account_balance_outlined),
          const Icon(Icons.account_balance_rounded),
        ),
      if (_allowed('inventory.view'))
        (
          'nav.inventory',
          InventoryScreen(auth: widget.auth, filters: widget.filters),
          const Icon(Icons.inventory_outlined),
          const Icon(Icons.inventory_rounded),
        ),
    ];

    return tabs;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tabs = _tabs();
    final index = max(0, tabs.indexWhere((tab) => tab.$1 == _tab));

    return Scaffold(
      body: IndexedStack(index: index, children: [for (final tab in tabs) tab.$2]),
      bottomNavigationBar: NavigationBar(
        // The bar is a fixed 80 high by default, and at the text sizes this product's
        // readers actually use that clipped the labels: "Dashboard" wrapped to a second line
        // and the second line was drawn below the bar, so the bottom of the app read as
        // broken. The height follows the reader's text instead, to a ceiling, because a bar
        // that keeps growing eventually eats the screen it is meant to navigate.
        height: 80 * _textScale(context).clamp(1.0, 1.8),
        selectedIndex: index,
        onDestinationSelected: (chosen) =>
            chosen == tabs.length ? _openMore() : setState(() => _tab = tabs[chosen].$1),
        destinations: [
          for (final (name, _, icon, selected) in tabs)
            NavigationDestination(icon: icon, selectedIcon: selected, label: strings(name)),
          NavigationDestination(
            icon: const Icon(Icons.more_horiz_rounded),
            label: strings('nav.more'),
          ),
        ],
      ),
    );
  }
}

/// How much waits behind an entry of the menu. Nothing is drawn where nothing waits: a nought would
/// only be one more thing to read.
class _Waiting extends StatelessWidget {
  const _Waiting(this.count);

  final ValueListenable<int?> count;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ValueListenableBuilder<int?>(
      valueListenable: count,
      builder: (context, held, _) {
        final waiting = held ?? 0;
        if (waiting <= 0) return const SizedBox.shrink();

        return DecoratedBox(
          decoration: BoxDecoration(
            border: Border.all(color: theme.colorScheme.outlineVariant),
            borderRadius: BorderRadius.circular(6),
          ),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 1),
            child: Text(
              isolated(waiting > 99 ? '99+' : '$waiting'),
              style: theme.textTheme.labelLarge,
              semanticsLabel: Strings.of(context).plural('nav.waiting', waiting),
            ),
          ),
        );
      },
    );
  }
}
