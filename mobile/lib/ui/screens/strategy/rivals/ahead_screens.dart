/// What changed at competitors, what may follow, and what somebody chose to do about it: the three lists,
/// one change or outlook in full with what it may come to for us, and one answer from the choice to what
/// came of it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/strategy/rivals_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/forecast.dart';
import '../../../widgets/metrics.dart' show MetricKind, MetricText;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/asking.dart';
import '../parts/figures.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'rival_words.dart';
import 'rivals_ahead.dart';
import 'rivals_changed.dart';
import 'rivals_drawn.dart';

const _views = ['changes', 'ahead', 'answers'];
const _dimensions = [
  'product',
  'price',
  'marketing',
  'customers',
  'market',
  'technology',
  'claims',
];

class RivalChangesScreen extends StatefulWidget {
  const RivalChangesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<RivalChangesScreen> createState() => _RivalChangesScreenState();
}

class _RivalChangesScreenState extends State<RivalChangesScreen> {
  late final _link = LinkStart(widget.at);
  late String _view = _views.contains(widget.at['view']) ? widget.at['view']! : _views.first;
  late final String _opened = _view;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivalsChanges',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _view == _opened ? _link.of(subject) : const <String, String>{};

      return [
        CenterTabs(
          tabs: [for (final view in _views) (view, rivalSays(context, 'changes.views.$view'))],
          value: _view,
          onChanged: (view) => setState(() => _view = view),
        ),
        KeyedSubtree(
          key: ValueKey(_view),
          child: switch (_view) {
            'ahead' => OutlookList(reader, start: start),
            'answers' => _AnswerList(reader, start: start),
            _ => ChangeList(reader, start: start),
          },
        ),
      ];
    },
  );
}

/// What changed, the newest first: what is seen now, since when, how much it weighs and why.
class ChangeList extends StatefulWidget {
  const ChangeList(this.reader, {super.key, this.rival, this.start = const {}});

  final RivalReader reader;

  /// Of one competitor only.
  final int? rival;
  final Map<String, String> start;

  @override
  State<ChangeList> createState() => _ChangeListState();
}

class _ChangeListState extends State<ChangeList> {
  /// The newest of them while nothing narrows the list: what is drawn over it.
  final _whole = ValueNotifier<List<Json>>(const []);
  final _list = GlobalKey();

  RivalReader get reader => widget.reader;

  @override
  void dispose() {
    _whole.dispose();
    super.dispose();
  }

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await reader.repository.changes(filters, page, rival: widget.rival);
    if (mounted && page == 1 && filters.isEmpty) _whole.value = rowsOf(answer['data']);

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'changes.$key', args);

    // On the page of one competitor what changed last leads already.
    return ValueListenableBuilder(
      valueListenable: _whole,
      builder: (context, whole, list) => Sides.led([
        if (widget.rival == null && whole.any((one) => shareOf(one['percent']) != null))
          ChangesInTime(whole, reader: reader),
        // The list keeps its place in the tree, and what was asked of it, whether anything stands over it or not.
        KeyedSubtree(key: _list, child: list!),
      ]),
      child: CenterList(
        // Beside its lead, or under the line of the record it opened from, the list has no second name.
        title: '',
        start: widget.start,
        notes: (_) => [t('note')],
        firstStep: widget.rival == null ? (context) => _toRivals(context, reader) : null,
        ask: _ask,
        filters: [
          FormAsk.choice(
            'weight',
            t('weight'),
            choicesOf(strings, 'weights', ['material', 'notable', 'minor']),
          ),
          FormAsk.choice('dimension', t('side'), choicesOf(strings, 'dimensions', _dimensions)),
          FormAsk.day('from', t('from')),
          FormAsk.day('to', t('to')),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
        row: (one) {
          final said = sentenceOf(strings, one['said']) ?? '';
          final nature = mapOf(one['nature'])['value'];
          final isHeavy = mapOf(one['weight'])['value'] == 'material';

          return Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.four),
            child: FoldRow(
              name: sentenceRow(strings, said),
              about: seenOf(context, one, inRow: true),
              lead: PointLight(hueOfChange(context, one)),
              state: isHeavy
                  ? NewsMark(codedOf(strings, one['weight']) ?? '', news: News.watch)
                  : null,
              within: (context) => PartsBelow(spacing: Space.two, [
                ?PriceMoved.of(context, one),
                if (nature != 'observed_change') codedChip(context, one['nature'], signalOfNature),
                if (!isHeavy) ProseText(codedOf(strings, one['weight']) ?? ''),
                ProseText(sentencesOf(strings, one['because']).join(' ')),
                LinksBeside([
                  if (reader.tap(context, '/strategy/changes?change=${one['id']}') case final open?)
                    LinkLine(t('effect'), open),
                  LinkLine(
                    strings('strategy.parts.evidence.open'),
                    () => showEvidence(
                      context,
                      what: said,
                      load: () => reader.repository.evidence(
                        idOf(mapOf(one['party'])['id']),
                        'change',
                        one['id'],
                      ),
                    ),
                  ),
                ]),
              ]),
            ),
          );
        },
      ),
    );
  }
}

/// Before anything changed at them, the way to whom the company follows: all of it begins there.
Widget? _toRivals(BuildContext context, RivalReader reader) => switch (reader.tap(
  context,
  '/strategy/competitors',
)) {
  final open? => Act(rivalSays(context, 'pages.competitors'), kind: ActKind.main, onPressed: open),
  null => null,
};

/// What may follow. Four kinds with four words, and a fifth for what is not known enough yet: each stands under
/// its own word with what it means, and they are never told in one voice. On a page of its own what is expected
/// first leads, and the first that is only watched waits for somebody.
class OutlookList extends StatelessWidget {
  const OutlookList(this.reader, {super.key, this.rival, this.start = const {}});

  final RivalReader reader;
  final int? rival;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'ahead.$key', args);

    return PartsBelow(spacing: 8, [
      CenterList(
        // Beside its lead the list has no second name.
        title: rival == null ? '' : t('title'),
        start: start,
        firstStep: rival == null ? (context) => _toRivals(context, reader) : null,
        ask: (filters, page) => reader.repository.outlooks(filters, page, rival: rival),
        opening: Opening(
          'state',
          all: 'all',
          said: rivalSays(context, 'words.outlook_states.current'),
        ),
        filters: [
          FormAsk.choice('kind', t('kind'), choicesOf(strings, 'natures', kindsAhead)),
          FormAsk.choice('state', t('state'), [
            ...choicesOf(strings, 'outlook_states', ['settled', 'replaced']),
            ('all', strings('app.all'), null),
          ]),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
        // Asked for no state, the server leaves those out that came or were replaced.
        notes: (_) => [t('note'), rivalSays(context, 'phone.settledApart')],
        row: (one) => _row(context, one, const {}),
        leads: (context, rows, about) {
          final first = rival == null && reader.mayPrepare
              ? rows.where(_isWatched).firstOrNull
              : null;
          Widget lead(Cuts? grip) => AheadLead(rows, reader: reader, grip: grip);
          final rest = [
            for (final one in rows)
              if (one != first) one,
          ];

          final list = PartsBelow(spacing: Space.two, [
            about.line(above: first == null ? 0 : 1),
            for (final (kind, some) in byKind(rest))
              _kind(context, kind, some, isTold: rival == null && kind == AheadLead.toldOf(rows)),
          ]);
          if (rival != null) return list;
          Widget watch(Cuts? grip) => WatchFirst(
            first!,
            act: _Watch(first, reader: reader, isLed: true),
            // The lead says it of the kind it counts, and the panel of the others of that kind says it of them.
            isTold:
                AheadLead.toldOf(rows) == 'to_watch' ||
                rest.any((one) => kindAhead(one) == 'to_watch'),
            grip: grip,
          );

          return Sides.led([
            if (first == null)
              lead(null)
            else if (Gripping.isFor(context))
              Gripping(above: lead, below: watch)
            else
              PartsBelow(spacing: Space.two, [lead(null), watch(null)]),
            list,
          ]);
        },
      ),
    ]);
  }

  static bool _isWatched(Json one) =>
      kindAhead(one) == 'to_watch' && mapOf(one['state'])['value'] == 'current';

  /// One kind with what it means, unless the lead has said it. What limits every one of them stands there as well, and in no row.
  Widget _kind(BuildContext context, Object? kind, List<Json> some, {required bool isTold}) {
    final strings = Strings.of(context);
    final limits = {for (final one in some) sentencesOf(strings, one['limits']).join(' ')};
    final shared = kind == 'to_watch' && some.length > 1 && limits.length == 1
        ? limits
        : <String>{};

    final means = [if (!isTold) rivalSays(context, 'ahead.means.$kind'), ...shared].join(' ');

    return RowPanel(
      title: codedOf(strings, some.first['kind']) ?? '',
      about: means.isEmpty ? null : means,
      children: [for (final one in some) _row(context, one, shared)],
    );
  }

  Widget _row(BuildContext context, Json one, Set<String> shared) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'ahead.$key', args);
    final instead = sentencesOf(strings, one['instead']);
    final isToWatch = kindAhead(one) == 'to_watch';
    final limits = sentencesOf(strings, one['limits']).join(' ');
    final name = sentenceRow(strings, sentenceOf(strings, one['said']) ?? '');
    final about = [
      if (expectedDays(strings, one) case final days?) t('expected', {'days': days}),
      ?_became(context, one),
      if (isToWatch && limits.isNotEmpty && !shared.contains(limits)) limits,
      // What was worked out before something changed says so before anybody opens it.
      if (sentenceOf(strings, one['out_of_date']) case final before?) ...[
        before,
        if (dayOf(context, one['worked_on']) case final day?)
          '${rivalSays(context, 'effect.workedOn')}: $day',
      ],
    ].join('\n');
    final lead = PointLight(hueOfOutlook(context, kindAhead(one)));
    if (_isWatched(one) && instead.isEmpty && !reader.mayPrepare) {
      return EntryRow(name: name, about: about.isEmpty ? null : about, lead: lead);
    }

    return FoldRow(
      name: name,
      about: about.isEmpty ? null : about,
      lead: lead,
      within: (context) => PartsBelow(spacing: Space.two, [
        if (instead.isNotEmpty) ProseText(t('instead', {'why': instead.join(' ')})),
        if (!isToWatch)
          if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
        if (_isWatched(one))
          _Watch(one, reader: reader)
        else if (reader.tap(context, '/strategy/changes?outlook=${one['id']}') case final open?)
          LinkLine(rivalSays(context, 'changes.effect'), open),
      ]),
    );
  }
}

/// What became of one that stands no more, and on which day. Null while it stands.
String? _became(BuildContext context, Json one) {
  final state = mapOrNull(one['state']);
  if (state == null || state['value'] == 'current') return null;

  return [
    '${codedOf(Strings.of(context), state) ?? ''}.',
    ?dayOf(context, one['settled_on']),
  ].join(' ');
}

/// What is not known enough yet becomes a task for somebody, and no prediction.
class _Watch extends StatelessWidget {
  const _Watch(this.outlook, {required this.reader, this.isLed = false});

  final Json outlook;
  final RivalReader reader;

  /// It is the one act of the page.
  final bool isLed;

  @override
  Widget build(BuildContext context) {
    if (!reader.mayPrepare) return const SizedBox.shrink();
    String t(String key) => rivalSays(context, 'ahead.watch.$key');

    return ActBar(
      firm: isLed,
      first: actAsking(
        t('act'),
        title: sentenceOf(Strings.of(context), outlook['said']),
        body: t('note'),
        done: t('done'),
        asks: (_) => [
          FormAsk.day(
            'until',
            t('until'),
            hint: t('untilHint'),
            from: Formats.toBusiness(DateTime.now()),
          ),
        ],
        send: (said) async {
          await reader.repository.watch(idOf(outlook['id']), until: said['until'] as String?);

          return null;
        },
      ),
    );
  }
}

Signal _signalOfAnswer(Object? state) => switch (state) {
  'chosen' => Signal.info,
  'carried_out' => Signal.warning,
  'looked_at' => Signal.positive,
  _ => Signal.none,
};

/// What was chosen, the answer that is looked at next leading: its day, and how far it has come. The others are a line
/// each with the day they wait for, or what became of them.
class _AnswerList extends StatelessWidget {
  const _AnswerList(this.reader, {this.start = const {}});

  final RivalReader reader;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'answers.$key', args);

    return CenterList(
      title: '',
      start: start,
      firstStep: (context) => _toRivals(context, reader),
      ask: reader.repository.answers,
      filters: [
        FormAsk.choice(
          'state',
          t('state'),
          choicesOf(strings, 'response_states', [...answerSteps, 'dropped']),
        ),
      ],
      none: (_, {required isNarrowed}) =>
          isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
      notes: (answer) => [
        t('listNote'),
        if (mapOf(answer['meta'])['withheld'] == true) strings('strategy.parts.region.withheld'),
      ],
      row: (one) => _row(context, one),
      leads: (context, rows, about) {
        final due = answersDue(rows).firstOrNull;
        final rest = [
          for (final one in rows)
            if (one != due) one,
        ];

        final list = PartsBelow(spacing: Space.two, [
          about.line(above: due == null ? 0 : 1),
          if (rest.isNotEmpty)
            RowPanel(title: t('listTitle'), children: [for (final one in rest) _row(context, one)]),
        ]);

        return due == null ? list : Sides.led([AnswerDue(due, reader: reader), list]);
      },
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final state = mapOf(one['state'])['value'];
    final waits = one['review_on'] != null && const {'chosen', 'carried_out'}.contains(state);

    return EntryRow(
      name: codedOf(strings, one['chosen']) ?? '',
      about: switch (sentenceOf(strings, one['about'])) {
        final said? => sentenceRow(strings, said),
        null => null,
      },
      state: switch (codedOf(strings, one['state'])) {
        final word? => NewsMark(
          word,
          news: state == 'looked_at'
              ? News.good
              : state == 'carried_out'
              ? News.watch
              : News.calm,
        ),
        null => null,
      },
      figure: Text(
        dayInRow(
              context,
              waits
                  ? one['review_on']
                  : one['looked_at_on'] ?? one['carried_out_on'] ?? one['chosen_at'],
            ) ??
            '',
        style: context.type.bodySmall,
      ),
      goesOn: true,
      onTap: reader.tap(context, '/strategy/changes?view=answers&response=${one['id']}'),
    );
  }
}

/// One change or one outlook in full: what was seen or is expected, on what it rests, what it may come to for
/// us, and what could be done. No price of ours is moved from here.
class EffectScreen extends StatelessWidget {
  const EffectScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.of,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;

  /// `change` or `outlook`.
  final String of;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivalsChanges',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      _Effect(
        RivalReader(auth: auth, filters: filters, subject: subject),
        of: of,
        id: id,
      ),
    ],
  );
}

class _Effect extends StatefulWidget {
  const _Effect(this.reader, {required this.of, required this.id});

  final RivalReader reader;
  final String of;
  final int id;

  @override
  State<_Effect> createState() => _EffectState();
}

class _EffectState extends State<_Effect> {
  /// What somebody supposes in place of the usual cases.
  RivalCase? _supposed;

  @override
  Widget build(BuildContext context) => RecordSection(
    // Named by the case it is worked out for: an answer to another is never drawn under it.
    key: ValueKey(_supposed),
    load: () => widget.reader.repository.effect(widget.of, widget.id, suppose: _supposed),
    builder: (context, answer) {
      final strings = Strings.of(context);
      String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'effect.$key', args);
      final one = mapOf(answer['data']);
      final law = mapOrNull(one['law']);

      final now = mapOrNull(mapOf(one['position'])['now']);
      Widget lead([Cuts? grip]) =>
          _About(mapOf(one['about']), reader: widget.reader, of: widget.of, grip: grip);
      Widget apart([Cuts? grip]) => _NowBesideOurs(one, now: now!, grip: grip);

      return Sides.led([
        if (now == null || shareOf(now['percent']) == null)
          lead()
        else if (Gripping.isFor(context))
          Gripping(share: 0.4, above: lead, below: apart)
        else
          Sides([lead(), Aside(apart())]),
        _choices(context, one),
        SectionCard(
          title: t('title'),
          subtitle: t('note'),
          child: PartsBelow([
            if (mapOf(answer['meta'])['withheld'] == true) NoteBox(lines: [t('withheld')]),
            EffectFigures(one, isBeneathPrices: now != null && shareOf(now['percent']) != null),
            if (EffectFigures.hasCases(one) || _supposed != null)
              ActBar(
                firm: false,
                first: _suppose(context),
                others: [
                  if (_supposed != null)
                    PageAct.asking(
                      rivalSays(context, 'phone.usual'),
                      (_) async => setState(() => _supposed = null),
                    ),
                ],
              ),
          ]),
        ),
        if (law != null)
          LawCard(
            mapOf(law['standing']),
            title: t('law', {
              'country': countryName(strings, law['country']) ?? strings('strategy.parts.notKnown'),
            }),
            opens: (link) => widget.reader.tap(context, link),
          ),
      ]);
    },
  );

  /// Asked for in a sheet, and worked out by the server once it is put away.
  PageAct _suppose(BuildContext context) => PageAct.asking(rivalSays(context, 'phone.case'), (
    page,
  ) async {
    String t(String key) => rivalSays(page, 'effect.suppose.$key');
    const ends = {'volume': (-100, 200), 'price': (-90, 200)};
    int? typed(Object? said) => int.tryParse(figureTyped(said).replaceAll('−', '-'));
    final case_ = await showSheet<RivalCase>(
      page,
      FormSheet(
        title: rivalSays(page, 'phone.case'),
        action: t('act'),
        asks: (_) => [
          FormAsk.words('volume', t('volume'), hint: t('volumeHint'), required: true),
          FormAsk.words('price', t('price'), hint: t('priceHint')),
        ],
        wrong: (name, answers) {
          if ('${answers[name] ?? ''}'.trim().isEmpty) return null;
          final (low, high) = ends[name]!;
          final said = typed(answers[name]);

          return said != null && said >= low && said <= high
              ? null
              : rivalSays(page, 'phone.whole', {'from': isolated('$low'), 'to': isolated('$high')});
        },
        send: (answers) async =>
            (volume: typed(answers['volume'])!, price: typed(answers['price']) ?? 0),
      ),
    );
    if (case_ != null && mounted) setState(() => _supposed = case_);
  });

  /// What could be done, doing nothing first, each with what speaks against it and how one would see that it
  /// worked. Choosing one opens a task and changes nothing by itself.
  Widget _choices(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'answers.$key');

    return RowPanel(
      title: t('title'),
      about: t('note'),
      children: [
        for (final choice in rowsOf(one['responses']))
          FoldRow(
            name: sentenceOf(strings, choice['title']) ?? '',
            about: sentenceOf(strings, choice['what']),
            within: (context) => PartsBelow(spacing: Space.two, [
              for (final key in const ['downside', 'success'])
                if (sentenceOf(strings, choice[key]) case final said?) FactRow(t(key), value: said),
              if (widget.reader.mayPrepare)
                ActBar(
                  firm: false,
                  first: actAsking(
                    t('choose'),
                    title: sentenceOf(strings, choice['title']),
                    body: t('chooseNote'),
                    done: t('chosen'),
                    held: {'metric': choice['metric']},
                    asks: (_) => [
                      reasonAsked(strings, label: t('because')),
                      FormAsk.words(
                        'success',
                        t('success'),
                        hint: sentenceOf(strings, choice['success']),
                        lines: 2,
                      ),
                      FormAsk.choice('metric', t('metric'), [
                        for (final metric in const [
                          'revenue',
                          'gross_profit',
                          'margin_percent',
                          'qty_ordered',
                          'recurring_revenue',
                        ])
                          (metric, t('metrics.$metric'), null),
                      ], hint: t('metricHint')),
                      FormAsk.day(
                        'review_on',
                        t('reviewOn'),
                        hint: t('reviewOnHint'),
                        required: true,
                        from: Formats.toBusiness(DateTime.now()),
                      ),
                    ],
                    send: (said) => widget.reader.repository.choose(widget.of, widget.id, {
                      'chosen': choice['key'],
                      ...said,
                    }, suppose: _supposed),
                    then: (page, answer) => widget.reader
                        .tap(page, '/strategy/changes?view=answers&response=${mapOf(answer)['id']}')
                        ?.call(),
                  ),
                ),
            ]),
          ),
      ],
    );
  }
}

/// What was seen or is expected, on what it rests and what limits it.
class _About extends StatelessWidget {
  const _About(this.about, {required this.reader, required this.of, this.grip});

  final Cuts? grip;

  final Json about;
  final RivalReader reader;
  final String of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'effect.$key', args);
    final isChange = of == 'change';
    final nature = isChange ? about['nature'] : about['kind'];
    final kind = mapOf(nature)['value'];
    final (party, item) = (mapOf(about['party']), mapOrNull(about['item']));
    final whose = '/strategy/competitors/${party['id']}';
    Widget link(String name, String address) => switch (reader.tap(context, address)) {
      final open? => LinkLine(isolated(name), open),
      null => ProseText(isolated(name)),
    };
    final forecast = isChange ? null : mapOrNull(about['forecast']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          Semantics(
            header: true,
            child: ProseText(
              sentenceRow(
                strings,
                sentenceOf(strings, about['said']) ?? strings('strategy.parts.notKnown'),
              ),
              style: context.type.headlineSmall,
            ),
          ),
          if (isChange) ...[
            ProseText(seenOf(context, about), style: context.type.bodySmall),
            ?PriceMoved.of(context, about),
          ],
          if (sentenceOf(strings, about['out_of_date']) case final said?)
            NoteBox(tone: Urgency.warning, lines: [said]),
          if (!isChange)
            if (_became(context, about) case final said?) ProseText(said),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              codedChip(context, nature, signalOfNature),
              if (about['weight'] != null) codedChip(context, about['weight'], signalOfWeight),
            ],
          ),
          LinksBeside([
            link(inLanguage(strings, party['name'], party['name_ar']) ?? '', whose),
            if (item != null) link('${item['name']}', '$whose?tab=items&item=${item['id']}'),
          ]),
          ListNote(isChange ? t('asSeen') : rivalSays(context, 'ahead.means.$kind')),
          for (final (key, value) in [
            if (!isChange) ...[
              ('expected', expectedDays(strings, about)),
              ('workedOn', dayOf(context, about['worked_on'])),
            ],
          ])
            if (value != null) FactRow(t(key), value: value),
          SaidLines(
            isChange ? about['because'] : about['limits'],
            title: t(isChange ? 'why' : 'limitsOfIt'),
          ),
          SaidLines(about['instead'], title: t('instead')),
          if (kind != 'to_watch')
            if (mapOrNull(about['confidence']) case final sure?) ConfidenceNote(sure),
          if (!isChange && kind == 'to_watch' && mapOf(about['state'])['value'] == 'current')
            _Watch(about, reader: reader),
          if (forecast != null) _forecast(context, forecast),
        ]),
      ),
    );
  }

  Widget _forecast(BuildContext context, Json said) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'effect.$key', args);
    final currency = mapOf(about['basis'])['currency'] as String?;
    final (history, points) = (rowsOf(said['history']), rowsOf(said['points']));
    if (history.isEmpty || points.isEmpty) return const SizedBox.shrink();
    final accuracy = mapOf(said['accuracy']);
    final method = mapOf(said['method_label']);
    // What it is read at, and never more places than the server worked with.
    final places = [for (final one in points) placesOf(one['value'])]
        .reduce((one, other) => one > other ? one : other);
    String amount(Object? value) =>
        moneyOf({'amount': value, 'currency': currency, 'decimals': places.clamp(2, 4)}) ?? '';

    return PartsBelow(spacing: 6, [
      Text(t('chart'), style: Theme.of(context).textTheme.titleSmall),
      ExcludeSemantics(
        child: ForecastChart(
          forecast: Forecast(
            history: [for (final one in history) ForecastHistoryPoint.from(one)],
            projection: Projection(
              available: true,
              points: [for (final one in points) ForecastPoint.from(one)],
            ),
            grain: '${said['grain'] ?? 'month'}',
            currency: currency,
            currencyDecimals: places.clamp(2, 4),
          ),
        ),
      ),
      // Every month ahead with its figure and its range: nothing is read from the picture alone.
      for (final one in points)
        FactRow(
          formatsOf(context).bucket('${one['bucket']}', '${said['grain'] ?? 'month'}'),
          value: one['lower'] == null || one['upper'] == null
              ? amount(one['value'])
              : '${amount(one['value'])} (${strings('strategy.parts.figure.between', {'from': amount(one['lower']), 'to': amount(one['upper'])})})',
        ),
      for (final line in [
        t('method', {
          'method': inLanguage(strings, method['en'], method['ar']),
          'n': countOf(context, said['sample']),
          'ahead': countOf(context, said['horizon']),
        }),
        accuracy['mape'] == null
            ? t('noError')
            : t('error', {
                'share': distanceOf(accuracy['mape']),
                'n': countOf(context, accuracy['buckets_scored']),
              }),
        t(points.every((one) => one['lower'] == null) ? 'noRange' : 'range'),
      ])
        ProseText(line, style: small),
    ]);
  }
}

/// Their price beside ours as both stand now: what decides whether the change is ours to answer.
class _NowBesideOurs extends StatelessWidget {
  const _NowBesideOurs(this.effect, {required this.now, this.grip});

  final Json effect;
  final Json now;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offer = mapOf(effect['offer']);

    return Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(rivalSays(context, 'effect.now'), style: context.type.titleSmall),
          ),
          PairLane(
            (
              offer: offer,
              cell: {
                'pair': now,
                'match': {
                  'state': {'value': mapOf(effect['match'])['state']},
                },
              },
            ),
            isLed: true,
            widest: math.max(50, shareOf(now['percent'])!.toDouble().abs()),
            name: strings('strategy.phone.rivals.besideOffer', {
              'name': isolated(inLanguage(strings, offer['name'], offer['name_ar']) ?? ''),
            }),
          ),
          if (EffectFigures.matchedAs(context, mapOrNull(effect['match'])) case final said?)
            ProseText(said, style: context.type.bodySmall),
        ]),
      ),
    );
  }
}

/// What it may come to for us: where our price stands beside theirs, and our own figures in several cases. The
/// cases are assumptions and stand under that word. A figure somebody may not read is not there, and one that
/// nobody has says so.
class EffectFigures extends StatelessWidget {
  const EffectFigures(this.effect, {super.key, this.isBeneathPrices = false});

  /// Our offer and how far apart the two prices are stand over it already.
  final bool isBeneathPrices;

  /// As `RivalAnswer::effect` gives it, of today or as it was kept.
  final Json effect;

  static const _now = [
    ('revenue', MetricKind.money),
    ('gross_profit', MetricKind.money),
    ('margin_percent', MetricKind.percent),
    ('quantity', MetricKind.count),
    ('stock', MetricKind.count),
    ('stock_cover_days', MetricKind.count),
  ];
  static const _inACase = [
    ('revenue', MetricKind.money),
    ('revenue_change', MetricKind.money),
    ('gross_profit', MetricKind.money),
    ('margin_percent', MetricKind.percent),
    ('stock_cover_days', MetricKind.count),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'effect.$key', args);
    if (sentenceOf(strings, effect['why_none']) case final why?) return ProseText(why);

    final (offer, match) = (mapOf(effect['offer']), mapOrNull(effect['match']));
    final position = mapOf(effect['position']);
    final (now, after) = (mapOrNull(position['now']), mapOrNull(position['after']));
    final small = Theme.of(context).textTheme.bodySmall;
    final subscriptions = mapOrNull(effect['subscriptions']);
    final told = _beside(context, after);

    return PartsBelow([
      if (!isBeneathPrices || told != null)
        PartsBelow(spacing: 2, [
          if (!isBeneathPrices) ...[
            FactRow(
              t('offer'),
              value: isolated(inLanguage(strings, offer['name'], offer['name_ar']) ?? ''),
            ),
            if (matchedAs(context, match) case final said?) ProseText(said, style: small),
            FactRow(
              t('now'),
              value:
                  _beside(context, now) ??
                  sentenceOf(strings, position['why_none']) ??
                  strings('strategy.parts.notKnown'),
            ),
            if (codedOf(strings, now?['basis']) case final basis?) ProseText(basis, style: small),
          ],
          if (told != null) ...[
            FactRow(t('after'), value: told),
            ProseText(t('afterNote'), style: small),
          ],
        ]),
      for (final one in rowsOf(effect['accounts']))
        _block(
          context,
          name: one['name'] as String?,
          now: [
            for (final (key, kind) in _now)
              if (mapOf(one['now']).containsKey(key)) (key, kind, mapOf(one['now'])[key]),
          ],
          kinds: _inACase,
          cases: rowsOf(one['cases']),
        ),
      if (subscriptions != null)
        _block(
          context,
          note: subscriptions['of_all_plans'],
          now: [
            ('recurring_revenue', MetricKind.money, subscriptions['recurring_revenue']),
            ('active', MetricKind.count, subscriptions['active']),
          ],
          kinds: const [('recurring_revenue', MetricKind.money)],
          cases: rowsOf(subscriptions['cases']),
        ),
      if (sentencesOf(strings, effect['limits']).isNotEmpty)
        Folded(title: t('limits'), bare: true, children: [SaidLines(effect['limits'])]),
    ]);
  }

  /// How ours and theirs are alike, and whether somebody confirmed it.
  static String? matchedAs(BuildContext context, Json? match) => match == null
      ? null
      : '${rivalSays(context, 'words.verdicts.${match['verdict']}')}. '
            '${rivalSays(context, 'words.match_states.${match['state']}')}';

  /// Whether other cases can be tried: only where at least one figure of ours is known.
  static bool hasCases(Json effect) => [
    ...rowsOf(effect['accounts']),
    ?mapOrNull(effect['subscriptions']),
  ].any((one) => rowsOf(one['cases']).any((each) => each.values.any(_isThere)));

  static bool _isThere(Object? figure) =>
      figure is Map && (Metric.from(figure).isAvailable || Metric.from(figure).isRange);

  static String? _currencyOf(List<Json> cases, String key) =>
      cases.map((one) => Metric.from(one[key]).currency).nonNulls.firstOrNull;

  static int? _decimalsOf(List<Json> cases, String key) =>
      cases.map((one) => Metric.from(one[key]).decimals).nonNulls.firstOrNull;

  static bool _isTried(List<Json> cases, List<(String, MetricKind)> kinds) =>
      cases.any((one) => kinds.any((kind) => _isThere(one[kind.$1])));

  static String? _beside(BuildContext context, Json? pair) => pair == null
      ? null
      : rivalSays(context, 'effect.beside', {
          'ours': moneyOf(pair['ours']),
          'theirs': moneyOf(pair['theirs']),
          'way': rivalSays(context, 'compare.${wayOf(pair['percent'])}', {
            'share': distanceOf(pair['percent']),
          }),
        });

  Widget _block(
    BuildContext context, {
    String? name,
    Object? note,
    required List<(String, MetricKind, Object?)> now,
    required List<(String, MetricKind)> kinds,
    required List<Json> cases,
  }) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'effect.$key', args);
    String part(String key, Object? percent) => switch (shareOf(percent) ?? 0) {
      0 => t('case.${key}Same'),
      final moved => t('case.$key${moved < 0 ? 'Down' : 'Up'}', {'share': distanceOf(percent)}),
    };
    final notes = figureNotes(
      [
        for (final (key, _, metric) in now) (t('figures.$key'), Metric.from(metric)),
        for (final one in cases)
          for (final (key, _) in kinds)
            if (one.containsKey(key)) (t('figures.$key'), Metric.from(one[key])),
      ],
      strings,
      basis: true,
    );

    // What no case has a figure for is not said of each of them: its reason stands under them.
    final told = {
      for (final (key, _) in kinds)
        if (cases.any((one) => _isThere(one[key]))) key,
    };

    // Of figures nobody has only the reason is said, once.
    final isMeasured = now.any((one) => _isThere(one.$3));

    return PartsBelow(spacing: 8, [
      Text(name == null ? t('ofAll') : t('of', {'name': isolated(name)}), style: theme.titleSmall),
      if (daysNamed(strings, effect['days']) case final days?)
        ProseText(t('days', {'days': days}), style: theme.bodySmall),
      SaidLines(note),
      if (isMeasured)
        _InPairs([
          for (final (key, kind, metric) in now)
            (
              t('figures.$key'),
              MetricText(Metric.from(metric), kind: kind, strong: true, style: theme.titleMedium),
            ),
        ]),
      if (_isTried(cases, kinds)) ...[
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: Text(t('cases'), style: theme.titleSmall),
        ),
        ProseText(
          '${t('case.title')}: ${amidLine(t('figures.${kinds.first.$1}'))}',
          style: theme.bodySmall,
        ),
        Builder(
          builder: (context) => InHue(
            (hues) => hues.violet,
            child: Bars(
              measure: Measure(
                currency: _currencyOf(cases, kinds.first.$1),
                decimals: _decimalsOf(cases, kinds.first.$1),
              ),
              [
                for (final one in cases)
                  Bar(
                    [
                      part('volume', one['volume']),
                      if ((shareOf(one['price']) ?? 0) != 0) part('price', one['price']),
                    ].join('. '),
                    Metric.from(one[kinds.first.$1]).decimal,
                    // Only sales as they are were counted. The others are supposed.
                    isNotYet:
                        (shareOf(one['volume']) ?? 0) != 0 || (shareOf(one['price']) ?? 0) != 0,
                    moved: Wrap(
                      spacing: Space.three,
                      runSpacing: Space.one,
                      children: [
                        for (final (at, (key, kind)) in kinds.indexed)
                          if (at == 0
                              ? Metric.from(one[key]).isRange
                              : told.contains(key) && one.containsKey(key))
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              spacing: Space.one,
                              children: [
                                Flexible(child: Text(t('figures.$key'), style: theme.bodySmall)),
                                MetricText(
                                  Metric.from(one[key]),
                                  kind: kind,
                                  signed: key.endsWith('_change'),
                                  style: theme.bodySmall,
                                ),
                              ],
                            ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
      SaidLines([
        for (final note in notes)
          note.all ? note.text : '${beside(strings, note.labels.toSet())}: ${note.text}',
      ], isQuiet: true),
    ]);
  }
}

/// Figures under their names, two beside each other as long as the letters leave room for it.
class _InPairs extends StatelessWidget {
  const _InPairs(this.all);

  final List<(String, Widget)> all;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final isPair = MediaQuery.textScalerOf(context).scale(10) <= 13;
      final wide = isPair ? (room.maxWidth - Space.three) / 2 : room.maxWidth;

      return Wrap(
        spacing: Space.three,
        runSpacing: Space.three,
        children: [
          for (final (name, figure) in all)
            SizedBox(
              width: wide,
              child: MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(name, style: context.type.bodySmall),
                    figure,
                  ],
                ),
              ),
            ),
        ],
      );
    },
  );
}

/// One answer from the choice to what came of it. What was expected on the day it was chosen stays as it was.
class RivalAnswerScreen extends StatelessWidget {
  const RivalAnswerScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  static const _steps = ['chosen', 'carried_out', 'looked_at'];

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivalsChanges',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.answer(id),
          builder: (context, one) => Sides.led(_parts(context, reader, one)),
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, RivalReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'answers.$key', args);
    final state = '${mapOf(one['state'])['value']}';
    final about = reader.tap(
      context,
      one['change_id'] == null
          ? '/strategy/changes?outlook=${one['outlook_id']}'
          : '/strategy/changes?change=${one['change_id']}',
    );
    final said = sentenceOf(strings, one['about']);
    String? words(Object? value) => value is String && value.isNotEmpty ? isolated(value) : null;
    final tasks = rowsOf(one['tasks']);

    final acts = reader.mayPrepare ? _acts(context, reader, state, said) : const <Widget>[];
    Widget lead([Cuts? grip]) => Tile(
      rank: Rank.lead,
      grip: grip,
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          Semantics(
            header: true,
            child: ProseText(
              codedOf(strings, one['chosen']) ?? '',
              style: context.type.headlineSmall,
            ),
          ),
          StageBar(
            steps: [for (final step in _steps) rivalSays(context, 'words.response_states.$step')],
            at: state == 'dropped' ? 0 : _steps.indexOf(state).clamp(0, _steps.length - 1),
            isStopped: state == 'dropped',
          ),
          if (state == 'dropped')
            Wrap(children: [codedChip(context, one['state'], _signalOfAnswer)]),
          Text(t('about'), style: Theme.of(context).textTheme.bodySmall),
          // What it was about can have been replaced since. The answer stands.
          if (said == null)
            ProseText(strings('strategy.parts.notKnown'))
          else if (about != null)
            LinkLine(said, about)
          else
            ProseText(said),
          TimeLine([
            for (final (day, what, by, note, said) in [
              ('chosen_at', 'chosenOn', 'chosen_by', 'because', 'because'),
              ('carried_out_on', 'carriedOut', 'carried_out_by', 'whatWasDone', 'carried_out_note'),
              ('looked_at_on', 'lookedAt', 'looked_at_by', 'lesson', 'lesson'),
            ])
              if (dayOf(context, one[day]) case final day?)
                Happening(
                  day,
                  beside(strings, [t(what), words(one[by])]),
                  about: switch (words(one[said])) {
                    final words? => '${t(note)}: $words',
                    null => null,
                  },
                ),
            // Where a step waits, the lime piece names its day.
            if (acts.isEmpty && one['looked_at_on'] == null)
              if (dayOf(context, one['review_on']) case final day?)
                Happening(day, t('reviewOn'), isNotYet: true, saysSo: true),
          ]),
          for (final (key, value) in [
            // The day it was to be looked at on stays beside the day it was.
            if (one['looked_at_on'] != null) ('reviewOn', dayOf(context, one['review_on'])),
            ('success', words(one['success'])),
            ('metric', one['metric'] == null ? t('noMetric') : t('metrics.${one['metric']}')),
            // Why one was dropped has no day of its own.
            if (one['looked_at_on'] == null) ('lesson', words(one['lesson'])),
          ])
            if (value != null) FactRow(t(key), value: value),
        ]),
      ),
    );
    // What the answer waits for next, and its day, under the thumb.
    Widget next([Cuts? grip]) => Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(
            grip,
            child: Text(strings('strategy.phone.rivals.next'), style: context.type.titleSmall),
          ),
          ProseText(
            t('looksOn', {'day': dayOf(context, one['review_on'])}),
            style: context.type.headlineSmall,
          ),
          ...acts,
        ]),
      ),
    );

    return [
      if (acts.isEmpty)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: next)
      else
        Sides([lead(), Aside(next())]),
      if (mapOrNull(one['outcome']) case final outcome?) _outcome(context, outcome),
      if (tasks.isNotEmpty)
        RowsCard(
          title: t('tasks'),
          rows: [
            for (final task in tasks)
              RowTile(
                title: isolated('${task['title']}'),
                lines: [
                  if (dayOf(context, task['target_on']) case final day?) t('dueOn', {'day': day}),
                ],
              ),
          ],
        ),
      if (one['effect_is_withheld'] == true) NoteBox(lines: [t('effectWithheld')]),
      if (mapOrNull(one['effect']) case final effect?)
        Card(
          child: Folded(title: t('then'), children: [EffectFigures(effect)]),
        ),
    ];
  }

  List<Widget> _acts(BuildContext context, RivalReader reader, String state, String? about) {
    String t(String key) => rivalSays(context, 'answers.$key');
    PageAct move(
      String to,
      String label,
      String note,
      List<FormAsk> asks, {
      bool danger = false,
      Json held = const {},
    }) => actAsking(
      t(label),
      about: about,
      body: t(note),
      danger: danger,
      held: held,
      asks: (_) => asks,
      send: (said) async {
        await reader.repository.move(id, to, said);

        return null;
      },
    );
    FormAsk lesson(String label, [String? hint]) => FormAsk.words(
      'lesson',
      t(label),
      hint: hint == null ? null : t(hint),
      required: true,
      lines: 3,
    );

    return switch (state) {
      'chosen' => [
        ActBar(
          first: move(
            'carried_out',
            'carry',
            'carryNote',
            [
              FormAsk.day(
                'on',
                t('carriedOn'),
                required: true,
                to: Formats.toBusiness(DateTime.now()),
              ),
              FormAsk.words('note', t('whatWasDone'), lines: 3),
            ],
            held: {'on': isoDay(DateTime.now())},
          ),
          others: [
            move('dropped', 'drop', 'dropNote', [lesson('whyDropped')], danger: true),
          ],
        ),
      ],
      'carried_out' => [
        ActBar(first: move('looked_at', 'look', 'lookNote', [lesson('lesson', 'lessonHint')])),
      ],
      _ => const [],
    };
  }

  Widget _outcome(BuildContext context, Json outcome) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'answers.$key', args);
    final why = sentenceOf(strings, outcome['why_none']);
    final spans = mapOf(outcome['spans']);
    final kind = switch (outcome['metric']) {
      'margin_percent' => MetricKind.percent,
      'qty_ordered' => MetricKind.count,
      _ => MetricKind.money,
    };
    final accounts = rowsOf(outcome['accounts']);

    return RowsCard(
      title: t('outcome'),
      note: why == null
          ? t('outcomeOf', {
              'metric': t('metrics.${outcome['metric']}'),
              'before': daysNamed(strings, spans['before']),
              'after': daysNamed(strings, spans['after']),
            })
          : null,
      empty: why,
      rows: [
        if (why == null)
          for (final one in accounts)
            RowTile(
              title: one['name'] == null ? t('allTogether') : isolated('${one['name']}'),
              children: [
                for (final (key, label, kind) in [
                  ('before', 'before', kind),
                  ('after', 'after', kind),
                  ('percent', 'moved', MetricKind.percent),
                ])
                  FactRow(
                    t(label),
                    child: MetricText(Metric.from(one[key]), kind: kind, signed: key == 'percent'),
                  ),
                SaidLines([
                  for (final note in figureNotes(
                    [
                      for (final key in const ['before', 'after', 'percent'])
                        (t(key == 'percent' ? 'moved' : key), Metric.from(one[key])),
                    ],
                    strings,
                    basis: true,
                  ))
                    note.said(Strings.of(context)),
                ], isQuiet: true),
              ],
            ),
      ],
      foot: [
        if (sentencesOf(strings, outcome['said']).isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: SaidLines(outcome['said']),
          ),
      ],
    );
  }
}
