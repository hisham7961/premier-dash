/// The head of a page: one row, with its name, and what can be done to all of it in round buttons.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import '../widgets/primitives.dart' show ScreenTitle, directionOf;
import 'bar.dart' show HeadOfPlaces;
import 'panes.dart';
import 'signs.dart';

/// Stands where an [AppBar] stands and takes what one takes.
class HeadBar extends StatelessWidget implements PreferredSizeWidget {
  const HeadBar({
    super.key,
    this.title,
    this.actions,
    this.leading,
    this.bottom,
    this.automaticallyImplyLeading = true,
    this.isNamedByOwner = false,
  });

  /// Whose figures these are takes the place of the name, on the page the app opens on.
  final bool isNamedByOwner;

  final Widget? title;
  final List<Widget>? actions;
  final Widget? leading;
  final PreferredSizeWidget? bottom;
  final bool automaticallyImplyLeading;

  static const double height = 66;

  /// As far as the words of a head grow.
  static const double most = 1.3;

  /// How high a head stands with the words of whoever reads it: three lines of them, and the room around them.
  static double heightOf(BuildContext context) {
    final large = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: most).scale(10) / 10;

    return math.max(height, 62 * large + (large > 1.1 ? 12 : 0));
  }

  /// Left open here, so that a scaffold asks the theme of the page, where [HeadRoom] says it.
  @override
  Size get preferredSize => AppBar(bottom: bottom).preferredSize;

  /// A name in the other script than the page keeps its own order: laid out with the page, its full stop or its number would
  /// stand at the wrong end.
  Widget? _inItsOwnOrder(BuildContext context) => switch (title) {
    Text(:final data?, style: null, textDirection: null)
        when directionOf(data) != Directionality.of(context) =>
      ScreenTitle(data),
    final own => own,
  };

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final actions = this.actions ?? const [];
    // A page that opened beside a list is put away, and not gone back from.
    final closes = leading == null && automaticallyImplyLeading && Panes.isBeside(context);
    final title = _inItsOwnOrder(context);
    final leads =
        leading != null ||
        closes ||
        automaticallyImplyLeading && (ModalRoute.of(context)?.impliesAppBarDismissal ?? false);

    // At the head of a place whose figures these are stands with its name; one gone into has the way back there.
    final whose = leads ? null : HeadOfPlaces.maybeOf(context)?.whose;
    final named = whose == null || title == null
        ? title
        : isNamedByOwner
        ? Semantics(header: true, container: true, explicitChildNodes: true, child: whose(null))
        : whose(
            DefaultTextStyle.merge(
              style: context.type.titleLarge?.copyWith(height: 1.25),
              child: title,
            ),
          );

    return IconButtonTheme(
      data: IconButtonThemeData(
        style: ButtonStyle(
          fixedSize: const WidgetStatePropertyAll(Size.square(44)),
          minimumSize: const WidgetStatePropertyAll(Size.square(44)),
          padding: const WidgetStatePropertyAll(EdgeInsets.zero),
          iconSize: const WidgetStatePropertyAll(20),
          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          backgroundColor: WidgetStatePropertyAll(shades.tile.withValues(alpha: 0.82)),
          side: WidgetStatePropertyAll(BorderSide(color: context.hues.rimB)),
          foregroundColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.disabled) ? shades.text3 : shades.text,
          ),
        ),
      ),
      child: AppBar(
        toolbarHeight: AppBarTheme.of(context).toolbarHeight ?? height,
        automaticallyImplyLeading: automaticallyImplyLeading,
        leadingWidth: 64,
        titleSpacing: leads ? 4 : 14,
        leading: closes
            ? Center(
                child: IconButton(
                  icon: const Icon(Signs.close),
                  tooltip: MaterialLocalizations.of(context).closeButtonTooltip,
                  onPressed: () => Navigator.of(context).maybePop(),
                ),
              )
            : leading == null
            ? (leads ? const Center(child: BackButton()) : null)
            : Center(child: leading),
        // Alone in its line a name stops where the pieces under it do, and not at the glass.
        title: actions.isEmpty && named != null
            ? Padding(
                padding: const EdgeInsetsDirectional.only(end: Space.three),
                child: named,
              )
            : named,
        actionsPadding: const EdgeInsetsDirectional.only(end: 12, start: 4),
        actions: [
          for (final (index, action) in actions.indexed)
            Padding(
              padding: EdgeInsetsDirectional.only(start: index > 0 ? 6 : 0),
              child: BesideInHead(count: leads ? actions.length - 1 : 0, child: action),
            ),
        ],
        bottom: bottom,
      ),
    );
  }
}

/// How many other buttons stand beside this one in the head of a page that is gone back from. A button that can
/// say less gives its words up there, so that the page keeps its name.
class BesideInHead extends InheritedWidget {
  const BesideInHead({super.key, required this.count, required super.child});

  final int count;

  static int of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<BesideInHead>()?.count ?? 0;

  @override
  bool updateShouldNotify(BesideInHead old) => old.count != count;
}

/// How high the heads beneath it stand. Laid by the ground of a page, for a scaffold gives a head its height before the
/// head is built.
class HeadRoom extends StatelessWidget {
  const HeadRoom({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => AppBarTheme(
    data: Theme.of(context).appBarTheme.copyWith(toolbarHeight: HeadBar.heightOf(context)),
    child: child,
  );
}
