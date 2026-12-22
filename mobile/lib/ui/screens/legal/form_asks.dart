/// Questions the forms about risks, cases and plans ask in the same way: the same thing in two
/// languages, an amount and its currency, and several of a list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';

/// The value that is sent, its name, and a line that tells it from the others where a name does not.
typedef Choice = (String value, String name, String? detail);

/// The same words in both languages, under [name] and `<name>_ar`, the reader's own first.
List<FormAsk> bothAsks(
  Strings strings,
  String name,
  String label, {
  bool required = false,
  int lines = 1,
}) {
  final asks = [
    for (final (key, words) in [
      (name, 'legal.frame.fieldInEnglish'),
      ('${name}_ar', 'legal.frame.fieldInArabic'),
    ])
      FormAsk.words(key, strings(words, {'field': label}), required: required, lines: lines),
  ];

  return strings.isArabic ? asks.reversed.toList() : asks;
}

/// An amount in [name] and the money it is in, in [currency].
///
/// They are one question on the form and two in the answers, so the amount carries both until
/// [amountOf] takes them apart.
FormAsk amountAsk(
  Strings strings,
  String name,
  String label, {
  String? hint,
  bool required = false,
  required String currency,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => AmountField(
    label: label,
    amount: mapOf(value),
    currency: currency,
    hint: hint,
    error: error,
    onChanged: (amount) => onChanged('${amount['amount'] ?? ''}'.trim().isEmpty ? null : amount),
  ),
  required: required,
);

/// `{name: "1200.5", currency: "KWD"}` out of what [amountAsk] was answered with, or nothing.
Json amountOf(Json answers, String name, String currency) => switch (answers[name]) {
  {'amount': final Object? amount, 'currency': final Object? code} => {
    name: figureTyped(amount),
    currency: '$code'.trim().toUpperCase(),
  },
  _ => const {},
};

class AmountField extends StatelessWidget {
  const AmountField({
    super.key,
    required this.label,
    required this.amount,
    required this.currency,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final String label;

  /// `{amount, currency}`, or empty.
  final Json amount;

  /// What the currency is until somebody says otherwise.
  final String currency;
  final ValueChanged<Json> onChanged;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final code = '${amount['currency'] ?? currency}';

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        Expanded(
          flex: 5,
          child: WordsField(
            label: label,
            value: '${amount['amount'] ?? ''}',
            number: true,
            hint: hint,
            error: error,
            onChanged: (written) => onChanged({'amount': written, 'currency': code}),
          ),
        ),
        Expanded(
          flex: 3,
          child: WordsField(
            label: Strings.of(context)('legal.frame.currency'),
            value: code,
            onChanged: (written) =>
                onChanged({'amount': amount['amount'], 'currency': written.trim().toUpperCase()}),
          ),
        ),
      ],
    );
  }
}

/// One of a form's questions, answered with a list of values, or with null while none is chosen.
FormAsk pickAsk(
  String name,
  String label,
  List<Choice> choices, {
  bool required = false,
  String? hint,
  String Function(String written)? other,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => PickField(
    label: label,
    choices: choices,
    chosen: picked(value),
    hint: hint,
    error: error,
    other: other,
    onChanged: (values) => onChanged(values.isEmpty ? null : values),
  ),
  required: required,
);

/// What such a question was answered with.
List<String> picked(Object? value) => [
  for (final one in value is Iterable ? value : const <Object?>[]) '$one',
];

class PickField extends StatelessWidget {
  const PickField({
    super.key,
    required this.label,
    required this.choices,
    required this.chosen,
    required this.onChanged,
    this.hint,
    this.error,
    this.other,
  });

  final String label;
  final List<Choice> choices;
  final List<String> chosen;
  final ValueChanged<List<String>> onChanged;
  final String? hint;
  final String? error;

  /// Where a value may be one the list does not hold: the words that offer what was written.
  final String Function(String written)? other;

  @override
  Widget build(BuildContext context) {
    final names = {for (final (value, name, _) in choices) value: name};
    final open = choices.isNotEmpty || other != null;

    return PressField(
      label: label,
      value: chosen.isEmpty
          ? null
          : formatsOf(context).list([for (final one in chosen) isolated(names[one] ?? one)]),
      hint: hint,
      error: error,
      onTap: open
          ? () async {
              final values = await showSheet<List<String>>(
                context,
                PickSheet(title: label, choices: choices, chosen: chosen, other: other),
              );
              if (values != null) onChanged(values);
            }
          : null,
      onClear: () => onChanged(const []),
    );
  }
}

/// It answers with every value chosen, in the order of the list, or with null when it was put away.
class PickSheet extends StatefulWidget {
  const PickSheet({
    super.key,
    required this.title,
    required this.choices,
    required this.chosen,
    this.other,
  });

  final String title;
  final List<Choice> choices;
  final List<String> chosen;
  final String Function(String written)? other;

  @override
  State<PickSheet> createState() => _PickSheetState();
}

class _PickSheetState extends State<PickSheet> {
  static const _searchedFrom = 10;

  final _written = TextEditingController();
  late final Set<String> _chosen = {...widget.chosen};

  @override
  void initState() {
    super.initState();
    _written.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _written.dispose();
    super.dispose();
  }

  void _press(String value) =>
      setState(() => _chosen.contains(value) ? _chosen.remove(value) : _chosen.add(value));

  void _add(String value) {
    _chosen.add(value);
    _written.clear();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final typed = _written.text.trim();
    final wanted = typed.toLowerCase();
    final listed = {for (final (value, _, _) in widget.choices) value};
    final all = <Choice>[
      ...widget.choices,
      for (final value in _chosen)
        if (!listed.contains(value)) (value, value, null),
    ];
    final shown = [
      for (final one in all)
        if (one.$1.toLowerCase().contains(wanted) || one.$2.toLowerCase().contains(wanted)) one,
    ];
    final fresh = typed.isNotEmpty && !all.any((one) => one.$1.toLowerCase() == wanted);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.85),
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 10),
              child: Text(widget.title, style: theme.textTheme.titleLarge),
            ),
            if (widget.choices.length > _searchedFrom || widget.other != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: TextField(
                  controller: _written,
                  textDirection: typed.isEmpty ? null : directionOf(typed),
                  decoration: InputDecoration(
                    labelText: strings('app.search'),
                    prefixIcon: const Icon(Icons.search_rounded, size: 20),
                  ),
                ),
              ),
            Flexible(
              child: ListView(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
                children: [
                  if (widget.other case final offer? when fresh)
                    ListTile(
                      title: Text(offer(isolated(typed))),
                      leading: const Icon(Icons.add_rounded, size: 20),
                      minTileHeight: 48,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 10),
                      onTap: () => _add(typed),
                    ),
                  for (final (value, name, detail) in shown)
                    CheckboxListTile(
                      value: _chosen.contains(value),
                      title: Text(isolated(name), style: theme.textTheme.bodyLarge),
                      subtitle: detail == null ? null : Text(detail),
                      dense: true,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 10),
                      onChanged: (_) => _press(value),
                    ),
                  if (shown.isEmpty && !(fresh && widget.other != null))
                    Padding(
                      padding: const EdgeInsets.fromLTRB(10, 8, 10, 12),
                      child: Text(
                        strings('legal.compliance.noMatch'),
                        style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                      ),
                    ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
              child: FilledButton(
                onPressed: () => Navigator.of(context).pop([
                  for (final (value, _, _) in all)
                    if (_chosen.contains(value)) value,
                ]),
                child: Text(strings('filters.apply')),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
