/// One record, in full: an order, an invoice, a product.
///
/// Written out field by field, not walked over whatever the endpoint happened to return.
/// The generic version printed the API's own key names as labels — "amount untaxed",
/// "invoice status", "customer · partner id" — in English, down the middle of an Arabic
/// screen, with Odoo's raw codes as the values and an internal partner id among them. A
/// field added on the server now needs a line here, which is the right price for a screen
/// the owner reads.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart';
import '../../models/duties.dart' show saidOf;
import '../../models/metric.dart';
import '../../models/records.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/metrics.dart';
import '../widgets/own_page.dart';
import '../widgets/performance.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'record_news.dart';
import 'legal/crossing_link.dart';
import 'legal/product_markets_card.dart';

/// Which endpoint a detail screen reads.
enum RecordKind { order, invoice, product, payment, delivery }

class RecordDetailScreen extends StatefulWidget {
  const RecordDetailScreen._({
    required this.auth,
    required this.id,
    required this.title,
    required this.kind,
    this.filters,
  });

  factory RecordDetailScreen.order({
    required AuthController auth,
    required int id,
    required String title,
    FiltersController? filters,
  }) => RecordDetailScreen._(
    auth: auth,
    id: id,
    title: title,
    kind: RecordKind.order,
    filters: filters,
  );

  factory RecordDetailScreen.invoice({
    required AuthController auth,
    required int id,
    required String title,
    FiltersController? filters,
  }) => RecordDetailScreen._(
    auth: auth,
    id: id,
    title: title,
    kind: RecordKind.invoice,
    filters: filters,
  );

  /// A product, and how it has sold over the global filter's period where one is given.
  factory RecordDetailScreen.product({
    required AuthController auth,
    required int id,
    required String title,
    FiltersController? filters,
  }) => RecordDetailScreen._(
    auth: auth,
    id: id,
    title: title,
    kind: RecordKind.product,
    filters: filters,
  );

  factory RecordDetailScreen.payment({
    required AuthController auth,
    required int id,
    required String title,
    FiltersController? filters,
  }) => RecordDetailScreen._(
    auth: auth,
    id: id,
    title: title,
    kind: RecordKind.payment,
    filters: filters,
  );

  factory RecordDetailScreen.delivery({
    required AuthController auth,
    required int id,
    required String title,
  }) => RecordDetailScreen._(auth: auth, id: id, title: title, kind: RecordKind.delivery);

  final AuthController auth;
  final int id;
  final String title;
  final RecordKind kind;

  /// The global period. The product's own figures depend on it; an order's and an invoice's
  /// do not, but a question asked from their screen is still asked under the scope the rest
  /// of the app is reading under, so it is carried here too.
  final FiltersController? filters;

  /// Which of these records the assistant can be asked about. Payments and deliveries are
  /// not subjects the server offers, so their screens draw no button.
  String? get askKind => switch (kind) {
    RecordKind.order => AskSubject.order,
    RecordKind.invoice => AskSubject.invoice,
    RecordKind.product => AskSubject.product,
    RecordKind.payment || RecordKind.delivery => null,
  };

  @override
  State<RecordDetailScreen> createState() => _RecordDetailScreenState();
}

class _RecordDetailScreenState extends State<RecordDetailScreen> {
  /// Changing the period rebuilds the whole screen, which re-runs [AsyncView]'s load.
  Key _reload = UniqueKey();

  @override
  void initState() {
    super.initState();
    widget.filters?.addListener(_periodChanged);
    // §15: a record's counterparty is labelled with whatever this business calls a customer.
    // The shell fetches the profile; this redraws the label if the answer lands while the
    // record is open. It does not re-fetch the record — only the word around it changed.
    widget.auth.terminology.addListener(_onTerminology);
  }

  @override
  void dispose() {
    widget.filters?.removeListener(_periodChanged);
    widget.auth.terminology.removeListener(_onTerminology);
    super.dispose();
  }

  void _periodChanged() {
    if (mounted) setState(() => _reload = UniqueKey());
  }

  void _onTerminology() {
    if (mounted) setState(() {});
  }

  /// What this business calls a customer, or the default label — V3 §15.
  ///
  /// Both record screens that name a counterparty go through this, so an order and an invoice
  /// never disagree about the word: a screen that said "Subscriber" on one and "Customer" on
  /// the other would be worse than one that said "Customer" on both.
  String _customerLabel(Strings strings, String key) =>
      widget.auth.terminology.term('customer', strings(key), arabic: strings.isArabic);

  late String _title = widget.title;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;
    final id = widget.id;
    final kind = widget.kind;

    return OwnPage(
      auth: widget.auth,
      page: widget.kind.name,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(_title),
          actions: [
            if (widget.filters != null && widget.askKind != null)
              AskAboutButton(
                auth: auth,
                filters: widget.filters!,
                subject: AskSubject(kind: widget.askKind!, id: '$id', label: _title),
                compact: true,
              ),
            if (widget.filters != null && kind == RecordKind.product)
              FilterButton(filters: widget.filters!),
          ],
        ),
        body: AsyncView<Map<String, dynamic>>(
          key: _reload,
          skeleton: const PageShape(),
          // Reached by its address it has no name yet: the record brings its own.
          onLoaded: (data) {
            final own = data['number'] ?? data['name'] ?? data['reference'];
            if (widget.title.isEmpty && own is String && own != _title) {
              setState(() => _title = own);
            }
          },
          load: () => switch (kind) {
            RecordKind.order => auth.records.order(id),
            RecordKind.invoice => auth.records.invoice(id),
            RecordKind.product => auth.records.product(id, widget.filters?.query),
            RecordKind.payment => auth.records.payment(id),
            RecordKind.delivery => auth.records.delivery(id),
          },
          builder: (context, data, state) {
            if (data.isEmpty) {
              return StateBlock(state: LoadState.empty, body: strings('state.empty'));
            }

            return PageBody(
              hasSides: true,
              cautions: _cautions(strings, data),
              pieces: [
                Sides(switch (kind) {
                  RecordKind.order => _order(context, data),
                  RecordKind.invoice => _invoice(context, data),
                  RecordKind.product => _product(context, data),
                  RecordKind.payment => _payment(context, data),
                  RecordKind.delivery => _delivery(context, data),
                }),
              ],
            );
          },
        ),
      ),
    );
  }

  /// What has to be known before a payment is read: that it is no money received from anybody, or that nobody said
  /// whether it is. It is kept out of collections because nobody answered, and not because the answer was no.
  List<Caution> _cautions(Strings strings, Map<String, dynamic> data) => [
    if (widget.kind == RecordKind.payment && data['is_internal_transfer'] == true)
      Caution(
        title: strings('payments.transfer'),
        body: strings('payments.transferNote'),
        news: News.watch,
        sign: Signs.swap,
      ),
    if (widget.kind == RecordKind.payment &&
        data.containsKey('is_internal_transfer') &&
        data['is_internal_transfer'] == null)
      Caution(
        title: strings('payments.transferUnknown'),
        body: strings('payments.transferUnknownNote'),
        news: News.watch,
        sign: Signs.help,
      ),
  ];

  /// The facts of the record that its head does not say, and where they were read from. They stand last.
  Widget _facts(BuildContext context, Map<String, dynamic> data, List<(String, Widget?)> rows) =>
      Aside(
        Tile(
          title: Strings.of(context)('details.title'),
          child: _Fields([
            ...rows,
            ..._source(context, data),
            (
              Strings.of(context)('details.syncedAt'),
              _text(
                Formats(Strings.of(context).locale.languageCode)
                    .dateTime(data['synced_at'] as String?),
              ),
            ),
          ]),
        ),
      );

  // ---------------------------------------------------------------- order

  List<Widget> _order(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final currency = data['currency'] as String?;
    final customer = (data['customer'] as Map?)?.cast<String, dynamic>() ?? const {};
    final state = '${data['state'] ?? ''}';
    final items = (data['items'] as List?) ?? const [];

    return [
      // Whose order it is and what it comes to, in the first view: the total was the third card down, under the
      // facts and over the lines, so the question a reader opens an order to answer was a scroll away. The state
      // stands beside it, and only where it is not the usual one.
      SubjectHead(
        '${customer['name'] ?? '—'}',
        kind: _customerLabel(strings, 'orders.customer'),
        about: formats.dateTime(data['date_order'] as String?),
        states: [
          if (state.isEmpty)
            NewsMark(strings('metric.unavailable'), news: News.watch)
          else
            NewsMark(strings.or('orders.states.$state', state), news: orderNews(state)),
        ],
        figure: Figure(
          _Totals._of(
            data['amount_total'],
            currency: currency,
            decimals: moneyDecimals([data['currency_decimals'] as int?]),
          ),
          size: FigureSize.lead,
        ),
      ),
      _lines(context, data, items, currency),
      Aside(
        _Totals(
          currency: currency,
          decimals: data['currency_decimals'] as int?,
          rows: [
            (strings('orders.untaxed'), data['amount_untaxed']),
            (strings('orders.tax'), data['amount_tax']),
          ],
          total: (strings('orders.total'), data['amount_total']),
        ),
      ),
      _facts(context, data, [
        (strings('orders.delivery'), _chip(strings, 'orders.delivery.', data['delivery_status'])),
        (strings('orders.billing'), _chip(strings, 'orders.billing.', data['invoice_status'])),
        (strings('orders.salesperson'), _text(data['salesperson'])),
        (strings('orders.reference'), _text(data['customer_reference'])),
      ]),
    ];
  }

  // -------------------------------------------------------------- invoice

  List<Widget> _invoice(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final currency = data['currency'] as String?;
    final customer = (data['customer'] as Map?)?.cast<String, dynamic>() ?? const {};
    final payment = data['payment_state'] as String?;
    final state = '${data['state'] ?? ''}';
    final overdue = data['days_overdue'] as int?;
    final items = (data['items'] as List?) ?? const [];

    return [
      // Whom it is owed by, what it comes to, and whether it is late: the three things a reader opens an invoice
      // for, in the first view. A credit note says so here, because it changes what the figure under it means.
      SubjectHead(
        '${customer['name'] ?? '—'}',
        // A bill is owed to a supplier, whatever the field it comes in is called.
        kind: '${data['move_type'] ?? ''}'.startsWith('in_')
            ? strings('purchases.supplier')
            : _customerLabel(strings, 'invoices.customer'),
        about: strings('invoices.due', {'date': formats.date(data['due_date'] as String?)}),
        states: [
          if (data['is_credit_note'] == true)
            NewsMark(strings('invoices.creditNote'), sign: Signs.back),
          if (overdue != null && overdue > 0)
            NewsMark(strings.plural('invoices.overdueBy', overdue), news: News.critical)
          else if (payment != null)
            NewsMark(
              strings.or('invoices.paymentStates.$payment', payment),
              news: invoicePaymentNews(payment),
            ),
        ],
        figure: Figure(
          _Totals._of(
            data['amount_total'],
            currency: currency,
            decimals: moneyDecimals([data['currency_decimals'] as int?]),
          ),
          size: FigureSize.lead,
        ),
        drawing: _StillOpen(data),
      ),
      _lines(context, data, items, currency),
      Aside(
        _Totals(
          currency: currency,
          decimals: data['currency_decimals'] as int?,
          rows: [
            (strings('orders.untaxed'), data['amount_untaxed']),
            (strings('orders.tax'), data['amount_tax']),
            if (!_StillOpen.isPart(data) && !_StillOpen.isToldByState(data))
              (strings('invoices.outstanding'), data['amount_outstanding']),
          ],
          total: (strings('invoices.total'), data['amount_total']),
          // Odoo's own conversion into the books' currency. Shown only when it is a different
          // currency, and always with the sentence that says it is not the same money.
          footnote: data['company_currency'] != null && data['company_currency'] != currency
              ? (
                  strings('invoices.companyTotal'),
                  data['amount_total_signed_company'],
                  '${data['company_currency']}',
                  data['company_currency_decimals'] as int?,
                  strings('invoices.companyNote'),
                )
              : null,
        ),
      ),
      _facts(context, data, [
        (strings('invoices.date'), _text(formats.date(data['invoice_date'] as String?))),
        // A document that is in the books is the usual one. Any other state changes what its figures mean.
        if (state != 'posted')
          (strings('invoices.state'), _text(strings.or('invoices.states.$state', state))),
        // In the head stands how late it is, and the payment beside it is said here.
        if (payment != null && overdue != null && overdue > 0)
          (
            strings('invoices.paymentState'),
            _text(strings.or('invoices.paymentStates.$payment', payment)),
          ),
        (strings('invoices.source'), _text(data['source_document'])),
      ]),
      if (data['ledger_items'] is Map)
        Aside(_ledgerItems(context, (data['ledger_items'] as Map).cast<String, dynamic>())),
      if (widget.filters case final filters?
          when widget.auth.user?.opens('legal.crossing-document') ?? false)
        CrossingLink(auth: widget.auth, filters: filters, invoice: data),
    ];
  }

  /// The ledger's own record of an invoice, in a card of its own and never among its lines.
  ///
  /// The owner's report asks for both halves: the lines of the document hold only what Odoo counts
  /// as a line of the document, and *"do not mix accounting entries with commercial product
  /// lines"*. This is where the rest of the move went, so an owner who watched four rows leave an
  /// invoice can see where they are.
  ///
  /// It says how much of itself is missing, and that is the part that matters. `LedgerDisclosure`
  /// is an allowlist over five account shapes, and two legs of an ordinary invoice are none of
  /// them — the tax is a liability, the valuation half of the cost is a current asset — so even
  /// the most privileged reader sees three legs of five. A list of journal items that quietly does
  /// not balance would be a lie told by omission, so the count and the balance both say what they
  /// are.
  Widget _ledgerItems(BuildContext context, Map<String, dynamic> ledger) {
    final strings = Strings.of(context);
    final state = '${ledger['state']}';
    final lines = (ledger['lines'] as List?) ?? const [];

    if (state != 'ok') {
      return Tile(
        title: strings('ledger.items'),
        child: _Unavailable(
          title: state == 'not_permitted' ? strings('state.forbidden') : strings('state.empty'),
          // The server's own sentence, already in the reader's language. Restating it here would
          // be a second wording free to drift from the rule it describes.
          body:
              '${(strings.locale.languageCode == 'ar' ? ledger['reason_ar'] : ledger['reason']) ?? ledger['reason'] ?? ''}',
        ),
      );
    }

    if (lines.isEmpty) {
      return Tile(
        title: strings('ledger.items'),
        child: _Unavailable(title: strings('state.empty'), body: strings('ledger.note')),
      );
    }

    final decimals = moneyDecimals([(lines.first as Map)['company_currency_decimals']]);

    // An accountant opens it; whoever reads the invoice is told that it is there and what it is.
    final isPartial = ledger['partial'] == true;

    return Tile(
      child: FoldRow(
        name: strings('ledger.items'),
        // That lines of it are missing is told before it is opened.
        about: isPartial
            ? strings('ledger.partial', {
                'shown': ledger['lines_shown'],
                'total': ledger['lines_in_entry'],
              })
            : strings('ledger.note'),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (isPartial) ...[
              const SizedBox(height: Space.two),
              if (saidOf(strings, ledger['incomplete']) case final why?)
                ProseText(why, style: context.type.bodySmall),
              ProseText(strings('ledger.note'), style: context.type.bodySmall),
            ],
            const SizedBox(height: 4),
            for (final line in lines.whereType<Map>())
              _LedgerLine(line: line.cast<String, dynamic>(), decimals: decimals),
            // A balance is a statement about a whole entry, and none comes with a part of one.
            if (ledger['balance_shown'] != null) ...[
              const Divider(height: 18),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      strings('ledger.balanceShown'),
                      style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
                    ),
                  ),
                  const SizedBox(width: 12),
                  MoneyText(
                    ledger['balance_shown'],
                    currency: '${ledger['currency'] ?? ''}',
                    decimals: decimals,
                    style: context.type.bodyLarge?.copyWith(
                      fontSize: TypeStep.one,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// What the document is actually made of — and, where it is not drawn, why not.
  ///
  /// Three states, not two, and the difference between them is a fact about the business rather
  /// than a detail of this screen:
  ///
  ///  - the lines, where there are lines;
  ///  - **the lines were withheld**, which the order endpoint says in as many words: `items: null`
  ///    with `items_unavailable_reason: 'not_permitted'` for a reader without
  ///    `sales.view_order_detail`;
  ///  - **the document has none**, which `items: []` says — a quotation nobody has typed anything
  ///    into yet.
  ///
  /// The card used to be drawn only `if (items.isNotEmpty)`, so both of the last two rendered as
  /// nothing at all: an order whose lines this reader may not see looked exactly like an order
  /// with nothing on it, and both looked like a screen that had simply stopped after the totals.
  /// That was already wrong and note ٣ makes it reachable — the owner now arrives here by tapping
  /// a row on a customer's screen rather than only from the orders list, and "ما بظهرلي محتويات
  /// الطلب" is the complaint this card exists to answer. (The web had the opposite half of the
  /// same bug: it drew the refusal for *every* empty list, so an order with genuinely no lines
  /// blamed the reader's permissions. Cluster C fixed that one; this is the handset's.)
  ///
  /// A note line counts as a line here. `_Line` draws Odoo's section headers and notes in italic
  /// without figures, so they are shown rather than filtered — but even if they were not, an order
  /// whose only row is a section header has something on it, and saying it has nothing would be
  /// the same mistake in a smaller place.
  Widget _lines(
    BuildContext context,
    Map<String, dynamic> data,
    List<dynamic> items,
    String? currency,
  ) {
    final strings = Strings.of(context);
    // Missing and null read alike: the invoice endpoint always sends the key and the order
    // endpoint nulls it, and a build whose key had been renamed should say "not shown" rather
    // than invent an empty document.
    final withheld = data['items'] == null;

    // A document without lines says so in one line, and keeps the room of a piece for what has some.
    if (!withheld && items.isEmpty) return _NoLines(strings('orders.noLines'));

    return Tile(
      title: withheld ? strings('orders.linesTitle') : strings.plural('orders.lines', items.length),
      child: withheld
          ? _Unavailable(
              title: strings('state.forbidden'),
              body: _withheldReason(strings, data['items_unavailable_reason']),
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final line in items.whereType<Map>())
                  _Line(
                    line: line.cast<String, dynamic>(),
                    most: items
                        .whereType<Map>()
                        .map((one) => _Line.amountOf(one)?.abs() ?? 0)
                        .fold(0.0, math.max),
                    currency: currency,
                    decimals: data['currency_decimals'] as int?,
                  ),
                // What is not known about them, in the server's own words.
                for (final remark
                    in ((data['items_remarks'] as List?) ?? const []).whereType<Map>())
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: ProseText(
                      '${remark[strings.locale.languageCode] ?? remark['en'] ?? ''}',
                      style: context.type.bodySmall?.copyWith(
                        fontSize: TypeStep.zero,
                        color: context.shades.text3,
                      ),
                    ),
                  ),
              ],
            ),
    );
  }

  /// Why the lines were withheld, in a sentence about lines.
  ///
  /// `not_permitted` is the only code the order endpoint sends, and it gets the specific sentence
  /// — the same one the web prints — rather than the metric dictionary's generic "your role does
  /// not include this figure", which is about a figure and these are a document's contents. Any
  /// other code falls back to that dictionary, so a code this build has no sentence for degrades
  /// to a sentence rather than reaching the screen as a code.
  ///
  /// The sentence names an order because an order is the only document whose lines this platform
  /// withholds: `InvoiceController::show()` has no such gate and always sends the key. If one is
  /// ever added there, this wants a sentence of its own rather than a wider wording here — an
  /// invoice is not an order, and a reader told about "order line detail" on an invoice would go
  /// looking for the wrong permission.
  String _withheldReason(Strings strings, Object? reason) =>
      reason == null || reason == 'not_permitted'
      ? strings('orders.detailForbidden')
      : strings.or('metric.reason.$reason', strings('orders.detailForbidden'));

  // -------------------------------------------------------------- product

  /// A product opens on how it has sold, not on what its SKU is.
  ///
  /// Someone who navigates to a product already knows which product it is. The catalogue
  /// fields are kept, below, because the unit and the list price are worth a glance and
  /// nowhere else on the phone carries them.
  List<Widget> _product(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final currency = data['currency'] as String?;
    final brand = (data['brand'] as Map?)?.cast<String, dynamic>();
    final active = data['active'] == true;
    final cost = data['cost'];
    final hasCost = cost != null && '$cost'.isNotEmpty && (double.tryParse('$cost') ?? 0) > 0;
    final performance = Performance.from(data['performance']);

    return [
      // The product's own precision, which is what the currency printed beside these
      // figures belongs to. (That the currency printed is the product's at all, while the
      // figures themselves are stated in the reporting currency, is a separate defect
      // recorded in the review's `PHASE_D_FINDINGS.md`: the repository drops the `meta`
      // block this screen would need to tell them apart.)
      ...productPerformance(
        context,
        performance,
        currency,
        decimals: data['currency_decimals'] as int?,
      ),
      // One card for what the record says about itself. On hand is left out where the
      // warehouse panel above already carries it, broken down and totalled.
      Aside(
        Tile(
          title: strings('products.catalogue'),
          // A product that is still sold is the usual case and says nothing; one that has been
          // withdrawn from the catalogue is what a reader needs to see.
          beside: active ? null : NewsMark(strings('products.inactive'), news: News.watch),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _Fields([
                (strings('products.sku'), _text(data['sku'])),
                ..._source(context, data),
                (strings('products.brand'), _text(brand?['name'])),
                (strings('products.uom'), _text(data['unit'])),
                (strings('products.barcode'), _text(data['barcode'])),
                (
                  strings('products.price'),
                  MoneyText(
                    data['list_price'],
                    currency: currency,
                    decimals: moneyDecimals([data['currency_decimals']]),
                  ),
                ),
                (
                  strings('products.cost'),
                  hasCost
                      ? MoneyText(
                          cost,
                          currency: data['cost_currency'] as String? ?? currency,
                          decimals: moneyDecimals([
                            data['cost_currency_decimals'],
                            data['currency_decimals'],
                          ]),
                        )
                      : _muted(context, strings('products.costNotRecorded')),
                ),
                if (!performance.warehousesAvailable || performance.warehouses.isEmpty)
                  (
                    strings('products.onHand'),
                    MetricText(
                      Metric.from({
                        'state': 'ok',
                        'value': data['quantity_on_hand'],
                        'meta': const {'unit': 'units'},
                      }),
                      strong: true,
                    ),
                  ),
                (
                  strings('details.syncedAt'),
                  _text(formats.dateTime(data['synced_at'] as String?)),
                ),
              ]),
              // §17: a standard cost held today is not the cost a sale was made at, and the
              // profit above is built from the latter. Saying so costs one line.
              if (hasCost) ...[
                const SizedBox(height: 10),
                Text(
                  strings('products.catalogueCost'),
                  style: context.type.bodySmall?.copyWith(
                    color: context.shades.text3,
                    fontSize: TypeStep.zero,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
      // Whether it may be sold somewhere belongs beside how it sells. Only for those who can open
      // the file behind it.
      if (widget.filters case final filters? when widget.auth.user?.opens('legal.product') ?? false)
        Aside(ProductMarketsCard(auth: widget.auth, filters: filters, product: widget.id)),
    ];
  }

  // -------------------------------------------------------------- payment

  /// A payment, and what it settled.
  ///
  /// The allocation block has three answers and they are not interchangeable: it settled
  /// these invoices, it settled nothing because it is sitting on account, or the records
  /// needed to tell cannot be read. The third is said in words. An empty list would be read
  /// as the second, and that is a different statement about the business.
  List<Widget> _payment(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final partner = (data['partner'] as Map?)?.cast<String, dynamic>() ?? const {};
    final state = '${data['state'] ?? ''}';
    final journal = '${data['journal_type'] ?? ''}';
    final settles = (data['settles'] as List?) ?? const [];
    final unreadable = data['settles_state'] == 'unavailable';
    final arabic = Localizations.localeOf(context).languageCode == 'ar';
    final reason = '${(arabic ? data['settles_reason_ar'] : data['settles_reason']) ?? ''}';

    final auth = widget.auth;
    final inbound = data['payment_type'] == 'inbound';

    return [
      // Whom the money moved with and how much of it, in the first view. The amount was a row among nine facts
      // with its label on the other side of the line; it is the figure of the record now, drawn in the colour
      // the system keeps for money in and money out, with the word beside it.
      SubjectHead(
        '${partner['name'] ?? '—'}',
        kind: strings('payments.partner'),
        about: formats.facts([
          strings(inbound ? 'payments.inbound' : 'payments.outbound'),
          formats.date(data['date'] as String?),
        ]),
        states: [
          if (state.isNotEmpty)
            NewsMark(strings.or('payments.states.$state', state), news: paymentNews(state)),
        ],
        // The colour is asked of the black piece it stands on, and not of the page behind it.
        figure: Builder(
          builder: (context) => Figure(
            _Totals._of(
              data['amount'],
              currency: data['currency'] as String?,
              decimals: moneyDecimals([data['currency_decimals']]),
            ),
            size: FigureSize.lead,
            tone: inbound ? context.shades.inflow : context.shades.outflow,
          ),
        ),
      ),
      Tile(
        title: strings('payments.settles'),
        child: unreadable
            ? _Unavailable(title: strings('payments.settlesUnknown'), body: reason)
            : settles.isEmpty
            ? _Unavailable(
                title: strings('payments.onAccount'),
                body: strings('payments.onAccountNote'),
              )
            : Column(
                children: [
                  for (final row in settles.whereType<Map>())
                    _Allocation(
                      row: row.cast<String, dynamic>(),
                      auth: auth,
                      filters: widget.filters,
                    ),
                ],
              ),
      ),
      _facts(context, data, [
        if (journal.isNotEmpty)
          (strings('payments.journal'), _text(strings.or('payments.journals.$journal', journal))),
        (
          strings('payments.reconciled'),
          _text(strings(data['is_reconciled'] == true ? 'app.yes' : 'app.no')),
        ),
        (strings('payments.memo'), _text(data['memo'])),
      ]),
    ];
  }

  // ------------------------------------------------------------- delivery

  List<Widget> _delivery(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final partner = (data['partner'] as Map?)?.cast<String, dynamic>() ?? const {};
    final state = '${data['state'] ?? ''}';
    final kind = '${data['kind'] ?? ''}';
    final order = (data['order'] as Map?)?.cast<String, dynamic>();
    final lines = (data['lines'] as List?) ?? const [];
    final late = data['is_late'] == true;

    return [
      // Whom the movement is for, what kind it is and when it is due or was done. A transfer carries no money,
      // so what leads it is the day: the one thing a reader opens it to check.
      SubjectHead(
        '${partner['name'] ?? '—'}',
        kind: '${strings.or('deliveries.kinds.$kind', kind)} · ${strings('deliveries.partner')}',
        about: data['completed_at'] == null
            ? strings('deliveries.scheduledFor', {
                'date': formats.dateTime(data['scheduled_at'] as String?),
              })
            : strings('deliveries.completedOn', {
                'date': formats.dateTime(data['completed_at'] as String?),
              }),
        states: [
          if (late)
            NewsMark(
              strings.plural('deliveries.daysLate', data['days_late'] as int? ?? 0),
              news: News.critical,
            ),
          if (state.isNotEmpty)
            NewsMark(strings.or('deliveries.states.$state', state), news: deliveryNews(state)),
        ],
      ),
      if (lines.isEmpty)
        _NoLines(strings('deliveries.noLines'))
      else
        Tile(
          title: strings('deliveries.lines'),
          child: Column(
            children: [
              for (final line in lines.whereType<Map>())
                _Movement(line: line.cast<String, dynamic>()),
            ],
          ),
        ),
      _facts(context, data, [
        // The day it was done leads; the day it was due is among the facts.
        if (data['completed_at'] != null)
          (
            strings('deliveries.scheduled'),
            _text(formats.dateTime(data['scheduled_at'] as String?)),
          )
        else
          (strings('deliveries.completed'), _text(strings('deliveries.notYet'))),
        (strings('deliveries.source'), _text(data['source_document'])),
        if (order != null)
          (
            strings(
              order['kind'] == 'purchase' ? 'deliveries.purchaseOrder' : 'deliveries.salesOrder',
            ),
            _text(order['number']),
          ),
      ]),
    ];
  }

  // --------------------------------------------------------------- pieces

  /// Which company, and which connected Odoo account, this record came out of.
  ///
  /// V3 §21–§25 name both in words: §22 lists "source company" and "source connection" among
  /// an order's fields, §23 and §24 repeat it, §25 asks a product for its source. Two of the
  /// owner's Odoo databases both number an order SO0042, and a screen headed SO0042 with a
  /// customer and a total under it is the same screen for both.
  ///
  /// Metadata, so it is two quiet rows in the facts block and not a card of its own. The
  /// account is named only where it adds something: where it and the company read as the same
  /// words the server says so with `connection_matches_company`, and the row is dropped — a
  /// record screen should read as a business document, and a document does not state its own
  /// filing twice.
  ///
  /// `companies` is a list because the server's identity screens have several, and empty for
  /// a product Odoo shares across a whole account, which has no company of its own. Where the
  /// account is outside this reader's grant the server sends no name at all, and nothing is
  /// drawn: an Odoo account's name is itself a fact about a business the reader may hold
  /// nothing in.
  static List<(String, Widget?)> _source(BuildContext context, Map<String, dynamic> data) => [
    for (final (label, value) in recordSourceRows(Strings.of(context), data)) (label, _text(value)),
  ];

  static Widget? _text(Object? value) {
    final text = value == null ? '' : '$value';
    return text.isEmpty ? null : _Value(text);
  }

  static Widget _muted(BuildContext context, String text) => Text(
    text,
    textAlign: TextAlign.end,
    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
  );

  /// A state of a record among its facts: the word, and a shape only where the word is news. Part of a
  /// delivery sent and an order waiting to be invoiced are worth seeing; sent in full and invoiced are the end
  /// of the matter, and a coloured chip on each of them made every row of the block shout at once.
  static Widget? _chip(Strings strings, String prefix, Object? value) {
    final key = value == null ? '' : '$value';
    if (key.isEmpty) return null;

    return NewsMark(
      strings.or('$prefix$key', key),
      news: switch (key) {
        'partial' || 'to invoice' || 'upselling' => News.watch,
        _ => News.calm,
      },
    );
  }
}

/// A value as it should read: in its own direction, under its name.
class _Value extends StatelessWidget {
  const _Value(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Text(
    text,
    textAlign: readersEdge(context),
    textDirection: directionOf(text),
    style: context.type.bodyLarge?.copyWith(fontSize: TypeStep.one),
  );
}

/// What is known of a record, by name: small names over their answers, two beside each other where both are
/// short. A row with no answer is not drawn at all.
///
/// It was a label on one side of the line and its answer on the other, which on a phone gave the label three
/// sevenths of the width and the answer four, and set every date and every code hard against the far edge where
/// nothing lined up with anything. The kit's own [Pairs] reads down instead of across.
class _Fields extends StatelessWidget {
  const _Fields(this.rows);

  final List<(String, Widget?)> rows;

  @override
  Widget build(BuildContext context) => Pairs([
    for (final (label, value) in rows)
      if (value != null) (label, value),
  ]);
}

/// The money at the foot of a document, read the way an accountant reads one: the parts, a rule, and what they
/// come to. The kit's own statement, so the points of the figures stand under one another and the currency is
/// said once at the head instead of on every line.
class _Totals extends StatelessWidget {
  const _Totals({
    required this.currency,
    required this.rows,
    required this.total,
    this.decimals,
    this.footnote,
  });

  final String? currency;

  /// How many decimals this document's currency has, as the server states it. Every
  /// figure here passed a hard-coded three before, which is the dinar's precision and
  /// not a dirham's: an AED total printed a fils the currency has not got.
  final int? decimals;
  final List<(String, Object?)> rows;
  final (String, Object?) total;

  /// Label, amount, its currency, how many decimals that currency has, and the sentence that
  /// keeps it from being mistaken for the document's own total. Its own precision because it
  /// is a DIFFERENT currency: the company's books, not the document.
  final (String, Object?, String, int?, String)? footnote;

  /// A figure of a document as the statement reads them. The server has stated it, so it is what it is: a
  /// record's own total is never an estimate and never a range.
  static Metric _of(Object? value, {String? currency, int? decimals}) => Metric(
    state: value == null || '$value'.isEmpty ? MetricState.unavailable : MetricState.ok,
    raw: value == null ? null : '$value',
    currency: currency,
    decimals: decimals,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final places = moneyDecimals([decimals]);

    return Statement(
      title: strings('details.totals'),
      currency: currency,
      lines: [
        for (final (label, value) in rows)
          if (value != null && '$value'.isNotEmpty)
            StatementLine(label, figures: [_of(value, decimals: places)]),
        StatementLine(
          total.$1,
          figures: [_of(total.$2, decimals: places)],
          kind: LineKind.total,
        ),
      ],
      foot: footnote != null && '${footnote!.$2}'.isNotEmpty
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _Fields([
                  (
                    footnote!.$1,
                    Figure(
                      _of(
                        footnote!.$2,
                        currency: footnote!.$3,
                        decimals: moneyDecimals([footnote!.$4]),
                      ),
                    ),
                  ),
                ]),
                const SizedBox(height: Space.one),
                Text(
                  footnote!.$5,
                  style: context.type.bodySmall?.copyWith(
                    color: context.shades.text3,
                    fontSize: TypeStep.zero,
                  ),
                ),
              ],
            )
          : null,
    );
  }
}

/// A statement that something is not available, with the reason underneath.
///
/// Used where a list could have been rendered empty instead. "Nothing was allocated" and
/// "we cannot tell what was allocated" are different facts about the business, and an empty
/// list says the first whichever one is true.
/// That a document has no lines: one line, and not the room of a piece.
class _NoLines extends StatelessWidget {
  const _NoLines(this.says);

  final String says;

  @override
  Widget build(BuildContext context) => Tile(
    padding: const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one),
    child: Blank(title: says, room: Room.row),
  );
}

class _Unavailable extends StatelessWidget {
  const _Unavailable({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: context.type.bodyLarge?.copyWith(
              fontSize: TypeStep.one,
              fontWeight: FontWeight.w500,
            ),
          ),
          if (body.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              body,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2, height: 1.5),
            ),
          ],
        ],
      ),
    );
  }
}

/// One invoice a payment was reconciled against, and how much of it this payment covered.
class _Allocation extends StatelessWidget {
  const _Allocation({required this.row, required this.auth, this.filters});

  final Map<String, dynamic> row;
  final AuthController auth;
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final number = '${row['number'] ?? '—'}';
    final id = row['invoice_id'];
    final mayOpen =
        id is int && row['state'] == 'ok' && filters != null && auth.opensPage('invoice');

    return EntryRow(
      name: number,
      about: row['invoice_date'] == null
          ? null
          : Formats(strings.locale.languageCode).date(row['invoice_date'] as String?),
      // The reconciliation names a journal item whose invoice is not in the mirror. The amount is still real and still
      // shown; what is missing is the document it belongs to.
      state: row['state'] == 'ledger_only'
          ? NewsMark(strings('payments.ledgerOnly'), sign: Signs.help)
          : null,
      figure: MoneyText(
        row['allocated_company'],
        currency: row['company_currency'] as String?,
        decimals: moneyDecimals([row['company_currency_decimals']]),
        style: EntryRow.figureStyle(context),
      ),
      goesOn: mayOpen,
      onTap: mayOpen
          ? () => openPage<void>(
              context,
              RecordDetailScreen.invoice(auth: auth, id: id, title: number, filters: filters!),
            )
          : null,
    );
  }
}

/// How much of an invoice is still open: the part of its length that is, with the amount the server has for it. A
/// document that is settled, or of which nothing was paid, says so in the state beside its name.
class _StillOpen extends StatelessWidget {
  const _StillOpen(this.data);

  final Map<String, dynamic> data;

  /// Whether the state of its payment leaves nothing to ask: paid and nothing open, or not paid and all of it.
  static bool isToldByState(Map<String, dynamic> data) {
    final whole = double.tryParse('${data['amount_total']}');
    final open = double.tryParse('${data['amount_outstanding']}');
    final state = data['payment_state'] as String?;
    if (data['is_credit_note'] == true || whole == null) return false;

    return open == 0
        ? state == 'paid' || state == 'in_payment'
        : open == whole && state == 'not_paid';
  }

  /// A part of it is open and a part is not.
  static bool isPart(Map<String, dynamic> data) {
    final whole = double.tryParse('${data['amount_total']}') ?? 0;
    final open = double.tryParse('${data['amount_outstanding']}') ?? 0;

    return data['is_credit_note'] != true && open > 0 && open < whole;
  }

  @override
  Widget build(BuildContext context) {
    if (!isPart(data)) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final measure = Measure(
      currency: data['currency'] as String?,
      decimals: moneyDecimals([data['currency_decimals'] as int?]),
    );

    return Bars(
      [
        Bar(
          strings('invoices.outstanding'),
          Decimal.tryParse('${data['amount_outstanding']}'),
          news: context.hues.coral.hue,
        ),
      ],
      measure: measure,
      most: double.tryParse('${data['amount_total']}'),
    );
  }
}

/// One item on a picking: what was asked for, and what actually moved.
///
/// Both numbers, always. They differ on a partial delivery and on an over-receipt, and a
/// screen showing one of them hides the difference somebody has to chase.
class _Movement extends StatelessWidget {
  const _Movement({required this.line});

  final Map<String, dynamic> line;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final name = '${line['product'] ?? '—'}';
    // Null before anything has moved, and where Odoo does not say how much did.
    final done = double.tryParse('${line['quantity_done']}');
    final demanded = double.tryParse('${line['quantity_demanded']}') ?? 0;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Flexible(
                child: Text(
                  name,
                  textDirection: directionOf(name),
                  style: context.type.bodyLarge?.copyWith(fontSize: TypeStep.one),
                ),
              ),
              if (line['is_return'] == true)
                Padding(
                  padding: const EdgeInsetsDirectional.only(start: 6),
                  child: NewsMark(strings('deliveries.return'), news: News.watch, sign: Signs.back),
                ),
            ],
          ),
          if (line['sku'] != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(
                '${line['sku']}',
                style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
              ),
            ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: Text(
                  strings('deliveries.movedOfOrdered', {
                    'moved': formats.count(done),
                    'ordered': formats.count(demanded),
                  }),
                  style: context.type.bodyLarge?.copyWith(
                    fontSize: TypeStep.one,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              // Both ways of missing the ordered quantity are worth chasing: one leaves a
              // customer short, the other sends out goods nobody was billed for. The word
              // tells them apart; the colour only says "look at this".
              if (done == null) ...[
                if (line['state'] == 'done')
                  NewsMark(strings('deliveries.movedUnknown'), sign: Signs.help),
              ] else if (done < demanded)
                NewsMark(strings('deliveries.short'), news: News.watch)
              else if (done > demanded)
                NewsMark(strings('deliveries.over'), news: News.watch),
            ],
          ),
        ],
      ),
    );
  }
}

/// One posting of a journal entry: which account, and which side of it.
///
/// Debit and credit are in the **company's** currency, not the document's, because that is what
/// makes them addable across a company's accounts. The two are not the same money and the card
/// above says which this is.
class _LedgerLine extends StatelessWidget {
  const _LedgerLine({required this.line, required this.decimals});

  final Map<String, dynamic> line;
  final int decimals;

  @override
  Widget build(BuildContext context) {
    final label = '${line['label'] ?? line['entry'] ?? '—'}';
    final isDebit = Metric.from({'state': 'ok', 'value': line['debit']}).decimal?.isZero == false;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Flexible(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  textDirection: directionOf(label),
                  style: context.type.bodyLarge?.copyWith(fontSize: TypeStep.one),
                ),
                if (line['account_code'] != null)
                  Text(
                    '${line['account_code']}',
                    textDirection: TextDirection.ltr,
                    style: context.type.bodySmall?.copyWith(
                      fontSize: TypeStep.zero,
                      letterSpacing: 0.3,
                      color: context.shades.text3,
                    ),
                  ),
              ],
            ),
          ),
          const Spacer(),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              // The side is named in words beside the figure, never left to a sign or a column
              // position: a reader on a narrow screen has no column headings to read it against.
              Text(
                Strings.of(context)(isDebit ? 'ledger.debit' : 'ledger.credit'),
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text3,
                ),
              ),
              MoneyText(
                isDebit ? line['debit'] : line['credit'],
                decimals: decimals,
                style: context.type.bodyLarge?.copyWith(fontSize: TypeStep.one),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// One line of a document: what it was, how many of it, at what price, for how much.
///
/// Shared by every record this app draws — orders, invoices, deliveries, purchase orders — so a
/// field is drawn where the endpoint serves it and silently skipped where it does not. That is
/// how the invoice's reference, unit, discount and tax arrive on the other three for free, and
/// why none of them may be assumed present.
///
/// Three things here are statements rather than figures, and each has a state that must not be
/// drawn as a number: a unit neither the line nor its product records, a tax this mirror could
/// not derive, and taxes it never read. A dash is an answer. A zero is a different answer, and
/// the wrong one.
class _Line extends StatelessWidget {
  const _Line({required this.line, this.currency, this.decimals, this.most = 0});

  final Map<String, dynamic> line;

  /// The largest amount among the lines of the same document, against which the length of this one is drawn.
  final double most;

  /// Its tax is nought and it comes to what it is: the amount is said already, and the tax with the totals.
  static bool _saysNothingNew(Map<String, dynamic> line) =>
      line['taxes'] != null &&
      double.tryParse('${line['tax']}') == 0 &&
      double.tryParse('${line['subtotal']}') == amountOf(line);

  static double? amountOf(Map<dynamic, dynamic> line) =>
      double.tryParse('${line['total'] ?? line['subtotal']}');
  final String? currency;

  /// The document's precision, for a line that does not carry its own.
  final int? decimals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // A note line carries no figures; printing a zero beside it would invent one.
    final isNote = line['is_note'] == true;
    final description = '${line['description'] ?? line['name'] ?? '—'}';
    final quantity = Metric.from({'state': 'ok', 'value': line['quantity']});
    final sku = line['sku'] as String?;
    // The unit the quantity is counted in. Null with a reason beside it is a statement — neither
    // the line nor its product records one — and reads as a dash rather than as silence; null with
    // no reason is a document whose endpoint does not serve the field at all.
    final unit = line['unit'] as String?;
    final unitMissing = unit == null && line['unit_unavailable_reason'] != null;
    // What one unit cost after the discount, which is the price the subtotal actually divides by.
    final netUnitPrice = line['net_unit_price'] ?? line['unit_price'];
    final discount = Metric.from({'state': 'ok', 'value': line['discount_percent']}).decimal;
    final discounted = discount != null && !discount.isZero;

    /// A muted line under the figures: a qualification, never a figure of its own.
    Widget aside(List<String> facts) => FactsLine(
      facts,
      style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero, color: context.shades.text3),
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            description,
            textDirection: directionOf(description),
            style: context.type.bodyLarge?.copyWith(
              fontSize: TypeStep.one,
              fontStyle: isNote ? FontStyle.italic : FontStyle.normal,
            ),
          ),
          // What identifies the goods, under what the customer was told they were. Left-to-right
          // because a product code is not translated, and spaced a little because it is an
          // identifier rather than a word — but NOT monospaced: this app ships no fonts and draws
          // through the platform's own face, so naming a family gives a row of empty boxes on a
          // handset that does not have it.
          if (sku != null && sku.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(
                sku,
                textDirection: TextDirection.ltr,
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  letterSpacing: 0.3,
                  color: context.shades.text3,
                ),
              ),
            ),
          // What the line counts as, where that is something else than goods. One whose kind Odoo has
          // not said looks like a sale and may be the cost of one; the sentence beneath the lines
          // says why.
          if (const {'down_payment', 'kind_not_said'}.contains(line['counts_as']))
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: aside([strings('orders.countsAs.${line['counts_as']}')]),
            ),
          if (!isNote) ...[
            const SizedBox(height: 4),
            // The total goes under the rest where one line has no room for both.
            SizedBox(
              width: double.infinity,
              child: Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: 8,
                children: [
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        MoneyText(
                          quantity.decimal,
                          decimals: quantity.displayDecimals,
                          style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
                        ),
                        // Forty boxes is not forty pieces. The unit carries its own direction:
                        // the figures around it are left-to-right and its name may not be.
                        //
                        // `Flexible`, and it goes on in a second line, because a unit is a name an administrator
                        // typed and some of them are sentences — "Cartons of 12" against a
                        // five-figure quantity overflowed this row by 44 pixels on a handset, and
                        // an overflow is content a reader cannot see. The quantity keeps its
                        // width; the unit gives way, because the figure is what is being read.
                        if (unit != null && unit.isNotEmpty)
                          Flexible(
                            child: Padding(
                              padding: const EdgeInsets.only(left: 3),
                              child: Text(
                                unit,
                                textDirection: directionOf(unit),
                                style: context.type.bodySmall?.copyWith(
                                  fontSize: TypeStep.zero,
                                  color: context.shades.text3,
                                ),
                              ),
                            ),
                          ),
                        Text(
                          ' × ',
                          style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
                        ),
                        MoneyText(
                          netUnitPrice,
                          decimals: moneyDecimals([line['currency_decimals'], decimals]),
                          style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
                        ),
                      ],
                    ),
                  ),
                  MoneyText(
                    line['total'] ?? line['subtotal'],
                    currency: currency,
                    decimals: moneyDecimals([line['currency_decimals'], decimals]),
                    style: context.type.bodyLarge?.copyWith(
                      fontSize: TypeStep.one,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ],
              ),
            ),
            // A quantity without its unit is said in words: a dash between two figures reads as a sum.
            if (unitMissing) aside([strings('orders.unitUnknown')]),
            if (amountOf(line) case final amount? when most > 0)
              Padding(
                padding: const EdgeInsets.only(top: Space.two, bottom: Space.one),
                child: ProgressBar(percent: amount.abs() / most * 100, height: 8),
              ),
            // The discount is the whole explanation of a line that looks wrong, so it is drawn
            // only where there is one — a column of "0%" on a phone is noise, and the price
            // above already is the price after it.
            if (discounted)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: aside([
                  '${strings('orders.unitPrice')} ${_trim(line['unit_price'])}',
                  '${strings('orders.discount')} ${_trim(line['discount_percent'])}%',
                ]),
              ),
            if (line['subtotal'] != null &&
                (line['tax'] != null || line['taxes'] != null) &&
                !_saysNothingNew(line))
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: aside([
                  '${strings('orders.subtotal')} ${_trim(line['subtotal'])}',
                  // Null tax is a figure withheld with a reason, never a zero.
                  if (line['tax'] != null)
                    '${strings('orders.tax')} ${_trim(line['tax'])}'
                  else
                    '${strings('orders.tax')} —',
                  // `[]` is a decision Odoo recorded and needs no words; null is a gap in this
                  // mirror's own history and says so.
                  if (line['taxes'] == null) strings('status.line_tax_state.unread'),
                ]),
              ),
            if (line['delivered'] != null || line['invoiced'] != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: aside([
                  if (line['delivered'] != null)
                    '${strings('orders.delivered')} ${_trim(line['delivered'])}',
                  if (line['invoiced'] != null)
                    '${strings('orders.invoiced')} ${_trim(line['invoiced'])}',
                ]),
              ),
          ],
        ],
      ),
    );
  }

  /// Odoo keeps quantities to six decimal places; a line that says "11" means eleven.
  static String _trim(Object? value) {
    final metric = Metric.from({'state': 'ok', 'value': value});
    final decimal = metric.decimal;
    if (decimal == null) return '$value';
    return const MoneyFormat().format(decimal, decimals: metric.displayDecimals);
  }
}

/// The two source rows every record detail draws, as label and value.
///
/// Both the shared `RecordDetailScreen` layouts and `purchase_orders_screen.dart` read the one
/// `source` block `RecordSourceResource` builds, and they have to read it the same way: the
/// account is named only where it adds something, and where it and the company read as the same
/// words the server says so with `connection_matches_company` and the row is dropped. A record
/// screen should read as a business document, and a document does not state its own filing
/// twice. Keeping the rule here means two screens cannot drift apart on it.
///
/// `companies` is a list because the identity screens have several, and empty for a product
/// Odoo shares across a whole account, which has no company of its own. Where the account is
/// outside this reader's grant the server sends no name at all and nothing is drawn: an Odoo
/// account's name is itself a fact about a business the reader may hold nothing in.
///
/// A third row is drawn for one record only, and is keyed off the payload rather than off the
/// kind: §25's "which of my companies sell this", which only the product endpoint answers and
/// only it sends `selling_companies`. A product pinned to no company has no company row at all,
/// so without this the handset drew nothing under a shared product while the web page named its
/// sellers. It has three states and they are not interchangeable — the sellers, nobody has sold
/// it yet, and the reader may not be told — because treating a withheld answer as "none" is the
/// kind of silent zero V3 forbids by name.
List<(String, String)> recordSourceRows(Strings strings, Map<String, dynamic> data) {
  final source = (data['source'] as Map?)?.cast<String, dynamic>();

  if (source == null) return const [];

  final companies = ((source['companies'] as List?) ?? const [])
      .whereType<Map>()
      // `Company.from` requires the id the resource always sends; a row without one is a
      // payload a build method must not throw on.
      .where((row) => row['id'] is int)
      .map((row) => Company.from(row.cast<String, dynamic>()).displayName)
      .where((name) => name.isNotEmpty)
      .toList();

  final connection = (source['connection'] as Map?)?.cast<String, dynamic>();
  final name = connection?['name'];
  final sayAccount =
      connection != null &&
      source['connection_matches_company'] != true &&
      name is String &&
      name.isNotEmpty;

  final separator = strings.isArabic ? '\u060C ' : ', ';

  return [
    if (companies.isNotEmpty)
      (
        strings(companies.length > 1 ? 'details.companies' : 'details.company'),
        companies.join(separator),
      ),
    if (sayAccount) (strings('details.connection'), name),
    ...sellingCompanyRow(strings, data, separator),
  ];
}

/// §25's sellers, as nought or one row, from the product payload's own two keys.
///
/// Split out so the rule reads once and so a payload that carries neither key — every record but
/// a product — costs a single map lookup. `selling_companies_unavailable_reason` is the server's
/// word for why the list is empty, and `not_permitted` is the only value it sends: the reader may
/// open the product but holds no sales grant, so the sellers are withheld rather than absent.
List<(String, String)> sellingCompanyRow(
  Strings strings,
  Map<String, dynamic> data,
  String separator,
) {
  if (!data.containsKey('selling_companies')) return const [];

  if (data['selling_companies_unavailable_reason'] != null) {
    return [(strings('details.soldBy'), strings('details.soldByWithheld'))];
  }

  final sellers = ((data['selling_companies'] as List?) ?? const [])
      .whereType<Map>()
      .where((row) => row['id'] is int)
      .map((row) => Company.from(row.cast<String, dynamic>()).displayName)
      .where((name) => name.isNotEmpty)
      .toList();

  return [
    (
      strings('details.soldBy'),
      sellers.isEmpty ? strings('details.soldByNone') : sellers.join(separator),
    ),
  ];
}
