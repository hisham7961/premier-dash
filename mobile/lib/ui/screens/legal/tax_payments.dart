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
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show figureNotes;
import 'expansion_words.dart' show dayOf;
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

    final day = taxes['converted_on'];
    // A tax is here once for each period it is owed for. It is named once, and its rows by their days.
    final groups = <String, List<Json>>{};
    for (final one in items) {
      groups.putIfAbsent(_Tax.nameOf(strings, one), () => []).add(one);
    }

    return Tile(
      title: strings('cashFlow.tax.title'),
      about: strings('cashFlow.tax.subtitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          EntryRow(name: strings('cashFlow.tax.filed'), figure: Figure(total('filed'))),
          EntryRow(name: strings('cashFlow.tax.workedOut'), figure: Figure(total('worked_out'))),
          ShortList([
            for (final MapEntry(key: name, value: own) in groups.entries) ...[
              if (own.length > 1)
                Padding(
                  padding: const EdgeInsets.only(top: Space.three),
                  child: Text(
                    name,
                    style: context.type.labelLarge?.copyWith(color: context.shades.text2),
                  ),
                ),
              for (final tax in own) _Tax(tax, isNamed: own.length == 1),
            ],
          ], first: 5),
          ...remarksOf(context, [
            if (isConverted) strings('cashFlow.supposed.rate', {'date': dayOf(strings, day)}),
            ...said,
          ]),
          if (onOpen case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(strings('legal.taxWork.openLedger'), onPressed: open),
            ),
        ],
      ),
    );
  }
}

/// One tax of one period: a tax is here once for each period it is owed for. What the statement counts of it is said
/// where that is another amount than the one that is owed.
class _Tax extends StatelessWidget {
  const _Tax(this.one, {required this.isNamed});

  final Json one;
  final bool isNamed;

  static String nameOf(Strings strings, Json one) => strings('cashFlow.tax.item', {
    'tax': inLanguage(strings, one['label'], one['label_ar']) ?? '',
    'place': inLanguage(strings, one['place'], one['place_ar']) ?? '',
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final period = mapOf(one['period']);
    final amount = Metric.from(one['amount']);
    final counted = Metric.from(one['counted']);
    final day = {'date': dayOf(strings, one['on'])};
    final days = formats.range('${period['from']}', '${period['to']}');
    final isPast = one['placement'] == 'before_the_statement_begins';
    final due = switch (one['placement']) {
      _ when one['on'] == null => strings('legal.scenario.noDate'),
      'beyond_the_horizon' => strings('cashFlow.supposed.after', day),
      'before_the_statement_begins' => strings('cashFlow.supposed.before', day),
      _ => day['date']!,
    };
    final isApart =
        !counted.isAvailable || counted.raw != amount.raw || counted.currency != amount.currency;

    return EntryRow(
      name: isNamed ? nameOf(strings, one) : days ?? nameOf(strings, one),
      about: [
        if (isNamed) ?days,
        ?inLanguage(strings, mapOf(one['kind'])['label'], mapOf(one['kind'])['label_ar']),
      ].join(' · '),
      figure: Figure(amount),
      beneath: Padding(
        padding: const EdgeInsets.only(top: Space.one),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            NewsMark(
              one['on'] == null ? due : '${strings('cashFlow.tax.due')} $due',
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
                for (final note in figureNotes([('', amount)], strings)) note.text
              else if (one['standing'] != 'owed')
                inLanguage(strings, one['why'], one['why_ar']) ??
                    strings('cashFlow.tax.standing.${one['standing']}'),
            ]),
          ],
        ),
      ),
    );
  }
}
