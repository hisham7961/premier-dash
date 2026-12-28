/// Whether the work of an office gets done: what stands still and since when, what rests and when it is tried again,
/// what a person can do about it, and the measures behind that. Every number with its unit, and no mark over all.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../workforce_page.dart';
import 'health_words.dart';
import 'ops_parts.dart';
import 'ops_words.dart';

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
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'health.$key', args);
    final now = mapOf(answer['data']);
    final (still, rests) = (standsStill(context, now), restsNow(context, now));
    final tools = rowsOf(now['tools']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        const EachMinute(),
        OldNote(answer),
        ProseText(
          now['offices'] == null
              ? t('subtitle', {'hours': isolated('${now['hours'] ?? 24}')})
              : t('installationNote'),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        if (still.isEmpty && rests.isEmpty)
          SectionCard(
            title: opsPhone(strings, 'health.still'),
            child: SaidMark(t('good'), Signal.positive, Signs.check),
          )
        else ...[
          RowsCard(
            title: opsPhone(strings, 'health.still'),
            empty: opsPhone(strings, 'health.stillNone'),
            rows: [for (final one in still) _Trouble(one, open: tap(one.to), asOf: now['as_of'])],
          ),
          RowsCard(
            title: opsPhone(strings, 'health.again'),
            empty: opsPhone(strings, 'health.againNone'),
            rows: [
              for (final one in rests)
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 3,
                    children: [
                      ProseText(one.says, style: Theme.of(context).textTheme.bodyMedium),
                      if (one.does.isNotEmpty) QuietLine(one.does),
                    ],
                  ),
                ),
            ],
          ),
        ],
        ..._measures(context, strings, t, now),
        RowsCard(
          title: t('tools'),
          empty: t('noTools'),
          most: 5,
          rows: [
            for (final tool in tools)
              RowTile(
                title: skillCalled(strings, tool['names']),
                lines: [
                  opsPhone(strings, 'health.usedSo', {
                    for (final key in const ['used', 'failed', 'refused'])
                      key: isolated(countOf(context, tool[key])),
                  }),
                  if (tookSo(context, tool['ms']) case final time?)
                    opsPhone(strings, 'health.takes', {'time': time}),
                  if (tool['last_at'] != null)
                    opsPhone(strings, 'health.lastAt', {
                      'when': momentOf(context, tool['last_at']),
                    }),
                ],
              ),
          ],
        ),
        if (rowsOf(now['what_is_done']) case final rules when rules.isNotEmpty)
          Folded(
            title: t('done'),
            children: [
              QuietLine(t('doneSays')),
              for (final rule in rules)
                RowTile(
                  title: saidIn(strings, rule['what']) ?? '',
                  lines: [
                    saidIn(strings, rule['done']),
                    together(strings, [
                      if (rule['by_itself'] == true) t('byItself'),
                      opsPhone(strings, 'health.asks', {'who': t('whom.${rule['asks']}')}),
                    ]),
                  ],
                ),
            ],
          ),
        QuietLine(opsPhone(strings, 'countedAt', {'when': momentOf(context, now['as_of'])})),
      ],
    );
  }

  /// The measures, each with its unit. What was not asked for of this reader is left out, and what is not known is
  /// said to be unknown.
  List<Widget> _measures(
    BuildContext context,
    Strings strings,
    String Function(String key, [Map<String, Object?>? args]) t,
    Json now,
  ) {
    final [runs, work, schedules, heard, models] = [
      for (final part in const ['runs', 'work', 'schedules', 'heard', 'models']) mapOf(now[part]),
    ];
    final queue = mapOrNull(now['queue']);
    final hasEnded = ((runs['ended'] as num?) ?? 0) > 0;
    Widget count(String key, Object? of, {String? and}) =>
        FactRow(t(key), value: together(strings, [countOf(context, of), ?and]), quiet: of == null);
    Widget lasts(String key, Object? seconds) => FactRow(
      t(key),
      value: seconds is num
          ? soLong(strings, seconds)
          : hasEnded
          ? t('notKnown')
          : t('nothingEnded'),
      quiet: seconds is! num,
    );
    Widget card(String key, List<Widget> facts) => SectionCard(
      title: t(key),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: facts),
    );

    return [
      card('runs', [
        count('going', runs['going_on']),
        count(
          'waiting',
          runs['waiting'],
          and: runs['waiting_since'] == null
              ? null
              : t('waitingSince', {'when': momentOf(context, runs['waiting_since'])}),
        ),
        count('ended', runs['ended']),
        count('failed', runs['failed']),
        count('again', runs['tried_again']),
        count('taken', runs['taken_up_again']),
        lasts('half', runs['seconds_half']),
        lasts('most', runs['seconds_most']),
        count('tokens', runs['tokens']),
        count('pages', runs['pages']),
        if (queue != null)
          FactRow(
            t('jobs'),
            value: queue['jobs'] == null ? t('notKnown') : countOf(context, queue['jobs']),
            quiet: queue['jobs'] == null,
          ),
        if (runs['places'] case final num places)
          QuietLine(strings.plural('workforce.ops.health.places', places.toInt())),
        if (runs['gives_way_to'] != null) WarnLine(t('givesWay')),
      ]),
      card('work', [
        if (now['offices'] != null) count('offices', now['offices']),
        count('open', work['open']),
        count('overdue', work['overdue']),
        if (work.containsKey('waits_for_a_budget')) count('money', work['waits_for_a_budget']),
        if (work['oldest'] != null)
          FactRow(
            t('oldest'),
            value:
                sinceSaid(context, work['oldest'], now['as_of']) ??
                momentOf(context, work['oldest']),
          ),
      ]),
      card('rhythm', [
        count('on', schedules['on']),
        count('due', schedules['due_and_waiting']),
        count('missedShort', schedules['missed']),
        count('heard', heard['came']),
        count('heardWaiting', heard['waiting']),
      ]),
      card('clock', [
        for (final look in rowsOf(now['looks']))
          FactRow(
            t('look.${look['command']}'),
            value: look['last'] == null ? t('neverLooked') : momentOf(context, look['last']),
          ),
        FactRow(t('models'), value: modelSays(strings, models)),
      ]),
    ];
  }
}

/// Something that stands still, with what a person can do about it.
class _Trouble extends StatelessWidget {
  const _Trouble(this.it, {required this.open, required this.asOf});

  final Standstill it;
  final VoidCallback? open;
  final Object? asOf;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        WarnLine(it.says),
        if (ageOf(Strings.of(context), it.since, asOf) case final age?) QuietLine(asALine(age)),
        if (open != null)
          LinkLine(it.does, open!)
        else if (it.does.isNotEmpty && it.to == null)
          ProseText(it.does, style: Theme.of(context).textTheme.bodyMedium),
      ],
    ),
  );
}
