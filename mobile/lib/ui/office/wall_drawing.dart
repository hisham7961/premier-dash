/// Draws what is built: boxes of plaster, wood, stone, metal and glass, each face by itself, and the floors.
library;

import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/painting.dart';

import '../../models/office/plan.dart';
import '../../models/office/walls.dart';
import 'office_kit.dart';

/// Which way a sheet lies: along x or z and upright, or flat on the floor.
enum _Plane { x, z, flat }

class WallDrawing {
  WallDrawing(this.kit, this.look, this.floor, {required this.isEvening});

  final OfficeKit kit;
  final Look look;
  final FloorPlan floor;
  final bool isEvening;
  final Map<Object, ui.Shader> _shaders = {};

  static const _metres = {'floor_oak': 1.7, 'floor_walnut': 1.7, 'floor_stone': 1.5, 'walnut': 1.8};

  Offset at(double x, double y, double z) => Offset(look.right(x, z), look.down(x, y, z));

  static Color _shaded(int tone, double by) {
    int part(int shift, double warm) =>
        (((tone >> shift) & 0xFF) * by * warm).round().clamp(0, 255);
    return Color.fromARGB(255, part(16, 1.06), part(8, 0.99), part(0, 0.94)); // the lamps are warm
  }

  /// How the light falls on a face that looks this way: from the left, from above, a little from the front.
  static double _lit(double nx, double ny, double nz) =>
      0.84 + 0.26 * math.max(0, -0.61 * nx + 0.71 * ny + 0.34 * nz);

  /// A surface laid over a plane of the house, as large as it is.
  ui.Shader _surface(String name, _Plane plane) => _shaders[(name, plane)] ??= () {
    final image = kit.surfaces[name]!;
    final k = _metres[name]! / image.width;
    // where a step along the picture and a step across it lead
    final (a, b) = switch (plane) {
      _Plane.x => (at(k, 0, 0), at(0, -k, 0)),
      _Plane.z => (at(0, 0, k), at(0, -k, 0)),
      _Plane.flat => (at(k, 0, 0), at(0, 0, k)),
    };
    final matrix = planeOf(a, b);
    return ui.ImageShader(
      image,
      TileMode.repeated,
      TileMode.repeated,
      matrix,
      filterQuality: FilterQuality.medium,
    );
  }();

  Paint _paint(Stuff stuff, int tone, double light, _Plane plane) {
    final paint = Paint();
    switch (stuff) {
      case Stuff.wood:
        paint
          ..shader = _surface('walnut', plane)
          ..colorFilter = ColorFilter.mode(_shaded(0xFFFFFFFF, light), BlendMode.modulate);
      case Stuff.stone:
        paint
          ..shader = _surface('floor_stone', plane)
          ..colorFilter = ColorFilter.mode(_shaded(tone, light * 1.16), BlendMode.modulate);
      case Stuff.paint || Stuff.metal || Stuff.glass:
        paint.color = _shaded(tone, light * 1.08);
    }
    return paint;
  }

  void _face(Canvas canvas, List<Offset> points, Paint paint) =>
      canvas.drawPath(Path()..addPolygon(points, true), paint);

  /// All of a wall, what is further away first.
  void built(Canvas canvas, Built it) {
    final boxes = [...it.boxes.indexed]
      ..sort((a, b) {
        final (p, q) = (_order(a.$2, it), _order(b.$2, it));
        return p == q ? a.$1 - b.$1 : p.compareTo(q);
      });
    for (final (_, one) in boxes) {
      box(canvas, one, it.sinks);
    }
  }

  double _order(Box box, Built it) {
    if (box.rides != null) return 1e6 + box.y1;
    final p = box.place((box.x1 + box.x2) / 2, (box.z1 + box.z2) / 2);
    // along the wall nothing hides anything: only how far it stands out counts
    final alongX = box.x2 - box.x1 > box.z2 - box.z1;
    if (it.sinks.nx == 0 && it.sinks.nz == 0) {
      return p.x * look.eyeX + p.z * look.eyeZ + (box.y1 > 2 ? 10 : 0);
    }
    if (box.turn != 0) {
      return ((box.z1 + box.z2) /
              2 *
              (math.cos(box.turn) * look.eyeZ + math.sin(box.turn) * look.eyeX) *
              1000)
          .roundToDouble();
    }
    return ((alongX ? p.z * look.eyeZ : p.x * look.eyeX) * 1000).roundToDouble();
  }

  void box(Canvas canvas, Box box, Sinks sinks) {
    double top(Spot p, double y) {
      final stands = sinks.at(look, floor, p.x, p.z);
      return box.rides == null ? math.min(y, stands) : stands + y - box.rides!;
    }

    final corners = [
      box.place(box.x1, box.z1),
      box.place(box.x2, box.z1),
      box.place(box.x2, box.z2),
      box.place(box.x1, box.z2),
    ];
    final feet = [for (final p in corners) top(p, box.y1)];
    final heads = [for (final p in corners) top(p, box.y2)];
    if ([for (var n = 0; n < 4; n++) heads[n] - feet[n]].reduce(math.max) < 0.004) return;
    final alongX = box.turn != 0 || box.x2 - box.x1 > box.z2 - box.z1;
    for (final (n, nx, nz) in const [
      (0, 0.0, -1.0),
      (1, 1.0, 0.0),
      (2, 0.0, 1.0),
      (3, -1.0, 0.0),
    ]) {
      final (rx, rz) = (
        nx * math.cos(box.turn) + nz * math.sin(box.turn),
        nz * math.cos(box.turn) - nx * math.sin(box.turn),
      );
      if (rx * look.eyeX + rz * look.eyeZ < 0.02) continue;
      final m = (n + 1) % 4;
      final (p, q) = (corners[n], corners[m]);
      if (p.to(q) < 0.004) continue;
      final points = [
        at(p.x, feet[n], p.z),
        at(q.x, feet[m], q.z),
        at(q.x, heads[m], q.z),
        at(p.x, heads[n], p.z),
      ];
      if (box.stuff == Stuff.glass) {
        _glass(canvas, box, sinks, p, q, points);
        continue;
      }
      final across = alongX ? nz : nx;
      final tone =
          (across < 0
              ? box.minus
              : across > 0
              ? box.plus
              : null) ??
          box.tone;
      final light = _lit(rx, 0, rz) * box.shade;
      final paint = _paint(box.stuff, tone, light, rx.abs() > rz.abs() ? _Plane.z : _Plane.x);
      if (box.low < 1 && paint.shader == null) {
        final tall = math.min(1.3, math.max(heads[n], heads[m]) - feet[n]);
        paint.shader = ui.Gradient.linear(at(p.x, feet[n], p.z), at(p.x, feet[n] + tall, p.z), [
          _shaded(tone, light * 1.08 * box.low),
          _shaded(tone, light * 1.08),
        ]);
      }
      _face(canvas, points, paint);
    }
    if (box.stuff == Stuff.glass || box.isBand) return;
    _face(canvas, [
      for (var n = 0; n < 4; n++) at(corners[n].x, heads[n], corners[n].z),
    ], _paint(box.stuff, box.tone, _lit(0, 1, 0) * (box.rides == null ? 0.96 : 1), _Plane.flat));
  }

  void _glass(Canvas canvas, Box box, Sinks sinks, Spot p, Spot q, List<Offset> points) {
    final isOutside = !sinks.isBetween && sinks.nx * look.eyeX + sinks.nz * look.eyeZ < -0.1;
    if (isOutside) {
      _town(canvas, p, q, points);
      return;
    }
    final first = points[3];
    final second = points[1];
    _face(
      canvas,
      points,
      Paint()
        ..shader = ui.Gradient.linear(
          first,
          second,
          [
            for (final alpha in [0.26, 0.12, 0.2, 0.1])
              Color.fromRGBO(232, 240, 240, alpha * box.shade / 0.13 * (isEvening ? 0.5 : 0.8)),
          ],
          const [0, 0.34, 0.36, 1],
        ),
    );
  }

  static double _dice(double n) {
    final v = math.sin(n * 91.7) * 4371.3;
    return v - v.floorToDouble();
  }

  /// Behind the glass that is seen from within lies a town in the haze, in the evening its lights.
  void _town(Canvas canvas, Spot p, Spot q, List<Offset> points) {
    final (sky, haze, far) = isEvening
        ? (const Color(0xFF2B4C86), const Color(0xFF7F98CC), const Color(0xFF1E3054))
        : (const Color(0xFF9CC3DC), const Color(0xFFE4EDEE), const Color(0xFF93AEBF));
    canvas
      ..save()
      ..clipPath(Path()..addPolygon(points, true))
      ..drawPaint(
        Paint()..shader = ui.Gradient.linear(at(p.x, 0.5, p.z), at(p.x, 2.7, p.z), [haze, sky]),
      );
    // told along the wall and upwards, wherever the wall is
    final flat = (q.x - p.x).abs() > (q.z - p.z).abs();
    final long = p.to(q);
    final from = math.min(flat ? p.x : p.z, flat ? q.x : q.z);
    Offset place(double along, double up) {
      final t = (along - from) / long;
      final (a, b) = (flat ? p.x < q.x : p.z < q.z) ? (p, q) : (q, p);
      return at(a.x + (b.x - a.x) * t, up, a.z + (b.z - a.z) * t);
    }

    for (final (k, wide) in const [(0, 0.62), (1, 0.95)]) {
      for (var n = (from / wide).floor(); n * wide < from + long; n++) {
        final id = n + k * 57.0;
        final tall = (k == 0 ? 1.25 : 0.72) + _dice(id) * (k == 0 ? 0.95 : 0.7);
        final (a, b) = (n * wide + 0.03, (n + 1) * wide - 0.03);
        final tone = Color.lerp(haze, far, k == 0 ? 0.35 : 0.7)!;
        _face(canvas, [
          place(a, 0),
          place(b, 0),
          place(b, tall),
          place(a, tall),
        ], Paint()..color = tone);
        if (!isEvening) continue;
        for (var c = 0; c < 6; c++) {
          for (var r = 1; r < tall * 7; r++) {
            if (_dice(id * 7 + c * 3 + r * 17) < 0.84) continue;
            canvas.drawCircle(
              place(a + (c + 0.5) * wide / 6, r / 7),
              0.032,
              Paint()..color = const Color(0xFFFFE0A8),
            );
          }
        }
      }
    }
    // the glass itself: a sheet of light across it
    canvas
      ..drawPaint(
        Paint()
          ..shader = ui.Gradient.linear(
            points[3],
            points[1],
            [
              for (final alpha in [0.0, 0.0, 0.22, 0.22, 0.0])
                Color.fromRGBO(255, 255, 255, isEvening ? alpha * 0.3 : alpha),
            ],
            const [0, 0.42, 0.44, 0.6, 0.62],
          ),
      )
      ..restore();
  }

  static const _carpets = {
    'carpet_navy': 0xFF5C6577,
    'carpet_sand': 0xFFC4AD90,
    'carpet_grey': 0xFFBAAC97,
  };

  void ground(Canvas canvas, List<Spot> outline, String? finish, {double y = 0}) {
    final carpet = _carpets[finish];
    final paint = carpet != null
        ? (Paint()..color = Color(carpet))
        : (Paint()
            ..shader = _surface(switch (finish) {
              'walnut' => 'floor_walnut',
              'stone' => 'floor_stone',
              _ => 'floor_oak',
            }, _Plane.flat));
    _face(canvas, [for (final p in outline) at(p.x, y, p.z)], paint);
  }

  /// The floor as a cut model shows it: the slab, a line of brass, the edge of stone.
  void edge(Canvas canvas) {
    final isSeenFromBelow = look.fromTheStreet; // there it is the stone between two storeys
    final layers = [
      (0.16, -0.42, -0.34, isSeenFromBelow ? 0xFF7D6F62 : 0xFF2B2724),
      (0.3, -0.34, -0.095, isSeenFromBelow ? 0xFFD9CDBE : 0xFF6F6258),
      (0.29, -0.095, -0.07, Tones.brass),
      (0.3, -0.07, -0.008, 0xFFCBBBA8),
    ];
    for (final (out, y1, y2, tone) in layers) {
      final line = grown(floor.outline, out);
      for (var n = 0; n < line.length; n++) {
        final (p, q) = (line[n], line[(n + 1) % line.length]);
        final long = p.to(q);
        final (nx, nz) = ((q.z - p.z) / long, -(q.x - p.x) / long);
        if (nx * look.eyeX + nz * look.eyeZ < 0) continue;
        _face(canvas, [
          at(p.x, y1, p.z),
          at(q.x, y1, q.z),
          at(q.x, y2, q.z),
          at(p.x, y2, p.z),
        ], Paint()..color = _shaded(tone, _lit(nx, 0, nz)));
      }
      _face(canvas, [for (final p in line) at(p.x, y2, p.z)], Paint()..color = _shaded(tone, 1));
    }
  }
}

/// The way from a picture to a plane of the house: where a step along it and a step across it lead.
Float64List planeOf(Offset along, Offset across, [Offset from = Offset.zero]) => Float64List(16)
  ..[0] = along.dx
  ..[1] = along.dy
  ..[4] = across.dx
  ..[5] = across.dy
  ..[10] = 1
  ..[12] = from.dx
  ..[13] = from.dy
  ..[15] = 1;
