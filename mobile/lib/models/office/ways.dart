/// The shortest way over a floor from one spot to another, along what is free: around furniture, through the
/// doors, never through a wall.
library;

import 'dart:collection' show SplayTreeSet;
import 'dart:math' as math;

import 'plan.dart';

/// Points one after another, and how far each is from the beginning.
class Way {
  Way(this.points) {
    var far = 0.0;
    for (final (n, point) in points.indexed) {
      if (n > 0) far += points[n - 1].to(point);
      _far.add(far);
    }
  }

  final List<Spot> points;
  final List<double> _far = [];

  double get long => _far.last;

  /// Where one is after so many metres, and which way one looks there (degrees, as the seats have it).
  ({Spot at, double turn}) after(double metres) {
    if (points.length == 1) return (at: points.first, turn: 0);
    var n = 1;
    while (n < points.length - 1 && _far[n] < metres) {
      n++;
    }
    final (a, b) = (points[n - 1], points[n]);
    final step = _far[n] - _far[n - 1];
    final part = step <= 0 ? 1.0 : ((metres - _far[n - 1]) / step).clamp(0.0, 1.0);
    return (
      at: Spot(a.x + (b.x - a.x) * part, a.z + (b.z - a.z) * part),
      turn: (math.atan2(b.x - a.x, b.z - a.z) * 180 / math.pi + 360) % 360,
    );
  }
}

/// What of a floor can be walked on, in cells of fifteen centimetres.
class WaysOfFloor {
  WaysOfFloor(this.floor)
    : _wide = (floor.width / _cell).ceil(),
      _deep = (floor.depth / _cell).ceil() {
    _free = List.generate(
      _wide * _deep,
      (n) => floor.isFree((n % _wide + 0.5) * _cell, (n ~/ _wide + 0.5) * _cell),
      growable: false,
    );
  }

  static const double _cell = 0.15;

  final FloorPlan floor;
  final int _wide;
  final int _deep;
  late final List<bool> _free;

  /// The free cell that is nearest to a spot, at most a metre and a half away.
  int? _near(Spot spot) {
    final (i, j) = ((spot.x / _cell).floor(), (spot.z / _cell).floor());
    int? found;
    var least = double.infinity;
    for (var dj = -10; dj <= 10; dj++) {
      for (var di = -10; di <= 10; di++) {
        final (x, y) = (i + di, j + dj);
        if (x < 0 || y < 0 || x >= _wide || y >= _deep || !_free[y * _wide + x]) continue;
        final far = (di * di + dj * dj).toDouble();
        if (far < least) (least, found) = (far, y * _wide + x);
      }
    }
    return found;
  }

  Spot _spot(int cell) => Spot((cell % _wide + 0.5) * _cell, (cell ~/ _wide + 0.5) * _cell);

  /// Null where no way leads there.
  Way? between(Spot from, Spot to) {
    final (start, end) = (_near(from), _near(to));
    if (start == null || end == null) return null;
    final (ex, ey) = (end % _wide, end ~/ _wide);
    final cost = <int, double>{start: 0};
    final before = <int, int>{};
    final done = <int>{};
    double guess(int cell) {
      final (dx, dy) = ((cell % _wide - ex).abs(), (cell ~/ _wide - ey).abs());
      return math.max(dx, dy) + 0.414 * math.min(dx, dy);
    }

    final open = SplayTreeSet<(double, int)>(
      (a, b) => a.$1 == b.$1 ? a.$2 - b.$2 : a.$1.compareTo(b.$1),
    )..add((guess(start), start));
    while (open.isNotEmpty) {
      final least = open.first;
      open.remove(least);
      final cell = least.$2;
      if (cell == end) break;
      if (!done.add(cell)) continue;
      final (x, y) = (cell % _wide, cell ~/ _wide);
      for (final (dx, dy) in const [
        (1, 0),
        (-1, 0),
        (0, 1),
        (0, -1),
        (1, 1),
        (1, -1),
        (-1, 1),
        (-1, -1),
      ]) {
        final (nx, ny) = (x + dx, y + dy);
        if (nx < 0 || ny < 0 || nx >= _wide || ny >= _deep) continue;
        final next = ny * _wide + nx;
        if (!_free[next] || done.contains(next)) continue;
        // around a corner and not through it
        if (dx != 0 && dy != 0 && (!_free[y * _wide + nx] || !_free[ny * _wide + x])) continue;
        final sum = cost[cell]! + (dx != 0 && dy != 0 ? 1.414 : 1);
        if (sum >= (cost[next] ?? double.infinity)) continue;
        cost[next] = sum;
        before[next] = cell;
        open.add((sum + guess(next), next));
      }
    }
    if (end != start && !before.containsKey(end)) return null;
    final cells = <int>[end];
    while (cells.last != start) {
      cells.add(before[cells.last]!);
    }
    final all = [from, ...cells.reversed.map(_spot), to];
    // straight on where nothing stands between
    final kept = <Spot>[all.first];
    var at = 1;
    while (at < all.length - 1) {
      var far = at;
      while (far + 1 < all.length - 1 && _isClear(kept.last, all[far + 1])) {
        far++;
      }
      kept.add(all[far]);
      at = far + 1;
    }
    return Way(kept..add(all.last));
  }

  bool _isClear(Spot a, Spot b) {
    final steps = (a.to(b) / (_cell / 2)).ceil();
    for (var n = 1; n < steps; n++) {
      final (x, z) = (a.x + (b.x - a.x) * n / steps, a.z + (b.z - a.z) * n / steps);
      final cell = (z / _cell).floor() * _wide + (x / _cell).floor();
      if (cell < 0 || cell >= _free.length || !_free[cell]) return false;
    }
    return true;
  }
}
