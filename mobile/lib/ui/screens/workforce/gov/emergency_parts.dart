/// What the page of stopping is made of: whom a stop reaches, drawn as one ground inside the other, and what rests now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show Acts, RefusalNote, formatsOf;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid, sizeOf;
import '../parts/faced_row.dart' show UsualLine, usualOf;
import '../parts/moments.dart' show momentOf;
import '../parts/said_mark.dart';
import '../parts/states.dart';
import 'gov_words.dart';

/// One thing that can be put to rest, and everything a stop of it reaches lies inside it.
typedef StopReach = ({
  String name,
  bool isOffice,

  /// What it reaches, or why there is nothing to stop in it.
  String? says,

  /// One of several is chosen first: the whole head of the ground opens the choice.
  bool isChoice,
  List<({PageAct act, bool harms})> acts,

  /// What of it rests now, by name.
  List<String> rests,
});

/// "What should stop?", answered by pressing the ground that holds it: every office, this one, a department of it, one
/// employee, one piece of work. The further in, the less stands still.
class WhatToStop extends StatefulWidget {
  const WhatToStop({super.key, required this.reaches, this.beside, this.grip});

  /// From the widest to the narrowest.
  final List<StopReach> reaches;

  /// What costs money, which runs across all of them and lies in none.
  final StopReach? beside;
  final Cuts? grip;

  @override
  State<WhatToStop> createState() => _WhatToStopState();
}

class _WhatToStopState extends State<WhatToStop> with Acts {
  /// The sheet is opened from the page and not from the black piece, whose ink it would take.
  VoidCallback? _press(PageAct one) => busy ? null : () => act(() => one.form!(context));

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        String t(String key) => govSay(Strings.of(context), 'emergency.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              header: true,
              child: Text(t('putLead'), style: FigureSize.head.words(context)),
            ),
            if (refusals.isNotEmpty) RefusalNote(refusals),
            if (widget.reaches.isNotEmpty) _ground(context, widget.reaches),
            // Where no ground is the office's, what costs money stands under those there are.
            if (widget.beside case final one? when !widget.reaches.any((its) => its.isOffice))
              _across(context, one),
            ConstrainedBox(
              constraints: BoxConstraints(minHeight: widget.grip?.bottomEnd?.height ?? 0),
              child: Padding(
                // It keeps to its side of what grips in.
                padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
                child: Text(
                  t('putNote'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
            ),
          ],
        );
      },
    ),
  );

  /// It runs across everybody in the office, so it is an outline and no ground.
  Widget _across(BuildContext context, StopReach one) => DecoratedBox(
    decoration: bead(context, null, corner: Corner.inner, edge: context.shades.text3),
    child: Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(Space.three, Space.two, Space.two, Space.two),
      child: _head(context, one),
    ),
  );

  /// The ground of the first, with the grounds of all it holds inside it. Each lies over the one around it, so that the
  /// innermost is the lightest.
  Widget _ground(BuildContext context, List<StopReach> those) => DecoratedBox(
    decoration: bead(
      context,
      context.shades.text.withValues(alpha: those.length == widget.reaches.length ? 0.09 : 0.05),
      corner: Corner.inner,
    ),
    child: Padding(
      padding: const EdgeInsets.all(Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(Space.two, Space.one, 0, 0),
            child: _head(context, those.first),
          ),
          if (those.length > 1) _ground(context, those.sublist(1)),
          if (widget.beside case final one? when those.first.isOffice) _across(context, one),
        ],
      ),
    ),
  );

  Widget _head(BuildContext context, StopReach one) {
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(one.name, style: context.type.titleMedium),
        if (one.says case final says? when says.isNotEmpty)
          Text(says, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        if (one.rests.isNotEmpty)
          Wrap(
            spacing: Space.one,
            runSpacing: Space.one,
            children: [for (final name in one.rests) _Resting(name)],
          ),
      ],
    );
    if (one.isChoice) {
      if (one.acts.isEmpty) return words;
      final press = _press(one.acts.single.act);

      return GestureDetector(
        behavior: HitTestBehavior.opaque,
        excludeFromSemantics: true,
        onTap: press,
        child: Row(
          spacing: Space.two,
          children: [
            Expanded(child: words),
            RoundAct(Signs.pause, says: one.acts.single.act.label, onPressed: press),
          ],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        words,
        if (one.acts.isNotEmpty)
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              for (final (:act, :harms) in one.acts)
                Act(act.label, harms: harms, onPressed: _press(act)),
            ],
          ),
      ],
    );
  }
}

/// Something that rests, on the ground it lies in.
class _Resting extends StatelessWidget {
  const _Resting(this.name);

  final String name;

  @override
  Widget build(BuildContext context) {
    final amber = context.hues.amber;

    return Semantics(
      label: '$name: ${markOf(Strings.of(context), 'hold', 'rests').words}',
      excludeSemantics: true,
      child: DecoratedBox(
        decoration: bead(context, amber.hue, corner: Corner.small),
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(Space.two, 2, Space.two, 2),
          child: Text.rich(
            TextSpan(
              children: [
                WidgetSpan(
                  alignment: PlaceholderAlignment.middle,
                  child: Padding(
                    padding: const EdgeInsetsDirectional.only(end: Space.one),
                    child: Icon(Signs.pause, size: 14, color: amber.on),
                  ),
                ),
                TextSpan(text: name),
              ],
            ),
            style: context.type.bodySmall?.copyWith(color: amber.on),
          ),
        ),
      ),
    );
  }
}

/// What rests now, on amber, each with its way back to work; on teal that nothing does.
class RestsNow extends StatelessWidget {
  const RestsNow(
    this.standing, {
    super.key,
    required this.tap,
    required this.lift,
    this.whoLifts,
    this.grip,
  });

  final List<Json> standing;

  /// Who may lift a pause, and who a stop. Null for a reader who can set neither.
  final String? whoLifts;
  final VoidCallback? Function(String link) tap;
  final PageAct? Function(Json hold) lift;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: standing.isEmpty ? (hues) => hues.teal : (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final head = Headline(govSay(strings, 'emergency.standing'));
        final usual = usualOf([for (final one in standing) HoldRow.standing(strings, one)]);

        // Who else lifts it, where that is the same of each of several and this reader lifts none.
        final elsewhere = {
          for (final one in standing) lift(one) == null ? HoldRow.whoElse(strings, one) : null,
        };
        final others = standing.length > 1 && elsewhere.length == 1 ? elsewhere.single : null;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (standing.isEmpty)
              Text(
                govSay(strings, 'emergency.nothingRests'),
                style: FigureSize.head.words(context),
              ),
            for (final one in standing)
              HoldRow(
                one,
                tap: tap,
                lift: lift(one),
                usual: usual,
                isLiftToldBelow: others != null,
              ),
            if (usual != null) UsualLine([usual]),
            for (final words in {?others, ?whoLifts})
              Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          ],
        );
      },
    ),
  );
}

/// Something that was put to rest: what it is and why, whether it was only asked for or has come to rest, what still runs,
/// what is held for it, by whom, and how it was let go on.
class HoldRow extends StatefulWidget {
  const HoldRow(
    this.hold, {
    super.key,
    required this.tap,
    this.lift,
    this.usual,
    this.isLiftToldBelow = false,
  });

  final Json hold;
  final VoidCallback? Function(String link) tap;
  final PageAct? lift;

  /// That somebody else lets it go on holds for every row around it, and is said once under them.
  final bool isLiftToldBelow;

  /// What most of the rows around it say of how they rest. It is said once under them.
  final String? usual;

  /// How it rests: for a while or until somebody who governs lifts it, and whether it has come to rest.
  static String standing(Strings strings, Json hold) => [
    nameIn(strings, hold['kind']) ?? '',
    markOf(strings, 'hold', hold['state']).words,
  ].join(strings.isArabic ? '، ' : ', ');

  /// Who lets it go on, for a reader who does not. Null once it has gone on.
  static String? whoElse(Strings strings, Json hold) => hold['state'] == 'lifted'
      ? null
      : govSay(
          strings,
          hold['office_id'] == null
              ? 'hold.liftedElsewhere'
              : hold['lifting_takes_a_reason'] == true
              ? 'hold.liftedByWhoGoverns'
              : 'hold.liftedByOthers',
        );

  @override
  State<HoldRow> createState() => _HoldRowState();
}

class _HoldRowState extends State<HoldRow> with Acts {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hold = widget.hold;
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'hold.$key', args);
    final about = mapOrNull(hold['about']);
    final still = hold['still_running'] as int? ?? 0;
    final held = mapOf(hold['in_flight']);
    final standing = HoldRow.standing(strings, hold);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    String when(Object? at) => formatsOf(context).momentInList(at as String?);
    String? signed(String key, Object? who, Object? at) => at == null
        ? null
        : t(who == null ? '${key}Nobody' : key, {'name': signedBy(strings, who), 'when': when(at)});
    final scope = nameIn(strings, hold['scope']) ?? '';
    final name = about == null
        ? scope
        : isolated(nameIn(strings, about) ?? t('number', {'n': '${about['id']}'}));
    final open = switch (about?['to']) {
      final String to => widget.tap(to),
      _ => null,
    };
    final act = widget.lift;
    final lines = [
      if (standing != widget.usual) standing,
      if (still > 0)
        strings.plural('workforce.gov.hold.still', still, {'n': countOf(context, still)}),
      if (sizeOf(held['amount']) > 0)
        t('inFlight', {'amount': amountSaid(context, held['amount'], held['currency'])}),
    ];
    final signs = [
      signed('askedBy', hold['asked_by'], hold['asked_at']),
      // Where it came to rest the minute it was asked for, the one moment says both.
      if (hold['confirmed_at'] case final at?
          when momentOf(context, at) != momentOf(context, hold['asked_at']))
        t('confirmed', {'when': when(at)}),
      signed('liftedBy', hold['lifted_by'], hold['lifted_at']),
      if (act == null && !widget.isLiftToldBelow) HoldRow.whoElse(strings, hold),
    ].nonNulls.toList();
    Widget said(String words) => Text(
      isolateFiguresInProse(words),
      textDirection: directionOf(words),
      textAlign: readersEdge(context),
      style: context.type.bodyMedium,
    );
    final title = Text.rich(
      TextSpan(
        children: [
          TextSpan(text: name),
          if (about != null)
            TextSpan(
              text: strings.isArabic ? '، $scope' : ', ${amidLine(scope)}',
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
        ],
      ),
      style: context.type.titleMedium,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (open == null)
          title
        else
          Semantics(
            button: true,
            child: InkWell(
              onTap: open,
              borderRadius: BorderRadius.circular(Corner.small),
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 44),
                child: Row(
                  spacing: Space.two,
                  children: [
                    Expanded(child: title),
                    const Icon(Signs.onward, size: 18),
                  ],
                ),
              ),
            ),
          ),
        for (final line in lines) Text(line, style: context.type.titleSmall),
        for (final key in const ['why', 'lifted_why'])
          if (hold[key] case final String words when words.isNotEmpty) said(words),
        for (final one in signs) Text(one, style: quiet),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        if (act != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: Act(
                act.label,
                sign: Signs.play,
                onPressed: busy ? null : () => this.act(() => act.form!(context)),
              ),
            ),
          ),
      ],
    );
  }
}

/// The one switch each of research on the web, a provider and a model has. Which of them is off says so in its row; that
/// the others run is said once. The only one there is says both.
class TurnRow extends StatefulWidget {
  const TurnRow(this.one, {super.key, required this.turn, this.isAlone = false});

  final Json one;
  final bool isAlone;
  final PageAct turn;

  @override
  State<TurnRow> createState() => _TurnRowState();
}

class _TurnRowState extends State<TurnRow> with Acts {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.one;
    final stopped = mapOrNull(one['stopped']);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final named = nameIn(strings, one);
    final why = stopped?['because'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          spacing: Space.three,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(named ?? nameIn(strings, one['what']) ?? '', style: context.type.titleSmall),
                  if (named != null) Text(nameIn(strings, one['what']) ?? '', style: quiet),
                  if (one['on'] != true || widget.isAlone)
                    StateMark(StateOf.office, one['on'] == true ? 'on' : 'off'),
                  if (stopped != null)
                    Text(
                      govSay(strings, 'emergency.since', {
                        'what': nameIn(strings, stopped['what']) ?? '',
                        'when': momentOf(context, stopped['since']),
                      }),
                      style: quiet,
                    ),
                  if (why is String && why.isNotEmpty)
                    Text(
                      isolateFiguresInProse(why),
                      textDirection: directionOf(why),
                      textAlign: readersEdge(context),
                      style: context.type.bodyMedium,
                    ),
                ],
              ),
            ),
            Act(
              widget.turn.label,
              onPressed: busy ? null : () => act(() => widget.turn.form!(context)),
            ),
          ],
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}
