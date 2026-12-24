/// The plans a record led to: which part of each, how far that work is, and by when. For the page of any
/// record that can hang on a plan. It is put on one on the web, where the parts of a plan stand side by side.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart' show mapOf, mapOrNull;
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'said.dart';
import 'words.dart';

class HangsOnPlans extends StatelessWidget {
  const HangsOnPlans(this.plans, {super.key, this.withheld, this.note, required this.tap});

  /// `[{link, plan, plan_state, item, name, stands: {value, label, on, due_on}?}]`.
  final Object? plans;

  /// How many it hangs on that are not open to the reader.
  final Object? withheld;
  final String? note;
  final VoidCallback? Function(String? link) tap;

  static const _over = {'done', 'dropped'};

  static Signal _signal(Object? state) => switch (state) {
    'done' => Signal.positive,
    'held_up' => Signal.warning,
    'in_force' || 'underway' => Signal.info,
    _ => Signal.none,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(plans);
    final isWithheld = (shareOf(withheld) ?? 0) > 0;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.plans.hangs.$key', args);

    return RowsCard(
      title: t('title'),
      note: rows.isEmpty ? null : note,
      empty: isWithheld ? null : t('none'),
      rows: [
        for (final one in rows)
          if ((mapOrNull(one['stands']), mapOf(one['plan_state'])) case (final stands, final plan))
            RowTile(
              title: isolated('${one['plan']}'),
              chips: [codedChip(context, stands ?? plan, _signal)],
              lines: [
                one['name'] == null
                    ? strings('strategy.plans.links.goneItem')
                    : '${strings('strategy.plans.items.${one['item']}')}: ${isolated('${one['name']}')}',
                if (stands != null && plan['value'] != 'in_force')
                  t('planIs', {'state': codedOf(strings, plan)}),
                if (dayOf(context, stands?['on']) case final day?) t('saidOn', {'day': day}),
                if (!_over.contains(stands?['value']))
                  if (dayOf(context, stands?['due_on']) case final day?) t('dueOn', {'day': day}),
              ],
              onTap: tap(one['link'] as String?),
            ),
      ],
      foot: [
        if (isWithheld)
          const Padding(
            padding: EdgeInsets.fromLTRB(16, 4, 16, 14),
            child: RegionNotes(isWithheld: true),
          ),
      ],
    );
  }
}
