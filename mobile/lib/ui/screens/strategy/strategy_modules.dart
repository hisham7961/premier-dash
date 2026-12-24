/// The Strategic Intelligence Center out of the lists of its pieces.
///
/// The app's menu holds one entry for all of it. A piece lists its pages in `pages/<piece>.dart`, and
/// nowhere else on the phone but for their addresses in `models/strategy_pages.dart`:
///
/// ```dart
/// const knowPages = <StrategyModule>[
///   StrategyModule('strategy.brands', piece: 'know', name: 'brands', group: StrategyGroup.business,
///       takes: {StrategyFilter.country}, opens: _brands),
///   StrategyModule('strategy.brand', piece: 'know', name: 'brand', behind: 'strategy.brands', opens: _brand),
/// ];
///
/// Widget _brands(AuthController auth, FiltersController filters, Map<String, String> at) =>
///     BrandsScreen(auth: auth, filters: filters);
/// Widget _brand(AuthController auth, FiltersController filters, Map<String, String> at) =>
///     BrandScreen(auth: auth, filters: filters, id: int.parse(at['brand']!));
/// ```
///
/// Ids, names, groups and what a page takes are the web's (`resources/js/lib/strategy/pages`), and
/// `strategy_frame_test.dart` holds the two to each other. Whose a page is, the server says by its id.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/records.dart' show SessionUser;
import '../../../models/strategy_pages.dart';
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../center/center.dart';
import 'pages/board.dart';
import 'pages/chances.dart';
import 'pages/cso.dart';
import 'pages/fetch.dart';
import 'pages/group.dart';
import 'pages/guard.dart';
import 'pages/know.dart';
import 'pages/look.dart';
import 'pages/markets.dart';
import 'pages/office.dart';
import 'pages/plans.dart';
import 'pages/presence.dart';
import 'pages/rivals.dart';
import 'pages/spend.dart';
import 'pages/web.dart';

/// The groups of the center, in the order it draws them. One with nothing to open is not drawn.
enum StrategyGroup {
  overview,
  business,
  market,
  opportunities,
  autopilot,
  executive,
  administration,
}

/// Whom a page is about: one company, a company or several beside one another, several and nothing
/// else, or the installation.
enum About { company, either, group, center }

/// The pages in the order they stand in their groups, by name, on the web as here (`sitemap.js`). One
/// that is not named comes last in its group.
const sitemap = <StrategyGroup, List<String>>{
  StrategyGroup.overview: ['tower', 'portfolio', 'health', 'coverage', 'briefing'],
  StrategyGroup.business: ['onboarding', 'knowledge', 'assets', 'brands'],
  StrategyGroup.market: [
    'research',
    'finds',
    'expansion',
    'markets',
    'gaps',
    'competitors',
    'comparisons',
    'changes',
    'presence',
    'channels',
    'reputation',
    'brandScore',
    'watchlists',
  ],
  StrategyGroup.opportunities: [
    'pipeline',
    'papers',
    'partners',
    'plans',
    'objectives',
    'initiatives',
    'analyses',
    'capitalOptions',
  ],
  StrategyGroup.autopilot: ['guardians', 'incidents', 'forecasts', 'remediation'],
  StrategyGroup.executive: ['warRoom', 'decisions', 'office', 'briefings', 'accountability'],
  StrategyGroup.administration: ['workspace', 'officer', 'sources', 'budget', 'settings'],
};

/// Makes the screen of a page. [at] is what its address leaves open and what a link asks for besides, by
/// name: `{'brand': '12', 'tab': 'offers'}`. Opened out of the menu it holds nothing.
typedef OpensAPage = Widget Function(
  AuthController auth,
  FiltersController filters,
  Map<String, String> at,
);

/// The number of a record a link names. Null where it names none.
int? numberIn(Map<String, String> at, String name) => int.tryParse(at[name] ?? '');

class StrategyModule implements CenterPage<StrategyGroup> {
  const StrategyModule(
    this.page, {
    required this.piece,
    required this.name,
    StrategyGroup? group,
    this.behind,
    this.about = About.company,
    this.takes = const {},
    required this.opens,
  }) : _group = group,
       assert((group == null) != (behind == null), 'an entry of the navigation, or behind one');

  @override
  final String page;
  final String piece;
  final String name;
  final StrategyGroup? _group;

  /// The page it stands behind: a record, or a further part of it that is found by its name.
  final String? behind;
  final About about;

  /// Which filters its answers follow. No other is offered on it or sent by it.
  final Set<StrategyFilter> takes;
  final OpensAPage opens;

  bool get isEntry => _group != null;

  @override
  StrategyGroup get group => _group ?? strategyModule(behind!)!.group;

  @override
  String get address => strategyAddresses[page]!;

  @override
  String get label => 'strategy.$piece.pages.$name';

  @override
  Widget screen(AuthController auth, FiltersController filters) => opens(auth, filters, const {});
}

/// Every page of the center this app has.
List<StrategyModule> get strategyPages => pagesOfATest ?? _pages;

/// Stands in for the list while the frame is tested, which is about any page and no piece's own.
@visibleForTesting
List<StrategyModule>? pagesOfATest;

const _pages = <StrategyModule>[
  ...webPages,
  ...fetchPages,
  ...spendPages,
  ...knowPages,
  ...lookPages,
  ...presencePages,
  ...rivalsPages,
  ...marketsPages,
  ...chancesPages,
  ...guardPages,
  ...plansPages,
  ...groupPages,
  ...boardPages,
  ...officePages,
  ...csoPages,
];

/// The pages of the center that stay on the web, by id, each with its reason: forms of administration
/// and nothing else.
const strategyWebOnly = <String, String>{};

StrategyModule? strategyModule(String page) =>
    strategyPages.where((one) => one.page == page).firstOrNull;

/// The center its navigation, its frame and its search are made of.
PagesCenter<StrategyGroup, StrategyModule> get strategyCenter => PagesCenter(
  entry: 'nav.strategy',
  title: 'strategy.web.title',
  groupLabels: 'strategy.web.groups',
  groups: StrategyGroup.values,
  pages: inOrder([
    for (final page in strategyPages)
      if (page.isEntry) page,
  ]),
);

/// Pages in the order of the [sitemap].
List<StrategyModule> inOrder(List<StrategyModule> pages) => [
  for (final MapEntry(key: group, value: names) in sitemap.entries) ...[
    for (final name in names) ...pages.where((page) => page.group == group && page.name == name),
    ...pages.where((page) => page.group == group && !names.contains(page.name)),
  ],
];

/// The page an address is of, with what stands in the places it leaves open. One that is written out
/// comes before one that takes a number there. Null where this app has no such page.
({StrategyModule module, Map<String, String> at})? strategyPageAt(String path) {
  final said = Uri(path: path).pathSegments.where((part) => part.isNotEmpty).toList();
  ({StrategyModule module, Map<String, String> at})? found;

  for (final module in strategyPages) {
    final written = module.address.split('/').where((part) => part.isNotEmpty).toList();
    if (written.length != said.length) continue;
    final at = <String, String>{};
    final fits = [
      for (final (index, part) in written.indexed)
        if (part.startsWith(':'))
          (at[part.substring(1)] = said[index]).isNotEmpty
        else
          part == said[index],
    ].every((one) => one);
    if (fits && (found == null || at.length < found.at.length)) found = (module: module, at: at);
  }

  return found;
}

/// The page the one entry of the menu leads to: the control tower where it is theirs, or else the first
/// page of the center that is. Null for whoever may open none.
StrategyModule? wayIntoStrategy(SessionUser? reader) => strategyCenter.wayIn(reader);
