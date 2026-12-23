/// What is said of a request for approval where it takes a line or two: what it is about, what is
/// asked, the facts a decision turns on, and who asked or decided and when.
///
/// The rules are the web's (`legalRequests.js` in `resources/js/lib`).
library;

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart' show mapOrNull;
import '../../../models/papers.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart' show isolated;

/// Facts that can stand at the head of a row where no record names it. The others only qualify
/// something.
const _canLead = {'what', 'who', 'amount'};

/// A fact as the server sends it, some words, a day or an amount, for this reader.
String factInWords(Strings strings, Json fact) {
  final formats = Formats(strings.locale.languageCode);

  return switch (fact['kind']) {
    'money' => figureRun(
      formats.money(
        Decimal.tryParse('${fact['amount']}'),
        decimals: (fact['decimals'] as num?)?.toInt() ?? 3,
      ),
      currency: '${fact['currency']}',
    ),
    'day' => isolated(formats.date('${fact['on']}')),
    'days' => formats.range('${fact['from']}', '${fact['to']}') ?? '',
    _ => named(saidOf(strings, fact['text'])),
  };
}

/// What leads a row is what tells it from the next one: the record, or the first fact where there is
/// no record to name. The act is the same in many rows, so it stands under that.
({String lead, String? act, String? facts}) requestWords(Strings strings, Json row) {
  final turnsOn = rowsOf(row['turns_on']);
  final asked = '${row['operation_label'] ?? row['operation']}';
  final about = saidOf(strings, row['about']);
  final first = about == null && _canLead.contains(turnsOn.firstOrNull?['what'])
      ? factInWords(strings, turnsOn.removeAt(0))
      : null;
  final lead = about == null ? first : named(about);
  final facts = together(strings, [
    for (final fact in turnsOn)
      strings('legal.approval.fact.${fact['what']}', {'what': factInWords(strings, fact)}),
    // A line of its own, so it begins as one.
  ]).replaceFirstMapped(RegExp('^[a-z]'), (letter) => letter[0]!.toUpperCase());

  return (
    lead: lead ?? asked,
    act: lead == null ? null : asked,
    facts: facts.isEmpty ? null : facts,
  );
}

/// Who asked and when, or who decided it and what became of the approval since.
List<String> requestHistory(Strings strings, Json row, {DateTime? now}) {
  final formats = Formats(strings.locale.languageCode);
  String day(Object? at) => isolated(formats.date('$at'));
  String by(String key, Object? who, Object? at) => strings(
    'legal.approval.$key${who == null ? 'Plain' : ''}',
    {'who': named(who), 'when': day(at)},
  );

  if (row['status'] == 'pending') {
    return [
      row['is_mine'] == true
          ? strings('legal.approval.askedByYou', {'when': day(row['requested_at'])})
          : by('askedBy', row['requested_by'], row['requested_at']),
    ];
  }

  final holdsUntil = DateTime.tryParse('${row['expires_at'] ?? ''}');

  return [
    by('closed.${row['status']}', row['decided_by'], row['decided_at'] ?? row['requested_at']),
    if (mapOrNull(row['taken_back']) case final undone?)
      by('closed.taken_back', undone['by'], undone['at']),
    if (row['status'] == 'approved')
      if (row['consumed_at'] case final at?)
        strings('legal.approval.used', {'when': day(at)})
      else if (holdsUntil != null)
        strings(
          holdsUntil.isAfter(now ?? DateTime.now())
              ? 'legal.approval.holdsUntil'
              : 'legal.approval.ranOut',
          {'when': day(row['expires_at'])},
        ),
  ];
}
