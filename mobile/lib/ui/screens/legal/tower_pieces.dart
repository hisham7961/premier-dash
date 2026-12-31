/// What the control tower is drawn with on a handset: a figure that opens on what it was counted
/// from, and the rows of what was counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tower.dart';
import '../../kit/kit.dart' hide Figure, MetricKind;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadsOn;
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';

/// Opens the page an address names, or null where this phone has none or the reader may not open it.
typedef TowerLink = VoidCallback? Function(Object? address);

/// A figure closed on itself, and open on everything it was worked out from.
class FoldedFigure extends StatelessWidget {
  const FoldedFigure({
    super.key,
    required this.title,
    this.figure,
    this.said,
    this.state,
    this.beneath,
    required this.children,
  });

  final String title;
  final Widget? figure;

  /// What there is to know of it before it is opened.
  final String? said;

  /// Where that is news.
  final NewsMark? state;

  /// Over the whole line, open or not: how far it is, or what each company has of it.
  final Widget? beneath;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => FoldRow(
    key: ValueKey(title),
    name: title,
    about: said?.ifAny,
    state: state,
    figure: figure,
    beneath: beneath,
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: children,
    ),
  );
}

/// The figure at the end of a fold's line, or the words where there is none for all of them.
class FoldEnd extends StatelessWidget {
  const FoldEnd(this.metric, {super.key, this.kind = MetricKind.money, this.otherwise});

  final Metric metric;
  final MetricKind kind;
  final String? otherwise;

  @override
  Widget build(BuildContext context) => switch (otherwise) {
    final String words when !isShown(metric) => Text(words, style: context.type.bodySmall),
    _ => MetricText(metric, kind: kind, style: context.type.titleSmall),
  };
}

/// Sentences inside a fold.
class FoldSays extends StatelessWidget {
  const FoldSays(this.sentences, {super.key, this.title});

  final String? title;
  final List<String> sentences;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: Space.two),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (title case final String words) PartName(words),
        for (final sentence in sentences) ProseText(sentence, style: context.type.bodySmall),
      ],
    ),
  );
}

/// What a few rows inside a card have in common.
class PartName extends StatelessWidget {
  const PartName(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Semantics(
    header: true,
    child: Text(words, style: context.type.labelLarge?.copyWith(color: context.shades.text2)),
  );
}

/// A line with a name and what it comes to, that opens where the reader can put it right.
class NamedFigure extends StatelessWidget {
  const NamedFigure(this.name, {super.key, required this.end, this.why, this.onTap, this.beneath});

  final String name;
  final Widget? end;

  /// Why there is no figure at its end, or what else is worth knowing.
  final String? why;
  final VoidCallback? onTap;
  final Widget? beneath;

  @override
  Widget build(BuildContext context) => EntryRow(
    name: isolated(name),
    about: why?.ifAny,
    figure: end,
    beneath: beneath,
    goesOn: onTap != null,
    onTap: onTap,
  );
}

/// What a count was made of: the first few, the others once somebody asks, and how many more there
/// are than the answer lists.
class CountedRows extends StatelessWidget {
  const CountedRows({
    super.key,
    this.title,
    required this.rows,
    required this.total,
    required this.link,
  });

  final String? title;
  final List<TowerRow> rows;
  final int total;
  final TowerLink link;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (title case final String words)
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: PartName(words),
        ),
      ShortList([for (final row in rows) _TowerLine(row, link: link)], first: 4),
      if (total > rows.length)
        ProseText(
          Strings.of(context).plural('legal.tower.more', total - rows.length),
          style: context.type.bodySmall,
        ),
    ],
  );
}

class _TowerLine extends StatelessWidget {
  const _TowerLine(this.row, {required this.link});

  final TowerRow row;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final open = link(row.link);
    final others = [
      for (final (words, address) in row.opens)
        if (link(address) case final open?) (words, open),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: isolated(row.title),
          state: switch (row.state) {
            (:final text, tone: final tone?) => NewsMark(
              text,
              news: tone == Urgency.danger ? News.critical : News.watch,
            ),
            (:final text, tone: null) => NewsMark(text),
            null => null,
          },
          goesOn: open != null,
          onTap: open,
          beneath: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              for (final line in row.lines)
                ProseText(
                  line.text,
                  style: small?.copyWith(
                    color: toneColor(context, line.tone),
                    fontWeight: line.tone == null ? null : FontWeight.w500,
                  ),
                ),
              // Why it is stopped, in the words of whoever stopped it.
              if (row.quote case final String words) QuoteText(words),
              for (final amount in row.amounts)
                isShown(amount)
                    ? MetricText(amount, strong: true)
                    : Text(strings('legal.tower.noExposure'), style: small),
            ],
          ),
        ),
        for (final (words, open) in others) LeadsOn(words, open),
      ],
    );
  }
}
