/// What research and one of its searches draw: what the last ones found by their day, the words that would leave, and
/// each search whose words did.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart' show PartsBelow;
import 'look_words.dart';

/// What has begun and may still find something.
const isOpenRun = {'waiting', 'running', 'paused'};

String askedByWhom(LookWords words, Object? who) => mapOrNull(who) == null
    ? words('research.askedByItself')
    : words('research.askedBy', {'name': words.name(who)});

/// What a search was paid with, or null where nothing was paid.
String? costOf(LookWords words, Json search) => search['cost'] == null
    ? null
    : words('run.paid', {
        'sum': words.paid({'${search['currency']}': search['cost']}),
      });

/// How far a search is, where that is not to its end.
String? stepsOf(LookWords words, Json run) => run['steps_over'] == run['steps']
    ? null
    : words('research.steps', {
        'over': words.count(run['steps_over']),
        'all': words.count(run['steps']),
      });

/// The last searches from the left, each with what it found over its day. The one under the finger is named, and leads on.
class LatelyFound extends StatefulWidget {
  const LatelyFound(this.runs, {super.key, required this.to, this.grip});

  /// The newest first, as they come.
  final List<Json> runs;
  final VoidCallback? Function(Json run) to;
  final Cuts? grip;

  @override
  State<LatelyFound> createState() => _LatelyFoundState();
}

class _LatelyFoundState extends State<LatelyFound> {
  static const _most = 8;

  /// By its number and not by its place, which moves when another one begins.
  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final runs = widget.runs.take(_most).toList().reversed.toList();

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: runs.isEmpty ? null : words('research.lately'),
      child: Builder(
        builder: (context) {
          if (runs.isEmpty) {
            return PartsBelow(spacing: Space.three, [
              Text(words('research.noRuns'), style: context.type.headlineSmall),
              Text(words('research.runsSubtitle'), style: context.type.bodySmall),
              if (widget.grip case final grip?) AboveGrip(grip),
            ]);
          }
          final held = runs.indexWhere((run) => idOf(run['id']) == _chosen);
          final at = held < 0 ? runs.length - 1 : held;
          final open = widget.to(runs[at]);

          return PartsBelow(spacing: Space.two, [
            RunPiles(
              [
                for (final run in runs)
                  ((shareOf(run['finds']) ?? 0).toInt(), !isOpenRun.contains(codeOf(run['state']))),
              ],
              counts: [for (final run in runs) words.count(run['finds'])],
              ends: (
                words.day(runs.first['asked_on']) ?? '',
                words.day(runs.last['asked_on']) ?? '',
              ),
              says: [
                words('research.lately'),
                for (final run in runs) '${_named(words, run)}: ${_found(words, run)}',
              ].join('. '),
              chosen: at,
              onChoose: (to) => setState(() => _chosen = idOf(runs[to]['id'])),
            ),
            EntryRow(
              name: _named(words, runs[at]),
              about: words.line([
                _found(words, runs[at]),
                askedByWhom(words, runs[at]['asked_by']),
              ]),
              goesOn: open != null,
              onTap: open,
            ),
            if (widget.grip case final grip?) AboveGrip(grip),
          ]);
        },
      ),
    );
  }

  static String _named(LookWords words, Json run) => words('research.one', {
    'kind': words.said(run['kind']) ?? '',
    'day': words.day(run['asked_on']),
  });

  static String _found(LookWords words, Json run) => words.counted('finds.count', run['finds']);
}

/// The searches one under another: what for and when, and what each found. An end that is not the usual one is said.
class RunRows extends StatelessWidget {
  const RunRows(this.runs, {super.key, required this.to});

  final List<Json> runs;
  final VoidCallback? Function(Json run) to;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);

    return RowPanel(
      children: [
        for (final run in runs)
          if (to(run) case final open)
            EntryRow(
              name: words.said(run['kind']) ?? '',
              state: stateNews(context, 'run', run['state'], usual: 'finished'),
              about: [
                words.line([words.dayInRow(run['asked_on']), askedByWhom(words, run['asked_by'])]),
                ?stepsOf(words, run),
                ?words.said(run['reason']),
                if (run['is_exploratory'] == true) words('exploratory'),
              ].join('\n'),
              figure: Text(
                words.counted('finds.count', run['finds']),
                style: context.type.titleSmall,
              ),
              goesOn: open != null,
              onTap: open,
            ),
      ],
    );
  }
}

/// The words that left, each with what came back. Where each word is from and what it was paid with opens under it.
class SentWords extends StatelessWidget {
  const SentWords(this.searches, {super.key});

  final List<Json> searches;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);

    // Those that went out together stand under the hour they went, so that no row says it again.
    final hours = <String, List<Json>>{};
    for (final search in searches) {
      hours
          .putIfAbsent(words.moment(search['asked_at']) ?? words('searches.notYet'), () => [])
          .add(search);
    }

    return PartsBelow(spacing: Space.two, [
      for (final MapEntry(key: hour, value: some) in hours.entries)
        RowPanel(title: hour, children: [for (final search in some) _row(context, words, search)]),
    ]);
  }

  Widget _row(BuildContext context, LookWords words, Json search) {
    // Only a search that was answered has found some or none.
    final isAnswered = codeOf(search['state']) == 'answered';
    final (state, why) = (words.said(search['state']), words.said(search['reason']));

    return FoldRow(
      name: isolated('${search['words']}'),
      about: [words.where(search), if (!isAnswered && why != state) ?why].join('\n'),
      state: isAnswered || state == null ? null : NewsMark(state, news: News.watch),
      figure: isAnswered
          ? Text(
              words.counted('run.hits', listOf(search['hits']).length),
              style: context.type.titleSmall,
            )
          : null,
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: PartsBelow(spacing: Space.one, [
          for (final line in [
            words.origin(search['origin']),
            words.line([
              state,
              if (why != state) why,
              if (isAnswered) words.counted('run.hits', listOf(search['hits']).length),
            ]),
            costOf(words, search) ?? words('searches.free'),
          ])
            ProseText(line, style: context.type.bodySmall),
        ]),
      ),
    );
  }
}

/// The words of the profile that a search may use, by the part they stand in.
class WordsItMayUse extends StatelessWidget {
  const WordsItMayUse(this.all, {super.key});

  final List<Json> all;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final parts = <Object?, List<Json>>{};
    for (final one in all) {
      parts.putIfAbsent(one['section'], () => []).add(one);
    }

    return FoldRow(
      name: words('research.mayUse'),
      figureText: words.count(all.length),
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: PartsBelow(spacing: Space.three, [
          for (final MapEntry(key: part, value: some) in parts.entries)
            PartsBelow(spacing: Space.one, [
              Text(words('sections.$part'), style: context.type.bodySmall),
              Text(words.names([for (final one in some) words.said(one)])),
            ]),
        ]),
      ),
    );
  }
}

/// The words that would leave, each with where it is from, what was held back, and the beginning beside what it may take.
class PlannedWords extends StatelessWidget {
  const PlannedWords(this.plan, {super.key, required this.begin, required this.again});

  final Json plan;
  final PageAct begin;

  /// Asks for something else in its place.
  final PageAct again;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final mayBegin = plan['may_begin'] == true;
    final problems = [for (final one in rowsOf(plan['problems'])) ?words.said(one)];
    final (searches, stopped) = (rowsOf(plan['searches']), rowsOf(plan['stopped']));
    List<Widget> addresses(String name, Object? all) => [
      if (listOf(all) case final some when some.isNotEmpty)
        Tile(
          title: words('plan.$name'),
          child: PartsBelow(spacing: Space.two, [for (final one in some) AddressLine('$one')]),
        ),
    ];

    // Where each word is from is said once for all searches it stands in.
    final origins = <Object?, Map<Object?, Json>>{};
    for (final one in searches) {
      for (final part in rowsOf(one['origin'])) {
        origins.putIfAbsent(codeOf(part['from']), () => {})[part['text']] = part;
      }
    }

    Widget says(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Text(words(mayBegin ? 'plan.title' : 'plan.titleNot'), style: context.type.headlineSmall),
          if (mayBegin) Text(words('plan.subtitle'), style: context.type.bodySmall),
          SaidLines(problems, title: words('plan.problems'), isInTheWay: true),
          if (searches.isNotEmpty) ...[
            Text(words('plan.searches'), style: context.type.labelMedium),
            PartsBelow(spacing: 0, [
              for (final one in searches)
                EntryRow(name: isolated('${one['words']}'), about: words.where(one)),
            ]),
          ],
          if (plan['is_exploratory'] == true) ProseText(words('exploratory')),
          SaidLines(plan['would_help'], title: words('plan.wouldHelp')),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );
    Widget begins(Cuts? grip) => Tile(
      rank: mayBegin ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: Text(words('research.newOne'), style: context.type.titleSmall)),
          if (mayBegin)
            ProseText(
              words('plan.limits', {
                'all': words.formats.list([
                  for (final MapEntry(key: unit, value: most) in mapOf(plan['limits']).entries)
                    words('run.each', {
                      'what': amidLine(words('units.$unit')),
                      'n': words.count(most),
                    }),
                ]),
              }),
            ),
          ActBar(first: mayBegin ? begin : again, others: [if (mayBegin) again]),
        ]),
      ),
    );

    return PartsBelow(spacing: Space.two, [
      leading(context, says, begins),
      if (stopped.isNotEmpty)
        RowPanel(
          title: words('plan.stopped'),
          children: [
            for (final one in stopped)
              EntryRow(name: isolated('${one['text']}'), about: words.said(one['why'])),
          ],
        ),
      if (origins.isNotEmpty)
        RowPanel(
          children: [
            for (final parts in origins.values)
              EntryRow(
                name: words.names([for (final part in parts.values) part['text']]),
                about: words.said(parts.values.first['from']),
              ),
          ],
        ),
      ...addresses('addresses', plan['addresses']),
      ...addresses('beyond', plan['beyond']),
    ]);
  }
}

/// One research from its words to its finds: a bead for each search that was sent, each page that was read, and each find by how
/// well it fits.
class WayOfRun extends StatelessWidget {
  const WayOfRun(this.one, {super.key, this.below = const [], this.grip});

  final Json one;

  /// What stands at its foot: why it waits, and until when.
  final List<Widget> below;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final steps = rowsOf(one['steps_in_order']);
    final searches = steps.where((step) => step['search'] != null);
    final pages = steps.where((step) => step['search'] == null);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words('research.one', {
        'kind': words.said(one['kind']) ?? '',
        'day': words.day(one['asked_on']),
      }),
      child: Builder(
        builder: (context) {
          final hues = context.hues;
          int count(Json found) => (shareOf(found['count']) ?? 0).toInt();
          final found = rowsOf(one['found']);

          return PartsBelow(spacing: Space.four, [
            ?stateNews(context, 'run', one['state']),
            for (final (name, some, hue) in [
              ('sent', searches, hues.sky),
              ('readPages', pages, hues.aqua),
            ])
              if (some.isNotEmpty)
                _part(
                  context,
                  words,
                  name,
                  some.where((step) => codeOf(step['state']) == 'done').length,
                  [
                    for (final step in some)
                      switch (codeOf(step['state'])) {
                        'done' => (hue, Bead.done),
                        'not_done' => (hues.coral, Bead.amiss),
                        _ => (null, Bead.ahead),
                      },
                  ],
                  of: some.length,
                ),
            _part(context, words, 'finds', found.fold(0, (sum, one) => sum + count(one)), [
              for (final each in found)
                for (var at = 0; at < count(each).clamp(0, 12); at++)
                  switch (codeOf(each['strength'])) {
                    'strong' => (hues.teal, Bead.done),
                    'set_aside' => (null, Bead.amiss),
                    _ => (hues.amber, Bead.done),
                  },
            ]),
            ...below,
            if (grip != null) AboveGrip(grip),
          ]);
        },
      ),
    );
  }

  /// How many of how many, only where not all of them came to their end.
  Widget _part(
    BuildContext context,
    LookWords words,
    String name,
    int n,
    List<(HueStep?, Bead)> beads, {
    int? of,
  }) => PartsBelow(spacing: Space.two, [
    // One find is said by the word for one.
    if (name == 'finds' && of == null)
      Text(words.counted('finds.count', n), style: context.type.headlineSmall)
    else
      Text.rich(
        TextSpan(
          children: [
            TextSpan(
              text: of == null || of == n
                  ? words.count(n)
                  : words('run.of', {'n': words.count(n), 'most': words.count(of)}),
              style: context.type.headlineSmall,
            ),
            TextSpan(text: '  ${words('run.$name')}', style: context.type.bodyMedium),
          ],
        ),
      ),
    if (beads.isNotEmpty) Beads(beads),
  ]);
}

/// Every step: the searches by their words, then the pages, those that came to the same under one heading.
class StepsOfRun extends StatelessWidget {
  const StepsOfRun(this.steps, {super.key});

  final List<Json> steps;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final read = <String, List<Json>>{};
    for (final step in steps.where((step) => step['search'] == null)) {
      final says = <String?>{
        words.said(step['came_to']) ?? words.said(step['kind']),
        if (codeOf(step['state']) != 'done') words.said(step['state']),
        words.said(step['reason']),
      };
      read.putIfAbsent(words.line(says), () => []).add(step);
    }
    final searches = steps.where((step) => step['search'] != null);
    if (steps.isEmpty) {
      return RowPanel(
        title: words('run.stepsTitle'),
        about: nothingHere(words.strings, isNarrowed: false),
        children: const [],
      );
    }

    return PartsBelow(spacing: Space.two, [
      if (searches.isNotEmpty)
        RowPanel(
          title: words('plan.searches'),
          children: [
            for (final step in searches)
              if (mapOf(step['search']) case final search)
                FoldRow(
                  name: isolated('${search['words']}'),
                  state: stateNews(context, 'step', step['state'], usual: 'done'),
                  about: [words.where(search), ?words.said(step['reason'])].join('\n'),
                  figure: codeOf(search['state']) == 'answered'
                      ? Text(
                          words.counted('run.hits', listOf(search['hits']).length),
                          style: context.type.titleSmall,
                        )
                      : null,
                  within: (context) => Padding(
                    padding: const EdgeInsets.only(bottom: Space.three),
                    child: PartsBelow(spacing: Space.one, [
                      for (final line in [
                        words.origin(search['origin']),
                        words.line([words.said(step['kind']), words.said(step['came_to'])]),
                        ?costOf(words, search),
                      ])
                        ProseText(line, style: context.type.bodySmall),
                    ]),
                  ),
                ),
          ],
        ),
      if (read.isNotEmpty)
        Tile(
          child: Builder(
            builder: (context) => PartsBelow(spacing: Space.four, [
              for (final MapEntry(key: says, value: some) in read.entries)
                PartsBelow(spacing: Space.two, [
                  Text(
                    words('run.each', {'what': says, 'n': words.count(some.length)}),
                    style: context.type.titleSmall,
                  ),
                  for (final step in some)
                    if (step['address'] case final Object address)
                      AddressLine('$address')
                    else
                      Text(words.said(step['kind']) ?? ''),
                ]),
            ]),
          ),
        ),
    ]);
  }
}
