/// What the screens of account recovery share: how much a state wants attention, how long something
/// takes in words, and what is in a link somebody pasted.
library;

import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'json.dart';
import 'papers.dart';

/// A state, a step or a reason, whose words come from the server as `{code, en, ar}`.
String said(Strings strings, Object? words) {
  final both = mapOf(words);

  return inLanguage(strings, both['en'], both['ar']) ?? '';
}

List<String> eachSaid(Strings strings, Object? several) => [
  for (final words in rowsOf(several)) said(strings, words),
];

Signal recoverySignal(Object? state) => switch (mapOf(state)['code']) {
  'waiting' => Signal.warning,
  'ready' || 'issued' || 'begun' => Signal.info,
  'finished' => Signal.positive,
  'contested' => Signal.danger,
  _ => Signal.none,
};

/// A number of minutes as somebody would say it: in hours where it comes to whole ones.
///
/// Two of them take another ending where they stand as a figure of their own ([isAlone]) than within a sentence.
String lengthOf(Strings strings, Object? minutes, {bool isAlone = false}) {
  final n = (minutes as num?)?.toInt() ?? 0;
  if (isAlone && n == 120) return strings('recovery.twoHours');
  if (isAlone && n == 2) return strings('recovery.twoMinutes');

  return n % 60 == 0
      ? strings.plural('recovery.hours', n ~/ 60)
      : strings.plural('recovery.minutes', n);
}

/// The word behind the `#` of the link in what somebody pasted, or why it is of no use here:
/// `notALink` for a part of one, `elsewhere` for the link of another server, which is not told what
/// stands in it.
({String? word, String? wrong}) recoveryLink(String pasted, String? serverBase) {
  final link = Uri.tryParse(RegExp(r'https?://\S+').firstMatch(pasted)?[0] ?? '');
  if (link == null || link.pathSegments.lastOrNull != 'recover' || link.fragment.isEmpty) {
    return (word: null, wrong: 'notALink');
  }

  final here = Uri.tryParse(serverBase ?? '');
  if (link.host != here?.host || link.port != here?.port) return (word: null, wrong: 'elsewhere');

  return (word: link.fragment, wrong: null);
}
