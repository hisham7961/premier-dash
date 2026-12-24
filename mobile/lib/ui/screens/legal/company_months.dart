/// The books of a company that is not on Odoo, a month at a time, and the entries typed into them.
///
/// An entry counts once somebody else reviewed it and a third person approved it, and is never changed
/// after that: a mistake is reversed by a second one, and both stay to be read. A month in which nothing happened has no entry, so somebody can say
/// that too. Until then no figure takes it for nought. The web's `MonthsSection.vue`.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/legal_scope.dart' show isNotOnOdoo, readsOwnEntries;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_complete.dart';
import 'books_in_hand.dart';
import 'books_rights.dart';
import 'choosing.dart';
import 'common_asks.dart';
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

/// Every month of a year, with what each came to and which nobody has said anything about.
class MonthsPanel extends StatefulWidget {
  const MonthsPanel(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;

  /// Asks the page this stands on again, once something was booked.
  final Future<void> Function() onWritten;

  @override
  State<MonthsPanel> createState() => _MonthsPanelState();
}

class _MonthsPanelState extends State<MonthsPanel> {
  int? _year;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      key: ValueKey(_year),
      load: () => widget.desk.record.bookMonths(year: _year),
      panel: true,
      builder: (context, read) {
        final (months, meta) = (rowsOf(read['data']), mapOf(read['meta']));
        final (books, years) = (mapOf(meta['books']), listOf(meta['years']));

        // One read from Odoo has nothing to keep here, unless entries of its own were booked before.
        if (books['read_from'] == 'odoo' &&
            meta['has_entries'] != true &&
            listOf(meta['accounts']).isEmpty) {
          return _before(context, meta);
        }

        return Panel(
          title: strings('legal.books.months.title'),
          note: inLanguage(strings, books['said'], books['said_ar']),
          rows: [
            if (years.length > 1)
              PanelRow(
                children: [
                  ChoiceMenu<int>(
                    label: strings('legal.books.months.year'),
                    value: countOf(meta['year']),
                    choices: [for (final year in years) (countOf(year), '$year')],
                    onChanged: (year) => setState(() => _year = year),
                  ),
                ],
              ),
            for (final words in _closed(strings, meta)) SaidInstead(words),
            if (months.isEmpty && meta['why_no_months'] == null)
              SaidInstead(strings('legal.books.months.none')),
            for (final month in months) _row(context, month),
          ],
          foot: _mayType(meta)
              ? ActRow([
                  RecordAct.asking(
                    strings('legal.books.entry.add'),
                    () => EntrySheet(desk: widget.desk, meta: meta),
                    primary: true,
                  ),
                ], done: (_) => widget.onWritten())
              : null,
        );
      },
    );
  }

  /// Of books on Odoo, what somebody can still say is what came before them.
  Widget _before(BuildContext context, Json meta) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final (months, said) = (listOf(meta['before_books']), rowsOf(meta['quiet']));
    if (months.isEmpty && said.isEmpty) return const SizedBox.shrink();

    return Panel(
      title: strings('legal.books.before.title'),
      note: strings('legal.books.before.intro'),
      rows: [
        if (said.isEmpty) SaidInstead(strings('legal.books.before.none')),
        for (final word in said)
          PanelRow(
            children: [
              _Quiet(
                word,
                span: formatsOf(context).range('${word['from']}', '${word['to']}'),
                act: _mayApprove(meta) ? _takeBack(strings, desk, word) : null,
                done: (_) => widget.onWritten(),
              ),
            ],
          ),
      ],
      foot: _mayType(meta) && months.isNotEmpty
          ? ActRow([
              _sayQuiet(context, desk, [
                for (final one in months) ('$one', _monthName(context, one), null),
              ]),
            ], done: (_) => widget.onWritten())
          : null,
    );
  }

  Widget _row(BuildContext context, Json month) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      onTap: () => openPage<void>(
        context,
        MonthScreen(desk: widget.desk, month: '${month['month']}', onWritten: widget.onWritten),
      ),
      children: [
        FigureRow(
          start: Text(_monthName(context, month['month']), style: theme.textTheme.titleSmall),
          end: StandingChip(_standing(strings, month)),
        ),
        if (_came(strings, month) case final words?)
          ProseText(words, style: theme.textTheme.bodySmall),
      ],
    );
  }
}

/// One month: each entry somebody typed, the lines that came in files, and what can still be done.
class MonthScreen extends StatelessWidget {
  const MonthScreen({super.key, required this.desk, required this.month, required this.onWritten});

  final CompanyDesk desk;

  /// `2026-03`.
  final String month;
  final Future<void> Function() onWritten;

  Future<(Json, Json)> _load() async {
    final year = await desk.record.bookMonths(year: int.parse(month.substring(0, 4)));
    // Its entries are asked for by whoever may read them. The rest of the page stands without them.
    final isClosed = mapOf(year['meta'])['why_no_entries'] != null;

    return (year, isClosed ? const <String, dynamic>{} : await desk.record.bookedIn(month));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CompanyPage<(Json, Json)>(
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
            Future.wait([SectionedPage.refresh(context), onWritten()]);

        return [
          RecordHead(title: _monthName(context, month), lines: [_came(strings, here)]),
          if (_closed(strings, meta) case final closed when closed.isNotEmpty)
            NoteBox(tone: Urgency.info, lines: closed),
          if (state == 'quiet' && quiet != null)
            _Quiet(
              quiet,
              act: _mayApprove(meta) ? _takeBack(strings, desk, quiet) : null,
              done: written,
            )
          else if (const {'unknown', 'running'}.contains(state))
            NoteBox(
              tone: state == 'unknown' ? Urgency.warning : Urgency.info,
              lines: [strings('legal.books.months.why.$state')],
            ),
          if (entries.isNotEmpty)
            Panel(
              title: strings.plural('legal.books.lines', entries.length),
              rows: [
                for (final entry in entries)
                  _TypedEntry(
                    entry,
                    act: mapOf(entry['may'])['reverse'] == true ? _reverse(context, entry) : null,
                    done: written,
                  ),
              ],
            ),
          if (lines.isNotEmpty)
            Panel(
              title: strings('legal.books.months.fromFiles'),
              note: countOf(booked['lines_in_all']) > lines.length
                  ? strings('legal.books.months.latest', {
                      'n': formatsOf(context).count(lines.length),
                      'all': formatsOf(context).count(countOf(booked['lines_in_all'])),
                    })
                  : null,
              rows: [for (final line in lines) BookedLine(line)],
            ),
          if (_mayType(meta) && state != 'quiet')
            ActRow([
              RecordAct.asking(
                strings('legal.books.entry.add'),
                () => EntrySheet(desk: desk, meta: meta, month: month),
                primary: true,
              ),
              if (state == 'unknown')
                _sayQuiet(context, desk, [
                  for (final one in months.reversed)
                    if (one['state'] == 'unknown')
                      ('${one['month']}', _monthName(context, one['month']), null),
                ], from: month),
            ], done: written),
          if (isNotOnOdoo(desk.company)) MonthEvidence(desk, month, onWritten: written),
        ];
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

/// Writes one entry: an amount on a day, to one account and from another, with what shows it. Or puts a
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
      final hint = strings('legal.books.entry.${side}Hint');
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

    final first = [
      FormAsk.day(
        'entry_date',
        strings('legal.shared.date'),
        required: true,
        to: Formats.toBusiness(DateTime.now()),
      ),
    ];
    final last = [
      FormAsk.words('description', strings('legal.books.entry.what')),
      FormAsk.words('reference', strings('legal.books.entry.number')),
      asking.paper(desk.id, name: 'evidence_document_id', label: strings('legal.record.paper')),
      FormAsk.words(
        'source_note',
        strings('legal.record.source'),
        hint: strings('legal.books.entry.sourceHint'),
      ),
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
      body: strings('legal.books.entry.addBody'),
      action: strings('legal.books.entry.book'),
      held: draft == null
          ? {
              'entry_date': month == null || now.startsWith(month!) ? now : '$month-01',
              'hand_in': 'now',
            }
          : _heldBy(strings, draft!, accounts),
      asks: (said) => [
        ...first,
        amountAsk(
          strings,
          'amount',
          strings('legal.books.entry.amount'),
          currency: own,
          required: true,
        ),
        for (final side in _sides) ...account(side, said),
        ...last,
        ...when,
      ],
      send: (said) => send({
        ...sendable([...first, ...last], said),
        ...amountOf(said, 'amount', 'currency'),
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

/// What a draft says already, as the form is answered. An account that is not in the list any more is
/// typed again.
Json _heldBy(Strings strings, Json draft, List<Json> accounts) {
  final paper = mapOrNull(draft['document']);

  return {
    'entry_date': draft['date'],
    'amount': {'amount': draft['amount'], 'currency': draft['currency']},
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

/// One entry somebody typed: its accounts, what it rests on, and the entry that undid it.
class _TypedEntry extends StatelessWidget {
  const _TypedEntry(this.entry, {required this.act, required this.done});

  final Json entry;
  final RecordAct? act;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final (reverses, reversedBy) = (mapOrNull(entry['reverses']), mapOrNull(entry['reversed_by']));
    String on(Object? day) => formats.date('$day');
    String account(String side) {
      final one = mapOf(entry[side]);

      return named([one['name'], one['code']].nonNulls.join(' '));
    }

    final sides = {'debit': account('debit'), 'credit': account('credit')};

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            entry['description'] == null
                ? strings('legal.books.entry.between', sides)
                : isolated('${entry['description']}'),
            style: theme.textTheme.titleSmall,
          ),
          end: Text(
            amountText(entry['amount'], entry['currency']) ?? '',
            style: theme.textTheme.bodyLarge,
          ),
        ),
        if (reversedBy != null || reverses != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StandingChip((
              label: strings(
                'legal.books.entry.${reversedBy == null ? 'isReversal' : 'isReversed'}',
              ),
              mark: Mark.none,
            )),
          ),
        for (final line in [
          strings('legal.books.entry.sides', sides),
          if (entry['reference'] case final number?)
            strings('legal.books.entry.numbered', {
              'on': on(entry['date']),
              'number': named(number),
            })
          else
            on(entry['date']),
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
          ProseText(line, style: theme.textTheme.bodySmall),
        for (final line in wayOf(context, entry)) WayLine(line),
        if (act != null) ActRow([act], done: done),
      ],
    );
  }
}

/// Who said that nothing was booked, and on what.
class _Quiet extends StatelessWidget {
  const _Quiet(this.word, {required this.act, required this.done, this.span});

  final Json word;

  /// The days it is about, where it stands in a list of several and not on the page of its month.
  final String? span;
  final RecordAct? act;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final whole = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (span case final days?) Text(days, style: Theme.of(context).textTheme.titleSmall),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StandingChip((label: strings('legal.books.months.quiet'), mark: Mark.none)),
        ),
        const SizedBox(height: 6),
        for (final (label, value) in [
          (
            strings('legal.books.months.saidBy'),
            strings('legal.record.byOn', {
              'who': named(word['said_by']),
              'on': dayIn(strings, word['said_at']),
            }),
          ),
          (strings('legal.record.source'), word['source_note'] as String?),
          (strings('legal.record.paper'), paperName(strings, mapOrNull(word['document']))),
        ])
          if (value != null && value.isNotEmpty) Fact(label, isolated(value)),
        if (act != null) ...[
          const SizedBox(height: 8),
          ActRow([act], done: done),
        ],
      ],
    );

    return span == null ? SectionCard(child: whole) : whole;
  }
}

/// Its months, what is on its way into its books, how far they are complete, what its entries come to and
/// its files, for whoever works in them or may see what they say. No
/// engagement opens the first two to somebody from outside.
List<Widget> booksOf(CompanyDesk desk, {required Future<void> Function() onWritten}) => [
  if (desk.opensBooks) ...[
    if (!desk.auth.fromOutside) ...[
      // What waits for a person, then how far the books can be relied on, then what they hold.
      HandPanel(desk, onWritten: onWritten),
      if (isNotOnOdoo(desk.company)) CompletePanel(desk, onWritten: onWritten),
      MonthsPanel(desk, onWritten: onWritten),
      if (readsOwnEntries(desk.company)) StatementsPanel(desk),
    ],
    BooksPanel(desk, onWritten: onWritten),
    if (desk.givesBooks) BooksRightsPart(desk, onWritten: onWritten),
  ],
];
