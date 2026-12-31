/// What the approved rules could charge for a return or a tax that is late, a rule at a time.
///
/// Two rules on one delay are often alternatives, so they are not added up: the most that one of them
/// comes to leads. What an authority has charged is a fact and what a rule could charge is an
/// estimate, and each says which it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/supposed_figures.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'risk_words.dart' show termsInWords;
import 'tax_pieces.dart';

/// One charge for being late: by whom or which rule, how it is called, what it comes to.
typedef _Cost = ({String name, String word, Metric figure, bool isCharged, List<String?> said});

class LatenessPanels extends StatelessWidget {
  const LatenessPanels(this.answer, {super.key});

  /// The whole answer of `/tax-lateness`.
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final late = rowsOf(data['late']);
    if (late.isEmpty) return const SizedBox.shrink();

    final meta = mapOf(answer['meta']);
    final word = inLanguage(strings, data['label'], data['label_ar']) ?? '';
    final costs = [for (final tax in late) (tax, _costsOf(context, tax, word))];
    final most = _most([for (final (_, all) in costs) ...all]);

    // Every row says whether it is a charge or what a rule could charge.
    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Tile(
            title: strings('legal.taxLedger.late.title'),
            block: (hues) => hues.coral,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (most != null) Figure(most.figure, size: FigureSize.lead),
                  for (final (index, (tax, all)) in costs.indexed)
                    FoldRow(
                      name: taxAndPlace(strings, tax),
                      about: [
                        // The kind is of the tax that is late, and not of what a rule could charge
                        // for it.
                        ?inLanguage(
                          strings,
                          mapOf(tax['kind'])['label'],
                          mapOf(tax['kind'])['label_ar'],
                        ),
                      ].join(),
                      isOpen: index == 0,
                      within: (context) => _Late(tax, all),
                    ),
                ],
              ),
            ),
          ),
          ExplainNotes([
            inLanguage(strings, meta['note'], meta['note_ar']),
            for (final tax in late)
              for (final delay in rowsOf(tax['delays']))
                for (final one in rowsOf(delay['rests_on']))
                  inLanguage(strings, one['en'], one['ar']),
            for (final rule in rowsOf(data['unplaced']))
              '${titleOf(strings, rule)}: ${inLanguage(strings, rule['why'], rule['why_ar'])}',
          ]),
        ],
      ),
    );
  }

  /// What an authority charged before what a rule could, and of each the most that is known.
  static _Cost? _most(List<_Cost> all) {
    double size(_Cost one) => double.parse('${one.figure.highDecimal ?? one.figure.decimal ?? 0}');
    final known =
        [
          for (final one in all)
            if (one.figure.isAvailable || one.figure.isRange) one,
        ]..sort(
          (a, b) =>
              a.isCharged == b.isCharged ? size(b).compareTo(size(a)) : (a.isCharged ? -1 : 1),
        );

    return known.firstOrNull;
  }
}

String? _refusal(Strings strings, Metric figure) =>
    figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));

/// [word] is what an amount no authority has charged is called.
List<_Cost> _costsOf(BuildContext context, Json tax, String word) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return [
    for (final charge in rowsOf(tax['charged_by_an_authority']))
      if (Metric.from(charge['figure']) case final figure)
        (
          name: inLanguage(strings, charge['label'], charge['label_ar']) ?? '',
          word: strings('legal.taxLedger.late.imposed'),
          figure: figure,
          isCharged: true,
          said: [_refusal(strings, figure)],
        ),
    for (final delay in rowsOf(tax['delays']))
      for (final rule in rowsOf(delay['charges']))
        if ((
              Metric.from(rule['figure']),
              [
                for (final gap in rowsOf(rule['waiting_for']))
                  inLanguage(strings, gap['label'], gap['label_ar']) ??
                      inLanguage(strings, gap['text'], gap['text_ar']) ??
                      '${gap['input']}',
              ],
            )
            case (final figure, final waits))
          (
            name: titleOf(strings, rule) ?? '',
            word: word,
            figure: figure,
            isCharged: false,
            said: [
              strings('legal.taxLedger.late.since', {
                'what': inLanguage(strings, delay['label'], delay['label_ar']),
                'days': strings.plural(
                  'legal.shared.days',
                  (delay['days_late'] as num?)?.toInt() ?? 0,
                ),
                'since': isolated(formats.date('${delay['since']}')),
                'until': isolated(formats.date('${delay['until']}')),
              }),
              termsInWords(strings, mapOrNull(rule['terms'])),
              if (rule['reached_the_cap'] != 'no') strings('legal.taxLedger.late.reachedCap'),
              if (waits.isNotEmpty)
                strings('legal.taxLedger.late.cannotSay', {'what': formats.list(waits)}),
              _refusal(strings, figure),
            ],
          ),
  ];
}

/// What being late with one tax costs: each charge with what it rests on, and each delay no approved
/// rule says the cost of. That is not nothing.
class _Late extends StatelessWidget {
  const _Late(this.tax, this.costs);

  final Json tax;
  final List<_Cost> costs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final one in costs) ...[
          EntryRow(name: one.name, about: one.word, figure: Figure(one.figure)),
          SmallWords(one.said),
        ],
        for (final delay in rowsOf(tax['delays']))
          if (rowsOf(delay['charges']).isEmpty) ...[
            EntryRow(
              name: inLanguage(strings, delay['label'], delay['label_ar']) ?? '',
              figureText: strings.plural(
                'legal.shared.days',
                (delay['days_late'] as num?)?.toInt() ?? 0,
              ),
            ),
            SmallWords([_refusal(strings, Metric.from(delay['why_none']))]),
          ],
      ],
    );
  }
}
