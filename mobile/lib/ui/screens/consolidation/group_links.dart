/// The pages of a group by the addresses the web has them under, so that a link the server wrote
/// opens the same page here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/consolidation.dart';
import '../../../models/reader_pages.dart';
import '../../../state/app_state.dart';
import 'entries_screen.dart';
import 'group_pieces.dart';
import 'group_screen.dart';
import 'groups_screen.dart';
import 'line_screen.dart';
import 'matches_screen.dart';
import 'paper_screen.dart';
import 'part_screen.dart';
import 'report_screen.dart';
import 'reports_screen.dart';
import 'versions_screen.dart';

const _root = '/finance/consolidation';

/// The page of a group that lists what is of one kind. [list] is which of its lists it opens with,
/// where it has several.
Widget groupPart(GroupDesk desk, GroupPart part, {String? list}) => switch (part) {
  GroupPart.reports => GroupReportsScreen(desk: desk),
  GroupPart.matches => GroupMatchesScreen(desk: desk, list: list),
  GroupPart.entries => GroupEntriesScreen(desk: desk),
  _ => VersionsScreen(desk: desk, kind: part),
};

/// The page an address of a group names: `/finance/consolidation/3/structures/12`. Null where it is
/// no such address, or this reader may not open what is behind it.
Widget? groupPageAt(Uri address, AuthController auth, FiltersController filters) {
  if (!'${address.path}/'.startsWith('$_root/')) return null;
  if (!auth.opensPage(pageAt(address.path) ?? 'consolidation')) return null;

  final parts = address.path.substring(_root.length).split('/').where((part) => part.isNotEmpty);
  final (names, numbers) = (parts.toList(), [for (final part in parts) int.tryParse(part)]);
  if (names.isEmpty) return GroupsScreen(auth: auth, filters: filters);

  final group = numbers.first;
  if (group == null) return null;
  final desk = GroupDesk(auth: auth, filters: filters, id: group);
  if (names.length == 1) return GroupScreen(desk: desk);

  final part = GroupPart.at(names[1]);
  if (part == null) return null;
  if (names.length == 2) {
    final match = int.tryParse(address.queryParameters['match'] ?? '');

    return part == GroupPart.matches && match != null
        ? GroupMatchesScreen(desk: desk, match: match)
        : groupPart(desk, part, list: address.queryParameters['state']);
  }

  final record = numbers[2];
  if (record == null) return null;

  return switch (names.skip(3).toList()) {
    [] when part == GroupPart.reports => GroupReportScreen(desk: desk, report: record),
    [] when part.isPaper => PaperScreen(desk: desk, kind: part, paper: record),
    ['lines', final line] when part == GroupPart.reports && int.tryParse(line) != null =>
      GroupLineScreen(desk: desk, report: record, line: int.parse(line)),
    ['parts', final one] when part == GroupPart.reports && int.tryParse(one) != null =>
      GroupPartScreen(desk: desk, report: record, part: int.parse(one)),
    _ => null,
  };
}
