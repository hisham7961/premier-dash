/// How far something is, how far somebody may go, and what was used of a limit. What nobody has counted is
/// said to be not known: it is no nought, and no share of our own making.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show FactRow;
import '../../strategy/parts/words.dart' show countOf;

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

/// What was used of a limit, in money or in a count: tokens, pages, minutes, attempts. No limit set is not
/// one that is used up.
class LimitLine extends StatelessWidget {
  const LimitLine(
    this.label, {
    super.key,
    required this.used,
    required this.limit,
    this.currency,
    this.decimals,
    this.isEstimated = false,
    this.says,
    this.beneath,
  });

  final String label;

  /// Decimal texts or numbers of the server, null where they are not known.
  final Object? used;
  final Object? limit;

  /// For money. Both amounts are in it, or they do not stand on one line.
  final String? currency;
  final int? decimals;

  /// What was used is worked out beforehand and not settled yet.
  final bool isEstimated;

  /// Words in place of the amounts, for a limit nothing is counted against: each run has the whole of it.
  final String? says;
  final Widget? beneath;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context).textTheme;
    String t(String key) => strings('workforce.parts.limit.$key');
    final (spent, most) = (double.tryParse('$used'), double.tryParse('$limit'));
    final isOver = spent != null && most != null && spent >= most;
    Widget amount(Object? value, TextStyle? style) => currency == null
        ? Text(countOf(context, value), style: style)
        : MoneyText(value, currency: currency, decimals: decimals, style: style);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: 4,
      children: [
        FigureRow(
          start: Text(label, style: theme.bodySmall),
          end: isOver
              ? Text(
                  t('over'),
                  style: theme.bodySmall?.copyWith(
                    color: colors.negative,
                    fontWeight: FontWeight.w500,
                  ),
                )
              : const SizedBox.shrink(),
        ),
        if (says case final words?)
          ProseText(words, style: theme.titleMedium)
        else
          Wrap(
            spacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (used == null)
                Text(t('unknown'), style: theme.bodyMedium?.copyWith(color: colors.muted))
              else
                amount(used, theme.titleMedium),
              if (limit == null)
                Text(t('none'), style: theme.bodySmall)
              else ...[
                Text(t('of'), style: theme.bodySmall),
                amount(limit, theme.bodySmall),
              ],
              if (used != null && isEstimated) Text(t('estimated'), style: theme.bodySmall),
            ],
          ),
        if (says == null && spent != null && most != null && most > 0)
          ExcludeSemantics(
            child: ProgressBar(
              percent: spent / most * 100,
              height: 6,
              showsTheWhole: true,
              tone: isOver ? colors.negative : null,
            ),
          ),
        ?beneath,
      ],
    );
  }
}

/// What something cost as it is known: charged, estimated and held for calls under way, each by itself and
/// never one for another, and together as the server adds them up.
class SpentParts extends StatelessWidget {
  const SpentParts(this.spent, {super.key, this.currency = 'USD', this.decimals});

  /// `{charged, estimated, held, total}`, decimal texts.
  final Json spent;
  final String currency;
  final int? decimals;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final part in const ['charged', 'estimated', 'held', 'total'])
        if (spent[part] case final Object amount)
          FactRow(
            Strings.of(context)('workforce.phone.spent.$part'),
            child: MoneyText(
              amount,
              currency: currency,
              decimals: decimals,
              style: part == 'total' ? Theme.of(context).textTheme.titleMedium : null,
            ),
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
