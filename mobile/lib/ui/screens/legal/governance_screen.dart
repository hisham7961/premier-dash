/// The governance register on a handset — V4 §18.
///
/// Two kinds of fact on one screen, and the screen's whole job is keeping them apart:
///
///   **What a body decided.** A board resolved, a general meeting approved, a manager signed.
///   That is this platform's record of a decision, and §18 says in capitals that it does not
///   legally incorporate, authorize, transfer ownership or dissolve a company.
///
///   **What an authority did about it.** A registrar issued a certificate with a number on a
///   date. That is a transcription of something that happened outside this platform, it lives in
///   its own table, and it is the only thing here that lets the record say a company exists.
///
/// ## The Arabic word that would collapse the distinction
///
/// `recorded` must NOT be rendered «مسجَّل». That is precisely the word for *registered with an
/// authority*, so §18's separation would survive in English and vanish in the default locale with
/// every test still green. The four state words are «مسوّدة», «مُدوَّن في هذه المنصة», «مسحوب» and
/// «مُستبدَل»; «مسجَّل لدى الجهة» is reserved for the proof. `GovernanceVocabularyCoverageTest`
/// on the server reads that one entry rather than counting it, for both clients.
///
/// ## Three more sentences this screen will not say
///
/// **"Not registered"** for an act with no proof row — there is no authority record held, which is
/// a fact about this platform's filing cabinet and not about the registry.
///
/// **"Not required"** for `requirement = 'unknown'` — nobody has determined whether this needs
/// registering, and an unknown printed as a negative is this platform inventing a conclusion.
///
/// **"In effect from"** over `operative_from` — M5d deliberately gave the act no `effective_from`
/// column, so a date under that heading would rebuild the forbidden column where no CHECK can
/// object. It is the instrument's own term.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';

class GovernanceScreen extends StatefulWidget {
  const GovernanceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried only so the module strip can hand it back. This screen sends no company selection:
  /// a governance act belongs to a legal entity, and which entities a reader reaches is the
  /// server's answer.
  final FiltersController filters;

  @override
  State<GovernanceScreen> createState() => _GovernanceScreenState();
}

class _GovernanceScreenState extends State<GovernanceScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  int? _entityId;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final repository = LegalRepository(widget.auth.api);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.governance.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 4),
        load: () async {
          final entities = listOf(mapOf(await repository.entities())['data']);

          if (entities.isEmpty) return <String, dynamic>{'entities': const []};

          _entityId ??= (mapOf(entities.first)['id'] as num?)?.toInt();

          return <String, dynamic>{
            'entities': entities,
            'acts': await repository.governanceActs(_entityId!),
            'standing': await repository.governanceStanding(_entityId!),
          };
        },
        builder: (context, payload, state) {
          final entities = listOf(payload['entities']);

          if (entities.isEmpty) {
            return StateBlock(
              state: LoadState.empty,
              title: strings('legal.governance.noEntity'),
              body: strings('legal.governance.noEntityBody'),
            );
          }

          return _Body(
            auth: widget.auth,
            filters: widget.filters,
            entities: entities,
            entityId: _entityId,
            onEntity: (id) {
              setState(() => _entityId = id);
              _view.currentState?.refresh();
            },
            acts: mapOf(payload['acts']),
            standing: mapOf(payload['standing']),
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
    required this.entityId,
    required this.onEntity,
    required this.acts,
    required this.standing,
  });

  final AuthController auth;
  final FiltersController filters;
  final List<dynamic> entities;
  final int? entityId;
  final ValueChanged<int?> onEntity;
  final Map<String, dynamic> acts;
  final Map<String, dynamic> standing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final existence = mapOf(mapOf(standing['data'])['existence']);
    final lifecycle = mapOf(mapOf(standing['data'])['lifecycle']);
    final rows = listOf(acts['data']);
    final note = strings.isArabic ? mapOf(acts['meta'])['note_ar'] : mapOf(acts['meta'])['note'];

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        LegalModuleStrip(current: LegalModule.governance, auth: auth, filters: filters),

        if (entities.length > 1) ...[
          _EntityChooser(entities: entities, entityId: entityId, onEntity: onEntity),
          const SizedBox(height: 14),
        ],

        // What stands behind the company's existence, which is the question the register is read
        // to answer, said before the owner tries a move and meets a refusal.
        SectionCard(
          title: strings('legal.governance.standing'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              StatusChip(
                existence['supported'] == true
                    ? strings('legal.governance.existenceSupported')
                    : strings('legal.governance.existenceUnsupported'),
                tone: existence['supported'] == true ? colors.positive : colors.warning,
              ),
              for (final problem in listOf(existence['problems'])) ...[
                const SizedBox(height: 6),
                Text(
                  strings.or('legal.governance.problem.$problem', '$problem'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
              if (lifecycle.isNotEmpty) ...[
                const SizedBox(height: 14),
                Text(
                  strings('legal.governance.moves'),
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: colors.muted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                for (final entry in lifecycle.entries) ...[
                  const SizedBox(height: 7),
                  _Move(status: entry.key, readiness: mapOf(entry.value)),
                ],
              ],
            ],
          ),
        ),

        const SizedBox(height: 14),

        SectionCard(
          title: strings('legal.governance.register'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (note is String && note.isNotEmpty)
                Text(note, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
              if (rows.isEmpty) ...[
                const SizedBox(height: 10),
                Text(
                  strings('legal.governance.noActs'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
              for (final raw in rows.whereType<Map>()) ...[
                const SizedBox(height: 14),
                _Act(act: raw.cast<String, dynamic>()),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

/// One move, and why it is open or closed.
///
/// One per row rather than inline: the reason a move is closed is a sentence, and a sentence
/// wrapped between two chips reads as belonging to the wrong one.
class _Move extends StatelessWidget {
  const _Move({required this.status, required this.readiness});

  final String status;
  final Map<String, dynamic> readiness;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final ready = readiness['ready'] == true;
    final problems = listOf(readiness['problems']);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 104,
          child: StatusChip(
            strings.or('legal.governance.entityStatus.$status', status),
            tone: ready ? colors.positive : colors.muted,
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            ready
                ? strings('legal.governance.moveReady')
                : strings.or('legal.governance.problem.${problems.firstOrNull}', ''),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ),
      ],
    );
  }
}

/// One act: what was decided, and separately what an authority recorded about it.
class _Act extends StatelessWidget {
  const _Act({required this.act});

  final Map<String, dynamic> act;

  /// The tone of a state chip.
  ///
  /// `recorded` is informational and not positive, deliberately: a recorded act is a complete
  /// record of a decision and not an accomplished legal fact, and green is what a reader reads as
  /// "done". The proof's own phrase below is where green belongs.
  Color _tone(PremierColors colors) => switch (act['record_state']) {
    'recorded' => colors.info,
    'withdrawn' => colors.warning,
    _ => colors.muted,
  };

  /// What this act's proofs say, in one phrase, never as "registered" or "not registered".
  String _authorityRecord(Strings strings) {
    final proofs = listOf(act['registrations']).whereType<Map>().toList();

    if (proofs.isEmpty) return strings('legal.governance.noAuthorityRecord');

    final standing = proofs.where((proof) => proof['standing'] == true).toList();

    if (standing.isEmpty) return strings('legal.governance.noStandingProof');

    return strings('legal.governance.registeredWithAuthority', {
      'party': '${standing.first['external_party'] ?? '—'}',
    });
  }

  /// The requirement, where `unknown` is never shown as a negative: nobody has looked, which is
  /// not the same as no.
  String _requirement(Strings strings) {
    final proofs = listOf(act['registrations']).whereType<Map>().toList();
    final requirement = proofs.isEmpty ? act['default_requirement'] : proofs.first['requirement'];

    return strings.or('legal.governance.requirement.${requirement ?? 'unknown'}', '—');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final masked = act['masked'] == true;
    final title = masked
        ? strings('legal.governance.titleWithheld')
        : '${(strings.isArabic ? act['title_ar'] : act['title']) ?? act['title'] ?? ''}';

    final term = [act['operative_from'], act['operative_to']].whereType<String>().toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 6,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StatusChip(
              strings.or('legal.governance.state.${act['record_state']}', '${act['record_state']}'),
              tone: _tone(colors),
            ),
            Text(
              strings.or('legal.governance.kind.${act['kind']}', '${act['kind']}'),
              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
            if (masked)
              Text(
                strings('legal.governance.masked'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
          ],
        ),
        const SizedBox(height: 6),
        Text(title, style: theme.textTheme.bodyMedium),
        const SizedBox(height: 8),
        _Fact(
          label: strings('legal.governance.decidedOn'),
          value: act['decided_on_is_unknown'] == true
              ? strings('legal.governance.decisionDateUnknown')
              : formats.date(act['decided_on'] as String?),
        ),
        if (act['decided_by_body'] != null)
          _Fact(
            label: strings('legal.governance.decidedBy'),
            value: strings.or(
              'legal.governance.body.${act['decided_by_body']}',
              '${act['decided_by_body']}',
            ),
          ),
        // The instrument's own term, NOT when it took effect: see the note at the top of this file
        // on the column M5d refused to carry.
        if (term.isNotEmpty)
          _Fact(
            label: strings('legal.governance.instrumentTerm'),
            value: term.map(formats.date).join(' – '),
          ),
        _Fact(label: strings('legal.governance.authorityRecord'), value: _authorityRecord(strings)),
        _Fact(
          label: strings('legal.governance.registrationRequirement'),
          value: _requirement(strings),
        ),
      ],
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11.5),
          ),
          Text(value, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}

class _EntityChooser extends StatelessWidget {
  const _EntityChooser({required this.entities, required this.entityId, required this.onEntity});

  final List<dynamic> entities;
  final int? entityId;
  final ValueChanged<int?> onEntity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SectionCard(
      title: strings('legal.governance.entity'),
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
