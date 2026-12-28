import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// What a company says of its projects: the plans they are measured against, and whose costs are. Nothing is
/// changed at a provider by it.
class TechnologyRepository {
  const TechnologyRepository(this._desk);

  final EnterpriseDesk _desk;

  /// Each in `data`, and in `meta` what one can be about and whether the reader may propose.
  Future<Json> plans() => _desk.read('project-plans');

  Future<Json> plan(int id) => _desk.read('project-plans/$id');

  Future<Json> costRules() => _desk.read('cost-rules');

  Future<void> proposePlan(Json plan) => _desk.post('project-plans', plan);

  Future<void> endPlan(Object id) => _desk.post('project-plans/$id/end');

  Future<void> saySeen(Object plan, Object item, String how) =>
      _desk.post('project-plans/$plan/items/$item/seen', {'how': how});

  Future<void> proposeCostRule(Json rule) => _desk.post('cost-rules', rule);

  Future<void> endCostRule(Object id) => _desk.post('cost-rules/$id/end');
}
