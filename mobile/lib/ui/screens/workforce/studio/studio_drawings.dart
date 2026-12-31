/// The drawings of the studio: the road from a draft to the first day of work, with whoever stands at each stop.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/who.dart';
import 'step_asks.dart' show ownWords, studioSay;

/// One stop of the road: its name, how many are there, and who.
typedef RoadStop = ({String key, String name, int count, List<Somebody> who});

/// The stops side by side as the page is read, whoever waits at one standing over it by their faces. A press goes to a
/// stop: who is there is told beneath the road.
class StageRoad extends StatelessWidget {
  const StageRoad(this.stops, {super.key, required this.chosen, required this.onChoose});

  final List<RoadStop> stops;
  final String chosen;
  final ValueChanged<String> onChoose;

  /// How many faces stand over a stop. The figure under it counts them all.
  static const _most = 4;
  static const _face = 36.0;
  static const _step = 29.0;

  @override
  Widget build(BuildContext context) {
    final tallest = [for (final stop in stops) stop.who.length.clamp(0, _most)]
        .fold(1, (most, n) => n > most ? n : most);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final (at, stop) in stops.indexed)
          Expanded(
            child: _stop(
              context,
              stop,
              high: (tallest - 1) * _step + _face,
              isFirst: at == 0,
              isLast: at == stops.length - 1,
            ),
          ),
      ],
    );
  }

  Widget _stop(
    BuildContext context,
    RoadStop stop, {
    required double high,
    required bool isFirst,
    required bool isLast,
  }) {
    final (shades, own, isHere) = (context.shades, InHue.of(context), stop.key == chosen);
    final faces = stop.who.take(_most).toList();
    Widget line(bool isDrawn) =>
        Expanded(child: Container(height: 4, color: isDrawn ? own.hue : null));

    return Semantics(
      button: true,
      inMutuallyExclusiveGroup: true,
      selected: isHere,
      label: '${stop.name} (${countOf(context, stop.count)})',
      excludeSemantics: true,
      onTap: () => onChoose(stop.key),
      child: InkWell(
        onTap: () => onChoose(stop.key),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          children: [
            SizedBox(
              height: high,
              width: _face,
              child: Stack(
                children: [
                  for (final (at, who) in faces.indexed.toList().reversed)
                    Positioned(
                      bottom: at * _step,
                      child: Container(
                        padding: const EdgeInsets.all(2),
                        decoration: BoxDecoration(
                          color: shades.tile,
                          borderRadius: BorderRadius.circular(Corner.mark),
                        ),
                        child: WhoFace(who, size: _face - 4, isMarked: false),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: Space.two),
            SizedBox(
              height: 18,
              child: Row(
                children: [
                  line(!isFirst),
                  Container(
                    width: isHere ? 18 : 12,
                    height: isHere ? 18 : 12,
                    padding: const EdgeInsets.all(3),
                    decoration: BoxDecoration(shape: BoxShape.circle, color: own.hue),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: isHere ? shades.text : (stop.count > 0 ? own.hue : shades.tile),
                      ),
                    ),
                  ),
                  line(!isLast),
                ],
              ),
            ),
            const SizedBox(height: Space.one),
            Text(
              countOf(context, stop.count),
              style: FigureSize.head
                  .style(context)
                  .copyWith(color: stop.count == 0 ? shades.text3 : shades.text),
            ),
            Text(
              stop.name,
              textAlign: TextAlign.center,
              style: (isHere ? context.type.labelMedium : context.type.bodySmall)?.copyWith(
                color: isHere ? shades.text : shades.text2,
                fontSize: TypeStep.zero,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// How far one act reaches on one occasion.
enum Reached { yes, afterApproval, no }

/// Acts that reach equally far, by their names, with one answer for each occasion.
typedef ReachRow = ({List<String> names, List<Reached> on});

/// How far the acts of an employee reach over the occasions of work: whole where they simply happen, hatched where
/// somebody approves each one first, an empty bed where they do not happen.
class ReachField extends StatelessWidget {
  const ReachField({super.key, required this.occasions, required this.rows, required this.says});

  /// Each occasion by its name.
  final List<String> occasions;
  final List<ReachRow> rows;

  /// The word of an answer.
  final String Function(Reached reached) says;

  @override
  Widget build(BuildContext context) {
    final (shades, own) = (context.shades, InHue.of(context));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            for (final (at, name) in occasions.indexed)
              Expanded(
                child: MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        countOf(context, _on(at)),
                        style: FigureSize.high
                            .style(context)
                            .copyWith(color: _on(at) == 0 ? shades.text3 : shades.text),
                      ),
                      Text(name, style: context.type.bodySmall?.copyWith(color: shades.text2)),
                    ],
                  ),
                ),
              ),
          ],
        ),
        for (final row in rows)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(row.names.join(Strings.of(context).isArabic ? '، ' : ', ')),
              Semantics(
                label: [for (final (at, name) in occasions.indexed) '$name: ${says(row.on[at])}']
                    .join('. '),
                child: ExcludeSemantics(
                  child: SizedBox(
                    height: 22,
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        for (final reached in row.on)
                          Expanded(
                            child: switch (reached) {
                              Reached.afterApproval => Hatched(
                                radius: BorderRadius.circular(Corner.mark),
                                color: context.hues.amber.hue,
                              ),
                              _ => DecoratedBox(
                                decoration: BoxDecoration(
                                  color: reached == Reached.yes ? own.hue : context.hues.track,
                                  borderRadius: BorderRadius.circular(Corner.mark),
                                ),
                              ),
                            },
                          ),
                      ],
                    ),
                  ),
                ),
              ),
              if (row.on.contains(Reached.afterApproval))
                Text(
                  says(Reached.afterApproval),
                  style: context.type.labelMedium?.copyWith(color: context.hues.amber.ink),
                ),
            ],
          ),
      ],
    );
  }

  /// Acts that happen on an occasion, those with an approval among them.
  int _on(int at) =>
      rows.where((row) => row.on[at] != Reached.no).fold(0, (sum, row) => sum + row.names.length);
}

/// How far one answer of the server reaches. What needs an approval each time does happen, once somebody gave it.
Reached reachedOf(Object? answer) => switch (mapOf(answer)) {
  {'needs_approval': true} => Reached.afterApproval,
  {'allowed': true} => Reached.yes,
  _ => Reached.no,
};

/// The occasions an act can happen on, as the server names them.
const occasions = ['asked', 'on_schedule', 'by_itself'];

/// The acts gathered by how far they reach: what is the same for all of them is said once.
List<ReachRow> reachRows(Strings strings, List<Json> acts) {
  final groups = <String, ReachRow>{};
  for (final act in acts) {
    final on = [for (final when in occasions) reachedOf(act[when])];
    if (on.every((one) => one == Reached.no)) continue;
    (groups['$on'] ??= (names: [], on: on)).names.add(isolated(ownWords(strings, act) ?? ''));
  }

  return [...groups.values];
}

/// How far somebody may go by themselves, as steps that rise: as many in the hue as the level is high.
class LevelSteps extends StatelessWidget {
  const LevelSteps(this.level, {super.key, this.of = 4, this.high = 30, this.ink});

  final int level;
  final int of;
  final double high;

  /// Where it is drawn on a block of its hue.
  final Color? ink;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: high,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: 3,
        children: [
          for (var step = 1; step <= of; step++)
            Container(
              width: high / 4,
              height: high * step / of,
              decoration: BoxDecoration(
                color: step <= level
                    ? ink ?? InHue.of(context).hue
                    : ink?.withValues(alpha: 0.25) ?? context.hues.track,
                borderRadius: BorderRadius.circular(Corner.mark),
              ),
            ),
        ],
      ),
    ),
  );
}

/// The place of somebody who is not there yet: the square face of an employee in a broken line, with nobody in it.
/// Each of [count] is one place, the first whole and the others behind it.
class Mould extends StatelessWidget {
  const Mould({super.key, this.size = 96, this.count = 1});

  final double size;
  final int count;

  static const _most = 5;

  @override
  Widget build(BuildContext context) {
    final shown = count.clamp(1, _most);
    final step = size * 0.34;

    return ExcludeSemantics(
      child: SizedBox(
        width: size + step * (shown - 1),
        height: size,
        child: Stack(
          children: [
            for (var at = shown - 1; at >= 0; at--)
              PositionedDirectional(
                start: at * step,
                top: size * 0.05 * at,
                child: CustomPaint(
                  size: Size.square(size * (1 - 0.1 * at)),
                  painter: _MouldPainter(
                    line: InHue.of(context).hue.withValues(alpha: 1 - 0.17 * at),
                    ground: context.shades.tile,
                    body: InHue.of(context).hue.withValues(alpha: at == 0 ? 0.32 : 0),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _MouldPainter extends CustomPainter {
  const _MouldPainter({required this.line, required this.ground, required this.body});

  final Color line;
  final Color ground;
  final Color body;

  @override
  void paint(Canvas canvas, Size size) {
    final own = size.width;
    final frame = Path()
      ..addRRect(
        RRect.fromRectAndRadius((Offset.zero & size).deflate(1.5), Radius.circular(own * 0.24)),
      );
    canvas.drawPath(frame, Paint()..color = ground);

    // Slanted lines where the head and the shoulders will be: nobody is there yet.
    if (body.a > 0) {
      canvas
        ..save()
        ..clipPath(frame)
        ..clipPath(
          Path()
            ..addOval(Rect.fromCircle(center: Offset(own / 2, own * 0.4), radius: own * 0.17))
            ..addOval(
              Rect.fromCenter(
                center: Offset(own / 2, own * 0.98),
                width: own * 0.72,
                height: own * 0.66,
              ),
            ),
        );
      final hatch = Paint()
        ..color = body
        ..strokeWidth = 3;
      for (var x = -own; x < own * 2; x += 7) {
        canvas.drawLine(Offset(x, own), Offset(x + own, 0), hatch);
      }
      canvas.restore();
    }

    final stroke = Paint()
      ..color = line
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = 2.5;
    for (final part in frame.computeMetrics()) {
      for (var at = 0.0; at < part.length; at += 13) {
        canvas.drawPath(part.extractPath(at, at + 7), stroke);
      }
    }
  }

  @override
  bool shouldRepaint(_MouldPainter old) =>
      old.line != line || old.ground != ground || old.body != body;
}

/// A dot that is whole or only its ring: something is there, or it is not.
class FullOrEmpty extends StatelessWidget {
  const FullOrEmpty({super.key, required this.isFull, this.size = 14, this.ring, this.child});

  final bool isFull;
  final double size;

  /// The colour of an empty one, where it is not a weaker hue.
  final Color? ring;

  /// What stands in a whole one.
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final own = InHue.of(context);

    if (!isFull) {
      return CountedDisc(ring ?? own.hue.withValues(alpha: 0.6), isWhole: false, size: size);
    }

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(shape: BoxShape.circle, color: own.hue),
      child: child,
    );
  }
}

/// One stop on the way of a single version, with the day it was reached where that is on record.
typedef WayStop = ({String name, bool isDone, String? on});

/// How far one version has come: the stops it has behind it whole, the others empty, side by side as the page is read.
/// With large letters they stand under each other.
class WayOfOne extends StatelessWidget {
  const WayOfOne(this.stops, {super.key, required this.done, required this.notDone});

  final List<WayStop> stops;

  /// What whoever hears the page is told of a stop beside its name.
  final String done;
  final String notDone;

  Widget _mark(BuildContext context, WayStop stop) => FullOrEmpty(
    isFull: stop.isDone,
    size: 22,
    ring: context.shades.text3,
    child: UprightIcon(Signs.check, size: 14, color: InHue.of(context).on),
  );

  @override
  Widget build(BuildContext context) {
    final (shades, own) = (context.shades, InHue.of(context));
    final isUpright = MediaQuery.textScalerOf(context).scale(TypeStep.zero) > TypeStep.zero * 1.2;
    TextStyle? words(WayStop stop) =>
        context.type.labelMedium?.copyWith(color: stop.isDone ? shades.text : shades.text2);
    final quiet = context.type.bodySmall?.copyWith(color: shades.text2);
    String heard(WayStop stop) => [
      '${stop.name}${stop.isDone ? done : notDone}',
      ?stop.on,
    ].join(Strings.of(context).isArabic ? '، ' : ', ');

    if (isUpright) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final stop in stops)
            Semantics(
              label: heard(stop),
              excludeSemantics: true,
              child: Row(
                spacing: Space.three,
                children: [
                  _mark(context, stop),
                  Expanded(
                    child: Wrap(
                      spacing: Space.two,
                      children: [
                        Text(stop.name, style: words(stop)),
                        if (stop.on case final day?) Text(day, style: quiet),
                      ],
                    ),
                  ),
                ],
              ),
            ),
        ],
      );
    }

    Widget line({required bool isThere, required bool isDone}) => Expanded(
      child: Container(height: 4, color: isThere ? (isDone ? own.hue : context.hues.track) : null),
    );

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final (at, stop) in stops.indexed)
          Expanded(
            child: Semantics(
              label: heard(stop),
              excludeSemantics: true,
              child: Column(
                spacing: Space.two,
                children: [
                  Row(
                    children: [
                      line(isThere: at > 0, isDone: stop.isDone && at > 0 && stops[at - 1].isDone),
                      _mark(context, stop),
                      line(
                        isThere: at < stops.length - 1,
                        isDone: stop.isDone && at < stops.length - 1 && stops[at + 1].isDone,
                      ),
                    ],
                  ),
                  Text(stop.name, textAlign: TextAlign.center, style: words(stop)),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

/// Two versions of somebody that meet at the face: the older one weaker, the one that is looked at in the hue.
class VersionsMeet extends StatelessWidget {
  const VersionsMeet({super.key, required this.who, required this.now, this.was});

  final Somebody who;
  final (int number, String state) now;
  final (int number, String state)? was;

  static const _face = 76.0;

  @override
  Widget build(BuildContext context) {
    final own = InHue.of(context);
    Widget side((int, String) version, {required bool isNow}) {
      final ink = isNow ? own.on : context.shades.text2;

      return Expanded(
        child: MergeSemantics(
          child: Container(
            constraints: const BoxConstraints(minHeight: 132),
            padding: const EdgeInsets.all(Space.four),
            decoration: BoxDecoration(
              color: isNow ? own.hue : context.hues.track,
              borderRadius: BorderRadius.circular(Corner.inner),
            ),
            child: Column(
              crossAxisAlignment: isNow && was != null
                  ? CrossAxisAlignment.end
                  : CrossAxisAlignment.start,
              children: [
                Text(
                  countOf(context, version.$1),
                  semanticsLabel: studioSay(Strings.of(context), 'compare.version', {
                    'n': version.$1,
                  }),
                  style: FigureSize.lead.style(context).copyWith(color: ink),
                ),
                Text(version.$2, style: context.type.labelMedium?.copyWith(color: ink)),
              ],
            ),
          ),
        ),
      );
    }

    return Stack(
      alignment: was == null ? AlignmentDirectional.centerEnd : Alignment.center,
      children: [
        Row(
          spacing: Space.one,
          children: [if (was case final was?) side(was, isNow: false), side(now, isNow: true)],
        ),
        Padding(
          padding: EdgeInsetsDirectional.only(end: was == null ? Space.four : 0),
          child: Container(
            padding: const EdgeInsets.all(Space.one),
            decoration: BoxDecoration(
              color: context.shades.tile,
              borderRadius: BorderRadius.circular(Corner.inner),
            ),
            child: WhoFace(who, size: _face, isMarked: false),
          ),
        ),
      ],
    );
  }
}
