/// What stands beside the tax position: what its figures are missing and where each is put right,
/// and the tax reports of the report centre over the same books and period.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/papers.dart';
import '../../../models/records.dart' show Company;
import '../../../models/reports.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_pieces.dart' show StateChip;
import 'filing_pieces.dart' show BookChoice, openReport;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';
import 'tax_registrations_screen.dart' show companyFilePart;

/// What an answer is missing, a piece at a time, each with where it is put right. A piece that only
/// Odoo can supply leads nowhere here.
class MissingData extends StatelessWidget {
  const MissingData(this.desk, this.missing, {super.key});

  final TaxDesk desk;

  /// `{what, company, detail, detail_ar}`, as the server lists them; the company by its name, or null.
  final List<Json> missing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    Widget? putRight(Object? what) => switch (what) {
      // It is put right by whoever works here.
      _ when desk.auth.fromOutside => null,
      'books' => companyFilePart(context, desk, 'identity'),
      'registration' when desk.auth.opens(LegalModule.taxRegistrations) =>
        LegalModule.taxRegistrations.screen(desk.auth, desk.filters),
      'approved_rule' => LegalModule.sources.screen(desk.auth, desk.filters),
      'taxes' when desk.auth.opens(LegalModule.tax) => LegalModule.tax.screen(
        desk.auth,
        desk.filters,
      ),
      _ => null,
    };

    return Panel(
      title: strings('legal.tax.missing.title'),
      rows: [
        for (final one in missing)
          RecordRow(
            title: strings('legal.tax.missing.${one['what']}'),
            lines: [
              if (one['company'] case final String whose) isolated(whose),
              inLanguage(strings, one['detail'], one['detail_ar']),
            ],
            onTap: switch (putRight(one['what'])) {
              null => null,
              final page => () => openAndReturn(context, page),
            },
          ),
      ],
    );
  }
}

/// The tax reports, each opened over these books and this period. They are run in the report centre
/// and nowhere else: this is the way to them.
class TaxReports extends StatelessWidget {
  TaxReports(this.desk, this.book) : super(key: ValueKey(book.id));

  final TaxDesk desk;
  final Company book;

  Future<List<ReportInfo>> _offered() async {
    final (:categories, ranges: _) = await ReportsRepository(desk.auth.api).catalogue({
      'range': 'custom',
      'start': desk.period.from,
      'end': desk.period.to,
      'companies': '${book.id}',
    });

    return [
      for (final category in categories)
        if (category.id == 'tax') ...category.reports,
    ];
  }

  @override
  Widget build(BuildContext context) => AsyncSection<List<ReportInfo>>(
    title: Strings.of(context)('legal.tax.reports.title'),
    load: _offered,
    builder: _listed,
  );

  Widget _listed(BuildContext context, List<ReportInfo> reports) {
    // A reader who may run none is told nothing here, as in the report centre itself.
    if (reports.isEmpty) return const SizedBox.shrink();

    final strings = Strings.of(context);
    // Each reason once: several reports are usually short of one thing.
    final short = {
      for (final report in reports)
        if (!report.available) report.why(strings.isArabic),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        BookChoice(desk.desk),
        Panel(
          title: strings('legal.tax.reports.title'),
          note: strings('legal.tax.reports.body'),
          rows: [
            for (final report in reports)
              RecordRow(
                title: report.name(strings.isArabic),
                end: report.available
                    ? null
                    : StateChip(strings('reports.unavailable'), Signal.none),
                onTap: () => openReport(
                  context,
                  desk.desk,
                  report.id,
                  company: book.id,
                  from: desk.period.from,
                  to: desk.period.to,
                ),
              ),
            if (short.nonNulls.isNotEmpty) PanelRow(children: remarksOf(context, short)),
          ],
        ),
      ],
    );
  }
}
