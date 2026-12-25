import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The strategy adviser of one company: how it stands, what it did day by day, its mandate, and the workspace
/// where it is asked. The rights are the server's, and every answer says what this reader may do.
class OfficerRepository {
  const OfficerRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _read(String path) async => mapOf((await _desk.read(path))['data']);

  /// `{state, pause, limit_reached, mandate, is_usual, terms, proposed, lists, today, may, choices}`.
  Future<Json> officer() => _read('officer');

  /// Its days, the last one first.
  Future<Json> days(int page) => _desk.read('officer/runs', {'page': page, 'per_page': 10});

  /// One day with each piece of work, and whether this reader may answer what waits there for a yes.
  Future<({Json run, bool mayAnswer})> day(int run) async {
    final day = await _read('officer/runs/$run');
    final asks = rowsOf(day['steps']).any((one) => mapOf(one['state'])['key'] == 'waits_for_a_yes');

    return (run: day, mayAnswer: asks && mapOf((await officer())['may'])['answer_steps'] == true);
  }

  Future<void> answerStep(Object? step, {required bool yes}) =>
      _desk.post('officer/steps/$step/answer', {'yes': yes});

  /// Holds at once, also for what waits in line. Without a last day it rests until somebody lets it go on.
  Future<void> pause({String? until, String? because}) =>
      _desk.post('officer/pause', {'until': ?until, 'because': ?because});

  /// The mandate ends with it.
  Future<void> stop({String? because}) => _desk.post('officer/stop', {'because': ?because});

  Future<void> resume() => _desk.post('officer/resume');

  /// The newest first.
  Future<List<Json>> mandates() async => rowsOf((await _desk.read('officer/mandates'))['data']);

  /// One mandate, and the adviser with it where it is the one in force: how it stands is said beside its words.
  Future<({Json one, Json? officer})> mandateAndItsAdviser(int id) async {
    final one = await _read('officer/mandates/$id');
    final isInForce = mapOf(one['state'])['key'] == 'in_force';

    return (one: one, officer: isInForce ? await officer() : null);
  }

  /// `approve` or `refuse`: what was read, by its fingerprint.
  Future<void> answerMandate(Json mandate, String how, {String? note}) => _desk.post(
    'officer/mandates/${mandate['id']}/$how',
    {'digest': mapOf(mandate['approval'])['digest'], 'note': ?note},
  );

  Future<void> takeBack(Json mandate) => _desk.post('officer/mandates/${mandate['id']}/withdraw');

  /// `{company, subject, in_view, may_ask, why_not, questions, kinds}`.
  Future<Json> workspace() => _read('officer/workspace');
}
