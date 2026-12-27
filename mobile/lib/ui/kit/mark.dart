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

  /// The news a colour of the theme stands for, for parts that were given a colour.
  static News from(BuildContext context, Color? color) {
    final shades = context.shades;
    if (color == null || color == shades.text2 || color == shades.text3) return calm;
    if (color == shades.critical || color == shades.outflow) return critical;
    if (color == shades.watch) return watch;
    if (color == shades.good || color == shades.inflow) return good;
    return calm;
  }
}

/// A state in a word, with its shape. [News.calm] is a word alone.
class NewsMark extends StatelessWidget {
  const NewsMark(
    this.word, {
    super.key,
    this.news = News.calm,
    this.sign,
    this.size = TypeStep.zero,
  });

  final String word;
  final News news;
  final IconData? sign;
  final double size;

  @override
  Widget build(BuildContext context) {
    final color = news.of(context.shades);
    final shape = sign ?? news.sign;
    final words = Text(
      word,
      style: TextStyle(
        color: color,
        fontSize: size,
        height: 1.45,
        fontWeight: news == News.calm ? FontWeight.w400 : FontWeight.w500,
      ),
    );
    if (shape == null) return words;

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(shape, size: size + 3, color: color),
        const SizedBox(width: Space.one + 1),
        Flexible(child: words),
      ],
    );
  }
}

/// Says that a figure is worked out from an approximation: hatched, like everything that has not happened.
class EstimateMark extends StatelessWidget {
  const EstimateMark(this.word, {super.key});

  final String word;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      SizedBox.square(
        dimension: TypeStep.zero,
        child: Hatched(radius: BorderRadius.circular(Corner.mark - 1), step: 4),
      ),
      const SizedBox(width: Space.one + 1),
      Flexible(
        child: Text(word, style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ),
    ],
  );
}
