/// The head of a page: one row, with its name, and what can be done to all of it in round buttons.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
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
  });

  final Widget? title;
  final List<Widget>? actions;
  final Widget? leading;
  final PreferredSizeWidget? bottom;
  final bool automaticallyImplyLeading;

  static const double height = 64;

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

    return IconButtonTheme(
      data: IconButtonThemeData(
        style: ButtonStyle(
          fixedSize: const WidgetStatePropertyAll(Size.square(44)),
          minimumSize: const WidgetStatePropertyAll(Size.square(44)),
          padding: const WidgetStatePropertyAll(EdgeInsets.zero),
          iconSize: const WidgetStatePropertyAll(20),
          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          backgroundColor: WidgetStatePropertyAll(shades.tile),
          foregroundColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.disabled) ? shades.text3 : shades.text,
          ),
        ),
      ),
      child: AppBar(
        toolbarHeight: height,
        automaticallyImplyLeading: automaticallyImplyLeading,
        leadingWidth: 64,
        titleSpacing: leads ? 4 : 18,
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
        title: title,
        actionsPadding: const EdgeInsetsDirectional.only(end: 12, start: 4),
        actions: [
          for (final (index, action) in actions.indexed) ...[
            if (index > 0) const SizedBox(width: 6),
            action,
          ],
        ],
        bottom: bottom,
      ),
    );
  }
}
