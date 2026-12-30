/// Whom a rule reaches, put together from conditions: all of them or one of them, each looking at one
/// thing. A group can stand inside a group. With none at all the rule holds for everybody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/papers.dart';
import '../../../models/rule_writing.dart';
import '../../kit/kit.dart';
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
    List<FormAsk> of(Json answers) => [
      ...asks.condition(reads, answers),
      if (answers['input'] != null) FormAsk.yes(_not, strings('legal.law.not')),
    ];

    final said = await showSheet<Json>(
      context,
      FormSheet(
        title: strings(held == null ? 'legal.law.addCondition' : 'legal.law.correctCondition'),
        action: strings('legal.law.keepLook'),
        held: {...?held?.said, if (held?.not ?? false) _not: true},
        asks: of,
        settle: (_, answers) => asks.settleCondition(reads, answers),
        send: (answers) async => saidBy(of, answers),
      ),
    );
    if (said == null) return;

    final not = said.remove(_not) == true;
    held == null
        ? group.parts.add(RulePart.condition(said, not: not))
        : (held
            ..said = said
            ..not = not);
    onChanged();
  }

  /// The question whether it holds where the condition is not so. It is asked with the condition and kept beside it.
  static const _not = 'not';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final parts = group.parts;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (parts.length > 1)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: Semantics(
              label: strings('legal.law.together'),
              container: true,
              explicitChildNodes: true,
              child: Segments<String>(
                isWide: true,
                chosen: group.op ?? 'all',
                choices: [
                  for (final one in choicesOf(strings, asks.offers['operators']))
                    if (const {'all', 'any'}.contains(one.$1)) (one.$1, one.$2),
                ],
                onChoose: (op) {
                  group.op = op;
                  onChanged();
                },
              ),
            ),
          ),
        if (parts.isEmpty && deep > 1)
          ProseText(strings('legal.law.emptyGroup'), style: context.type.bodySmall),
        for (final part in parts)
          part.isGroup ? _group(strings, part) : _one(context, strings, part),
        const SizedBox(height: Space.two),
        Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [
            Act(
              strings('legal.law.addCondition'),
              sign: Signs.add,
              onPressed: reads.isEmpty ? null : () => _write(context),
            ),
            if (deep < _deepest && parts.isNotEmpty && reads.isNotEmpty)
              Act(
                strings('legal.law.addGroup'),
                kind: ActKind.plain,
                onPressed: () {
                  parts.add(RulePart.group(group.op == 'all' ? 'any' : 'all'));
                  onChanged();
                },
              ),
          ],
        ),
      ],
    );
  }

  Widget _remove(Strings strings, RulePart part, [String? name]) => RoundAct(
    Signs.close,
    says: [strings('legal.law.removeCondition'), ?name].join(': '),
    onPressed: () {
      group.parts.remove(part);
      onChanged();
    },
  );

  Widget _one(BuildContext context, Strings strings, RulePart part) {
    final lacking = unanswered((answers) => asks.condition(reads, answers), part.said);
    final words = asks.inWords(part.said, reads);

    return Row(
      spacing: Space.two,
      children: [
        Expanded(
          child: EntryRow(
            name: words,
            about: part.not ? strings('legal.law.not') : null,
            beneath: lacking.isEmpty
                ? null
                : Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: NewsMark(
                      strings('legal.form.needed', {'fields': formatsOf(context).list(lacking)}),
                      news: News.critical,
                    ),
                  ),
            way: Signs.pencil,
            onTap: () => _write(context, part),
          ),
        ),
        _remove(strings, part, words),
      ],
    );
  }

  /// A group inside the group: a stem along all that belongs to it.
  Widget _group(Strings strings, RulePart part) => Builder(
    builder: (context) => Container(
      margin: const EdgeInsets.symmetric(vertical: Space.two),
      padding: const EdgeInsetsDirectional.only(start: Space.three),
      decoration: BoxDecoration(
        border: BorderDirectional(start: BorderSide(color: context.hues.sky.hue, width: 2)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: SwitchListTile(
                  title: Text(strings('legal.law.not'), style: context.type.bodyMedium),
                  contentPadding: EdgeInsets.zero,
                  value: part.not,
                  onChanged: (not) {
                    part.not = not;
                    onChanged();
                  },
                ),
              ),
              _remove(strings, part),
            ],
          ),
          ConditionEditor(
            group: part,
            reads: reads,
            asks: asks,
            onChanged: onChanged,
            deep: deep + 1,
          ),
        ],
      ),
    ),
  );
}
