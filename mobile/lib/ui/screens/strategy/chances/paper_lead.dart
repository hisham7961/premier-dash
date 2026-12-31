/// A feasibility paper as it is seen first: what it comes to or what it lacks, each condition between the worse and the
/// better case, the money it needs within the budget, and what is to be done with it now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/coded.dart';
import '../parts/project.dart' show placesOfCurrency;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'chance_desk.dart';

/// The figure of a way in one of its three cases: `worst`, `base` or `best`.
Json figureIn(Json? way, String its, Object? measure) =>
    mapOf(mapOf(mapOf(mapOf(way?['cases'])[its])['figures'])['$measure']);

/// How a figure of a way is written: money, a share of what was put in, or months.
Measure measureOf(Object? measure, Object? currency) => switch (measure) {
  'irr' || 'roi' => const Measure(unit: '%'),
  'payback_months' => const Measure(),
  _ => Measure(currency: '${currency ?? ''}', decimals: placesOfCurrency(currency)),
};

class PaperOutcome extends StatelessWidget {
  const PaperOutcome(this.one, {super.key, required this.desk, this.chosen, this.grip});

  final Json one;
  final ChanceDesk desk;

  /// The figures of the way that was chosen. Null where it has none.
  final Json? chosen;
  final Cuts? grip;

  Json get _shown => mapOf(one['shown']);

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final (verdict, gaps) = (mapOf(_shown['verdict']), mapOf(_shown['gaps']));
    final lacking = sentencesOf(desk.strings, gaps['rows']);
    final opportunity = mapOrNull(one['opportunity']);
    final said = desk.label(verdict) ?? desk.notKnown;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated('${one['name']}'),
      about: opportunity == null ? null : isolated(desk.title(opportunity)),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              // While something is lacking nothing is recommended: that stands before the outcome.
              if (lacking.isNotEmpty) ...[
                Text(_t('lacks'), style: context.type.titleSmall),
                for (final line in lacking)
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.two,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(top: Space.one),
                        child: PointLight(context.hues.coral),
                      ),
                      Expanded(child: ProseText(line)),
                    ],
                  ),
                ProseText(said, style: context.type.titleMedium),
              ] else
                LargeSentence(said, style: context.type.headlineLarge),
              for (final line in sentencesOf(desk.strings, verdict['because']))
                ProseText(line, style: quiet),
              if (gaps['withheld'] == true || verdict['withheld'] == true)
                ProseText(desk.strings('strategy.parts.region.withheld'), style: quiet),
              for (final its in rowsOf(_shown['criteria'])) _condition(context, its, quiet),
              _money(context, quiet),
            ],
          );
        },
      ),
    );
  }

  /// One thing that was asked, in its own measure: what it comes to, and where that lies between the worse and the
  /// better case of the way that was chosen.
  Widget _condition(BuildContext context, Json its, TextStyle? quiet) {
    final currency = chosen?['currency'];
    final measure = its['measure'];
    Decimal? of(Object? value) => value == null ? null : Decimal.tryParse('$value');
    Decimal? comes(String which) => of(figureIn(chosen, which, measure)['value']);
    final (worst, base, best) = (comes('worst'), comes('base'), comes('best'));
    final bound = of(its['at_least']) ?? of(its['at_most']);
    final isMet = its['is_met'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: sentenceOf(desk.strings, its['label']) ?? '',
          about: [
            _t('criteria.asked'),
            desk.formats.facts([
              for (final key in const ['at_least', 'at_most'])
                if (desk.comesTo(measure, its[key], currency) case final value?)
                  _t(key, {'value': value}),
            ]),
          ].join(': '),
          figureText:
              desk.comesTo(measure, its['came_to'], currency) ??
              _t(switch (isMet) {
                null => 'notWorkedOut',
                true => 'neverOut',
                _ => 'never',
              }),
          state: NewsMark(
            _t(switch (isMet) {
              true => 'isMet',
              false => 'isNotMet',
              _ => 'metUnknown',
            }),
            news: switch (isMet) {
              true => News.good,
              false => News.critical,
              _ => News.calm,
            },
          ),
        ),
        if (worst != null && best != null && worst != best)
          InHue(
            (hues) => hues.violet,
            child: Reach(
              low: worst,
              high: best,
              likely: base,
              now: bound == null ? null : (_t('criteria.asked'), bound),
              measure: measureOf(measure, currency),
              says: [
                desk.strings('strategy.parts.project.cases.worst'),
                desk.strings('strategy.parts.project.cases.best'),
              ].join(desk.strings.isArabic ? '، ' : ', '),
            ),
          ),
      ],
    );
  }

  /// The most that is out at one time, as a stretch of the budget. What it leaves of it stays open.
  Widget _money(BuildContext context, TextStyle? quiet) {
    final needed = mapOf(mapOf(_shown['figures'])['needed']);
    final budget = mapOf(mapOf(_shown['content'])['budget']);
    final sum = desk.sum(needed);
    double? of(Json sum) => double.tryParse('${sum['amount']}');
    final (takes, whole) = (of(needed), of(budget));
    final isDrawn =
        takes != null && whole != null && whole > 0 && needed['currency'] == budget['currency'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(_t('needed'), style: context.type.titleSmall),
        Text(
          sum ?? _t('notWorkedOut'),
          style: sum == null ? context.type.titleMedium : FigureSize.high.style(context),
        ),
        if (isDrawn)
          ExcludeSemantics(
            child: Bullet(
              value: takes,
              of: whole > takes ? whole : takes,
              goal: whole < takes ? whole : null,
              color: whole < takes ? context.hues.coral.hue : context.hues.azure.hue,
              high: Space.six,
              isNotYet: true,
            ),
          ),
        if (desk.sum(budget) case final of?)
          ProseText(desk.says(_t('budget'), of), style: context.type.titleSmall),
        // It stands in the foot, beside what grips into it.
        FootBeside(grip, child: ProseText(_t('neededNote'), style: quiet)),
      ],
    );
  }
}

/// What is to be done with it now: on lime where it waits for this reader, else how this version stands, and the way on.
class PaperStanding extends StatelessWidget {
  const PaperStanding(
    this.one, {
    super.key,
    required this.desk,
    required this.isNewest,
    required this.person,
    this.grip,
  });

  final Json one;
  final ChanceDesk desk;
  final bool isNewest;

  /// Who answers for it. Null where nobody does.
  final String? person;
  final Cuts? grip;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final shown = mapOf(one['shown']);
    final until = mapOf(shown['content'])['until'];
    final opportunity = mapOrNull(one['opportunity']);
    final chance = opportunity == null ? null : '/strategy/pipeline/${opportunity['id']}';
    final isTheirs =
        isNewest &&
        chance != null &&
        wordOf(shown['review']) == 'waiting' &&
        desk.may('strategy.approve');
    final (label, open) = !isNewest
        ? (_t('toNewest'), desk.tap(context, '/strategy/papers/${one['id']}'))
        : isTheirs
        ? (_t('toAnswer'), desk.tap(context, chance))
        : (_t('toOpportunity'), chance == null ? null : desk.tap(context, '$chance?tab=money'));

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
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
                desk.label(shown['review']) ?? _t('versions.title'),
                style: context.type.titleMedium,
              ),
            ),
            if (isTheirs)
              LargeSentence(_t('answerSays'), style: context.type.headlineSmall)
            else if (!isNewest)
              ProseText(_t('older', {'n': desk.count(shown['version'])})),
            if (sentenceOf(desk.strings, one['out_of_date']) case final said?)
              NewsMark(said, news: News.watch),
            Pairs([
              if (until != null) (_t('until'), desk.day(until)),
              if (person case final name?) (_t('responsible'), name),
              (
                _t('versions.one', {'n': desk.count(shown['version'])}),
                shown['by'] == null
                    ? desk.time(shown['written_on'])
                    : _t('versions.by', {
                        'name': isolated('${shown['by']}'),
                        'when': desk.time(shown['written_on']),
                      }),
              ),
            ]),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(label, kind: isTheirs ? ActKind.main : ActKind.usual, onPressed: open),
              ),
          ],
        ),
      ),
    );
  }
}

/// `Lines by how they are known`, in the hue of each.
HueStep? hueOfBasis(Object? basis, Spectrum hues) => switch (basis) {
  'verified' => hues.teal,
  'quoted' || 'observed' => hues.sky,
  'assumed' => hues.amber,
  _ => null,
};

/// A share of what was put in, months or money, from the worse to the better case.
String? spanOfCases(ChanceDesk desk, Json way, String measure) {
  String? of(String which) {
    final value = figureIn(way, which, measure)['value'];
    if (value == null) return null;

    return const ['irr', 'roi'].contains(measure)
        ? percentText(value)
        : isolated(measureOf(measure, way['currency']).write(Decimal.tryParse('$value')));
  }

  final (worst, best) = (of('worst'), of('best'));

  return worst == best
      ? null
      : desk.strings('metric.rangeSpan', {
          'low': worst ?? desk.notKnown,
          'high': best ?? desk.notKnown,
        });
}

/// The foot of a piece, beside what grips into it: never lower than the corner that is taken out, so that nothing over it
/// lies behind that corner.
class FootBeside extends StatelessWidget {
  const FootBeside(this.grip, {super.key, required this.child});

  final Cuts? grip;
  final Widget child;

  @override
  Widget build(BuildContext context) => switch (grip?.bottomEnd) {
    null => child,
    final cut => Container(
      constraints: BoxConstraints(minHeight: cut.height - Space.four),
      padding: EdgeInsetsDirectional.only(end: cut.width),
      alignment: AlignmentDirectional.topStart,
      child: child,
    ),
  };
}

/// The lights of a list, one for each of its entries.
Widget lightsOf(List<HueStep?> all) => ExcludeSemantics(
  child: Wrap(
    spacing: Space.one,
    runSpacing: Space.one,
    children: [for (final one in all) PointLight(one)],
  ),
);

/// Quiet lines under the name of a row.
Widget quietly(BuildContext context, Iterable<String?> lines) {
  final style = context.type.bodySmall?.copyWith(color: context.shades.text2);

  return Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [for (final line in lines.nonNulls) ProseText(line, style: style)],
  );
}

/// Words beside each other on one line, the later ones beginning small.
String inOneLine(ChanceDesk desk, Iterable<String?> all) => beside(desk.strings, [
  for (final (at, words) in all.nonNulls.indexed) at == 0 ? words : amidLine(words),
]);
