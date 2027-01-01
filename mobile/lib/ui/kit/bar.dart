/// The places of the app, under the thumb: a black bar that floats over the foot of a phone with the round button that
/// asks beside it, and a rail along the side of anything wider. Whose figures are being read stands at the head of a
/// place on a phone and at the foot of the rail.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'head.dart' show HeadBar;
import 'light.dart';
import 'rows.dart' show NameText;
import 'signs.dart';
import 'touch.dart';

/// One place of the app: its name, its icon, and how much waits there.
typedef Place = ({String name, IconData sign, int count});

/// The words of the bar grow with the text of the phone, as far as a bar can.
TextScaler _scaler(BuildContext context) =>
    MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.35);

/// The black of the bar and the rail, in both themes, and what stands on it in its own colours.
class _Deep extends StatelessWidget {
  const _Deep({required this.corner, required this.child});

  final double corner;
  final Widget child;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.ink(context),
    child: Builder(
      builder: (context) => DecoratedBox(
        decoration: Skin.of(
          context,
          stuff: Stuff.ink,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(corner)),
        ),
        child: child,
      ),
    ),
  );
}

/// The bar of a phone. [beside] stands next to it: the round button that asks.
class PlaceBar extends StatelessWidget {
  const PlaceBar({
    super.key,
    required this.places,
    required this.chosen,
    required this.onChoose,
    this.beside,
  });

  final List<Place> places;
  final int chosen;
  final ValueChanged<int> onChoose;
  final Widget? beside;

  static const double _inset = 6;
  static const double _round = 46;
  static const double _between = 4;

  /// How far over the bar the page begins to go out.
  static const double _fade = 34;

  /// How high the bar stands.
  static double heightOf(BuildContext context) => _round + 2 * _inset;

  @override
  Widget build(BuildContext context) {
    final foot = MediaQuery.viewPaddingOf(context).bottom;

    final page = context.shades.page;

    final bar = Padding(
      padding: EdgeInsets.fromLTRB(12, 0, 12, math.max(14, foot)),
      child: SizedBox(
        height: heightOf(context),
        child: Row(
          spacing: 8,
          children: [
            Expanded(
              child: _Deep(
                corner: 29,
                child: Padding(
                  padding: const EdgeInsets.all(_inset),
                  child: LayoutBuilder(builder: (context, room) => _line(context, room.maxWidth)),
                ),
              ),
            ),
            ?beside,
          ],
        ),
      ),
    );

    // The page goes out under the bar instead of being cut by it.
    return Stack(
      clipBehavior: Clip.none,
      children: [
        Positioned(
          left: 0,
          right: 0,
          top: -_fade,
          bottom: 0,
          child: IgnorePointer(
            child: DecoratedBox(
              key: const ValueKey('fade'),
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [page.withValues(alpha: 0), page.withValues(alpha: 0.86), page],
                  stops: const [0, 0.55, 1],
                ),
              ),
            ),
          ),
        ),
        bar,
      ],
    );
  }

  /// What the sign takes beside a name, and as much room before the one as after the other.
  static const double _signed = 21 + 5 + 2 * 9;

  /// Every place is a round button; the chosen one is as long as the rest leave it and shows its name beside its sign where
  /// there is room for it. The others say theirs to whoever hears the page or holds a finger on them. The mark slides
  /// from place to place.
  Widget _line(BuildContext context, double width) {
    final others = places.length - 1;
    final style = context.type.labelMedium!.copyWith(
      fontSize: TypeStep.zero,
      fontWeight: FontWeight.w700,
    );
    final scaler = _scaler(context);
    // Few places have room for all their names, and then every one of them is written.
    final asks = [
      for (final place in places)
        _width(place.name, style, scaler, Directionality.of(context)) + _signed,
    ];
    final spare = width - _between * others - asks.fold(0.0, (sum, one) => sum + one);
    if (spare >= 0) return _named(context, asks, spare);

    // The rest give way as far as a thumb allows before the name of the place that is open is left out.
    final name = _width(places[chosen].name, style, scaler, Directionality.of(context));
    final asked = name + _signed;
    final round = math.min(
      math.min(_round, (width - _between * others) / places.length),
      math.max(44.0, (width - _between * others - asked) / others),
    );
    final own = width - others * (round + _between);
    // The largest text leaves room for the name alone, and then the name is what stands there.
    final isAlone = asked > own && name + 16 <= own && places[chosen].count == 0;
    final isNamed = asked <= own || isAlone;

    return Stack(
      children: [
        for (var index = 0; index < places.length; index++)
          _slide(
            context,
            start: index * (round + _between) + (index > chosen ? own - round : 0),
            width: index == chosen ? own : round,
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: context.shades.up,
                borderRadius: BorderRadius.circular(_round / 2),
              ),
            ),
          ),
        _slide(context, start: chosen * (round + _between), width: own, child: const _Mark()),
        for (final (index, place) in places.indexed)
          _slide(
            context,
            start: index * (round + _between) + (index > chosen ? own - round : 0),
            width: index == chosen ? own : round,
            child: PlaceKey(
              place,
              isChosen: index == chosen,
              isNamed: index == chosen && isNamed,
              hasSign: index != chosen || !isAlone,
              isLying: true,
              says: MaterialLocalizations.of(context)
                  .tabLabel(tabIndex: index + 1, tabCount: places.length),
              onTap: () => onChoose(index),
            ),
          ),
      ],
    );
  }

  /// Every place under its name, the one that is open with the room that is over.
  Widget _named(BuildContext context, List<double> asks, double spare) {
    final wide = [for (final (index, one) in asks.indexed) index == chosen ? one + spare : one];
    double start(int index) => wide.take(index).fold(0.0, (sum, one) => sum + one + _between);

    return Stack(
      children: [
        _slide(context, start: start(chosen), width: wide[chosen], child: const _Mark()),
        for (final (index, place) in places.indexed)
          _slide(
            context,
            start: start(index),
            width: wide[index],
            child: PlaceKey(
              place,
              isChosen: index == chosen,
              isLying: true,
              says: MaterialLocalizations.of(context)
                  .tabLabel(tabIndex: index + 1, tabCount: places.length),
              onTap: () => onChoose(index),
            ),
          ),
      ],
    );
  }

  Widget _slide(
    BuildContext context, {
    required double start,
    required double width,
    required Widget child,
  }) => AnimatedPositionedDirectional(
    duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.slow,
    curve: spring,
    start: start,
    top: 0,
    bottom: 0,
    width: width,
    child: child,
  );

  static double _width(String words, TextStyle style, TextScaler scaler, TextDirection direction) {
    final line = TextPainter(
      text: TextSpan(text: words, style: style),
      textDirection: direction,
      textScaler: scaler,
      maxLines: 1,
    )..layout();
    final width = line.width;
    line.dispose();

    return width.ceilToDouble();
  }
}

/// The ground of the chosen place: the one electric hue.
class _Mark extends StatelessWidget {
  const _Mark();

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: Skin.of(
      context,
      stuff: Stuff.block,
      hue: context.hues.lime,
      isLifted: false,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(27))),
    ),
  );
}

/// The round button beside the bar: the assistant, from wherever the reader is.
class AskDisc extends StatelessWidget {
  const AskDisc({super.key, required this.says, required this.onTap, this.size = 58});

  final String says;
  final VoidCallback onTap;
  final double size;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.dark(),
    child: Builder(
      builder: (context) => DecoratedBox(
        decoration: Skin.of(
          context,
          stuff: Stuff.block,
          hue: context.hues.aqua,
          shape: const CircleBorder(),
        ),
        child: IconButton(
          onPressed: onTap,
          tooltip: says,
          iconSize: 25,
          constraints: BoxConstraints.tightFor(width: size, height: size),
          style: ButtonStyle(
            fixedSize: WidgetStatePropertyAll(Size.square(size)),
            foregroundColor: WidgetStatePropertyAll(context.hues.aqua.on),
          ),
          icon: const Icon(Signs.sparkle),
        ),
      ),
    ),
  );
}

/// One place of the bar or the dock. The mark under the chosen one is drawn by whoever holds the places.
class PlaceKey extends StatelessWidget {
  const PlaceKey(
    this.place, {
    super.key,
    required this.isChosen,
    required this.onTap,
    this.isNamed = true,
    this.hasSign = true,
    this.isLying = false,
    this.says,
  });

  /// The name stands beside the sign, and not under it.
  final bool isLying;

  final Place place;
  final bool isChosen;
  final bool isNamed;
  final bool hasSign;

  /// Which of how many it is.
  final String? says;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = isChosen ? shades.onSignal : shades.text;
    final key = Flex(
      direction: isLying ? Axis.horizontal : Axis.vertical,
      mainAxisAlignment: MainAxisAlignment.center,
      mainAxisSize: isLying ? MainAxisSize.min : MainAxisSize.max,
      spacing: isLying && isNamed && hasSign ? 5 : 0,
      children: [
        if (hasSign)
          Stack(
            clipBehavior: Clip.none,
            children: [
              Icon(place.sign, size: 21, color: ink),
              if (place.count > 0)
                PositionedDirectional(
                  top: -2,
                  end: -5,
                  child: Container(
                    width: 9,
                    height: 9,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: context.hues.coral.hue,
                    ),
                  ),
                ),
            ],
          ),
        if (isNamed)
          Text(
            place.name,
            maxLines: 1,
            softWrap: false,
            overflow: TextOverflow.fade,
            textScaler: _scaler(context),
            style: context.type.labelMedium?.copyWith(
              fontSize: TypeStep.zero,
              height: 1.5,
              fontWeight: isChosen ? FontWeight.w700 : FontWeight.w500,
              color: ink,
            ),
          ),
      ],
    );

    return Semantics(
      container: true,
      button: true,
      selected: isChosen,
      label: [
        place.name,
        ?says,
        // The dot on the sign says it to whoever sees it.
        if (place.count > 0) Strings.of(context).plural('nav.waiting', place.count),
      ].join('\n'),
      onTap: onTap,
      child: Tooltip(
        message: place.name,
        excludeFromSemantics: true,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          excludeFromSemantics: true,
          onTap: () {
            if (!isChosen) Feel.choose();
            onTap();
          },
          child: ExcludeSemantics(
            child: SizedBox.expand(
              // While the mark slides there is less room than the name takes.
              child: isLying ? FittedBox(fit: BoxFit.scaleDown, child: key) : key,
            ),
          ),
        ),
      ),
    );
  }
}

/// The mark of a company: its first letter on its own colour, by which it is known in every list before its name is read.
/// Without a colour it stands for several of them together.
class WhoseMark extends StatelessWidget {
  const WhoseMark(this.name, {super.key, this.colour, this.size = 42});

  final String name;
  final Color? colour;
  final double size;

  @override
  Widget build(BuildContext context) {
    final fill = colour ?? context.shades.bone;
    final light = fill.computeLuminance();
    // The darker or the lighter of the two, whichever is told apart better on it.
    final ink = colour == null
        ? context.shades.onBone
        : 1.05 / (light + 0.05) > (light + 0.05) / 0.05
        ? const Color(0xFFFFFFFF)
        : const Color(0xFF000000);

    return ExcludeSemantics(
      child: Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(size * 0.35)),
        child: colour == null
            ? Icon(Signs.layers, size: size * 0.5, color: ink)
            : Text(
                name.characters.take(1).toString().toUpperCase(),
                textScaler: TextScaler.noScaling,
                style: context.type.titleLarge?.copyWith(
                  height: 1.1,
                  fontSize: size * 0.46,
                  color: ink,
                ),
              ),
      ),
    );
  }
}

/// Whose figures these are, at the head of a place of the app and at the foot of the rail. A press opens the choice, a
/// stroke along the line takes the next one, and both are felt.
class WhoseKey extends StatefulWidget {
  const WhoseKey({
    super.key,
    required this.name,
    required this.says,
    required this.hint,
    required this.spoken,
    required this.next,
    required this.before,
    required this.onTap,
    required this.onStep,
    this.isWide = false,
    this.about,
    this.title,
    this.colour,
  });

  /// The company's own colour, on its mark. Without it several stand here together.
  final Color? colour;

  /// Quiet under it: the days it is shown for.
  final String? about;

  /// The name of the page, where that leads and whose it is stands under it.
  final Widget? title;

  /// Short enough to stand here. [spoken] is the whole of it.
  final String name;

  /// What the button is for.
  final String says;
  final String hint;
  final String spoken;

  /// What a stroke either way would bring, for whoever hears the page.
  final String next;
  final String before;
  final VoidCallback onTap;

  /// The next one along the line, or the one before.
  final ValueChanged<int> onStep;

  /// In the dock, over its whole width.
  final bool isWide;

  @override
  State<WhoseKey> createState() => _WhoseKeyState();
}

class _WhoseKeyState extends State<WhoseKey> {
  /// How far the finger has gone, and which way the last one came in.
  double _gone = 0;
  int _way = 1;

  void _step(int way) {
    Feel.choose();
    setState(() => _way = way);
    widget.onStep(way);
  }

  void _let(DragEndDetails _) {
    final gone = _gone;
    setState(() => _gone = 0);
    if (gone.abs() < 24) return;
    // The next one lies where the line goes on, and is pulled in from there.
    final rtl = Directionality.of(context) == TextDirection.rtl;
    _step((gone < 0) == rtl ? -1 : 1);
  }

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final still = MediaQuery.disableAnimationsOf(context);
    final way = Directionality.of(context) == TextDirection.rtl ? -_way : _way;

    return Semantics(
      container: true,
      button: true,
      label: widget.says,
      hint: widget.hint,
      value: widget.spoken,
      increasedValue: widget.next,
      decreasedValue: widget.before,
      onIncrease: () => _step(1),
      onDecrease: () => _step(-1),
      onTap: widget.onTap,
      child: ExcludeSemantics(
        child: Tooltip(
          message: widget.spoken,
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () {
              Feel.choose();
              widget.onTap();
            },
            onHorizontalDragUpdate: (drag) => setState(() => _gone += drag.delta.dx),
            onHorizontalDragEnd: _let,
            onHorizontalDragCancel: () => setState(() => _gone = 0),
            child: Transform.translate(
              offset: Offset(_gone.clamp(-28.0, 28.0) * 0.6, 0),
              child: AnimatedSwitcher(
                duration: still ? Duration.zero : Time.base,
                switchInCurve: spring,
                layoutBuilder: (now, before) =>
                    Stack(alignment: AlignmentDirectional.centerStart, children: [...before, ?now]),
                transitionBuilder: (child, coming) => FadeTransition(
                  opacity: coming,
                  child: SlideTransition(
                    position: Tween(
                      begin: Offset(child.key == ValueKey(widget.name) ? way * 0.3 : way * -0.3, 0),
                      end: Offset.zero,
                    ).animate(coming),
                    child: child,
                  ),
                ),
                child: KeyedSubtree(
                  key: ValueKey(widget.name),
                  child: widget.isWide ? _atTheFoot(context, shades) : _atTheHead(context, shades),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _atTheHead(BuildContext context, Shades shades) {
    final quiet = context.type.bodySmall?.copyWith(height: 1.3, color: shades.text2);
    final about = widget.about?.replaceAll(' ', '\u00A0');
    final name = widget.title == null
        ? NameText(
            widget.name,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: context.type.titleMedium?.copyWith(height: 1.2, fontWeight: FontWeight.w700),
          )
        : Text(
            // Each keeps its own direction, and the days are never broken in two.
            ['\u2068${widget.name}\u2069', ?about].join(' · '),
            maxLines: 2,
            textWidthBasis: TextWidthBasis.longestLine,
            overflow: TextOverflow.ellipsis,
            style: quiet,
          );

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: HeadBar.most,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            WhoseMark(widget.name, colour: widget.colour),
            const SizedBox(width: 10),
            Flexible(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ?widget.title,
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: 3,
                    children: [
                      Flexible(child: name),
                      Icon(Signs.upDown, size: 14, color: shades.text3),
                    ],
                  ),
                  if (widget.title == null && about != null)
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text(about, style: quiet),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _atTheFoot(BuildContext context, Shades shades) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.two),
    child: MediaQuery.withNoTextScaling(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        spacing: 6,
        children: [
          WhoseMark(widget.name, colour: widget.colour, size: 44),
          SizedBox(
            width: double.infinity,
            child: NameText(
              widget.name,
              maxLines: 3,
              overflow: TextOverflow.ellipsis,
              textAlign: TextAlign.center,
              style: context.type.labelMedium?.copyWith(
                fontSize: MediaQuery.textScalerOf(context)
                    .clamp(maxScaleFactor: 1.15)
                    .scale(TypeStep.zero),
                height: 1.25,
                color: shades.text,
              ),
            ),
          ),
          Icon(Signs.upDown, size: 16, color: shades.text3),
        ],
      ),
    ),
  );
}

/// What stands at the head of every place of the app on a phone: whose figures these are. A page that is gone into
/// stands over the places and has its own name and the way back there.
class HeadOfPlaces extends InheritedWidget {
  const HeadOfPlaces({super.key, required this.whose, this.hasAsk = false, required super.child});

  /// Built with the name of the page, or with none where whose it is leads.
  final Widget Function(Widget? title)? whose;

  /// The assistant stands beside the places already, so that no page needs a second way to it in its head.
  final bool hasAsk;

  static HeadOfPlaces? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<HeadOfPlaces>();

  @override
  bool updateShouldNotify(HeadOfPlaces old) =>
      (old.whose == null) != (whose == null) || old.hasAsk != hasAsk;
}

/// The rail of a wide window: black, with the same places from the top down, the round button that asks, and whose
/// figures these are at its foot.
class Dock extends StatelessWidget {
  const Dock({
    super.key,
    required this.places,
    required this.chosen,
    required this.onChoose,
    this.beside,
    this.ask,
  });

  final List<Place> places;
  final int chosen;
  final ValueChanged<int> onChoose;
  final Widget? beside;
  final Widget? ask;

  static const double width = 108;

  @override
  Widget build(BuildContext context) {
    final high = 34 + _scaler(context).scale(TypeStep.zero) * 1.5 + 18;

    return SafeArea(
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(12, 12, 0, 14),
        child: SizedBox(
          width: width - 12,
          child: _Deep(
            corner: 30,
            child: ClipRRect(
              borderRadius: BorderRadius.circular(30),
              child: LayoutBuilder(
                builder: (context, room) => SingleChildScrollView(
                  child: ConstrainedBox(
                    constraints: BoxConstraints(minHeight: room.maxHeight),
                    child: Padding(
                      padding: const EdgeInsets.all(8),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          SizedBox(
                            height: high * places.length,
                            child: Stack(
                              children: [
                                AnimatedPositioned(
                                  duration: MediaQuery.disableAnimationsOf(context)
                                      ? Duration.zero
                                      : Time.slow,
                                  curve: spring,
                                  top: high * chosen + 2,
                                  left: 0,
                                  right: 0,
                                  height: high - 4,
                                  child: const _Mark(),
                                ),
                                Column(
                                  children: [
                                    for (final (index, place) in places.indexed)
                                      SizedBox(
                                        height: high,
                                        child: PlaceKey(
                                          place,
                                          isChosen: index == chosen,
                                          says: MaterialLocalizations.of(
                                            context,
                                          ).tabLabel(tabIndex: index + 1, tabCount: places.length),
                                          onTap: () => onChoose(index),
                                        ),
                                      ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          Padding(
                            padding: const EdgeInsets.only(top: 24),
                            child: Column(spacing: 18, children: [?ask, ?beside]),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
