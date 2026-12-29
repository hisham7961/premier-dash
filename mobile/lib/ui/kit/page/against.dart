/// A statement of several columns on a narrow page: what all of them come to stands still beside the names, and one of
/// the others at a time stands against it. Another one is picked by its name, or comes with a stroke of the thumb.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ProseText;
import '../rows.dart';
import '../segments.dart';
import '../tile.dart';
import 'statement.dart' show LineKind;

/// One line of [Against]: its figure in the column that stands, and in each of the others.
class AgainstLine {
  const AgainstLine(
    this.name, {
    this.stands = Metric.missing,
    this.others = const [],
    this.kind = LineKind.line,
    this.onOpen,
  });

  final String name;
  final Metric stands;

  /// Null where a column says nothing of this line.
  final List<Metric?> others;
  final LineKind kind;
  final VoidCallback? onOpen;
}

class Against extends StatefulWidget {
  const Against({
    super.key,
    required this.stands,
    required this.others,
    required this.lines,
    this.title,
    this.about,
  });

  /// What the column that stands still is called.
  final String stands;

  /// The others by name, in the order they are walked.
  final List<String> others;
  final List<AgainstLine> lines;
  final String? title;
  final String? about;

  @override
  State<Against> createState() => _AgainstState();
}

class _AgainstState extends State<Against> {
  int _at = 0;

  /// Which way the last one came from, so that the next comes from the side the thumb went to.
  int _way = 1;

  @override
  void didUpdateWidget(Against old) {
    super.didUpdateWidget(old);
    if (_at >= widget.others.length) _at = 0;
  }

  void _go(int to) {
    if (to < 0 || to >= widget.others.length || to == _at) return;
    setState(() {
      _way = to > _at ? 1 : -1;
      _at = to;
    });
  }

  void _onStroke(DragEndDetails stroke) {
    final speed = stroke.primaryVelocity ?? 0;
    if (speed.abs() < 160) return;
    final isRight = Directionality.of(context) == TextDirection.rtl;
    _go(_at + (speed < 0 == isRight ? -1 : 1));
  }

  /// One width for all the figures, so that their points stand under one another.
  double _widest(BuildContext context) {
    var widest = 0.0;
    for (final line in widget.lines) {
      for (final metric in [line.stands, ...line.others.nonNulls]) {
        if (metric.decimal case final amount? when metric.isAvailable) {
          widest = math.max(
            widest,
            widthOfFigure(
              context,
              const MoneyFormat().format(amount, decimals: metric.displayDecimals),
            ),
          );
        }
      }
    }

    return widest + 4;
  }

  @override
  Widget build(BuildContext context) => Tile(
    title: widget.title,
    about: widget.about,
    child: LayoutBuilder(
      builder: (context, room) {
        final others = widget.others;
        final widest = _widest(context);
        const between = Space.four;
        final all = others.length + 1;
        // Every column where there is room for all of them beside the names.
        final isWhole = room.maxWidth >= 180 + all * (widest + between);
        final shown = isWhole
            ? [for (var at = 0; at < others.length; at++) at]
            : [if (others.isNotEmpty) _at];
        // The names stand over their figures where they would have less than a third of the line.
        final isOver = room.maxWidth - (shown.length + 1) * (widest + between) < 128;
        // In large text two columns have the line between them, and a figure is written smaller before it is cut.
        final column = math.min(
          widest,
          (room.maxWidth - shown.length * between) / (shown.length + 1),
        );

        final lines = Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _heads(context, shown, column, isOver: isOver),
            for (final line in widget.lines)
              _Line(line, shown: shown, column: column, isOver: isOver, way: _way),
          ],
        );
        if (isWhole || others.length < 2) return lines;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: Segments<int>(
                isWide: true,
                choices: [for (final (at, name) in others.indexed) (at, name)],
                chosen: _at,
                onChoose: _go,
              ),
            ),
            GestureDetector(
              behavior: HitTestBehavior.translucent,
              onHorizontalDragEnd: _onStroke,
              child: lines,
            ),
          ],
        );
      },
    ),
  );

  Widget _heads(BuildContext context, List<int> shown, double column, {required bool isOver}) {
    final style = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final names = [for (final at in shown) widget.others[at], widget.stands];

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.one),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          // The columns stand at the end of the line in either layout, the one that stands still at its edge.
          const Expanded(child: SizedBox.shrink()),
          for (final (at, name) in names.indexed) ...[
            if (at > 0) const SizedBox(width: Space.four),
            SizedBox(width: column, child: _head(name, style)),
          ],
        ],
      ),
    );
  }

  // Over the last digits of its figures.
  Widget _head(String name, TextStyle? style) =>
      Text(name, textAlign: TextAlign.right, style: style);
}

class _Line extends StatelessWidget {
  const _Line(
    this.line, {
    required this.shown,
    required this.column,
    required this.isOver,
    required this.way,
  });

  final AgainstLine line;
  final List<int> shown;
  final double column;
  final bool isOver;
  final int way;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final kind = line.kind;
    if (kind == LineKind.head) {
      return Padding(
        padding: const EdgeInsets.only(top: Space.four, bottom: Space.one),
        child: Semantics(
          header: true,
          child: ProseText(
            line.name,
            style: context.type.labelLarge?.copyWith(color: shades.text2),
          ),
        ),
      );
    }

    final isSum = kind != LineKind.line;
    final name = ProseText(
      line.name,
      style: isSum ? context.type.titleSmall : context.type.bodyLarge,
    );
    final style = context.type.titleSmall;
    final stands = _figure(context, line.stands, style);
    final others = [
      for (final at in shown)
        _slid(
          context,
          at,
          _figure(
            context,
            at < line.others.length ? line.others[at] : null,
            context.type.bodyMedium?.copyWith(color: shades.text2),
          ),
        ),
    ];
    final figures = [...others, stands];

    return DecoratedBox(
      decoration: BoxDecoration(
        border: isSum
            ? Border(
                top: BorderSide(color: shades.text, width: kind == LineKind.total ? 1.5 : 1),
              )
            : null,
      ),
      child: RowTouch(
        onTap: line.onOpen,
        child: isOver
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  name,
                  Row(
                    mainAxisAlignment: MainAxisAlignment.end,
                    children: [
                      for (final (at, figure) in figures.indexed) ...[
                        if (at > 0) const SizedBox(width: Space.four),
                        SizedBox(width: column, child: _atItsEnd(figure)),
                      ],
                    ],
                  ),
                ],
              )
            : Row(
                crossAxisAlignment: CrossAxisAlignment.baseline,
                textBaseline: TextBaseline.alphabetic,
                children: [
                  Expanded(child: name),
                  for (final figure in figures) ...[
                    const SizedBox(width: Space.four),
                    SizedBox(width: column, child: _atItsEnd(figure)),
                  ],
                ],
              ),
      ),
    );
  }

  /// Digits end on the right in either language, so that the points stand under one another.
  Widget _atItsEnd(Widget figure) => Align(alignment: Alignment.centerRight, child: figure);

  Widget _figure(BuildContext context, Metric? metric, TextStyle? style) {
    if (metric == null) return const SizedBox.shrink();
    final amount = metric.isAvailable ? metric.decimal : null;
    if (amount == null) {
      return Text(
        Strings.of(context)('metric.unavailable'),
        textAlign: TextAlign.right,
        style: context.type.bodySmall?.copyWith(color: context.shades.text3),
      );
    }

    // The money they are all in is said once, over them.
    return FittedBox(
      // At a large text size a long amount is written smaller, and never without its last digits.
      fit: BoxFit.scaleDown,
      alignment: Alignment.centerRight,
      child: Text(
        const MoneyFormat().format(amount, decimals: metric.displayDecimals),
        textDirection: TextDirection.ltr,
        maxLines: 1,
        softWrap: false,
        style: amount.isZero ? style?.copyWith(color: context.shades.text3) : style,
      ),
    );
  }

  Widget _slid(BuildContext context, int at, Widget figure) =>
      MediaQuery.disableAnimationsOf(context) || shown.length > 1
      ? figure
      : TweenAnimationBuilder<double>(
          key: ValueKey(at),
          tween: Tween(begin: 1, end: 0),
          duration: Time.base,
          curve: spring,
          builder: (context, away, child) => Opacity(
            opacity: (1 - away).clamp(0.0, 1.0),
            child: Transform.translate(
              offset: Offset(
                away * 24 * way * (Directionality.of(context) == TextDirection.rtl ? -1 : 1),
                0,
              ),
              child: child,
            ),
          ),
          child: figure,
        );
}
