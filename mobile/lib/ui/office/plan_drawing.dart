/// One floor from above, as an architect draws it: outline, rooms, walls and furniture out of the same reading of
/// the layout as the picture. One unit is one metre. Whoever is in it is laid over it by the page.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../models/office/plan.dart';
import 'hq_colors.dart';

const _flat = {
  'picture',
  'relief',
  'swatches',
  'plan_board',
  'dark_screens',
  'wall_screen',
  'wall_lamp',
  'curtain', //
  'display', 'review_wall',
};
const _round = {
  'table_round_4',
  'table_round_6',
  'table_oval_10',
  'table_oval_14',
  'low_table_round',
};

class PlanPainter extends CustomPainter {
  const PlanPainter(
    this.floor,
    this.colors, {
    this.chosen,
    this.lit = const {},
    this.held = const {},
    this.quiet,
  });

  /// How much of the ground around it is seen, in metres.
  static const rim = 0.7;

  final FloorPlan floor;
  final HqColors colors;

  /// The number of a chosen room.
  final String? chosen;

  /// Seats somebody works at now, and rooms a meeting is held in.
  final Set<String> lit;
  final Set<String> held;

  /// The rooms the page is narrowed to. What is in the others steps back.
  final Set<String>? quiet;

  static Path _around(List<Spot> outline) =>
      Path()..addPolygon([for (final at in outline) Offset(at.x, at.z)], true);

  @override
  void paint(Canvas canvas, Size size) {
    Paint fill(Color color) => Paint()..color = color;
    Paint line(Color color, double width) => Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = width
      ..color = color;
    canvas
      ..save()
      ..scale(size.width / (floor.width + 2 * rim))
      ..translate(rim, rim);
    final outline = _around(floor.outline);
    canvas
      ..drawPath(outline.shift(const Offset(0.12, 0.28)), fill(colors.planShade))
      ..drawPath(outline, fill(colors.planFloor));
    for (final room in floor.rooms) {
      final path = _around(room.outline);
      final isHeld = held.contains(room.id);
      canvas.drawPath(
        path,
        fill(
          room.id == chosen
              ? colors.tint
              : isHeld
              ? colors.planHeld
              : switch (room.kind) {
                  'meeting' || 'board' => colors.planMeet,
                  'lounge' || 'reception' => colors.planRest,
                  _ => colors.planRoom,
                },
        ),
      );
      if (room.id == chosen) canvas.drawPath(path, line(colors.tealInk, 0.14));
    }
    for (final seat in floor.seats) {
      if (const {'stand', 'entry', 'lift'}.contains(seat.kind)) continue;
      _at(canvas, seat.x, seat.z, seat.turn, () {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            const Rect.fromLTWH(-0.24, -0.24, 0.48, 0.46),
            const Radius.circular(0.14),
          ),
          fill(colors.planChair),
        );
      });
    }
    final pieces = [...floor.pieces]..sort((a, b) => (_isRug(b) ? 1 : 0) - (_isRug(a) ? 1 : 0));
    for (final one in pieces) {
      _at(canvas, one.x, one.z, one.turn, () => _piece(canvas, one, fill, line));
    }
    for (final wall in [...floor.walls, ...floor.slants]) {
      final (from, to) = (Offset(wall.x1, wall.z1), Offset(wall.x2, wall.z2));
      switch (wall.kind) {
        case WallKind.open:
          break;
        case WallKind.glass:
          canvas.drawLine(from, to, line(colors.planGlass, 0.09));
        case WallKind.half:
          canvas.drawLine(from, to, line(colors.planWall, 0.1));
        case WallKind.solid:
          canvas.drawLine(from, to, line(colors.planWall, wall.isOuter ? 0.22 : 0.14));
      }
    }
    if (quiet case final rooms?) {
      for (final room in floor.rooms) {
        if (!rooms.contains(room.id)) {
          canvas.drawPath(_around(room.outline), fill(colors.paper.withValues(alpha: 0.5)));
        }
      }
    }
    canvas.restore();
  }

  static bool _isRug(PiecePlan one) => one.kind.startsWith('rug');

  void _at(Canvas canvas, double x, double z, double turn, VoidCallback draw) {
    canvas
      ..save()
      ..translate(x, z)
      ..rotate(-turn * math.pi / 180);
    draw();
    canvas.restore();
  }

  void _piece(
    Canvas canvas,
    PiecePlan one,
    Paint Function(Color) fill,
    Paint Function(Color, double) line,
  ) {
    final (w, d) = (one.is_.w, one.is_.d);
    final box = Rect.fromCenter(center: Offset.zero, width: w, height: d);
    void block(Color color, double round) =>
        canvas.drawRRect(RRect.fromRectAndRadius(box, Radius.circular(round)), fill(color));
    final kind = one.kind;
    if (kind.startsWith('plant_')) {
      canvas.drawCircle(Offset.zero, w * 0.62, fill(colors.planPlant));
      for (var n = 0; n < 5; n++) {
        canvas.drawLine(
          Offset.zero,
          Offset.fromDirection(n * 1.257 - 0.4, w * 0.5),
          line(colors.planLeaf, 0.05),
        );
      }
    } else if (_isRug(one)) {
      block(colors.planRug, 0.1);
    } else if (kind == 'planter' || kind == 'green_wall') {
      block(colors.planPlant, 0.05);
    } else if (kind == 'sofa' || kind == 'armchair') {
      block(colors.planSoft, 0.18);
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromLTWH(-w / 2 + 0.12, -d / 2 + 0.24, w - 0.24, d - 0.32),
          const Radius.circular(0.1),
        ),
        fill(colors.planRug),
      );
    } else if (_round.contains(kind)) {
      canvas.drawOval(box, fill(colors.planWood));
    } else if (kind == 'floor_lamp') {
      canvas.drawCircle(Offset.zero, 0.2, fill(colors.planLamp));
    } else if (kind == 'lift') {
      canvas
        ..drawRect(box, line(colors.planWall, 0.08))
        ..drawLine(box.topLeft, box.bottomRight, line(colors.planLine, 0.05))
        ..drawLine(box.topRight, box.bottomLeft, line(colors.planLine, 0.05));
    } else if (kind == 'entrance') {
      return;
    } else if (_flat.contains(kind)) {
      block(colors.planLine, 0.05);
    } else {
      final isDesk = kind.contains('desk');
      final isLit = isDesk && lit.any((seat) => seat.startsWith('${one.id}:'));
      if (isLit) canvas.drawCircle(Offset.zero, 0.95, fill(colors.planLamp.withValues(alpha: 0.5)));
      block(colors.planWood, 0.05);
      if (isDesk) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            const Rect.fromLTWH(-0.32, 0.06, 0.64, 0.09),
            const Radius.circular(0.03),
          ),
          fill(isLit ? colors.planLamp : colors.planChair),
        );
      }
    }
  }

  @override
  bool shouldRepaint(PlanPainter old) =>
      !identical(old.floor, floor) ||
      old.colors != colors ||
      old.chosen != chosen ||
      old.lit != lit ||
      old.held != held ||
      old.quiet != quiet;
}

/// A small house from the street with as many windows lit as its people work now, for a list of houses.
class HouseMark extends StatelessWidget {
  const HouseMark(this.lit, {super.key, this.height = 64});

  /// Its floors from the ground up, each with the share of its people who work now.
  final List<double> lit;
  final double height;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: Size(
        height * 96 / (lit.length * 22 + 16) < 56 ? height * 96 / (lit.length * 22 + 16) : 56,
        height,
      ),
      painter: _HousePainter(lit, HqColors.of(Theme.of(context).brightness)),
    ),
  );
}

class _HousePainter extends CustomPainter {
  const _HousePainter(this.lit, this.colors);
  final List<double> lit;
  final HqColors colors;

  @override
  void paint(Canvas canvas, Size size) {
    final tall = lit.length * 22.0 + 16;
    final scale = math.min(size.width / 96, size.height / tall);
    Paint fill(Color color) => Paint()..color = color;
    canvas
      ..translate((size.width - 96 * scale) / 2, size.height - tall * scale)
      ..scale(scale)
      ..drawRRect(
        RRect.fromLTRBR(0, tall - 6, 96, tall - 3, const Radius.circular(1.5)),
        fill(colors.planLine),
      )
      ..drawRRect(RRect.fromLTRBR(6, 2, 90, 7, const Radius.circular(1.5)), fill(colors.brass));
    for (final (n, share) in lit.indexed) {
      final y = tall - 8 - (n + 1) * 22;
      final lights = share > 0 ? math.max(1, (share * 5).round()) : 0;
      canvas.drawRect(Rect.fromLTWH(10, y, 76, 22), fill(colors.planRoom));
      for (var w = 0; w < 5; w++) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTWH(14 + w * 14, y + 5, 11, 12),
            const Radius.circular(1.5),
          ),
          fill(w < lights ? colors.planLamp : colors.planGlass),
        );
      }
      canvas.drawLine(
        Offset(8, y + 22),
        Offset(88, y + 22),
        Paint()
          ..color = colors.planWall
          ..strokeWidth = 1,
      );
    }
  }

  @override
  bool shouldRepaint(_HousePainter old) => old.lit != lit || old.colors != colors;
}
