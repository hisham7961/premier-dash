/// The reports that are read as one piece of paper on a handset: a statement line by line, and a
/// ledger account by account.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show Json;
import '../../models/reports.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';
import 'figure_text.dart';
import 'primitives.dart';

/// A financial statement, a tax worked out line by line, or what was done with one party after
/// another: the lines in their order under their headings, a total under what it adds up, and one
/// figure beside each name.
///
/// Whose it is and the money it is in stand once, over the figures. A heading has no figure, so it
/// shows none, and a line that should have one and does not says why beneath its name. What somebody
/// argued about the lines under a heading stands once, between the two.
class StatementView extends StatelessWidget {
  const StatementView({super.key, required this.columns, required this.rows, required this.opens});

  final List<ReportColumn> columns;
  final List<Json> rows;

  /// Opens what a line came from. Null where there is nothing this reader can open.
  final VoidCallback? Function(Json line) opens;

  /// What a line is and whose. Any other column of words is something somebody said about it.
  static const _named = {
    'company',
    'account',
    'line',
    'place',
    'kind',
    'currency',
    'rule',
    'rule_version',
    'note',
  };

  @override
  Widget build(BuildContext context) {
    final arabic = Strings.of(context).isArabic;
    final (:columns, :rows) = linesOf(this.columns, this.rows);
    final figures = columns.where((column) => column.type != 'text').toList();
    final leading =
        figures.where((column) => column.id == 'amount').firstOrNull ?? figures.lastOrNull;

    return _Books(
      rows: rows,
      over: leading?.name(arabic),
      children: (book) => [
        for (final line in book.rows)
          _Line(
            line,
            leading: leading,
            others: figures.where((column) => column != leading).toList(),
            argued: columns
                .where((column) => column.type == 'text' && !_named.contains(column.id))
                .toList(),
            sharesCurrency: book.currency != null,
            onTap: opens(line),
          ),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(
    this.line, {
    required this.leading,
    required this.others,
    required this.argued,
    required this.sharesCurrency,
    required this.onTap,
  });

  final Json line;
  final ReportColumn? leading;
  final List<ReportColumn> others;
  final List<ReportColumn> argued;
  final bool sharesCurrency;
  final VoidCallback? onTap;

  /// What not every line has: the day it was dated, and what its amount was worked out from.
  static const _notAlways = {'date', 'base', 'rate'};

  bool _has(ReportColumn column) => line[column.id] != null;

  /// Under the line's name: whose charge it is, which rule made it, and how or why not.
  List<String> _beneath(Strings strings) {
    String? said(String column) => cellOf(line, column, strings.isArabic) as String?;

    return [
      if (said('place') case final place?) isolated(place),
      if (said('rule') case final rule?)
        strings('reports.byRule', {'rule': isolated(rule), 'version': '${line['rule_version']}'}),
      if (said('note') case final note?) written(note),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final muted = PremierColors.of(context).muted;

    final level = line['level'];
    final total = level == 'total';
    final heading = level == 'heading';
    // A heading, or a remark about the whole: it runs the width of the page.
    final alone = !total && !(leading != null && _has(leading!)) && !others.any(_has);

    final style = (heading ? theme.labelLarge : theme.bodyLarge)?.copyWith(
      color: heading || level == 'memo' ? muted : null,
      fontWeight: heading || total ? FontWeight.w500 : FontWeight.w400,
    );
    final small = theme.bodySmall?.copyWith(color: muted);

    // The name says that it opens something, and the figures stay in line with those that do not.
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (total) const Divider(),
        Padding(
          padding: EdgeInsets.fromLTRB(16, heading ? 16 : 8, 16, heading ? 4 : 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.baseline,
                textBaseline: TextBaseline.alphabetic,
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Text.rich(
                      TextSpan(
                        children: [
                          if (line['account'] case final code?)
                            TextSpan(text: '${isolated('$code')}  ', style: small),
                          TextSpan(text: written('${cellOf(line, 'line', strings.isArabic)}')),
                        ],
                      ),
                      style: onTap == null
                          ? style
                          : style?.copyWith(color: Theme.of(context).colorScheme.primary),
                    ),
                  ),
                  if (!alone && leading != null) _figure(leading!, style),
                ],
              ),
              if (!alone)
                for (final column in others)
                  if (_has(column) || !_notAlways.contains(column.id))
                    _Pair(column.name(strings.isArabic), _figure(column, small), style: small),
              for (final words in _beneath(strings)) Text(words, style: small),
              for (final column in argued)
                if (cellOf(line, column.id, strings.isArabic) case final String words) ...[
                  const SizedBox(height: 6),
                  Text(column.name(strings.isArabic), style: small),
                  // Several sentences, each fenced where it was written, in the page's own order.
                  Text(isolateFiguresInProse(words), style: theme.bodyMedium),
                ],
            ],
          ),
        ),
      ],
    );

    // Merged from the outside, so that what is pressed is called by the words in it.
    return MergeSemantics(
      child: onTap == null
          ? body
          : Semantics(
              button: true,
              child: InkWell(onTap: onTap, child: body),
            ),
    );
  }

  Widget _figure(ReportColumn column, TextStyle? style) => switch (column.type) {
    'money' => _Amount(line, column.id, style, sharesCurrency: sharesCurrency),
    'date' => Builder(
      builder: (context) => Text(
        Formats(Strings.of(context).locale.languageCode).date('${line[column.id]}'),
        style: style,
      ),
    ),
    _ => Text(
      isolated('${line[column.id] ?? '—'}'),
      style: style?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
    ),
  };
}

/// A general ledger as one is kept: each account with its entries under it in date order, what each
/// was for, and what the account stood at afterwards.
///
/// An entry stands on one side. The other is left out, as a ledger leaves it blank.
class LedgerView extends StatelessWidget {
  const LedgerView({super.key, required this.columns, required this.rows, required this.opens});

  final List<ReportColumn> columns;
  final List<Json> rows;

  /// Opens what an entry came from. Null where the reader cannot.
  final VoidCallback? Function(Json entry) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final muted = PremierColors.of(context).muted;
    final names = {for (final column in columns) column.id: column.name(strings.isArabic)};

    // Books that were not read back to their beginning have no balance on any entry.
    bool balanced(CompanyRows book) => book.rows.any((entry) => entry['balance'] != null);

    return _Books(
      rows: rows,
      note: (book) => balanced(book) ? null : strings('reports.noBalance'),
      children: (book) => [
        for (final account in accountsOf(book.rows)) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 18, 16, 8),
            child: Semantics(
              header: true,
              child: Text.rich(
                TextSpan(
                  children: [
                    TextSpan(
                      text: '${isolated(account.code ?? '')}  ',
                      style: TextStyle(color: muted),
                    ),
                    TextSpan(text: isolated(account.name ?? '')),
                  ],
                ),
                style: theme.titleSmall,
              ),
            ),
          ),
          for (final entry in account.entries) ...[
            const Divider(),
            _Entry(
              entry,
              names: names,
              balanced: balanced(book),
              sharesCurrency: book.currency != null,
              onTap: opens(entry),
            ),
          ],
        ],
      ],
    );
  }
}

class _Entry extends StatelessWidget {
  const _Entry(
    this.entry, {
    required this.names,
    required this.balanced,
    required this.sharesCurrency,
    required this.onTap,
  });

  final Json entry;
  final Map<String, String> names;
  final bool balanced;
  final bool sharesCurrency;
  final VoidCallback? onTap;

  bool _isNought(String side) => Decimal.tryParse(entry[side])?.isZero ?? true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final small = theme.bodySmall?.copyWith(color: PremierColors.of(context).muted);
    final onNeither = _isNought('debit') && _isNought('credit');

    final body = Padding(
      padding: EdgeInsetsDirectional.fromSTEB(16, 10, onTap == null ? 16 : 8, 10),
      child: Row(
        spacing: 6,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Text(Formats(strings.locale.languageCode).date('${entry['date']}'), style: small),
                Text(isolated('${entry['description'] ?? entry['entry']}'), style: theme.bodyLarge),
                Wrap(
                  spacing: Space.two,
                  children: [
                    for (final fact in [
                      if (entry['description'] != null) entry['entry'],
                      entry['counterparty'],
                      cellOf(entry, 'journal', strings.isArabic),
                    ])
                      if (fact != null) Text(isolated('$fact'), style: small),
                  ],
                ),
                for (final side in const ['debit', 'credit'])
                  if (onNeither || !_isNought(side)) _pair(side, theme.bodyMedium),
                if (balanced) _pair('balance', theme.bodyMedium),
              ],
            ),
          ),
          if (onTap != null) Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
        ],
      ),
    );

    return onTap == null
        ? MergeSemantics(child: body)
        : Semantics(
            button: true,
            child: InkWell(onTap: onTap, child: body),
          );
  }

  Widget _pair(String column, TextStyle? style) => _Pair(
    names[column] ?? '',
    _Amount(entry, column, style, sharesCurrency: sharesCurrency),
    style: style,
  );
}

/// Each company's rows on a sheet of their own, headed by whose they are.
class _Books extends StatelessWidget {
  const _Books({required this.rows, required this.children, this.over, this.note});

  final List<Json> rows;
  final List<Widget> Function(CompanyRows book) children;

  /// What the figures down the side are.
  final String? over;
  final String? Function(CompanyRows book)? note;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final small = theme.bodySmall?.copyWith(color: PremierColors.of(context).muted);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        for (final book in booksOf(rows))
          Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 16, 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 2,
                    children: [
                      Semantics(
                        header: true,
                        child: Text(isolated(book.company ?? ''), style: theme.titleMedium),
                      ),
                      if (book.currency != null || over != null)
                        FigureRow(
                          start: Text(book.currency ?? '', style: small),
                          end: Text(over ?? '', style: small),
                        ),
                      if (note?.call(book) case final words?) Text(words, style: small),
                    ],
                  ),
                ),
                const Divider(),
                ...children(book),
                const SizedBox(height: 8),
              ],
            ),
          ),
      ],
    );
  }
}

/// A figure at the end of its line, with its name at the start.
class _Pair extends StatelessWidget {
  const _Pair(this.name, this.figure, {this.style});

  final String name;
  final Widget figure;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.baseline,
    textBaseline: TextBaseline.alphabetic,
    spacing: Space.two,
    children: [
      Expanded(child: Text(name, style: style)),
      figure,
    ],
  );
}

/// An amount with the decimals the server sent it with, which are its own currency's.
class _Amount extends StatelessWidget {
  const _Amount(this.row, this.column, this.style, {required this.sharesCurrency});

  final Json row;
  final String column;
  final TextStyle? style;

  /// Its currency stands over all of them.
  final bool sharesCurrency;

  @override
  Widget build(BuildContext context) => row[column] == null
      ? Text(
          Strings.of(context)('metric.unavailable'),
          style: style?.copyWith(color: PremierColors.of(context).muted),
        )
      : MoneyText(
          row[column],
          currency: sharesCurrency ? null : row['currency'] as String?,
          decimals: decimalsOf([row[column]], fallback: 0),
          style: style,
        );
}
