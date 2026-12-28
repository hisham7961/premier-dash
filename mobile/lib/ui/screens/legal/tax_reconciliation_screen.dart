/// What each set of books recorded of the tax on sales beside what the approved rules work out for
/// the same days.
///
/// The two answer different questions, so each stands on a line of its own and the only thing taken
/// between them is the difference.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class TaxReconciliationScreen extends StatelessWidget {
  const TaxReconciliationScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.taxPosition,
      page: 'legal.taxReconciliation',
      title: strings('legal.taxWork.tabs.compare'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      now: now,
      regions: (context, subject) {
        final desk = TaxDesk(auth, filters, subject);

        return [
          AsyncSection<Json>(
            rows: 5,
            panel: true,
            load: () => desk.api.reconciliation(desk.period.span),
            builder: (context, answer) => _Compared(
              desk,
              mapOf(answer['data']),
              workedOutAt: mapOf(answer['meta'])['worked_out_at'] as String?,
            ),
          ),
          WaysOn([
            if (auth.opens(LegalModule.taxLedger))
              (
                title: strings('legal.taxWork.openLedger'),
                figure: null,
                signal: Signal.none,
                page: () => LegalModule.taxLedger.screen(auth, filters),
              ),
          ]),
        ];
      },
    );
  }
}

class _Compared extends StatelessWidget {
  const _Compared(this.desk, this.data, {this.workedOutAt});

  final TaxDesk desk;
  final Json data;

  /// A year of sales is behind it, so the server keeps it until something it rests on changes.
  final String? workedOutAt;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final books = rowsOf(data['books']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (books.isEmpty) NoBooks(desk),
        // One set of books after another, each in its own money. Nothing is added across them.
        for (final book in books) ..._book(context, book),
        ExplainNotes([
          if (data['every_book_is_here'] == false) strings('legal.taxWork.partial'),
          if (workedOutAt case final at?)
            strings('legal.frame.workedOutAt', {'when': isolated(formatsOf(context).dateTime(at))}),
        ]),
      ],
    );
  }

  List<Widget> _book(BuildContext context, Json book) {
    final strings = Strings.of(context);
    final measures = rowsOf(book['measures']);
    final net = measures.where((one) => one['key'] == 'net').firstOrNull;
    final tax = mapOf(book['tax']);
    final purchases = rowsOf(book['on_purchases']);
    final accounts = rowsOf(book['accounts']);
    final currency = book['currency'] as String?;
    // An entry of a company's own books says nothing of tax: one reason, and no table that repeats it.
    final says = mapOf(book['company'])['id'] != null;
    final recorded = measures.firstOrNull?['recorded'];
    String said(String key) => strings('legal.taxWork.compare.$key');

    return [
      LeadFigure(
        label: said('lead'),
        metric: Metric.from(says ? (net?['difference']) : recorded),
        scope: [
          ...coveredBy(context, desk, books: nameOf(strings, book['company'])),
          if (inLanguage(strings, tax['label'], tax['label_ar']) case final name?)
            ProseText(name, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
      if (says)
        Panel(
          title: said('title'),
          note: sentenceOf(strings, data['what_this_is']),
          rows: [
            for (final one in measures)
              _Measure(one, taxCurrency: '${tax['currency'] ?? currency}'),
          ],
        ),
      if (purchases.isNotEmpty)
        Panel(
          title: said('purchases'),
          rows: [
            for (final part in purchases)
              PanelRow(
                children: [
                  AmountLine(
                    inLanguage(strings, part['label'], part['label_ar']) ?? '',
                    Metric.from(part['amount']),
                  ),
                ],
              ),
          ],
        ),
      if (accounts.isNotEmpty)
        Panel(
          title: said('accounts'),
          note: said('accountsNote'),
          rows: [
            for (final account in accounts)
              PanelRow(
                children: [
                  FigureRow(
                    start: ProseText(
                      '${isolated('${account['code']}')} ${isolated('${account['name']}')}',
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                    end: MoneyText(account['balance'], currency: currency),
                  ),
                ],
              ),
          ],
        ),
    ];
  }
}

/// One figure: what the books hold, what the rules make it, and what lies between them.
class _Measure extends StatelessWidget {
  const _Measure(this.measure, {required this.taxCurrency});

  final Json measure;

  /// The money the law works the tax out in, where the books are not kept in it.
  final String taxCurrency;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Metric? figure(String key) => measure[key] == null ? null : Metric.from(measure[key]);
    final (recorded, restated, modelled) = (
      figure('recorded'),
      figure('restated'),
      figure('modelled'),
    );
    String said(String key, [Json? args]) => strings('legal.taxWork.compare.$key', args);

    return PanelRow(
      children: [
        Text(
          inLanguage(strings, measure['label'], measure['label_ar']) ?? '',
          style: Theme.of(context).textTheme.titleMedium,
        ),
        ...remarksOf(context, [inLanguage(strings, measure['note'], measure['note_ar'])]),
        AmountLine(said('recorded'), recorded ?? Metric.missing),
        if (restated != null)
          AmountLine(said('restated', {'currency': isolated(taxCurrency)}), restated),
        AmountLine(
          said('modelled'),
          modelled ?? Metric.missing,
          instead: modelled == null ? said('notWorkedOut') : null,
        ),
        if (figure('difference') case final difference?)
          AmountLine(said('difference'), difference, strong: true, signed: true),
        // Why a figure is missing, once. That one of the two is missing is why there is no
        // difference, so that is not given as a reason of its own.
        ...remarksOf(
          context,
          figureNotes([
            for (final one in [recorded, restated, modelled].nonNulls) ('', one),
          ], strings).map((note) => note.text),
        ),
      ],
    );
  }
}
