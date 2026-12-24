/// What the pages of the plans share: their words, the colour of each code, and amounts in the unit they
/// are counted in.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/plans_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart';
import '../parts/told.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';

export '../parts/told.dart';

const planStates = ['draft', 'in_force', 'replaced', 'ended'];
const workStates = ['not_begun', 'underway', 'held_up', 'done', 'dropped'];
const analysisKinds = ['swot', 'pestle', 'forces', 'bcg', 'positioning', 'scenarios', 'capital'];
const levels = ['low', 'medium', 'high'];

/// Whom a page of the plans is for: what it asks from, and what its reader may do.
class PlansDesk {
  PlansDesk(this.auth, this.filters, StrategySubject subject)
    : repository = PlansRepository(subject.desk);

  final AuthController auth;
  final FiltersController filters;
  final PlansRepository repository;

  bool _may(String permission) => auth.user?.can(permission) ?? false;

  bool get mayPrepare => _may('strategy.prepare');
  bool get mayApprove => _may('strategy.approve');
  bool get mayUseModels => _may('strategy.use_ai');

  /// They may say yes to what they wrote themselves.
  bool get isOwner => auth.user?.isOwner ?? false;

  /// What a press on something that leads to [link] does. Null where the reader has no such page.
  VoidCallback? tap(BuildContext context, String? link) =>
      centerTap(context, link, auth: auth, filters: filters);
}

String say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.plans.$key', args);

String sayMany(BuildContext context, String key, Object? count, [Map<String, Object?>? args]) =>
    Strings.of(context).plural('strategy.plans.$key', shareOf(count)?.toInt() ?? 0, args);

/// The code of something the server sends as `{value, label}`.
String? codeOf(Object? coded) => mapOf(coded)['value'] as String?;

/// What it is called.
String codeSaid(BuildContext context, Object? coded) =>
    sentence(context, mapOf(coded)['label']) ?? notKnown(context);

/// Words that somebody wrote, whole and in their own direction. Null where there are none.
String? asSaid(Object? words) =>
    words is String && words.trim().isNotEmpty ? isolated(words) : null;

String? personOf(Object? person) => asSaid(mapOf(person)['name']);

String placeCalled(BuildContext context, Object? code) =>
    isolated(countryName(Strings.of(context), code) ?? '$code');

/// Lines under one another, or null where there are none, so that no empty one is drawn.
String? beneath(Iterable<String> lines) => lines.isEmpty ? null : lines.join('\n');

/// A few of them in one sentence, or null where there are none.
String? listed(BuildContext context, Iterable<String?> all) => switch ([...all.nonNulls]) {
  [] => null,
  final some => formatsOf(context).list(some),
};

/// `From … to …`, whichever of the two days is known.
String? lasts(BuildContext context, Object? from, Object? to) {
  final (first, last) = (dayOf(context, from), dayOf(context, to));
  if (first == null && last == null) return null;

  return say(context, first == null ? 'days.to' : (last == null ? 'days.from' : 'days.fromTo'), {
    'from': isolated(first ?? ''),
    'to': isolated(last ?? ''),
  });
}

/// How fine an amount was written: the noughts a computer fills up with say nothing.
int _finely(String amount) =>
    amount.contains('.') ? placesOf(amount.replaceFirst(RegExp(r'0+$'), '')).clamp(0, 3) : 0;

String? _number(Object? raw, {int? places, bool signed = false}) =>
    switch (Decimal.tryParse('$raw')) {
      final value? when raw != null => const MoneyFormat().format(
        value,
        decimals: places ?? _finely('$raw'),
        signed: signed,
      ),
      _ => null,
    };

/// A plain value in the unit it is counted in: `12,000 KWD`, `45%`, `3 shops`. [line] is what it belongs
/// to: `{unit, currency, measure}`. Null where it is not known.
String? amountOf(Object? value, Json line, {bool signed = false, int? places}) {
  final number = _number(value, signed: signed, places: places);
  if (number == null) return null;
  if (line['currency'] case final String currency) return isolated('$number $currency');
  final unit = line['unit'];
  if (unit == 'percent' || unit == 'percentage') return isolated('$number%');

  return isolated(
    line['measure'] == 'counted' && unit is String ? '$number ${isolated(unit)}' : number,
  );
}

/// The same of a figure. Where it is not known it says that, and never a nought.
String? figureOf(Object? figure, Json line, {bool signed = false}) {
  final metric = Metric.from(figure);
  if (!metric.isAvailable) return null;

  return amountOf(
    metric.raw,
    {...line, 'currency': metric.currency},
    signed: signed,
    // What was worked out of two counts is no finer than a tenth: nobody opens 1.505 shops.
    places: line['measure'] == 'counted' && _finely('${metric.raw}') > 1 ? 1 : null,
  );
}

/// The goal of [version] that is known by [key], with what it is counted in. The key stays from one version
/// to the next.
Json goalOf(Json version, Object? key) =>
    rowsOf(version['objectives'])
        .expand((objective) => rowsOf(objective['key_results']))
        .where((one) => one['key'] == key)
        .firstOrNull ??
    const {};

/// What is taken for granted of a figure, counted in what that figure was when the line was written.
Json countedIn(Json assumption) => {
  'currency': mapOrNull(mapOf(assumption['was'])['value'])?['currency'],
};

/// Sums in several currencies beside one another, never added.
List<String> sumsOf(Object? sums) => [
  for (final sum in rowsOf(sums))
    ?amountOf(sum['amount'], sum, places: (sum['decimals'] as num?)?.toInt()),
];

/// Whether a figure is below nought, above it, or neither.
int signOf(Object? raw) => switch (Decimal.tryParse('$raw')) {
  null => 0,
  final value when value.isZero => 0,
  final value => value.negative ? -1 : 1,
};

/// How many are kept back. Some answers count them, others say only that there are some.
bool isWithheld(Object? withheld) => withheld == true || (withheld is num && withheld > 0);

String withheldNote(BuildContext context) => Strings.of(context)('strategy.parts.region.withheld');

Signal signalOfVersion(Object? state) => switch (state) {
  'draft' => Signal.info,
  'waiting' || 'refused' => Signal.warning,
  'in_force' => Signal.positive,
  _ => Signal.none,
};

Signal signalOfGoal(Object? state) => switch (state) {
  'reached' || 'on_track' => Signal.positive,
  'behind' => Signal.warning,
  'missed' => Signal.danger,
  _ => Signal.none,
};

Signal signalOfWork(Object? state) => switch (state) {
  'underway' => Signal.info,
  'held_up' => Signal.warning,
  'done' => Signal.positive,
  _ => Signal.none,
};

Signal signalOfReview(Object? state) => switch (state) {
  'open' => Signal.warning,
  'settled' => Signal.positive,
  _ => Signal.none,
};

/// A page that says something about all of itself, in small.
class PageNote extends StatelessWidget {
  const PageNote(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}
