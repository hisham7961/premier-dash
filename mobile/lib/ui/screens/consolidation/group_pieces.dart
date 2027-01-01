/// What every page about a group of companies is made of on a handset: the group and what its reader
/// may do there, the frame a page stands in, why something cannot be there yet, and the small words
/// and marks they share.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/money.dart';
import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../record_news.dart' show whyUnknown;
import '../legal/act_sheet.dart';
import '../legal/legal_modules.dart';
import '../legal/market_pieces.dart' show openAndReturn, recorded;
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
  const NotThere(this.title, this.body, {super.key, this.isClosed = false});

  final String title;
  final String body;

  /// It is there, and this reader may not see it.
  final bool isClosed;

  @override
  Widget build(BuildContext context) =>
      Blank(title: title, body: body, sign: isClosed ? Signs.lock : Signs.inbox, room: Room.page);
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
    this.more,
  });

  final GroupDesk desk;

  /// The kind of page. A name does not fit in a bar, and stands on the piece that leads.
  final String title;

  /// What leads first. On a tablet those that are an [Aside] stand beside the others.
  final List<Widget> Function(BuildContext context, GroupDesk desk) regions;

  /// The page states amounts, which takes every permission a balance sheet does.
  final bool figures;

  /// The page is about the whole group, and means nothing to whoever holds a part of it.
  final bool whole;

  /// Asks the page again from outside of it, which its [bar] is.
  final GlobalKey<SectionedPageState>? page;

  /// Kept within reach of a thumb while the page scrolls.
  final Widget? bar;

  /// What is done to the group as a whole, behind the round button of the head.
  final Widget? more;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CenterLight(
      HouseCenter.finance,
      child: Scaffold(
        appBar: HeadBar(title: ScreenTitle(title), actions: [?more]),
        bottomNavigationBar: bar,
        body: SectionedPage(
          key: page,
          padding: pageRoom(context, hasSides: true),
          child: AsyncSection<Found>(
            initial: desk.known == null ? null : (it: desk.known, why: null),
            load: () => found(desk.repository.group()),
            shape: const LeadShape(),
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
                    StateLine([
                      Caution(
                        title: strings('consolidation.putAway'),
                        body: strings('consolidation.putAwayBody'),
                        news: News.calm,
                        sign: Signs.archive,
                      ),
                    ]),
                  if (figures && !here.seesFigures)
                    NotThere(
                      strings('consolidation.overview.noFigures'),
                      here.keysLacking(context),
                      isClosed: true,
                    )
                  else if (whole && !here.holdsAll)
                    NotThere(
                      here.nameIn(strings),
                      strings('consolidation.forWholeOnly'),
                      isClosed: true,
                    )
                  else
                    _sided(regions(context, here)),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

Widget _sided(List<Widget> pieces) => pieces.length == 1 ? pieces.single : Sides(pieces);

/// A record of the group inside its page: what it answered, or that there is nothing here.
class GroupRecord extends StatelessWidget {
  const GroupRecord({super.key, required this.load, required this.regions, this.none, this.shape});

  final Future<Json> Function() load;
  final List<Widget> Function(BuildContext context, Json answer) regions;

  /// Said over the server's own reason where it answers that there is nothing to show.
  final String? none;

  /// The shape of what is coming. A piece that leads, unless something else is said.
  final Widget? shape;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Found>(
      load: () => found(load()),
      shape: shape ?? const LeadShape(),
      builder: (context, read) => switch (read) {
        (it: final answer?, why: _) => _sided(regions(context, answer)),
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
  if (answer case final String words) toast(context, words);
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

/// The piece that leads a page of the group, black in both themes: which it is, what it comes to, and what can be
/// done about it. [child] is given the colours of its ground.
class GroupLead extends StatelessWidget {
  const GroupLead({
    super.key,
    required this.name,
    this.about,
    this.state,
    this.metric,
    this.since,
    this.reading,
    this.onOpen,
    this.under = const [],
  });

  final String name;

  /// Quiet over the name: whose it is, and over which days.
  final String? about;
  final NewsMark? state;

  /// What it comes to, where it is an amount.
  final Metric? metric;

  /// The day it counts from and what that day is, where it is a day and no amount that is asked for: the day leads.
  final (String, String)? since;

  /// What it means, quiet under it.
  final String? reading;
  final VoidCallback? onOpen;
  final List<Widget> under;

  /// A name out of the books keeps its own direction, so that the code of an account stays before it.
  Widget _named(BuildContext context) {
    final style = metric == null && since == null
        ? context.type.headlineSmall
        : context.type.titleMedium;
    final own = directionOf(name);

    return own == Directionality.of(context)
        ? ProseText(name, style: style)
        : Text(name, style: style, textDirection: own, textAlign: readersEdge(context));
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    onOpen: onOpen == null ? null : (_) => onOpen!(),
    openSays: name,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (about case final words?)
            Padding(
              // Clear of the way on, in the corner of the piece.
              padding: EdgeInsetsDirectional.only(end: onOpen == null ? 0 : 44),
              child: ProseText(
                words,
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          Semantics(header: true, child: _named(context)),
          if (since case (final words, final day))
            MergeSemantics(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
                  ProseText(day, style: context.type.displaySmall),
                ],
              ),
            ),
          if (state case final mark?)
            Align(alignment: AlignmentDirectional.centerStart, child: mark),
          if (metric case final metric?) Figure(metric, size: FigureSize.lead, marked: false),
          // Why there is none, in the words the server sends with it.
          if (metric?.refusalText(
                Strings.of(context).isArabic,
                Strings.of(context).or,
                Strings.of(context)('metric.unavailable'),
              )
              case final why?)
            ProseText(why, style: context.type.bodySmall),
          if (reading case final words?)
            ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          for (final one in under)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: one,
            ),
        ],
      ),
    ),
  );
}

/// Why figures of a report could not be worked out, each reason once. The one the result gives stands beside the result.
List<Widget> whyMissing(Strings strings, Json report, List<Metric> figures) => [
  for (final why in {for (final one in figures) ?whyUnknown(strings, one)}.difference({
    if (totalOf(report, 'result') case final result?)
      whyUnknown(strings, Metric.from(result['all'])),
  }))
    Builder(
      builder: (context) =>
          ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    ),
];

/// Totals of a report against each other, each as the server says it. Null where it says none of them.
Widget? totalsAgainst(
  Strings strings,
  Json report,
  List<String> names, [
  Map<String, Color?> colours = const {},
]) {
  final found = [
    for (final what in names)
      if (totalOf(report, what) case final total?) (what, total),
  ];
  if (found.isEmpty) return null;
  final first = Metric.from(found.first.$2['all']);

  final bars = Bars([
    for (final (what, total) in found)
      Bar(asCell(strings, total['what']), Metric.from(total['all']).decimal, news: colours[what]),
  ], measure: Measure(currency: first.currency, decimals: first.displayDecimals));
  final why = whyMissing(strings, report, [for (final (_, one) in found) Metric.from(one['all'])]);

  return why.isEmpty
      ? bars
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [bars, ...why],
        );
}

/// Rows on one ground, or in a line why there are none.
class GroupRows extends StatelessWidget {
  const GroupRows({super.key, required this.rows, required this.empty, this.title, this.about});

  final String? title;
  final String? about;
  final List<Widget> rows;
  final String empty;

  @override
  Widget build(BuildContext context) => Tile(
    title: title,
    about: about,
    child: rows.isEmpty
        ? Blank(title: empty, room: Room.row)
        : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
  );
}

/// Rows that arrived with the page. Those after them come as the reader gets there.
class PagedCard extends StatelessWidget {
  const PagedCard({
    super.key,
    required this.first,
    required this.page,
    required this.row,
    required this.empty,
    this.title,
    this.about,
    this.head = const [],
  });

  /// The first page as it was answered: `data` and `meta`.
  final Json first;
  final Future<Json> Function(int page) page;
  final Widget Function(Json row) row;
  final String empty;

  /// Left out, it says how many are on record.
  final String? title;
  final String? about;

  /// What the list is narrowed by.
  final List<Widget> head;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Widget sheet(Widget rows) => Tile(
      title: title ?? recorded(strings, countOf(mapOf(first['meta'])['total'])),
      about: about,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [...head, rows]),
    );

    return PagedRows(
      first: first,
      page: page,
      row: row,
      line: (_) => const SizedBox.shrink(),
      together: (rows) => sheet(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [for (final one in rows) row(one)],
        ),
      ),
      empty: sheet(Blank(title: empty, room: Room.row)),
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
    final style = small ? context.type.bodySmall : context.type.bodyMedium;

    return Padding(
      padding: EdgeInsets.symmetric(vertical: small ? 2 : 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: ProseText(label, style: style),
            end: Figure(metric, signed: signed, tone: tone, style: style),
          ),
          if (note case final words?) ProseText(words, style: context.type.bodySmall),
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
    toast(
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final reason in onceEach(reasons))
          switch (_settledOn(strings, reason)) {
            (final where, final page) => _reason(
              context,
              reason,
              where: where,
              onTap: () => openAndReturn(context, page),
            ),
            null => _reason(context, reason),
          },
      ],
    );
  }

  /// A whole sentence, and where it is settled under it.
  Widget _reason(BuildContext context, Json reason, {String? where, VoidCallback? onTap}) =>
      RowTouch(
        onTap: onTap,
        child: Row(
          spacing: Space.two,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(said(Strings.of(context), reason), style: context.type.bodyMedium),
                  if (where != null) Text(where, style: context.type.labelLarge),
                ],
              ),
            ),
            if (onTap != null) Icon(Signs.onward, size: 18, color: context.shades.text3),
          ],
        ),
      );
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

/// How something stands, in the colours of the news it is.
News newsOf(Signal signal) => switch (signal) {
  Signal.positive => News.good,
  Signal.warning => News.watch,
  Signal.danger => News.critical,
  _ => News.calm,
};

/// The state of a paper.
NewsMark statusOf(Strings strings, Object? status) =>
    NewsMark(said(strings, status), news: newsOf(signalOf(status)));

/// What is to be said of how a report stands. That it is there, whole, is what anybody expects of one.
NewsMark? standingMark(Strings strings, Json report) {
  final all = standingOf(strings, report);
  final news = isWorkedOut(report) ? all.skip(1) : all;

  return news.isEmpty
      ? null
      : NewsMark([for (final (words, _) in news) words].join('  ·  '), news: newsOf(news.last.$2));
}

/// What a report is of, where that is less than the whole group, and in which currency.
String reportReach(Strings strings, Json report) => together(strings, [
  if (codeOf(report['reach']) != 'group') asCell(strings, report['reach']),
  if (report['currency'] case final code?) isolated('$code'),
]);

/// One report in a list: what it is, over which days and of what, what is wrong with it, and who asked.
class ReportTile extends StatelessWidget {
  const ReportTile(this.desk, this.report, {super.key});

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final period = mapOf(report['period']);

    return EntryRow(
      name: formats.range('${period['from']}', '${period['to']}') ?? '',
      about: [
        said(strings, report['kind']),
        reportReach(strings, report),
        strings('consolidation.report.askedBy', {
          'name': named(report['asked_by']),
          'on': isolated(formats.date('${report['asked_at']}')),
        }),
      ].where((one) => one.isNotEmpty).join('  ·  '),
      state: standingMark(strings, report),
      goesOn: desk.seesFigures,
      // Every figure of a report takes permissions of its own, and a page that could only refuse is
      // not offered.
      onTap: desk.seesFigures
          ? () => openAndReturn(context, GroupReportScreen(desk: desk, report: idOf(report['id'])))
          : null,
    );
  }
}
