/// The six questions of a meeting on one black piece: how much each answer holds and how grave it is as a column of
/// lights over its sign, and the one that is open with its points. The next one is a press or a stroke of the thumb
/// away.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart' show ProseText;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'office_parts.dart';

/// Who looks after what, in the order they answer.
const _signs = <String, IconData>{
  'why': Signs.trendUp,
  'today': Signs.stamp,
  'competitors': Signs.flag,
  'opportunities': Signs.idea,
  'plans': Signs.target,
  'missing': Signs.help,
};

/// How grave a point is: acted on, watched, and what is in order. Null is a point nothing is told of here.
HueStep? _hueOf(Object? severity, Spectrum hues) => switch (severity) {
  'critical' => hues.coral,
  'high' => hues.amber,
  'medium' => hues.sky,
  null => null,
  _ => hues.teal,
};

/// The questions before anybody answered: the signs alone.
class QuestionsAhead extends StatelessWidget {
  const QuestionsAhead({super.key});

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [for (final sign in _signs.values) SignMark(sign, hue: (hues) => hues.teal)],
    ),
  );
}

class MeetingAnswers extends StatefulWidget {
  const MeetingAnswers(
    this.meeting, {
    super.key,
    required this.desk,
    required this.over,
    this.grip,
  });

  final Json meeting;
  final OfficeDesk desk;

  /// Whose brief it is over, and since when it is open.
  final Widget over;
  final Cuts? grip;

  @override
  State<MeetingAnswers> createState() => _MeetingAnswersState();
}

class _MeetingAnswersState extends State<MeetingAnswers> {
  int _at = 0;

  List<Json> get _answers => rowsOf(widget.meeting['answers']);

  void _go(int to) {
    if (to < 0 || to >= _answers.length || to == _at) return;
    setState(() => _at = to);
  }

  /// Towards what comes next is where the reading goes to.
  void _stroke(DragEndDetails end) {
    final speed = end.primaryVelocity ?? 0;
    if (speed.abs() < 240) return;
    final isRight = Directionality.of(context) == TextDirection.rtl;
    _go(_at + ((speed < 0) == isRight ? -1 : 1));
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final at = _at.clamp(0, answers.length - 1);
    final notch = widget.grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) => GestureDetector(
          behavior: HitTestBehavior.translucent,
          onHorizontalDragEnd: _stroke,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              widget.over,
              const SizedBox(height: Space.four),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  for (final (index, one) in answers.indexed)
                    Expanded(
                      child: _Column(
                        key: ValueKey('${one['key']}'),
                        one,
                        isChosen: index == at,
                        onTap: () => _go(index),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: Space.four),
              AnimatedSwitcher(
                duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
                layoutBuilder: (now, before) => now ?? const SizedBox.shrink(),
                child: KeyedSubtree(
                  key: ValueKey('answer ${answers[at]['key']}'),
                  child: _Answer(answers[at], meeting: widget.meeting, desk: widget.desk),
                ),
              ),
              Container(
                constraints: BoxConstraints(
                  minHeight: notch == null ? 0 : notch.height + Space.two,
                ),
                alignment: AlignmentDirectional.centerStart,
                padding: EdgeInsetsDirectional.only(
                  top: Space.three,
                  bottom: notch == null ? 0 : Space.three,
                  end: notch?.width ?? 0,
                ),
                child: _Steps(at: at, last: answers.length - 1, onGo: _go),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// How many of its sources the brief heard nothing from, with those whose names are not told.
int _unknownIn(Json notKnown) => [
  for (final key in const ['silent', 'failed', 'lines_with_gaps', 'sources'])
    listOf(notKnown[key]).length + howMany(notKnown['${key}_without_a_name']),
].fold(0, (sum, one) => sum + one);

/// How many points an answer has, the grave ones at the foot and lit, those that stand in the brief alone as outlines,
/// and under them the sign of its question.
class _Column extends StatelessWidget {
  const _Column(this.one, {super.key, required this.isChosen, required this.onTap});

  final Json one;
  final bool isChosen;
  final VoidCallback onTap;

  /// More of them than this say no more than a column that is full.
  static const _most = 14;
  static const _high = 4.0;
  static const _between = 2.0;

  @override
  Widget build(BuildContext context) {
    final facts = rowsOf(one['facts']);
    final waiting = howMany(one['waiting_count']);
    final unknown = _unknownIn(mapOf(one['not_known']));
    final all = facts.length + howMany(one['more']);
    final hues = context.hues;
    final lights = [
      for (final fact in facts) _hueOf(fact['severity'], hues),
      for (var more = 0; more < howMany(one['more']) + unknown; more++) null,
    ].take(_most).toList();

    return Semantics(
      button: true,
      selected: isChosen,
      label: beside(Strings.of(context), [
        sentence(context, one['question']),
        if (unknown > 0)
          say(context, 'brief.notKnown')
        else
          Strings.of(context).plural('strategy.phone.office.points', all),
        if (waiting > 0) say(context, 'waiting.title'),
      ]),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.two,
          children: [
            Column(
              mainAxisSize: MainAxisSize.min,
              verticalDirection: VerticalDirection.up,
              spacing: _between,
              children: [
                for (final hue in lights)
                  Container(
                    width: 26,
                    height: _high,
                    decoration: BoxDecoration(
                      color: hue?.hue,
                      border: hue == null ? Border.all(color: context.shades.text3) : null,
                      borderRadius: BorderRadius.circular(_high),
                    ),
                  ),
              ],
            ),
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: isChosen ? context.shades.text : context.shades.up,
              ),
              child: Icon(
                _signs[one['key']] ?? Signs.talk,
                size: 20,
                color: isChosen ? context.shades.page : context.shades.text,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The question, who answers it out of the brief, what the answer comes to, and its points. No model is needed for it.
class _Answer extends StatelessWidget {
  const _Answer(this.one, {required this.meeting, required this.desk});

  final Json one;
  final Json meeting;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final brief = mapOf(meeting['brief']);
    final said = sentence(context, one['said']);
    final facts = rowsOf(one['facts']);
    final more = howMany(one['more']);
    final isWindow = Sides.window <= MediaQuery.sizeOf(context).width;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          sentence(context, one['voice_name']) ?? '',
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        const SizedBox(height: Space.one),
        Semantics(
          header: true,
          liveRegion: true,
          child: Text(sentence(context, one['question']) ?? '', style: context.type.headlineSmall),
        ),
        if (said != null) ...[
          const SizedBox(height: Space.two),
          ProseText(said, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
        ],
        if (mapOrNull(one['not_known']) case final open?)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: NotKnownNote(open, isPlain: true),
          ),
        if (facts.isNotEmpty) ...[
          const SizedBox(height: Space.two),
          ShortList(
            first: isWindow ? 5 : 2,
            says: Strings.of(context)('statistics.showAll', {'n': '${facts.length}'}),
            [
              for (final fact in facts) _Fact(fact, brief: brief, desk: desk),
              if (more > 0)
                ProseText(sayMany(context, 'office.more', more), style: context.type.bodySmall),
            ],
          ),
        ] else if (more > 0) ...[
          const SizedBox(height: Space.two),
          ProseText(sayMany(context, 'office.more', more), style: context.type.bodySmall),
        ],
      ],
    );
  }
}

/// A point of the answer: how grave it is and its day. It opens where it stands, on what it rests on, what can be made
/// of it and the page it came from.
class _Fact extends StatelessWidget {
  const _Fact(this.fact, {required this.brief, required this.desk});

  final Json fact;
  final Json brief;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = sentence(context, fact['said']) ?? '';
    final (severity, stale) = (fact['severity'], fact['stale']);
    final open = desk.tap(context, fact['link'] as String?);
    final notes = [
      if (mapOrNull(fact['figure']) case final figure?)
        for (final note in figureNotes([('', Metric.from(figure['metric']))], strings, basis: true))
          // The sentence says the figure. What it leaves out is only on what the figure rests.
          if (!said.contains(note.text)) note.text,
    ];

    return FoldRow(
      name: strings.isArabic ? isolateFiguresInProse(said) : said,
      about: beside(strings, [
        // That nothing presses is not said of every point.
        if (severity is String && severity != 'low') strings('strategy.parts.severity.$severity'),
        if (stale == null) dayOf(context, fact['on']),
      ]),
      lead: _Light(_hueOf(severity, context.hues)),
      beneath: stale == null ? null : Freshness(asOf: fact['on'] as String?, stale: stale),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final note in notes) ProseText(note, style: context.type.bodySmall),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: PointActs(
              fact,
              said: said,
              brief: brief,
              desk: desk,
              first: open == null ? null : Act(strings('kit.open'), onPressed: open),
            ),
          ),
        ],
      ),
    );
  }
}

class _Light extends StatelessWidget {
  const _Light(this.hue);

  final HueStep? hue;

  @override
  Widget build(BuildContext context) => Container(
    width: Space.three,
    height: Space.three,
    decoration: BoxDecoration(
      shape: BoxShape.circle,
      color: hue?.hue,
      border: hue == null ? Border.all(color: context.shades.text3) : null,
    ),
  );
}

/// To the question before this one and to the next. Which one this is stands in the row above.
class _Steps extends StatelessWidget {
  const _Steps({required this.at, required this.last, required this.onGo});

  final int at;
  final int last;
  final void Function(int to) onGo;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      RoundAct(
        Signs.back,
        says: Strings.of(context)('strategy.phone.office.before'),
        size: 48,
        onPressed: at == 0 ? null : () => onGo(at - 1),
      ),
      RoundAct(
        Signs.onward,
        says: Strings.of(context)('strategy.phone.office.next'),
        size: 48,
        onPressed: at == last ? null : () => onGo(at + 1),
      ),
    ],
  );
}
