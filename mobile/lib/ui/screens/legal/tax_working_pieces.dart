/// One tax worked out, now or as it was kept: line by line as a return is read, then the amounts
/// that were converted and the versions of the rules it rests on.
///
/// Every figure is the server's. Nothing here adds, converts or rounds.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart' show ReportColumn;
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/report_tables.dart';
import 'act_sheet.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

/// The taxes a working can be asked for, in the order they are offered.
const workingKinds = ['vat_return', 'sales_tax', 'corporate_tax', 'withholding_tax'];

/// What a working comes to: the last total of all.
Metric resultOf(Json working) => Metric.from(
  rowsOf(working['lines']).where((line) => line['level'] == 'total').lastOrNull?['amount'],
);

/// "Value added tax, 1 Jul 2026 to 30 Sep 2026", with the place abroad where it is about one.
String keptName(BuildContext context, Json kept) {
  final strings = Strings.of(context);
  final place = nameOf(strings, kept['place']);
  final said = {
    'what': strings('legal.taxWork.kind.${kept['kind']}'),
    'period': isolated(formatsOf(context).range('${kept['from']}', '${kept['to']}') ?? ''),
  };

  return place == null
      ? strings('legal.taxWork.working.keptTitle', said)
      : strings('legal.taxWork.working.keptTitleIn', {...said, 'place': isolated(place)});
}

String keptBy(BuildContext context, Json kept) => Strings.of(context)(
  'legal.taxWork.working.keptOn',
  {'on': isolated(formatsOf(context).date('${kept['kept_at']}')), 'name': named(kept['kept_by'])},
);

class WorkingBody extends StatelessWidget {
  const WorkingBody({super.key, required this.working, required this.company, required this.rules});

  final Json working;

  /// Whose books it was worked out from.
  final String company;

  /// The packs behind it, each with the rules that were read.
  final List<Json> rules;

  String _said(Strings strings, String key, [Json? args]) =>
      strings('legal.taxWork.working.$key', args);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final lines = rowsOf(working['lines']);
    final converted = [
      for (final line in lines)
        if (_conversions(context, line) case final said when said.isNotEmpty)
          (inLanguage(strings, line['label'], line['label_ar']) ?? '', said),
    ];
    final places = {
      for (final line in lines) ?mapOf(mapOf(line['working'])['rounding'])['places'] as num?,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        StatementView(
          columns: _columns(strings, lines),
          rows: _rows(context, lines),
          // A line of a working is a step and not a record: the rules it read are listed below.
          opens: (_) => null,
        ),
        if (converted.isNotEmpty)
          FoldedParts([
            (
              title: _said(strings, 'conversions'),
              said: null,
              children: [
                for (final (name, said) in converted) ...[
                  ProseText(name, style: Theme.of(context).textTheme.titleSmall),
                  for (final line in said)
                    ProseText(line, style: Theme.of(context).textTheme.bodySmall),
                ],
              ],
            ),
          ]),
        if (rules.isNotEmpty)
          Panel(
            title: _said(strings, 'rules'),
            rows: [
              for (final pack in rules)
                RecordRow(
                  title: _said(strings, 'rule', {
                    'pack': named(titleOf(strings, pack)),
                    'version': named(pack['version']),
                  }),
                  lines: [for (final rule in rowsOf(pack['rules'])) named(titleOf(strings, rule))],
                ),
            ],
          ),
        ExplainNotes([
          for (final one in places) _said(strings, 'rounded', {'n': isolated(formats.count(one))}),
        ]),
      ],
    );
  }

  List<ReportColumn> _columns(Strings strings, List<Json> lines) {
    ReportColumn column(String id, String type) => ReportColumn(
      id: id,
      label: _said(strings, id),
      labelAr: _said(strings, id),
      type: type,
      currencyFrom: type == 'money' ? 'currency' : null,
      sort: null,
      note: null,
      noteAr: null,
      statusSet: null,
      localised: false,
    );
    bool any(String key) => lines.any((line) => line[key] != null);

    return [
      column('line', 'text'),
      if (any('base')) column('base', 'money'),
      if (any('rate')) column('rate', 'text'),
      column('amount', 'money'),
    ];
  }

  /// The lines as a statement draws them. A line that should have a figure and has none says why.
  List<Json> _rows(BuildContext context, List<Json> lines) {
    final strings = Strings.of(context);

    return [
      for (final line in lines)
        {
          'company': company,
          'currency':
              mapOf(line['amount'])['currency'] ??
              mapOf(line['base'])['currency'] ??
              working['currency'],
          'level': line['level'],
          'line': line['label'],
          'line_ar': line['label_ar'],
          'place': line['place'],
          'place_ar': line['place_ar'],
          'base': mapOf(line['base'])['value'],
          'rate': percentText(line['rate']),
          'amount': mapOf(line['amount'])['value'],
          for (final (name, how, detail) in const [
            ('note', 'how', 'detail'),
            ('note_ar', 'how_ar', 'detail_ar'),
          ])
            name: _note(strings, line, how, detail),
        },
    ];
  }

  /// How a line was reached, or why it has no figure, and then what it was read from. A heading has
  /// neither.
  String? _note(Strings strings, Json line, String how, String detail) {
    final records = mapOf(mapOf(line['working'])['records']);
    final read = counted(records['count']).count ?? 0;
    final unknown = counted(records['kind_not_said']).count ?? 0;
    final said = [
      ?(line[how] ?? mapOf(line['amount'])[detail]) as String?,
      if (read > 0) strings.plural('legal.taxWork.working.records', read),
      if (unknown > 0) strings.plural('legal.tax.linesOfNoKind', unknown),
    ];

    return said.isEmpty ? null : said.join(' ');
  }

  /// The amounts of a line that were in another currency, with the published rate each was taken at.
  List<String> _conversions(BuildContext context, Json line) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final worked = mapOf(line['working']);
    final currency = mapOf(worked['currency'])['code'];
    final places = (mapOf(worked['rounding'])['places'] as num?)?.toInt() ?? 2;
    // Carried to six places, and said to as many of them as it needs.
    String amount(Object? value, Object? currency, int places) {
      final plain = '${plainDecimal(value)}';
      final written = plain.contains('.') ? plain.length - plain.indexOf('.') - 1 : 0;

      return figureRun(
        formats.decimal(Decimal.tryParse(plain), places: written > places ? written : places),
        currency: '$currency',
      );
    }

    return [
      for (final one in rowsOf(worked['amounts']))
        if (rowsOf(one['rates']) case final rates when rates.isNotEmpty)
          _said(strings, 'converted', {
            'amount': amount(one['amount'], one['currency'], 2),
            'rate': [
              for (final rate in rates)
                _said(strings, 'rateOf', {
                  'rate': named(plainDecimal(rate['rate'])),
                  'currency': named(rate['currency']),
                  'per': named(rate['per']),
                  'on': isolated(formats.date('${rate['published_on']}')),
                }),
            ].join('; '),
            'result': amount(one['comes_to'], currency, places),
          }),
    ];
  }
}
