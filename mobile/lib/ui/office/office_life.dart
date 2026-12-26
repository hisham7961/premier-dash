/// Who is where in the house as it is drawn: everybody at the place the projection gives them, and on the way
/// there while they have only just been given another. Nobody walks for any other reason.
library;

import 'dart:math' as math;

import 'package:flutter/foundation.dart';
import 'package:flutter/scheduler.dart';

import '../../models/office/picture.dart';
import '../../models/office/plan.dart';
import '../../models/office/ways.dart';
import '../../models/papers.dart' show Json;
import 'floor_drawing.dart';
import 'hq_colors.dart';
import 'office_kit.dart';

/// What each posture of the projection looks like. A posture this app does not know stands beside its seat.
const _poses = {
  'works_at_desk': 'type',
  'reads_at_desk': 'read',
  'waits_at_desk': 'wait',
  'sits_at_desk': 'sit',
  'sits_in_meeting': 'listen',
  'speaks_in_meeting': 'listen',
  'reviews_standing': 'consider',
};
const _atWork = {'works_at_desk', 'reads_at_desk'};

/// One part of a walk: a floor and the way over it.
typedef _Part = ({String floor, Way way});

class _Walk {
  _Walk(this.parts, this.speed, {this.carries, this.waits = 0});
  final List<_Part> parts;
  final double speed;
  final String? carries;

  /// How long one stands at the end of the first way, before one goes back.
  final double waits;
  Duration? begun;

  double get _long => parts.fold(0, (sum, part) => sum + part.way.long);
  double get seconds => _long / speed + waits;

  ({String floor, Spot at, double turn, double metres, bool stands, bool isBack}) after(
    double seconds,
  ) {
    var metres = seconds * speed;
    var passed = 0.0;
    for (final (n, part) in parts.indexed) {
      final isLast = n == parts.length - 1;
      if (metres <= part.way.long || isLast) {
        final (:at, :turn) = part.way.after(math.min(metres, part.way.long));
        return (
          floor: part.floor,
          at: at,
          turn: turn,
          metres: passed + metres,
          stands: false,
          isBack: n > 0,
        );
      }
      metres -= part.way.long;
      passed += part.way.long;
      if (n == 0 && waits > 0) {
        if (metres < waits * speed) {
          final (:at, :turn) = part.way.after(part.way.long);
          return (
            floor: part.floor,
            at: at,
            turn: turn,
            metres: passed,
            stands: true,
            isBack: false,
          );
        }
        metres -= waits * speed;
      }
    }
    throw StateError('a walk has a way');
  }
}

class _Person {
  _Person(this.figure, this.seat, this.at);
  Figure figure;
  SeatPlan? seat;
  Spot? at;
  _Walk? walk;

  /// Not in the house any more, and on the way out of it.
  bool isLeaving = false;
}

class OfficeLife extends ChangeNotifier {
  OfficeLife(this.house, this.kit, TickerProvider vsync) {
    _ticker = vsync.createTicker(_tick);
  }

  final HousePlan house;
  final OfficeKit kit;
  late final Ticker _ticker;
  final Map<String, _Person> _people = {};
  final Map<String, WaysOfFloor> _ways = {};
  Duration _now = Duration.zero;
  Duration _drawn = Duration.zero;
  String? chosen;
  Set<String>? _only;

  /// Whether anybody may walk: the reader wants no less motion, and looks.
  bool moves = true;

  static const double _pace = 1.25; // metres in a second
  static const double _longest = 16; // seconds: a long way is gone faster
  static const double _stride = 1.36; // metres of one round of the pictures

  bool get isAnybodyWalking => _people.values.any((one) => one.walk != null);
  bool walksOn(String floor) =>
      _people.values.any((one) => one.walk != null && _placeOf(one)?.floor == floor);

  /// The places somebody works at now: there the lamp burns and the screens are lit.
  Set<String> get works => {
    for (final one in _people.values)
      if (one.walk == null &&
          one.seat != null &&
          !one.isLeaving &&
          _atWork.contains(one.figure['posture']))
        one.seat!.id,
  };

  Iterable<Wearing> get wears => [for (final one in _people.values) kit.lookOf(one.figure['look'])];

  /// At their seat, or among the others who have none, side by side in the middle of the room.
  static Spot? _spot(SeatPlan? seat, Figure figure, HousePlan house, Map<String, int> loose) {
    if (seat == null) {
      final room = house.rooms[figure['room']];
      if (room == null) return null;
      final n = loose.update(room.id, (n) => n + 1, ifAbsent: () => 0);
      final at = Spot(room.centre.x + (n % 4 - 1.5) * 0.9, room.centre.z + (n ~/ 4) * 0.9);
      return (house.floor(room.floor)?.isFree(at.x, at.z) ?? false) ? at : room.centre;
    }
    final pose = _poses[figure['posture']];
    return pose != null || seat.approach.isEmpty ? Spot(seat.x, seat.z) : seat.approach.first;
  }

  /// What the projection says now. Who is somewhere else than before goes there, if they may be seen doing so.
  void show(OfficePicture picture) {
    final here = <String>{};
    final loose = <String, int>{};
    for (final figure in picture.figures) {
      if (figure['posture'] == 'away' || figure['room'] == null) continue;
      final id = '${figure['id']}';
      here.add(id);
      final seat = house.seats[figure['seat']];
      final at = _spot(seat, figure, house, loose);
      final known = _people[id];
      if (known == null) {
        // Whoever comes in comes by the entrance or the lift. At the beginning everybody is there already.
        final one = _people[id] = _Person(figure, seat, at);
        if (_isBegun && at != null) one.walk = _byTheDoor(one, isLeaving: false);
        continue;
      }
      // From where they are seen at this moment, which is on the way for whoever walks.
      final way = _placeOf(known);
      final (from, floor) = (
        way?.at ?? known.at,
        way?.floor ?? known.seat?.floor ?? _floorOf(known.figure),
      );
      final (last, before, wasLeaving) = (known.at, known.seat, known.isLeaving);
      known
        ..figure = figure
        ..seat = seat
        ..at = at
        ..isLeaving = false;
      if (from == null || at == null) {
        known.walk = null;
        continue;
      }
      // Whoever goes there already goes on, and whoever was on the way out turns round.
      if (!wasLeaving && before?.id == seat?.id && last != null && last.to(at) < 0.3) continue;
      known.walk = _between(floor, from, seat?.floor ?? _floorOf(figure), at);
    }
    for (final MapEntry(key: id, value: one) in _people.entries.toList()) {
      if (!here.contains(id) && !one.isLeaving) {
        one.walk = one.at == null ? null : _byTheDoor(one, isLeaving: true);
        one.isLeaving = one.walk != null;
        if (!one.isLeaving) _people.remove(id);
      }
    }
    _isBegun = true;
    _go();
    notifyListeners();
  }

  bool _isBegun = false;

  String? _floorOf(Figure figure) => house.rooms[figure['room']]?.floor;

  _Walk? _walk(List<_Part?> parts, {String? carries, double waits = 0}) {
    if (!moves || parts.isEmpty || parts.any((one) => one == null)) return null;
    final all = parts.cast<_Part>();
    final long = all.fold<double>(0, (sum, one) => sum + one.way.long);
    return _Walk(all, math.max(_pace, long / _longest), carries: carries, waits: waits);
  }

  _Part? _way(String? floor, Spot from, Spot to) {
    final plan = house.floor(floor);
    if (plan == null) return null;
    final way = (_ways[plan.id] ??= WaysOfFloor(plan)).between(from, to);
    return way == null ? null : (floor: plan.id, way: way);
  }

  /// Where one comes in on a floor: from the street, or out of the lift.
  Spot? _door(String? floor) {
    final ways = house.floor(floor)?.ways;
    if (ways == null || ways.isEmpty) return null;
    final door = ways.where((one) => one.kind == 'entry').firstOrNull ?? ways.first;
    return Spot(door.x, door.z);
  }

  _Walk? _byTheDoor(_Person one, {required bool isLeaving}) {
    final floor = one.seat?.floor ?? _floorOf(one.figure);
    final door = _door(floor);
    if (door == null) return null;
    return _walk([isLeaving ? _way(floor, one.at!, door) : _way(floor, door, one.at!)]);
  }

  _Walk? _between(String? before, Spot from, String? floor, Spot to) {
    if (before == floor) return _walk([_way(floor, from, to)]);
    Spot? lift(String? floor) =>
        switch (house.floor(floor)?.ways.where((one) => one.kind == 'lift').firstOrNull) {
          final seat? => Spot(seat.x, seat.z),
          null => null,
        };
    final (out, into) = (lift(before), lift(floor));
    if (out == null || into == null) return null;
    return _walk([_way(before, from, out), _way(floor, into, to)]);
  }

  /// Somebody takes something to somebody and comes back: only on one floor, and never out of a meeting.
  void bring(Json errand) {
    final (giver, taker) = (_people[errand['from']], _people[errand['to']]);
    if (!moves || giver == null || taker == null || giver.walk != null || taker.walk != null) {
      return;
    }
    if ('${giver.figure['posture']}'.contains('_in_meeting') ||
        giver.at == null ||
        taker.at == null) {
      return;
    }
    final floor = giver.seat?.floor;
    if (floor == null || taker.seat?.floor != floor) return;
    final to = taker.seat!.approach.firstOrNull ?? taker.at!;
    final there = _way(floor, giver.at!, to);
    if (there == null) return;
    giver.walk = _walk(
      [there, (floor: floor, way: Way(there.way.points.reversed.toList()))],
      carries: errand['thing'] == 'tablet' ? 'tablet' : 'folder',
      waits: 2.2,
    );
    _go();
  }

  void _go() {
    if (isAnybodyWalking && !_ticker.isActive) {
      _now = Duration.zero;
      _drawn = Duration.zero;
      for (final one in _people.values) {
        one.walk?.begun = null;
      }
      _ticker.start().ignore();
    }
  }

  void _tick(Duration now) {
    _now = now;
    var isAnother = false;
    for (final one in _people.values) {
      final walk = one.walk;
      if (walk == null) continue;
      walk.begun ??= now;
      if ((now - walk.begun!).inMicroseconds / 1e6 >= walk.seconds) {
        one.walk = null;
        isAnother = true;
      }
    }
    _people.removeWhere((_, one) => one.isLeaving && one.walk == null);
    if (!isAnybodyWalking) _ticker.stop();
    // thirty pictures in a second are as smooth as a walk of six pictures can be
    if (isAnother || now - _drawn >= const Duration(milliseconds: 32)) {
      _drawn = now;
      notifyListeners();
    }
  }

  /// Everybody is where they belong at once: nobody looks, or less motion is asked for.
  void settle() {
    if (!isAnybodyWalking) return;
    for (final one in _people.values) {
      one.walk = null;
    }
    _people.removeWhere((_, one) => one.isLeaving);
    _ticker.stop();
    notifyListeners();
  }

  /// Who steps forward: whoever is chosen, and those the page is narrowed to.
  void choose(String? id, Set<String>? only) {
    if (chosen == id && setEquals(_only, only)) return;
    chosen = id;
    _only = only;
    notifyListeners();
  }

  ({String floor, Spot at, double turn, double metres, bool stands, bool isBack})? _placeOf(
    _Person one,
  ) {
    final walk = one.walk;
    if (walk == null) return null;
    return walk.after((_now - (walk.begun ?? _now)).inMicroseconds / 1e6);
  }

  /// Everybody on a floor, as they are drawn.
  List<Standing> on(String floor) {
    final out = <Standing>[];
    for (final MapEntry(key: id, value: one) in _people.entries) {
      final way = _placeOf(one);
      final spot = way?.at ?? one.at;
      if (spot == null || (way?.floor ?? one.seat?.floor ?? _floorOf(one.figure)) != floor) {
        continue;
      }
      final sign = signOf(one.figure);
      final pose = _poses[one.figure['posture']];
      final step = way == null ? 0 : (way.metres / _stride * kit.steps).floor() % kit.steps + 1;
      out.add(
        Standing(
          id: id,
          x: spot.x,
          z: spot.z,
          turn: way?.turn ?? one.seat?.turn ?? 200,
          pose: way == null ? pose ?? 'stand' : (way.stands ? 'stand' : 'walk$step'),
          wears: kit.lookOf(one.figure['look']),
          seat: way == null && pose != null && pose != 'consider' ? one.seat?.id : null,
          ring: sign == OfficeSign.none ? null : HqColors.sign(sign),
          isChosen: id == chosen,
          isFaint: _only != null && !_only!.contains(id),
          carries: way != null && !way.isBack ? one.walk!.carries : null,
        ),
      );
    }
    return out;
  }

  Figure? figure(String id) => _people[id]?.figure;

  @override
  void dispose() {
    _ticker.dispose();
    super.dispose();
  }
}
