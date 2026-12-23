/// What a policy of a group says: the currency, the rate each kind of figure takes and whose rates
/// those are, and how years that end apart and other owners are treated.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../legal/paper_pieces.dart' show Fact;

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

    return SectionCard(
      title: strings('consolidation.tabs.${GroupPart.policies.name}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Fact(word('currency'), isolated('${policy['currency']}')),
          for (final key in _said)
            Fact(
              word(key),
              asCell(strings, policy[key]),
              // What nobody stated comes with a word that says so.
              quiet: codeOf(policy[key]) == 'none',
              note: switch (mapOrNull(policy['rate_company'])) {
                final company? when key == 'rate_source' => named(company['name']),
                _ => null,
              },
            ),
        ],
      ),
    );
  }
}
