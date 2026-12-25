/// One day of the adviser, each piece of work with what came of it, and the days before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show FoldedPart;
import '../parts/asked_acts.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/told.dart';
import '../parts/words.dart' show PartsBelow, beside;
import 'officer_words.dart';

/// So many sentences of a piece of work are read at once; the others are opened.
const _first = 4;

/// How much it did that day and under which mandate, and each piece of work: what asks for an answer first.
class OfficerDay extends StatelessWidget {
  const OfficerDay(this.run, {super.key, required this.desk, required this.mayAnswer});

  /// A run with its `steps`.
  final Json run;
  final OfficerDesk desk;
  final bool mayAnswer;

  @override
  Widget build(BuildContext context) {
    final used = mapOf(run['used']);
    final groups = inGroups(rowsOf(run['steps']));
    final folded = groups.where((group) => group.isFolded).toList();
    String name(({String key, bool isFolded, List<Json> steps}) group) =>
        told(context, 'day.groups.${group.key}');

    return PartsBelow([
      SectionCard(
        title: told(context, 'day.title', {'day': isolated(dayOf(context, run['on_day']) ?? '')}),
        child: PartsBelow(spacing: 8, [
          Align(alignment: AlignmentDirectional.centerStart, child: runChip(context, run)),
          ProseText(
            [
              told(context, 'day.used', {
                'steps': countOf(context, used['steps']),
                'minutes': countOf(context, used['minutes']),
              }),
              if (run['mandate_version'] case final version?)
                told(context, 'day.under', {'n': countOf(context, version)})
              else
                told(context, 'day.underUsual'),
              if (run['stopped_by'] case final String who)
                told(context, 'day.stoppedBy', {'who': isolated(who)}),
            ].join(' '),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ]),
      ),
      for (final group in groups)
        if (!group.isFolded)
          RowsCard(
            title: name(group),
            most: 10,
            rows: [for (final one in group.steps) _Work(one, desk: desk, mayAnswer: mayAnswer)],
          ),
      if (folded.isNotEmpty)
        Card(
          clipBehavior: Clip.antiAlias,
          child: Column(
            children: [
              for (final (index, group) in folded.indexed) ...[
                if (index > 0) const Divider(),
                FoldedPart(
                  title: '${name(group)} (${countOf(context, group.steps.length)})',
                  rows: true,
                  children: [
                    FewRows([
                      for (final one in group.steps) _Work(one, desk: desk, mayAnswer: mayAnswer),
                    ], most: 20),
                  ],
                ),
              ],
            ],
          ),
        ),
    ]);
  }
}

/// How it ended, what came of it, what could not be done and why. One that asks first is answered here by
/// whoever may.
class _Work extends StatelessWidget {
  const _Work(this.step, {required this.desk, required this.mayAnswer});

  final Json step;
  final OfficerDesk desk;
  final bool mayAnswer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final cameTo = mapOf(step['came_to']);
    final came = [
      ...sentencesOf(strings, cameTo['did']),
      for (final what in sentencesOf(strings, cameTo['could_not']))
        told(context, 'day.couldNot', {'what': what}),
    ];
    final takes = shareOf(step['takes'])?.toInt() ?? 0;

    PageAct answer({required bool yes}) => pressAct(
      told(context, yes ? 'day.yes' : 'day.no'),
      send: () => desk.repository.answerStep(step['id'], yes: yes),
      done: told(context, yes ? 'day.yesSaid' : 'day.noSaid'),
    );

    return RowTile(
      title: sentence(context, step['work']) ?? '',
      chips: [workChip(context, step['state'])],
      lines: [
        sentence(context, step['why']),
        ...came.take(_first),
        if (step['withheld'] == true) told(context, 'day.withheld'),
        if (step['answered_by'] case final String who)
          told(context, 'day.answered', {'who': isolated(who)}),
        if (takes > 1) strings.plural('strategy.cso.officer.day.tries', takes),
        if (moment(context, step['ended_at']) case final ended?)
          told(context, 'day.ended', {'when': isolated(ended)})
        else if (dayOf(context, step['due_on']) case final day?)
          told(context, 'day.due', {'day': isolated(day)}),
      ],
      children: [
        if (came.length > _first)
          Folded(
            title: told(context, 'day.more'),
            bare: true,
            children: [Dotted(came.skip(_first).toList())],
          ),
        if (mayAnswer && keyOf(step['state']) == 'waits_for_a_yes')
          ActBar(first: answer(yes: true), others: [answer(yes: false)]),
      ],
    );
  }
}

/// Every day it worked, by page. One of them opens on a page of its own.
class OfficerDays extends StatelessWidget {
  const OfficerDays({super.key, required this.desk});

  final OfficerDesk desk;

  @override
  Widget build(BuildContext context) => CenterList(
    title: told(context, 'days.title'),
    ask: (_, page) => desk.repository.days(page),
    none: (_, {required isNarrowed}) => told(context, 'days.none'),
    row: (run) {
      final (byState, used) = (mapOf(run['steps_by_state']), mapOf(run['used']));
      final strings = Strings.of(context);

      return RowTile(
        title: dayOf(context, run['on_day']) ?? '',
        chips: [runChip(context, run)],
        lines: [
          beside(strings, [
            for (final state in workStates)
              if ((shareOf(byState[state]) ?? 0) > 0)
                told(context, 'days.counts.$state', {'n': countOf(context, byState[state])}),
          ]),
          beside(strings, [
            for (final what in const ['steps', 'minutes'])
              '${told(context, 'days.$what')}: ${countOf(context, used[what])}',
          ]),
        ],
        onTap: desk.opens(context, 'run=${run['id']}'),
      );
    },
  );
}
