/// What a policy of a group says: the currency, the rate each kind of figure takes and whose rates
/// those are, and how years that end apart and other owners are treated.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;

class PolicyFacts extends StatelessWidget {
  const PolicyFacts(this.policy, {super.key});

  final Json policy;

  static const _said = [
    'balances_rate',
    'flows_rate',
    'equity_rate',
    'rate_source',
    'period_alignment',
    'minority_method',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.policy.$key');

    return Tile(
      title: strings('consolidation.tabs.${GroupPart.policies.name}'),
      child: Pairs([
        (word('currency'), isolated('${policy['currency']}')),
        for (final key in _said)
          (
            word(key),
            together(strings, [
              asCell(strings, policy[key]),
              if (mapOrNull(policy['rate_company']) case final company? when key == 'rate_source')
                named(company['name']),
            ]),
          ),
      ]),
    );
  }
}
