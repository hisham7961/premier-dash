/// What the screens about technology share: words, days, how a proposal stands, and what is offered to choose from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../widgets/primitives.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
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

Widget stateChip(Strings strings, Json one) => StateChip(
  saidTitle(strings, one['state']),
  const {'holds': Signal.positive, 'proposed': Signal.warning}[stateOf(one)] ?? Signal.none,
);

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

/// In three cards: what waits, what holds, and what no longer does.
List<Widget> inHeaps(Strings strings, List<Json> all, Widget Function(Json one) row) => [
  for (final group in const ['proposed', 'holds', 'over'])
    if ([
          for (final one in all)
            if (group == 'over'
                ? !const {'proposed', 'holds'}.contains(stateOf(one))
                : stateOf(one) == group)
              one,
        ]
        case final its when its.isNotEmpty)
      RowsCard(
        title: group == 'over'
            ? techWord(strings, 'endedOnes')
            : saidTitle(strings, its.first['state']),
        rows: [for (final one in its) row(one)],
      ),
];
