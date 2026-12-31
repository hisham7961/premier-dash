/// How far a filing has come: five steps that rise to the answer of the authority. One that was taken is whole, the one
/// it stands on is hatched because it is not done, those above it are an outline, and an answer that turned it down is
/// coral.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show ProseText;

/// The steps on the piece that leads. Who took a step, and when, is read under them: [said] by the place of the step.
class FilingStairs extends StatefulWidget {
  const FilingStairs(
    this.standing, {
    super.key,
    this.said = const {},
    this.high = 104,
    this.grip,
    this.atRest,
  });

  /// Its status in the register or the word of its own page. Null before there is a filing.
  final String? standing;
  final Map<int, String> said;
  final double high;

  /// The corner taken out of the piece it is the foot of. What is read under the steps keeps clear of it.
  final Cuts? grip;

  /// What stands under them while nobody has taken a step.
  final String? atRest;

  @override
  State<FilingStairs> createState() => _FilingStairsState();
}

class _FilingStairsState extends State<FilingStairs> {
  int? _read;

  @override
  void didUpdateWidget(FilingStairs before) {
    super.didUpdateWidget(before);
    if (before.standing != widget.standing) _read = null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = stepsOf(widget.standing);
    final comma = strings.isArabic ? '، ' : ', ';
    String nameOf(int n) => strings('legal.filing.steps.${filingWay[n]}');
    String stateOf(int n) => strings('legal.filing.steps.at.${steps[n].name}');

    // At rest it reads the last step somebody took, and in large letters it names the one it stands on: five names have
    // no room beside each other there.
    final isLarge = MediaQuery.textScalerOf(context).scale(10) > 12.5;
    final last = widget.said.keys.fold<int?>(
      null,
      (best, n) => best == null || n > best ? n : best,
    );
    final standsAt = steps.indexWhere((step) => step == StepAt.now || step == StepAt.bad);
    final read = _read ?? (isLarge ? (standsAt < 0 ? steps.length - 1 : standsAt) : last);
    final canRead = isLarge || widget.said.isNotEmpty;

    Widget step(int n) {
      final column = Column(
        mainAxisAlignment: MainAxisAlignment.end,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            height: widget.high * (0.28 + 0.18 * n),
            child: _Tread(steps[n], corner: Corner.small),
          ),
          if (!isLarge)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Text(
                nameOf(n),
                style: context.type.labelMedium?.copyWith(
                  // Where a step is read under the drawing, its name is the bright one.
                  color: canRead
                      ? (n == read ? context.shades.text : context.shades.text2)
                      : steps[n] == StepAt.open
                      ? context.shades.text3
                      : context.shades.text,
                ),
                textAlign: TextAlign.center,
                maxLines: 2,
              ),
            ),
        ],
      );

      return Semantics(
        label: [nameOf(n), stateOf(n), ?widget.said[n]].join(comma),
        button: canRead,
        selected: canRead && n == read,
        excludeSemantics: true,
        onTap: canRead ? () => setState(() => _read = n) : null,
        child: canRead
            ? GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => setState(() => _read = n),
                child: column,
              )
            : column,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            for (final (n, _) in steps.indexed)
              Expanded(
                child: Padding(
                  // Every step ends on one line, so that the names stand beside each other however many lines they take.
                  padding: EdgeInsets.only(top: widget.high * 0.18 * (4 - n)),
                  child: step(n),
                ),
              ),
          ],
        ),
        if (canRead && read != null)
          AboveGrip(
            widget.grip,
            child: ProseText(
              [
                nameOf(read),
                if (widget.said[read] == null) stateOf(read),
                ?widget.said[read],
              ].join(comma),
              style: context.type.bodySmall,
            ),
          )
        else if (widget.atRest case final words?)
          AboveGrip(widget.grip, child: ProseText(words, style: context.type.bodySmall)),
      ],
    );
  }
}

/// The same five as marks, for a row of the register.
class FilingMarks extends StatelessWidget {
  const FilingMarks(this.standing, {super.key});

  final String? standing;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 3,
      children: [
        for (final step in stepsOf(standing))
          SizedBox(width: 14, height: 8, child: _Tread(step, corner: Corner.mark)),
      ],
    ),
  );
}

class _Tread extends StatelessWidget {
  const _Tread(this.at, {required this.corner});

  final StepAt at;
  final double corner;

  @override
  Widget build(BuildContext context) {
    final hues = context.hues;
    final isSmall = corner == Corner.mark;

    return switch (at) {
      StepAt.done => DecoratedBox(decoration: bead(context, hues.sky.hue, corner: corner)),
      StepAt.bad => DecoratedBox(decoration: bead(context, hues.coral.hue, corner: corner)),
      StepAt.now when isSmall => DecoratedBox(
        decoration: bead(context, null, corner: corner, edge: hues.sky.hue, width: 1.5),
      ),
      StepAt.now => Hatched(radius: BorderRadius.circular(corner), step: 5, color: hues.sky.hue),
      StepAt.open => DecoratedBox(
        decoration: bead(
          context,
          null,
          corner: corner,
          edge: context.shades.text3.withValues(alpha: 0.55),
        ),
      ),
    };
  }
}
