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
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show figureNotes;
import 'expansion_words.dart' show dayOf;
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

    final day = costs['converted_on'];

    return Tile(
      title: strings('cashFlow.legal.title'),
      about: strings('cashFlow.legal.subtitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          EntryRow(
            name: strings('cashFlow.legal.total'),
            figure: Figure(Metric.from(costs['in_window']), size: FigureSize.head),
          ),
          ShortList([for (final one in items) _Cost(one, opens('${one['page'] ?? ''}'))], first: 4),
          ...remarksOf(context, [
            if (isConverted) strings('cashFlow.supposed.rate', {'date': dayOf(strings, day)}),
            ...said,
          ]),
        ],
      ),
    );
  }
}

/// One cost: whose, until when, and how much. What the statement counts of it is said where that is another amount.
class _Cost extends StatelessWidget {
  const _Cost(this.one, this.onTap);

  final Json one;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amount = Metric.from(one['amount']);
    final counted = Metric.from(one['counted']);
    // One nobody recorded a day for is owed all the same, and stands in no balance.
    final day = one['on'] == null ? strings('legal.risk.noDeadline') : dayOf(strings, one['on']);
    final entity = inLanguage(strings, one['entity'], one['entity_ar']);
    final isPast = one['placement'] == 'before_the_statement_begins';
    final isApart =
        !counted.isAvailable || counted.raw != amount.raw || counted.currency != amount.currency;

    return EntryRow(
      name: inLanguage(strings, one['label'], one['label_ar']) ?? '',
      about: entity == null || entity.isEmpty ? null : entity,
      figure: Figure(amount),
      onTap: onTap,
      beneath: Padding(
        padding: const EdgeInsets.only(top: Space.one),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            NewsMark(
              one['on'] == null
                  ? day
                  : '${strings('cashFlow.tax.due')} '
                        '${isPast ? strings('cashFlow.supposed.before', {'date': day}) : day}',
              news: isPast ? News.critical : News.calm,
              isQuiet: true,
            ),
            if (isApart)
              Wrap(
                spacing: Space.two,
                children: [
                  Text(strings('cashFlow.tax.counted'), style: context.type.bodySmall),
                  if (counted.isAvailable)
                    Figure(counted, style: context.type.bodySmall)
                  else
                    Text(strings('cashFlow.supposed.notCounted'), style: context.type.bodySmall),
                ],
              ),
            ...remarksOf(context, [
              // An amount that is missing brings its own reason.
              if (!amount.isAvailable)
                for (final note in figureNotes([('', amount)], strings)) note.text,
              if (one['standing'] != 'owed') strings('cashFlow.legal.standing.${one['standing']}'),
            ]),
          ],
        ),
      ),
    );
  }
}
