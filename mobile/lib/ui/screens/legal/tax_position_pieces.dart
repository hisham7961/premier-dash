/// What stands beside the tax position: what its figures are missing and where each is put right,
/// the other places where the entity is registered, and the tax reports of the report centre over the
/// same books and period.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf, openPage;
import 'compliance_pieces.dart' show StateChip;
import 'filing_pieces.dart' show Book, BookChoice, openReport;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'rule_version_screen.dart';
import 'tax_pieces.dart';
import 'tax_registrations_screen.dart' show companyFilePart;
import 'tax_workings_screen.dart';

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

/// Sales of these books that fall under a registration in another country, and what the law of the
/// entity's own country makes of them: in the figures above, left out of them, or in them because
/// nobody settled it.
///
/// The tax here and the tax there are in the money of two countries. They stand beside each other,
/// and are never added or called a fault.
class SalesTaxedAbroad extends StatelessWidget {
  const SalesTaxedAbroad(this.desk, this.rows, {super.key});

  final TaxDesk desk;

  /// `sales_under_another_tax.rows` of the tax position.
  final List<Json> rows;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('legal.tax.taxedAbroad.$key');
    final isOpen = rows.any((row) => ['unsettled', 'place_open'].contains(row['treatment']));

    Widget way(LegalModule to, String label) => TextButton(
      onPressed: () => openPage<void>(context, to.screen(desk.auth, desk.filters)),
      child: Text(word(label)),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        Semantics(
          header: true,
          child: ProseText(word('title'), style: Theme.of(context).textTheme.titleMedium),
        ),
        for (final row in rows) _group(context, row, word),
        ...remarksOf(context, [word('body')]),
        if (isOpen)
          Wrap(
            spacing: 8,
            children: [
              if (desk.auth.opens(LegalModule.crossBorder))
                way(LegalModule.crossBorder, 'assessments'),
              if (desk.auth.opens(LegalModule.rules)) way(LegalModule.rules, 'rules'),
            ],
          ),
      ],
    );
  }

  Widget _group(BuildContext context, Json row, String Function(String key) word) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        FigureStrip(
          title: named(nameOf(strings, mapOf(row['place']))),
          figures: [
            Figure(word('base'), Metric.from(row['base'])),
            Figure(word('home'), Metric.from(row['tax_at_home'])),
            if (row['tax_there'] != null) Figure(word('there'), Metric.from(row['tax_there'])),
          ],
        ),
        Card(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 8,
              children: [
                StateChip(sentenceOf(strings, row['label']) ?? '', Signal.none),
                for (final said in [
                  sentenceOf(strings, row['why']),
                  sentenceOf(strings, row['both']),
                ].nonNulls)
                  ProseText(said, style: small),
                if (row['documents'] case final num documents)
                  Fact(
                    strings('legal.tax.abroad.there'),
                    strings.plural('legal.tax.abroad.sales', documents.toInt()),
                  ),
                if (rowsOf(row['kinds']) case final kinds when kinds.isNotEmpty)
                  Fact(
                    word('kinds'),
                    formats.list([
                      for (final kind in kinds)
                        strings('legal.tax.abroad.by', {
                          'what': sentenceOf(strings, kind['label']),
                          'n': formats.count((kind['documents'] as num).toInt()),
                        }),
                    ]),
                  ),
                for (final rule in rowsOf(row['rules']))
                  TextButton(
                    onPressed: () => openPage<void>(
                      context,
                      RuleVersionScreen(desk: desk.desk, id: idOf(rule['rule_version_id'])),
                    ),
                    child: Text(
                      isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// What the entity's tax comes to in each other place where it is registered for one, by that place's
/// own rules and in its currency. None of it is added to the position of its own country, nor one of
/// them to another.
///
/// A document that neither a rule nor the record places is in no figure. How many there are is said,
/// and why.
class TaxesAbroad extends StatelessWidget {
  const TaxesAbroad(this.desk, {super.key});

  final TaxDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: Strings.of(context)('legal.tax.abroad.title'),
    load: () => desk.api.abroad(desk.period.span),
    builder: (context, answer) =>
        _listed(context, rowsOf(answer['data']), mapOf(answer['meta'])['note'] as String?),
  );

  Widget _listed(BuildContext context, List<Json> rows, String? note) {
    if (rows.isEmpty) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final severalBooks = {for (final row in rows) mapOf(row['company'])['id']}.length > 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        Semantics(
          header: true,
          child: ProseText(
            strings('legal.tax.abroad.title'),
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ),
        for (final row in rows) _place(context, row, severalBooks: severalBooks),
        ...remarksOf(context, [strings('legal.tax.abroad.body'), note]),
      ],
    );
  }

  Widget _place(BuildContext context, Json row, {required bool severalBooks}) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final place = mapOf(row['place']);
    final title = strings('legal.tax.abroad.in', {
      'tax': inLanguage(strings, row['label'], row['label_ar']),
      'place': named(nameOf(strings, place)),
    });

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (sentenceOf(strings, row['refused']) case final why?)
          Panel(
            title: title,
            rows: [
              PanelRow(children: [ProseText(why, style: small)]),
            ],
          )
        else
          FigureStrip(
            title: title,
            basis: true,
            figures: [
              for (final figure in rowsOf(row['figures']))
                Figure(
                  inLanguage(strings, figure['label'], figure['label_ar']) ?? '',
                  Metric.from(figure['amount']),
                ),
            ],
          ),
        Card(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ..._facts(context, row, severalBooks: severalBooks),
                if (row['may_open'] == true)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: TextButton(
                      onPressed: () => openPage<void>(
                        context,
                        TaxWorkingsScreen(
                          auth: desk.auth,
                          filters: desk.filters,
                          kind: '${row['kind']}',
                          place: idOf(place['id']),
                        ),
                      ),
                      child: Text(strings('legal.tax.abroad.working')),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  List<Widget> _facts(BuildContext context, Json row, {required bool severalBooks}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final registered = mapOf(mapOf(row['place'])['registered']);
    final documents = mapOf(row['documents']);
    final whole = registered['from'] == desk.period.from && registered['to'] == desk.period.to;
    String? counted(String key, Object? n) =>
        n is num ? strings.plural('legal.tax.abroad.$key', n.toInt()) : null;
    int number(String key) => (documents[key] as num?)?.toInt() ?? 0;

    return [
      if (severalBooks) Fact(strings('legal.filing.books'), named(nameOf(strings, row['company']))),
      if (!whole)
        Fact(
          strings('legal.tax.abroad.registered'),
          isolated(formats.range('${registered['from']}', '${registered['to']}') ?? ''),
        ),
      if (documents.isNotEmpty)
        Fact(
          strings('legal.tax.abroad.there'),
          [
            counted('sales', documents['sales']),
            counted('purchases', documents['purchases']),
          ].nonNulls.join(' '),
          note: rowsOf(documents['said_by']).isEmpty
              ? null
              : formats.list([
                  for (final one in rowsOf(documents['said_by']))
                    strings('legal.tax.abroad.by', {
                      'what': inLanguage(strings, one['label'], one['label_ar']),
                      'n': formats.count((one['sales'] as num).toInt()),
                    }),
                ]),
        ),
      if (number('open_sales') + number('open_purchases') > 0)
        Fact(
          strings('legal.tax.abroad.open'),
          [
            if (number('open_sales') > 0) counted('sales', number('open_sales')),
            if (number('open_purchases') > 0) counted('purchases', number('open_purchases')),
          ].nonNulls.join(' '),
          note: sentenceOf(strings, documents['why_open']),
        ),
    ];
  }
}

/// The tax reports, each opened over these books and this period. They are run in the report centre
/// and nowhere else: this is the way to them. All of them read the tax lines of Odoo.
class TaxReports extends StatelessWidget {
  TaxReports(this.desk, this.book) : super(key: ValueKey(book.key));

  final TaxDesk desk;
  final Book book;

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
    // Each sentence once: several reports are usually short of one thing, and some of one more.
    final short = eachSentenceOnce([
      for (final report in reports)
        if (!report.available) report.why(strings.isArabic),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        BookChoice(desk.desk, onOdoo: true),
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
            if (short.isNotEmpty) PanelRow(children: remarksOf(context, short)),
          ],
        ),
      ],
    );
  }
}
