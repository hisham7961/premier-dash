/// The mark of a party somebody confirmed to be on a sanctions list, wherever the party's name
/// stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show LinkLine;
import 'legal_links.dart';

/// Who confirmed it, when, and as whom the list names the party. It leads to the risk that is open
/// about it, and otherwise to the page where names are compared.
class ListedMark extends StatelessWidget {
  const ListedMark(
    this.mark, {
    super.key,
    required this.entity,
    required this.auth,
    required this.filters,
    this.name,
  });

  /// `listed`, as the server puts it beside a name.
  final Json mark;
  final int entity;
  final AuthController auth;
  final FiltersController filters;

  /// Whose mark it is, where the entry it stands on names several.
  final String? name;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final risk = mark['risk_id'];
    final open = legalLink(
      context,
      risk == null
          ? '/legal/controls/sanctions_screening?entity=$entity'
          : '/legal/risks/$risk?entity=$entity',
      auth: auth,
      filters: filters,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 5,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 5,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StatusChip(
              strings('legal.compliance.listed.is'),
              tone: PremierColors.of(context).negative,
            ),
            if (name case final name?) Text(isolated(name), style: text.titleSmall),
          ],
        ),
        ProseText(listedAs(strings, formatsOf(context), mark), style: text.bodySmall),
        if (open != null)
          LinkLine(
            strings(
              risk == null ? 'legal.compliance.listed.compared' : 'legal.compliance.listed.risk',
            ),
            open,
          ),
      ],
    );
  }
}
