/// What the pages about the arrangement of an office read out of a layout: what its rooms are called where
/// several bear one name, and which desks there are. The rules are those of the web (`lib/workforce/arrange.js`).
library;

import '../json.dart';
import '../papers.dart' show Json, rowsOf;
import 'plan.dart' show Furniture;

/// Every floor and room by its number, as it is told apart: rooms of one name are counted.
Map<String, String> namesIn(
  Json layout,
  String Function(Json place) called,
  String Function(int n) count,
) {
  final names = <String, String>{};
  final rooms = <String, String>{};
  for (final floor in rowsOf(layout['floors'])) {
    names['${floor['id']}'] = called(floor);
    for (final room in rowsOf(floor['rooms'])) {
      rooms['${room['id']}'] = called(room);
    }
  }
  final often = <String, List<String>>{};
  for (final MapEntry(key: id, value: name) in rooms.entries) {
    (often[name] ??= []).add(id);
  }
  for (final MapEntry(key: name, value: same) in often.entries) {
    for (final (n, id) in same.indexed) {
      names[id] = same.length > 1 ? '$name ${count(n + 1)}' : name;
    }
  }
  return names;
}

typedef Desk = ({String seat, String room, String floor, int n});

/// Every place somebody can work at. The desks of a room are counted as one reads them: from the back, and from
/// left to right.
List<Desk> desksOf(Json layout, Furniture furniture) => [
  for (final floor in rowsOf(layout['floors']))
    for (final room in rowsOf(floor['rooms'])) ..._desksIn(room, '${floor['id']}', furniture),
];

Iterable<Desk> _desksIn(Json room, String floor, Furniture furniture) sync* {
  final pieces = rowsOf(room['pieces']);
  double at(Json piece, String way) => (piece[way] as num? ?? 0).toDouble();
  final order = [for (final (n, piece) in pieces.indexed) (n, piece)]
    ..sort((a, b) {
      final row = at(a.$2, 'z').round() - at(b.$2, 'z').round();
      if (row != 0) return row;
      final along = at(a.$2, 'x').compareTo(at(b.$2, 'x'));
      return along != 0 ? along : a.$1 - b.$1;
    });
  var n = 0;
  for (final (_, piece) in order) {
    for (final seat in furniture['${piece['kind']}']?.seats ?? const []) {
      if (seat.kind != 'work') continue;
      n++;
      yield (seat: '${piece['id']}:${seat.key}', room: '${room['id']}', floor: floor, n: n);
    }
  }
}

/// How many there are of what a version counts, where it says so.
int numberOf(Json row, String key) => (row[key] as num?)?.toInt() ?? listOf(row[key]).length;
