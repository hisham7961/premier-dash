/// A menu whose choices can be read whole.
///
/// `DropdownButtonFormField` is dense by default, which fixes the closed field at one line. A
/// company's registered name is routinely longer than a handset is wide, so the field cut it: at
/// one and a half times the text size a reader saw less than half of the company they had chosen,
/// above figures that belong to it. Here the chosen line and every line in the open list wrap.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';

class ChoiceMenu<T> extends StatelessWidget {
  const ChoiceMenu({
    super.key,
    required this.value,
    required this.choices,
    required this.onChanged,
    this.label,
  });

  final T? value;

  /// What each choice is called, in the order the list shows them.
  final List<(T, String)> choices;
  final ValueChanged<T?>? onChanged;

  /// Left out where the card around the menu already carries it as its title.
  final String? label;

  @override
  Widget build(BuildContext context) => DropdownButtonFormField<T>(
    initialValue: value,
    isExpanded: true,
    // Both of these are needed: a dense field and a fixed item height each hold a name to one line.
    isDense: false,
    itemHeight: null,
    decoration: InputDecoration(
      labelText: label,
      contentPadding: const EdgeInsetsDirectional.fromSTEB(14, 4, 8, 4),
    ),
    items: [
      for (final (key, name) in choices)
        DropdownMenuItem<T>(
          value: key,
          child: Padding(padding: const EdgeInsets.symmetric(vertical: 6), child: Text(name)),
        ),
    ],
    onChanged: onChanged,
  );
}

/// One of several things, chosen from a sheet: each with its name and, where a name does not tell
/// it from the others, a line that does. [note] is what the list itself has to say, such as what
/// cannot be chosen here.
Future<T?> showChoiceSheet<T>(
  BuildContext context, {
  required String title,
  required T? value,
  required List<(T, String, String?)> choices,
  String? note,
}) => showModalBottomSheet<T>(
  context: context,
  showDragHandle: true,
  isScrollControlled: true,
  useSafeArea: true,
  builder: (context) {
    final colors = PremierColors.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.8),
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(12, 0, 12, 20),
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(10, 0, 10, 8),
            child: Text(title, style: Theme.of(context).textTheme.titleLarge),
          ),
          if (note != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(10, 0, 10, 8),
              child: Text(
                note,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: colors.muted),
              ),
            ),
          for (final (key, name, detail) in choices)
            ListTile(
              title: Text(name),
              subtitle: detail == null ? null : Text(detail),
              dense: true,
              minTileHeight: 48,
              contentPadding: const EdgeInsets.symmetric(horizontal: 10),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              selected: key == value,
              selectedColor: colors.brand,
              selectedTileColor: colors.brand.withValues(alpha: 0.10),
              trailing: key == value ? const Icon(Signs.check, size: 20) : null,
              onTap: () => Navigator.of(context).pop(key),
            ),
        ],
      ),
    );
  },
);

/// A row that opens a picker and shows what is currently picked.
class ChooserRow extends StatelessWidget {
  const ChooserRow({
    super.key,
    required this.label,
    required this.value,
    required this.empty,
    this.onTap,
  });

  final String label;
  final String value;
  final bool empty;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: colors.subtle.withValues(alpha: 0.4)),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: 11, color: colors.muted),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    value,
                    style: Theme.of(context).textTheme.bodyLarge
                        ?.copyWith(fontSize: 13.5, color: empty ? colors.subtle : colors.text),
                  ),
                ],
              ),
            ),
            Icon(Signs.down, size: 20, color: colors.subtle),
          ],
        ),
      ),
    );
  }
}

/// `display_name` is the server's: it has already picked the reader's language, with its own
/// fallback. The pair below it is for an answer that carries no `display_name`.
String legalEntityName(Strings strings, Map<dynamic, dynamic> row) {
  final display = '${row['display_name'] ?? ''}';

  if (display.isNotEmpty) return display;

  final arabic = '${row['name_ar'] ?? ''}';

  return strings.isArabic && arabic.isNotEmpty ? arabic : '${row['name'] ?? ''}';
}
