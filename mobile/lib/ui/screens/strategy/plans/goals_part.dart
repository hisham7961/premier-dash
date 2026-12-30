/// Objectives with their key results: each a line from where it began to what is wanted, how far it has come, and a mark
/// where it should be by now. The target and the forecast stand apart, because one is a wish and the other an expectation.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../planning_decisions.dart' show typedIn;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/asked_acts.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'goals.$key', args);

/// Where a goal stands between where it began (0) and what is wanted (1), and where it should stand by now. Null where no
/// line can be drawn.
({double? now, double? due})? wayOfGoal(Json line) {
  double? of(Object? metric) => switch (Metric.from(metric)) {
    final its when its.isAvailable => shareOf(its.raw)?.toDouble(),
    _ => null,
  };
  final (from, to) = (of(line['baseline']), shareOf(line['target'])?.toDouble());
  if (from == null || to == null || from == to) return null;
  double? part(double? value) => value == null ? null : (value - from) / (to - from);

  return (now: part(of(line['actual'])), due: part(of(line['expected_now'])));
}

bool _isLate(Json line) => const {'behind', 'missed'}.contains(codeOf(line['state']));

/// The late one that is farthest from where it should be by now. Null where nothing late can be placed.
Json? farthestBehind(List<Json> lines) {
  Json? found;
  var most = double.infinity;
  for (final line in lines.where(_isLate)) {
    final way = wayOfGoal(line);
    if (way?.now case final now?) {
      if (way?.due case final due? when now - due < most) {
        (found, most) = (line, now - due);
      }
    }
  }

  return found;
}

/// Behind is amber and missed coral, on its way or reached teal. An outline is one nobody can tell.
HueStep? hueOfGoal(Object? state, Spectrum hues) => switch (state) {
  'reached' || 'on_track' => hues.teal,
  'behind' => hues.amber,
  'missed' => hues.coral,
  _ => null,
};

const _order = ['missed', 'behind', 'on_track', 'reached'];

/// What is late first, and what nobody can tell last.
List<Json> goalsInOrder(List<Json> lines) {
  int place(Json line) => switch (_order.indexOf(codeOf(line['state']) ?? '')) {
    -1 => _order.length,
    final at => at,
  };

  return [
    for (var at = 0; at <= _order.length; at++)
      for (final line in lines)
        if (place(line) == at) line,
  ];
}

/// One key result: its light, how far it has come, and its line. What is known of it opens under it.
class GoalRow extends StatelessWidget {
  const GoalRow(
    this.line, {
    super.key,
    required this.plan,
    required this.version,
    required this.desk,
    this.notes = false,
    this.of,
  });

  final Json line;
  final int plan;
  final Object? version;
  final PlansDesk desk;

  /// Whether a count can be noted: on the version in force, by who prepares plans.
  final bool notes;

  /// What it belongs to, where no name over it says so.
  final String? of;

  @override
  Widget build(BuildContext context) {
    final way = wayOfGoal(line);
    final hue = hueOfGoal(codeOf(line['state']), context.hues);

    final percent = percentOf(context, line);
    final drawn = way?.now == null
        ? const ExcludeSemantics(
            child: Hatched(child: SizedBox(height: _high)),
          )
        : Bullet(
            value: way!.now!.clamp(0, 1).toDouble(),
            of: 1,
            goal: way.due?.clamp(0, 1).toDouble(),
            color: (hue ?? context.hues.teal).hue,
            high: _high,
          );

    return FoldRow(
      name: asSaid(line['name']) ?? '',
      lead: PointLight(hue),
      figureText: percent,
      about: beside(Strings.of(context), [
        codeSaid(context, line['state']),
        if (dayOf(context, line['target_on']) case final day?)
          _t(context, 'by', {'day': isolated(day)}),
        ?of,
      ]),
      beneath: percent == null
          // Without a figure the row gives its line the whole width, and all of them have to be of one length.
          ? Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.five, end: 22),
              child: drawn,
            )
          : drawn,
      within: _within,
    );
  }

  static const double _high = 14;

  static String? percentOf(BuildContext context, Json line) {
    final share = Metric.from(line['reached_percent']);
    if (!share.isAvailable || signOf(share.raw) < 0) return null;

    return isolated('${formatsOf(context).count(shareOf(share.raw)?.round())}%');
  }

  Widget _within(BuildContext context) {
    final strings = Strings.of(context);
    final figure = sentence(context, line['figure']);
    String? amount(String key, {bool signed = false}) => figureOf(line[key], line, signed: signed);
    String? day(Object? on) => switch (dayOf(context, on)) {
      final said? => isolated(said),
      null => null,
    };
    final how = [
      ?sentence(context, line['how_it_is_worked_out']),
      ...notesOf(strings, _measured(context, isKnown: true)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        // Where it stands now comes first, and where it began last.
        Pairs([
          _place(context, 'actual', amount('actual'), [
            daysNamed(strings, line['days']) ?? day(rowsOf(line['readings']).lastOrNull?['on']),
            _reached(context),
            _trend(context),
            if (mapOrNull(line['later']) case final later?)
              if (figureOf(later['metric'], line) case final amount?)
                _t(context, 'later', {
                  'amount': amount,
                  'days': daysNamed(strings, later['days']) ?? '',
                }),
          ]),
          _place(context, 'expected', amount('expected_now'), [
            if (amount('variance', signed: true) case final apart?)
              _t(context, 'variance', {'amount': apart}),
          ]),
          _place(context, 'target', amountOf(line['target'], line), [
            if (day(line['target_on']) case final on?) _t(context, 'by', {'day': on}),
          ]),
          _place(context, 'forecast', amount('forecast'), [
            if (amount('forecast_against_target', signed: true) case final apart?)
              _t(context, 'against', {'amount': apart}),
          ]),
          _place(context, 'baseline', amount('baseline'), [day(line['baseline_on'])]),
        ]),
        // Why something is not known stays in view. How the rest was worked out is there to be opened.
        SaidLines([
          ?sentence(context, line['why_not_known']),
          ?_beneath(context, [if (figure != line['name']) figure, personOf(line['person'])]),
          ?asSaid(line['note']),
          ...notesOf(strings, _measured(context, isKnown: false)),
        ], isQuiet: true),
        if (how.isNotEmpty)
          FoldRow(
            name: strings('hint.workedOut'),
            within: (context) => SaidLines(how, isQuiet: true),
          ),
        if (line['measure'] == 'metric')
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              strings('strategy.parts.evidence.open'),
              onPressed: () => showEvidence(
                context,
                load: () => desk.repository.evidence(plan, version, line['key']),
                what: '${line['name']}',
              ),
            ),
          ),
        if (notes && line['measure'] == 'counted') ActBar(firm: false, first: _count(context)),
      ],
    );
  }

  static String? _beneath(BuildContext context, List<String?> all) => switch ([...all.nonNulls]) {
    [] => null,
    final some => beside(Strings.of(context), some),
  };

  /// Its figures that are known, or those that are not. One the server does not send at all is not known
  /// without a reason.
  List<(String, Metric)> _measured(BuildContext context, {required bool isKnown}) => [
    for (final (label, key) in const [
      ('actual', 'actual'),
      ('expected', 'expected_now'),
      ('forecast', 'forecast'),
      ('baseline', 'baseline'),
    ])
      if (line[key] != null)
        if (Metric.from(line[key]) case final its when its.isAvailable == isKnown)
          (_t(context, label), its),
  ];

  /// One of the five places of a goal, and what belongs to it beneath.
  (String, Object) _place(BuildContext context, String key, String? value, List<String?> under) => (
    _t(context, key),
    Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(value ?? notKnown(context), style: context.type.titleSmall),
        for (final line in under.nonNulls) PageNote(line),
      ],
    ),
  );

  String? _reached(BuildContext context) {
    final share = Metric.from(line['reached_percent']);

    return share.isAvailable && signOf(share.raw) < 0 ? _t(context, 'fartherOff') : null;
  }

  String? _trend(BuildContext context) {
    final change = figureOf(line['trend'], line, signed: true);
    if (change == null) return null;
    final better = line['is_getting_better'];

    return better == null || signOf(Metric.from(line['trend']).raw) == 0
        ? _t(context, 'trendFlat')
        : _t(context, better == true ? 'trendBetter' : 'trendWorse', {'change': change});
  }

  PageAct _count(BuildContext context) {
    String form(String key, [Map<String, Object?>? args]) => say(context, 'form.$key', args);

    return askAct(
      _t(context, 'count'),
      title: form('countTitle', {'name': asSaid(line['name'])}),
      action: form('noteIt'),
      asks: () async =>
          (_) => [
            FormAsk.words(
              'value',
              form('counted', {'unit': asSaid(line['unit']) ?? ''}),
              number: true,
              required: true,
            ),
            FormAsk.day('on', form('on'), required: true, to: Formats.toBusiness(DateTime.now())),
            noteAsk('note', form('note'), required: false),
          ],
      send: (answers) => desk.repository.noteCount(plan, {
        'key_result': line['key'],
        'value': typedIn(answers['value']),
        'on': answers['on'],
        'note': ?typedIn(answers['note']),
      }),
      done: form('noted'),
    );
  }
}

/// What the mark on the line of a goal is.
class KeyOfWay extends StatelessWidget {
  const KeyOfWay({super.key, this.isAcross = false});

  /// The lines stand up, and the mark lies across them.
  final bool isAcross;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.two,
    children: [
      Container(
        width: isAcross ? Space.four : 3,
        height: isAcross ? 3 : Space.four,
        color: context.shades.text,
      ),
      Flexible(child: Text(_t(context, 'expected'), style: context.type.bodySmall)),
    ],
  );
}

/// An objective with a light for every key result it is known by. Open, it holds them on their lines, what is late first.
class ObjectiveRow extends StatelessWidget {
  const ObjectiveRow(
    this.one, {
    super.key,
    required this.scorecard,
    required this.plan,
    required this.version,
    required this.desk,
    this.themes = const [],
    this.notes = false,
    this.isOpen = false,
  });

  final Json one;

  /// `{lines, withheld, note}`.
  final Json scorecard;
  final int plan;
  final Object? version;
  final PlansDesk desk;
  final List<Json> themes;

  /// Whether a count can be noted: on the version in force, by who prepares plans.
  final bool notes;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final lines = goalsInOrder(linesOf(one, scorecard));
    final about = aboutObjective(context, one, themes);

    return lines.isEmpty
        ? EntryRow(
            name: asSaid(one['name']) ?? '',
            about: about,
            // What is kept back is not taken for a goal nobody measures.
            beneath: PageNote(
              isWithheld(scorecard['withheld']) ? withheldNote(context) : _t(context, 'noResults'),
            ),
          )
        : FoldRow(
            name: asSaid(one['name']) ?? '',
            about: about,
            beneath: _Lights(lines),
            isOpen: isOpen,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final line in lines)
                  GoalRow(line, plan: plan, version: version, desk: desk, notes: notes),
                const SizedBox(height: Space.two),
                const KeyOfWay(),
              ],
            ),
          );
  }
}

class _Lights extends StatelessWidget {
  const _Lights(this.lines);

  final List<Json> lines;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Wrap(
      spacing: Space.one,
      children: [
        for (final line in lines) PointLight(hueOfGoal(codeOf(line['state']), context.hues)),
      ],
    ),
  );
}

/// The key results of an objective.
List<Json> linesOf(Json objective, Json scorecard) => [
  for (final line in rowsOf(scorecard['lines']))
    if (line['objective_key'] == objective['key']) line,
];

/// Why it is wanted, what it belongs to, whose it is and until when.
String aboutObjective(BuildContext context, Json one, [List<Json> themes = const []]) {
  final theme = themes.where((it) => it['key'] == one['theme_key']).firstOrNull;

  return [
    ?asSaid(one['why']),
    beside(Strings.of(context), [
      if (theme != null) _t(context, 'theme', {'name': asSaid(theme['name'])}),
      switch (personOf(one['person'])) {
        final name? => _t(context, 'person', {'name': name}),
        null => _t(context, 'noPerson'),
      },
      if (dayOf(context, one['due_on']) case final day?) _t(context, 'by', {'day': isolated(day)}),
    ]),
  ].join('\n');
}

/// Everything the plans in force want on one page: all key results on their lines, the one that is farthest behind, and the
/// objectives they stand for.
class ObjectivesScreen extends StatelessWidget {
  const ObjectivesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.objectives',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        AsyncSection<List<Json>>(
          shape: const LeadShape(),
          load: desk.repository.objectives,
          builder: (context, plans) => plans.isEmpty
              ? NoPlans(_t(context, 'noPlans'), desk: desk)
              : _whole(context, desk, plans),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, PlansDesk desk, List<Json> plans) {
    final all = [
      for (final one in plans)
        for (final line in rowsOf(mapOf(one['scorecard'])['lines'])) (one, line),
    ];
    final far = farthestBehind([for (final (_, line) in all) line]);
    final whose = all.where((one) => identical(one.$2, far)).firstOrNull?.$1;
    Widget lead([Cuts? grip]) => _AllGoals(plans, desk: desk, grip: grip);
    Widget farthest([Cuts? grip]) =>
        _Farthest(far!, plan: mapOf(whose?['plan']), desk: desk, grip: grip);

    return Sides([
      if (far != null && Gripping.isFor(context))
        Gripping(above: lead, below: farthest, share: 0.4)
      else ...[
        lead(),
        if (far != null) farthest(),
      ],
      for (final one in plans) Aside(_objectives(context, desk, one)),
      if ({for (final one in plans) ?sentence(context, mapOf(one['scorecard'])['note'])}
          case final notes when notes.isNotEmpty)
        Aside(PageNote(notes.join('\n'))),
    ]);
  }

  /// The objectives of one plan, each with a light for every key result it is known by.
  Widget _objectives(BuildContext context, PlansDesk desk, Json one) {
    final plan = mapOf(one['plan']);
    final card = mapOf(one['scorecard']);
    final objectives = rowsOf(one['objectives']);
    final open = desk.tap(context, '/strategy/plans/${plan['id']}?tab=goals');

    return RowPanel(
      title: asSaid(plan['name']) ?? '',
      onOpen: open == null ? null : (_) => open(),
      foot: objectives.isEmpty && !isWithheld(card['withheld'])
          ? PageNote(_t(context, 'none'))
          : null,
      children: [
        for (final objective in objectives)
          EntryRow(
            name: asSaid(objective['name']) ?? '',
            about: aboutObjective(context, objective),
            beneath: switch (goalsInOrder(linesOf(objective, card))) {
              [] => isWithheld(card['withheld']) ? null : PageNote(_t(context, 'noResults')),
              final lines => _Lights(lines),
            },
          ),
      ],
    );
  }
}

/// Every key result on its line, what is late first.
class _AllGoals extends StatelessWidget {
  const _AllGoals(this.plans, {required this.desk, this.grip});

  final List<Json> plans;
  final PlansDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final of = {
      for (final one in plans)
        for (final line in rowsOf(mapOf(one['scorecard'])['lines'])) line: mapOf(one['plan']),
    };
    final lines = goalsInOrder([...of.keys]);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: Strings.of(context)('strategy.phone.goals.title'),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.two),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (lines.isEmpty)
              LargeSentence(_t(context, 'noResults'), style: context.type.headlineSmall)
            else ...[
              ShortList([
                for (final line in lines)
                  GoalRow(
                    line,
                    key: ValueKey('${of[line]!['id']}/${line['objective_key']}/${line['key']}'),
                    plan: (of[line]!['id'] as num).toInt(),
                    version: of[line]!['version'],
                    desk: desk,
                    of: plans.length > 1 ? asSaid(of[line]!['name']) : null,
                  ),
              ]),
              const SizedBox(height: Space.two),
              const KeyOfWay(),
            ],
            if (plans.any((one) => isWithheld(mapOf(one['scorecard'])['withheld'])))
              const RegionNotes(isWithheld: true),
          ],
        ),
      ),
    );
  }
}

/// The key result that is farthest from where it should be by now, large.
class _Farthest extends StatelessWidget {
  const _Farthest(this.line, {required this.plan, required this.desk, this.grip});

  final Json line;
  final Json plan;
  final PlansDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                strings('strategy.phone.goals.farthest'),
                style: context.type.titleMedium,
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(asSaid(line['name']) ?? ''),
                Text(
                  figureOf(line['actual'], line) ?? notKnown(context),
                  style: FigureSize.high.style(context),
                ),
              ],
            ),
            Pairs([
              (_t(context, 'expected'), figureOf(line['expected_now'], line) ?? notKnown(context)),
              (
                _t(context, 'target'),
                beside(strings, [
                  amountOf(line['target'], line) ?? notKnown(context),
                  if (dayOf(context, line['target_on']) case final day?)
                    _t(context, 'by', {'day': isolated(day)}),
                ]),
              ),
            ]),
          ],
        ),
      ),
    );
  }
}

/// The name of a plan over what belongs to it, with the way to it.
class PlanHead extends StatelessWidget {
  const PlanHead(this.plan, {super.key, required this.tab, required this.desk});

  /// `{id, name, version}`.
  final Json plan;
  final String tab;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) => EntryRow(
    name: asSaid(plan['name']) ?? '',
    about: say(context, 'toPlan'),
    onTap: desk.tap(context, '/strategy/plans/${plan['id']}?tab=$tab'),
  );
}

/// No plan is in force, so there is nothing to follow, and where the plans are.
class NoPlans extends StatelessWidget {
  const NoPlans(this.words, {super.key, required this.desk});

  final String words;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/plans');

    return Tile(
      rank: Rank.lead,
      onOpen: open == null ? null : (_) => open(),
      openSays: say(context, 'toPlans'),
      child: Builder(builder: (context) => LargeSentence(words, style: context.type.headlineSmall)),
    );
  }
}
