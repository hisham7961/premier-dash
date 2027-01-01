/// The piece a brief is led by: the figures of its days over their course, or how many points it has and how grave
/// they are, or the one thing it was written for. And what can be made of the brief as a whole.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart' show ProseText;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct, settledOn;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'brief_points.dart';
import 'brief_work.dart';
import 'office_parts.dart';

/// A figure a brief tells of the business, taken apart into its name, the figure and what is said of it after that.
class BriefFigure {
  const BriefFigure(this.fact, this.name, this.metric, this.says);

  final Json fact;
  final String? name;
  final Metric metric;
  final String says;

  String? get id => mapOf(fact['figure'])['id'] as String?;
}

List<BriefFigure> figuresOf(BuildContext context, Json brief) => [
  for (final fact in pointsIn(brief))
    if (mapOrNull(mapOrNull(fact['figure'])?['metric']) case final metric?)
      _apart(fact, Metric.from(metric), sentence(context, fact['said']) ?? ''),
];

BriefFigure _apart(Json fact, Metric metric, String said) {
  final after = metric.currency == null ? r'\d' : RegExp.escape(metric.currency!);
  final found = RegExp('^([^:]+): .*?$after[,،]\\s*(.+)\$', unicode: true).firstMatch(said);

  return BriefFigure(fact, found?.group(1), metric, found?.group(2) ?? said);
}

List<Json> pointsIn(Json brief) => [
  for (final section in rowsOf(brief['sections'])) ...rowsOf(section['facts']),
];

/// How a brief is led. One point is told whole, several of which one is grave are weighed, and the days of the business
/// are told by their figures.
enum BriefLead { one, weighed, figures, words }

BriefLead leadOf(Json brief) {
  final points = pointsIn(brief);
  if (points.length == 1 && points.single['figure'] == null) return BriefLead.one;
  if (points.any(isGrave)) return BriefLead.weighed;
  if (points.any((one) => mapOrNull(mapOrNull(one['figure'])?['metric']) != null)) {
    return BriefLead.figures;
  }

  return points.isEmpty ? BriefLead.words : BriefLead.weighed;
}

/// The sales are earned, the cash is in hand: a figure has the hue of its matter.
HueStep _hueOfFigure(String? id, Spectrum hues) =>
    hueOfLine(id ?? '')?.call(hues) ?? ((id ?? '').contains('cash') ? hues.azure : hues.violet);

class BriefHead extends StatelessWidget {
  const BriefHead(
    this.brief, {
    super.key,
    required this.desk,
    this.isOnItsOwn = true,
    this.isAskedBelow = false,
    this.grip,
    this.gravity,
    this.onGravity,
  });

  final Json brief;
  final OfficeDesk desk;

  /// It stands on its own page, and not on the page of the day, which leads there.
  final bool isOnItsOwn;

  /// Taking it on stands on the piece that grips into this one.
  final bool isAskedBelow;
  final Cuts? grip;

  /// What the points under it are narrowed to.
  final String? gravity;
  final void Function(String? gravity)? onGravity;

  @override
  Widget build(BuildContext context) {
    final notch = grip?.bottomEnd;
    final open = isOnItsOwn ? null : desk.tap(context, brief['link'] as String?);
    final marks = mapOf(brief['marks']);

    return Tile(
      rank: Rank.lead,
      title: sentence(context, brief['title']) ?? '',
      grip: grip,
      onOpen: open == null ? null : (_) => open(),
      openSays: say(context, 'brief.toPage'),
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            switch (leadOf(brief)) {
              BriefLead.one => _One(pointsIn(brief).single, brief: brief, desk: desk),
              BriefLead.weighed => _Weighed(brief, chosen: gravity, onChoose: onGravity),
              BriefLead.figures => BriefFigures(brief, desk: desk),
              BriefLead.words => ProseText(
                sentence(context, brief['came_to']) ?? '',
                style: context.type.headlineSmall,
              ),
            },
            if (isTaken(brief))
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: Row(
                  spacing: Space.two,
                  children: [
                    Icon(Signs.personCheck, size: 18, color: context.hues.teal.ink),
                    Expanded(
                      child: ProseText(takenBy(context, marks), style: context.type.bodySmall),
                    ),
                  ],
                ),
              ),
            Container(
              constraints: BoxConstraints(minHeight: notch == null ? 0 : notch.height + Space.two),
              alignment: AlignmentDirectional.centerStart,
              padding: EdgeInsetsDirectional.only(
                top: Space.three,
                bottom: notch == null ? 0 : Space.three,
                end: notch?.width ?? 0,
              ),
              child: BriefActs(brief, desk: desk, takesOn: !isAskedBelow, isBeside: !isOnItsOwn),
            ),
          ],
        ),
      ),
    );
  }
}

/// The one thing it was written for: how grave, its day, the sentence, and what stands behind it.
class _One extends StatelessWidget {
  const _One(this.fact, {required this.brief, required this.desk});

  final Json fact;
  final Json brief;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = sentence(context, fact['said']) ?? '';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          spacing: Space.two,
          children: [
            PointLight(hueOfGravity(gravityOf(fact), context.hues)),
            Expanded(
              child: Text(
                beside(strings, [
                  gravitySaid(strings, gravityOf(fact)),
                  if (fact['stale'] == null) dayOf(context, fact['on']),
                ]),
                style: context.type.labelLarge,
              ),
            ),
          ],
        ),
        const SizedBox(height: Space.two),
        LargeSentence(
          strings.isArabic ? isolateFiguresInProse(said) : said,
          style: context.type.headlineMedium,
        ),
        if (fact['stale'] case final stale?)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Freshness(asOf: fact['on'] as String?, stale: stale),
          ),
        const SizedBox(height: Space.three),
        PointGround(fact, brief: brief, desk: desk),
      ],
    );
  }
}

/// How many points there are, each a light in the hue of how grave it is, and under them one press for each weight,
/// which leaves those points alone under the piece.
class _Weighed extends StatelessWidget {
  const _Weighed(this.brief, {required this.chosen, required this.onChoose});

  final Json brief;
  final String? chosen;
  final void Function(String? gravity)? onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final points = pointsIn(brief);
    final more = howMany(brief['more']);
    final kinds = [
      for (final severity in gravities)
        if (points.where((one) => gravityOf(one) == severity).length case final count
            when count > 0)
          (severity, count),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          spacing: Space.two,
          children: [
            Digits(Decimal.tryParse(points.length), style: FigureSize.lead.style(context)),
            Expanded(
              child: Text(
                beside(strings, [
                  strings.plural('strategy.phone.brief.points', points.length),
                  if (more > 0) strings.plural('strategy.phone.brief.leftOut', more),
                ]),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          ],
        ),
        const SizedBox(height: Space.three),
        CountDots([
          for (final (severity, count) in kinds)
            (gravitySaid(strings, severity), count, (hues) => hueOfGravity(severity, hues)!),
        ], says: strings('strategy.phone.brief.weighed')),
        const SizedBox(height: Space.three),
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              for (final (severity, count) in kinds)
                Expanded(
                  child: _Weight(
                    severity,
                    count,
                    isChosen: chosen == severity,
                    onTap: onChoose == null || kinds.length < 2
                        ? null
                        : () => onChoose!(chosen == severity ? null : severity),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Weight extends StatelessWidget {
  const _Weight(this.severity, this.count, {required this.isChosen, required this.onTap});

  final String severity;
  final int count;
  final bool isChosen;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = isChosen ? shades.onBone : shades.text;
    final name = gravitySaid(Strings.of(context), severity);

    return Semantics(
      button: onTap != null,
      selected: isChosen,
      label: '$name: $count',
      excludeSemantics: true,
      onTap: onTap,
      child: Material(
        color: isChosen ? shades.bone : shades.up,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Row(
                    spacing: Space.two,
                    children: [
                      Text(
                        countOf(context, count),
                        style: FigureSize.head.style(context).copyWith(color: ink),
                      ),
                      PointLight(hueOfGravity(severity, context.hues), size: Space.two),
                    ],
                  ),
                ),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(name, style: context.type.labelMedium?.copyWith(color: ink)),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The figures of its days. The first stands large over the course of the same figure, and each of them opens on what it
/// rests on.
class BriefFigures extends StatefulWidget {
  const BriefFigures(this.brief, {super.key, required this.desk});

  final Json brief;
  final OfficeDesk desk;

  @override
  State<BriefFigures> createState() => _BriefFiguresState();
}

class _BriefFiguresState extends State<BriefFigures> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final (brief, desk) = (widget.brief, widget.desk);
    final figures = figuresOf(context, brief);
    if (figures.isEmpty) return const SizedBox.shrink();
    final first = figures.first;
    final line = lineOfFigure(brief, first.id);

    return InHue(
      (hues) => _hueOfFigure(first.id, hues),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            expanded: _isOpen,
            button: true,
            child: InkWell(
              onTap: () => setState(() => _isOpen = !_isOpen),
              borderRadius: BorderRadius.circular(Corner.inner),
              child: Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (first.name case final name?) Text(name, style: context.type.labelLarge),
                        FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Digits(
                            first.metric.decimal,
                            currency: first.metric.currency,
                            decimals: first.metric.decimals,
                            style: FigureSize.high.style(context),
                          ),
                        ),
                        ProseText(
                          first.says,
                          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                        ),
                      ],
                    ),
                  ),
                  Icon(_isOpen ? Signs.up : Signs.down, size: 16, color: context.shades.text3),
                ],
              ),
            ),
          ),
          if (_isOpen)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: PointGround(first.fact, brief: brief, desk: desk),
            ),
          if (line case final course?) ...[
            const SizedBox(height: Space.two),
            _Course(course.$1, course.$2),
          ],
          for (final one in figures.skip(1))
            FoldRow(
              name: one.name ?? one.says,
              about: one.name == null ? null : one.says,
              lead: HueMark((hues) => _hueOfFigure(one.id, hues)),
              figure: Digits(
                one.metric.decimal,
                currency: one.metric.currency,
                decimals: one.metric.decimals,
                style: context.type.titleSmall,
                mayFold: true,
              ),
              within: (context) => PointGround(one.fact, brief: brief, desk: desk),
            ),
        ],
      ),
    );
  }
}

/// The course of a figure among the lines of the brief: only where it is one line, for what is asked of several accounts
/// is drawn by account under the brief.
(Json, Json)? lineOfFigure(Json brief, String? id) {
  for (final line in rowsOf(brief['lines'])) {
    if (id == null || line['id'] != id) continue;
    final lines = rowsOf(line['lines']);
    if (lines.length == 1) return (line, lines.single);
  }

  return null;
}

class _Course extends StatelessWidget {
  const _Course(this.line, this.one);

  final Json line;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final metrics = [
      for (final point in rowsOf(one['points'])) (point['from'], Metric.from(point['metric'])),
    ];
    final known = metrics.where((one) => one.$2.isAvailable).map((one) => one.$2);
    final title = beside(strings, [
      sentence(context, line['title']),
      formatsOf(context).range(line['from'] as String?, line['to'] as String?),
    ]);
    final gaps = known.length == metrics.length ? const <String>[] : gapsOf(context, line, one);
    final rest = Text(title, style: context.type.bodySmall?.copyWith(color: context.shades.text2));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (known.isEmpty)
          rest
        else
          Columns(
            plotsOf(strings, [
              for (final (from, metric) in metrics)
                {'bucket': from, 'value': metric.isAvailable ? '${metric.raw}' : null},
            ], grain: line['grain'] as String?),
            says: title,
            high: 88,
            measure: Measure(
              currency: known.map((one) => one.currency).nonNulls.firstOrNull,
              decimals: known.map((one) => one.decimals).nonNulls.firstOrNull,
            ),
            waitsForFinger: true,
            atRest: rest,
          ),
        if (gaps.isNotEmpty) SaidLines(gaps, isQuiet: true),
      ],
    );
  }
}

/// What can be done with the brief: following it up, and behind one round button what is wanted less often.
class BriefActs extends StatefulWidget {
  const BriefActs(
    this.brief, {
    super.key,
    required this.desk,
    this.takesOn = true,
    this.isBeside = false,
  });

  final Json brief;
  final OfficeDesk desk;
  final bool takesOn;

  /// The page has an act of its own, and those of the brief are all behind the one round button.
  final bool isBeside;

  @override
  State<BriefActs> createState() => _BriefActsState();
}

class _BriefActsState extends State<BriefActs> with Acts {
  /// The brief put into words by a model. They are read here and kept nowhere.
  Json? _words;

  @override
  void didUpdateWidget(BriefActs old) {
    super.didUpdateWidget(old);
    if (old.brief['id'] != widget.brief['id']) _words = null;
  }

  Future<void> _do(PageAct one) => act(() async {
    if (one.form case final ask?) return ask(context);
    final said = await one.press!(context);
    if (one.changes && mounted) await settledOn(context, said is String ? said : null);
  });

  Future<void> _putIntoWords() => act(() async {
    final brief = widget.brief['id'];
    final words = await widget.desk.repository.words(
      brief,
      Strings.of(context).locale.languageCode,
    );
    // Another brief can stand here by now, and these words are not about it.
    if (mounted && widget.brief['id'] == brief) setState(() => _words = words);
  });

  @override
  Widget build(BuildContext context) {
    final (brief, desk) = (widget.brief, widget.desk);
    final takes = widget.takesOn && !isTaken(brief) ? takeOnAct(context, brief['id'], desk) : null;
    final follows = desk.mayPrepare ? followUpAct(context, brief, desk) : null;
    final files = desk.mayTakeAlong ? fileActs(context, brief, desk) : const <PageAct>[];
    // Its one point has the way on beside it. Here the question is put in the reader's own words, one press away.
    final first = widget.isBeside
        ? null
        : takes ?? (leadOf(brief) == BriefLead.one ? null : follows);
    final more = [
      if (takes != null && first == null) Doing(takes.label, Signs.personCheck, () => _do(takes)),
      if (follows != null && first != follows)
        Doing(follows.label, Signs.stamp, () => _do(follows)),
      if (desk.mayWord) Doing(say(context, 'acts.words'), Signs.sparkle, _putIntoWords),
      for (final one in files) Doing(one.label, Signs.download, () => _do(one)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Row(
          spacing: Space.two,
          children: [
            if (first != null)
              Flexible(
                child: Act(
                  first.label,
                  kind: ActKind.usual,
                  isUnderWay: busy,
                  onPressed: () => _do(first),
                ),
              ),
            if (more.isNotEmpty)
              RoundAct(
                Signs.more,
                says: Strings.of(context)('legal.compliance.actions'),
                size: 48,
                onPressed: busy ? null : () => showDoings(context, more),
              ),
          ],
        ),
        RefusalNote(refusals),
        if (_words case final words?) ...[
          const SizedBox(height: Space.three),
          Directionality(
            textDirection: words['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
            child: ProseText('${words['text']}'),
          ),
          const SizedBox(height: Space.two),
          ProseText(
            say(context, 'acts.wordsBy', {'at': at(context, words['written_at'])}),
            style: context.type.bodySmall,
          ),
        ],
      ],
    );
  }
}
