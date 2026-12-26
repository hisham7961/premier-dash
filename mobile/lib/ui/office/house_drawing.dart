/// The whole house of an office as one sees it from the street: storey over storey behind their glass, each with
/// the rooms, lamps and people it has now, under a roof with the name of the office.
library;

import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/painting.dart';

import '../../models/office/plan.dart';
import 'floor_drawing.dart';
import 'office_kit.dart';

class HouseDrawing {
  HouseDrawing(OfficeKit kit, HousePlan plan)
    : floors = [for (final floor in plan.floors) FloorDrawing(kit, floor, 'front')] {
    final wide = [for (final one in floors) one.floor.width].reduce(math.max);
    _middle = wide / 2;
    bounds = Rect.fromLTRB(-_aside, _top - _attic - 1.5, wide + _aside, _ground(0) + 0.9);
  }

  static const double _aside = 1.3;
  static const double _attic = 1.25;

  final List<FloorDrawing> floors;
  late final double _middle;
  late final Rect bounds;

  /// How far a storey is moved aside, so that all stand over one middle.
  double _shift(int n) => _middle - floors[n].floor.width / 2;

  /// Where the front of a storey meets its floor.
  double _ground(int n) {
    final one = floors[n];
    return one.look.down(0, one.floor.level, one.floor.depth);
  }

  double get _top => _ground(floors.length - 1) + floors.last.look.down(0, storey, 0);

  /// What a storey covers of the picture, to be pressed.
  Rect rectOf(int n) {
    final one = floors[n];
    final foot = _ground(n);
    return Rect.fromLTRB(_shift(n), foot - storey, _shift(n) + one.floor.width, foot);
  }

  Future<void> become(List<FloorState> states) async {
    for (final (n, one) in floors.indexed) {
      await one.become(states[n]);
    }
  }

  void dispose() {
    for (final one in floors) {
      one.dispose();
    }
  }

  void paint(
    Canvas canvas,
    List<List<Standing>> people, {
    required String name,
    required bool isEvening,
    required TextStyle style,
    required TextDirection direction,
  }) {
    final stone = isEvening ? const Color(0xFF8D7F78) : const Color(0xFFE2D8CC);
    final shade = isEvening ? const Color(0xFF5B504D) : const Color(0xFFC3B5A6);
    const brass = Color(0xFFB9914F);
    final street = _ground(0) + 0.4;
    // the pavement, and the light that falls on it out of the house
    canvas
      ..drawOval(
        Rect.fromLTRB(bounds.left, street - 0.32, bounds.right, street + 0.46),
        Paint()
          ..color = isEvening ? const Color(0x66000000) : const Color(0x33201812)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 0.2),
      )
      ..drawRect(
        Rect.fromLTRB(bounds.left + 0.4, street - 0.02, bounds.right - 0.4, street + 0.14),
        Paint()..color = isEvening ? const Color(0xFF3E3B40) : const Color(0xFFCFC4B7),
      );
    if (isEvening) {
      final middle = Offset(_middle, street);
      canvas.drawOval(
        Rect.fromCenter(center: middle, width: 9, height: 0.7),
        Paint()
          ..blendMode = BlendMode.plus
          ..shader = ui.Gradient.radial(middle, 4.5, [
            const Color(0x66FFB974),
            const Color(0x00FFB974),
          ]),
      );
    }
    for (final (n, one) in floors.indexed) {
      final foot = _ground(n);
      final head = foot - storey;
      canvas
        ..save()
        ..translate(_shift(n), 0)
        // the ceiling hides what lies deep in the house
        ..clipRect(Rect.fromLTRB(-_aside, head - 0.02, one.floor.width + _aside, foot + 0.46))
        ..save()
        ..translate(0, one.look.down(0, one.floor.level, 0));
      one.paint(canvas, people[n]);
      canvas.restore();
      // the shadow below the ceiling, and the piers at both ends that carry the next storey
      final all = Rect.fromLTRB(0, head, one.floor.width, head + 0.95);
      canvas.drawRect(
        all,
        Paint()
          ..shader = ui.Gradient.linear(all.topCenter, all.bottomCenter, [
            isEvening ? const Color(0x8C140D0A) : const Color(0x5A2A1C12),
            const Color(0x00140D0A),
          ]),
      );
      final cut = one.floor.cut;
      for (final x in [cut, one.floor.width - cut]) {
        _box(canvas, Rect.fromLTRB(x - 0.17, head, x + 0.17, foot), stone, shade);
      }
      canvas.restore();
      _band(canvas, n, head, stone, shade, brass);
    }
    _roof(canvas, name, stone, shade, style, direction, isEvening);
  }

  void _box(Canvas canvas, Rect rect, Color light, Color dark) => canvas.drawRect(
    rect,
    Paint()..shader = ui.Gradient.linear(rect.centerLeft, rect.centerRight, [light, dark]),
  );

  /// The edge of the next floor: stone over a line of brass, broken where the corners of the house are cut.
  void _band(Canvas canvas, int n, double head, Color stone, Color shade, Color brass) {
    final floor = floors[n].floor;
    final (left, right) = (_shift(n) - 0.25, _shift(n) + floor.width + 0.25);
    canvas
      ..drawRect(Rect.fromLTRB(left, head - 0.02, right, head + 0.3), Paint()..color = shade)
      ..drawRect(
        Rect.fromLTRB(left + floor.cut, head - 0.02, right - floor.cut, head + 0.3),
        Paint()..color = stone,
      )
      ..drawRect(Rect.fromLTRB(left, head + 0.3, right, head + 0.35), Paint()..color = brass);
  }

  /// A quiet attic of stone with the name in brass, and a cornice.
  void _roof(
    Canvas canvas,
    String name,
    Color stone,
    Color shade,
    TextStyle style,
    TextDirection direction,
    bool isEvening,
  ) {
    final last = floors.length - 1;
    final floor = floors[last].floor;
    final (left, right) = (_shift(last), _shift(last) + floor.width);
    final foot = _top + 0.02;
    final face = Rect.fromLTRB(
      left + floor.cut - 0.2,
      foot - _attic,
      right - floor.cut + 0.2,
      foot,
    );
    canvas.drawRect(
      Rect.fromLTRB(left - 0.1, foot - _attic * 0.55, right + 0.1, foot),
      Paint()..color = shade,
    );
    _box(canvas, face, stone, Color.lerp(stone, shade, 0.5)!);
    canvas
      ..drawRect(
        Rect.fromLTRB(face.left - 0.18, face.top - 0.16, face.right + 0.18, face.top),
        Paint()..color = Color.lerp(stone, const Color(0xFFFFFFFF), 0.25)!,
      )
      ..drawRect(
        Rect.fromLTRB(face.left, face.top, face.right, face.top + 0.07),
        Paint()..color = shade,
      );
    // letters are set in a hundredfold size, so that they are laid out as at a size one reads
    final text = TextPainter(
      text: TextSpan(
        text: name,
        style: style.copyWith(
          fontSize: 62,
          height: 1.2,
          color: isEvening ? const Color(0xFFFFDDA6) : const Color(0xFF7A5A28),
          shadows: isEvening ? const [Shadow(color: Color(0xCCFFB45E), blurRadius: 26)] : null,
        ),
      ),
      textDirection: direction,
      maxLines: 1,
      ellipsis: '…',
    )..layout(maxWidth: (face.width - 1.6) * 100);
    canvas
      ..save()
      ..translate(face.center.dx - text.width / 200, face.center.dy + 0.03 - text.height / 200)
      ..scale(0.01);
    text.paint(canvas, Offset.zero);
    canvas.restore();
    text.dispose();
  }
}
