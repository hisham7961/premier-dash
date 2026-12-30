/// The posted entries behind one part of a line, as Odoo has them: in the currency of the company
/// they are in, up to the last day of the report.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import 'group_pieces.dart';

class GroupPartScreen extends StatelessWidget {
  const GroupPartScreen({super.key, required this.desk, required this.report, required this.part});

  final GroupDesk desk;
  final int report;
  final int part;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.part.$key', args);

    return GroupPage(
      desk: desk,
      title: word('title'),
      figures: true,
      regions: (context, desk) => [
        GroupRecord(
          load: () => desk.repository.entriesBehind(report, part),
          // An amount the report worked out by itself has nothing behind it, which is an answer.
          none: word('none'),
          regions: (context, answer) {
            final meta = mapOf(answer['meta']);
            final of = mapOf(meta['part']);

            return [
              _Lead(meta, of),
              Aside(
                PagedCard(
                  first: answer,
                  page: (page) => desk.repository.entriesBehind(report, part, page: page),
                  row: (entry) => _Entry(desk, entry, company: mapOrNull(of['company'])),
                  empty: word('noEntries'),
                ),
              ),
            ];
          },
        ),
      ],
    );
  }
}

/// What the entries come to today, against what the report took when it was worked out.
class _Lead extends StatelessWidget {
  const _Lead(this.meta, this.of);

  final Json meta;
  final Json of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.part.$key', args);

    final (from, to) = (meta['from'], '${meta['to']}');
    final (net, amount) = (Metric.from(meta['net']), Metric.from(of['amount']));

    return GroupLead(
      name: switch (mapOrNull(of['account'])) {
        final account? => accountIn(account),
        null => said(strings, of['kind']),
      },
      about: [
        if (of['company'] case final company?) companyIn(strings, company),
        ofReport(context, meta['report']),
      ].join('  ·  '),
      metric: net,
      reading: word('lead'),
      under: [
        if (meta['agrees'] != true && Metric.from(of['local']).isAvailable)
          Builder(
            builder: (context) => ProseText(
              word('moved', {'amount': amountIn(strings, of['local'])}),
              style: context.type.bodyMedium?.copyWith(color: context.shades.watch),
            ),
          ),
        Pairs([
          (
            word('span'),
            from == null
                ? word('upTo', {'on': isolated(formats.date(to))})
                : isolated(formats.range('$from', to) ?? ''),
          ),
          if (of['basis'] != null)
            (
              word('rate'),
              together(strings, [
                if (of['rate'] case final rate?) rateIn(rate),
                said(strings, of['basis']),
              ]),
            ),
          if (of['share'] case final share?) (word('share'), percentIn(share)),
          // The same amount in the same money is the figure that leads already.
          if (amount.raw != net.raw || amount.currency != net.currency)
            (word('amount'), Figure(amount, marked: false)),
        ]),
      ],
    );
  }
}

class _Entry extends StatelessWidget {
  const _Entry(this.desk, this.entry, {required this.company});

  final GroupDesk desk;
  final Json entry;

  /// Whose books it is in.
  final Json? company;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Whom it was with, or what it was for: the number of the entry is for whoever looks it up, and stands under it.
    final [first, ...rest] = [
      for (final one in [entry['partner'], entry['label']])
        if (one != null) named(one),
      isolated('${entry['entry']}'),
    ];

    final side = [
      for (final side in const ['debit', 'credit'])
        if (booked(entry[side]) case final metric when !(metric.decimal?.isZero ?? false))
          (side, metric),
    ].firstOrNull;

    return EntryRow(
      name: first,
      about: together(strings, [isolated(formatsOf(context).date('${entry['on']}')), ...rest]),
      figure: side == null
          ? null
          : Figure(side.$2, marked: false, style: EntryRow.figureStyle(context)),
      under: side == null ? null : strings('consolidation.part.${side.$1}'),
      goesOn: entry['invoice_id'] != null,
      onTap: entry['invoice_id'] == null
          ? null
          : () => openInvoice(context, desk, entry, of: company),
    );
  }
}
