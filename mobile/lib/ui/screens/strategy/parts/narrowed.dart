/// One answer that is narrowed, and is no list read by page: a comparison, a board. The filters stand over
/// it, and an answer to another question is never drawn under the present ones.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/searched_list.dart';
import 'narrowing.dart';

typedef Narrowing = Map<String, String>;

class NarrowedAnswer extends StatefulWidget {
  const NarrowedAnswer({
    super.key,
    required this.ask,
    required this.builder,
    this.search,
    this.filters = const [],
    this.start = const {},
    this.holdsNothing,
  });

  final Future<Json> Function(Narrowing filters) ask;

  /// [narrow] sets one of them by name, or takes it out with null.
  final Widget Function(
    BuildContext context,
    Json answer,
    Narrowing filters,
    void Function(String name, String? value) narrow,
  )
  builder;

  /// What the box for words is called. Null where it cannot be searched.
  final String? search;
  final List<FormAsk> filters;

  /// What a link narrowed it to. What is no filter of the list above is kept as it is.
  final Narrowing start;

  /// Whether an answer holds nothing at all. Where it does and nobody narrowed it there is nothing to narrow, and the filters
  /// are not there.
  final bool Function(Json answer)? holdsNothing;

  @override
  State<NarrowedAnswer> createState() => _NarrowedAnswerState();
}

class _NarrowedAnswerState extends State<NarrowedAnswer> {
  late Narrowing _filters = {
    for (final MapEntry(key: name, :value) in widget.start.entries)
      if (value.isNotEmpty &&
          !widget.filters.any(
            (ask) => ask.name == name && !ask.choices.any((one) => one.$1 == value),
          ))
        name: value,
  };

  bool _isNothing = false;

  Future<Json> _load() async {
    final answer = await widget.ask(_filters);
    final isNothing = _filters.isEmpty && (widget.holdsNothing?.call(answer) ?? false);
    if (mounted && isNothing != _isNothing) setState(() => _isNothing = isNothing);

    return answer;
  }

  void _set(Narrowing filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => askedInSight(strings, widget.filters),
      ),
    );
    if (answers != null && mounted) {
      _set({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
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
          onChanged: (words) => _set({..._filters, 'q': words}),
        ),
      if (widget.filters.isNotEmpty && !_isNothing)
        NarrowedBy(
          said: {
            for (final ask in widget.filters)
              if (_filters[ask.name] case final value?)
                for (final (key, name, _) in ask.choices)
                  if (key == value) ask.name: '${ask.label}: $name',
          },
          onMore: _more,
          onDrop: (name) => _set({..._filters, name: ''}),
        ),
      AsyncSection<Json>(
        key: ValueKey('$_filters'),
        load: _load,
        rows: 5,
        panel: true,
        builder: (context, answer) => widget.builder(
          context,
          answer,
          _filters,
          (name, value) => _set({..._filters, name: value ?? ''}),
        ),
      ),
    ],
  );
}
