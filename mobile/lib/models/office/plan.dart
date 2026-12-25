/// A layout read once into what the office on the phone needs: the walls as they stand, the openings in them,
/// the furniture with its corners, and every place somebody can take.
///
/// It is the reading of the web (`resources/js/office/plan.js`) and of the server (`LayoutRules`), held to
/// them by the same cases (`tests/fixtures/office-layouts.json`). Metres; x to the right, z to the front; a turn
/// in degrees, 0 faces the front, 90 the right.
library;

import 'dart:math' as math;

import '../json.dart';

const double storey = 3.2; // from one floor to the next
const double body = 0.26; // the radius somebody needs to pass

enum WallKind {
  open(0, 0),
  half(0.1, 1.1),
  glass(0.06, 2.4),
  solid(0.12, 2.6);

  const WallKind(this.thick, this.high);
  final double thick;
  final double high;

  static WallKind named(Object? said) =>
      values.firstWhere((kind) => kind.name == said, orElse: () => WallKind.open);
}

class Spot {
  const Spot(this.x, this.z);
  final double x;
  final double z;

  double to(Spot other) => _long(other.x - x, other.z - z);
  Spot operator +(Spot other) => Spot(x + other.x, z + other.z);

  @override
  bool operator ==(Object other) => other is Spot && other.x == x && other.z == z;
  @override
  int get hashCode => Object.hash(x, z);
  @override
  String toString() => '($x, $z)';
}

double _long(double x, double z) => math.sqrt(x * x + z * z);
double _cm(double n) => (n * 100).roundToDouble() / 100;
double _rad(double degrees) => degrees * math.pi / 180;
double _number(Object? said, [double otherwise = 0]) => said is num ? said.toDouble() : otherwise;
double _least(double a, double b) => a < b ? a : b;
double _most(double a, double b) => a > b ? a : b;

/// A point of a piece, or a direction, turned with it.
Spot turned(double x, double z, double turn) {
  final c = math.cos(_rad(turn));
  final s = math.sin(_rad(turn));
  return Spot(x * c + z * s, z * c - x * s);
}

bool isSquare(double turn) => turn % 90 == 0;

/// A place at a piece of furniture, in the measure of the piece.
class SeatKind {
  SeatKind(Map<String, dynamic> row)
    : key = '${row['key']}',
      kind = '${row['kind']}',
      x = _number(row['x']),
      z = _number(row['z']),
      turn = _number(row['turn']);
  final String key;
  final String kind; // work, visit, meet, rest, stand, lift, entry
  final double x;
  final double z;
  final double turn;
}

class PieceKind {
  PieceKind(Map<String, dynamic> row)
    : w = _number(row['w']),
      d = _number(row['d']),
      h = _number(row['h']),
      isSolid = row['solid'] == true,
      isRound = row['round'] == true,
      isWay = row['way'] == true,
      hangs = row['wall'] == true,
      hasCrown = row['crown'] != null,
      seats = [for (final seat in listOf(row['seats'])) SeatKind(mapOf(seat))],
      order = [for (final key in listOf(row['order'])) '$key'];
  final double w;
  final double d;
  final double h;
  final bool isSolid;
  final bool isRound;
  final bool isWay;
  final bool hangs;
  final bool hasCrown;
  final List<SeatKind> seats;

  /// The keys of its places as a table is filled: the first is the head.
  final List<String> order;
}

/// Every kind there is, out of the file the server and the web read too (`resources/office/furniture.json`).
class Furniture {
  Furniture(Map<String, dynamic> rows)
    : kinds = {
        for (final MapEntry(:key, :value) in rows.entries)
          if (key != '_') key: PieceKind(mapOf(value)),
      };
  final Map<String, PieceKind> kinds;
  PieceKind? operator [](String kind) => kinds[kind];
}

/// Floor somebody or something takes.
class Block {
  const Block(this.x1, this.z1, this.x2, this.z2, this.of, {this.turn = 0});
  final double x1;
  final double z1;
  final double x2;
  final double z2;
  final String of;
  final double turn;

  bool isNear(double x, double z, double radius) =>
      x > x1 - radius && x < x2 + radius && z > z1 - radius && z < z2 + radius;
}

class WallPlan {
  const WallPlan({
    required this.id,
    required this.kind,
    required this.x1,
    required this.z1,
    required this.x2,
    required this.z2,
    required this.rooms,
    this.normal,
    this.isOuter = false,
  });
  final String id;
  final WallKind kind;
  final double x1;
  final double z1;
  final double x2;
  final double z2;
  final List<String> rooms;

  /// Where a wall across a cut corner looks, out of the room. Null for one along x or z.
  final Spot? normal;
  final bool isOuter;

  bool get isAlongX => z1 == z2;
  double get long => _long(x2 - x1, z2 - z1);
  Block get block => Block(
    _least(x1, x2) - kind.thick / 2,
    _least(z1, z2) - kind.thick / 2,
    _most(x1, x2) + kind.thick / 2,
    _most(z1, z2) + kind.thick / 2,
    id,
  );
}

class DoorPlan {
  const DoorPlan(
    this.id,
    this.x,
    this.z,
    this.width,
    this.rooms, {
    required this.isAlongX,
    required this.hasLeaf,
  });
  final String id;
  final double x;
  final double z;
  final double width;
  final List<String> rooms;
  final bool isAlongX;
  final bool hasLeaf;
}

class PiecePlan {
  const PiecePlan({
    required this.id,
    required this.kind,
    required this.is_,
    required this.x,
    required this.z,
    required this.turn,
    required this.floor,
    required this.room,
    this.tint,
  });
  final String id;
  final String kind;
  final PieceKind is_;
  final double x;
  final double z;
  final double turn;
  final String floor;
  final String? room;
  final String? tint;

  /// The room it takes on the floor, along the axes.
  Block get footprint {
    final c = math.cos(_rad(turn)).abs();
    final s = math.sin(_rad(turn)).abs();
    final w = is_.w * c + is_.d * s;
    final d = is_.w * s + is_.d * c;
    return Block(x - w / 2, z - d / 2, x + w / 2, z + d / 2, id, turn: turn);
  }

  /// The floor it takes: one box, and of a round table a few, so that one walks where its corners would be.
  List<Block> get blocks {
    final all = footprint;
    if (!is_.isRound || !isSquare(turn)) return [all];
    final (w, d) = (all.x2 - all.x1, all.z2 - all.z1);
    final (mx, mz) = ((all.x1 + all.x2) / 2, (all.z1 + all.z2) / 2);
    final power = w == d ? 2.0 : 2.6;
    return [
      for (var n = 0; n < 9; n++)
        () {
          final at = ((n - 4) / 4.5).abs();
          final half = (d / 2) * math.pow(1 - math.pow(at, power), 1 / power);
          return Block(
            mx + ((n - 4.5) / 9) * w,
            mz - half,
            mx + ((n - 3.5) / 9) * w,
            mz + half,
            id,
            turn: turn,
          );
        }(),
    ];
  }
}

class SeatPlan {
  const SeatPlan({
    required this.id,
    required this.kind,
    required this.piece,
    required this.room,
    required this.floor,
    required this.x,
    required this.z,
    required this.turn,
    required this.approach,
  });
  final String id;
  final String kind;
  final String piece;
  final String? room;
  final String floor;
  final double x;
  final double z;
  final double turn;

  /// The free spots beside it from which one sits down, the nearest first.
  final List<Spot> approach;
}

class RoomPlan {
  const RoomPlan({
    required this.row,
    required this.id,
    required this.kind,
    required this.x,
    required this.z,
    required this.w,
    required this.d,
    required this.cut,
    required this.floor,
    required this.outline,
  });

  /// As the layout has it, with its names.
  final Map<String, dynamic> row;
  final String id;
  final String kind;
  final double x;
  final double z;
  final double w;
  final double d;
  final double cut;
  final String floor;
  final List<Spot> outline;

  Spot get centre => Spot(x + w / 2, z + d / 2);
  String? get tint => row['tint'] as String?;
  String? get finish => row['finish'] as String?;

  /// What a wall of it is where nothing is said.
  WallKind wall(String side) => switch (mapOrNull(row['walls'])?[side]) {
    final String said => WallKind.named(said),
    _ => switch (kind) {
      'open' => WallKind.glass,
      'corridor' || 'reception' => WallKind.open,
      'lounge' => WallKind.half,
      _ => WallKind.solid,
    },
  };
}

class FloorPlan {
  FloorPlan._(this.row, this.id, this.index, this.width, this.depth, this.cut)
    : outline = outlineOf(0, 0, width, depth, cut);

  final Map<String, dynamic> row;
  final String id;
  final int index;
  final double width;
  final double depth;
  final double cut;
  final List<Spot> outline;
  final List<RoomPlan> rooms = [];
  List<WallPlan> walls = [];
  List<WallPlan> slants = [];
  List<DoorPlan> doors = [];
  final List<PiecePlan> pieces = [];
  final List<Block> blocks = [];
  final List<SeatPlan> seats = [];

  double get level => index * storey;

  /// Is this spot free to stand on: on the floor, away from walls and furniture?
  bool isFree(double x, double z, {double radius = body, String? except}) {
    if (x < radius || z < radius || x > width - radius || z > depth - radius) return false;
    if (blocks.any((block) => block.of != except && block.isNear(x, z, radius))) return false;
    return !walls.any((wall) => wall.block.isNear(x, z, radius));
  }

  RoomPlan? roomAt(double x, double z) {
    for (final room in rooms) {
      if (within(room.outline, x, z)) return room;
    }
    return null;
  }

  /// Where one comes from: the entrance and the lift.
  Iterable<SeatPlan> get ways => seats.where((seat) => seat.kind == 'lift' || seat.kind == 'entry');
}

class HousePlan {
  HousePlan._(this.row, this.floors)
    : rooms = {
        for (final floor in floors)
          for (final room in floor.rooms) room.id: room,
      },
      seats = {
        for (final floor in floors)
          for (final seat in floor.seats) seat.id: seat,
      },
      pieces = {
        for (final floor in floors)
          for (final piece in floor.pieces) piece.id: piece,
      };

  factory HousePlan(Map<String, dynamic> layout, Furniture furniture) => HousePlan._(layout, [
    for (final (index, floor) in listOf(layout['floors']).indexed)
      _read(mapOf(floor), index, furniture),
  ]);

  final Map<String, dynamic> row;
  final List<FloorPlan> floors;
  final Map<String, RoomPlan> rooms;
  final Map<String, SeatPlan> seats;
  final Map<String, PiecePlan> pieces;

  FloorPlan? floor(String? id) {
    for (final floor in floors) {
      if (floor.id == id) return floor;
    }
    return null;
  }

  /// The places where people meet in a room, in the order they are filled. Of several tables the one with most
  /// places comes first.
  List<SeatPlan> tableOf(String room) {
    final tables = [
      for (final floor in floors)
        for (final piece in floor.pieces)
          if (piece.room == room && piece.is_.order.isNotEmpty) piece,
    ];
    final most = [...tables.indexed]
      ..sort(
        (a, b) => b.$2.is_.order.length != a.$2.is_.order.length
            ? b.$2.is_.order.length - a.$2.is_.order.length
            : a.$1 - b.$1,
      );
    return [
      for (final (_, piece) in most)
        for (final key in piece.is_.order) ?seats['${piece.id}:$key'],
    ];
  }
}

/// What is left of an outline on one side of a line.
List<Spot> _clip(List<Spot> points, double Function(Spot) keep) {
  final out = <Spot>[];
  for (var n = 0; n < points.length; n++) {
    final (p, q) = (points[n], points[(n + 1) % points.length]);
    final (a, b) = (keep(p), keep(q));
    if (a >= 0) out.add(p);
    if (a * b < 0) {
      out.add(Spot(p.x + ((q.x - p.x) * a) / (a - b), p.z + ((q.z - p.z) * a) / (a - b)));
    }
  }
  return out;
}

const corners = [
  (-1, -1),
  (1, -1),
  (1, 1),
  (-1, 1),
]; // from the one nearest the origin, on along the back

/// A rectangle whose corners are cut at 45 degrees, going round from the back on the left.
List<Spot> outlineOf(double x, double z, double w, double d, double cut) {
  var points = [Spot(x, z), Spot(x + w, z), Spot(x + w, z + d), Spot(x, z + d)];
  if (cut <= 0) return points;
  for (final (sx, sz) in corners) {
    final (cx, cz) = (sx < 0 ? x : x + w, sz < 0 ? z : z + d);
    points = _clip(points, (p) => sx * (cx - p.x) + sz * (cz - p.z) - cut);
  }
  return points;
}

/// An outline moved outwards on all sides, or inwards below zero.
List<Spot> grown(List<Spot> outline, double by) {
  final out = <Spot>[];
  for (var n = 0; n < outline.length; n++) {
    final before = outline[(n - 1 + outline.length) % outline.length];
    final (p, after) = (outline[n], outline[(n + 1) % outline.length]);
    final (a, b) = (before.to(p), p.to(after));
    final (ax, az) = ((p.z - before.z) / a, -(p.x - before.x) / a);
    final (bx, bz) = ((after.z - p.z) / b, -(after.x - p.x) / b);
    final part = by / (1 + ax * bx + az * bz);
    out.add(Spot(p.x + (ax + bx) * part, p.z + (az + bz) * part));
  }
  return out;
}

/// Is a point within an outline, `rim` metres from its edge?
bool within(List<Spot> outline, double x, double z, [double rim = 0]) {
  for (var n = 0; n < outline.length; n++) {
    final (p, q) = (outline[n], outline[(n + 1) % outline.length]);
    final long = p.to(q);
    if (long < 1e-6) continue;
    if (((q.x - p.x) * (z - p.z) - (q.z - p.z) * (x - p.x)) / long < rim - 1e-6) return false;
  }
  return true;
}

/// The walls that run across a cut corner: of the outline of the floor, and of rooms whose own corners are cut.
List<WallPlan> _slantsOf(FloorPlan floor) {
  final out = <WallPlan>[];
  void add(
    RoomPlan r,
    (double, double, double, double, double) frame,
    int corner, {
    required bool outer,
  }) {
    final (fx, fz, fw, fd, cut) = frame;
    final (sx, sz) = corners[corner];
    final (cx, cz) = (sx < 0 ? fx : fx + fw, sz < 0 ? fz : fz + fd);
    final line = [Spot(cx - sx * cut, cz), Spot(cx, cz - sz * cut)];
    bool inside(Spot p) =>
        p.x >= r.x - 0.01 &&
        p.x <= r.x + r.w + 0.01 &&
        p.z >= r.z - 0.01 &&
        p.z <= r.z + r.d + 0.01;
    if (!line.every(inside)) return;
    final kind = r.wall(sx < 0 ? 'w' : 'e');
    if (kind == WallKind.open) return;
    final (a, b) = line[0].x < line[1].x ? (line[0], line[1]) : (line[1], line[0]);
    out.add(
      WallPlan(
        id: '${r.id}/c${corner + 1}',
        kind: kind,
        x1: _cm(a.x),
        z1: _cm(a.z),
        x2: _cm(b.x),
        z2: _cm(b.z),
        rooms: [r.id],
        normal: Spot(sx * math.sqrt1_2, sz * math.sqrt1_2),
        isOuter: outer,
      ),
    );
  }

  for (final r in floor.rooms) {
    for (var n = 0; n < 4; n++) {
      if (r.cut > 0) add(r, (r.x, r.z, r.w, r.d, r.cut), n, outer: false);
      if (floor.cut > 0) add(r, (0, 0, floor.width, floor.depth, floor.cut), n, outer: true);
    }
  }
  return out;
}

/// What nobody can stand on because a corner is cut: small squares along a slanted wall, and all that lies outside.
List<Block> _cutBlocks(FloorPlan floor) {
  const step = 0.2;
  final out = <Block>[];
  void put(double x, double z, String of) => out.add(
    Block(_cm(x - step / 2), _cm(z - step / 2), _cm(x + step / 2), _cm(z + step / 2), of),
  );
  for (final wall in floor.slants.where((wall) => !wall.isOuter)) {
    final n = (wall.long / step).ceil();
    for (var k = 0; k <= n; k++) {
      put(
        wall.x1 + ((wall.x2 - wall.x1) * k) / n,
        wall.z1 + ((wall.z2 - wall.z1) * k) / n,
        wall.id,
      );
    }
  }
  if (floor.cut <= 0) return out;
  for (final (sx, sz) in corners) {
    for (var row = 0; row * step < floor.cut; row++) {
      final long = floor.cut - row * step;
      final (z1, z2) = sz < 0
          ? (row * step, (row + 1) * step)
          : (floor.depth - (row + 1) * step, floor.depth - row * step);
      out.add(
        Block(
          _cm(sx < 0 ? 0 : floor.width - long),
          _cm(z1),
          _cm(sx < 0 ? long : floor.width),
          _cm(z2),
          '${floor.id}/cut',
        ),
      );
    }
  }
  return out;
}

const double pierWide = 0.9; // the two piers of stone beside an entrance
const double pierDeep = 0.75;
const double pierHigh = 1.5;

List<Block> piersOf(PiecePlan entrance) => [
  for (final side in const [-1, 1])
    () {
      final at = turned(side * (entrance.is_.w / 2 + pierWide / 2), 0.1, entrance.turn);
      final (w, d) = (entrance.turn / 90).round().isEven
          ? (pierWide, pierDeep)
          : (pierDeep, pierWide);
      return Block(
        _cm(entrance.x + at.x - w / 2),
        _cm(entrance.z + at.z - d / 2),
        _cm(entrance.x + at.x + w / 2),
        _cm(entrance.z + at.z + d / 2),
        entrance.id,
      );
    }(),
];

typedef _Part = ({double from, double to, WallKind kind, String room});

class _Opening {
  _Opening(
    this.id,
    this.at,
    this.from,
    this.to,
    this.x,
    this.z,
    this.width,
    this.rooms, {
    required this.isAlongX,
    required this.hasLeaf,
  });
  final String id;
  final double at;
  final double from;
  final double to;
  final double x;
  final double z;
  final double width;
  List<String> rooms;
  final bool isAlongX;
  final bool hasLeaf;
}

/// The four sides of the rooms, cut where they meet and joined to one wall each.
void _wallsOf(FloorPlan floor) {
  final lines = <(bool, double), List<_Part>>{};
  void add(bool alongX, double at, (double, double) span, WallKind kind, String room) => lines
      .putIfAbsent((alongX, _cm(at)), () => [])
      .add((from: _cm(span.$1), to: _cm(span.$2), kind: kind, room: room));
  for (final r in floor.rooms) {
    // a side is as long as its cut corners leave it, those of the room and those of the floor
    (double, double) span(double from, double to, double at, double long, double deep) {
      final off = floor.cut > 0 ? _most(0, _most(floor.cut - at, floor.cut - (deep - at))) : 0.0;
      return (_most(from + r.cut, off), _least(to - r.cut, long - off));
    }

    add(true, r.z, span(r.x, r.x + r.w, r.z, floor.width, floor.depth), r.wall('n'), r.id);
    add(
      true,
      r.z + r.d,
      span(r.x, r.x + r.w, r.z + r.d, floor.width, floor.depth),
      r.wall('s'),
      r.id,
    );
    add(false, r.x, span(r.z, r.z + r.d, r.x, floor.depth, floor.width), r.wall('w'), r.id);
    add(
      false,
      r.x + r.w,
      span(r.z, r.z + r.d, r.x + r.w, floor.depth, floor.width),
      r.wall('e'),
      r.id,
    );
  }
  final doors = <_Opening>[];
  for (final r in floor.rooms) {
    for (final (n, said) in listOf(r.row['doors']).indexed) {
      final door = mapOf(said);
      final side = door['side'];
      final along = side == 'n' || side == 's';
      final line = switch (side) {
        'n' => r.z,
        's' => r.z + r.d,
        'w' => r.x,
        _ => r.x + r.w,
      };
      final middle = (along ? r.x : r.z) + _number(door['at']);
      final width = _number(door['width']);
      doors.add(
        _Opening(
          '${r.id}/${n + 1}',
          _cm(line),
          _cm(middle - width / 2),
          _cm(middle + width / 2),
          _cm(along ? middle : line),
          _cm(along ? line : middle),
          width,
          [r.id],
          isAlongX: along,
          hasLeaf: door['leaf'] != false,
        ),
      );
    }
  }
  final walls = <WallPlan>[];
  for (final MapEntry(key: (alongX, at), value: parts) in lines.entries) {
    final openings = doors.where((door) => door.isAlongX == alongX && door.at == at).toList();
    final cuts = {
      for (final part in parts) ...[part.from, part.to],
      for (final door in openings) ...[door.from, door.to],
    }.toList()..sort();
    ({double from, double to, WallKind kind, List<String> rooms})? last;
    void close() {
      final it = last;
      if (it == null) return;
      walls.add(
        WallPlan(
          id: '${floor.id}/w${walls.length + 1}',
          kind: it.kind,
          x1: alongX ? it.from : at,
          z1: alongX ? at : it.from,
          x2: alongX ? it.to : at,
          z2: alongX ? at : it.to,
          rooms: it.rooms,
        ),
      );
      last = null;
    }

    for (var i = 0; i + 1 < cuts.length; i++) {
      final (from, to) = (cuts[i], cuts[i + 1]);
      final middle = (from + to) / 2;
      final here = parts.where((part) => part.from <= middle && part.to >= middle).toList();
      final rooms = {for (final part in here) part.room}.toList()..sort();
      var isOpen = here.isEmpty;
      for (final door in openings) {
        if (door.from > middle || door.to < middle) continue;
        door.rooms = {...door.rooms, ...rooms}.toList()..sort();
        isOpen = true;
        break;
      }
      final kind = isOpen
          ? WallKind.open
          : here.map((part) => part.kind).reduce((a, b) => a.index > b.index ? a : b);
      if (kind == WallKind.open) {
        close();
        continue;
      }
      if (last case final it? when it.kind == kind && it.rooms.join(',') == rooms.join(',')) {
        last = (from: it.from, to: to, kind: kind, rooms: rooms);
        continue;
      }
      close();
      last = (from: from, to: to, kind: kind, rooms: rooms);
    }
    close();
  }
  floor
    ..walls = walls
    ..doors = [
      for (final door in doors)
        DoorPlan(
          door.id,
          door.x,
          door.z,
          door.width,
          door.rooms,
          isAlongX: door.isAlongX,
          hasLeaf: door.hasLeaf,
        ),
    ];
}

FloorPlan _read(Map<String, dynamic> row, int index, Furniture furniture) {
  final floor = FloorPlan._(
    row,
    '${row['id']}',
    index,
    _number(row['width']),
    _number(row['depth']),
    _number(row['cut']),
  );
  final pieces = <(Map<String, dynamic>, String?)>[];
  for (final said in listOf(row['rooms'])) {
    final r = mapOf(said);
    final (x, z, w, d, cut) = (
      _number(r['x']),
      _number(r['z']),
      _number(r['w']),
      _number(r['d']),
      _number(r['cut']),
    );
    var shape = outlineOf(x, z, w, d, cut);
    if (floor.cut > 0) {
      for (final (sx, sz) in corners) {
        shape = _clip(
          shape,
          (p) =>
              sx * ((sx < 0 ? 0 : floor.width) - p.x) +
              sz * ((sz < 0 ? 0 : floor.depth) - p.z) -
              floor.cut,
        );
      }
    }
    floor.rooms.add(
      RoomPlan(
        row: r,
        id: '${r['id']}',
        kind: '${r['kind']}',
        x: x,
        z: z,
        w: w,
        d: d,
        cut: cut,
        floor: floor.id,
        outline: shape,
      ),
    );
    for (final piece in listOf(r['pieces'])) {
      pieces.add((mapOf(piece), '${r['id']}'));
    }
  }
  for (final piece in listOf(row['pieces'])) {
    pieces.add((mapOf(piece), null));
  }
  _wallsOf(floor);
  floor.slants = _slantsOf(floor);
  floor.blocks.addAll(_cutBlocks(floor));
  for (final (said, room) in pieces) {
    final kind = furniture['${said['kind']}'];
    if (kind == null) continue; // an office with a chair this app does not know still opens
    final (x, z) = (_number(said['x']), _number(said['z']));
    final piece = PiecePlan(
      id: '${said['id']}',
      kind: '${said['kind']}',
      is_: kind,
      x: x,
      z: z,
      turn: _number(said['turn']),
      floor: floor.id,
      room: room ?? floor.roomAt(x, z)?.id,
      tint: said['tint'] as String?,
    );
    floor.pieces.add(piece);
    if (kind.isSolid) floor.blocks.addAll(piece.blocks);
    if (piece.kind == 'entrance') floor.blocks.addAll(piersOf(piece));
  }
  for (final piece in floor.pieces) {
    for (final seat in piece.is_.seats) {
      final at = turned(seat.x, seat.z, piece.turn);
      final (x, z, turn) = (
        _cm(piece.x + at.x),
        _cm(piece.z + at.z),
        (piece.turn + seat.turn) % 360,
      );
      floor.seats.add(
        SeatPlan(
          id: '${piece.id}:${seat.key}',
          kind: seat.kind,
          piece: piece.id,
          room: piece.room,
          floor: floor.id,
          x: x,
          z: z,
          turn: turn,
          approach: _approaches(floor, seat.kind, x, z, turn, piece),
        ),
      );
    }
  }
  return floor;
}

/// A sofa and a lift are entered from the front; a chair at a table from beside it, from behind, then from a
/// little further out.
List<Spot> _approaches(
  FloorPlan floor,
  String kind,
  double x,
  double z,
  double turn,
  PiecePlan piece,
) {
  if (kind == 'stand' || kind == 'entry') return [Spot(x, z)];
  final from = switch (kind) {
    'lift' => const [(0.0, 1.3)],
    'rest' => const [(0.0, 0.7), (0.0, 0.85), (0.3, 0.72), (-0.3, 0.72), (0.8, 0.62), (-0.8, 0.62)],
    _ => const [
      (0.62, -0.05),
      (-0.62, -0.05),
      (0.0, -0.7),
      (0.75, 0.35),
      (-0.75, 0.35),
      (0.8, -0.6),
      (-0.8, -0.6),
    ],
  };
  return [
    for (final (dx, dz) in from)
      if (turned(dx, dz, turn) case final at)
        if (Spot(_cm(x + at.x), _cm(z + at.z)) case final p
            when floor.isFree(p.x, p.z, except: kind == 'lift' ? piece.id : null))
          p,
  ];
}
