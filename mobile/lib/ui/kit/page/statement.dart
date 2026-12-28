/// A statement as an accountant reads it: heads, lines, sums with a rule over them, one currency said once, and the
/// periods beside each other where the window has room. On a phone one period stands at a time with the other one
/// quiet under it, because three columns of thirteen digits are read by nobody.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ProseText;
import '../figure.dart';
import '../mark.dart';
import '../rows.dart';
import '../segments.dart';
import '../signs.dart';
import '../tile.dart';

enum LineKind {
  /// A name over the lines that follow, with no figure of its own.
  head,
  line,

  /// What the lines above come to.
  sum,

  /// What the statement is read for.
  total,
}

class StatementLine {
  const StatementLine(
    this.name, {
    this.figures = const [],
    this.kind = LineKind.line,
    this.depth = 0,
    this.about,
    this.parts = const [],
    this.onOpen,
    this.mark,
  });

  /// Behind the name: the way to what it means.
  final Widget? mark;

  final String name;

  /// One for each period.
  final List<Metric> figures;
  final LineKind kind;

  /// How far it stands in: 0 to 3.
  final int depth;
  final String? about;

  /// What it is made of, folded away until it is pressed.
  final List<StatementLine> parts;

  /// To the entries behind it.
  final VoidCallback? onOpen;
}

class Statement extends StatefulWidget {
  const Statement({
    super.key,
    required this.lines,
    this.periods = const [],
    this.title,
    this.about,
    this.currency,
    this.beside,
    this.foot,
  });

  final List<StatementLine> lines;

  /// By name, the newest first. One needs no name.
  final List<String> periods;
  final String? title;
  final String? about;

  /// Said once at the head. The figures then stand without it.
  final String? currency;
  final Widget? beside;
  final Widget? foot;

  @override
  State<Statement> createState() => _StatementState();
}

class _StatementState extends State<Statement> {
  int _period = 0;
  final _open = <String>{};

  @override
  void didUpdateWidget(Statement old) {
    super.didUpdateWidget(old);
    if (_period >= widget.periods.length) _period = 0;
  }

  @override
  Widget build(BuildContext context) => Tile(
    title: widget.title,
    about: [?widget.about, ?widget.currency].join('  ·  ').nullIfEmpty,
    beside: widget.beside,
    child: LayoutBuilder(
      builder: (context, room) {
        final column = _widest(context, widget.lines);
        final count = widget.periods.length;
        final isTable = count > 1 && room.maxWidth >= 240 + count * (column + 20);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (widget.periods.length > 1)
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: isTable
                    ? _names(context, column + 20)
                    : Segments<int>(
                        choices: [for (final (at, name) in widget.periods.indexed) (at, name)],
                        chosen: _period,
                        onChoose: (at) => setState(() => _period = at),
                        isWide: true,
                      ),
              ),
            ..._rows(widget.lines, '', isTable: isTable, column: column),
            if (widget.foot case final foot?) ...[const SizedBox(height: Space.three), foot],
          ],
        );
      },
    ),
  );

  /// One width for all the figures, so that their points stand under one another.
  double _widest(BuildContext context, List<StatementLine> lines) {
    var widest = 0.0;
    void measure(List<StatementLine> lines) {
      for (final line in lines) {
        for (final metric in line.figures.where((one) => one.isAvailable)) {
          widest = math.max(
            widest,
            widthOfFigure(
              context,
              const MoneyFormat().format(metric.decimal!, decimals: metric.displayDecimals),
            ),
          );
        }
        measure(line.parts);
      }
    }

    measure(lines);

    return widest + (widget.currency == null ? 40 : 4);
  }

  Widget _names(BuildContext context, double wide) => Row(
    children: [
      const Expanded(child: SizedBox.shrink()),
      for (final name in widget.periods)
        SizedBox(
          width: wide,
          child: Text(
            name,
            // Over the last digits of its figures.
            textAlign: TextAlign.right,
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ),
    ],
  );

  List<Widget> _rows(
    List<StatementLine> lines,
    String path, {
    required bool isTable,
    required double column,
  }) => [
    for (final (at, line) in lines.indexed) ...[
      _Row(
        line,
        period: _period,
        periods: widget.periods,
        hasCurrency: widget.currency == null,
        isTable: isTable,
        column: column,
        isFirst: at == 0 && path.isEmpty,
        isOpen: line.parts.isEmpty ? null : _open.contains('$path/$at'),
        onFold: () => setState(() {
          _open.contains('$path/$at') ? _open.remove('$path/$at') : _open.add('$path/$at');
        }),
      ),
      if (line.parts.isNotEmpty)
        AnimatedSize(
          duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
          curve: spring,
          alignment: Alignment.topCenter,
          child: _open.contains('$path/$at')
              ? Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: _rows(line.parts, '$path/$at', isTable: isTable, column: column),
                )
              : const SizedBox(width: double.infinity),
        ),
    ],
  ];
}

extension on String {
  String? get nullIfEmpty => isEmpty ? null : this;
}

class _Row extends StatelessWidget {
  const _Row(
    this.line, {
    required this.period,
    required this.periods,
    required this.hasCurrency,
    required this.isTable,
    required this.column,
    required this.isFirst,
    required this.isOpen,
    required this.onFold,
  });

  final StatementLine line;
  final int period;
  final List<String> periods;
  final bool hasCurrency;
  final bool isTable;
  final double column;
  final bool isFirst;

  /// Null where there is nothing to unfold.
  final bool? isOpen;
  final VoidCallback onFold;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final (kind, depth) = (line.kind, line.depth);
    final name = switch (kind) {
      LineKind.head => context.type.labelLarge?.copyWith(color: shades.text2),
      LineKind.line => context.type.bodyLarge,
      LineKind.sum => context.type.titleSmall,
      LineKind.total => context.type.titleMedium,
    };
    final touch = isOpen != null ? onFold : line.onOpen;

    if (kind == LineKind.head) {
      return Padding(
        padding: EdgeInsetsDirectional.fromSTEB(depth * 14, isFirst ? Space.one : 18, 0, Space.one),
        child: Semantics(header: true, child: ProseText(line.name, style: name)),
      );
    }

    final figures = [
      for (final at in isTable ? [for (var at = 0; at < periods.length; at++) at] : [period])
        _figure(context, at < line.figures.length ? line.figures[at] : Metric.missing),
    ];
    final other = isTable || periods.length < 2 ? null : (period == 0 ? 1 : 0);
    final before = other == null || other >= line.figures.length ? null : line.figures[other];

    return DecoratedBox(
      decoration: BoxDecoration(
        border: switch (kind) {
          LineKind.sum => Border(top: BorderSide(color: shades.edge)),
          // The one strong rule a statement has: what the lines above come to.
          LineKind.total => Border(top: BorderSide(color: shades.text, width: 1.5)),
          _ => null,
        },
      ),
      child: Padding(
        padding: EdgeInsets.only(
          bottom: kind == LineKind.sum || kind == LineKind.total ? Space.two : 0,
        ),
        child: RowTouch(
          onTap: touch,
          child: Semantics(
            expanded: isOpen,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.baseline,
                  textBaseline: TextBaseline.alphabetic,
                  children: [
                    SizedBox(width: depth * 14),
                    Expanded(
                      child: _line(
                        context,
                        isTable: isTable,
                        column: column,
                        name: _named(
                          line.mark,
                          Text.rich(
                            TextSpan(
                              children: [
                                TextSpan(text: line.name),
                                if (isOpen case final isOpen?)
                                  WidgetSpan(
                                    alignment: PlaceholderAlignment.middle,
                                    child: Padding(
                                      padding: const EdgeInsetsDirectional.only(start: 6),
                                      child: Icon(
                                        isOpen ? Signs.up : Signs.down,
                                        size: 16,
                                        color: shades.text3,
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                            style: name,
                            textWidthBasis: TextWidthBasis.longestLine,
                          ),
                        ),
                        figures: figures,
                      ),
                    ),
                  ],
                ),
                if (line.about != null || before != null && before.isAvailable)
                  Padding(
                    padding: EdgeInsetsDirectional.only(start: depth * 14, top: 2),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: line.about == null
                              ? const SizedBox.shrink()
                              : ProseText(line.about!, style: context.type.bodySmall),
                        ),
                        if (before != null && before.isAvailable) ...[
                          const SizedBox(width: Space.three),
                          Text(
                            '${periods[other!]}  ',
                            style: context.type.bodySmall?.copyWith(color: shades.text3),
                          ),
                          _column(
                            context,
                            _digits(before, context.type.bodySmall!.copyWith(color: shades.text2)),
                          ),
                        ],
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// A line of a statement: the name at the start and its figure at the end, under the same rule as a row
  /// of a register — where the figure would leave the name so little that a word of it is broken, the
  /// figure stands under the name, whole. On the narrowest handset still sold, with the text turned up by
  /// half, "Restricted" was broken after "Restricte".
  ///
  /// Two periods beside each other stay a table: there the columns are the point, and a reader who turns
  /// the text up reads a table by scrolling it.
  static Widget _line(
    BuildContext context, {
    required bool isTable,
    required double column,
    required Widget name,
    required List<Widget> figures,
  }) => isTable || figures.length != 1
      ? Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Expanded(child: name),
            const SizedBox(width: Space.three),
            for (final one in figures)
              Padding(
                padding: EdgeInsetsDirectional.only(start: isTable ? 4 : 0),
                child: one,
              ),
          ],
        )
      : NameAndFigure(
          least: column,
          way: Directionality.of(context),
          children: [name, figures.single],
        );

  /// The mark stands beside the words, and never on a line of its own.
  static Widget _named(Widget? mark, Widget words) => mark == null
      ? words
      : Row(
          children: [
            Flexible(child: words),
            mark,
          ],
        );

  Widget _figure(BuildContext context, Metric metric) {
    final style = switch (line.kind) {
      LineKind.total || LineKind.sum => context.type.titleSmall!,
      _ => context.type.titleSmall!.copyWith(fontWeight: FontWeight.w400),
    };
    if (!metric.isAvailable) {
      return Padding(
        padding: EdgeInsetsDirectional.only(start: isTable ? TypeStep.zero + Space.one : 0),
        child: _column(
          context,
          Text(
            Strings.of(context)('metric.unavailable'),
            textAlign: TextAlign.right,
            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
          ),
        ),
      );
    }

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (metric.isEstimate)
          Padding(
            padding: const EdgeInsetsDirectional.only(end: Space.one),
            child: EstimateMark(Strings.of(context)('metric.estimate'), isSignOnly: true),
          )
        else if (isTable)
          const SizedBox(width: TypeStep.zero + Space.one),
        _column(context, _digits(metric, style)),
      ],
    );
  }

  /// Figures end at the right in both languages, for that is where their last digit is.
  Widget _column(BuildContext context, Widget digits) => SizedBox(
    width: column,
    child: Align(alignment: Alignment.centerRight, heightFactor: 1, child: digits),
  );

  Widget _digits(Metric metric, TextStyle style) => Digits(
    metric.decimal,
    currency: hasCurrency ? metric.currency : null,
    decimals: metric.displayDecimals,
    unit: metric.isPercent ? '%' : '',
    style: style,
  );
}
