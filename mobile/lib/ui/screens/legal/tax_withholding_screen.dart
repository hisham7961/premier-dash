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
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'searched_list.dart' show PagedRows, RegisterTile;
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
    hasSides: true,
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
        lead: 'legal.taxWork.withholding.lead',
      );
    },
  );
}

String _supplierOf(Strings strings, Json line) => switch (mapOf(line['supplier'])) {
  {'name_withheld': true} => strings('legal.taxWork.withholding.supplier'),
  final supplier => named(supplier['name']),
};

/// Where the supplier is, and the number of the document: "United Arab Emirates, BILL/2026/0012".
String _whereAndWhich(Strings strings, Json line, [String? day]) => [
  ?countryName(strings, mapOf(line['supplier'])['country']),
  named(mapOf(line['document'])['number']),
  ?day,
].join(strings.isArabic ? '، ' : ', ');

/// Whether nobody has asked yet if this supplier may claim the rate of a treaty.
bool _isUnasked(Json line) => switch (mapOrNull(line['treaty'])) {
  final treaty? => treaty['determination_id'] == null,
  null => false,
};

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
    final lines = rowsOf(data['lines']);
    final unasked = byDocument && meta['may_ask'] == true
        ? lines.where(_isUnasked).firstOrNull
        : null;
    final ledger = desk.auth.opens(LegalModule.taxLedger)
        ? () => openAndReturn(context, LegalModule.taxLedger.screen(desk.auth, desk.filters))
        : null;
    String word(String key) => strings('legal.taxWork.withholding.$key');
    final said = [
      (word('lead'), Metric.from(figures[byDocument ? 'to_withhold' : 'base'])),
      if (byDocument) ...[
        (word('base'), Metric.from(figures['base'])),
        (word('taken'), Metric.from(figures['withheld_on_documents'])),
        if (figures['left_out'] != null) (word('leftOut'), Metric.from(figures['left_out'])),
      ],
    ];

    return Sides([
      ...gripped(
        context,
        above: (grip) =>
            _lead(context, grip, said, lines, isWhole: counted(meta['last_page']).count == 1),
        below: unasked == null
            ? null
            : (grip) => _Unasked(
                unasked,
                grip: grip,
                acts: StandingActs(context, desk.auth, desk.entity),
              ),
      ),
      if (byDocument)
        Aside(_Documents(desk, answer, ledger: ledger))
      else if (ledger != null)
        Aside(
          RowPanel(
            children: [
              EntryRow(name: strings('legal.taxWork.openLedger'), goesOn: true, onTap: ledger),
            ],
          ),
        ),
      ExplainNotes([
        for (final MapEntry(key: why, value: names) in Basis.of(strings, said).entries)
          names.length == said.length ? why : '${formatsOf(context).list(names)}: $why',
        inLanguage(strings, meta['note'], meta['note_ar']),
      ]),
    ]);
  }

  /// What is to be held back, from whom, and out of how much. [isWhole] where every document of the period is among
  /// [lines]: only then are the bodies all of the figure.
  Widget _lead(
    BuildContext context,
    Cuts? grip,
    List<(String, Metric)> figures,
    List<Json> lines, {
    required bool isWhole,
  }) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxWork.withholding.$key');
    final held = [
      for (final line in lines)
        if (Metric.from(line['tax']) case Metric(:final decimal?, isAvailable: true)
            when !decimal.isZero && !decimal.negative)
          (line, decimal),
    ];
    final lead = figures.first.$2;

    return Tile(
      title: said('lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (lead.isAvailable)
              Figure(lead, size: FigureSize.lead)
            else
              LeadWord(strings('metric.unavailable')),
            if (isWhole && held.length > 1 && held.length < 9)
              InHue(
                (hues) => hues.coral,
                child: Bodies(
                  [for (final (line, tax) in held) Body(_supplierOf(strings, line), tax)],
                  says: said('lead'),
                  measure: Measure(
                    currency: lead.currency ?? '',
                    decimals: lead.displayDecimals ?? 0,
                  ),
                  high: 128,
                ),
              ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (figures.length > 1)
                  EntryRow(name: figures[1].$1, figure: Figure(figures[1].$2)),
                if (figures.length > 3)
                  EntryRow(
                    name: figures[3].$1,
                    figure: Figure(figures[3].$2, tone: context.hues.amber.hue),
                  ),
              ],
            ),
            if (whyOfEach(strings, figures) case final why when why.isNotEmpty)
              SmallWords([...why]),
            if (grip != null || figures.length > 2)
              AboveGrip(
                grip,
                child: figures.length > 2
                    ? EntryRow(name: figures[2].$1, figure: Figure(figures[2].$2))
                    : null,
              ),
          ],
        ),
      ),
    );
  }
}

/// The first supplier whose treaty nobody has asked about: who it is, what is held back until then, and the question.
class _Unasked extends StatelessWidget {
  const _Unasked(this.line, {required this.grip, required this.acts});

  final Json line;
  final Cuts? grip;
  final StandingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final treaty = mapOf(line['treaty']);
    final tax = Metric.from(line['tax']);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: NameText(_supplierOf(strings, line), style: context.type.titleMedium),
            ),
            Text(
              '${inLanguage(strings, treaty['label'], treaty['label_ar'])}.',
              style: context.type.bodyLarge,
            ),
            EntryRow(name: strings('legal.taxWork.withholding.tax'), figure: Figure(tax)),
            SmallWords([
              ...whyMissing(strings, [tax]),
              _whereAndWhich(strings, line),
            ]),
            ActRow(
              [acts.askTreaty(line, isMain: true)],
              fill: true,
              done: (what) => settled(context, what),
            ),
          ],
        ),
      ),
    );
  }
}

/// The documents of the period, a page at a time, and which of them to look at.
class _Documents extends StatefulWidget {
  const _Documents(this.desk, this.first, {required this.ledger});

  final TaxDesk desk;

  /// The answer the page opened on: every document, its first page.
  final Json first;

  /// What is owed and paid. Null for a reader it stays closed to.
  final VoidCallback? ledger;

  @override
  State<_Documents> createState() => _DocumentsState();
}

class _DocumentsState extends State<_Documents> {
  String _state = '';

  Json get _data => mapOf(widget.first['data']);

  /// The documents of an answer, as a list is paged through.
  Json _paged(Json answer) => {'data': mapOf(answer['data'])['lines'], 'meta': answer['meta']};

  Future<Json> _ask(int page) async => _paged(
    await widget.desk.api.withholding({
      ...widget.desk.about,
      if (_state.isNotEmpty) 'state': _state,
      'page': page,
    }),
  );

  /// Every state a document of the period is in, with how many are.
  List<(String, String)> _choices(Strings strings) => [
    ('', strings('legal.taxWork.withholding.all')),
    for (final one in rowsOf(_data['states']))
      if ((counted(one['documents']).count ?? 0) > 0)
        (
          '${one['key']}',
          strings('legal.taxWork.withholding.option', {
            'label': inLanguage(strings, one['label'], one['label_ar']),
            'n': isolated(formatsOf(context).count(one['documents'] as num?)),
          }),
        ),
  ];

  Future<void> _narrow() async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.taxWork.withholding.which'),
      value: _state,
      choices: [for (final (key, words) in _choices(strings)) (key, words, null)],
    );
    if (chosen != null && mounted) setState(() => _state = chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final meta = mapOf(widget.first['meta']);
    final atHome = counted(_data['at_home']);
    final acts = StandingActs(context, widget.desk.auth, widget.desk.entity);
    String said(String key) => strings('legal.taxWork.withholding.$key');
    final foot = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (atHome.isAvailable)
          EntryRow(name: said('atHome'), figureText: formats.count(atHome.count)),
        if (widget.ledger case final open?)
          EntryRow(name: strings('legal.taxWork.openLedger'), goesOn: true, onTap: open),
      ],
    );

    if (meta['documents_withheld'] == true) {
      return RowPanel(title: said('documents'), about: said('hidden'), children: [foot]);
    }

    return AsyncSection<Json>(
      key: ValueKey(_state),
      called: said('documents'),
      panel: true,
      initial: _state.isEmpty ? _paged(widget.first) : null,
      load: () => _ask(1),
      builder: (context, first) {
        final total = counted(mapOf(first['meta'])['total']).count ?? rowsOf(first['data']).length;

        return PagedRows(
          first: first,
          page: _ask,
          empty: SmallWords([said('none')]),
          frame: (rows, list) => RegisterTile(
            counts: '${said('documents')}: ${formats.count(total)}',
            shown: rows.length,
            total: total,
            onNarrow: _narrow,
            picks: [
              if (_state.isNotEmpty)
                ScopePick(
                  label: said('which'),
                  value: _choices(strings).firstWhere((one) => one.$1 == _state).$2,
                  onTap: _narrow,
                ),
              if (meta['names_withheld'] == true)
                SmallWords([strings('legal.shared.namesWithheld')]),
            ],
            list: list,
            foot: foot,
          ),
          row: (line) =>
              _Document(line, desk: widget.desk, acts: acts, mayAsk: meta['may_ask'] == true),
        );
      },
    );
  }
}

/// Whom a document is from and what is held back on it; what that rests on opens under it.
class _Document extends StatelessWidget {
  const _Document(this.line, {required this.desk, required this.acts, required this.mayAsk});

  final Json line;
  final TaxDesk desk;
  final StandingActs acts;
  final bool mayAsk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final document = mapOf(line['document']);
    final tax = Metric.from(line['tax']);
    final isUsual = line['state'] == 'withheld';

    return FoldRow(
      name: _supplierOf(strings, line),
      about: _whereAndWhich(
        strings,
        line,
        isolated(formatsOf(context).dayInList('${document['date']}')),
      ),
      state: isUsual
          ? null
          : NewsMark(
              inLanguage(strings, line['label'], line['label_ar']) ?? '',
              news: line['state'] == 'nothing_is_withheld' ? News.calm : News.watch,
            ),
      figure: tax.isAvailable ? Figure(tax) : null,
      within: _within,
    );
  }

  Widget _within(BuildContext context) {
    final strings = Strings.of(context);
    final document = mapOf(line['document']);
    final treaty = mapOrNull(line['treaty']);
    final tax = Metric.from(line['tax']);
    final taken = Metric.from(line['withheld_on_document']);
    final why = sentenceOf(strings, line['why']);
    String said(String key, [Json? args]) => strings('legal.taxWork.withholding.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(name: said('amount'), figure: Figure(Metric.from(line['base']))),
        if (line['rate'] != null)
          EntryRow(name: said('rate'), figureText: percentText(line['rate'])),
        if (!tax.isAvailable) EntryRow(name: said('tax'), figure: Figure(tax)),
        SmallWords([
          isolated(formatsOf(context).date('${document['date']}')),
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
        ]),
        if (treaty != null && mayAsk)
          if (_isUnasked(line))
            ActRow([acts.askTreaty(line)], done: (what) => settled(context, what))
          else if (desk.auth.opens(LegalModule.taxRegistrations))
            LeadsOn(
              said('question'),
              () =>
                  openAndReturn(context, TaxStandingScreen(auth: desk.auth, filters: desk.filters)),
            ),
      ],
    );
  }
}
