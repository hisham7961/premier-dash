/// Words as they stand on a paper.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart' show ProseText, directionOf;

/// A strip of the paper itself with the words that were read from it, in their own direction: the lines around them are
/// drawn and not written, and its upper corner is turned down. It is a sheet of paper on every ground, by day and by night.
/// [place] says where on the paper it is.
class PaperSlip extends StatelessWidget {
  const PaperSlip(this.words, {super.key, this.place});

  final String words;
  final String? place;

  @override
  Widget build(BuildContext context) {
    final way = directionOf(words);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        CustomPaint(
          painter: _Strip(isRight: way == TextDirection.rtl, isPart: true),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(Space.four, 28, Space.four, 26),
            child: Text(
              isolateFiguresInProse(words),
              textDirection: way,
              style: context.type.bodyLarge?.copyWith(color: Shades.light.text),
            ),
          ),
        ),
        if (place case final where?)
          ProseText(where, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    );
  }
}

/// A whole sheet of the paper to be read from its first line to its last. What stands on it is written as on paper, by
/// day and by night. [place] is which sheet it is, at its foot.
class PaperLeaf extends StatelessWidget {
  const PaperLeaf({super.key, required this.way, this.place, required this.child});

  /// How its words run.
  final TextDirection way;
  final String? place;
  final Widget child;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.light(),
    child: Builder(
      builder: (context) => CustomPaint(
        painter: _Strip(isRight: way == TextDirection.rtl),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(Space.five, Space.five, Space.five, Space.four),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              child,
              if (place case final where?)
                Text(
                  where,
                  textAlign: TextAlign.center,
                  style: context.type.labelMedium?.copyWith(color: context.shades.text2),
                ),
            ],
          ),
        ),
      ),
    ),
  );
}

/// Words in a row, and whether they are blacked out.
typedef Inked = ({String text, bool out});

/// The sheets of a paper seen from afar, in the order they are read: their lines are drawn, and what is blacked out in
/// them stands where it stands. Up to three stand large, more of them small. [says] tells it to whoever hears the page.
class PaperMarks extends StatelessWidget {
  const PaperMarks(this.sheets, {super.key, required this.says});

  /// More than so many are too small to be told apart.
  static const int most = 24;

  /// Each with its words in pieces, and how they run.
  final List<({List<Inked> pieces, TextDirection way})> sheets;
  final String says;

  static double _wideOf(int sheets) => sheets < 4
      ? 62
      : sheets < 9
      ? 32
      : 22;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says,
    image: true,
    child: Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        for (final sheet in sheets.take(most))
          CustomPaint(
            size: Size(_wideOf(sheets.length), _wideOf(sheets.length) * 1.32),
            painter: _FromAfar(_rowsOf(sheet.pieces), isRight: sheet.way == TextDirection.rtl),
          ),
      ],
    ),
  );

  /// As many letters as a line of a paper holds.
  static const int _line = 52;

  static List<List<(int, int, bool)>> _rowsOf(List<Inked> pieces) {
    final rows = [<(int, int, bool)>[]];
    var at = 0;

    for (final piece in pieces) {
      for (final (index, words) in piece.text.split('\n').indexed) {
        if (index > 0) {
          rows.add([]);
          at = 0;
        }
        var left = words.length;
        while (left > 0) {
          if (at == _line) {
            rows.add([]);
            at = 0;
          }
          final here = math.min(left, _line - at);
          rows.last.add((at, at + here, piece.out));
          at += here;
          left -= here;
        }
      }
    }

    return rows;
  }
}

class _FromAfar extends CustomPainter {
  const _FromAfar(this.rows, {required this.isRight});

  final List<List<(int, int, bool)>> rows;
  final bool isRight;

  @override
  bool shouldRepaint(_FromAfar old) => old.isRight != isRight || old.rows != rows;

  @override
  void paint(Canvas canvas, Size size) {
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final edge = size.width * 0.13;
    final fold = size.width * 0.2;
    canvas.drawPath(
      Path()
        ..moveTo(0, 0)
        ..lineTo(size.width - fold, 0)
        ..lineTo(size.width, fold)
        ..lineTo(size.width, size.height)
        ..lineTo(0, size.height)
        ..close(),
      Paint()..color = Shades.light.tile,
    );

    // A short paper keeps the lines of a full one, and leaves the rest of its sheet white.
    final pitch = (size.height - edge * 2) / math.max(rows.length, 16);
    final wide = size.width - edge * 2;
    for (final (row, parts) in rows.indexed) {
      for (final (from, to, out) in parts) {
        final top = edge + pitch * row;
        canvas.drawRect(
          Rect.fromLTRB(
            edge + wide * from / PaperMarks._line,
            top + pitch * (out ? 0 : 0.28),
            edge + wide * to / PaperMarks._line,
            top + pitch * (out ? 0.9 : 0.66),
          ),
          Paint()..color = Shades.light.text.withValues(alpha: out ? 1 : 0.2),
        );
      }
    }
  }
}

class _Strip extends CustomPainter {
  const _Strip({required this.isRight, this.isPart = false});

  /// The words of the paper run from right to left, and so do its lines.
  final bool isRight;

  /// Lines of the paper go on over and under what is written.
  final bool isPart;

  @override
  bool shouldRepaint(_Strip old) => old.isRight != isRight || old.isPart != isPart;

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(Corner.small);
    const fold = 18.0;
    const ghost = 5.0;
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }

    final sheet = Path()
      ..moveTo(0, round.y)
      ..arcToPoint(Offset(round.x, 0), radius: round)
      ..lineTo(size.width - fold, 0)
      ..lineTo(size.width, fold)
      ..lineTo(size.width, size.height - round.y)
      ..arcToPoint(Offset(size.width - round.x, size.height), radius: round)
      ..lineTo(round.x, size.height)
      ..arcToPoint(Offset(0, size.height - round.y), radius: round)
      ..close();
    canvas
      ..drawPath(sheet, Paint()..color = Shades.light.tile)
      // On a white piece the sheet has only this edge to be seen by.
      ..drawPath(
        sheet,
        Paint()
          ..color = Shades.light.edge.withValues(alpha: 0.3)
          ..style = PaintingStyle.stroke,
      );
    canvas.drawPath(
      Path()
        ..moveTo(size.width - fold, 0)
        ..lineTo(size.width - fold, fold)
        ..lineTo(size.width, fold)
        ..close(),
      Paint()..color = Shades.light.edge.withValues(alpha: 0.45),
    );

    if (!isPart) return;
    final wide = math.max(0.0, size.width - Space.four * 2);
    void line(double top, double share) => canvas.drawRRect(
      RRect.fromLTRBR(
        Space.four,
        top,
        Space.four + wide * share,
        top + ghost,
        const Radius.circular(ghost / 2),
      ),
      Paint()..color = Shades.light.text.withValues(alpha: 0.09),
    );
    line(13, 0.62);
    line(size.height - 18, 0.84);
  }
}

/// One sheet of those that stand in a folder: its head lies over the foot of what stands behind it, and its corner is
/// turned down at the end of its first line. It is paper by day and by night.
class FiledPaper extends StatelessWidget {
  const FiledPaper({super.key, required this.child, required this.isLast});

  /// How far it lies over what is behind it.
  static const double lap = Space.five;

  final Widget child;
  final bool isLast;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.light(),
    child: CustomPaint(
      painter: _Standing(isRight: Directionality.of(context) == TextDirection.ltr),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: Space.four)
            .copyWith(bottom: isLast ? Space.four : lap + Space.four),
        child: child,
      ),
    ),
  );
}

class _Standing extends CustomPainter {
  const _Standing({required this.isRight});

  /// Which upper corner is turned down.
  final bool isRight;

  @override
  bool shouldRepaint(_Standing old) => old.isRight != isRight;

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(Corner.inner);
    const fold = Space.six;
    const top = -FiledPaper.lap;
    if (!isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }

    final sheet = Path()
      ..moveTo(0, top + round.y)
      ..arcToPoint(Offset(round.x, top), radius: round)
      ..lineTo(size.width - fold, top)
      ..lineTo(size.width, top + fold)
      ..lineTo(size.width, size.height - round.y)
      ..arcToPoint(Offset(size.width - round.x, size.height), radius: round)
      ..lineTo(round.x, size.height)
      ..arcToPoint(Offset(0, size.height - round.y), radius: round)
      ..close();
    canvas
      ..drawShadow(sheet, Shades.light.text, 3, false)
      ..drawPath(sheet, Paint()..color = Shades.light.tile)
      ..drawPath(
        sheet,
        Paint()
          ..color = Shades.light.edge.withValues(alpha: 0.4)
          ..style = PaintingStyle.stroke,
      )
      ..drawPath(
        Path()
          ..moveTo(size.width - fold, top)
          ..lineTo(size.width - fold, top + fold)
          ..lineTo(size.width, top + fold)
          ..close(),
        Paint()..color = Shades.light.edge.withValues(alpha: 0.45),
      );
  }
}
