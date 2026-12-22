/// A scenario of the simulator laid beside the bills of the cash-flow statement: what it would have
/// the business pay, on which day, and what of it this statement counts.
///
/// What is counted is in the balances with assumptions and in no other. A payment without a day is
/// listed with the reason it has none.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'expansion_words.dart' show dayOf, wordsOf;
import 'paper_pieces.dart';
import 'scenario_words.dart' show sayOnce;

class ScenarioPayments extends StatelessWidget {
  const ScenarioPayments(
    this.supposed, {
    super.key,
    required this.said,
    required this.currency,
    required this.onLeave,
  });

  /// `inputs.legal_scenario` of a statement.
  final Json supposed;

  /// What the server says of it, in the reader's language.
  final List<String> said;

  /// The statement's.
  final String? currency;

  /// Shows the statement without it.
  final VoidCallback onLeave;

  static bool _counts(Json one) => one['placement'] == 'in_window';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final items = rowsOf(supposed['items']);
    final inWindow = items.where(_counts).toList();
    final isConverted = inWindow.any(
      (one) => (Metric.from(one['amount']).currency ?? currency) != currency,
    );
    final isARange = inWindow.any((one) => one['counted_at_the_top_of_its_range'] == true);
    String what(Json one) => wordsOf(strings, one, 'label') ?? '';

    final notes = [
      ...sayOnce(strings, [
        for (final one in items)
          if (one['on'] == null) (what(one), wordsOf(strings, one, 'why_undated')),
      ]),
      if (isARange) strings('cashFlow.supposed.highest'),
      if (isConverted)
        strings('cashFlow.supposed.rate', {'date': dayOf(strings, supposed['converted_on'])}),
    ];

    return SupposedFigures(
      child: Panel(
        title: written('${supposed['name']}'),
        note: strings('cashFlow.supposed.subtitle'),
        rows: [
          PanelRow(
            children: [
              if (inWindow.isNotEmpty)
                FigureRow(
                  start: Text(
                    strings('cashFlow.supposed.total'),
                    style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  end: MetricText(Metric.from(supposed['expected_out']), strong: true),
                ),
              for (final sentence in said) ProseText(sentence, style: theme.textTheme.bodySmall),
            ],
          ),
          // Whoever comes here comes from the scenario, which lists them, for the balances below.
          if (items.isNotEmpty)
            FoldedPart(
              title: strings('legal.scenario.costs'),
              said: inWindow.length == items.length
                  ? null
                  : strings('cashFlow.supposed.countedOf', {
                      'counted': '${inWindow.length}',
                      'all': '${items.length}',
                    }),
              children: [
                for (final one in items)
                  // The amount supposed and the amount counted are two figures only where a rate or
                  // a range parts them.
                  _Payment(one, what: what(one), isApart: isConverted || isARange),
                for (final note in notes)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: ProseText(note, style: theme.textTheme.bodySmall),
                  ),
              ],
            ),
        ],
        foot: LinkText(strings('cashFlow.supposed.leave'), onTap: onLeave),
      ),
    );
  }
}

class _Payment extends StatelessWidget {
  const _Payment(this.one, {required this.what, required this.isApart});

  final Json one;
  final String what;
  final bool isApart;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final day = {'date': dayOf(strings, one['on'])};

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          FigureRow(
            start: Text(written(what), style: theme.textTheme.bodyLarge),
            end: MetricText(Metric.from(one['amount'])),
          ),
          Text(switch (one['placement']) {
            _ when one['on'] == null => strings('legal.scenario.noDate'),
            'beyond_the_horizon' => strings('cashFlow.supposed.after', day),
            'before_the_statement_begins' => strings('cashFlow.supposed.before', day),
            _ => day['date']!,
          }, style: theme.textTheme.bodySmall),
          if (isApart)
            FigureRow(
              start: Text(strings('cashFlow.supposed.counted'), style: theme.textTheme.bodyMedium),
              end: ScenarioPayments._counts(one)
                  ? MetricText(Metric.from(one['counted']))
                  : Text(
                      strings('cashFlow.supposed.notCounted'),
                      style: theme.textTheme.bodyMedium,
                    ),
            ),
        ],
      ),
    );
  }
}

/// Why a scenario could not be laid beside the bills. The statement without it is one press away and
/// never shown in its place, where it would read as the scenario's own.
class ScenarioNotLaidIn extends StatelessWidget {
  const ScenarioNotLaidIn(this.cause, {super.key, required this.onLeave});

  final ApiException cause;
  final VoidCallback onLeave;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        NoteBox(
          tone: Urgency.warning,
          title: strings('cashFlow.supposed.cannot'),
          lines: cause.status == 404
              ? [strings('cashFlow.supposed.gone')]
              : refusalsOf(strings, cause),
          action: LinkText(strings('cashFlow.supposed.without'), onTap: onLeave),
        ),
      ],
    );
  }
}
