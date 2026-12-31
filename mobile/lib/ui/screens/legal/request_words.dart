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

/// What a request comes to, put in the order somebody decides it in. The server sends its lines with nothing
/// but their labels, so a label that is not known here stands among the facts and is never folded.
typedef Decided = ({
  /// The matter itself, and whom it is for.
  Json? what,
  Json? whose,
  Json? amount,

  /// The days it is about.
  Json? over,

  /// What becomes of it once it is approved.
  List<Json> becomes,

  /// The words whoever asked gave for it.
  List<Json> why,
  List<Json> facts,

  /// What only tells this request from another of its kind.
  List<Json> usual,
});

const _whose = {'For', 'Company'};
const _why = {'Reason given', 'Purpose'};
const _becomes = {'Close it as', 'To be replaced with', 'Conclusion', 'It would show', 'Goes to'};
const _usual = {'Version', 'Language', 'Currency', 'Place', 'Record', 'Their reference'};

/// Whether a line of a request is called one of these, by the English word of the server.
bool isLabelled(Json line, Set<String> labels) => labels.contains(mapOrNull(line['label'])?['en']);

Decided decidedOf(List<Json> lines) {
  final what = lines.firstOrNull;
  final rest = lines.skip(1).toList();
  Json? taken(bool Function(Json line) isIt) {
    final at = rest.indexWhere(isIt);
    return at < 0 ? null : rest.removeAt(at);
  }

  List<Json> all(Set<String> labels) {
    final these = [
      for (final line in rest)
        if (isLabelled(line, labels)) line,
    ];
    rest.removeWhere(these.contains);
    return these;
  }

  final whose = taken((line) => isLabelled(line, _whose));
  final amount = taken((line) => line['kind'] == 'money');
  final over = taken((line) => line['kind'] == 'days');
  final becomes = all(_becomes);
  final why = all(_why);
  final usual = all(_usual);

  return (
    what: what,
    whose: whose,
    amount: amount,
    over: over,
    becomes: becomes,
    why: why,
    // One line alone wants no fold.
    facts: [...rest, if (usual.length == 1) ...usual],
    usual: usual.length == 1 ? const [] : usual,
  );
}

/// The label of a line, or what it says, in the language of the reader.
String wordsOfLine(Strings strings, Object? words) =>
    '${mapOrNull(words)?[strings.isArabic ? 'ar' : 'en'] ?? ''}';

/// What a line of a request says, in one run. Null for a list, which is several.
String? lineInWords(Strings strings, Json line) {
  final formats = Formats(strings.locale.languageCode);
  String day(Object? on) => isolated(formats.date('$on'));

  return switch (line['kind']) {
    'money' => figureRun(
      formats.money(
        Decimal.tryParse('${line['amount']}'),
        decimals: (line['decimals'] as num?)?.toInt() ?? 3,
      ),
      currency: '${line['currency']}',
    ),
    'count' => formats.count(line['count'] as num?),
    'day' => day(line['on']),
    'days' => switch ((line['from'], line['to'])) {
      (final from?, final to?) => strings('legal.record.heldBetween', {
        'from': day(from),
        'to': day(to),
      }),
      (final from?, _) => strings('legal.approval.withNoEnd', {'from': day(from)}),
      (_, final to) => strings('legal.record.heldUntil', {'on': day(to)}),
    },
    'list' => null,
    _ => wordsOfLine(strings, line['text']),
  };
}
