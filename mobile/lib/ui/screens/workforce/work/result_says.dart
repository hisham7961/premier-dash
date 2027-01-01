/// What the page of a result makes of the answer of the server: which figure leads, which stand beside what they were
/// before, what is not known with its reason once, and which table can be drawn. Nothing is worked out.
library;

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' show HueStep, Spectrum;
import '../quality/quality_words.dart' show saidIn;
import 'work_words.dart' show workSay;

const _before = '.before';

bool isKnownIn(Object? one) =>
    one is Map && one['value'] != null && (one['unknown'] == null || one['unknown'] == false);

/// The hue of the matter a figure or a column is about.
HueStep Function(Spectrum hues) hueOfMatter(Object? key) {
  final name = '$key';
  bool has(String words) => RegExp(words).hasMatch(name);
  if (has('receivable|expense|outflow|cost|overdue|unclassified')) return (hues) => hues.coral;
  if (has('cash|inflow|opening|closing')) return (hues) => hues.azure;
  if (has('revenue|sales|profit|margin|order_value|contribution')) return (hues) => hues.violet;
  if (has('stock|qty|quantity|product')) return (hues) => hues.amber;
  if (has('customer|people')) return (hues) => hues.orchid;

  return (hues) => hues.sky;
}

/// The known figures in their order, each with what it `was`, and those that are not known.
({List<Json> known, List<Json> unknown}) figuresIn(Json result) {
  final figures = rowsOf(result['figures']);
  Json? within(Json one, String key) =>
      figures.where((other) => other['part'] == one['part'] && other['key'] == key).firstOrNull;
  bool isBefore(Json one) => '${one['key']}'.endsWith(_before);
  // A value of before is told within the value of now; where one of the two is not known it stands for itself, or its
  // name would be lost with it.
  bool standsAlone(Json one) {
    final now = within(one, '${one['key']}'.replaceFirst(_before, ''));
    return now == null || !isKnownIn(now) || !isKnownIn(one);
  }

  final all = [
    for (final one in figures)
      if (!isBefore(one)) {...one, 'was': within(one, '${one['key']}$_before')},
    for (final one in figures)
      if (isBefore(one) && standsAlone(one)) one,
  ];

  return (
    known: [
      for (final one in all)
        if (isKnownIn(one)) one,
    ],
    unknown: [
      for (final one in all)
        if (!isKnownIn(one)) one,
    ],
  );
}

/// The lines of the answer that say more than one of the figures, each of them once.
List<String> linesIn(Strings strings, Json result, List<Json> known) {
  final names = [
    for (final one in known)
      if (mapOf(one['label'])['en'] case final String name) '$name:',
  ];

  return {
    for (final one in rowsOf(result['answer']))
      if (!names.any('${one['text']}'.startsWith))
        ?inLanguage(strings, one['text'], one['text_ar']),
  }.toList();
}

/// One column of one table on one scale: that of the figure that leads where a table holds it, else the first there is.
class DrawnColumn {
  const DrawnColumn(this.table, this.column, this.rows, {required this.isTime});

  final Json table;
  final Json column;

  /// `(what it is called, its value)`.
  final List<(Object?, Json)> rows;
  final bool isTime;

  String? get currency => rows.map((one) => one.$2['currency'] as String?).nonNulls.firstOrNull;

  /// How many places the amounts came with.
  int get places => rows.fold(0, (most, one) {
    final parts = '${one.$2['value'] ?? ''}'.split('.');
    return parts.length > 1 && parts.last.length > most ? parts.last.length : most;
  });

  static Decimal? amount(Json value) => isKnownIn(value) ? Decimal.tryParse(value['value']) : null;

  static DrawnColumn? of(Json result, Json? leading) {
    double number(Json value) => double.tryParse('${value['value']}') ?? 0;
    final all = <DrawnColumn>[];
    for (final table in rowsOf(result['tables'])) {
      final columns = rowsOf(table['columns']);
      if (columns.isEmpty || !const {'day', 'text'}.contains(columns.first['kind'])) continue;
      final isTime = columns.first['kind'] == 'day';
      for (final column in columns.skip(1)) {
        if (column['kind'] != 'figure') continue;
        final rows = [
          for (final row in rowsOf(table['rows']))
            (row[columns.first['key']] as Object?, mapOf(row[column['key']])),
        ];
        final known = [
          for (final one in rows)
            if (isKnownIn(one.$2)) one,
        ];
        final scales = {for (final one in known) '${one.$2['unit']} ${one.$2['currency']}'};
        if (known.length < 2 ||
            scales.length != 1 ||
            !const {'money', 'count'}.contains(known.first.$2['unit']) ||
            known.every((one) => number(one.$2) == 0) ||
            !isTime && known.any((one) => number(one.$2) < 0)) {
          continue;
        }
        all.add(
          DrawnColumn(
            table,
            column,
            isTime ? rows : (known..sort((a, b) => number(b.$2).compareTo(number(a.$2)))),
            isTime: isTime,
          ),
        );
      }
    }

    return all.where((one) => one.column['key'] == leading?['key']).firstOrNull ?? all.firstOrNull;
  }
}

/// Each reason once, with the names it holds for and the days they would hold for. A reason no figure
/// has is said of the part it is about.
List<({String why, List<String> names, List<String> days})> untoldIn(
  Strings strings,
  Json result,
  List<Json> unknown,
) {
  String? words(Object? why) => inLanguage(strings, mapOf(why)['text'], mapOf(why)['text_ar']);
  final (names, days) = (<String, Set<String>>{}, <String, Set<String>>{});
  for (final one in unknown) {
    final why = words(one['said']) ?? workSay(strings, 'result.unknownValue');
    (names[why] ??= {}).add(saidIn(strings, one['label']) ?? '');
    (days[why] ??= {}).addAll([?(one['as_of'] as String?)]);
  }
  final ofFigures = names.keys.toSet();
  for (final one in rowsOf(result['unknown'])) {
    final why = words(one['why']);
    if (why == null || ofFigures.contains(why)) continue;
    final part = rowsOf(result['parts']).where((part) => part['key'] == one['part']).firstOrNull;
    (names[why] ??= {}).addAll([?saidIn(strings, part?['title'])]);
  }

  return [
    for (final MapEntry(key: why, value: held) in names.entries)
      (why: why, names: held.toList(), days: [...?days[why]]..sort()),
  ];
}

/// What was asked of each skill, by its name, with the figures and tables it gave. The figure that leads has been said.
List<({String name, List<Json> figures, List<Json> tables})> partsIn(
  Strings strings,
  Json result,
  List<Json> known,
  Json? leading,
  String otherwise,
) {
  final (parts, tables) = (rowsOf(result['parts']), rowsOf(result['tables']));
  final keys = {
    for (final one in [...parts, ...known, ...tables]) one['part'] ?? one['key'],
  };

  return [
    for (final key in keys)
      (
        name:
            saidIn(strings, parts.where((one) => one['key'] == key).firstOrNull?['title']) ??
            otherwise,
        figures: [
          for (final one in known)
            if (one['part'] == key && !identical(one, leading)) one,
        ],
        tables: [
          for (final one in tables)
            if (one['part'] == key) one,
        ],
      ),
  ].where((one) => one.figures.isNotEmpty || one.tables.isNotEmpty).toList();
}
