/// What one check found in a set of books: how much of what it read, and the records themselves.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart' show monthLabel;
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show figureRun;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;

String? _words(Strings strings, Json row, String key) =>
    inLanguage(strings, row[key], row['${key}_ar']);

Decimal? _amountOf(Json row) =>
    Decimal.tryParse(row['amount'] ?? row['total'] ?? row['residual'] ?? row['difference']);

/// How long an amount is drawn.
double _long(Decimal amount) => double.parse('${amount.abs()}');

/// The check by its name, what its records come to, and a dot for each record it read: those it found are the strong ones.
class FoundLead extends StatelessWidget {
  const FoundLead(this.finding, {super.key, this.grip});

  final Json finding;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final found = (finding['affected'] as num?)?.toInt() ?? 0;
    final read = (finding['examined'] as num?)?.toInt() ?? 0;
    final worth = finding['currency'] == null ? null : Decimal.tryParse(finding['amount']);
    final counted = strings.plural('legal.closing.checks.found', found);
    final examined = read == 0 ? null : strings.plural('legal.closing.checks.examined', read);

    return Tile(
      title: _words(strings, finding, 'label') ?? '',
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (worth == null)
              CountInWords(counted)
            else
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Digits(
                  worth,
                  currency: '${finding['currency']}',
                  decimals: moneyDecimals([finding['decimals']]),
                  style: FigureSize.lead.style(context),
                  mayFold: true,
                ),
              ),
            if (read >= found)
              CountDots([
                (counted, found, (hues) => hues.amber),
                if (examined != null) (examined, read - found, (hues) => hues.mute),
              ], says: together(strings, [counted, ?examined])),
            AboveGrip(
              grip,
              child: ProseText(
                [if (worth != null) counted, ?examined].join('\n'),
                style: context.type.bodyMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A count with its word at the size of a lead. Its word is never broken: with large letters it grows by a fifth at most.
class CountInWords extends StatelessWidget {
  const CountInWords(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => MediaQuery.withClampedTextScaling(
    maxScaleFactor: 1.2,
    child: Builder(builder: (context) => Text(words, style: FigureSize.lead.words(context))),
  );
}

/// The records behind it, as far as they were kept. What all of them agree on stands once over them, and the amounts of one
/// currency are drawn on one scale.
class FoundRecords extends StatelessWidget {
  const FoundRecords(this.finding, {super.key, this.foot});

  final Json finding;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final records = rowsOf(finding['evidence']);
    if (records.isEmpty && foot == null) return const SizedBox.shrink();
    final isOne = records.length == 1;
    // A value kept for a permission of its own is not in a close, whoever reads it.
    List<String> valuesOf(Json row) => [
      for (final value in rowsOf(row['values']))
        if (value['value'] != null)
          '${_words(strings, value, 'label') ?? ''}: ${_valueOf(context, strings, value)}',
    ];
    String? about(Json row) => _words(strings, row, 'detail') ?? _words(strings, row, 'note');
    final common = isOne || records.isEmpty
        ? const <String>{}
        : records
              .map((row) => {...valuesOf(row), ?about(row)})
              .reduce((all, one) => all.intersection(one));
    final currencies = {
      for (final row in records)
        if (_amountOf(row) != null) row['currency'],
    };
    final most = currencies.length != 1
        ? 0.0
        : [
            for (final row in records)
              if (_amountOf(row) case final amount?) _long(amount),
          ].fold(0.0, math.max<double>);
    final notes = [
      ...common,
      if (finding['evidence_capped'] == true) strings('legal.closing.checks.capped'),
    ];

    return RowPanel(
      title: records.isEmpty ? null : strings('legal.closing.checks.records'),
      about: notes.isEmpty ? null : notes.join('\n'),
      foot: foot,
      children: [
        for (final row in records)
          if (_amountOf(row) case final amount)
            EntryRow(
              name: isolated(_words(strings, row, 'title') ?? '${row['reference'] ?? ''}'),
              about: [
                if (row['date'] case final day?) isolated(formatsOf(context).date('$day')),
                for (final line in [?about(row), ...valuesOf(row)])
                  if (!common.contains(line)) line,
              ].join('\n'),
              // One record that is all there is has its amount over it already.
              figure:
                  amount == null ||
                      (isOne &&
                          finding['currency'] != null &&
                          '$amount' == '${Decimal.tryParse(finding['amount'])}')
                  ? null
                  : Digits(
                      amount,
                      currency: row['currency'] as String?,
                      decimals: moneyDecimals([row['decimals']]),
                      style: FigureSize.row.style(context),
                    ),
              beneath: isOne || amount == null || most == 0
                  ? null
                  : InHue(
                      (hues) => hues.amber,
                      child: ExcludeSemantics(
                        child: Bullet(value: _long(amount), of: most, high: Space.two),
                      ),
                    ),
            ),
      ],
    );
  }

  static String _valueOf(BuildContext context, Strings strings, Json value) {
    final formats = formatsOf(context);
    final said = inLanguage(strings, value['value'], value['value_ar']) ?? '';
    final amount = Decimal.tryParse(said);

    return switch (value['kind']) {
      'money' when amount != null => figureRun(
        const MoneyFormat().format(amount, decimals: moneyDecimals([value['decimals']])),
        currency: value['currency'] as String?,
      ),
      'date' => isolated(formats.date(said)),
      'month' => isolated(monthLabel(formats, said)),
      'quantity' || 'count' when amount != null => figureRun(
        const MoneyFormat().format(
          Decimal.tryParse(said.contains('.') ? said.replaceFirst(RegExp(r'\.?0+$'), '') : said)!,
        ),
      ),
      _ => isolated(said),
    };
  }
}

/// How a check is made, folded: it is read once, and is the same every time.
class HowChecked extends StatelessWidget {
  const HowChecked(this.check, {super.key});

  final Json check;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final method = _words(strings, check, 'method');
    if (method == null || method.isEmpty) return const SizedBox.shrink();

    return FoldRow(
      name: strings('legal.audit.check.how'),
      within: (context) => ProseText(method, style: context.type.bodyMedium),
    );
  }
}
