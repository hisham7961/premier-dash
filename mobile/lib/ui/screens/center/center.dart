/// A center: one entry of the app's menu with grouped pages behind it, made out of the list of its
/// pages.
///
/// The legal center and the strategic center are each a list handed to this. Whose a page is, the
/// server says by its id; nothing here asks for a permission.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/records.dart' show SessionUser;
import '../../../state/app_state.dart';
import '../named_pages.dart';

/// One page of a center.
abstract interface class CenterPage<G extends Enum> {
  /// The group it is listed under.
  G get group;

  /// The id the server and both clients know it by.
  String get page;

  /// Its address on the web, which is also what a link from the server says.
  String get address;

  /// The key of what it is called.
  String get label;

  Widget screen(AuthController auth, FiltersController filters);
}

class PagesCenter<G extends Enum, P extends CenterPage<G>> {
  const PagesCenter({
    required this.entry,
    required this.title,
    required this.groupLabels,
    required this.groups,
    required this.pages,
  });

  /// The key of its entry in the menu, and of what stands over the list of its pages.
  final String entry;
  final String title;

  /// What stands before the name of a group in the key of what that is called.
  final String groupLabels;

  /// In the order they are drawn. One with nothing to open is not.
  final List<G> groups;

  /// In the order they are drawn within their groups.
  final List<P> pages;

  String labelOf(G group) => '$groupLabels.${group.name}';

  /// What this reader can open, group by group, without the pages that are turned off for every company
  /// they can open.
  Map<G, List<P>> navigation(SessionUser? reader) {
    final found = <G, List<P>>{};

    for (final group in groups) {
      final own = [
        for (final page in pages)
          if (page.group == group && (reader?.opens(page.page) ?? false)) page,
      ];
      if (own.isNotEmpty) found[group] = own;
    }

    return found;
  }

  /// The page the one entry of the menu leads to: the first of the center that is this reader's. Null
  /// for whoever may open none.
  P? wayIn(SessionUser? reader) => navigation(reader).values.firstOrNull?.firstOrNull;

  /// The page an address belongs to: its own, or the list the record it names is on.
  P? at(String address) {
    // The first page stands at the address of the center itself, under which every other one is.
    bool isUnder(P page) =>
        '/'.allMatches(page.address).length > 1 && address.startsWith('${page.address}/');

    return pages
        .where((page) => address == page.address || isUnder(page))
        .fold<P?>(
          null,
          (best, page) => best == null || page.address.length > best.address.length ? page : best,
        );
  }

  /// Its pages by what they are called, for the search.
  ///
  /// [inside] says where the box stands: in the center a page is read beside its group, and in the box
  /// over everything beside the name of the center. [behind] are the pages behind the first one of a
  /// part, by address and names, and [link] opens an address, or is null where this app has no page
  /// there or the reader may not open it.
  List<NamedPage> named(
    BuildContext context,
    AuthController auth,
    FiltersController filters, {
    required bool inside,
    Map<String, List<String>> behind = const {},
    Future<void> Function()? Function(String address)? link,
  }) {
    final strings = Strings.of(context);

    return [
      for (final MapEntry(key: group, value: own) in navigation(auth.user).entries)
        for (final page in own) ...[
          NamedPage.called(
            strings,
            [page.label],
            within: inside ? [labelOf(group), entry] : [entry, labelOf(group)],
            open: (context) =>
                Navigator.of(context)
                    .push(MaterialPageRoute<void>(builder: (_) => page.screen(auth, filters))),
          ),
          for (final MapEntry(key: address, value: names) in behind.entries)
            if (at(address) == page)
              if (link?.call(address) case final open?)
                NamedPage.called(
                  strings,
                  names,
                  within: [page.label, labelOf(group), entry],
                  open: (_) => open(),
                ),
        ],
    ];
  }
}
