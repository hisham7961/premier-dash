/// One schedule: what comes again, by whom, when and for whom, as a sentence; its next times by the clock of the
/// place, what stands against the next one, and what came of each of the last.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/last_answers.dart';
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
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show workSay;
import '../workforce_page.dart';
import 'ops_parts.dart';
import 'ops_words.dart';
import 'schedule_acts.dart';
import 'set_schedule.dart';
import '../parts/ways_out.dart';

class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen> {
  final _foot = FootActs();

  /// As it was read last: an act tells the server what the reader saw.
  Json _now = const {};

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.schedules.item',
    auth: widget.auth,
    filters: widget.filters,
    title: _now.isEmpty ? null : scheduleCalled(Strings.of(context), _now),
    foot: FootBar(_foot),
    regions: (context, office) {
      final strings = Strings.of(context);
      final ops = opsOf(office, widget.filters);

      return [
        RecordSection(
          missing: opsSay(strings, 'schedule.goneBody'),
          load: () async {
            final one = await ops.schedule(widget.id);
            if (mounted) setState(() => _now = one);

            return one;
          },
          builder: (context, one) {
            final isOld = LastAnswers.heardAt(one) != null;

            return SaysItsActs(
              _foot,
              acts: isOld
                  ? const []
                  : scheduleActs(
                      strings,
                      ops,
                      one,
                      now: () => _now,
                      change: (page) => setSchedule(
                        page,
                        auth: widget.auth,
                        filters: widget.filters,
                        schedule: _now,
                      ),
                    ),
              child: _Schedule(
                one,
                ops: ops,
                isOld: isOld,
                tap: tapFrom(context, office, auth: widget.auth, filters: widget.filters),
              ),
            );
          },
        ),
      ];
    },
  );
}

class _Schedule extends StatelessWidget {
  const _Schedule(this.one, {required this.ops, required this.isOld, required this.tap});

  final Json one;
  final OpsRepository ops;
  final bool isOld;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'schedule.$key', args);
    String all(String key, [Map<String, Object?>? args]) => opsSay(strings, 'schedules.$key', args);
    final theme = Theme.of(context).textTheme;
    final stands = standsAs(one);
    final why = heldBy(strings, one);
    final paused = mapOrNull(one['paused']);
    final last = mapOrNull(one['last']);
    final (who, whose) = (mapOrNull(one['who']), mapOrNull(one['for']));
    final times = rowsOf(one['before']);
    final facts = [
      ('kind', saidIn(strings, mapOf(one['method'])['names'])),
      ('question', one['question'] as String?),
      (
        'purpose',
        switch (one['purpose']) {
          final String words => words,
          final said => saidIn(strings, said),
        },
      ),
      (
        'priority',
        one['does'] != 'day_end' ? workSay(strings, 'priority.${one['priority']}') : null,
      ),
      ('from', one['from_on'] == null ? null : dayOf(context, one['from_on'])),
    ];
    // Whether it goes on is still asked of somebody. Then these are the times it would have.
    final isWaiting = const {'proposed', 'paused', 'stopped'}.contains(stands);
    // On a schedule that is on the server names what it waits for before its next time.
    final against = why != null && stands == 'on';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        OldNote(one),
        SectionCard(
          title: t('what'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              ProseText(rhythmSaid(strings, one), style: theme.titleMedium),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StateMark(StateOf.schedule, stands, why: against ? null : why),
              ),
              if (paused?['since'] != null)
                QuietLine(
                  all('pausedSince', {'when': thereOf(context, paused!['there'], paused['since'])}),
                ),
              if (one['of_the_terms'] == true) ...[
                QuietLine(t('by_terms')),
                if (tap(who?['to'] as String?) case final open?)
                  LinkLine(opsSay(strings, 'acts.terms'), open),
              ] else if (one['proposed_by_the_employee'] == true)
                QuietLine(all('proposedBy')),
              QuietLine(all('gives')),
            ],
          ),
        ),
        SectionCard(
          title: all('next'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              ProseText(
                one['next_at'] == null
                    ? all('noTime', {'state': strings('workforce.parts.states.schedule.$stands')})
                    : thereOf(context, one['next_there'], one['next_at']),
                style: theme.titleMedium,
              ),
              if (against) ...[
                ProseText(opsPhone(strings, 'against'), style: theme.titleSmall),
                WarnLine(why),
              ],
              if (stands != 'ended' && !isOld && listOfActs(one).isNotEmpty)
                NextTimes(
                  ops,
                  rhythmOfSchedule(one),
                  title: opsPhone(
                    strings,
                    'times.${!isWaiting
                        ? 'next'
                        : stands == 'paused'
                        ? 'ifGoes'
                        : 'ifOn'}',
                  ),
                  clock: one['clock'],
                ),
            ],
          ),
        ),
        SectionCard(
          title: all('last'),
          child: last == null
              ? ProseText(all('never'))
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 6,
                  children: [
                    ProseText(dayOf(context, last['slot']), style: theme.titleSmall),
                    CameTo(last, tap: tap),
                    if (rowsOf(last['ways']).isNotEmpty) WaysOut(last['ways'], tap: tap),
                    if ((one['missed_in_a_row'] as num? ?? 0) > 1)
                      WarnLine(
                        strings.plural(
                          'workforce.ops.schedules.missedInARow',
                          (one['missed_in_a_row'] as num).toInt(),
                        ),
                      ),
                  ],
                ),
        ),
        RowsCard(
          title: t('times'),
          empty: t('noTimes'),
          most: 5,
          rows: [
            for (final time in times)
              RowTile(
                title: dayOf(context, time['slot']),
                children: [CameTo(time, tap: tap)],
              ),
          ],
        ),
        SectionCard(
          title: t('who'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              if (who != null)
                WhoLine(who, size: 36, onTap: tap(who['to'] as String?))
              else if (one['does'] == 'day_end')
                SaidMark(opsSay(strings, 'coming.summary'), Signal.none, Signs.paper)
              else
                QuietLine(strings('workforce.parts.nobody')),
              if (whose != null) ...[
                ProseText(t('for'), style: theme.titleSmall),
                WhoLine(whose, size: 36, onTap: tap(whose['to'] as String?)),
                QuietLine(t('forNote')),
              ],
              for (final (key, said) in facts)
                if (said != null && said.isNotEmpty) FactRow(t(key), value: isolated(said)),
            ],
          ),
        ),
      ],
    );
  }
}
