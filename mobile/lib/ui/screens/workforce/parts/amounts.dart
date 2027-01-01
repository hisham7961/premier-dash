/// How far something is, how far somebody may go, and what was used of a limit. What nobody has counted is
/// said to be not known: it is no nought, and no share of our own making.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_drawings.dart';
import '../cost/cost_words.dart' show digitsFor, sizeOf;

/// The steps done of the steps that are known. Where nobody has counted them it says that.
class StepsDone extends StatelessWidget {
  const StepsDone({super.key, required this.done, required this.known});

  final int? done;
  final int? known;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (done, known) = (this.done, this.known);
    final isCounted = done != null && known != null && known > 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: 4,
      children: [
        if (isCounted)
          ExcludeSemantics(
            child: ProgressBar(percent: done / known * 100, height: 6, showsTheWhole: true),
          ),
        ProseText(
          isCounted
              ? strings.plural('workforce.parts.steps.of', known, {'done': countOf(context, done)})
              : (done ?? 0) > 0
              ? strings.plural('workforce.parts.steps.done', done!)
              : strings('workforce.parts.steps.unknown'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}

/// How far an employee may go by itself, one to four, with what the level means. No level lets anything
/// out of the house.
String levelTold(Strings strings, Object? level, {bool isShort = false}) =>
    !const {1, 2, 3, 4}.contains(level)
    ? strings('workforce.parts.level.unknown')
    : isShort
    ? strings('workforce.parts.level.names.$level')
    : '${strings('workforce.parts.level.names.$level')}. ${strings('workforce.parts.level.means.$level')}';

/// A limit and what is used of it: whose it is with what is left of it, how much of how much, and the bar with today
/// on it. What nobody has counted has no bar.
class LimitLine extends StatelessWidget {
  const LimitLine(
    this.label, {
    super.key,
    required this.used,
    required this.limit,
    this.currency,
    this.decimals,
    this.isEstimated = false,
    this.estimated,
    this.state,
    this.today,
    this.isTodayNamed = false,
    this.left,
  });

  final String label;

  /// Decimal texts or numbers of the server, null where they are not known.
  final Object? used;
  final Object? limit;

  /// For money. Both amounts are in it, or they do not stand on one line.
  final String? currency;
  final int? decimals;

  /// What was used is worked out beforehand and not settled yet, all of it or as much as [estimated] says.
  final bool isEstimated;
  final Object? estimated;

  /// The word of the server: `room`, `near` or `used_up`.
  final Object? state;

  /// How much of the month is over, in hundred parts, and whether the line of today carries its word.
  final double? today;
  final bool isTodayNamed;

  /// What is left of it, in words.
  final String? left;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.parts.limit.$key');
    final (spent, most) = (double.tryParse('$used'), double.tryParse('$limit'));
    final isOver = state == 'used_up' || spent != null && most != null && spent >= most;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    Widget amount(Object? value) => currency == null
        ? Text(countOf(context, value), style: quiet)
        : MoneyText(value, currency: currency, decimals: decimals, style: quiet);
    final told = isOver ? t('over') : left;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        MergeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              NameAndFigure(
                least: told == null
                    ? 0
                    : widthOfFigure(context, told, style: context.type.titleSmall),
                way: Directionality.of(context),
                children: [
                  Text(label, style: context.type.titleSmall),
                  if (told != null)
                    Text(
                      told,
                      style: context.type.titleSmall?.copyWith(
                        color: isOver ? context.hues.coral.ink : null,
                      ),
                    )
                  else
                    const SizedBox.shrink(),
                ],
              ),
              Wrap(
                spacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  if (used == null) Text(t('unknown'), style: quiet) else amount(used),
                  if (limit == null)
                    Text(t('none'), style: quiet)
                  else ...[
                    Text(t('of'), style: quiet),
                    amount(limit),
                  ],
                  if (isEstimated) EstimateMark(t('estimated')),
                  if (state == 'near')
                    NewsMark(strings('workforce.cost.limits.near'), news: News.watch),
                ],
              ),
            ],
          ),
        ),
        if (spent != null && most != null && most > 0)
          LimitBar(
            used: spent,
            limit: most,
            estimated: isEstimated ? spent : double.tryParse('$estimated'),
            state: isOver ? 'used_up' : state,
            today: today,
            isNamed: isTodayNamed,
          ),
      ],
    );
  }
}

/// What something cost as it is known: charged, estimated and held for calls under way on one band, each by itself and
/// never one for another, and under it how much each of them is.
class SpentParts extends StatelessWidget {
  const SpentParts(this.spent, {super.key, this.currency = 'USD', this.decimals, this.high = 28});

  /// `{charged, estimated, held}`, decimal texts.
  final Json spent;
  final String currency;
  final int? decimals;
  final double high;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      PartsBar(
        spent,
        most: [for (final part in costParts) sizeOf(spent[part])].fold(0, (sum, one) => sum + one),
        high: high,
      ),
      PartsKey(
        spent,
        currency: currency,
        digits: decimals ?? digitsFor([for (final part in costParts) spent[part]]),
      ),
    ],
  );
}

/// One of what is counted: a whole disc where it holds, a ring where it does not or not yet.
class CountedDisc extends StatelessWidget {
  const CountedDisc(this.color, {super.key, this.isWhole = true, this.size = 11});

  final Color color;
  final bool isWhole;
  final double size;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: ShapeDecoration(
      color: isWhole ? color : null,
      shape: CircleBorder(side: BorderSide(color: color, width: 2)),
    ),
    child: SizedBox.square(dimension: size),
  );
}
