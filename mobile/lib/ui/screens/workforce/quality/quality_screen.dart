/// The quality of an office: how many results wait for a review, a face for each, with the reader's own on lime and one
/// press from being reviewed. Then whom the others wait for, what the reviews said and found, and how the checks went.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show InFoot;
import '../ops/ops_parts.dart' show tapFrom;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import '../workforce_page.dart';
import 'quality_words.dart';
import 'review_parts.dart';
import 'waiting_results.dart';

class QualityScreen extends StatelessWidget {
  const QualityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 8,
        panel: true,
        load: QualityRepository(office.desk).quality,
        builder: (context, now) => _quality(context, office, now),
      ),
      FurtherPages(
        const ['workforce.quality.reviews', 'workforce.quality.rules'],
        office: office,
        auth: auth,
        filters: filters,
        foot: qualitySay(Strings.of(context), 'overview.noPromise'),
      ),
    ],
  );

  Widget _quality(BuildContext context, OfficeSubject office, Json now) {
    final tap = tapFrom(context, office, auth: auth, filters: filters);
    final reader = 'u${auth.user?.id}';
    final named = rowsOf(now['needs_a_look']);
    final own = [...named.where((one) => waitsFor(one, reader))];
    final others = [...named.where((one) => !waitsFor(one, reader))];
    final isBare =
        mapOf(now['waiting'])['all'] == 0 &&
        mapOf(now['given'])['all'] == 0 &&
        rowsOf(now['checks']).isEmpty;
    if (isBare) return _NothingYet(tap: tap);

    Widget lead(Cuts? grip) => _Waiting(now, named: named, reader: reader, grip: grip, tap: tap);
    Widget said(Cuts? grip) => _WhatReviewsSaid(now, grip: grip, tap: tap);
    Widget beside(Cuts? grip) => own.isEmpty
        ? said(grip)
        : _Yours(own, all: mapOf(now['waiting'])['mine'] as int?, grip: grip, tap: tap);
    final rest = [
      if (others.isNotEmpty)
        _WithOthers(
          others,
          left: (mapOf(now['waiting'])['all'] as int? ?? 0) - named.length,
          auth: auth,
          filters: filters,
          tap: tap,
        ),
      if (own.isNotEmpty) said(null),
      _Checks(now),
    ];

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([
        lead(null),
        Aside(beside(null)),
        for (final one in rest) one is _Checks ? Aside(one) : one,
      ]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: beside)
        else ...[
          lead(null),
          beside(null),
        ],
        ...rest,
      ],
    );
  }
}

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    qualitySay(Strings.of(context), 'overview.$key', args);

/// Nothing was ever finished here: what would fill the page, and who will review it then.
class _NothingYet extends StatelessWidget {
  const _NothingYet({required this.tap});

  final Tap tap;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Blank(
        title: _t(context, 'noneGiven'),
        body: '${_t(context, 'noChecks')} ${_t(context, 'nothingWaits')}.',
        act: switch (tap('/workforce/quality/rules')) {
          final open? => Act(
            qualitySay(Strings.of(context), 'rules.who'),
            kind: ActKind.bone,
            onPressed: open,
          ),
          _ => null,
        },
      ),
    ),
  );
}

/// How many wait, since when, and each of them in its place.
class _Waiting extends StatelessWidget {
  const _Waiting(
    this.now, {
    required this.named,
    required this.reader,
    required this.tap,
    this.grip,
  });

  final Json now;
  final List<Json> named;
  final String reader;
  final Tap tap;
  final Cuts? grip;

  static const _kinds = [
    ('thirdLook', 'third_look', 'third_look'),
    ('sample', 'sample', 'sample'),
    ('due', 'due', 'due'),
  ];

  @override
  Widget build(BuildContext context) {
    final waiting = mapOf(now['waiting']);
    final all = waiting['all'] as int? ?? 0;

    return Tile(
      rank: Rank.lead,
      title: _t(context, 'waiting'),
      grip: grip,
      child: Builder(
        builder: (context) {
          if (all == 0) {
            return Text(_t(context, 'nothingWaits'), style: FigureSize.lead.words(context));
          }
          final some = [
            for (final kind in _kinds)
              if (waiting[kind.$2] case final int many when many > 0) (kind, many),
          ];

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Digits(Decimal.tryParse('$all'), style: FigureSize.hero.style(context)),
                  if (waiting['oldest_at'] case final at?)
                    Text(
                      _t(context, 'oldest', {'when': momentInRow(context, at)}),
                      style: context.type.bodySmall,
                    ),
                ],
              ),
              WaitingResults(named, all: all, reader: reader, tap: tap),
              // Why they wait. A reason all of them have needs no number of its own.
              InFoot(
                grip,
                child: Wrap(
                  spacing: Space.four,
                  children: [
                    for (final ((word, _, kind), many) in some)
                      if (tap('/workforce/quality/reviews?state=waiting&kind=$kind')
                          case final open?)
                        WordLink.on(
                          many == all
                              ? _t(context, word)
                              : '${_t(context, word)} ${isolated(countOf(context, many))}',
                          onPressed: open,
                        ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// What waits for the reader: the longest waiting by its name, with the way to review it, then the next ones.
class _Yours extends StatelessWidget {
  const _Yours(this.own, {required this.all, required this.tap, this.grip});

  final List<Json> own;
  final int? all;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final first = own.first;
        final more = (all ?? own.length) - own.take(3).length;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: _NameAndCount(_t(context, 'mine'), all ?? own.length)),
            Row(
              spacing: Space.three,
              children: [
                if (Somebody.from(first['made_by']) case final who?)
                  WhoFace(who, size: 44, isMarked: false),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      NameText(titleOfReview(strings, first), style: context.type.titleLarge),
                      Text(
                        together(strings, [
                          '${qualitySay(strings, 'review.madeBy')} '
                              '${bareName(strings, first['made_by'])}',
                          amidLine(reasonOfReview(strings, first)),
                          amidLine(
                            qualitySay(strings, 'review.askedAt', {
                              'when': momentInRow(context, first['asked_at']),
                            }),
                          ),
                        ]),
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (tap(first['to'] as String?) case final open?)
              Act(_t(context, 'take'), kind: ActKind.main, isWide: true, onPressed: open),
            for (final one in own.skip(1).take(2))
              EntryRow(
                name: titleOfReview(strings, one),
                about: together(strings, [
                  '${qualitySay(strings, 'review.madeBy')} ${bareName(strings, one['made_by'])}',
                  amidLine(reasonOfReview(strings, one)),
                ]),
                figureText: dayInRow(context, one['asked_at']),
                goesOn: true,
                onTap: tap(one['to'] as String?),
              ),
            if (more > 0)
              if (tap('/workforce/quality/reviews?state=waiting&reviewer=me') case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(
                    strings.plural('workforce.quality.overview.more', more),
                    onPressed: open,
                  ),
                ),
          ],
        );
      },
    ),
  );
}

/// A few words and how many, at the head of a piece that grips.
class _NameAndCount extends StatelessWidget {
  const _NameAndCount(this.name, this.count);

  final String name;
  final int count;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.two,
    children: [
      Flexible(child: Headline(name)),
      Digits(Decimal.tryParse('$count'), style: FigureSize.head.style(context)),
    ],
  );
}

/// What waits for somebody else, the longest first.
class _WithOthers extends StatelessWidget {
  const _WithOthers(
    this.others, {
    required this.left,
    required this.auth,
    required this.filters,
    required this.tap,
  });

  final List<Json> others;

  /// Those the server only counts.
  final int left;
  final AuthController auth;
  final FiltersController filters;
  final Tap tap;

  static const _few = 4;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final more = left + others.length - others.take(_few).length;

    return RowPanel(
      title: _t(context, 'next'),
      about: [
        _t(context, 'oldestFirst'),
        // A row says its reason only where it is not the usual one.
        ?usualReason(strings, others.take(_few).toList()),
      ].join(' '),
      foot: more <= 0
          ? null
          : switch (tap('/workforce/quality/reviews?state=waiting')) {
              final open? => WordLink.on(
                strings.plural('workforce.quality.overview.more', more),
                onPressed: open,
              ),
              _ => null,
            },
      children: [for (final one in others.take(_few)) ReviewRow(one, auth: auth, filters: filters)],
    );
  }
}

/// How the results that were reviewed were judged, as one band, and under it what was found in them.
class _WhatReviewsSaid extends StatelessWidget {
  const _WhatReviewsSaid(this.now, {required this.tap, this.grip});

  final Json now;
  final Tap tap;
  final Cuts? grip;

  static final _verdicts = <(String, String, HueStep Function(Spectrum))>[
    ('accepted', 'accepted', (hues) => hues.teal),
    ('returned', 'returned', (hues) => hues.amber),
    ('refused', 'refused', (hues) => hues.coral),
    ('cannotSay', 'cannot_say', (hues) => hues.mute),
  ];

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final given = mapOf(now['given']);
        final issues = rowsOf(now['issues']);
        final some = [
          for (final one in _verdicts)
            if (given[one.$2] case final int many when many > 0) (one, many),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                _t(context, 'given'),
                about: _t(context, 'inDays', {'n': countOf(context, now['days'])}),
              ),
            ),
            if (some.isEmpty)
              Text(_t(context, 'noneGiven'), style: context.type.bodyMedium)
            else ...[
              ExcludeSemantics(
                child: SizedBox(
                  height: 44,
                  child: Row(
                    spacing: Space.one,
                    children: [
                      for (final ((_, _, hue), many) in some)
                        Expanded(
                          // One among many is still seen.
                          flex: many * 12 + (given['all'] as int? ?? many),
                          child: DecoratedBox(
                            decoration: BoxDecoration(
                              color: hue(context.hues).hue,
                              borderRadius: BorderRadius.circular(Corner.small),
                            ),
                            child: const SizedBox.expand(),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
              Wrap(
                spacing: Space.six,
                runSpacing: Space.two,
                children: [
                  for (final ((word, verdict, hue), many) in some)
                    _Verdict(
                      _t(context, word),
                      many,
                      hue: hue,
                      onTap: tap('/workforce/quality/reviews?verdict=$verdict'),
                    ),
                ],
              ),
              Text(
                _t(context, 'byWhom', {
                  'people': countOf(context, given['by_people']),
                  'ai': countOf(context, given['by_ai']),
                }),
                style: context.type.bodySmall,
              ),
              Text(
                _t(context, issues.isEmpty ? 'noIssues' : 'issues'),
                style: context.type.titleSmall,
              ),
              for (final one in issues)
                EntryRow(
                  name: saidIn(strings, one) ?? '',
                  figureText: countOf(context, one['count']),
                ),
            ],
          ],
        );
      },
    ),
  );
}

class _Verdict extends StatelessWidget {
  const _Verdict(this.word, this.many, {required this.hue, this.onTap});

  final String word;
  final int many;
  final HueStep Function(Spectrum) hue;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Semantics(
      button: onTap != null,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.two,
              children: [
                HueMark(hue),
                Text(word, style: context.type.bodyMedium),
              ],
            ),
            Digits(Decimal.tryParse('$many'), style: FigureSize.high.style(context)),
          ],
        ),
      ),
    ),
  );
}

/// How every result was checked by itself: that all of it held, on teal, or what did not, and the rest behind one press.
class _Checks extends StatelessWidget {
  const _Checks(this.now);

  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final checks = rowsOf(now['checks']);
    bool failed(Json one) => (one['failed'] as num? ?? 0) > 0;
    final broken = [...checks.where(failed)]
      ..sort((a, b) => (b['failed'] as num).compareTo(a['failed'] as num));
    final held = [...checks.where((one) => !failed(one))];
    final isWhole = checks.isNotEmpty && broken.isEmpty;

    return Tile(
      block: isWhole ? (hues) => hues.teal : null,
      title: _t(context, 'checks'),
      about: checks.isEmpty
          ? null
          : strings.plural('workforce.quality.overview.results', now['results'] as int? ?? 0, {
              'days': countOf(context, now['days']),
            }),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (checks.isEmpty) Text(_t(context, 'noChecks'), style: context.type.bodyMedium),
            if (isWhole) Text(_t(context, 'noneFailed'), style: FigureSize.high.words(context)),
            if (checks.isNotEmpty)
              CountDots(
                [
                  (_t(context, 'failed'), broken.length, (hues) => hues.coral),
                  (_t(context, 'held'), held.length, (hues) => hues.teal),
                ],
                says: together(strings, [
                  if (broken.isNotEmpty)
                    '${_t(context, 'failed')} ${countOf(context, broken.length)}',
                  '${_t(context, 'held')} ${countOf(context, held.length)}',
                ]),
              ),
            for (final one in broken)
              EntryRow(
                name: namedIn(strings, one),
                about: howIn(strings, one),
                figureText: countOf(context, one['failed']),
                under: '${_t(context, 'made')} ${isolated(countOf(context, one['made']))}',
                beneath: InHue(
                  (hues) => hues.coral,
                  child: Bullet(
                    value: (one['failed'] as num).toDouble(),
                    of: (one['made'] as num? ?? 0).toDouble(),
                  ),
                ),
              ),
            if (held.isNotEmpty)
              FoldRow(
                name: _t(context, 'held'),
                figureText: countOf(context, held.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in held)
                      EntryRow(
                        name: namedIn(strings, one),
                        about: howIn(strings, one),
                        figureText: countOf(context, one['made']),
                        under: _t(context, 'made'),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}
