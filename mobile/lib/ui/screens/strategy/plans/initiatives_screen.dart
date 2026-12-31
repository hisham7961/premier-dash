/// All the work of the plans in force along one time, a lane for each, with what wants a hand first and the rest plan by
/// plan.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show ActBar;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart' show sentencesOf;
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'goals_part.dart' show NoPlans;
import 'plans_words.dart';
import 'work_part.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'work.$key', args);

String? _stateOf(Json line) => codeOf(mapOf(line['step'])['state']);

Json? _lateStoneOf(Json line) =>
    rowsOf(line['milestones']).where((stone) => stone['is_late'] == true).firstOrNull;

final _which = <String, bool Function(Json line)>{
  'all': (_) => true,
  'open': (line) => !const {'done', 'dropped'}.contains(_stateOf(line)),
  'late': (line) => line['is_late'] == true || _lateStoneOf(line) != null,
  'held': (line) => _stateOf(line) == 'held_up' || listOf(line['conflicts']).isNotEmpty,
};

/// A piece of work with the plan it belongs to.
typedef _Work = ({Json line, Json plan, Object? today});

class InitiativesScreen extends StatefulWidget {
  const InitiativesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `{'which': 'late'}` opens it on what is late.
  final Map<String, String> at;

  @override
  State<InitiativesScreen> createState() => _InitiativesScreenState();
}

class _InitiativesScreenState extends State<InitiativesScreen> {
  late String _chosen = _which.containsKey(widget.at['which']) ? widget.at['which']! : 'all';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.initiatives',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);

      return [
        AsyncSection<List<Json>>(
          rows: 6,
          panel: true,
          shape: const LeadShape(),
          load: desk.repository.initiatives,
          builder: (context, plans) => plans.isEmpty
              ? NoPlans(_t(context, 'noPlans'), desk: desk)
              : _drawn(context, plans, desk),
        ),
      ];
    },
  );

  Widget _drawn(BuildContext context, List<Json> plans, PlansDesk desk) {
    final all = <_Work>[
      for (final one in plans)
        for (final line in rowsOf(mapOf(one['roadmap'])['lines']))
          (line: line, plan: mapOf(one['plan']), today: mapOf(one['roadmap'])['today']),
    ];
    // What is late comes before what is held up, and a day that passed for a milestone between the two.
    final wants =
        all.where((one) => one.line['is_late'] == true).firstOrNull ??
        all.where((one) => _which['late']!(one.line)).firstOrNull ??
        all.where((one) => _which['held']!(one.line)).firstOrNull;
    Widget lead([Cuts? grip]) =>
        _Field(all, chosen: _chosen, onChoose: (key) => setState(() => _chosen = key), grip: grip);

    return Sides([
      if (all.isNotEmpty)
        if (wants == null)
          lead()
        else if (Gripping.isFor(context))
          Gripping(
            above: lead,
            below: (grip) => _Wants(wants, desk: desk, grip: grip),
            share: 0.6,
          )
        else ...[
          lead(),
          _Wants(wants, desk: desk),
        ],
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [for (final one in plans) _plan(context, one, desk)],
        ),
      ),
    ]);
  }

  Widget _plan(BuildContext context, Json one, PlansDesk desk) {
    final plan = mapOf(one['plan']);
    final roadmap = mapOf(one['roadmap']);
    final all = rowsOf(roadmap['lines']);

    return WorkRows(
      [...all.where(_which[_chosen]!)],
      all: all,
      title: asSaid(plan['name']) ?? '',
      note: _chosen == 'all' ? null : _t(context, 'which.$_chosen'),
      onOpen: desk.tap(context, '/strategy/plans/${plan['id']}?tab=work'),
      hasSpans: false,
      plan: (plan['id'] as num).toInt(),
      desk: desk,
      themes: rowsOf(one['themes']),
      empty: _t(context, _chosen == 'all' ? 'none' : 'noneOfThese'),
      isWithheld: isWithheld(roadmap['withheld']),
      notes: desk.mayPrepare,
      today: roadmap['today'],
    );
  }
}

/// Every piece of work as a lane on the same days, and how many are late, held up or not finished. A press on a number
/// narrows the rows and lets the other lanes step back; the finger on a lane reads it.
class _Field extends StatefulWidget {
  const _Field(this.all, {required this.chosen, required this.onChoose, this.grip});

  final List<_Work> all;
  final String chosen;
  final ValueChanged<String> onChoose;
  final Cuts? grip;

  @override
  State<_Field> createState() => _FieldState();
}

class _FieldState extends State<_Field> {
  int? _held;

  @override
  Widget build(BuildContext context) {
    final all = widget.all;
    final today = DateTime.tryParse('${all.first.today}') ?? Formats.toBusiness(DateTime.now());
    final days = [
      for (final one in all)
        for (final key in const ['starts_on', 'due_on']) ?DateTime.tryParse('${one.line[key]}'),
    ]..sort();
    final read = _held ?? _nextOf(all, today, _which[widget.chosen]!);

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: _t(context, 'title'),
      padding: Tile.room.copyWith(
        bottom: widget.grip == null || read != null ? null : 62 + Space.two,
      ),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (days.length > 1 && days.first != days.last)
              _lanes(context, days.first, days.last, today),
            _Counts(
              all,
              chosen: widget.chosen,
              onChoose: (key) {
                setState(() => _held = null);
                widget.onChoose(key);
              },
            ),
            // It stands in the foot, beside what grips into it.
            if (read != null)
              Padding(
                padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
                child: _read(context, all[read].line, isNext: _held == null),
              ),
          ],
        ),
      ),
    );
  }

  /// The one whose last day comes first among those that are not finished and not over their day.
  static int? _nextOf(List<_Work> all, DateTime today, bool Function(Json line) among) {
    int? found;
    for (final (place, one) in all.indexed) {
      final due = DateTime.tryParse('${one.line['due_on']}');
      if (due == null || due.isBefore(today)) continue;
      if (!among(one.line) || !_which['open']!(one.line)) continue;
      if (found == null || due.isBefore(DateTime.parse('${all[found].line['due_on']}'))) {
        found = place;
      }
    }

    return found;
  }

  Widget _lanes(BuildContext context, DateTime from, DateTime to, DateTime today) {
    final all = widget.all;
    final isMany = all.length > 8;

    return Semantics(
      container: true,
      label: listed(context, [
        for (final one in all)
          beside(Strings.of(context), [
            asSaid(one.line['name']) ?? '',
            codeSaid(context, mapOf(one.line['step'])['state']),
            ?lasts(context, one.line['starts_on'], one.line['due_on']),
          ]),
      ]),
      child: ExcludeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _Months(from: from, to: to, today: today),
            const SizedBox(height: Space.one),
            Finger(
              count: all.length,
              chosen: _held,
              isDown: true,
              onChoose: (place) => setState(() => _held = place),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (place, one) in all.indexed)
                    WorkSpan(
                      one.line,
                      from: from,
                      to: to,
                      today: today,
                      high: isMany ? Space.two : Space.five,
                      isQuiet: _held == null ? !_which[widget.chosen]!(one.line) : _held != place,
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _read(BuildContext context, Json line, {required bool isNext}) => Semantics(
    liveRegion: true,
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: Space.one),
          child: PointLight(hueOfWork(line, context.hues)),
        ),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(asSaid(line['name']) ?? '', style: context.type.titleSmall),
              Text(
                beside(Strings.of(context), [
                  if (isNext)
                    Strings.of(context)('strategy.phone.work.next')
                  else
                    codeSaid(context, mapOf(line['step'])['state']),
                  if (dayOf(context, line['due_on']) case final day?)
                    say(context, 'goals.by', {'day': isolated(day)}),
                ]),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
          ),
        ),
      ],
    ),
  );
}

/// The months the lanes lie on and the day it is, from left to right in both languages. A month that has no room for its
/// name has its line alone.
class _Months extends StatelessWidget {
  const _Months({required this.from, required this.to, required this.today});

  final DateTime from;
  final DateTime to;
  final DateTime today;

  @override
  Widget build(BuildContext context) {
    final whole = to.difference(from).inDays;
    double at(DateTime day) => day.difference(from).inDays / whole;
    final starts = [
      for (
        var day = DateTime(from.year, from.month + 1);
        !day.isAfter(to);
        day = DateTime(day.year, day.month + 1)
      )
        day,
    ];
    final style = context.type.labelSmall!.copyWith(color: context.shades.text2);
    final formats = formatsOf(context);

    return LayoutBuilder(
      builder: (context, room) {
        final wide = MediaQuery.textScalerOf(context).scale(58);
        final now = (at(today) * room.maxWidth).clamp(wide / 2, room.maxWidth - wide / 2);
        final shown = <(double, String)>[];
        for (final day in starts) {
          final place = at(day) * room.maxWidth;
          final isFree =
              (place - now).abs() > wide &&
              place > wide / 2 &&
              place < room.maxWidth - wide / 2 &&
              (shown.isEmpty || place - shown.last.$1 > wide);
          if (isFree) shown.add((place, formats.monthName(day.month)));
        }

        return SizedBox(
          height: MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.9,
          child: Stack(
            children: [
              for (final (place, name) in shown)
                Positioned(
                  left: place - wide / 2,
                  width: wide,
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(name, style: style),
                  ),
                ),
              Positioned(
                left: now - wide / 2,
                width: wide,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      color: context.shades.text,
                      borderRadius: BorderRadius.circular(Corner.pill),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: Space.two),
                      child: Text(
                        Strings.of(context)('range.today'),
                        style: style.copyWith(color: context.shades.page),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

/// How many there are of each kind, all of them in sight. Two in a line where the letters are large.
class _Counts extends StatelessWidget {
  const _Counts(this.all, {required this.chosen, required this.onChoose});

  final List<_Work> all;
  final String chosen;
  final ValueChanged<String> onChoose;

  @override
  Widget build(BuildContext context) {
    final keys = [..._which.keys];
    final across = MediaQuery.textScalerOf(context).scale(1) > 1.3 ? 2 : 4;

    return Column(
      spacing: Space.two,
      children: [
        for (var at = 0; at < keys.length; at += across)
          Row(
            spacing: Space.two,
            children: [
              for (final key in keys.skip(at).take(across)) Expanded(child: _one(context, key)),
            ],
          ),
      ],
    );
  }

  Widget _one(BuildContext context, String key) {
    final isChosen = key == chosen;
    final color = isChosen ? context.shades.page : null;

    return Semantics(
      button: true,
      selected: isChosen,
      child: Material(
        color: isChosen ? context.shades.text : context.shades.line,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () {
            Feel.choose();
            onChoose(isChosen ? 'all' : key);
          },
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.one, vertical: Space.two),
            child: Column(
              children: [
                Text(
                  formatsOf(context).count(all.where((one) => _which[key]!(one.line)).length),
                  style: FigureSize.row.style(context).copyWith(color: color),
                ),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    _t(context, 'which.$key'),
                    style: context.type.labelMedium?.copyWith(color: color),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// What wants a hand first: why, by when and by whom, and saying how far it is where the reader may.
class _Wants extends StatelessWidget {
  const _Wants(this.one, {required this.desk, this.grip});

  final _Work one;
  final PlansDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final line = one.line;
    final strings = Strings.of(context);
    final step = mapOf(line['step']);
    final stone = _lateStoneOf(line);
    final isLate = line['is_late'] == true;
    final open = desk.tap(context, '/strategy/plans/${one.plan['id']}?tab=work');

    return Tile(
      rank: desk.mayPrepare ? Rank.signal : Rank.usual,
      block: desk.mayPrepare ? null : (hues) => isLate || stone != null ? hues.coral : hues.amber,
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
                isLate ? _t(context, 'isLate') : codeSaid(context, step['state']),
                style: context.type.titleMedium,
              ),
            ),
            LargeSentence(asSaid(line['name']) ?? '', style: context.type.headlineSmall),
            if (asSaid(step['note']) case final note?) ProseText(note),
            for (final said in sentencesOf(strings, line['conflicts'])) ProseText(said),
            if (stone != null)
              ProseText(
                '${isolated(asSaid(stone['name']) ?? '')}: ${_t(context, 'late', {'day': isolated(dayOf(context, stone['on']) ?? notKnown(context))})}',
                style: context.type.titleSmall,
              ),
            Text(
              beside(strings, [
                personOf(line['person']) ?? atStart(_t(context, 'noPerson')),
                if (dayOf(context, line['due_on']) case final day?)
                  say(context, 'goals.by', {'day': isolated(day)})
                else
                  _t(context, 'noDays'),
              ]),
              style: context.type.bodySmall,
            ),
            if (desk.mayPrepare)
              ActBar(
                first: noteStep(
                  context,
                  line,
                  plan: (one.plan['id'] as num).toInt(),
                  desk: desk,
                  today: one.today,
                ),
              )
            else if (open != null)
              Act(say(context, 'toPlan'), kind: ActKind.bone, onPressed: open),
          ],
        ),
      ),
    );
  }
}
