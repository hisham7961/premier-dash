/// How the work of one employee came out, drawn: the measure that speaks for it large, every other one that was
/// counted small beside it, and two of them laid beside each other. So many of so many are as many places, filled or
/// open; more of them, or a share, are a bar with its goal marked on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/who.dart';
import '../people/team_now.dart' show theMeasure;
import 'measured_work.dart';
import 'quality_words.dart';

/// More places than these are a bar.
const _mostPlaces = 12;

/// Who it is, the measure that speaks for them, and the others that were counted, what there should be much of before
/// what there should be little of.
class MeasuresLead extends StatelessWidget {
  const MeasuresLead(this.now, {super.key, this.toEmployee, this.grip});

  /// The answer of `GET performance/{id}`.
  final Json now;
  final VoidCallback? toEmployee;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final measures = rowsOf(now['measures']);
        final counted = [...measures.where((one) => fullOf(one) != null)];
        final first = theMeasure(measures);
        final others = [
          for (final wanted in const [true, false])
            for (final one in counted)
              if (one['key'] != first?['key'] && isUnwanted(one) != wanted) one,
        ];
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final said =
            '${fewerSaid(strings, measures)}'
                    '${leftOutSaid(strings, now['left_out'], 'measures.leftOut')}'
                .trim();

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            _who(context, strings),
            if (counted.isEmpty)
              Text(
                qualitySay(strings, 'employee.nothingYet'),
                style: FigureSize.high.words(context),
              ),
            if (first != null) _Leading(first),
            if (others.isNotEmpty)
              LayoutBuilder(
                builder: (context, room) {
                  final letters = MediaQuery.textScalerOf(context).scale(1);
                  final across = room.maxWidth / letters >= 280 ? 2 : 1;
                  final wide = (room.maxWidth - Space.four * (across - 1)) / across;

                  return Wrap(
                    spacing: Space.four,
                    runSpacing: Space.three,
                    children: [for (final one in others) SizedBox(width: wide, child: _Small(one))],
                  );
                },
              ),
            // What was left out goes over the whole piece, the days stand beside the corner that is taken out.
            if (said.isNotEmpty) Text(said, style: quiet),
            AboveGrip(
              grip,
              child: Text('${daysSaid(context, now['from'], now['until'])}.', style: quiet),
            ),
          ],
        );
      },
    ),
  );

  Widget _who(BuildContext context, Strings strings) {
    final who = Somebody.from(now['who']);
    final row = mapOf(now['who']);

    return RowTouch(
      onTap: toEmployee,
      child: Row(
        spacing: Space.three,
        children: [
          if (who != null) WhoFace(who, size: 56),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(who?.name(strings) ?? '', style: context.type.titleLarge),
                Text(
                  together(strings, [
                    inLanguage(strings, row['title'], row['title_ar']),
                    inLanguage(strings, row['department'], row['department_ar']),
                  ]),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
          ),
          if (toEmployee != null)
            Icon(Signs.onward, size: TypeStep.three, color: context.shades.text2),
        ],
      ),
    );
  }
}

/// The places of a measure where its counts are few, else its bar.
class _Drawn extends StatelessWidget {
  const _Drawn(this.measure, {required this.size});

  final Json measure;
  final double size;

  @override
  Widget build(BuildContext context) {
    final color = (isUnwanted(measure) ? context.hues.amber : context.hues.sky).hue;
    final (of, all) = (measure['numerator'], measure['denominator']);
    if (measure['share'] == null && of is num && all is int && all <= _mostPlaces) {
      return ExcludeSemantics(
        child: Wrap(
          spacing: size / 3,
          runSpacing: size / 3,
          children: [for (var n = 0; n < all; n++) CountedDisc(color, isWhole: n < of, size: size)],
        ),
      );
    }
    final target = double.tryParse('${measure['target']}');

    return Bullet(
      value: fullOf(measure),
      of: 1,
      goal: target == null ? null : target / 100,
      color: color,
      high: size,
    );
  }
}

class _Leading extends StatelessWidget {
  const _Leading(this.measure);

  final Json measure;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(namedIn(Strings.of(context), measure), style: context.type.titleMedium),
            Text(measuredSaid(context, measure) ?? '', style: FigureSize.lead.style(context)),
          ],
        ),
        _Drawn(measure, size: 24),
        if (saidUnder(context, measure) case final said when said.isNotEmpty)
          Text(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    ),
  );
}

class _Small extends StatelessWidget {
  const _Small(this.measure);

  final Json measure;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(
          namedIn(Strings.of(context), measure),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        Text(measuredSaid(context, measure) ?? '', style: context.type.titleMedium),
        _Drawn(measure, size: 8),
        if (saidUnder(context, measure) case final said when said.isNotEmpty)
          Text(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    ),
  );
}

/// Two side by side, only over the kinds of work both did: each measure once, a bar for either of them. Where that
/// says nothing, the reason stands instead.
class LaidBeside extends StatelessWidget {
  const LaidBeside(this.beside, {super.key, required this.names, this.grip});

  final Json beside;

  /// What the one is called, and what the other is.
  final (String, String) names;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => qualitySay(strings, 'beside.$key');
        final head = Headline(qualitySay(strings, 'employee.besideTitle'));
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final other = rowsOf(beside['other']);
        Json? twin(Json one) => other.where((its) => its['key'] == one['key']).firstOrNull;
        final rows = [
          for (final one in rowsOf(beside['this']))
            if (fullOf(one) != null || fullOf(twin(one) ?? const {}) != null) (one, twin(one)),
        ];
        final isTold = beside['comparable'] == true;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (!isTold) ...[
              Text(t('not'), style: context.type.titleMedium),
              Text(saidIn(strings, beside['why']) ?? '', style: quiet),
            ] else if (rows.isEmpty)
              Text(t('nothing'), style: quiet)
            else ...[
              DrawingKey([(names.$1, context.hues.sky.hue), (names.$2, context.hues.orchid.hue)]),
              for (final (one, its) in rows)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    Text(namedIn(strings, one), style: context.type.titleSmall),
                    _side(context, names.$1, one, context.hues.sky),
                    _side(context, names.$2, its, context.hues.orchid),
                  ],
                ),
              Text(
                strings.plural('workforce.quality.beside.works', listOf(beside['works']).length),
                style: quiet,
              ),
            ],
          ],
        );
      },
    ),
  );

  Widget _side(BuildContext context, String name, Json? measure, HueStep hue) {
    final said = measure == null ? null : measuredSaid(context, measure);

    return Semantics(
      label: name,
      child: MergeSemantics(
        child: Row(
          spacing: Space.three,
          children: [
            Expanded(
              child: Bullet(
                value: measure == null ? null : fullOf(measure),
                of: 1,
                color: hue.hue,
                high: 8,
              ),
            ),
            // As wide on every line, so that the bars stand on one scale.
            SizedBox(
              width: MediaQuery.textScalerOf(context).scale(138),
              child: Text(
                said == null
                    ? Strings.of(context)('strategy.parts.notKnown')
                    : together(Strings.of(context), [
                        said,
                        if (measure?['share'] != null) countsSaid(context, measure!),
                      ]),
                style: said == null
                    ? context.type.bodySmall?.copyWith(color: context.shades.text2)
                    : context.type.titleSmall,
                textAlign: TextAlign.end,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
