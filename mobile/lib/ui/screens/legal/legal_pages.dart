/// Every page of the Legal & Compliance Center this reader may open, with its names, for the search.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../named_pages.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_records.dart';

/// The pages behind the first one of a part, by what they are called, and by a second name where the
/// first says it in fewer words than anybody would look for. They are the web's (`PAGES_WITHIN` of
/// `lib/legalModules.js`), but for the ones that stay at a desk.
const legalPagesWithin = <String, List<String>>{
  '/legal/discovery/duties': ['legal.applies.oneTitle'],
  '/legal/tax-position/reconciliation': ['legal.taxWork.tabs.compare'],
  '/legal/tax-position/workings': ['legal.taxWork.tabs.working'],
  '/legal/tax-position/alternatives': ['legal.taxWork.tabs.alternatives'],
  '/legal/other-taxes/withholding': ['legal.taxWork.tabs.withholding'],
  '/legal/tax-ledger/credits': ['legal.taxLedger.tabs.credits'],
  '/legal/tax-ledger/provisions': ['legal.taxLedger.tabs.provisions'],
  '/legal/tax-ledger/results': ['legal.taxLedger.tabs.results'],
  '/legal/tax-registrations/standing': ['legal.taxRegister.tabs.standing'],
  '/legal/tax-registrations/matters': ['legal.taxRegister.tabs.matters'],
  '/legal/filings/reports': ['legal.filing.tabs.reports'],
  '/legal/filings/adjustments': ['legal.filing.tabs.adjustments'],
  '/legal/closing/people': ['legal.closing.people.title'],
  '/legal/documents/contracts': ['legal.contractText.title'],
  '/legal/industries/coverage': ['legal.industries.tabs.coverage'],
  '/legal/products/recalls': ['legal.products.tabs.recalls'],
  '/legal/products/reports': ['legal.products.tabs.reports'],
  '/legal/products/parties': ['legal.products.tabs.parties'],
  '/legal/cross-border/classifications': ['legal.crossBorder.tabs.kinds'],
  '/legal/cross-border/by-country': [
    'legal.crossBorder.tabs.dealings',
    'legal.crossBorder.traded.title',
  ],
  '/legal/cross-border/presence': ['legal.crossBorder.tabs.presence'],
  '/legal/cross-border/related-parties': ['legal.crossBorder.tabs.parties'],
  '/legal/cross-border/agreements': ['legal.crossBorder.tabs.agreements'],
  '/legal/cross-border/transfer-pricing': ['legal.crossBorder.tabs.pricing'],
  '/legal/cross-border/treaties': ['legal.crossBorder.tabs.treaties'],
  '/legal/cross-border/entities': ['legal.crossBorder.tabs.entities'],
  '/legal/inbox/everybody': ['legal.everybody.title'],
  '/legal/approvals/outside': ['legal.outside.title'],
  '/legal/advisors/engagements': ['legal.adviser.tabs.engagements'],
  '/legal/workspace/reviews': ['legal.workspace.reviews.title', 'legal.workspace.tabs.reviews'],
  '/legal/workspace/history': ['legal.workspace.tabs.history'],
};

/// [inside] says where the box stands: in the center a page is read beside its group, and in the box
/// over everything beside the name of the center.
List<NamedPage> pagesOfTheCenter(
  BuildContext context,
  AuthController auth,
  FiltersController filters, {
  required bool inside,
}) {
  final strings = Strings.of(context);
  final groups = legalNavigation(
    (permission) => auth.user?.canSomewhere(permission) ?? false,
    off: auth.user?.partsOff ?? const [],
    engagedFor: auth.user?.engagedFor,
    given: auth.user?.givenPages,
  );

  return [
    for (final MapEntry(key: group, value: modules) in groups.entries)
      for (final module in modules) ...[
        NamedPage.called(
          strings,
          ['legal.modules.${module.name}'],
          within: inside
              ? ['legal.groups.${group.name}', 'nav.legal']
              : ['nav.legal', 'legal.groups.${group.name}'],
          open: (context) =>
              Navigator.of(context)
                  .push(MaterialPageRoute<void>(builder: (_) => module.screen(auth, filters))),
        ),
        for (final MapEntry(key: address, value: names) in legalPagesWithin.entries)
          // Without a page of its own the address would open the first page of its part.
          if (LegalModule.at(address) == module &&
              legalRecord(Uri.parse(address), auth, filters) != null)
            if (legalLink(context, address, auth: auth, filters: filters) case final open?)
              NamedPage.called(
                strings,
                names,
                within: ['legal.modules.${module.name}', 'legal.groups.${group.name}', 'nav.legal'],
                open: (_) => open(),
              ),
      ],
  ];
}
