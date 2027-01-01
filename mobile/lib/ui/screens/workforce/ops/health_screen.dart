/// Whether the work of an office gets done: the way it takes, broken where it stands still; what a person can do about that and
/// what rests until it is tried again; and the measures behind it. Every number with its unit, and no mark over all.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show FactRow;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'health_words.dart';
import 'ops_parts.dart';
import 'ops_words.dart';
import 'running_way.dart';

class HealthScreen extends StatefulWidget {
  const HealthScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<HealthScreen> createState() => _HealthScreenState();
}

class _HealthScreenState extends State<HealthScreen> {
  /// Over all offices, for whoever administers the installation. It names no company.
  bool _isOfAll = false;

  bool get _mayAll => widget.auth.user?.can('workforce.administer') ?? false;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.health',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final strings = Strings.of(context);
      final OpsRepository ops = opsOf(office, widget.filters);
      final isOfAll = _isOfAll && _mayAll;

      return [
        if (_mayAll)
          CenterTabs(
            tabs: [
              for (final whose in const ['office', 'installation'])
                (whose, opsSay(strings, 'health.$whose')),
            ],
            value: isOfAll ? 'installation' : 'office',
            onChanged: (whose) => setState(() => _isOfAll = whose == 'installation'),
          ),
        AsyncSection<Json>(
          key: ValueKey(isOfAll),
          rows: 8,
          panel: true,
          load: isOfAll ? ops.running : ops.health,
          builder: (context, answer) => _Health(
            answer,
            tap: tapFrom(context, office, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ];
    },
  );
}

class _Health extends StatelessWidget {
  const _Health(this.answer, {required this.tap});

  final Json answer;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final now = mapOf(answer['data']);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    Widget way(Cuts? grip) => _Way(now, grip: grip);
    Widget needs(Cuts? grip) => _NeedsALook(now, tap: tap, grip: grip);
    final rest = [
      _Numbers(now),
      _Skills(rowsOf(now['tools'])),
      if (rowsOf(now['what_is_done']) case final rules when rules.isNotEmpty) _WhatIsDone(rules),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        const EachMinute(),
        OldNote(answer),
        if (isWide)
          Sides([way(null), Aside(needs(null)), for (final one in rest) Aside(one)])
        else ...[
          LedPair(above: way, below: needs),
          ...rest,
        ],
      ],
    );
  }
}

class _Way extends StatelessWidget {
  const _Way(this.now, {this.grip});

  final Json now;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: opsSay(Strings.of(context), 'health.way'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final foot = Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              now['offices'] == null
                  ? opsSay(strings, 'health.subtitle', {'hours': isolated('${now['hours'] ?? 24}')})
                  : opsSay(strings, 'health.installationNote'),
              style: context.type.bodySmall,
            ),
            Text(
              opsPhone(strings, 'countedAt', {'when': momentInRow(context, now['as_of'])}),
              style: context.type.bodySmall,
            ),
          ],
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            RunningWay(now),
            if (grip case final cut?) AboveGrip(cut, child: foot) else foot,
          ],
        );
      },
    ),
  );
}

/// How much stands still, each with what a person can do about it, and what rests until it is tried again. Where neither is
/// so, that everything runs.
class _NeedsALook extends StatelessWidget {
  const _NeedsALook(this.now, {required this.tap, this.grip});

  final Json now;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (still, rests) = (standsStill(context, now), restsNow(context, now));

    return Tile(
      block: (hues) => still.isNotEmpty
          ? hues.coral
          : rests.isNotEmpty
          ? hues.amber
          : hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final models = modelSays(strings, mapOf(now['models']));
          final isWell = still.isEmpty && rests.isEmpty;
          final head = isWell
              ? NameText(opsSay(strings, 'health.good'), style: FigureSize.head.words(context))
              : Headline(opsPhone(strings, still.isEmpty ? 'health.again' : 'health.still'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (grip case final cut?) BesideGrip(cut, child: head) else head,
                  if (still.isNotEmpty)
                    Text('${still.length}', style: FigureSize.lead.style(context)),
                ],
              ),
              for (final one in still) _still(context, strings, one),
              if (still.isNotEmpty && rests.isNotEmpty)
                Text(opsPhone(strings, 'health.again'), style: context.type.bodySmall),
              for (final one in rests)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ProseText(one.says, style: context.type.titleSmall),
                    if (one.does.isNotEmpty) ProseText(one.does, style: context.type.bodySmall),
                  ],
                ),
              if (isWell)
                ProseText(models, style: context.type.bodyMedium)
              else if (still.isEmpty || rests.isEmpty)
                ProseText(
                  opsPhone(strings, still.isEmpty ? 'health.stillNone' : 'health.againNone'),
                  style: context.type.bodySmall,
                ),
            ],
          );
        },
      ),
    );
  }

  Widget _still(BuildContext context, Strings strings, Standstill one) {
    final open = tap(one.to);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText(one.says, style: context.type.titleSmall),
        if (ageOf(strings, one.since, now['as_of']) case final age?)
          Text(asALine(age), style: context.type.bodySmall),
        if (open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(one.does, onPressed: open),
          )
        else if (one.does.isNotEmpty && one.to == null)
          ProseText(one.does, style: context.type.bodySmall),
      ],
    );
  }
}

/// What the way does not say: each number with its unit. What was not asked for of this reader is left out, what is not known
/// is said to be unknown, and what is nought is named in one line.
class _Numbers extends StatelessWidget {
  const _Numbers(this.now);

  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'health.$key', args);
    final [runs, work, heard] = [
      for (final part in const ['runs', 'work', 'heard']) mapOf(now[part]),
    ];
    final queue = mapOrNull(now['queue']);
    final hasEnded = (runs['ended'] as num? ?? 0) > 0;
    final counts = <(String, Object?)>[
      if (mapOrNull(now['offices']) case final offices?) ('offices', offices['on']),
      ('open', work['open']),
      ('overdue', work['overdue']),
      if (work.containsKey('waits_for_a_budget')) ('money', work['waits_for_a_budget']),
      ('failed', runs['failed']),
      ('again', runs['tried_again']),
      ('taken', runs['taken_up_again']),
      if (queue != null) ('jobs', queue['jobs']),
      ('tokens', runs['tokens']),
      ('pages', runs['pages']),
      ('heard', heard['came']),
      ('heardWaiting', heard['waiting']),
    ];
    final noughts = [
      for (final (key, count) in counts)
        if (count == 0) amidLine(t(key)),
    ];

    return RowPanel(
      title: t('work'),
      foot: noughts.isEmpty
          ? null
          : Text(
              t('noughts', {'names': together(strings, noughts)}),
              style: context.type.bodySmall,
            ),
      children: [
        for (final (key, count) in counts)
          if (count != 0)
            FactRow(
              t(key),
              value: count == null ? t('notKnown') : countOf(context, count),
              quiet: count == null,
            ),
        if (work['oldest'] != null)
          FactRow(
            t('oldest'),
            value:
                sinceSaid(context, work['oldest'], now['as_of']) ??
                momentInRow(context, work['oldest']),
          ),
        if (runs['seconds_most'] case final num most)
          FactRow(t('most'), value: soLong(strings, most))
        else if (hasEnded)
          FactRow(t('most'), value: t('notKnown'), quiet: true),
        FactRow(t('models'), value: modelSays(strings, mapOf(now['models']))),
      ],
    );
  }
}

/// The skills by how often they were used. What failed or was refused is said only where it was.
class _Skills extends StatelessWidget {
  const _Skills(this.tools);

  final List<Json> tools;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = [for (final tool in tools) (tool['used'] as num? ?? 0).toDouble()]..sort();

    return RowPanel(
      title: opsSay(strings, 'health.tools'),
      about: tools.isEmpty ? null : opsSay(strings, 'health.used'),
      children: [
        if (tools.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: ProseText(opsSay(strings, 'health.noTools')),
          ),
        for (final tool in tools)
          EntryRow(
            name: skillCalled(strings, tool['names']),
            figureText: countOf(context, tool['used']),
            about: together(strings, _told(context, strings, tool)),
            beneath: ExcludeSemantics(
              child: InHue(
                (hues) => hues.sky,
                child: Bullet(
                  value: (tool['used'] as num? ?? 0).toDouble(),
                  of: most.last,
                  high: 6,
                ),
              ),
            ),
          ),
      ],
    );
  }

  /// Of facts on one line the first keeps its capital.
  List<String> _told(BuildContext context, Strings strings, Json tool) {
    final facts = [
      for (final key in const ['failed', 'refused'])
        if (tool[key] != 0)
          '${opsSay(strings, 'health.$key')}: ${isolated(countOf(context, tool[key]))}',
      if (tookSo(context, tool['ms']) case final time?)
        opsPhone(strings, 'health.takes', {'time': time}),
      if (tool['last_at'] != null)
        opsPhone(strings, 'health.lastAt', {'when': momentInRow(context, tool['last_at'])}),
    ];

    return [...facts.take(1), for (final one in facts.skip(1)) amidLine(one)];
  }
}

/// What is done by itself when something goes wrong, and who is asked: folded, for it is read once.
class _WhatIsDone extends StatelessWidget {
  const _WhatIsDone(this.rules);

  final List<Json> rules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'health.$key');

    return RowPanel(
      children: [
        FoldRow(
          name: t('done'),
          about: t('doneSays'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final rule in rules)
                EntryRow(
                  name: saidIn(strings, rule['what']) ?? '',
                  about: saidIn(strings, rule['done']),
                  under: together(strings, [
                    if (rule['by_itself'] == true) t('byItself'),
                    opsPhone(strings, 'health.asks', {'who': t('whom.${rule['asks']}')}),
                  ]),
                ),
            ],
          ),
        ),
      ],
    );
  }
}
