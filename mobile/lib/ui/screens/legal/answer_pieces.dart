/// What the approved rules made of a question about business across borders, and what they brought.
///
/// A question nobody has asked, a question with no answer and an answer that needs a person are
/// three different things, and each says which it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_industries.dart' show appliesSignal;
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'paper_pieces.dart';

/// One question as a row: the answer, how far it is settled, why not where it is not, whose it is
/// to settle, and folded under it the rules that were asked and what they read.
class AnswerRow extends StatelessWidget {
  const AnswerRow({
    super.key,
    required this.question,
    required this.answer,
    this.below = const [],
    this.isBare = false,
  });

  /// It stands on a tile of its own, which has the room around it already.
  final bool isBare;

  final String question;

  /// Null where nobody has put the question to the rules.
  final Json? answer;

  /// What can be done about it, or what it came to in figures.
  final List<Widget> below;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final asked = Text(
      strings('legal.crossBorder.answer.question.$question'),
      style: theme.textTheme.bodyMedium,
    );
    final answer = this.answer;

    if (answer == null) {
      return _ground([
        asked,
        ProseText(
          strings('legal.crossBorder.answer.notAsked'),
          style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
        ),
        ...below,
      ]);
    }

    final outcome = outcomeText(strings, answer);
    final conclusion = mapOrNull(answer['conclusion']);

    return _ground([
      FigureRow(
        start: asked,
        end: StateChip(
          strings('legal.crossBorder.answer.status.${answer['status']}'),
          answerSignal(answer),
        ),
      ),
      ProseText(
        outcome ?? strings('legal.crossBorder.answer.notSettled'),
        style: (isBare ? theme.textTheme.titleLarge : theme.textTheme.titleMedium)?.copyWith(
          color: outcome == null ? colors.muted : null,
        ),
      ),
      for (final reason in rowsOf(answer['reasons']))
        ProseText(
          inLanguage(strings, reason['text'], reason['text_ar']) ?? '',
          style: theme.textTheme.bodyMedium,
        ),
      if (conclusion != null) ...[
        Fact(
          strings('legal.crossBorder.answer.concluded'),
          conclusionText(strings, question, conclusion['says']),
        ),
        QuoteText('${conclusion['why']}'),
      ] else if (mapOrNull(answer['reviewer']) case final reviewer?)
        ProseText(
          strings('legal.crossBorder.answer.forWhom', {
            'permission': inLanguage(strings, reviewer['label'], reviewer['label_ar']),
          }),
          style: theme.textTheme.bodySmall,
        ),
      ...below,
      _Trace(answer),
    ]);
  }

  Widget _ground(List<Widget> children) => isBare
      ? Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: children,
        )
      : PanelRow(children: children);
}

/// The rules that were asked and what they read. Folded: most readers want the answer, and the one
/// who doubts it wants all of this.
class _Trace extends StatelessWidget {
  const _Trace(this.answer);

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final rules = rowsOf(answer['rules']);
    final read = rowsOf(answer['facts_used']);

    return ExpansionTile(
      dense: true,
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(bottom: 6),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: Text(
        strings('legal.crossBorder.answer.rules'),
        style: small?.copyWith(fontWeight: FontWeight.w500),
      ),
      children: [
        if (rules.isEmpty) ProseText(strings('legal.crossBorder.answer.noRules'), style: small),
        for (final rule in rules)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(titleOf(strings, rule) ?? '', style: theme.textTheme.bodyMedium),
                for (final line in [
                  strings('legal.crossBorder.answer.ruleIn', {
                    'place': nameOf(strings, rule['jurisdiction']),
                    'v': named(rule['version_label']),
                  }),
                  strings('legal.crossBorder.answer.said.${rule['answer']}'),
                  if (rule['names'] != null)
                    strings('legal.crossBorder.answer.ruleNames', {'names': named(rule['names'])}),
                  for (final gap in rowsOf(rule['gaps']))
                    inLanguage(strings, gap['text'], gap['text_ar']) ?? '',
                ])
                  ProseText(line, style: small),
              ],
            ),
          ),
        if (read.isNotEmpty) ...[
          Text(
            strings('legal.crossBorder.answer.read'),
            style: small?.copyWith(fontWeight: FontWeight.w500),
          ),
          for (final fact in read)
            Fact(
              strings('legal.crossBorder.field.${fact['field']}'),
              fact['masked'] == true
                  ? strings('legal.shared.withheld')
                  : recordedText(strings, '${fact['field']}', fact['value']) ?? '',
              quiet: fact['masked'] == true,
            ),
        ],
        ProseText(
          strings('legal.crossBorder.answer.asOf', {
            'on': formatsOf(context).date('${answer['as_of']}'),
          }),
          style: small,
        ),
      ],
    );
  }
}

/// Obligations a record brought, as far as an approved rule of the country concerned says so.
List<Widget> dutyRows(BuildContext context, List<Json> duties) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return [
    for (final duty in duties)
      PanelRow(
        children: [
          FigureRow(
            start: ProseText(
              titleOf(strings, duty) ?? '',
              style: Theme.of(context).textTheme.bodyLarge,
            ),
            end: StateChip(
              strings('legal.industries.applicability.${duty['applicability']}'),
              appliesSignal(duty['applicability']),
            ),
          ),
          ProseText(
            together(strings, [
              nameOf(strings, duty['jurisdiction']),
              formats.range('${duty['period_start'] ?? ''}', '${duty['period_end'] ?? ''}'),
              if (duty['due_on'] != null)
                '${strings('legal.industries.due')} ${formats.date('${duty['due_on']}')}',
            ]),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
      ),
  ];
}
