/// The views of the center somebody kept for themselves, of one company.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../center/kept_views.dart';
import 'strategy_links.dart';
import 'strategy_modules.dart';

class SavedViews extends StatelessWidget {
  const SavedViews({
    super.key,
    required this.module,
    required this.auth,
    required this.filters,
    required this.company,
    required this.several,
  });

  final StrategyModule module;
  final AuthController auth;
  final FiltersController filters;
  final int company;

  /// Several companies are in view, and a view belongs to one.
  final bool several;

  /// The page of one record is no list that somebody narrowed.
  bool get _mayKeep => !several && !module.address.contains(':');

  Future<void> Function()? _to(BuildContext context, Map<String, dynamic> view) {
    final module = strategyModule('${view['page']}');
    if (module == null) return null;

    return strategyLink(
      context,
      '${Uri(path: module.address, queryParameters: {'entity': '$company', for (final MapEntry(:key, :value) in mapOf(view['view']).entries) key: '$value'})}',
      auth: auth,
      filters: filters,
    );
  }

  @override
  Widget build(BuildContext context) {
    final repository = StrategyViewRepository(StrategyDesk.ofCompany(auth.api, company));

    return KeptViews(
      words: 'strategy.web.saved',
      load: repository.views,
      drop: repository.drop,
      nameOf: (page) => strategyModule(page)?.label,
      to: _to,
      note: several ? 'notHere' : 'note',
      keep: _mayKeep
          ? (name) => repository.keep(
              name: name,
              page: module.page,
              view: filters.strategy.inAddress(module.takes),
            )
          : null,
    );
  }
}
