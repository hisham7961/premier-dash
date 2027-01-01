/// What stands beside the tax position: what its figures are missing and where each is put right,
/// the other places where the entity is registered, and the tax reports of the report centre over the
/// same books and period.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf, openPage;
import 'area_pieces.dart';
import 'filing_pieces.dart' show Book, BookChoice, hasBookChoice, openReport;
import 'law_pieces.dart' show intoRule;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'tax_pieces.dart';
import 'tax_registrations_screen.dart' show companyFilePart;
import 'tax_workings_screen.dart';

/// What an answer is missing, a piece at a time, each with where it is put right. A piece that only
/// Odoo can supply leads nowhere here.
class MissingData extends StatelessWidget {
  const MissingData(this.desk, this.missing, {super.key, this.grip});

  final TaxDesk desk;

  /// `{what, company, detail, detail_ar}`, as the server lists them; the company by its name, or null.
  final List<Json> missing;
  final Cuts? grip;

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

    final ways = [for (final one in missing) (one, putRight(one['what']))];
    // Lime is for a step this reader can take now.
    final isMine = ways.any((way) => way.$2 != null);

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.tax.missing.title'))),
            for (final (one, page) in ways)
              EntryRow(
                name: strings('legal.tax.missing.${one['what']}'),
                about: one['company'] == null ? null : isolated('${one['company']}'),
                beneath: SmallWords([inLanguage(strings, one['detail'], one['detail_ar'])]),
                goesOn: page != null,
                onTap: page == null ? null : () => openAndReturn(context, page),
              ),
          ],
        ),
      ),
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

    Widget way(LegalModule to, String label) => EntryRow(
      name: word(label),
      goesOn: true,
      onTap: () => openPage<void>(context, to.screen(desk.auth, desk.filters)),
    );

    return RowPanel(
      title: word('title'),
      about: word('body'),
      children: [
        for (final row in rows) _group(context, row, word),
        if (isOpen && desk.auth.opens(LegalModule.crossBorder))
          way(LegalModule.crossBorder, 'assessments'),
        if (isOpen && desk.auth.opens(LegalModule.rules)) way(LegalModule.rules, 'rules'),
      ],
    );
  }

  /// One place: what became of its sales there leads, with how much of the figures above they are.
  Widget _group(BuildContext context, Json row, String Function(String key) word) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final base = Metric.from(row['base']);
    final home = Metric.from(row['tax_at_home']);
    final there = row['tax_there'] == null ? null : Metric.from(row['tax_there']);
    final isOpen = ['unsettled', 'place_open'].contains(row['treatment']);
    final documents = row['documents'];
    final label = sentenceOf(strings, row['label']) ?? '';
    final kinds = [
      for (final kind in rowsOf(row['kinds']))
        strings('legal.tax.abroad.by', {
          'what': sentenceOf(strings, kind['label']),
          'n': formats.count((kind['documents'] as num).toInt()),
        }),
    ];

    return FoldRow(
      name: named(nameOf(strings, mapOf(row['place']))),
      state: isOpen ? NewsMark(label, news: News.watch) : null,
      about: isOpen ? null : label,
      figure: Figure(base),
      isOpen: rows.length == 1,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SmallWords([
            sentenceOf(strings, row['why']),
            sentenceOf(strings, row['both']),
            if (documents is num)
              '${strings('legal.tax.abroad.there')}: '
                  '${strings.plural('legal.tax.abroad.sales', documents.toInt())}',
            if (kinds.isNotEmpty) '${word('kinds')}: ${formats.list(kinds)}',
          ]),
          EntryRow(name: word('base'), figure: Figure(base)),
          EntryRow(name: word('home'), figure: Figure(home)),
          if (there != null) EntryRow(name: word('there'), figure: Figure(there)),
          SmallWords([
            ...whyOfEach(strings, [
              (word('base'), base),
              (word('home'), home),
              if (there != null) (word('there'), there),
            ], basis: true),
          ]),
          for (final rule in rowsOf(row['rules']))
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
                onPressed: intoRule(context, desk.desk, rule['rule_version_id']),
              ),
            ),
        ],
      ),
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

    return RowPanel(
      title: strings('legal.tax.abroad.title'),
      about: strings('legal.tax.abroad.body'),
      foot: note == null ? null : SmallWords.foot([note]),
      children: [
        for (final row in rows)
          _place(context, row, severalBooks: severalBooks, isAlone: rows.length == 1),
      ],
    );
  }

  /// A place opens on what the business owes there; what is known of its documents lies under it.
  Widget _place(
    BuildContext context,
    Json row, {
    required bool severalBooks,
    required bool isAlone,
  }) {
    final strings = Strings.of(context);
    final place = mapOf(row['place']);
    final figures = rowsOf(row['figures']);
    final facts = _facts(context, row, severalBooks: severalBooks);
    final why = sentenceOf(strings, row['refused']);

    return FoldRow(
      name: strings('legal.tax.abroad.in', {
        'tax': inLanguage(strings, row['label'], row['label_ar']),
        'place': named(nameOf(strings, place)),
      }),
      isOpen: isAlone || why != null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (why != null)
            SmallWords([why])
          else ...[
            for (final figure in figures)
              EntryRow(
                name: inLanguage(strings, figure['label'], figure['label_ar']) ?? '',
                figure: Figure(Metric.from(figure['amount'])),
              ),
            SmallWords([
              ...whyOfEach(strings, [
                for (final one in figures)
                  (
                    inLanguage(strings, one['label'], one['label_ar']) ?? '',
                    Metric.from(one['amount']),
                  ),
              ], basis: true),
            ]),
          ],
          ...facts,
          if (row['may_open'] == true)
            EntryRow(
              name: strings('legal.tax.abroad.working'),
              goesOn: true,
              onTap: () => openPage<void>(
                context,
                TaxWorkingsScreen(
                  auth: desk.auth,
                  filters: desk.filters,
                  kind: '${row['kind']}',
                  place: idOf(place['id']),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _fact(String name, String value, {String? note}) =>
      EntryRow(name: name, about: value, beneath: note == null ? null : SmallWords([note]));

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
      if (severalBooks)
        _fact(strings('legal.filing.books'), named(nameOf(strings, row['company']))),
      if (!whole)
        _fact(
          strings('legal.tax.abroad.registered'),
          isolated(formats.range('${registered['from']}', '${registered['to']}') ?? ''),
        ),
      if (documents.isNotEmpty)
        _fact(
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
        _fact(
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
    final closed = [
      for (final report in reports)
        if (!report.available) report,
    ];
    Widget row(ReportInfo report) => EntryRow(
      name: report.name(strings.isArabic),
      goesOn: true,
      onTap: () => openReport(
        context,
        desk.desk,
        report.id,
        company: book.id,
        from: desk.period.from,
        to: desk.period.to,
      ),
    );
    // Each sentence once: several reports are usually short of one thing, and some of one more.
    final short = eachSentenceOnce([
      for (final report in reports)
        if (!report.available) report.why(strings.isArabic),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowPanel(
          title: strings('legal.tax.reports.title'),
          about: strings('legal.tax.reports.body'),
          children: [
            // Which books only these are opened on: nothing above them asks.
            if (hasBookChoice(desk.desk, onOdoo: true))
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: BookChoice(desk.desk, onOdoo: true),
              ),
            for (final report in reports)
              if (report.available) row(report),
            // What cannot be shown now is named together, and why once: usually it is one thing all are short of.
            if (closed.isNotEmpty)
              FoldRow(
                name: strings('reports.unavailable'),
                figureText: formatsOf(context).count(closed.length),
                isOpen: closed.length <= 3,
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final report in closed) row(report)],
                ),
              ),
            if (short.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: Space.three),
                child: SmallWords(short),
              ),
          ],
        ),
      ],
    );
  }
}
