/// The books of a company that keeps them outside Odoo, brought in as files.
///
/// A file is read and shown first. It is handed in whole or not at all, and counts once somebody else
/// reviewed it and a third person approved it.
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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_in_hand.dart' show bookStanding, wayOf;
import 'choosing.dart';
import 'common_asks.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'entity_file_pieces.dart' show WrongLine;
import 'paper_pieces.dart';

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

  Future<void> _open(BuildContext context, Json book) =>
      openPage<void>(context, BookScreen(desk: desk, id: idOf(book['id']), onWritten: onWritten));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      called: strings('legal.books.title'),
      load: desk.record.books,
      panel: true,
      builder: (context, read) {
        final (books, meta) = (rowsOf(read['data']), mapOf(read['meta']));
        final areSomewhere = meta['source'] != null;
        final days = [
          for (final book in books)
            if ((
                  DateTime.tryParse('${book['covers_from']}'),
                  DateTime.tryParse('${book['covers_to']}'),
                )
                case (final from?, final to?))
              (from, to),
        ];
        // One lane for all the files: what one of them leaves open beside the others is seen in it.
        final (first, last) = days.length < 2
            ? (null, null)
            : (
                days.map((one) => one.$1).reduce((one, other) => one.isBefore(other) ? one : other),
                days.map((one) => one.$2).reduce((one, other) => one.isAfter(other) ? one : other),
              );

        return RowPanel(
          title: strings('legal.books.title'),
          about: textIn(strings, meta['note']),
          foot: mapOf(meta['rights'])['prepare'] == true && areSomewhere
              ? ActRow(
                  [RecordAct.asking(strings('legal.books.add'), () => _adding(context, meta))],
                  // What was read is looked at next, and is not counted before it is approved.
                  done: (book) async {
                    unawaited(onWritten());
                    await _open(context, book as Json);
                  },
                )
              : null,
          children: [
            if (!areSomewhere)
              SaidInstead(strings('legal.books.noSource'))
            else if (books.isEmpty)
              SaidInstead(strings('legal.books.none')),
            for (final book in books)
              EntryRow(
                name: isolated('${book['file_name']}'),
                about: _covers(context, book),
                state: switch (bookStanding(strings, book)) {
                  // Which of them counts is what tells the files apart.
                  (:final label, mark: Mark.good) => NewsMark(label, news: News.good),
                  final standing => RecordFold.stateOf(standing),
                },
                beneath: first == null || last == null ? null : _Covered(book, first, last),
                goesOn: true,
                onTap: () => _open(context, book),
              ),
          ],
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

/// The days one file holds, on the days of all of them: whole where it counts, hatched until somebody
/// approved it.
class _Covered extends StatelessWidget {
  const _Covered(this.book, this.first, this.last);

  final Json book;
  final DateTime first;
  final DateTime last;

  @override
  Widget build(BuildContext context) {
    final (from, to) = (
      DateTime.tryParse('${book['covers_from']}'),
      DateTime.tryParse('${book['covers_to']}'),
    );
    if (from == null || to == null) return const SizedBox.shrink();
    final all = last.difference(first).inDays + 1;

    return ExcludeSemantics(
      child: HoldLane(
        from.difference(first).inDays / all,
        (to.difference(first).inDays + 1) / all,
        today: -1,
        how: const {'accepted', 'approved'}.contains(book['state'])
            ? Holding.stands
            : Holding.ahead,
        hue: (hues) => hues.azure,
        high: Space.two,
      ),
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
      next: (context, book, _) => mapOf(book['may'])['hand_in'] == true
          ? RecordAct.asking(
              strings('legal.books.hand.hand-in'),
              () => FormSheet(
                title: strings('legal.books.hand.hand-in'),
                body: strings.plural('legal.books.handInBody', countOf(mapOf(book['rows'])['new'])),
                action: strings('legal.books.hand.hand-in'),
                send: (_) => _written(desk.record.bookStep(id, 'hand-in')),
              ),
              primary: true,
            )
          : null,
      regions: (context, book, _) {
        final wrong = WrongLine.byLine(rowsOf(book['problems']));
        Widget lead(Cuts? grip) => _Brings(desk, book, grip: grip);
        Widget beside(Cuts? grip) =>
            wrong.isEmpty ? _AddsUp(book, grip: grip) : _Wrong(wrong, book, grip: grip);
        final hasTotals = rowsOf(book['totals']).isNotEmpty;
        final hasBeside = wrong.isNotEmpty || hasTotals;

        return [
          if (!hasBeside)
            lead(null)
          else if (Gripping.isFor(context))
            Gripping(above: lead, below: beside)
          else ...[
            lead(null),
            beside(null),
          ],
          if (_cautions(strings, book) case final known when known.isNotEmpty) StateLine(known),
          // What it comes to is said as well where the lines nobody could read stand beside the lead.
          if (wrong.isNotEmpty && hasTotals) _AddsUp(book),
          if (rowsOf(book['lines']).isNotEmpty) _Entries(book),
          _Hands(book),
          if (mapOf(book['may'])['put_away'] == true || mapOf(book['may'])['withdraw'] == true)
            ActRow([_close(strings, book)]),
        ];
      },
    );
  }

  /// What is to be known before the file is let in, or why its entries are not shown.
  static List<Caution> _cautions(Strings strings, Json book) {
    final rows = mapOf(book['rows']);

    return [
      if (countOf(book['typed_entries']) case final typed when typed > 0)
        Caution(title: strings.plural('legal.books.typedToo', typed), isGrave: true),
      if (book['state'] == 'read' && countOf(rows['refused']) > 0)
        Caution(title: strings('legal.books.notWhole'), isGrave: true)
      else if (book['state'] == 'read' && countOf(rows['new']) == 0)
        Caution(title: strings('legal.books.nothingNew'), isGrave: true),
      if (book['is_there_already'] == true)
        Caution(title: strings('legal.books.hand.thereAlready'), isGrave: true),
      if (mapOrNull(book['why_not']) case final why?)
        Caution(
          title:
              Metric.from(why)
                  .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
              strings('metric.unavailable'),
          news: News.calm,
          isGrave: true,
        ),
    ];
  }

  /// Puts away one that never counted, or takes back one that counts, which has to be explained.
  RecordAct _close(Strings strings, Json book) {
    final state = book['state'] == 'accepted' ? 'accepted' : 'read';
    final isIn = state == 'accepted';
    final words = strings('legal.books.close.$state');

    return RecordAct.asking(
      words,
      () => FormSheet(
        title: words,
        body: strings('legal.books.closeBody.$state'),
        action: words,
        danger: isIn,
        about: '${book['file_name']}',
        asks: (_) => [FormAsk.words('reason', strings('legal.shared.why'), required: isIn)],
        send: (said) => _written(
          isIn
              ? desk.record.withdrawBooks(id, said['reason'] as String?)
              : desk.record.closeBooks(id, reason: said['reason'] as String?),
        ),
      ),
      quiet: true,
    );
  }
}

/// How many entries a file brings, a dot for each of its lines, and how far it got.
class _Brings extends StatelessWidget {
  const _Brings(this.desk, this.book, {this.grip});

  final CompanyDesk desk;
  final Json book;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rows = mapOf(book['rows']);
    final kinds = <(String, int, HueStep Function(Spectrum))>[
      for (final (kind, hue) in <(String, HueStep Function(Spectrum))>[
        ('new', (hues) => hues.teal),
        ('repeated', (hues) => hues.mute),
        ('refused', (hues) => hues.coral),
      ])
        if (countOf(rows[kind]) case final n when n > 0) (strings('legal.books.$kind'), n, hue),
    ];
    final words = [for (final (name, n, _) in kinds) '$name ${formats.count(n)}'];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(
              isolated('${book['file_name']}'),
              about: together(strings, [isolated(desk.name(strings)), _covers(context, book)]),
              beside: RecordFold.stateOf(bookStanding(strings, book)),
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              spacing: Space.two,
              children: [
                Digits(
                  Decimal.tryParse('${countOf(rows['new'])}'),
                  style: FigureSize.lead.style(context),
                ),
                Flexible(
                  child: Text(
                    strings('legal.books.brings'),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                ),
              ],
            ),
            CountDots(kinds, says: words.join(strings.isArabic ? '، ' : ', ')),
            // One kind alone is told by the figure over it.
            if (kinds.length > 1)
              Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                children: [
                  for (final (at, (_, _, hue)) in kinds.indexed)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        HueMark(hue),
                        Flexible(child: Text(words[at], style: context.type.bodySmall)),
                      ],
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

/// An amount without the noughts its column pads it with.
Decimal? _plain(Object? amount) =>
    Decimal.tryParse('$amount'.replaceFirst(RegExp(r'\.0+$|(?<=\.\d*[1-9])0+$'), ''));

/// What a file comes to in each currency, and whether its two sides are alike.
class _AddsUp extends StatelessWidget {
  const _AddsUp(this.book, {this.grip});

  final Json book;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final totals = rowsOf(book['totals']);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final (at, total) in totals.indexed) ...[
            BesideGrip(
              at == 0 ? grip : null,
              child: Headline(
                strings('legal.books.total', {'currency': named(total['currency'])}),
                beside: total['balances'] == true
                    ? null
                    : NewsMark(strings('legal.books.apart'), news: News.critical),
              ),
            ),
            if (total['balances'] == true)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Digits(
                  _plain(total['debit']),
                  currency: '${total['currency']}',
                  style: FigureSize.high.style(context),
                ),
              )
            else
              InHue(
                (hues) => hues.coral,
                child: Bars([
                  for (final side in const ['debit', 'credit'])
                    Bar(strings('legal.books.$side'), _plain(total[side])),
                ], measure: Measure(currency: '${total['currency']}')),
              ),
            Text(
              strings('legal.books.${total['balances'] == true ? 'balances' : 'unequal'}', {
                'debit': amountText(total['debit'], total['currency']),
                'credit': amountText(total['credit'], total['currency']),
              }),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ],
        ],
      ),
    );
  }
}

/// The lines nobody could read, each with what is wrong with it.
class _Wrong extends StatelessWidget {
  const _Wrong(this.wrong, this.book, {this.grip});

  final List<Json> wrong;
  final Json book;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(Json problem) => [
      if (nameOf(strings, problem['column']) case final column?) named(column),
      textIn(strings, problem),
    ].join(': ');

    return Tile(
      matter: (hues) => hues.coral,
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.fromFile.wrong'))),
          ShortList([
            for (final row in wrong)
              EntryRow(
                // As a spreadsheet numbers it, so with no marks between its digits.
                name: row['line'] == null
                    ? '${book['file_name']}'
                    : '${strings('legal.books.line')} ${isolated('${row['line']}')}',
                about: rowsOf(row['problems']).map(said).join('\n'),
              ),
          ]),
        ],
      ),
    );
  }
}

/// Who had the file in hand, one after the other, and what it rests on.
class _Hands extends StatelessWidget {
  const _Hands(this.book);

  final Json book;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The account of whoever did it can be gone. The day stays.
    String? by(String did) => switch ((book['${did}_by'], dayIn(strings, book['${did}_at']))) {
      (null, final on) => on,
      (final who, final on) => strings('legal.record.byOn', {'who': named(who), 'on': on}),
    };
    final standing = bookStanding(strings, book);
    final known = [
      (strings('legal.shared.why'), '${book['closing_reason'] ?? ''}'),
      (strings('legal.record.source'), '${book['source_note'] ?? ''}'),
      (
        strings('legal.record.paper'),
        switch (mapOrNull(book['document'])) {
          null => '',
          {'title_masked': true} => strings('legal.record.paperWithheld'),
          final paper => isolated(inLanguage(strings, paper['title'], paper['title_ar']) ?? ''),
        },
      ),
    ].where((one) => one.$2.isNotEmpty).toList();

    return Tile(
      title: strings('legal.books.way'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          TimeLine([
            if (by('read') case final read?)
              Happening('', strings('legal.books.read'), about: read, saysSo: true),
            for (final line in wayOf(context, book))
              if (line.text != strings('legal.books.hand.thereAlready'))
                Happening('', line.text, saysSo: true),
            if (by('closed') case final closed?)
              Happening('', standing.label, about: closed, saysSo: true),
          ]),
          if (known.isNotEmpty) Pairs([for (final (name, said) in known) (name, isolated(said))]),
        ],
      ),
    );
  }
}

/// The first entries of a file, line by line.
class _Entries extends StatelessWidget {
  const _Entries(this.book);

  final Json book;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (lines, all) = (rowsOf(book['lines']), countOf(mapOf(book['rows'])['new']));

    return RowPanel(
      title: strings.plural('legal.books.lines', all),
      about: all > lines.length
          ? strings('legal.books.firstLines', {'n': formatsOf(context).count(lines.length)})
          : null,
      children: [for (final line in lines) BookedLine(line)],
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final side in const ['debit', 'credit'])
          if (!_isNought(line[side]))
            EntryRow(
              name: isolated(
                [
                  line['account_code'],
                  line['account_name'] ?? line['description'],
                ].nonNulls.join(' '),
              ),
              about: formatsOf(context).date('${line['date']}'),
              figureText: amountText(line[side], line['currency']),
              under: strings('legal.books.$side'),
            ),
      ],
    );
  }
}
