/// The figures of a page in the shapes a page needs: the one that answers its question, several
/// that belong together, and how they were worked out.
///
/// Every one of them keeps its place when there is no figure and says why, because an answer that
/// disappears leaves a gap a reader fills with nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import 'metrics.dart';
import 'primitives.dart';

/// A figure and its name, as a [FigureStrip] is given it.
class Figure {
  const Figure(
    this.label,
    this.metric, {
    this.kind = MetricKind.money,
    this.signed = false,
    this.tone,
    this.note,
    this.onTap,
  });

  final String label;
  final Metric metric;
  final MetricKind kind;
  final bool signed;

  /// For a figure that wants attention when it is not nought.
  final Color? tone;

  /// One short line under the figure.
  final String? note;

  /// Opens what the figure counts.
  final VoidCallback? onTap;
}

/// A sentence beneath a group of figures, and the figures it is about.
class FigureNote {
  const FigureNote(this.text, this.labels, {required this.all});

  final String text;
  final List<String> labels;

  /// It holds for every figure of the group, so naming them says nothing.
  final bool all;
}

/// Why some of a group's figures are missing and, where [basis] is asked for, what the estimated
/// ones rest on.
///
/// Each sentence once. The server sends its reason with every figure, so a period with no exchange
/// rate arrives as the same sentence four times over, and printed four times it reads as four
/// problems.
List<FigureNote> figureNotes(
  List<(String label, Metric metric)> figures,
  Strings strings, {
  bool basis = false,
}) {
  final said = <String, List<String>>{};

  for (final (label, metric) in figures) {
    final text = switch (metric) {
      Metric(isEstimate: true) =>
        basis && metric.basis != null
            ? metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote'))
            : null,
      Metric(isRange: true) => strings('metric.rangeNote'),
      _ => metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
    };

    if (text != null && text.isNotEmpty) said.putIfAbsent(text, () => []).add(label);
  }

  return [
    for (final MapEntry(key: text, value: labels) in said.entries)
      FigureNote(text, labels, all: labels.length == figures.length),
  ];
}

/// The figure a page is about, set large, with what it covers beneath it.
class LeadFigure extends StatelessWidget {
  const LeadFigure({
    super.key,
    required this.label,
    this.metric = Metric.missing,
    this.kind = MetricKind.money,
    this.day,
    this.verdict,
    this.statement,
    this.answer = const [],
    this.scope = const [],
  });

  final String label;
  final Metric metric;
  final MetricKind kind;

  /// Where the answer is a day: by when something has to be done.
  final String? day;

  /// Where the answer is a sentence: what a decision would bring.
  final String? verdict;

  /// Words where there is no answer to give: nobody has looked yet, or nothing is waiting.
  final String? statement;

  /// What follows from the figure, directly under it.
  final List<Widget> answer;

  /// What it covers: the period, whose books, how much of it was counted.
  final List<Widget> scope;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final large = theme.textTheme.displaySmall?.copyWith(fontSize: 28, fontWeight: FontWeight.w700);

    return SectionCard(
      title: label,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (day case final date?)
            Text(date, style: large)
          else if (verdict case final words?)
            ProseText(words, style: theme.textTheme.titleLarge)
          else if (statement case final words?)
            Text(
              words,
              style: theme.textTheme.titleLarge?.copyWith(color: PremierColors.of(context).muted),
            )
          else ...[
            MetricText(metric, kind: kind, style: large),
            for (final note in figureNotes(
              [(label, metric)],
              strings,
              basis: !SupposedFigures.areOver(context),
            )) ...[const SizedBox(height: 8), ProseText(note.text, style: small)],
          ],
          for (final part in answer) ...[const SizedBox(height: 10), part],
          if (scope.isNotEmpty) ...[
            const SizedBox(height: 14),
            const Divider(),
            const SizedBox(height: 12),
            for (final (index, line) in scope.indexed) ...[
              if (index > 0) const SizedBox(height: 4),
              line,
            ],
          ],
        ],
      ),
    );
  }
}

/// Several figures that answer one question: a name and a figure to a line, divided by hairlines.
///
/// A figure there is not says so in two words, and why is said beneath, once, naming every figure
/// it holds for. A nought is quieter than a figure, so that the one count that is not nought is the
/// one a reader sees.
class FigureStrip extends StatelessWidget {
  const FigureStrip({
    super.key,
    required this.figures,
    this.title,
    this.subtitle,
    this.basis = false,
    this.reasons = true,
  });

  final List<Figure> figures;
  final String? title;
  final String? subtitle;

  /// Say what each estimate rests on beneath the figures.
  final bool basis;

  /// Say why a figure is missing. False where a page sets the same figures out for several things
  /// and says each reason once for them all.
  final bool reasons;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;
    final notes = figureNotes(
      [
        if (reasons)
          for (final figure in figures) (figure.label, figure.metric),
      ],
      strings,
      basis: basis,
    );

    return SectionCard(
      title: title,
      subtitle: subtitle,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (index, figure) in figures.indexed) ...[
            if (index > 0) const Divider(),
            _FigureLine(figure),
          ],
          if (notes.isNotEmpty) const SizedBox(height: 2),
          for (final note in notes) ...[
            const SizedBox(height: 8),
            if (!note.all)
              Text(
                Formats(strings.locale.languageCode).list(note.labels),
                style: small?.copyWith(color: colors.text, fontWeight: FontWeight.w600),
              ),
            ProseText(note.text, style: small),
          ],
        ],
      ),
    );
  }
}

class _FigureLine extends StatelessWidget {
  const _FigureLine(this.figure);

  final Figure figure;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final nought = figure.metric.decimal?.isZero ?? false;

    final line = Padding(
      padding: const EdgeInsets.symmetric(vertical: 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: Text(figure.label, style: theme.textTheme.bodyMedium),
            end: MetricText(
              figure.metric,
              kind: figure.kind,
              signed: figure.signed,
              style: theme.textTheme.bodyLarge?.copyWith(
                fontWeight: nought ? FontWeight.w500 : FontWeight.w600,
                color: nought ? colors.muted : figure.tone,
              ),
            ),
          ),
          if (figure.note != null) ProseText(figure.note!, style: theme.textTheme.bodySmall),
        ],
      ),
    );

    if (figure.onTap == null) return line;

    return Semantics(
      button: true,
      child: InkWell(
        onTap: figure.onTap,
        child: Row(
          children: [
            Expanded(child: line),
            const SizedBox(width: 6),
            Icon(Icons.chevron_right_rounded, size: 20, color: colors.muted),
          ],
        ),
      ),
    );
  }
}

/// How a page's figures are worked out, closed until somebody asks.
///
/// These sentences are the same on every visit, and open above the figures they are what a reader
/// scrolls past every day to reach the thing that changed. What explains a figure that is missing
/// today does not belong here: [FigureStrip] and [LeadFigure] say that beside the figure.
class ExplainNotes extends StatelessWidget {
  const ExplainNotes(this.notes, {super.key, this.title});

  /// Sentences; the ones a payload did not send are skipped, and a repeated one is said once.
  final List<Object?> notes;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final said = {
      for (final note in notes)
        if (note != null && '$note'.trim().isNotEmpty) '$note',
    };
    if (said.isEmpty) return const SizedBox.shrink();

    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: ExpansionTile(
        shape: const Border(),
        collapsedShape: const Border(),
        tilePadding: const EdgeInsets.symmetric(horizontal: 16),
        childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        title: Text(
          title ?? Strings.of(context)('hint.workedOut'),
          style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
        ),
        children: [
          for (final (index, note) in said.indexed) ...[
            if (index > 0) const SizedBox(height: 8),
            ProseText(note, style: theme.textTheme.bodySmall),
          ],
        ],
      ),
    );
  }
}
