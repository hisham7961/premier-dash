/// How far the books a company keeps here are known to be complete: a year of months, each with how it
/// stands and why it stands no higher, and what somebody said to expect in them.
///
/// A month is complete because of what its papers show and because a person says so. How many entries it
/// holds decides nothing, so no count is drawn. The web's `BooksComplete.vue` and `MonthEvidence.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import 'books_year.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_in_hand.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'company_months.dart' show MonthScreen;
import 'company_pieces.dart';
import 'company_words.dart';
import 'form_asks.dart' show amountAsk, amountOf;
import 'paper_pieces.dart';

String _said(Strings strings, String key, [Map<String, Object?>? words]) =>
    strings('legal.books.complete.$key', words);

String _monthName(BuildContext context, Object? month) =>
    formatsOf(context).bucket('$month-01', 'month');

String _often(Strings strings, int n) =>
    n == 1 ? _said(strings, 'everyMonth') : strings.plural('legal.books.complete.every', n);

String _expects(Strings strings, Json one) => _said(strings, 'expects', {
  'what': _said(strings, 'kinds.${one['kind']}'),
  'often': _often(strings, countOf(one['every_months'])),
});

String? _byOn(Strings strings, Object? who, Object? at) => who == null
    ? null
    : strings('legal.record.byOn', {'who': named(who), 'on': dayIn(strings, at)});

FormAsk _why(Strings strings, [String name = 'reason', String key = 'legal.shared.why']) =>
    FormAsk.words(name, strings(key), required: true);

/// A form about a month or what is expected in it. Its words all stand under one name.
RecordAct _asking(
  Strings strings,
  String name,
  Future<Object> Function(Json said) send, {
  List<FormAsk> asks = const [],
  Json held = const {},
  bool primary = false,
  bool quiet = false,
  bool danger = false,
  String? label,
  String? about,
}) => RecordAct.asking(
  label ?? _said(strings, name),
  () => FormSheet(
    title: _said(strings, name),
    about: about,
    body: _said(strings, '${name}Body'),
    action: _said(strings, name),
    danger: danger,
    held: held,
    asks: (_) => asks,
    send: send,
  ),
  primary: primary,
  quiet: quiet,
);

/// How far each month of the year is closed, as books on a shelf under one word for all of them; then the
/// months by name, those that stand the same in one line, and last what is expected in the books.
class CompletePanel extends StatelessWidget {
  const CompletePanel(
    this.desk, {
    super.key,
    required this.onWritten,
    required this.year,
    required this.onYear,
  });

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  /// Null until the reader chose one: the server answers with the year that runs.
  final int? year;
  final ValueChanged<int> onYear;

  static const _stand = {
    'no_data': BookIs.unopened,
    'partial': BookIs.again,
    'unverified': BookIs.open,
    'reconciled': BookIs.waits,
    'approved': BookIs.closed,
  };

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(year),
    called: _said(Strings.of(context), 'title'),
    load: () => desk.record.booksComplete(year: year),
    panel: true,
    builder: (context, read) {
      final (months, meta) = (rowsOf(read['data']), mapOf(read['meta']));

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          HeldTogether(
            above: (grip) => _shelf(context, months, meta, grip),
            below: months.isEmpty
                ? null
                : (grip) => _months(context, months, mapOf(meta['together'])['key'], grip),
          ),
          _expected(context, months, meta),
        ],
      );
    },
  );

  Widget _shelf(BuildContext context, List<Json> months, Json meta, Cuts? grip) => Tile(
    rank: Rank.lead,
    beside: YearPick.among(meta, onYear),
    title: _said(Strings.of(context), 'title'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final inOrder = [...months]
          ..sort((one, other) => '${one['month']}'.compareTo('${other['month']}'));
        final together = nameOf(strings, meta['together']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (together != null && months.isNotEmpty)
              Text(together, style: FigureSize.high.words(context)),
            if (months.isEmpty)
              SaidInstead(strings('legal.books.months.none'))
            else if (months.length > 1)
              MonthShelf([
                for (final one in inOrder)
                  MonthBook(
                    _monthName(context, one['month']),
                    _stand[one['state']] ?? BookIs.unopened,
                    bookStanding(strings, one).label,
                  ),
              ], says: _said(strings, 'title')),
            AboveGrip(
              grip,
              child: Text(
                _said(strings, 'body'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          ],
        );
      },
    ),
  );

  Widget _months(BuildContext context, List<Json> months, Object? together, Cuts? grip) {
    final strings = Strings.of(context);

    return HeldPart(
      grip: grip,
      title: strings('legal.audit.law.by.month'),
      children: [
        for (final run in runsOf(months, (one) => '${one['state']} ${_because(strings, one)}'))
          if (run case [final one])
            // The word over the shelf is of this month alone where it is the only one.
            _month(context, one, isSaid: months.length == 1 && one['state'] == together)
          else
            FoldRow(
              name: runName(context, run),
              about: _because(strings, run.first),
              state: _news(bookStanding(strings, run.first)),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in run) _month(context, one, isSaid: true)],
              ),
            ),
      ],
    );
  }

  static NewsMark _news(Standing standing) => NewsMark(
    standing.label,
    news: switch (standing.mark) {
      Mark.warning => News.watch,
      Mark.good => News.good,
      _ => News.calm,
    },
  );

  /// [isSaid] where the line over it says already how it stands and why.
  Widget _month(BuildContext context, Json month, {bool isSaid = false}) {
    final strings = Strings.of(context);

    return EntryRow(
      name: _monthName(context, month['month']),
      about: isSaid ? null : _because(strings, month),
      state: isSaid ? null : _news(bookStanding(strings, month)),
      goesOn: true,
      onTap: () => openPage<void>(
        context,
        MonthScreen(desk: desk, month: '${month['month']}', onWritten: onWritten),
      ),
    );
  }

  static String? _because(Strings strings, Json month) {
    // The word beside the month says it already.
    if (month['state'] == 'no_data') return null;
    if (month['approved_by'] == null) {
      return switch (rowsOf(month['reasons']).firstOrNull) {
        final first? => nameOf(strings, first),
        null => null,
      };
    }

    return strings('legal.books.hand.approvedBy', {
      'who': named(month['approved_by']),
      'on': dayIn(strings, month['approved_at']),
    });
  }

  Widget _expected(BuildContext context, List<Json> months, Json meta) {
    final strings = Strings.of(context);
    final (expected, proposed) = (rowsOf(meta['expected']), rowsOf(meta['proposed']));
    final mayReview = mapOf(meta['rights'])['review'] == true;
    final chosen = <Choice>[
      for (final month in months) ('${month['month']}', _monthName(context, month['month']), null),
    ];
    Future<void> written(Object _) => onWritten();
    Widget row(Json one, List<String?> about, RecordAct act) => FoldRow(
      name: accountName(one),
      about: [_expects(strings, one), ?about.firstOrNull].join('\n'),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in about.skip(1).nonNulls) ProseText(line, style: context.type.bodySmall),
          if (mayReview) ActRow([act], done: written),
        ],
      ),
    );

    return RowPanel(
      title: _said(strings, 'expected'),
      about: expected.isEmpty ? _said(strings, 'noneExpected') : null,
      foot: mayReview ? ActRow([_expect(context, chosen)], done: written) : null,
      children: [
        for (final one in expected)
          row(one, [
            _said(strings, 'since', {'month': _monthName(context, one['from'])}),
            if (one['until'] case final until?)
              _said(strings, 'until', {'month': _monthName(context, until)}),
            _byOn(strings, one['said_by'], one['said_at']),
          ], _noLonger(strings, one, chosen)),
        if (proposed.isNotEmpty) ...[
          Padding(
            padding: const EdgeInsetsDirectional.only(top: Space.two),
            child: Text(
              _said(strings, 'proposed'),
              style: context.type.labelMedium?.copyWith(color: context.shades.text2),
            ),
          ),
          for (final one in proposed)
            row(one, [
              strings.plural('legal.books.complete.seenIn', countOf(one['in_months'])),
            ], _expect(context, chosen, from: one)),
        ],
      ],
    );
  }

  /// Said by a person each time: what the earlier months held is only where the form starts.
  RecordAct _expect(BuildContext context, List<Choice> chosen, {Json? from}) {
    final strings = Strings.of(context);
    final first = from?['from'];
    final asks = [
      FormAsk.choice('kind', _said(strings, 'kind'), [
        for (final kind in const ['entry', 'balance']) (kind, _said(strings, 'kinds.$kind'), null),
      ], required: true),
      FormAsk.words('name', strings('legal.books.account')),
      FormAsk.words('code', strings('legal.books.entry.code')),
      FormAsk.choice('every_months', _said(strings, 'often'), [
        for (final n in const [1, 2, 3, 6, 12]) ('$n', _often(strings, n), null),
      ], required: true),
      FormAsk.choice(
        'from',
        _said(strings, 'first'),
        [
          if (first != null && !chosen.any((one) => one.$1 == first))
            ('$first', _monthName(context, first), null),
          ...chosen,
        ],
        hint: _said(strings, 'firstHint'),
        required: true,
      ),
    ];

    return _asking(
      strings,
      'expect',
      label: from == null ? null : _said(strings, 'expectThis'),
      asks: asks,
      held: {
        'kind': ?from?['kind'],
        'name': ?from?['name'],
        'code': ?from?['code'],
        'every_months': '${from?['every_months'] ?? 1}',
        'from': ?first,
      },
      (said) => desk.record.expectInBooks({
        ...sendable(asks, said),
        'every_months': int.parse('${said['every_months']}'),
      }),
    );
  }

  RecordAct _noLonger(Strings strings, Json one, List<Choice> chosen) {
    final asks = [
      FormAsk.choice(
        'last_month',
        _said(strings, 'last'),
        chosen,
        hint: _said(strings, 'lastHint'),
      ),
      _why(strings),
    ];

    return _asking(
      strings,
      'noLonger',
      about: accountName(one),
      asks: asks,
      quiet: true,
      (said) => desk.record.expectNoLonger(idOf(one['id']), sendable(asks, said)),
    );
  }
}

/// How one thing stands that a month rests on, with the row that says it.
typedef _Rested = ({Asked stands, Widget row});

/// What one month rests on. How it stands leads, with a mark for each thing it is asked for and the step
/// this reader can take. Then what it lacks, each with its answer, and what is there folded under it.
class MonthEvidence extends StatelessWidget {
  const MonthEvidence(
    this.desk,
    this.month, {
    super.key,
    required this.onWritten,
    this.grip,
    this.isLimeFree = true,
    this.isToldAbove = false,
  });

  final CompanyDesk desk;

  /// `2026-03`.
  final String month;
  final Future<void> Function(Object answer) onWritten;
  final Cuts? grip;

  /// False where another piece of the page waits on lime already.
  final bool isLimeFree;

  /// Whether the piece over it says already that nothing is known of the month.
  final bool isToldAbove;

  /// What a row of its own says under the month, and the month need not say over it.
  static const _saidByRows = {
    'expected_missing': 'item',
    'balance_differs': 'balance',
    'gap_open': 'gap',
  };

  Future<(Json, Json)> _load() async {
    final (books, here) = (
      desk.record.booksComplete(year: int.parse(month.substring(0, 4))),
      desk.record.monthComplete(month),
    );
    await Future.wait([books, here]);

    return (mapOf((await books)['meta']), await here);
  }

  String get _lastDay {
    final [year, number] = [for (final part in month.split('-')) int.parse(part)];

    return Formats.apiDate(DateTime.utc(year, number + 1, 0));
  }

  @override
  Widget build(BuildContext context) => AsyncSection<(Json, Json)>(
    load: _load,
    called: _said(Strings.of(context), 'title'),
    // Two pieces come, higher together than the month beside them on a tablet.
    rows: 7,
    grip: grip,
    builder: (context, read) {
      final (meta, it) = read;
      final strings = Strings.of(context);
      final rights = mapOf(meta['rights']);
      final balances = rowsOf(it['balances']);
      bool isOf(Json item, Json balance) =>
          item['what'] == 'balance' &&
          item['code'] == balance['code'] &&
          item['name'] == balance['name'];
      // An account whose paper is there has its row with what the paper says.
      final items = rowsOf(it['items'])
          .where(
            (item) => !balances.any(
              (one) => isOf(item, one) && (item['met'] == true || one['agrees'] == false),
            ),
          )
          .toList();
      // What somebody noted comes first, since it is answered where it stands.
      final rested = <(String, _Rested)>[
        for (final one in rowsOf(it['gaps'])) ('gap', _gap(context, one, rights)),
        for (final one in balances)
          (
            'balance',
            _balance(
              context,
              one,
              isExpected: rowsOf(it['items']).any((item) => isOf(item, one)),
              mayWrite: rights['prepare'] == true,
            ),
          ),
        for (final one in items) ('item', _item(strings, one)),
      ];
      bool isShort(Asked stands) => stands == Asked.short || stands == Asked.missing;
      final (short, there) = (
        [
          for (final (kind, one) in rested)
            if (isShort(one.stands)) (kind, one),
        ],
        [
          for (final (_, one) in rested)
            if (!isShort(one.stands)) one,
        ],
      );
      final adds = [
        if (rights['prepare'] == true && listOf(meta['accounts']).isNotEmpty)
          _showBalance(context, meta),
        if (rights['prepare'] == true || rights['review'] == true)
          _noteGap(context, rowsOf(meta['expected']), balances),
      ];
      final foot = adds.isEmpty ? null : ActRow(adds, done: onWritten);
      final isTold = isToldAbove && it['state'] == 'no_data' && rested.isNotEmpty;
      final reasons = [
        for (final one in rowsOf(it['reasons']))
          if (!(isTold && one['code'] == 'nothing_known') &&
              !short.any((row) => row.$1 == _saidByRows[one['code']]))
            nameOf(strings, one) ?? '',
      ];
      final about = isTold && reasons.isNotEmpty ? reasons.join('\n') : null;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (!isTold)
            _standing(
              context,
              it,
              marks: [
                for (final (_, one) in short) one.stands,
                for (final one in there) one.stands,
              ],
              reasons: reasons,
              foot: rested.isEmpty ? foot : null,
            ),
          if (short.isNotEmpty)
            RowPanel(
              title: _said(strings, 'lacks'),
              about: about,
              foot: foot,
              children: [
                for (final (_, one) in short) one.row,
                if (there.isNotEmpty)
                  FoldRow(
                    name: _said(strings, 'isThere'),
                    figureText: formatsOf(context).count(there.length),
                    within: within([for (final one in there) one.row]),
                  ),
              ],
            )
          else if (there.isNotEmpty)
            RowPanel(
              title: _said(strings, 'isThere'),
              about: about,
              foot: foot,
              children: [for (final one in there) one.row],
            ),
        ],
      );
    },
  );

  /// How the month stands, who says so, and the one step that closes it.
  Widget _standing(
    BuildContext context,
    Json it, {
    required List<Asked> marks,
    required List<String> reasons,
    Widget? foot,
  }) {
    final strings = Strings.of(context);
    final may = mapOf(it['may']);
    final steps = [
      if (may['approve'] == true)
        _ofMonth(
          context,
          'approve',
          primary: true,
          (_) => desk.record.aboutMonth(month, 'approve', {'seen_digest': it['digest']}),
        ),
      if (may['put'] == true)
        _ofMonth(
          context,
          'put',
          primary: true,
          (_) => desk.record.aboutMonth(month, 'put-forward'),
        ),
    ];

    return Tile(
      rank: steps.isNotEmpty && isLimeFree ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(_said(strings, 'title'))),
              if (it['state'] != null)
                Text(bookStanding(strings, it).label, style: FigureSize.head.words(context)),
              if (marks.length > 1)
                InHue((hues) => hues.teal, child: AskedMarks(marks, isLead: true)),
              if (it['word_is_over'] == true)
                NewsMark(_said(strings, 'wordIsOver'), news: News.watch),
              for (final reason in reasons) ProseText(reason, style: quiet),
              if (it['put_by'] case final who?)
                ProseText('${_said(strings, 'putBy')} ${named(who)}', style: quiet),
              if (_byOn(strings, it['approved_by'], it['approved_at']) case final by?)
                ProseText('${_said(strings, 'approvedBy')} $by', style: quiet),
              if (steps.isNotEmpty || may['take_back'] == true)
                ActRow([
                  ...steps,
                  if (may['take_back'] == true)
                    _ofMonth(
                      context,
                      'takeBack',
                      asks: [_why(strings)],
                      danger: true,
                      quiet: true,
                      (said) =>
                          desk.record.aboutMonth(month, 'withdraw', {'reason': said['reason']}),
                    ),
                ], done: onWritten),
              ?foot,
            ],
          );
        },
      ),
    );
  }

  /// A form about the month, which is named under its title: the form lies over the page.
  RecordAct _ofMonth(
    BuildContext context,
    String name,
    Future<Object> Function(Json said) send, {
    List<FormAsk> asks = const [],
    Json held = const {},
    bool primary = false,
    bool quiet = false,
    bool danger = false,
    String? about,
  }) => _asking(
    Strings.of(context),
    name,
    send,
    asks: asks,
    held: held,
    primary: primary,
    quiet: quiet,
    danger: danger,
    about: about ?? _monthName(context, month),
  );

  _Rested _item(Strings strings, Json one) {
    final (isMet, isTaken) = (one['met'] == true, one['accepted'] == true);

    return (
      stands: isMet ? Asked.held : (isTaken ? Asked.unchecked : Asked.missing),
      row: EntryRow(
        name: accountName(one),
        about: _said(strings, 'kinds.${one['what']}'),
        state: isMet
            ? null
            : isTaken
            ? NewsMark(_said(strings, 'takenOn'))
            : NewsMark(_said(strings, 'notThere'), news: News.watch),
      ),
    );
  }

  /// What a paper says an account held. How far the books are from it stands in the row, as a part of
  /// the amount on the paper.
  _Rested _balance(
    BuildContext context,
    Json one, {
    required bool isExpected,
    required bool mayWrite,
  }) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final differs = one['agrees'] == false;
    final (amount, off) = (
      double.tryParse('${one['amount']}')?.abs(),
      double.tryParse('${one['off_by']}')?.abs(),
    );

    return (
      stands: switch (one['agrees']) {
        true => Asked.held,
        false => Asked.short,
        _ => Asked.unchecked,
      },
      row: FoldRow(
        name: accountName(one),
        figureText: amountText(one['amount'], one['currency']),
        about: one['off_by'] == null
            ? null
            : _said(strings, 'offBy', {'amount': amountText(one['off_by'], one['currency'])}),
        state: differs ? NewsMark(_said(strings, 'differs'), news: News.watch) : null,
        beneath: amount == null || off == null
            ? null
            : ExcludeSemantics(
                child: Bullet(
                  value: off,
                  of: off > amount ? off : amount,
                  color: context.hues.coral.hue,
                  high: 8,
                ),
              ),
        within: within([
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              if (one['agrees'] == true) NewsMark(_said(strings, 'agrees'), news: News.good),
              for (final line in [
                _said(strings, 'on.${one['side']}', {
                  'on': formatsOf(context).date('${one['on']}'),
                }),
                if (paperName(strings, mapOrNull(one['document'])) case final paper?)
                  strings('legal.books.entry.restsOn', {'what': named(paper)}),
                _said(strings, 'enteredBy', {'who': named(one['entered_by'])}),
                if (isExpected) _said(strings, 'expectedHere'),
              ])
                ProseText(line, style: quiet),
            ],
          ),
          if (mayWrite)
            ActRow([
              _ofMonth(
                context,
                'takeBackBalance',
                asks: [_why(strings)],
                danger: true,
                quiet: true,
                about: accountName(one),
                (said) => desk.record.takeBackBalance(idOf(one['id']), {'reason': said['reason']}),
              ),
            ], done: onWritten),
        ]),
      ),
    );
  }

  /// Something somebody noted as missing. It is answered where it stands as long as it is open.
  _Rested _gap(BuildContext context, Json one, Json rights) {
    final strings = Strings.of(context);
    final (id, state) = (idOf(one['id']), one['state']);
    final what = isolated('${one['what']}');
    final until = [
      _why(strings),
      FormAsk.day(
        'until',
        _said(strings, 'acceptUntil'),
        hint: _said(strings, 'acceptUntilHint'),
        from: Formats.toBusiness(DateTime.now()),
      ),
    ];
    final answers = [
      if (rights['review'] == true && state != 'settled')
        _ofMonth(
          context,
          'settle',
          asks: [_why(strings, 'how', 'legal.books.complete.how')],
          quiet: true,
          about: what,
          (said) => desk.record.aboutGap(id, 'settle', {'how': said['how']}),
        ),
      if (rights['approve'] == true && state == 'open')
        _ofMonth(
          context,
          'accept',
          asks: until,
          quiet: true,
          about: what,
          (said) => desk.record.aboutGap(id, 'accept', sendable(until, said)),
        ),
    ];

    return (
      stands: switch (state) {
        'settled' => Asked.held,
        'open' => Asked.missing,
        _ => Asked.unchecked,
      },
      row: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          EntryRow(
            name: what,
            about: [
              _said(strings, 'notedBy', {'who': named(one['opened_by'])}),
              if (one['settled_how'] case final how?)
                _said(strings, 'settledBy', {'who': named(one['settled_by']), 'how': named(how)}),
              if (one['accepted_because'] case final why?)
                _said(strings, 'acceptedBy', {'who': named(one['accepted_by']), 'why': named(why)}),
              if (one['accepted_until'] case final day? when one['settled_how'] == null)
                _said(strings, 'acceptedUntil', {'on': formatsOf(context).date('$day')}),
            ].join('\n'),
            state: NewsMark(
              nameOf(strings, one['state_name']) ?? '$state',
              news: state == 'open' ? News.watch : News.calm,
            ),
          ),
          if (answers.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: ActRow(answers, done: onWritten),
            ),
        ],
      ),
    );
  }

  /// Accounts already in the books are chosen, so that their name is spelled as it is there.
  RecordAct _showBalance(BuildContext context, Json meta) {
    final strings = Strings.of(context);
    final accounts = rowsOf(meta['accounts']);
    final currency = '${meta['currency'] ?? desk.company['functional_currency'] ?? ''}';
    final last = [
      FormAsk.choice(
        'side',
        _said(strings, 'side'),
        [
          for (final side in const ['debit', 'credit']) (side, strings('legal.books.$side'), null),
        ],
        hint: _said(strings, 'sideHint'),
        required: true,
      ),
      Asking(context, desk.auth).paper(
        desk.id,
        name: 'evidence_document_id',
        label: strings('legal.record.paper'),
        required: true,
      ),
    ];

    return _ofMonth(
      context,
      'showBalance',
      held: const {'side': 'debit'},
      asks: [
        pickAsk(
          'account',
          strings('legal.books.account'),
          required: true,
          choices: [for (final (at, one) in accounts.indexed) ('$at', accountName(one), null)],
        ),
        amountAsk(
          strings,
          'amount',
          _said(strings, 'held', {'on': formatsOf(context).date(_lastDay)}),
          currency: currency,
          required: true,
        ),
        ...last,
      ],
      (said) {
        final account = accounts[int.parse((said['account'] as Choice).$1)];

        return desk.record.showBalance({
          ...sendable(last, said),
          ...amountOf(said, 'amount', 'currency'),
          'code': account['code'],
          'name': account['name'],
          'month': month,
        });
      },
    );
  }

  RecordAct _noteGap(BuildContext context, List<Json> expected, List<Json> balances) {
    final strings = Strings.of(context);

    return _ofMonth(
      context,
      'noteGap',
      quiet: true,
      asks: [
        FormAsk.words('what', _said(strings, 'what'), required: true),
        FormAsk.choice('about', _said(strings, 'about'), [
          for (final one in expected)
            (
              'expectation_id ${one['id']}',
              together(strings, [accountName(one), _said(strings, 'kinds.${one['kind']}')]),
              null,
            ),
          for (final one in balances)
            if (one['agrees'] == false)
              (
                'balance_id ${one['id']}',
                _said(strings, 'differsAt', {'name': accountName(one)}),
                null,
              ),
        ]),
      ],
      (said) {
        final about = '${said['about'] ?? ''}'.split(' ');

        return desk.record.noteGap({
          'what': said['what'],
          'month': month,
          if (about.length == 2) about.first: int.parse(about.last),
        });
      },
    );
  }
}
