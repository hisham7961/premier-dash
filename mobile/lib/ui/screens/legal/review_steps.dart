/// The steps of a review by the executives, one under the other: what each found is drawn as beads beside its name, and the
/// step opens on the findings, the work it left and the figures and rules it rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/metrics.dart' hide MetricKind;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords;
import 'compliance_pieces.dart' show Folded, newsOfSignal;
import 'duty_pieces.dart' show linkerOf;
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';
import 'review_pieces.dart';

class ReviewSteps extends StatelessWidget {
  const ReviewSteps(this.review, {super.key, required this.desk});

  final Json review;
  final Desk desk;

  /// How the things that were found stand, for the key over them.
  Set<Object?> get _found => {
    for (final step in rowsOf(review['steps']))
      if (step['withheld'] != true)
        for (final one in rowsOf(step['findings'])) one['tone'],
  };

  @override
  Widget build(BuildContext context) => RowPanel(
    title: Strings.of(context)('legal.workspace.review.steps'),
    children: [
      if (_found.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: Wrap(
            spacing: Space.five,
            runSpacing: Space.two,
            children: [
              for (final tone in const ['open', 'unknown'])
                if (_found.contains(tone))
                  BeadKey(
                    Strings.of(context)('legal.workspace.review.tone.$tone'),
                    isUnsure: tone == 'unknown',
                    isPlain: true,
                  ),
            ],
          ),
        ),
      for (final (index, step) in rowsOf(review['steps']).indexed)
        _Step(step, at: index + 1, desk: desk, isWorded: review['with_words'] == true),
    ],
  );
}

/// One step: which executive took it and what it found, and under it the findings, the work and the requests it left for a
/// person, what it read and the rules it rests on.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.at, required this.desk, required this.isWorded});

  final Json step;

  /// Which it is, counted from one.
  final int at;
  final Desk desk;

  /// The review asked the specialists for words. One that did not has none to miss.
  final bool isWorded;

  static bool _isMissing(Metric metric) => !metric.isAvailable && !metric.isRange;

  /// What the step rests on, in a line that says how much of it there is and how much of it nobody could give.
  String? _behind(Strings strings, BuildContext context) {
    final figures = rowsOf(step['figures']);
    final parts = [
      for (final (key, n) in [
        ('figures', figures.length),
        (
          'figuresMissing',
          figures.map((one) => Metric.from(one['amount'])).where(_isMissing).length,
        ),
        ('rulesBehind', rowsOf(step['rule_versions']).length),
      ])
        if (n > 0) strings.plural('legal.workspace.review.$key', n),
    ];

    return parts.isEmpty
        ? null
        : strings('legal.workspace.review.behind', {'what': formatsOf(context).list(parts)});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = saidOf(strings, step['title']) ?? '';
    final state = mapOf(step['state']);
    final isDone = state['code'] == 'done';
    final said = saidOf(strings, state);
    final mark = isDone || said == null
        ? null
        : NewsMark(said, news: newsOfSignal(reviewStepSignal(state['code'])));
    final number = _Number(at);

    // One that was withheld or never reached has its name, its state and why, and nothing to open.
    final isWithheld = step['withheld'] == true;
    if (isWithheld || !step.containsKey('engine')) {
      return EntryRow(
        lead: number,
        name: name,
        about: together(strings, [
          saidOf(strings, step['role']),
          saidOf(strings, step[isWithheld ? 'withheld_because' : 'why']),
        ]).ifAny,
        state: mark,
      );
    }

    final found = rowsOf(step['findings']);

    return FoldRow(
      lead: number,
      name: name,
      about: saidOf(strings, step['role']),
      state: mark,
      beneath: _beads(strings, found),
      within: (context) => _within(context, found, isDone ? said : null),
    );
  }

  /// What it found, a bead for each: full where it is open, a ring where it is not known.
  Widget? _beads(Strings strings, List<Json> found) {
    int of(String tone) => found.where((one) => one['tone'] == tone).length;
    final (open, unknown) = (of('open'), of('unknown'));
    if (open + unknown == 0) return null;

    String said(String tone, int n) =>
        countedOf(strings, strings('legal.workspace.review.tone.$tone'), '$n');

    return CountDots(
      [('open', open, (hues) => hues.coral), ('unknown', unknown, (hues) => hues.mute)],
      unsure: const {1},
      says: together(strings, [
        if (open > 0) said('open', open),
        if (unknown > 0) said('unknown', unknown),
      ]),
    );
  }

  Widget _within(BuildContext context, List<Json> found, String? usual) {
    final strings = Strings.of(context);
    final more = idOf(step['findings_not_listed'] ?? 0);
    final whose = {for (final one in found) mapOf(one['company'])['name']};
    final isOfOne = whose.length == 1 && whose.first != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (saidOf(strings, step['why']) case final why?)
          ProseText(why, style: context.type.bodyMedium),
        SmallWords([
          together(strings, [usual, saidOf(strings, step['basis'])]),
          engineOf(strings, step['engine']),
          if (isOfOne) countedOf(strings, strings('legal.workspace.review.book'), '${whose.first}'),
        ]),
        if (found.isNotEmpty)
          ShortList(first: 5, [
            for (final one in found) _Finding(one, desk: desk, isWhoseSaid: isOfOne),
          ]),
        if (more > 0) SmallWords([strings.plural('legal.workspace.review.foundMore', more)]),
        _Made(step, desk: desk),
        if (_behind(strings, context) case final words?)
          Folded(
            title: words,
            bare: true,
            children: [
              _Figures(rowsOf(step['figures'])),
              _Rules(rowsOf(step['rule_versions']), desk: desk),
            ],
          ),
        if (isWorded) _Words(mapOrNull(step['words']), desk: desk),
      ],
    );
  }
}

/// Where a step stands in the review.
class _Number extends StatelessWidget {
  const _Number(this.at);

  final int at;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: Space.five,
    child: Text(
      formatsOf(context).count(at),
      style: FigureSize.head.style(context).copyWith(color: context.shades.text3),
    ),
  );
}

/// A sentence for one thing a step found, which leads to the record it is about: a full bead where it is open, a ring where
/// it is not known.
class _Finding extends StatelessWidget {
  const _Finding(this.finding, {required this.desk, required this.isWhoseSaid});

  final Json finding;
  final Desk desk;

  /// All of them are of one company, which is said once over them.
  final bool isWhoseSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tone = '${finding['tone']}';
    final isTold = tone == 'open' || tone == 'unknown';
    final open = linkerOf(context, desk)('${finding['href'] ?? ''}');

    final words = Row(
      spacing: Space.three,
      children: [
        if (isTold)
          Semantics(
            label: strings('legal.workspace.review.tone.$tone'),
            child: FoundBead(isUnsure: tone == 'unknown', isPlain: true),
          ),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(saidOf(strings, finding) ?? '', style: context.type.bodyMedium),
              if (!isWhoseSaid)
                if (mapOf(finding['company'])['name'] case final whose?) SmallWords([named(whose)]),
            ],
          ),
        ),
        if (open != null) Icon(Signs.onward, size: Space.four, color: context.shades.text3),
      ],
    );
    final row = ConstrainedBox(
      constraints: BoxConstraints(minHeight: open == null ? Space.six : Space.seven),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: words,
      ),
    );

    return open == null
        ? row
        : Semantics(
            button: true,
            child: InkWell(
              onTap: open,
              borderRadius: BorderRadius.circular(Corner.small),
              child: row,
            ),
          );
  }
}

/// What a step read, a figure to a line with how it is known, and why one of them is missing once
/// for all it holds for.
class _Figures extends StatelessWidget {
  const _Figures(this.figures);

  final List<Json> figures;

  @override
  Widget build(BuildContext context) {
    if (figures.isEmpty) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    String said(String key, [Json? values]) => strings('legal.workspace.review.$key', values);
    String nameOfOne(Json figure) {
      final what = saidOf(strings, figure['label']) ?? '';

      return switch (figure['on']) {
        final String day => said('on', {'what': what, 'date': isolated(formats.date(day))}),
        _ => what,
      };
    }

    // Said on every line only where the lines differ.
    final engines = {for (final one in figures) engineOf(strings, one['engine'])};
    final notes = figureNotes(
      [for (final one in figures) (nameOfOne(one), Metric.from(one['amount']))],
      strings,
      basis: true,
    );

    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (index, one) in figures.indexed) ...[
            if (index > 0) const Divider(),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FigureRow(
                    start: ProseText(nameOfOne(one), style: text.bodyMedium),
                    end: MetricText(
                      Metric.from(one['amount']),
                      kind: one['kind'] == 'percent' ? MetricKind.percent : MetricKind.money,
                      style: text.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
                    ),
                  ),
                  for (final line in [
                    saidOf(strings, one['about']),
                    if (engines.length > 1) engineOf(strings, one['engine']),
                    if (mapOf(one['company'])['name'] case final whose?)
                      countedOf(strings, said('book'), '$whose'),
                    saidOf(strings, one['basis']),
                  ].nonNulls)
                    ProseText(line, style: text.bodySmall),
                ],
              ),
            ),
          ],
          for (final note in notes) ...[
            const SizedBox(height: 6),
            if (!note.all)
              Text(
                formats.list(note.labels),
                style: text.bodySmall?.copyWith(
                  color: PremierColors.of(context).text,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ProseText(note.text, style: text.bodySmall),
          ],
        ],
      ),
    );
  }
}

/// The versions of the law a step rests on, each opening its own page.
class _Rules extends StatelessWidget {
  const _Rules(this.rules, {required this.desk});

  final List<Json> rules;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    if (rules.isEmpty) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final link = linkerOf(context, desk);

    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            strings('legal.workspace.review.rules'),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          for (final rule in rules)
            LinkText(isolated(saidOf(strings, rule) ?? ''), onTap: link('${rule['href'] ?? ''}')),
        ],
      ),
    );
  }
}

/// The tasks a step opened and the requests it put up, as each of them stands now.
class _Made extends StatelessWidget {
  const _Made(this.step, {required this.desk});

  final Json step;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final made = rowsOf(step['made']);
    if (made.isEmpty) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final link = linkerOf(context, desk);
    final rules = {
      for (final rule in rowsOf(step['rule_versions'])) rule['id']: saidOf(strings, rule),
    };
    String said(String key, [Json? values]) => strings('legal.workspace.review.$key', values);

    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(header: true, child: Text(said('made'), style: context.type.titleSmall)),
          ShortList(first: 3, [
            for (final one in made)
              EntryRow(
                name: saidOf(strings, one['title']) ?? '',
                about: together(strings, [
                  saidOf(strings, one['kind']),
                  if (one['due_on'] case final String day)
                    said('due', {'date': isolated(formats.date(day))}),
                  if (rules[one['rule_version_id']] case final rule?)
                    said('forVersion', {'rule': isolated(rule)}),
                  said(one['new'] == true ? 'fresh' : 'held'),
                ]).ifAny,
                state: switch (saidOf(strings, one['state'])) {
                  final state? => NewsMark(state),
                  _ => null,
                },
                goesOn: link('${one['href'] ?? ''}') != null,
                onTap: link('${one['href'] ?? ''}'),
              ),
          ]),
        ],
      ),
    );
  }
}

/// Where the specialist's own words are read: in the conversation of whoever asked for them.
class _Words extends StatelessWidget {
  const _Words(this.words, {required this.desk});

  final Json? words;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final conversation = words?['conversation_id'];
    final open = conversation == null
        ? null
        : linkerOf(context, desk)(
            '/legal/workspace?entity=${desk.entityId}&conversation=$conversation',
          );

    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: open == null
          ? ProseText(saidOf(strings, words) ?? '', style: Theme.of(context).textTheme.bodySmall)
          : LeadsOn(strings('legal.workspace.review.words'), open),
    );
  }
}
