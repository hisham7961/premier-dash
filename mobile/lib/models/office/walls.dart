/// What the walls of a floor are made of, as plain boxes: plaster, panels of walnut and slabs of stone under a
/// cap of light stone, tall windows, glass between slim dark posts, piers, the lift and the edge of the floor.
///
/// The measures and the palette are those of the web's model (`resources/js/office/stage/walls.js`,
/// `rooms.js`). The house is cut open towards the one who looks: a wall that hides something sinks, an outer
/// one to the sill, one between two rooms to the height of a shelf, glass to a parapet.
library;

import 'dart:math' as math;

import 'plan.dart';

const double high = 2.6;
const double _low = 0.86; // an outer wall
const double _shelf = 2.06; // a wall between two rooms: what hangs on it stays whole
const double _parapet = 1.04; // glass
const double _cap = 0.075;
const double _sill = 0.34;
const double _head = 2.3;
const double _lintel = 2.12;

enum Stuff { paint, wood, stone, metal, glass }

/// The colours of what is built, as the web has them (`PAINT`).
abstract final class Tones {
  static const plaster = 0xFFC5BAB1;
  static const cap = 0xFFEBE5DF;
  static const post = 0xFF3A3532;
  static const rail = 0xFFE6DDD2;
  static const pane = 0xFFDBE6E8;
  static const stone = 0xFFCCC8C8;
  static const facade = 0xFFD6D0CC;
  static const lining = 0xFF3A2B22;
  static const brass = 0xFFB28A50;
  static const steel = 0xFFB79A72;
  static const wood = 0xFF8A5A3C;
}

/// The wall of a room that carries its colour, by the tint of the room.
const _accents = {
  'navy': 0xFF2B3547,
  'teal': 0xFF465B59,
  'sand': 0xFFB9A48E,
  'stone': 0xFFA89989,
  'walnut': 0xFF8A6C55,
  'green': 0xFF6D7860,
};

/// From where one looks: `turn` around the house, `tilt` above the floor, without perspective.
class Look {
  Look(double turn, double tilt, {this.fromTheStreet = false})
    : _ct = math.cos(turn * math.pi / 180),
      _st = math.sin(turn * math.pi / 180),
      _cp = math.cos(tilt * math.pi / 180),
      _sp = math.sin(tilt * math.pi / 180);

  final double _ct;
  final double _st;
  final double _cp;
  final double _sp;

  /// The house is seen from outside: its glass stands, and does not give way to the rail of a floor.
  final bool fromTheStreet;

  /// On the picture, in metres: to the right, and downwards.
  double right(double x, double z) => x * _ct - z * _st;
  double down(double x, double y, double z) => _sp * _st * x - _cp * y + _sp * _ct * z;

  /// How near something is to the one who looks.
  double near(double x, double y, double z) => _cp * _st * x + _sp * y + _cp * _ct * z;

  /// The way to the one who looks, flat on the floor.
  double get eyeX => _st;
  double get eyeZ => _ct;

  double get downOfUp => -_cp;

  /// Where on the floor a point of the picture lies, `y` metres above it.
  Spot under(double right, double down, [double y = 0]) {
    final v = (down + _cp * y) / _sp;
    return Spot(right * _ct + v * _st, v * _ct - right * _st);
  }
}

/// How a wall sinks: the way it looks, whether there is floor on both sides, and how low it goes.
class Sinks {
  const Sinks(this.nx, this.nz, {required this.isBetween, required this.low});

  /// It stays as it is.
  static const never = Sinks(0, 0, isBetween: true, low: high);
  final double nx; // out of the house, where there is floor on one side only
  final double nz;
  final bool isBetween;
  final double low;

  /// The height it is drawn at, at one place of the floor.
  double at(Look look, FloorPlan floor, double x, double z) {
    if (nx == 0 && nz == 0) return double.infinity;
    final across = nx * look.eyeX + nz * look.eyeZ;
    var part = _smooth(0.3, 0.78, isBetween ? across.abs() : math.max(across, 0));
    if (!isBetween) {
      if (look.fromTheStreet && across > 0.1) return high;
      final reach = look.eyeX.abs() * floor.width / 2 + look.eyeZ.abs() * floor.depth / 2;
      final slope = ((x - floor.width / 2) * look.eyeX + (z - floor.depth / 2) * look.eyeZ) / reach;
      part = math.max(part, _smooth(0.02, 0.82, slope));
    }
    return high + (low - high) * part;
  }
}

double _smooth(double a, double b, double n) {
  final t = ((n - a) / (b - a)).clamp(0.0, 1.0);
  return t * t * (3 - 2 * t);
}

class Box {
  const Box(
    this.x1,
    this.y1,
    this.z1,
    this.x2,
    this.y2,
    this.z2, {
    required this.stuff,
    required this.tone,
    this.minus,
    this.plus,
    this.shade = 1,
    this.low = 1,
    this.rides,
    this.turn = 0,
    this.at = const Spot(0, 0),
    this.isFramed = false,
    this.isBand = false,
  });
  final double x1;
  final double y1;
  final double z1;
  final double x2;
  final double y2;
  final double z2;
  final Stuff stuff;
  final int tone;

  /// Its sides across the wall where they have another tone: towards the smaller, towards the greater.
  final int? minus;
  final int? plus;

  /// How bright it is, and how bright at its foot. Of glass: how much it veils.
  final double shade;
  final double low;

  /// It lies on a wall so high, and goes down with it.
  final double? rides;

  /// It is told in a measure of its own, turned (radians) and moved there.
  final double turn;
  final Spot at;

  /// It lies around something: its upper side is not seen.
  final bool isBand;

  /// Glass of a window in a wall, and not of the glazing.
  final bool isFramed;

  Spot place(double x, double z) => turn == 0
      ? Spot(x + at.x, z + at.z)
      : Spot(
          at.x + x * math.cos(turn) + z * math.sin(turn),
          at.z + z * math.cos(turn) - x * math.sin(turn),
        );
}

/// Boxes that stand or fall together, with the floor they take: a wall, a pier, a door, the lift.
class Built {
  Built(
    this.boxes,
    this.sinks, {
    this.isOuter = false,
    this.rooms = const [],
    this.door,
    this.isLow = false,
  }) {
    for (final box in boxes) {
      for (final p in [
        box.place(box.x1, box.z1),
        box.place(box.x2, box.z1),
        box.place(box.x1, box.z2),
        box.place(box.x2, box.z2),
      ]) {
        x1 = math.min(x1, p.x);
        x2 = math.max(x2, p.x);
        z1 = math.min(z1, p.z);
        z2 = math.max(z2, p.z);
      }
    }
  }
  final List<Box> boxes;
  final Sinks sinks;
  final bool isOuter;
  final List<String> rooms;
  final DoorPlan? door;
  final bool isLow;
  double x1 = double.infinity;
  double z1 = double.infinity;
  double x2 = double.negativeInfinity;
  double z2 = double.negativeInfinity;
}

/// Where daylight comes in.
typedef Daylight = ({double x1, double z1, double x2, double z2, double nx, double nz});

/// Parts of a line that are not taken.
List<(double, double)> gaps(double from, double to, List<(double, double)> taken) {
  final free = <(double, double)>[];
  var at = from;
  final here = taken.where((one) => one.$2 > from && one.$1 < to).toList()
    ..sort((p, q) => p.$1.compareTo(q.$1));
  for (final (a, b) in here) {
    if (a > at) free.add((at, a));
    at = math.max(at, b);
  }
  if (at < to) free.add((at, to));
  return free;
}

/// One wall being built, told in its own measure: along it, upright, and across it from its middle.
class _Drawing {
  _Drawing(this.x1, this.z1, double x2, double z2)
    : isAlongX = z1 == z2 || x1 != x2,
      turn = z1 != z2 && x1 != x2 ? math.atan2(z1 - z2, x2 - x1) : 0,
      long = math.sqrt((x2 - x1) * (x2 - x1) + (z2 - z1) * (z2 - z1));

  final double x1;
  final double z1;
  final bool isAlongX;
  final double turn;
  final double long;
  final List<Box> boxes = [];

  /// It lies the other way round: what stands out stands out on its first side.
  bool isTurned = false;

  void put(
    double from,
    double to,
    double foot,
    double top,
    double near,
    double far, {
    Stuff stuff = Stuff.paint,
    int tone = Tones.plaster,
    int? minus,
    int? plus,
    double shade = 1,
    double low = 1,
    double? rides,
    bool isFramed = false,
  }) {
    final (n, f) = isTurned ? (-far, -near) : (near, far);
    boxes.add(
      isAlongX
          ? Box(
              from + (turn == 0 ? x1 : 0),
              foot,
              n + (turn == 0 ? z1 : 0),
              to + (turn == 0 ? x1 : 0),
              top,
              f + (turn == 0 ? z1 : 0),
              stuff: stuff,
              tone: tone,
              minus: minus,
              plus: plus,
              shade: shade,
              low: low,
              rides: rides,
              turn: turn,
              at: turn == 0 ? const Spot(0, 0) : Spot(x1, z1),
              isFramed: isFramed,
            )
          : Box(
              n + x1,
              foot,
              from + z1,
              f + x1,
              top,
              to + z1,
              stuff: stuff,
              tone: tone,
              minus: minus,
              plus: plus,
              shade: shade,
              low: low,
              rides: rides,
              isFramed: isFramed,
            ),
    );
  }

  void dark(
    double from,
    double to,
    double foot,
    double top,
    double near,
    double far, {
    int tone = Tones.post,
    double? rides,
  }) => put(from, to, foot, top, near, far, stuff: Stuff.metal, tone: tone, rides: rides);

  void cap(double from, double to, double near, double far) =>
      put(from, to, high, high + _cap, near, far, tone: Tones.cap, rides: high);

  /// Glass between slim dark posts, one at about every metre, with a rail at foot and head.
  void glass(double tall, {double stout = 1, double sill = 0}) {
    final n = math.max(1, (long / 1.05).round());
    final t = 0.017 * stout;
    if (sill > 0) {
      put(0, long, 0, sill, -0.13, 0.05, stuff: Stuff.stone, tone: Tones.facade, low: 0.8);
      put(0, long, sill, sill + 0.025, -0.15, 0.07, tone: Tones.cap);
    }
    dark(0, long, sill, sill + 0.04, -t, t);
    put(
      0,
      long,
      sill + 0.04,
      tall - 0.028,
      0,
      0,
      stuff: Stuff.glass,
      tone: Tones.pane,
      shade: 0.13,
    );
    for (var k = 0; k <= n; k++) {
      final x = ((long * k) / n).clamp(0.018, long - 0.018);
      dark(x - 0.0125, x + 0.0125, sill + 0.04, tall - 0.028, -t * 0.9, t * 0.9);
    }
    dark(0, long, tall - 0.028, tall, -t - 0.004, t + 0.004, tone: Tones.rail, rides: tall);
  }

  /// Panels of walnut before a wall, two rows with a rail between.
  void panels((double, double) Function(double, double) cover, List<(double, double)> holes) {
    void clear(
      double from,
      double to,
      double foot,
      double top,
      double near,
      double far,
      double shade,
    ) {
      final (n, f) = cover(near, far);
      for (final (a, b) in gaps(from, to, holes)) {
        if (b - a > 0.02) {
          put(a, b, foot, top, n, f, stuff: Stuff.wood, tone: Tones.wood, shade: shade);
        }
      }
      for (final (a, b) in holes) {
        for (final (y1, y2) in [(foot, math.min(top, _sill)), (math.max(foot, _head), top)]) {
          if (y2 - y1 > 0.01) {
            put(
              math.max(a, from),
              math.min(b, to),
              y1,
              y2,
              n,
              f,
              stuff: Stuff.wood,
              tone: Tones.wood,
              shade: shade,
            );
          }
        }
      }
    }

    clear(0, long, 0, high - 0.01, 0, 0.016, 0.8);
    clear(0, long, 0, 0.13, 0.016, 0.034, 1);
    clear(0, long, 0.93, 1, 0.016, 0.03, 1);
    clear(0, long, 1.98, high - 0.01, 0.016, 0.03, 1);
    final n = math.max(1, (long / 0.72).round());
    for (var k = 0; k <= n; k++) {
      final x = ((long * k) / n).clamp(0.035, math.max(0.035, long - 0.035)).toDouble();
      if (holes.any((hole) => x > hole.$1 - 0.03 && x < hole.$2 + 0.03)) continue;
      final (near, far) = cover(0.016, 0.03);
      put(x - 0.035, x + 0.035, 0.13, 1.99, near, far, stuff: Stuff.wood, tone: Tones.wood);
    }
  }

  /// Large slabs of stone, a fine shadow between them.
  void slabs((double, double) Function(double, double) cover, List<(double, double)> holes) {
    final n = math.max(1, (long / 1.15).round());
    final (near, far) = cover(0, 0.018);
    for (var k = 0; k < n; k++) {
      for (final (foot, top) in const [(0.1, 1.24), (1.25, high - 0.01)]) {
        for (final (a, b) in gaps((long * k) / n + 0.005, (long * (k + 1)) / n - 0.005, holes)) {
          if (b - a <= 0.02) continue;
          final shade = 0.94 + 0.06 * ((k * 7 + (foot > 1 ? 3 : 0)) % 3) / 2;
          put(a, b, foot, top, near, far, stuff: Stuff.stone, tone: Tones.stone, shade: shade);
        }
      }
    }
  }
}

typedef _Side = ({bool isInside, RoomPlan? room});

class WallsOfFloor {
  WallsOfFloor(this.floor) {
    for (final room in floor.rooms) {
      _accent[room.id] = _accentSide(room);
    }
    for (final wall in floor.walls) {
      _wall(wall);
    }
    for (final wall in floor.slants) {
      _wall(wall);
    }
    floor.doors.forEach(_door);
    _openEdges();
    _piers();
    for (final piece in floor.pieces) {
      if (piece.kind == 'lift') _lift(piece);
      if (piece.kind == 'entrance') _entrance(piece);
    }
  }

  final FloorPlan floor;
  final List<Built> built = [];
  final List<Daylight> daylight = [];

  /// Beside each window in the wall at the back hangs linen: where.
  final List<Spot> linen = [];
  final Map<String, String?> _accent = {};

  (_Side, _Side) _sides(WallPlan wall) {
    final (x, z) = ((wall.x1 + wall.x2) / 2, (wall.z1 + wall.z2) / 2);
    final (nx, nz) = switch (wall) {
      _ when wall.x1 == wall.x2 => (1.0, 0.0),
      _ when wall.z1 == wall.z2 => (0.0, 1.0),
      _ => () {
        final turn = math.atan2(wall.z1 - wall.z2, wall.x2 - wall.x1);
        return (math.sin(turn), math.cos(turn));
      }(),
    };
    _Side at(double d) {
      final (px, pz) = (x + nx * d, z + nz * d);
      final isInside = within(floor.outline, px, pz);
      return (isInside: isInside, room: isInside ? floor.roomAt(px, pz) : null);
    }

    return (at(-0.35), at(0.35));
  }

  /// The wall of a room that carries its colour: an outer one that is seen from the usual side, if there is one.
  String? _accentSide(RoomPlan room) {
    final lines = {
      'n': (true, room.z, room.z < 0.05),
      'w': (false, room.x, room.x < 0.05),
      'e': (false, room.x + room.w, room.x + room.w > floor.width - 0.05),
      's': (true, room.z + room.d, room.z + room.d > floor.depth - 0.05),
    };
    final solid = [
      for (final MapEntry(key: side, value: (along, at, _)) in lines.entries)
        if (floor.walls.any(
          (wall) =>
              wall.kind == WallKind.solid &&
              wall.isAlongX == along &&
              ((along ? wall.z1 : wall.x1) - at).abs() < 0.02 &&
              wall.rooms.contains(room.id),
        ))
          side,
    ];
    return solid.where((side) => lines[side]!.$3 && side != 's').firstOrNull ?? solid.firstOrNull;
  }

  /// How a side of a wall looks: the colour of its room, panels of wood or slabs of stone.
  ({int tone, Stuff? faced}) _face(WallPlan wall, _Side side, int sign) {
    final room = side.room;
    if (room == null) return (tone: side.isInside ? Tones.plaster : Tones.facade, faced: null);
    final mine = wall.isAlongX ? (sign > 0 ? 'n' : 's') : (sign > 0 ? 'w' : 'e');
    if (_accent[room.id] != mine) return (tone: Tones.plaster, faced: null);
    return switch (room.kind) {
      'executive' || 'board' || 'meeting' => (tone: Tones.lining, faced: Stuff.wood),
      'reception' => (tone: Tones.post, faced: Stuff.stone),
      _ => (
        tone: _accents[room.tint] ?? Tones.plaster,
        faced: switch (room.tint) {
          'walnut' => Stuff.wood,
          'stone' => Stuff.stone,
          _ => null,
        },
      ),
    };
  }

  /// Where windows go in an outer wall: not behind what is taller than a sill, not in a corner.
  List<(double, double)> _windows(WallPlan wall) {
    final along = wall.isAlongX;
    final (start, line) = along ? (wall.x1, wall.z1) : (wall.z1, wall.x1);
    final taken = <(double, double)>[];
    for (final piece in floor.pieces) {
      if (piece.is_.h <= _sill - 0.05) continue;
      if (const {'plant_tall', 'plant_low', 'curtain'}.contains(piece.kind)) continue;
      final square = (piece.turn / 90).round().isEven == along;
      final (half, deep) = square
          ? (piece.is_.w / 2, piece.is_.d / 2)
          : (piece.is_.d / 2, piece.is_.w / 2);
      if (((along ? piece.z : piece.x) - line).abs() - deep >= 0.9) continue;
      final at = (along ? piece.x : piece.z) - start;
      taken.add((at - half - 0.12, at + half + 0.12));
    }
    return [
      for (final (a, b) in gaps(0.3, wall.long - 0.3, taken))
        if (math.max(1, ((b - a) / 2.9).round()) case final n)
          if ((b - a) / n case final each when each >= 0.95)
            for (var k = 0; k < n; k++)
              if (math.min(2.4, each - (each > 1.7 ? 0.5 : 0.1)) case final wide)
                (a + each * (k + 0.5) - wide / 2, a + each * (k + 0.5) + wide / 2),
    ];
  }

  bool _touches(double x, double z, {required bool alongX}) => floor.walls.any(
    (o) =>
        o.isAlongX != alongX &&
        o.kind != WallKind.glass &&
        x >= o.x1 - 0.02 &&
        x <= o.x2 + 0.02 &&
        z >= o.z1 - 0.02 &&
        z <= o.z2 + 0.02,
  );

  Sinks _sinks(WallPlan wall, _Side minus, _Side plus, double low) {
    final between = minus.isInside == plus.isInside;
    final sign = minus.isInside ? 1.0 : -1.0;
    final normal = wall.normal;
    return Sinks(
      normal?.x ?? (wall.isAlongX ? 0 : sign),
      normal?.z ?? (wall.isAlongX ? sign : 0),
      isBetween: between,
      low: low,
    );
  }

  void _wall(WallPlan wall) {
    final (minus, plus) = _sides(wall);
    final outer = minus.isInside != plus.isInside;
    final low = switch (wall.kind) {
      WallKind.solid => outer ? _low : _shelf,
      WallKind.glass => _parapet,
      _ => wall.kind.high,
    };
    final sinks = _sinks(wall, minus, plus, low);
    final it = _Drawing(wall.x1, wall.z1, wall.x2, wall.z2);
    final long = it.long;
    final t = wall.kind.thick / 2;
    void done() => built.add(Built(it.boxes, sinks, isOuter: outer, rooms: wall.rooms));
    if (wall.kind == WallKind.glass) {
      it.isTurned = outer && !plus.isInside;
      it.glass(outer ? high : wall.kind.high, stout: outer ? 1.2 : 1, sill: outer ? 0.16 : 0);
      if (outer) _light(wall.x1, wall.z1, wall.x2, wall.z2, sinks);
      return done();
    }
    final isSlant = wall.normal != null;
    final from = !isSlant && _touches(wall.x1, wall.z1, alongX: wall.isAlongX) ? -t : 0.0;
    final to = long + (!isSlant && _touches(wall.x2, wall.z2, alongX: wall.isAlongX) ? t : 0);
    if (wall.kind == WallKind.half) {
      it
        ..put(from, to, 0, wall.kind.high - 0.03, -t, t, low: 0.75)
        ..put(
          from - 0.01,
          to + 0.01,
          wall.kind.high - 0.03,
          wall.kind.high + 0.03,
          -t - 0.02,
          t + 0.02,
          tone: Tones.cap,
        );
      return done();
    }
    const plain = (tone: Tones.plaster, faced: null);
    final first = isSlant ? plain : _face(wall, minus, -1);
    final second = isSlant ? plain : _face(wall, plus, 1);
    // an outer wall is as thick as a wall of a house is, and grows outwards
    final (near, far) = !outer
        ? (-t, t)
        : plus.isInside
        ? (-0.24, t)
        : (-t, 0.24);
    void core(double a, double b, double foot, double top) =>
        it.put(a, b, foot, top, near, far, minus: first.tone, plus: second.tone, low: 0.72);
    final holes = outer && !isSlant ? _windows(wall) : const <(double, double)>[];
    for (final (a, b) in gaps(from, to, holes)) {
      core(a, b, 0, high);
    }
    final inward = plus.isInside ? 1 : -1;
    for (final (a, b) in holes) {
      core(a, b, 0, _sill);
      core(a, b, _head, high);
      it.put(
        a,
        b,
        _sill,
        _head,
        0,
        0,
        stuff: Stuff.glass,
        tone: Tones.pane,
        shade: 0.16,
        isFramed: true,
      );
      final count = math.max(1, ((b - a) / 0.85).round());
      for (var k = 0; k <= count; k++) {
        final x = a + ((b - a) * k) / count;
        it.dark(math.max(a, x - 0.02), math.min(b, x + 0.02), _sill, _head, -0.035, 0.035);
      }
      it
        ..dark(a, b, _sill, _sill + 0.045, -0.04, 0.04)
        ..dark(a, b, _head - 0.045, _head, -0.04, 0.04)
        ..put(
          a - 0.03,
          b + 0.03,
          _sill - 0.03,
          _sill,
          inward > 0 ? t : -t - 0.09,
          inward > 0 ? t + 0.09 : -t,
          tone: Tones.cap,
        );
      if (wall.isAlongX) {
        _light(wall.x1 + a, wall.z1, wall.x1 + b, wall.z1, sinks);
        if (wall.z1 <= 0.1) _hangLinen(wall.x1 + a, wall.x1 + b, wall.z1);
      } else {
        _light(wall.x1, wall.z1 + a, wall.x1, wall.z1 + b, sinks);
      }
    }
    for (final (side, look, sign) in [(minus, first, -1), (plus, second, 1)]) {
      if (!side.isInside) continue;
      (double, double) cover(double a, double b) => sign > 0 ? (t + a, t + b) : (-t - b, -t - a);
      if (look.faced == Stuff.wood) it.panels(cover, holes);
      if (look.faced == Stuff.stone) it.slabs(cover, holes);
      if (look.faced != Stuff.wood) {
        final (n, f) = cover(0, 0.022);
        it.put(0, long, 0, 0.1, n, f, stuff: Stuff.wood, tone: Tones.wood, low: 0.8);
      }
    }
    it.cap(from, to, near - 0.035, far + 0.035);
    done();
  }

  void _hangLinen(double from, double to, double at) {
    bool taken(double x) => floor.pieces.any(
      (p) => p.z < 0.7 && (p.x - x).abs() < p.is_.w / 2 + 0.2 && p.is_.h > 1 && !p.is_.hasCrown,
    );
    for (final x in [from - 0.14, to + 0.14]) {
      if (!taken(x)) linen.add(Spot(x, at + 0.17));
    }
  }

  void _light(double x1, double z1, double x2, double z2, Sinks out) =>
      daylight.add((x1: x1, z1: z1, x2: x2, z2: z2, nx: -out.nx, nz: -out.nz));

  void _door(DoorPlan door) {
    final half = door.width / 2;
    final wall = WallPlan(
      id: door.id,
      kind: WallKind.solid,
      x1: door.isAlongX ? door.x - half : door.x,
      x2: door.isAlongX ? door.x + half : door.x,
      z1: door.isAlongX ? door.z : door.z - half,
      z2: door.isAlongX ? door.z : door.z + half,
      rooms: door.rooms,
    );
    final beside = floor.walls.where((w) {
      if (w.isAlongX != door.isAlongX) return false;
      if (((door.isAlongX ? w.z1 - door.z : w.x1 - door.x)).abs() >= 0.02) return false;
      final middle = door.isAlongX ? door.x : door.z;
      return [
        w.isAlongX ? w.x1 : w.z1,
        w.isAlongX ? w.x2 : w.z2,
      ].any((end) => ((end - middle).abs() - half).abs() < 0.03);
    });
    final kind = beside.any((w) => w.kind == WallKind.solid)
        ? WallKind.solid
        : beside.any((w) => w.kind == WallKind.glass)
        ? WallKind.glass
        : WallKind.open;
    if (kind == WallKind.open) return;
    final (minus, plus) = _sides(wall);
    final outer = minus.isInside != plus.isInside;
    final it = _Drawing(wall.x1, wall.z1, wall.x2, wall.z2);
    final w = door.width;
    if (kind == WallKind.solid) {
      if (door.hasLeaf) {
        it.put(
          0.05,
          w - 0.05,
          0.008,
          _lintel - 0.05,
          -0.02,
          0.02,
          stuff: Stuff.wood,
          tone: Tones.wood,
          shade: 0.92,
        );
        it.dark(w * 0.8, w * 0.92, 0.98, 0.998, -0.055, 0.055, tone: Tones.brass);
      }
      for (final x in [0.0, w - 0.05]) {
        it.put(x, x + 0.05, 0, _lintel, -0.08, 0.08, stuff: Stuff.wood, tone: Tones.wood);
      }
      it
        ..put(
          0.05,
          w - 0.05,
          _lintel - 0.05,
          _lintel,
          -0.08,
          0.08,
          stuff: Stuff.wood,
          tone: Tones.wood,
        )
        ..put(0, w, _lintel, high, -0.06, 0.06)
        ..cap(0, w, -0.095, 0.095);
    } else {
      if (door.hasLeaf) {
        it
          ..put(
            0.03,
            w - 0.03,
            0.01,
            _lintel,
            0,
            0,
            stuff: Stuff.glass,
            tone: Tones.pane,
            shade: 0.2,
          )
          ..dark(0.03, w - 0.03, 0.005, 0.06, -0.016, 0.016)
          ..dark(w * 0.9, w * 0.915, 0.7, 1.5, -0.045, 0.045, tone: Tones.brass);
      }
      for (final x in [0.0, w - 0.036]) {
        it.dark(x, x + 0.036, 0, WallKind.glass.high, -0.03, 0.03, tone: Tones.brass);
      }
      it.dark(0, w, _lintel, WallKind.glass.high, -0.03, 0.03);
    }
    final low = kind == WallKind.glass
        ? _parapet
        : outer
        ? _low
        : _shelf;
    built.add(
      Built(
        it.boxes,
        _sinks(wall, minus, plus, low),
        isOuter: outer,
        rooms: door.rooms,
        door: door,
      ),
    );
  }

  /// The edge of the floor where no wall stands and nobody comes in: glazed.
  void _openEdges() {
    void glaze(
      double x1,
      double z1,
      double x2,
      double z2,
      double nx,
      double nz, {
      required bool isTurned,
    }) {
      final it = _Drawing(x1, z1, x2, z2)..isTurned = isTurned;
      it.glass(high, stout: 1.2, sill: 0.16);
      final sinks = Sinks(nx, nz, isBetween: false, low: _parapet);
      _light(x1, z1, x2, z2, sinks);
      built.add(Built(it.boxes, sinks, isOuter: true));
    }

    final cut = floor.cut;
    for (final (along, at, long, out) in [
      (true, 0.0, floor.width, -1.0),
      (true, floor.depth, floor.width, 1.0),
      (false, 0.0, floor.depth, -1.0),
      (false, floor.width, floor.depth, 1.0),
    ]) {
      final taken = [
        for (final w in floor.walls)
          if (w.isAlongX == along && ((along ? w.z1 : w.x1) - at).abs() < 0.05)
            along ? (w.x1, w.x2) : (w.z1, w.z2),
        for (final p in floor.pieces)
          if (((along ? p.z : p.x) - at).abs() case final near)
            if ((along ? p.x : p.z) case final place) ...[
              if (p.kind == 'entrance' && near < 0.6)
                (place - p.is_.w / 2 - pierWide, place + p.is_.w / 2 + pierWide),
              if (p.kind == 'lift' && near < 1.2) (place - p.is_.w / 2, place + p.is_.w / 2),
            ],
      ];
      for (final (from, to) in gaps(cut, long - cut, taken)) {
        if (to - from < 0.3) continue;
        along
            ? glaze(from, at, to, at, 0, out, isTurned: out > 0)
            : glaze(at, from, at, to, out, 0, isTurned: out > 0);
      }
    }
    if (cut <= 0) return;
    for (var n = 0; n < floor.outline.length; n++) {
      final (p, q) = (floor.outline[n], floor.outline[(n + 1) % floor.outline.length]);
      if ((q.x - p.x).abs() < 0.1 || (q.z - p.z).abs() < 0.1) continue;
      final (mx, mz) = ((p.x + q.x) / 2, (p.z + q.z) / 2);
      if (floor.slants.any(
        (w) => w.isOuter && Spot((w.x1 + w.x2) / 2, (w.z1 + w.z2) / 2).to(Spot(mx, mz)) < 0.1,
      )) {
        continue;
      }
      final (a, b) = p.x < q.x ? (p, q) : (q, p);
      final (nx, nz) = (
        (mx - floor.width / 2).sign * math.sqrt1_2,
        (mz - floor.depth / 2).sign * math.sqrt1_2,
      );
      glaze(a.x, a.z, b.x, b.z, nx, nz, isTurned: nz > 0);
    }
  }

  /// Piers of light stone: where the outline turns, where a room ends at the glazing, and the two at the entrance.
  void _piers() {
    const half = 0.17;
    final spots = <(Spot, double, double)>[];
    void add(double x, double z, double nx, double nz) {
      final at = Spot(x, z);
      if (!spots.any((one) => one.$1.to(at) < 0.5)) spots.add((at, nx, nz));
    }

    final line = floor.outline;
    for (var n = 0; n < line.length; n++) {
      final (p, q) = (line[n], line[(n + 1) % line.length]);
      final long = p.to(q);
      final (ux, uz) = ((q.x - p.x) / long, (q.z - p.z) / long);
      if (ux.abs() > 0.1 && uz.abs() > 0.1) continue; // the piers stand on the long sides
      final (nx, nz) = (uz, -ux);
      for (final d in [half, long - half]) {
        add(p.x + ux * d, p.z + uz * d, nx, nz);
      }
      for (final room in floor.rooms) {
        for (final c in room.outline) {
          final along = (c.x - p.x) * ux + (c.z - p.z) * uz;
          final off = ((c.x - p.x) * nx + (c.z - p.z) * nz).abs();
          if (off < 0.05 && along > 0.6 && along < long - 0.6) {
            add(p.x + ux * along, p.z + uz * along, nx, nz);
          }
        }
      }
    }
    final doors = floor.pieces.where((piece) => piece.kind == 'entrance').toList();
    for (final (at, nx, nz) in spots) {
      if (doors.any((d) => Spot(d.x, d.z).to(at) < d.is_.w / 2 + pierWide)) continue;
      final (ox, oz) = (at.x + nx * 0.09, at.z + nz * 0.09);
      final (w, d) = nx.abs() > 0.5 ? (half + 0.02, half) : (half, half + 0.02);
      built.add(
        Built(
          [
            Box(
              ox - w,
              0,
              oz - d,
              ox + w,
              high,
              oz + d,
              stuff: Stuff.stone,
              tone: Tones.facade,
              low: 0.8,
            ),
            Box(
              ox - w - 0.03,
              high,
              oz - d - 0.03,
              ox + w + 0.03,
              high + _cap,
              oz + d + 0.03,
              stuff: Stuff.paint,
              tone: Tones.cap,
              rides: high,
            ),
          ],
          Sinks(nx, nz, isBetween: false, low: _parapet + 0.1),
          isOuter: true,
        ),
      );
    }
    for (final door in doors) {
      for (final p in piersOf(door)) {
        Box pier(double by, double y1, double y2, Stuff stuff, int tone, [double low = 1]) => Box(
          p.x1 - by,
          y1,
          p.z1 - by,
          p.x2 + by,
          y2,
          p.z2 + by,
          stuff: stuff,
          tone: tone,
          low: low,
          isBand: stuff == Stuff.metal,
        );
        built.add(
          Built([
            pier(0, 0, pierHigh, Stuff.stone, Tones.facade, 0.8),
            pier(0.012, 0, 0.1, Stuff.metal, Tones.post),
            pier(0.006, pierHigh - 0.16, pierHigh - 0.13, Stuff.metal, Tones.brass),
            pier(0.035, pierHigh, pierHigh + 0.09, Stuff.paint, Tones.cap),
          ], Sinks.never),
        );
      }
    }
  }

  void _entrance(PiecePlan piece) {
    final it = _across(piece, 0);
    final w = piece.is_.w;
    for (final from in [0.0, w / 2]) {
      it
        ..put(
          from + 0.02,
          from + w / 2 - 0.02,
          0.01,
          2.2,
          0,
          0,
          stuff: Stuff.glass,
          tone: Tones.pane,
          shade: 0.2,
        )
        ..dark(from + 0.02, from + w / 2 - 0.02, 0.005, 0.06, -0.016, 0.016, tone: Tones.brass)
        ..dark(from + 0.02, from + 0.045, 0.06, 2.15, -0.016, 0.016, tone: Tones.brass)
        ..dark(
          from + w / 2 - 0.045,
          from + w / 2 - 0.02,
          0.06,
          2.15,
          -0.016,
          0.016,
          tone: Tones.brass,
        );
    }
    final out = turned(0, -1, piece.turn);
    built.add(Built(it.boxes, Sinks(out.x, out.z, isBetween: false, low: 1.46), isOuter: true));
  }

  /// A line across a piece, `z` metres before its middle.
  _Drawing _across(PiecePlan piece, double z, {double? wide}) {
    final half = (wide ?? piece.is_.w) / 2;
    final (a, b) = (turned(-half, z, piece.turn), turned(half, z, piece.turn));
    double cm(double n) => (n * 1000).roundToDouble() / 1000;
    final p = Spot(cm(piece.x + a.x), cm(piece.z + a.z));
    final q = Spot(cm(piece.x + b.x), cm(piece.z + b.z));
    return p.x < q.x || p.z < q.z ? _Drawing(p.x, p.z, q.x, q.z) : _Drawing(q.x, q.z, p.x, p.z);
  }

  /// A lift in its shaft: its sides, its back lined with wood, two leaves of brushed metal, a lid of stone.
  void _lift(PiecePlan piece) {
    final (w, d) = (piece.is_.w / 2, piece.is_.d / 2);
    Box box(
      double x1,
      double x2,
      double y1,
      double y2,
      double z1,
      double z2,
      Stuff stuff,
      int tone, [
      double shade = 1,
    ]) {
      final (a, b) = (turned(x1, z1, piece.turn), turned(x2, z2, piece.turn));
      return Box(
        piece.x + math.min(a.x, b.x),
        y1,
        piece.z + math.min(a.z, b.z),
        piece.x + math.max(a.x, b.x),
        y2,
        piece.z + math.max(a.z, b.z),
        stuff: stuff,
        tone: tone,
        shade: shade,
        low: 0.85,
      );
    }

    Box stone(double x1, double x2, double y1, double y2, double z1, double z2) =>
        box(x1, x2, y1, y2, z1, z2, Stuff.stone, Tones.stone);
    built.add(
      Built([
        stone(-w, w, 0, high, -d, -d + 0.1),
        stone(-w, -w + 0.1, 0, high, -d + 0.1, d),
        stone(w - 0.1, w, 0, high, -d + 0.1, d),
        box(-0.54, 0.54, 0.01, 2.08, d - 0.075, d - 0.045, Stuff.metal, Tones.steel),
        box(-0.006, 0.006, 0.01, 2.08, d - 0.05, d - 0.04, Stuff.metal, Tones.post),
        stone(-w + 0.1, -0.56, 0, high, d - 0.12, d),
        stone(0.56, w - 0.1, 0, high, d - 0.12, d),
        stone(-0.56, 0.56, 2.12, high, d - 0.12, d),
        for (final (x1, x2, y1) in [(-0.56, -0.52, 0.0), (0.52, 0.56, 0.0), (-0.56, 0.56, 2.08)])
          box(x1, x2, y1, 2.12, d - 0.14, d + 0.02, Stuff.metal, Tones.brass),
        box(0.66, 0.7, 1, 1.16, d, d + 0.012, Stuff.metal, Tones.brass),
        box(-w - 0.04, w + 0.04, high, high + 0.075, -d - 0.04, d + 0.04, Stuff.paint, Tones.cap),
      ], Sinks.never),
    );
  }
}
