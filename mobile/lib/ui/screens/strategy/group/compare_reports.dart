/// What companies come to together, out of finished reports of a group and out of nothing else. Whether one is a
/// consolidation by the accounting standard or books laid together for management stands under its name.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart';
import 'group_frame.dart';
import 'group_words.dart';

class AddedUp extends StatelessWidget {
  const AddedUp(this.desk, this.answer, {super.key});

  final GroupDesk desk;
  final Json answer;

  static const _parts = ['companies', 'eliminations', 'adjustments'];

  /// A word of the books: `{code, en, ar}`.
  static String? _said(Strings strings, Object? word) => switch (word) {
    {'text': final Object _} => sentenceOf(strings, word),
    {'en': final Object? en} => inLanguage(strings, en, word['ar']),
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final reports = rowsOf(data['reports']);
    final groups = desk.tap(context, '/finance/consolidation');
    final only = sentenceOf(strings, data['said']);

    return RowPanel(
      title: told(context, 'compare.reports'),
      about: data['state'] == 'not_permitted' || reports.isEmpty ? null : only,
      children: [
        if (data['state'] == 'not_permitted')
          Blank(title: _said(strings, data['needs']) ?? notKnown(context), room: Room.row)
        else if (reports.isEmpty)
          Blank(
            title: only ?? notKnown(context),
            room: Room.row,
            act: groups == null
                ? null
                : WordLink.on(told(context, 'reports.toGroups'), onPressed: groups),
          )
        else ...[
          EntryRow(name: _nameOf(context, reports.first), about: _about(context, reports.first)),
          _report(context, reports.first),
          for (final one in reports.skip(1))
            FoldRow(
              // The group is the same as a rule: what tells one from the next is its kind and its days.
              name: _about(context, one),
              about: _nameOf(context, one),
              within: (context) => _report(context, one),
            ),
        ],
      ],
    );
  }

  String _nameOf(BuildContext context, Json one) =>
      isolated(nameOf(Strings.of(context), mapOf(one['group'])) ?? '');

  String _about(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final period = mapOf(one['period']);

    return [
      ?_said(strings, one['kind']),
      formatsOf(context).range('${period['from']}', '${period['to']}'),
    ].join(strings.isArabic ? '، ' : ', ');
  }

  Widget _report(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final called = calledIn(context, answer.scope['companies']);
    final open = desk.tap(
      context,
      '/finance/consolidation/${mapOf(one['group'])['id']}/reports/${one['id']}',
    );
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Bars(measure: Measure(currency: one['currency'] as String?, decimals: _places(one)), [
          for (final row in rowsOf(one['totals'])) _total(context, row),
        ]),
        for (final MapEntry(key: what, :value) in mapOf(one['owners']).entries)
          EntryRow(
            name: told(context, 'reports.outside.$what'),
            figure: MetricText(Metric.from(mapOf(value)['outside'])),
          ),
        SaidLines([
          if (one['is_complete'] != true) told(context, 'reports.incomplete'),
          if (one['is_reconciled'] != true) told(context, 'reports.unreconciled'),
          for (final note in figureNotes(
            [
              for (final row in rowsOf(one['totals']))
                for (final part in const ['all', ..._parts])
                  (_figureOf(context, row, part), Metric.from(row[part])),
            ],
            strings,
            basis: true,
          ))
            note.all ? note.text : '${formats.list(note.labels.toSet().toList())}: ${note.text}',
        ]),
        SaidLines(one['said'], isQuiet: true),
        for (final (key, name) in const [
          ('company_ids', 'holds'),
          ('in_part_ids', 'inPart'),
          ('not_in_it_ids', 'notInIt'),
        ])
          if (listOf(one[key]) case final ids when ids.isNotEmpty)
            ProseText(
              '${told(context, 'reports.$name')}: ${namesOf(context, ids, called)}',
              style: small,
            ),
        ProseText(
          '${told(context, 'reports.finished')}: ${one['finished_at'] == null ? notKnown(context) : formats.date(one['finished_at'] as String?)}',
          style: small,
        ),
        if (open != null) EntryRow(name: told(context, 'reports.open'), goesOn: true, onTap: open),
      ],
    );
  }

  /// A figure by its line, and by its part where the parts of the line are not all alike.
  static String _figureOf(BuildContext context, Json row, String part) {
    final line = _said(Strings.of(context), row['what']) ?? '';
    final all = [
      for (final part in const ['all', ..._parts])
        if (row[part] != null) Metric.from(row[part]),
    ];
    final isAlike = all.every((one) => !one.isAvailable) || all.every((one) => one.isEstimate);

    return part == 'all' || isAlike ? line : '$line (${told(context, 'reports.$part')})';
  }

  static int? _places(Json one) =>
      rowsOf(one['totals'])
          .map((row) => Metric.from(row['all']))
          .where((metric) => metric.isAvailable)
          .firstOrNull
          ?.decimals;

  /// Where something between them was taken out, or adjusted, what they had before it and what was taken stand under
  /// the figure. Where nothing was, the figure is theirs as it is, and nothing is said.
  Bar _total(BuildContext context, Json row) {
    final hues = context.hues;
    final all = Metric.from(row['all']);
    final amount = all.isAvailable ? shareOf(all.raw)?.toDouble() : null;
    bool isMoved(String part) {
      final metric = Metric.from(row[part]);

      return !metric.isAvailable || (shareOf(metric.raw) ?? 0) != 0;
    }

    final moved = [
      for (final part in _parts.skip(1))
        if (row[part] != null && isMoved(part)) part,
    ];
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Bar(
      _said(Strings.of(context), row['what']) ?? '',
      all.isAvailable ? Decimal.tryParse('${all.raw}') : null,
      length: amount?.abs(),
      news: switch (mapOf(row['what'])['code']) {
        'assets' => hues.azure.hue,
        'liabilities' || 'expenses' => hues.coral.hue,
        'equity' || 'net_worth' => hues.teal.hue,
        _ => hues.violet.hue,
      },
      moved: moved.isEmpty
          ? null
          : Wrap(
              spacing: Space.three,
              runSpacing: 2,
              children: [
                for (final part in ['companies', ...moved])
                  Wrap(
                    spacing: 5,
                    children: [
                      Text(told(context, 'reports.$part'), style: small),
                      MetricText(Metric.from(row[part]), style: small),
                    ],
                  ),
              ],
            ),
    );
  }
}
