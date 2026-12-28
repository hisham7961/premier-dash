/// What the control tower is drawn with on a handset: a figure that opens on what it was counted
/// from, and the rows of what was counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/tower.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile;
import 'paper_pieces.dart';

/// Opens the page an address names, or null where this phone has none or the reader may not open it.
typedef TowerLink = VoidCallback? Function(Object? address);

/// A figure closed on itself, and open on everything it was worked out from.
class FoldedFigure extends StatelessWidget {
  const FoldedFigure({
    super.key,
    required this.title,
    required this.figure,
    this.said,
    required this.children,
  });

  final String title;
  final Widget figure;

  /// What there is to know of it before it is opened.
  final String? said;

  /// Each under a line of its own, to the edges.
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ExpansionTile(
      key: ValueKey(title),
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 2),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: FigureRow(
        start: Text(title, style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two)),
        end: figure,
      ),
      subtitle: switch (said) {
        final String words when words.isNotEmpty => ProseText(
          words,
          style: theme.textTheme.bodySmall,
        ),
        _ => null,
      },
      children: [
        for (final child in children) ...[const Divider(), child],
      ],
    );
  }
}

/// The figure at the end of a fold's line, or the words where there is none for all of them.
class FoldEnd extends StatelessWidget {
  const FoldEnd(this.metric, {super.key, this.kind = MetricKind.money, this.otherwise});

  final Metric metric;
  final MetricKind kind;
  final String? otherwise;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    if (otherwise case final String words when !isShown(metric)) {
      return Text(words, style: theme.textTheme.bodySmall);
    }

    return MetricText(
      metric,
      kind: kind,
      style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
    );
  }
}

/// Sentences inside a fold.
class FoldSays extends StatelessWidget {
  const FoldSays(this.sentences, {super.key, this.title});

  final String? title;
  final List<String> sentences;

  @override
  Widget build(BuildContext context) => PanelRow(
    children: [
      if (title case final String words) PartName(words),
      for (final sentence in sentences)
        ProseText(sentence, style: Theme.of(context).textTheme.bodySmall),
    ],
  );
}

/// What a few rows inside a card have in common.
class PartName extends StatelessWidget {
  const PartName(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      Semantics(header: true, child: Text(words, style: Theme.of(context).textTheme.labelLarge));
}

/// A line with a name and what it comes to, that opens where the reader can put it right.
class NamedFigure extends StatelessWidget {
  const NamedFigure(this.name, {super.key, required this.end, this.why, this.onTap});

  final String name;
  final Widget? end;

  /// Why there is no figure at its end, or what else is worth knowing.
  final String? why;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final words = Text(isolated(name), style: theme.textTheme.bodyMedium);

    return PanelRow(
      onTap: onTap,
      children: [
        if (end case final Widget figure) FigureRow(start: words, end: figure) else words,
        if (why case final String said when said.isNotEmpty)
          ProseText(said, style: theme.textTheme.bodySmall),
      ],
    );
  }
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
  Widget build(BuildContext context) => FirstFew(
    count: rows.length,
    most: 6,
    builder: (context, shown, more) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (title case final String words)
          Padding(padding: const EdgeInsets.fromLTRB(16, 12, 16, 0), child: PartName(words)),
        for (final (index, row) in rows.take(shown).indexed) ...[
          if (index > 0) const Divider(indent: 16),
          _TowerLine(row, link: link),
        ],
        if (more.isNotEmpty)
          Padding(padding: const EdgeInsets.fromLTRB(8, 0, 8, 6), child: more.single),
        if (total > rows.length && shown == rows.length)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: ProseText(
              Strings.of(context).plural('legal.tower.more', total - rows.length),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
      ],
    ),
  );
}

class _TowerLine extends StatelessWidget {
  const _TowerLine(this.row, {required this.link});

  final TowerRow row;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return RowTile(
      title: isolated(row.title),
      onTap: link(row.link),
      chips: [
        if (row.state case final state?)
          StatusChip(state.text, tone: toneColor(context, state.tone)),
      ],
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
        for (final (words, address) in row.opens)
          if (link(address) case final open?) LinkLine(words, open),
      ],
    );
  }
}
