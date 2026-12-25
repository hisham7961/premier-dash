/// What can be built in an office, said by this app's reading of a layout: the third hand of the law that
/// `LayoutRules` holds on the server and `problemsOfLayout` on the web. Only the tests ask it. The app draws what
/// the server let stand.
library;

import 'dart:math' as math;

import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/plan.dart';

const _near = 0.011; // a centimetre is not a fault
const _roomKinds = {
  'open', 'executive', 'meeting', 'board', 'reception', 'lounge', 'shared', 'audit', 'corridor', //
};
const _sides = ['n', 'e', 's', 'w'];

const _chair = 0.24; // half as wide as a chair stands on the floor, less what nobody sees

/// How far a place lies from the nearest edge of a piece, however that is turned; 0 on it.
double _beside(SeatPlan seat, PiecePlan piece) {
  final at = turned(seat.x - piece.x, seat.z - piece.z, -piece.turn);
  final straight = PiecePlan(
    id: '',
    kind: piece.kind,
    is_: piece.is_,
    x: 0,
    z: 0,
    turn: 0,
    floor: '',
    room: null, //
  );
  return [
    for (final b in straight.blocks)
      Spot(
        math.max(math.max(b.x1 - at.x, 0), at.x - b.x2),
        math.max(math.max(b.z1 - at.z, 0), at.z - b.z2),
      ).to(const Spot(0, 0)),
  ].reduce(math.min);
}

double _n(Object? said) => (said as num? ?? 0).toDouble();

List<String> problemsOf(Map<String, dynamic> layout, Furniture furniture) {
  final floors = [for (final floor in listOf(layout['floors'])) mapOf(floor)];
  final names = <String>{};
  final built = [
    for (final floor in floors)
      for (final line in _builtWrong(floor, furniture))
        if (!line.endsWith(': twice') || !names.add(line)) line,
  ];
  if (built.isNotEmpty) return built;

  final house = HousePlan(layout, furniture);
  final chairs = [
    for (final floor in house.floors)
      floor.seats.where((s) => !const {'lift', 'entry'}.contains(s.kind)).toList(),
  ];
  return [
    for (final floor in house.floors)
      for (final seat in floor.seats)
        if (seat.approach.isEmpty) 'seat ${seat.id}: no spot beside it to sit down from',
    for (final all in chairs)
      for (final (n, a) in all.indexed)
        for (final b in all.skip(n + 1))
          if (Spot(a.x, a.z).to(Spot(b.x, b.z)) < 0.6)
            'seats ${a.id} and ${b.id}: one on the other',
    // The places with a chair of their own; one sits on a sofa itself.
    for (final floor in house.floors)
      for (final seat in floor.seats.where((s) => const {'work', 'meet', 'visit'}.contains(s.kind)))
        for (final piece in floor.pieces)
          if (piece.is_.isSolid && piece.id != seat.piece && _beside(seat, piece) < _chair)
            'seat ${seat.id} and piece ${piece.id}: one on the other',
    for (final floor in house.floors)
      for (final seat in _unreached(floor))
        'seat ${seat.id}: no way to it from the entrance or the lift',
    if (floors.length > 1)
      for (final floor in house.floors)
        if (!floor.ways.any((way) => way.kind == 'lift')) 'floor ${floor.id}: no lift',
    if (house.floors.isNotEmpty && house.floors.first.ways.isEmpty)
      'no entrance and no lift on the ground floor',
  ];
}

Iterable<String> _builtWrong(Map<String, dynamic> floor, Furniture furniture) sync* {
  final (width, depth) = (_n(floor['width']), _n(floor['depth']));
  final rooms = [for (final room in listOf(floor['rooms'])) mapOf(room)];
  yield 'floor ${floor['id']}: twice';
  for (final r in rooms) {
    final id = '${r['id']}';
    final (x, z, w, d) = (_n(r['x']), _n(r['z']), _n(r['w']), _n(r['d']));
    yield 'room $id: twice';
    if (!_roomKinds.contains(r['kind'])) yield 'room $id: kind ${r['kind']}';
    if (x < -_near || z < -_near || x + w > width + _near || z + d > depth + _near) {
      yield 'room $id: outside its floor';
    }
    for (final o in rooms) {
      if ('${o['id']}'.compareTo(id) <= 0) continue;
      final (ox, oz) = (_n(o['x']), _n(o['z']));
      if (math.min(x + w, ox + _n(o['w'])) - math.max(x, ox) > _near &&
          math.min(z + d, oz + _n(o['d'])) - math.max(z, oz) > _near) {
        yield 'rooms $id and ${o['id']}: one on the other';
      }
    }
    final doors = [for (final door in listOf(r['doors'])) mapOf(door)];
    for (final door in doors) {
      final long = door['side'] == 'n' || door['side'] == 's' ? w : d;
      final (at, wide) = (_n(door['at']), _n(door['width']));
      if (!_sides.contains(door['side']) ||
          at - wide / 2 < -_near ||
          at + wide / 2 > long + _near) {
        yield 'room $id: a door beside its wall';
      }
      if (wide < 2 * body + 0.2) yield 'room $id: a door nobody fits through';
    }
    final read = RoomPlan(
      row: r,
      id: id,
      kind: '${r['kind']}',
      x: x,
      z: z,
      w: w,
      d: d,
      cut: 0,
      floor: '',
      outline: const [], //
    );
    if (doors.isEmpty && _sides.every((side) => read.wall(side) != WallKind.open)) {
      yield 'room $id: no way in';
    }
    final cut = r['cut'] as num?;
    if (cut != null && !(cut >= 0 && cut <= math.min(w, d) / 2)) yield 'room $id: a cut of $cut';
  }
  final cut = floor['cut'] as num?;
  if (cut != null && !(cut >= 0 && cut <= 4)) yield 'floor ${floor['id']}: a cut of $cut';
  final solid = <Block>[];
  final whole = _n(cut) == 0 ? null : outlineOf(0, 0, width, depth, _n(cut));
  for (final (room, row) in [
    for (final room in rooms)
      for (final piece in listOf(room['pieces'])) (room, mapOf(piece)),
    for (final piece in listOf(floor['pieces'])) (null as Map<String, dynamic>?, mapOf(piece)),
  ]) {
    final id = '${row['id']}';
    yield 'piece $id: twice';
    final kind = furniture['${row['kind']}'];
    if (kind == null) {
      yield 'piece $id: kind ${row['kind']}';
      continue;
    }
    final turn = _n(row['turn']);
    final at = PiecePlan(
      id: id,
      kind: '${row['kind']}',
      is_: kind,
      x: _n(row['x']),
      z: _n(row['z']),
      turn: turn,
      floor: '',
      room: null, //
    ).footprint;
    final inside = room == null
        ? Block(0, 0, width, depth, '')
        : Block(
            _n(room['x']),
            _n(room['z']),
            _n(room['x']) + _n(room['w']),
            _n(room['z']) + _n(room['d']),
            '',
          );
    if (!kind.isWay &&
        (at.x1 < inside.x1 - _near ||
            at.z1 < inside.z1 - _near ||
            at.x2 > inside.x2 + _near ||
            at.z2 > inside.z2 + _near)) {
      yield 'piece $id: through a wall';
    }
    final frames = [
      if (room != null && _n(room['cut']) > 0)
        outlineOf(inside.x1, inside.z1, _n(room['w']), _n(room['d']), _n(room['cut'])),
      ?whole,
    ];
    final corners = [(at.x1, at.z1), (at.x2, at.z1), (at.x2, at.z2), (at.x1, at.z2)];
    if (!kind.isWay &&
        frames.any((frame) => corners.any((at) => !within(frame, at.$1, at.$2, -_near * 2)))) {
      yield 'piece $id: through a cut corner';
    }
    if (!kind.isSolid) continue;
    if (isSquare(turn)) {
      for (final o in solid) {
        if (math.min(o.x2, at.x2) - math.max(o.x1, at.x1) > _near &&
            math.min(o.z2, at.z2) - math.max(o.z1, at.z1) > _near) {
          yield 'pieces ${o.of} and $id: one on the other';
          break;
        }
      }
    }
    solid.add(at);
  }
}

/// Places nobody can walk to from the entrance or the lift.
Iterable<SeatPlan> _unreached(FloorPlan floor, {double step = 0.15}) {
  final open = [
    for (final way in floor.ways)
      ...way.approach.map((at) => ((at.x / step).round(), (at.z / step).round())),
  ];
  if (open.isEmpty) return const [];
  final known = open.toSet();
  while (open.isNotEmpty) {
    final (x, z) = open.removeLast();
    for (final next in [(x + 1, z), (x - 1, z), (x, z + 1), (x, z - 1)]) {
      if (known.contains(next) || !floor.isFree(next.$1 * step, next.$2 * step)) continue;
      known.add(next);
      open.add(next);
    }
  }
  bool isNear(Spot at) => const [(0, 0), (1, 0), (-1, 0), (0, 1), (0, -1)].any(
    (by) => known.contains((
      ((at.x + by.$1 * step) / step).round(),
      ((at.z + by.$2 * step) / step).round(),
    )),
  );
  return floor.seats.where((seat) => seat.approach.isNotEmpty && !seat.approach.any(isNear));
}
