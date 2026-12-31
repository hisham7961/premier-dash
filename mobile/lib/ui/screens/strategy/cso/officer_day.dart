/// One day of the adviser, each piece of work with what came of it, and the days before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../core/api_client.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/told.dart';
import '../parts/words.dart' show beside;
import 'officer_words.dart';

/// So many sentences of a piece of work are read at once; the others are opened.
const _first = 4;

/// What asks before it goes on, on the day [run].
List<Json> asksOf(Json run) => [
  for (final group in inGroups(rowsOf(run['steps'])))
    if (group.key == 'asks') ...group.steps,
];

/// The work that asks for a yes, one piece at a time, answered where it stands.
class AsksForAYes extends StatelessWidget {
  const AsksForAYes(this.steps, {super.key, required this.desk, this.grip});

  final List<Json> steps;
  final OfficerDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    Answer answer(Json step, {required bool yes}) => Answer(
      told(context, yes ? 'day.yes' : 'day.no'),
      yes ? Signs.check : Signs.close,
      () async {
        final said = told(context, yes ? 'day.yesSaid' : 'day.noSaid');
        try {
          await doneOrReadAgain(context, () => desk.repository.answerStep(step['id'], yes: yes));
        } on ApiException catch (cause) {
          if (context.mounted) toast(context, cause.message);

          return false;
        }
        if (context.mounted) {
          toast(context, said);
          SectionedPage.refresh(context).ignore();
        }

        return true;
      },
      harms: !yes,
    );

    return Matters(
      [
        for (final step in steps)
          Matter(
            key: '${step['id']}',
            what: sentence(context, step['work']) ?? '',
            kind: sentence(context, step['duty']),
            why: sentence(context, step['why']),
            due: switch (dayOf(context, step['due_on'])) {
              final day? => told(context, 'day.due', {'day': isolated(day)}),
              null => null,
            },
            yes: answer(step, yes: true),
            no: answer(step, yes: false),
          ),
      ],
      grip: grip,
      title: told(context, 'day.groups.asks'),
      emptySays: told(context, 'day.none'),
    );
  }
}

/// How much it did that day and under which mandate, and its work by how it ended: each group opens where it stands,
/// and what asks or did not succeed is open.
class OfficerDay extends StatelessWidget {
  const OfficerDay(
    this.run, {
    super.key,
    required this.desk,
    required this.mayAnswer,
    this.isAnsweredAbove = false,
  });

  /// A run with its `steps`.
  final Json run;
  final OfficerDesk desk;
  final bool mayAnswer;

  /// What asks stands over this already, one at a time.
  final bool isAnsweredAbove;

  @override
  Widget build(BuildContext context) {
    final used = mapOf(run['used']);
    final groups = [
      for (final group in inGroups(rowsOf(run['steps'])))
        if (!(isAnsweredAbove && group.key == 'asks')) group,
    ];
    final first = groups.where((group) => !group.isFolded).firstOrNull;

    return RowPanel(
      title: told(context, 'day.title', {'day': isolated(dayOf(context, run['on_day']) ?? '')}),
      about: [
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
      beside: run['state'] == 'ended' ? null : runChip(context, run),
      children: [
        for (final group in groups)
          FoldRow(
            name: told(context, 'day.groups.${group.key}'),
            figureText: countOf(context, group.steps.length),
            isOpen: identical(group, first) || group.key == 'open',
            within: (context) => FewRows(
              [
                for (final one in group.steps)
                  _Work(one, desk: desk, mayAnswer: mayAnswer, saysState: group.key == 'open'),
              ],
              most: 10,
              isUnderHead: false,
            ),
          ),
      ],
    );
  }
}

/// How it ended, what came of it, what could not be done and why. One that asks first is answered here by
/// whoever may.
class _Work extends StatelessWidget {
  const _Work(this.step, {required this.desk, required this.mayAnswer, required this.saysState});

  final Json step;
  final OfficerDesk desk;
  final bool mayAnswer;

  /// Its group holds more than one way to end.
  final bool saysState;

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
      chips: [if (saysState) workChip(context, step['state'])],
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
