/// What a business does, where, and what each activity brings with it.
///
/// It leads with the requirements its own activities bring, and says beside them how many
/// activities they were read from: an activity nobody has confirmed is one no rule has read, and a
/// short list that kept quiet about it would look like a complete one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/industries_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'activity_screen.dart';
import 'compliance_pieces.dart' show FactRow, FirstFew, Folded, RowsCard, StateChip;
import 'dated_records.dart';
import 'industry_coverage_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'products_first.dart';

class IndustriesScreen extends StatelessWidget {
  const IndustriesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.industries,
    title: Strings.of(context)('legal.industries.title'),
    auth: auth,
    filters: filters,
    entity: true,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.day},
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => IndustriesRepository(auth.api).scope(subject.entityId, subject.view),
        rows: 6,
        builder: (context, answer) => _Business(
          answer,
          entity: subject.entityId,
          viewed: subject.viewed,
          auth: auth,
          filters: filters,
        ),
      ),
      // One company can be without products while the next one has them.
      if (auth.opens(LegalModule.products) &&
          !listOf(subject.entity['parts_off']).contains(LegalModule.products.name))
        ProductsToSeeTo(auth: auth, filters: filters, view: subject.view, entity: subject.entityId),
    ],
  );
}

class _Business extends StatelessWidget {
  const _Business(
    this.answer, {
    required this.entity,
    required this.viewed,
    required this.auth,
    required this.filters,
  });

  final Json answer;
  final int entity;

  /// Something was left out by what was chosen at the top, so an empty list is not an empty record.
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final warning = PremierColors.of(context).warning;
    final scope = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final activities = rowsOf(scope['activities']);
    final requirements = rowsOf(scope['requirements']);
    final counts = requirementCounts(requirements);
    int standing(String which) => activities.where((one) => one['standing'] == which).length;
    StripFigure figure(String label, int count, [Color? tone]) =>
        StripFigure(label, counted(count), kind: MetricKind.count, tone: tone);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.industries.brought'),
          metric: counted(counts.brought),
          kind: MetricKind.count,
          scope: [
            ProseText(
              strings('legal.industries.readFrom', {
                'activities': strings.plural(
                  'legal.industries.activitiesRead',
                  activities.length - standing('not_confirmed'),
                ),
                'places': strings.plural(
                  'legal.industries.placesRead',
                  listOf(scope['jurisdictions']).length,
                ),
              }),
              style: theme.textTheme.bodySmall,
            ),
            if (inLanguage(strings, meta['note'], meta['note_ar']) case final note?)
              ProseText(note, style: theme.textTheme.bodySmall),
          ],
        ),
        FigureStrip(
          figures: [
            figure(strings('legal.industries.regardless'), counts.regardless),
            figure(strings('legal.industries.letOff'), counts.exempt),
            figure(strings('legal.industries.open'), counts.open, warning),
            figure(strings('legal.industries.toConfirm'), standing('not_confirmed'), warning),
            figure(
              strings('legal.industries.unlicensed'),
              standing('no_licence_on_record'),
              warning,
            ),
          ],
        ),
        _Activities(
          scope,
          meta: meta,
          entity: entity,
          viewed: viewed,
          auth: auth,
          filters: filters,
        ),
        _Requirements(requirements, listed: rowsOf(meta['activities']), viewed: viewed),
        _Places(scope, entity: entity, auth: auth),
        WaysOn([
          (
            title: strings('legal.industries.tabs.coverage'),
            figure: null,
            signal: Signal.none,
            page: () => IndustryCoverageScreen(auth: auth, filters: filters),
          ),
        ]),
      ],
    );
  }
}

/// The duties are worked out again after a record is made, so the page may still show the ones
/// before it.
Future<void> _recorded(BuildContext context) async {
  sayDone(context, Strings.of(context)('legal.industries.form.recorded'));
  await SectionedPage.refresh(context);
}

class _Activities extends StatelessWidget {
  const _Activities(
    this.scope, {
    required this.meta,
    required this.entity,
    required this.viewed,
    required this.auth,
    required this.filters,
  });

  final Json scope;
  final Json meta;
  final int entity;
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final listed = rowsOf(meta['activities']);
    final onlyShown = rowsOf(mapOf(scope['dashboard'])['only_on_the_dashboard']);

    return RowsCard(
      title: strings('legal.industries.does'),
      note: strings('legal.industries.doesNote'),
      empty: strings(viewed ? 'legal.view.nothing' : 'legal.industries.doesNothing'),
      rows: [
        for (final one in rowsOf(scope['activities']))
          RecordRow(
            title: isolated(labelled(strings, one)),
            chips: [
              StateChip(
                strings('legal.industries.standing.${one['standing']}'),
                activitySignal(one['standing']),
              ),
            ],
            lines: [whatItBrings(strings, one)],
            onTap: () => openAndReturn(
              context,
              ActivityScreen(
                auth: auth,
                filters: filters,
                entity: entity,
                code: one['code'],
                label: one['label'],
              ),
            ),
          ),
      ],
      foot: [
        if (onlyShown.isNotEmpty)
          ProseText(
            strings.plural('legal.industries.dashboardOnly', onlyShown.length, {
              'activities': activityNames(strings, [
                for (final one in onlyShown) one['code'],
              ], onlyShown),
            }),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (auth.may('legal.manage_entities'))
          ActRow([
            RecordAct.asking(
              strings('legal.industries.record'),
              () => activitySheet(context, auth: auth, entity: entity, listed: listed),
            ),
          ], done: (_) => _recorded(context)),
      ],
    );
  }
}

/// Everything asked of the business, in three parts: because of what it does, whatever it does, and
/// what asks about something it has not recorded.
class _Requirements extends StatelessWidget {
  const _Requirements(this.requirements, {required this.listed, required this.viewed});

  final List<Json> requirements;
  final List<Json> listed;
  final bool viewed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    Widget part(String title, String group, {String? none}) {
      final rows = [
        for (final one in requirements)
          if (one['group'] == group) one,
      ];

      return FirstFew(
        count: rows.length,
        most: 5,
        builder: (context, shown, more) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: FigureRow(
                start: Semantics(
                  header: true,
                  child: Text(
                    title,
                    style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                  ),
                ),
                end: rows.isEmpty
                    ? const SizedBox.shrink()
                    : Text(
                        formatsOf(context).count(rows.length),
                        style: theme.textTheme.bodyMedium,
                      ),
              ),
            ),
            if (rows.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
                child: ProseText(none ?? '', style: theme.textTheme.bodyMedium),
              ),
            for (final (index, one) in rows.take(shown).indexed) ...[
              if (index > 0) const Divider(indent: 16, endIndent: 16),
              _Requirement(one, listed: listed),
            ],
            for (final button in more)
              Padding(padding: const EdgeInsets.fromLTRB(8, 0, 16, 8), child: button),
          ],
        ),
      );
    }

    return RowsCard(
      title: strings('legal.industries.asked'),
      note: strings('legal.industries.askedNote'),
      rows: [
        part(
          strings('legal.industries.group.brought_by_activity'),
          'brought_by_activity',
          none: strings(
            viewed ? 'legal.view.nothing' : 'legal.industries.groupEmpty.brought_by_activity',
          ),
        ),
        part(
          strings('legal.industries.group.regardless'),
          'regardless',
          none: strings(viewed ? 'legal.view.nothing' : 'legal.industries.groupEmpty.regardless'),
        ),
        // The first two say something when they are empty, and this one has nothing to say.
        if (requirements.any((one) => one['group'] == 'asks_about_another_activity'))
          part(
            strings('legal.industries.group.asks_about_another_activity'),
            'asks_about_another_activity',
          ),
      ],
    );
  }
}

/// One requirement, open on the rules that ask for it and the exemptions that let it off. Two rules
/// for the same thing are one row that names both, and an exemption stays after it has ended.
class _Requirement extends StatelessWidget {
  const _Requirement(this.one, {required this.listed});

  final Json one;
  final List<Json> listed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final place = named(nameOf(strings, one['jurisdiction']));
    final because = listOf(one['activities']);
    final due = one['due_on'] == null ? null : formats.date('${one['due_on']}');
    String said(String key, [Map<String, Object?> args = const {}]) =>
        strings('legal.industries.$key', args);

    Widget named_(Json rule, List<String> lines) => Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          ProseText(isolated(titleOf(strings, rule) ?? ''), style: theme.textTheme.bodyLarge),
          for (final line in lines) ProseText(line, style: small),
        ],
      ),
    );

    // Whom the rule asks: by name, everybody but the named, or everybody.
    String asks(Json rule) {
      final lines = [
        if (listOf(rule['asks_for']).isNotEmpty)
          said('asksFor', {'activities': activityNames(strings, rule['asks_for'], listed)}),
        if (listOf(rule['leaves_out']).isNotEmpty)
          said('leavesOut', {'activities': activityNames(strings, rule['leaves_out'], listed)}),
      ];

      return lines.isEmpty ? said('asksEverybody') : lines.join(' ');
    }

    Widget heading(String words) => Padding(
      padding: const EdgeInsets.only(top: 4, bottom: 4),
      child: Text(words, style: theme.textTheme.labelLarge),
    );

    return Folded(
      title: isolated(titleOf(strings, one) ?? ''),
      subtitle: Padding(
        padding: const EdgeInsets.only(top: 3, bottom: 2),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            ProseText(
              because.isEmpty
                  ? place
                  : said('because', {
                      'place': place,
                      'activities': activityNames(strings, because, listed),
                    }),
              style: small,
            ),
            Wrap(
              spacing: 12,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                StateChip(
                  strings('legal.industries.applicability.${one['applicability']}'),
                  appliesSignal(one['applicability']),
                ),
                if (due != null) ProseText('${said('due')} $due', style: small),
              ],
            ),
          ],
        ),
      ),
      children: [
        heading(said('says')),
        for (final rule in rowsOf(one['rules']))
          named_(rule, [
            rule['in_force'] == true
                ? said('ruleFrom', {
                    'v': named(rule['version_label']),
                    'on': formats.date('${rule['effective_from']}'),
                  })
                : said('ruleOver', {'v': named(rule['version_label'])}),
            asks(rule),
          ]),
        if (rowsOf(one['exemptions']) case final exemptions when exemptions.isNotEmpty) ...[
          heading(said('exemptions')),
          for (final exemption in exemptions)
            named_(exemption, [
              exemption['is_full'] == true
                  ? said('exemptFull', {'scope': named(exemption['scope'])})
                  : said('exemptPart', {'scope': named(exemption['scope'])}),
              exemption['ended_on'] == null
                  ? said('exemptSince', {'on': formats.date('${exemption['effective_from']}')})
                  : said('exemptEnded', {'on': formats.date('${exemption['ended_on']}')}),
            ]),
        ],
        const Divider(),
        if (one['period_start'] != null)
          FactRow(
            said('period'),
            value: formats.range(one['period_start'] as String?, one['period_end'] as String?),
          ),
        FactRow(said('due'), value: due ?? said('dueUnknown'), quiet: due == null),
      ],
    );
  }
}

/// The countries its rules are read from, why each is one of them, and what somebody recorded about
/// dealing with it.
class _Places extends StatelessWidget {
  const _Places(this.scope, {required this.entity, required this.auth});

  final Json scope;
  final int entity;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final markets = rowsOf(scope['markets']);
    final mayWrite = auth.may('legal.manage_entities');
    final api = IndustriesRepository(auth.api);
    final acts = RecordActs(strings);
    final coded = [
      for (final one in rowsOf(scope['activities']))
        if (one['code'] != null) one,
    ];
    String said(String key) => strings('legal.industries.$key');
    String reached(Object? way) => switch (way) {
      'market' => said('reached.market'),
      'customer_country' => said('reached.customer_country'),
      'supplier_country' => said('reached.supplier_country'),
      'crossing' => said('reached.crossing'),
      'presence' => said('reached.presence'),
      _ => said('reached.here'),
    };
    int covered(Json place) => coded
        .where(
          (one) => rowsOf(one['coverage']).any(
            (row) => row['jurisdiction_id'] == place['id'] && row['coverage'] == 'rules_approved',
          ),
        )
        .length;

    return RowsCard(
      title: said('places'),
      note: said('placesNote'),
      rows: [
        for (final place in rowsOf(scope['jurisdictions']))
          RecordRow(
            title: isolated(nameOf(strings, place) ?? ''),
            lines: [
              inTurn([
                for (final way in listOf(place['reached_through'])) reached(way),
                if (listOf(place['reached_through']).isEmpty) reached(null),
              ]),
            ],
            children: [
              FactRow(
                said('rulesForAll'),
                value: formats.count(place['rules_for_everybody'] as num?),
              ),
              FactRow(
                said('activitiesCovered'),
                value: strings('legal.industries.of', {
                  'n': formats.count(covered(place)),
                  'total': formats.count(coded.length),
                }),
              ),
            ],
          ),
        for (final (index, fact) in markets.indexed)
          PanelRow(
            children: [
              if (index == 0)
                Padding(
                  padding: const EdgeInsets.only(bottom: 4),
                  child: Text(said('placeRecords'), style: theme.textTheme.labelLarge),
                ),
              DatedRecord(
                fact,
                says:
                    '${countryName(strings, mapOf(fact['value'])['country'])}: ${reached(fact['kind'])}',
                // It stands in no list of places, so this line is where a reader is told.
                note: fact['jurisdiction_id'] == null
                    ? said('nothingHeld')
                    : named(fact['source_note']),
                acts: [
                  if (mayWrite && fact['is_confirmed'] != true)
                    acts.confirm((body) => api.confirm(entity, idOf(fact['id']), body)),
                  if (mayWrite && fact['effective_to'] == null)
                    acts.end((body) => api.end(entity, idOf(fact['id']), body)),
                ],
                done: (_) => _recorded(context),
              ),
            ],
          ),
      ],
      foot: [
        if (mayWrite)
          ActRow([
            RecordAct.asking(
              said('recordPlace'),
              () => placeSheet(context, auth: auth, entity: entity),
            ),
          ], done: (_) => _recorded(context)),
      ],
    );
  }
}
