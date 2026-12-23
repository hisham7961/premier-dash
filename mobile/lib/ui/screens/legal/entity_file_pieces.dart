/// What the page of a company's file is made of: what such a file has to say, what a column of it
/// holds where its heading does not tell, and rows drawn a page at a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice, chooseOne;
import 'company_words.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows;

/// What a file of one kind has to say, folded: its columns, and what may stand in them.
class FileNeeds extends StatelessWidget {
  const FileNeeds({super.key, required this.holds, required this.needs});

  /// `facts`, `evidence` or `duties`.
  final String holds;

  /// As the server says it before a file is chosen.
  final Json needs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, String> put = const {}]) =>
        strings('legal.fromFile.$key', put);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String names(Object? rows) =>
        formats.list([for (final row in rowsOf(rows)) isolated(nameOf(strings, row) ?? '')]);
    Widget quiet(String words) => ProseText(words, style: theme.textTheme.bodyMedium);

    return FoldedParts([
      (
        title: t('needs'),
        said: t('needsBody'),
        children: [
          for (final column in rowsOf(needs['columns']))
            Fact(
              nameOf(strings, column) ?? '',
              t(column['needed'] == true ? 'everyRow' : 'whereItApplies'),
              quiet: column['needed'] != true,
            ),
        ],
      ),
      ...switch (holds) {
        'facts' => [
          (
            title: t('kinds'),
            said: t('kindsBody'),
            children: [
              for (final kind in rowsOf(needs['kinds']))
                FoldedPart(
                  title: nameOf(strings, kind) ?? '',
                  said: names(kind['needs']),
                  inset: 0,
                  children: [
                    Fact(t('needsThese'), names(kind['needs'])),
                    if (rowsOf(kind['may_have']).isNotEmpty)
                      Fact(t('mayHave'), names(kind['may_have'])),
                    for (final field in [...rowsOf(kind['needs']), ...rowsOf(kind['may_have'])])
                      if (rowsOf(field['choices']).isNotEmpty)
                        Fact(
                          t('oneOf', {'field': nameOf(strings, field) ?? ''}),
                          names(field['choices']),
                        ),
                  ],
                ),
            ],
          ),
        ],
        'evidence' => [
          (
            title: t('proofs'),
            said: null,
            children: [
              Fact(
                t('oneOf', {'field': strings('legal.duty.evidence.kind')}),
                names(needs['proofs']),
              ),
              Fact(
                t('oneOf', {'field': strings('legal.duty.evidence.shows')}),
                names(needs['shows']),
              ),
            ],
          ),
          (
            title: t('duties'),
            said: t('dutiesBody'),
            children: [
              if (rowsOf(needs['duties']) case final duties when duties.isNotEmpty) ...[
                Fact(t('duty'), t('number'), quiet: true),
                for (final duty in duties)
                  Fact(
                    isolated(nameOf(strings, duty) ?? ''),
                    // As it is typed into the file, so with no marks between its digits.
                    isolated('${duty['number']}'),
                    note: switch (dayIn(strings, duty['due_on'])) {
                      null => null,
                      final on => t('dueOn', {'on': on}),
                    },
                  ),
                if (countOf(needs['duties_in_all']) > duties.length)
                  quiet(
                    t('first', {
                      'n': formats.count(duties.length),
                      'all': formats.count(countOf(needs['duties_in_all'])),
                    }),
                  ),
              ] else
                quiet(t('noDuties')),
            ],
          ),
        ],
        _ => [
          (title: t('subjects'), said: null, children: [quiet(names(needs['subjects']))]),
          (
            title: t('ruled'),
            said: t('ruledBody'),
            children: [
              if (rowsOf(needs['places']).every((place) => rowsOf(place['duties']).isEmpty))
                quiet(t('noneRuled'))
              else
                Fact(t('duty'), t('asWritten'), quiet: true),
              for (final place in rowsOf(needs['places']))
                for (final duty in rowsOf(place['duties']))
                  Fact(
                    isolated(nameOf(strings, duty) ?? ''),
                    duty['period_key'] == null ? '' : isolated('${duty['period_key']}'),
                    note: nameOf(strings, place),
                  ),
            ],
          ),
        ],
      },
    ]);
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
  });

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

    return SectionCard(
      title: strings('legal.fromFile.columns.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 16,
        children: [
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
