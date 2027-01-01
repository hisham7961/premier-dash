/// The workforce center's own navigation: a center's, over the pages of its pieces, with the search of what
/// the office in view has on record.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workforce/workforce_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../center/center_nav.dart';
import '../center/purposes.dart';
import '../legal/legal_links.dart';
import '../named_pages.dart';
import '../search_screen.dart';
import 'workforce_links.dart';
import 'workforce_modules.dart';

class WorkforceNav extends StatelessWidget {
  const WorkforceNav({
    super.key,
    required this.current,
    required this.auth,
    required this.filters,
    this.marks = const [],
    this.isNamedAbove = false,
  });

  final WorkforceModule current;
  final AuthController auth;
  final FiltersController filters;

  /// What else is chosen for the page, as signs in this row.
  final List<Widget> marks;

  /// The head calls the page by its own name, and not by that of a record.
  final bool isNamedAbove;

  @override
  Widget build(BuildContext context) => CenterNav(
    center: workforceCenter,
    // A record is read under the page it was opened from.
    current: entryOfWorkforce(current),
    auth: auth,
    filters: filters,
    purpose: purposeOf(Strings.of(context), current, under: entryOfWorkforce(current)),
    marks: marks,
    isNamedAbove: isNamedAbove && current.isEntry,
    search: (
      label: 'workforce.shell.search.label',
      page: () => SearchScreen(auth: auth, filters: filters, within: officeSearch(auth, filters)),
    ),
  );
}

/// The entry of the navigation a page is, or stands behind.
WorkforceModule entryOfWorkforce(WorkforceModule page) =>
    page.isEntry ? page : entryOfWorkforce(workforceModule(page.behind!)!);

/// The search inside the center: its pages by name, and what the office in view has on record.
SearchOfACenter officeSearch(AuthController auth, FiltersController filters) => SearchOfACenter(
  hint: 'workforce.shell.search.hint',
  ask: (term) async {
    final view = filters.workforce;
    final office = view.office;
    if (office == null || view.wasRefused || !view.isOpenFor(office)) return null;

    return OfficeViewRepository(WorkforceDesk.ofOffice(auth.api, idOf(office['id']))).search(term);
  },
  leadsTo: (context, link) => legalLink(context, link, auth: auth, filters: filters) != null,
  notAsked: 'workforce.phone.noOffice',
  pages: (context) => pagesOfWorkforce(context, auth, filters, inside: true),
);

/// The pages of the center by name, for the search inside it and for the one over everything.
List<NamedPage> pagesOfWorkforce(
  BuildContext context,
  AuthController auth,
  FiltersController filters, {
  required bool inside,
}) => workforceCenter.named(
  context,
  auth,
  filters,
  inside: inside,
  behind: {
    for (final page in workforcePages)
      if (!page.isEntry && !page.isRecord) page.address: [page.label],
  },
  link: (address) => workforceLink(context, address, auth: auth, filters: filters),
);
