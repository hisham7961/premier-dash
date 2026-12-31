/// The plans as they are seen first: the one in force with how its key results stand, what waits for a word of this reader,
/// and all of them along the same time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart' show shareOf;
import '../parts/words.dart' show beside;
import 'goals_part.dart' show hueOfGoal;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'list.$key', args);

/// The days of a plan, or of the version of it that is shown.
(DateTime?, DateTime?) _daysOf(Json one) {
  final its = mapOrNull(one['shown']) ?? one;

  return (DateTime.tryParse('${its['starts_on']}'), DateTime.tryParse('${its['ends_on']}'));
}

/// The days of one plan on the time all of them share, with today across it. From left to right in both languages.
class PlanSpan extends StatelessWidget {
  const PlanSpan(this.one, {super.key, required this.among, this.hue});

  final Json one;
  final List<Json> among;
  final HueStep? hue;

  static const double _high = 14;

  @override
  Widget build(BuildContext context) {
    final (from, to) = _daysOf(one);
    if (from == null || to == null) return const SizedBox.shrink();
    final today = Formats.toBusiness(DateTime.now());
    final days = [
      for (final other in among)
        if (_daysOf(other) case (final begins?, final ends?)) ...[begins, ends],
    ];
    final first = days.reduce((a, b) => a.isBefore(b) ? a : b);
    final last = days.reduce((a, b) => a.isAfter(b) ? a : b);
    final whole = last.difference(first).inDays;
    double at(DateTime day) => whole <= 0 ? 0 : day.difference(first).inDays / whole;
    final now = at(today);

    return ExcludeSemantics(
      child: SizedBox(
        height: _high + Space.two,
        child: LayoutBuilder(
          builder: (context, room) => Stack(
            children: [
              Positioned(
                left: 0,
                right: 0,
                top: (_high + Space.two) / 2 - 1,
                height: 2,
                child: ColoredBox(color: context.shades.line),
              ),
              Positioned(
                left: at(from) * room.maxWidth,
                width: ((at(to) - at(from)) * room.maxWidth).clamp(_high, room.maxWidth),
                top: Space.one,
                height: _high,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: hue?.hue ?? context.shades.text3,
                    borderRadius: BorderRadius.circular(Corner.pill),
                  ),
                ),
              ),
              if (now >= 0 && now <= 1)
                Positioned(
                  left: (now * room.maxWidth).clamp(0, room.maxWidth - 3),
                  width: 3,
                  top: 0,
                  bottom: 0,
                  child: ColoredBox(color: context.shades.text),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// How the key results of a plan stand: one piece for each, and the same in words.
class ResultsRun extends StatelessWidget {
  const ResultsRun(this.results, {super.key});

  /// `[{state, count}]`.
  final List<Json> results;

  @override
  Widget build(BuildContext context) {
    int of(Json one) => shareOf(one['count'])?.toInt() ?? 0;
    final there = [
      for (final one in results)
        if (of(one) > 0) one,
    ];
    if (there.isEmpty) return const SizedBox.shrink();
    // Past thirty a piece is narrower than the gap beside it: then each state is one piece, as long as it is many.
    final isEach = there.fold(0, (sum, one) => sum + of(one)) <= 30;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ExcludeSemantics(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(Corner.pill),
            child: Row(
              spacing: Space.one,
              children: [
                for (final one in there)
                  for (var at = 0; at < (isEach ? of(one) : 1); at++)
                    Expanded(
                      flex: isEach ? 1 : of(one),
                      child: switch (hueOfGoal(codeOf(one['state']), context.hues)) {
                        final hue? => ColoredBox(
                          color: hue.hue,
                          child: const SizedBox(height: Space.six),
                        ),
                        _ => const Hatched(child: SizedBox(height: Space.six)),
                      },
                    ),
              ],
            ),
          ),
        ),
        ProseText(_t(context, 'results', {'of': ?resultsSaid(context, results)})),
      ],
    );
  }
}

/// `Behind 3, On track 1`, or null where there is none.
String? resultsSaid(BuildContext context, Object? results) => listed(context, [
  for (final one in rowsOf(results))
    if ((shareOf(one['count']) ?? 0) > 0)
      '${codeSaid(context, one['state'])} ${isolated(countOf(context, one['count']))}',
]);

/// The plan in force on black, and what waits for this reader on lime.
class PlansLead extends StatelessWidget {
  const PlansLead(this.plans, {super.key, required this.desk});

  final List<Json> plans;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    // The list under it says that there are none.
    if (plans.isEmpty) return const SizedBox.shrink();
    final force = plans.where((one) => codeOf(one['state']) == 'in_force').firstOrNull;
    final waiting = [
      for (final one in plans) ...[
        if (one['waiting_version'] case final version? when desk.mayApprove)
          (
            one,
            _t(context, 'waits', {'n': isolated('$version')}),
            '/strategy/plans/${one['id']}?version=$version',
          ),
        if (one['has_open_review'] == true && (desk.mayPrepare || desk.mayApprove))
          (one, _t(context, 'review'), '/strategy/plans/${one['id']}?tab=reviews'),
      ],
    ];
    Widget lead([Cuts? grip]) => _InForce(force, desk: desk, grip: grip);
    Widget waits([Cuts? grip]) => Matters(
      [
        for (final (one, what, link) in waiting)
          Matter(key: link, what: what, kind: asSaid(one['name']), onOpen: desk.tap(context, link)),
      ],
      title: Strings.of(context)('strategy.phone.plans.waits'),
      emptySays: '',
      grip: grip,
    );

    return waiting.isEmpty
        ? lead()
        : Gripping.isFor(context)
        ? Gripping(above: lead, below: waits, share: 0.4)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(), waits()],
          );
  }
}

class _InForce extends StatelessWidget {
  const _InForce(this.plan, {required this.desk, this.grip});

  /// Null where none is in force.
  final Json? plan;
  final PlansDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final plan = this.plan;
    final shown = mapOf(plan?['shown']);
    final open = plan == null ? null : desk.tap(context, '/strategy/plans/${plan['id']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('strategy.phone.plans.force'),
      onOpen: open == null ? null : (_) => open(),
      openSays: say(context, 'toPlan'),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.two),
      child: Builder(
        builder: (context) => plan == null
            ? LargeSentence(
                strings('strategy.phone.plans.notInForce'),
                style: context.type.headlineSmall,
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  LargeSentence(asSaid(plan['name']) ?? '', style: context.type.headlineMedium),
                  ResultsRun(rowsOf(plan['results'])),
                  if (asSaid(shown['summary']) case final what?)
                    ProseText(what, style: context.type.bodySmall),
                ],
              ),
      ),
    );
  }
}

/// All plans of the list along one time.
class PlansInTime extends StatelessWidget {
  const PlansInTime(this.plans, {super.key, required this.desk});

  final List<Json> plans;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) => RowPanel(
    children: [for (final one in plans) PlanRow(one, desk: desk, among: plans)],
  );
}

/// In force is teal, being written violet. What was replaced or ended is an outline.
HueStep? hueOfPlan(Object? state, Spectrum hues) => switch (state) {
  'in_force' => hues.teal,
  'draft' => hues.violet,
  _ => null,
};

/// A plan as its version in force tells it: its days, how its goals stand, what is late and what waits for somebody.
class PlanRow extends StatelessWidget {
  const PlanRow(this.one, {super.key, required this.desk, this.among});

  final Json one;
  final PlansDesk desk;

  /// The plans whose time it shares.
  final List<Json>? among;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shown = mapOrNull(one['shown']);
    final late = shareOf(one['late']) ?? 0;
    final hue = hueOfPlan(codeOf(one['state']), context.hues);

    return EntryRow(
      name: asSaid(one['name']) ?? '',
      lead: PointLight(hue),
      about: beside(strings, [
        codeSaid(context, one['state']),
        if (shown != null)
          if (lasts(context, shown['starts_on'], shown['ends_on']) case final days?) amidLine(days),
      ]),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/plans/${one['id']}'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          PlanSpan(one, among: among ?? [one], hue: hue),
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            children: [
              if (late > 0) NewsMark(sayMany(context, 'list.late', late), news: News.critical),
              if (one['waiting_version'] case final version?)
                NewsMark(_t(context, 'waits', {'n': isolated('$version')}), news: News.watch),
              if (one['has_open_review'] == true) NewsMark(_t(context, 'review'), news: News.watch),
              if ((shareOf(one['drafts']) ?? 0) > 0 && one['version_in_force'] != null)
                NewsMark(_t(context, 'draft')),
            ],
          ),
          if (shown != null)
            PageNote(
              beside(strings, [
                personOf(shown['owner']) ?? _t(context, 'noOwner'),
                ?listed(context, [
                  for (final code in listOf(shown['countries'])) placeCalled(context, code),
                ]),
                sayMany(context, 'list.objectives', shown['objectives']),
                sayMany(context, 'list.initiatives', shown['initiatives']),
                if (shown['budget'] == null)
                  _t(context, 'budgetWithheld')
                else if (listed(context, sumsOf(shown['budget'])) case final all?)
                  _t(context, 'budget', {'sums': all}),
              ]),
            ),
          if (codeOf(one['state']) != 'in_force')
            if (resultsSaid(context, one['results']) case final all?)
              PageNote(_t(context, 'results', {'of': all})),
          if (asSaid(mapOf(one['instead_of'])['name']) case final name?)
            PageNote(_t(context, 'insteadOf', {'name': name})),
        ],
      ),
    );
  }
}
