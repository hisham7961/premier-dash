/// Every review of an office: with whom they lie and what was said in them, the reader's own on lime, then the reviews by
/// where they stand, narrowed as a link says.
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
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart' show CenterList;
import '../academy/led_list.dart' show LedPair;
import '../ops/ops_parts.dart' show tapFrom;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import '../workforce_page.dart';
import 'quality_words.dart';
import 'review_parts.dart';
import 'with_whom.dart';

class ReviewsScreen extends StatefulWidget {
  const ReviewsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, `kind`, `verdict`, `reviewer`, `made_by` and `order`, as a link named them.
  final Map<String, String> start;

  @override
  State<ReviewsScreen> createState() => _ReviewsScreenState();
}

class _ReviewsScreenState extends State<ReviewsScreen> with ToldOfOne {
  /// What it can be narrowed to comes with the first answer, and whose work it is with the rows.
  Json _choices = const {};
  Json? _first;

  /// Who reviews here, by the name of the server: they can be chosen as soon as one of their rows has come.
  final _reviewers = <String, String>{};

  @override
  void letGo() {
    _choices = const {};
    _first = null;
    _reviewers.clear();
  }

  /// Whose work or which work alone, as a link named it, until somebody asks for all.
  late Map<String, String> _only = {
    for (final name in const ['made_by', 'order']) name: ?widget.start[name],
  };

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality.reviews',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      nowOf(office.desk);
      final (start, only) = (office.stillFor(widget.start), office.stillFor(_only));
      final strings = Strings.of(context);
      final quality = QualityRepository(office.desk);
      String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'list.$key', args);
      final reviewer = start['reviewer'];
      // What a link named is a choice before the server has said its words.
      List<(String, String, String?)> words(String of, String name) => [
        for (final one in rowsOf(_choices[of]))
          ('${one['code']}', saidIn(strings, one) ?? '', null),
        if (start[name] case final named? when !_choices.containsKey(of)) (named, '…', null),
      ];

      return [
        if (only.isNotEmpty)
          _Only(only, first: _first, onAll: () => setState(() => _only = const {})),
        CenterList(
          key: ValueKey('$only'),
          title: '',
          start: start,
          isNarrowed: only.isNotEmpty,
          filters: [
            FormAsk.choice('state', t('by.state'), words('states', 'state')),
            FormAsk.choice('kind', t('by.kind'), words('kinds', 'kind')),
            FormAsk.choice('verdict', t('by.verdict'), words('verdicts', 'verdict')),
            FormAsk.choice('reviewer', t('by.reviewer'), [
              ('me', t('me'), null),
              for (final MapEntry(key: id, value: name) in _reviewers.entries)
                if (id != _reader) (id, name, null),
              if (reviewer != null &&
                  reviewer != 'me' &&
                  (reviewer == _reader || !_reviewers.containsKey(reviewer)))
                (reviewer, t('onePerson'), null),
            ]),
          ],
          ask: (narrowed, page) async {
            final answer = await quality.reviews({...narrowed, ...only}, page);
            if (isStillOf(office.desk)) {
              setState(() {
                final rows = rowsOf(answer['data']);
                _choices = mapOf(mapOf(answer['meta'])['choices']);
                _first = rows.firstOrNull ?? _first;
                for (final one in rows) {
                  if (mapOf(one['reviewer'])['id'] case final String id) {
                    _reviewers[id] = bareName(strings, one['reviewer']);
                  }
                }
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'nothingFits' : 'none'),
          row: (row) => ReviewRow(row, auth: widget.auth, filters: widget.filters),
          leads: (context, rows, about) => _all(
            context,
            rows,
            total: about.meta['total'] as int? ?? rows.length,
            isWhole: about.filters.isEmpty && only.isEmpty,
            line: about.line,
            narrow: about.narrow,
            tap: tapFrom(context, office, auth: widget.auth, filters: widget.filters),
          ),
        ),
        FurtherPages(
          const ['workforce.quality', 'workforce.quality.rules'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ];
    },
  );

  String get _reader => 'u${widget.auth.user?.id}';

  Widget _all(
    BuildContext context,
    List<Json> rows, {
    required int total,
    required bool isWhole,
    required Widget Function({int above, bool isCounted}) line,
    required void Function(Map<String, String>) narrow,
    required Tap tap,
  }) {
    final own = [...rows.where((one) => waitsFor(one, _reader))];
    Widget lead(Cuts? grip) => _WithWhomTile(
      rows,
      total: total,
      reader: _reader,
      grip: grip,
      onWho: (id) => narrow({'reviewer': id == _reader ? 'me' : id}),
    );
    Widget yours(Cuts? grip) => _Yours(
      own,
      grip: grip,
      tap: tap,
      onAll: () => narrow({'state': 'waiting', 'reviewer': 'me'}),
    );
    final known = {for (final one in rowsOf(_choices['states'])) one['code']};
    final groups = [
      for (final state in [...known, null])
        if ([
              ...rows.where(
                (one) => switch (mapOf(one['state'])['code']) {
                  final code => state == null ? !known.contains(code) : code == state,
                },
              ),
            ]
            case final some when some.isNotEmpty)
          _InState(some, auth: widget.auth, filters: widget.filters),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isWhole) own.isEmpty ? lead(null) : LedPair(isBeside: true, above: lead, below: yours),
        line(isCounted: !isWhole),
        ...groups,
      ],
    );
  }
}

/// Whose work or which work alone a link asked for, and the way to all of them.
class _Only extends StatelessWidget {
  const _Only(this.only, {required this.first, required this.onAll});

  final Map<String, String> only;

  /// Of the rows that came: the name and the title are read from it.
  final Json? first;
  final VoidCallback onAll;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'list.$key', args);
    final maker = Somebody.from(first?['made_by'])?.name(strings);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.one,
        children: [
          if (only.containsKey('made_by'))
            Text(
              t('onlyOf', {'name': isolated(maker ?? t('oneEmployee'))}),
              style: context.type.titleSmall,
            ),
          if (only.containsKey('order'))
            Text(
              t('onlyWork', {
                'title': isolated('${mapOf(first?['order'])['title'] ?? t('oneWork')}'),
              }),
              style: context.type.titleSmall,
            ),
          WordLink(t('all'), onPressed: onAll),
        ],
      ),
    );
  }
}

/// How many reviews there are and with whom they lie.
class _WithWhomTile extends StatelessWidget {
  const _WithWhomTile(
    this.rows, {
    required this.total,
    required this.reader,
    required this.onWho,
    this.grip,
  });

  final List<Json> rows;
  final int total;
  final String reader;
  final void Function(String id) onWho;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: qualitySay(Strings.of(context), 'pages.reviews'),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: Space.three,
            children: [
              Digits(Decimal.tryParse('$total'), style: FigureSize.hero.style(context)),
              // The beads are of the rows that are here; more of them come with the rows.
              if (rows.length < total)
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.three),
                  child: Text(
                    Strings.of(context)('list.shownOf', {
                      'shown': isolated('${rows.length}'),
                      'total': isolated('$total'),
                    }),
                    style: context.type.bodySmall,
                  ),
                ),
            ],
          ),
          WithWhom(rows, reader: reader, onWho: onWho, grip: grip),
        ],
      ),
    ),
  );
}

/// The one that has waited longest for the reader, and the way to the others. Beside the lead of a wide window there is
/// room for the next two as well.
class _Yours extends StatelessWidget {
  const _Yours(this.own, {required this.tap, required this.onAll, this.grip});

  final List<Json> own;
  final Tap tap;
  final VoidCallback onAll;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
        final shown = [
          ...([
            ...own,
          ]..sort((a, b) => '${a['asked_at']}'.compareTo('${b['asked_at']}'))).take(isWide ? 3 : 1),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(qualitySay(strings, 'review.yours'))),
            for (final one in shown)
              EntryRow(
                name: titleOfReview(strings, one),
                about: together(strings, [
                  '${qualitySay(strings, 'review.madeBy')} ${bareName(strings, one['made_by'])}',
                  amidLine(
                    qualitySay(strings, 'review.askedAt', {
                      'when': momentInRow(context, one['asked_at']),
                    }),
                  ),
                ]),
                goesOn: true,
                onTap: tap(one['to'] as String?),
              ),
            if (own.length > shown.length)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink(
                  strings.plural('workforce.quality.overview.more', own.length - shown.length),
                  onPressed: onAll,
                ),
              ),
          ],
        );
      },
    ),
  );
}

/// The reviews of one state, with the reason most of them have said once.
class _InState extends StatelessWidget {
  const _InState(this.reviews, {required this.auth, required this.filters});

  final List<Json> reviews;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: saidIn(strings, reviews.first['state']) ?? strings('strategy.parts.notKnown'),
      about: usualReason(strings, reviews),
      children: [for (final one in reviews) ReviewRow(one, auth: auth, filters: filters)],
    );
  }
}
