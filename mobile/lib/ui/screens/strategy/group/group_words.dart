/// How the pages about several companies call things, and where their rows lead.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/metrics.dart' show MetricKind;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart' show placesOf;

String told(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.group.$key', args);

String toldOf(BuildContext context, String key, int count, [Map<String, Object?>? args]) =>
    Strings.of(context).plural('strategy.group.$key', count, args);

/// The words for something that is not known.
String notKnown(BuildContext context) => Strings.of(context)('strategy.parts.notKnown');

/// What a company is called, by its number, out of the companies an answer names.
typedef Called = String Function(Object? id);

Called calledIn(BuildContext context, Object? companies) {
  final strings = Strings.of(context);
  final names = {for (final one in rowsOf(companies)) '${one['id']}': nameOf(strings, one) ?? ''};

  return (id) => isolated(names['$id'] ?? '');
}

String namesOf(BuildContext context, Iterable<Object?> ids, Called called) =>
    formatsOf(context).list([for (final id in ids) called(id)]);

/// All of them by name: whom a sheet is about that is opened over several companies.
String namesIn(BuildContext context, List<Json> companies) =>
    namesOf(context, [for (final one in companies) one['id']], calledIn(context, companies));

/// The address of a page that is about [company]. Without it the page would open on another one.
String? linkOf(Object? link, Object? company) {
  final address = Uri.tryParse('${link ?? ''}');

  return address == null || address.path.isEmpty
      ? null
      : '${address.replace(queryParameters: {...address.queryParameters, 'entity': '$company'})}';
}

String optionLink(Object? id, Object? company) => linkOf('/strategy/capital-options/$id', company)!;

/// `2026-09`, or its first day, in words. Null where nobody said.
String? monthTold(BuildContext context, Object? month) => switch (month) {
  final String day when day.isNotEmpty => formatsOf(
    context,
  ).bucket(day.length == 7 ? '$day-01' : day, 'month'),
  _ => null,
};

/// An amount somebody wrote, to as many places as it was written with.
String amountTold(BuildContext context, Object? value, Object? currency, {int? places}) => isolated(
  '${formatsOf(context).decimal(Decimal.tryParse('$value'), places: places ?? placesOf(value))} $currency',
);

/// A figure of the server as a line of words: the amount, or why there is none.
String metricTold(BuildContext context, Object? raw) {
  final strings = Strings.of(context);
  final metric = Metric.from(raw);

  return metric.isAvailable
      ? amountTold(context, metric.raw, metric.currency, places: metric.decimals ?? 2)
      : metric.refusalText(strings.isArabic, strings.or, notKnown(context)) ?? notKnown(context);
}

/// How many months of a plan, or a percentage, by what the figure is.
const caseFigures = <(String key, String name, MetricKind kind)>[
  ('net_cash', 'net_cash', MetricKind.money),
  ('npv', 'npv', MetricKind.money),
  ('payback', 'payback_months', MetricKind.count),
  ('return_on_investment', 'roi', MetricKind.percent),
];

/// How a record or a use of capital stands.
Signal signalOf(Object? state) => switch (state) {
  'asked' || 'proposed' || 'under_review' => Signal.warning,
  'went_ahead' || 'running' => Signal.positive,
  'agreed' => Signal.info,
  _ => Signal.none,
};

/// How one stands in an order.
Signal signalOfPlace(Object? state) => switch (state) {
  'fits' => Signal.positive,
  'too_much' || 'blocked' || 'not_beside' => Signal.danger,
  'waits_for' || 'waits_in_a_circle' || 'need_not_known' => Signal.warning,
  _ => Signal.none,
};

/// Without a sum there is nothing one could fit into.
String placeTold(BuildContext context, Object? state, Object? available) =>
    told(context, 'laid.states.${state == 'fits' && available == null ? 'free' : state}');

/// One name for one thing somebody writes, so that sending it a second time after a lost answer writes it
/// once.
String newKey() {
  final chance = Random.secure();
  final bytes = [for (var i = 0; i < 16; i++) chance.nextInt(256)];
  bytes[6] = bytes[6] & 0x0f | 0x40;
  bytes[8] = bytes[8] & 0x3f | 0x80;
  final hex = [for (final one in bytes) one.toRadixString(16).padLeft(2, '0')].join();

  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-'
      '${hex.substring(16, 20)}-${hex.substring(20)}';
}

/// What somebody typed, or null where they left it.
String? typed(Object? answer) => switch ('${answer ?? ''}'.trim()) {
  '' => null,
  final words => words,
};

/// The answer of a page about several companies, with whom it names.
extension InScope on Json {
  Json get scope => mapOf(this['scope']);
}
