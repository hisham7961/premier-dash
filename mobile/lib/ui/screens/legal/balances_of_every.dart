/// What each company the reader may open owes on each tax for one filing period: a line a tax, in the
/// currency of the books it is kept in, opening that company's ledger on those books.
///
/// No line is added to another. They are owed by different companies to different authorities, and
/// some are in different currencies.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/legal_scope.dart' show ownBooks;
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'each_company.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList;
import 'signing_pieces.dart' show daysAway;
import 'tax_pieces.dart';

class BalancesOfEvery extends StatelessWidget {
  const BalancesOfEvery(
    this.answer, {
    super.key,
    required this.desk,
    required this.chosen,
    required this.page,
    required this.kindOf,
    required this.ledger,
  });

  final Json answer;
  final TaxDesk desk;

  /// The day chosen for the center, where one was.
  final String? chosen;
  final Future<Json> Function(int page) page;

  /// Whether a tax is on record, estimated or settled, in words.
  final Widget? Function(Strings strings, TaxBalance balance) kindOf;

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
      strings('legal.taxLedger.each.oneByOne'),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final companies = rowsOf(meta['companies']);
    String said(String key) => strings('legal.taxLedger.each.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_on(context, companies) case final day?) ProseText(day),
        EachCompany(
          meta,
          desk: desk.desk,
          figures: [
            (label: said('owed'), count: (counts) => counts['owed'], tone: Urgency.warning),
            (label: said('late'), count: (counts) => counts['late'], tone: Urgency.danger),
            (label: said('notKnown'), count: (counts) => counts['not_known'], tone: null),
          ],
        ),
        PagedList(
          title: strings('legal.taxLedger.balances.title'),
          first: answer,
          page: page,
          row: (row) => _line(
            context,
            TaxBalance(row),
            isToday: !companies.any(
              (company) =>
                  company['legal_entity_id'] == row['legal_entity_id'] &&
                  mapOf(company['counts'])['as_of'] != null,
            ),
          ),
          none: said('none'),
          notes: [said('note'), ..._notes(context, companies)],
        ),
      ],
    );
  }

  /// [isToday] unless it is read as it stood on a day that is over, from which nothing is counted.
  Widget _line(BuildContext context, TaxBalance one, {required bool isToday}) {
    final strings = Strings.of(context);
    final books = mapOf(one.row['company']);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final left = one.owes && isToday ? one.dueOn : null;

    return PanelRow(
      onTap: () => desk.desk.openUnder(
        context,
        one.row,
        (_) => ledger(),
        title: strings('legal.taxLedger.title'),
        booksOf: books['id'] == null ? ownBooks : idOf(books['id']),
      ),
      children: [
        ProseText(taxAndPlace(strings, one.row), style: Theme.of(context).textTheme.titleMedium),
        WhoseLine(
          together(strings, [
            companyOf(strings, one.row),
            if (books['name'] != one.row['legal_entity']) named(nameOf(strings, books)),
          ]),
        ),
        if (kindOf(strings, one) case final kind?)
          Align(alignment: AlignmentDirectional.centerStart, child: kind),
        if (one.dueOn case final due?)
          Fact(
            said('dueOn'),
            formatsOf(context).date(due),
            note: left == null ? null : daysAway(strings, left).text,
            tone: left == null ? null : daysAway(strings, left).tone,
          )
        else
          Fact(said('dueOn'), said('noDay'), quiet: true),
        AmountLine(said('due'), one.due),
        AmountLine(said('paid'), one.paid, instead: said('nonePaid')),
        AmountLine(said('outstanding'), one.outstanding, strong: one.owes),
      ],
    );
  }
}
