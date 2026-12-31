/// What a form asks for in more than a word or a short list: one thing or several out of a long
/// list, a record found by typing, words added one at a time, and lines of several answers each.
///
/// Each is a [FormAsk] of its own, so a form is still written as the list of what it asks. What was
/// chosen is held with its name, which the field shows, and travels as its key ([sendable]).
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/act.dart';
import '../../kit/sheet.dart' show ChoiceRow;
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'searched_list.dart' show SearchField;

/// What it is sent as, its name, and what tells it from another of that name.
typedef Choice = (String, String, String?);

/// Asks the server for what goes by these words.
typedef Finder = Future<List<Choice>> Function(String words);

/// One thing, out of [choices] or found by [search]. Answered with a [Choice]. What [leftOut] says
/// stands under what is offered: why it is not all there is. [otherwise] is offered whatever was typed,
/// for something the list does not hold.
FormAsk pickAsk(
  String name,
  String label, {
  List<Choice> choices = const [],
  Choice? otherwise,
  Finder? search,
  String? Function()? leftOut,
  String? hint,
  bool required = false,
}) => FormAsk.own(name, label, (value, onChanged, error) {
  final chosen = value as Choice?;

  return _ChooseField(
    label: label,
    hint: hint,
    error: error,
    choices: choices,
    otherwise: otherwise,
    search: search,
    leftOut: leftOut,
    chosen: [?chosen],
    onChanged: (picked) => onChanged(picked.firstOrNull),
    mayClear: !required,
  );
}, required: required);

/// Any number of [choices], or of what [search] finds. Answered with a list of them, or null while there
/// is none.
FormAsk severalAsk(
  String name,
  String label,
  List<Choice> choices, {
  Finder? search,
  String? hint,
  bool required = false,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => _ChooseField(
    label: label,
    hint: hint,
    error: error,
    choices: choices,
    search: search,
    several: true,
    chosen: [...?(value as List<Choice>?)],
    onChanged: (picked) => onChanged(picked.isEmpty ? null : picked),
  ),
  required: required,
);

/// One of [choices], without a form around it. Null when it was put away.
Future<Choice?> chooseOne(
  BuildContext context, {
  required String title,
  required List<Choice> choices,
  String? chosen,
  String? about,
}) async {
  final picked = await showSheet<List<Choice>>(
    context,
    _ChooseSheet(
      title: title,
      about: about,
      choices: choices,
      search: null,
      chosen: [
        for (final one in choices)
          if (one.$1 == chosen) one,
      ],
      several: false,
    ),
  );

  return picked?.firstOrNull;
}

/// Any number of [choices], without a form around them. Null when it was put away.
Future<List<Choice>?> chooseSeveral(
  BuildContext context, {
  required String title,
  required List<Choice> choices,
  Iterable<String> chosen = const [],
}) => showSheet<List<Choice>>(
  context,
  _ChooseSheet(
    title: title,
    choices: choices,
    search: null,
    chosen: [
      for (final one in choices)
        if (chosen.contains(one.$1)) one,
    ],
    several: true,
  ),
);

/// The same words in both languages, the reader's own first. Neither is filled in from the other: a
/// translation nobody checked is not what somebody wrote. A [hint] is about the two of them.
List<FormAsk> inBoth(Strings strings, String name, String label, {int lines = 1, String? hint}) {
  final arabic = strings.isArabic;
  FormAsk ask(String name, String language, {required bool last}) => FormAsk.words(
    name,
    '$label (${strings('legal.frame.$language')})',
    lines: lines,
    hint: last ? hint : null,
  );
  final both = [ask(name, 'inEnglish', last: arabic), ask('${name}_ar', 'inArabic', last: !arabic)];

  return arabic ? both.reversed.toList() : both;
}

/// Yes, no, or not said. Answered with a bool.
FormAsk yesNoAsk(
  Strings strings,
  String name,
  String label, {
  String? hint,
  bool required = false,
}) => FormAsk.own(
  name,
  label,
  required: required,
  (value, onChanged, error) => ChoiceField(
    label: label,
    hint: hint,
    error: error,
    value: switch (value) {
      true => 'yes',
      false => 'no',
      _ => null,
    },
    choices: [('yes', strings('app.yes'), null), ('no', strings('app.no'), null)],
    required: required,
    onChanged: (key) => onChanged(key == null ? null : key == 'yes'),
  ),
);

/// Words typed one at a time, a batch number for instance. Answered with a list of them.
FormAsk wordsAsk(String name, String label, {String? hint, bool required = false}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => _WordsListField(
    label: label,
    hint: hint,
    error: error,
    words: [...?(value as List<String>?)],
    onChanged: (words) => onChanged(words.isEmpty ? null : words),
  ),
  required: required,
);

/// The same few questions over again: a line for each ingredient of a product, say. Answered with a
/// list of answers. [said] is how a line reads once it is filled in: its name, and what follows it.
FormAsk linesAsk(
  String name,
  String label, {
  required String add,
  required List<FormAsk> Function(Json line) asks,
  required (String, String?) Function(Json line) said,
  bool required = false,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => _LinesField(
    label: label,
    add: add,
    asks: asks,
    said: said,
    error: error,
    lines: rowsOf(value),
    onChanged: (lines) => onChanged(lines.isEmpty ? null : lines),
  ),
  required: required,
);

bool _unsaid(Object? value) => switch (value) {
  null => true,
  final String words => words.trim().isEmpty,
  final List<Object?> several => several.isEmpty,
  _ => false,
};

Object? _travels(Object? value) => switch (value) {
  (final String key, String _, String? _) => int.tryParse(key) ?? key,
  final List<Object?> several => [for (final one in several) _travels(one)],
  final Map<dynamic, dynamic> line => {
    for (final MapEntry(key: name, :value) in line.entries)
      if (!_unsaid(value)) '$name': _travels(value),
  },
  final String words => words.trim(),
  _ => value,
};

/// The answers as the server reads them: only what was asked, and only what somebody filled in or
/// took away. It tells "not said" from "none", so what was left blank is not sent at all.
Json sendable(List<FormAsk> asked, Json answers, {Json held = const {}}) => {
  for (final ask in asked)
    if (!_unsaid(answers[ask.name]))
      ask.name: ask.number ? figureTyped(answers[ask.name]) : _travels(answers[ask.name])
    else if (!_unsaid(held[ask.name]))
      ask.name: null,
};

/// What of [body] is not as it stood [before], for a request that leaves the rest as it is. Several
/// things chosen are the same in any order.
Json whatChanged(Json body, Json before) {
  String plainly(Object? value) => switch (value) {
    final List<Object?> several => ([for (final one in several) '$one']..sort()).join(','),
    _ => '${value ?? ''}',
  };

  return {
    for (final MapEntry(key: name, :value) in body.entries)
      if (plainly(value) != plainly(before[name])) name: value,
  };
}

/// A form whose answers travel as [sendable] puts them. Answers with what [send] did.
class AskSheet extends StatelessWidget {
  const AskSheet({
    super.key,
    required this.title,
    required this.action,
    required this.send,
    this.asks = _nothing,
    this.body,
    this.about,
    this.held = const {},
    this.oneOf = const [],
    this.danger = false,
    this.settle,
    this.mayWait = const {},
    this.usual = const {},
    this.waitsUnder,
    this.folds = const [],
    this.follows,
  });

  static List<FormAsk> _nothing(Json answers) => const [];

  final String title;
  final String? body;

  /// Whom or what it is about, by name, under the title.
  final String? about;
  final String action;
  final List<FormAsk> Function(Json answers) asks;

  /// What is already known, in the shape its question answers in.
  final Json held;

  /// Questions of which one has to be answered, whichever it is: words in either language.
  final List<Set<String>> oneOf;
  final bool danger;
  final void Function(String name, Json answers)? settle;

  /// Questions that may stay open: they stand under one line, as in [FormSheet].
  final Set<String> mayWait;
  final Set<String> usual;
  final String? waitsUnder;

  /// As in [FormSheet].
  final List<AskFold> folds;
  final String? follows;

  final Future<Object?> Function(Json body) send;

  @override
  Widget build(BuildContext context) => FormSheet(
    title: title,
    body: body,
    about: about,
    action: action,
    held: held,
    danger: danger,
    settle: settle,
    mayWait: mayWait,
    usual: usual,
    waitsUnder: waitsUnder,
    folds: folds,
    follows: follows,
    asks: asks,
    wrong: (name, answers) =>
        oneOf.any((group) => group.contains(name) && group.every((one) => _unsaid(answers[one])))
        ? Strings.of(context)('legal.frame.needed')
        : null,
    send: (answers) => send(sendable(asks(answers), answers, held: held)),
  );
}

/// A form that has to know something before it can ask. It is fetched on the sheet, so that the
/// press is answered at once and a failure is said where it was made.
class ReadySheet<T> extends StatelessWidget {
  const ReadySheet({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T known) builder;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    // The form keeps to the room of the sheet, and its act stands under the thumb however much it asks.
    builder: (_, room) => AsyncSection<T>(
      load: load,
      // What comes stands where its questions will, clear of the edges of the sheet.
      shape: const Padding(
        padding: EdgeInsets.fromLTRB(Space.four, 0, Space.four, Space.five),
        child: PanelSkeleton(rows: 4, panel: false, scrollable: false),
      ),
      builder: (context, known) => ConstrainedBox(
        constraints: BoxConstraints(maxHeight: room.maxHeight),
        child: builder(context, known),
      ),
    ),
  );
}

/// Said in the place of a form that has nothing to offer: what is missing, and where it is recorded.
class NothingToAsk extends StatelessWidget {
  const NothingToAsk({super.key, required this.title, required this.why});

  final String title;
  final String why;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Space.four, 0, Space.four, Space.five),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(title, style: context.type.headlineSmall),
        ProseText(why, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
        const SizedBox(height: Space.two),
        Act(
          Strings.of(context)('app.close'),
          isWide: true,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    ),
  );
}

// ─── The fields ───

class _ChooseField extends StatelessWidget {
  const _ChooseField({
    required this.label,
    required this.choices,
    required this.chosen,
    required this.onChanged,
    this.otherwise,
    this.search,
    this.leftOut,
    this.several = false,
    this.mayClear = false,
    this.hint,
    this.error,
  });

  final String label;
  final List<Choice> choices;
  final Choice? otherwise;
  final Finder? search;
  final String? Function()? leftOut;
  final List<Choice> chosen;
  final ValueChanged<List<Choice>> onChanged;
  final bool several;
  final bool mayClear;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) => PressField(
    label: label,
    value: chosen.isEmpty
        ? null
        : formatsOf(context).list([for (final (_, name, _) in chosen) isolated(name)]),
    hint: hint,
    error: error,
    icon: search == null ? Signs.down : Signs.search,
    onTap: search == null && choices.isEmpty
        ? null
        : () async {
            final picked = await showSheet<List<Choice>>(
              context,
              _ChooseSheet(
                title: label,
                choices: choices,
                otherwise: otherwise,
                search: search,
                leftOut: leftOut,
                chosen: chosen,
                several: several,
              ),
            );
            if (picked != null) onChanged(picked);
          },
    onClear: mayClear ? () => onChanged(const []) : null,
  );
}

class _ChooseSheet extends StatefulWidget {
  const _ChooseSheet({
    required this.title,
    required this.choices,
    required this.search,
    required this.chosen,
    required this.several,
    this.otherwise,
    this.leftOut,
    this.about,
  });

  final String title;

  /// What the choice rests on, under its title.
  final String? about;
  final List<Choice> choices;
  final Choice? otherwise;
  final Finder? search;
  final String? Function()? leftOut;
  final List<Choice> chosen;
  final bool several;

  @override
  State<_ChooseSheet> createState() => _ChooseSheetState();
}

class _ChooseSheetState extends State<_ChooseSheet> {
  late List<Choice> _chosen = widget.chosen;
  String _words = '';

  /// Short enough to be seen whole, so there is nothing to look for.
  static const _few = 10;

  bool _isChosen(Choice one) => _chosen.any((other) => other.$1 == one.$1);

  void _press(Choice one) {
    if (!widget.several) return Navigator.of(context).pop([one]);

    final wasChosen = _isChosen(one);
    final all = [
      for (final other in _chosen)
        if (other.$1 != one.$1) other,
      if (!wasChosen) one,
    ];
    setState(
      () => _chosen = [
        // In the order of the list, so that the same choice is always written alike. What was found by
        // its words is not in there, and follows as it was chosen.
        for (final choice in widget.choices)
          if (all.any((other) => other.$1 == choice.$1)) choice,
        for (final other in all)
          if (!widget.choices.any((choice) => choice.$1 == other.$1)) other,
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final wanted = _words.trim().toLowerCase();
    final isPutFirst = !widget.several && wanted.isEmpty && widget.choices.length > _few;

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.8),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 10),
              child: Text(widget.title, style: Theme.of(context).textTheme.titleLarge),
            ),
            if (widget.about case final about?)
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 0, 22, 14),
                child: ProseText(about, style: Theme.of(context).textTheme.bodyMedium),
              ),
            if (widget.search != null || widget.choices.length > _few)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: SearchField(
                  label: strings('app.search'),
                  hint: '',
                  value: _words,
                  onChanged: (words) => setState(() => _words = words),
                ),
              ),
            Flexible(
              child: switch (widget.search) {
                final find? => SingleChildScrollView(
                  child: AsyncSection<List<Choice>>(
                    key: ValueKey(_words),
                    load: () => find(_words),
                    rows: 4,
                    builder: (context, found) => _found(context, found),
                  ),
                ),
                null => SingleChildScrollView(
                  child: _found(context, [
                    // What holds now stands first in a list too long to be seen whole.
                    if (isPutFirst) ...widget.choices.where(_isChosen),
                    for (final one in widget.choices)
                      if (one.$2.toLowerCase().contains(wanted) && !(isPutFirst && _isChosen(one)))
                        one,
                    ?widget.otherwise,
                  ]),
                ),
              },
            ),
            if (widget.several)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
                child: FilledButton(
                  onPressed: () => Navigator.of(context).pop(_chosen),
                  child: Text(strings('filters.apply')),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _found(BuildContext context, List<Choice> found) => switch (widget.leftOut?.call()) {
    final words? => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _rows(found),
        Padding(
          padding: const EdgeInsets.fromLTRB(22, 0, 22, 20),
          child: ProseText(words, style: Theme.of(context).textTheme.bodySmall),
        ),
      ],
    ),
    null => _rows(found),
  };

  Widget _rows(List<Choice> shown) {
    final wanted = _words.trim();

    if (shown.isEmpty) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(22, 8, 22, 24),
        child: ProseText(
          Strings.of(context)(
            // Nothing was looked for yet, which is not the same as nothing being there.
            widget.search != null && wanted.length < 2
                ? 'legal.shared.typeToFind'
                : 'legal.compliance.noMatch',
          ),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
      child: Column(
        children: [
          for (final one in shown)
            ChoiceRow(
              isolated(one.$2),
              about: one.$3 == null ? null : isolated(one.$3!),
              isOfSeveral: widget.several,
              isChosen: _isChosen(one),
              onTap: () => _press(one),
            ),
        ],
      ),
    );
  }
}

class _WordsListField extends StatefulWidget {
  const _WordsListField({
    required this.label,
    required this.words,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final String label;
  final List<String> words;
  final ValueChanged<List<String>> onChanged;
  final String? hint;
  final String? error;

  @override
  State<_WordsListField> createState() => _WordsListFieldState();
}

class _WordsListFieldState extends State<_WordsListField> {
  final _typed = TextEditingController();
  late List<String> _added = widget.words;

  @override
  void dispose() {
    _typed.dispose();
    super.dispose();
  }

  /// What is still in the box counts too: nobody has to know that a word wants adding.
  void _tell() {
    final pending = _typed.text.trim();
    widget.onChanged([..._added, if (pending.isNotEmpty && !_added.contains(pending)) pending]);
  }

  void _add() {
    final word = _typed.text.trim();
    if (word.isEmpty) return;
    setState(() {
      if (!_added.contains(word)) _added = [..._added, word];
      _typed.clear();
    });
    _tell();
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 6,
    children: [
      TextField(
        controller: _typed,
        onChanged: (_) => _tell(),
        onSubmitted: (_) => _add(),
        textInputAction: TextInputAction.done,
        decoration: InputDecoration(
          labelText: widget.label,
          helperText: widget.hint,
          helperMaxLines: 6,
          errorText: widget.error,
          suffixIcon: IconButton(
            icon: const Icon(Signs.add, size: 20),
            tooltip: Strings.of(context)('legal.shared.addOne'),
            onPressed: _add,
          ),
        ),
      ),
      if (_added.isNotEmpty)
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            for (final word in _added)
              InputChip(
                label: Text(isolated(word)),
                deleteButtonTooltipMessage: Strings.of(context)('app.clear'),
                onDeleted: () {
                  setState(() => _added = [..._added]..remove(word));
                  _tell();
                },
              ),
          ],
        ),
    ],
  );
}

class _LinesField extends StatelessWidget {
  const _LinesField({
    required this.label,
    required this.add,
    required this.asks,
    required this.said,
    required this.lines,
    required this.onChanged,
    this.error,
  });

  final String label;
  final String add;
  final List<FormAsk> Function(Json line) asks;
  final (String, String?) Function(Json line) said;
  final List<Json> lines;
  final ValueChanged<List<Json>> onChanged;
  final String? error;

  Future<Json?> _ask(BuildContext context, Json line) => showSheet<Json>(
    context,
    FormSheet(
      title: line.isEmpty ? add : said(line).$1,
      action: Strings.of(context)(line.isEmpty ? 'legal.shared.addOne' : 'app.save'),
      held: line,
      asks: asks,
      send: (answers) async => {
        for (final ask in asks(answers))
          if (!_unsaid(answers[ask.name]))
            ask.name: ask.number ? figureTyped(answers[ask.name]) : answers[ask.name],
      },
    ),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(label, style: theme.textTheme.labelLarge),
        const SizedBox(height: 4),
        for (final (index, line) in lines.indexed)
          ListTile(
            contentPadding: EdgeInsets.zero,
            dense: true,
            title: ProseText(isolated(said(line).$1), style: theme.textTheme.bodyLarge),
            subtitle: switch (said(line).$2) {
              final more? => ProseText(more, style: theme.textTheme.bodySmall),
              null => null,
            },
            trailing: IconButton(
              icon: const Icon(Signs.close, size: 18),
              tooltip: strings('app.clear'),
              onPressed: () => onChanged([...lines]..removeAt(index)),
            ),
            onTap: () async {
              final changed = await _ask(context, line);
              if (changed != null) onChanged([...lines]..[index] = changed);
            },
          ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
            onPressed: () async {
              final line = await _ask(context, const {});
              if (line != null && line.isNotEmpty) onChanged([...lines, line]);
            },
            icon: const Icon(Signs.add, size: 18),
            label: Text(add),
          ),
        ),
        if (error case final words?)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(words, style: theme.textTheme.bodySmall?.copyWith(color: colors.negative)),
          ),
      ],
    );
  }
}
