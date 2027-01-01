/// Purchase orders: the list and one order in full.
///
/// Every figure here is in the order's own currency, exactly as Odoo recorded it, and the
/// list does not total a column — adding dirhams to dinars down a page is how a purchasing
/// report starts lying. Converted totals live on the supplier and analytics screens, where
/// a rate is applied on purpose and the result can say it is unavailable.
///
/// The list shows confirmed and locked orders by default, which is what the API serves when
/// no state is asked for: a draft is a thought, not a commitment. What the page opens on is the
/// operationally useful part of them: what has not arrived.
///
/// Unit prices are a separate permission from seeing the order at all. When a role does not
/// hold it the server omits the price fields and says why; the screen prints the reason once
/// rather than a column of dashes.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/papers.dart' show amidLine;
import '../../models/records.dart' hide Page;
import '../../models/records.dart' as api show Page;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'record_news.dart';
import 'record_detail_screens.dart';

/// Odoo's own order states, coloured the way the sales list colours its own.
Color purchaseStateTone(BuildContext context, String state) => switch (state) {
  'purchase' || 'done' => PremierColors.of(context).positive,
  'cancel' => PremierColors.of(context).negative,
  'draft' || 'sent' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

Color receiptTone(BuildContext context, String? status) => switch (status) {
  'full' => PremierColors.of(context).positive,
  'partial' => PremierColors.of(context).warning,
  'pending' => PremierColors.of(context).info,
  _ => PremierColors.of(context).info,
};

Color billingTone(BuildContext context, String? status) => switch (status) {
  'invoiced' => PremierColors.of(context).positive,
  'to invoice' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

/// Which orders the register is about: those of the days, or those of any day whose goods are not all here.
enum PurchaseLens {
  ofPeriod,
  notArrived,
  partArrived;

  bool get isOfAnyDay => this != ofPeriod;

  Map<String, dynamic> asked(FiltersController filters) => switch (this) {
    ofPeriod => {'sort': 'date', 'direction': 'desc', ...filters.recordQuery},
    _ => {
      'sort': 'expected',
      'direction': 'asc',
      'receipt_status': this == notArrived ? 'pending' : 'partial',
      if (filters.companyIds.isNotEmpty) 'companies': filters.companyIds.toList()..sort(),
    },
  };
}

/// What was ordered. It opens on what of it has not come, whenever it was ordered, along the days it was expected on; the
/// one that is longest past its day is asked about first, and the orders of the period follow.
class PurchaseOrdersScreen extends StatefulWidget {
  const PurchaseOrdersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PurchaseOrdersScreen> createState() => _PurchaseOrdersScreenState();
}

class _PurchaseOrdersScreenState extends State<PurchaseOrdersScreen> {
  String _term = '';
  var _lens = PurchaseLens.ofPeriod;

  /// Of the orders of the period, those alone that have not come.
  bool _awaitsReceipt = false;

  /// Which reading of the register what leads it belongs to: read again, both are asked for again.
  Object _reading = Object();

  @override
  void initState() {
    super.initState();
    // Re-keys the list when the filter sheet moves the period or the companies, so the first
    // page of the new window replaces the old one instead of the old rows sitting under a
    // chip that now says something else (FLU-01).
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() {
    if (mounted) setState(() {});
  }

  void _onSearch(String value) {
    final term = value.trim();
    if (term == _term) return;
    setState(() => _term = term);
  }

  void _look(PurchaseLens lens) => setState(() => _lens = lens);

  Future<void> _open(PurchaseOrderRow order) => openPage(
    context,
    PurchaseOrderDetailScreen(
      auth: widget.auth,
      id: order.id,
      title: order.name,
      // Only so the header knows whether a company label earns its place.
      filters: widget.filters,
    ),
  );

  Widget _lensPick(BuildContext context) {
    final strings = Strings.of(context);

    return ScopePick(
      label: strings('list.view'),
      value: strings('purchases.lens.${_lens.name}'),
      sign: Signs.filter,
      onTap: () => openSheet<void>(
        context,
        title: strings('list.view'),
        fits: true,
        builder: (sheet) => Choices<PurchaseLens>(
          choices: [
            for (final lens in PurchaseLens.values)
              (
                lens,
                strings('purchases.lens.${lens.name}'),
                strings('purchases.lensNote.${lens.name}'),
              ),
          ],
          chosen: _lens,
          onChoose: (lens) {
            Navigator.of(sheet).pop();
            _look(lens);
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('purchases.title')),
        // No days are offered where the rows are of any day.
        actions: [
          if (_lens.isOfAnyDay)
            ScopePill(filters: widget.filters)
          else
            FilterButton(filters: widget.filters),
        ],
      ),
      body: PagedList<PurchaseOrderRow>(
        // The key carries the global filters and both local ones, so moving any of them starts the list again
        // from page one rather than appending the new result under the old.
        key: ValueKey('${widget.filters.signature}|$_term|${_lens.name}|$_awaitsReceipt'),
        emptyText: strings(_lens.isOfAnyDay ? 'purchases.noneSuch' : 'purchases.empty'),
        counts: (context, total) => strings.plural('purchases.counted', total),
        order: strings(_lens.isOfAnyDay ? 'purchases.expectedFirst' : 'orders.latestFirst'),
        picks: [
          _lensPick(context),
          // The other two views are of what has not come already, whenever it was ordered.
          if (!_lens.isOfAnyDay)
            Choice(
              strings('suppliers.awaitingReceipt'),
              isOn: _awaitsReceipt,
              onChange: (value) => setState(() => _awaitsReceipt = value),
            ),
          FindPick(term: _term, says: strings('purchases.searchPlaceholder'), onFind: _onSearch),
        ],
        // What an order is, and is not, stands in the foot of the piece that leads, where one does.
        cautions: (context, meta) => [
          if (_term.isNotEmpty || _lens.isOfAnyDay)
            Caution(
              title: strings('purchases.title'),
              body: strings('purchases.basisNote'),
              sign: Signs.info,
            ),
        ],
        // What is still to come is of any day, so it stands over a period without an order as well. Whoever looks for
        // one order, or at the ones the piece speaks of, has it before them already.
        leadStands: true,
        lead: _term.isNotEmpty || _lens.isOfAnyDay
            ? null
            : (context, rows, total, grip) => _StillToCome(
                auth: widget.auth,
                filters: widget.filters,
                beside: _reading,
                total: total,
                grip: grip,
                onOpen: _open,
                onAll: _look,
              ),
        fetch: (page) {
          if (page == 1) _reading = Object();

          return widget.auth.records.purchaseOrders({
            'page': page,
            'per_page': 25,
            if (_term.isNotEmpty) 'search': _term,
            ..._lens.asked(widget.filters),
            if (_awaitsReceipt && !_lens.isOfAnyDay) 'receipt_status': 'pending',
          });
        },
        // Whom the business is buying from leads. What has come and was billed is the usual course and has no word;
        // what is past its day, and what is here and not billed, says so.
        itemBuilder: (context, order) {
          final late = daysPast(order.receiptStatus == 'full' ? null : order.expectedDate);

          return EntryRow(
            name: order.supplier ?? order.name,
            about: formats.facts([
              if (order.supplier != null) order.name,
              if (_lens.isOfAnyDay && order.expectedDate != null)
                strings('purchases.expectedOn', {
                  'date': isolated(formats.dayInList(order.expectedDate)),
                })
              else
                formats.dayInList(order.dateOrder),
              if (!_lens.isOfAnyDay &&
                  (order.receiptStatus == 'partial' || order.receiptStatus == 'pending'))
                amidLine(strings('purchases.receipt.${order.receiptStatus}')),
              // Confirmed is the state without a word; one that is locked as well has its own.
              if (order.state == 'done') amidLine(strings('purchases.state.done')),
              // Silence says billed, so an order that is not says so here where its mark speaks of something else.
              if (order.invoiceStatus == 'no' ||
                  (order.invoiceStatus == 'to invoice' &&
                      (purchaseNews(order.state) != News.calm || (late ?? 0) > 0)))
                amidLine(strings('purchases.billing.${order.invoiceStatus}')),
              ?companyRowWord(widget.filters, order.companyId),
            ]),
            state: purchaseNews(order.state) != News.calm
                ? NewsMark(
                    strings.or('purchases.state.${order.state}', order.state),
                    news: purchaseNews(order.state),
                  )
                : late != null && late > 0
                ? NewsMark(strings.plural('deliveries.daysLate', late), news: News.critical)
                : order.invoiceStatus == 'to invoice'
                ? NewsMark(
                    strings('purchases.billing.to invoice'),
                    news: billingNews(order.invoiceStatus),
                  )
                : null,
            figure: _amountOf(context, order),
            goesOn: true,
            onTap: () => _open(order),
          );
        },
      ),
    );
  }
}

/// How many days ago the day of [iso] was: below nought where it is still to come.
int? daysPast(String? iso) {
  final day = DateTime.tryParse(iso ?? '');
  if (day == null) return null;
  final (on, now) = (Formats.toBusiness(day), Formats.toBusiness(DateTime.now()));

  return DateTime.utc(
    now.year,
    now.month,
    now.day,
  ).difference(DateTime.utc(on.year, on.month, on.day)).inDays;
}

Widget _amountOf(BuildContext context, PurchaseOrderRow order) => Digits(
  Decimal.tryParse(order.amountTotal),
  currency: order.currency,
  decimals: moneyDecimals([order.currencyDecimals]),
  style: EntryRow.figureStyle(context),
  mayFold: true,
);

/// What was ordered and is not all here: a bead for each order on the day it was expected, and gripping into that the
/// one that is longest past its day. Where nothing is outstanding the orders of the period lead alone.
class _StillToCome extends StatelessWidget {
  const _StillToCome({
    required this.auth,
    required this.filters,
    required this.beside,
    required this.total,
    required this.onOpen,
    required this.onAll,
    this.grip,
  });

  /// As many as are drawn. Those expected earliest come first, and it is said where there are more.
  static const _drawn = 120;

  final AuthController auth;
  final FiltersController filters;
  final Object beside;
  final int total;
  final Cuts? grip;
  final Future<void> Function(PurchaseOrderRow order) onOpen;
  final void Function(PurchaseLens lens) onAll;

  Future<List<(PurchaseLens, api.Page<PurchaseOrderRow>)>> _read() async {
    const lenses = [PurchaseLens.partArrived, PurchaseLens.notArrived];
    final found = await Future.wait([
      for (final lens in lenses)
        auth.records.purchaseOrders({'page': 1, 'per_page': _drawn, ...lens.asked(filters)}),
    ]);

    return [
      for (final (at, lens) in lenses.indexed)
        if (found[at].total > 0) (lens, found[at]),
    ];
  }

  /// The orders of the days by their number alone, where nothing else can lead.
  Widget _count(BuildContext context, {Widget? missed}) {
    final strings = Strings.of(context);
    final (from, to) = filters.window();
    HueStep hue(Spectrum hues) => hues.amber;

    return LeadTile(
      name: strings('purchases.title'),
      about: Formats(strings.locale.languageCode).range('$from', '$to'),
      metric: Metric(state: MetricState.ok, raw: total),
      kind: MetricKind.count,
      matter: hue,
      grip: grip,
      drawing: total == 0 || total > CountDots.most
          ? null
          : CountDots([(strings('purchases.title'), total, hue)], says: strings('purchases.title')),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ?missed,
          Builder(builder: (context) => _Foot([strings('purchases.basisNote')])),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) => Later<List<(PurchaseLens, api.Page<PurchaseOrderRow>)>>(
    beside: beside,
    load: _read,
    refused: _count,
    failed: (context, missed) => _count(context, missed: missed),
    builder: (context, found) {
      if (found != null && found.isEmpty) return _count(context);
      // Where none of them says when it is expected, no one comes before the others.
      if (found != null &&
          !found.any((one) => one.$2.rows.any((order) => daysPast(order.expectedDate) != null))) {
        return _days(context, found, grip);
      }
      final outer = grip?.bottomEnd;

      return Gripping.isFor(context)
          ? Gripping(
              isBeside: false,
              above: (grip) => _days(context, found, grip),
              below: (grip) =>
                  _first(context, found, Cuts(topStart: grip?.topStart, bottomEnd: outer)),
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [_days(context, found, null), _first(context, found, null)],
            );
    },
  );

  Widget _days(
    BuildContext context,
    List<(PurchaseLens, api.Page<PurchaseOrderRow>)>? found,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final now = DateTime.now();
    String on(int days) => formats.date(now.add(Duration(days: days)).toIso8601String());
    final drawn = [
      for (final (_, page) in found ?? const <(PurchaseLens, api.Page<PurchaseOrderRow>)>[])
        for (final order in page.rows)
          if (daysPast(order.expectedDate) case final past?) (order, past),
    ];
    final all = (found ?? const []).fold(0, (sum, one) => sum + one.$2.rows.length);
    final hasMore = (found ?? const []).any((one) => one.$2.total > one.$2.rows.length);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('purchases.toCome'),
      about: strings('orders.anyDay'),
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.amber,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (found == null) ...[
                const Shape(height: 40, width: 120, radius: Corner.inner),
                const SizedBox(height: Space.three),
                const Shape(height: 148, radius: Corner.inner),
              ] else ...[
                Wrap(
                  spacing: Space.five,
                  runSpacing: Space.two,
                  children: [
                    for (final (lens, page) in found)
                      _Many(page.total, strings('purchases.lens.${lens.name}')),
                  ],
                ),
                if (drawn.isNotEmpty) ...[
                  const SizedBox(height: Space.four),
                  DueDays(
                    [
                      for (final (order, past) in drawn)
                        DueDay(
                          isolated(order.supplier ?? order.name),
                          -past,
                          says: past > 0 ? strings.plural('deliveries.daysLate', past) : on(-past),
                        ),
                    ],
                    says: strings('purchases.toCome'),
                    today: strings('range.today'),
                    starts: on,
                    ends: on,
                    leads: false,
                  ),
                ],
              ],
              const SizedBox(height: Space.two),
              AboveGrip(
                grip,
                child: _Foot([
                  if (hasMore) strings('purchases.firstOf', {'n': formats.count(all)}),
                  strings('purchases.basisNote'),
                ]),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _first(
    BuildContext context,
    List<(PurchaseLens, api.Page<PurchaseOrderRow>)>? found,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    (PurchaseLens, PurchaseOrderRow, int)? first;
    for (final (lens, page) in found ?? const <(PurchaseLens, api.Page<PurchaseOrderRow>)>[]) {
      for (final order in page.rows) {
        final past = daysPast(order.expectedDate);
        if (past != null && (first == null || past > first.$3)) first = (lens, order, past);
      }
    }
    final isLate = (first?.$3 ?? 0) > 0;

    return Tile(
      rank: isLate ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings(isLate ? 'purchases.askFirst' : 'purchases.comesNext')),
            ),
            if (first case (final lens, final order, final past)) ...[
              if (isLate)
                Text(
                  strings.plural('deliveries.daysLate', past),
                  style: context.type.headlineSmall,
                ),
              EntryRow(
                name: order.supplier ?? order.name,
                about: formats.facts([
                  if (order.supplier != null) order.name,
                  strings('purchases.expectedOn', {
                    'date': isolated(formats.dayInList(order.expectedDate)),
                  }),
                ]),
                figure: _amountOf(context, order),
                goesOn: true,
                onTap: () => onOpen(order),
              ),
              const SizedBox(height: Space.two),
              AboveGrip(
                grip,
                child: Align(
                  alignment: AlignmentDirectional.topStart,
                  child: Act(
                    strings('orders.showThem'),
                    kind: ActKind.main,
                    onPressed: () => onAll(lens),
                  ),
                ),
              ),
            ] else
              const Shape(height: 128),
          ],
        ),
      ),
    );
  }
}

/// The quiet words at the foot of the piece that leads.
class _Foot extends StatelessWidget {
  const _Foot(this.said);

  final List<String> said;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.one,
    children: [
      for (final words in said)
        ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    ],
  );
}

/// How many are in one state, in words beside the figure.
class _Many extends StatelessWidget {
  const _Many(this.count, this.says);

  final int count;
  final String says;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.two,
    crossAxisAlignment: WrapCrossAlignment.end,
    children: [
      Figure(
        Metric(state: MetricState.ok, raw: count),
        kind: MetricKind.count,
        size: FigureSize.lead,
      ),
      Padding(
        padding: const EdgeInsets.only(bottom: Space.two),
        child: Text(says, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
      ),
    ],
  );
}

/// One purchase order: from whom, what it is worth and how much of each line is here, as tanks that fill. What has not
/// come grips into that, on lime once its day has passed; then the lines, the money, and what happened to it.
class PurchaseOrderDetailScreen extends StatelessWidget {
  const PurchaseOrderDetailScreen({
    super.key,
    required this.auth,
    required this.id,
    required this.title,
    this.filters,
  });

  final AuthController auth;
  final int id;
  final String title;

  /// Only so the header can decide whether a company label earns its place — the rule in
  /// `company_chip.dart` needs the reader's grant and their current selection, and neither is
  /// on this payload.
  ///
  /// Optional, because this screen is also reached from global search, which holds no filter
  /// controller. Without one the header draws no chip and reads exactly as it did; the company
  /// is still stated in words in the facts block below, which is the record's own statement of
  /// where it is filed and was never the thing that was missing.
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) => OwnPage(
    auth: auth,
    page: 'purchase-order',
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(title)),
      body: AsyncView<Map<String, dynamic>>(
        skeleton: const PageShape(hasDrawing: true),
        load: () => auth.records.purchaseOrder(id),
        builder: (context, data, state) => data.isEmpty
            ? StateBlock(state: LoadState.empty, body: Strings.of(context)('purchases.empty'))
            : _Order(auth: auth, data: data, filters: filters),
      ),
    ),
  );
}

/// One line of an order as the page reads it. A heading or a note between the goods is no line of its own.
class _Ordered {
  _Ordered(this.line);

  final Map<String, dynamic> line;

  String get name => '${line['description'] ?? '—'}';
  String? get unit => line['unit'] as String?;
  num? _of(String key) => num.tryParse('${line[key]}');
  num? get ordered => _of('quantity');
  num? get received => _of('received');
  num? get billed => _of('billed');

  /// How much of it is here, from nought to one; null where nobody says.
  double? get share {
    final (of, came) = (ordered, received);
    if (of == null || came == null || of <= 0) return null;

    return (came / of).clamp(0, 1).toDouble();
  }

  bool get isHere => (share ?? 1) >= 1;

  /// What was ordered with its unit; where not all of it is here, how much of it is.
  String said(Strings strings, Formats formats) {
    final of = unit == null
        ? formats.count(ordered)
        : '${formats.count(ordered)} ${isolated(unit!)}';

    return isHere || received == null
        ? of
        : strings('purchases.arrivedOf', {'received': formats.count(received), 'ordered': of});
  }
}

class _Order extends StatelessWidget {
  const _Order({required this.auth, required this.data, this.filters});

  final AuthController auth;
  final Map<String, dynamic> data;
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) {
    final items = [
      for (final line in ((data['items'] as List?) ?? const []).whereType<Map>())
        if (line['is_note'] != true) _Ordered(line.cast<String, dynamic>()),
    ];
    final missing = [
      for (final item in items)
        if (!item.isHere) item,
    ];
    final late = data['receipt_status'] == 'full'
        ? null
        : daysPast(data['expected_date'] as String?);
    final pricingWithheld = data['pricing_unavailable_reason'] != null;
    final isCancelled = data['state'] == 'cancel';

    return PageBody(
      hasSides: true,
      pieces: [
        Sides([
          if (missing.isEmpty || isCancelled)
            _lead(context, items, null)
          else if (Gripping.isFor(context))
            Gripping(
              above: (grip) => _lead(context, items, grip),
              below: (grip) => _missing(context, missing, late, grip),
            )
          else ...[
            _lead(context, items, null),
            _missing(context, missing, late, null),
          ],
          if (items.isNotEmpty) Aside(_lines(context, items, pricingWithheld)),
          Aside(pricingWithheld ? _withheld(context) : _money(context)),
          _course(context),
          _known(context),
        ]),
      ],
    );
  }

  Widget _lead(BuildContext context, List<_Ordered> items, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final orderState = '${data['state'] ?? 'unknown'}';
    final supplier = (data['supplier'] as Map?)?['name'] as String?;
    final chips = companyHeaderChips(filters, data);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.amber,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                formats.facts([
                  strings('purchases.supplier'),
                  // The day beside the supplier says whose it is: the order's, not how long they have delivered.
                  if (data['date_order'] case final String day)
                    '${amidLine(strings('purchases.did.ordered'))} ${formats.dayInList(day)}',
                ]),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
              Semantics(
                header: true,
                child: NameText(
                  supplier ?? '${data['number'] ?? ''}',
                  style: context.type.headlineSmall,
                ),
              ),
              const SizedBox(height: Space.two),
              Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  ...chips,
                  // A confirmed order is the usual one and has no word.
                  if (orderState != 'purchase')
                    NewsMark(
                      strings.or('purchases.state.$orderState', orderState),
                      news: purchaseNews(orderState),
                    ),
                  if (data['receipt_status'] case final String receipt)
                    NewsMark(
                      strings.or('purchases.receipt.$receipt', receipt),
                      news: receiptNews(receipt),
                    ),
                  if (data['invoice_status'] case final String billed)
                    NewsMark(
                      strings.or('purchases.billing.$billed', billed),
                      news: billingNews(billed),
                    ),
                ],
              ),
              if (data['amount_total'] != null) ...[
                const SizedBox(height: Space.three),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Digits(
                    Decimal.tryParse('${data['amount_total']}'),
                    currency: data['currency'] as String?,
                    decimals: moneyDecimals([data['currency_decimals']]),
                    style: FigureSize.high.style(context),
                  ),
                ),
              ],
              if (items.any((item) => item.share != null)) ...[
                const SizedBox(height: Space.four),
                _Tanks(
                  items,
                  grip: grip,
                  atRest: switch (data['expected_date']) {
                    final String day =>
                      '${strings((daysPast(day) ?? 0) > 0 ? 'purchases.wasExpected' : 'purchases.expected')}: ${isolated(formats.dayInList(day))}',
                    _ => null,
                  },
                ),
              ] else
                AboveGrip(grip, child: null),
            ],
          ),
        ),
      ),
    );
  }

  /// The lines that are not all here, and how long ago the day of them was.
  Widget _missing(BuildContext context, List<_Ordered> missing, int? late, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final isLate = (late ?? 0) > 0;

    return Tile(
      // Nothing is asked for here that could be done on this page, so it has the colour of what is late.
      block: isLate ? (hues) => hues.coral : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('purchases.owedYet'))),
            if (isLate)
              Text(strings.plural('deliveries.daysLate', late!), style: context.type.headlineSmall),
            ShortList([
              for (final item in missing)
                EntryRow(name: item.name, about: item.said(strings, formats)),
            ], first: 3),
          ],
        ),
      ),
    );
  }

  Widget _lines(BuildContext context, List<_Ordered> items, bool pricingWithheld) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final currency = data['currency'] as String?;

    return RowPanel(
      title: strings.plural('purchases.lines', items.length),
      about: pricingWithheld ? null : currency,
      children: [
        for (final item in items)
          FoldRow(
            name: item.name,
            about: item.said(strings, formats),
            figure: pricingWithheld
                ? null
                : Digits(
                    Decimal.tryParse('${item.line['subtotal']}'),
                    decimals: moneyDecimals([
                      item.line['currency_decimals'],
                      data['currency_decimals'],
                    ]),
                    style: EntryRow.figureStyle(context),
                    mayFold: true,
                  ),
            within: (context) => Pairs([
              if (!pricingWithheld)
                (
                  strings('purchases.unitPrice'),
                  Digits(
                    Decimal.tryParse('${item.line['unit_price']}'),
                    currency: currency,
                    decimals: moneyDecimals([
                      item.line['currency_decimals'],
                      data['currency_decimals'],
                    ]),
                  ),
                ),
              if (num.tryParse('${item.line['discount_percent']}') case final off?
                  when off != 0 && !pricingWithheld)
                (strings('purchases.discount'), Text('${formats.count(off)}%')),
              for (final (label, value) in [
                (strings('purchases.quantity'), item.ordered),
                (strings('purchases.received'), item.received),
                (strings('purchases.billed'), item.billed),
              ])
                if (value != null) (label, Text(formats.count(value))),
              if (item.line['expected_date'] case final String day)
                (strings('purchases.expected'), Text(formats.date(day))),
            ]),
          ),
      ],
    );
  }

  Widget _money(BuildContext context) {
    final strings = Strings.of(context);
    final decimals = moneyDecimals([data['currency_decimals']]);
    Metric of(Object? value) => Metric(
      state: value == null || '$value'.isEmpty ? MetricState.unavailable : MetricState.ok,
      raw: value == null ? null : '$value',
      decimals: decimals,
    );

    return Statement(
      title: strings('details.totals'),
      currency: data['currency'] as String?,
      lines: [
        StatementLine(strings('purchases.untaxed'), figures: [of(data['amount_untaxed'])]),
        StatementLine(strings('purchases.tax'), figures: [of(data['amount_tax'])]),
        StatementLine(
          strings('purchases.total'),
          figures: [of(data['amount_total'])],
          kind: LineKind.total,
        ),
      ],
    );
  }

  Widget _withheld(BuildContext context) => Tile(
    padding: const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one),
    child: Blank(
      title: Strings.of(context)('purchases.pricingForbidden'),
      sign: Signs.lock,
      room: Room.row,
    ),
  );

  /// From the day it was ordered to the papers that came of it, each of which opens.
  Widget _course(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final expected = data['expected_date'] as String?;
    final isComing = (daysPast(expected) ?? 0) <= 0;
    List<Map<String, dynamic>> papersOf(String key) => [
      for (final one in (((data[key] as Map?)?['documents'] as List?) ?? const []).whereType<Map>())
        one.cast<String, dynamic>(),
    ];
    String? withheldOf(String key) {
      final block = (data[key] as Map?)?.cast<String, dynamic>();
      if (block == null || block['state'] == 'ok') return null;

      return (strings.isArabic ? block['reason_ar'] : block['reason']) as String?;
    }

    // Each with its own day, so that they stand in the order they came in.
    final course = <(String, Happening)>[
      if (data['date_order'] case final String day)
        (day, Happening(formats.date(day), strings('purchases.did.ordered'))),
      if (data['approved_at'] case final String day)
        (day, Happening(formats.date(day), strings('purchases.did.approved'))),
      if (expected != null)
        (
          expected,
          Happening(
            formats.date(expected),
            strings(isComing ? 'purchases.expected' : 'purchases.wasExpected'),
            isNotYet: isComing,
            saysSo: true,
          ),
        ),
      for (final paper in papersOf('receipts'))
        if ((paper['date_done'] ?? paper['scheduled_date']) case final String day)
          (
            day,
            Happening(
              formats.date(day),
              strings('purchases.receiptOf', {'number': isolated('${paper['number']}')}),
              about: strings.or('deliveries.states.${paper['state']}', '${paper['state']}'),
              isNotYet: paper['date_done'] == null,
              saysSo: true,
              onOpen: paper['id'] is! int
                  ? null
                  : () => openPage(
                      context,
                      RecordDetailScreen.delivery(
                        auth: auth,
                        id: paper['id'] as int,
                        title: '${paper['number'] ?? ''}',
                      ),
                    ),
            ),
          ),
      for (final paper in papersOf('bills'))
        if (paper['invoice_date'] case final String day)
          (
            day,
            Happening(
              formats.date(day),
              strings('purchases.billOf', {'number': isolated('${paper['number']}')}),
              about: paper['payment_state'] == null
                  ? null
                  : strings.or(
                      'invoices.paymentStates.${paper['payment_state']}',
                      '${paper['payment_state']}',
                    ),
              onOpen: paper['id'] is! int
                  ? null
                  : () => openPage(
                      context,
                      RecordDetailScreen.invoice(
                        auth: auth,
                        id: paper['id'] as int,
                        title: '${paper['number'] ?? ''}',
                        filters: filters,
                      ),
                    ),
            ),
          ),
    ]..sort((a, b) => a.$1.compareTo(b.$1));
    final withheld = {?withheldOf('receipts'), ?withheldOf('bills')};

    return Tile(
      title: strings('purchases.course'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          TimeLine([for (final (_, one) in course) one]),
          for (final why in withheld)
            ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        ],
      ),
    );
  }

  Widget _known(BuildContext context) {
    final strings = Strings.of(context);
    final known = [
      (strings('purchases.reference'), data['supplier_reference'] as String?),
      (strings('purchases.buyer'), data['buyer'] as String?),
      // V3 §22's source company and source account, read through the one helper the shared record layouts use, so the
      // two screens cannot drift apart on when the account is worth naming.
      ...recordSourceRows(strings, data),
    ];

    return Tile(
      title: strings('details.title'),
      child: Pairs([
        for (final (label, value) in known)
          if (value != null && value.isNotEmpty) (label, NameText(value)),
      ]),
    );
  }
}

/// Each line of an order as a tank that is as full as what of it has come; what has not is hatched. A press names one
/// where the day it was expected on stood.
class _Tanks extends StatefulWidget {
  const _Tanks(this.lines, {this.grip, this.atRest});

  final List<_Ordered> lines;

  /// The corner its words keep clear of.
  final Cuts? grip;
  final String? atRest;

  @override
  State<_Tanks> createState() => _TanksState();
}

class _TanksState extends State<_Tanks> {
  static const _high = 112.0;

  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final hue = InHue.of(context);
    final known = [
      for (final line in widget.lines)
        if (line.share != null) line,
    ];
    final at = _chosen;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings('purchases.cameOfEach'), style: quiet),
        const SizedBox(height: Space.two),
        Semantics(
          label: strings('purchases.cameOfEach'),
          container: true,
          child: Finger(
            count: known.length,
            chosen: at ?? 0,
            onChoose: (at) => setState(() => _chosen = at),
            child: SizedBox(
              height: _high,
              child: Row(
                spacing: known.length > 14 ? 2 : Space.two,
                children: [
                  for (final (own, line) in known.indexed)
                    Expanded(
                      child: Opacity(
                        opacity: at == null || own == at ? 1 : 0.5,
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(
                            known.length > 14 ? Corner.mark : Corner.inner,
                          ),
                          child: Stack(
                            fit: StackFit.expand,
                            children: [
                              ColoredBox(color: context.shades.up),
                              const Hatched(),
                              Align(
                                alignment: Alignment.bottomCenter,
                                child: Once(
                                  builder: (context, far) => FractionallySizedBox(
                                    widthFactor: 1,
                                    heightFactor: line.share! * far,
                                    child: DecoratedBox(
                                      decoration: BoxDecoration(
                                        gradient: LinearGradient(
                                          begin: Alignment.topCenter,
                                          end: Alignment.bottomCenter,
                                          colors: [hue.lit, hue.hue, hue.deep],
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
        const SizedBox(height: Space.two),
        AboveGrip(
          widget.grip,
          child: Semantics(
            liveRegion: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (at != null) ...[
                  NameText(known[at].name, style: context.type.titleSmall),
                  Text(known[at].said(strings, formats), style: quiet),
                ] else if (widget.atRest case final words?)
                  Text(words, style: quiet),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
