/// The legal entities on a handset — V4 §5.
///
/// The identity half of the Legal & Compliance Center. Every other screen in the centre opens with
/// a chooser listing entity names and says nothing about what those names ARE; this is the screen
/// they come from.
///
/// Read-only, like the web client's. §5's writes carry an approval behind them and are their own
/// piece of work — a form that can propose a company link and not withdraw one strands a reader
/// inside their own mistake, and a phone is the worst place to be stranded.
///
/// ## Where this deliberately differs from the web client
///
/// The browser gets a master list beside the detail, because a register is something you scan. A
/// handset gets the house chooser and one entity at a time: a 390pt column showing twelve entities
/// AND one entity's facts shows neither well. The register's own reading — how many are registered,
/// how many are only planned, how many connections they span — is kept, above the chooser, because
/// those three numbers are the part a reader needs before trusting any figure elsewhere.
///
/// ## The four kinds of entity
///
/// `source` is the server's reading of what an entity is, and the pair this screen exists to keep
/// apart is `standalone` against `link_proposed`. A registered company with no ERP behind it has no
/// mirrored figures to expect; one with an unverified link has figures that are not yet its own.
/// They read identically unless each is given its own sentence, which is why each has one.
///
/// ## The total that defeats the masking
///
/// `shareholding.total` is derived from the same `percentage` fields the server bullets out for a
/// reader without `legal.view_sensitive_parties`, and it arrives ungated — so with one recorded
/// holder the masked figure is readable straight off the total. That is the server's defect and is
/// reported as one; this screen drops the total wherever a fact came back masked, and says the
/// arithmetic is withheld instead.
///
/// ## Four sentences this screen will not say
///
/// **"0 per cent"** for an entity with no ownership register. Nobody has entered one.
///
/// **"Annual"** for a registration whose `filing_period_days` is null. §9 forbids the conversion.
///
/// **"Not linked to a warehouse"** for a null `warehouse_id` — it means that OR a warehouse outside
/// this reader's company scope, and nothing in the payload separates them.
///
/// **"No shareholders"** for a masked register. Masked is not empty, which is why the server masks
/// the values and keeps the rows.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';

/// §5's four kinds of entity, as the server's `sourceOf()` names them.
const entitySources = <String>[
  'odoo_linked',
  'multi_source',
  'link_proposed',
  'standalone',
  'planned',
];

/// A link whose state still describes the present. `rejected` and `unlinked` are history.
const _liveLinkStates = <String>['verified', 'proposed'];

/// The ownership register's arithmetic, in one of four states.
///
/// `absent` is nothing recorded and is NOT nought. `withheld` is the percentages behind the total
/// being masked for this reader, in which case the figure is dropped rather than printed.
class Ownership {
  const Ownership({required this.state, this.total, this.problem});

  factory Ownership.from(Map<String, dynamic> entity) {
    final held = entity['shareholding'];

    if (held is! Map) return const Ownership(state: 'absent');

    if (EntityFact.all(entity).any((fact) => fact.masked)) {
      return const Ownership(state: 'withheld');
    }

    final problem = held['problem'] as String?;

    return Ownership(
      state: problem == null ? 'whole' : 'partial',
      total: held['total'] as String?,
      problem: problem,
    );
  }

  final String state;
  final String? total;
  final String? problem;
}

/// One dated fact, with the two silences the payload keeps apart.
class EntityFact {
  const EntityFact({
    required this.key,
    required this.masked,
    required this.noteWithheld,
    required this.note,
    required this.provenance,
    required this.from,
    required this.recordedAt,
    required this.verifiedAt,
    required this.fields,
  });

  factory EntityFact.from(Map<String, dynamic> raw) => EntityFact(
    key: '${raw['fact_key'] ?? ''}',
    masked: raw['masked'] == true,
    // "There is no note" against "there is a note you may not read". Different facts.
    noteWithheld: raw['source_note_masked'] == true,
    note: raw['source_note'] as String?,
    provenance: '${raw['provenance'] ?? ''}',
    from: raw['effective_from'] as String?,
    // §8's two clocks: when it became true, and when somebody wrote it down.
    recordedAt: raw['recorded_at'] as String?,
    verifiedAt: raw['verified_at'] as String?,
    fields: mapOf(raw['value']).entries.map((e) => MapEntry(e.key, '${e.value}')).toList(),
  );

  static List<EntityFact> all(Map<String, dynamic> entity) => listOf(entity['facts'])
      .whereType<Map>()
      .map((raw) => EntityFact.from(Map<String, dynamic>.from(raw)))
      .toList();

  final String key;
  final bool masked;
  final bool noteWithheld;
  final String? note;
  final String provenance;
  final String? from;
  final String? recordedAt;
  final String? verifiedAt;
  final List<MapEntry<String, String>> fields;
}

/// The distinct Odoo connections behind an entity's VERIFIED links.
///
/// Proposed links are excluded deliberately: a proposal is not yet a second source of figures, and
/// counting it would have proposing a link silently change what the screen claims about the
/// entity's totals.
List<int> verifiedConnectionIds(Map<String, dynamic> entity) {
  final ids = listOf(entity['company_links'])
      .whereType<Map>()
      .where((link) => link['link_state'] == 'verified')
      .map((link) => (link['odoo_connection_id'] as num?)?.toInt())
      .whereType<int>()
      .toSet();

  return ids.toList()..sort();
}

class EntitiesScreen extends StatefulWidget {
  const EntitiesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried only so the module strip can hand it back. No company selection is sent: which
  /// companies an entity reaches is the server's answer and not the reader's option.
  final FiltersController filters;

  @override
  State<EntitiesScreen> createState() => _EntitiesScreenState();
}

class _EntitiesScreenState extends State<EntitiesScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  int? _entityId;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final repository = LegalRepository(widget.auth.api);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.entity.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 4),
        load: () async {
          final directory = mapOf(await repository.entities());
          final entities = listOf(directory['data']);

          if (entities.isEmpty) return <String, dynamic>{'entities': const []};

          _entityId ??= (mapOf(entities.first)['id'] as num?)?.toInt();

          return <String, dynamic>{
            'entities': entities,
            'meta': mapOf(directory['meta']),
            'detail': await repository.entity(_entityId!),
          };
        },
        builder: (context, payload, state) {
          final entities = listOf(payload['entities']);

          if (entities.isEmpty) {
            return StateBlock(
              state: LoadState.empty,
              title: strings('legal.entity.noEntity'),
              body: strings('legal.entity.noEntityBody'),
            );
          }

          return _Body(
            auth: widget.auth,
            filters: widget.filters,
            entities: entities,
            meta: mapOf(payload['meta']),
            entityId: _entityId,
            onEntity: (id) {
              setState(() => _entityId = id);
              _view.currentState?.refresh();
            },
            entity: mapOf(mapOf(payload['detail'])['data']),
          );
        },
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.auth,
    required this.filters,
    required this.entities,
    required this.meta,
    required this.entityId,
    required this.onEntity,
    required this.entity,
  });

  final AuthController auth;
  final FiltersController filters;
  final List<dynamic> entities;
  final Map<String, dynamic> meta;
  final int? entityId;
  final ValueChanged<int?> onEntity;
  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        LegalModuleStrip(auth: auth, filters: filters, current: LegalModule.entities),
        const SizedBox(height: 12),
        _Counts(meta: meta),
        const SizedBox(height: 12),
        _Chooser(entities: entities, entityId: entityId, onEntity: onEntity),
        const SizedBox(height: 12),
        _Identity(entity: entity),
        const SizedBox(height: 12),
        _Records(entity: entity),
        const SizedBox(height: 12),
        _Registrations(entity: entity),
        const SizedBox(height: 12),
        _Ownership(entity: entity),
        const SizedBox(height: 12),
        _Facts(entity: entity),
        const SizedBox(height: 12),
        _Places(entity: entity),
        const SizedBox(height: 10),
        Text(
          strings('legal.entity.recordsNote'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
            color: PremierColors.of(context).muted,
          ),
        ),
      ],
    );
  }
}

/// How many entities there are, and what the count does NOT include.
///
/// Registered and planned are two figures side by side and are never added: §4 keeps a company
/// that does not exist yet out of every compliance denominator, and a single total here is the
/// first place that rule would quietly stop holding.
class _Counts extends StatelessWidget {
  const _Counts({required this.meta});

  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    final registered = (meta['registered'] as num?)?.toInt();
    final planned = (meta['planned'] as num?)?.toInt();
    final connections = listOf(mapOf(meta['scope'])['connection_ids']).toSet().length;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 16,
            runSpacing: 4,
            children: [
              if (registered != null)
                Text(
                  strings.plural('legal.entity.registeredCount', registered),
                  style: theme.textTheme.titleSmall,
                ),
              if (planned != null)
                Text(
                  strings.plural('legal.entity.plannedCount', planned),
                  style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                ),
            ],
          ),
          if (connections > 1) ...[
            const SizedBox(height: 6),
            Text(
              strings.plural('legal.entity.manyConnections', connections),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ],
        ],
      ),
    );
  }
}

class _Chooser extends StatelessWidget {
  const _Chooser({required this.entities, required this.entityId, required this.onEntity});

  final List<dynamic> entities;
  final int? entityId;
  final ValueChanged<int?> onEntity;

  @override
  Widget build(BuildContext context) {
    return SectionCard(
      child: DropdownButtonFormField<int>(
        initialValue: entityId,
        isExpanded: true,
        decoration: const InputDecoration(isDense: true),
        items: [
          for (final raw in entities.whereType<Map>())
            DropdownMenuItem<int>(
              value: (raw['id'] as num?)?.toInt(),
              child: Text('${raw['display_name'] ?? raw['name'] ?? ''}'),
            ),
        ],
        onChanged: onEntity,
      ),
    );
  }
}

/// What the entity is: its name, what kind of thing it is, and the fields recorded about it.
class _Identity extends StatelessWidget {
  const _Identity({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    final source = '${entity['source'] ?? ''}';
    final kind = '${entity['kind'] ?? ''}';
    final status = '${entity['status'] ?? ''}';
    final says = strings('legal.entity.sourceSays.$source');
    final jurisdiction = mapOf(entity['jurisdiction']);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${entity['display_name'] ?? entity['name'] ?? ''}',
            style: theme.textTheme.titleMedium,
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              StatusChip(_word(strings, 'legal.entity.kind.$kind', kind)),
              StatusChip(_word(strings, 'legal.entity.status.$status', status)),
              StatusChip(
                _word(strings, 'legal.entity.source.$source', source),
                tone: source == 'multi_source' ? colors.warning : null,
              ),
            ],
          ),
          if (says != 'legal.entity.sourceSays.$source') ...[
            const SizedBox(height: 8),
            Text(says, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          /*
           * The owner's standing rule, said where it bites. An entity whose verified links span two
           * Odoo connections is one where a combined figure is not a thing this platform may
           * compute, and a reader who does not know will add two cards together.
           */
          if (verifiedConnectionIds(entity).length > 1) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
              decoration: BoxDecoration(
                // Directional, not `Border(left:)`. Arabic is the default locale here, and a bar
                // pinned to the physical left sits at the END of every Arabic line it marks.
                border: BorderDirectional(
                  start: BorderSide(color: colors.warning, width: 3),
                ),
              ),
              child: Text(
                strings('legal.entity.manySources'),
                style: theme.textTheme.bodySmall,
              ),
            ),
          ],
          const SizedBox(height: 12),
          // An unrecorded field keeps its row: a dropped row reads as a field this platform does
          // not hold, which an owner cannot tell from one they have simply not filled in.
          for (final field in _identityFields(entity))
            _Field(label: strings('legal.entity.field.${field.key}'), value: field.value),
          if (jurisdiction.isNotEmpty)
            _Field(
              label: strings('legal.entity.field.jurisdiction'),
              value: strings.isArabic
                  ? '${jurisdiction['name_ar'] ?? jurisdiction['name'] ?? ''}'
                  : '${jurisdiction['name'] ?? ''}',
            ),
        ],
      ),
    );
  }
}

/// The identity fields in the order the web client shows them, absence carried rather than hidden.
///
/// `taxResidency` is NOT defaulted to `country_code`: where a company is registered and where it is
/// tax resident are different questions, §10's withholding treatment turns on the second, and
/// filling one in from the other invents a legal conclusion.
List<MapEntry<String, String?>> _identityFields(Map<String, dynamic> entity) => [
  MapEntry('entityForm', entity['entity_form'] as String?),
  MapEntry('registrationNumber', entity['registration_number'] as String?),
  MapEntry('taxIdentificationNumber', entity['tax_identification_number'] as String?),
  MapEntry('formationDate', entity['formation_date'] as String?),
  MapEntry('dissolutionDate', entity['dissolution_date'] as String?),
  MapEntry('functionalCurrency', entity['functional_currency'] as String?),
  MapEntry('taxResidency', entity['tax_residency_country'] as String?),
];

/// A label and its value, or the word for a value nobody recorded.
class _Field extends StatelessWidget {
  const _Field({required this.label, required this.value});

  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final known = value != null && value!.isNotEmpty;

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 132,
            child: Text(
              label,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              known ? value! : strings('legal.entity.unknownValue'),
              style: theme.textTheme.bodyMedium?.copyWith(
                color: known ? null : colors.muted,
                fontStyle: known ? null : FontStyle.italic,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Which Odoo companies this entity's figures are read from, live and historical.
class _Records extends StatelessWidget {
  const _Records({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    final links = listOf(entity['company_links']).whereType<Map>().toList();
    final live = links.where((l) => _liveLinkStates.contains(l['link_state'])).toList();
    final history = links.where((l) => !_liveLinkStates.contains(l['link_state'])).toList();

    return SectionCard(
      title: strings('legal.entity.records'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (live.isEmpty)
            Text(
              strings('legal.entity.noLive'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final link in live) _Link(link: Map<String, dynamic>.from(link), live: true),
          // The history is kept rather than filtered away: §5 asks for audit history, and "what was
          // this linked to before" is a question the live state cannot answer.
          if (history.isNotEmpty)
            ExpansionTile(
              tilePadding: EdgeInsets.zero,
              childrenPadding: EdgeInsets.zero,
              title: Text(
                strings.plural('legal.entity.linkHistory', history.length),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              children: [
                for (final link in history)
                  _Link(link: Map<String, dynamic>.from(link), live: false),
              ],
            ),
        ],
      ),
    );
  }
}

class _Link extends StatelessWidget {
  const _Link({required this.link, required this.live});

  final Map<String, dynamic> link;
  final bool live;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final state = '${link['link_state'] ?? ''}';

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text('${link['company_name'] ?? ''}', style: theme.textTheme.bodyMedium),
              StatusChip(
                _word(strings, 'legal.entity.link.$state', state),
                tone: live && state == 'verified' ? colors.positive : null,
              ),
            ],
          ),
          if (link['connection_name'] != null)
            Text(
              strings('legal.entity.throughConnection', {'name': '${link['connection_name']}'}),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          if (link['reason'] != null)
            Text(
              '${link['reason']}',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
        ],
      ),
    );
  }
}

/// What the entity is registered for, and how often each registration is filed.
class _Registrations extends StatelessWidget {
  const _Registrations({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final rows = listOf(entity['registrations']).whereType<Map>().toList();

    return SectionCard(
      title: strings('legal.entity.registrations'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (rows.isEmpty)
            Text(
              strings('legal.entity.noRegistrations'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Wrap(
                    spacing: 8,
                    runSpacing: 4,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        _word(
                          strings,
                          'legal.entity.regKind.${row['kind']}',
                          '${row['kind'] ?? ''}',
                        ),
                        style: theme.textTheme.bodyMedium,
                      ),
                      StatusChip(
                        _word(
                          strings,
                          'legal.entity.regStatusWord.${row['status']}',
                          '${row['status'] ?? ''}',
                        ),
                      ),
                    ],
                  ),
                  if (row['number'] != null)
                    Text(
                      '${row['number']}',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: colors.muted,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  /*
                   * Null is "event-driven, or nobody has researched the cycle" and reads as not
                   * established. §9 forbids the conversion to annual, and the cost of guessing is a
                   * missed filing rather than a wrong pixel.
                   */
                  Text(
                    _cycle(strings, (row['filing_period_days'] as num?)?.toInt()),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

String _cycle(Strings strings, int? days) {
  final cycle = days == null
      ? strings('legal.entity.cycleUnknown')
      : strings.plural('legal.entity.cycleDays', days);

  return '${strings('legal.entity.regCycle')}: $cycle';
}

/// The ownership register's arithmetic, in one of its four states.
class _Ownership extends StatelessWidget {
  const _Ownership({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final held = Ownership.from(entity);

    return SectionCard(
      title: strings('legal.entity.ownership'),
      child: held.state == 'absent' || held.state == 'withheld'
          ? Text(
              strings(
                held.state == 'absent'
                    ? 'legal.entity.ownershipAbsent'
                    : 'legal.entity.ownershipWithheld',
              ),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 2,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(
                      '${held.total}',
                      style: theme.textTheme.headlineSmall?.copyWith(
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                    Text(
                      strings('legal.entity.perCent'),
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  held.state == 'whole'
                      ? strings('legal.entity.ownershipWhole')
                      : strings('legal.entity.ownershipProblem.${held.problem}'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
            ),
    );
  }
}

/// What has been recorded about the entity, masked where this reader may not read it.
class _Facts extends StatelessWidget {
  const _Facts({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final facts = EntityFact.all(entity);

    return SectionCard(
      title: strings('legal.entity.facts'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (facts.isEmpty)
            Text(
              strings('legal.entity.noFacts'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final fact in facts)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Wrap(
                    spacing: 8,
                    runSpacing: 4,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        _word(strings, 'legal.entity.fact.${fact.key}', fact.key),
                        style: theme.textTheme.bodyMedium,
                      ),
                      // Masked, not omitted: a shareholder list that vanished would read as a
                      // company with no shareholders, which is a false fact about the company.
                      if (fact.masked) StatusChip(strings('legal.entity.withheld')),
                      Text(
                        _word(
                          strings,
                          'legal.entity.provenance.${fact.provenance}',
                          fact.provenance,
                        ),
                        style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  // The fields are iterated rather than named, so «•••» prints wherever the server
                  // put it and a fact kind nobody anticipated still arrives whole.
                  for (final field in fact.fields)
                    _Field(
                      label: _word(
                        strings,
                        'legal.entity.factField.${field.key}',
                        field.key,
                      ),
                      value: field.value,
                    ),
                  Text(
                    isolateFiguresInProse(_clocks(strings, fact, context)),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                  if (fact.noteWithheld)
                    Text(
                      strings('legal.entity.noteWithheld'),
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    )
                  else if (fact.note != null)
                    Text(
                      fact.note!,
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// §8's two clocks, in one line and under their own words.
///
/// "True since" and "written down" are different facts, and a screen that showed one under the
/// other's label would make a late entry look like a late fact.
String _clocks(Strings strings, EntityFact fact, BuildContext context) {
  final formats = Formats(strings.isArabic ? 'ar' : 'en');
  final parts = <String>[];

  if (fact.from != null) {
    parts.add(strings('legal.entity.trueSince', {'date': formats.date(fact.from)}));
  }

  if (fact.recordedAt != null) {
    parts.add(strings('legal.entity.recordedOn', {'date': formats.date(fact.recordedAt)}));
  }

  if (fact.verifiedAt != null) {
    parts.add(strings('legal.entity.verifiedOn', {'date': formats.date(fact.verifiedAt)}));
  }

  return parts.join(' · ');
}

/// The places the entity operates from.
class _Places extends StatelessWidget {
  const _Places({required this.entity});

  final Map<String, dynamic> entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final places = listOf(entity['establishments']).whereType<Map>().toList();

    return SectionCard(
      title: strings('legal.entity.places'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (places.isEmpty)
            Text(
              strings('legal.entity.noPlaces'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final place in places)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Wrap(
                spacing: 8,
                runSpacing: 2,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    '${place['display_name'] ?? place['name'] ?? ''}',
                    style: theme.textTheme.bodyMedium,
                  ),
                  Text(
                    _word(strings, 'legal.entity.place.${place['kind']}', '${place['kind'] ?? ''}'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                  if (place['licence_number'] != null)
                    Text(
                      '${place['licence_number']}',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: colors.muted,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  /*
                   * Only ever shown when present. A null `warehouse_id` means the place is not a
                   * warehouse OR its warehouse is outside this reader's company scope, and nothing
                   * in the payload separates the two — so absence is given no sentence at all.
                   */
                  if (place['warehouse_id'] != null)
                    Text(
                      strings('legal.entity.warehouseLinked'),
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// A dictionary word, or the server's own if this build has no word for it.
///
/// `Strings.call` falls back to the KEY, which would put `legal.entity.fact.something_new` on
/// screen. Registration kinds and fact keys are open vocabularies by design — §6 is explicit that
/// a jurisdiction can require a registration kind nobody has met before and that adding one must
/// not be a migration — so the fallback is the server's raw word, which is at least true.
String _word(Strings strings, String key, String raw) {
  final found = strings(key);

  return found == key ? raw : found;
}
