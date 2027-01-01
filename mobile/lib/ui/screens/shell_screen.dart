/// The frame of the app: four places under the thumb, and beside them the map of the whole house.
///
/// Four, because a bottom bar with six is a bar nobody can hit. Everything there is, the four included, stands on the
/// map, and is found there by its name.
library;

import 'dart:async';
import 'dart:math' show max;

import 'package:flutter/foundation.dart' show ValueListenable, setEquals;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart' show companyScopeControlVisible;
import '../widgets/company_switch.dart';
import '../widgets/own_page.dart';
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
import 'legal/legal_pages.dart' show pagesOfTheCenter;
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
import 'enterprise/enterprise_modules.dart' show EnterpriseModule, wayIntoEnterprise;
import 'enterprise/enterprise_nav.dart' show pagesOfEnterprise;
import 'strategy/strategy_modules.dart';
import 'strategy/strategy_nav.dart' show pagesOfStrategy;
import 'workforce/workforce_modules.dart';
import 'workforce/workforce_nav.dart' show pagesOfWorkforce;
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

/// An entry of the shell: its icon, its name, the id of its page, and what it opens.
/// The search is no page of the table and has none.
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
    widget.auth.legalWaiting.addListener(_onTerminology);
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

    final reader = widget.auth.user;
    if (reader == null || reader.fromOutside) return;
    widget.filters.setCanCombine(reader.can('reports.view_combined'));
    widget.filters.keptTwice = reader.companiesKeptTwice;
    // A company that was taken away is chosen no longer, and one that was given can be.
    final held = {for (final company in reader.companies) company.id};
    if (held.isNotEmpty && !setEquals(held, {for (final one in widget.filters.available) one.id})) {
      widget.filters.setAvailable(reader.companies, landing: reader.selectedCompanyIds);
    }
  }

  @override
  void dispose() {
    widget.auth.removeListener(_onReader);
    widget.auth.terminology.removeListener(_onTerminology);
    widget.auth.legalWaiting.removeListener(_onTerminology);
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
      // What is held for named companies only depends on which are chosen.
      await widget.auth.choseCompanies();
    }());
  }

  /// The words of this business came, or what waits in the legal center was counted anew.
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
    widget.filters.keptTwice = user?.companiesKeptTwice ?? const [];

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
  LegalModule? get _center => widget.auth.fromOutside ? null : wayIntoTheCenter(widget.auth.user);

  /// The first page of the strategic center that is theirs.
  StrategyModule? get _strategy =>
      widget.auth.fromOutside ? null : wayIntoStrategy(widget.auth.user);

  /// The first page of the workforce center that is theirs.
  WorkforceModule? get _workforce =>
      widget.auth.fromOutside ? null : wayIntoWorkforce(widget.auth.user);

  /// The first page of the connectivity center that is theirs.
  EnterpriseModule? get _enterprise =>
      widget.auth.fromOutside ? null : wayIntoEnterprise(widget.auth.user);

  /// Everything that is not one of the four tabs, under the web's groups in the web's order, so that
  /// a reader who has learned one client has learned the other, and of that what this reader may open.
  List<(String, List<_Entry>)> _menu() {
    if (widget.auth.fromOutside) return [_forAnAdviser()];

    final groups = <(String, List<_Entry>)>[
      (
        'nav.groupAnalytics',
        [
          (
            Signs.home,
            'nav.dashboards',
            'dashboards',
            () => DashboardsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.insight,
            'nav.statistics',
            'statistics',
            () => StatisticsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.insight,
            'nav.explorer',
            'explorer',
            () => ExplorerScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.trendUp,
            'nav.outlook',
            'outlook',
            () => OutlookScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Recurring revenue sits with the overview screens, as it does on the web, and
          // directly after sales: it answers the same question about a different book.
          (
            Signs.sync,
            'nav.subscriptions',
            'subscriptions',
            () => SubscriptionsScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Beside the finances of one company, as on the web, where finance itself is a tab here.
          (
            Signs.tree,
            'nav.consolidation',
            'consolidation',
            () => GroupsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.flag,
            'nav.insights',
            'insights',
            () => InsightsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.bookmark,
            'nav.decisions',
            'decisions',
            () => DecisionsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.picked,
            'nav.targets',
            'targets',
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
            Signs.scale,
            'nav.legal',
            'legal.overview',
            () => ControlTowerScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      // One entry for the whole Strategic Intelligence Center too, for the same reason.
      (
        'nav.groupStrategy',
        [
          if (_strategy case final way?)
            (Signs.radar, 'nav.strategy', way.page, () => way.screen(widget.auth, widget.filters)),
        ],
      ),
      // And one for who works on all of it: the employees that are not people, and the people beside them.
      (
        'nav.groupWorkforce',
        [
          if (_workforce case final way?)
            (Signs.robot, 'nav.workforce', way.page, () => way.screen(widget.auth, widget.filters)),
        ],
      ),
      // One entry for every system the companies work with, and what those tell together.
      (
        'nav.groupEnterprise',
        [
          if (_enterprise case final way?)
            (
              Signs.network,
              'nav.enterprise',
              way.page,
              () => way.screen(widget.auth, widget.filters),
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
            Signs.wallet,
            'nav.cashFlow',
            'cash-flow',
            () => CashFlowScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.wallet,
            'nav.budgets',
            'budgets',
            () => BudgetsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.fork,
            'nav.whatIf',
            'what-if',
            () => WhatIfScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.stock,
            'nav.reorder',
            'reorder',
            () => ReorderScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.pie,
            'nav.abc',
            'abc',
            () => ConcentrationScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      (
        'nav.groupRecords',
        [
          (
            Signs.receipt,
            'nav.orders',
            'orders',
            () => OrdersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.people,
            'nav.customers',
            'customers',
            () => CustomersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.cart,
            'nav.purchases',
            'purchase-orders',
            () => PurchaseOrdersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.truck,
            'nav.suppliers',
            'suppliers',
            () => SuppliersScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.quote,
            'nav.invoices',
            'invoices',
            () => InvoicesScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.wallet,
            'nav.payments',
            'payments',
            () => PaymentsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.box,
            'nav.products',
            'products',
            () => ProductsScreen(auth: widget.auth, filters: widget.filters),
          ),
          // Beside products, because that is what a brand is a grouping of. The web keeps it
          // under administration for permission reasons; §46's exception is for sensitive
          // administration, and a brand is a fact about what the owner sells.
          (Signs.tag, 'nav.brands', 'admin.brands', () => BrandsScreen(auth: widget.auth)),
          (
            Signs.warehouse,
            'nav.stock',
            'stock',
            // With no filters the screen draws no company label and, worse, sends no
            // company narrowing at all — so narrowing the sheet to one company still
            // showed every company's shelves. Both halves of note 2's first complaint.
            () => StockScreen(auth: widget.auth, filters: widget.filters),
          ),
          (Signs.truck, 'nav.deliveries', 'deliveries', () => DeliveriesScreen(auth: widget.auth)),
        ],
      ),
      (
        'nav.groupTools',
        [
          // The assistant stays here as well as in every app bar: a reader looking for it in
          // a menu should find it where the web keeps it, not only where it follows them.
          (
            Signs.sparkle,
            'nav.assistant',
            'assistant',
            () => AssistantScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.search,
            'nav.search',
            null,
            () => SearchScreen(auth: widget.auth, filters: widget.filters, pages: _named()),
          ),
          (
            Signs.paper,
            'nav.reports',
            'reports',
            () => ReportsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.archive,
            'nav.exports',
            'exports',
            () => ExportsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Signs.bell,
            'nav.notifications',
            'notifications',
            () => NotificationsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (Signs.sum, 'nav.definitions', 'definitions', () => DefinitionsScreen(auth: widget.auth)),
          // Beside "how figures work", because this is the other half of that question: what
          // in the mirror would make one of those figures wrong, and which figures. §46 names
          // Data Quality in its improve list, and the web-only exception it grants is for
          // sensitive administration — reading the findings writes nothing, starts nothing,
          // and contacts Odoo not at all.
          (
            Signs.rules,
            'nav.dataQuality',
            'admin.dataQuality',
            () => DataQualityScreen(auth: widget.auth, filters: widget.filters),
          ),
          // How the reading of each Odoo account goes, and whether what is kept here says the same
          // as that Odoo.
          (
            Signs.sync,
            'nav.synchronisation',
            'admin.sync',
            () => AccountSyncScreen(auth: widget.auth),
          ),
          (
            Signs.swap,
            'reconciliation.title',
            'admin.reconciliation',
            () => ComparisonScreen(auth: widget.auth),
          ),
          // Beside Data Quality, because it answers the question one layer further back: not
          // "what in the mirror is wrong" but "which Odoo account is this mirror of, and is
          // its key about to expire". It is also reachable through Settings, which is where
          // the rest of the administration lives; this entry exists because an expiring key
          // is time-bound and three taps is the wrong distance for it.
          //
          // The screen reads and writes nothing — it cannot even reach the owner's Odoo server — so it is not the
          // sensitive administration §46 keeps off the handset.
          (
            Signs.network,
            'nav.odooAccounts',
            'admin.odoo',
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
          (Signs.alert, 'nav.errors', 'admin.errors', () => ErrorsScreen(auth: widget.auth)),
          (
            Signs.settings,
            'app.settings',
            'settings',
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
    final (icon, key, page, _) = entry;
    if (key != 'nav.legal') return page == null || _isOpen(page) ? entry : null;

    return switch (_center) {
      null => null,
      LegalModule.overview => entry,
      final center => (icon, key, center.page, () => center.screen(widget.auth, widget.filters)),
    };
  }

  /// All there is beside an adviser's own page. Whatever else this app has would refuse them.
  (String, List<_Entry>) _forAnAdviser() => (
    'nav.groupTools',
    [
      (
        Signs.bell,
        'nav.notifications',
        'notifications',
        () => NotificationsScreen(auth: widget.auth, filters: widget.filters),
      ),
      (
        Signs.settings,
        'app.settings',
        'settings',
        () => SettingsScreen(auth: widget.auth, settings: widget.settings),
      ),
    ],
  );

  bool _isOpen(String page) => widget.auth.user?.opens(page) ?? false;

  /// A page of the menu, for as long as it is this reader's.
  Widget _own(String? id, String name, Widget page) =>
      id == null ? page : OwnPage(auth: widget.auth, page: id, called: name, child: page);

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
    if (!_isOpen('dashboard')) {
      if (_center == LegalModule.overview) {
        return LegalModule.overview.screen(widget.auth, widget.filters);
      }
      if (const ['sales', 'finance', 'inventory'].any(_isOpen)) return null;

      for (final (_, entries) in _menu()) {
        for (final (_, _, id, page) in entries) {
          // What everybody may open is nowhere to start.
          if (id != null && !_ofEverybody.contains(id)) return page();
        }
      }
    }

    return DashboardScreen(auth: widget.auth, filters: widget.filters);
  }

  /// The map of the house: the places of the bar, each center as a block of its colour, and every page under the name of
  /// its group. What is typed at its foot finds the pages inside the centers as well, and goes on into the records.
  void _openMap() {
    final strings = Strings.of(context);
    unawaited(widget.auth.recountWaiting());
    final tabs = _tabs();
    final open = tabs[max(0, tabs.indexWhere((tab) => tab.$1 == _tab))].$1;

    openWays<void>(
      context,
      title: strings('nav.map'),
      about: strings('nav.hereNow', {'place': strings(open)}),
      isFound: !widget.auth.fromOutside,
      says: strings('nav.mapFind'),
      finds: _found,
      groups: (sheet) => [
        // A bar with one place has it under the thumb already: the map names what stands beside it.
        if (tabs.length > 1)
          (
            '',
            [
              for (final (name, _, sign) in tabs)
                Way(
                  strings(name),
                  sign: sign,
                  isPlace: true,
                  isHere: name == open,
                  tint: switch (name) {
                    'nav.sales' => (hues) => hues.orchid,
                    'nav.finance' => (hues) => hues.azure,
                    'nav.inventory' => (hues) => hues.amber,
                    _ => (hues) => hues.violet,
                  },
                  onTap: () {
                    Navigator.of(sheet).pop();
                    _toTab(name);
                  },
                ),
            ],
          ),
        for (final (heading, entries) in _menu())
          (
            strings(heading),
            [
              for (final (icon, key, id, page) in entries)
                Way(
                  _destination(strings, key),
                  sign: icon,
                  end: key == 'nav.legal' ? _Waiting(widget.auth.legalWaiting) : null,
                  hue: switch (key) {
                    'nav.legal' => (hues) => hues.mute,
                    'nav.strategy' => (hues) => hues.teal,
                    'nav.workforce' => (hues) => hues.sky,
                    'nav.enterprise' => (hues) => hues.petrol,
                    _ => null,
                  },
                  center: _areaOf(heading),
                  tint: _tintOf(key, heading),
                  onTap: () {
                    Navigator.of(sheet).pop();
                    _goTo(CenterLight(_areaOf(heading), child: _own(id, key, page())));
                  },
                ),
            ],
          ),
      ],
    );
  }

  /// The pages that are called by [words], those inside the centers too, and the way into the records with the same words.
  List<Way> _found(BuildContext sheet, String words) {
    final strings = Strings.of(context);
    // Where a page opens: beside what stands there, in a window that has room for two.
    final from = _pages.currentContext ?? context;
    void go(void Function() open) {
      Navigator.of(sheet).pop();
      open();
    }

    // Each center with the sign and the colour it has on the map.
    final centers = <(List<NamedPage>, IconData?, HueStep Function(Spectrum hues)?)>[
      (_named(), null, null),
      (
        pagesOfTheCenter(context, widget.auth, widget.filters, inside: false),
        Signs.scale,
        (hues) => hues.mute,
      ),
      (
        pagesOfStrategy(context, widget.auth, widget.filters, inside: false),
        Signs.radar,
        (hues) => hues.teal,
      ),
      (
        pagesOfWorkforce(context, widget.auth, widget.filters, inside: false),
        Signs.robot,
        (hues) => hues.sky,
      ),
      (
        pagesOfEnterprise(context, widget.auth, widget.filters, inside: false),
        Signs.network,
        (hues) => hues.petrol,
      ),
    ];
    final looks = {
      for (final (pages, sign, hue) in centers)
        for (final page in pages) page: (page.sign ?? sign ?? Signs.layers, hue),
    };

    return [
      for (final page in pagesCalled(looks.keys, words).take(12))
        Way(
          page.title,
          sign: looks[page]!.$1,
          tint: looks[page]!.$2,
          within: page.within,
          onTap: () => go(() => page.open(from)),
        ),
      Way(
        strings('nav.inRecords', {'term': words}),
        sign: Signs.search,
        onTap: () => go(
          () => openPage<void>(
            from,
            SearchScreen(auth: widget.auth, filters: widget.filters, pages: _named(), term: words),
          ),
        ),
      ),
    ];
  }

  /// The matter of a page of the map, as the hue of its sign: sold, in hand, people, goods, owed.
  static HueStep Function(Spectrum hues) _tintOf(String page, String group) => switch (page) {
    'nav.orders' || 'nav.subscriptions' || 'nav.targets' => (hues) => hues.violet,
    'nav.customers' || 'nav.suppliers' => (hues) => hues.orchid,
    'nav.invoices' ||
    'nav.payments' ||
    'nav.cashFlow' ||
    'nav.budgets' ||
    'nav.consolidation' => (hues) => hues.azure,
    'nav.products' ||
    'nav.brands' ||
    'nav.stock' ||
    'nav.deliveries' ||
    'nav.purchases' ||
    'nav.reorder' => (hues) => hues.amber,
    _ => switch (group) {
      'nav.groupTools' => (hues) => hues.mute,
      _ => (hues) => hues.teal,
    },
  };

  final _panes = GlobalKey();

  /// Whose light the pages of a group of the menu stand in.
  static HouseCenter _areaOf(String group) => switch (group) {
    'nav.groupCompliance' => HouseCenter.legal,
    'nav.groupStrategy' => HouseCenter.strategy,
    'nav.groupWorkforce' => HouseCenter.workforce,
    'nav.groupEnterprise' => HouseCenter.enterprise,
    'nav.groupPlanning' => HouseCenter.plans,
    'nav.groupRecords' => HouseCenter.sales,
    'nav.groupTools' => HouseCenter.tools,
    _ => HouseCenter.overview,
  };

  /// A page of the menu takes the place of the list, and not of what stands beside it.
  void _goTo(Widget page) {
    final from = Panes.fromOf(_panes.currentContext) ?? Navigator.of(context);
    from.push(MaterialPageRoute<void>(builder: (_) => page));
  }

  /// The tabs, the menu and what only Settings leads to by their names, in the words of this business
  /// where it has its own. The search does not find itself.
  List<NamedPage> _named() {
    final strings = Strings.of(context);
    NamedPage called(
      IconData sign,
      String key,
      String group,
      void Function(BuildContext context) open,
    ) {
      final own = _destination(strings, key);

      return NamedPage.called(
        strings,
        [key],
        within: [group],
        title: own == strings(key) ? null : own,
        sign: sign,
        open: open,
      );
    }

    void Function(BuildContext) to(Widget Function() page) =>
        (context) => openPage<void>(context, page());
    final menu = _menu();
    // Two of them have a row of their own in the menu, under the same name.
    final inTheMenu = {
      for (final (_, entries) in menu)
        for (final (_, key, _, _) in entries) strings(key),
    };

    return [
      for (final (name, _, sign) in _tabs())
        called(sign, name, 'nav.groupAnalytics', (_) => _toTab(name)),
      for (final (group, entries) in menu)
        for (final (sign, key, id, page) in entries)
          if (key != 'nav.search') called(sign, key, group, to(() => _own(id, key, page()))),
      for (final (sign, name, _, page) in administrationPages(widget.auth))
        if (!inTheMenu.contains(strings(name)))
          called(sign, name, 'settings.administration', to(page)),
    ];
  }

  /// The pages of every account, whatever their role.
  static const _ofEverybody = {'notifications', 'definitions', 'settings'};

  /// A tab from wherever the reader is: what lies over it is put away.
  void _toTab(String name) {
    Navigator.of(context).popUntil((route) => route.isFirst);
    Panes.fromOf(_panes.currentContext)?.popUntil((route) => route.isFirst);
    setState(() => _tab = name);
  }

  /// The tabs: the name of each, its page and its icon.
  List<(String, Widget, IconData)> _tabs() {
    // A tab the role cannot open is absent, as a row of the menu is.
    return <(String, Widget, IconData)>[
      if (_home() case final Widget home) ('nav.home', home, Signs.home),
      if (_isOpen('sales'))
        ('nav.sales', SalesScreen(auth: widget.auth, filters: widget.filters), Signs.trendUp),
      if (_isOpen('finance'))
        ('nav.finance', FinanceScreen(auth: widget.auth, filters: widget.filters), Signs.bank),
      if (_isOpen('inventory'))
        ('nav.inventory', InventoryScreen(auth: widget.auth, filters: widget.filters), Signs.stock),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tabs = _tabs();
    final index = max(0, tabs.indexWhere((tab) => tab.$1 == _tab));

    // What waits in the legal center is told from every place of the app, as the rail tells it on the web.
    final waiting = _center == null ? 0 : widget.auth.legalWaiting.value ?? 0;
    final places = <Place>[
      for (final (name, _, sign) in tabs) (name: strings(name), sign: sign, count: 0),
      (name: strings('nav.more'), sign: Signs.more, count: waiting),
    ];
    void choose(int chosen) => chosen == tabs.length ? _openMap() : _toTab(tabs[chosen].$1);
    final pages = IndexedStack(
      key: _pages,
      index: index,
      children: [
        for (final (name, page, _) in tabs)
          CenterLight(switch (name) {
            'nav.sales' => HouseCenter.sales,
            'nav.finance' => HouseCenter.finance,
            'nav.inventory' => HouseCenter.stock,
            _ => HouseCenter.overview,
          }, child: page),
      ],
    );
    final mayAsk = _isOpen('assistant') && !widget.auth.fromOutside;
    void ask() =>
        openPage<void>(context, AssistantScreen(auth: widget.auth, filters: widget.filters));
    // An adviser from outside reads for one engagement at a time and chooses among no companies.
    Widget besideTheCompanies(Widget Function({required bool switches}) places) =>
        ListenableBuilder(
          listenable: widget.filters,
          builder: (context, _) =>
              places(switches: companyScopeControlVisible(widget.filters.available)),
        );

    if (MediaQuery.sizeOf(context).width >= Panes.from) {
      return Scaffold(
        body: Row(
          children: [
            besideTheCompanies(
              ({required switches}) => Dock(
                places: places,
                chosen: index,
                onChoose: choose,
                beside: switches ? CompanySwitch(filters: widget.filters, isWide: true) : null,
                ask: mayAsk ? AskDisc(says: strings('nav.assistant'), onTap: ask, size: 56) : null,
              ),
            ),
            Expanded(
              child: MediaQuery.removePadding(
                context: context,
                removeLeft: Directionality.of(context) == TextDirection.ltr,
                removeRight: Directionality.of(context) == TextDirection.rtl,
                child: CompaniesAtHand(
                  child: HeadOfPlaces(
                    whose: null,
                    hasAsk: mayAsk,
                    child: Panes(key: _panes, child: pages),
                  ),
                ),
              ),
            ),
          ],
        ),
      );
    }

    return Scaffold(
      extendBody: true,
      body: Builder(
        // What a tab lays at the foot of its page stands over the bar, as its list ends over it.
        builder: (context) => MediaQuery(
          data: MediaQuery.of(context).copyWith(viewPadding: MediaQuery.paddingOf(context)),
          child: CompaniesAtHand(
            child: besideTheCompanies(
              ({required switches}) => HeadOfPlaces(
                whose: switches
                    ? (title) => CompanySwitch(filters: widget.filters, title: title)
                    : null,
                hasAsk: mayAsk,
                child: pages,
              ),
            ),
          ),
        ),
      ),
      bottomNavigationBar: PlaceBar(
        places: places,
        chosen: index,
        onChoose: choose,
        beside: mayAsk ? AskDisc(says: strings('nav.assistant'), onTap: ask) : null,
      ),
    );
  }

  /// The tabs keep what is on them when the window grows from a phone's to a wide one.
  final _pages = GlobalKey();
}

/// How much waits behind an entry of the menu.
class _Waiting extends StatelessWidget {
  const _Waiting(this.count);

  final ValueListenable<int?> count;

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<int?>(
    valueListenable: count,
    builder: (context, held, _) =>
        WaitingCount(held ?? 0, says: Strings.of(context).plural('nav.waiting', held ?? 0)),
  );
}
