/// A rule while it is being written, as the clause it will be: its name, on whom it falls and what it lays down. What
/// nobody has said yet stands there as quiet words. Each part leads to the questions it was put together from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/papers.dart';
import '../../../models/rule_writing.dart';
import '../../../models/sources.dart' show titleIn;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show FormAsk;
import 'rule_asks.dart';

/// Something a rule lays down, as it was answered.
typedef Given = ({String label, String value});

/// Of all it lays down, what a reader asks it for: a figure, then words, and the code of a form last.
Given? firstOfGiven(List<Given> given) {
  final code = RegExp(r'^[\w.-]*[A-Za-z][\w.-]*$');
  final said = given.where((one) => one.value.contains(' ') || !code.hasMatch(one.value));

  return said.where((one) => one.value.contains(RegExp(r'\d'))).firstOrNull ??
      said.firstOrNull ??
      given.firstOrNull;
}

class RuleSoFar extends StatelessWidget {
  const RuleSoFar({
    super.key,
    required this.draft,
    required this.asks,
    required this.given,
    required this.foot,
    required this.onName,
    required this.onFalls,
    required this.onGives,
    this.isWhole = false,
    this.isFallsSaid = true,
    this.grip,
  });

  final RuleDraft draft;
  final RuleAsks asks;
  final List<Given> given;
  final Widget foot;
  final VoidCallback? onName;
  final VoidCallback? onFalls;
  final VoidCallback? onGives;

  /// All of it, where it is read through. Beside a question it keeps to what tells one rule from another.
  final bool isWhole;

  /// Somebody has looked at whom it falls on. Before that no condition is no answer yet.
  final bool isFallsSaid;
  final Cuts? grip;

  /// Beside a question, this many conditions are read in full.
  static const _few = 2;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final name = titleIn(strings, draft.about);
        final kind = saidOf(strings, draft.kind);

        return InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              _part(
                onName,
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    name == null
                        ? _unsaid(context, strings('legal.law.noNameYet'))
                        : Text(name, style: context.type.titleMedium),
                    if (kind != null) Text(kind, style: context.type.bodySmall),
                  ],
                ),
              ),
              Clause(
                falls: _part(
                  onFalls,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(strings('legal.law.asks'), style: context.type.bodySmall),
                      ..._falls(context, strings),
                    ],
                  ),
                ),
                gives: _part(
                  onGives,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(strings('legal.law.gives'), style: context.type.bodySmall),
                      ..._gives(context, strings),
                    ],
                  ),
                ),
              ),
              foot,
            ],
          ),
        );
      },
    ),
  );

  /// As high where it can be pressed as where it cannot, so that nothing moves from step to step.
  Widget _part(VoidCallback? onTap, Widget child) => Semantics(
    button: onTap != null,
    child: RowTouch(onTap: onTap, padding: EdgeInsets.zero, child: child),
  );

  Widget _unsaid(BuildContext context, String words, [TextStyle? style]) => Text(
    words,
    style: (style ?? context.type.titleMedium)?.copyWith(color: context.shades.text3),
  );

  // ─── On whom it falls ───

  List<Widget> _falls(BuildContext context, Strings strings) {
    final all = draft.root.conditions.toList();
    final style = context.type.titleSmall;
    if (all.isEmpty) {
      final words = strings('legal.law.everybody');

      return [isFallsSaid ? Text(words, style: style) : _unsaid(context, words, style)];
    }
    if (isWhole || all.length <= _few) return [_group(context, strings, draft.root)];

    return [
      Text(_together(strings, draft.root), style: context.type.bodySmall),
      for (final one in all.take(_few)) _condition(context, strings, one),
      Text(
        strings('legal.approval.andMore', {'n': isolated('${all.length - _few}')}),
        style: context.type.bodySmall,
      ),
    ];
  }

  String _together(Strings strings, RulePart group) =>
      saidOf(strings, coded(draft.offers['operators'], group.op)) ?? '';

  Widget _condition(BuildContext context, Strings strings, RulePart part) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      if (part.not) Text(strings('legal.law.not'), style: context.type.bodySmall),
      ProseText(asks.inWords(part.said, draft.reads), style: context.type.titleSmall),
    ],
  );

  Widget _group(BuildContext context, Strings strings, RulePart group) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.one,
    children: [
      if (group.not) Text(strings('legal.law.not'), style: context.type.bodySmall),
      if (group.parts.length > 1)
        Text(_together(strings, group), style: context.type.bodySmall)
      else if (group.parts.isEmpty)
        Text(strings('legal.law.emptyGroup'), style: context.type.bodySmall),
      for (final part in group.parts)
        if (part.isGroup)
          Padding(
            padding: const EdgeInsetsDirectional.only(start: Space.three),
            child: _group(context, strings, part),
          )
        else
          _condition(context, strings, part),
    ],
  );

  // ─── What it lays down ───

  List<Widget> _gives(BuildContext context, Strings strings) {
    final first = firstOfGiven(given);
    if (first == null) {
      final isWhom = draft.kind != null && rowsOf(draft.kind!['fields']).isEmpty;

      return [
        isWhom
            ? Text(strings('legal.law.givesOnly'), style: context.type.titleSmall)
            : _unsaid(context, strings('legal.place.form.notSaid')),
      ];
    }

    final others = [
      for (final one in given)
        if (one != first) one,
    ];

    return [
      MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              isolated(first.value),
              style:
                  (isWhole && first.value.length <= 8
                          ? FigureSize.lead
                          : first.value.length <= 24
                          ? FigureSize.high
                          : FigureSize.head)
                      .words(context),
            ),
            Text(first.label, style: context.type.bodySmall),
          ],
        ),
      ),
      if (isWhole)
        for (final one in others)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: MergeSemantics(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(one.label, style: context.type.bodySmall),
                  Text(isolated(one.value), style: context.type.titleSmall),
                ],
              ),
            ),
          )
      else if (others.isNotEmpty)
        ProseText(
          [for (final one in others) isolated(one.value)].join(strings.isArabic ? '، ' : ', '),
          style: context.type.titleSmall,
        ),
    ];
  }
}

/// What it gives, answer by answer, as the boxes say it.
List<Given> givenInWords(Strings strings, List<FormAsk> asks, Json outcome) {
  String? inWords(FormAsk ask) => switch (outcome[ask.name]) {
    null || '' => null,
    true => strings('app.yes'),
    false => strings('app.no'),
    final given =>
      ask.isChoice
          ? ask.choices.where((one) => one.$1 == '$given').firstOrNull?.$2 ?? '$given'
          : '$given',
  };

  return [
    for (final ask in asks)
      if (inWords(ask) case final words?) (label: ask.label, value: words),
  ];
}
