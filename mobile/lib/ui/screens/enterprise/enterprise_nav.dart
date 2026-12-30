/// The connectivity center's own navigation: a center's, over the pages of its pieces.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../center/center_nav.dart';
import '../center/purposes.dart';
import '../named_pages.dart';
import 'enterprise_links.dart';
import 'enterprise_modules.dart';

class EnterpriseNav extends StatelessWidget {
  const EnterpriseNav({
    super.key,
    required this.current,
    required this.auth,
    required this.filters,
  });

  final EnterpriseModule current;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => CenterNav(
    center: enterpriseCenter,
    // A record is read under the page it was opened from.
    current: entryOfEnterprise(current),
    auth: auth,
    filters: filters,
    purpose: purposeOf(Strings.of(context), current, under: entryOfEnterprise(current)),
  );
}

/// The entry of the navigation a page is, or stands behind.
EnterpriseModule entryOfEnterprise(EnterpriseModule page) =>
    page.isEntry ? page : entryOfEnterprise(enterpriseModule(page.behind!)!);

/// The pages of the center by name, for the search over everything.
List<NamedPage> pagesOfEnterprise(
  BuildContext context,
  AuthController auth,
  FiltersController filters, {
  required bool inside,
}) => enterpriseCenter.named(
  context,
  auth,
  filters,
  inside: inside,
  behind: {
    for (final page in enterprisePages)
      if (!page.isEntry && !page.address.contains(':')) page.address: [page.label],
  },
  link: (address) => enterpriseLink(context, address, auth: auth, filters: filters),
);
