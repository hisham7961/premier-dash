/// A center's own navigation: where the page stands in it, every other page behind one press, and the
/// search of the center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import 'center.dart';

class CenterNav<G extends Enum, P extends CenterPage<G>> extends StatelessWidget {
  const CenterNav({
    super.key,
    required this.center,
    required this.current,
    required this.auth,
    required this.filters,
    this.purpose,
    this.search,
    this.scope,
    this.marks = const [],
    this.isNamedAbove = false,
    this.resting = const {},
  });

  final PagesCenter<G, P> center;
  final P current;
  final AuthController auth;
  final FiltersController filters;

  /// What the page is for, in a sentence.
  final String? purpose;

  /// The way into the search of the center, with what the button says. Null where there is none.
  final ({String label, Widget Function() page})? search;

  /// What the page is shown for, where it is one choice that goes into the same line.
  final Widget? scope;

  /// What else is chosen for the page, each a sign of its own before the search.
  final List<Widget> marks;

  /// The head calls the page as the navigation does.
  final bool isNamedAbove;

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
    final strings = Strings.of(context);
    final chosen = await openSheet<P>(
      context,
      title: strings(center.title),
      half: 0.75,
      builder: (sheet) => WaysList(
        [
          for (final MapEntry(key: group, value: pages) in groups.entries)
            (
              strings(center.labelOf(group)),
              [
                for (final page in pages)
                  (
                    name: strings(page.label),
                    sign: null,
                    end: resting.contains(page.page) ? Text(strings('legal.atRest.off')) : null,
                    hue: null,
                    isHere: page == current,
                    onTap: () => Navigator.of(sheet).pop(page),
                  ),
              ],
            ),
        ],
        isFound: groups.values.fold(0, (n, pages) => n + pages.length) > 10,
        about: purpose,
      ),
    );

    if (chosen != null && context.mounted) _open(context, chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final groups = center.navigation(auth.user);

    // One page is nothing to choose between. What it is for is written out then, for want of a list that says it.
    if (groups.values.fold(0, (n, pages) => n + pages.length) < 2) {
      if (scope == null && marks.isEmpty && purpose == null) return const SizedBox.shrink();

      return Padding(
        padding: const EdgeInsets.only(bottom: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            if (scope != null || marks.isNotEmpty)
              Row(
                spacing: 6,
                children: [
                  if (scope case final held?) Flexible(child: held),
                  ...marks,
                ],
              ),
            if (purpose case final said?)
              Text(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          ],
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.two),
      child: AreaSwitch(
        group: strings(center.labelOf(current.group)),
        page: strings(current.label),
        about: purpose,
        onTap: () => _choose(context, groups),
        scope: scope,
        isNamedAbove: isNamedAbove && marks.isNotEmpty,
        beside: marks.isEmpty && search == null
            ? null
            : Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 6,
                children: [
                  ...marks,
                  if (search case (:final label, :final page))
                    RoundAct(
                      Signs.search,
                      says: strings(label),
                      onPressed: () => openPage<void>(context, page()),
                    ),
                ],
              ),
      ),
    );
  }
}
