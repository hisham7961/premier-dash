/// A center's own navigation: the group being read, the search of the center, the pages beside this
/// one, and every page behind the group's button.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import 'center.dart';

class CenterNav<G extends Enum, P extends CenterPage<G>> extends StatelessWidget {
  const CenterNav({
    super.key,
    required this.center,
    required this.current,
    required this.auth,
    required this.filters,
    this.search,
    this.resting = const {},
  });

  final PagesCenter<G, P> center;
  final P current;
  final AuthController auth;
  final FiltersController filters;

  /// The way into the search of the center, with what the button says. Null where there is none.
  final ({String label, Widget Function() page})? search;

  /// The pages that are turned off and still read, by id.
  final Set<String> resting;

  /// The pages are siblings inside one workspace, so one takes the place of another. A back stack
  /// that grew with every page would have a reader press back five times to leave the center.
  ///
  /// For somebody whose role has no dashboard the app itself opens on the center. There the next
  /// page goes on top: in place of the first, it would take the menu, the settings and the way to
  /// sign out with it.
  void _open(BuildContext context, P page) {
    if (page == current) return;

    final route = MaterialPageRoute<void>(builder: (_) => page.screen(auth, filters));
    final navigator = Navigator.of(context);

    if (ModalRoute.of(context)?.isFirst ?? false) {
      navigator.push(route);
    } else {
      navigator.pushReplacement(route);
    }
  }

  Future<void> _choose(BuildContext context, Map<G, List<P>> groups) async {
    final chosen = await showModalBottomSheet<P>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) =>
          _Directory<G, P>(center: center, groups: groups, current: current, resting: resting),
    );

    if (chosen != null && context.mounted) _open(context, chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final groups = center.navigation(auth.user);

    // One page is nothing to choose between.
    if (groups.values.fold(0, (n, pages) => n + pages.length) < 2) return const SizedBox.shrink();

    final beside = groups[current.group] ?? <P>[];

    final button = OutlinedButton(
      onPressed: () => _choose(context, groups),
      style: OutlinedButton.styleFrom(
        minimumSize: const Size(0, 44),
        padding: const EdgeInsetsDirectional.fromSTEB(16, 8, 10, 8),
        shape: const StadiumBorder(),
        foregroundColor: PremierColors.of(context).text,
        textStyle: Theme.of(context).textTheme.labelLarge,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Flexible(child: Text(strings(center.labelOf(current.group)))),
          const SizedBox(width: 4),
          Icon(Signs.down, size: 18, color: PremierColors.of(context).muted),
        ],
      ),
    );

    final look = switch (search) {
      null => null,
      (:final label, :final page) => IconButton(
        onPressed: () =>
            Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page())),
        tooltip: strings(label),
        constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
        color: PremierColors.of(context).muted,
        icon: const Icon(Signs.search),
      ),
    };

    final pages = beside.length < 2
        ? null
        : _Beside<P>(pages: beside, current: current, onOpen: (page) => _open(context, page));

    // Beside each other while both can be read, one above the other once the text is large.
    final stacked = MediaQuery.textScalerOf(context).scale(10) > 13;

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: stacked
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Flexible(child: button),
                    ?look,
                  ],
                ),
                if (pages != null) ...[const SizedBox(height: 4), pages],
              ],
            )
          : LayoutBuilder(
              builder: (context, line) => Row(
                children: [
                  // As wide as its words, and no wider than what the search leaves of the line.
                  ConstrainedBox(
                    constraints: BoxConstraints(
                      maxWidth: line.maxWidth - (look == null ? 0 : kMinInteractiveDimension),
                    ),
                    child: button,
                  ),
                  ?look,
                  if (pages != null) Expanded(child: pages),
                ],
              ),
            ),
    );
  }
}

/// The pages of the group being read, with this one brought into view.
class _Beside<P extends CenterPage> extends StatefulWidget {
  const _Beside({required this.pages, required this.current, required this.onOpen});

  final List<P> pages;
  final P current;
  final ValueChanged<P> onOpen;

  @override
  State<_Beside<P>> createState() => _BesideState<P>();
}

class _BesideState<P extends CenterPage> extends State<_Beside<P>> {
  final _here = GlobalKey();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final here = _here.currentContext;
      if (here != null) Scrollable.ensureVisible(here, alignment: 0.5);
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final page in widget.pages)
            Semantics(
              key: page == widget.current ? _here : null,
              selected: page == widget.current,
              child: TextButton(
                onPressed: () => widget.onOpen(page),
                style: TextButton.styleFrom(
                  minimumSize: const Size(0, 44),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  shape: const StadiumBorder(),
                  foregroundColor: page == widget.current ? colors.brand : colors.muted,
                  backgroundColor: page == widget.current
                      ? colors.brand.withValues(alpha: 0.10)
                      : null,
                  textStyle: Theme.of(context).textTheme.labelLarge?.copyWith(
                    fontWeight: page == widget.current ? FontWeight.w700 : FontWeight.w500,
                  ),
                ),
                child: Text(strings(page.label), maxLines: 1),
              ),
            ),
        ],
      ),
    );
  }
}

/// Every page this reader may open, under the name of its group.
class _Directory<G extends Enum, P extends CenterPage<G>> extends StatelessWidget {
  const _Directory({
    required this.center,
    required this.groups,
    required this.current,
    required this.resting,
  });

  final PagesCenter<G, P> center;
  final Map<G, List<P>> groups;
  final P current;

  final Set<String> resting;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      minChildSize: 0.4,
      maxChildSize: 0.95,
      builder: (context, controller) => ListView(
        controller: controller,
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        children: [
          Text(strings(center.title), style: theme.textTheme.titleLarge),
          for (final MapEntry(key: group, value: pages) in groups.entries) ...[
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(10, 16, 10, 2),
              child: Text(
                strings(center.labelOf(group)),
                style: theme.textTheme.labelLarge?.copyWith(color: colors.muted),
              ),
            ),
            for (final page in pages)
              ListTile(
                title: Text(strings(page.label)),
                trailing: resting.contains(page.page)
                    ? Text(
                        strings('legal.atRest.off'),
                        style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                      )
                    : null,
                dense: true,
                visualDensity: VisualDensity.compact,
                minTileHeight: 44,
                contentPadding: const EdgeInsets.symmetric(horizontal: 10),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                selected: page == current,
                selectedColor: colors.brand,
                selectedTileColor: colors.brand.withValues(alpha: 0.10),
                onTap: () => Navigator.of(context).pop(page),
              ),
          ],
        ],
      ),
    );
  }
}
