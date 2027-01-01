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
import '../../kit/kit.dart';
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

/// One line of that way, in a fold or on a piece. What wants attention has its mark before it.
class WayLine extends StatelessWidget {
  const WayLine(this.line, {super.key});

  final Said line;

  @override
  Widget build(BuildContext context) {
    final words = ProseText(
      line.text,
      style: context.type.bodySmall?.copyWith(
        color: line.tone == null ? context.shades.text2 : context.shades.text,
      ),
    );

    return line.tone == null
        ? words
        : Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              InHue((hues) => hues.amber, child: const SignMark(Signs.warning, size: 28)),
              Expanded(child: words),
            ],
          );
  }
}

/// The three hands a record passes through: prepared, reviewed, approved.
List<String> _stagesOf(Json one) => switch (one['state']) {
  'reviewed' => const ['done', 'done', 'now'],
  'handed_in' => const ['done', 'now', 'open'],
  'sent_back' => const ['failed', 'open', 'open'],
  'accepted' || 'approved' => const ['done', 'done', 'done'],
  _ => const ['now', 'open', 'open'],
};

/// What a form about a record names it by, where nothing of the page is in sight.
String? _calledPlainly(Strings strings, Json one) => together(strings, [
  if (one['file_name'] ?? one['description'] case final name?) isolated('$name'),
  if (one['amount'] != null) amountText(one['amount'], one['currency']) ?? '',
]);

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

/// What is on its way into the books: the record that waits for this reader first, whole and with its
/// answer on it, and the others as rows that open.
class HandPanel extends StatelessWidget {
  const HandPanel(this.desk, {super.key, required this.onWritten, this.isLimeFree = true});

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  /// False where the page has its one piece of lime already.
  final bool isLimeFree;

  static const _lists = ['to_approve', 'to_review', 'mine', 'of_others'];

  /// The steps that bring a record further.
  static const _onward = ['approve', 'review', 'hand_in'];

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

        final (firstOf, [first, ...others]) = lists.first;
        final rest = [if (others.isNotEmpty) (firstOf, others), ...lists.skip(1)];
        final isCut = most > 0 && lists.any((one) => one.$2.length >= most);

        return HeldTogether(
          above: (grip) => _first(context, first, meta, firstOf, grip: grip, isCut: isCut),
          below: rest.isEmpty ? null : (grip) => _others(context, rest, meta, grip),
        );
      },
    );
  }

  String _cut(BuildContext context, Json meta) => Strings.of(context)(
    'legal.books.hand.firstOnly',
    {'n': formatsOf(context).count(countOf(meta['at_most']))},
  );

  Widget _first(
    BuildContext context,
    Json one,
    Json meta,
    String list, {
    Cuts? grip,
    required bool isCut,
  }) {
    final may = mapOf(one['may']);
    final isMine = _onward.any((step) => may[step] == true);

    return Tile(
      rank: !isMine
          ? Rank.usual
          : isLimeFree
          ? Rank.signal
          : Rank.lead,
      title: Strings.of(context)('legal.books.hand.title'),
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
          final (debit, credit) = (mapOrNull(one['debit']), mapOrNull(one['credit']));
          final amount = one['amount'] == null ? null : amountText(one['amount'], one['currency']);
          final contents = _contentsOf(context, one);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  Text(strings('legal.books.hand.lists.$list'), style: quiet),
                  if (amount != null)
                    Text(amount, style: FigureSize.high.style(context))
                  else if (bookStanding(strings, one).label case final state)
                    Text(state, style: FigureSize.head.words(context)),
                  Text(_nameOf(context, one), style: context.type.titleMedium),
                ],
              ),
              if (debit != null && credit != null)
                Pairs([
                  (strings('legal.books.debit'), accountName(debit)),
                  (strings('legal.books.credit'), accountName(credit)),
                ]),
              for (final line in contents.skip(debit == null ? 0 : 1))
                ProseText(line, style: quiet),
              if (one['state'] != 'read')
                ExcludeSemantics(
                  child: InHue((hues) => hues.teal, child: WayMarks(_stagesOf(one), high: 10)),
                ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [for (final line in wayOf(context, one)) WayLine(line)],
              ),
              AboveGrip(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    ActRow(_acts(strings, one, meta), done: (_) => onWritten()),
                    Text(strings('legal.books.hand.body'), style: quiet),
                    if (isCut) Text(_cut(context, meta), style: quiet),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _others(BuildContext context, List<(String, List<Json>)> lists, Json meta, Cuts? grip) {
    final strings = Strings.of(context);

    return HeldPart(
      grip: grip,
      title: strings('legal.work.next'),
      children: [
        for (final (key, rows) in lists) ...[
          Padding(
            padding: const EdgeInsetsDirectional.only(top: Space.two),
            child: Text(
              strings('legal.books.hand.lists.$key'),
              style: context.type.labelMedium?.copyWith(color: context.shades.text2),
            ),
          ),
          for (final one in rows) _row(context, one, meta, key),
        ],
      ],
    );
  }

  Widget _row(BuildContext context, Json one, Json meta, String list) {
    final strings = Strings.of(context);
    final standing = bookStanding(strings, one);
    final isNews = standing.mark == Mark.warning;
    final way = wayOf(context, one);
    final news = way.where((line) => line.tone != null).toList();

    return FoldRow(
      name: _nameOf(context, one),
      // The list it stands in says of most of them how they stand.
      about: isNews || list == 'to_review' || list == 'to_approve' ? null : standing.label,
      state: isNews && news.isEmpty ? NewsMark(standing.label, news: News.watch) : null,
      figureText: one['amount'] == null ? null : amountText(one['amount'], one['currency']),
      // Why it came back is read before it is opened.
      beneath: news.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [for (final line in news) WayLine(line)],
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in _contentsOf(context, one))
            ProseText(line, style: context.type.bodySmall),
          for (final line in way)
            if (line.tone == null) WayLine(line),
          ActRow(_acts(strings, one, meta), done: (_) => onWritten()),
        ],
      ),
    );
  }

  List<RecordAct> _acts(Strings strings, Json one, Json meta) {
    final may = mapOf(one['may']);

    return [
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
    ];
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
        about: _calledPlainly(strings, one),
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
