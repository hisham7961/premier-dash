/// The legal costs a cash-flow statement knows of: an adviser's fee, a renewal, a court fee somebody
/// agreed to and has not paid, and a fine an authority set that is still to be paid.
///
/// They are on no bill, so they are counted with the assumptions. One that is listed and not counted
/// says why.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart' show figureNotes;
import 'expansion_words.dart' show dayOf;
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class LegalPayments extends StatelessWidget {
  const LegalPayments(this.costs, {super.key, required this.said, required this.opens});

  /// `inputs.legal_costs` of a statement.
  final Json costs;

  /// What the server says of them, in the reader's language.
  final List<String> said;

  /// Opens the register one is written in, or null where this reader has no part in it.
  final VoidCallback? Function(String? link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final items = rowsOf(costs['items']);
    final isConverted = items.any(
      (one) =>
          Metric.from(one['counted']).isAvailable &&
          Metric.from(one['counted']).currency != Metric.from(one['amount']).currency,
    );

    return Panel(
      title: strings('cashFlow.legal.title'),
      note: strings('cashFlow.legal.subtitle'),
      rows: [
        PanelRow(
          children: [
            AmountLine(
              strings('cashFlow.legal.total'),
              Metric.from(costs['in_window']),
              strong: true,
            ),
          ],
        ),
        for (final one in items) _Cost(one, opens('${one['page'] ?? ''}')),
        if (said.isNotEmpty || isConverted)
          PanelRow(
            children: remarksOf(context, [
              if (isConverted)
                strings('cashFlow.supposed.rate', {'date': dayOf(strings, costs['converted_on'])}),
              ...said,
            ]),
          ),
      ],
    );
  }
}

class _Cost extends StatelessWidget {
  const _Cost(this.one, this.onTap);

  final Json one;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amount = Metric.from(one['amount']);
    // One nobody recorded a day for is owed all the same, and stands in no balance.
    final day = one['on'] == null ? strings('legal.risk.noDeadline') : dayOf(strings, one['on']);
    final entity = inLanguage(strings, one['entity'], one['entity_ar']);

    return RecordRow(
      title: inLanguage(strings, one['label'], one['label_ar']) ?? '',
      lines: [if (entity != null && entity.isNotEmpty) entity],
      onTap: onTap,
      children: [
        Fact(
          strings('cashFlow.tax.due'),
          one['placement'] == 'before_the_statement_begins'
              ? strings('cashFlow.supposed.before', {'date': day})
              : day,
        ),
        AmountLine(strings('cashFlow.tax.amount'), amount),
        AmountLine(
          strings('cashFlow.tax.counted'),
          Metric.from(one['counted']),
          instead: strings('cashFlow.supposed.notCounted'),
        ),
        ...remarksOf(context, [
          // An amount that is missing brings its own reason.
          if (!amount.isAvailable)
            for (final note in figureNotes([('', amount)], strings)) note.text,
          if (one['standing'] != 'owed') strings('cashFlow.legal.standing.${one['standing']}'),
        ]),
      ],
    );
  }
}
