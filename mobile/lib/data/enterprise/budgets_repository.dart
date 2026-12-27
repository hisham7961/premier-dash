import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// The budgets of a company with all their versions. One person writes one, and it holds once another approved it.
class BudgetsRepository {
  const BudgetsRepository(this._desk);

  final EnterpriseDesk _desk;

  /// Each in `data`, and in `meta` those without a version and whether the reader may plan.
  Future<Json> all() => _desk.read('budgets');

  Future<Json> one(int id) => _desk.read('budgets/$id');

  /// What one can be about. Asked with a figure and a part, the members of that part as well.
  Future<Json> choices([Json about = const {}]) => _desk.read('budgets/choices', {
    for (final key in const ['measure', 'scope', 'dimension', 'books'])
      if (about[key] != null) key: about[key],
  });

  Future<Json> write(Json said) => _desk.post('budgets', said);

  Future<void> change(int id, Json said) => _desk.put('budgets/$id', said);

  Future<void> ask(int id, int seen) => _desk.post('budgets/$id/ask', {'lock_version': seen});

  /// Where an approved one is going, in the parts a view is made of, and the periods that may be written by hand.
  Future<Json> goesTo(int id) => _desk.read('budgets/$id/outlooks');

  Future<Json> keep(int id, Json said) => _desk.post('budgets/$id/outlooks', said);

  Future<void> throwAway(int id, int seen) => _desk.delete('budgets/$id', {'lock_version': seen});
}
