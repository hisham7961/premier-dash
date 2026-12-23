/// What several forms of the Legal & Compliance Center offer to choose from.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/legal_view.dart';
import '../models/papers.dart';
import '../models/records.dart';

class LegalChoices {
  const LegalChoices(this._api);

  final ApiClient _api;

  Future<List<Json>> _rows(String path, [Json? query]) async =>
      rowsOf((await _api.get(path, query: query))['data']);

  Future<List<Json>> entities() => _rows('/legal/entities');

  /// The center's own records by a word in them, and the kinds this reader may not search.
  Future<SearchAnswer> search(String term, {int perGroup = 5}) async =>
      SearchAnswer.from(await _api.get('/legal/search', query: {'q': term, 'per_group': perGroup}));

  /// What the registers can be narrowed to.
  Future<ViewChoices> view() async => ViewChoices(await _api.get('/legal/choices/view'));

  /// Countries and the parts of them, as the center has them on record.
  Future<List<Json>> places() => _rows('/legal/jurisdictions');

  Future<List<Json>> authorities(int place) async =>
      rowsOf(mapOf((await _api.get('/legal/jurisdictions/$place'))['data'])['authorities']);

  /// The papers in one entity's archive that go by these words.
  Future<List<Json>> papers(int entity, String words) =>
      _rows('/legal/entities/$entity/documents', {'q': words});

  /// The letters on record with one entity that go by these words.
  Future<List<Json>> letters(int entity, String words) =>
      _rows('/legal/entities/$entity/correspondence', {'q': words, 'per_page': 20});

  /// The duties of one entity that go by these words.
  Future<List<Json>> duties(int entity, String words) =>
      _rows('/legal/obligations', {'legal_entity_id': entity, 'q': words, 'per_page': 20});

  /// Texts of the law somebody has read and accepted.
  Future<List<Json>> acceptedTexts(String words) =>
      _rows('/legal/choices/accepted-texts', {if (words.isNotEmpty) 'search': words});

  /// Who work of one [kind] can be given to, in one legal entity, one company or both. Every form
  /// that names somebody asks here. A piece of work that stands already is named by its number
  /// [task], work on a [letter] is for whoever could open it, and an [area] of compliance can ask
  /// for more than the centre does.
  Future<List<Json>> holders(
    String kind, {
    Object? entity,
    Object? company,
    Object? task,
    Object? letter,
    String? area,
  }) => _rows('/legal/tasks/people', {
    'kind': kind,
    'entity': ?entity,
    'company': ?company,
    'task': ?task,
    'letter': ?letter,
    'area': ?area,
  });
}
