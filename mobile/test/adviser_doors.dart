/// Where the server answers an adviser from outside, read from its own list.
///
/// It refuses them everything else, and writes each refusal down as something they tried. A page that
/// asks for one thing more than the list has puts an attempt on record that nobody made.
library;

import 'dart:convert';
import 'dart:io';

/// A name without its points, its hyphens and its capitals: `legal.entities.tax-position` on the
/// list is `legalEntitiesTaxPosition` in the description of the API.
String _plain(String name) => name.toLowerCase().replaceAll(RegExp('[^a-z0-9]'), '');

final _list = [
  for (final name in RegExp(
    r"'((?:auth|notifications|platform|client-errors|exports|legal)\.[a-z0-9.-]+)'",
  ).allMatches(File('../backend/app/Http/Support/AdviserDoors.php').readAsStringSync()))
    name.group(1)!,
];

/// What each address is called, those that name most of it first.
final _addresses = () {
  final paths =
      (jsonDecode(File('../docs/openapi.json').readAsStringSync()) as Map)['paths'] as Map;
  final found = [
    for (final MapEntry(key: path, value: methods) in paths.entries)
      for (final MapEntry(key: method, value: described) in (methods as Map).entries)
        if (described is Map && described['operationId'] != null)
          (
            method: '$method'.toUpperCase(),
            at: RegExp('^${'$path'.replaceAll(RegExp(r'\{[^}]+\}'), '[^/]+')}\$'),
            places: '{'.allMatches('$path').length,
            name: _plain('${described['operationId']}'),
          ),
  ];

  return found..sort((one, other) => one.places.compareTo(other.places));
}();

/// What the server calls an address, as `GET /legal/entities/1/twin`. Null where it has none.
String? nameOnTheServer(String method, String path) => _addresses
    .where((one) => one.method == method && one.at.hasMatch('/api/v1$path'))
    .firstOrNull
    ?.name;

/// Whether the list has the address.
bool answersAdvisers(String method, String path) {
  final name = nameOnTheServer(method, path);
  if (name == null) return false;

  return _list.any(
    // Their own pages are on it as a family.
    (one) => one.endsWith('.') ? name.startsWith(_plain(one)) : name == _plain(one),
  );
}
