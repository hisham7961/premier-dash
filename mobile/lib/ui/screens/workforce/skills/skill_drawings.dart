/// The drawings of the library: its skills as books on their shelves, and one skill as the way from what it takes to
/// what it gives.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

/// Somebody has the skill, nobody has it yet, something is in its way, or it was read to its end.
enum BookStands { held, free, inWay, read }

/// Books side by side on their board, the first where the reading begins: the taller, the more employees have the
/// skill. A cover without a filling is one nobody has.
class BookShelf extends StatelessWidget {
  const BookShelf(this.books, {super.key, this.high = 56, this.most = 15});

  /// How each stands, and how tall it is between nought and one.
  final List<({BookStands stands, double tall})> books;
  final double high;

  /// The widest a book becomes where there are few.
  final double most;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(painter: _Books(context, books, most), size: Size(double.infinity, high)),
  );
}

class _Books extends Painted {
  _Books(super.context, this.books, this.most)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<({BookStands stands, double tall})> books;
  final double most;
  final bool isRight;

  @override
  List<Object?> get drawn => [...books, most, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final floor = size.height - 3;
    if (books.isNotEmpty) {
      final slot = math.min(size.width / books.length, most + 2);
      for (final (at, book) in books.indexed) {
        final left = isRight ? size.width - (at + 1) * slot + 1 : at * slot + 1;
        final high = floor * (0.42 + 0.58 * book.tall.clamp(0, 1));
        final cover = RRect.fromRectAndCorners(
          Rect.fromLTWH(left, floor - high, slot - 2, high),
          topLeft: const Radius.circular(Corner.mark / 2),
          topRight: const Radius.circular(Corner.mark / 2),
        );
        if (book.stands == BookStands.free) {
          canvas.drawRRect(
            cover.deflate(0.6),
            Paint()
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.2
              ..color = shades.text.withValues(alpha: 0.42),
          );
          continue;
        }
        final hue = switch (book.stands) {
          BookStands.inWay => hues.amber,
          BookStands.read => hues.teal,
          _ => own,
        };
        canvas.drawRRect(cover, Paint()..color = hue.hue);
        // The band on its back.
        if (slot > 6 && high > 22) {
          canvas.drawRect(
            Rect.fromLTWH(left, floor - high + 7, slot - 2, 2.4),
            Paint()..color = hue.on.withValues(alpha: 0.6),
          );
        }
      }
    }
    canvas.drawRRect(
      RRect.fromRectAndRadius(Rect.fromLTWH(0, floor, size.width, 3), const Radius.circular(1.5)),
      Paint()..color = shades.text.withValues(alpha: 0.42),
    );
  }
}

/// What a skill takes, running together into it, and what comes out of it: a whole thread for what is always there, a
/// broken one for what is only given where there is a choice.
class TakesAndGives extends StatelessWidget {
  const TakesAndGives({
    super.key,
    required this.takes,
    required this.gives,
    required this.takesName,
    required this.givesName,
  });

  final List<({String name, bool always})> takes;
  final List<String> gives;
  final String takesName;
  final String givesName;

  static const _between = 84.0;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final style = context.type.bodyMedium!.copyWith(height: 1.3);
      final wide = (room.maxWidth - _between) / 2;
      final scaler = MediaQuery.textScalerOf(context);
      double highOf(String words) {
        final laid = TextPainter(
          text: TextSpan(text: words, style: DefaultTextStyle.of(context).style.merge(style)),
          textDirection: Directionality.of(context),
          textScaler: scaler,
        )..layout(maxWidth: wide);
        final high = laid.height;
        laid.dispose();

        return high;
      }

      final row =
          [for (final one in takes) one.name, ...gives].map(highOf).fold(30.0, math.max) +
          Space.three;
      final high = math.max(math.max(takes.length, gives.length), 1) * row;
      Widget column(String name, List<String> all, {required bool isEnd}) => Expanded(
        child: Column(
          crossAxisAlignment: isEnd ? CrossAxisAlignment.end : CrossAxisAlignment.start,
          children: [
            Text(
              all.isEmpty ? '' : name,
              textAlign: isEnd ? TextAlign.end : TextAlign.start,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            SizedBox(
              height: high,
              child: Column(
                children: [
                  for (final words in all)
                    Expanded(
                      child: Align(
                        alignment: isEnd
                            ? AlignmentDirectional.centerEnd
                            : AlignmentDirectional.centerStart,
                        child: Text(
                          words,
                          textAlign: isEnd ? TextAlign.end : TextAlign.start,
                          style: style,
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      );

      return Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          column(takesName, [for (final one in takes) one.name], isEnd: false),
          ExcludeSemantics(
            child: CustomPaint(
              painter: _Threads(context, [for (final one in takes) one.always], gives.length),
              size: Size(_between, high),
            ),
          ),
          column(givesName, gives, isEnd: true),
        ],
      );
    },
  );
}

class _Threads extends Painted {
  _Threads(super.context, this.takes, this.gives)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<bool> takes;
  final int gives;
  final bool isRight;

  @override
  List<Object?> get drawn => [...takes, gives, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    double across(double x) => isRight ? size.width - x : x;
    final middle = Offset(size.width / 2, size.height / 2);
    const half = 11.0;
    const tall = 25.0;
    void thread(double from, double to, double y, double at, Color color, {required bool isWhole}) {
      final (start, end) = (Offset(across(from), y), Offset(across(to), at));
      final bend = (end.dx - start.dx) / 2;
      final path = Path()
        ..moveTo(start.dx, start.dy)
        ..cubicTo(start.dx + bend, start.dy, end.dx - bend, end.dy, end.dx, end.dy);
      final stroke = Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 2.4
        ..color = color;
      if (isWhole) {
        canvas.drawPath(path, stroke);

        return;
      }
      for (final part in path.computeMetrics()) {
        for (var at = 0.0; at < part.length; at += 7) {
          canvas.drawPath(part.extractPath(at, at + 3), stroke);
        }
      }
    }

    for (final (at, always) in takes.indexed) {
      final y = (at + 0.5) * size.height / takes.length;
      final into = middle.dy + (at + 0.5 - takes.length / 2) * math.min(7, 2 * 18 / takes.length);
      thread(6, middle.dx - half, y, into, own.hue, isWhole: always);
      canvas.drawCircle(Offset(across(6), y), 3, Paint()..color = own.hue);
    }
    for (var at = 0; at < gives; at++) {
      final y = (at + 0.5) * size.height / gives;
      final out = middle.dy + (at + 0.5 - gives / 2) * math.min(7, 2 * 18 / gives);
      thread(size.width - 6, middle.dx + half, y, out, hues.teal.hue, isWhole: true);
      canvas.drawCircle(Offset(across(size.width - 6), y), 3, Paint()..color = hues.teal.hue);
    }
    // The skill itself: the book it is on its shelf.
    final cover = RRect.fromRectAndRadius(
      Rect.fromCenter(center: middle, width: half * 2, height: tall * 2),
      const Radius.circular(Corner.mark / 2),
    );
    canvas
      ..drawRRect(cover, Paint()..color = own.hue)
      ..drawRect(
        Rect.fromLTWH(middle.dx - half, middle.dy - tall + 9, half * 2, 3),
        Paint()..color = own.on.withValues(alpha: 0.6),
      )
      ..drawRect(
        Rect.fromLTWH(middle.dx - half, middle.dy + tall - 12, half * 2, 3),
        Paint()..color = own.on.withValues(alpha: 0.6),
      );
  }
}
