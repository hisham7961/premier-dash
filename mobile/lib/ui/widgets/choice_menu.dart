/// A menu whose choices can be read whole.
///
/// `DropdownButtonFormField` is dense by default, which fixes the closed field at one line. A
/// company's registered name is routinely longer than a handset is wide, so the field cut it: at
/// one and a half times the text size a reader saw less than half of the company they had chosen,
/// above figures that belong to it. Here the chosen line and every line in the open list wrap.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';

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

/// The legal entities a reader may choose between, named the way the server named them.
class EntityMenu extends StatelessWidget {
  const EntityMenu({
    super.key,
    required this.entities,
    required this.value,
    required this.onChanged,
    this.label,
  });

  /// The rows of `GET /legal/entities`, as they arrived.
  final List<dynamic> entities;
  final int? value;
  final ValueChanged<int?>? onChanged;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ChoiceMenu<int>(
      value: value,
      label: label,
      choices: [
        for (final row in entities.whereType<Map<dynamic, dynamic>>())
          if (row['id'] is num) ((row['id'] as num).toInt(), legalEntityName(strings, row)),
      ],
      onChanged: onChanged,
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
