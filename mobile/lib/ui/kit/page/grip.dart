/// A piece whose foot grips into the long sheet of rows under it.
///
/// [Gripping] holds two pieces that are built whole. A register is not: its rows are built as they are read. So the
/// piece above gives up the last part of its height to what follows, and the sheet begins there, beside its foot.
library;

import 'dart:math' as math;

import 'package:flutter/rendering.dart';
import 'package:material_ui/material_ui.dart';

import '../light.dart';
import '../tile.dart';

/// How far a lead and the sheet under it go into each other, and what is taken out of each.
class SheetGrip {
  SheetGrip(double wide, {this.deep = 62})
    : foot = ((wide - CutCorner.gap) * 0.5).roundToDouble(),
      _wide = wide;

  final double _wide;
  final double deep;

  /// How much of the width the foot of the lead keeps.
  final double foot;

  Cuts get above => Cuts(bottomEnd: Size(_wide - foot, deep));
  Cuts get below => Cuts(topStart: Size(foot + CutCorner.gap, deep));
  double get overlap => deep - CutCorner.gap;
}

/// Holds one piece and lets the next sliver begin [overlap] before its end. The piece is painted and pressed over it.
class SliverGripping extends SingleChildRenderObjectWidget {
  const SliverGripping({super.key, required this.overlap, required super.child});

  final double overlap;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderGripping(overlap);

  @override
  void updateRenderObject(BuildContext context, covariant RenderObject renderObject) =>
      (renderObject as _RenderGripping).overlap = overlap;
}

class _RenderGripping extends RenderSliverSingleBoxAdapter {
  _RenderGripping(this._overlap);

  double _overlap;
  set overlap(double value) {
    if (value == _overlap) return;
    _overlap = value;
    markNeedsLayout();
  }

  @override
  void performLayout() {
    final child = this.child;
    if (child == null) {
      geometry = SliverGeometry.zero;

      return;
    }
    child.layout(constraints.asBoxConstraints(), parentUsesSize: true);
    final high = child.size.height;
    final own = math.max(0.0, high - _overlap);
    final painted = calculatePaintOffset(constraints, from: 0, to: high);
    geometry = SliverGeometry(
      scrollExtent: own,
      paintExtent: painted,
      layoutExtent: math.min(painted, calculatePaintOffset(constraints, from: 0, to: own)),
      cacheExtent: calculateCacheOffset(constraints, from: 0, to: own),
      maxPaintExtent: high,
      hitTestExtent: painted,
      hasVisualOverflow: high > constraints.remainingPaintExtent || constraints.scrollOffset > 0,
    );
    setChildParentData(child, constraints, geometry!);
  }
}

/// The sheet of a register: [head] first, then the rows, on one ground. With [grip] its first corner is taken out for
/// the foot of the lead.
class RowsGround extends StatelessWidget {
  const RowsGround({super.key, this.grip, this.head, required this.rows});

  final Cuts? grip;
  final Widget? head;

  /// A sliver.
  final Widget rows;

  @override
  Widget build(BuildContext context) => DecoratedSliver(
    decoration: Skin.of(
      context,
      shape: grip == null ? null : CutCorner(Directionality.of(context), cuts: grip!),
    ),
    sliver: SliverPadding(
      padding: EdgeInsets.only(top: grip == null && head == null ? 6 : 0, bottom: 6),
      sliver: head == null
          ? rows
          : SliverMainAxisGroup(
              slivers: [
                SliverToBoxAdapter(child: Ground(child: head!)),
                rows,
              ],
            ),
    ),
  );
}
