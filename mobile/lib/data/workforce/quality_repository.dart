/// How the work of an office is reviewed and how it turns out: reviews and their verdicts, the rules for them,
/// the measures of every AI employee, and which model is good enough for which work.
library;

import '../../models/json.dart';
import 'workforce_desk.dart';

/// Every word of these answers comes in both languages with the answer. What is not measured is null and is
/// never read as nought.
class QualityRepository {
  const QualityRepository(this._desk);

  final WorkforceDesk _desk;

  int? get office => _desk.office;

  static Future<Map<String, dynamic>> _data(Future<Map<String, dynamic>> answer) async =>
      mapOf((await answer)['data']);

  Future<Map<String, dynamic>> quality() => _data(_desk.read('quality'));

  Future<Map<String, dynamic>> reviews(Map<String, String> narrowed, int page) async {
    final answer = await _desk.read('quality/reviews', {...narrowed, 'page': page});
    final meta = mapOf(answer['meta']);

    return {
      ...answer,
      'meta': {...meta, 'current_page': meta['page'] ?? page},
    };
  }

  Future<Map<String, dynamic>> review(int id) => _data(_desk.read('quality/reviews/$id'));

  /// A verdict is given to the result that was read: its fingerprint and the state of the review go with it.
  Future<void> give(Map<String, dynamic> review, Map<String, dynamic> verdict) => _desk.post(
    'quality/reviews/${review['id']}/give',
    {...verdict, 'seen': review['lock_version'], 'digest': review['digest']},
  );

  Future<void> setAside(Map<String, dynamic> review, List<String> checks, String why) => _desk.post(
    'quality/reviews/${review['id']}/set-aside',
    {'checks': checks, 'why': why, 'seen': review['lock_version']},
  );

  Future<Map<String, dynamic>> rules() => _data(_desk.read('quality/rules'));

  Future<void> change(Map<String, dynamic> rules, {required String why, required Object? seen}) =>
      _desk.put('quality/rules', {'rules': rules, 'why': why, 'seen': seen});

  Future<Map<String, dynamic>> performance(String? days) =>
      _data(_desk.read('performance', {'days': ?days}));

  Future<Map<String, dynamic>> performanceOf(int deployment, Map<String, String> asked) =>
      _data(_desk.read('performance/$deployment', asked));

  Future<Map<String, dynamic>> advice() => _desk.read('quality/advice');

  /// One of them, with what the form it means has in it and the note that goes back once that form was sent.
  Future<Map<String, dynamic>> adviceOf(String key) => _data(_desk.read('quality/advice/$key'));

  /// With [done], that one as well where it is older than the last ones.
  Future<Map<String, dynamic>> whatWasCarriedOut({int? done}) =>
      _desk.read('quality/advice/carried-out', done == null ? null : {'done': '$done'});

  Future<void> carriedOut(String note) => _desk.post('quality/advice/carried-out', {'note': note});

  Future<Map<String, dynamic>> models() => _desk.read('quality/models');
}

/// What several offices could share, at the desk of the center.
Future<Map<String, dynamic>> whatOfficesCouldShare(WorkforceDesk center) =>
    center.read('advice/sharing');
