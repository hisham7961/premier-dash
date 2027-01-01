/// How a company stands as a whole: a score out of what is known of it, a petal for each part with its weight, how it
/// moved, and under each part what it is made of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../office/brief_points.dart' show LargeSentence;
import '../parts/charts.dart' show Petal, Rose, hueOfPart;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'health.$key', args);

String _own(BuildContext context, String key) => Strings.of(context)('strategy.phone.health.$key');

String _name(BuildContext context, Json told, Object? key) =>
    sentence(context, mapOf(told['names'])[key]) ?? '$key';

class HealthScreen extends StatelessWidget {
  const HealthScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.health',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 6,
        panel: true,
        shape: const LeadShape(),
        load: PlansDesk(auth, filters, subject).repository.health,
        builder: (context, told) =>
            told['is_shown'] == true ? _shown(context, told) : _Withheld(told),
      ),
    ],
  );

  Widget _shown(BuildContext context, Json told) {
    final trend = mapOf(told['trend']);

    return Sides([
      Gripping.isFor(context)
          ? Gripping(
              above: (grip) => _Lead(told, grip: grip),
              below: (grip) => _Course(trend, grip: grip),
              share: 0.57,
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [_Lead(told), _Course(trend)],
            ),
      Aside(_Parts(told)),
    ]);
  }
}

List<Json> _partsOf(Json told) => rowsOf(mapOf(told['score'])['parts']);

double? _number(Object? raw) => raw == null ? null : double.tryParse('$raw');

/// What a part counts for and what it brings to the score.
String _counts(BuildContext context, Json part) {
  final strings = Strings.of(context);

  return beside(strings, [
    if (valueText(strings, part['weight'], 'percent') case final weight?)
      strings('strategy.parts.score.weight', {'weight': weight}),
    if (pointsText(strings, part['contribution']) case final gives?)
      strings('strategy.parts.score.gives', {'points': gives}),
  ]);
}

/// The score in the middle of its parts. Before a finger is on it the lowest part that is known is read.
class _Lead extends StatefulWidget {
  const _Lead(this.told, {this.grip});

  final Json told;
  final Cuts? grip;

  @override
  State<_Lead> createState() => _LeadState();
}

class _LeadState extends State<_Lead> {
  int? _held;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final score = mapOf(widget.told['score']);
    final parts = _partsOf(widget.told);
    final value = pointsText(strings, score['value']);
    final sure = mapOrNull(widget.told['confidence']);
    int? lowest;
    for (final (index, one) in parts.indexed) {
      final its = _number(one['value']);
      if (its != null && (lowest == null || its < _number(parts[lowest]['value'])!)) lowest = index;
    }
    final read = _held ?? lowest;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: _t(context, 'score'),
      about: [
        if (shareText(score['coverage']) case final share?)
          strings('strategy.parts.coverage.says', {'share': share})
        else
          strings('strategy.parts.coverage.unknown'),
        if (sure != null)
          strings('strategy.parts.confidence.says', {
            'level': strings('strategy.parts.confidence.${sure['level'] ?? 'unknown'}'),
          }),
      ].join('. '),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (value == null)
              LargeSentence(
                sentenceOf(strings, score['why_none']) ?? strings('strategy.parts.score.none'),
                style: context.type.headlineSmall,
              ),
            if (parts.isNotEmpty)
              Rose(
                [
                  for (final one in parts)
                    Petal(
                      name: _name(context, widget.told, one['key']),
                      weight: _number(one['weight']) ?? 0,
                      value: _number(one['value']),
                    ),
                ],
                says: beside(strings, [
                  if (value != null) strings('strategy.parts.score.of', {'value': value}),
                  for (final one in parts)
                    '${_name(context, widget.told, one['key'])} ${pointsText(strings, one['value']) ?? notKnown(context)}',
                ]),
                middle: value == null
                    ? null
                    : Text(
                        value,
                        textDirection: TextDirection.ltr,
                        style: FigureSize.lead.style(context),
                      ),
                chosen: _held,
                onChoose: (place) => setState(() => _held = place),
              ),
            if (listOf(score['blockers']).isNotEmpty)
              SaidLines(
                score['blockers'],
                title: strings('strategy.parts.score.blockers'),
                isInTheWay: true,
              ),
            // It stands in the foot, beside what grips into it.
            if (read != null)
              Padding(
                padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
                child: _read(context, parts[read], read),
              ),
          ],
        ),
      ),
    );
  }

  Widget _read(BuildContext context, Json part, int place) => Semantics(
    liveRegion: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          _held == null ? _own(context, 'lowest') : _counts(context, part),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        Text(_name(context, widget.told, part['key']), style: context.type.titleMedium),
        Row(
          spacing: Space.two,
          children: [
            HueMark((hues) => hueOfPart(place, hues)),
            Flexible(
              child: Text(
                pointsText(Strings.of(context), part['value']) ?? notKnown(context),
                style: part['value'] == null
                    ? context.type.titleSmall
                    : FigureSize.head.style(context),
              ),
            ),
          ],
        ),
      ],
    ),
  );
}

/// How the score moved since it was worked out the last time, and every time it was.
class _Course extends StatelessWidget {
  const _Course(this.trend, {this.grip});

  final Json trend;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // A day without a score is no point of the line, and is not drawn as nought.
    final points = [
      for (final one in rowsOf(trend['points']))
        if (one['value'] != null) one,
    ];
    final change = trend['change'];
    final before = points.length > 1 ? dayOf(context, points[points.length - 2]['on']) : null;
    final said = change != null && before != null
        ? _t(context, const {-1: 'fell', 0: 'same', 1: 'rose'}[signOf(change)]!, {
            'by': isolated(pointsText(strings, '$change'.replaceFirst('-', '')) ?? ''),
            'day': isolated(before),
          })
        : null;
    final why = sentence(context, trend['why_not_compared']);
    if (said == null && why == null && points.length < 2 && !isWithheld(trend['withheld'])) {
      return const SizedBox.shrink();
    }

    return Tile(
      block: (hues) => hues.teal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(_t(context, 'trend'), style: context.type.titleMedium)),
            if (said != null) LargeSentence(said, style: context.type.headlineSmall),
            if (why != null) ProseText(why),
            if (points.length > 1)
              Columns(
                [
                  for (final one in points)
                    Plot(
                      formatsOf(context).dateShort('${one['on']}'),
                      whole: dayOf(context, one['on']),
                      Decimal.tryParse('${one['value']}'),
                    ),
                ],
                says: _t(context, 'trend'),
                // Written as it was kept, with no place added or taken away.
                measure: Measure(
                  decimals: points
                      .map((one) => placesOf(one['value']))
                      .reduce((a, b) => a > b ? a : b),
                ),
                high: 104,
              ),
            if (isWithheld(trend['withheld'])) ProseText(withheldNote(context)),
          ],
        ),
      ),
    );
  }
}

/// Every part with its figure and what it counts for; under each what it is made of, and why it is not known.
class _Parts extends StatelessWidget {
  const _Parts(this.told);

  final Json told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final how = mapOf(told['how']);
    final parts = _partsOf(told);
    final names = listed(context, [
      for (final one in listOf(told['business_model'])) sentence(context, one),
    ]);

    return RowPanel(
      title: strings('strategy.parts.score.parts'),
      children: [
        for (final (place, one) in parts.indexed)
          FoldRow(
            key: ValueKey(one['key']),
            name: _name(context, told, one['key']),
            lead: one['value'] == null
                ? const SizedBox.square(
                    dimension: 13,
                    child: Hatched(radius: BorderRadius.all(Radius.circular(Corner.mark)), step: 4),
                  )
                : HueMark((hues) => hueOfPart(place, hues)),
            figureText: pointsText(strings, one['value']) ?? notKnown(context),
            about: _counts(context, one),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (sentence(context, one['missing']) case final why?)
                  ProseText(why, style: context.type.titleSmall),
                if (sentence(context, how[one['key']]) case final made?) ProseText(made),
              ],
            ),
          ),
        // What is made of nothing here still says how it would be.
        for (final MapEntry(:key, :value) in how.entries)
          if (!parts.any((one) => one['key'] == key))
            FoldRow(
              name: _name(context, told, key),
              within: (context) => ProseText(sentence(context, value) ?? notKnown(context)),
            ),
        FoldRow(
          name: _own(context, 'counted'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(strings('strategy.parts.score.note')),
              if (sentence(context, told['comparable']) case final said?) ProseText(said),
              if (names != null) ProseText(_t(context, 'model', {'names': names})),
              for (final line in sentencesOf(strings, mapOf(told['confidence'])['because']))
                ProseText(line),
            ],
          ),
        ),
      ],
    );
  }
}

/// It is withheld whole: a number without its parts would say less than it seems to.
class _Withheld extends StatelessWidget {
  const _Withheld(this.told);

  final Json told;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Tile(
        rank: Rank.lead,
        title: _t(context, 'score'),
        child: Builder(
          builder: (context) => LargeSentence(
            _t(context, 'notShown', {
              'needs':
                  listed(context, [
                    for (final one in listOf(told['needs'])) sentence(context, one),
                  ]) ??
                  notKnown(context),
            }),
            style: context.type.headlineSmall,
          ),
        ),
      ),
      if (mapOf(told['how']).isNotEmpty) _Parts(told),
    ],
  );
}
