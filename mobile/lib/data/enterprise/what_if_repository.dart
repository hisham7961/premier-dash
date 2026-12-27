/// The questions of the connectivity center, what is tried over them, and what was kept. Trying changes nothing real.
library;

import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// A form of levers: what was typed for the whole and for each part, by the key of the lever. An empty field keeps what
/// the facts say, and nothing is sent of it.
class TriedForm {
  TriedForm({Map<String, String>? whole, List<TriedPart>? parts, this.by = ''})
    : whole = whole ?? {},
      parts = parts ?? [];

  /// Nothing moved yet, or what was moved in the [kept] one that this try goes on from.
  factory TriedForm.of(Json question, {Json? kept}) {
    final before = mapOf(mapOf(kept?['supposed'])['middle']);
    final parts = mapOf(before['parts']);
    final known = rowsOf(question['parts']);
    final keys = {for (final one in known) '${one['key']}'};

    return TriedForm(
      whole: _moved(before['whole']),
      parts: [
        for (final one in known)
          TriedPart(
            '${one['key']}',
            '${one['name']}',
            now: mapOf(one['values']),
            values: _moved(mapOf(parts['${one['key']}'])['values']),
          ),
        for (final MapEntry(:key, :value) in parts.entries)
          if (!keys.contains(key))
            TriedPart(
              key,
              '${mapOf(value)['name']}',
              isOwn: true,
              values: _moved(mapOf(value)['values']),
            ),
      ],
    );
  }

  final Map<String, String> whole;
  final List<TriedPart> parts;
  String by;

  static Map<String, String> _moved(Object? values) => {
    for (final MapEntry(:key, :value) in mapOf(values).entries)
      if (mapOf(value) case final one
          when one['value'] != null && one['value'] != one['was'] && one['by'] != 'usual')
        key: '${one['value']}',
  };

  /// Another part that the facts do not know.
  void add(String name) {
    var at = 1;
    while (parts.any((one) => one.key == 'new$at')) {
      at++;
    }
    parts.add(TriedPart('new$at', name, isOwn: true));
  }

  Json body() => {
    'whole': _said(whole),
    if (parts.any((one) => one.isOwn || _said(one.values).isNotEmpty))
      'parts': [
        for (final one in parts)
          if (one.isOwn || _said(one.values).isNotEmpty)
            {'key': one.key, 'name': one.name, 'values': _said(one.values)},
      ],
    if (by.trim().isNotEmpty) 'by': by.trim(),
  };

  static Map<String, String> _said(Map<String, String> values) => {
    for (final MapEntry(:key, :value) in values.entries)
      if (typedNumber(value) case final said when said.isNotEmpty) key: said,
  };
}

class TriedPart {
  TriedPart(
    this.key,
    this.name, {
    this.isOwn = false,
    this.now = const {},
    Map<String, String>? values,
  }) : values = values ?? {};

  final String key;
  final String name;

  /// Added by a person: no fact says anything of it.
  final bool isOwn;
  final Json now;
  final Map<String, String> values;
}

/// Digits as they are typed on any keyboard, without the marks between thousands.
String typedNumber(String raw) => raw
    .replaceAllMapped(RegExp('[\u0660-\u0669]'), (at) => '${at[0]!.codeUnitAt(0) - 0x0660}')
    .replaceAllMapped(RegExp('[\u06F0-\u06F9]'), (at) => '${at[0]!.codeUnitAt(0) - 0x06F0}')
    .replaceAll('\u066B', '.')
    .replaceAll(RegExp('[\\s,\u066C]'), '');

/// Two to four of the same question can stand beside each other.
bool mayCompare(Set<int> chosen, List<Json> scenarios) {
  final these = scenarios.where((one) => chosen.contains(one['id'])).toList();

  return these.length >= 2 &&
      these.length <= 4 &&
      {for (final one in these) one['model']}.length == 1 &&
      these.every((one) => one['is_open'] == true);
}

class WhatIfModelsRepository {
  const WhatIfModelsRepository(this._desk);

  static const _at = 'views/what-if';

  final EnterpriseDesk _desk;

  /// An act names its companies in what is sent, as a question does beside its address.
  Json _named([Json? body]) => {'companies': _desk.companies.join(','), ...?body};

  Future<Json> _told(Future<Map<String, dynamic>> answer) async => mapOf((await answer)['data']);

  /// The questions there are for this reader, and what was kept.
  Future<Json> all() => _told(_desk.read(_at));

  Future<Json> question(String model, Map<String, dynamic> asked) =>
      _told(_desk.read('$_at/models/$model', asked));

  Future<Json> run(String model, Json body) =>
      _told(_desk.api.post(_desk.at('$_at/models/$model/run'), body: _named(body)));

  Future<Json> keep(Json body) =>
      _told(_desk.api.post(_desk.at('$_at/scenarios'), body: _named(body)));

  Future<Json> scenario(int id) => _told(_desk.read('$_at/scenarios/$id'));

  Future<Json> compare(Iterable<int> ids) =>
      _told(_desk.read('$_at/scenarios/compare', {'ids': ids.toList()}));

  /// Says whether the same comes out of what was kept.
  Future<Json> again(int id) =>
      _told(_desk.api.post(_desk.at('$_at/scenarios/$id/again'), body: _named()));

  Future<void> ask(int id, int company) =>
      _desk.api.post(_desk.at('$_at/scenarios/$id/board'), body: _named({'company': company}));

  Future<void> forget(int id) => _desk.api.delete(_desk.at('$_at/scenarios/$id'), body: _named());
}
