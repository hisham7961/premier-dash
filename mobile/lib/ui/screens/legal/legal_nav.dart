/// The Legal & Compliance Center's own navigation: a center's, over the list of its pages.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/legal_choices.dart';
import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../center/center_nav.dart';
import '../center/purposes.dart';
import '../search_screen.dart';
import 'legal_modules.dart';
import 'legal_pages.dart';

class LegalNav extends StatelessWidget {
  const LegalNav({
    super.key,
    required this.current,
    required this.auth,
    required this.filters,
    this.scope,
  });

  final LegalModule current;
  final AuthController auth;
  final FiltersController filters;

  /// What the page is shown for, where it is one choice.
  final Widget? scope;

  @override
  Widget build(BuildContext context) => CenterNav(
    center: legalCenter,
    current: current,
    auth: auth,
    filters: filters,
    purpose: purposeOf(Strings.of(context), current, under: current),
    scope: scope,
    resting: {
      for (final module in LegalModule.values)
        if (auth.user?.partsResting.contains(module.name) ?? false) module.page,
    },
    // The search looks through everything, so it is not among what an engagement opens.
    search: auth.fromOutside
        ? null
        : (
            label: 'legal.search.label',
            page: () => SearchScreen(
              auth: auth,
              filters: filters,
              within: SearchOfACenter(
                hint: 'legal.search.hint',
                ask: (term) => LegalChoices(auth.api).search(term),
                pages: (context) => pagesOfTheCenter(context, auth, filters, inside: true),
              ),
            ),
          ),
  );
}
