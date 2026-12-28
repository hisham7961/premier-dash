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
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../ask_sheet.dart';
import 'act_sheet.dart';
import 'companies_screen.dart';
import 'company_day_screen.dart';
import 'company_life_screen.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'compliance_pieces.dart' show LinkLine, RowTile;
import 'entity_access_screen.dart';
import 'entity_file_screen.dart';
import 'governance_screen.dart';
import 'legal_links.dart';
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

      return [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            CompanyLine(desk.company),
            Wrap(
              spacing: 8,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                AskAboutButton(
                  auth: auth,
                  filters: filters,
                  subject: AskSubject(
                    kind: AskSubject.legalEntity,
                    id: '${subject.entityId}',
                    label: nameOf(Strings.of(context), desk.company) ?? '',
                  ),
                ),
                if (list != null)
                  TextButton.icon(
                    onPressed: list,
                    icon: const Icon(Signs.rows, size: 18),
                    label: Text(Strings.of(context)('legal.entities.all')),
                  ),
              ],
            ),
          ],
        ),
        AsyncSection<(Json, Json)>(
          rows: 6,
          panel: true,
          load: () async {
            final (twin, kinds) = (desk.record.twin(), desk.record.kinds());
            await Future.wait([twin, kinds]);

            return (await twin, await kinds);
          },
          builder: (context, read) => _Overview(desk, read.$1, mapOf(read.$2['meta'])),
        ),
        _WaysOn([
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
        ]),
        if (auth.opens(LegalModule.onboarding))
          AsyncSection<Json>(
            title: Strings.of(context)('legal.onboarding.unfinished'),
            load: EnteringRepository(auth.api).begun,
            builder: (context, start) => BegunCompanies.areIn(start)
                ? BegunCompanies(start, auth: auth, filters: filters)
                : const SizedBox.shrink(),
          ),
        _Everyone(
          mapOf(subject.directory['meta']),
          onList: list,
          onAdd: auth.opens(LegalModule.onboarding)
              ? () => openAndReturn(context, OnboardingScreen(auth: auth, filters: filters))
              : null,
        ),
      ];
    },
  );
}

/// What else is done about this company, each on a page of its own.
class _WaysOn extends StatelessWidget {
  const _WaysOn(this.ways);

  /// What it is called, a line about it, and the page.
  final List<(String, String, Widget Function())> ways;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ways.isEmpty
        ? const SizedBox.shrink()
        : Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                for (final (index, (name, about, page)) in ways.indexed) ...[
                  if (index > 0) const Divider(),
                  RowTile(
                    title: strings(name),
                    lines: [strings(about)],
                    onTap: () => openAndReturn(context, page()),
                  ),
                ],
              ],
            ),
          );
  }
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

/// What a company is, where, and where its figures come from.
class CompanyLine extends StatelessWidget {
  const CompanyLine(this.company, {super.key});

  final Json company;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final systems = connectionsOf(company).length;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 2),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          ProseText(
            together(strings, [
              strings('legal.entities.kind.${company['kind']}'),
              whereIn(strings, company),
              if (company['registration_number'] case final number?) named(number),
            ]),
            style: theme.textTheme.bodyMedium,
          ),
          Wrap(spacing: 6, runSpacing: 6, children: standingsOf(strings, company)),
          if (systems > 1)
            ProseText(
              strings.plural('legal.entities.manyConnections', systems),
              style: theme.textTheme.bodySmall,
            ),
        ],
      ),
    );
  }
}

class _Overview extends StatelessWidget {
  const _Overview(this.desk, this.twin, this.offered);

  final CompanyDesk desk;
  final Json twin;

  /// What the server calls a kind of place and of registration.
  final Json offered;

  void _openPart(BuildContext context, String part, String title) => openPage<void>(
    context,
    CompanyPartScreen(desk: desk, part: part, title: title, onWritten: () => _again(context)),
  );

  /// Something was written on a page opened from here.
  Future<void> _again(BuildContext context) async {
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sections = rowsOf(twin['sections']);
    final names = {
      for (final section in sections) '${section['key']}': nameOf(strings, section) ?? '',
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Lead(twin),
        _parts(context, sections),
        ..._books(context),
        _duties(context),
        _Kinds(
          mapOf(twin['records']),
          offered,
          onOpen: (part) => _openPart(context, part, names[part] ?? ''),
        ),
      ],
    );
  }

  // ─── Its record ───

  Widget _parts(BuildContext context, List<Json> sections) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    PanelRow row(String name, String says, VoidCallback onTap, {Standing? standing}) => PanelRow(
      onTap: onTap,
      children: [
        FigureRow(
          start: Text(name, style: theme.textTheme.titleSmall),
          end: standing == null ? const SizedBox.shrink() : StandingChip(standing),
        ),
        ProseText(says, style: theme.textTheme.bodySmall),
      ],
    );

    return Panel(
      title: strings('legal.twin.parts'),
      rows: [
        for (final section in sections)
          row(
            nameOf(strings, section) ?? '',
            partCounts(strings, section),
            () => _openPart(context, '${section['key']}', nameOf(strings, section) ?? ''),
            standing: partStanding(strings, section),
          ),
        row(
          strings('legal.parts.decisions'),
          strings('legal.governance.subtitle'),
          () => openPage<void>(
            context,
            GovernanceScreen(
              auth: desk.auth,
              filters: desk.filters,
              onWritten: () => _again(context),
            ),
          ),
        ),
        row(
          strings('legal.parts.lifecycle'),
          strings('legal.timeline.title'),
          () => openPage<void>(
            context,
            CompanyLifeScreen(desk: desk, onWritten: () => _again(context)),
          ),
        ),
        // One that nobody has formed yet stood on no day before this one.
        if (!desk.isPlanned && !desk.auth.fromOutside)
          row(
            strings('legal.onADay.link'),
            strings('legal.onADay.choose'),
            () => openPage<void>(context, CompanyDayScreen(desk: desk)),
          ),
      ],
    );
  }

  // ─── Its books ───

  List<Widget> _books(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final position = mapOf(twin['position']);
    final tax = mapOrNull(position['tax']);
    final own = mapOf(position['own_books']);
    final toConfirm = ((position['companies_to_confirm'] as num?) ?? 0).toInt();
    final waiting = toConfirm == 0 ? null : strings.plural('legal.twin.toConfirm', toConfirm);
    String? span(Json said) => formats.range('${said['from']}', '${said['to']}');
    // A company that is not on Odoo is read from the entries of its own books.
    final read = mapOf(position['books']);
    final fromOwn = read['read_from'] == 'own_entries';
    // Its taxes are read line by line over the same year, where a tax page can be asked for that year.
    final taxed = '${tax?['from']}';
    final taxLines = taxed.endsWith('-01-01')
        ? legalLink(
            context,
            '/legal/tax-position/reconciliation?entity=${desk.id}&period=${taxed.substring(0, 4)}',
            auth: desk.auth,
            filters: desk.filters,
          )
        : null;
    final saidOfBooks = (strings.isArabic ? read['said_ar'] : null) ?? read['said'];

    return [
      if (fromOwn || ((position['companies_counted'] as num?) ?? 0) > 0)
        FigureStrip(
          title: strings(fromOwn ? 'legal.twin.booksOwn' : 'legal.twin.books'),
          subtitle: waiting == null && saidOfBooks == null
              ? null
              : [?waiting, ?saidOfBooks].join(' '),
          figures: [
            for (final figure in rowsOf(position['figures']))
              StripFigure(
                together(strings, [
                  nameOf(strings, figure),
                  strings('legal.twin.window.${figure['window']}'),
                ]),
                Metric.from(figure['metric']),
                kind: figure['currency'] == null ? MetricKind.count : MetricKind.money,
                note: span(figure),
              ),
            if (tax != null)
              for (final part in const ['collected', 'paid', 'net'])
                StripFigure(
                  strings('legal.twin.tax.$part'),
                  Metric.from(tax[part]),
                  signed: part == 'net',
                  note: span(tax),
                  onTap: taxLines,
                ),
          ],
        )
      else
        Panel(
          title: strings('legal.twin.books'),
          note: waiting,
          rows: [SaidInstead(strings('legal.twin.noBooks'))],
        ),
      // No books of its own is the usual case for a company on Odoo, and says nothing.
      if (own['state'] == 'read')
        // Each currency is a strip of its own: two are never put together.
        for (final one in rowsOf(own['currencies']))
          FigureStrip(
            title: strings('legal.twin.own.title'),
            subtitle: [
              strings('legal.twin.own.body'),
              strings('legal.twin.own.span', {
                'span': formats.range('${one['first_on']}', '${one['last_on']}'),
              }),
            ].join(' '),
            basis: true,
            figures: [
              for (final part in const ['income', 'expenses', 'net'])
                StripFigure(
                  strings('legal.twin.own.$part'),
                  Metric.from(one[part]),
                  signed: part == 'net',
                ),
            ],
          )
      else if (own['state'] case final String state when state != 'none')
        Panel(
          title: strings('legal.twin.own.title'),
          rows: [SaidInstead(strings('legal.twin.own.state.$state'))],
        ),
    ];
  }

  // ─── What it owes ───

  static const _dutyStates = [
    'non_compliant',
    'at_risk',
    'pending',
    'under_review',
    'unknown',
    'compliant',
    'not_applicable',
  ];

  Widget _duties(BuildContext context) {
    final strings = Strings.of(context);
    final duties = mapOf(twin['obligations']);
    final counts = mapOf(duties['counts']);
    final uncovered = rowsOf(duties['places_without_rules']);
    final unanswered = ((duties['unanswered'] as num?) ?? 0).toInt();
    int count(String state) => ((counts[state] as num?) ?? 0).toInt();

    return Panel(
      title: strings('legal.twin.duties'),
      rows: [
        if (((duties['on_record'] as num?) ?? 0) == 0)
          SaidInstead(strings('legal.twin.noDuties'))
        else
          PanelRow(
            children: [
              for (final state in _dutyStates)
                if (count(state) > 0)
                  Fact(
                    strings('legal.twin.duty.$state'),
                    isolated(formatsOf(context).count(count(state))),
                  ),
              if (duties['next_due_on'] case final Object on)
                Fact(strings('legal.twin.nextDue'), dayIn(strings, on)!),
              if (uncovered.isNotEmpty)
                Fact(
                  strings('legal.twin.noRules'),
                  formatsOf(
                    context,
                  ).list([for (final place in uncovered) isolated(nameOf(strings, place) ?? '')]),
                ),
            ],
          ),
        if (unanswered > 0) SaidInstead(strings.plural('legal.twin.unanswered', unanswered)),
      ],
    );
  }
}

/// Whether the record is complete and, where it is not, what it lacks by name. What is recorded and
/// withheld from this reader is not missing, and is said to be withheld.
class _Lead extends StatelessWidget {
  const _Lead(this.twin);

  final Json twin;

  /// How many are named. The parts below hold every one.
  static const _named = 8;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final record = mapOf(twin['record']);
    final evidence = mapOf(twin['evidence']);
    int count(Json counts, String key) => ((counts[key] as num?) ?? 0).toInt();

    final missing = count(record, 'not_recorded') + count(record, 'falls_short');
    final toCheck = count(record, 'to_check');
    final withheld = count(record, 'withheld');
    final proposed = count(evidence, 'proposed_by_a_model');
    final lacks = {
      for (final lack in lacking(strings, [
        for (final section in rowsOf(twin['sections']))
          for (final finding in rowsOf(section['findings']))
            if (const {'confirmed', 'unknown'}.contains(finding['state']) &&
                finding['because'] != 'not_yours_to_see')
              finding,
      ]))
        ...lack.names,
    };
    String of(String part) => strings('legal.twin.papersOf', {
      'with': formats.count(count(evidence, part)),
      'all': formats.count(count(evidence, 'recorded')),
    });

    return SectionCard(
      title: strings('legal.twin.lead'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          Text(switch (missing) {
            > 0 => strings.plural('legal.twin.missing', missing),
            _ when withheld > 0 => strings('legal.twin.nothingMissingSeen'),
            _ => strings('legal.twin.nothingMissing'),
          }, style: theme.textTheme.titleLarge),
          if (lacks.isNotEmpty)
            Text(
              formats.list([
                for (final name in lacks.take(_named)) isolated(name),
                if (lacks.length > _named)
                  strings.plural('legal.twin.others', lacks.length - _named),
              ]),
              style: theme.textTheme.bodyLarge,
            ),
          if (toCheck > 0)
            ProseText(
              strings.plural('legal.twin.alsoToCheck', toCheck),
              style: theme.textTheme.bodyMedium,
            ),
          if (withheld > 0)
            ProseText(
              strings.plural('legal.twin.alsoWithheld', withheld),
              style: theme.textTheme.bodyMedium,
            ),
          const Divider(),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Out of nothing, neither count says anything.
              if (count(evidence, 'recorded') > 0) ...[
                Fact(strings('legal.twin.papers'), of('with_a_paper')),
                Fact(strings('legal.twin.checked'), of('checked')),
              ],
              if (proposed > 0)
                Fact(strings('legal.twin.proposed'), isolated(formats.count(proposed))),
              Fact(strings('legal.shared.asOf'), dayIn(strings, twin['as_of']) ?? ''),
            ],
          ),
        ],
      ),
    );
  }
}

/// Everything on record that belongs to a company, kept apart by what it is, each leading to where
/// it is kept. A kind with nothing in it is still named: a branch nobody recorded is not a branch
/// that does not exist.
class _Kinds extends StatelessWidget {
  const _Kinds(this.records, this.offered, {required this.onOpen});

  final Json records;
  final Json offered;
  final void Function(String part) onOpen;

  /// Each kind and the part of the record that keeps it. A plan is worked out at a desk, and is
  /// named here without a page to open.
  static const _keptIn = <String, String?>{
    'legal_entity': 'identity',
    'erp_company': 'identity',
    'branch': 'presence',
    'establishment': 'presence',
    'warehouse': 'presence',
    'tax_registration': 'registrations',
    'planned_scenario': null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    String called(String list, Object? key) =>
        nameOf(strings, rowsOf(offered[list]).where((one) => one['key'] == key).firstOrNull) ??
        '$key';

    (String, String?) says(String kind, Json row) => switch (kind) {
      'erp_company' => ('${row['name']}', row['connection'] as String?),
      'establishment' => (nameOf(strings, row) ?? '', called('establishment_kinds', row['use'])),
      // A place where goods are counted is evidence of a place of work and is not one.
      'warehouse' => (
        '${row['name']}',
        strings(
          row['stands_for'] == null ? 'legal.twin.standsForNothing' : 'legal.twin.standsForPlace',
        ),
      ),
      // That there is one is said, and which one only to whoever may see them.
      'tax_registration' when row['withheld_because'] != null => (
        strings('legal.shared.withheld'),
        saidOf(strings, row['withheld_because']),
      ),
      'tax_registration' => (
        called('registration_kinds', row['kind']),
        nameOf(strings, row['where']),
      ),
      _ => (nameOf(strings, row) ?? '', null),
    };

    return Panel(
      title: strings('legal.twin.kinds'),
      note: strings('legal.twin.kindsBody'),
      rows: [
        for (final MapEntry(key: kind, value: part) in _keptIn.entries)
          PanelRow(
            onTap: part == null ? null : () => onOpen(part),
            children: [
              Text(strings('legal.twin.kind.$kind'), style: theme.textTheme.bodySmall),
              if (rowsOf(records[kind]).isEmpty)
                Text(
                  strings('legal.record.none'),
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: PremierColors.of(context).muted,
                  ),
                ),
              for (final row in rowsOf(records[kind]))
                if (says(kind, row) case (final name, final about))
                  FigureRow(
                    start: Text(isolated(name), style: theme.textTheme.titleSmall),
                    end: about == null
                        ? const SizedBox.shrink()
                        : ProseText(about, style: theme.textTheme.bodySmall),
                  ),
            ],
          ),
      ],
    );
  }
}

/// How many companies this reader may see. Those that exist and those that are only planned are two
/// figures: a company nobody has formed owes nothing, and is in no other count.
class _Everyone extends StatelessWidget {
  const _Everyone(this.meta, {this.onList, this.onAdd});

  final Json meta;

  /// The list of them. Null where there is none, or where it is behind this page already.
  final VoidCallback? onList;

  /// Null where this reader enters no company.
  final VoidCallback? onAdd;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final (registered, planned) = (meta['registered'] as num?, meta['planned'] as num?);
    final systems = listOf(mapOf(meta['scope'])['connection_ids']).toSet().length;

    Widget counted(String kind, int n) {
      final words = strings.plural('legal.entities.group.$kind', n);

      return switch (onList) {
        final list? when n > 0 => LinkLine(words, list),
        _ => Text(words, style: theme.textTheme.bodyLarge),
      };
    }

    return SectionCard(
      title: strings('legal.entities.all'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          if (registered != null) counted('registered', registered.toInt()),
          if (planned != null && planned > 0) ...[
            counted('planned', planned.toInt()),
            ProseText(strings('legal.entities.plannedBody'), style: theme.textTheme.bodySmall),
          ],
          if (systems > 1)
            ProseText(
              strings.plural('legal.entities.manyConnections', systems),
              style: theme.textTheme.bodySmall,
            ),
          if (onAdd case final add?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Padding(
                padding: const EdgeInsets.only(top: 6),
                child: OutlinedButton(onPressed: add, child: Text(strings('legal.entities.add'))),
              ),
            ),
        ],
      ),
    );
  }
}
