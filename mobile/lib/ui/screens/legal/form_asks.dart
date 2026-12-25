/// Questions the forms about risks, cases and plans ask in the same way: the same thing in two
/// languages, an amount and its currency, several of a list, and rows of something.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' show ReadySheet;

/// The value that is sent, its name, and a line that tells it from the others where a name does not.
typedef Choice = (String value, String name, String? detail);

/// Each of [keys] with its words, as a form or a sheet offers them.
List<Choice> worded(Iterable<Object?> keys, String Function(String key) words) => [
  for (final key in keys) ('$key', words('$key'), null),
];

/// Places as a form offers them: by number, with their names.
List<Choice> byNumber(Strings strings, Iterable<Json> rows) => [
  for (final row in rows) ('${row['id']}', isolated(nameOf(strings, row) ?? '${row['id']}'), null),
];

/// "Dubai (United Arab Emirates)" where a place is part of another.
String placeName(Strings strings, Json place) {
  final name = nameOf(strings, place) ?? '';
  final within =
      nameOf(strings, place['parent']) ?? inLanguage(strings, place['within'], place['within_ar']);

  return within == null ? name : '$name ($within)';
}

List<Choice> placeChoices(Strings strings, Iterable<Json> places) =>
    [for (final place in places) ('${place['id']}', isolated(placeName(strings, place)), null)]
      ..sort((a, b) => a.$2.compareTo(b.$2));

/// The places a plan can be about, those with reviewed rules first.
List<Choice> placesOffered(Strings strings, Json offered) => [
  for (final covered in [true, false])
    ...placeChoices(strings, [
      for (final place in rowsOf(offered['places']))
        if ((place['is_covered'] == true) == covered) place,
    ]).map(
      (one) => covered ? one : (one.$1, one.$2, strings('legal.expansion.none.no_legal_coverage')),
    ),
];

List<Choice> countriesOffered(Strings strings, Json offered) => [
  for (final one in rowsOf(offered['countries']))
    (
      '${one['value']}',
      isolated(inLanguage(strings, one['label'], one['label_ar']) ?? '${one['value']}'),
      null,
    ),
];

List<Choice> currenciesOffered(Json offered) => [
  for (final code in listOf(offered['currencies'])) ('$code', isolated('$code'), null),
];

/// The words that offer something as it was written, where a list does not hold it.
String Function(String written) orWritten(Strings strings) =>
    (written) => strings('legal.form.addThis', {'name': written});

/// Today where the business is, as the server writes a day.
String today() => Formats.apiDate(DateTime.now());

/// What was answered to [names], without the ones left empty: the server tells "not said" from
/// "none".
Json saidOf(Json answers, List<String> names) => {
  for (final name in names)
    if (answers[name] case final value? when '$value'.trim().isNotEmpty)
      name: value is String ? value.trim() : value,
};

/// The same for something chosen by its number.
Json numbersOf(Json answers, List<String> names) => {
  for (final name in names)
    if (answers[name] != null) name: int.tryParse('${answers[name]}'),
};

/// A sheet whose choices are asked for when somebody opens it.
Future<Object?> sheetOf<T>(
  BuildContext context,
  Future<T> Function() ask,
  Widget Function(T choices) sheet,
) async {
  final choices = await ask();

  return context.mounted ? showSheet<Object>(context, sheet(choices)) : null;
}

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
/// [amountOf] takes them apart. A currency said before its amount stays said.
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
    onChanged: onChanged,
  ),
  required: required,
  isBlank: (answer) => '${mapOf(answer)['amount'] ?? ''}'.trim().isEmpty,
);

/// `{name: "1200.5", currency: "KWD"}` out of what [amountAsk] was answered with, or nothing. Where the
/// currency was taken out, the server says that it is missing.
Json amountOf(Json answers, String name, String currency) => switch (answers[name]) {
  {'amount': final Object? amount} && final Map<dynamic, dynamic> both
      when '${amount ?? ''}'.trim().isNotEmpty =>
    {name: figureTyped(amount), currency: '${both['currency'] ?? ''}'.trim().toUpperCase()},
  _ => const {},
};

/// A share is asked for as a percentage and kept as a part of one. What is no figure goes as it was
/// typed, for the server to refuse.
Object? partOfOne(Object? percent) => switch (num.tryParse('${percent ?? ''}')) {
  final figure? => figure / 100,
  null => percent,
};

/// `0.7` as the question about it is answered: `70`.
String? asPercent(Object? part) => switch (num.tryParse('${part ?? ''}')) {
  final figure? => plainDecimal((figure * 100).toStringAsFixed(2)),
  null => null,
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
  Future<List<Choice>> Function()? ask,
  Set<String> stays = const {},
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
    ask: ask,
    stays: stays,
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
    this.ask,
    this.stays = const {},
  });

  final String label;
  final List<Choice> choices;
  final List<String> chosen;
  final ValueChanged<List<String>> onChanged;
  final String? hint;
  final String? error;

  /// Where a value may be one the list does not hold: the words that offer what was written.
  final String Function(String written)? other;

  /// Where what there is to choose from hangs on the rest of the form, and is asked for when
  /// somebody opens it.
  final Future<List<Choice>> Function()? ask;

  /// Those among them that cannot be left out.
  final Set<String> stays;

  @override
  Widget build(BuildContext context) {
    final names = {for (final (value, name, _) in choices) value: name};
    final open = choices.isNotEmpty || other != null || ask != null;
    Widget sheet(List<Choice> offered) =>
        PickSheet(title: label, choices: offered, chosen: chosen, other: other, stays: stays);

    return PressField(
      label: label,
      value: chosen.isEmpty
          ? null
          : formatsOf(context).list([for (final one in chosen) isolated(names[one] ?? one)]),
      hint: hint,
      error: error,
      onTap: open
          ? () async {
              final values = await showSheet<List<String>>(context, switch (ask) {
                final load? => ReadySheet(load: load, builder: (_, offered) => sheet(offered)),
                null => sheet(choices),
              });
              if (values != null) onChanged(values);
            }
          : null,
      onClear: stays.isEmpty ? () => onChanged(const []) : null,
    );
  }
}

/// It answers with every value chosen, in the order of the list, or with null when it was put away.
class PickSheet extends StatefulWidget {
  const PickSheet({
    super.key,
    required this.title,
    required this.choices,
    this.chosen = const [],
    this.other,
    this.note,
    this.action,
    this.least = 0,
    this.most,
    this.stays = const {},
  });

  final String title;
  final List<Choice> choices;
  final List<String> chosen;
  final String Function(String written)? other;

  /// What to choose, where the title does not say it.
  final String? note;

  /// What becomes of them, where they are not simply kept.
  final String? action;

  /// How few and how many can be chosen.
  final int least;
  final int? most;

  /// Those among the chosen that cannot be left out.
  final Set<String> stays;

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
    final full = widget.most != null && _chosen.length >= widget.most!;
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
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  Text(widget.title, style: theme.textTheme.titleLarge),
                  if (widget.note case final words?) Text(words, style: theme.textTheme.bodyMedium),
                ],
              ),
            ),
            if (widget.choices.length > _searchedFrom || widget.other != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: TextField(
                  controller: _written,
                  textDirection: typed.isEmpty ? null : directionOf(typed),
                  decoration: InputDecoration(
                    labelText: strings(
                      widget.other == null ? 'app.search' : 'legal.form.searchOrWrite',
                    ),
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
                      onChanged: switch (_chosen.contains(value)) {
                        true when widget.stays.contains(value) => null,
                        false when full => null,
                        _ => (_) => _press(value),
                      },
                    ),
                  if (shown.isEmpty && !(fresh && widget.other != null))
                    Padding(
                      padding: const EdgeInsets.fromLTRB(10, 8, 10, 12),
                      child: Text(
                        strings(
                          all.isEmpty ? 'legal.form.nothingListed' : 'legal.compliance.noMatch',
                        ),
                        style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                      ),
                    ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
              child: FilledButton(
                onPressed: _chosen.length < widget.least
                    ? null
                    : () => Navigator.of(context).pop([
                        for (final (value, _, _) in all)
                          if (_chosen.contains(value)) value,
                      ]),
                child: Text(widget.action ?? strings('filters.apply')),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Several things of one kind, each written on a sheet of its own, answered with a list of them.
///
/// [of] is what one is asked for, [said] names one on the form, and [row] makes what is kept of the
/// answers.
FormAsk rowsAsk(
  String name,
  String label, {
  required String add,
  required List<FormAsk> Function(Json answers) of,
  required String Function(Json row) said,
  String? Function(Json row)? detail,
  Json Function(Json answers)? row,
  Json Function(Json row)? held,
  Json start = const {},
  String? hint,
  bool required = false,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => RowsField(
    label: label,
    add: add,
    rows: rowsOf(value),
    of: of,
    said: said,
    detail: detail,
    row: row ?? _whole,
    held: held ?? _whole,
    start: start,
    hint: hint,
    error: error,
    onChanged: (rows) => onChanged(rows.isEmpty ? null : rows),
  ),
  required: required,
);

Json _whole(Json row) => row;

class RowsField extends StatelessWidget {
  const RowsField({
    super.key,
    required this.label,
    required this.add,
    required this.rows,
    required this.of,
    required this.said,
    required this.onChanged,
    required this.row,
    required this.held,
    this.start = const {},
    this.detail,
    this.hint,
    this.error,
  });

  final String label;

  /// The words that start another one.
  final String add;
  final List<Json> rows;
  final List<FormAsk> Function(Json answers) of;
  final String Function(Json row) said;
  final String? Function(Json row)? detail;

  /// What is kept of the answers, and the answers one that was kept began with.
  final Json Function(Json answers) row;
  final Json Function(Json row) held;

  /// What a new one is answered with already.
  final Json start;
  final ValueChanged<List<Json>> onChanged;
  final String? hint;
  final String? error;

  Future<void> _write(BuildContext context, [int? at]) async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: at == null ? add : label,
        action: strings(at == null ? 'legal.form.add' : 'app.save'),
        held: at == null ? start : held(rows[at]),
        asks: of,
        send: (answers) async => row(answers),
      ),
    );
    if (answers == null) return;

    onChanged([
      for (final (index, one) in rows.indexed) index == at ? answers : one,
      if (at == null) answers,
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return InputDecorator(
      decoration: InputDecoration(
        labelText: label,
        floatingLabelBehavior: FloatingLabelBehavior.always,
        contentPadding: const EdgeInsetsDirectional.fromSTEB(14, 14, 6, 6),
        helperText: switch (hint) {
          null => null,
          final words => strings.isArabic ? isolateFiguresInProse(words) : words,
        },
        helperMaxLines: 6,
        errorText: error,
        errorMaxLines: 4,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (index, one) in rows.indexed)
            Row(
              children: [
                Expanded(
                  child: Semantics(
                    button: true,
                    child: InkWell(
                      onTap: () => _write(context, index),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 2,
                          children: [
                            ProseText(said(one), style: theme.textTheme.bodyLarge),
                            if (detail?.call(one) case final words?)
                              ProseText(words, style: theme.textTheme.bodySmall),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close_rounded, size: 18),
                  tooltip: strings('legal.form.remove', {'name': said(one)}),
                  onPressed: () => onChanged([
                    for (final (other, kept) in rows.indexed)
                      if (other != index) kept,
                  ]),
                ),
              ],
            ),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton.icon(
              style: TextButton.styleFrom(
                padding: const EdgeInsetsDirectional.only(end: 12),
                minimumSize: const Size(0, 44),
              ),
              onPressed: () => _write(context),
              icon: const Icon(Icons.add_rounded, size: 18),
              label: Text(add),
            ),
          ),
        ],
      ),
    );
  }
}
