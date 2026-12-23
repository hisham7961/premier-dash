/// The tax a cash-flow statement knows of: what each authority is owed, for which period, on which
/// day, and what of it the statement counts.
///
/// A return that was handed in and an assessment are commitments. What the rules work out for a
/// period with neither is counted with the assumptions and in no other balance. Each says whether it
/// is on record or estimated, and one that is listed and not counted says why, so that nothing is
/// taken for counted twice.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart' show figureNotes;
import 'expansion_words.dart' show dayOf;
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class TaxPayments extends StatelessWidget {
  const TaxPayments(this.taxes, {super.key, required this.said, this.onOpen});

  /// `inputs.taxes` of a statement.
  final Json taxes;

  /// What the server says of them, in the reader's language.
  final List<String> said;

  /// Opens the ledger these are kept in. Null for a reader who has no part in it.
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final items = rowsOf(taxes['items']);
    final isConverted = items.any(
      (one) =>
          one['counted'] != null &&
          Metric.from(one['counted']).currency != Metric.from(one['amount']).currency,
    );
    Metric total(String of) => Metric.from(mapOf(taxes[of])['in_window']);

    return Panel(
      title: strings('cashFlow.tax.title'),
      note: strings('cashFlow.tax.subtitle'),
      rows: [
        PanelRow(
          children: [
            AmountLine(strings('cashFlow.tax.filed'), total('filed'), strong: true),
            AmountLine(strings('cashFlow.tax.workedOut'), total('worked_out'), strong: true),
          ],
        ),
        for (final one in items) _Tax(one),
        if (said.isNotEmpty || isConverted)
          PanelRow(
            children: remarksOf(context, [
              if (isConverted)
                strings('cashFlow.supposed.rate', {'date': dayOf(strings, taxes['converted_on'])}),
              ...said,
            ]),
          ),
      ],
      foot: onOpen == null ? null : LinkText(strings('legal.taxWork.openLedger'), onTap: onOpen!),
    );
  }
}

/// One tax of one period: a tax is here once for each period it is owed for.
class _Tax extends StatelessWidget {
  const _Tax(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final period = mapOf(one['period']);
    final amount = Metric.from(one['amount']);
    final day = {'date': dayOf(strings, one['on'])};
    String called(String name) => inLanguage(strings, one[name], one['${name}_ar']) ?? '';

    return RecordRow(
      title: strings('cashFlow.tax.item', {'tax': called('label'), 'place': called('place')}),
      lines: [
        formats.range('${period['from']}', '${period['to']}'),
        inLanguage(strings, mapOf(one['kind'])['label'], mapOf(one['kind'])['label_ar']),
      ],
      children: [
        Fact(strings('cashFlow.tax.due'), switch (one['placement']) {
          _ when one['on'] == null => strings('legal.scenario.noDate'),
          'beyond_the_horizon' => strings('cashFlow.supposed.after', day),
          'before_the_statement_begins' => strings('cashFlow.supposed.before', day),
          _ => day['date']!,
        }),
        AmountLine(strings('cashFlow.tax.amount'), amount),
        AmountLine(
          strings('cashFlow.tax.counted'),
          Metric.from(one['counted']),
          instead: strings('cashFlow.supposed.notCounted'),
        ),
        ...remarksOf(context, [
          // An amount that is missing brings its own reason.
          if (!amount.isAvailable)
            for (final note in figureNotes([('', amount)], strings)) note.text
          else if (one['standing'] != 'owed')
            inLanguage(strings, one['why'], one['why_ar']) ??
                strings('cashFlow.tax.standing.${one['standing']}'),
        ]),
      ],
    );
  }
}
