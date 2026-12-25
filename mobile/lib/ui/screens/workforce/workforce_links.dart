/// Where a link into the workforce center opens on this phone: from a notice, a hit of the search, a task,
/// another center or a view somebody kept.
///
/// An address names its office (`?office=21`, or `?entity=7` for that of a company) and what it is narrowed
/// to. It is no permission: which offices are open is asked again before anything is drawn, and the server
/// decides at every request. What else stands in its question reaches the page beside what its address
/// leaves open.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'workforce_modules.dart';

/// Opens the page an address leads to, and is done when the reader has come back from it. Null where this
/// app has no such page or it is not the reader's, so the caller draws no tap target at all.
Future<void> Function()? workforceLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme || !'${address.path}/'.startsWith('/workforce/')) {
    return null;
  }

  // The center by itself is the first page of it that is theirs, as long as no page stands there.
  final way = address.path.replaceAll('/', '') == 'workforce' ? wayIntoWorkforce(auth.user) : null;
  final found =
      workforcePageAt(address.path) ??
      (way == null ? null : (module: way, at: const <String, String>{}));
  if (found == null || !auth.opensPage(found.module.page)) return null;

  return () {
    // Before the page is built, so that it never opens on another office first.
    final view = filters.workforce;
    view.askAgain();
    view.readAddress(address, takes: found.module.takes, isDrawn: found.module.isDrawn);
    final said = address.queryParameters;
    filters.follow({
      for (final name in const ['range', 'start', 'end']) name: ?said[name],
    });

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => found.module.opens(auth, filters, {...said, ...found.at}),
      ),
    );
  };
}
