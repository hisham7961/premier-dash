/// The books of a company that is not on Odoo, a month at a time, and the entries typed into them.
///
/// An entry counts once somebody else reviewed it and a third person approved it, and is never changed
/// after that: a mistake is reversed by a second one, and both stay to be read. A month in which nothing happened has no entry, so somebody can say
/// that too. Until then no figure takes it for nought. The web's `MonthsSection.vue`.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/legal_scope.dart' show isNotOnOdoo, readsOwnEntries;
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_complete.dart';
import 'books_in_hand.dart';
import 'books_rights.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'books_year.dart';
import 'company_books.dart' show BookedLine, BooksPanel;
import 'company_pieces.dart';
import 'company_words.dart';
import 'form_asks.dart' show amountAsk, amountOf;
import 'own_books.dart' show StatementsPanel;
import 'paper_pieces.dart';

// That something is booked in a month does not say that all of it is.
const _marks = <String, Mark>{'running': Mark.info, 'unknown': Mark.warning};

Standing _standing(Strings strings, Json month) => (
  label: nameOf(strings, month['state_name']) ?? '${month['state']}',
  mark: _marks[month['state']] ?? Mark.none,
);

bool _mayType(Json meta) => switch (mapOf(meta['rights'])) {
  {'prepare': true} || {'record': true} => true,
  _ => false,
};

bool _mayApprove(Json meta) => mapOf(meta['rights'])['approve'] == true;

String _monthName(BuildContext context, Object? month) =>
    formatsOf(context).bucket('$month-01', 'month');

/// What of the books is closed to the reader, and which permission opens it.
List<String> _closed(Strings strings, Json meta) => [
  for (final (key, of) in const [
    ('noMonths', 'why_no_months'),
    ('noExpenses', 'why_no_expenses'),
    ('noEntries', 'why_no_entries'),
  ])
    // Where the months themselves are closed, that is all there is to say.
    if (mapOrNull(meta[of]) case final why? when key == 'noMonths' || meta['why_no_months'] == null)
      strings('legal.books.months.$key', {
        'why':
            Metric.from(why)
                .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
            strings('metric.unavailable'),
      }),
];

/// A sum is worked out, so it has every decimal of its currency.
String? _inWords(Metric sum) => amountText(sum.raw, sum.currency, decimals: sum.decimals);

/// What came in and what went out, or why neither can be added up. Null where nothing was booked.
String? _came(Strings strings, Json month) {
  if (month['income'] == null) return null;

  final (income, expenses) = (Metric.from(month['income']), Metric.from(month['expenses']));
  if (income.isAvailable && mapOf(month['expenses'])['reason'] == 'not_permitted') {
    return strings('legal.books.months.incomeOnly', {'income': _inWords(income)});
  }
  for (final one in [income, expenses]) {
    if (!one.isAvailable) {
      return one.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
    }
  }

  return strings('legal.books.months.came', {
    'income': _inWords(income),
    'expenses': _inWords(expenses),
  });
}

/// The year of its own entries: what came in and went out drawn month by month, then the months by name.
/// Those nobody has said anything about stand together in one line that opens.
class MonthsPanel extends StatelessWidget {
  const MonthsPanel(
    this.desk, {
    super.key,
    required this.onWritten,
    required this.year,
    required this.onYear,
  });

  final CompanyDesk desk;

  /// Asks the page this stands on again, once something was booked.
  final Future<void> Function() onWritten;

  /// Null until the reader chose one: the server answers with the year that runs.
  final int? year;
  final ValueChanged<int> onYear;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      key: ValueKey(year),
      called: strings('legal.books.months.title'),
      load: () => desk.record.bookMonths(year: year),
      panel: true,
      builder: (context, read) {
        final (months, meta) = (rowsOf(read['data']), mapOf(read['meta']));
        final books = mapOf(meta['books']);

        // One read from Odoo has nothing to keep here, unless entries of its own were booked before.
        if (books['read_from'] == 'odoo' &&
            meta['has_entries'] != true &&
            listOf(meta['accounts']).isEmpty) {
          return _before(context, meta);
        }
        final isDrawn = months.any(
          (one) => one['income'] != null && Metric.from(one['income']).isAvailable,
        );

        return RowPanel(
          title: strings('legal.books.months.title'),
          beside: YearPick.among(meta, onYear),
          about: inLanguage(strings, books['said'], books['said_ar']),
          foot: _mayType(meta)
              ? ActRow([
                  RecordAct.asking(
                    strings('legal.books.entry.add'),
                    () => EntrySheet(desk: desk, meta: meta),
                    primary: true,
                  ),
                ], done: (_) => onWritten())
              : null,
          children: [
            for (final words in _closed(strings, meta)) SaidInstead(words),
            if (months.isEmpty && meta['why_no_months'] == null)
              SaidInstead(strings('legal.books.months.none')),
            if (isDrawn)
              yearOf(
                context,
                months,
                says: strings('legal.books.months.title'),
                tells: (one) => _came(strings, one) ?? _standing(strings, one).label,
              ),
            for (final run in runsOf(months, (one) => one['income'] == null ? one['state'] : null))
              if (run case [final one])
                _row(context, one)
              else
                FoldRow(
                  name: runName(context, run),
                  state: _news(_standing(strings, run.first)),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [for (final one in run) _row(context, one, isSaid: true)],
                  ),
                ),
          ],
        );
      },
    );
  }

  static NewsMark _news(Standing standing) =>
      NewsMark(standing.label, news: standing.mark == Mark.warning ? News.watch : News.calm);

  /// Of books on Odoo, what somebody can still say is what came before them.
  Widget _before(BuildContext context, Json meta) {
    final strings = Strings.of(context);
    final (months, said) = (listOf(meta['before_books']), rowsOf(meta['quiet']));
    if (months.isEmpty && said.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      title: strings('legal.books.before.title'),
      about: said.isEmpty ? strings('legal.books.before.none') : null,
      foot: _mayType(meta) && months.isNotEmpty
          ? ActRow([
              _sayQuiet(context, desk, [
                for (final one in months) ('$one', _monthName(context, one), null),
              ]),
            ], done: (_) => onWritten())
          : null,
      children: [
        for (final word in said)
          _Quiet(
            word,
            span: formatsOf(context).range('${word['from']}', '${word['to']}'),
            act: _mayApprove(meta) ? _takeBack(strings, desk, word) : null,
            done: (_) => onWritten(),
          ),
        Text(
          strings('legal.books.before.intro'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ],
    );
  }

  /// [isSaid] where the line over it says already how it stands.
  Widget _row(BuildContext context, Json month, {bool isSaid = false}) {
    final strings = Strings.of(context);
    final came = _came(strings, month);

    return EntryRow(
      name: _monthName(context, month['month']),
      about: came,
      state: isSaid || (came != null && month['state'] == 'booked')
          ? null
          : _news(_standing(strings, month)),
      goesOn: true,
      onTap: () => openPage<void>(
        context,
        MonthScreen(desk: desk, month: '${month['month']}', onWritten: onWritten),
      ),
    );
  }
}

/// The two readings of one year, how complete its books are and what they came to, under one choice of
/// the year: what is chosen in one of them holds for the other.
class BooksYear extends StatefulWidget {
  const BooksYear(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  @override
  State<BooksYear> createState() => _BooksYearState();
}

class _BooksYearState extends State<BooksYear> {
  int? _year;

  void _to(int year) => setState(() => _year = year);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (isNotOnOdoo(widget.desk.company))
        CompletePanel(widget.desk, onWritten: widget.onWritten, year: _year, onYear: _to),
      MonthsPanel(widget.desk, onWritten: widget.onWritten, year: _year, onYear: _to),
    ],
  );
}

/// One month: what came in and went out, who speaks for it, each entry somebody typed and the lines that
/// came in files. The months beside it are one press away.
class MonthScreen extends StatefulWidget {
  const MonthScreen({super.key, required this.desk, required this.month, required this.onWritten});

  final CompanyDesk desk;

  /// `2026-03`.
  final String month;
  final Future<void> Function() onWritten;

  @override
  State<MonthScreen> createState() => _MonthScreenState();
}

class _MonthScreenState extends State<MonthScreen> {
  late String _month = widget.month;

  CompanyDesk get desk => widget.desk;

  Future<(Json, Json)> _load() async {
    final month = _month;
    final year = await desk.record.bookMonths(year: int.parse(month.substring(0, 4)));
    // Its entries are asked for by whoever may read them. The rest of the page stands without them.
    final isClosed = mapOf(year['meta'])['why_no_entries'] != null;

    return (year, isClosed ? const <String, dynamic>{} : await desk.record.bookedIn(month));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final month = _month;

    return CompanyPage<(Json, Json)>(
      key: ValueKey(month),
      desk: desk,
      title: strings('legal.books.months.title'),
      load: _load,
      regions: (context, read) {
        final (year, booked) = read;
        final (months, meta) = (rowsOf(year['data']), mapOf(year['meta']));
        final here = months.where((one) => one['month'] == month).firstOrNull ?? const {};
        final state = '${here['state']}';
        final quiet = rowsOf(meta['quiet'])
            .where(
              (word) =>
                  '${word['from']}'.substring(0, 7).compareTo(month) <= 0 &&
                  '${word['to']}'.substring(0, 7).compareTo(month) >= 0,
            )
            .firstOrNull;
        final (entries, lines) = (rowsOf(booked['entries']), rowsOf(booked['lines']));
        Future<void> written(Object _) =>
            Future.wait([SectionedPage.refresh(context), widget.onWritten()]);
        final names = [for (final one in months) '${one['month']}']..sort();
        final closed = _closed(strings, meta);

        final acts = [
          if (_mayType(meta) && state != 'quiet')
            RecordAct.asking(
              strings('legal.books.entry.add'),
              () => EntrySheet(desk: desk, meta: meta, month: month),
              primary: state == 'unknown',
            ),
          if (_mayType(meta) && state == 'unknown')
            _sayQuiet(context, desk, [
              for (final one in months.reversed)
                if (one['state'] == 'unknown')
                  ('${one['month']}', _monthName(context, one['month']), null),
            ], from: month),
        ];
        final waits = state == 'unknown' && acts.isNotEmpty;
        Widget lead(Cuts? grip) => _MonthLead(
          here,
          name: _monthName(context, month),
          says: _came(strings, here),
          names: names,
          month: month,
          onGo: (to) => setState(() => _month = to),
          grip: grip,
        );
        Widget? beside(Cuts? grip) => switch (state) {
          'quiet' when quiet != null => _Quiet(
            quiet,
            grip: grip,
            act: _mayApprove(meta) ? _takeBack(strings, desk, quiet) : null,
            done: written,
          ),
          'unknown' || 'running' => Tile(
            rank: waits ? Rank.signal : Rank.usual,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  BesideGrip(grip, child: Headline(nameOf(strings, here['state_name']) ?? state)),
                  Text(
                    strings('legal.books.months.why.$state'),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                  if (acts.isNotEmpty) ActRow(acts, done: written),
                ],
              ),
            ),
          ),
          _ => null,
        };
        final hasBeside =
            state == 'unknown' || state == 'running' || (state == 'quiet' && quiet != null);
        final restsOn = isNotOnOdoo(desk.company);
        Widget evidence(Cuts? grip) => MonthEvidence(
          desk,
          month,
          grip: grip,
          isLimeFree: !waits,
          isToldAbove: state == 'unknown',
          onWritten: written,
        );
        final below = hasBeside
            ? (Cuts? grip) => beside(grip)!
            : restsOn
            ? evidence
            : null;
        final adds = hasBeside || acts.isEmpty ? null : ActRow(acts, done: written);
        final after = [
          if (hasBeside && restsOn) evidence(null),
          if (closed.isNotEmpty)
            StateLine([
              for (final words in closed) Caution(title: words, news: News.calm, isGrave: true),
            ]),
          if (entries.isNotEmpty)
            RowPanel(
              title: strings.plural('legal.books.lines', entries.length),
              foot: adds,
              children: [
                for (final entry in entries)
                  _TypedEntry(
                    entry,
                    act: mapOf(entry['may'])['reverse'] == true ? _reverse(context, entry) : null,
                    done: written,
                  ),
              ],
            ),
          if (lines.isNotEmpty)
            RowPanel(
              title: strings('legal.books.months.fromFiles'),
              about: countOf(booked['lines_in_all']) > lines.length
                  ? strings('legal.books.months.latest', {
                      'n': formatsOf(context).count(lines.length),
                      'all': formatsOf(context).count(countOf(booked['lines_in_all'])),
                    })
                  : null,
              foot: entries.isEmpty ? adds : null,
              children: [for (final line in lines) BookedLine(line)],
            ),
          if (entries.isEmpty && lines.isEmpty) ?adds,
        ];

        return Gripping.isFor(context)
            ? [Gripping(above: lead, below: below, beneath: after)]
            : [lead(null), ?below?.call(null), ...after];
      },
    );
  }

  /// Undoes an entry with a second one, which names it and says why.
  RecordAct _reverse(BuildContext context, Json entry) {
    final strings = Strings.of(context);
    final words = strings('legal.books.entry.reverse');
    final asks = [
      FormAsk.words('reason', strings('legal.shared.why'), required: true),
      FormAsk.day(
        'entry_date',
        strings('legal.shared.date'),
        hint: strings('legal.books.entry.reverseDay'),
        required: true,
        from: DateTime.tryParse('${entry['date']}'),
        to: Formats.toBusiness(DateTime.now()),
      ),
      _paper(context, desk),
    ];

    return RecordAct.asking(
      words,
      () => FormSheet(
        title: words,
        body: strings('legal.books.entry.reverseBody'),
        action: words,
        about: _calledIn(strings, entry),
        danger: true,
        held: {'entry_date': entry['date']},
        asks: (_) => asks,
        send: (said) => desk.record.reverseEntry(idOf(entry['id']), sendable(asks, said)),
      ),
      quiet: true,
    );
  }
}

/// Says that nothing was booked in one or more of the months nobody has spoken for.
RecordAct _sayQuiet(
  BuildContext context,
  CompanyDesk desk,
  List<(String, String, String?)> silent, {
  String? from,
}) {
  final strings = Strings.of(context);
  final words = strings('legal.books.months.quiet');
  List<FormAsk> asks(Json said) => [
    FormAsk.choice('from', strings('legal.books.months.first'), silent, required: true),
    FormAsk.choice('until', strings('legal.books.months.last'), [
      for (final one in silent)
        if (one.$1.compareTo('${said['from'] ?? ''}') >= 0) one,
    ], hint: strings('legal.books.months.lastHint')),
    _paper(context, desk),
    FormAsk.words(
      'source_note',
      strings('legal.record.source'),
      hint: strings('legal.books.entry.sourceHint'),
    ),
  ];

  return RecordAct.asking(
    words,
    () => FormSheet(
      title: words,
      body: strings('legal.books.months.quietBody'),
      action: words,
      held: {'from': ?from},
      asks: asks,
      // The last month stands on the first, so one before it is no answer.
      settle: (name, said) {
        if (name == 'from' && '${said['until'] ?? ''}'.compareTo('${said['from']}') < 0) {
          said['until'] = null;
        }
      },
      send: (said) => desk.record.nothingBooked(sendable(asks(said), said)),
    ),
    quiet: true,
  );
}

RecordAct _takeBack(Strings strings, CompanyDesk desk, Json word) {
  final words = strings('legal.books.months.takeBack');

  return RecordAct.asking(
    words,
    () => FormSheet(
      title: words,
      about: Formats(strings.locale.languageCode).range('${word['from']}', '${word['to']}'),
      body: strings('legal.books.months.takeBackBody'),
      action: words,
      danger: true,
      asks: (_) => [FormAsk.words('reason', strings('legal.shared.why'), required: true)],
      send: (said) => desk.record.withdrawBooks(idOf(word['id']), said['reason'] as String?),
    ),
    quiet: true,
  );
}

FormAsk _paper(BuildContext context, CompanyDesk desk) => Asking(
  context,
  desk.auth,
).paper(desk.id, name: 'evidence_document_id', label: Strings.of(context)('legal.record.paper'));

/// Writes one entry: the amount, the account it goes to and the one it comes from, then the day, what it
/// was for and what shows it. The two accounts are drawn over the questions as they are chosen. Or puts a
/// [draft] of one right.
class EntrySheet extends StatelessWidget {
  const EntrySheet({super.key, required this.desk, required this.meta, this.month, this.draft});

  final CompanyDesk desk;

  /// What the server says beside the months: the accounts booked to, their kinds, and the currency.
  final Json meta;
  final String? month;
  final Json? draft;

  static const _sides = ['debit', 'credit'];
  static const _another = 'another';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, desk.auth);
    final accounts = rowsOf(meta['accounts']);
    final all = countOf(meta['accounts_in_all']);
    final own = '${meta['currency'] ?? desk.company['functional_currency'] ?? ''}';
    final now = Formats.apiDate(DateTime.now());

    List<FormAsk> account(String side, Json said) {
      // What helps to choose is read until something is chosen.
      final hint = said['${side}_account'] == null
          ? strings('legal.books.entry.${side}Hint')
          : null;
      final isNew = accounts.isEmpty || (said['${side}_account'] as Choice?)?.$1 == _another;

      return [
        if (accounts.isNotEmpty)
          pickAsk(
            '${side}_account',
            strings('legal.books.entry.$side'),
            hint: hint,
            required: true,
            choices: [
              for (final (at, one) in accounts.indexed)
                (
                  '$at',
                  isolated([one['code'], one['name']].nonNulls.join(' ')),
                  nameOf(strings, one['type_name']),
                ),
            ],
            otherwise: (_another, strings('legal.books.entry.another'), null),
            leftOut: () => all > accounts.length
                ? strings('legal.books.entry.listed', {
                    'n': formatsOf(context).count(accounts.length),
                    'all': formatsOf(context).count(all),
                  })
                : null,
          ),
        if (isNew) ...[
          FormAsk.words(
            '${side}_name',
            strings('legal.books.entry.${side}Name'),
            hint: accounts.isEmpty ? hint : null,
            required: true,
          ),
          FormAsk.choice('${side}_type', strings('legal.books.entry.kind'), [
            for (final type in rowsOf(meta['account_types']))
              ('${type['key']}', nameOf(strings, type) ?? '', null),
          ], required: true),
          FormAsk.words('${side}_code', strings('legal.books.entry.code')),
        ],
      ];
    }

    // Whatever shows it, one of the two has to be there: with a paper chosen nothing else is asked for.
    List<FormAsk> rest(Json said) => [
      FormAsk.day(
        'entry_date',
        strings('legal.shared.date'),
        required: true,
        to: Formats.toBusiness(DateTime.now()),
      ),
      FormAsk.words('description', strings('legal.books.entry.what')),
      asking.paper(desk.id, name: 'evidence_document_id', label: strings('legal.record.paper')),
      FormAsk.words(
        'source_note',
        strings('legal.record.source'),
        hint: said['evidence_document_id'] == null ? strings('legal.books.entry.sourceHint') : null,
      ),
      FormAsk.words('reference', strings('legal.books.entry.number')),
    ];

    /// One picked from those used before is named to the server as it stands in the books.
    Json accountOf(String side, Json said) {
      final picked = int.tryParse('${(said['${side}_account'] as Choice?)?.$1}');
      if (picked == null) {
        return sendable([
          for (final ask in account(side, said))
            if (ask.name != '${side}_account') ask,
        ], said);
      }
      final one = accounts[picked];

      return {
        '${side}_name': one['name'] ?? one['code'],
        '${side}_type': one['type'],
        '${side}_code': ?one['code'],
      };
    }

    final when = [
      if (draft == null)
        FormAsk.choice('hand_in', strings('legal.books.entry.handIn'), [
          for (final one in const ['now', 'later'])
            (one, strings('legal.books.entry.hand_in.$one'), null),
        ], required: true),
    ];
    Future<Json> send(Json said) => draft == null
        ? desk.record.bookEntry(said)
        : desk.record.changeEntry(idOf(draft!['id']), said);

    return FormSheet(
      title: strings('legal.books.entry.${draft == null ? 'add' : 'change'}'),
      about: draft == null ? null : _calledIn(strings, draft!),
      follows: strings('legal.books.entry.addBody'),
      action: strings('legal.books.entry.book'),
      mayWait: draft == null ? const {'reference'} : const {},
      usual: const {'hand_in'},
      waitsUnder: strings('legal.books.entry.rest'),
      boxes: {
        'entry_date': 'entry_date',
        'say_what_it_rests_on': 'source_note',
        for (final side in _sides)
          for (final what in const ['name', 'type'])
            '${side}_$what': accounts.isEmpty ? '${side}_$what' : '${side}_account',
      },
      shows: (context, said) =>
          _EntryDrawn(debit: _accountSaid(said, 'debit'), credit: _accountSaid(said, 'credit')),
      held: draft == null
          ? {
              'entry_date': month == null || now.startsWith(month!) ? now : '$month-01',
              'hand_in': 'now',
            }
          : _heldBy(strings, draft!, accounts),
      asks: (said) => [
        amountAsk(
          strings,
          'amount',
          strings('legal.books.entry.amount'),
          currency: own,
          required: true,
        ),
        for (final side in _sides) ...account(side, said),
        ...rest(said),
        ...when,
      ],
      send: (said) => send({
        ...sendable(rest(said), said),
        ...amountOf(said, 'amount', 'currency'),
        // Left as it was, it goes back as it came.
        if (draft case final kept?
            when '${mapOf(said['amount'])['amount']}' == _inBox(kept['amount']))
          'amount': kept['amount'],
        for (final side in _sides) ...accountOf(side, said),
        if (said['again'] == true) 'again': true,
        if (draft == null) 'hand_in': said['hand_in'] == 'now',
      }),
      offer: (context, cause, again) => cause.problems.contains('already_here:again')
          ? OutlinedButton(
              onPressed: () => again(const {'again': true}),
              child: Text(strings('legal.books.entry.bookAgain'), textAlign: TextAlign.center),
            )
          : null,
    );
  }
}

/// The account chosen or typed for a side so far.
String? _accountSaid(Json said, String side) {
  final picked = said['${side}_account'] as Choice?;
  final name = picked == null || picked.$1 == EntrySheet._another
      ? '${said['${side}_name'] ?? ''}'.trim()
      : picked.$2;

  return name.isEmpty ? null : name;
}

/// The two accounts of an entry, and the way the amount goes between them: from credit to debit. A side
/// nobody has chosen yet is hatched. The questions under it say the same to whoever hears the sheet.
class _EntryDrawn extends StatelessWidget {
  const _EntryDrawn({required this.debit, required this.credit});

  final String? debit;
  final String? credit;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final corner = BorderRadius.circular(Corner.inner);
    Widget side(String key, String? account) => Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Text(
            strings('legal.books.$key'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          Expanded(
            child: account == null
                ? Hatched(
                    radius: corner,
                    child: const SizedBox(height: Space.seven),
                  )
                : DecoratedBox(
                    decoration: BoxDecoration(color: context.shades.bone, borderRadius: corner),
                    child: Padding(
                      padding: const EdgeInsets.all(Space.three),
                      child: Text(
                        account,
                        style: context.type.titleSmall?.copyWith(color: context.shades.onBone),
                        textDirection: directionOf(account),
                        textAlign: readersEdge(context),
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );

    return ExcludeSemantics(
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            side('debit', debit),
            Icon(Signs.back, size: 20, color: context.shades.text2),
            side('credit', credit),
          ],
        ),
      ),
    );
  }
}

/// A kept amount as the page writes it, without the places nothing stands in.
String _inBox(Object? kept) => switch ('${kept ?? ''}') {
  final amount when amount.contains('.') => amount.replaceFirst(RegExp(r'\.?0+$'), ''),
  final amount => amount,
};

/// What a draft says already, as the form is answered. An account that is not in the list any more is
/// typed again.
Json _heldBy(Strings strings, Json draft, List<Json> accounts) {
  final paper = mapOrNull(draft['document']);

  return {
    'entry_date': draft['date'],
    'amount': {'amount': _inBox(draft['amount']), 'currency': draft['currency']},
    for (final what in const ['description', 'reference', 'source_note'])
      if (draft[what] != null) what: draft[what],
    if (paper != null)
      'evidence_document_id': (
        '${paper['id']}',
        paperName(strings, paper) ?? strings('legal.record.paperWithheld'),
        null,
      ),
    for (final side in EntrySheet._sides) ..._accountHeld(side, mapOf(draft[side]), accounts),
  };
}

Json _accountHeld(String side, Json account, List<Json> accounts) {
  final type = mapOf(account['type'])['key'];
  final at = accounts.indexWhere(
    (one) =>
        one['code'] == account['code'] && one['name'] == account['name'] && one['type'] == type,
  );

  return at >= 0
      ? {
          '${side}_account': (
            '$at',
            isolated([account['code'], account['name']].nonNulls.join(' ')),
            null,
          ),
        }
      : {
          '${side}_account': (EntrySheet._another, '${account['name']}', null),
          '${side}_name': account['name'],
          '${side}_type': type,
          if (account['code'] != null) '${side}_code': account['code'],
        };
}

/// What came in over the line and what went out under it, with the months before and after one press away.
class _MonthLead extends StatelessWidget {
  const _MonthLead(
    this.here, {
    required this.name,
    required this.says,
    required this.names,
    required this.month,
    required this.onGo,
    this.grip,
  });

  final Json here;
  final String name;
  final String? says;

  /// The months there is a page for, the earliest first.
  final List<String> names;
  final String month;
  final ValueChanged<String> onGo;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final at = names.indexOf(month);
    final (before, after) = (
      at > 0 ? names[at - 1] : null,
      at >= 0 && at < names.length - 1 ? names[at + 1] : null,
    );
    final (income, expenses) = (Metric.from(here['income']), Metric.from(here['expenses']));
    final isBooked = here['income'] != null;
    final isDrawn = isBooked && (income.isAvailable || expenses.isAvailable);
    Decimal? amount(Metric one) => one.isAvailable ? Decimal.tryParse('${one.raw}') : null;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // Days run from left to right in both languages, and so do the two ways through them.
            Directionality(
              textDirection: TextDirection.ltr,
              child: Row(
                children: [
                  RoundAct(
                    Signs.back,
                    says: before == null
                        ? strings('legal.books.months.first')
                        : _monthName(context, before),
                    onPressed: before == null ? null : () => onGo(before),
                  ),
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: Text(
                        name,
                        style: context.type.headlineSmall,
                        textAlign: TextAlign.center,
                      ),
                    ),
                  ),
                  RoundAct(
                    Signs.onward,
                    says: after == null
                        ? strings('legal.books.months.last')
                        : _monthName(context, after),
                    onPressed: after == null ? null : () => onGo(after),
                  ),
                ],
              ),
            ),
            if (isDrawn) ...[
              Pillars(
                [
                  Pillar(strings('legal.books.months.in'), amount(income), (hues) => hues.violet),
                  Pillar(
                    strings('legal.books.months.out'),
                    amount(expenses),
                    (hues) => hues.coral,
                    isBelow: true,
                  ),
                ],
                says: says ?? '',
                unknown: strings('metric.unavailable'),
                measure: Measure(
                  currency: income.currency ?? expenses.currency,
                  decimals: income.decimals,
                ),
                high: 112,
              ),
              // The pillars round what they write. The sentence has every decimal.
              if (says != null)
                AboveGrip(
                  grip,
                  child: ExcludeSemantics(
                    child: Text(
                      says!,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
                ),
            ] else if (says != null)
              Text(says!, style: context.type.bodyMedium)
            else
              const _NothingBooked(),
          ],
        ),
      ),
    );
  }
}

/// The two pillars of a month nothing is known of: hatched, and without a figure.
class _NothingBooked extends StatelessWidget {
  const _NothingBooked();

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: 104,
      // The piece that waits grips into the other half.
      child: FractionallySizedBox(
        alignment: AlignmentDirectional.centerStart,
        widthFactor: 0.42,
        child: Row(
          spacing: Space.three,
          children: [
            for (final _ in const [0, 1])
              Expanded(
                child: Hatched(
                  radius: BorderRadius.circular(Corner.inner),
                  color: context.shades.text3,
                  child: const SizedBox.expand(),
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

String _sideOf(Json entry, String side) {
  final one = mapOf(entry[side]);

  return named([one['name'], one['code']].nonNulls.join(' '));
}

/// What an entry is called: by its own words, or by its two accounts.
String _calledIn(Strings strings, Json entry) => entry['description'] == null
    ? strings('legal.books.entry.between', {
        'debit': _sideOf(entry, 'debit'),
        'credit': _sideOf(entry, 'credit'),
      })
    : isolated('${entry['description']}');

/// One entry somebody typed. What it rests on, whose hands it went through and the way to undo it stand
/// under it.
class _TypedEntry extends StatelessWidget {
  const _TypedEntry(this.entry, {required this.act, required this.done});

  final Json entry;
  final RecordAct? act;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (reverses, reversedBy) = (mapOrNull(entry['reverses']), mapOrNull(entry['reversed_by']));
    String on(Object? day) => formats.date('$day');
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return FoldRow(
      name: _calledIn(strings, entry),
      about: entry['reference'] == null
          ? on(entry['date'])
          : strings('legal.books.entry.numbered', {
              'on': on(entry['date']),
              'number': named(entry['reference']),
            }),
      state: reversedBy == null && reverses == null
          ? null
          : NewsMark(
              strings('legal.books.entry.${reversedBy == null ? 'isReversal' : 'isReversed'}'),
            ),
      figureText: amountText(entry['amount'], entry['currency']),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          for (final line in [
            strings('legal.books.entry.sides', {
              'debit': _sideOf(entry, 'debit'),
              'credit': _sideOf(entry, 'credit'),
            }),
            if (reverses != null)
              strings('legal.books.entry.reverses', {
                'on': on(reverses['date']),
                'why': named(entry['reversal_reason']),
              }),
            if (reversedBy != null)
              strings('legal.books.entry.reversedBy', {'on': on(reversedBy['date'])}),
            for (final what in [
              entry['source_note'],
              paperName(strings, mapOrNull(entry['document'])),
            ])
              if (what != null) strings('legal.books.entry.restsOn', {'what': named(what)}),
            if (entry['before_the_rule'] == true)
              strings('legal.books.entry.by', {
                'who': named(entry['booked_by']),
                'on': dayIn(strings, entry['booked_at']),
              }),
          ])
            Text(line, style: small),
          for (final line in wayOf(context, entry)) WayLine(line),
          if (act != null) ActRow([act], done: done),
        ],
      ),
    );
  }
}

/// Who said that nothing was booked, and on what.
class _Quiet extends StatelessWidget {
  const _Quiet(this.word, {required this.act, required this.done, this.span, this.grip});

  final Json word;

  /// The days it is about, where it stands in a list of several and not on the page of its month.
  final String? span;
  final RecordAct? act;
  final Future<void> Function(Object answer) done;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = strings('legal.books.months.quiet');
    final known = [
      (strings('legal.record.source'), '${word['source_note'] ?? ''}'),
      (strings('legal.record.paper'), paperName(strings, mapOrNull(word['document'])) ?? ''),
      (
        strings('legal.books.months.saidBy'),
        strings('legal.record.byOn', {
          'who': named(word['said_by']),
          'on': dayIn(strings, word['said_at']),
        }),
      ),
    ].where((one) => one.$2.isNotEmpty).toList();

    final whole = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: Headline(span ?? quiet, about: span == null ? null : quiet)),
        Pairs([for (final (name, said) in known) (name, isolated(said))]),
        if (act != null) ActRow([act], done: done),
      ],
    );

    return span == null ? Tile(grip: grip, child: whole) : whole;
  }
}

/// Its months, what is on its way into its books, how far they are complete, what its entries come to and
/// its files, for whoever works in them or may see what they say. No
/// engagement opens the first two to somebody from outside.
List<Widget> booksOf(
  CompanyDesk desk, {
  required Future<void> Function() onWritten,
  bool isLimeFree = true,
}) => [
  if (desk.opensBooks) ...[
    if (!desk.auth.fromOutside) ...[
      // What waits for a person, then how far the books can be relied on, then what they hold.
      HandPanel(desk, onWritten: onWritten, isLimeFree: isLimeFree),
      BooksYear(desk, onWritten: onWritten),
      if (readsOwnEntries(desk.company)) StatementsPanel(desk),
    ],
    BooksPanel(desk, onWritten: onWritten),
    if (desk.givesBooks) BooksRightsPart(desk, onWritten: onWritten),
  ],
];
