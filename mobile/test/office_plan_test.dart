/// The reading of a layout on the phone: the same law, cases and furniture as the server and the web, people on the
/// ways of the plan, and the desks counted as on the web.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/arranged.dart';
import 'package:premier_dashboard/models/office/plan.dart';
import 'package:premier_dashboard/models/office/ways.dart';

import 'office_law.dart';

const _backend = '../backend';
Object? _json(String path) => jsonDecode(File(path).readAsStringSync());

final furniture = Furniture(_json('assets/office/furniture.json')! as Map<String, dynamic>);
final law = _json('$_backend/tests/fixtures/office-layouts.json')! as Map<String, dynamic>;

Map<String, dynamic> _changed(Map<String, dynamic> one) {
  final copy = jsonDecode(jsonEncode(law['layout'])) as Map<String, dynamic>;
  (Object?, String) at(String path) {
    final keys = path.split('.');
    Object? here = copy;
    for (final key in keys.take(keys.length - 1)) {
      here = here is List ? here[int.parse(key)] : (here! as Map)[key];
    }
    return (here, keys.last);
  }

  for (final MapEntry(key: path, :value) in mapOf(one['set']).entries) {
    final (holder, key) = at(path);
    switch (holder) {
      case final List<dynamic> list when int.parse(key) == list.length:
        list.add(value);
      case final List<dynamic> list:
        list[int.parse(key)] = value;
      case final Object? map:
        (map! as Map)[key] = value;
    }
  }
  for (final path in listOf(one['drop'])) {
    final (holder, key) = at('$path');
    (holder! as List).removeAt(int.parse(key));
  }
  return copy;
}

void main() {
  test('the furniture of the phone is that of the server and the web', () {
    expect(
      _json('assets/office/furniture.json'),
      _json('$_backend/resources/office/furniture.json'),
    );
  });

  group('the law of the house, by the cases the server and the web read', () {
    for (final one in listOf(law['cases'])) {
      final its = mapOf(one);
      test(
        '${its['name']}',
        () => expect(problemsOf(_changed(its), furniture), listOf(its['lines'])),
      );
    }
  });

  test('from every desk one walks to the way in, around what stands there', () {
    final floor = HousePlan(mapOf(law['layout']), furniture).floors.single;
    final ways = WaysOfFloor(floor);
    final door = floor.ways.first.approach.first;
    for (final seat in floor.seats.where((seat) => seat.kind == 'work')) {
      final from = seat.approach.first;
      final way = ways.between(from, door);
      expect(way, isNotNull, reason: seat.id);
      expect(way!.after(0).at.to(from), lessThan(0.3));
      expect(way.after(way.long).at.to(door), lessThan(0.3));
      for (var metres = 0.0; metres < way.long; metres += 0.1) {
        final (:at, turn: _) = way.after(metres);
        expect(floor.isFree(at.x, at.z, radius: 0.12), isTrue, reason: '${seat.id} at $metres');
      }
    }
  });

  test('desks are counted from the back of their room, and rooms of one name are told apart', () {
    Map<String, dynamic> desk(String id, double x, double z) => {
      'id': id,
      'kind': 'desk',
      'x': x,
      'z': z,
    };
    final layout = {
      'floors': [
        {
          'id': 'f1', 'label': 'Ground', //
          'rooms': [
            {
              'id': 'a',
              'label': 'Finance',
              'pieces': [desk('late', 1, 5), desk('second', 4, 1.2), desk('first', 1, 0.9)],
            },
            {'id': 'b', 'label': 'Finance', 'pieces': <Object>[]},
            {'id': 'c', 'label': 'Legal', 'pieces': <Object>[]},
          ],
        },
      ],
    };
    expect(
      [for (final one in desksOf(layout, furniture)) (one.seat, one.n)],
      [('first:1', 1), ('second:1', 2), ('late:1', 3)],
    );
    final names = namesIn(layout, (place) => '${place['label']}', (n) => '$n');
    expect([names['a'], names['b'], names['c']], ['Finance 1', 'Finance 2', 'Legal']);
  });
}
