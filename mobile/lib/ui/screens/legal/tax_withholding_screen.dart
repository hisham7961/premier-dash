/// Tax held back from suppliers abroad, a document at a time: who was paid, for what, the rate that
/// governs it and what to hold back. A document no rule covers and one nobody can settle say so and
/// are not nought.
///
/// A treaty may allow a lower rate. The rules are asked for each supplier, and the whole rate stands
/// until an adviser has concluded that the supplier may claim it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'searched_list.dart' show PagedRows;
import 'tax_pieces.dart';
import 'tax_standing_acts.dart';
import 'tax_standing_screen.dart';

class TaxWithholdingScreen extends StatelessWidget {
  const TaxWithholdingScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.otherTaxes,
    page: 'legal.withholding',
    title: Strings.of(context)('legal.taxWork.withholding.title'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return ofTheBooks(
        context,
        desk,
        (book) => [
          AsyncSection<Json>(
            key: ValueKey(book.key),
            rows: 5,
            panel: true,
            load: () => desk.api.withholding(desk.about),
            builder: (context, answer) => _Withholding(desk, answer),
          ),
        ],
      );
    },
  );
}

class _Withholding extends StatelessWidget {
  const _Withholding(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final figures = mapOf(data['figures']);
    // Entries of a company's own books name no supplier and no document, so there are none to go
    // through.
    final byDocument = data['at_home'] != null;
    String said(String key) => strings('legal.taxWork.withholding.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: Metric.from(figures[byDocument ? 'to_withhold' : 'base']),
          scope: coveredBy(context, desk),
        ),
        if (byDocument) ...[
          FigureStrip(
            basis: true,
            figures: [
              StripFigure(said('base'), Metric.from(figures['base'])),
              StripFigure(said('taken'), Metric.from(figures['withheld_on_documents'])),
              if (figures['left_out'] != null)
                StripFigure(
                  said('leftOut'),
                  Metric.from(figures['left_out']),
                  tone: PremierColors.of(context).warning,
                ),
            ],
          ),
          _Documents(desk, answer),
        ],
        WaysOn([
          if (desk.auth.opens(LegalModule.taxLedger))
            (
              title: strings('legal.taxWork.openLedger'),
              figure: null,
              signal: Signal.none,
              page: () => LegalModule.taxLedger.screen(desk.auth, desk.filters),
            ),
        ]),
        ExplainNotes([inLanguage(strings, meta['note'], meta['note_ar'])]),
      ],
    );
  }
}

/// The documents of the period, a page at a time, and which of them to look at.
class _Documents extends StatefulWidget {
  const _Documents(this.desk, this.first);

  final TaxDesk desk;

  /// The answer the page opened on: every document, its first page.
  final Json first;

  @override
  State<_Documents> createState() => _DocumentsState();
}

class _DocumentsState extends State<_Documents> {
  String _state = '';

  /// The documents of an answer, as a list is paged through.
  Json _paged(Json answer) => {'data': mapOf(answer['data'])['lines'], 'meta': answer['meta']};

  Future<Json> _ask(int page) async => _paged(
    await widget.desk.api.withholding({
      ...widget.desk.about,
      if (_state.isNotEmpty) 'state': _state,
      'page': page,
    }),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final (data, meta) = (mapOf(widget.first['data']), mapOf(widget.first['meta']));
    final atHome = counted(data['at_home']);
    final acts = StandingActs(context, widget.desk.auth, widget.desk.entity);
    String said(String key, [Json? args]) => strings('legal.taxWork.withholding.$key', args);

    if (meta['documents_withheld'] == true) {
      return Panel(title: said('documents'), rows: [NothingYet(said('hidden'))]);
    }

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                Semantics(
                  header: true,
                  child: Text(said('documents'), style: theme.textTheme.titleMedium),
                ),
                if (meta['names_withheld'] == true)
                  ProseText(
                    strings('legal.shared.namesWithheld'),
                    style: theme.textTheme.bodySmall,
                  ),
                if (atHome.isAvailable)
                  FigureRow(
                    start: Text(said('atHome'), style: theme.textTheme.bodyMedium),
                    end: Text(
                      formatsOf(context).count(atHome.count),
                      style: theme.textTheme.bodyLarge,
                    ),
                  ),
                ChoiceMenu<String>(
                  value: _state,
                  label: said('which'),
                  choices: [
                    ('', said('all')),
                    for (final one in rowsOf(data['states']))
                      if ((counted(one['documents']).count ?? 0) > 0)
                        (
                          '${one['key']}',
                          said('option', {
                            'label': inLanguage(strings, one['label'], one['label_ar']),
                            'n': isolated(formatsOf(context).count(one['documents'] as num?)),
                          }),
                        ),
                  ],
                  onChanged: (value) => setState(() => _state = value ?? ''),
                ),
              ],
            ),
          ),
          AsyncSection<Json>(
            key: ValueKey(_state),
            initial: _state.isEmpty ? _paged(widget.first) : null,
            load: () => _ask(1),
            builder: (context, first) => PagedRows(
              first: first,
              page: _ask,
              empty: ProseText(said('none'), style: theme.textTheme.bodyMedium),
              row: (line) =>
                  _Document(line, desk: widget.desk, acts: acts, mayAsk: meta['may_ask'] == true),
            ),
          ),
        ],
      ),
    );
  }
}

class _Document extends StatelessWidget {
  const _Document(this.line, {required this.desk, required this.acts, required this.mayAsk});

  final Json line;
  final TaxDesk desk;
  final StandingActs acts;
  final bool mayAsk;

  /// "Example Services FZE (United Arab Emirates)".
  String _supplier(Strings strings) {
    final supplier = mapOf(line['supplier']);
    final name = supplier['name_withheld'] == true
        ? strings('legal.taxWork.withholding.supplier')
        : named(supplier['name']);
    final country = countryName(strings, supplier['country']);

    return country == null ? name : '$name ($country)';
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final document = mapOf(line['document']);
    final treaty = mapOrNull(line['treaty']);
    final tax = Metric.from(line['tax']);
    final taken = Metric.from(line['withheld_on_document']);
    final why = sentenceOf(strings, line['why']);
    String said(String key, [Json? args]) => strings('legal.taxWork.withholding.$key', args);

    return RecordRow(
      title: named(document['number']),
      end: line['state'] == 'withheld'
          ? null
          : StateChip(
              inLanguage(strings, line['label'], line['label_ar']) ?? '',
              line['state'] == 'nothing_is_withheld' ? Signal.none : Signal.warning,
            ),
      lines: [
        said('line', {
          'supplier': _supplier(strings),
          'on': isolated(formatsOf(context).date('${document['date']}')),
        }),
        if (document['is_credit'] == true) said('credit'),
        if (mapOrNull(line['paid_for']) case final paid?)
          said('paidFor', {'what': inLanguage(strings, paid['label'], paid['label_ar'])}),
        if (taken.isAvailable && taken.decimal?.isZero == false)
          said('atSource', {'amount': amountIn(strings, taken)}),
        if (treaty != null) '${inLanguage(strings, treaty['label'], treaty['label_ar'])}.',
        if (treaty?['rate'] != null)
          said('treaty', {
            'rate': percentText(treaty!['rate']),
            'article': named(treaty['article']),
          }),
        why ?? tax.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
      ],
      children: [
        AmountLine(said('amount'), Metric.from(line['base'])),
        if (line['rate'] != null)
          FigureRow(
            start: Text(said('rate'), style: theme.textTheme.bodyMedium),
            end: Text(percentText(line['rate'])!, style: theme.textTheme.bodyLarge),
          ),
        AmountLine(said('tax'), tax, strong: true),
        if (treaty != null && mayAsk)
          if (treaty['determination_id'] == null)
            ActRow([acts.askTreaty(line)], done: (what) => settled(context, what))
          else if (desk.auth.opens(LegalModule.taxRegistrations))
            LinkText(
              said('question'),
              onTap: () =>
                  openAndReturn(context, TaxStandingScreen(auth: desk.auth, filters: desk.filters)),
            ),
      ],
    );
  }
}
