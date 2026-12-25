/// What an office remembers, what one person wishes for themselves, and what every office may be told.
///
/// Whether something still holds, whether it is out of date and what may be done with it come with each
/// record. Taking words away reaches everything that was made from them, which the record names.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import 'workforce_desk.dart';

class MemoryRepository {
  const MemoryRepository(this._desk);

  final WorkforceDesk _desk;

  static Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// One page of what is kept, with what the reader may do and how much stands on each layer in `meta`.
  Future<Json> kept(Map<String, String> filters, int page) =>
      _desk.read('knowledge', {...filters, 'page': page});
  Future<Json> item(int id) => _data(_desk.read('knowledge/$id'));
  Future<void> add(Json said) => _desk.post('knowledge', said);
  Future<void> correct(int id, Json said) => _desk.post('knowledge/$id/corrections', said);
  Future<void> decide(int id, Json said) => _desk.post('knowledge/$id/decision', said);
  Future<void> end(int id, String why) => _desk.post('knowledge/$id/end', {'why': why});

  /// The words go, and with them former versions and what was made from them.
  Future<void> forget(int id, String why) => _desk.post('knowledge/$id/forget', {'why': why});
  Future<void> hold(int id, {required bool on, String? why}) =>
      _desk.put('knowledge/$id/hold', {'on': on, 'why': ?why});

  /// Everything open to the reader about a question, records first.
  Future<List<Json>> known(String about, {String? layer, String? since}) async => rowsOf(
    (await _desk.read('knowledge/known', {
      'about': about,
      if (layer != null) 'layers': [layer],
      'not_before': ?since,
    }))['data'],
  );

  /// What would be told, to oneself or to an employee. Looking sends nothing.
  Future<Json> preview(String about, {int? employee, String? language}) => _data(
    _desk.read('knowledge/preview', {
      'about': about,
      'deployment_id': ?employee,
      'language': ?language,
    }),
  );

  Future<Json> reads(Map<String, String> filters, int page) =>
      _desk.read('knowledge/reads', {...filters, 'page': page});
  Future<List<Json>> terms() async => rowsOf((await _desk.read('knowledge/terms'))['data']);
  Future<void> agree(Json said) => _desk.put('knowledge/terms', said);
}

/// What one person wishes for themselves, in every office or in one.
class PreferencesRepository {
  const PreferencesRepository(this._mine);

  final WorkforceDesk _mine;

  /// `{data, meta: {kinds, one_of, at_most}}`.
  Future<Json> all() => _mine.read('preferences');

  /// [office] is always said: null means every one of them.
  Future<void> say({int? id, required String kind, required String text, required int? office}) {
    final said = {'kind': kind, 'text': text, 'office_id': office};

    return id == null ? _mine.post('preferences', said) : _mine.put('preferences/$id', said);
  }

  Future<void> drop(int id) => _mine.delete('preferences/$id');
}

/// Public law, concepts, observations and templates that every office may be told.
class PublicKnowledgeRepository {
  const PublicKnowledgeRepository(this._center);

  final WorkforceDesk _center;

  Future<Json> list(Map<String, String> filters, int page) =>
      _center.read('public-knowledge', {...filters, 'page': page});
  Future<void> propose(Json said) => _center.post('public-knowledge', said);
  Future<void> decide(int id, {required bool agrees}) =>
      _center.post('public-knowledge/$id/decision', {'agrees': agrees});
  Future<void> withdraw(int id) => _center.post('public-knowledge/$id/withdraw');
}
