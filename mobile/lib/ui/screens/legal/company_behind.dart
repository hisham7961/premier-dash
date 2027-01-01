/// Who stands behind the owners of a company that are companies themselves, followed through every
/// company on this platform that holds a share.
///
/// It is what the register says and no conclusion about who the owners in the end are: a person names
/// those against an approved rule.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'company_pieces.dart';
import 'company_words.dart';
import 'law_pieces.dart' show IfAny;

/// Where a path of owners stops without an end: words for each of these stand beside it.
const _here = 'here';

/// The paths that lead further than the owners a page lists already.
List<Json> pathsBehind(Json register) => [
  for (final one in rowsOf(register['chain']))
    if (listOf(one['path']).length > 1 || one['ends'] != _here) one,
];

class BehindOwners extends StatelessWidget {
  const BehindOwners(this.desk, this.register, {super.key});

  final CompanyDesk desk;

  /// The answer of `/legal/entities/{id}/ownership`.
  final Json register;

  /// The companies between this one and the owner, by name.
  String? _through(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final names = [
      for (final id in listOf(one['path']).skip(1)) named(desk.nameOfCompany(strings, id)),
    ];

    return names.isEmpty
        ? null
        : atStart(strings('legal.owners.through.by', {'who': formatsOf(context).list(names)}));
  }

  Widget _path(BuildContext context, Json one, {required bool isOneWay}) {
    final strings = Strings.of(context);
    final holder = mapOf(one['holder']);
    final share = shareText(one['percentage']);

    return EntryRow(
      name: holder['masked'] == true
          ? strings('legal.record.nameWithheld')
          : isolated('${mapOf(holder['value'])['name'] ?? ''}'),
      about: [
        if (!isOneWay) ?_through(context, one),
        if (one['ends'] != _here) strings('legal.owners.through.${one['ends']}'),
        // What nobody knows is told with the rest and has not the weight of a share.
        if (share == null) strings('legal.owners.through.noShare'),
      ].join('\n').ifAny,
      figure: share == null ? null : Text(share, style: EntryRow.figureStyle(context)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final paths = pathsBehind(register);
    if (paths.isEmpty) return const SizedBox.shrink();
    final ways = {for (final one in paths) _through(context, one)};
    // Where all of them hold it through the same companies, those are named once over the rows.
    final isOneWay = paths.length > 1 && ways.length == 1;

    return RowPanel(
      title: strings('legal.owners.through.title'),
      about: [strings('legal.owners.through.body'), if (isOneWay) ?ways.single].join('\n'),
      children: [for (final one in paths) _path(context, one, isOneWay: isOneWay)],
    );
  }
}
