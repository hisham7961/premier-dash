/// The way of the opportunities as it is drawn: every stage that holds one on one thread, the one whose next step is
/// due first, and the run of the twelve stages of a single one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/coded.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'chance_desk.dart';

int totalAt(Json stage) => (stage['total'] as num?)?.toInt() ?? 0;

/// What waits for an answer is amber, one that was refused coral, whatever else is on its way teal. One that was put off
/// or left lies as an outline.
HueStep? hueOfWay(String stage, Spectrum hues) => switch (stage) {
  'awaiting_approval' => hues.amber,
  'rejected' => hues.coral,
  'deferred' || 'abandoned' => null,
  _ => hues.teal,
};

/// Which one is worth an hour now, and why: what waits for an answer, else what is under way with the next step due
/// first, else the first in the order of what was found.
(Json, String)? firstOnTheWay(List<Json> stages) {
  List<Json> at(String stage) => [
    for (final one in stages)
      if (wordOf(one['stage']) == stage) ...rowsOf(one['rows']),
  ];
  if (at('awaiting_approval').firstOrNull case final asked?) return (asked, 'asked');
  final due = [
    for (final stage in journey.skip(1).take(journey.length - 2))
      for (final one in at(stage))
        if (one['next_step_on'] != null) one,
  ]..sort((a, b) => '${a['next_step_on']}'.compareTo('${b['next_step_on']}'));
  if (due.firstOrNull case final one?) return (one, 'dueFirst');

  return switch (at('discover').firstOrNull) {
    final found? => (found, 'firstFound'),
    null => null,
  };
}

/// Every stage that holds something, as a station on one thread that runs down. A press on one narrows the list to it.
class ChancesOnTheWay extends StatelessWidget {
  const ChancesOnTheWay(
    this.stages, {
    super.key,
    required this.desk,
    required this.chosen,
    required this.onChoose,
    this.grip,
  });

  final List<Json> stages;
  final ChanceDesk desk;
  final String? chosen;
  final ValueChanged<String?> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    List<Json> among(List<String> which) => [
      for (final stage in stages)
        if (which.contains(wordOf(stage['stage'])) && totalAt(stage) > 0) stage,
    ];
    final (way, left) = (among(journey), among(ended));
    final vacant = desk.names([
      for (final stage in stages)
        if (journey.contains(wordOf(stage['stage'])) && totalAt(stage) == 0)
          desk.label(stage['stage']),
    ]);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: desk.t('pipeline.onTheWay'),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (at, stage) in way.indexed)
                    _Station(
                      stage,
                      desk: desk,
                      isFirst: at == 0,
                      isLast: at == way.length - 1,
                      isChosen: wordOf(stage['stage']) == chosen,
                      onTap: () => _choose(wordOf(stage['stage'])),
                    ),
                ],
              ),
              if (left.isNotEmpty)
                Wrap(
                  spacing: Space.two,
                  runSpacing: Space.two,
                  children: [for (final stage in left) _left(context, stage)],
                ),
              // It stands in the foot, beside what grips into it.
              if (way.isNotEmpty && vacant != null)
                Padding(
                  padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
                  child: ProseText(desk.t('pipeline.vacant', {'stages': vacant}), style: quiet),
                ),
            ],
          );
        },
      ),
    );
  }

  void _choose(String stage) {
    Feel.choose();
    onChoose(stage == chosen ? null : stage);
  }

  Widget _left(BuildContext context, Json stage) {
    final code = wordOf(stage['stage']);
    final isChosen = code == chosen;
    final ink = isChosen ? context.shades.page : null;

    return Semantics(
      button: true,
      selected: isChosen,
      child: Material(
        color: isChosen ? context.shades.text : context.shades.line,
        borderRadius: BorderRadius.circular(Corner.pill),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => _choose(code),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 44),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: Space.two,
                children: [
                  PointLight(hueOfWay(code, context.hues)),
                  Flexible(
                    child: Text(
                      desk.label(stage['stage']) ?? desk.notKnown,
                      style: context.type.bodyMedium?.copyWith(color: ink),
                    ),
                  ),
                  Text(
                    desk.count(totalAt(stage)),
                    style: context.type.labelLarge?.copyWith(color: ink),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Station extends StatelessWidget {
  const _Station(
    this.stage, {
    required this.desk,
    required this.isFirst,
    required this.isLast,
    required this.isChosen,
    required this.onTap,
  });

  final Json stage;
  final ChanceDesk desk;
  final bool isFirst;
  final bool isLast;
  final bool isChosen;
  final VoidCallback onTap;

  /// So many of one stage have their name on the thread. The rest are a press away.
  static const _named = 2;

  @override
  Widget build(BuildContext context) {
    final code = wordOf(stage['stage']);
    final hue = hueOfWay(code, context.hues) ?? context.hues.mute;
    final (count, rows) = (totalAt(stage), rowsOf(stage['rows']));
    final name = desk.label(stage['stage']) ?? desk.notKnown;
    final names = [for (final one in rows.take(_named)) isolated(desk.title(one))];
    // What was only just found are many that nobody has touched: they are counted and not named.
    final isField = code == journey.first;
    // On a phone they are one press away, and what comes next stays in the first window.
    final hasNames = !isField && MediaQuery.sizeOf(context).width >= 600;
    final wide = MediaQuery.textScalerOf(context).scale(40).clamp(40, 56).toDouble();

    return Semantics(
      button: true,
      selected: isChosen,
      label: beside(desk.strings, [name, desk.count(count), if (!isField) ...names]),
      excludeSemantics: true,
      onTap: onTap,
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          key: ValueKey('stage-$code'),
          borderRadius: BorderRadius.circular(Corner.inner),
          onTap: onTap,
          child: Stack(
            children: [
              // The thread: it begins in the first station and ends in the last.
              PositionedDirectional(
                start: wide / 2 - 1,
                top: isFirst ? wide / 2 : 0,
                bottom: isLast ? null : 0,
                height: isLast ? wide / 2 : null,
                width: 2,
                child: ColoredBox(color: context.hues.teal.deep),
              ),
              Padding(
                padding: EdgeInsets.only(bottom: isLast ? 0 : Space.two),
                child: Row(
                  crossAxisAlignment: isField || hasNames
                      ? CrossAxisAlignment.start
                      : CrossAxisAlignment.center,
                  spacing: Space.three,
                  children: [
                    Container(
                      width: wide,
                      height: wide,
                      alignment: Alignment.center,
                      decoration: bead(context, isChosen ? context.shades.text : hue.hue),
                      child: Text(
                        desk.count(count),
                        style: FigureSize.row
                            .style(context)
                            .copyWith(color: isChosen ? context.shades.page : hue.on),
                      ),
                    ),
                    Expanded(
                      child: Padding(
                        padding: const EdgeInsets.only(top: Space.one),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: Space.one,
                          children: [
                            Text(name, style: context.type.titleSmall),
                            if (isField && count <= CountDots.most)
                              Padding(
                                padding: const EdgeInsets.only(top: Space.one),
                                child: CountDots([(name, count, (hues) => hues.teal)], says: name),
                              )
                            else if (hasNames)
                              ProseText(
                                count > names.length
                                    ? beside(desk.strings, [
                                        ...names,
                                        '+${desk.count(count - names.length)}',
                                      ])
                                    : names.join(desk.strings.isArabic ? '، ' : ', '),
                                style: context.type.bodySmall?.copyWith(
                                  color: context.shades.text2,
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The one that is worth an hour now: what it is, how it stands in the order, and its next step with the day.
class NextOnTheWay extends StatelessWidget {
  const NextOnTheWay(this.first, {super.key, required this.desk, this.grip});

  final (Json, String) first;
  final ChanceDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (one, why) = first;
    final (step, on) = (one['next_step'], one['next_step_on']);
    final score = mapOf(one['score']);
    final points = pointsText(desk.strings, score['value']);
    final open = desk.tap(context, '/strategy/pipeline/${one['id']}');
    // On lime only for whoever may take the step: what was asked is answered by one, a step is taken by another.
    final isTheirs = desk.may(why == 'asked' ? 'strategy.approve' : 'strategy.prepare');

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                why == 'asked'
                    ? desk.label(one['stage']) ?? desk.notKnown
                    : desk.t('pipeline.$why'),
                style: context.type.titleMedium,
              ),
            ),
            LargeSentence(isolated(desk.title(one)), style: context.type.headlineSmall),
            if (step != null)
              ProseText(
                desk.t(on == null ? 'pipeline.next' : 'pipeline.nextOn', {
                  'step': named(step),
                  'day': desk.day(on),
                }),
              ),
            Text(
              beside(desk.strings, [
                if (points != null) desk.priority(score),
                switch (mapOrNull(one['owner'])) {
                  final owner? => atStart(desk.t('pipeline.of', {'name': named(owner['name'])})),
                  null => desk.t('pipeline.nobody'),
                },
              ]).replaceFirst(RegExp(r'\.$'), ''),
              style: context.type.bodySmall,
            ),
            for (final line in sentencesOf(desk.strings, one['blockers']))
              ProseText(desk.t('pipeline.inTheWay', {'what': line})),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  desk.t('phone.openOne'),
                  kind: isTheirs ? ActKind.main : ActKind.usual,
                  onPressed: open,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// The twelve stages of one as a run of pieces: what lies behind is whole, where it stands is bright, what is still to
/// come is hatched. One that ended keeps the piece it was left at.
class StageRun extends StatelessWidget {
  const StageRun({super.key, required this.steps, required this.at, this.isStopped = false});

  final List<String> steps;
  final int at;
  final bool isStopped;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Row(
      spacing: Space.one,
      children: [
        for (final (index, _) in steps.indexed)
          Expanded(
            flex: index == at ? 2 : 1,
            child: SizedBox(
              height: Space.six,
              child: index > at
                  ? Hatched(radius: BorderRadius.circular(Corner.mark), step: 5)
                  : DecoratedBox(
                      decoration: bead(
                        context,
                        index < at
                            ? context.hues.teal.deep
                            : isStopped
                            ? context.hues.coral.hue
                            : context.shades.text,
                        corner: Corner.mark,
                      ),
                    ),
            ),
          ),
      ],
    ),
  );
}
