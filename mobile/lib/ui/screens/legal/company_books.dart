/// The books of a company that keeps them outside Odoo, brought in as files.
///
/// A file is read and shown first. It counts for nothing until somebody takes it in, and it is taken
/// in whole or not at all.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/file_source.dart';
import '../../../l10n/country_names.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'entity_file_pieces.dart' show FileRows, WrongLine;
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';

const _marks = <String, Mark>{'read': Mark.info, 'accepted': Mark.good};

Standing _standing(Strings strings, Json book) => (
  label: nameOf(strings, book['state_name']) ?? '${book['state']}',
  mark: _marks[book['state']] ?? Mark.none,
);

/// The days its entries run over, and the money they are in.
String _covers(BuildContext context, Json book) => together(Strings.of(context), [
  if (book['covers_from'] != null)
    formatsOf(context).range('${book['covers_from']}', '${book['covers_to']}'),
  book['currency'] as String?,
]);

/// Every file that was read for the company, and adding another.
class BooksPanel extends StatelessWidget {
  const BooksPanel(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;

  /// Asks the pages under a file again, once something was done with it.
  final Future<void> Function() onWritten;

  /// What stands in a company's books is for whoever may see its money.
  static bool isFor(AuthController auth) => auth.may('finance.view');

  Future<void> _open(BuildContext context, Json book) =>
      openPage<void>(context, BookScreen(desk: desk, id: idOf(book['id']), onWritten: onWritten));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return AsyncSection<Json>(
      load: desk.record.books,
      panel: true,
      builder: (context, read) {
        final (books, meta) = (rowsOf(read['data']), mapOf(read['meta']));
        final areSomewhere = meta['source'] != null;

        return Panel(
          title: strings('legal.books.title'),
          note: textIn(strings, meta['note']),
          rows: [
            if (!areSomewhere)
              SaidInstead(strings('legal.books.noSource'))
            else if (books.isEmpty)
              SaidInstead(strings('legal.books.none')),
            for (final book in books)
              PanelRow(
                onTap: () => _open(context, book),
                children: [
                  FigureRow(
                    start: Text(
                      isolated('${book['file_name']}'),
                      style: theme.textTheme.titleSmall,
                    ),
                    end: StandingChip(_standing(strings, book)),
                  ),
                  ProseText(_covers(context, book), style: theme.textTheme.bodySmall),
                ],
              ),
          ],
          foot: desk.mayWrite && areSomewhere && meta['why_no_entries'] == null
              ? ActRow(
                  [RecordAct.asking(strings('legal.books.add'), () => _adding(context, meta))],
                  // What was read is looked at next, and is not counted before it is taken in.
                  done: (book) async {
                    unawaited(onWritten());
                    await _open(context, book as Json);
                  },
                )
              : null,
        );
      },
    );
  }

  Widget _adding(BuildContext context, Json meta) {
    final strings = Strings.of(context);
    final asking = Asking(context, desk.auth);
    final own = desk.company['functional_currency'] as String?;
    Choice currency(String code) => (code, currencyIn(strings, code), null);
    String columns({required bool needed}) => formatsOf(context).list([
      for (final column in rowsOf(meta['columns']))
        if (column['needed'] == needed) named(nameOf(strings, column)),
    ]);
    final asks = [
      pickAsk(
        'currency',
        strings('legal.books.currency'),
        hint: strings('legal.books.currencyHint'),
        choices: [
          for (final code in {?own, ...currencyNames.keys}) currency(code),
        ],
      ),
      FormAsk.words('source_note', strings('legal.record.source')),
      asking.paper(desk.id, name: 'evidence_document_id', label: strings('legal.record.paper')),
    ];

    return FormSheet(
      title: strings('legal.books.add'),
      body: strings('legal.books.addBody', {
        'needed': columns(needed: true),
        'more': columns(needed: false),
      }),
      action: strings('legal.books.readFile'),
      doing: strings('legal.document.upload.saving'),
      held: {if (own != null) 'currency': currency(own)},
      asks: (_) => [
        FormAsk.file(
          'file',
          strings('legal.books.file'),
          const ['csv', 'xlsx'],
          hint: strings('legal.books.fileHint'),
          required: true,
        ),
        ...asks,
      ],
      send: (said) => desk.record.readBooks(said['file'] as ChosenFile, sendable(asks, said)),
    );
  }
}

/// One file of books: what was read in it, whether it can be taken in, and doing so.
class BookScreen extends StatelessWidget {
  const BookScreen({super.key, required this.desk, required this.id, required this.onWritten});

  final CompanyDesk desk;
  final int id;
  final Future<void> Function() onWritten;

  Future<Json> _written(Future<Json> answer) async {
    final book = await answer;
    unawaited(onWritten());

    return book;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.books.title'),
      load: () => desk.record.book(id),
      words: () async => const {},
      notFound: (title: strings('legal.books.notHere'), body: strings('legal.books.notHereBody')),
      open: (id) => BookScreen(desk: desk, id: id, onWritten: onWritten),
      next: (context, book, _) =>
          desk.mayWrite && book['why_not'] == null && book['may_be_accepted'] == true
          ? RecordAct.asking(
              strings('legal.books.accept'),
              () => FormSheet(
                title: strings('legal.books.accept'),
                body: strings.plural('legal.books.acceptBody', countOf(mapOf(book['rows'])['new'])),
                action: strings('legal.books.accept'),
                send: (_) => _written(desk.record.acceptBooks(id)),
              ),
              primary: true,
            )
          : null,
      regions: (context, book, _) => [
        RecordHead(
          title: '${book['file_name']}',
          lines: [isolated(desk.name(strings)), _covers(context, book)],
        ),
        _Stands(book),
        if (WrongLine.byLine(rowsOf(book['problems'])) case final wrong when wrong.isNotEmpty)
          FileRows(
            title: strings('legal.fromFile.wrong'),
            rows: wrong,
            row: (row) => WrongLine(row, called: strings('legal.books.line')),
          ),
        if (rowsOf(book['lines']).isNotEmpty || rowsOf(book['totals']).isNotEmpty) _Entries(book),
        if (mapOrNull(book['why_not']) case final why?)
          NoteBox(
            tone: Urgency.info,
            lines: [
              Metric.from(why)
                      .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                  strings('metric.unavailable'),
            ],
          ),
        if (desk.mayWrite && book['why_not'] == null && _marks.containsKey(book['state']))
          ActRow([_close(strings, '${book['state']}')]),
      ],
    );
  }

  /// Puts away one that was only read, or takes back one that counts, which has to be explained.
  RecordAct _close(Strings strings, String state) {
    final isIn = state == 'accepted';
    final words = strings('legal.books.close.$state');

    return RecordAct.asking(
      words,
      () => FormSheet(
        title: words,
        body: strings('legal.books.closeBody.$state'),
        action: words,
        danger: isIn,
        asks: (_) => [FormAsk.words('reason', strings('legal.shared.why'), required: isIn)],
        send: (said) => _written(desk.record.closeBooks(id, reason: said['reason'] as String?)),
      ),
      quiet: true,
    );
  }
}

/// How far a file got, how many entries it brings, and who answered for it.
class _Stands extends StatelessWidget {
  const _Stands(this.book);

  final Json book;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = mapOf(book['rows']);
    final standing = _standing(strings, book);
    String? entries(String kind) => switch (countOf(rows[kind])) {
      0 when kind != 'new' => null,
      final n => strings.plural('legal.books.lines', n),
    };
    String? by(String did) => switch ((book['${did}_by'], dayIn(strings, book['${did}_at']))) {
      // The account of whoever did it can be gone. The day stays.
      (null, final on) => on,
      (final who, final on) => strings('legal.record.byOn', {'who': named(who), 'on': on}),
    };

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Align(alignment: AlignmentDirectional.centerStart, child: StandingChip(standing)),
          const SizedBox(height: 6),
          for (final (label, value) in [
            (strings('legal.books.new'), entries('new')),
            (strings('legal.books.repeated'), entries('repeated')),
            (strings('legal.books.refused'), entries('refused')),
            (strings('legal.books.read'), by('read')),
            (strings('legal.books.accepted'), by('accepted')),
            (standing.label, by('closed')),
            (strings('legal.shared.why'), book['closing_reason'] as String?),
            (strings('legal.record.source'), book['source_note'] as String?),
            (
              strings('legal.record.paper'),
              switch (mapOrNull(book['document'])) {
                null => null,
                {'title_masked': true} => strings('legal.record.paperWithheld'),
                final paper => inLanguage(strings, paper['title'], paper['title_ar']),
              },
            ),
          ])
            if (value != null && value.isNotEmpty) Fact(label, isolated(value)),
          if (countOf(book['typed_entries']) case final typed when typed > 0) ...[
            const SizedBox(height: 8),
            NoteBox(tone: Urgency.warning, lines: [strings.plural('legal.books.typedToo', typed)]),
          ],
          if (book['state'] == 'read' && book['may_be_accepted'] != true) ...[
            const SizedBox(height: 8),
            NoteBox(
              tone: Urgency.warning,
              lines: [
                strings(
                  countOf(rows['refused']) > 0 ? 'legal.books.notWhole' : 'legal.books.nothingNew',
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// What a file adds up to in each currency, and the first of its entries.
class _Entries extends StatelessWidget {
  const _Entries(this.book);

  final Json book;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (lines, all) = (rowsOf(book['lines']), countOf(mapOf(book['rows'])['new']));

    return Panel(
      title: strings.plural('legal.books.lines', all),
      note: all > lines.length
          ? strings('legal.books.firstLines', {'n': formatsOf(context).count(lines.length)})
          : null,
      rows: [
        for (final total in rowsOf(book['totals']))
          PanelRow(
            children: [
              Text(
                strings('legal.books.total', {'currency': named(total['currency'])}),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              ProseText(
                strings('legal.books.${total['balances'] == true ? 'balances' : 'unequal'}', {
                  'debit': amountText(total['debit'], total['currency']),
                  'credit': amountText(total['credit'], total['currency']),
                }),
              ),
            ],
          ),
        for (final line in lines) BookedLine(line),
      ],
    );
  }
}

/// One line of the books: the account and what was put to it, over the day and the side.
class BookedLine extends StatelessWidget {
  const BookedLine(this.line, {super.key});

  final Json line;

  static bool _isNought(Object? value) => Decimal.tryParse('${value ?? 0}')?.isZero ?? false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        for (final side in const ['debit', 'credit'])
          if (!_isNought(line[side])) ...[
            FigureRow(
              start: Text(
                isolated(
                  [
                    line['account_code'],
                    line['account_name'] ?? line['description'],
                  ].nonNulls.join(' '),
                ),
                style: theme.textTheme.bodyLarge,
              ),
              end: Text(
                amountText(line[side], line['currency'])!,
                style: theme.textTheme.bodyLarge,
              ),
            ),
            FigureRow(
              start: Text(
                formatsOf(context).date('${line['date']}'),
                style: theme.textTheme.bodySmall,
              ),
              end: Text(strings('legal.books.$side'), style: theme.textTheme.bodySmall),
            ),
          ],
      ],
    );
  }
}
