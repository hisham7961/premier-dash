/// A scenario of the simulator laid beside the bills of the cash-flow statement: what it would have
/// the business pay, on which day, and what of it this statement counts.
///
/// What is counted is in the balances with assumptions and in no other. What is in none of them has a
/// line of its own with its amount and the reason: a payment without a day, and whatever the scenario
/// is about and says no payment for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show ProseText, written;
import '../../widgets/supposed_figures.dart';
import 'act_sheet.dart';
import 'expansion_words.dart' show dayOf, wordsOf;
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
    final items = [
      ...rowsOf(supposed['items']),
      for (final part in rowsOf(supposed['left_out']))
        {
          ...part,
          'placement': 'left_out',
          'why_undated': part['why'],
          'why_undated_ar': part['why_ar'],
        },
    ];
    final inWindow = items.where(_counts).toList();
    final isConverted = inWindow.any(
      (one) => (Metric.from(one['amount']).currency ?? currency) != currency,
    );
    final isARange = inWindow.any((one) => one['counted_at_the_top_of_its_range'] == true);
    // The amount supposed and the amount counted are two figures where a rate, a range or a part of a
    // year parts them, and where a line that is not counted stands beside one that is.
    final isApart =
        isConverted ||
        isARange ||
        inWindow.any((one) => one['every'] != null) ||
        (inWindow.isNotEmpty && inWindow.length < items.length);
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
      child: Tile(
        title: written('${supposed['name']}'),
        about: strings('cashFlow.supposed.subtitle'),
        matter: (hues) => hues.sky,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (inWindow.isNotEmpty)
              EntryRow(
                name: strings('cashFlow.supposed.total'),
                figure: Figure(Metric.from(supposed['expected_out']), size: FigureSize.head),
              ),
            for (final sentence in said) ProseText(sentence, style: context.type.bodySmall),
            // Whoever comes here comes from the scenario, which lists them, for the balances below.
            if (items.isNotEmpty)
              FoldRow(
                name: strings('legal.scenario.costs'),
                about: inWindow.length == items.length
                    ? null
                    : strings('cashFlow.supposed.countedOf', {
                        'counted': '${inWindow.length}',
                        'all': '${items.length}',
                      }),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    ShortList([
                      for (final one in items) _Payment(one, what: what(one), isApart: isApart),
                    ]),
                    for (final note in notes) ProseText(note, style: context.type.bodySmall),
                  ],
                ),
              ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('cashFlow.supposed.leave'),
                kind: ActKind.plain,
                sign: Signs.close,
                onPressed: onLeave,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Payment extends StatelessWidget {
  const _Payment(this.one, {required this.what, required this.isApart});

  final Json one;
  final String what;

  /// Whether what is supposed and what is counted are two figures.
  final bool isApart;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final day = {'date': dayOf(strings, one['on'])};

    return EntryRow(
      name: written(what),
      about: switch (one['placement']) {
        _ when one['on'] == null => strings('legal.scenario.noDate'),
        'beyond_the_horizon' => strings('cashFlow.supposed.after', day),
        'before_the_statement_begins' => strings('cashFlow.supposed.before', day),
        _ when one['every'] != null => strings('cashFlow.supposed.every.${one['every']}', {
          ...day,
          'times': strings.plural('cashFlow.supposed.times', (one['times'] as num?)?.toInt() ?? 0),
        }),
        _ => day['date']!,
      },
      figure: Figure(Metric.from(one['amount'])),
      beneath: !isApart
          ? null
          : Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: Space.three,
              children: ScenarioPayments._counts(one)
                  ? [
                      Text(strings('cashFlow.supposed.counted'), style: context.type.bodySmall),
                      Figure(Metric.from(one['counted']), size: FigureSize.dense),
                    ]
                  : [
                      Text(
                        strings('cashFlow.supposed.notCounted'),
                        style: context.type.bodySmall?.copyWith(color: context.shades.text3),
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

    return PageBody(
      pieces: [
        Tile(
          title: strings('cashFlow.supposed.cannot'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              for (final line
                  in cause.status == 404
                      ? [strings('cashFlow.supposed.gone')]
                      : refusalsOf(strings, cause))
                ProseText(line, style: context.type.bodyMedium),
              Act(
                strings('cashFlow.supposed.without'),
                kind: ActKind.main,
                isWide: true,
                onPressed: onLeave,
              ),
            ],
          ),
        ),
      ],
    );
  }
}
