/// The head of a page: one row, with its name, and what can be done to all of it in round buttons.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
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

  @override
  Size get preferredSize => Size.fromHeight(height + (bottom?.preferredSize.height ?? 0));

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final actions = this.actions ?? const [];
    // A page that opened beside a list is put away, and not gone back from.
    final closes = leading == null && automaticallyImplyLeading && Panes.isBeside(context);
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
              child: title!,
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
        toolbarHeight: height,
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
        title: named,
        actionsPadding: const EdgeInsetsDirectional.only(end: 12, start: 4),
        actions: [
          for (final (index, action) in actions.indexed)
            Padding(
              padding: EdgeInsetsDirectional.only(start: index > 0 ? 6 : 0),
              child: action,
            ),
        ],
        bottom: bottom,
      ),
    );
  }
}
