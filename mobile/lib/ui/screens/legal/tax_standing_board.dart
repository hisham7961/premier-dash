/// Every question that was put to the rules about where a company owes tax, as one board: a line for each country and
/// a field for each question in it, whole once an adviser concluded it, hatched where a rule indicates it, an outline
/// where nothing does. A field that is pressed is read under the board.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show ProseText;
import 'act_sheet.dart' show formatsOf, showSheet;
import 'area_pieces.dart' show SmallWords;
import 'expansion_board.dart' show besideEach;
import 'paper_pieces.dart' show QuoteText;
import 'tax_standing_acts.dart';

enum Settled {
  concluded,
  indicated,
  unsaid;

  String words(Strings strings) => switch (this) {
    concluded => strings('legal.taxRegister.standing.concluded'),
    indicated => strings('legal.taxRegister.standing.indicated'),
    unsaid => strings('legal.taxRegister.standing.unsaid'),
  };
}

Settled settledIn(Json answer) {
  if (mapOrNull(answer['conclusion']) != null) return Settled.concluded;
  final outcome = answer['outcome'];

  return outcome == null || '$outcome'.startsWith('no_') ? Settled.unsaid : Settled.indicated;
}

String questionOf(Strings strings, Json answer) =>
    strings('legal.crossBorder.answer.question.${answer['question']}');

/// Whom a question is about: the country it was asked of, or the supplier a treaty may protect.
String? aboutWhom(Strings strings, Json answer) => answer['question'] == 'treaty_entitlement'
    ? switch (mapOf(answer['supplier'])['name']) {
        final name? => '$name',
        _ => strings('legal.taxRegister.standing.supplier'),
      }
    : nameOf(strings, mapOrNull(answer['jurisdiction'])) ??
          strings('legal.taxRegister.standing.nowhere');

class StandingBoard extends StatelessWidget {
  const StandingBoard(this.answers, {super.key, required this.chosen, required this.onChoose});

  final List<Json> answers;
  final Object? chosen;
  final ValueChanged<Object?> onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final suppliers = strings('legal.taxRegister.standing.suppliers');
    final lines = <String, List<Json>>{};
    for (final one in answers.where((one) => one['question'] != 'treaty_entitlement')) {
      (lines[aboutWhom(strings, one)!] ??= []).add(one);
    }
    final treaties = answers.where((one) => one['question'] == 'treaty_entitlement').toList();
    if (treaties.isNotEmpty) lines[suppliers] = treaties;

    return InHue(
      (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final MapEntry(key: name, value: those) in lines.entries)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  NameText(name, style: context.type.titleMedium),
                  // Two beside each other while their names have room; the last of an odd number has the whole line.
                  for (var at = 0; at < those.length; at += _across(context))
                    besideEach(at + 1 < those.length ? _across(context) : 1, [
                      for (final one in those.skip(at).take(_across(context)))
                        BoardField(
                          one['question'] == 'treaty_entitlement'
                              ? aboutWhom(strings, one)!
                              : questionOf(strings, one),
                          settled: settledIn(one),
                          isChosen: one['id'] == chosen,
                          onTap: () => onChoose(one['id']),
                        ),
                    ]),
                ],
              ),
            Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                for (final stand in Settled.values)
                  if (answers.where((one) => settledIn(one) == stand).length case final count
                      when count > 0 || stand == Settled.concluded)
                    _Key(stand, stand.words(strings), count),
              ],
            ),
          ],
        ),
      ),
    );
  }

  int _across(BuildContext context) => MediaQuery.textScalerOf(context).scale(1) > 1.3 ? 1 : 2;
}

/// One question on the board, its ground saying how far it is settled.
class BoardField extends StatelessWidget {
  const BoardField(
    this.name, {
    super.key,
    required this.settled,
    required this.onTap,
    this.isChosen = false,
  });

  final String name;
  final Settled settled;
  final bool isChosen;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = context.hues.sky;
    final radius = BorderRadius.circular(Corner.small);
    final isWhole = settled == Settled.concluded;

    return Semantics(
      button: onTap != null,
      selected: isChosen,
      label: [name, settled.words(strings)].join(strings.isArabic ? '، ' : ', '),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: radius,
        child: Container(
          constraints: const BoxConstraints(minHeight: 56),
          decoration: isWhole
              ? bead(context, hue.hue, corner: Corner.small)
              : bead(
                  context,
                  null,
                  corner: Corner.small,
                  edge: isChosen ? context.shades.text : context.shades.text3,
                  width: isChosen ? 2 : 1,
                ),
          child: Stack(
            alignment: AlignmentDirectional.centerStart,
            children: [
              if (settled == Settled.indicated)
                Positioned.fill(
                  child: Hatched(radius: radius, color: hue.hue.withValues(alpha: 0.3)),
                ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
                child: NameText(
                  name,
                  style: context.type.labelLarge?.copyWith(
                    color: isWhole ? hue.on : context.shades.text,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Key extends StatelessWidget {
  const _Key(this.settled, this.name, this.count);

  final Settled settled;
  final String name;
  final int count;

  @override
  Widget build(BuildContext context) {
    final hue = context.hues.sky.hue;
    final radius = BorderRadius.circular(Corner.small);

    return Row(
      mainAxisSize: MainAxisSize.min,
      spacing: Space.two,
      children: [
        SizedBox(
          width: Space.four,
          height: Space.three,
          child: switch (settled) {
            Settled.indicated => Hatched(radius: radius, step: 4, color: hue),
            _ => DecoratedBox(decoration: bead(context, settled == Settled.concluded ? hue : null)),
          },
        ),
        Flexible(child: Text(name, style: context.type.bodySmall)),
        Text(formatsOf(context).count(count), style: FigureSize.row.style(context)),
      ],
    );
  }
}

/// The two questions a country can be asked about, before any was: each opens the form on itself.
class QuestionsToAsk extends StatefulWidget {
  const QuestionsToAsk(this.acts, {super.key, required this.done});

  /// Null for a reader who may not ask.
  final StandingActs? acts;
  final Future<void> Function(Object) done;

  @override
  State<QuestionsToAsk> createState() => _QuestionsToAskState();
}

class _QuestionsToAskState extends State<QuestionsToAsk> {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        for (final question in askedOfACountry)
          BoardField(
            strings('legal.crossBorder.answer.question.$question'),
            settled: Settled.unsaid,
            onTap: switch (widget.acts?.ask(question: question).sheet) {
              null => null,
              final sheet => () async {
                final answer = await showSheet<Object>(context, sheet());
                if (answer != null) await widget.done(answer);
              },
            },
          ),
      ],
    );
  }
}

/// What was asked and of whom.
class AnswerHead extends StatelessWidget {
  const AnswerHead(this.answer, {super.key});

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        NameText(aboutWhom(strings, answer) ?? '', style: context.type.titleMedium),
        Text(questionOf(strings, answer), style: context.type.bodySmall),
      ],
    );
  }
}

/// The answer in large words: what was concluded, and before that what the rules make of it.
class AnswerSaid extends StatelessWidget {
  const AnswerSaid(this.answer, {super.key});

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final conclusion = mapOrNull(answer['conclusion']);

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.25,
      child: ProseText(
        conclusion == null
            ? outcomeText(strings, answer) ?? strings('legal.crossBorder.answer.notSettled')
            : conclusionText(strings, answer['question'], conclusion['says']),
        style: context.type.titleLarge,
      ),
    );
  }
}

/// Why: the adviser's own words once there is a conclusion, and what the rules gave as their reason.
class AnswerWords extends StatelessWidget {
  const AnswerWords(this.answer, {super.key});

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final conclusion = mapOrNull(answer['conclusion']);
    final reviewer = mapOrNull(answer['reviewer']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (conclusion != null) ...[
          QuoteText('${conclusion['why']}'),
          if (outcomeText(strings, answer) case final outcome?) SmallWords([outcome]),
        ],
        for (final reason in rowsOf(answer['reasons']))
          ProseText(
            inLanguage(strings, reason['text'], reason['text_ar']) ?? '',
            style: context.type.bodyMedium,
          ),
        SmallWords([
          // That it needs a person is what the board says of all of them; how else it stands is said here.
          if (conclusion == null && answer['status'] != 'review_required')
            strings('legal.crossBorder.answer.status.${answer['status']}'),
          if (conclusion == null && reviewer != null)
            strings('legal.crossBorder.answer.forWhom', {
              'permission': inLanguage(strings, reviewer['label'], reviewer['label_ar']),
            }),
        ]),
      ],
    );
  }
}

/// The rules that were asked for the answer above, what each said, and what they read of the company.
class RulesAsked extends StatelessWidget {
  const RulesAsked(this.answer, {super.key, this.asOf, this.act, this.foot});

  final Json answer;

  /// The day the page says over all of them; an answer of another day says its own.
  final Object? asOf;

  /// What asks them again, of another country.
  final Widget? act;

  /// What is true of every answer of the rules.
  final String? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rules = rowsOf(answer['rules']);
    final read = rowsOf(answer['facts_used']);
    String said(String key, [Json? values]) => strings('legal.crossBorder.answer.$key', values);

    return RowPanel(
      title: said('rules'),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          SmallWords([
            if (answer['as_of'] != asOf)
              said('asOf', {'on': formatsOf(context).date('${answer['as_of']}')}),
            foot,
          ]),
          ?act,
        ],
      ),
      children: [
        if (rules.isEmpty) ProseText(said('noRules'), style: context.type.bodyMedium),
        for (final rule in rules)
          EntryRow(
            name: titleOf(strings, rule) ?? '',
            about: [
              said('said.${rule['answer']}'),
              said('ruleIn', {
                'place': nameOf(strings, rule['jurisdiction']),
                'v': named(rule['version_label']),
              }),
              if (rule['names'] != null) said('ruleNames', {'names': named(rule['names'])}),
              for (final gap in rowsOf(rule['gaps']))
                inLanguage(strings, gap['text'], gap['text_ar']) ?? '',
            ].join('\n'),
          ),
        if (read.isNotEmpty) ...[
          Text(said('read'), style: context.type.titleSmall),
          Pairs([
            for (final fact in read)
              (
                strings('legal.crossBorder.field.${fact['field']}'),
                fact['masked'] == true
                    ? strings('legal.shared.withheld')
                    : recordedText(strings, '${fact['field']}', fact['value']) ?? '',
              ),
          ]),
        ],
      ],
    );
  }
}
