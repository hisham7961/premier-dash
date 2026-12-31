/// The mark of a party somebody confirmed to be on a sanctions list, wherever the party's name
/// stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show LeadsOn;
import 'legal_links.dart';

/// A block of its own on whatever it stands, because nothing else said of a party weighs as much: who confirmed it, when,
/// and as whom the list names the party. It leads to the risk that is open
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
    final risk = mark['risk_id'];
    final open = legalLink(
      context,
      risk == null
          ? '/legal/controls/sanctions_screening?entity=$entity'
          : '/legal/risks/$risk?entity=$entity',
      auth: auth,
      filters: filters,
    );

    return Tile(
      block: (hues) => hues.coral,
      padding: const EdgeInsets.fromLTRB(Space.five, Space.five, Space.five, Space.two),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              spacing: Space.two,
              children: [
                Icon(Signs.alert, color: context.shades.text, size: TypeStep.three),
                Expanded(
                  child: Text(
                    strings('legal.compliance.listed.is'),
                    style: context.type.titleMedium,
                  ),
                ),
              ],
            ),
            if (name case final name?) NameText(isolated(name), style: context.type.headlineSmall),
            ProseText(listedAs(strings, formatsOf(context), mark), style: context.type.bodyMedium),
            if (open != null)
              LeadsOn(
                strings(
                  risk == null
                      ? 'legal.compliance.listed.compared'
                      : 'legal.compliance.listed.risk',
                ),
                open,
              ),
          ],
        ),
      ),
    );
  }
}
