/// The last answers of the pages that say how the house stands, for a phone that is out of reach.
///
/// They are kept in memory for whoever is signed in and nowhere else, and only while the server has nothing to
/// say about them: a refusal, or an address that is no longer there, takes its answer away.
library;

import '../../core/api_client.dart';
import '../../models/json.dart';

class LastAnswers {
  final _kept = <String, ({Map<String, dynamic> answer, DateTime at})>{};
  int _reader = 0;

  /// The clock of this phone. It alone says how long ago an answer came.
  static DateTime Function() now = DateTime.now;

  /// What the server says now or, where it cannot be reached, what it said last with `heard_at`.
  Future<Map<String, dynamic>> ask(
    String key,
    Future<Map<String, dynamic>> Function() question,
  ) async {
    final reader = _reader;
    try {
      final answer = await question();
      // An answer that was on its way while somebody else signed in is not theirs.
      if (reader == _reader) _kept[key] = (answer: answer, at: now());

      return answer;
    } on ApiException catch (cause) {
      final last = _kept[key];
      if (!cause.isOffline) {
        if (const {401, 403, 404, 410}.contains(cause.status)) _kept.remove(key);
        rethrow;
      }
      if (last == null || reader != _reader) rethrow;

      return {...last.answer, _heardAt: last.at.toIso8601String()};
    }
  }

  /// Takes away the answers that show what their reader may see no longer.
  void drop(bool Function(String key, Map<String, dynamic> answer) isGone) =>
      _kept.removeWhere((key, one) => isGone(key, one.answer));

  void forget() {
    _reader++;
    _kept.clear();
  }

  static const _heardAt = 'heard_at_of_the_phone';

  /// The record in an answer, which is as old as the answer.
  static Map<String, dynamic> recordOf(Map<String, dynamic> answer) => {
    ...mapOf(answer['data']),
    _heardAt: ?answer[_heardAt],
  };

  /// Since when an answer is what was said last and not what is so now. Null for one that is new.
  static DateTime? heardAt(Object? answer) =>
      DateTime.tryParse('${mapOrNull(answer)?[_heardAt] ?? ''}');
}
