/// The start of the center: the control tower of the company in view, or those of several beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/office_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide EntryRow;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/facts.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart' show TowerTile;
import '../parts/words.dart' show PartsBelow;
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'office_parts.dart';
import 'tower_standing.dart';

const _spans = [7, 30, 90];

/// How many cards of a question are in view until somebody asks for the others. What presses comes first.
const _firstFew = 3;

class TowerScreen extends StatefulWidget {
  const TowerScreen({super.key, required this.auth, required this.filters, this.over});

  final AuthController auth;
  final FiltersController filters;

  /// Over how many days a link opens it.
  final int? over;

  @override
  State<TowerScreen> createState() => _TowerScreenState();
}

class _TowerScreenState extends State<TowerScreen> {
  late int _days = _spans.contains(widget.over) ? widget.over! : 30;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.tower',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      if (subject.isOfAGroup) ...[
        AsyncSection<Json>(
          key: ValueKey('towers $_days'),
          rows: 8,
          load: () => OfficeRepository(subject.desk).towers(_days, 1),
          builder: (context, first) => _Towers(
            first,
            span: _spanOf(context),
            page: (page) => OfficeRepository(subject.desk).towers(_days, page),
            auth: widget.auth,
            filters: widget.filters,
          ),
        ),
      ] else
        _Tower(
          days: _days,
          span: _spanOf(context),
          desk: OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject),
        ),
    ],
  );

  Widget _spanOf(BuildContext context) => Segments<int>(
    choices: [for (final days in _spans) (days, say(context, 'tower.lastDays.$days'))],
    chosen: _days,
    isWide: true,
    onChoose: (days) => setState(() => _days = days),
  );
}

/// The tower of one company: what waits, and the four questions the center answers, with what presses
/// first in each. What nothing is known of is named under its question and never drawn as calm.
class _Tower extends StatefulWidget {
  const _Tower({required this.days, required this.span, required this.desk});

  final int days;

  /// The choice of the days. It stands over the questions it is about and not over what waits, which waits whatever is
  /// chosen.
  final Widget span;
  final OfficeDesk desk;

  @override
  State<_Tower> createState() => _TowerState();
}

class _TowerState extends State<_Tower> {
  /// It is kept for some minutes. Asked for once more by hand, it is worked out from what is there now.
  bool _anew = false;

  Future<Json> _load() {
    final again = _anew;
    _anew = false;

    return widget.desk.repository.tower(widget.days, again: again);
  }

  /// The pile whose matters are read. What presses most until another one is chosen.
  String? _chosen;

  final _matters = GlobalKey();

  void _choose(String state) {
    setState(() => _chosen = state);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final rows = _matters.currentContext;
      if (rows == null || Sides.window <= MediaQuery.sizeOf(rows).width) return;
      Scrollable.ensureVisible(
        rows,
        alignment: 0.5,
        duration: MediaQuery.disableAnimationsOf(rows) ? Duration.zero : Time.slow,
        alignmentPolicy: ScrollPositionAlignmentPolicy.keepVisibleAtEnd,
      );
    });
  }

  @override
  Widget build(BuildContext context) =>
      AsyncSection<Json>(beside: widget.days, load: _load, rows: 6, panel: true, builder: _drawn);

  Widget _drawn(BuildContext context, Json tower) {
    final desk = widget.desk;
    final failed = howMany(tower['parts_failed']);
    final lines = rowsOf(tower['lines']);
    final asks = <Json, String>{};
    for (final question in rowsOf(tower['questions'])) {
      for (final card in rowsOf(question['cards'])) {
        asks[card] = sentence(context, question['name']) ?? '';
      }
    }
    final piles = byStanding(asks.keys);
    final chosen = piles.containsKey(_chosen) ? _chosen : piles.keys.firstOrNull;
    final waiting = mapOf(tower['waiting']);
    final first = rowsOf(waiting['first']);
    final much =
        '${countOf(context, howMany(waiting['count']))}${waiting['has_more'] == true ? '+' : ''}';
    Widget lead([Cuts? grip]) => _lead(context, tower, piles, asks.length, chosen, grip);
    Widget foremost([Cuts? grip]) => Foremost(first.first, desk: desk, grip: grip, much: much);

    return Sides([
      if (first.isEmpty)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: foremost)
      else ...[
        lead(),
        foremost(),
      ],
      if (failed > 0) StateLine([Caution(title: sayMany(context, 'tower.failed', failed))]),
      if (chosen != null)
        Aside(KeyedSubtree(key: _matters, child: _pile(context, piles, asks, chosen))),
      if (first.isEmpty) WaitingCard(waiting, desk: desk),
      if (first.length > 1)
        RowsCard(
          title: Strings.of(context)('strategy.phone.tower.after'),
          foot: [_alsoWaits(context, waiting, first.length)],
          rows: [for (final one in first.skip(1)) WaitingRow(one, desk: desk)],
        ),
      Aside(
        Tile(
          title: say(context, 'tower.linesTitle'),
          about: switch (dayOf(context, tower['lines_are_of'])) {
            final day? => say(context, 'tower.linesOf', {'day': isolated(day)}),
            null => null,
          },
          child: InHue(
            (hues) => hues.violet,
            child: lines.isEmpty ? ProseText(say(context, 'tower.noLines')) : LinesOverTime(lines),
          ),
        ),
      ),
      ActBar(
        firm: false,
        first: PageAct.taking(say(context, 'tower.again'), (page) async {
          _anew = true;
          await SectionedPage.refresh(page);

          return null;
        }),
      ),
    ]);
  }

  /// How much presses, the piles it is one of, and the days all of it is told of.
  Widget _lead(
    BuildContext context,
    Json tower,
    Map<String, List<Json>> piles,
    int all,
    String? chosen,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.phone.tower.$key', args);
    final days = mapOf(tower['days']);
    final presses = ['act', 'watch'].where(piles.containsKey).firstOrNull;
    final notch = grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      title: t('presses'),
      grip: grip,
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (piles.isEmpty)
              ProseText(say(context, 'tower.nothing'), style: context.type.headlineSmall)
            else ...[
              if (presses == null)
                ProseText(
                  // What nobody could look at has said nothing, and is not calm.
                  t(piles.containsKey('unknown') ? 'calmAsKnown' : 'calm'),
                  style: context.type.headlineSmall,
                )
              else
                Wrap(
                  crossAxisAlignment: WrapCrossAlignment.end,
                  spacing: Space.two,
                  children: [
                    Text(
                      countOf(context, piles[presses]!.length),
                      style: FigureSize.lead
                          .style(context)
                          .copyWith(color: hueOfStanding(presses, context.hues).ink),
                    ),
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: Text(
                        t(presses == 'act' ? 'toAct' : 'toWatch', {'n': countOf(context, all)}),
                        style: context.type.titleMedium,
                      ),
                    ),
                  ],
                ),
              const SizedBox(height: Space.two),
              StandingPiles(piles, chosen: chosen!, onChoose: _choose),
            ],
            const SizedBox(height: Space.three),
            widget.span,
            Container(
              constraints: BoxConstraints(minHeight: notch == null ? 0 : notch.height + Space.two),
              alignment: AlignmentDirectional.centerStart,
              padding: EdgeInsetsDirectional.only(
                top: Space.three,
                bottom: notch == null ? 0 : Space.three,
                end: notch?.width ?? 0,
              ),
              child: ProseText(
                say(context, 'tower.madeAt', {
                  // The year that runs is not said three times in one line.
                  'at': momentInRow(context, tower['made_at']) ?? notKnown(context),
                  'days':
                      formatsOf(context)
                          .rangeInList(days['from'] as String?, days['to'] as String?) ??
                      notKnown(context),
                }),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The matters of one pile under the questions they answer, each question once, and the way on to the next pile.
  Widget _pile(
    BuildContext context,
    Map<String, List<Json>> piles,
    Map<Json, String> asks,
    String state,
  ) {
    final own = piles[state]!;
    final next = piles.keys.skipWhile((one) => one != state).skip(1).firstOrNull;

    return RowsCard(
      title: state == 'unknown' ? say(context, 'tower.unknown') : standingSaid(context, state),
      foot: [
        if (next != null)
          WordLink.on(
            Strings.of(context)('strategy.phone.tower.next', {
              'state': standingSaid(context, next),
              'n': countOf(context, piles[next]!.length),
            }),
            onPressed: () => _choose(next),
          ),
      ],
      rows: [
        for (final (place, card) in own.indexed) ...[
          if (asks[card] case final asked? when place == 0 || asks[own[place - 1]] != asked)
            Padding(
              padding: EdgeInsetsDirectional.fromSTEB(
                Space.four,
                place == 0 ? Space.one : Space.three,
                Space.four,
                0,
              ),
              child: Semantics(
                header: true,
                child: Text(
                  asked,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
              ),
            ),
          TowerTile(
            // Of what is not known a count of nought was never counted.
            state == 'unknown' && howMany(card['count']) == 0 ? {...card, 'count': null} : card,
            isUnderItsState: true,
            onTap: widget.desk.tap(context, card['link'] as String?),
          ),
        ],
      ],
    );
  }

  Widget _alsoWaits(BuildContext context, Json waiting, int shown) {
    final couldNot = howMany(waiting['parts_that_could_not_say']);

    return SaidLines([
      sayMany(
        context,
        waiting['has_more'] == true ? 'waiting.allAndMore' : 'waiting.all',
        waiting['count'],
        {'shown': countOf(context, shown)},
      ),
      if (couldNot > 0) sayMany(context, 'waiting.couldNot', couldNot),
    ], isQuiet: true);
  }
}

/// The towers of several companies beside one another, by country, one question at a time. Every answer
/// stands under its company and leads into it. Nothing is added up over them, and what one of them could
/// not say is not told of the others.
class _Towers extends StatefulWidget {
  const _Towers(
    this.first, {
    required this.span,
    required this.page,
    required this.auth,
    required this.filters,
  });

  /// `data {questions, companies, left_out}` and `meta`.
  final Json first;
  final Widget span;
  final Future<Json> Function(int page) page;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Towers> createState() => _TowersState();
}

class _TowersState extends State<_Towers> with Acts {
  late List<Json> _companies = _in(widget.first);
  int _page = 1;
  String? _question;
  bool _all = false;

  static List<Json> _in(Json answer) => rowsOf(mapOf(answer['data'])['companies']);

  @override
  void didUpdateWidget(_Towers old) {
    super.didUpdateWidget(old);
    if (identical(old.first, widget.first)) return;
    _companies = _in(widget.first);
    _page = 1;
  }

  Future<void> _more() => act(() async {
    final first = widget.first;
    final next = await widget.page(_page + 1);
    // The towers were read again meanwhile: these follow on some that are no longer here.
    if (!mounted || !identical(first, widget.first)) return;
    setState(() {
      _page += 1;
      _companies = [..._companies, ..._in(next)];
    });
  });

  static const _order = ['act', 'watch', 'unknown', 'plain', 'good'];
  static const _signals = {
    'good': Signal.positive,
    'watch': Signal.warning,
    'act': Signal.danger,
    'unknown': Signal.none,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(widget.first['data']);
    final questions = rowsOf(data['questions']);
    final asked = _question ?? '${questions.firstOrNull?['key']}';
    final leftOut = rowsOf(data['left_out']);
    final pages = howMany(mapOf(widget.first['meta'])['last_page']);

    // What presses at any of them comes first, and the same lines stand on every card.
    final lines = <String, ({String title, int rank})>{};
    for (final one in _companies) {
      for (final card in _cardsOf(one, asked)) {
        final rank = _order.indexOf('${card['state']}') % _order.length;
        final before = lines['${card['key']}'];
        lines['${card['key']}'] = (
          title: before?.title ?? sentence(context, card['title']) ?? '',
          rank: before == null || rank < before.rank ? rank : before.rank,
        );
      }
    }
    final keys = lines.keys.toList();
    final sorted = [...keys]
      ..sort((a, b) {
        final by = lines[a]!.rank.compareTo(lines[b]!.rank);

        return by != 0 ? by : keys.indexOf(a).compareTo(keys.indexOf(b));
      });
    final shown = _all ? sorted : sorted.take(_firstFew).toList();

    return Sides([
      _lanes(context),
      if (_companies.isNotEmpty)
        Aside(
          PartsBelow([
            CenterTabs(
              tabs: [
                for (final one in questions)
                  ('${one['key']}', sentence(context, one['name']) ?? ''),
              ],
              value: asked,
              onChanged: (question) => setState(() {
                _question = question;
                _all = false;
              }),
            ),
            CompareCards(
              items: [
                for (final one in _companies)
                  Compared(
                    title: nameOf(strings, one['company']) ?? '',
                    subtitle: _standing(context, one),
                    onTap: centerTap(
                      context,
                      '/strategy?entity=${mapOf(one['company'])['id']}',
                      auth: widget.auth,
                      filters: widget.filters,
                    ),
                    lines: [
                      // One that could not be asked has said nothing, which is not that nothing was reported.
                      if (one['state'] != 'failed')
                        for (final key in shown)
                          ComparedLine(
                            lines[key]!.title,
                            value: _answer(
                              context,
                              _cardsOf(one, asked).where((card) => card['key'] == key).firstOrNull,
                            ),
                          ),
                    ],
                  ),
              ],
            ),
            if (sorted.length > _firstFew)
              FootButton(
                _all
                    ? strings('legal.compliance.showFewer')
                    : strings('legal.compliance.showAll', {'n': countOf(context, sorted.length)}),
                () => setState(() => _all = !_all),
                isOpen: _all,
              ),
            if (sorted.isEmpty && _companies.any((one) => one['state'] != 'failed'))
              ProseText(say(context, 'tower.nothing')),
          ]),
        ),
      if (_page < pages)
        OutlinedButton(onPressed: busy ? null : _more, child: Text(strings('app.more'))),
      RefusalNote(refusals),
      if (leftOut.isNotEmpty)
        ProseText(
          say(context, 'group.leftOut', {
            'names': formatsOf(context)
                .list([for (final one in leftOut) named(nameOf(strings, one['company']))]),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
    ]);
  }

  /// Every company on a lane of its own, all it has to tell on it. One that could not be asked has no lane.
  Widget _lanes(BuildContext context) => Tile(
    rank: Rank.lead,
    title: say(context, 'group.title'),
    about: say(context, 'group.note'),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final one in _companies)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(
                  nameOf(Strings.of(context), one['company']) ?? '',
                  style: context.type.titleSmall,
                ),
                if (one['state'] != 'failed') ...[
                  StandingLane(rowsOf(one['cards'])),
                  Wrap(
                    spacing: Space.three,
                    children: [
                      for (final MapEntry(key: state, value: own) in byStanding(
                        rowsOf(one['cards']),
                      ).entries)
                        Text(
                          '${standingSaid(context, state)} ${countOf(context, own.length)}',
                          style: context.type.bodySmall?.copyWith(
                            color: hueOfStanding(state, context.hues).ink,
                          ),
                        ),
                    ],
                  ),
                ],
              ],
            ),
          widget.span,
        ],
      ),
    ),
  );

  static List<Json> _cardsOf(Json company, String question) => [
    for (final card in rowsOf(company['cards']))
      if (card['question'] == question) card,
  ];

  static String _standing(BuildContext context, Json one) {
    final failed = howMany(one['failed']);

    return [
      ?countryName(Strings.of(context), mapOf(one['company'])['country']),
      if (one['state'] == 'failed')
        say(context, 'group.failed')
      else
        say(context, 'group.madeAt', {'at': at(context, one['made_at'])}),
      if (failed > 0) sayMany(context, 'group.partsFailed', failed),
    ].join('\n');
  }

  Widget _answer(BuildContext context, Json? card) {
    if (card == null) {
      return ProseText(say(context, 'group.noCard'), style: Theme.of(context).textTheme.bodySmall);
    }
    final count = howMany(card['count']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        Wrap(
          spacing: Space.two,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            // Of what is not known a count of nought was never counted.
            if (card['figure'] != null ||
                count > 0 ||
                card['count'] != null && card['state'] != 'unknown')
              FactValue({'figure': card['figure'], 'count': card['count']}),
            if (_signals[card['state']] case final signal?)
              StateChip(Strings.of(context)('strategy.parts.tower.${card['state']}'), signal),
          ],
        ),
        if (centerTap(context, card['link'] as String?, auth: widget.auth, filters: widget.filters)
            case final open?)
          LinkLine(sentence(context, card['said']) ?? sentence(context, card['title']) ?? '', open)
        else
          SaidLines(card['said'], isQuiet: true),
      ],
    );
  }
}
