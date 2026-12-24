/// The Legal & Compliance Center's own navigation: the group being read, the search of the center,
/// the pages beside this one, and every page behind the group's button.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../search_screen.dart';
import 'legal_modules.dart';

class LegalNav extends StatelessWidget {
  const LegalNav({super.key, required this.current, required this.auth, required this.filters});

  final LegalModule current;
  final AuthController auth;
  final FiltersController filters;

  /// The pages are siblings inside one workspace, so one takes the place of another. A back stack
  /// that grew with every page would have a reader press back five times to leave the center.
  ///
  /// For somebody whose role has no dashboard the app itself opens on the center. There the next
  /// page goes on top: in place of the first, it would take the menu, the settings and the way to
  /// sign out with it.
  void _open(BuildContext context, LegalModule module) {
    if (module == current) return;

    final page = MaterialPageRoute<void>(builder: (_) => module.screen(auth, filters));
    final navigator = Navigator.of(context);

    if (ModalRoute.of(context)?.isFirst ?? false) {
      navigator.push(page);
    } else {
      navigator.pushReplacement(page);
    }
  }

  Future<void> _choose(BuildContext context, Map<LegalGroup, List<LegalModule>> groups) async {
    final chosen = await showModalBottomSheet<LegalModule>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => _Directory(
        groups: groups,
        current: current,
        resting: auth.user?.partsResting ?? const [],
      ),
    );

    if (chosen != null && context.mounted) _open(context, chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final groups = legalNavigation(
      (permission) => auth.user?.canSomewhere(permission) ?? false,
      off: auth.user?.partsOff ?? const [],
      engagedFor: auth.user?.engagedFor,
      given: auth.user?.givenPages,
    );

    // One page is nothing to choose between.
    if (groups.values.fold(0, (n, pages) => n + pages.length) < 2) return const SizedBox.shrink();

    final beside = groups[current.group] ?? const <LegalModule>[];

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
          Flexible(child: Text(strings('legal.groups.${current.group.name}'))),
          const SizedBox(width: 4),
          Icon(Icons.expand_more_rounded, size: 18, color: PremierColors.of(context).muted),
        ],
      ),
    );

    // The search looks through everything, so it is not among what an engagement opens.
    final search = auth.fromOutside
        ? null
        : IconButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => SearchScreen(auth: auth, filters: filters, ofTheCenter: true),
              ),
            ),
            tooltip: strings('legal.search.label'),
            constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
            color: PremierColors.of(context).muted,
            icon: const Icon(Icons.search_rounded),
          );

    final pages = beside.length < 2
        ? null
        : _Beside(pages: beside, current: current, onOpen: (module) => _open(context, module));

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
                    ?search,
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
                      maxWidth: line.maxWidth - (search == null ? 0 : kMinInteractiveDimension),
                    ),
                    child: button,
                  ),
                  ?search,
                  if (pages != null) Expanded(child: pages),
                ],
              ),
            ),
    );
  }
}

/// The pages of the group being read, with this one brought into view.
class _Beside extends StatefulWidget {
  const _Beside({required this.pages, required this.current, required this.onOpen});

  final List<LegalModule> pages;
  final LegalModule current;
  final ValueChanged<LegalModule> onOpen;

  @override
  State<_Beside> createState() => _BesideState();
}

class _BesideState extends State<_Beside> {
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
          for (final module in widget.pages)
            Semantics(
              key: module == widget.current ? _here : null,
              selected: module == widget.current,
              child: TextButton(
                onPressed: () => widget.onOpen(module),
                style: TextButton.styleFrom(
                  minimumSize: const Size(0, 44),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  shape: const StadiumBorder(),
                  foregroundColor: module == widget.current ? colors.brand : colors.muted,
                  backgroundColor: module == widget.current
                      ? colors.brand.withValues(alpha: 0.10)
                      : null,
                  textStyle: Theme.of(context).textTheme.labelLarge?.copyWith(
                    fontWeight: module == widget.current ? FontWeight.w700 : FontWeight.w500,
                  ),
                ),
                child: Text(strings('legal.modules.${module.name}'), maxLines: 1),
              ),
            ),
        ],
      ),
    );
  }
}

/// Every page this reader may open, under the name of its group.
class _Directory extends StatelessWidget {
  const _Directory({required this.groups, required this.current, required this.resting});

  final Map<LegalGroup, List<LegalModule>> groups;
  final LegalModule current;

  /// The registers that are turned off and still read.
  final List<String> resting;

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
          Text(strings('legal.title'), style: theme.textTheme.titleLarge),
          for (final MapEntry(key: group, value: pages) in groups.entries) ...[
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(10, 16, 10, 2),
              child: Text(
                strings('legal.groups.${group.name}'),
                style: theme.textTheme.labelLarge?.copyWith(color: colors.muted),
              ),
            ),
            for (final module in pages)
              ListTile(
                title: Text(strings('legal.modules.${module.name}')),
                trailing: resting.contains(module.name)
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
                selected: module == current,
                selectedColor: colors.brand,
                selectedTileColor: colors.brand.withValues(alpha: 0.10),
                onTap: () => Navigator.of(context).pop(module),
              ),
          ],
        ],
      ),
    );
  }
}
