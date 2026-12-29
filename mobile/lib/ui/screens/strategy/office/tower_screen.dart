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
import '../../../kit/kit.dart' show Signs, Space;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/facts.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/standing_dots.dart';
import '../parts/standing_of.dart' show TowerTile;
import '../parts/words.dart' show PartsBelow;
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'office_parts.dart';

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
        ProseText(say(context, 'tower.subtitle'), style: Theme.of(context).textTheme.bodySmall),
        _spanOf(context),
        AsyncSection<Json>(
          key: ValueKey('towers $_days'),
          rows: 8,
          load: () => OfficeRepository(subject.desk).towers(_days, 1),
          builder: (context, first) => _Towers(
            first,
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

  Widget _spanOf(BuildContext context) => CenterTabs(
    tabs: [for (final days in _spans) ('$days', say(context, 'tower.lastDays.$days'))],
    value: '$_days',
    onChanged: (days) => setState(() => _days = int.parse(days)),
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

  @override
  Widget build(BuildContext context) =>
      AsyncSection<Json>(beside: widget.days, load: _load, rows: 6, panel: true, builder: _drawn);

  Widget _drawn(BuildContext context, Json tower) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final failed = howMany(tower['parts_failed']);
    final lines = rowsOf(tower['lines']);
    final days = mapOf(tower['days']);

    return PartsBelow([
      WaitingCard(mapOf(tower['waiting']), desk: desk),
      const SizedBox(height: Space.one),
      ProseText(say(context, 'tower.subtitle'), style: Theme.of(context).textTheme.bodySmall),
      widget.span,
      ProseText(
        say(context, 'tower.madeAt', {
          'at': at(context, tower['made_at']),
          'days': switch (daysNamed(strings, {'start': days['from'], 'end': days['to']})) {
            final span? => isolated(span),
            null => notKnown(context),
          },
        }),
        style: Theme.of(context).textTheme.bodySmall,
      ),
      if (failed > 0)
        NoteBox(tone: Urgency.warning, lines: [sayMany(context, 'tower.failed', failed)]),
      for (final one in rowsOf(tower['questions'])) _question(context, one, desk),
      SectionCard(
        title: say(context, 'tower.linesTitle'),
        subtitle: switch (dayOf(context, tower['lines_are_of'])) {
          final day? => say(context, 'tower.linesOf', {'day': isolated(day)}),
          null => null,
        },
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (lines.isEmpty) ProseText(say(context, 'tower.noLines')) else LinesOverTime(lines),
          ],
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

  Widget _question(BuildContext context, Json one, OfficeDesk desk) {
    final cards = rowsOf(one['cards']);
    final unknown = cards.where((card) => card['state'] == 'unknown').toList();

    return RowsCard(
      title: sentence(context, one['name']) ?? '',
      empty: cards.isEmpty ? say(context, 'tower.nothing') : null,
      most: _firstFew,
      head: [
        if (cards.length > 1) StandingDots([for (final card in cards) '${card['state']}']),
      ],
      rows: [
        for (final card in cards)
          if (card['state'] != 'unknown')
            TowerTile(card, onTap: desk.tap(context, card['link'] as String?)),
      ],
      foot: [
        if (unknown.isNotEmpty)
          Folded(
            bare: true,
            // A tower on its first day has little else, and then it stands open.
            open: unknown.length == cards.length,
            title: '${say(context, 'tower.unknown')} (${countOf(context, unknown.length)})',
            children: [
              for (final card in unknown)
                if (desk.tap(context, card['link'] as String?) case final open?)
                  LinkLine(
                    sentence(context, card['title']) ?? '',
                    open,
                    below: SaidLines(card['said'], isQuiet: true),
                  )
                else
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        ProseText(sentence(context, card['title']) ?? ''),
                        SaidLines(card['said'], isQuiet: true),
                      ],
                    ),
                  ),
            ],
          ),
      ],
    );
  }
}

/// The towers of several companies beside one another, by country, one question at a time. Every answer
/// stands under its company and leads into it. Nothing is added up over them, and what one of them could
/// not say is not told of the others.
class _Towers extends StatefulWidget {
  const _Towers(this.first, {required this.page, required this.auth, required this.filters});

  /// `data {questions, companies, left_out}` and `meta`.
  final Json first;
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

    return PartsBelow([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Semantics(
            header: true,
            child: Text(
              say(context, 'group.title'),
              style: Theme.of(context).textTheme.titleMedium,
            ),
          ),
          ProseText(say(context, 'group.note'), style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
      if (_companies.isNotEmpty) ...[
        CenterTabs(
          tabs: [
            for (final one in questions) ('${one['key']}', sentence(context, one['name']) ?? ''),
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
            after: _all ? Signs.up : Signs.down,
          ),
        if (sorted.isEmpty && _companies.any((one) => one['state'] != 'failed'))
          ProseText(say(context, 'tower.nothing')),
      ],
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
        if (_signals[card['state']] case final signal?)
          StateChip(Strings.of(context)('strategy.parts.tower.${card['state']}'), signal),
        // Of what is not known a count of nought was never counted.
        if (card['figure'] != null ||
            count > 0 ||
            card['count'] != null && card['state'] != 'unknown')
          FactValue({'figure': card['figure'], 'count': card['count']}),
        if (centerTap(context, card['link'] as String?, auth: widget.auth, filters: widget.filters)
            case final open?)
          LinkLine(sentence(context, card['said']) ?? sentence(context, card['title']) ?? '', open)
        else
          SaidLines(card['said'], isQuiet: true),
      ],
    );
  }
}
