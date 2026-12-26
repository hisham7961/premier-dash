/// A result read as a whole, as a reviewer reads it: what it answers, what stands out, its figures and tables,
/// and what it rests on. A figure that is not known says so and is never nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show FewRows, StateChip;
import '../../legal/paper_pieces.dart' show LinkText, QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import 'quality_words.dart' show saidIn;

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.work.result.$key', args);

/// One value of a result, as its unit says: an amount, a share, a number, a day or a word.
String resultValue(BuildContext context, Object? value, {String kind = 'figure'}) {
  final strings = Strings.of(context);
  if (value is bool) return _say(strings, value ? 'yes' : 'no');
  if (value is! Map) {
    if (value == null) return _say(strings, 'unknownValue');

    return kind == 'day' ? dayOf(context, value) : isolated('$value');
  }
  if (!value.containsKey('value')) {
    return saidIn(strings, value) ?? isolated('${value['title'] ?? ''}');
  }
  final it = value['value'];
  if (it == null || value['unknown'] != null) return _say(strings, 'unknownValue');
  if (value['unit'] == 'money' || value['currency'] != null) {
    return amountSaid(context, it, value['currency'], digits: _digitsOf(it));
  }
  final number = Decimal.tryParse(it);
  if (number == null) return isolated('$it');
  if (value['unit'] == 'percent' || value['unit'] == 'share') {
    return isolated('${formatsOf(context).decimal(number, places: _digitsOf(it))}%');
  }

  return isolated(
    '$it'.contains('.')
        ? formatsOf(context).decimal(number, places: _digitsOf(it))
        : countOf(context, num.tryParse('$it')),
  );
}

/// As many digits behind the point as it came with: an amount has the currency's own, and nothing is rounded.
int _digitsOf(Object it) => switch ('$it'.indexOf('.')) {
  -1 => 0,
  final point => '$it'.length - point - 1,
};

class ResultInWhole extends StatelessWidget {
  const ResultInWhole(this.result, {super.key, this.tap});

  /// The `content` of a result in a review, which has the shape of `GET results/{id}`.
  final Json result;

  /// Opens what a row of a table names. Without it, or where this app has no such page, nothing is shown.
  final VoidCallback? Function(String? link)? tap;

  static const _signals = {'urgent': Signal.danger, 'notable': Signal.warning};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String within(String group, Object? key) =>
        strings.or('workforce.work.result.$group.$key', t('$group.other'));
    final findings = rowsOf(result['findings']);
    bool disputes(Json one) => '${one['key']}'.startsWith('disagree');
    final theme = Theme.of(context).textTheme;
    Widget part(String title, List<Widget> children, {String? note}) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Semantics(header: true, child: Text(title, style: theme.titleSmall)),
        if (note != null) QuietLine(note),
        ...children,
      ],
    );
    final words = mapOrNull(result['words']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 16,
      children: [
        if (rowsOf(result['answer']) case final lines when lines.isNotEmpty)
          part(t('answer'), [
            for (final one in lines)
              ProseText(inLanguage(strings, one['text'], one['text_ar']) ?? ''),
          ]),
        for (final (title, isDispute) in const [('disagree', true), ('findings', false)])
          if ([
                for (final one in findings)
                  if (disputes(one) == isDispute) one,
              ]
              case final many when many.isNotEmpty)
            part(t(title), [
              for (final one in many)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 2,
                  children: [
                    StateChip(
                      within('severity', one['severity']),
                      _signals[one['severity']] ?? Signal.none,
                    ),
                    ProseText(saidIn(strings, one['words']) ?? ''),
                  ],
                ),
            ]),
        if (rowsOf(result['figures']) case final figures when figures.isNotEmpty)
          part(t('figures'), [
            for (final one in figures)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FigureRow(
                    start: Text(saidIn(strings, one['label']) ?? ''),
                    end: Text(
                      resultValue(context, one),
                      style: theme.bodyMedium?.copyWith(fontWeight: FontWeight.w700),
                    ),
                  ),
                  if (together(strings, [
                        if (one['estimated'] == true) t('estimated'),
                        if (one['as_of'] case final day?) '${t('asOf')} ${dayOf(context, day)}',
                        if (mapOrNull(one['said']) case final said?)
                          inLanguage(strings, said['text'], said['text_ar']),
                      ])
                      case final said when said.isNotEmpty)
                    QuietLine(said),
                ],
              ),
          ]),
        for (final table in rowsOf(result['tables'])) _Table(table, tap: tap),
        if (rowsOf(result['advice']) case final advice when advice.isNotEmpty)
          part(t('advice'), [
            for (final one in advice) ProseText(saidIn(strings, one['words']) ?? ''),
          ], note: t('adviceSays')),
        if (words != null)
          part(t('words'), [
            if (inLanguage(strings, words['text'] ?? words['en'], words['text_ar'] ?? words['ar'])
                case final said?)
              QuoteText(said),
            QuietLine(
              t('wordsBy', {
                'model': isolated('${words['model'] ?? ''}'),
                'when': momentOf(context, words['at']),
              }),
            ),
          ]),
        if (rowsOf(result['coverage']) case final coverage when coverage.isNotEmpty)
          part(t('coverage'), [
            for (final line in {
              for (final one in coverage)
                t('coverageOf', {
                  'covered': countOf(context, one['covered']),
                  'of': countOf(context, one['of']),
                  'what': within('what', one['what']),
                }),
            })
              ProseText(line),
          ]),
        if (rowsOf(result['unknown']) case final unknown when unknown.isNotEmpty)
          part(t('unknown'), [
            for (final one in unknown)
              ProseText(
                inLanguage(strings, mapOf(one['why'])['text'], mapOf(one['why'])['text_ar']) ?? '',
              ),
          ]),
        if (rowsOf(result['assumptions']) case final many when many.isNotEmpty)
          part(t('assumptions'), [
            for (final one in many) ProseText(saidIn(strings, one['words']) ?? ''),
          ]),
        part(t('sources'), [
          if (rowsOf(result['sources']).isEmpty) ProseText(t('noSources')),
          for (final one in rowsOf(result['sources']))
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(
                  one['title'] == null
                      ? within('sourceKind', one['kind'])
                      : isolated(inLanguage(strings, one['title'], one['title_ar'])!),
                ),
                QuietLine(
                  together(strings, [
                    if (one['title'] != null) within('sourceKind', one['kind']),
                    if (one['as_of'] case final day?) '${t('asOf')} ${dayOf(context, day)}',
                  ]),
                ),
              ],
            ),
        ]),
      ],
    );
  }
}

/// A table on a narrow window: a row for each of its rows, named by the first column, with the others under it.
class _Table extends StatelessWidget {
  const _Table(this.table, {this.tap});

  final Json table;
  final VoidCallback? Function(String? link)? tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final columns = rowsOf(table['columns']);
    if (columns.isEmpty) return const SizedBox.shrink();
    String cell(Json row, Json column) {
      final value = row[column['key']];

      return together(strings, [
        resultValue(context, value, kind: '${column['kind']}'),
        if (value is Map && value['estimated'] == true) _say(strings, 'estimated'),
      ]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          header: true,
          child: Text(
            saidIn(strings, table['title']) ?? '',
            style: Theme.of(context).textTheme.titleSmall,
          ),
        ),
        FewRows([
          for (final row in rowsOf(table['rows']))
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(
                    cell(row, columns.first),
                    style: Theme.of(context).textTheme.bodyMedium
                        ?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  for (final column in columns.skip(1))
                    if (column['kind'] == 'link') ...[
                      if (tap?.call(row[column['key']] as String?) case final open?)
                        LinkText(_say(strings, 'open'), onTap: open),
                    ] else
                      QuietLine('${saidIn(strings, column['label']) ?? ''}: ${cell(row, column)}'),
                ],
              ),
            ),
        ], most: 6),
      ],
    );
  }
}
