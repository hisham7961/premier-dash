/// A long list of the center: searched, narrowed and read page by page, with what it means that nothing is
/// in it. And the few parts a page can be divided into.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/searched_list.dart';

export '../../legal/searched_list.dart' show Opening;

/// The words a link searches for. The addresses of the web call them `words`, the lists of this app `q`.
String? wordsOfLink(Map<String, String> start) => switch (start['q'] ?? start['words']) {
  null || '' => null,
  final words => words,
};

class CenterList extends StatefulWidget {
  const CenterList({
    super.key,
    required this.title,
    required this.ask,
    required this.row,
    required this.none,
    this.search,
    this.filters = const [],
    this.start = const {},
    this.isNarrowed = false,
    this.opening,
    this.head,
    this.together,
    this.notes,
  });

  final String title;

  /// One page of it, given what it is narrowed to by name. What is not narrowed is not in there.
  final Future<Json> Function(Map<String, String> filters, int page) ask;
  final Widget Function(Json row) row;

  /// Said where there are none. Whether something is left out decides what that means.
  final String Function(Map<String, String> filters, {required bool isNarrowed}) none;

  /// What the box for words is called. Null where the list cannot be searched.
  final String? search;

  /// What it can be narrowed by, each a choice or a day.
  final List<FormAsk> filters;

  /// What a link narrowed it to.
  final Map<String, String> start;

  /// The page itself is narrowed, by the filters over it.
  final bool isNarrowed;

  /// What it opens with where that leaves something out. Null for a list that opens whole.
  final Opening? opening;

  /// What stands over the rows and is about those that are here.
  final Widget Function(List<Json> rows, Map<String, String> filters)? head;

  /// Draws all that are here at once, as [PagedRows.together] does.
  final Widget? Function(List<Json> rows, Map<String, String> filters)? together;

  /// What has to be said under them, given the whole answer.
  final List<String> Function(Json answer)? notes;

  @override
  State<CenterList> createState() => _CenterListState();
}

class _CenterListState extends State<CenterList> {
  late Map<String, String> _filters = {
    for (final ask in widget.filters)
      // A link can name something that is no choice of this list.
      if (widget.start[ask.name] case final value? when _isChoice(ask, value)) ask.name: value,
    if (widget.search != null) 'q': ?wordsOfLink(widget.start),
  };

  static bool _isChoice(FormAsk ask, String value) => ask.isChoice
      ? ask.choices.any((one) => one.$1 == value)
      : RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(value);

  /// What one filter is set to, in words: one of its choices, or a day. A choice nobody has named is told
  /// as such and never by the key it travels under.
  String _said(FormAsk ask, String value) {
    final name = ask.isChoice
        ? ask.choices.where((one) => one.$1 == value).firstOrNull?.$2
        : formatsOf(context).date(value);

    return '${ask.label}: ${name ?? '…'}';
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<Json> _first() async {
    final answer = await widget.ask(_filters, 1);
    final opening = widget.opening;
    if (opening == null || !opening.stands(_filters)) return answer;

    return withWhatIsHidden(
      answer,
      () => opening.whole?.call(_filters) ?? widget.ask(opening.widened(_filters), 1),
    );
  }

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => widget.filters,
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 10,
    children: [
      if (widget.search case final label?)
        SearchField(
          label: label,
          hint: '',
          value: _filters['q'] ?? '',
          onChanged: (words) => _narrow({..._filters, 'q': words}),
        ),
      if (widget.filters.isNotEmpty)
        NarrowedBy(
          said: {
            for (final ask in widget.filters)
              if (_filters[ask.name] case final value?) ask.name: _said(ask, value),
          },
          onMore: _more,
          onDrop: (name) => _narrow({..._filters, name: ''}),
        ),
      FoundList(
        title: widget.title,
        all: Strings.of(context)('strategy.parts.chart.showAll'),
        onAll: _filters.isEmpty ? null : () => _narrow(const {}),
        // Named by what is asked for: an answer to another question is never drawn under this one.
        child: AsyncSection<Json>(
          key: ValueKey('$_filters'),
          load: _first,
          rows: 4,
          builder: (context, answer) => PagedRows(
            first: answer,
            page: (page) => widget.ask(_filters, page),
            row: widget.row,
            head: widget.head == null ? null : (rows) => widget.head!(rows, _filters),
            together: widget.together == null ? null : (rows) => widget.together!(rows, _filters),
            notes: widget.notes == null ? null : (_) => widget.notes!(answer),
            empty: switch (widget.opening) {
              final opening? when hiddenIn(answer) > 0 => HiddenByOpening(
                hiddenIn(answer),
                opensWith: opening.said,
                onAll: opening.lead ?? () => _narrow(opening.widened(_filters)),
              ),
              _ => ProseText(
                widget.none(_filters, isNarrowed: _filters.isNotEmpty || widget.isNarrowed),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            },
          ),
        ),
      ),
    ],
  );
}

/// The parts of a page that has more than one, the one in view marked.
class CenterTabs extends StatelessWidget {
  const CenterTabs({super.key, required this.tabs, required this.value, required this.onChanged});

  /// What each is known by and what it is called.
  final List<(String, String)> tabs;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 8,
    runSpacing: 4,
    children: [
      for (final (key, name) in tabs)
        ChoiceChip(
          label: _TabName(name),
          padding: EdgeInsets.zero,
          labelPadding: EdgeInsets.zero,
          selected: key == value,
          showCheckmark: false,
          onSelected: (_) => onChanged(key),
        ),
    ],
  );
}

/// A chip gives its words one line and lets the rest fade away. The name of a part goes on in the next
/// line instead. The room around it is its own, for a chip measures the lines before it takes that room away.
class _TabName extends StatelessWidget {
  const _TabName(this.name);

  final String name;

  @override
  Widget build(BuildContext context) => DefaultTextStyle(
    style: DefaultTextStyle.of(context).style,
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: ProseText(name),
    ),
  );
}
