/// What each company the reader may open owes on each tax for one filing period: a line a tax, in the
/// currency of the books it is kept in, opening that company's ledger on those books.
///
/// No line is added to another. They are owed by different companies to different authorities, and
/// some are in different currencies.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'area_pieces.dart';
import '../../../state/legal_scope.dart' show ownBooks;
import 'common_asks.dart' show today;
import 'each_company.dart';
import 'risk_words.dart' show amountIn;
import 'searched_list.dart' show PagedRows;
import 'signing_pieces.dart' show daysAway;
import 'tax_in_ledger.dart' show kindInWords;
import 'tax_pieces.dart';

class BalancesOfEvery extends StatelessWidget {
  const BalancesOfEvery(
    this.answer, {
    super.key,
    required this.desk,
    required this.chosen,
    required this.page,
    required this.ledger,
  });

  final Json answer;
  final TaxDesk desk;

  /// The day chosen for the center, where one was.
  final String? chosen;
  final Future<Json> Function(int page) page;

  /// The page about the ledger of one company.
  final Widget Function() ledger;

  /// The day it is read on, in words. A company whose day it still is there is read as it stands now.
  String? _on(BuildContext context, List<Json> companies) {
    if (chosen == null) return null;
    final strings = Strings.of(context);
    final past = companies.any((company) => mapOf(company['counts'])['as_of'] != null);

    return past
        ? strings('legal.taxLedger.asOf.title', {'on': isolated(formatsOf(context).date(chosen!))})
        : strings('legal.taxLedger.asOf.notYet');
  }

  /// The companies some of whose answer is missing, or whose register was put to rest.
  List<String> _notes(BuildContext context, List<Json> companies) {
    final strings = Strings.of(context);

    return [
      for (final (words, which) in <(String, bool Function(Json))>[
        ('booksClosed', (counts) => (counts['books_closed'] as num? ?? 0) > 0),
        ('noBooks', (counts) => counts['books'] == 0 && counts['books_closed'] == 0),
        ('off', (counts) => counts['register_is_on'] == false),
      ])
        if ([
              for (final company in companies)
                if (which(mapOf(company['counts']))) companyOf(strings, company),
            ]
            case final names when names.isNotEmpty)
          strings('legal.taxLedger.each.$words', {'companies': formatsOf(context).list(names)}),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final companies = rowsOf(meta['companies']);
    String said(String key) => strings('legal.taxLedger.each.$key');

    final rows = [for (final row in rowsOf(answer['data'])) TaxBalance(row)];
    // The day that comes first of all that is left to pay, whichever company it is of.
    final next = TaxBalance.withFirstDay([
      for (final one in rows)
        if (one.owes) one,
    ]);

    final someOwe = companies.any((company) => (mapOf(company['counts'])['owed'] as num? ?? 0) > 0);
    final CompanyFigure notKnown = (
      label: said('notKnown'),
      count: (counts) => counts['not_known'],
      tone: null,
    );
    // The kind of liability all of them are is said once over them.
    final kinds = {for (final one in rows) kindInWords(strings, one)};
    final usual = kinds.length == 1 ? kinds.first : null;

    // What is left of none of them is said once over them, and on its own row where others have a figure.
    final isNoneKnown = rows.isNotEmpty && !rows.any((one) => _isKnown(one.outstanding));

    return Sides([
      if (_on(context, companies) case final day?)
        StateLine([Caution(title: day, news: News.calm)]),
      ...gripped(
        context,
        above: (grip) => EachCompany(
          meta,
          desk: desk.desk,
          below: grip,
          saysNoughts: true,
          isFirstUnknown: !someOwe,
          figures: [
            // Where nobody is known to owe anything, how many are not known is the count that says
            // something, and a nought before it would read as nothing owed.
            if (!someOwe) notKnown,
            (label: said('owed'), count: (counts) => counts['owed'], tone: Urgency.warning),
            (label: said('late'), count: (counts) => counts['late'], tone: Urgency.danger),
            if (someOwe) notKnown,
          ],
        ),
        below: next == null
            ? null
            : (grip) => _next(context, next, grip, _isToday(companies, next)),
      ),
      Aside(
        PagedRows(
          first: answer,
          page: page,
          empty: RowPanel(
            title: strings('legal.taxLedger.balances.title'),
            children: [
              SmallWords([said('none'), ..._notes(context, companies)]),
            ],
          ),
          frame: (_, list) => RowPanel(
            title: strings('legal.taxLedger.balances.title'),
            about: [
              said('note'),
              ?usual,
              if (isNoneKnown)
                '${strings('legal.taxLedger.balances.outstanding')}: ${strings('legal.frame.notCounted')}.',
            ].join(' '),
            // Whose taxes are not in this list is said where the list ends.
            children: [list, SmallWords(_notes(context, companies))],
          ),
          row: (row) => _line(
            context,
            TaxBalance(row),
            isToday: _isToday(companies, TaxBalance(row)),
            usual: usual,
            saysUnknown: !isNoneKnown,
          ),
        ),
      ),
      ExplainNotes([said('oneByOne')]),
    ]);
  }

  /// Unless its company is read as it stood on a day that is over, from which nothing is counted.
  bool _isToday(List<Json> companies, TaxBalance one) => !companies.any(
    (company) =>
        company['legal_entity_id'] == one.row['legal_entity_id'] &&
        mapOf(company['counts'])['as_of'] != null,
  );

  static bool _isKnown(Metric figure) => figure.isAvailable || figure.isRange;

  /// The ledger of the company a tax is of.
  void _open(BuildContext context, TaxBalance one) {
    final books = mapOf(one.row['company']);

    desk.desk.openUnder(
      context,
      one.row,
      (_) => ledger(),
      title: Strings.of(context)('legal.taxLedger.title'),
      booksOf: books['id'] == null ? ownBooks : idOf(books['id']),
    );
  }

  String _whose(Strings strings, TaxBalance one) {
    final books = mapOf(one.row['company']);

    return together(strings, [
      companyOf(strings, one.row),
      if (books['name'] != one.row['legal_entity']) named(nameOf(strings, books)),
    ]);
  }

  /// What has to be paid first over all of them: the day, how much, and whose it is.
  Widget _next(BuildContext context, TaxBalance one, Cuts? grip, bool isToday) {
    final strings = Strings.of(context);
    final due = one.dueOn!;

    return Tile(
      block: (hues) => one.lateOn(today) && isToday ? hues.coral : hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: NameText(taxAndPlace(strings, one.row), style: context.type.titleMedium),
            ),
            Text(isolated(formatsOf(context).date(due)), style: FigureSize.head.words(context)),
            SmallWords([if (isToday) daysAway(strings, due).text]),
            EntryRow(
              name: _whose(strings, one),
              figure: Figure(one.outstanding),
              goesOn: true,
              onTap: () => _open(context, one),
            ),
          ],
        ),
      ),
    );
  }

  Widget _line(
    BuildContext context,
    TaxBalance one, {
    required bool isToday,
    required String? usual,
    required bool saysUnknown,
  }) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final due = one.dueOn;
    final isLate = isToday && one.lateOn(today);
    final left = one.outstanding;

    return EntryRow(
      name: taxAndPlace(strings, one.row),
      about: together(strings, [
        _whose(strings, one),
        if (due == null)
          said('noDay')
        else ...[
          isolated(formatsOf(context).date(due)),
          if (one.owes && isToday) amidLine(daysAway(strings, due).text),
        ],
      ]),
      state: isLate ? NewsMark(strings('legal.taxLedger.each.late'), news: News.critical) : null,
      figure: _isKnown(left) ? Figure(left) : null,
      figureText: saysUnknown && !_isKnown(left) ? strings('legal.frame.notCounted') : null,
      beneath: SmallWords([
        if (kindInWords(strings, one) case final kind when kind != usual) kind,
        if (one.due.isAvailable)
          '${said('due')}: ${isolated(amountIn(strings, one.due))}. '
              '${said('paid')}: ${one.paid.isAvailable ? isolated(amountIn(strings, one.paid)) : said('nonePaid')}.',
      ]),
      goesOn: true,
      onTap: () => _open(context, one),
    );
  }
}
