/// What the screens about technology share: words, days, how a proposal stands, and what is offered to choose from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../widgets/primitives.dart';
import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../links/match_parts.dart' show saidBy;

String techWord(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.tech.$key', args);

/// The title of a word of the server: a name as it is, or a sentence in the language of the reader.
String saidTitle(Strings strings, Object? word) => switch (mapOf(word)['title']) {
  final String name => name,
  final said => saidBy(strings, said) ?? '',
};

List<(String, String, String?)> choicesIn(Strings strings, Object? list) => [
  for (final one in rowsOf(list)) ('${one['value']}', saidTitle(strings, one), null),
];

String stateOf(Json one) => '${mapOf(one['state'])['value']}';

String dayIn(BuildContext context, Object? value) => isolated(formatsOf(context).date('$value'));

/// Who proposed it and who answered.
List<String> signedBy(BuildContext context, Json one) {
  String said(String key, String by, String at) => techWord(Strings.of(context), key, {
    'name': isolated('${one[by]}'),
    'day': dayIn(context, one[at]),
  });

  return [
    said('proposedBy', 'proposed_by', 'proposed_at'),
    if (one['decided_by'] != null) said('decidedBy', 'decided_by', 'decided_at'),
  ];
}

/// How a plan stands: it waits for a yes, it holds, or it no longer does.
String standingOf(Json one) =>
    const {'proposed', 'holds'}.contains(stateOf(one)) ? stateOf(one) : 'over';

double? _share(Decimal? percent) =>
    percent == null ? null : ((double.tryParse('$percent') ?? 0) / 100).clamp(0.0, 1.0);

/// How much is shown, and how much there may be at most, as shares of the whole. Nothing where nobody knows.
(double?, double?) sharesOf(Metric far) => far.isRange
    ? (_share(far.lowDecimal), _share(far.highDecimal))
    : far.isAvailable
    ? (_share(far.decimal), _share(far.decimal))
    : (null, null);

/// How far something is of the hundred: "50%", or between what it is, "0 to 60%", and "0–60%" where there is little room.
String farAs(Metric far, {bool isShort = false, Strings? strings}) {
  // Without the places nothing stands in: the server keeps six.
  String plain(Decimal? value) => switch (value?.toString()) {
    final said? when said.contains('.') => said.replaceFirst(RegExp(r'\.?0+$'), ''),
    final said => said ?? '',
  };
  if (!far.isRange) return isolated('${plain(far.decimal)}%');
  final (low, high) = (plain(far.lowDecimal), '${plain(far.highDecimal)}%');

  return isShort || strings == null
      ? isolated('$low\u2013$high')
      : strings('metric.rangeSpan', {'low': isolated(low), 'high': isolated(high)});
}
