/// What every page about a group of companies is made of on a handset: the group and what its reader
/// may do there, the frame a page stands in, why something cannot be there yet, and the small words
/// and marks they share.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/money.dart';
import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/signs.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart' show RowTile, StateChip;
import '../legal/legal_modules.dart';
import '../legal/market_pieces.dart' show NothingYet, openAndReturn, recorded;
import '../legal/paper_pieces.dart' show ActRow, RecordAct;
import '../legal/searched_list.dart' show PagedRows;
import '../record_detail_screens.dart';
import 'group_links.dart';
import 'report_screen.dart';

/// Which group a page is about and what its reader may do there, handed on to every page opened from
/// it.
class GroupDesk {
  const GroupDesk({required this.auth, required this.filters, required this.id, this.known});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// What the server said of it. Null where a link named the group and nobody has asked yet.
  final Json? known;

  GroupDesk having(Json group) => GroupDesk(auth: auth, filters: filters, id: id, known: group);

  GroupRepository get repository => GroupRepository(auth.api, id);

  Json get group => known ?? const {};
  Json get may => mapOf(group['may']);

  /// Those of its companies this reader holds.
  List<Json> get companies => rowsOf(group['companies']);
  bool get holdsAll => group['holds_all'] == true;
  bool get isPutAway => group['archived_at'] != null;
  bool get seesFigures => may['see_figures'] == true;

  /// What was put away is read, and no longer written.
  bool get prepares => may['prepare'] == true && !isPutAway;

  bool opens(GroupPart part) => opensPart(group, part);

  String nameIn(Strings strings) => nameOf(strings, group) ?? '';

  /// The permissions an amount of the group takes and this reader does not have, by name.
  String keysLacking(BuildContext context) {
    final strings = Strings.of(context);

    return strings('consolidation.overview.noFiguresBody', {
      'keys': formatsOf(context)
          .list([for (final key in rowsOf(may['lacks'])) named(nameOf(strings, key))]),
    });
  }
}

/// What was asked for, or why there is none: no such thing for this reader, or nothing behind it, of
/// which the server says why. Asking again would find nothing either, so neither is a failure.
typedef Found = ({Json? it, ApiException? why});

Future<Found> found(Future<Json> asked) async {
  try {
    return (it: await asked, why: null);
  } on ApiException catch (cause) {
    if (cause.status == 404 || cause.status == 422) return (it: null, why: cause);
    rethrow;
  }
}

class NotThere extends StatelessWidget {
  const NotThere(this.title, this.body, {super.key, this.state = LoadState.empty});

  final String title;
  final String body;
  final LoadState state;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 28),
    child: StateBlock(state: state, title: title, body: body),
  );
}

/// The frame of a page about one group.
///
/// Opened from another of its pages it has the group in hand and draws at once. Opened by a link it
/// has only the number, and asks first.
class GroupPage extends StatelessWidget {
  const GroupPage({
    super.key,
    required this.desk,
    required this.title,
    required this.regions,
    this.figures = false,
    this.whole = false,
    this.page,
    this.bar,
  });

  final GroupDesk desk;

  /// The kind of page. A name does not fit in a bar, and heads the page.
  final String title;
  final List<Widget> Function(BuildContext context, GroupDesk desk) regions;

  /// The page states amounts, which takes every permission a balance sheet does.
  final bool figures;

  /// The page is about the whole group, and means nothing to whoever holds a part of it.
  final bool whole;

  /// Asks the page again from outside of it, which its [bar] is.
  final GlobalKey<SectionedPageState>? page;

  /// Kept within reach of a thumb while the page scrolls.
  final Widget? bar;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(title)),
      bottomNavigationBar: bar,
      body: SectionedPage(
        key: page,
        child: AsyncSection<Found>(
          initial: desk.known == null ? null : (it: desk.known, why: null),
          load: () => found(desk.repository.group()),
          rows: 5,
          builder: (context, read) {
            final group = read.it;
            if (group == null) {
              return NotThere(
                strings('consolidation.noGroup'),
                strings('consolidation.noGroupBody'),
              );
            }

            final here = desk.having(group);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (here.isPutAway)
                  NoteBox(
                    tone: Urgency.info,
                    title: strings('consolidation.putAway'),
                    lines: [strings('consolidation.putAwayBody')],
                  ),
                if (figures && !here.seesFigures)
                  NotThere(
                    strings('consolidation.overview.noFigures'),
                    here.keysLacking(context),
                    state: LoadState.forbidden,
                  )
                else if (whole && !here.holdsAll)
                  NotThere(
                    here.nameIn(strings),
                    strings('consolidation.forWholeOnly'),
                    state: LoadState.forbidden,
                  )
                else
                  ...regions(context, here),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// A record of the group inside its page: what it answered, or that there is nothing here.
class GroupRecord extends StatelessWidget {
  const GroupRecord({
    super.key,
    required this.load,
    required this.regions,
    this.none,
    this.rows = 5,
  });

  final Future<Json> Function() load;
  final List<Widget> Function(BuildContext context, Json answer) regions;

  /// Said over the server's own reason where it answers that there is nothing to show.
  final String? none;
  final int rows;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Found>(
      load: () => found(load()),
      rows: rows,
      builder: (context, read) => switch (read) {
        (it: final answer?, why: _) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: regions(context, answer),
        ),
        (it: _, why: final cause?) when cause.status == 422 => NotThere(
          none ?? strings('consolidation.notHere'),
          refusalsOf(strings, cause).firstOrNull ?? '',
        ),
        _ => NotThere(strings('consolidation.notHere'), strings('consolidation.notHereBody')),
      },
    );
  }
}

/// Says what was done, in the words the act answered with where it has any, and asks the page's
/// questions again.
Future<void> settled(BuildContext context, Object? answer) async {
  if (answer case final String words) sayDone(context, words);
  await SectionedPage.refresh(context);
}

/// Asks on a sheet, and then says and shows what came of it.
Future<void> askAndSettle(BuildContext context, Widget sheet) async {
  final answer = await showSheet<Object>(context, sheet);
  if (answer != null && context.mounted) await settled(context, answer);
}

/// What may be done about what is on the page. Each act answers with the words that say it was done.
class GroupActs extends StatelessWidget {
  const GroupActs(this.acts, {super.key, this.fill = false, this.done});

  final List<RecordAct?> acts;
  final bool fill;
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) =>
      ActRow(acts, fill: fill, done: done ?? (answer) => settled(context, answer));
}

/// A list of the group: its rows under hairlines, or why there are none.
class GroupRows extends StatelessWidget {
  const GroupRows({super.key, required this.rows, required this.empty});

  final List<Widget> rows;
  final String empty;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, row) in rows.indexed) ...[if (index > 0) const Divider(), row],
        if (rows.isEmpty) NothingYet(empty),
      ],
    ),
  );
}

/// Rows that arrived with the page and the pages after them on request, under how many there are or
/// what they come to.
class PagedCard extends StatelessWidget {
  const PagedCard({
    super.key,
    required this.first,
    required this.page,
    required this.row,
    required this.empty,
    this.title,
    this.head = const [],
    this.foot,
  });

  /// The first page as it was answered: `data` and `meta`.
  final Json first;
  final Future<Json> Function(int page) page;
  final Widget Function(Json row) row;
  final String empty;

  /// Left out, it says how many are on record.
  final String? title;

  /// What the list is narrowed by.
  final List<Widget> head;

  /// Beneath the last row.
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              // A field's name stands on its top edge, so each keeps clear of what is over it.
              spacing: MediaQuery.textScalerOf(context).scale(14),
              children: [
                if (title case final words?)
                  Semantics(header: true, child: ProseText(words, style: theme.titleMedium))
                else
                  Text(
                    recorded(strings, countOf(mapOf(first['meta'])['total'])),
                    style: theme.bodySmall,
                  ),
                ...head,
              ],
            ),
          ),
          PagedRows(
            first: first,
            page: page,
            row: row,
            empty: ProseText(empty, style: theme.bodyMedium),
          ),
          if (foot case final last?) ...[const Divider(), last],
        ],
      ),
    );
  }
}

/// An amount after what it is of: in two words where there is none, and why stands once on the page.
class AmountRow extends StatelessWidget {
  const AmountRow(
    this.label,
    this.metric, {
    super.key,
    this.note,
    this.tone,
    this.signed = false,
    this.small = false,
  });

  final String label;
  final Metric metric;
  final String? note;
  final Color? tone;
  final bool signed;

  /// Beneath the amount it is a part of.
  final bool small;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final style = small ? theme.bodySmall : theme.bodyMedium;

    return Padding(
      padding: EdgeInsets.symmetric(vertical: small ? 0 : 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: ProseText(label, style: style),
            end: MetricText(
              metric,
              signed: signed,
              style: tone == null
                  ? style
                  : style?.copyWith(color: tone, fontWeight: FontWeight.w500),
            ),
          ),
          if (note case final words?) ProseText(words, style: theme.bodySmall),
        ],
      ),
    );
  }
}

/// What a group is called, in either language. It has one name at least.
List<FormAsk> nameAsks(Strings strings) => [
  FormAsk.words('name', strings('consolidation.groups.name'), required: true),
  FormAsk.words(
    'name_ar',
    strings('consolidation.groups.nameArabic'),
    hint: strings('consolidation.groups.nameArabicHint'),
  ),
];

/// How much of the group this reader holds.
String partOf(BuildContext context, Json group) {
  final strings = Strings.of(context);
  final count = formatsOf(context).count(rowsOf(group['companies']).length);

  return strings.plural('consolidation.partOfIt', countOf(group['company_count']), {
    'held': strings.isArabic ? isolated(count) : count,
  });
}

/// Opens an invoice in the books it is in. Its page answers for the companies in view, so where
/// those books are another company's, that one comes into view first and the page says so.
void openInvoice(BuildContext context, GroupDesk desk, Json document, {Json? of}) {
  final shown = desk.filters.bringIntoView([if (of case final company?) idOf(company['id'])]);
  if (shown != null) {
    sayDone(
      context,
      Strings.of(context)('notifications.nowShowing', {'company': named(shown.displayName)}),
    );
  }

  openPage<void>(
    context,
    RecordDetailScreen.invoice(
      auth: desk.auth,
      id: idOf(document['invoice_id'] ?? document['id']),
      title: '${document['name'] ?? document['entry'] ?? ''}',
      filters: desk.filters,
    ),
  );
}

// ─── Why something is not there yet ───

/// Each reason once, on a row of its own, which opens the page where it is settled where this reader
/// can open that page.
class Reasons extends StatelessWidget {
  const Reasons(this.desk, this.reasons, {super.key});

  final GroupDesk desk;
  final List<Json> reasons;

  (String, Widget)? _settledOn(Strings strings, Json reason) {
    // The end of a company's financial year is on the legal record, a page of the center.
    if (reason['code'] == 'year_end_not_known') {
      return desk.auth.opensPage(LegalModule.entities.page)
          ? (
              strings('consolidation.toEntities'),
              LegalModule.entities.screen(desk.auth, desk.filters),
            )
          : null;
    }

    return switch (settledOn(reason)) {
      final part? when desk.opens(part) => (
        strings('consolidation.tabs.${part.name}'),
        groupPart(desk, part, list: listedUnder(reason)),
      ),
      _ => null,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, reason) in onceEach(reasons).indexed) ...[
          if (index > 0) const Divider(),
          switch (_settledOn(strings, reason)) {
            (final where, final page) => Semantics(
              button: true,
              child: InkWell(
                onTap: () => openAndReturn(context, page),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 9),
                  child: Row(
                    spacing: 6,
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 2,
                          children: [
                            ProseText(said(strings, reason), style: theme.bodyMedium),
                            Text(
                              where,
                              style: theme.bodySmall?.copyWith(
                                color: colors.brand,
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Icon(Signs.onward, size: 20, color: colors.subtle),
                    ],
                  ),
                ),
              ),
            ),
            null => Padding(
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: ProseText(said(strings, reason), style: theme.bodyMedium),
            ),
          },
        ],
      ],
    );
  }
}

// ─── Small words and marks ───

/// A share as it was written, in per cent already: `80` is 80%.
String percentIn(Object? share) => figureRun('${Decimal.tryParse(share) ?? share}', percent: true);

/// A rate with every place it has. Cut to three it would be another rate.
String rateIn(Object? rate) => isolateFigure('$rate');

/// An amount inside a sentence: kept whole, and in words where there is none.
String amountIn(Strings strings, Object? figure) {
  final metric = Metric.from(figure);
  final amount = metric.isAvailable ? metric.decimal : null;

  return amount == null
      ? strings('metric.unavailable')
      : figureRun(
          const MoneyFormat().format(amount, decimals: metric.displayDecimals),
          currency: metric.currency,
        );
}

/// An account by its code and its name, as the books of its company have them.
String accountIn(Json account) => [
  if (account['code'] case final code?) isolateFigure('$code'),
  if (account['name'] case final name?) named(name),
].join(' ');

/// Which report this is part of: its kind, and over which days.
String ofReport(BuildContext context, Object? report) {
  final strings = Strings.of(context);
  final period = mapOf(mapOf(report)['period']);

  return together(strings, [
    said(strings, mapOf(report)['kind']),
    if (formatsOf(context).range('${period['from']}', '${period['to']}') case final days?)
      isolated(days),
  ]);
}

/// Who did something and when, as `consolidation.paper.byOn` says it.
String byOn(BuildContext context, Object? name, Object? at) {
  final strings = Strings.of(context);

  return strings('consolidation.paper.byOn', {
    'name': name == null ? strings('consolidation.paper.somebody') : named(name),
    'on': isolated(formatsOf(context).date('$at')),
  });
}

class StatusOf extends StatelessWidget {
  const StatusOf(this.status, {super.key});

  final Object? status;

  @override
  Widget build(BuildContext context) =>
      StateChip(said(Strings.of(context), status), signalOf(status));
}

List<Widget> standingChips(Strings strings, Json report) => [
  for (final (words, signal) in standingOf(strings, report)) StateChip(words, signal),
];

/// One report in a list: what it is, over which days and of what, how it stands, and who asked.
class ReportTile extends StatelessWidget {
  const ReportTile(this.desk, this.report, {super.key});

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final period = mapOf(report['period']);

    return RowTile(
      title: said(strings, report['kind']),
      lines: [
        formats.range('${period['from']}', '${period['to']}'),
        together(strings, [
          asCell(strings, report['reach']),
          if (report['currency'] case final code?) isolated('$code'),
        ]),
        strings('consolidation.report.askedBy', {
          'name': named(report['asked_by']),
          'on': isolated(formats.dateTime('${report['asked_at']}')),
        }),
      ],
      chips: standingChips(strings, report),
      // Every figure of a report takes permissions of its own, and a page that could only refuse is
      // not offered.
      onTap: desk.seesFigures
          ? () => openAndReturn(context, GroupReportScreen(desk: desk, report: idOf(report['id'])))
          : null,
    );
  }
}
