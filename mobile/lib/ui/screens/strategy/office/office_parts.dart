/// What the pages of the executive office share: what waits, the points and the lines of a brief, and what
/// it could not say anything of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/strategy/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart'
    show Act, ActKind, BesideGrip, CountDots, Cuts, FigureSize, Gripping, Rank, Signs, Space, Tile;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../parts/told.dart';
import 'brief_work.dart';

export '../parts/told.dart';

String say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.office.$key', args);

/// Named with the number told in full. What is no number counts for none.
String sayMany(BuildContext context, String key, Object? count, [Map<String, Object?>? args]) =>
    Strings.of(context).plural('strategy.office.$key', howMany(count), args);

int howMany(Object? count) => shareOf(count)?.toInt() ?? 0;

/// A moment inside a sentence.
String at(BuildContext context, Object? when) =>
    isolated(moment(context, when) ?? notKnown(context));

/// Whom a page of the office is for: what it asks from, and what its reader may do.
class OfficeDesk extends CenterReader {
  OfficeDesk({required super.auth, required super.filters, required super.subject})
    : repository = OfficeRepository(subject.desk);

  final OfficeRepository repository;

  bool get mayPrepare => may('strategy.prepare');
  bool get mayWord => may('strategy.use_ai');
  bool get mayTakeAlong => may('strategy.export') && may('reports.export');
}

/// What waits for this reader over all of the center, what presses most first, with the full number.
class WaitingCard extends StatelessWidget {
  const WaitingCard(this.waiting, {super.key, required this.desk});

  /// `{first, count, has_more, parts_that_could_not_say}`.
  final Json waiting;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'waiting.$key', args);
    final first = rowsOf(waiting['first']);
    final count = howMany(waiting['count']);
    final couldNot = howMany(waiting['parts_that_could_not_say']);
    final hasMore = waiting['has_more'] == true;
    final notes = [
      if (count > 0 && (count > first.length || hasMore))
        sayMany(context, hasMore ? 'waiting.allAndMore' : 'waiting.all', count, {
          'shown': countOf(context, first.length),
        }),
      if (couldNot > 0) sayMany(context, 'waiting.couldNot', couldNot),
    ];

    Widget row(Json one) => WaitingRow(one, desk: desk);

    if (first.isEmpty) {
      return RowsCard(
        title: t('title'),
        empty: t(switch (couldNot) {
          _ when hasMore => 'onlyMore',
          > 0 => 'noneKnown',
          _ => 'none',
        }),
        foot: [if (notes.isNotEmpty) SaidLines(notes, isQuiet: true)],
      );
    }

    // How much waits leads, the first of it is the one block of lime that grips into it, and what comes after it is a
    // list.
    Widget much([Cuts? grip]) {
      final notch = grip?.bottomEnd;

      return Tile(
        rank: Rank.lead,
        title: t('title'),
        grip: grip,
        padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // The mark of there being more stands inside the edge of the tile with the figure.
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    '${countOf(context, count)}${hasMore ? '+' : ''}',
                    textDirection: TextDirection.ltr,
                    style: FigureSize.lead.style(context),
                  ),
                ),
              ),
              const SizedBox(height: Space.three),
              CountDots([(t('title'), count, (hues) => hues.amber)], says: t('title')),
              if (notch != null)
                Container(
                  constraints: BoxConstraints(minHeight: notch.height + Space.two),
                  alignment: AlignmentDirectional.centerStart,
                  padding: EdgeInsetsDirectional.only(
                    top: Space.three,
                    bottom: 14,
                    end: notch.width,
                  ),
                  child: SaidLines(notes, isQuiet: true),
                )
              else if (notes.isNotEmpty) ...[
                const SizedBox(height: Space.three),
                SaidLines(notes, isQuiet: true),
              ],
            ],
          ),
        ),
      );
    }

    Widget foremost([Cuts? grip]) => Foremost(first.first, desk: desk, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: much, below: foremost)
        else ...[
          much(),
          foremost(),
        ],
        if (first.length > 1)
          RowsCard(title: null, rows: [for (final one in first.skip(1)) row(one)]),
      ],
    );
  }
}

/// One of what waits: what it is, how grave, and since or until when.
class WaitingRow extends StatelessWidget {
  const WaitingRow(this.one, {super.key, required this.desk});

  final Json one;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'waiting.$key', args);

    return RowTile(
      title: sentence(context, one['title']) ?? '',
      chips: [if (one['severity'] case final String severity) SeverityChip(severity)],
      lines: [
        if (one['due_on'] case final due?)
          t('due', {'day': isolated(dayOf(context, due) ?? '')})
        else
          t('since', {'day': isolated(dayOf(context, one['since']) ?? notKnown(context))}),
        if (one['is_theirs'] == false) t('others'),
      ],
      onTap: desk.tap(context, one['link'] as String?),
    );
  }
}

/// The first of what waits, on the one block of lime: how grave, since when, what it is, and the way into it.
class Foremost extends StatelessWidget {
  const Foremost(this.one, {super.key, required this.desk, this.grip, this.much});

  final Json one;
  final OfficeDesk desk;
  final Cuts? grip;

  /// How much waits, itself among it, where no other piece of the page says so.
  final String? much;

  @override
  Widget build(BuildContext context) {
    String t(String key, Map<String, Object?> args) => say(context, 'waiting.$key', args);
    final open = desk.tap(context, one['link'] as String?);
    final since = one['due_on'] != null
        ? t('due', {'day': isolated(dayOf(context, one['due_on']) ?? '')})
        : t('since', {'day': isolated(dayOf(context, one['since']) ?? notKnown(context))});

    return Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Row(
                spacing: Space.two,
                children: [
                  if (much == null) const Icon(Signs.bell, size: 20),
                  Expanded(
                    child: Text(
                      much == null ? since : say(context, 'waiting.title'),
                      style: context.type.labelLarge,
                    ),
                  ),
                  if (much case final count?)
                    Text(
                      count,
                      textDirection: TextDirection.ltr,
                      style: FigureSize.head.style(context),
                    ),
                ],
              ),
            ),
            const SizedBox(height: Space.three),
            ProseText(sentence(context, one['title']) ?? '', style: context.type.headlineSmall),
            if (one['is_theirs'] == false)
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: ProseText(say(context, 'waiting.others'), style: context.type.bodySmall),
              ),
            const SizedBox(height: Space.four),
            Wrap(
              spacing: Space.three,
              runSpacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (open != null)
                  Act(Strings.of(context)('kit.open'), kind: ActKind.bone, onPressed: open),
                if (one['severity'] case final String severity) SeverityChip(severity),
                if (much != null) Text(since, style: context.type.bodySmall),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// The points of a brief as rows: how grave each is, its day, what it rests on, and that it no longer
/// holds where that was corrected or is out of date since. A press opens the page it came from.
List<Widget> pointsOf(BuildContext context, Json brief, List<Json> facts, OfficeDesk desk) => [
  for (final fact in facts) _Point(fact, brief: brief, desk: desk),
];

class _Point extends StatelessWidget {
  const _Point(this.fact, {required this.brief, required this.desk});

  final Json fact;
  final Json brief;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = sentence(context, fact['said']) ?? '';
    final figure = mapOrNull(fact['figure']);
    final stale = fact['stale'];

    return RowTile(
      title: said,
      chips: [
        // That nothing presses needs no chip on every point.
        if (fact['severity'] case final String severity when severity != 'low')
          SeverityChip(severity),
      ],
      lines: [
        if (stale == null) dayOf(context, fact['on']),
        // The sentence says the figure. What it leaves out is only on what the figure rests.
        if (figure != null)
          for (final note in figureNotes(
            [('', Metric.from(figure['metric']))],
            strings,
            basis: true,
          ))
            if (!said.contains(note.text)) note.text,
      ],
      onTap: desk.tap(context, fact['link'] as String?),
      children: [
        if (stale != null) Freshness(asOf: fact['on'] as String?, stale: stale),
        PointActs(fact, said: said, brief: brief, desk: desk),
      ],
    );
  }
}

/// What a point rests on, and making something of it.
class PointActs extends StatefulWidget {
  const PointActs(
    this.fact, {
    super.key,
    required this.said,
    required this.brief,
    required this.desk,
    this.first,
  });

  /// The way to where the point came from, where the row itself does not lead there.
  final Widget? first;

  final Json fact;
  final String said;
  final Json brief;
  final OfficeDesk desk;

  @override
  State<PointActs> createState() => _PointActsState();
}

class _PointActsState extends State<PointActs> with Acts {
  @override
  Widget build(BuildContext context) {
    final evidence = evidenceOf(widget.brief['evidence'], widget.fact);
    final style = TextButton.styleFrom(
      minimumSize: const Size(48, 44),
      padding: const EdgeInsets.symmetric(horizontal: 4),
    );
    final followUp = followUpAct(context, widget.brief, widget.desk, fact: widget.fact);
    if (evidence == null && !widget.desk.mayPrepare) return widget.first ?? const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: 12,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            ?widget.first,
            if (evidence != null)
              TextButton(
                style: style,
                onPressed: () =>
                    showEvidence(context, load: () async => evidence, what: widget.said),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.one,
                  children: [
                    Flexible(child: Text(say(context, 'brief.evidence'))),
                    const Icon(Signs.onward, size: 16),
                  ],
                ),
              ),
            if (widget.desk.mayPrepare)
              TextButton(
                style: style,
                onPressed: busy ? null : () => act(() => followUp.form!(context)),
                child: Text(
                  say(context, 'acts.followUp'),
                  semanticsLabel: say(context, 'acts.followUpOf', {'what': widget.said}),
                ),
              ),
          ],
        ),
        RefusalNote(refusals),
      ],
    );
  }
}

/// What a point rests on, out of what the whole brief brings along. Null where it names nothing, and
/// where the answer brings none along: that is not told as withheld.
Json? evidenceOf(Object? evidence, Json fact) {
  final named = listOf(fact['evidence_ids']);
  if (named.isEmpty || evidence == null) return null;
  final rows = [
    for (final row in rowsOf(mapOf(evidence)['rows']))
      if (named.contains(row['id'])) row,
  ];

  return {'rows': rows, 'withheld': rows.length < named.length};
}

/// Figures over time. What is not known is a gap in the line and a sentence under its name, and no nought.
class LinesOverTime extends StatelessWidget {
  const LinesOverTime(this.lines, {super.key});

  /// `[{id, title, grain, from, to, lines: [{name, points}]}]`. Accounts whose money cannot be added are
  /// lines of their own.
  final List<Json> lines;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 22,
    children: [
      for (final line in lines)
        for (final one in rowsOf(line['lines'])) _Line(line, one),
    ],
  );
}

class _Line extends StatelessWidget {
  const _Line(this.line, this.one);

  final Json line;
  final Json one;

  static const _mostDays = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final grain = line['grain'] as String?;
    final title = sentence(context, line['title']) ?? '';
    final points = [
      for (final point in rowsOf(one['points']))
        (from: point['from'] as String?, metric: Metric.from(point['metric'])),
    ];
    final known = points.where((point) => point.metric.isAvailable).toList();
    final currency = known.map((point) => point.metric.currency).nonNulls.firstOrNull;
    String day(String? from) => grain == 'day' ? formats.date(from) : formats.bucket(from, grain);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        ProseText(
          [
            if (one['name'] case final String book)
              say(context, 'brief.lineOf', {'name': title, 'book': isolated(book)})
            else
              title,
            if (currency != null) isolated(currency),
          ].join(' '),
          style: theme.titleSmall,
        ),
        if (formats.range(line['from'] as String?, line['to'] as String?) case final days?)
          Text(isolated(days), style: theme.bodySmall),
        // The last one that is known, in words and with its day: where the line has come to.
        if (known.lastOrNull case final last?)
          FigureRow(
            start: Text(isolated(day(last.from)), style: theme.bodySmall),
            end: MetricText(
              last.metric,
              kind: currency == null ? MetricKind.count : MetricKind.money,
              strong: true,
            ),
          ),
        SaidLines(_gaps(context, points, formats, strings, day), isQuiet: true),
        if (known.isNotEmpty)
          TrendChart(
            points: [
              for (final point in points)
                {
                  'bucket': point.from,
                  'value': point.metric.isAvailable ? '${point.metric.raw}' : null,
                },
            ],
            currency: currency,
            decimals: known.map((point) => point.metric.decimals).nonNulls.firstOrNull ?? 0,
            grain: grain,
          ),
      ],
    );
  }

  /// The first few days of each reason a point is missing for, and how many there are of it.
  List<String> _gaps(
    BuildContext context,
    List<({String? from, Metric metric})> points,
    Formats formats,
    Strings strings,
    String Function(String? from) day,
  ) {
    final why = <String, List<String?>>{};
    for (final point in points) {
      if (point.metric.isAvailable) continue;
      final fallback = strings('metric.unavailable');
      final reason = point.metric.refusalText(strings.isArabic, strings.or, fallback) ?? fallback;
      why.putIfAbsent(reason, () => []).add(point.from);
    }
    if (points.isEmpty) return [notKnown(context)];

    return why.isEmpty
        ? [say(context, 'brief.allKnown')]
        : [
            for (final MapEntry(key: reason, value: days) in why.entries)
              sayMany(context, 'brief.gap', days.length, {
                'days': [
                  [for (final one in days.take(_mostDays)) isolated(day(one))]
                      .join(strings.isArabic ? '، ' : ', '),
                  if (days.length > _mostDays)
                    say(context, 'brief.more', {'n': countOf(context, days.length - _mostDays)}),
                ].join(' '),
                'why': reason,
              }),
          ];
  }
}

/// What a brief could not say anything of, with why. It is no sign that nothing happened.
class NotKnownNote extends StatelessWidget {
  const NotKnownNote(this.notKnown, {super.key, this.isPlain = false});

  /// It stands in a piece that is about nothing else, and draws no ground of its own.
  final bool isPlain;

  /// `{silent, silent_without_a_name, failed, failed_without_a_name, lines_failed}`, and in a meeting
  /// `{lines_with_gaps, sources}` as well.
  final Json notKnown;

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    String? named(String key) => switch (sentencesOf(Strings.of(context), listOf(notKnown[key]))) {
      [] => null,
      final names => say(context, 'brief.$key', {'names': formats.list(names)}),
    };
    String? more(String key) => switch (howMany(notKnown['${key}_without_a_name'])) {
      0 => null,
      final count => sayMany(context, 'brief.${key}More', count),
    };
    final missing = [
      if (sentencesOf(Strings.of(context), listOf(notKnown['lines_with_gaps'])) case final names
          when names.isNotEmpty)
        say(context, 'brief.gapsIn', {'names': formats.list(names)}),
      for (final one in rowsOf(notKnown['sources']))
        say(context, 'brief.sourceNotRead', {
          'name': sentence(context, one['name']),
          'state': sentence(context, one['state_said']),
        }),
    ];
    final lines = [
      ?named('silent'),
      ?more('silent'),
      ?named('failed'),
      ?more('failed'),
      if (notKnown['lines_failed'] == true) say(context, 'brief.linesFailed'),
    ];

    if (lines.isEmpty && missing.isEmpty) return const SizedBox.shrink();
    final (title, all) = (
      say(context, 'brief.notKnown'),
      [...missing, ...lines, if (lines.isNotEmpty) say(context, 'brief.notMeans')],
    );

    return isPlain
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Text(title, style: Theme.of(context).textTheme.titleSmall),
              for (final one in all) ProseText(one),
            ],
          )
        : NoteBox(title: title, lines: all);
  }
}
