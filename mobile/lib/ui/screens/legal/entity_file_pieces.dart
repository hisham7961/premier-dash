/// What the page of a company's file is made of: what such a file has to say, what a column of it
/// holds where its heading does not tell, and rows drawn a page at a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice, chooseOne;
import 'company_words.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows;

/// What a file of one kind has to say: the columns every row fills and those that hold only where they apply, each as one
/// line, and under a press what may stand in them.
class FileNeeds extends StatelessWidget {
  const FileNeeds({super.key, required this.holds, required this.needs, this.isOpen = true});

  /// `facts`, `evidence` or `duties`.
  final String holds;

  /// As the server says it before a file is chosen.
  final Json needs;

  /// While a file is still looked for. Afterwards all of it is one line that opens.
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, String> put = const {}]) =>
        strings('legal.fromFile.$key', put);

    return isOpen
        ? RowPanel(title: t('needs'), about: t('needsBody'), children: _all(context, t))
        : RowPanel(
            children: [
              FoldRow(
                name: t('needs'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ProseText(t('needsBody'), style: context.type.bodySmall),
                    ..._all(context, t),
                  ],
                ),
              ),
            ],
          );
  }

  List<Widget> _all(BuildContext context, String Function(String, [Map<String, String>]) t) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String names(Iterable<Json> rows) =>
        formats.list([for (final row in rows) isolated(nameOf(strings, row) ?? '')]);
    Widget quiet(BuildContext context, String words) =>
        ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2));
    FoldRow fold(String title, String? said, List<Widget> Function(BuildContext) children) =>
        FoldRow(
          name: title,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [if (said != null) quiet(context, said), ...children(context)],
          ),
        );
    final columns = rowsOf(needs['columns']);

    return [
      for (final (words, isNeeded) in [('everyRow', true), ('whereItApplies', false)])
        if (columns.where((one) => (one['needed'] == true) == isNeeded) case final some
            when some.isNotEmpty)
          EntryRow(name: t(words), about: names(some)),
      ...switch (holds) {
        'facts' => [
          fold(
            t('kinds'),
            t('kindsBody'),
            (context) => [
              for (final kind in rowsOf(needs['kinds']))
                FoldRow(
                  name: nameOf(strings, kind) ?? '',
                  about: '${t('needsThese')}: ${names(rowsOf(kind['needs']))}',
                  within: (context) => Pairs([
                    if (rowsOf(kind['may_have']).isNotEmpty)
                      (t('mayHave'), names(rowsOf(kind['may_have']))),
                    for (final field in [...rowsOf(kind['needs']), ...rowsOf(kind['may_have'])])
                      if (rowsOf(field['choices']).isNotEmpty)
                        (
                          t('oneOf', {'field': nameOf(strings, field) ?? ''}),
                          names(rowsOf(field['choices'])),
                        ),
                  ]),
                ),
            ],
          ),
        ],
        'evidence' => [
          fold(
            t('proofs'),
            null,
            (context) => [
              for (final (field, key) in [('kind', 'proofs'), ('shows', 'shows')])
                EntryRow(
                  name: t('oneOf', {'field': strings('legal.duty.evidence.$field')}),
                  about: names(rowsOf(needs[key])),
                ),
            ],
          ),
          fold(t('duties'), t('dutiesBody'), (context) {
            final duties = rowsOf(needs['duties']);
            if (duties.isEmpty) return [quiet(context, t('noDuties'))];

            return [
              for (final duty in duties)
                EntryRow(
                  name: isolated(nameOf(strings, duty) ?? ''),
                  // As it is typed into the file, so with no marks between its digits.
                  figureText: isolated('${duty['number']}'),
                  under: t('number'),
                  about: switch (dayIn(strings, duty['due_on'])) {
                    null => null,
                    final on => t('dueOn', {'on': on}),
                  },
                ),
              if (countOf(needs['duties_in_all']) > duties.length)
                quiet(
                  context,
                  t('first', {
                    'n': formats.count(duties.length),
                    'all': formats.count(countOf(needs['duties_in_all'])),
                  }),
                ),
            ];
          }),
        ],
        _ => [
          fold(
            t('subjects'),
            null,
            (context) => [quiet(context, names(rowsOf(needs['subjects'])))],
          ),
          fold(t('ruled'), t('ruledBody'), (context) {
            final places = rowsOf(needs['places']);
            if (places.every((place) => rowsOf(place['duties']).isEmpty)) {
              return [quiet(context, t('noneRuled'))];
            }

            return [
              if (places.any(
                (place) => rowsOf(place['duties']).any((duty) => duty['period_key'] != null),
              ))
                quiet(context, t('asWritten')),
              for (final place in places)
                for (final duty in rowsOf(place['duties']))
                  EntryRow(
                    name: isolated(nameOf(strings, duty) ?? ''),
                    figureText: duty['period_key'] == null
                        ? null
                        : isolated('${duty['period_key']}'),
                    about: nameOf(strings, place),
                  ),
            ];
          }),
        ],
      },
    ];
  }
}

/// What each column holds that its heading does not tell: one nobody here knows, one that stands
/// there twice, one without a name. Only whoever has the file knows.
class FileColumns extends StatelessWidget {
  const FileColumns({
    super.key,
    required this.columns,
    required this.needs,
    required this.told,
    required this.onTold,
    this.grip,
  });

  final Cuts? grip;

  /// Those that are asked about, in the order they stand: `{letter, heading}`.
  final List<Json> columns;

  /// What such a file can have, as the server says it: `{columns, kinds}`.
  final Json needs;

  /// What was said of them, by the letter above each.
  final Map<String, String> told;

  /// Null while the file is read.
  final void Function(String letter, String holds)? onTold;

  /// What is said of a column that has nothing to do with the records.
  static const _leftOut = 'left_out';

  /// Whether this problem is put right by saying what a column holds.
  static bool settles(Json problem) =>
      const {'no_such_heading', 'no_heading', 'twice'}.contains(problem['code']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // What every file can have, and what its kinds of record say. Two of those can share a name.
    final names = {
      for (final one in [
        ...rowsOf(needs['columns']),
        for (final kind in rowsOf(needs['kinds'])) ...[
          ...rowsOf(kind['needs']),
          ...rowsOf(kind['may_have']),
        ],
      ])
        ?nameOf(strings, one),
    };
    final choices = <Choice>[
      (_leftOut, strings('legal.fromFile.columns.leaveOut'), null),
      for (final name in names) (name, name, null),
    ];

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.fromFile.columns.title'))),
            for (final {'letter': String letter, 'heading': String heading} in columns)
              _column(
                context,
                letter,
                strings(
                  heading.isEmpty ? 'legal.fromFile.columns.unnamed' : 'legal.fromFile.columns.one',
                  {'letter': letter, 'heading': named(heading)},
                ),
                choices,
              ),
          ],
        ),
      ),
    );
  }

  Widget _column(BuildContext context, String letter, String called, List<Choice> choices) {
    final holds = told[letter];

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          // A heading can be as long as somebody made it, so it is no label of the field.
          ProseText(called, style: Theme.of(context).textTheme.titleSmall),
          PressField(
            label: Strings.of(context)('legal.fromFile.columns.holds'),
            value: choices.where((one) => one.$1 == holds).firstOrNull?.$2,
            onTap: switch (onTold) {
              null => null,
              final tell => () async {
                final chosen = await chooseOne(
                  context,
                  title: called,
                  choices: choices,
                  chosen: holds,
                );
                if (chosen != null && context.mounted) tell(letter, chosen.$1);
              },
            },
          ),
        ],
      ),
    );
  }
}

/// Rows that came in one answer, drawn a page at a time: a file can hold hundreds.
class FileRows extends StatefulWidget {
  const FileRows({super.key, required this.title, required this.rows, required this.row});

  final String title;
  final List<Json> rows;
  final Widget Function(Json row) row;

  @override
  State<FileRows> createState() => _FileRowsState();
}

class _FileRowsState extends State<FileRows> {
  static const _atOnce = 25;

  late final Json _first = _page(1);

  Json _page(int page) => {
    'data': widget.rows.skip((page - 1) * _atOnce).take(_atOnce).toList(),
    'meta': {'current_page': page, 'last_page': (widget.rows.length / _atOnce).ceil()},
  };

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
          child: Semantics(
            header: true,
            child: Text(widget.title, style: Theme.of(context).textTheme.titleMedium),
          ),
        ),
        PagedRows(first: _first, page: (page) async => _page(page), row: widget.row),
      ],
    ),
  );
}

/// A line of a file and everything that is wrong with it.
class WrongLine extends StatelessWidget {
  const WrongLine(this.row, {super.key, required this.called});

  /// `{line, problems}`. The line is null for what is wrong with the whole file.
  final Json row;

  /// What the page calls a line.
  final String called;

  /// Problems that each name their line, as one row for every line.
  static List<Json> byLine(List<Json> problems) => [
    for (final line in {for (final problem in problems) problem['line']})
      {
        'line': line,
        'problems': [
          for (final problem in problems)
            if (problem['line'] == line) problem,
        ],
      },
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        // As a spreadsheet numbers it, so with no marks between its digits.
        if (row['line'] case final line?)
          Text('$called ${isolated('$line')}', style: theme.textTheme.titleSmall),
        for (final problem in rowsOf(row['problems']))
          ProseText(
            [
              if (nameOf(strings, problem['column']) case final column?) named(column),
              textIn(strings, problem),
            ].join(': '),
            style: theme.textTheme.bodyMedium,
          ),
      ],
    );
  }
}
