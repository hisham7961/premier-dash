/// What a page says about itself: how far it can be trusted, that something is on its way, and why there is
/// nothing.
///
/// Trust is one line ([StateLine]) however much there is to say. What is on its way is drawn in the shape it
/// will have ([Shape]). Why there is nothing is one part in three sizes ([Blank]): empty, wrong, old, forbidden,
/// off, or not known.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import '../widgets/primitives.dart' show ProseText;
import 'act.dart';
import 'mark.dart';
import 'signs.dart';
import 'tile.dart';

/// One thing that is to be known before the figures are read.
class Caution {
  const Caution({
    required this.title,
    this.body = '',
    this.points = const [],
    this.news = News.watch,
    this.sign,
    this.isGrave = false,
  });

  /// Several sentences under one name: what a figure leaves out, one after another. The line says the name alone.
  final List<String> points;

  final String title;
  final String body;
  final News news;
  final IconData? sign;

  /// The figures must not be relied on: it is said in full without a touch.
  final bool isGrave;
}

/// One line for everything that is to be known before the figures are read. It cannot be put away. A touch says
/// each of them in full; a screen reader hears them in full at once.
class StateLine extends StatefulWidget {
  const StateLine(
    this.cautions, {
    super.key,
    this.act,
    this.inFull = false,
    this.isInPiece = false,
  });

  /// At the foot of a piece it is a line of that piece: no box of its own, and its sign at the edge of the text.
  final bool isInPiece;

  /// Said in full without a touch, though nothing in it is grave.
  final bool inFull;

  /// The gravest first.
  final List<Caution> cautions;

  /// What puts it right, where something here does.
  final Widget? act;

  @override
  State<StateLine> createState() => _StateLineState();
}

class _StateLineState extends State<StateLine> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final cautions = widget.cautions;
    if (cautions.isEmpty) return const SizedBox.shrink();
    final shades = context.shades;
    final first = cautions.first;
    final tone = first.news.of(shades);
    final mayFold = !widget.inFull && !cautions.any((one) => one.isGrave);
    final inFull = _isOpen || !mayFold;
    // Beside large letters the act would leave the words a column of one word a line, so it follows them, as in [Blank].
    final isBeside = MediaQuery.textScalerOf(context).scale(10) <= 12;
    final does = widget.act == null ? null : IntrinsicWidth(child: widget.act);

    return Semantics(
      container: true,
      liveRegion: first.isGrave,
      child: Material(
        color: widget.isInPiece ? shades.tile.withValues(alpha: 0) : shades.tile,
        clipBehavior: Clip.antiAlias,
        borderRadius: BorderRadius.circular(widget.isInPiece ? Corner.mark : 22),
        child: InkWell(
          onTap: mayFold ? () => setState(() => _isOpen = !_isOpen) : null,
          child: AnimatedSize(
            duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
            curve: spring,
            alignment: AlignmentDirectional.topStart,
            child: Container(
              // The whole line is pressed, so it is as high as a finger, also with small words alone in it.
              constraints: const BoxConstraints(minHeight: 48),
              alignment: AlignmentDirectional.centerStart,
              padding: EdgeInsets.symmetric(
                horizontal: widget.isInPiece ? 0 : Space.four,
                vertical: 11,
              ),
              child: Row(
                // One line beside a button that is higher than it stands in the middle of it.
                crossAxisAlignment: does != null && isBeside && !inFull
                    ? CrossAxisAlignment.center
                    : CrossAxisAlignment.start,
                children: [
                  // What has no sign begins at the edge, and leaves no gap for one.
                  if (first.sign ?? first.news.sign case final sign?) ...[
                    Padding(
                      padding: const EdgeInsets.only(top: 1),
                      child: Icon(sign, size: 18, color: tone),
                    ),
                    const SizedBox(width: 10),
                  ],
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (!inFull)
                          Text(
                            cautions.map((one) => one.title).join(' · '),
                            semanticsLabel: cautions
                                .map((one) => ['${one.title}.', one.body, ...one.points].join(' '))
                                .join(' '),
                            style: context.type.labelLarge?.copyWith(color: tone),
                          )
                        else
                          for (final (at, one) in cautions.indexed) ...[
                            if (at > 0) const SizedBox(height: Space.three),
                            Text(
                              one.title,
                              style: context.type.labelLarge?.copyWith(color: one.news.of(shades)),
                            ),
                            for (final (at, words) in [
                              if (one.body.isNotEmpty) one.body,
                              ...one.points,
                            ].indexed)
                              Padding(
                                padding: EdgeInsets.only(top: at == 0 ? Space.one : Space.two),
                                child: ProseText(
                                  words,
                                  style: context.type.bodySmall?.copyWith(color: shades.text2),
                                ),
                              ),
                          ],
                        if (does != null && !isBeside)
                          Padding(
                            padding: const EdgeInsets.only(top: Space.two),
                            child: does,
                          ),
                      ],
                    ),
                  ),
                  // As wide as its words, as in [Blank]: a row of acts knows no end of its own.
                  if (does != null && isBeside) ...[const SizedBox(width: Space.two), does],
                  if (does == null && mayFold)
                    Padding(
                      padding: const EdgeInsetsDirectional.only(start: Space.two),
                      child: Icon(_isOpen ? Signs.up : Signs.down, size: 18, color: shades.text3),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// How much room [Blank] has.
enum Room { row, tile, page }

/// Why there is nothing, what would change that, and the act that does it.
class Blank extends StatelessWidget {
  const Blank({
    super.key,
    required this.title,
    this.body,
    this.sign = Signs.inbox,
    this.room = Room.tile,
    this.act,
  });

  final String title;
  final String? body;
  final IconData sign;
  final Room room;
  final Widget? act;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    if (room == Room.row) {
      // Beside large letters the act would leave the words no line to stand on, so it follows them.
      final isBeside = MediaQuery.textScalerOf(context).scale(10) <= 12;
      // As wide as its words: a row of acts would otherwise take all the room there is, and there is no end to it.
      final does = act == null ? null : IntrinsicWidth(child: act);

      return Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            Row(
              children: [
                Icon(sign, size: 18, color: shades.text3),
                const SizedBox(width: Space.two + 2),
                Expanded(
                  child: body == null
                      ? Text(title, style: context.type.bodyMedium)
                      : Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(title, style: context.type.titleSmall),
                            Text(body!, style: context.type.bodySmall),
                          ],
                        ),
                ),
                if (isBeside && does != null) ...[const SizedBox(width: Space.two), does],
              ],
            ),
            if (!isBeside) ?does,
          ],
        ),
      );
    }

    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 420),
        child: Padding(
          padding: EdgeInsets.symmetric(
            horizontal: Space.four,
            vertical: room == Room.page ? Space.seven : Space.five,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 56,
                height: 56,
                decoration: BoxDecoration(color: Ground.raised(context), shape: BoxShape.circle),
                child: Icon(sign, size: 24, color: shades.text2),
              ),
              const SizedBox(height: Space.four),
              Text(title, style: context.type.titleSmall, textAlign: TextAlign.center),
              if (body != null) ...[
                const SizedBox(height: Space.one),
                ProseText(body!, style: context.type.bodyMedium, textAlign: TextAlign.center),
              ],
              if (act != null) ...[const SizedBox(height: Space.four), act!],
            ],
          ),
        ),
      ),
    );
  }
}

/// The shape of what is on its way. It stands still: something that glimmers is no nearer to being there.
class Shape extends StatelessWidget {
  const Shape({super.key, this.height = 14, this.width, this.radius = Corner.mark});

  final double height;
  final double? width;
  final double radius;

  /// A tile with a headline and a figure that leads.
  static Widget figure() => const _ShapeTile(
    children: [
      Shape(width: 120),
      SizedBox(height: Space.four),
      Shape(height: 40, width: 220, radius: Corner.inner),
      SizedBox(height: Space.three),
      Shape(width: 160),
    ],
  );

  /// A sheet with [count] rows, each with a name and a figure.
  static Widget rows(int count) => _ShapeTile(
    children: [
      // What is coming has no rule between its rows, because what arrives has none either.
      for (var at = 0; at < count; at++) ...[
        if (at > 0) const SizedBox(height: Space.five + 2),
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Shape(width: at.isEven ? 150 : 110),
                  const SizedBox(height: Space.two),
                  Shape(height: 10, width: at.isEven ? 90 : 130),
                ],
              ),
            ),
            const Shape(width: 72),
          ],
        ),
      ],
    ],
  );

  /// A tile with a drawing in it.
  static Widget drawing() => _ShapeTile(
    children: [
      const Shape(width: 140),
      const SizedBox(height: Space.four),
      columns(),
    ],
  );

  /// The columns of a drawing, for a tile that holds more than them.
  static Widget columns() => SizedBox(
    height: 132,
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: Space.two,
      children: [
        for (final high in const [60.0, 92.0, 74.0, 118.0, 88.0, 132.0, 104.0])
          Expanded(
            child: Shape(height: high, radius: Corner.inner),
          ),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) => Container(
    height: height,
    width: width,
    decoration: BoxDecoration(
      color: context.shades.up,
      borderRadius: BorderRadius.circular(radius),
    ),
  );
}

class _ShapeTile extends StatelessWidget {
  const _ShapeTile({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Tile(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: children),
    ),
  );
}

/// Asks again.
class Again extends StatelessWidget {
  const Again(this.words, {super.key, required this.onPressed});

  final String words;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => Act(words, sign: Signs.sync, onPressed: onPressed);
}

/// Words in which a number goes into the next line together with the word before it, and never alone.
///
/// A number set apart (`isolated`) is let go of by the space that should hold it: it loses its marks here, which a bare
/// number does not need. Whatever else is set apart, a name or a day, stays as it is.
/// One that was set apart twice, by who wrote the number and by who wrote the line, loses both pairs.
String byItsNumber(String words) => words.replaceAllMapped(
  RegExp(
    '(?<=[^ ]) (?:[\u2066-\u2068]{2}($_bareNumber)\u2069{2}|[\u2066-\u2068]($_bareNumber)\u2069|(?=[0-9]))',
  ),
  (its) => '\u00a0${its[1] ?? its[2] ?? ''}',
);

const _bareNumber = '[0-9]+(?:[.,][0-9]+)*';
