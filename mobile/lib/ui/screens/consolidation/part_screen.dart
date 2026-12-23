/// The posted entries behind one part of a line, as Odoo has them: in the currency of the company
/// they are in, up to the last day of the report.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart' show RowTile;
import '../legal/paper_pieces.dart' show Fact, RecordHead;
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
          rows: 6,
          // An amount the report worked out by itself has nothing behind it, which is an answer.
          none: word('none'),
          regions: (context, answer) {
            final meta = mapOf(answer['meta']);
            final of = mapOf(meta['part']);

            return [
              RecordHead(
                title: switch (mapOrNull(of['account'])) {
                  final account? => accountIn(account),
                  null => said(strings, of['kind']),
                },
                lines: [ofReport(context, meta['report'])],
              ),
              _Lead(meta, of),
              PagedCard(
                first: answer,
                page: (page) => desk.repository.entriesBehind(report, part, page: page),
                row: (entry) => _Entry(desk, entry, company: mapOrNull(of['company'])),
                empty: word('noEntries'),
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
    final amount = Metric.from(of['amount']);

    return LeadFigure(
      label: word('lead'),
      metric: Metric.from(meta['net']),
      answer: [
        if (meta['agrees'] != true && Metric.from(of['local']).isAvailable)
          ProseText(
            word('moved', {'amount': amountIn(strings, of['local'])}),
            style: Theme.of(context).textTheme.bodyMedium
                ?.copyWith(color: PremierColors.of(context).warning),
          ),
      ],
      scope: [
        if (of['company'] case final company?) Fact(word('company'), companyIn(strings, company)),
        Fact(
          word('span'),
          from == null
              ? word('upTo', {'on': isolated(formats.date(to))})
              : isolated(formats.range('$from', to) ?? ''),
        ),
        if (of['rate'] case final rate?)
          Fact(
            word('rate'),
            rateIn(rate),
            note: of['basis'] == null ? null : said(strings, of['basis']),
          ),
        if (of['share'] case final share?) Fact(word('share'), percentIn(share)),
        AmountRow(word('amount'), amount),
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
    final (label, partner) = (entry['label'], entry['partner']);

    return RowTile(
      title: isolated('${entry['entry']}'),
      lines: [
        together(strings, [
          isolated(formatsOf(context).date('${entry['on']}')),
          if (partner != null) named(partner),
        ]),
        if (label != null) named(label),
      ],
      onTap: entry['invoice_id'] == null
          ? null
          : () => openInvoice(context, desk, entry, of: company),
      children: [
        for (final side in const ['debit', 'credit'])
          if (booked(entry[side]) case final metric when !(metric.decimal?.isZero ?? false))
            AmountRow(strings('consolidation.part.$side'), metric, small: true),
      ],
    );
  }
}
