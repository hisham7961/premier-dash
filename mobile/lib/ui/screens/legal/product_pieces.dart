/// What the pages of the products share: the papers that run out along their days, and small answers beside each other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart' show FirstFew;

/// How much of a news a standing of a product is.
News newsOfSignal(Signal signal) => switch (signal) {
  Signal.danger => News.critical,
  Signal.warning => News.watch,
  Signal.positive => News.good,
  Signal.info || Signal.none => News.calm,
};

/// Papers on one line of days, the soonest first: what is over on coral left of today, what is still to come on amber.
class PapersAlong extends StatelessWidget {
  const PapersAlong(
    this.rows, {
    super.key,
    required this.says,
    this.most = 4,
    this.grip,
    this.foot,
  });

  /// Each by its name, what lies under it, how many days it has, its day and what a press opens.
  final List<({String name, String? under, int days, Object? on, VoidCallback? onOpen})> rows;
  final String says;
  final int most;

  /// What takes the foot of the piece they stand in, and what is said there beside the way to the rest.
  final Cuts? grip;
  final String? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return FirstFew(
      count: rows.length,
      most: most,
      builder: (context, shown, more) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          DaysAround(
            [
              for (final row in rows.take(shown))
                DayOf(
                  row.name,
                  row.days,
                  says: timeLeft(strings, row.days).text,
                  about: together(strings, [row.under, formatsOf(context).date('${row.on}')]),
                  onOpen: row.onOpen,
                ),
            ],
            says: says,
            today: strings('legal.shared.today'),
          ),
          AboveGrip(
            grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ...more,
                if (foot case final words?) SmallWords([words]),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// A small answer under a large one: what it counts, and how many.
typedef Beside = ({String words, String figure, News news});

/// Up to three of them beside each other, under each other where the letters are large.
class BesideAnswers extends StatelessWidget {
  const BesideAnswers(this.each, {super.key});

  final List<Beside> each;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.five,
    runSpacing: Space.two,
    children: [
      for (final one in each)
        MergeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(one.words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
              Text(
                isolated(one.figure),
                style: context.type.titleMedium?.copyWith(
                  color: switch (one.news) {
                    News.critical => context.shades.critical,
                    News.watch => context.shades.watch,
                    _ => null,
                  },
                ),
              ),
            ],
          ),
        ),
    ],
  );
}

/// Counts beside each other on a block, each of them the way to its list.
class CountedWays extends StatelessWidget {
  const CountedWays(this.each, {super.key});

  final List<({String words, int count, VoidCallback onOpen})> each;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.three,
    children: [
      for (final one in each)
        Expanded(
          child: MergeSemantics(
            child: Semantics(
              button: true,
              child: InkWell(
                onTap: one.onOpen,
                borderRadius: BorderRadius.circular(Corner.inner),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    // On the line of the digits: in the middle of an Arabic line the arrow would hang below them.
                    Text.rich(
                      TextSpan(
                        text: isolated(formatsOf(context).count(one.count)),
                        children: const [
                          WidgetSpan(
                            alignment: PlaceholderAlignment.aboveBaseline,
                            baseline: TextBaseline.alphabetic,
                            child: Padding(
                              padding: EdgeInsetsDirectional.only(start: Space.two),
                              child: Icon(Signs.onward, size: 18),
                            ),
                          ),
                        ],
                      ),
                      style: FigureSize.high.style(context).copyWith(height: 1.1),
                    ),
                    Text(one.words, style: context.type.titleSmall),
                  ],
                ),
              ),
            ),
          ),
        ),
    ],
  );
}
