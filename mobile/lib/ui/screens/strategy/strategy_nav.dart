/// The strategic center's own navigation: a center's, over the pages of its pieces, with the search of
/// what one company has on record in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../center/center_nav.dart';
import '../center/purposes.dart';
import '../named_pages.dart';
import '../search_screen.dart';
import 'strategy_links.dart';
import 'strategy_modules.dart';

class StrategyNav extends StatelessWidget {
  const StrategyNav({
    super.key,
    required this.current,
    required this.auth,
    required this.filters,
    this.marks = const [],
    this.isNamedAbove = false,
  });

  final StrategyModule current;
  final AuthController auth;
  final FiltersController filters;

  /// What else is chosen for the page, as signs in this row.
  final List<Widget> marks;

  /// The head calls the page by its own name, and not by that of a record.
  final bool isNamedAbove;

  @override
  Widget build(BuildContext context) => CenterNav(
    center: strategyCenter,
    // A record is read under the page it was opened from.
    current: entryOf(current),
    auth: auth,
    filters: filters,
    purpose: purposeOf(Strings.of(context), current, under: entryOf(current)),
    marks: marks,
    isNamedAbove: isNamedAbove && current.isEntry,
    search: (
      label: 'strategy.web.search.label',
      page: () => SearchScreen(auth: auth, filters: filters, within: strategySearch(auth, filters)),
    ),
  );
}

/// The entry of the navigation a page is, or stands behind.
StrategyModule entryOf(StrategyModule page) =>
    page.isEntry ? page : entryOf(strategyModule(page.behind!)!);

/// The search inside the center: its pages by name, and what the company in view has on record.
SearchOfACenter strategySearch(AuthController auth, FiltersController filters) => SearchOfACenter(
  hint: 'strategy.web.search.hint',
  ask: (term) async {
    // Whoever is looking for a word asks about one company. Several are read one at a time.
    final view = filters.strategy;
    final company = view.companyFor(filters.companyIds);
    if (company == null || !view.isOpenFor(company)) return null;

    return StrategyViewRepository(StrategyDesk.ofCompany(auth.api, idOf(company['id'])))
        .search(term);
  },
  leadsTo: (context, link) => strategyLink(context, link, auth: auth, filters: filters) != null,
  notAsked: 'strategy.phone.oneCompanySearched',
  pages: (context) => pagesOfStrategy(context, auth, filters, inside: true),
);

/// The pages of the center by name, for the search inside it and for the one over everything.
List<NamedPage> pagesOfStrategy(
  BuildContext context,
  AuthController auth,
  FiltersController filters, {
  required bool inside,
}) => strategyCenter.named(
  context,
  auth,
  filters,
  inside: inside,
  behind: {
    for (final page in strategyPages)
      if (!page.isEntry && !page.address.contains(':')) page.address: [page.label],
  },
  link: (address) => strategyLink(context, address, auth: auth, filters: filters),
);
