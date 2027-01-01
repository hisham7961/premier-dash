/// One schedule: what comes again and by whom, as a sentence, with its last times drawn up to the next; then when that is, or
/// what keeps it from coming; and what else was set for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/last_answers.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show FactRow;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show workSay;
import '../workforce_page.dart';
import 'hours_of_day.dart' show HourThatComes;
import 'ops_parts.dart';
import 'ops_words.dart';
import 'schedule_acts.dart';
import 'set_schedule.dart';
import 'times_of_it.dart';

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
    hasSides: true,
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

            final bringsOn = listOfActs(one).where(_bringsOn.contains).firstOrNull;

            return SaysItsActs(
              _foot,
              says: bringsOn == null ? null : opsSay(strings, 'acts.${bringsOn}Body'),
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

/// The acts that bring it on where it does not come.
const _bringsOn = {'turn_on', 'go_on'};

class _Schedule extends StatelessWidget {
  const _Schedule(this.one, {required this.ops, required this.isOld, required this.tap});

  final Json one;
  final OpsRepository ops;
  final bool isOld;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final about = _About(one, tap: tap);
    final every = rowsOf(one['before']).isEmpty ? null : EveryTime(one, tap: tap);
    Widget told(Cuts? grip) => _WhatItDoes(one, tap: tap, grip: grip);
    Widget next(Cuts? grip) => _Next(one, ops: ops, isOld: isOld, tap: tap, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        OldNote(one),
        if (isWide)
          Sides([told(null), Aside(next(null)), Aside(about), ?every])
        else ...[
          LedPair(above: told, below: next),
          about,
          ?every,
        ],
      ],
    );
  }
}

/// The sentence of it with whoever does it, and its last times up to the next.
class _WhatItDoes extends StatelessWidget {
  const _WhatItDoes(this.one, {required this.tap, this.grip});

  final Json one;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: opsSay(Strings.of(context), 'schedule.what'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final who = mapOrNull(one['who']);
        Widget never(BuildContext context) =>
            Text(opsSay(strings, 'schedules.never'), style: context.type.titleSmall);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            ProseText(rhythmSaid(strings, one), style: context.type.titleLarge),
            if (who != null)
              WhoLine(who, size: 44, onTap: tap(who['to'] as String?))
            else if (one['does'] == 'day_end')
              SaidMark(opsSay(strings, 'coming.summary'), Signal.none, Signs.paper)
            else
              QuietLine(strings('workforce.parts.nobody')),
            if (rowsOf(one['before']).isNotEmpty)
              TimesOfIt(one, tap: tap, grip: grip)
            else if (grip case final cut?)
              AboveGrip(cut, child: never(context))
            else
              never(context),
          ],
        );
      },
    ),
  );
}

/// When it comes next, or what keeps it from coming, on the colour of how it stands. Lime is only where this reader has the
/// word that brings it on, and has it under the thumb.
class _Next extends StatelessWidget {
  const _Next(this.one, {required this.ops, required this.isOld, required this.tap, this.grip});

  final Json one;
  final OpsRepository ops;
  final bool isOld;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final stands = standsAs(one);
    final isTheirs = !isOld && listOfActs(one).any(_bringsOn.contains);
    final isDue = comingOf([one]).due.isNotEmpty;
    // On a schedule that is on the server names what it waits for before its next time.
    final isHeld = stands == 'on' && heldBy(Strings.of(context), one) != null;

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      block: isTheirs
          ? null
          : (hues) => switch (stands) {
              'on' => isDue || isHeld ? hues.amber : hues.sky,
              'paused' => hues.amber,
              'stopped' => hues.coral,
              _ => hues.mute,
            },
      grip: grip,
      child: Builder(builder: (context) => _said(context, stands, isDue: isDue)),
    );
  }

  Widget _said(BuildContext context, String stands, {required bool isDue}) {
    final strings = Strings.of(context);
    String all(String key, [Map<String, Object?>? args]) => opsSay(strings, 'schedules.$key', args);
    final why = heldBy(strings, one);
    final since = mapOrNull(one['paused'])?['since'];
    final there = switch (one['next_there']) {
      final String there when there.length >= 16 => there,
      _ => null,
    };
    final state = NameText(
      stateWord(strings, StateOf.schedule, stands),
      style: FigureSize.high.words(context),
    );
    final head = there != null
        ? HourThatComes(one, says: isDue ? opsSay(strings, 'health.dueOne') : all('next'))
        : one['next_at'] != null
        ? Text(thereOf(context, null, one['next_at']), style: FigureSize.high.words(context))
        : state;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (grip case final cut?) BesideGrip(cut, child: head) else head,
        if (stands == 'on' && why != null)
          Text(opsPhone(strings, 'against'), style: context.type.bodySmall),
        if (why != null) ProseText(why, style: context.type.titleMedium),
        if (since != null)
          Text(
            all('pausedSince', {'when': thereOf(context, mapOf(one['paused'])['there'], since)}),
            style: context.type.bodySmall,
          ),
        if (rowsOf(one['ways']).isNotEmpty) WaysOut(one['ways'], tap: tap),
        if (stands != 'ended' && !isOld && listOfActs(one).isNotEmpty)
          NextTimes(
            ops,
            rhythmOfSchedule(one),
            told: there,
            title: opsPhone(
              strings,
              'times.${switch (stands) {
                'paused' => 'ifGoes',
                'proposed' || 'stopped' => 'ifOn',
                _ => 'next',
              }}',
            ),
            clock: one['clock'],
          ),
      ],
    );
  }
}

/// For whom it is done and what was set for it. What its name says already is not said again.
class _About extends StatelessWidget {
  const _About(this.one, {required this.tap});

  final Json one;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'schedule.$key');
    final whose = mapOrNull(one['for']);
    final terms = tap(mapOf(one['who'])['to'] as String?);
    final name = saidIn(strings, one['names']);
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

    return RowPanel(
      title: t('about'),
      foot: Text(opsSay(strings, 'schedules.gives'), style: context.type.bodySmall),
      children: [
        if (whose != null) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Text(t('for'), style: context.type.bodySmall),
          ),
          WhoLine(whose, onTap: tap(whose['to'] as String?), beneath: QuietLine(t('forNote'))),
        ],
        for (final (key, said) in facts)
          if (said != null && said.isNotEmpty && said != name)
            FactRow(t(key), value: isolated(said)),
        if (one['of_the_terms'] == true) ...[
          QuietLine(t('by_terms')),
          if (terms != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(opsSay(strings, 'acts.terms'), onPressed: terms),
            ),
        ] else if (one['proposed_by_the_employee'] == true)
          QuietLine(opsSay(strings, 'schedules.proposedBy')),
      ],
    );
  }
}
