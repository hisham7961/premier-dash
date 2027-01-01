/// Pieces of a page beside and under each other: two in a line on a phone where both are small, up to four in a
/// wide window. The pieces of a line are equally high, and the last one takes the room that is left.
library;

import 'dart:math' as math;

import 'package:flutter/rendering.dart';
import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';

/// How much of a line a piece takes: of the two parts of a phone, and of the four of a wide window.
enum Wide {
  whole(2, 4),
  most(2, 3),
  half(2, 2),
  pair(1, 2),
  small(1, 1);

  const Wide(this.phone, this.window);

  final int phone;
  final int window;
}

/// One piece of a [Bento] that is not as wide as the page.
class Span extends StatelessWidget {
  const Span(this.wide, {super.key, required this.child});

  final Wide wide;
  final Widget child;

  @override
  Widget build(BuildContext context) => child;
}

class Bento extends StatelessWidget {
  const Bento(this.pieces, {super.key, this.gap = Space.two});

  /// From where on a window has four parts and not two.
  static const double from = 640;

  /// A [Span] says how wide it is. Anything else is as wide as the page.
  final List<Widget> pieces;
  final double gap;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final isWindow = room.maxWidth >= from;
      final parts = isWindow ? 4 : 2;
      // Words half as large again do not stand in half a phone.
      final isLarge = MediaQuery.textScalerOf(context).scale(10) > 13;
      final lines = <List<(int, Widget)>>[];
      var left = 0;
      for (final piece in pieces) {
        final wide = piece is Span ? piece.wide : Wide.whole;
        final own = isWindow
            ? wide.window
            : isLarge
            ? 2
            : wide.phone;
        if (own > left) {
          lines.add([]);
          left = parts;
        }
        lines.last.add((own, piece));
        left -= own;
      }

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: gap,
        children: [
          for (final line in lines)
            line.length == 1
                ? line.single.$2
                : _Even(
                    gap: gap,
                    way: Directionality.of(context),
                    parts: [for (final (own, _) in line) own],
                    children: [for (final (_, piece) in line) piece],
                  ),
        ],
      );
    },
  );
}

/// The pieces of a page that stands in two columns where the window has room for them: what the page is about, and
/// beside it what is marked as [Aside]. On a phone they follow each other in the order they are given. A tablet held
/// upright has the room of two phones, and its columns are as wide as each other.
class Sides extends StatelessWidget {
  const Sides(this.pieces, {super.key, this.gap = Space.two});

  /// The first piece says what the page is about, and all others stand beside it.
  Sides.led(List<Widget> pieces, {super.key, this.gap = Space.two})
    : pieces = [...pieces.take(1), for (final one in pieces.skip(1)) Aside(one, key: _keyOf(one))];

  /// A piece that has a key keeps what it holds beside the lead as well, where another comes to stand before it: a list
  /// is not asked for a second time.
  static Key? _keyOf(Widget piece) => switch (piece.key) {
    final key? => ValueKey(key),
    null => null,
  };

  /// From where on there is room for two: as much as two phones take.
  static const double from = 680;

  /// From where on what the page is about has more of it than what stands beside it.
  static const double uneven = 900;

  /// A window as wide as this has that room, whatever stands at its edge.
  static const double window = 780;

  final List<Widget> pieces;
  final double gap;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      Widget column(Iterable<Widget> own) =>
          Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: gap, children: [...own]);
      // With nothing to stand beside it, what the page is about has the whole width.
      if (room.maxWidth < from || !pieces.any((one) => one is Aside)) return column(pieces);

      final own = [...pieces.where((one) => one is! Aside)];

      return _Beside(
        lead: room.maxWidth < uneven ? 6 / 12 : 7 / 12,
        gap: gap,
        nothing: gap * (own.length - 1),
        way: Directionality.of(context),
        children: [column(own), column(pieces.whereType<Aside>())],
      );
    },
  );
}

/// Two columns from the head of the page. Whether the first has anything to say may be known only once its answer is
/// there: a lead that turns out to be nothing leaves no empty half behind, and what stood beside it takes its place.
class _Beside extends MultiChildRenderObjectWidget {
  const _Beside({
    required this.lead,
    required this.gap,
    required this.nothing,
    required this.way,
    required super.children,
  });

  /// How much of the room the first has.
  final double lead;
  final double gap;

  /// As high as the first is where none of its pieces draws anything.
  final double nothing;
  final TextDirection way;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderBeside(lead, gap, nothing, way);

  @override
  void updateRenderObject(BuildContext context, covariant _RenderBeside renderObject) =>
      renderObject
        ..lead = lead
        ..gap = gap
        ..nothing = nothing
        ..way = way
        ..markNeedsLayout();
}

class _RenderBeside extends RenderBox
    with
        ContainerRenderObjectMixin<RenderBox, _Place>,
        RenderBoxContainerDefaultsMixin<RenderBox, _Place> {
  _RenderBeside(this.lead, this.gap, this.nothing, this.way);

  double lead;
  double gap;
  double nothing;
  TextDirection way;

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! _Place) child.parentData = _Place();
  }

  @override
  void performLayout() {
    final wide = constraints.maxWidth;
    final (first, second) = (firstChild!, lastChild!);
    final own = (wide - gap) * lead;
    first.layout(BoxConstraints.tightFor(width: own), parentUsesSize: true);
    final isNothing = first.size.height <= nothing;
    final rest = isNothing ? wide : wide - gap - own;
    second.layout(BoxConstraints.tightFor(width: rest), parentUsesSize: true);
    final isLtr = way == TextDirection.ltr;
    (first.parentData! as _Place).offset = Offset(isLtr ? 0 : wide - own, 0);
    (second.parentData! as _Place).offset = Offset(isLtr ? wide - rest : 0, 0);
    size = constraints.constrain(Size(wide, math.max(first.size.height, second.size.height)));
  }

  @override
  void paint(PaintingContext context, Offset offset) => defaultPaint(context, offset);

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      defaultHitTestChildren(result, position: position);
}

/// A piece of [Sides] that stands beside the others.
class Aside extends StatelessWidget {
  const Aside(this.child, {super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) => child;
}

/// Pieces beside each other, each as high as the highest. They are laid out twice instead of being asked for
/// their height, for a drawing cannot be asked.
class _Even extends MultiChildRenderObjectWidget {
  const _Even({required this.parts, required this.gap, required this.way, required super.children});

  final List<int> parts;
  final double gap;
  final TextDirection way;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderEven(parts, gap, way);

  @override
  void updateRenderObject(BuildContext context, covariant _RenderEven renderObject) => renderObject
    ..parts = parts
    ..gap = gap
    ..way = way
    ..markNeedsLayout();
}

class _Place extends ContainerBoxParentData<RenderBox> {}

class _RenderEven extends RenderBox
    with
        ContainerRenderObjectMixin<RenderBox, _Place>,
        RenderBoxContainerDefaultsMixin<RenderBox, _Place> {
  _RenderEven(this.parts, this.gap, this.way);

  List<int> parts;
  double gap;
  TextDirection way;

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! _Place) child.parentData = _Place();
  }

  @override
  void performLayout() {
    final children = getChildrenAsList();
    final all = parts.fold(0, (sum, own) => sum + own);
    final part = (constraints.maxWidth - gap * (children.length - 1)) / all;
    var high = 0.0;
    for (final (at, child) in children.indexed) {
      child.layout(BoxConstraints.tightFor(width: part * parts[at]), parentUsesSize: true);
      high = math.max(high, child.size.height);
    }
    var from = 0.0;
    for (final (at, child) in children.indexed) {
      final own = part * parts[at];
      if (child.size.height < high) {
        child.layout(BoxConstraints.tight(Size(own, high)), parentUsesSize: true);
      }
      (child.parentData! as _Place).offset = Offset(
        way == TextDirection.ltr ? from : constraints.maxWidth - from - own,
        0,
      );
      from += own + gap;
    }
    size = constraints.constrain(Size(constraints.maxWidth, high));
  }

  @override
  void paint(PaintingContext context, Offset offset) => defaultPaint(context, offset);

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      defaultHitTestChildren(result, position: position);
}
