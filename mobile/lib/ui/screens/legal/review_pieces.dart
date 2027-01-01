/// What a review by the executives says first, wherever it is opened from: its conclusion in words, or how far it has come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart' show Decimal;
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;

/// Its conclusion and why; that it is under way; or how it ended without one, and why.
({String word, String? why}) standingOf(Strings strings, Json review) {
  if (mapOrNull(review['conclusion']) case final one?) {
    return (word: saidOf(strings, one) ?? '', why: saidOf(strings, one['about']));
  }

  if (review['is_over'] == false) {
    return (
      word: strings('legal.workspace.review.underWay'),
      why: strings('legal.workspace.review.underWayBody'),
    );
  }

  return (word: saidOf(strings, review['state']) ?? '', why: saidOf(strings, review['why']));
}

/// One reason a review could not say more. The server answers one of them with its code alone, and that has its words here.
String? reasonOf(Strings strings, Json one) => one['code'] == 'sales_taxed_abroad'
    ? strings('legal.workspace.review.taxedAbroad')
    : saidOf(strings, one);

/// The conclusion in large words, and in one sentence what it means. A long sentence stands a size smaller.
class ConclusionWord extends StatelessWidget {
  const ConclusionWord(this.word, {super.key, this.about});

  final String word;
  final String? about;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      MediaQuery.withClampedTextScaling(
        maxScaleFactor: 1.25,
        child: ProseText(
          word,
          style: (word.length > 36 ? FigureSize.head : FigureSize.high).style(context),
        ),
      ),
      if (about case final said?) ProseText(said, style: context.type.bodyMedium),
    ],
  );
}

/// How far a review has come, a stretch a step.
class StepsOnWay extends StatelessWidget {
  const StepsOnWay(this.steps, {super.key});

  final List<Json> steps;

  @override
  Widget build(BuildContext context) {
    if (steps.isEmpty) return const SizedBox.shrink();
    final states = [for (final step in steps) mapOf(step['state'])['code']];
    final now = states.contains('running')
        ? states.indexOf('running')
        : states.indexWhere((one) => one == 'waiting' || one == null);

    return ExcludeSemantics(
      child: WayMarks([
        for (final (at, state) in states.indexed)
          at == now
              ? 'now'
              : switch (state) {
                  'done' => 'done',
                  'failed' || 'refused' => 'failed',
                  _ => 'open',
                },
      ]),
    );
  }
}

/// What a full bead or a ring of a drawing stands for, and how many there are where that is not said beside it.
class BeadKey extends StatelessWidget {
  const BeadKey(this.name, {super.key, this.count, required this.isUnsure, this.isPlain = false});

  final String name;
  final int? count;
  final bool isUnsure;

  /// The ring in the quiet ink, where it says nothing worse than that something is not known.
  final bool isPlain;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      FoundBead(isUnsure: isUnsure, isPlain: isPlain),
      Flexible(child: Text(name, style: context.type.bodySmall)),
      if (count case final many?)
        Digits(Decimal.tryParse(many)!, style: FigureSize.row.style(context)),
    ],
  );
}

/// One thing that was found: full where it is open, a ring where nobody could find out.
class FoundBead extends StatelessWidget {
  const FoundBead({super.key, required this.isUnsure, this.isPlain = false});

  final bool isUnsure;
  final bool isPlain;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 12,
    child: DecoratedBox(
      decoration: isUnsure
          ? bead(
              context,
              null,
              edge: isPlain ? context.shades.text3 : context.hues.amber.hue,
              width: 2,
            )
          : bead(context, context.hues.coral.hue),
    ),
  );
}

/// Which step it is, before its name, in a review by the executives and in a run of the officer.
class StepNumber extends StatelessWidget {
  const StepNumber(this.at, {super.key});

  final int at;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: Space.five,
    child: Text(
      formatsOf(context).count(at),
      style: FigureSize.head.style(context).copyWith(color: context.shades.text3),
    ),
  );
}
