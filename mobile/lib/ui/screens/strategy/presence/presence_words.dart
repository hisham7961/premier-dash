/// The public presence in the words of its reader. What the server names itself arrives as `{value, label}`;
/// here is what stands around those names. A figure that was not shown is unknown and never nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/presence_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/figure_text.dart' show figureRun;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/said.dart';
import '../parts/words.dart';

export '../parts/words.dart';

class PresenceReader extends CenterReader {
  PresenceReader({required super.auth, required super.filters, required super.subject})
    : repository = PresenceRepository(subject.desk);

  final PresenceRepository repository;

  bool get mayManage => may('strategy.manage_watchlists');
  bool get mayJudge => may('strategy.evaluate_sources');
  bool get mayPrepare => may('strategy.prepare');
  bool get mayWord => mayPrepare && may('strategy.use_ai');
}

/// `strategy.presence.…` in the words of the reader.
String presenceSays(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.presence.$key', args);

/// The same with a number in it that its word follows.
String presenceCounts(
  BuildContext context,
  String key,
  Object? count, [
  Map<String, Object?>? args,
]) => Strings.of(context).plural('strategy.presence.$key', (shareOf(count) ?? 0).toInt(), args);

/// The keys of one family of words, as a list or a form offers them.
List<(String, String, String?)> wordsOf(BuildContext context, String at, List<String> keys) => [
  for (final key in keys) (key, presenceSays(context, '$at$key'), null),
];

const formats = ['video', 'short_video', 'picture', 'article', 'text', 'unknown'];
const topics = ['how_to', 'offer', 'launch', 'answer', 'behind', 'customers', 'other'];
const pageKinds = ['home', 'product', 'catalogue', 'offers', 'policy', 'help', 'other'];
const mentionKinds = ['article', 'review', 'video', 'shop', 'directory', 'other'];
const issues = [
  'looks_like_our_site',
  'uses_our_name',
  'price_far_below',
  'unknown_seller',
  'concern',
];

Signal signalOfNature(Object? nature) => switch (nature) {
  'possible_issue' => Signal.warning,
  'question' => Signal.info,
  _ => Signal.none,
};

/// How strong the signs are. A strong one is no accusation, and has the tone of no verdict.
Signal signalOfStrength(Object? strength) => strength == 'weak' ? Signal.none : Signal.info;

Signal signalOfState(Object? state) => switch (state) {
  'open' || 'proposed' || 'taken' => Signal.info,
  'cleared' || 'looked_at' || 'done' => Signal.positive,
  _ => Signal.none,
};

/// How the last look at a place or a page went. Before the first there is neither good nor bad.
(String, Signal) lookOf(Object? state) => switch (state) {
  null => ('never', Signal.none),
  'read' || 'unchanged' => ('opened', Signal.positive),
  'gone' || 'failed' => ('$state', Signal.danger),
  _ => ('closed', Signal.warning),
};

Widget lookChip(BuildContext context, Object? state) {
  final (key, signal) = lookOf(state);

  return StateChip(presenceSays(context, 'looks.$key'), signal);
}

/// The name somebody gave it, or the address it answers at.
String nameOfPlace(Strings strings, Json place) => isolated(
  inLanguage(strings, place['name'], place['name_ar']) ??
      '${place['host'] ?? place['address'] ?? ''}',
);

/// What something of the profile is called. One that is not named for this reader is not told by its key either.
List<String> calledOf(Strings strings, Object? keys, Object? called) => [
  for (final key in listOf(keys))
    if (mapOrNull(mapOf(called)[key]) case final known?)
      if (inLanguage(strings, known['name'], known['name_ar']) case final name?) isolated(name),
];

/// Null where there is nothing to say, so that the line is left out.
String? namesOf(BuildContext context, List<String> names) =>
    names.isEmpty ? null : formatsOf(context).list(names);

/// `{how_to: 6, offer: 1}` as the names with their counts, the most first.
String? countsOf(
  BuildContext context,
  Object? counts,
  String Function(String key) name, {
  int? most,
}) {
  final all = [
    for (final MapEntry(:key, :value) in mapOf(counts).entries) (key, shareOf(value) ?? 0),
  ]..sort((one, other) => other.$2.compareTo(one.$2));

  return namesOf(context, [
    for (final (key, n) in all.take(most ?? all.length))
      '${name(key)} ${isolated(countOf(context, n))}',
  ]);
}

/// A figure that was shown or brought. An amount arrives with the places of its currency and keeps them.
String? figureOf(Strings strings, Object? value, [Object? currency]) => switch (currency) {
  final String currency when currency.isNotEmpty => switch (Decimal.tryParse('$value')) {
    final amount? => figureRun(
      const MoneyFormat().format(amount, decimals: placesOf(value)),
      currency: currency,
    ),
    null => null,
  },
  _ => valueText(strings, value),
};

/// Seconds as a person waits them; under a tenth of one the thousandths are told.
String? waitOf(BuildContext context, Object? milliseconds) => switch (shareOf(milliseconds)) {
  null => null,
  final ms when ms < 100 => presenceSays(context, 'wait.ms', {'n': countOf(context, ms)}),
  final ms => presenceSays(context, 'wait.s', {
    'n': (ms / 1000).toStringAsFixed(ms < 10000 ? 2 : 1),
  }),
};

String? weightOf(BuildContext context, Object? bytes) => switch (shareOf(bytes)) {
  null => null,
  final size when size < 1000000 => presenceSays(context, 'weight.kb', {
    'n': (size / 1000).toStringAsFixed(size < 10000 ? 1 : 0),
  }),
  final size => presenceSays(context, 'weight.mb', {'n': (size / 1000000).toStringAsFixed(1)}),
};

/// A rating with its scale and with how many gave it. How many is part of it: without that, it says so.
String? ratingOf(BuildContext context, Object? rating) {
  final said = mapOrNull(rating);
  if (said == null) return null;
  final strings = Strings.of(context);
  final words = {
    'value': valueText(strings, said['value']),
    'of': valueText(strings, said['of'] ?? 5),
  };

  return said['count'] == null || said['of'] == null
      ? presenceSays(context, 'mentions.ratedOpen', words)
      : presenceCounts(context, 'mentions.rated', said['count'], words);
}

/// The states that somebody gives. Every other one comes from what was seen, also where an earlier decision is
/// still kept with the record.
const _givenBySomebody = {'set_aside', 'looked_at', 'taken', 'done', 'dropped'};

/// Who decided about it and when, for everything somebody can decide about here. It names a person only for
/// the state that person gave.
class DecidedNote extends StatelessWidget {
  const DecidedNote(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) =>
      one['decided_by'] == null || !_givenBySomebody.contains(mapOf(one['state'])['value'])
      ? const SizedBox.shrink()
      : ProseText(
          presenceSays(context, 'decidedBy', {
            'state': codedOf(Strings.of(context), one['state']),
            'name': isolated('${one['decided_by']}'),
            'day': dayOf(context, one['decided_at']),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        );
}

/// Has one site or channel looked at now. It is done in the background, so what is said is that it was asked
/// for and not what was found.
PageAct lookNow(BuildContext context, PresenceReader reader, Object? place) {
  final asked = presenceSays(context, 'look.asked');

  return PageAct(presenceSays(context, 'look.now'), (_) async {
    await reader.repository.look(idOf(place));

    return asked;
  });
}

/// Figures under one another. One without a value is left out, or said to be unknown where [unknown] names it.
class Facts extends StatelessWidget {
  const Facts(this.facts, {super.key});

  final List<(String, String?)> facts;

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: 0, [
    for (final (label, value) in facts)
      if (value != null) FactRow(label, value: value),
  ]);
}
