/// A menu whose choices can be read whole.
///
/// `DropdownButtonFormField` is dense by default, which fixes the closed field at one line. A
/// company's registered name is routinely longer than a handset is wide, so the field cut it: at
/// one and a half times the text size a reader saw less than half of the company they had chosen,
/// above figures that belong to it. Here the chosen line and every line in the open list wrap.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../kit/kit.dart' hide Figure;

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
    // The mark and the letters of every other choice of a form.
    icon: Icon(Signs.down, size: 18, color: context.shades.text2),
    style: context.type.bodyLarge,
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
}) => openSheet<T>(
  context,
  title: title,
  about: note,
  fits: choices.length < 9,
  builder: (context) => _ChoiceRows(choices: choices, chosen: value),
);

/// The choices of a sheet. More than a hand scrolls through can be found by their words.
class _ChoiceRows<T> extends StatefulWidget {
  const _ChoiceRows({required this.choices, required this.chosen});

  final List<(T, String, String?)> choices;
  final T? chosen;

  @override
  State<_ChoiceRows<T>> createState() => _ChoiceRowsState<T>();
}

class _ChoiceRowsState<T> extends State<_ChoiceRows<T>> {
  static const _many = 14;

  final _words = TextEditingController();

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asked = _words.text.trim().toLowerCase();
    final found = [
      for (final one in widget.choices)
        if (asked.isEmpty || '${one.$2} ${one.$3 ?? ''}'.toLowerCase().contains(asked)) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.choices.length > _many) ...[
          FindField(
            says: strings('app.search'),
            controller: _words,
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: Space.two),
        ],
        if (found.isEmpty)
          Blank(
            title: strings('search.nothing', {'term': _words.text.trim()}),
            sign: Signs.search,
            room: Room.row,
          ),
        for (final (key, name, detail) in found)
          ChoiceRow(
            name,
            about: detail,
            isChosen: key == widget.chosen,
            onTap: () {
              Feel.choose();
              Navigator.of(context).pop(key);
            },
          ),
      ],
    );
  }
}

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
    final shades = context.shades;

    return Material(
      color: shades.up,
      borderRadius: BorderRadius.circular(Corner.inner),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      label,
                      style: context.type.bodySmall?.copyWith(
                        fontSize: TypeStep.zero,
                        color: shades.text2,
                      ),
                    ),
                    Text(
                      value,
                      style: context.type.bodyLarge?.copyWith(color: empty ? shades.text3 : null),
                    ),
                  ],
                ),
              ),
              Icon(Signs.down, size: 18, color: shades.text2),
            ],
          ),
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
