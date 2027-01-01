/// The months of a set of books, as books on a shelf: how far each of them is closed.
library;

import 'package:material_ui/material_ui.dart';

import '../../widgets/primitives.dart' show directionOf;
import '../kit.dart';

/// How far the books of one month are.
enum BookIs {
  /// Nobody has opened them yet: the place on the shelf alone.
  unopened(0.1),

  /// Somebody works on them.
  open(0.5),

  /// They were signed and are open again.
  again(0.5),

  /// They wait for a signature.
  waits(0.78),

  /// They are signed.
  closed(1);

  const BookIs(this.part);

  /// How high it stands.
  final double part;
}

/// The books of one month: the month by its name, how far they are, and that in words.
class MonthBook {
  const MonthBook(this.name, this.how, this.says, {this.isMarked = false});

  final String name;
  final BookIs how;
  final String says;

  /// The page speaks of this month, and a line runs under it.
  final bool isMarked;
}

/// The shelf: one book for each month from the first to the last, as high as it is done. The finger reads them one by one, and before it does
/// the line over the shelf says [atRest]. Months run from left to right in both languages.
class MonthShelf extends StatefulWidget {
  const MonthShelf(this.months, {super.key, required this.says, this.atRest, this.high = 76});

  final List<MonthBook> months;
  final String says;
  final Widget? atRest;
  final double high;

  @override
  State<MonthShelf> createState() => _MonthShelfState();
}

class _MonthShelfState extends State<MonthShelf> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final months = widget.months;
    final at = _at == null || _at! >= months.length ? null : _at;
    final quiet = context.type.labelSmall?.copyWith(color: context.shades.text2);

    return Drawing(
      says: widget.says,
      rows: [for (final one in months) (one.name, one.says)],
      readout: at == null
          ? widget.atRest
          : Readout(months[at].name, Text(months[at].says, style: context.type.titleSmall)),
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Finger(
              count: months.length,
              chosen: at,
              onChoose: (index) => setState(() => _at = index),
              child: CustomPaint(
                painter: _Shelf(context, months, at),
                size: Size(double.infinity, widget.high),
              ),
            ),
            if (months.length > 1)
              ExcludeSemantics(
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  spacing: Space.two,
                  children: [
                    for (final end in [months.first, months.last])
                      Flexible(
                        child: Text(end.name, style: quiet, textDirection: directionOf(end.name)),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Shelf extends Painted {
  _Shelf(super.context, this.months, this.at);

  final List<MonthBook> months;
  final int? at;

  @override
  List<Object?> get drawn => [
    at,
    for (final one in months) ...[one.name, one.how, one.isMarked],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (months.isEmpty) return;
    const foot = 8.0;
    final wide = size.width / months.length;
    final gap = months.length > 18 ? 1.5 : 4.0;
    final floor = size.height - foot;
    for (final (index, one) in months.indexed) {
      final from = index * wide + gap / 2;
      final tall = floor * one.how.part;
      final book = RRect.fromRectAndCorners(
        Rect.fromLTWH(from, floor - tall, wide - gap, tall),
        topLeft: const Radius.circular(6),
        topRight: const Radius.circular(6),
        bottomLeft: const Radius.circular(2),
        bottomRight: const Radius.circular(2),
      );
      final hue = switch (one.how) {
        BookIs.closed => hues.teal.hue,
        BookIs.waits || BookIs.open => hues.lime.hue,
        BookIs.again => hues.coral.hue,
        BookIs.unopened => shades.text.withValues(alpha: 0.2),
      };
      final isQuiet = at != null && at != index;
      final ink = hue.withValues(alpha: hue.a * (isQuiet ? 0.4 : 1));
      if (one.how == BookIs.open || one.how == BookIs.again) {
        // Being worked on: the book as a line, and its foot filled.
        canvas.drawRRect(
          book.deflate(0.75),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5
            ..color = ink,
        );
        canvas.save();
        canvas.clipRRect(book);
        canvas.drawRect(
          Rect.fromLTRB(book.left, floor - tall * 0.4, book.right, floor),
          Paint()..color = ink,
        );
        canvas.restore();
      } else {
        canvas.drawRRect(book, Paint()..color = ink);
      }
      if (one.isMarked) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTWH(index * wide, size.height - 3, wide, 3),
            const Radius.circular(1.5),
          ),
          Paint()..color = hues.coral.hue,
        );
      }
    }
  }
}
