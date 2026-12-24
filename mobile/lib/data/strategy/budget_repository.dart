import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// What research may take and cost, of one company or of several beside one another.
class BudgetRepository {
  const BudgetRepository(this._desk);

  final StrategyDesk _desk;

  /// What holds for every company together is asked of the installation.
  StrategyDesk get _center => StrategyDesk.ofTheCenter(_desk.api);

  Future<Json> budget() async => mapOf((await _desk.read('budget'))['data']);

  /// Of a group: a row for each company, never added up.
  Future<List<Json>> beside() async => rowsOf((await _desk.read('budget'))['data']);

  /// `approve`, `refuse`, `withdraw` or `end`. What waits is answered as it was read, by its fingerprint.
  Future<void> answer(Json budget, String how, {String? note}) => _desk.post(
    'budgets/${budget['id']}/$how',
    {'note': ?note, 'digest': ?mapOf(budget['approval'])['digest']},
  );

  /// `research` or `reading`; null lets it go on.
  Future<void> pause(String? what, {String? because}) =>
      _desk.put('research-pause', {'what': what, 'because': ?because});

  /// `{free_limits, pause, ceilings, may}`.
  Future<Json> everyCompany() async => mapOf((await _center.read('research'))['data']);

  Future<void> pauseEveryCompany(String? what, {String? because}) =>
      _center.put('research/pause', {'what': what, 'because': ?because});

  /// Which model is asked first for each kind of work, and what the benchmark proposes.
  Future<List<Json>> advice() async => rowsOf((await _desk.api.get('/ai/profiles/advice'))['data']);

  Future<void> askFirst(Object? profile, Object? model) =>
      _desk.api.post('/ai/profiles/$profile/advice', body: {'model_id': model});
}
