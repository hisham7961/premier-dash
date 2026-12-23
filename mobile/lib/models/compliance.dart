/// What the compliance pages read out of an answer, by the rules of the web's `lib/compliance.js`:
/// the words for this reader, what wants attention, and what a register's entries say.
///
/// The server declares each register: its fields, their types and options, and its words in both
/// languages. Nothing here knows an area or a field by its name, so one added on the server is
/// drawn without a release of this app.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'json.dart';

typedef Json = Map<String, dynamic>;

List<Json> rowsOf(Object? raw) => [
  for (final row in listOf(raw).whereType<Map<dynamic, dynamic>>()) row.cast<String, dynamic>(),
];

int countOf(Object? raw) => raw is num ? raw.toInt() : int.tryParse('$raw') ?? 0;

/// A `label` and `label_ar` pair in the reader's language, or the other one where only it exists.
String said(Strings strings, Object? row, [String key = 'label']) {
  final pair = mapOf(row);
  final (mine, other) = strings.isArabic
      ? (pair['${key}_ar'], pair[key])
      : (pair[key], pair['${key}_ar']);

  return '${mine ?? ''}'.isEmpty ? '${other ?? ''}' : '$mine';
}

/// Words somebody wrote, kept whole inside a sentence that may run the other way.
///
/// Words that were already put together stay as they are. Isolated once more, a line of nothing but
/// isolates has no letter left to take its direction from, and its parts would trade places.
String kept(Object? words) => switch ('${words ?? ''}') {
  '' => '',
  final written when written.contains(Formats.firstStrongIsolate) => written,
  final written => '${Formats.firstStrongIsolate}$written${Formats.popDirectionalIsolate}',
};

/// Several facts on one line, whatever is known of them, in the order they were written.
///
/// Each is kept whole: a Latin name before an Arabic date would otherwise trade places with it.
String together(Strings strings, List<Object?> parts) => [
  for (final part in parts)
    if (kept(part).isNotEmpty) kept(part),
].join(strings.isArabic ? '، ' : ', ');

/// A sanctions list by who publishes it and the date it bears, which says how far to trust it.
String listCalled(Strings strings, Formats formats, Object? list) => switch (mapOf(list)) {
  {'published_on': final String on} && final one => together(strings, [
    said(strings, one, 'publisher'),
    formats.date(on),
  ]),
  final one when one.isNotEmpty => together(strings, [
    said(strings, one, 'publisher'),
    strings('legal.compliance.screening.undatedList'),
  ]),
  _ => '',
};

/// As whom a list names a party somebody confirmed, and who confirmed it when.
String listedAs(Strings strings, Formats formats, Json mark) =>
    strings('legal.compliance.listed.as', {
      'name': kept(mark['name_on_list']),
      'reference': kept(mark['reference']),
      'list': listCalled(strings, formats, mark),
      'who': kept(mark['confirmed_by']),
      'when': formats.date('${mark['confirmed_at']}'),
    });

/// A duty by its name and its period, because the same one falls due every quarter.
String forPeriod(Strings strings, Formats formats, String title, Json row) => together(strings, [
  title,
  formats.range(row['period_start'] as String?, row['period_end'] as String?) ??
      (row['due_on'] == null ? null : formats.date('${row['due_on']}')),
]);

/// The words for one value of a closed list the server sent.
String wordFor(Strings strings, Object? list, Object? value) {
  final one = rowsOf(list).where((row) => row['value'] == value).firstOrNull;
  final words = said(strings, one);

  return words.isEmpty ? '${value ?? ''}' : words;
}

// ─── How much a word wants attention ───

/// Only ever repeats a word that is beside it.
enum Signal { positive, danger, warning, info, none }

const _signals = <String, Signal>{
  // Where an entry stands
  'expired': Signal.danger,
  'incomplete': Signal.warning,
  'undated': Signal.warning,
  'not_counted': Signal.warning,
  'expiring': Signal.warning,
  'current': Signal.positive,
  // Where a requirement stands
  'unknown': Signal.info,
  'needs_review': Signal.warning,
  'met': Signal.positive,
  'not_met': Signal.danger,
  'blocked': Signal.warning,
  // Whether something applies
  'applicable': Signal.positive,
  'applies': Signal.positive,
  'undecided': Signal.info,
  'undetermined': Signal.info,
  // Whether what is required is held
  'held': Signal.positive,
  'missing': Signal.danger,
  'lapsed': Signal.danger,
  // Notices, decisions, steps, controls and names on a list
  'awaiting_approval': Signal.warning,
  'approved': Signal.positive,
  'refused': Signal.danger,
  'given': Signal.positive,
  'pending': Signal.warning,
  'done': Signal.positive,
  'finished': Signal.positive,
  'running': Signal.info,
  'effective': Signal.positive,
  'ineffective': Signal.danger,
  'not_evaluated': Signal.warning,
  'open': Signal.warning,
  'stale': Signal.warning,
  'confirmed': Signal.danger,
  'inconclusive': Signal.warning,
};

Signal signalOf(Object? state) => _signals['$state'] ?? Signal.none;

/// What in one area is wrong or unsettled, worst first: how much it wants attention, the last part
/// of the key that says it, and how many. Nothing for an area this reader may not open.
List<(Signal, String, int)> attentionOf(Json area) {
  final standing = mapOf(area['standing']);
  final requirements = mapOf(standing['requirements']);
  final entries = mapOf(standing['entries']);
  final waiting = mapOf(standing['waiting']);

  return [
    (Signal.danger, 'expired', countOf(entries['expired'])),
    (Signal.danger, 'notMet', countOf(requirements['not_met'])),
    (Signal.danger, 'listed', countOf(waiting['listed'])),
    (Signal.danger, 'faults', countOf(waiting['faults'])),
    (Signal.warning, 'names', countOf(waiting['names'])),
    (Signal.warning, 'notCounted', countOf(entries['not_counted'])),
    (Signal.warning, 'expiring', countOf(entries['expiring'])),
    (Signal.warning, 'blocked', countOf(requirements['blocked'])),
    (Signal.warning, 'needsReview', countOf(requirements['needs_review'])),
    (Signal.info, 'notAssessed', countOf(requirements['unknown'])),
  ].where((one) => one.$3 > 0).toList();
}

// ─── Areas ───

/// Something every entity uses and that keeps no entries of its own: a way to work, and not a duty.
bool isTool(Json area) =>
    area['serves_every_entity'] == true && listOf(area['record_kinds']).isEmpty;

bool hasPanel(Json area, String panel) => listOf(area['panels']).contains(panel);

String applicabilityOf(Json area) => '${mapOf(area['applicability'])['state']}';

/// The key of the word for whether a duty reaches a company, which for one that is only planned is
/// "would".
String appliesKey(String state, {bool planned = false}) =>
    'legal.compliance.applies.${planned && state == 'applicable' ? 'wouldApply' : state}';

/// Why nothing is listed as asked, as the last part of its key.
///
/// A company that does not exist owes nothing; a rule that applies and was not worked through yet
/// is work outstanding; and only what is left is silence.
String whyNothingAsked(List<Json> areas, {bool planned = false}) {
  if (planned) return 'notFormed';

  final ruled = areas.any(
    (area) =>
        applicabilityOf(area) == 'applicable' &&
        listOf(mapOf(area['applicability'])['evidence'])
            .any((one) => '$one'.startsWith('rule_version:')),
  );

  return ruled ? 'notDrawnUp' : 'none';
}

/// Reasons that more than one row gives in the same words, so a page prints each of them once.
Set<String> sharedReasons(List<Json> rows, String Function(Json row) reason) {
  final seen = <String, int>{};
  for (final row in rows) {
    final why = reason(row);
    if (why.isNotEmpty) seen[why] = (seen[why] ?? 0) + 1;
  }

  return {
    for (final MapEntry(key: why, value: times) in seen.entries)
      if (times > 1) why,
  };
}

/// Whole days from today, in the zone of the business, to a date: negative once it has passed.
int daysUntil(String day, {DateTime? now}) {
  final today = Formats.toBusiness(now ?? DateTime.now());

  return DateTime.parse('${day.substring(0, 10)}T00:00:00Z')
      .difference(DateTime.utc(today.year, today.month, today.day))
      .inDays;
}

// ─── What is asked, by who asks ───

/// What one kind of source asks for: the law, a contract, a platform's rules, a policy of the
/// business's own, guidance.
///
/// The groups are never added together. A duty of law nobody has assessed and a habit the business
/// set itself are not two halves of one figure, and a share over both would say they were.
class SourceGroup {
  const SourceGroup({
    required this.source,
    required this.rows,
    required this.byStatus,
    required this.ended,
  });

  /// From the server's own count of one kind of source, for a line that shows none of its rows.
  factory SourceGroup.counted(Json counted, List<Json> statuses) => SourceGroup(
    source: counted,
    rows: const [],
    ended: 0,
    byStatus: {
      for (final one in statuses)
        '${one['value']}': countOf(mapOf(counted['by_status'])[one['value']]),
    },
  );

  /// `{value, label, label_ar}`
  final Json source;
  final List<Json> rows;
  final Map<String, int> byStatus;

  /// How many are no longer asked and stay on file.
  final int ended;

  int get met => byStatus['met'] ?? 0;

  /// What nobody has assessed is among the ones asked for and never among the ones met.
  int get owed => byStatus.values.fold(0, (all, n) => all + n) - (byStatus['not_applicable'] ?? 0);

  /// [words] are the closed lists that came with the rows. [totals] is how many stand where as the
  /// server counts them, for a page that shows only some of the rows.
  static List<SourceGroup> of(List<Json> requirements, Json words, {List<Json>? totals}) {
    final statuses = rowsOf(words['statuses']);

    return [
      for (final source in rowsOf(words['source_classes']))
        if ([
              for (final row in requirements)
                if (row['source_class'] == source['value']) row,
            ]
            case final rows when rows.isNotEmpty)
          SourceGroup(
            source: source,
            rows: rows,
            ended: rows.where((row) => row['retired_at'] != null).length,
            byStatus: switch (totals
                ?.where((one) => one['source_class'] == source['value'])
                .firstOrNull) {
              final counted? => SourceGroup.counted(counted, statuses).byStatus,
              null => {
                for (final status in statuses)
                  '${status['value']}': rows
                      .where((row) => row['retired_at'] == null && row['status'] == status['value'])
                      .length,
              },
            },
          ),
    ];
  }
}

/// Where a duty comes from, in the few words a list has room for.
String originOf(Strings strings, Json words, Json row) {
  final formats = Formats(strings.locale.languageCode);
  final source = mapOf(row['source']);

  switch (row['source_class']) {
    case 'statute':
      final cited = rowsOf(source['citations']).firstOrNull;

      return cited == null
          ? strings('legal.compliance.requirement.noCitation')
          : together(strings, [said(strings, cited, 'source'), cited['article']]);
    case 'platform_rule':
      return strings('legal.compliance.requirement.readOn', {
        'source': together(strings, [
          wordFor(strings, words['platforms'], source['platform']),
          source['document_title'] ?? source['document_reference'],
        ]),
        'date': formats.date('${source['document_retrieved_on']}'),
      });
    case 'contract':
      return source['counterparty_withheld'] == true
          ? strings('legal.compliance.nameWithheld')
          : kept(source['counterparty']);
    case 'internal_policy':
      return strings('legal.compliance.requirement.approvedByOn', {
        'name': kept(source['approved_by_name']),
        'date': formats.date('${source['approved_on']}'),
      });
    default:
      return kept(source['issuer']);
  }
}

// ─── What an entry says ───

/// The value of one field as a list of short texts, empty where nothing was recorded.
List<String> valueWords(Strings strings, Json field, Object? value) {
  if (value == null || value == '' || (value is List && value.isEmpty)) return const [];

  final formats = Formats(strings.locale.languageCode);

  return switch (field['type']) {
    'choice' => [wordFor(strings, field['options'], value)],
    'choices' => [for (final one in listOf(value)) wordFor(strings, field['options'], one)],
    'yes_no' => [strings(value == true ? 'legal.compliance.yes' : 'legal.compliance.no')],
    'date' => [formats.date('$value')],
    'moment' => [formats.dateTime('$value')],
    'number' => [formats.count(num.tryParse('$value'))],
    'place' => [said(strings, value, 'name')],
    'places' || 'jurisdictions' => [for (final one in listOf(value)) said(strings, one, 'name')],
    'words' => [for (final one in listOf(value)) '$one'],
    _ => ['$value'],
  };
}

const _short = {'text', 'choice', 'number', 'place'};

/// The few words that tell one entry of a register from the next, from its own short fields.
///
/// An entry about a person carries no title, so this is all a list has to call it by. A withheld
/// value says so, and is never the mask on its own.
String entrySummary(Strings strings, Json kind, Json record, {int most = 3}) {
  final declared = {for (final field in rowsOf(kind['fields'])) field['key']: field};
  final words = <String>{};

  for (final line in rowsOf(record['fields'])) {
    final field = declared[line['key']];
    if (field == null || !_short.contains(field['type']) || words.length >= most) continue;
    if (line['withheld'] == true) {
      words.add(strings('legal.compliance.nameWithheld'));
    } else if (line['value'] != record['reference']) {
      words.addAll(valueWords(strings, field, line['value']));
    }
  }

  return together(strings, words.take(most).toList());
}

/// What an entry is called in a list: its title, or for one about a person what tells it apart.
String entryName(Strings strings, Json kind, Json record) {
  final summary = record['names_people'] == true
      ? entrySummary(strings, kind, record, most: 2)
      : '';

  return summary.isEmpty ? kept(said(strings, record)) : summary;
}

/// An entry among others to choose from: its title, its own number, the day of something that
/// happened, and what kind it is where the title does not say so.
String entryChoice(Strings strings, Formats formats, Json record) {
  final (name, kind) = (said(strings, record), said(strings, record, 'kind_label'));
  final day = record['occurred_at'] ?? record['known_at'];
  final words = together(strings, [
    name,
    record['reference'],
    if (day != null) formats.date('$day'),
  ]);

  return name == kind ? words : '$words ($kind)';
}

/// An entry's own number for itself, after what its register calls it: `Permit number TL-7`.
String? referenceOf(Strings strings, Json kind, Json record) {
  final reference = record['reference'];
  if ('${reference ?? ''}'.isEmpty) return null;

  final line = rowsOf(record['fields']).where((one) => one['value'] == reference).firstOrNull;
  final field = rowsOf(kind['fields']).where((one) => one['key'] == line?['key']).firstOrNull;

  return '${said(strings, field)} ${kept(reference)}'.trim();
}

/// What is wrong with an entry, in sentences: what the server found, and which details are missing.
List<String> wrongWith(Strings strings, Json kind, Json record) {
  final names = {for (final field in rowsOf(kind['fields'])) field['key']: said(strings, field)};
  final missing = [for (final key in listOf(record['missing'])) names[key] ?? '$key'];

  return [
    for (final finding in rowsOf(record['findings']))
      '${finding[strings.isArabic ? 'ar' : 'en'] ?? ''}',
    if (missing.isNotEmpty)
      strings('legal.compliance.stillMissing', {
        'fields': Formats(strings.locale.languageCode).list(missing),
      }),
  ];
}
