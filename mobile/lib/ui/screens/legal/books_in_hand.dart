/// What is on its way into the books a company keeps here: drafts, what waits to be reviewed, and what
/// waits to be approved. Nothing in these lists counts yet.
///
/// The server says which step the reader may take with which record, and nobody is offered one on work
/// of their own. The web's `BooksInHand.vue` and `ownBooks.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_months.dart' show EntrySheet;
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart';

const _marks = <String, Mark>{
  'read': Mark.info,
  'handed_in': Mark.info,
  'reviewed': Mark.info,
  'sent_back': Mark.warning,
  'accepted': Mark.good,
  'no_data': Mark.warning,
  'partial': Mark.warning,
  'unverified': Mark.warning,
  'reconciled': Mark.info,
  'approved': Mark.good,
};

/// How far a record is on its way, or how far a month is known to be complete, in the server's words.
Standing bookStanding(Strings strings, Json one) => (
  label: nameOf(strings, one['state_name']) ?? '${one['state']}',
  mark: _marks[one['state']] ?? Mark.none,
);

/// An account by its number and its name.
String accountName(Json one) => isolated([one['code'], one['name']].nonNulls.join(' '));

/// Who had a record in hand so far, each with the day, and what they said when they sent it back.
List<Said> wayOf(BuildContext context, Json one) {
  final strings = Strings.of(context);
  String said(String key, Object? who, Object? at, [Json more = const {}]) =>
      strings('legal.books.hand.$key', {'who': named(who), 'on': dayIn(strings, at), ...more});

  return [
    if (one['prepared_by'] case final who?)
      (text: strings('legal.books.hand.preparedBy', {'who': named(who)}), tone: null),
    if (one['reviewed_at'] case final at?)
      (text: said('reviewedBy', one['reviewed_by'], at), tone: null),
    if (one['approved_at'] case final at?)
      (text: said('approvedBy', one['approved_by'], at), tone: null),
    if (one['before_the_rule'] == true)
      (text: strings('legal.books.hand.beforeTheRule'), tone: null),
    if (mapOrNull(one['sent_back']) case final back?)
      (
        text: said('sentBackBy', back['by'], back['at'], {'why': named(back['reason'])}),
        tone: Urgency.warning,
      ),
    if (one['is_there_already'] == true)
      (text: strings('legal.books.hand.thereAlready'), tone: Urgency.warning),
  ];
}

/// One line of that way. What wants attention stands in a box of its own.
class WayLine extends StatelessWidget {
  const WayLine(this.line, {super.key});

  final Said line;

  @override
  Widget build(BuildContext context) => line.tone == null
      ? ProseText(line.text, style: Theme.of(context).textTheme.bodySmall)
      : Padding(
          padding: const EdgeInsetsDirectional.only(top: 6),
          child: NoteBox(tone: line.tone!, lines: [line.text]),
        );
}

String _nameOf(BuildContext context, Json one) {
  final strings = Strings.of(context);

  return switch (one['kind']) {
    'file' => isolated('${one['file_name']}'),
    'nothing_booked' => strings('legal.books.hand.nothing', {
      'days': formatsOf(context).range('${one['from']}', '${one['to']}'),
    }),
    _ when one['description'] != null => isolated('${one['description']}'),
    _ => strings('legal.books.entry.between', {
      'debit': accountName(mapOf(one['debit'])),
      'credit': accountName(mapOf(one['credit'])),
    }),
  };
}

/// An entry, its days or its lines, and what it rests on.
List<String> _contentsOf(BuildContext context, Json one) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final rests = [
    for (final what in [one['source_note'], paperName(strings, mapOrNull(one['document']))])
      if (what != null) strings('legal.books.entry.restsOn', {'what': named(what)}),
  ];

  return switch (one['kind']) {
    'nothing_booked' => rests,
    'file' => [
      if (one['from'] != null) ?formats.range('${one['from']}', '${one['to']}'),
      strings.plural('legal.books.lines', countOf(mapOf(one['rows'])['new'])),
      ...rests,
    ],
    _ => [
      strings('legal.books.entry.sides', {
        'debit': accountName(mapOf(one['debit'])),
        'credit': accountName(mapOf(one['credit'])),
      }),
      one['reference'] == null
          ? formats.date('${one['date']}')
          : strings('legal.books.entry.numbered', {
              'on': formats.date('${one['date']}'),
              'number': named(one['reference']),
            }),
      if (mapOrNull(one['reverses']) case final other?)
        strings('legal.books.entry.reverses', {
          'on': formats.date('${other['date']}'),
          'why': named(one['reversal_reason']),
        }),
      ...rests,
    ],
  };
}

class HandPanel extends StatelessWidget {
  const HandPanel(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  static const _lists = ['to_approve', 'to_review', 'mine', 'of_others'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      title: strings('legal.books.hand.title'),
      load: desk.record.booksInHand,
      builder: (context, read) {
        final (hand, meta) = (mapOf(read['data']), mapOf(read['meta']));
        final most = countOf(meta['at_most']);
        final lists = [
          for (final key in _lists)
            if (rowsOf(hand[key]) case final rows when rows.isNotEmpty) (key, rows),
        ];
        if (lists.isEmpty) return const SizedBox.shrink();

        return Panel(
          title: strings('legal.books.hand.title'),
          note: strings('legal.books.hand.body'),
          rows: [
            if (most > 0 && lists.any((one) => one.$2.length >= most))
              SaidInstead(
                strings('legal.books.hand.firstOnly', {'n': formatsOf(context).count(most)}),
              ),
            for (final (key, rows) in lists) ...[
              PanelRow(
                children: [
                  Text(
                    strings('legal.books.hand.lists.$key'),
                    style: Theme.of(context).textTheme.labelLarge,
                  ),
                ],
              ),
              for (final one in rows) _row(context, one, meta),
            ],
          ],
        );
      },
    );
  }

  Widget _row(BuildContext context, Json one, Json meta) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final may = mapOf(one['may']);
    final amount = one['amount'] == null ? null : amountText(one['amount'], one['currency']);
    final (contents, way) = (_contentsOf(context, one), wayOf(context, one));

    return PanelRow(
      children: [
        FigureRow(
          start: Text(_nameOf(context, one), style: theme.textTheme.titleSmall),
          end: amount == null
              ? StandingChip(bookStanding(strings, one))
              : Text(amount, style: theme.textTheme.bodyLarge),
        ),
        if (amount != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StandingChip(bookStanding(strings, one)),
          ),
        // What it is, then its day and what it rests on, then who had it in hand.
        for (final line in [
          ?contents.firstOrNull,
          contents.skip(1).join('. '),
          [
            for (final line in way)
              if (line.tone == null) line.text,
          ].join('. '),
        ])
          if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
        for (final line in way)
          if (line.tone != null) WayLine(line),
        ActRow([
          // What is approved is what was on the screen, and not what somebody made of it since.
          if (may['approve'] == true)
            _step(strings, one, 'approve', sent: {'seen_digest': one['digest']}),
          if (may['review'] == true) _step(strings, one, 'review'),
          if (may['hand_in'] == true) _step(strings, one, 'hand-in'),
          if (may['change'] == true)
            RecordAct.asking(
              strings('legal.books.hand.change'),
              () => EntrySheet(desk: desk, meta: meta, draft: one),
            ),
          if (may['send_back'] == true) _step(strings, one, 'return'),
          if (may['put_away'] == true) _step(strings, one, 'close'),
        ], done: (_) => onWritten()),
      ],
    );
  }

  RecordAct _step(Strings strings, Json one, String step, {Json sent = const {}}) {
    final (words, id) = (strings('legal.books.hand.$step'), idOf(one['id']));
    final asksWhy = step == 'return';
    final isSeldom = asksWhy || step == 'close';

    return RecordAct.asking(
      words,
      () => FormSheet(
        title: words,
        body: strings('legal.books.hand.${step}Body'),
        action: words,
        danger: step == 'close',
        asks: (_) => [
          if (asksWhy) FormAsk.words('reason', strings('legal.shared.why'), required: true),
        ],
        send: (said) => step == 'close'
            ? (one['kind'] == 'file' ? desk.record.closeBooks(id) : desk.record.discardDraft(id))
            : desk.record.bookStep(id, step, {...sent, if (asksWhy) 'reason': said['reason']}),
      ),
      primary: !isSeldom,
      quiet: isSeldom,
    );
  }
}
