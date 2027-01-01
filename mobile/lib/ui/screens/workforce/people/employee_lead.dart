/// The black pieces an employee's page opens with, one for each of its parts: who it is and what it has in hand, how far
/// it may go by itself, how its work was held against what is measured. And the three it works with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../academy/led_list.dart' show InFoot;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/faced_row.dart' show usualOf;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../quality/quality_words.dart' show measuredSaid;
import 'employee_parts.dart' show LinkTap;
import 'hand_over.dart' show whoIs;
import 'staff_words.dart';
import 'team_now.dart' show theMeasure;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'employee.$key', args);

bool _isCounted(Json one) => one['numerator'] != null && (one['denominator'] as num? ?? 0) > 0;

/// What it has to do itself, and what it has to review for others.
(int, int) handsOf(Json one) =>
    (idOf(one['in_hand'] ?? one['open_orders'] ?? 0), idOf(one['to_review'] ?? 0));

/// Whose part this is, small, on the parts that lead with something else than who it is.
class WhoseHead extends StatelessWidget {
  const WhoseHead(this.one, {super.key, this.end});

  final Json one;
  final Widget? end;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(one);

    return Row(
      spacing: Space.three,
      children: [
        if (who != null) WhoFace(who, isMarked: false),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              NameText(isolated(who?.name(strings) ?? ''), style: context.type.titleMedium),
              Text(
                who?.about(strings, withDepartment: false) ?? '',
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
          ),
        ),
        ?end,
      ],
    );
  }
}

/// Its portrait, how it stands and since when, what it is there for, what it has in hand, and the first measures its
/// work was held against.
class StandingLead extends StatelessWidget {
  const StandingLead(this.one, {super.key, required this.staff, this.grip});

  final Json one;
  final StaffRepository staff;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final who = Somebody.from(one);
        final about = inLanguage(strings, one['about'], one['about_ar']);
        final held = [
          for (final line in rowsOf(one['held_back'])) ?inLanguage(strings, line['en'], line['ar']),
        ];
        final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;
        final face = who == null ? const SizedBox.shrink() : WhoFace(who, size: 104);
        final words = Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            NameText(isolated(who?.name(strings) ?? ''), style: context.type.headlineMedium),
            Text(who?.about(strings) ?? '', style: quiet),
            const SizedBox(height: Space.one),
            StateMark(StateOf.deployment, one['state'], why: whyOf(one)),
            if (one['state_at'] != null) SinceWhen(since: one['state_at']),
          ],
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // Beside large letters the words would have no line of their own.
            if (isLarge) ...[
              Align(alignment: AlignmentDirectional.centerStart, child: face),
              words,
            ] else
              Row(
                spacing: Space.four,
                children: [
                  face,
                  Expanded(child: words),
                ],
              ),
            if (held.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  NewsMark(_t(strings, 'heldBack'), news: News.watch, size: TypeStep.one),
                  for (final line in held) Text(line, style: context.type.bodyMedium),
                ],
              ),
            if (about != null) Text(isolated(about), style: context.type.bodyMedium),
            AsyncSection<({Json? told, bool isMissed})>(
              // Without a number to ask by, the piece stands without what was measured. What is in hand is known without it
              // as well, and stays where it could not be read.
              load: () async {
                final id = int.tryParse('${one['id']}');
                try {
                  return (told: id == null ? null : await staff.performance(id), isMissed: false);
                } on ApiException {
                  return (told: null, isMissed: true);
                }
              },
              beside: one,
              shape: const Shape(height: 148, radius: Corner.small),
              builder: (context, answer) {
                final told = answer.told;
                final measures = [
                  for (final measure in rowsOf(told?['measures']))
                    if (measure['more_is_better'] == true && _isCounted(measure)) measure,
                ];
                final first = theMeasure(measures);

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [
                    _InHand(one, load: mapOf(told?['load'])),
                    if (answer.isMissed)
                      Missed(
                        onAgain: () => context
                            .findAncestorStateOfType<
                              AsyncSectionState<({Json? told, bool isMissed})>
                            >()
                            ?.refresh(),
                      ),
                    if (first != null)
                      HeldLines([
                        first,
                        ...measures.where((measure) => measure['key'] != first['key']).take(3),
                      ]),
                  ],
                );
              },
            ),
            if (one['next_turn'] != null)
              InFoot(
                grip,
                child: Text(
                  '${_t(strings, 'nextTurn')} ${momentInRow(context, one['next_turn'])}',
                  style: quiet,
                ),
              )
            else if (grip != null)
              const SizedBox(height: Space.six),
          ],
        );
      },
    ),
  );
}

/// What it has in hand, and of it only what there is any of: in review, late, stuck.
class _InHand extends StatelessWidget {
  const _InHand(this.one, {required this.load});

  final Json one;

  /// `load` of `GET performance/{id}`, empty where that is not open to the reader.
  final Json load;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (hand, review) = handsOf(one);
    if (hand + review == 0) return Text(_t(strings, 'workNone'), style: context.type.titleMedium);

    final counts = Wrap(
      spacing: Space.six,
      runSpacing: Space.three,
      children: [
        for (final (key, many) in [
          if (hand > 0) ('load.open', hand),
          if (review > 0) ('person.carries.to_review', review),
          for (final key in const ['load.in_review', 'load.late', 'load.stuck'])
            if (idOf(load[key.substring(5)] ?? 0) case final many when many > 0) (key, many),
        ])
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  peopleSay(strings, key),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                Text(
                  '$many',
                  style: FigureSize.head
                      .style(context)
                      .copyWith(
                        color: const {'load.late', 'load.stuck'}.contains(key)
                            ? context.hues.coral.ink
                            : null,
                      ),
                ),
              ],
            ),
          ),
      ],
    );

    return hand > 0
        ? counts
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              counts,
              Text(
                _t(strings, 'workNone'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
          );
  }
}

/// Measures under one another: what each is, how many held of how many, and a disc for each of them while they are few
/// enough to be counted by eye.
class HeldLines extends StatelessWidget {
  const HeldLines(this.measures, {super.key});

  final List<Json> measures;

  /// So many discs are told apart at a glance.
  static const _most = 8;
  static const double _drawn = 90;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [for (final one in measures) _line(context, one)],
  );

  Widget _line(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final teal = context.hues.teal.hue;
    final said = Text(
      measuredSaid(context, one) ?? _t(strings, 'unknown'),
      style: context.type.titleSmall,
    );
    final (held, all) = (one['numerator'] as num? ?? 0, one['denominator'] as num? ?? 0);
    // Of what is better when there is less of it a full row would be read the wrong way.
    final isDrawn = _isCounted(one) && one['more_is_better'] == true;

    final name = Text(
      inLanguage(strings, one['name'], one['name_ar']) ?? '',
      style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
    );
    final drawn = !isDrawn
        ? null
        : ExcludeSemantics(
            child: SizedBox(
              width: _drawn,
              child: all <= _most
                  ? Row(
                      spacing: Space.one,
                      children: [
                        for (var n = 0; n < all; n++) CountedDisc(teal, isWhole: n < held, size: 8),
                      ],
                    )
                  : ProgressBar(
                      percent: held / all * 100,
                      height: 8,
                      showsTheWhole: true,
                      tone: teal,
                    ),
            ),
          );
    // With large letters what is measured has the line to itself, or its words would break inside.
    if (MediaQuery.textScalerOf(context).scale(10) > 12) {
      return MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            name,
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                ?drawn,
                Flexible(child: said),
              ],
            ),
          ],
        ),
      );
    }

    return MergeSemantics(
      child: Row(
        spacing: Space.three,
        children: [
          Expanded(child: name),
          ?drawn,
          ConstrainedBox(
            // Room for "40 of 40", so that what is drawn begins at one edge in every line.
            constraints: BoxConstraints(minWidth: MediaQuery.textScalerOf(context).scale(72)),
            child: Align(alignment: AlignmentDirectional.centerEnd, widthFactor: 1, child: said),
          ),
        ],
      ),
    );
  }
}

/// Who leads it, who reviews its work and who answers for it: whoever does two of these stands here once.
class WorksWith extends StatelessWidget {
  const WorksWith(this.one, {super.key, required this.tap, this.grip});

  final Json one;
  final LinkTap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.orchid,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(_t(strings, 'withWhom'));
        final does = <String?, List<String>>{};
        for (final line in const ['manager', 'reviewer', 'responsible']) {
          (does[whoIs(one[line])] ??= []).add(line);
        }
        final isOut = mapOrNull(one['responsible'])?['reaches_the_office'] == false;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            for (final MapEntry(key: who, value: lines) in does.entries)
              _line(context, strings, who == null ? null : mapOrNull(one[lines.first]), [
                for (final line in lines) _t(strings, line),
              ], isOut: isOut && lines.contains('responsible')),
          ],
        );
      },
    ),
  );

  Widget _line(
    BuildContext context,
    Strings strings,
    Json? said,
    List<String> does, {
    required bool isOut,
  }) {
    final who = Somebody.from(said);
    final open = who == null ? null : tap(who.to);
    final row = RowTouch(
      onTap: open,
      child: Row(
        spacing: Space.three,
        children: [
          if (who == null) const SignMark(Signs.people) else WhoFace(who, size: 44),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(does.join(strings.isArabic ? '، ' : ', '), style: context.type.bodySmall),
                NameText(
                  isolated(who?.name(strings) ?? strings('workforce.parts.nobody')),
                  style: context.type.titleMedium,
                ),
                if (who != null) Text(who.about(strings), style: context.type.bodySmall),
                if (isOut)
                  Text(peopleSay(strings, 'person.noReach'), style: context.type.titleSmall),
              ],
            ),
          ),
        ],
      ),
    );

    return MergeSemantics(child: open == null ? row : Semantics(button: true, child: row));
  }
}

/// How far it may go by itself: the four steps under one another, each with what it adds, those it has reached whole.
class LevelLead extends StatelessWidget {
  const LevelLead(this.one, {super.key, required this.level, this.grip});

  final Json one;
  final Object? level;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final reached = level is int ? level! as int : 0;
        String told(String key) => strings('workforce.parts.level.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            WhoseHead(one),
            Text(
              const {1, 2, 3, 4}.contains(level) ? told('names.$level') : told('unknown'),
              style: context.type.headlineMedium,
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                for (var step = 1; step <= 4; step++)
                  MergeSemantics(
                    child: Semantics(
                      checked: step <= reached,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: Space.three,
                        children: [
                          Padding(
                            padding: const EdgeInsets.only(top: 3),
                            child: CountedDisc(
                              step <= reached ? context.hues.sky.hue : context.shades.text3,
                              isWhole: step <= reached,
                              size: 16,
                            ),
                          ),
                          Expanded(
                            child: Text(
                              told('means.$step'),
                              style: context.type.bodyMedium?.copyWith(
                                color: step <= reached ? null : context.shades.text3,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
            if (grip != null) AboveGrip(grip),
          ],
        );
      },
    ),
  );
}

/// All that is measured of its work, what is not judged yet folded with its reasons. Where it is closed to the reader
/// there is nothing here, and nothing said about it.
class HeldLead extends StatelessWidget {
  const HeldLead(this.one, {super.key, required this.staff, required this.tap});

  final Json one;
  final StaffRepository staff;
  final LinkTap tap;

  @override
  Widget build(BuildContext context) => AsyncSection<Json?>(
    title: _t(Strings.of(context), 'performance'),
    load: () => staff.performance(idOf(one['id'])),
    builder: (context, told) => told == null
        ? const SizedBox.shrink()
        : Tile(
            rank: Rank.lead,
            child: Builder(builder: (context) => _lead(context, rowsOf(told['measures']))),
          ),
  );

  Widget _lead(BuildContext context, List<Json> measures) {
    final strings = Strings.of(context);
    String? whyOfOne(Json one) => switch (mapOrNull(one['why']) ?? mapOrNull(one['state'])) {
      final said? => inLanguage(strings, said['en'], said['ar']),
      null => null,
    };
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final known = [
      for (final one in measures)
        if (measuredSaid(context, one) != null) one,
    ];
    final open = [
      for (final one in measures)
        if (measuredSaid(context, one) == null) one,
    ];
    final usual = usualOf([for (final one in known) whyOfOne(one)]);
    final others = {
      for (final one in known)
        if (whyOfOne(one) case final why? when why != usual)
          '${inLanguage(strings, one['name'], one['name_ar'])}: $why',
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        WhoseHead(one),
        Text(_t(strings, 'performance'), style: context.type.titleLarge),
        if (known.isEmpty)
          Text(_t(strings, 'performanceNone'), style: context.type.bodyMedium)
        else
          HeldLines(known),
        if (usual != null || others.isNotEmpty) Text([?usual, ...others].join('\n'), style: quiet),
        if (open.isNotEmpty)
          FoldRow(
            name: _t(strings, 'unknown'),
            figureText: '${open.length}',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                for (final one in open)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        inLanguage(strings, one['name'], one['name_ar']) ?? '',
                        style: context.type.bodyMedium,
                      ),
                      if (whyOfOne(one) case final why?) Text(why, style: quiet),
                    ],
                  ),
              ],
            ),
          ),
        if (tap('/workforce/performance/${one['id']}') case final all?)
          WordLink.on(_t(strings, 'performanceAll'), onPressed: all),
      ],
    );
  }
}
