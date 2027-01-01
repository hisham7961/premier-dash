/// What the page of the brand score draws: the score over the petals of its parts, or over the days it was last worked out
/// on, what holds it back, its parts one by one, and its course.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart' show TrendChart;
import '../../../widgets/primitives.dart';
import '../parts/charts.dart' show Petal, Rose, hueOfPart;
import '../parts/lights.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import 'presence_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    presenceSays(context, 'score.$key', args);

String _name(BuildContext context, Json part) => _t(context, 'names.${part['key']}');

String _weight(BuildContext context, Json part) =>
    Strings.of(context)('strategy.parts.score.weight', {'weight': shareText(part['weight'])});

/// What the server answered, read once for all pieces of the page.
class ScoreNow {
  ScoreNow(this.now)
    : score = mapOf(now['score']),
      trend = mapOrNull(now['trend']),
      brand = rowsOf(now['brands']).where((one) => one['key'] == now['brand']).firstOrNull;

  final Json now;
  final Json score;
  final Json? trend;
  final Json? brand;

  late final List<Json> parts = rowsOf(score['parts']);
  late final List<Json> points = rowsOf(trend?['points']);

  /// Where a day was worked out otherwise than the one before it.
  late final List<String?> marks = [
    for (final (at, one) in points.indexed) at == 0 ? null : _changedAt(points[at - 1], one),
  ];

  /// The days that stand on one line with the last of them: worked out the same way and from as much.
  late final List<Json> line = [
    for (final one in points.skip(
      marks.lastIndexWhere((mark) => mark != null).clamp(0, points.length),
    ))
      if (one['value'] != null) one,
  ];

  bool get isThere => score['value'] != null;

  /// Where none can be worked out now: the last that was, with its day.
  late final Json? last = isThere ? null : points.where((one) => one['value'] != null).lastOrNull;

  /// Nothing is known of any part: six hatched petals would say so six times, and the days say how it stood before.
  late final bool isLedByDays =
      line.length > 2 && !isThere && parts.every((one) => one['value'] == null);

  /// `method` or `known`. Two parts of one weight can stand in for one another at the same coverage, so which were known
  /// is looked at as well.
  static String? _changedAt(Json before, Json one) {
    String known(Json point) =>
        ([for (final part in listOf(point['known'])) '$part']..sort()).join();
    if (before['model_version'] != one['model_version']) return 'method';

    return before['coverage'] != one['coverage'] || known(before) != known(one) ? 'known' : null;
  }

  /// What the line shows, for somebody who does not see it.
  String saidOf(BuildContext context) {
    final strings = Strings.of(context);
    final byValue = [...line]
      ..sort((one, other) => shareOf(one['value'])!.compareTo(shareOf(other['value'])!));

    return presenceSays(context, 'phone.line', {
      'first': pointsText(strings, line.first['value']),
      'from': dayOf(context, line.first['on']),
      'last': pointsText(strings, line.last['value']),
      'to': dayOf(context, line.last['on']),
      'low': pointsText(strings, byValue.first['value']),
      'high': pointsText(strings, byValue.last['value']),
    });
  }

  List<Json> get plotted => [
    for (final one in line) {'bucket': one['on'], 'value': cutTo(one['value']!, 1)},
  ];
}

/// The choice of how far back the days go.
class ScoreDays extends StatelessWidget {
  const ScoreDays(this.days, this.choose, {super.key});

  final int days;
  final ValueChanged<int> choose;

  @override
  Widget build(BuildContext context) => CenterTabs(
    tabs: [
      for (final days in const [30, 90, 365]) ('$days', _t(context, 'd$days')),
    ],
    value: '$days',
    onChanged: (days) => choose(int.parse(days)),
  );
}

/// The score, or the last one that was with its day. Beside it the petals of its parts; where nothing is known of any of
/// them, the days it was worked out on, and the finger puts one of them in the place of the last.
class ScoreLead extends StatefulWidget {
  const ScoreLead(this.of, {super.key, this.grip, required this.choice, this.evidence});

  final ScoreNow of;
  final Cuts? grip;

  /// How far back the days go, where they are drawn here.
  final Widget choice;
  final VoidCallback? evidence;

  @override
  State<ScoreLead> createState() => _ScoreLeadState();
}

class _ScoreLeadState extends State<ScoreLead> {
  /// The petal or the day the finger holds.
  int? _held;

  @override
  void didUpdateWidget(ScoreLead old) {
    super.didUpdateWidget(old);
    if (!identical(old.of.now, widget.of.now)) _held = null;
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: switch (widget.of.brand) {
      final brand? => isolated(
        inLanguage(Strings.of(context), brand['name'], brand['name_ar']) ?? '',
      ),
      _ => _t(context, 'company'),
    },
    grip: widget.grip,
    child: Builder(builder: _within),
  );

  Widget _within(BuildContext context) {
    final of = widget.of;
    final quiet = context.type.bodySmall;
    final isDrawn =
        of.parts.length > 2 && of.parts.every((one) => (shareOf(one['weight']) ?? 0) > 0);

    return PartsBelow(spacing: Space.three, [
      if (of.isLedByDays) ...[
        _figure(context),
        Columns(
          plotsOf(Strings.of(context), of.plotted, grain: 'day'),
          says: of.saidOf(context),
          measure: Measure(decimals: 1, unit: ' ${Strings.of(context)('metric.pointsUnit')}'),
          high: 112,
          hasReadout: false,
          hasTable: false,
          waitsForFinger: true,
          chosen: _held,
          onChoose: (at) => setState(() => _held = at),
        ),
        widget.choice,
      ] else if (isDrawn)
        LayoutBuilder(
          builder: (context, room) {
            final wide = room.maxWidth - 192 > MediaQuery.textScalerOf(context).scale(132)
                ? 192.0
                : null;

            return wide == null
                ? PartsBelow(spacing: Space.three, [_figure(context), _rose(context)])
                : Row(
                    spacing: Space.three,
                    children: [
                      Expanded(child: _figure(context)),
                      SizedBox(width: wide, child: _rose(context)),
                    ],
                  );
          },
        )
      else
        _figure(context),
      if (!of.isLedByDays && _held != null && _held! < of.parts.length)
        _petal(context, of.parts[_held!], _held!),
      if (of.now['brand'] != null) Text(_t(context, 'ofABrand'), style: quiet),
      AboveGrip(
        widget.grip,
        child: widget.evidence == null
            ? null
            : Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(_t(context, 'evidence'), onPressed: widget.evidence!),
              ),
      ),
    ]);
  }

  Widget _figure(BuildContext context) {
    final of = widget.of;
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final why = sentenceOf(strings, of.score['why_none']) ?? strings('strategy.parts.score.none');
    final shown = of.isThere
        ? null
        : of.isLedByDays && _held != null && _held! < of.line.length
        ? of.line[_held!]
        : of.last;
    final value = pointsText(strings, of.isThere ? of.score['value'] : shown?['value']);
    if (value == null) return LargeSentence(why, style: context.type.titleLarge);

    final isLast = identical(shown, of.last);
    final day = (of.isThere ? of.points.lastOrNull : shown)?['on'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: Text(value, style: FigureSize.lead.style(context)),
        ),
        Text(
          of.isThere
              ? strings('strategy.parts.score.of', {'value': ''}).trim()
              : isLast
              ? atStart(_t(context, 'lastSays', {'day': dayOf(context, day)}))
              : dayOf(context, day) ?? '',
          style: quiet,
        ),
        if (of.isThere && day != null) Freshness(asOf: '$day'),
        if (of.isThere) Coverage(of.score['coverage'], isPlain: true),
        if (!of.isThere)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: ProseText(why, style: context.type.titleSmall),
          ),
      ],
    );
  }

  Widget _rose(BuildContext context) {
    final strings = Strings.of(context);
    final parts = widget.of.parts;

    return Rose(
      [
        for (final one in parts)
          Petal(
            name: _name(context, one),
            weight: shareOf(one['weight'])!.toDouble(),
            value: shareOf(one['value'])?.toDouble(),
          ),
      ],
      says: beside(strings, [
        for (final one in parts)
          '${_name(context, one)} '
              '${pointsText(strings, one['value']) ?? strings('strategy.parts.notKnown')}',
      ]),
      middle: null,
      chosen: _held,
      onChoose: (place) => setState(() => _held = place),
    );
  }

  Widget _petal(BuildContext context, Json part, int place) {
    final strings = Strings.of(context);
    final value = pointsText(strings, part['value']);

    return EntryRow(
      lead: PointLight(value == null ? null : hueOfPart(place, context.hues)),
      name: _name(context, part),
      about: _weight(context, part),
      figureText: value ?? strings('strategy.parts.notKnown'),
    );
  }
}

/// What holds the score back: what stops people from coming first, and where nothing does, the part that stands lowest. It
/// leads to where that is seen and decides nothing.
class HoldsItBack extends StatelessWidget {
  const HoldsItBack(this.of, {super.key, required this.reader, this.grip, required this.way});

  final ScoreNow of;
  final PresenceReader reader;
  final Cuts? grip;

  /// To where a part was read: what that is called, and its link.
  final List<(String, VoidCallback)> Function(Json part) way;

  static Json? lowestOf(ScoreNow of) => ([
    for (final one in of.parts)
      if (one['value'] != null) one,
  ]..sort((one, other) => shareOf(one['value'])!.compareTo(shareOf(other['value'])!))).firstOrNull;

  static bool isThere(ScoreNow of) =>
      listOf(of.score['blockers']).isNotEmpty || lowestOf(of) != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stops = [for (final one in listOf(of.score['blockers'])) ?sentenceOf(strings, one)];
    final lowest = stops.isEmpty ? lowestOf(of) : null;
    final home = reader.tap(context, '/strategy/presence');
    final (name, open) = lowest == null
        ? (presenceSays(context, 'pages.presence'), home)
        : way(lowest).firstOrNull ?? (presenceSays(context, 'pages.presence'), home);

    return Tile(
      rank: stops.isNotEmpty && reader.mayJudge ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(
              lowest == null ? strings('strategy.parts.score.blockers') : _t(context, 'lowest'),
              style: context.type.titleSmall,
            ),
          ),
          if (lowest == null)
            for (final (at, one) in stops.indexed)
              at == 0
                  ? LargeSentence(one, style: context.type.titleLarge)
                  : ProseText(one, style: context.type.bodyMedium)
          else ...[
            NameAndFigure(
              least: 0,
              way: Directionality.of(context),
              children: [
                Text(_name(context, lowest), style: context.type.titleLarge),
                Text(
                  pointsText(strings, lowest['value']) ?? '',
                  style: FigureSize.head.style(context),
                ),
              ],
            ),
            ?switch (sentenceOf(strings, mapOf(mapOf(of.now['basis'])[lowest['key']])['said'])) {
              final said? => ProseText(said, style: context.type.bodySmall),
              _ => null,
            },
          ],
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                name,
                kind: lowest == null && reader.mayJudge ? ActKind.main : ActKind.usual,
                after: Signs.onward,
                onPressed: open,
              ),
            ),
        ]),
      ),
    );
  }
}

/// The parts one by one: those that are known with what they were worked out from and where, those that are not together
/// under the reason they share, each with a hatched lane as long as it weighs.
class ScoreParts extends StatelessWidget {
  const ScoreParts(this.of, {super.key, required this.way});

  final ScoreNow of;
  final List<(String, VoidCallback)> Function(Json part) way;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final basis = mapOf(of.now['basis']);
    String? said(Json part) =>
        sentenceOf(strings, part['missing'] ?? mapOf(basis[part['key']])['said']);
    final unknown = <String, List<Json>>{};
    for (final one in of.parts) {
      if (one['value'] == null) unknown.putIfAbsent(said(one) ?? '', () => []).add(one);
    }
    final widest = [for (final one in of.parts) (shareOf(one['weight']) ?? 0).toDouble()]
        .fold(0.0, (most, one) => one > most ? one : most);

    return RowPanel(
      title: _t(context, 'parts'),
      about: _t(context, 'subtitle'),
      foot: ProseText(strings('strategy.parts.score.note'), style: context.type.bodySmall),
      children: [
        for (final (place, one) in of.parts.indexed)
          if (pointsText(strings, one['value']) case final value?)
            _known(context, one, hueOfPart(place, context.hues), value, said(one)),
        for (final (at, MapEntry(key: reason, value: those)) in unknown.entries.indexed)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: PartsBelow(spacing: Space.two, [
              PartsBelow(spacing: 0, [
                if (at == 0) ...[
                  Text(strings('strategy.parts.notKnown'), style: context.type.titleMedium),
                  ProseText(_t(context, 'partsSubtitle'), style: context.type.bodySmall),
                  const SizedBox(height: Space.three),
                ],
                ProseText(reason, style: context.type.bodySmall),
              ]),
              for (final one in those) _unknown(context, one, widest),
              ?_links(those.expand(way).toList()),
            ]),
          ),
      ],
    );
  }

  Widget _known(BuildContext context, Json part, HueStep hue, String value, String? said) =>
      Padding(
        padding: const EdgeInsets.only(top: Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: Space.two,
              children: [
                PointLight(hue),
                Expanded(child: Text(_name(context, part), style: context.type.titleMedium)),
                Text(value, style: FigureSize.row.style(context)),
              ],
            ),
            Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.three + Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (said != null) ProseText(said, style: context.type.bodySmall),
                  Wrap(
                    spacing: Space.four,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        beside(Strings.of(context), [
                          _weight(context, part),
                          if (pointsText(Strings.of(context), part['contribution'])
                              case final gives?)
                            amidLine(
                              Strings.of(context)('strategy.parts.score.gives', {'points': gives}),
                            ),
                        ]),
                        style: context.type.bodySmall,
                      ),
                      for (final (name, open) in way(part)) WordLink.on(name, onPressed: open),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      );

  Widget? _links(List<(String, VoidCallback)> links) => links.isEmpty
      ? null
      : Wrap(
          spacing: Space.four,
          children: [for (final (name, open) in links) WordLink.on(name, onPressed: open)],
        );

  Widget _unknown(BuildContext context, Json part, double widest) {
    final weight = (shareOf(part['weight']) ?? 0).toDouble();

    return PartsBelow(spacing: Space.one, [
      NameAndFigure(
        least: 0,
        way: Directionality.of(context),
        children: [
          Text(_name(context, part), style: context.type.titleSmall),
          Text(_weight(context, part), style: context.type.bodySmall),
        ],
      ),
      if (weight > 0)
        ExcludeSemantics(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: FractionallySizedBox(
              widthFactor: weight / widest,
              child: const SizedBox(
                height: Space.two,
                child: Hatched(radius: BorderRadius.all(Radius.circular(Corner.pill))),
              ),
            ),
          ),
        ),
    ]);
  }
}

/// Its course: how it moved since the time before, the days on one line where the lead does not draw them, and each day by
/// itself. Days that were worked out by another method, or from more or less than those after them, are on no line together:
/// they are listed, with a mark where that changed.
class ScoreCourse extends StatelessWidget {
  const ScoreCourse(this.of, {super.key, required this.choice});

  final ScoreNow of;
  final Widget choice;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final trend = of.trend!;
    final points = of.points;
    final change = pointsText(strings, trend['change']);
    final methods = {for (final one in points) one['model_version']};
    final known = {for (final one in points) one['coverage']};
    final quiet = context.type.bodySmall;
    final changed = change == null
        ? null
        : shareOf(trend['change']) == 0
        ? _t(context, 'same')
        : _t(context, 'changed', {
            'change': isolated((shareOf(trend['change']) ?? 0) > 0 ? '+$change' : change),
          });

    return Tile(
      title: _t(context, 'course'),
      child: PartsBelow(spacing: Space.three, [
        if (!of.isLedByDays) choice,
        if (trend['withheld'] == true) ProseText(strings('strategy.parts.region.withheld')),
        if (points.length < 2)
          ProseText(_t(context, 'noCourse'))
        else ...[
          if (changed != null)
            ProseText(changed, style: context.type.titleSmall)
          else
            SaidLines(trend['why_not_compared']),
          if (of.line.length > 2) ...[
            if (!of.isLedByDays)
              ExcludeSemantics(
                child: TrendChart(
                  points: of.plotted,
                  decimals: 1,
                  unit: strings('metric.pointsUnit'),
                  grain: 'day',
                ),
              ),
            ProseText(of.saidOf(context), style: quiet),
          ],
          ShortList(first: 4, [
            for (final (at, one) in points.indexed.toList().reversed)
              EntryRow(
                name: dayOf(context, one['on']) ?? '',
                figureText: pointsText(strings, one['value']) ?? strings('strategy.parts.notKnown'),
                beneath: switch (of.marks[at]) {
                  final mark? => quietly(context, [_t(context, mark)]),
                  _ => null,
                },
                about: beside(strings, [
                  if (known.length > 1) '${_t(context, 'coverage')}: ${shareText(one['coverage'])}',
                  // The method is named where there was more than one of them.
                  if (methods.length > 1)
                    '${_t(context, 'version')}: ${countOf(context, one['model_version'])}',
                ]),
              ),
          ]),
          PartsBelow(spacing: 0, [
            if (known.length == 1)
              Text('${_t(context, 'coverage')}: ${shareText(known.single)}', style: quiet),
            Text(_t(context, 'courseSays'), style: quiet),
          ]),
        ],
      ]),
    );
  }
}
