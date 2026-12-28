/// The two kinds of row everything is listed in, and the sheet they lie on.
///
/// A matter ([MatterRow]) wants something: what it is, why, until when, and its act. A record ([EntryRow]) is
/// something that is: its name, a quiet line, its state where that is not the usual one, and its figure. In a
/// [RowSheet] the points of the figures stand on one line in both directions, because the sheet gives them one
/// width.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import 'mark.dart';
import 'signs.dart';
import 'tile.dart';

/// A name out of the business's own data. It runs in its own direction and stands at the edge of the page, so a
/// Latin name in an Arabic list keeps its full stop at its end and does not jump to the other side.
class NameText extends StatelessWidget {
  const NameText(
    this.name, {
    super.key,
    this.style,
    this.maxLines,
    this.overflow,
    this.softWrap,
    this.textAlign,
  });

  final String name;
  final TextStyle? style;
  final int? maxLines;
  final TextOverflow? overflow;
  final bool? softWrap;
  final TextAlign? textAlign;

  @override
  Widget build(BuildContext context) => Text(
    name,
    style: style,
    maxLines: maxLines,
    overflow: overflow,
    softWrap: softWrap,
    textDirection: Bidi.detectRtlDirectionality(name) ? TextDirection.rtl : TextDirection.ltr,
    textAlign: switch (textAlign ?? TextAlign.start) {
      TextAlign.start => _isRight(context) ? TextAlign.right : TextAlign.left,
      TextAlign.end => _isRight(context) ? TextAlign.left : TextAlign.right,
      final other => other,
    },
  );

  static bool _isRight(BuildContext context) => Directionality.of(context) == TextDirection.rtl;
}

/// The width the figures of a sheet share.
class _FigureColumn extends InheritedWidget {
  const _FigureColumn({required this.width, required super.child});

  final double width;

  static double of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_FigureColumn>()?.width ?? 0;

  @override
  bool updateShouldNotify(_FigureColumn old) => old.width != width;
}

/// The hairline between two rows that stand clear of the edges themselves.
class RowLine extends StatelessWidget {
  const RowLine({super.key});

  @override
  Widget build(BuildContext context) => const Divider(indent: 18, endIndent: 18);
}

/// Gives the plain figures of the rows beneath it one width, so that their points stand under one another. For
/// rows that are built one by one and cannot be measured beforehand: [widest] is the longest of them, as written.
class FigureColumn extends StatelessWidget {
  const FigureColumn({super.key, required this.widest, required this.child});

  final String widest;
  final Widget child;

  @override
  Widget build(BuildContext context) =>
      _FigureColumn(width: widthOfFigure(context, widest), child: child);
}

/// How wide a figure stands in a row, at the text size of whoever reads it.
double widthOfFigure(BuildContext context, String text, {TextStyle? style}) {
  final painter = TextPainter(
    text: TextSpan(text: text, style: style ?? EntryRow.figureStyle(context)),
    textDirection: TextDirection.ltr,
    textScaler: MediaQuery.textScalerOf(context),
    maxLines: 1,
  )..layout();
  final width = painter.width.ceilToDouble();
  painter.dispose();

  return width;
}

/// Rows on one ground with a hairline between them.
class RowSheet extends StatefulWidget {
  const RowSheet({
    super.key,
    required this.children,
    this.title,
    this.about,
    this.beside,
    this.onOpen,
    this.foot,
    this.rank = Rank.usual,
  });

  final List<Widget> children;
  final String? title;
  final String? about;
  final Widget? beside;
  final void Function(BuildContext tile)? onOpen;

  /// Beneath the last row: what is not shown, and the way to it.
  final Widget? foot;
  final Rank rank;

  @override
  State<RowSheet> createState() => _RowSheetState();
}

class _RowSheetState extends State<RowSheet> {
  @override
  Widget build(BuildContext context) => Tile(
    title: widget.title,
    about: widget.about,
    beside: widget.beside,
    onOpen: widget.onOpen,
    rank: widget.rank,
    gap: Space.one,
    padding: EdgeInsets.fromLTRB(18, widget.title == null ? Space.one : 18, 18, Space.two),
    child: _FigureColumn(
      width: _widest(context),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (at, child) in widget.children.indexed) ...[
            if (at > 0) const Divider(),
            child,
          ],
          if (widget.foot != null) ...[const Divider(), widget.foot!],
        ],
      ),
    ),
  );

  /// The widest of the figures that are plain text, as they will be drawn.
  double _widest(BuildContext context) {
    var widest = 0.0;
    for (final row in widget.children.whereType<EntryRow>()) {
      if (row.figureText case final text?) {
        widest = math.max(widest, widthOfFigure(context, text));
      }
    }

    return widest;
  }
}

/// A record: what it is called, one quiet line, its state where that is news, and its figure at the end.
class EntryRow extends StatelessWidget {
  const EntryRow({
    super.key,
    required this.name,
    this.about,
    this.lead,
    this.state,
    this.figure,
    this.figureText,
    this.under,
    this.beneath,
    this.onTap,
    this.goesOn = false,
  });

  final String name;

  /// The quiet line under the name.
  final String? about;

  /// In front: a face, a sign, a letter.
  final Widget? lead;

  /// Beside the quiet line, and only where it is not the usual one.
  final NewsMark? state;

  /// The figure as a part of its own, or as plain digits, which then share one width in the sheet.
  final Widget? figure;
  final String? figureText;

  /// Quiet, under the figure: its currency, its share.
  final String? under;

  /// Over the whole line below: a bar, a row of dots.
  final Widget? beneath;
  final VoidCallback? onTap;

  /// Shows that something opens, for a list in which some rows do and some do not.
  final bool goesOn;

  static TextStyle? figureStyle(BuildContext context) =>
      context.type.titleSmall?.copyWith(fontWeight: FontWeight.w400);

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final figures = switch ((figure, figureText)) {
      (final own?, _) => own,
      (_, final text?) => Text(
        text,
        style: figureStyle(context),
        textDirection: TextDirection.ltr,
        textAlign: TextAlign.right,
        maxLines: 1,
        softWrap: false,
      ),
      _ => null,
    };
    final isRight = Directionality.of(context) == TextDirection.rtl;

    return RowTouch(
      onTap: onTap,
      child: LayoutBuilder(
        builder: (context, room) {
          final width = math.max(_FigureColumn.of(context), 0.0);
          // A figure that would leave its name no room stands under it, whole.
          final isStacked = figures != null && width > room.maxWidth * 0.56;
          final end = figures == null
              ? null
              : ConstrainedBox(
                  constraints: BoxConstraints(
                    minWidth: isStacked ? 0 : width,
                    maxWidth: room.maxWidth * (isStacked ? 1 : 0.6),
                  ),
                  child: Column(
                    crossAxisAlignment: isStacked
                        ? CrossAxisAlignment.start
                        : figureText != null
                        ? (isRight ? CrossAxisAlignment.start : CrossAxisAlignment.end)
                        : CrossAxisAlignment.end,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      figureText == null
                          ? figures
                          : SizedBox(width: isStacked || width == 0 ? null : width, child: figures),
                      if (under != null)
                        Text(
                          under!,
                          style: context.type.bodySmall?.copyWith(color: shades.text3),
                          textAlign: TextAlign.end,
                        ),
                    ],
                  ),
                );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                children: [
                  if (lead != null) ...[lead!, const SizedBox(width: Space.three)],
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        NameText(name, style: context.type.titleSmall),
                        if (about != null || state != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 2),
                            child: Wrap(
                              spacing: Space.three,
                              runSpacing: 2,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                ?state,
                                if (about != null)
                                  Text(
                                    isRight ? isolateFiguresInProse(about!) : about!,
                                    style: context.type.bodySmall,
                                  ),
                              ],
                            ),
                          ),
                        if (isStacked)
                          Padding(
                            padding: const EdgeInsets.only(top: Space.one),
                            child: end,
                          ),
                      ],
                    ),
                  ),
                  if (end != null && !isStacked) ...[const SizedBox(width: Space.three), end],
                  if (goesOn) ...[
                    const SizedBox(width: Space.one),
                    Icon(Signs.onward, size: 18, color: shades.text3),
                  ],
                ],
              ),
              if (beneath != null)
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: beneath,
                ),
            ],
          );
        },
      ),
    );
  }
}

/// A matter that waits: what, why and until when, with its acts beneath.
class MatterRow extends StatelessWidget {
  const MatterRow({
    super.key,
    required this.what,
    this.why,
    this.state,
    this.due,
    this.figure,
    this.acts = const [],
    this.onTap,
  });

  final String what;
  final String? why;
  final NewsMark? state;

  /// Until when, or since when, as it is said.
  final String? due;
  final Widget? figure;
  final List<Widget> acts;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    String whole(String text) => isRight ? isolateFiguresInProse(text) : text;

    return RowTouch(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (state != null || due != null)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.one),
              child: Wrap(
                alignment: WrapAlignment.spaceBetween,
                spacing: Space.three,
                children: [
                  ?state,
                  if (due != null) Text(whole(due!), style: context.type.bodySmall),
                ],
              ),
            ),
          Text(whole(what), style: context.type.titleSmall),
          if (why != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(whole(why!), style: context.type.bodyMedium),
            ),
          if (figure != null)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Align(alignment: AlignmentDirectional.centerStart, child: figure),
            ),
          if (acts.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Wrap(spacing: Space.two, runSpacing: Space.two, children: acts),
            ),
        ],
      ),
    );
  }
}

/// The part of a row that answers a finger: over the whole width of its sheet, at least 48 high.
class RowTouch extends StatelessWidget {
  const RowTouch({
    super.key,
    required this.child,
    this.onTap,
    this.onLongPress,
    this.padding = const EdgeInsets.symmetric(vertical: Space.three),
  });

  final Widget child;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    final body = ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: Padding(
        padding: padding,
        child: Align(alignment: AlignmentDirectional.centerStart, heightFactor: 1, child: child),
      ),
    );
    if (onTap == null && onLongPress == null) return body;

    return InkWell(
      onTap: onTap,
      onLongPress: onLongPress,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: body,
    );
  }
}
