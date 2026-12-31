/// One company at a glance: whether its record is complete, what its books say, what it owes the
/// authorities, and the way into every part of its record.
///
/// What is missing is named and counted. A share of a list is not a measure of compliance, and none
/// is given.
///
/// Where every company was asked for, the page is the list of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/entering_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/ask_about.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../ask_sheet.dart';
import 'companies_screen.dart';
import 'company_overview.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'entity_access_screen.dart';
import 'entity_file_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'onboarding_screen.dart';
import 'paper_pieces.dart';

class EntitiesScreen extends StatelessWidget {
  const EntitiesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.fromTheList = false,
  });

  final AuthController auth;
  final FiltersController filters;

  /// It was opened out of the list of companies, which is behind it. It leads to no second one.
  final bool fromTheList;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.entities,
    title: Strings.of(context)('legal.entities.title'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    regions: (context, subject) {
      if (subject.every) return [CompaniesFound(auth: auth, filters: filters, every: true)];

      final desk = CompanyDesk.of(auth, filters, subject);
      // One company is no list.
      final list = fromTheList || listOf(subject.directory['data']).length < 2
          ? null
          : () => openAndReturn(context, CompaniesScreen(auth: auth, filters: filters));

      final strings = Strings.of(context);
      final count = mapOf(subject.directory['meta']);
      final (registered, planned) = (count['registered'] as num?, count['planned'] as num?);

      return [
        AsyncSection<(Json, Json)>(
          rows: 6,
          panel: true,
          load: () async {
            final (twin, kinds) = (desk.record.twin(), desk.record.kinds());
            await Future.wait([twin, kinds]);

            return (await twin, await kinds);
          },
          builder: (context, read) => CompanyOverview(
            desk,
            read.$1,
            mapOf(read.$2['meta']),
            who: CompanyLine(desk.company),
            ask: AskAboutButton(
              auth: auth,
              filters: filters,
              subject: AskSubject(
                kind: AskSubject.legalEntity,
                id: '${subject.entityId}',
                label: nameOf(strings, desk.company) ?? '',
              ),
            ),
          ),
        ),
        if (auth.opens(LegalModule.onboarding))
          AsyncSection<Json>(
            title: strings('legal.onboarding.unfinished'),
            load: EnteringRepository(auth.api).begun,
            builder: (context, start) => BegunCompanies.areIn(start)
                ? BegunCompanies(start, auth: auth, filters: filters)
                : const SizedBox.shrink(),
          ),
        RowPanel(
          children: [
            // How many this reader may see. Those that exist and those only planned are two figures: a company nobody has
            // formed owes nothing, and is in no other count.
            EntryRow(
              name: strings('legal.entities.all'),
              about: together(strings, [
                for (final (kind, n) in [
                  if (registered != null) ('registered', registered),
                  if (planned != null && planned > 0) ('planned', planned),
                ])
                  strings.plural('legal.entities.group.$kind', n.toInt()),
                if (listOf(mapOf(count['scope'])['connection_ids']).toSet().length
                    case final systems when systems > 1)
                  strings.plural('legal.entities.manyConnections', systems),
              ]),
              goesOn: list != null,
              onTap: list,
            ),
            for (final (name, about, page) in [
              if (auth.opens(LegalModule.onboarding))
                (
                  'legal.entities.add',
                  null,
                  () => OnboardingScreen(auth: auth, filters: filters) as Widget,
                ),
              if (EntityFileScreen.kindsFor(auth).isNotEmpty)
                (
                  'legal.fromFile.title',
                  'legal.fromFile.subtitle',
                  () => EntityFileScreen(
                    desk: Desk(auth: auth, filters: filters, entity: desk.company),
                  ),
                ),
              if (EntityAccessScreen.isFor(auth))
                (
                  'legal.access.link',
                  'legal.access.subtitle',
                  () => EntityAccessScreen(auth: auth, id: subject.entityId),
                ),
            ])
              EntryRow(
                name: strings(name),
                about: about == null ? null : strings(about),
                goesOn: true,
                onTap: () => openAndReturn(context, page()),
              ),
          ],
        ),
      ];
    },
  );
}

/// The Odoo systems that a company's confirmed companies are read from. One that is only proposed is
/// not a source of its figures yet.
Set<Object> connectionsOf(Json company) => {
  for (final link in rowsOf(company['company_links']))
    if (link['link_state'] == 'verified') ?link['odoo_connection_id'] as Object?,
};

/// How a company stands, and where its figures come from.
List<Widget> standingsOf(Strings strings, Json company) => [
  // One that does not exist yet has no standing to speak of.
  if (company['kind'] != 'planned')
    StandingChip((
      label: strings('legal.governance.entityStatus.${company['status']}'),
      mark: company['status'] == 'active' ? Mark.none : Mark.warning,
    )),
  StandingChip((
    label: strings('legal.entities.source.${company['source']}'),
    mark: const {'multi_source', 'link_proposed'}.contains(company['source'])
        ? Mark.warning
        : Mark.none,
  )),
];

/// What a company is, where, and where its figures come from. That it stands is the usual case and says nothing.
class CompanyLine extends StatelessWidget {
  const CompanyLine(this.company, {super.key});

  final Json company;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final systems = connectionsOf(company).length;
    final isNews = const {'multi_source', 'link_proposed'}.contains(company['source']);
    final status = company['status'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        ProseText(
          together(strings, [
            strings('legal.entities.kind.${company['kind']}'),
            whereIn(strings, company),
            if (company['registration_number'] case final number?) named(number),
            if (!isNews && company['kind'] != 'planned')
              amidLine(strings('legal.entities.source.${company['source']}')),
          ]),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
        ),
        if (company['kind'] != 'planned' && status != 'active')
          NewsMark(strings('legal.governance.entityStatus.$status'), news: News.watch),
        if (isNews)
          NewsMark(strings('legal.entities.source.${company['source']}'), news: News.watch),
        if (systems > 1)
          ProseText(
            strings.plural('legal.entities.manyConnections', systems),
            style: context.type.bodySmall,
          ),
      ],
    );
  }
}
