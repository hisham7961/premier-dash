/// What a plan is seen by first: its name and what it is for over all its key results, one standing column each with the
/// place it should have reached by now, and what waits for this reader.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show ActBar;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart' show SaidLines;
import '../parts/words.dart' show beside;
import 'goals_part.dart';
import 'plan_acts.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'top.$key', args);

/// A plan that is over is over whatever version is shown. Otherwise the version says how it stands, where that is not how the
/// plan does.
bool _saysThePlan(Json plan) =>
    const {'ended', 'replaced'}.contains(codeOf(plan['state'])) ||
    codeOf(mapOf(plan['version'])['state']) == codeOf(plan['state']);

class PlanLead extends StatelessWidget {
  const PlanLead(this.plan, {super.key, required this.card, this.grip});

  final Json plan;

  /// Asks for how the goals of the version stand.
  final Future<Json> Function() card;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final isThePlan = _saysThePlan(plan);
    final planIs = _t(context, 'planIs', {'state': codeSaid(context, plan['state'])});

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isThePlan
          ? planIs
          : _t(context, 'versionIs', {'state': codeSaid(context, version['state'])}),
      about: beside(Strings.of(context), [
        _t(context, 'version', {'n': isolated('${version['version']}')}),
        if (!isThePlan) planIs,
      ]),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.two),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            LargeSentence(asSaid(version['name']) ?? '', style: context.type.headlineMedium),
            ProseText(
              asSaid(version['summary']) ?? say(context, 'frame.notWritten'),
              style: context.type.bodySmall,
            ),
            // Where none is written the panel of the goals says so, and what is in the way does.
            if (rowsOf(version['objectives']).isNotEmpty)
              Later<Json>(
                beside: plan,
                load: card,
                failed: (context, missed) => missed,
                refused: (context) => ProseText(
                  Strings.of(context)('strategy.phone.plan.noResults'),
                  style: context.type.bodySmall,
                ),
                builder: (context, found) => found == null
                    ? const Shape(height: ResultsStanding.high + 70, radius: Corner.inner)
                    : _Results(found),
              ),
          ],
        ),
      ),
    );
  }
}

class _Results extends StatelessWidget {
  const _Results(this.card);

  final Json card;

  @override
  Widget build(BuildContext context) {
    final lines = goalsInOrder(rowsOf(card['lines']));

    return lines.isEmpty
        ? ProseText(
            isWithheld(card['withheld']) ? withheldNote(context) : say(context, 'goals.noResults'),
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ResultsStanding(lines),
              if (isWithheld(card['withheld'])) PageNote(withheldNote(context)),
            ],
          );
  }
}

/// Every key result as a column that is as full as it has come, with a line where it should be by now. The finger goes
/// from one to the next; before that the one farthest behind is read.
class ResultsStanding extends StatefulWidget {
  const ResultsStanding(this.lines, {super.key});

  /// In the order they are read: what is late first.
  final List<Json> lines;

  static const double high = 120;

  @override
  State<ResultsStanding> createState() => _ResultsStandingState();
}

class _ResultsStandingState extends State<ResultsStanding> {
  int? _pressed;

  @override
  Widget build(BuildContext context) {
    final lines = widget.lines;
    final far = farthestBehind(lines);
    final at = (_pressed ?? (far == null ? 0 : lines.indexOf(far))).clamp(0, lines.length - 1);
    final isTurned = Directionality.of(context) == TextDirection.rtl;
    // A finger counts from the left, and the columns stand the way the page is read.
    int turned(int place) => isTurned ? lines.length - 1 - place : place;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Semantics(
          container: true,
          label: listed(context, [
            for (final one in lines)
              beside(Strings.of(context), [
                asSaid(one['name']) ?? '',
                codeSaid(context, one['state']),
                ?percentOf(context, one),
              ]),
          ]),
          child: Finger(
            count: lines.length,
            chosen: turned(at),
            onChoose: (place) => setState(() => _pressed = turned(place)),
            child: ExcludeSemantics(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: lines.length > 8 ? Space.one : Space.two,
                children: [
                  for (final (place, one) in lines.indexed)
                    Expanded(
                      child: _Standing(
                        one,
                        // Under a certain width a figure over each is no longer read.
                        withFigure: lines.length < 7,
                        isRead: place == at,
                        isBehind: _pressed != null && place != at,
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
        _read(context, lines[at]),
      ],
    );
  }

  Widget _read(BuildContext context, Json line) => Semantics(
    liveRegion: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(asSaid(line['name']) ?? '', style: context.type.titleSmall),
        ProseText(
          beside(Strings.of(context), [
            codeSaid(context, line['state']),
            '${say(context, 'goals.actual')} ${figureOf(line['actual'], line) ?? notKnown(context)}',
            '${say(context, 'goals.target')} ${amountOf(line['target'], line) ?? notKnown(context)}',
          ]),
          style: context.type.bodySmall,
        ),
        const SizedBox(height: Space.two),
        const KeyOfWay(isAcross: true),
      ],
    ),
  );
}

class _Standing extends StatelessWidget {
  const _Standing(
    this.line, {
    required this.withFigure,
    required this.isRead,
    required this.isBehind,
  });

  final Json line;
  final bool withFigure;

  /// Its name stands under the drawing.
  final bool isRead;

  /// Another one is looked at.
  final bool isBehind;

  @override
  Widget build(BuildContext context) {
    final way = wayOfGoal(line);
    final hue = (hueOfGoal(codeOf(line['state']), context.hues) ?? context.hues.teal).hue;
    final now = way?.now?.clamp(0, 1).toDouble();
    final due = way?.due?.clamp(0, 1).toDouble();
    const high = ResultsStanding.high;

    return Column(
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        if (withFigure)
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(percentOf(context, line) ?? '', style: context.type.labelLarge),
          ),
        SizedBox(
          height: high,
          width: double.infinity,
          child: ClipRRect(
            borderRadius: BorderRadius.circular(Corner.small),
            child: now == null
                ? const Hatched()
                : ColoredBox(
                    color: context.hues.track,
                    child: Stack(
                      children: [
                        Positioned(
                          left: 0,
                          right: 0,
                          bottom: 0,
                          height: (now * high).clamp(Space.one, high),
                          child: ColoredBox(color: isBehind ? hue.withValues(alpha: 0.45) : hue),
                        ),
                        if (due != null)
                          Positioned(
                            left: 0,
                            right: 0,
                            bottom: (due * high - 1.5).clamp(0, high - 3),
                            height: 3,
                            child: ColoredBox(color: context.shades.text),
                          ),
                      ],
                    ),
                  ),
          ),
        ),
        Container(
          height: Space.one,
          width: Space.five,
          decoration: BoxDecoration(
            color: isRead ? context.shades.text : null,
            borderRadius: BorderRadius.circular(Corner.pill),
          ),
        ),
      ],
    );
  }
}

/// How far a key result has come, or null where nobody can say or it went the other way.
String? percentOf(BuildContext context, Json line) => GoalRow.percentOf(context, line);

/// What this reader can do now with the plan as it is shown, and what a yes would change. Null where nothing waits.
Widget Function([Cuts? grip])? nextOf(
  BuildContext context,
  ShownPlan shown, {
  required ValueChanged<String> onPart,
}) {
  final plan = shown.plan;
  final version = mapOf(plan['version']);
  final state = codeOf(version['state']);
  final desk = shown.desk;
  final waiting = (plan['waiting_version'] as num?)?.toInt();
  final force = (plan['version_in_force'] as num?)?.toInt();
  final number = shownOf(plan);

  if (state == 'waiting' || state == 'draft') return ([grip]) => _Answer(shown, grip: grip);
  if (waiting != null && waiting != number) {
    final its = rowsOf(plan['versions']).where((one) => one['version'] == waiting).firstOrNull;

    return ([grip]) => _Leads(
      say(context, 'list.waits', {'n': isolated('$waiting')}),
      isTheirs: desk.mayApprove,
      sentence: asSaid(its?['because']),
      under: _made(context, its),
      act: _t(context, 'toWaiting'),
      onPressed: () => shown.onShow(waiting),
      grip: grip,
    );
  }
  if (number != force && force != null) {
    return ([grip]) => _Leads(
      _t(context, 'versionIs', {'state': codeSaid(context, version['state'])}),
      isTheirs: false,
      sentence: asSaid(version['because']),
      under: null,
      act: _t(context, 'toForce'),
      onPressed: () => shown.onShow(force),
      grip: grip,
    );
  }
  if (plan['has_open_review'] == true && (desk.mayPrepare || desk.mayApprove)) {
    return ([grip]) => _Leads(
      say(context, 'list.review'),
      isTheirs: true,
      act: Strings.of(context)('strategy.phone.plan.readReview'),
      onPressed: () => onPart('reviews'),
      grip: grip,
    );
  }

  return null;
}

/// By whom and when a version was written.
String? _made(BuildContext context, Json? one) {
  final at = moment(context, one?['made_at']);

  return switch (asSaid(one?['made_by'])) {
    final name? => atStart(_t(context, 'madeBy', {'name': name, 'at': isolated(at ?? '')})),
    null => at == null ? null : isolated(at),
  };
}

/// Something that waits elsewhere, and the one press that leads there.
class _Leads extends StatelessWidget {
  const _Leads(
    this.title, {
    required this.isTheirs,
    required this.act,
    required this.onPressed,
    this.sentence,
    this.under,
    this.grip,
  });

  final String title;

  /// This reader can do something about it.
  final bool isTheirs;
  final String? sentence;
  final String? under;
  final String act;
  final VoidCallback onPressed;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: isTheirs ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Text(title, style: context.type.titleMedium)),
          if (sentence case final said?) LargeSentence(said, style: context.type.headlineSmall),
          if (under case final said?) ProseText(said, style: context.type.bodySmall),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              act,
              kind: isTheirs ? ActKind.main : ActKind.usual,
              after: Signs.goOn,
              onPressed: onPressed,
            ),
          ),
        ],
      ),
    ),
  );
}

/// The version on the screen is not in force yet: what it would change, and the answer or the step that is this reader's.
class _Answer extends StatelessWidget {
  const _Answer(this.shown, {this.grip});

  final ShownPlan shown;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(shown.plan['version']);
    final may = mapOf(version['may']);
    final desk = shown.desk;
    final state = codeOf(version['state']);
    final acts = shown.acts(context);
    final isHeld = rowsOf(version['open']).any((one) => one['is_in_the_way'] == true);
    final first = acts.yes ?? (isHeld ? null : acts.submit);
    final number = shownOf(shown.plan);

    return Tile(
      rank: first == null ? Rank.usual : Rank.signal,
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
                state == 'waiting'
                    ? say(context, 'list.waits', {'n': isolated('$number')})
                    : Strings.of(context)('strategy.phone.plan.draft'),
                style: context.type.titleMedium,
              ),
            ),
            if (asSaid(version['because']) case final why?)
              LargeSentence(why, style: context.type.titleLarge),
            if (_made(context, version) case final made?)
              ProseText(made, style: context.type.bodySmall),
            ..._changes(context),
            if (may['answer'] == true && may['is_among_its_writers'] == true && !desk.isOwner)
              ProseText(_t(context, 'oneOfTheWriters')),
            if (state == 'waiting' && desk.mayApprove && version['digest'] == null)
              ProseText(_t(context, 'cannotSeeAll')),
            if (acts.yes != null || acts.refuse != null)
              // Both ways are of the same size: saying no is as good an answer.
              ActBar(isEven: true, first: acts.yes, others: [?acts.refuse]),
            if (acts.submit case final submit?)
              ActBar(isEven: true, first: isHeld ? null : submit, others: [if (isHeld) submit]),
            if (may['write'] == true)
              ProseText(say(context, 'frame.writtenOnTheWeb'), style: context.type.bodySmall),
            if (acts.withdraw ?? acts.leave case final back?) ActBar(firm: false, first: back),
          ],
        ),
      ),
    );
  }

  /// What a yes would do to the goals: what each was in the version in force, and what it is in this one.
  List<Widget> _changes(BuildContext context) {
    final from = besideOf(shown.plan);
    final easier = shown.easier;

    return [
      if (easier.isNotEmpty) ...[
        Text(_t(context, 'easier'), style: context.type.titleSmall),
        for (final one in easier)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              ProseText(asSaid(one['name']) ?? ''),
              Pairs([
                for (final (number, side) in [(from, 'was'), (shownOf(shown.plan), 'now')])
                  (
                    _t(context, 'version', {'n': isolated('$number')}),
                    shown.goal(context, one['key'], one[side]),
                  ),
              ]),
            ],
          ),
      ],
      if (shown.otherwise.isNotEmpty)
        SaidLines([
          for (final one in shown.otherwise) shown.otherwiseSaid(context, one),
        ], title: _t(context, 'otherwise')),
      if (shown.difference?['withheld'] == true) ProseText(_t(context, 'differenceWithheld')),
      if (shown.isUnread) ProseText(_t(context, 'differenceUnread')),
    ];
  }
}

/// The light of a version: the one in force is teal, the one that waits lime, a draft violet, and the rest an outline.
class VersionLight extends StatelessWidget {
  const VersionLight(this.state, {super.key});

  final Object? state;

  @override
  Widget build(BuildContext context) => PointLight(switch (state) {
    'in_force' => context.hues.teal,
    'waiting' => context.hues.lime,
    'draft' => context.hues.violet,
    _ => null,
  });
}
