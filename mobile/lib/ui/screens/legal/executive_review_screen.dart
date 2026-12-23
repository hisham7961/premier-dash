/// One review by the executives: what it concludes and why, what was found open, and then each step
/// with the figures it read and the rules it rests on.
///
/// What could not be found out stands with the conclusion. A review that missed something is not to
/// be read as one that found nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'compliance_pieces.dart' show FirstFew, Folded, StateChip;
import 'duty_pieces.dart' show linkerOf;
import 'market_pieces.dart' show StandingLead;
import 'officer_pieces.dart' show FootNote;
import 'paper_pieces.dart';

class ExecutiveReviewScreen extends StatelessWidget {
  const ExecutiveReviewScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.workspace.review.$key', values);

    return RecordPage<Json>(
      title: said('plain'),
      load: () => WorkspaceRepository(desk.auth.api, desk.entityId).review(id),
      words: () async => const {},
      open: (other) => ExecutiveReviewScreen(desk: desk, id: other),
      notFound: (title: said('notHere'), body: said('notHereBody')),
      regions: (context, review, _) => [
        RecordHead(
          title: said('title', {
            'date': isolated(formatsOf(context).dateTime(review['asked_at'] as String?)),
          }),
          lines: [desk.entityName(strings)],
        ),
        Following(
          going: review['is_over'] == false,
          again: (context) => RecordPage.of(context).again(),
          child: _Conclusion(review),
        ),
        Panel(
          title: said('steps'),
          rows: [
            for (final (index, step) in rowsOf(review['steps']).indexed)
              _Step(step, at: index + 1, desk: desk, isWorded: review['with_words'] == true),
          ],
        ),
        FootNote(saidOf(strings, review['statement'])),
      ],
    );
  }
}

/// What it concludes, or how far it has come, or why it came to nothing, over the facts about it.
class _Conclusion extends StatelessWidget {
  const _Conclusion(this.review);

  final Json review;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.workspace.review.$key');

    final conclusion = mapOrNull(review['conclusion']);
    final (standing, signal, why) = switch (conclusion) {
      final one? => (
        saidOf(strings, one),
        conclusionSignal(one['code']),
        saidOf(strings, one['about']),
      ),
      null when review['is_over'] == false => (said('underWay'), Signal.none, said('underWayBody')),
      null => (
        saidOf(strings, review['state']),
        reviewSignal(mapOf(review['state'])['code']),
        saidOf(strings, review['why']),
      ),
    };
    final period = mapOf(review['period']);
    final ahead = idOf(review['days_ahead'] ?? 0);

    return StandingLead(
      label: said('label'),
      standing: standing ?? '',
      signal: signal,
      answer: [
        if (why != null) ProseText(why, style: Theme.of(context).textTheme.bodyMedium),
        _Lines(said('because'), [
          for (final one in rowsOf(conclusion?['because'])) saidOf(strings, one) ?? '',
        ]),
        _Lines(said('open'), [
          for (final one in rowsOf(conclusion?['open']))
            idOf(one['count'] ?? 0) > 1
                ? countedOf(strings, saidOf(strings, one), formats.count(one['count'] as num?))
                : saidOf(strings, one) ?? '',
        ]),
      ],
      facts: [
        Fact(
          said('asked'),
          isolated(formats.dateTime(review['asked_at'] as String?)),
          note: saidOf(strings, review['cause']),
        ),
        if (review['asked_by'] case final String who) Fact(said('by'), named(who)),
        if (review['finished_at'] case final String at)
          Fact(
            said('ended'),
            isolated(formats.dateTime(at)),
            note: saidOf(strings, review['state']),
          ),
        Fact(
          said('period'),
          formats.range(period['from'] as String?, period['to'] as String?) ?? '',
        ),
        Fact(said('ahead'), strings.plural('legal.workspace.review.days', ahead)),
      ],
    );
  }
}

/// Several short statements under what they have in common. Nothing where there are none.
class _Lines extends StatelessWidget {
  const _Lines(this.heading, this.lines);

  final String heading;
  final List<String> lines;

  @override
  Widget build(BuildContext context) {
    if (lines.isEmpty) return const SizedBox.shrink();
    final text = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        Semantics(header: true, child: Text(heading, style: text.titleSmall)),
        for (final line in lines)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('•  ', style: text.bodyMedium),
              Expanded(child: ProseText(line, style: text.bodyMedium)),
            ],
          ),
      ],
    );
  }
}

/// One step: which executive took it, what it read and from where, what it found, the rules it rests
/// on, and the work and the requests it left for a person.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.at, required this.desk, required this.isWorded});

  final Json step;

  /// Which it is, counted from one.
  final int at;
  final Desk desk;

  /// The review asked the specialists for words. One that did not has none to miss.
  final bool isWorded;

  static bool _isMissing(Metric metric) => !metric.isAvailable && !metric.isRange;

  /// What the step rests on, in a line that says how much of it there is and how much of it nobody
  /// could give.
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
    final text = Theme.of(context).textTheme;
    String said(String key, [Json? values]) => strings('legal.workspace.review.$key', values);

    // One that was withheld or never reached has its name, its state and why.
    final isWithheld = step['withheld'] == true;
    final isReached = !isWithheld && step.containsKey('engine');
    final why = saidOf(strings, step[isWithheld ? 'withheld_because' : 'why']);
    final more = idOf(step['findings_not_listed'] ?? 0);

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(
            said('step', {
              'n': isolated(formatsOf(context).count(at)),
              'name': saidOf(strings, step['title']) ?? '',
            }),
            style: text.titleMedium,
          ),
          end: StateChip(
            saidOf(strings, step['state']) ?? '',
            reviewStepSignal(mapOf(step['state'])['code']),
          ),
        ),
        for (final line in [
          saidOf(strings, step['role']),
          if (isReached) ...[engineOf(strings, step['engine']), saidOf(strings, step['basis'])],
        ].nonNulls)
          ProseText(line, style: text.bodySmall),
        if (why != null) ProseText(why, style: text.bodyMedium),
        if (isReached) ...[
          if (rowsOf(step['findings']) case final found when found.isNotEmpty)
            FirstFew(
              count: found.length,
              most: 6,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  for (final one in found.take(shown)) _Finding(one, desk: desk),
                  ...more,
                ],
              ),
            ),
          if (more > 0)
            ProseText(
              strings.plural('legal.workspace.review.foundMore', more),
              style: text.bodySmall,
            ),
          if (_behind(strings, context) case final words?)
            Folded(
              title: words,
              bare: true,
              children: [
                _Figures(rowsOf(step['figures'])),
                _Rules(rowsOf(step['rule_versions']), desk: desk),
              ],
            ),
          _Made(step, desk: desk),
          if (isWorded) _Words(mapOrNull(step['words']), desk: desk),
        ],
      ],
    );
  }
}

/// A sentence for one thing a step found, which leads to the record it is about.
class _Finding extends StatelessWidget {
  const _Finding(this.finding, {required this.desk});

  final Json finding;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final sentence = saidOf(strings, finding) ?? '';
    final open = linkerOf(context, desk)('${finding['href'] ?? ''}');
    final signal = switch (finding['tone']) {
      'open' => Signal.warning,
      'unknown' => Signal.info,
      _ => null,
    };

    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 4,
        children: [
          if (signal != null)
            StateChip(strings('legal.workspace.review.tone.${finding['tone']}'), signal),
          if (open == null)
            ProseText(sentence, style: text.bodyMedium)
          else
            LinkText(sentence, onTap: open),
          if (mapOf(finding['company'])['name'] case final whose?)
            Text(named(whose), style: text.bodySmall),
        ],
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
                      style: text.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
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
                  fontWeight: FontWeight.w600,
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
    final text = Theme.of(context).textTheme;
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
          Text(said('made'), style: text.titleSmall),
          FirstFew(
            count: made.length,
            most: 4,
            builder: (context, shown, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in made.take(shown))
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 2,
                      children: [
                        LinkText(
                          isolated(saidOf(strings, one['title']) ?? ''),
                          onTap: link('${one['href'] ?? ''}'),
                        ),
                        for (final line in [
                          saidOf(strings, one['kind']),
                          if (one['due_on'] case final String day)
                            said('due', {'date': isolated(formats.date(day))}),
                          if (rules[one['rule_version_id']] case final rule?)
                            said('forVersion', {'rule': isolated(rule)}),
                          said(one['new'] == true ? 'fresh' : 'held'),
                        ].nonNulls)
                          ProseText(line, style: text.bodySmall),
                        if (saidOf(strings, one['state']) case final state?)
                          StateChip(state, Signal.info),
                      ],
                    ),
                  ),
                ...more,
              ],
            ),
          ),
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
          : LinkText(strings('legal.workspace.review.words'), onTap: open),
    );
  }
}
