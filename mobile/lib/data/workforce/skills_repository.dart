/// The library of what an employee can do, as it stands in an office, and what whoever governs does with it.
///
/// Nobody runs a skill from here: an employee who has it uses it inside work.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import 'workforce_desk.dart';

class SkillsRepository {
  SkillsRepository(this._desk) : _center = WorkforceDesk.ofTheCenter(_desk.api);

  final WorkforceDesk _desk;

  /// A review holds for every office at once.
  final WorkforceDesk _center;

  static Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// `{skills, counts, departments}`: every skill with how it stands here for this reader.
  Future<Json> here() => _data(_desk.read('skills'));
  Future<Json> skill(String key) => _data(_desk.read('skills/$key'));

  /// The same skill as the library keeps it: its check, its versions and what this reader may decide.
  Future<Json> inTheLibrary(String key) => _data(_center.read('skills/$key'));

  /// What is not on, for whoever governs.
  Future<List<Json>> toReview() async =>
      rowsOf((await _data(_center.read('skills/reviews')))['skills']);

  /// Puts them on in the version and the state that were read. All of them or none.
  Future<void> putOn(List<Json> skills, String note) => _center.post('skills/reviews', {
    'skills': [
      for (final one in skills)
        {'key': one['key'], 'version': one['version'], 'seen': ?one['seen']},
    ],
    'note': note,
  });

  Future<void> turnOff(String key, String reason) =>
      _center.post('skills/$key/off', {'reason': reason});
}
