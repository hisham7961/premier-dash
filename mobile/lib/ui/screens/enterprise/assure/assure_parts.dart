/// What the pages of improvements and of missing money have in common: their words, and an amount as it is typed.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show Choice;
import '../keep/keep_parts.dart' show saidIn;

String assureSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.assure.$key', args);

const outcomeSignals = {'won': Signal.positive, 'nothing': Signal.none, 'lost': Signal.danger};

/// From the least to the most, and what it costs. An empty cost is not known, which is not nought.
List<FormAsk> worthAsks(Strings strings) => [
  FormAsk.words(
    'worth.from',
    assureSay(strings, 'least'),
    hint: assureSay(strings, 'leastHint'),
    required: true,
    number: true,
  ),
  FormAsk.words('worth.to', assureSay(strings, 'most'), required: true, number: true),
  FormAsk.words(
    'worth.cost',
    assureSay(strings, 'cost'),
    hint: assureSay(strings, 'costHint'),
    number: true,
  ),
  FormAsk.words('worth.currency', assureSay(strings, 'currency'), required: true),
];

/// What stood before is a beginning, and somebody changes it.
Json worthHeld(Json? value, Object? currency) => {
  if (value?['from'] != null) 'worth.from': '${value!['from']}',
  if (value?['to'] != null) 'worth.to': '${value!['to']}',
  if (value?['cost_said'] != null) 'worth.cost': '${value!['cost_said']}',
  if (currency != null) 'worth.currency': '$currency',
};

/// `worth.from` as `worth: {from}`, and without what was left blank.
Json worthSent(Json answers) {
  final plain = <String, dynamic>{};
  final worth = <String, dynamic>{};

  for (final MapEntry(:key, :value) in saidIn(answers).entries) {
    if (key.startsWith('worth.')) {
      worth[key.substring(6)] = value;
    } else {
      plain[key] = value;
    }
  }

  return {...plain, if (worth.isNotEmpty) 'worth': worth};
}

List<Choice> choicesOf(Strings strings, String group, Iterable<Object?> keys) => [
  for (final key in keys) ('$key', assureSay(strings, '$group.$key'), null),
];
