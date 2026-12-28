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
import '../../../models/compliance.dart' show Signal;
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'custom_report_screen.dart';
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, RecordRow;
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
      title: strings('legal.filing.tabs.reports'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      regions: (context, subject) {
        final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
        final book = bookInUse(desk);

        return [
          BookChoice(desk),
          if (book == null)
            ProseText(withoutBooks(strings, desk, 'legal.filing.reports.noBooks'))
          else
            AsyncSection<List<ReportInfo>>(
              key: ValueKey(book.key),
              panel: true,
              rows: 5,
              load: () => _taken(book, subject),
              builder: (context, reports) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  _Taken(reports, desk: desk, book: book, subject: subject),
                  if (book.isOwn) ...[
                    ProseText(strings('legal.filing.reports.ownStatements')),
                    LinkText(
                      strings('legal.books.statements.title'),
                      onTap: () => openPage<void>(
                        context,
                        companyFilePart(context, TaxDesk(auth, filters, subject), 'money'),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          AsyncSection<List<Json>>(
            title: strings('legal.filing.reports.own'),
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('legal.filing.reports.$key', args);
    if (reports.isEmpty) return ProseText(said('none'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final kind in _kinds)
          if (reports.any((report) => report.artifactClass == kind))
            Panel(
              title: said('kinds.$kind.title'),
              note: said('kinds.$kind.body'),
              rows: [
                for (final report in reports)
                  if (report.artifactClass == kind)
                    RecordRow(
                      title: report.name(strings.isArabic),
                      end: report.available
                          ? null
                          : StateChip(strings('reports.unavailable'), Signal.none),
                      lines: [report.about(strings.isArabic)],
                      onTap: () => openReport(
                        context,
                        desk,
                        report.id,
                        company: book.id,
                        from: subject.period.from,
                        to: subject.period.to,
                      ),
                    ),
              ],
            ),
        ProseText(
          said('centre', {
            'formats': formatsOf(context).list([
              for (final format in {for (final report in reports) ...report.formats})
                isolated(formatName(format)),
            ]),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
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

    return Panel(
      title: said('own'),
      note: said('ownNote'),
      rows: [
        if (reports.isEmpty) NothingYet(said('ownNone')),
        for (final report in reports)
          RecordRow(
            title: isolated('${report['name']}'),
            end: report['may_be_run'] == true ? null : StateChip(said('stopped'), Signal.warning),
            lines: [
              if (report['description'] case final about?) written('$about'),
              said('shows', {
                'what': madeOf(strings, formats, report),
                'period': reportDays(strings, formats, report),
              }),
              report['mine'] == true
                  ? said(report['shared'] == true ? 'shared' : 'onlyYou')
                  : said('sharedBy', {'name': named(report['author'])}),
            ],
            children: [
              for (final problem in rowsOf(report['problems']))
                SaidText((
                  text: inLanguage(strings, problem['message'], problem['message_ar']) ?? '',
                  tone: Urgency.danger,
                )),
            ],
            onTap: () => _open(context, report['id']),
          ),
      ],
      foot: ActRow(
        [customReportAct(context, desk)],
        done: (answer) async {
          if (answer case {'id': final Object id}) await _open(context, id);
        },
      ),
    );
  }
}
