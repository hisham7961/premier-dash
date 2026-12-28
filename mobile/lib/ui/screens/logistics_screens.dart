/// Payments, deliveries and stock on hand.
///
/// The three lists the original prompt asked for and the first cycle did not build. They
/// share the paging, the card and the chip vocabulary of the other record lists, so the app
/// reads as one product rather than as three sittings.
///
/// Each of them shows a sentence the server wrote. A list of payments that silently leaves
/// out the business's transfers to itself, or a list of deliveries filtered against one of
/// two dates, is not what its title says it is, and the phone says so in the same words the
/// web does because both read it from the same `meta`.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart' hide Page;
import '../../models/stock_items.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/field.dart' show FindField;
import '../kit/head.dart';
import '../kit/passage.dart';
import '../kit/signs.dart';
import '../widgets/company_chip.dart';
import '../widgets/inventory/stock_item_row.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart';
import 'list_screens.dart';
import 'record_detail_screens.dart';

/// The server writes its notes in both languages; show the reader's own.
String? _note(BuildContext context, Map<String, dynamic> meta, String key) {
  final arabic = Localizations.localeOf(context).languageCode == 'ar';
  final value = arabic ? (meta['${key}_ar'] ?? meta[key]) : meta[key];
  final text = value == null ? '' : '$value';

  return text.isEmpty ? null : text;
}

/// A single line of filter chips that scrolls sideways.
///
/// Four warehouses wrapped onto three lines and took half the screen before a figure
/// appeared. A rail keeps the filter one line tall however many choices the API offers.
class _ChipRail extends StatelessWidget {
  const _ChipRail({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      // The rail runs to both edges of the list, so a chip scrolled to the end is not
      // left hard against the screen.
      padding: const EdgeInsets.symmetric(horizontal: 2),
      child: Row(
        children: [
          for (final (index, chip) in children.indexed) ...[
            if (index > 0) const SizedBox(width: 8),
            chip,
          ],
        ],
      ),
    ),
  );
}

/// A sentence from the API, set quietly above a list.
class _MetaNote extends StatelessWidget {
  const _MetaNote(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: Text(
      text,
      style: Theme.of(context).textTheme.bodySmall
          ?.copyWith(color: PremierColors.of(context).subtle, height: 1.5),
    ),
  );
}

Color paymentStateTone(BuildContext context, String state) => switch (state) {
  'paid' || 'posted' || 'reconciled' => PremierColors.of(context).positive,
  'in_process' => PremierColors.of(context).warning,
  'cancel' || 'rejected' => PremierColors.of(context).negative,
  _ => PremierColors.of(context).info,
};

Color deliveryStateTone(BuildContext context, String state) => switch (state) {
  'done' => PremierColors.of(context).positive,
  'cancel' => PremierColors.of(context).negative,
  'waiting' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

// ------------------------------------------------------------------ payments

class PaymentsScreen extends StatefulWidget {
  const PaymentsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<PaymentsScreen> createState() => _PaymentsScreenState();
}

class _PaymentsScreenState extends State<PaymentsScreen> {
  bool _withTransfers = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('payments.title')),
        actions: [
          IconButton(
            tooltip: strings('payments.includeTransfers'),
            isSelected: _withTransfers,
            onPressed: () => setState(() => _withTransfers = !_withTransfers),
            icon: const Icon(Signs.swap),
            selectedIcon: Icon(Signs.swap, color: PremierColors.of(context).warning),
          ),
        ],
      ),
      body: PagedList<PaymentRow>(
        key: ValueKey(_withTransfers),
        emptyText: strings('payments.empty'),
        fetch: (page) => widget.auth.records.payments({
          'page': page,
          'per_page': 25,
          'sort': 'date',
          'direction': 'desc',
          if (_withTransfers) 'include_internal_transfers': 1,
        }),
        metaHeader: (context, meta) {
          final scope = _note(context, meta, 'scope_note');
          final amounts = _note(context, meta, 'amounts_note');

          /*
           * Payments Odoo never classified either way. Unless transfers are asked for the
           * server keeps them out of a list headed "payments" — the safe direction, since an
           * unclassified payment cannot be added into collections — but a list that merely
           * came back shorter would disagree with the bank statement for a reason nothing on
           * screen explained. The server sends a count rather than a sentence, so this reads
           * correctly in Arabic, where two is its own form.
           */
          final unclassified = meta['unclassified_transfers'];
          final strings = Strings.of(context);
          final withheld = unclassified is int && unclassified > 0
              ? strings.plural(
                  _withTransfers ? 'payments.unclassifiedShown' : 'payments.unclassifiedWithheld',
                  unclassified,
                )
              : null;

          final lines = [scope, withheld, amounts].whereType<String>();

          return lines.isEmpty ? null : _MetaNote(lines.join('\n'));
        },
        itemBuilder: (context, payment) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    payment.name,
                    textAlign: readersEdge(context),
                    textDirection: directionOf(payment.name),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                // A gap the chip cannot be pushed into. Without it, a long record
                // number ends flush against the status in Arabic, where the title is
                // laid out from the other edge and the two run together.
                const SizedBox(width: 10),
                StatusChip(
                  strings(payment.isInbound ? 'payments.inbound' : 'payments.outbound'),
                  tone: payment.isInbound ? PremierColors.of(context).positive : null,
                ),
              ],
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    payment.partner ?? '—',
                    textAlign: readersEdge(context),
                    textDirection: directionOf(payment.partner ?? ''),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  // The figure first, then the rest of the line; the rest drops below it
                  // rather than being cut off when a long amount leaves it no room.
                  FigureRow(
                    start: MoneyText(
                      payment.amount,
                      currency: payment.currency,
                      decimals: moneyDecimals([payment.currencyDecimals]),
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500),
                    ),
                    end: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        // Three states. A payment Odoo never classified is not a payment that
                        // is not a transfer, and the chip says which of the two it is.
                        if (payment.isInternalTransfer == true)
                          StatusChip(
                            strings('payments.transfer'),
                            tone: PremierColors.of(context).warning,
                          )
                        else if (payment.isInternalTransfer == null)
                          StatusChip(strings('payments.transferUnknown'))
                        else
                          Text(
                            formats.date(payment.date),
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(fontSize: TypeStep.zero),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            onTap: () => openPage(
              context,
              RecordDetailScreen.payment(auth: widget.auth, id: payment.id, title: payment.name),
            ),
          ),
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------- deliveries

class DeliveriesScreen extends StatefulWidget {
  const DeliveriesScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<DeliveriesScreen> createState() => _DeliveriesScreenState();
}

class _DeliveriesScreenState extends State<DeliveriesScreen> {
  static const _kinds = ['outgoing', 'incoming', 'internal'];
  static const _permissions = {
    'outgoing': 'sales.view',
    'incoming': 'purchases.view',
    'internal': 'inventory.view',
  };

  String? _kind;
  bool _lateOnly = false;

  /// A kind this reader may not open is not offered. The server would refuse it, and an
  /// empty list after choosing a filter reads as "there are none".
  bool _allows(String kind) => widget.auth.user?.can(_permissions[kind]!) ?? false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final offered = _kinds.where(_allows).toList();

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('deliveries.title')),
        actions: [
          IconButton(
            tooltip: strings('deliveries.lateOnly'),
            isSelected: _lateOnly,
            onPressed: () => setState(() => _lateOnly = !_lateOnly),
            icon: const Icon(Signs.clock),
            selectedIcon: Icon(Signs.clock, color: PremierColors.of(context).negative),
          ),
        ],
      ),
      body: PagedList<DeliveryRow>(
        key: ValueKey('${_kind ?? ''}:$_lateOnly'),
        emptyText: strings('deliveries.empty'),
        header: offered.length < 2
            ? null
            : _ChipRail(
                children: [
                  ChoiceChip(
                    label: Text(strings('deliveries.allKinds')),
                    selected: _kind == null,
                    onSelected: (_) => setState(() => _kind = null),
                  ),
                  for (final kind in offered)
                    ChoiceChip(
                      label: Text(strings('deliveries.kinds.$kind')),
                      selected: _kind == kind,
                      onSelected: (_) => setState(() => _kind = kind),
                    ),
                ],
              ),
        fetch: (page) => widget.auth.records.deliveries({
          'page': page,
          'per_page': 25,
          'sort': 'scheduled',
          'direction': 'desc',
          // Sent rather than left to the server's default, so the dates on screen and the
          // dates the list was built from can never be two different things.
          'date_basis': 'scheduled',
          if (_kind != null) 'kind': _kind,
          if (_lateOnly) 'late': 1,
        }),
        metaHeader: (context, meta) {
          final note = _note(context, meta, 'date_basis_note');
          return note == null ? null : _MetaNote(note);
        },
        itemBuilder: (context, delivery) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    delivery.name,
                    textAlign: readersEdge(context),
                    textDirection: directionOf(delivery.name),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                // A gap the chip cannot be pushed into. Without it, a long record
                // number ends flush against the status in Arabic, where the title is
                // laid out from the other edge and the two run together.
                const SizedBox(width: 10),
                StatusChip(
                  strings.or('deliveries.states.${delivery.state}', delivery.state),
                  tone: deliveryStateTone(context, delivery.state),
                ),
              ],
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    delivery.partner ?? '—',
                    textAlign: readersEdge(context),
                    textDirection: directionOf(delivery.partner ?? ''),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  FigureRow(
                    start: Text(
                      strings.or('deliveries.kinds.${delivery.kind}', delivery.kind),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: TypeStep.zero, fontWeight: FontWeight.w500),
                    ),
                    end: delivery.isLate
                        ? StatusChip(
                            strings.plural('deliveries.daysLate', delivery.daysLate ?? 0),
                            tone: PremierColors.of(context).negative,
                          )
                        : Text(
                            delivery.completedAt != null
                                ? strings('deliveries.completedOn', {
                                    'date': formats.date(delivery.completedAt),
                                  })
                                // A cancelled movement is not due on any date. Saying it is
                                // promises the reader something that is not going to happen.
                                : strings(
                                    delivery.state == 'cancel'
                                        ? 'deliveries.wasScheduledFor'
                                        : 'deliveries.scheduledFor',
                                    {'date': formats.date(delivery.scheduledAt)},
                                  ),
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(fontSize: TypeStep.zero),
                          ),
                  ),
                ],
              ),
            ),
            onTap: () => openPage(
              context,
              RecordDetailScreen.delivery(auth: widget.auth, id: delivery.id, title: delivery.name),
            ),
          ),
        ),
      ),
    );
  }
}

// --------------------------------------------------------------------- stock

/// What the stock screen is showing: an item, a shelf, or a batch and its date.
///
/// Three questions, not three screens. "Where is this item and how much is left", "what is on
/// this shelf" and "what is about to go out of date" are asked by the same person in the same
/// minute, and the web has them as three tabs of one page for that reason.
///
///  - [items] is the view the owner's note of this round asked for — *"المخازن والمجموع من
///    الصنف … لازم يكون عارفين هذا الصنف وين وكم باقي"* — one row per item, its total across
///    every place it is held in, and the warehouses and shelves beneath it. It is the default,
///    because it is the question somebody opening a stock screen is usually asking, and the
///    same decision the web took.
///  - [balances] is the quant list this screen used to open on, kept exactly as it was. It is
///    the right answer to "what is on this shelf" — a stock-take reads down it — and it is
///    what the lot and valuation columns belong to. Folding the two together would have given
///    one list that answers neither.
///  - [lots] is expiry, which is a property of the batch rather than of where the batch sits.
enum _StockView { items, balances, lots }

/// How the item list is ordered: the three figures it is read for.
///
/// `places` is offered because "which items are spread across the most branches" is a real
/// question here and the server answers it in the same aggregate. The endpoint also sorts by
/// name and SKU and this does not offer those, because the search field above is the faster
/// way to reach a product the reader can already name. The same three the web offers.
const _itemSorts = ['quantity', 'available', 'places'];

class StockScreen extends StatefulWidget {
  const StockScreen({super.key, required this.auth, this.filters});

  final AuthController auth;

  /// The reader's company grant and current selection, for the company label on each row.
  ///
  /// Optional, and null at one of the two call sites: `shell_screen.dart` constructs this
  /// screen without it and that file belongs to another cluster this round, so the one-line
  /// change is a handoff rather than an edit here. Without a controller there is no grant to
  /// judge the label's rule against, so no label is drawn and the rows read as they did
  /// before — never a chip with a guessed name on it.
  final FiltersController? filters;

  @override
  State<StockScreen> createState() => _StockScreenState();
}

class _StockScreenState extends State<StockScreen> {
  final _search = TextEditingController();

  List<WarehouseOption> _warehouses = const [];
  int? _warehouseId;
  _StockView _view = _StockView.items;
  String _query = '';

  /// Items: which of the three figures the list is ordered by.
  String _sort = _itemSorts.first;

  /// The `meta` of the item list's current answer — the registry ids for its three figures and
  /// how many warehouses the reader has — which every row needs and `PagedList` hands only to
  /// its header.
  ///
  /// Held here rather than threaded through `PagedList`, which four other screens draw
  /// through: widening its contract so one of them can pass a block down to its rows is a
  /// change to all five. It is assigned inside this screen's own `fetch`, which runs before
  /// `PagedList` calls `setState` for the page that arrived, so the rows of that page are
  /// built from the meta of that answer and never from the previous one's. Deliberately not
  /// `setState` here: there is nothing of this screen's own to rebuild, and the list below is
  /// about to rebuild itself.
  Map<String, dynamic>? _itemsMeta;

  /// Balances: whether to hide the products that are at zero. The server defaults this to
  /// true, so the screen starts where the server starts.
  bool _inStockOnly = true;

  /// Lots: whether to show only the batches that are already past their date.
  bool _expiredOnly = false;

  @override
  void initState() {
    super.initState();
    _companies = {...?widget.filters?.companyIds};
    _loadWarehouses();
    widget.filters?.addListener(_filtersChanged);
  }

  @override
  void dispose() {
    widget.filters?.removeListener(_filtersChanged);
    _search.dispose();
    super.dispose();
  }

  /// Rebuild, which re-keys the list below and so starts it again at page one.
  ///
  /// Every list in this app is keyed on what it is a list OF, and the companies in view are
  /// part of that: appending a narrower scope's rows under a wider scope's would be two
  /// questions under one heading.
  void _filtersChanged() {
    if (!mounted) return;
    final now = {...?widget.filters?.companyIds};
    final others = !setEquals(now, _companies);
    setState(() {
      if (!others) return;
      // A warehouse is one company's, and so is the list of them.
      _companies = now;
      _warehouses = const [];
      _warehouseId = null;
    });
    if (others) _loadWarehouses();
  }

  Set<int> _companies = const {};

  /// The companies the lists are narrowed to, as the API reads them.
  ///
  /// Only the companies, and deliberately not the period that `FiltersController.recordQuery`
  /// also carries: a stock position has no period. It is a snapshot of what is on the shelf
  /// now, and sending a date range would invite the reader to think the figures answered to
  /// one.
  ///
  /// Until the owner's note of this round this screen sent no company narrowing at all, so
  /// the filter sheet could be set to one company while the list went on showing every
  /// company's shelves — and with the company label now on each row, that would have read as
  /// the label disagreeing with the filter.
  Map<String, dynamic> get _companyScope {
    final chosen = widget.filters?.companyIds ?? const <int>{};

    return chosen.isEmpty ? const {} : {'companies': chosen.toList()..sort()};
  }

  /// The signature of everything the server would answer differently: used in each list's key
  /// so a change starts it again rather than appending to it.
  String get _scopeSignature => widget.filters?.signature ?? '';

  /// The picker is fed by the API, not by the rows on screen: a filter built from the
  /// current page could only ever offer what is already visible.
  Future<void> _loadWarehouses() async {
    final asked = _companies;
    try {
      final rows = await widget.auth.records.warehouses();
      if (mounted && asked == _companies) setState(() => _warehouses = rows);
    } catch (_) {
      // A picker that could not be loaded is simply absent. The list itself still works,
      // unfiltered, and an error banner over a filter nobody asked for is noise.
    }
  }

  /// Two companies can each call a store "Main Warehouse". Where they do, the company is
  /// named as well, so the picker is not two identical chips.
  String _label(WarehouseOption warehouse) {
    final sameName = _warehouses.where((other) => other.name == warehouse.name).length;
    if (sameName < 2) return warehouse.name;

    final company = widget.auth.user?.companies
        .where((company) => company.id == warehouse.companyId)
        .firstOrNull;

    return company == null ? warehouse.name : '${warehouse.name} — ${company.displayName}';
  }

  void _switchTo(_StockView next) {
    setState(() {
      _view = next;
      /*
       * The warehouse filter survives the move between the two stock views and is dropped on
       * the way to batches. Both stock views honour it — in the item view it narrows which
       * items are listed AND what their totals cover, which the server states back in
       * `meta.warehouse_id` — so carrying it over is carrying the reader's question. A lot's
       * expiry belongs to the batch and not to the shelf it stands on, and `/inventory/lots`
       * has no warehouse to filter by: carrying the choice there would show a warehouse in
       * the filter and every warehouse in the list.
       */
      if (next == _StockView.lots) _warehouseId = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final items = _view == _StockView.items;
    final lots = _view == _StockView.lots;

    return Scaffold(
      appBar: HeadBar(
        // The heading names the screen and the tabs name the questions. `stock.title` reads
        // "Stock by location", which was this whole screen and is now one of its three views.
        title: Text(strings('stock.pageTitle')),
        actions: [
          /*
           * The item list sorts on three figures and this is where the choice lives, because
           * there is no table header to click on a phone. Only in that view: the quant list
           * is ordered by the server's own default and the batch list by expiry, which is the
           * whole reason that list exists.
           */
          if (items)
            PopupMenuButton<String>(
              tooltip: strings('stock.sortBy'),
              icon: const Icon(Signs.swapDown),
              initialValue: _sort,
              onSelected: (value) => setState(() => _sort = value),
              itemBuilder: (context) => [
                for (final sort in _itemSorts)
                  PopupMenuItem(
                    value: sort,
                    child: Text(
                      strings(switch (sort) {
                        'quantity' => 'stock.onHand',
                        'available' => 'stock.freeToUse',
                        _ => 'stock.placesSort',
                      }),
                    ),
                  ),
              ],
            ),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(52),
          /*
           * A rail of choice chips rather than a `SegmentedButton`. Two segments fitted; three
           * Arabic labels at one and a half times the text size do not, and a segmented button
           * answers that by overflowing — `handset_layout_test.dart` lays every screen out at
           * exactly that size and treats an overflow as a failure. `_ChipRail` is the pattern
           * the deliveries list above already uses for the same reason, and it stays one line
           * tall however long the words are.
           */
          child: _ChipRail(
            children: [
              for (final (view, key) in const [
                (_StockView.items, 'stock.byItem'),
                (_StockView.balances, 'stock.byLocation'),
                (_StockView.lots, 'nav.lots'),
              ])
                ChoiceChip(
                  label: Text(strings(key)),
                  selected: _view == view,
                  onSelected: (_) => _switchTo(view),
                ),
            ],
          ),
        ),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: FindField(
              says: strings(lots ? 'stock.searchLotsHint' : 'stock.searchHint'),
              controller: _search,
              onSubmitted: (value) => setState(() => _query = value.trim()),
            ),
          ),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(8, 4, 8, 0),
              child: lots
                  ? FilterChip(
                      label: Text(strings('stock.expiredOnly')),
                      selected: _expiredOnly,
                      onSelected: (value) => setState(() => _expiredOnly = value),
                    )
                  // Both stock views take it, and the item view takes it the same way: the
                  // server filters the SUM rather than each quant, so an item whose branches
                  // cancel out is not listed as in stock instead of being listed at nought.
                  : FilterChip(
                      label: Text(strings('stock.inStockOnly')),
                      selected: _inStockOnly,
                      onSelected: (value) => setState(() => _inStockOnly = value),
                    ),
            ),
          ),
          Expanded(
            child: switch (_view) {
              _StockView.items => _items(context),
              _StockView.balances => _balances(context),
              _StockView.lots => _lots(context),
            },
          ),
        ],
      ),
    );
  }

  /// The warehouse picker, shared by the two stock views.
  ///
  /// Fed by the API and not by the rows on screen: a filter built from the current page could
  /// only ever offer what is already visible.
  Widget? _warehouseRail(BuildContext context) {
    if (_warehouses.length < 2) return null;
    final strings = Strings.of(context);

    return _ChipRail(
      children: [
        ChoiceChip(
          label: Text(strings('stock.allWarehouses')),
          selected: _warehouseId == null,
          onSelected: (_) => setState(() => _warehouseId = null),
        ),
        for (final warehouse in _warehouses)
          ChoiceChip(
            label: Text(_label(warehouse)),
            selected: _warehouseId == warehouse.id,
            onSelected: (_) => setState(() => _warehouseId = warehouse.id),
          ),
      ],
    );
  }

  /// One row per item: its total, and on opening, where it is.
  ///
  /// The four complaints of the owner's note, on the handset. Which company each figure
  /// belongs to is the chip on the row; what the figures mean is the hint bound to the ids the
  /// server names in `meta.figures`; the warehouses and the item's total are the panel the row
  /// opens into; and "وين وكم باقي" is the whole shape.
  Widget _items(BuildContext context) {
    final strings = Strings.of(context);

    /*
     * The figure hints on this screen explain REGISTRY figures — `stock_quantity`,
     * `reserved_quantity`, `available_quantity`, which is what `meta.figures` names — and the
     * catalogue every other screen in this app installs is the dashboard's own
     * (`GET /kpis/definitions`), which carries none of the three. So the scope here loads the
     * other half of the dictionary. The two are never merged: see `models/metric_registry.dart`
     * for why a screen speaks the half its figures came from and no other.
     *
     * Installed over the list rather than over the whole screen so that the request is made
     * once, for the view that reads it, and not when the reader is looking at batches.
     */
    return MetricDictionaryScope(
      load: () => widget.auth.intelligence.metricCatalogue(_companyScope),
      /*
       * Reader AND company scope, which is a key `metric_hint.dart` describes as the reader
       * alone — correctly, for the catalogue it was written against:
       * `GET /kpis/definitions` is filtered by permission and by nothing else. The registry
       * half is also answered for the companies the request names, because the server builds
       * it from `BusinessProfile::forCompanies()`, so a company switch can make it stale and
       * has to refetch it. The same two things the web's cache is keyed on.
       */
      reader: '${widget.auth.user?.id}:$_scopeSignature',
      child: PagedList<StockItem>(
        key: ValueKey(('items', _warehouseId, _query, _inStockOnly, _sort, _scopeSignature)),
        emptyText: strings('stock.empty'),
        header: _warehouseRail(context),
        fetch: (page) async {
          final answer = await widget.auth.records.stockByItem({
            'page': page,
            'per_page': 25,
            'sort': _sort,
            'direction': 'desc',
            'in_stock_only': _inStockOnly ? 1 : 0,
            if (_warehouseId != null) 'warehouse_id': _warehouseId,
            if (_query.isNotEmpty) 'search': _query,
            ..._companyScope,
          });
          _itemsMeta = answer.meta;
          return answer;
        },
        metaHeader: (context, meta) {
          // The server's own sentence about what the breakdown covers, including the one
          // thing a reader cannot see from the rows: a warehouse not listed under an item has
          // no recorded position, which is not the same as holding none.
          final note = _note(context, meta, 'scope_note');
          return note == null ? null : _MetaNote(note);
        },
        itemBuilder: (context, item) => StockItemRow(
          item: item,
          // `PagedList` hands its builder the page's meta through the header only, so the row
          // is given the controller's copy; both come from the same answer.
          meta: _itemsMeta,
          filters: widget.filters,
        ),
      ),
    );
  }

  Widget _balances(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return PagedList<StockRow>(
      key: ValueKey(('balances', _warehouseId, _query, _inStockOnly, _scopeSignature)),
      emptyText: strings('stock.empty'),
      header: _warehouseRail(context),
      fetch: (page) => widget.auth.records.stock({
        'page': page,
        'per_page': 25,
        'sort': 'quantity',
        'direction': 'desc',
        'in_stock_only': _inStockOnly ? 1 : 0,
        if (_warehouseId != null) 'warehouse_id': _warehouseId,
        if (_query.isNotEmpty) 'search': _query,
        ..._companyScope,
      }),
      metaHeader: (context, meta) {
        final note = _note(context, meta, 'scope_note');
        return note == null ? null : _MetaNote(note);
      },
      itemBuilder: (context, row) => Card(
        child: ListTile(
          contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
          title: Text(
            row.product,
            textAlign: readersEdge(context),
            textDirection: directionOf(row.product),
            style: Theme.of(context).textTheme.titleMedium,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          subtitle: Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    // Which company's shelf this is. Two companies can each call a store
                    // "Main Warehouse" and each hold the same product in it, and until the
                    // label existed those rows read as duplicates of one another — the first
                    // of the owner's four complaints, on the screen he was looking at. A
                    // `Row` and not a `Wrap`: the chip has a ceiling of its own and the rest
                    // of the line takes what is left, so a long shelf name goes on below
                    // instead of pushing the chip off the card.
                    if (widget.filters case final controller?)
                      ...companyRowChip(controller, row.companyId),
                    Expanded(
                      child: Text(
                        formats.facts([row.sku, row.warehouse, row.lot]),
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                // A Wrap, not a Row with a Spacer. Four digits of stock beside eight of
                // valuation is wider than a handset, and a Row answers that by clipping the
                // end of the line: a quantity and a value are both figures, and neither may
                // be the one that gets cut. Here the value drops to its own line instead.
                Wrap(
                  spacing: 12,
                  runSpacing: 2,
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(
                      strings('stock.onHandIs', {
                        'n': formats.count(double.tryParse(row.quantity)),
                      }),
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500),
                    ),
                    // Valuation is a separate permission. Where it is withheld the row
                    // says so; a zero would read as worthless stock.
                    if (row.value != null)
                      MoneyText(
                        row.value,
                        currency: row.valueCurrency,
                        decimals: moneyDecimals([row.valueCurrencyDecimals]),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: TypeStep.zero),
                      )
                    else
                      Text(
                        strings('stock.valueHidden'),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          fontSize: TypeStep.zero,
                          color: PremierColors.of(context).subtle,
                        ),
                      ),
                  ],
                ),
                if (row.available != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: Text(
                      strings('stock.reservedAndAvailable', {
                        'reserved': formats.count(double.tryParse(row.reserved ?? '0')),
                        'available': formats.count(double.tryParse(row.available ?? '0')),
                      }),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: TypeStep.zero),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// Batches, soonest to expire first.
  ///
  /// Only batches that carry an expiry date at all — the endpoint does not return the rest,
  /// because a batch with no date has nothing to say on this screen. The days remaining are
  /// signed: a negative number is stock that is past its date and still somewhere, which is
  /// the only row on the screen that needs acting on today.
  Widget _lots(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return PagedList<LotRow>(
      key: ValueKey(('lots', _query, _expiredOnly, _scopeSignature)),
      emptyText: strings('stock.lotsEmpty'),
      fetch: (page) => widget.auth.records.lots({
        'page': page,
        'per_page': 25,
        'sort': 'expiry',
        'direction': 'asc',
        if (_expiredOnly) 'expired_only': 1,
        if (_query.isNotEmpty) 'search': _query,
        ..._companyScope,
      }),
      itemBuilder: (context, row) {
        final days = row.daysRemaining;
        final product = row.product ?? '—';

        return Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
            title: Text(
              product,
              textAlign: readersEdge(context),
              textDirection: directionOf(product),
              style: Theme.of(context).textTheme.titleMedium,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // The batch number is an identifier, so it is set left to right and in the
                  // face identifiers are set in, whichever way the page runs.
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      formats.facts([row.lot, row.sku]),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: TypeStep.zero),
                    ),
                  ),
                  const SizedBox(height: 6),
                  // Same rule as the balances row: the quantity and the date both stay
                  // whole, and the second one moves down a line rather than being clipped.
                  Wrap(
                    spacing: 12,
                    runSpacing: 2,
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        // The batch's own quantity, said as such. "On hand" is a position
                        // on a shelf and belongs to the other view of this screen.
                        strings('stock.inThisBatch', {
                          'n': formats.count(double.tryParse(row.quantity)),
                        }),
                        style: Theme.of(context).textTheme.bodyLarge
                            ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500),
                      ),
                      Text(
                        // The month name is already in the reader's language, so forcing
                        // the line left to right threw the year across to the day.
                        formats.date(row.expiryDate?.toIso8601String()),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: TypeStep.zero),
                      ),
                    ],
                  ),
                  if (days != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: StatusChip(
                        // Said in words, not only in a colour: an export may be printed and a
                        // reader may not separate red from amber.
                        // "Expires today" is written out rather than left to the plural
                        // table: the Zero form only exists in Arabic, so English fell
                        // through to the base and said "0 days left" on the one row that
                        // needed acting on this morning.
                        days < 0
                            ? strings.plural('stock.expiredDaysAgo', -days)
                            : days == 0
                            ? strings('stock.expiresToday')
                            : strings.plural('stock.daysLeft', days),
                        // A batch with weeks left is not news, so it gets the quiet
                        // default rather than a third colour competing for attention.
                        tone: days < 0
                            ? PremierColors.of(context).negative
                            : days <= 14
                            ? PremierColors.of(context).warning
                            : null,
                      ),
                    ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
