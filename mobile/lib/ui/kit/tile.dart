/// The piece a page is built of: one ground, one headline, one thing said.
///
/// A tile knows what it stands on. Inside another one it draws no second box and takes no second edge, so
/// parts can be put together freely and the page still has two levels.
library;

import 'dart:math' as math;

import 'package:flutter/rendering.dart';
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import '../widgets/primitives.dart' show AmountsWhole, ProseText;
import 'act.dart';
import 'light.dart';
import 'rows.dart' show FiguresTogether;
import 'signs.dart';

/// What a tile is on its page.
enum Rank {
  /// The figure or the finding of the page. Black in the light theme as well.
  lead,
  usual,

  /// The one thing that waits for this person: a block of lime. One on a screen.
  signal,

  /// Words on the page itself, with no ground under them.
  quiet,
}

/// Whether what is drawn here stands on a tile already.
class Ground extends StatelessWidget {
  const Ground({super.key, required this.child, this.isSheet = false});

  final Widget child;

  /// What lies over the page is the lightest ground in the dark, and what stands on it is a well in it.
  final bool isSheet;

  static bool isUnder(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_Under>() != null;

  /// The ground of a button, a choice or a search field where it stands: that of a tile on the page, and the
  /// next one on a tile.
  static Color raised(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_Under>()?.raised ?? context.shades.tile;

  @override
  Widget build(BuildContext context) {
    final (shades, theme) = (context.shades, Theme.of(context));
    // Within another one of the same colours nothing changes.
    final under = context.dependOnInheritedWidgetOfExactType<_Under>();
    if (under?.shades == shades) return child;
    final raised = isSheet && theme.brightness == Brightness.dark ? shades.tile : shades.up;

    return _Under(
      shades,
      raised,
      // What stands on the page as a ground of its own is one step higher on a tile.
      child: ChipTheme(
        data: theme.chipTheme.copyWith(
          color: WidgetStateProperty.resolveWith(
            (now) => now.contains(WidgetState.selected) ? shades.bone : raised,
          ),
        ),
        child: OutlinedButtonTheme(
          data: OutlinedButtonThemeData(
            style: theme.outlinedButtonTheme.style?.copyWith(
              backgroundColor: WidgetStatePropertyAll(raised),
            ),
          ),
          child: child,
        ),
      ),
    );
  }
}

class _Under extends InheritedWidget {
  const _Under(this.shades, this.raised, {required super.child});

  final Shades shades;
  final Color raised;

  @override
  bool updateShouldNotify(_Under old) => old.shades != shades || old.raised != raised;
}

class Tile extends StatelessWidget {
  const Tile({
    super.key,
    this.title,
    this.about,
    this.beside,
    this.onOpen,
    this.openSays,
    this.rank = Rank.usual,
    this.padding = room,
    this.gap = Space.three,
    this.matter,
    this.block,
    this.grip,
    required this.child,
  });

  /// What it is about, for the hue of the drawing in it.
  final HueStep Function(Spectrum hues)? matter;

  /// Makes the whole of it a block of colour. One to three of them in a window, beside the one that needs somebody.
  final HueStep Function(Spectrum hues)? block;

  /// The corners taken out of it for its neighbours.
  final Cuts? grip;

  /// The room every tile has inside.
  static const EdgeInsets room = EdgeInsets.fromLTRB(20, 18, 20, 20);

  /// What the head keeps clear at its end, where the corner is cut for the button.
  static const double besideTheButton = 46;

  /// What it says, as a sentence where the answer holds one.
  final String? title;

  /// Quiet, behind the title: its period, its count.
  final String? about;

  /// At the end of the headline.
  final Widget? beside;

  /// Cuts the corner and sets a round button into it. It is given the context of the tile, out of which
  /// `growPage` lets the page grow.
  final void Function(BuildContext tile)? onOpen;
  final String? openSays;
  final Rank rank;
  final EdgeInsetsGeometry padding;
  final double gap;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final hue = rank == Rank.signal ? context.hues.lime : block?.call(context.hues);
    // What stands on black or on a block of colour follows its ground, in both themes.
    final theme = hue != null
        ? AppTheme.block(hue)
        : rank == Rank.lead
        ? AppTheme.ink(context)
        : null;

    return theme == null
        ? _tile(context)
        : Theme(
            data: theme,
            child: Builder(builder: _tile),
          );
  }

  Widget _tile(BuildContext context) {
    final shades = context.shades;
    final isWithin = Ground.isUnder(context);
    final hue = context.hues.block;
    final isBare = rank == Rank.quiet || (isWithin && rank == Rank.usual && block == null);
    final ink = shades.text;
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        // A panel that is named only by what stands quietly over it — a currency, a period — keeps that
        // line. It used to be dropped unless the panel also had a heading, which lost a figure's currency
        // without saying so.
        if (title != null || about != null || beside != null) ...[
          Padding(
            padding: EdgeInsetsDirectional.only(
              end: onOpen != null && !isBare ? besideTheButton : 0,
            ),
            child: Headline(title ?? '', about: about, beside: beside, ink: ink),
          ),
          SizedBox(height: gap),
        ],
        FiguresTogether(child: child),
      ],
    );
    if (isBare) {
      return isWithin
          ? body
          : Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.two),
              child: body,
            );
    }

    final stuff = hue != null
        ? Stuff.block
        : rank == Rank.lead
        ? Stuff.ink
        : Stuff.tile;
    final cuts = Cuts(
      topStart: grip?.topStart,
      topEnd: onOpen == null ? grip?.topEnd : const Size.square(CutCorner.cut),
      bottomStart: grip?.bottomStart,
      bottomEnd: grip?.bottomEnd,
    );
    final content = matter == null ? body : InHue(matter!, child: body);
    final surface = Skinned(
      skin: Skin.of(
        context,
        stuff: stuff,
        hue: hue,
        shape: cuts.isEmpty ? null : CutCorner(Directionality.of(context), cuts: cuts),
      ),
      child: DefaultTextStyle.merge(
        style: context.type.bodyMedium,
        child: Ground(
          child: Padding(padding: padding, child: content),
        ),
      ),
    );
    if (onOpen == null) return surface;

    return Stack(
      children: [
        SizedBox(width: double.infinity, child: surface),
        PositionedDirectional(
          top: 0,
          end: 0,
          child: _InTheCut(
            says:
                openSays ?? '${Strings.of(context)('kit.open')}${title == null ? '' : ': $title'}',
            onPressed: () => onOpen!(context),
          ),
        ),
      ],
    );
  }
}

/// The round button in the cut corner: of the same stuff as a plain tile, and black beside a block of colour.
class _InTheCut extends StatelessWidget {
  const _InTheCut({required this.says, required this.onPressed});

  final String says;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final isPlain = context.hues.block == null && context.shades.page != Shades.dark.page;

    return DecoratedBox(
      decoration: Skin.of(
        context,
        stuff: isPlain ? Stuff.tile : Stuff.ink,
        shape: const CircleBorder(),
      ),
      child: RoundAct(
        Signs.openIn,
        ground: const Color(0x00000000),
        ink: isPlain ? context.shades.text : Shades.dark.text,
        size: CutCorner.cut - CutCorner.gap,
        says: says,
        onPressed: onPressed,
      ),
    );
  }
}

/// The headline of a tile: what it says, quiet what it is about, and something at its end.
class Headline extends StatelessWidget {
  const Headline(this.title, {super.key, this.about, this.beside, this.ink, this.style});

  final String title;
  final String? about;
  final Widget? beside;
  final Color? ink;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    String whole(String text) => isRight ? isolateFiguresInProse(text) : text;
    final type = (style ?? context.type.titleSmall)?.copyWith(color: ink);
    final words = Semantics(
      header: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (title.isNotEmpty) AmountsWhole.of(whole(title), style: type),
          if (about != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: AmountsWhole.of(
                whole(about!),
                style: context.type.bodySmall?.copyWith(
                  color: ink?.withValues(alpha: 0.78) ?? context.shades.text3,
                ),
              ),
            ),
        ],
      ),
    );
    if (beside == null) return words;

    return Row(
      children: [
        Expanded(child: words),
        const SizedBox(width: Space.two),
        beside!,
      ],
    );
  }
}

/// The corners taken out of a piece, each as wide and as high as its neighbour and the gap need.
@immutable
class Cuts {
  const Cuts({this.topStart, this.topEnd, this.bottomStart, this.bottomEnd});

  final Size? topStart;
  final Size? topEnd;
  final Size? bottomStart;
  final Size? bottomEnd;

  bool get isEmpty =>
      topStart == null && topEnd == null && bottomStart == null && bottomEnd == null;

  Cuts operator *(double t) => Cuts(
    topStart: topStart == null ? null : topStart! * t,
    topEnd: topEnd == null ? null : topEnd! * t,
    bottomStart: bottomStart == null ? null : bottomStart! * t,
    bottomEnd: bottomEnd == null ? null : bottomEnd! * t,
  );

  @override
  bool operator ==(Object other) =>
      other is Cuts &&
      other.topStart == topStart &&
      other.topEnd == topEnd &&
      other.bottomStart == bottomStart &&
      other.bottomEnd == bottomEnd;

  @override
  int get hashCode => Object.hash(topStart, topEnd, bottomStart, bottomEnd);
}

/// The outline of a piece with corners taken out of it, for a round button or for a neighbour that grips into it. Every
/// turn is round, inwards as well as outwards.
class CutCorner extends ShapeBorder {
  const CutCorner(
    this.way, {
    this.cuts = const Cuts(topEnd: Size.square(cut)),
    this.radius = Corner.tile,
  });

  /// The room of a round button and the gap around it.
  static const double cut = 56;

  /// Between two pieces.
  static const double gap = 10;

  final TextDirection way;
  final Cuts cuts;
  final double radius;

  @override
  EdgeInsetsGeometry get dimensions => EdgeInsets.zero;

  @override
  ShapeBorder scale(double t) => CutCorner(way, cuts: cuts * t, radius: radius * t);

  @override
  Path getInnerPath(Rect rect, {TextDirection? textDirection}) => getOuterPath(rect);

  @override
  Path getOuterPath(Rect rect, {TextDirection? textDirection}) {
    final (w, h) = (rect.width, rect.height);
    Size? fit(Size? of) =>
        of == null || of.width > w - 24 || of.height > h - 24 || of.isEmpty ? null : of;
    final (ts, te) = (fit(cuts.topStart), fit(cuts.topEnd));
    final (bs, be) = (fit(cuts.bottomStart), fit(cuts.bottomEnd));
    final points = [
      if (ts == null)
        Offset.zero
      else ...[
        Offset(0, ts.height),
        Offset(ts.width, ts.height),
        Offset(ts.width, 0),
      ],
      if (te == null)
        Offset(w, 0)
      else ...[
        Offset(w - te.width, 0),
        Offset(w - te.width, te.height),
        Offset(w, te.height),
      ],
      if (be == null)
        Offset(w, h)
      else ...[
        Offset(w, h - be.height),
        Offset(w - be.width, h - be.height),
        Offset(w - be.width, h),
      ],
      if (bs == null)
        Offset(0, h)
      else ...[
        Offset(bs.width, h),
        Offset(bs.width, h - bs.height),
        Offset(0, h - bs.height),
      ],
    ];
    final isRight = way == TextDirection.rtl;
    final turned = [
      for (final at in points) rect.topLeft + (isRight ? Offset(w - at.dx, at.dy) : at),
    ];
    final path = Path();
    for (final (index, at) in turned.indexed) {
      final before = turned[(index + turned.length - 1) % turned.length];
      final after = turned[(index + 1) % turned.length];
      final (into, out) = (before - at, after - at);
      final r = [radius, into.distance / 2, out.distance / 2].reduce(math.min);
      final from = into.distance == 0 ? at : at + into / into.distance * r;
      final to = out.distance == 0 ? at : at + out / out.distance * r;
      index == 0 ? path.moveTo(from.dx, from.dy) : path.lineTo(from.dx, from.dy);
      path.arcToPoint(
        to,
        radius: Radius.circular(r),
        clockwise:
            (at.dx - before.dx) * (after.dy - at.dy) - (at.dy - before.dy) * (after.dx - at.dx) > 0,
      );
    }

    return path..close();
  }

  @override
  void paint(Canvas canvas, Rect rect, {TextDirection? textDirection}) {}

  @override
  bool operator ==(Object other) =>
      other is CutCorner && other.way == way && other.cuts == cuts && other.radius == radius;

  @override
  int get hashCode => Object.hash(way, cuts, radius);
}

/// Two pieces that grip into each other, one above the other: the foot of the upper one goes on beside the head of the
/// lower one. Each is built with the corner that is to be taken out of it. Where the window has room for two columns
/// they stand beside each other, both whole, and are built with no corner.
class Gripping extends StatelessWidget {
  const Gripping({
    super.key,
    required this.above,
    required this.below,
    this.share = 0.5,
    this.deep = 62,
    this.isBeside = true,
    this.beneath = const [],
  });

  /// What follows the two: under both of them in a narrow window. In a wide one each stands under whichever of the two
  /// columns ends higher, so that no hole is left beside a tall piece; there it stays, also when a piece is opened.
  final List<Widget> beneath;

  /// In a wide window they come beside each other. Not where the lower one holds a third with its own foot.
  final bool isBeside;

  final Widget Function(Cuts? cuts) above;

  /// Null where nothing waits: the first piece stands whole, and what follows beside it where there is room.
  final Widget Function(Cuts? cuts)? below;

  /// From here on a piece has the width of a phone beside another.
  static const double beside = 680;

  /// Whether there is room for it: under each other, and with words that stand in half a line.
  static bool isFor(BuildContext context) => MediaQuery.textScalerOf(context).scale(10) <= 13;

  /// How much of the width the foot of the upper one keeps.
  final double share;

  /// How far they go into each other.
  final double deep;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      const gap = CutCorner.gap;
      if (isBeside && room.maxWidth >= beside && (below != null || beneath.isNotEmpty)) {
        return _Beside(
          gap: gap,
          way: Directionality.of(context),
          children: [above(null), ?below?.call(null), ...beneath],
        );
      }
      final lower = below;
      if (lower == null) return _with(above(null));
      final foot = ((room.maxWidth - gap) * share).roundToDouble();

      return _with(
        _Hooked(
          overlap: deep - gap,
          children: [
            above(Cuts(bottomEnd: Size(room.maxWidth - foot, deep))),
            lower(Cuts(topStart: Size(foot + gap, deep))),
          ],
        ),
      );
    },
  );

  Widget _with(Widget first) => beneath.isEmpty
      ? first
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: CutCorner.gap,
          children: [first, ...beneath],
        );
}

/// What stands in the head of a lower piece beside the foot that grips into it.
class BesideGrip extends StatelessWidget {
  const BesideGrip(this.grip, {super.key, required this.child});

  final Cuts? grip;
  final Widget child;

  @override
  Widget build(BuildContext context) => switch (grip?.topStart) {
    null => child,
    final notch => Container(
      constraints: BoxConstraints(minHeight: notch.height),
      alignment: AlignmentDirectional.topStart,
      padding: EdgeInsetsDirectional.only(top: 15, start: notch.width - Tile.room.left + 14),
      child: child,
    ),
  };
}

/// What stands at the foot of an upper piece beside the head that grips into it: no wider than that foot, and at least as high, so that
/// nothing over it comes to lie in the corner that is taken out. Without words of its own it keeps the room alone, and a little
/// more, so that a drawing over it stands clear of the corner.
///
/// Half a line is the place of something short. A sentence that would become a narrow column there has the whole width, over the
/// corner.
class AboveGrip extends StatelessWidget {
  const AboveGrip(this.grip, {super.key, this.child, this.isRead = false});

  final Cuts? grip;
  final Widget? child;

  /// Sentences that somebody reads, in whatever they are laid out. A sentence alone is known as one.
  final bool isRead;

  /// Whether this stands beside the corner that is taken out: a quiet act there has half the line, and is words at the edge of the text.
  static bool isAround(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_Narrowed>() != null;

  @override
  Widget build(BuildContext context) => switch (grip?.bottomEnd) {
    null => child ?? const SizedBox.shrink(),
    final notch when child != null && (isRead || child is ProseText || child is Text) => _ReadAbove(
      deep: notch.height - Tile.room.bottom,
      corner: notch.width - Tile.room.right + Space.one,
      way: Directionality.of(context),
      child: _Narrowed(child: child!),
    ),
    final notch => Container(
      constraints: BoxConstraints(
        minHeight: notch.height - Tile.room.bottom + (child == null ? Space.two : 0),
      ),
      alignment: AlignmentDirectional.topStart,
      padding: EdgeInsetsDirectional.only(end: notch.width - Tile.room.right + Space.one),
      child: switch (child) {
        null => null,
        final words => _Narrowed(child: words),
      },
    ),
  };
}

/// Lays out what is read above a corner: beside it while it is no higher than the corner (two lines), over it in the whole width where it is.
class _ReadAbove extends SingleChildRenderObjectWidget {
  const _ReadAbove({
    required this.deep,
    required this.corner,
    required this.way,
    required super.child,
  });

  final double deep;
  final double corner;
  final TextDirection way;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderReadAbove(deep, corner, way);

  @override
  void updateRenderObject(BuildContext context, _RenderReadAbove object) => object
    ..deep = deep
    ..corner = corner
    ..way = way
    ..markNeedsLayout();
}

class _RenderReadAbove extends RenderShiftedBox {
  _RenderReadAbove(this.deep, this.corner, this.way) : super(null);

  double deep;
  double corner;
  TextDirection way;

  double _beside(double width) => math.max(0, width - corner);

  /// Whether it is too much for the room beside the corner, and the whole width makes it lower.
  bool _isOver(double width) {
    if (!width.isFinite) return false;
    final narrow = child!.getMaxIntrinsicHeight(_beside(width));

    return narrow > deep * 1.2 && child!.getMaxIntrinsicHeight(width) < narrow;
  }

  double _highAt(double width) {
    final isOver = _isOver(width);
    final high = child!.getMaxIntrinsicHeight(isOver ? width : _beside(width));

    return isOver ? high + deep : math.max(deep, high);
  }

  @override
  double computeMinIntrinsicHeight(double width) => _highAt(width);

  @override
  double computeMaxIntrinsicHeight(double width) => _highAt(width);

  @override
  double computeMinIntrinsicWidth(double height) => child!.getMinIntrinsicWidth(height) + corner;

  @override
  double computeMaxIntrinsicWidth(double height) => child!.getMaxIntrinsicWidth(height) + corner;

  @override
  Size computeDryLayout(BoxConstraints constraints) {
    final isOver = _isOver(constraints.maxWidth);
    final inner = child!.getDryLayout(_room(constraints, isOver: isOver));

    return _sizeOf(constraints, inner, isOver: isOver);
  }

  BoxConstraints _room(BoxConstraints constraints, {required bool isOver}) =>
      BoxConstraints(maxWidth: isOver ? constraints.maxWidth : _beside(constraints.maxWidth));

  Size _sizeOf(BoxConstraints constraints, Size inner, {required bool isOver}) =>
      constraints.constrain(
        Size(
          constraints.maxWidth.isFinite ? constraints.maxWidth : inner.width + corner,
          isOver ? inner.height + deep : math.max(deep, inner.height),
        ),
      );

  @override
  void performLayout() {
    final isOver = _isOver(constraints.maxWidth);
    child!.layout(_room(constraints, isOver: isOver), parentUsesSize: true);
    size = _sizeOf(constraints, child!.size, isOver: isOver);
    (child!.parentData! as BoxParentData).offset = Offset(
      way == TextDirection.rtl ? size.width - child!.size.width : 0,
      0,
    );
  }
}

class _Narrowed extends InheritedWidget {
  const _Narrowed({required super.child});

  @override
  bool updateShouldNotify(_Narrowed old) => false;
}

/// Two columns of one width: the first two pieces head them, and each one after goes where there is most room above it.
class _Beside extends MultiChildRenderObjectWidget {
  const _Beside({required this.gap, required this.way, required super.children});

  final double gap;
  final TextDirection way;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderBeside(gap, way);

  @override
  void updateRenderObject(BuildContext context, _RenderBeside object) => object
    ..gap = gap
    ..way = way
    ..markNeedsLayout();
}

class _BesideData extends ContainerBoxParentData<RenderBox> {
  /// The column it was laid into first. A piece that is opened later moves nothing to the other side.
  int? column;
}

class _RenderBeside extends RenderBox
    with
        ContainerRenderObjectMixin<RenderBox, _BesideData>,
        RenderBoxContainerDefaultsMixin<RenderBox, _BesideData> {
  _RenderBeside(this.gap, this.way);

  double gap;
  TextDirection way;

  /// The width the columns were chosen for.
  double? _chosenFor;

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! _BesideData) child.parentData = _BesideData();
  }

  @override
  void performLayout() {
    final all = constraints.maxWidth;
    final own = (all - gap) / 2;
    final isNew = _chosenFor != all;
    _chosenFor = all;
    final down = [0.0, 0.0];
    for (final (index, child) in getChildrenAsList().indexed) {
      final data = child.parentData! as _BesideData;
      child.layout(BoxConstraints.tightFor(width: own), parentUsesSize: true);
      final column = switch (index) {
        0 || 1 => index,
        _ when !isNew && data.column != null => data.column!,
        _ => down[0] < down[1] ? 0 : 1,
      };
      data.column = column;
      final top = down[column] == 0 || child.size.height == 0 ? down[column] : down[column] + gap;
      final isRight = (column == 0) == (way == TextDirection.rtl);
      data.offset = Offset(isRight ? own + gap : 0, top);
      down[column] = top + child.size.height;
    }
    _endTogether(own, down);
    size = constraints.constrain(Size(all, math.max(down[0], down[1])));
  }

  /// What a piece may be higher than what it holds, so that it ends where the one beside it does. Where more is missing the
  /// page has something to put there ([Gripping.beneath]), and a piece is not blown up to fill a hole.
  static const double _room = 0.5;

  void _endTogether(double own, List<double> down) {
    final missing = (down[0] - down[1]).abs();
    final short = down[0] < down[1] ? 0 : 1;
    final last = getChildrenAsList()
        .where(
          (child) => (child.parentData! as _BesideData).column == short && child.size.height > 0,
        )
        .lastOrNull;
    if (last == null || missing < 1 || missing > last.size.height * _room) return;
    final high = last.size.height + missing;
    last.layout(
      BoxConstraints(minWidth: own, maxWidth: own, minHeight: high),
      parentUsesSize: true,
    );
    down[short] = math.max(down[0], down[1]) - high + last.size.height;
  }

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      defaultHitTestChildren(result, position: position);

  @override
  void paint(PaintingContext context, Offset offset) => defaultPaint(context, offset);
}

class _Hooked extends MultiChildRenderObjectWidget {
  const _Hooked({required this.overlap, required super.children});

  final double overlap;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderHooked(overlap);

  @override
  void updateRenderObject(BuildContext context, _RenderHooked object) => object.overlap = overlap;
}

class _HookedData extends ContainerBoxParentData<RenderBox> {}

class _RenderHooked extends RenderBox
    with
        ContainerRenderObjectMixin<RenderBox, _HookedData>,
        RenderBoxContainerDefaultsMixin<RenderBox, _HookedData> {
  _RenderHooked(this._overlap);

  double _overlap;
  set overlap(double value) {
    if (value == _overlap) return;
    _overlap = value;
    markNeedsLayout();
  }

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! _HookedData) child.parentData = _HookedData();
  }

  Size _set(BoxConstraints room, Size Function(RenderBox child, BoxConstraints room) lay) {
    final own = BoxConstraints.tightFor(width: room.maxWidth);
    var down = 0.0;
    for (var child = firstChild; child != null; child = childAfter(child)) {
      final size = lay(child, own);
      if (child != firstChild) down -= _overlap;
      if (lay == _lay) (child.parentData! as _HookedData).offset = Offset(0, down);
      down += size.height;
    }

    return room.constrain(Size(room.maxWidth, down));
  }

  static Size _lay(RenderBox child, BoxConstraints room) {
    child.layout(room, parentUsesSize: true);

    return child.size;
  }

  @override
  void performLayout() => size = _set(constraints, _lay);

  @override
  Size computeDryLayout(BoxConstraints constraints) =>
      _set(constraints, (child, room) => child.getDryLayout(room));

  @override
  double computeMinIntrinsicHeight(double width) => _high(width);

  @override
  double computeMaxIntrinsicHeight(double width) => _high(width);

  double _high(double width) {
    var high = 0.0;
    for (var child = firstChild; child != null; child = childAfter(child)) {
      high += child.getMaxIntrinsicHeight(width) - (child == firstChild ? 0 : _overlap);
    }

    return high;
  }

  @override
  void paint(PaintingContext context, Offset offset) => defaultPaint(context, offset);

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      defaultHitTestChildren(result, position: position);
}
