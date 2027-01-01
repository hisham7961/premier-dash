/// The questions whether two are one, those with the most money first. Several of the same sort are answered in one go.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../../../widgets/primitives.dart' show isolated;
import 'match_parts.dart';
import 'two_sides.dart';

class MatchesScreen extends StatefulWidget {
  const MatchesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `kind`, `sureness` and `currency`, as a link named them.
  final Map<String, String> start;

  @override
  State<MatchesScreen> createState() => _MatchesScreenState();
}

class _MatchesScreenState extends State<MatchesScreen> with ToldOfOne {
  Json _meta = const {};
  final _chosen = <int, Json>{};

  @override
  void letGo() {
    _meta = const {};
    _chosen.clear();
  }

  void _tick(Json match, bool on) =>
      setState(() => on ? _chosen[idOf(match['id'])] = match : _chosen.remove(idOf(match['id'])));

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.matches',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      nowOf(subject.desk);
      final strings = Strings.of(context);
      final things = ThingsRepository(subject.desk);
      final acts = ThingActs(strings, things);
      String t(String key, [Map<String, Object?>? args]) => linkSay(strings, key, args);
      final again = pressAct(t('look'), send: things.look, done: t('looking'));
      List<(String, String, String?)> words(String of) => [
        for (final one in rowsOf(_meta[of]))
          if (one['open'] != 0) ('${one['key']}', saidBy(strings, one['title']) ?? '', null),
        // What a link named is a choice before the server has said its words.
        if (widget.start[of == 'kinds' ? 'kind' : of] case final named? when _meta.isEmpty)
          (named, '…', null),
      ];

      return [
        CenterList(
          title: '',
          start: widget.start,
          filters: [
            FormAsk.choice('kind', t('kind'), words('kinds')),
            FormAsk.choice('sureness', t('sure'), words('sureness')),
          ],
          ask: (narrowed, page) async {
            final answer = await things.matches(narrowed, page);
            if (isStillOf(subject.desk)) {
              setState(() {
                _meta = mapOf(answer['meta']);
                if (page == 1) _chosen.clear();
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
          notes: (_) => [t('order')],
          act: ActBar(others: [again], firm: false),
          firstStep: (_) => ActBar(others: [again]),
          // That the questions did not come takes no act away.
          stays: ({required isMissing}) => isMissing ? ActBar(others: [again], firm: false) : null,
          leads: (context, rows, about) => _Register(
            rows,
            meta: about.meta,
            kind: about.filters['kind'],
            onKind: (kind) => about.narrow({'kind': kind ?? ''}),
            line: about.line(above: 1),
            acts: acts,
            chosen: _chosen,
            onTick: _tick,
            opens: (match) => enterpriseLink(
              context,
              '/enterprise/matches/${match['id']}?entity=${subject.companies.single['id']}',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
          row: (_) => const SizedBox.shrink(),
        ),
      ];
    },
  );
}

class _Register extends StatelessWidget {
  const _Register(
    this.rows, {
    required this.meta,
    required this.kind,
    required this.onKind,
    required this.line,
    required this.acts,
    required this.chosen,
    required this.onTick,
    required this.opens,
  });

  final List<Json> rows;
  final Json meta;
  final String? kind;
  final ValueChanged<String?> onKind;
  final Widget line;
  final ThingActs acts;
  final Map<int, Json> chosen;
  final void Function(Json match, bool on) onTick;
  final VoidCallback? Function(Json match) opens;

  Widget _tick(BuildContext context, Json match) {
    final may = goTogether(chosen.values, match);

    return Semantics(
      label: linkSay(Strings.of(context), 'choose', {
        'what': namesOf(Strings.of(context), match).first,
      }),
      child: Checkbox(
        key: ValueKey('choose-${match['id']}'),
        value: chosen.containsKey(idOf(match['id'])),
        onChanged: may ? (on) => onTick(match, on ?? false) : null,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (rows.isEmpty) return line;
    final first = rows.first;
    final rest = rows.skip(1).toList();
    // Why it is asked is said once where most of them are asked for the same.
    final whys = <String, int>{};
    for (final one in rows) {
      whys.update(_why(strings, one), (n) => n + 1, ifAbsent: () => 1);
    }
    final most = whys.entries.reduce((a, b) => b.value > a.value ? b : a);
    final usual = most.value > 1 && most.value * 2 >= rows.length ? most.key : null;

    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      title: linkSay(strings, 'pages.matches'),
      grip: grip,
      child: _Lanes(rows, meta: meta, kind: kind, onKind: onKind, grip: grip),
    );
    Widget hand(Cuts? grip) => chosen.isEmpty
        ? QuestionInHand(
            first,
            acts: acts,
            grip: grip,
            tick: _tick(context, first),
            open: opens(first),
          )
        : _Chosen(chosen.values.toList(), acts: acts, onTick: onTick, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: hand)
        else ...[
          lead(null),
          hand(null),
        ],
        line,
        if (rest.isNotEmpty || chosen.isNotEmpty)
          RowPanel(
            about: usual,
            children: [
              for (final match in chosen.isEmpty ? rest : rows)
                MatchRow(match, usual: usual, tick: _tick(context, match), onTap: opens(match)),
            ],
          ),
      ],
    );
  }
}

/// How sure, and what speaks for it, but for what is [held] and written out.
String _why(Strings strings, Json match, {List<Json> held = const []}) => together(
  strings,
  amidLines([
    saidBy(strings, mapOf(match['sureness'])['title']) ?? '',
    for (final one in rowsOf(match['for']))
      if (!held.contains(one)) saidBy(strings, one['title']) ?? '',
  ]),
);

/// How many are asked: a lane for each kind, two circles for each question, larger the more money lies on it. A press
/// on a lane leaves the rest out.
class _Lanes extends StatelessWidget {
  const _Lanes(
    this.rows, {
    required this.meta,
    required this.kind,
    required this.onKind,
    this.grip,
  });

  final List<Json> rows;
  final Json meta;
  final String? kind;
  final ValueChanged<String?> onKind;
  final Cuts? grip;

  static const (double, double) _high = (13, 30);
  static const _most = 40;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kinds = [
      for (final one in rowsOf(meta['kinds']))
        if (one['open'] is int && idOf(one['open']) > 0) one,
    ];
    final open = kinds.fold(0, (sum, one) => sum + idOf(one['open']));
    // Amounts of two currencies are not held against each other.
    final worths = {
      for (final one in rows)
        if (one['worth'] != null) idOf(one['id']): Metric.from(one['worth']),
    };
    final isOneMoney = {for (final one in worths.values) one.currency}.length == 1;
    double worth(Json match) => double.tryParse('${worths[idOf(match['id'])]?.raw}')?.abs() ?? 0;
    final largest = rows.map(worth).fold(0.0, math.max);
    double high(Json match) => !isOneMoney || largest == 0
        ? _high.$1 + 5
        : _high.$1 + (_high.$2 - _high.$1) * math.sqrt(worth(match) / largest);

    return Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Digits(
              Decimal.tryParse(
                open > 0
                    ? open
                    : meta['total'] is int
                    ? idOf(meta['total'])
                    : rows.length,
              ),
              style: FigureSize.hero.style(context),
            ),
          ),
          for (final one in kinds)
            _lane(context, strings, one, [
              for (final match in rows)
                if (match['kind'] == one['key']) (match, high(match)),
            ]),
          AboveGrip(grip),
        ],
      ),
    );
  }

  Widget _lane(BuildContext context, Strings strings, Json one, List<(Json, double)> here) {
    final isChosen = kind == one['key'];
    final away = idOf(one['open']) - here.length;

    return Semantics(
      button: true,
      selected: isChosen,
      child: InkWell(
        borderRadius: BorderRadius.circular(Corner.inner),
        onTap: () => onKind(isChosen ? null : '${one['key']}'),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Opacity(
            opacity: kind == null || isChosen ? 1 : 0.55,
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.one),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          saidBy(strings, one['title']) ?? '',
                          style: context.type.titleSmall,
                        ),
                      ),
                      Digits(Decimal.tryParse(idOf(one['open'])), style: context.type.titleMedium),
                    ],
                  ),
                  ExcludeSemantics(
                    child: Wrap(
                      spacing: Space.two,
                      runSpacing: Space.one,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        for (final (match, high) in here.take(_most))
                          SidesMark(mapOf(match['sureness'])['key'], high: high),
                        for (var n = 0; n < math.min(away, _most - here.length); n++)
                          SidesMark(null, high: _high.$1),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Those that were ticked take the place of the one in hand: one answer to all of them.
class _Chosen extends StatelessWidget {
  const _Chosen(this.matches, {required this.acts, required this.onTick, this.grip});

  final List<Json> matches;
  final ThingActs acts;
  final void Function(Json match, bool on) onTick;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings.plural('enterprise.links.chosen', matches.length)),
            ),
            for (final one in matches)
              NameAndFigure(
                least: 120,
                way: Directionality.of(context),
                children: [
                  NameText(namesOf(strings, one).join(' / '), style: context.type.bodyLarge),
                  if (one['worth'] != null) Figure(Metric.from(one['worth'])),
                ],
              ),
            ActBar(
              isEven: true,
              first: acts.all(matches, yes: true),
              others: [acts.all(matches, yes: false)],
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                linkSay(strings, 'chooseNone'),
                onPressed: () {
                  for (final one in [...matches]) {
                    onTick(one, false);
                  }
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One question in the register: the two by name, from where to where, the money on it, and what speaks against it.
class MatchRow extends StatelessWidget {
  const MatchRow(this.match, {super.key, required this.tick, this.usual, this.onTap});

  final Json match;
  final Widget tick;

  /// What is said once over all rows.
  final String? usual;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = namesOf(strings, match);
    final against = rowsOf(match['against']);
    // What both sides say of a reason, where their names do not say it already: an amount, a day, a number. Nothing else of
    // the two stands in the row. What is said over all rows is why they are asked, and never that.
    final named = names.join(' / ').toLowerCase();
    final held = [
      for (final one in rowsOf(match['for']))
        if ([?one['ours'], ?one['theirs']] case final said when said.isNotEmpty)
          if (!said.every((its) => named.contains('$its'.toLowerCase()))) one,
    ];

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        tick,
        Expanded(
          child: EntryRow(
            name: names.map(isolated).join(' / '),
            about: [
              originsOf(strings, match),
              if (_why(strings, match) != usual) _why(strings, match, held: held),
              for (final one in held) reasonOf(context, one),
            ].join('\n'),
            figure: match['worth'] == null ? null : Figure(Metric.from(match['worth'])),
            beneath: against.isEmpty ? null : Reasons(against, against: true),
            goesOn: true,
            onTap: onTap,
          ),
        ),
      ],
    );
  }
}
