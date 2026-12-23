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
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart';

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

  Widget _path(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final holder = mapOf(one['holder']);
    final through = [
      for (final id in listOf(one['path']).skip(1)) named(desk.nameOfCompany(strings, id)),
    ];

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            holder['masked'] == true
                ? strings('legal.record.nameWithheld')
                : isolated('${mapOf(holder['value'])['name'] ?? ''}'),
            style: theme.textTheme.titleSmall,
          ),
          end: Text(
            shareText(one['percentage']) ?? strings('legal.owners.through.noShare'),
            style: theme.textTheme.titleSmall,
          ),
        ),
        if (through.isNotEmpty)
          ProseText(
            strings('legal.owners.through.by', {'who': formatsOf(context).list(through)}),
            style: theme.textTheme.bodySmall,
          ),
        if (one['ends'] != _here)
          ProseText(
            strings('legal.owners.through.${one['ends']}'),
            style: theme.textTheme.bodySmall,
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final paths = pathsBehind(register);
    if (paths.isEmpty) return const SizedBox.shrink();

    return Panel(
      title: strings('legal.owners.through.title'),
      note: strings('legal.owners.through.body'),
      rows: [for (final one in paths) _path(context, one)],
    );
  }
}
