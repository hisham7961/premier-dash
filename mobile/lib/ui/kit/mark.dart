/// What is not usual, in a shape and a word. What is usual stands as plain text and has neither.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'hatch.dart';
import 'signs.dart';

/// A state that is news.
enum News {
  good(Signs.checkCircle),
  watch(Signs.warning),
  critical(Signs.alert),

  /// The one thing on the screen that waits for this person.
  signal(Signs.flag),

  /// Usual: plain words.
  calm(null);

  const News(this.sign);

  final IconData? sign;

  Color of(Shades shades) => switch (this) {
    good => shades.good,
    watch => shades.watch,
    critical => shades.critical,
    signal => shades.signalInk,
    calm => shades.text2,
  };

  /// The news a colour of the theme stands for, for parts that were given a colour: of either theme, because
  /// a tile that leads is dark on a light page as well.
  static News from(BuildContext context, Color? color) {
    if (color == null) return calm;
    for (final of in [context.shades, Shades.light, Shades.dark]) {
      if (color == of.critical || color == of.outflow) return critical;
      if (color == of.watch) return watch;
      if (color == of.good || color == of.inflow) return good;
    }

    return calm;
  }
}

/// How a small mark is painted: in the hue of what it stands for, and as an outline ([edge]) where nothing is told.
BoxDecoration bead(
  BuildContext context,
  Color? hue, {
  double corner = Corner.pill,
  Color? edge,
  double width = 1,
}) => BoxDecoration(
  color: hue,
  borderRadius: BorderRadius.circular(corner),
  border: hue == null ? Border.all(color: edge ?? context.shades.text3, width: width) : null,
);

/// A state in a word, with its shape. [News.calm] is a word alone.
class NewsMark extends StatelessWidget {
  const NewsMark(
    this.word, {
    super.key,
    this.news = News.calm,
    this.sign,
    this.size = TypeStep.zero,
    this.isQuiet = false,
  });

  /// What is well has only its shape coloured, so that a list in which all is well stays quiet.
  final bool isQuiet;

  final String word;
  final News news;
  final IconData? sign;
  final double size;

  @override
  Widget build(BuildContext context) {
    final color = news.of(context.shades);
    final shape = sign ?? news.sign;
    final isPlain = news == News.calm || (isQuiet && news == News.good);
    final words = Text(
      word,
      style: TextStyle(
        color: isPlain ? context.shades.text2 : color,
        fontSize: size,
        height: 1.45,
        fontWeight: isPlain ? FontWeight.w400 : FontWeight.w500,
      ),
    );
    if (shape == null) return words;

    return Row(
      mainAxisSize: MainAxisSize.min,
      // Beside the first line of words that need several, and in the middle of one.
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          height: MediaQuery.textScalerOf(context).scale(size) * 1.45,
          child: Icon(shape, size: size + 3, color: color),
        ),
        const SizedBox(width: Space.one + 1),
        Flexible(child: words),
      ],
    );
  }
}

/// Says that a figure is worked out from an approximation: hatched, like everything that has not happened.
class EstimateMark extends StatelessWidget {
  const EstimateMark(this.word, {super.key, this.isSignOnly = false});

  final String word;

  /// The hatched mark alone, in a column of figures where the word would stand on every line. Whoever hears the page
  /// is told the word.
  final bool isSignOnly;

  @override
  Widget build(BuildContext context) => isSignOnly
      ? Semantics(
          label: word,
          child: SizedBox.square(
            dimension: TypeStep.zero,
            child: Hatched(radius: BorderRadius.circular(Corner.mark - 1), step: 4),
          ),
        )
      : Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox.square(
              dimension: TypeStep.zero,
              child: Hatched(radius: BorderRadius.circular(Corner.mark - 1), step: 4),
            ),
            const SizedBox(width: Space.one + 1),
            Flexible(
              child: Text(
                word,
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
          ],
        );
}
