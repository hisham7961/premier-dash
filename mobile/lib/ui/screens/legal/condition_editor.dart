/// Whom a rule reaches, put together from conditions: all of them or one of them, each looking at one
/// thing. A group can stand inside a group. With none at all the rule holds for everybody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/papers.dart';
import '../../../models/rule_writing.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'rule_asks.dart';
import 'source_pieces.dart' show choicesOf;

/// The group it is given is changed in place: it belongs to the page that is writing the rule, which
/// hears of it by [onChanged].
class ConditionEditor extends StatelessWidget {
  const ConditionEditor({
    super.key,
    required this.group,
    required this.reads,
    required this.asks,
    required this.onChanged,
    this.deep = 1,
  });

  /// The grammar allows more. Nobody reads more.
  static const _deepest = 4;

  final RulePart group;
  final List<Json> reads;
  final RuleAsks asks;
  final VoidCallback onChanged;
  final int deep;

  /// One condition, asked for on a sheet of its own: a new one, or [held] to put right.
  Future<void> _write(BuildContext context, [RulePart? held]) async {
    final strings = Strings.of(context);
    List<FormAsk> of(Json answers) => asks.condition(reads, answers);

    final said = await showSheet<Json>(
      context,
      FormSheet(
        title: strings(held == null ? 'legal.law.addCondition' : 'legal.law.correctCondition'),
        action: strings('legal.law.keepLook'),
        held: held?.said ?? const {},
        asks: of,
        settle: (_, answers) => asks.settleCondition(reads, answers),
        send: (answers) async => saidBy(of, answers),
      ),
    );
    if (said == null) return;

    held == null ? group.parts.add(RulePart.condition(said)) : held.said = said;
    onChanged();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final parts = group.parts;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        if (parts.length > 1)
          ChoiceField(
            label: strings('legal.law.together'),
            value: group.op,
            required: true,
            choices: [
              for (final one in choicesOf(strings, asks.offers['operators']))
                if (const {'all', 'any'}.contains(one.$1)) one,
            ],
            onChanged: (op) {
              group.op = op;
              onChanged();
            },
          ),
        if (parts.isEmpty)
          ProseText(
            strings(deep == 1 ? 'legal.law.everybody' : 'legal.law.emptyGroup'),
            style: theme.textTheme.bodyMedium,
          ),
        for (final part in parts) _part(context, strings, part),
        Wrap(
          spacing: 16,
          runSpacing: 4,
          children: [
            OutlinedButton(
              style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
              onPressed: reads.isEmpty ? null : () => _write(context),
              child: Text(strings('legal.law.addCondition'), textAlign: TextAlign.center),
            ),
            if (deep < _deepest && reads.isNotEmpty)
              TextButton(
                style: TextButton.styleFrom(minimumSize: const Size(48, 44)),
                onPressed: () {
                  parts.add(RulePart.group(group.op == 'all' ? 'any' : 'all'));
                  onChanged();
                },
                child: Text(strings('legal.law.addGroup'), textAlign: TextAlign.center),
              ),
          ],
        ),
      ],
    );
  }

  Widget _part(BuildContext context, Strings strings, RulePart part) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final lacking = part.isGroup
        ? const <String>[]
        : unanswered((answers) => asks.condition(reads, answers), part.said);

    return Container(
      padding: const EdgeInsetsDirectional.only(start: 12),
      decoration: BoxDecoration(
        border: BorderDirectional(
          start: BorderSide(color: colors.muted.withValues(alpha: 0.3), width: 2),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          if (part.isGroup)
            ConditionEditor(
              group: part,
              reads: reads,
              asks: asks,
              onChanged: onChanged,
              deep: deep + 1,
            )
          else
            ProseText(asks.inWords(part.said, reads), style: theme.textTheme.bodyLarge),
          if (lacking.isNotEmpty)
            ProseText(
              strings('legal.form.needed', {'fields': formatsOf(context).list(lacking)}),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.negative),
            ),
          SwitchListTile(
            title: Text(strings('legal.law.not'), style: theme.textTheme.bodyMedium),
            contentPadding: EdgeInsets.zero,
            value: part.not,
            onChanged: (not) {
              part.not = not;
              onChanged();
            },
          ),
          Wrap(
            spacing: 16,
            children: [
              if (!part.isGroup)
                TextButton(
                  onPressed: () => _write(context, part),
                  child: Text(strings('legal.source.correct')),
                ),
              TextButton(
                onPressed: () {
                  group.parts.remove(part);
                  onChanged();
                },
                child: Text(strings('legal.law.removeCondition')),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
