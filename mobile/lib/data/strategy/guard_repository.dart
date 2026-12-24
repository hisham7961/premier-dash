import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The guardians of a company, what they found, what is done about it and what was forecast.
class GuardRepository {
  const GuardRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _data(String path) async => mapOf((await _desk.read(path))['data']);

  /// Every guardian, what is open, and how the data stand they look at.
  Future<Json> standing() => _data('guard');

  Future<Json> guardian(String key) => _data('guard/guardians/$key');

  /// Who may be told of what a guardian finds.
  Future<List<Json>> peopleOf(String key) async =>
      rowsOf((await _desk.read('guard/guardians/$key/people'))['data']);

  Future<void> look(String key) => _desk.post('guard/guardians/$key/look');

  /// Holds at once. Only what was changed is sent.
  Future<void> set(String key, Json changed) => _desk.put('guard/guardians/$key', changed);

  /// Asks for the change the center suggested. It holds once it is approved.
  Future<void> adopt(String key, Object? suggestion, String because) => _desk.post(
    'guard/guardians/$key/proposals',
    {'suggestion_id': suggestion, 'because': because},
  );

  Future<void> dismiss(Object? suggestion) => _desk.post('guard/proposals/$suggestion/dismiss');

  Future<Json> incidents(Map<String, String> filters, int page) =>
      _desk.read('guard/incidents', {...filters, 'page': page});

  Future<Json> incident(int id) => _data('guard/incidents/$id');

  /// The figure behind it, month by month. Null where none is followed.
  Future<Json?> course(int id) async =>
      mapOrNull((await _desk.read('guard/incidents/$id/course'))['data']);

  /// Who may be given it: only those who may see all it rests on.
  Future<List<Json>> peopleFor(int id) async =>
      rowsOf((await _desk.read('guard/incidents/$id/people'))['data']);

  /// `take`, `snooze`, `mute`, `wake`, `close` or `judge`.
  Future<void> onIncident(int id, String how, [Json? body]) =>
      _desk.post('guard/incidents/$id/$how', body);

  Future<Json> remedies(Map<String, String> filters, int page) =>
      _desk.read('guard/remedies', {...filters, 'page': page});

  /// `choose`, `start`, `done` or `drop`.
  Future<void> onRemedy(Object? id, String how, [Json? body]) =>
      _desk.post('guard/remedies/$id/$how', body);

  /// What somebody says a way costs: `{amount, currency, every, basis, from, on, holds_until}`.
  Future<void> sayCost(Object? way, Json cost) => _desk.put('guard/remedies/$way/cost', cost);

  Future<void> takeCostBack(Object? way) => _desk.delete('guard/remedies/$way/cost');

  Future<Json> forecasts() => _data('guard/forecasts');
}
