/// The piece a page is built of: one ground, one headline, one thing said.
///
/// A tile knows what it stands on. Inside another one it draws no second box and takes no second edge, so
/// parts can be put together freely and the page still has two levels.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import 'act.dart';
import 'signs.dart';

/// What a tile is on its page.
enum Rank {
  /// The figure or the finding of the page. Graphite in the light theme as well.
  lead,
  usual,

  /// The one thing that waits for this person. One on a screen.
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
    required this.child,
  });

  /// The room every tile has inside.
  static const room = EdgeInsets.fromLTRB(18, 18, 18, 20);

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
    // Graphite and the signal are the same ground in both themes, and what stands on them follows the ground.
    final signal = context.shades.signal;
    return switch (rank) {
      Rank.lead => Theme(
        data: AppTheme.ink(context),
        child: Builder(builder: (context) => _tile(context, signal)),
      ),
      Rank.signal => Theme(
        data: AppTheme.light(),
        child: Builder(builder: (context) => _tile(context, signal)),
      ),
      _ => _tile(context, signal),
    };
  }

  Widget _tile(BuildContext context, Color signal) {
    final shades = context.shades;
    final isWithin = Ground.isUnder(context);
    final isBare = rank == Rank.quiet || (isWithin && rank == Rank.usual);
    final (ground, ink) = switch (rank) {
      Rank.signal => (signal, shades.onSignal),
      _ => (shades.tile, shades.text),
    };
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        // A panel that is named only by what stands quietly over it — a currency, a period — keeps that
        // line. It used to be dropped unless the panel also had a heading, which lost a figure's currency
        // without saying so.
        if (title != null || about != null || beside != null) ...[
          Padding(
            padding: EdgeInsetsDirectional.only(end: onOpen != null && !isBare ? 44 : 0),
            child: Headline(title ?? '', about: about, beside: beside, ink: ink),
          ),
          SizedBox(height: gap),
        ],
        child,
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

    final surface = Material(
      color: ground,
      clipBehavior: Clip.antiAlias,
      shape: onOpen == null
          ? RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.tile))
          : CutCorner(Directionality.of(context)),
      textStyle: context.type.bodyMedium?.copyWith(color: rank == Rank.signal ? ink : null),
      child: Ground(
        child: Padding(padding: padding, child: body),
      ),
    );
    if (onOpen == null) return surface;

    return Stack(
      children: [
        SizedBox(width: double.infinity, child: surface),
        PositionedDirectional(
          top: 0,
          end: 0,
          child: RoundAct(
            Signs.openIn,
            ground: ground,
            ink: ink,
            size: 48,
            says:
                openSays ?? '${Strings.of(context)('kit.open')}${title == null ? '' : ': $title'}',
            onPressed: () => onOpen!(context),
          ),
        ),
      ],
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
          if (title.isNotEmpty) Text(whole(title), style: type),
          if (about != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(
                whole(about!),
                style: context.type.bodySmall?.copyWith(
                  color: ink?.withValues(alpha: 0.72) ?? context.shades.text3,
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

/// A tile whose upper end corner is cut out for a round button: the button stands in the hole, and the page
/// is seen around it.
class CutCorner extends ShapeBorder {
  const CutCorner(this.way, {this.cut = 56, this.radius = Corner.tile, this.fillet = 18});

  final TextDirection way;
  final double cut;
  final double radius;
  final double fillet;

  @override
  EdgeInsetsGeometry get dimensions => EdgeInsets.zero;

  @override
  ShapeBorder scale(double t) =>
      CutCorner(way, cut: cut * t, radius: radius * t, fillet: fillet * t);

  @override
  Path getInnerPath(Rect rect, {TextDirection? textDirection}) => getOuterPath(rect);

  @override
  Path getOuterPath(Rect rect, {TextDirection? textDirection}) {
    final (w, h) = (rect.width, rect.height);
    final r = radius.clamp(0.0, h / 2);
    if (w < cut * 2 || h < cut + fillet + r) {
      return Path()..addRRect(RRect.fromRectAndRadius(rect, Radius.circular(r)));
    }
    final path = Path()
      ..moveTo(r, 0)
      ..lineTo(w - cut - fillet, 0)
      ..arcToPoint(Offset(w - cut, fillet), radius: Radius.circular(fillet))
      ..lineTo(w - cut, cut / 2)
      ..arcToPoint(Offset(w - cut / 2, cut), radius: Radius.circular(cut / 2), clockwise: false)
      ..lineTo(w - fillet, cut)
      ..arcToPoint(Offset(w, cut + fillet), radius: Radius.circular(fillet))
      ..lineTo(w, h - r)
      ..arcToPoint(Offset(w - r, h), radius: Radius.circular(r))
      ..lineTo(r, h)
      ..arcToPoint(Offset(0, h - r), radius: Radius.circular(r))
      ..lineTo(0, r)
      ..arcToPoint(Offset(r, 0), radius: Radius.circular(r))
      ..close();
    final turned = way == TextDirection.rtl
        ? path.transform(
            (Matrix4.identity()
                  ..translateByDouble(w, 0, 0, 1)
                  ..scaleByDouble(-1, 1, 1, 1))
                .storage,
          )
        : path;

    return turned.shift(rect.topLeft);
  }

  @override
  void paint(Canvas canvas, Rect rect, {TextDirection? textDirection}) {}

  @override
  bool operator ==(Object other) =>
      other is CutCorner && other.way == way && other.cut == cut && other.radius == radius;

  @override
  int get hashCode => Object.hash(way, cut, radius);
}
