/// The other pages of the same part of the center, for whoever may open them. The web has them as tabs.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../legal/compliance_pieces.dart' show RowTile;
import '../workforce_links.dart';
import '../workforce_modules.dart';
import '../workforce_page.dart';

class FurtherPages extends StatelessWidget {
  const FurtherPages(
    this.pages, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
    this.asking = const {},
  });

  /// Their ids, in the order the web has them in.
  final List<String> pages;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  /// What each of them is opened with, by its id.
  final Map<String, Map<String, String>> asking;

  @override
  Widget build(BuildContext context) {
    final links = [
      for (final page in pages)
        if (workforceModule(page) case final module?)
          if (workforceLink(
                context,
                Uri(
                  path: module.address,
                  queryParameters: {'office': '${office.desk.office}', ...?asking[page]},
                ).toString(),
                auth: auth,
                filters: filters,
              )
              case final open?)
            RowTile(title: Strings.of(context)(module.label), onTap: open),
    ];

    return links.isEmpty
        ? const SizedBox.shrink()
        : Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, link) in links.indexed) ...[
                  if (index > 0) const Divider(),
                  link,
                ],
              ],
            ),
          );
  }
}
