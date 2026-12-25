/// The light of a floor, reckoned once as a small picture seen from above and laid over what is drawn: the warm
/// light of its lamps, how open it lies (less along the walls) and the daylight below its windows. The lamps,
/// how far they reach and how they fall off are those of the web (`stage/lamps.js`). The lamp of a desk burns
/// only while somebody works there, the light over a table only while a meeting is held.
library;

import 'dart:math' as math;
import 'dart:typed_data';

import 'plan.dart';
import 'walls.dart';

enum _When { always, work, meeting }

typedef _Light = (double x, double y, double z, double strong, double far, double halo);

const _lamps = <String, (_When, List<_Light>)>{
  'desk': (_When.work, [(0, 1.05, -0.15, 0.75, 1.7, 0)]),
  'executive_desk': (_When.work, [(-0.78, 1.18, 0.1, 1.15, 2.4, 0.42)]),
  'reception_desk': (
    _When.always,
    [(0, 0.95, 0.75, 0.6, 1.9, 0), (0.9, 1.35, 0.15, 0.7, 1.8, 0.34)],
  ),
  'table_round_6': (_When.meeting, [(0, 2.1, 0, 2.3, 4.2, 0)]),
  'table_oval_10': (_When.meeting, [(-1, 2.1, 0, 1.7, 4.2, 0), (1, 2.1, 0, 1.7, 4.2, 0)]),
  'table_oval_14': (
    _When.meeting,
    [(-1.7, 2.1, 0, 1.5, 4.2, 0), (0, 2.1, 0, 1.5, 4.2, 0), (1.7, 2.1, 0, 1.5, 4.2, 0)],
  ),
  'table_8': (_When.meeting, [(0, 2.1, 0, 1.9, 3.8, 0)]),
  'table_12': (_When.meeting, [(-1.3, 2.1, 0, 1.6, 4, 0), (1.3, 2.1, 0, 1.6, 4, 0)]),
  'table_round_4': (_When.always, [(0, 2, 0, 0.6, 2.2, 0)]),
  'model_table': (_When.always, [(0, 1.9, 0, 0.8, 2, 0)]),
  'floor_lamp': (_When.always, [(0, 1.42, 0, 1.3, 3.1, 0.62)]),
  'side_table': (_When.always, [(0, 0.92, 0, 0.95, 2.4, 0.46)]),
  'credenza': (_When.always, [(0.62, 1.16, 0, 0.8, 2.2, 0.44)]),
  'ledger_shelf': (_When.always, [(0.66, 1.5, 0, 0.8, 2.2, 0.42)]),
  'wall_lamp': (_When.always, [(0, 1.74, 0.1, 0.95, 2.7, 0.5)]),
  'picture': (_When.always, [(0, 1.75, 0.3, 0.45, 1.7, 0)]),
  'green_wall': (_When.always, [(0, 1.9, 0.45, 0.55, 2, 0)]),
  'relief': (_When.always, [(0, 1.8, 0.3, 0.45, 1.7, 0)]),
  'swatches': (_When.always, [(0, 1.8, 0.35, 0.5, 1.8, 0)]),
  'plan_board': (_When.always, [(0, 1.8, 0.35, 0.5, 1.8, 0)]),
  'wall_screen': (_When.meeting, [(0, 1.4, 0.3, 0.5, 2, 0)]),
  'bookshelf': (_When.always, [(0, 1.35, 0.35, 0.65, 1.9, 0)]),
  'law_shelf': (_When.always, [(0, 1.35, 0.35, 0.65, 1.9, 0)]),
  'binder_shelf': (_When.always, [(0, 1.35, 0.35, 0.5, 1.8, 0)]),
  'product_shelf': (_When.always, [(0, 1.35, 0.35, 0.7, 1.9, 0)]),
  'coffee_bar': (_When.always, [(0, 1.5, 0.35, 0.8, 2.2, 0)]),
  'lift': (_When.always, [(0, 2.1, 1.3, 0.8, 2.4, 0)]),
  'entrance': (_When.always, [(-1.35, 1.75, 0.1, 0.9, 3, 0), (1.35, 1.75, 0.1, 0.9, 3, 0)]),
};

class Lamp {
  const Lamp(
    this.x,
    this.y,
    this.z,
    this.strong,
    this.far, {
    this.halo = 0,
    this.isTight = false,
    this.piece,
  });
  final double x;
  final double y;
  final double z;
  final double strong;
  final double far;

  /// The radius of the soft light around it. Nought where none is seen.
  final double halo;
  final bool isTight;
  final PiecePlan? piece;
}

/// The lamps of a floor that burn now. `works`: the places somebody works at; `meets`: the rooms a meeting is
/// held in.
List<Lamp> lampsOf(FloorPlan floor, {Set<String> works = const {}, Set<String> meets = const {}}) {
  final rooms = {for (final room in floor.rooms) room.id: room};
  final out = <Lamp>[];
  for (final piece in floor.pieces) {
    final lamp = _lamps[piece.kind];
    if (lamp == null) continue;
    final (said, lights) = lamp;
    // in a room of glass even these wait for a meeting
    final when =
        rooms[piece.room]?.kind == 'meeting' &&
            (piece.kind == 'wall_lamp' || piece.kind == 'picture')
        ? _When.meeting
        : said;
    final burns = switch (when) {
      _When.always => true,
      _When.work => works.contains('${piece.id}:1'),
      _When.meeting => meets.contains(piece.room),
    };
    if (!burns) continue;
    for (final (x, y, z, strong, far, halo) in lights) {
      final at = turned(x, z, piece.turn);
      out.add(Lamp(piece.x + at.x, y, piece.z + at.z, strong, far, halo: halo, piece: piece));
    }
  }
  // a quiet light from above in the middle of a room, so that no corner is lost in the evening
  for (final room in floor.rooms) {
    if (room.kind != 'meeting') {
      out.add(Lamp(room.x + room.w / 2, 2.6, room.z + room.d * 0.6, 0.5, 3));
    }
  }
  // the ways between the rooms: small lights, far enough apart that it is darker between them
  bool isFree(double x, double z) =>
      within(floor.outline, x, z, 0.4) &&
      !floor.rooms.any((room) => within(room.outline, x, z, -0.3)) &&
      !floor.blocks.any((b) => x > b.x1 && x < b.x2 && z > b.z1 && z < b.z2);
  const step = 3.1;
  for (var z = floor.depth - 0.9; z > 0; z -= step) {
    for (var x = 0.7 + ((floor.width - 1.4) % step) / 2; x < floor.width; x += step) {
      if (isFree(x, z)) out.add(Lamp(x, 2.5, z, 2.1, 2.3, isTight: true));
    }
  }
  return out;
}

/// The tones of a light: what lies in the shade, how soon each colour is whole below a lamp (a weak light is a
/// deep orange, a strong one nearly white), and what a window adds.
class Mood {
  const Mood(this.shade, this.lamp, this.day);
  final (double, double, double) shade;
  final (double, double, double) lamp;
  final (double, double, double) day;

  static const byDay = Mood((0.66, 0.60, 0.555), (2.6, 2.1, 1.6), (0.24, 0.27, 0.31));
  static const evening = Mood((0.25, 0.20, 0.225), (3.4, 2.05, 1.2), (0.02, 0.04, 0.09));
}

/// The light of a floor as a picture seen from above, four bytes a point.
class LightMap {
  const LightMap(this.wide, this.high, this.bytes);

  /// Points for a metre, and metres around the floor.
  static const double points = 6;
  static const double rim = 3;

  final int wide;
  final int high;
  final Uint8List bytes;
}

bool _crosses(double ax, double az, double bx, double bz, WallPlan w) {
  double side(double px, double pz, double qx, double qz, double rx, double rz) =>
      (qx - px) * (rz - pz) - (qz - pz) * (rx - px);
  return side(w.x1, w.z1, w.x2, w.z2, ax, az) * side(w.x1, w.z1, w.x2, w.z2, bx, bz) < 0 &&
      side(ax, az, bx, bz, w.x1, w.z1) * side(ax, az, bx, bz, w.x2, w.z2) < 0;
}

/// `eyeX`, `eyeZ`: the way to the one who looks. What stands at the edge of the house is seen before what lies
/// outside of it, and has the light of its foot.
LightMap lightOf(
  FloorPlan floor,
  List<Daylight> windows,
  List<Lamp> lamps,
  Mood mood, {
  double eyeX = 0,
  double eyeZ = 0,
}) {
  const points = LightMap.points;
  const rim = LightMap.rim;
  final wide = ((floor.width + 2 * rim) * points).ceil();
  final high = ((floor.depth + 2 * rim) * points).ceil();
  final warm = Float32List(wide * high);
  final open = Float32List(wide * high)..fillRange(0, wide * high, 1);
  final day = Float32List(wide * high);

  /// Every point of the picture within a box.
  void each(
    double x1,
    double z1,
    double x2,
    double z2,
    void Function(int n, double x, double z) take,
  ) {
    final i1 = math.max(0, ((x1 + rim) * points).floor());
    final i2 = math.min(wide, ((x2 + rim) * points).ceil());
    final j1 = math.max(0, ((z1 + rim) * points).floor());
    final j2 = math.min(high, ((z2 + rim) * points).ceil());
    for (var j = j1; j < j2; j++) {
      for (var i = i1; i < i2; i++) {
        take(j * wide + i, (i + 0.5) / points - rim, (j + 0.5) / points - rim);
      }
    }
  }

  final all = [...floor.walls, ...floor.slants];
  for (final lamp in lamps) {
    final beside = [
      for (final wall in floor.walls)
        if (wall.kind != WallKind.glass &&
            lamp.y < wall.kind.high + 0.2 &&
            wall.block.isNear(lamp.x, lamp.z, lamp.far))
          wall,
    ];
    each(lamp.x - lamp.far, lamp.z - lamp.far, lamp.x + lamp.far, lamp.z + lamp.far, (n, x, z) {
      final (dx, dz) = (x - lamp.x, z - lamp.z);
      final square = dx * dx + dz * dz;
      if (square >= lamp.far * lamp.far) return;
      if (beside.any((wall) => _crosses(lamp.x, lamp.z, x, z, wall))) return;
      final flat = math.sqrt(square) / lamp.far;
      final end = lamp.isTight ? 1 - math.pow(flat, 1.6) : 1 - flat * flat * flat * flat;
      final up = lamp.y - 0.4;
      warm[n] += lamp.strong * end * end / math.pow(0.75 + 0.55 * (square + up * up), 1.35);
    });
  }
  for (final wall in all) {
    final (far, deep) = switch (wall.kind) {
      WallKind.solid => (0.95, 0.3),
      WallKind.half => (0.5, 0.3),
      _ => (0.22, 0.14),
    };
    final (dx, dz) = (wall.x2 - wall.x1, wall.z2 - wall.z1);
    final long = math.max(dx * dx + dz * dz, 1e-6);
    each(
      math.min(wall.x1, wall.x2) - far,
      math.min(wall.z1, wall.z2) - far,
      math.max(wall.x1, wall.x2) + far,
      math.max(wall.z1, wall.z2) + far,
      (n, x, z) {
        final t = (((x - wall.x1) * dx + (z - wall.z1) * dz) / long).clamp(0.0, 1.0);
        final (ox, oz) = (x - wall.x1 - dx * t, z - wall.z1 - dz * t);
        final away = math.sqrt(ox * ox + oz * oz) / far;
        if (away < 1) open[n] *= 1 - deep * math.pow(1 - away, 1.6);
      },
    );
  }
  for (final w in windows) {
    final (dx, dz) = (w.x2 - w.x1, w.z2 - w.z1);
    final long = math.sqrt(dx * dx + dz * dz);
    each(
      math.min(w.x1, w.x2) - 3.2,
      math.min(w.z1, w.z2) - 3.2,
      math.max(w.x1, w.x2) + 3.2,
      math.max(w.z1, w.z2) + 3.2,
      (n, x, z) {
        final into = (x - w.x1) * w.nx + (z - w.z1) * w.nz;
        if (into < 0 || into > 3.2) return;
        final along = ((x - w.x1) * dx + (z - w.z1) * dz) / long;
        final aside = math.max(0.0, math.max(-along, along - long)) / (0.25 + into * 0.4);
        if (aside < 1) day[n] += (1 - aside) * math.pow(1 - into / 3.2, 1.5);
      },
    );
  }
  final bytes = Uint8List(wide * high * 4);
  int part(double shade, double lamp, double light, int n) {
    final dark = shade * (0.35 + 0.65 * open[n]) + light * math.min(1, day[n]);
    return ((dark + (1 - dark) * (1 - math.exp(-lamp * warm[n]))).clamp(0.0, 1.0) * 255).round();
  }

  for (var n = 0; n < wide * high; n++) {
    bytes[n * 4] = part(mood.shade.$1, mood.lamp.$1, mood.day.$1, n);
    bytes[n * 4 + 1] = part(mood.shade.$2, mood.lamp.$2, mood.day.$2, n);
    bytes[n * 4 + 2] = part(mood.shade.$3, mood.lamp.$3, mood.day.$3, n);
    bytes[n * 4 + 3] = 255;
  }
  return LightMap(wide, high, bytes);
}
