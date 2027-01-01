/// What one entity's books can be printed as for an authority, and the reports put together here
/// for one that asks for its own layout.
///
/// The first are run in the report centre, over these books and this period: this page is the way
/// there and not a second place that answers. A company that is not on Odoo has those that are answered
/// from the legal record, and the statements out of its own entries on its own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'custom_report_screen.dart';
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';
import 'tax_pieces.dart' show TaxDesk;
import 'tax_registrations_screen.dart' show companyFilePart;

/// What a document of each kind is, in the order somebody filing needs them.
const _kinds = ['draft', 'accounting_statement', 'workpaper'];

class FilingReportsScreen extends StatelessWidget {
  const FilingReportsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  /// The reports with a layout of their own that a program can read too: what an authority takes.
  Future<List<ReportInfo>> _taken(Book book, LegalSubject subject) async {
    final (:categories, ranges: _) = await ReportsRepository(auth.api).catalogue({
      'range': 'custom',
      'start': subject.period.from,
      'end': subject.period.to,
      'companies': book.id,
    });

    return [
      for (final category in categories)
        for (final report in category.reports)
          if (report.formats.contains('xml') && (report.aboutLegalEntities || !book.isOwn)) report,
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.filings,
      page: 'legal.filing.reports',
      saysNoBooks: saidByLead,
      title: strings('legal.filing.tabs.reports'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      hasSides: true,
      regions: (context, subject) {
        final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
        final book = bookInUse(desk);

        return [
          if (hasBookChoice(desk)) BookChoice(desk),
          if (book == null)
            LeadWithoutBooks(
              desk,
              title: 'legal.filing.reports.kinds.draft.title',
              none: 'legal.filing.reports.noBooks',
            )
          else
            AsyncSection<List<ReportInfo>>(
              key: ValueKey(book.key),
              panel: true,
              rows: 5,
              load: () => _taken(book, subject),
              builder: (context, reports) =>
                  _Taken(reports, desk: desk, book: book, subject: subject),
            ),
          AsyncSection<List<Json>>(
            called: strings('legal.filing.reports.own'),
            load: desk.filings.reports,
            builder: (context, reports) => _PutTogether(reports, desk: desk),
          ),
        ];
      },
    );
  }
}

class _Taken extends StatelessWidget {
  const _Taken(this.reports, {required this.desk, required this.book, required this.subject});

  final List<ReportInfo> reports;
  final Desk desk;
  final Book book;
  final LegalSubject subject;

  static String _said(Strings strings, String key, [Json? args]) =>
      strings('legal.filing.reports.$key', args);

  List<ReportInfo> _of(String kind) => [
    for (final report in reports)
      if (report.artifactClass == kind) report,
  ];

  void _open(BuildContext context, ReportInfo report) => openReport(
    context,
    desk,
    report.id,
    company: book.id,
    from: subject.period.from,
    to: subject.period.to,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kinds = [
      for (final kind in _kinds)
        if (_of(kind).isNotEmpty) kind,
    ];
    final own = book.isOwn
        ? RowPanel(
            children: [
              EntryRow(
                name: strings('legal.books.statements.title'),
                about: _said(strings, 'ownStatements'),
                goesOn: true,
                onTap: () => openPage<void>(
                  context,
                  companyFilePart(context, TaxDesk(desk.auth, desk.filters, subject), 'money'),
                ),
              ),
            ],
          )
        : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: kinds.isEmpty
          ? [Tile(child: ProseText(_said(strings, 'none'))), ?own]
          : gripped(
              context,
              above: (grip) =>
                  _lead(context, strings, kinds.first, grip, isAlone: kinds.length < 2),
              below: kinds.length < 2
                  ? null
                  : (grip) => _listed(context, strings, kinds[1], grip, isLast: kinds.length == 2),
              beneath: [
                for (final kind in kinds.skip(2))
                  _listed(context, strings, kind, null, isLast: kind == kinds.last),
                ?own,
              ],
            ),
    );
  }

  /// Where each of them is run, and what it can be kept as there.
  Widget _centre(BuildContext context, Strings strings) => ProseText(
    _said(strings, 'centre', {
      'formats': formatsOf(context).list([
        for (final format in {for (final report in reports) ...report.formats})
          isolated(formatName(format)),
      ]),
    }),
    style: context.type.bodySmall,
  );

  /// The papers of the first kind as sheets that stand in one folder. A draft is hatched along its edge, since making it
  /// files nothing.
  Widget _lead(
    BuildContext context,
    Strings strings,
    String kind,
    Cuts? grip, {
    required bool isAlone,
  }) {
    final papers = _of(kind);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    _said(strings, 'kinds.$kind.title'),
                    style: FigureSize.high.words(context),
                  ),
                ),
                ProseText(_said(strings, 'kinds.$kind.body'), style: context.type.bodySmall),
              ],
            ),
            Padding(
              padding: const EdgeInsets.only(top: FiledPaper.lap),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (at, report) in papers.indexed)
                    FiledPaper(
                      isLast: at == papers.length - 1,
                      child: Builder(
                        builder: (context) => _paper(context, strings, report, kind == 'draft'),
                      ),
                    ),
                ],
              ),
            ),
            if (isAlone) _centre(context, strings),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(strings('legal.filing.books'), style: context.type.bodySmall),
                  Text(isolated(book.called(strings)), style: context.type.titleSmall),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _paper(BuildContext context, Strings strings, ReportInfo report, bool isDraft) =>
      Semantics(
        button: true,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => _open(context, report),
          child: IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                if (isDraft)
                  SizedBox(
                    width: 10,
                    child: Hatched(
                      color: context.shades.text3,
                      radius: BorderRadius.circular(Corner.mark),
                    ),
                  ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      // Clear of the corner that is turned down.
                      Padding(
                        padding: const EdgeInsetsDirectional.only(end: Space.four),
                        child: Text(
                          isolated(report.name(strings.isArabic)),
                          style: context.type.titleMedium,
                        ),
                      ),
                      if (!report.available) NewsMark(strings('reports.unavailable')),
                      if (report.about(strings.isArabic) case final about?)
                        ProseText(about, style: context.type.bodySmall),
                    ],
                  ),
                ),
                Align(child: Icon(Signs.onward, size: 18, color: context.shades.text3)),
              ],
            ),
          ),
        ),
      );

  Widget _listed(
    BuildContext context,
    Strings strings,
    String kind,
    Cuts? grip, {
    required bool isLast,
  }) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        BesideGrip(grip, child: Headline(_said(strings, 'kinds.$kind.title'))),
        const SizedBox(height: Space.two),
        ProseText(_said(strings, 'kinds.$kind.body'), style: context.type.bodySmall),
        const SizedBox(height: Space.two),
        for (final report in _of(kind))
          EntryRow(
            name: isolated(report.name(strings.isArabic)),
            state: report.available ? null : NewsMark(strings('reports.unavailable')),
            about: report.about(strings.isArabic),
            goesOn: true,
            onTap: () => _open(context, report),
          ),
        if (isLast) ...[const SizedBox(height: Space.two), _centre(context, strings)],
      ],
    ),
  );
}

/// The reports people here put together for an authority that asks for its own layout.
class _PutTogether extends StatelessWidget {
  const _PutTogether(this.reports, {required this.desk});

  final List<Json> reports;
  final Desk desk;

  Future<void> _open(BuildContext context, Object? id) async {
    await openPage<void>(context, CustomReportScreen(desk: desk, id: idOf(id)));
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.filing.reports.$key', args);

    return RowPanel(
      title: said('own'),
      about: said('ownNote'),
      foot: ActRow(
        [customReportAct(context, desk)],
        done: (answer) async {
          if (answer case {'id': final Object id}) await _open(context, id);
        },
      ),
      children: [
        if (reports.isEmpty) NothingYet(said('ownNone')),
        for (final report in reports)
          EntryRow(
            name: isolated('${report['name']}'),
            state: report['may_be_run'] == true
                ? null
                : NewsMark(said('stopped'), news: News.watch),
            about: [
              for (final problem in rowsOf(report['problems']))
                ?inLanguage(strings, problem['message'], problem['message_ar']),
              if (report['description'] case final about?) written('$about'),
              said('shows', {
                'what': madeOf(strings, formats, report),
                'period': reportDays(strings, formats, report),
              }),
              report['mine'] == true
                  ? said(report['shared'] == true ? 'shared' : 'onlyYou')
                  : said('sharedBy', {'name': named(report['author'])}),
            ].join('\n'),
            goesOn: true,
            onTap: () => _open(context, report['id']),
          ),
      ],
    );
  }
}
