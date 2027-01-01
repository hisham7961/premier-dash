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
import '../kit/kit.dart' hide Figure;
import 'metrics.dart';
import 'primitives.dart';

/// A figure and its name, as a [FigureStrip] is given it.
class StripFigure {
  const StripFigure(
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

  /// The sentence, after the names of the figures it is about where it is not about all of them.
  String said(Strings strings) {
    final names = {...labels.where((label) => label.isNotEmpty)};

    return all || names.isEmpty
        ? text
        : '${Formats(strings.locale.languageCode).list([...names])}: $text';
  }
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

/// A figure that stands in rows: its name, what it comes to over all of them where that is known, and
/// where a row keeps it.
typedef RowFigure<T> = ({String label, Metric? total, Metric? Function(T row) of});

/// A sentence about figures that stand in rows, and which figures and rows it is about.
class RowNote {
  const RowNote({
    required this.figures,
    required this.metric,
    this.text,
    this.rows = const [],
    this.more = 0,
  });

  final List<String> figures;

  /// One of the figures it is about, for the mark beside it.
  final Metric metric;

  /// Null for rows that are only counted.
  final String? text;

  /// Empty where it holds for all of them.
  final List<String> rows;

  /// How many rows it holds for beyond those that are named.
  final int more;
}

/// How many reasons are written out for one figure, and how many rows are named beside each.
const _written = 3;

/// The same for figures that stand in the rows of a ranking or a chart.
///
/// A figure whose total is an estimate has one sentence, the total's, because it covers every row.
/// Where the total says nothing the rows are named, each beside its own reason: "2 of the 7 invoice
/// lines" is true of one row and of no other. Beyond the first few the rest are counted. [missing]
/// asks for the figures that are not there as well, for a place that leaves a gap and says no more.
List<RowNote> rowNotes<T>(
  List<RowFigure<T>> figures,
  List<T> rows,
  Strings strings, {
  required String Function(T row) nameOf,
  bool missing = false,
}) {
  final notes = <RowNote>[];

  void add(RowNote note) {
    final twin = notes.indexWhere(
      (one) => note.text != null && one.text == note.text && one.rows.join() == note.rows.join(),
    );

    if (twin < 0) {
      notes.add(note);
    } else {
      notes[twin].figures.addAll(note.figures);
    }
  }

  String? basis(Metric metric) => metric.isEstimate
      ? metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote')) ??
            strings('metric.estimateNote')
      : null;

  String? gap(Metric metric) => metric.isAvailable || metric.isRange
      ? null
      : metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
            strings('metric.unavailable');

  void collect(RowFigure<T> figure, String? Function(Metric metric) sentence) {
    final said = <String, (Metric, List<String>)>{};

    for (final row in rows) {
      final metric = figure.of(row);
      final text = metric == null ? null : sentence(metric);
      if (text != null) said.putIfAbsent(text, () => (metric!, [])).$2.add(nameOf(row));
    }

    for (final MapEntry(key: text, value: (metric, named)) in said.entries.take(_written)) {
      final all = named.length == rows.length;
      add(
        RowNote(
          figures: [figure.label],
          metric: metric,
          text: text,
          rows: all ? const [] : named.take(_written).toList(),
          more: all || named.length <= _written ? 0 : named.length - _written,
        ),
      );
    }

    final rest = said.values.skip(_written);
    if (rest.isNotEmpty) {
      add(
        RowNote(
          figures: [figure.label],
          metric: rest.first.$1,
          more: rest.fold(0, (sum, group) => sum + group.$2.length),
        ),
      );
    }
  }

  for (final figure in figures) {
    if (figure.total case final total? when total.isEstimate) {
      add(RowNote(figures: [figure.label], metric: total, text: basis(total)));
    } else {
      collect(figure, basis);
    }

    if (missing) collect(figure, gap);
  }

  return notes;
}

/// Beneath a ranking, a chart or a handful of figures: which of them are estimates and what they rest
/// on, and which are not there where nothing above says so.
class RowNotes<T> extends StatelessWidget {
  const RowNotes({
    super.key,
    required this.figures,
    required this.rows,
    required this.nameOf,
    this.missing = false,
    this.style,
  });

  final List<RowFigure<T>> figures;
  final List<T> rows;
  final String Function(T row) nameOf;
  final bool missing;
  final TextStyle? style;

  /// For figures that stand on their own and in no rows.
  static RowNotes<void> single(List<(String label, Metric metric)> figures, {Key? key}) => RowNotes(
    key: key,
    figures: [
      for (final (label, metric) in figures) (label: label, total: null, of: (_) => metric),
    ],
    rows: const [null],
    nameOf: (_) => '',
    missing: true,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final colors = PremierColors.of(context);
    final small = style ?? Theme.of(context).textTheme.bodySmall;
    final saidAlready = SupposedFigures.areOver(context);
    final notes = rowNotes(
      figures,
      rows,
      strings,
      nameOf: nameOf,
      missing: missing,
    ).where((note) => !saidAlready || !note.metric.isEstimate);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final note in notes) ...[
          const SizedBox(height: 8),
          Wrap(
            spacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                formats.list(note.figures),
                style: small?.copyWith(color: colors.text, fontWeight: FontWeight.w500),
              ),
              if (_where(strings, formats, note) case final where?) Text('($where)', style: small),
              if (note.metric.isEstimate) EstimateMark(strings('metric.estimate')),
            ],
          ),
          if (note.text case final text?) ProseText(text, style: small),
        ],
      ],
    );
  }

  /// The rows it is about: their names, the count of the others, or nothing where it is all of them.
  static String? _where(Strings strings, Formats formats, RowNote note) {
    if (note.rows.isEmpty) {
      return note.more == 0 ? null : strings.plural('metric.moreRows', note.more);
    }

    return formats.list([
      for (final name in note.rows) isolated(name),
      if (note.more > 0) strings('metric.andMore', {'n': _counted(strings, formats, note.more)}),
    ]);
  }

  static String _counted(Strings strings, Formats formats, int number) =>
      strings.isArabic ? isolated(formats.count(number)) : formats.count(number);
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
    this.grip,
  });

  /// The corner taken out of it for the piece it holds on to: of its foot, where [scope] then stands beside the corner,
  /// or of its head, where the name does.
  final Cuts? grip;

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
    final isUnder = grip?.topStart != null;

    return Tile(
      title: isUnder ? null : label,
      rank: Rank.lead,
      grip: grip,
      padding: Tile.room.copyWith(
        top: isUnder ? 0 : null,
        bottom: grip?.bottomEnd == null ? null : 0,
      ),
      child: Builder(
        builder: (inner) => isUnder
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  BesideGrip(grip, child: Headline(label)),
                  _said(inner, context.shades),
                ],
              )
            : _said(inner, context.shades),
      ),
    );
  }

  /// A line written in the ink of the page, in the same step of the ink of this piece: it stays black in light.
  static Widget _inked(Widget line, Shades page, Shades here) {
    TextStyle? said(TextStyle? style) => switch (style?.color) {
      final color? when color == page.text => style!.copyWith(color: here.text),
      final color? when color == page.text2 => style!.copyWith(color: here.text2),
      final color? when color == page.text3 => style!.copyWith(color: here.text3),
      final color? when color == page.good => style!.copyWith(color: here.good),
      final color? when color == page.watch => style!.copyWith(color: here.watch),
      final color? when color == page.critical => style!.copyWith(color: here.critical),
      _ => style,
    };

    return switch (line) {
      ProseText(:final text, :final style) => ProseText(text, key: line.key, style: said(style)),
      Text(:final data?, :final style) => Text(
        data,
        key: line.key,
        style: said(style),
        textDirection: line.textDirection,
        textAlign: line.textAlign,
      ),
      _ => line,
    };
  }

  Widget _said(BuildContext context, Shades page) {
    final strings = Strings.of(context);
    final type = context.type;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (day case final date?)
          Text(date, style: FigureSize.high.style(context))
        else if (verdict case final words?)
          ProseText(words, style: type.titleLarge)
        else if (statement case final words?)
          Text(words, style: type.titleLarge?.copyWith(color: context.shades.text2))
        else ...[
          MetricText(metric, kind: kind, style: FigureSize.lead.style(context)),
          for (final note in figureNotes(
            [(label, metric)],
            strings,
            basis: !SupposedFigures.areOver(context),
          )) ...[const SizedBox(height: Space.two), ProseText(note.text, style: type.bodySmall)],
          if (metric.decimal case final share?
              when kind == MetricKind.percent && metric.isAvailable) ...[
            const SizedBox(height: Space.four),
            // A share of something that ought to be whole: in order is teal.
            InHue(
              (hues) => hues.teal,
              child: ShareDots(double.parse('$share'), says: label, isEstimate: metric.isEstimate),
            ),
          ],
        ],
        for (final part in answer) ...[
          const SizedBox(height: Space.three),
          _inked(part, page, context.shades),
        ],
        if (grip?.bottomEnd case final notch?)
          Container(
            constraints: BoxConstraints(minHeight: notch.height + Space.two),
            alignment: AlignmentDirectional.centerStart,
            padding: EdgeInsetsDirectional.only(top: Space.three, bottom: 14, end: notch.width),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [for (final line in scope) _inked(line, page, context.shades)],
            ),
          )
        else if (scope.isNotEmpty) ...[
          const SizedBox(height: Space.three),
          const Divider(),
          const SizedBox(height: Space.three),
          for (final (index, line) in scope.indexed) ...[
            if (index > 0) const SizedBox(height: Space.one),
            _inked(line, page, context.shades),
          ],
        ],
      ],
    );
  }
}

/// Several figures that answer one question: a name and a figure to a line.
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

  final List<StripFigure> figures;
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
            if (index > 0) const SizedBox(height: Space.one),
            _FigureLine(figure),
          ],
          if (notes.isNotEmpty) const SizedBox(height: 2),
          for (final note in notes) ...[
            const SizedBox(height: 8),
            if (!note.all)
              Text(
                Formats(strings.locale.languageCode).list(note.labels),
                style: small?.copyWith(color: colors.text, fontWeight: FontWeight.w500),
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

  final StripFigure figure;

  /// What is wrong is coral, what is watched amber, what is in order teal; the rest is only counted.
  HueStep _hueOf(PremierColors colors, Spectrum hues) => switch (figure.tone) {
    final tone? when tone == colors.negative => hues.coral,
    final tone? when tone == colors.warning => hues.amber,
    final tone? when tone == colors.positive => hues.teal,
    _ => hues.mute,
  };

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
              style: (nought ? theme.textTheme.bodyMedium! : FigureSize.row.style(context))
                  .copyWith(color: nought ? colors.muted : figure.tone),
            ),
          ),
          if (figure.note != null) ProseText(figure.note!, style: theme.textTheme.bodySmall),
          if (figure.metric.count case final int count
              when figure.kind == MetricKind.count &&
                  figure.metric.isAvailable &&
                  count > 0 &&
                  count <= CountDots.most) ...[
            const SizedBox(height: Space.two),
            CountDots([(figure.label, count, (hues) => _hueOf(colors, hues))], says: figure.label),
          ],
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
            Icon(Signs.onward, size: 20, color: colors.muted),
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
class ExplainNotes extends StatefulWidget {
  const ExplainNotes(this.notes, {super.key, this.title});

  /// Sentences; the ones a payload did not send are skipped, and a repeated one is said once.
  final List<Object?> notes;
  final String? title;

  @override
  State<ExplainNotes> createState() => _ExplainNotesState();
}

class _ExplainNotesState extends State<ExplainNotes> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final said = {
      for (final note in widget.notes)
        if (note != null && '$note'.trim().isNotEmpty) '$note',
    };
    if (said.isEmpty) return const SizedBox.shrink();

    final theme = Theme.of(context);

    return Tile(
      padding: EdgeInsets.zero,
      child: ExpansionTile(
        tilePadding: const EdgeInsets.symmetric(horizontal: 18),
        childrenPadding: const EdgeInsets.fromLTRB(18, 0, 18, 16),
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        // The mark of every other fold of a page.
        onExpansionChanged: (isOpen) => setState(() => _isOpen = isOpen),
        trailing: Icon(_isOpen ? Signs.up : Signs.down, size: 18, color: context.shades.text3),
        title: Text(
          widget.title ?? Strings.of(context)('hint.workedOut'),
          style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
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
