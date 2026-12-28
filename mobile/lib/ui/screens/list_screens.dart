/// The record lists: orders, invoices, products.
///
/// Paged from the server — the API holds 1,179 invoices and a phone has no business holding
/// them all. The count under each list is the API's own total, not the length of what has
/// been fetched so far.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart' hide Page;
import '../../models/records.dart' as api show Page;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/field.dart' show FindField;
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../kit/said.dart' show Shape;
import '../kit/signs.dart';
import '../kit/tile.dart' show Ground;
import '../widgets/company_chip.dart';
import '../widgets/primitives.dart';
import '../widgets/reading.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'record_detail_screens.dart';

/// Scroll-to-load paging, shared by every list in the app.
///
/// Ten screens, in five files: the orders, invoices and payments lists here, the customer
/// directory, the supplier directory, the purchase-order list, and the four lists in
/// `logistics_screens.dart`. It said "the three lists" from the release when there were three,
/// and was still saying it at ten.
class PagedList<T> extends StatefulWidget {
  const PagedList({
    super.key,
    required this.fetch,
    required this.itemBuilder,
    required this.emptyText,
    this.above,
    this.header,
    this.metaHeader,
  });

  final Future<api.Page<T>> Function(int page) fetch;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final String emptyText;

  /// Above the rows, and above the words for there being none: what a reader has to know before an
  /// empty list means anything.
  final Widget? above;
  final Widget? header;

  /// Built from the API's own `meta` once a page has arrived.
  ///
  /// Some lists are not what their title says without a sentence: payments leave out the
  /// business's transfers to itself, deliveries are filtered against one of two dates. The
  /// server writes those sentences, in both languages, and this is where they go — rather
  /// than a copy in the phone's own strings that can drift away from what the server did.
  final Widget? Function(BuildContext context, Map<String, dynamic> meta)? metaHeader;

  @override
  State<PagedList<T>> createState() => PagedListState<T>();
}

class PagedListState<T> extends State<PagedList<T>> with FollowsReading<PagedList<T>> {
  final _controller = ScrollController();
  final _items = <T>[];

  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  Map<String, dynamic> _meta = const {};
  LoadState _state = LoadState.idle;
  ApiException? _error;

  /// Which question these rows answer. The same guard as `AsyncViewState._generation`, for
  /// the same reason: `refresh()` clears the list and refills it, so a superseded first page
  /// landing after a newer one replaced the current period's records with the previous
  /// period's — under the heading of the current one. `mounted` does not answer this.
  int _generation = 0;

  /// How the last attempt to begin the list again ended, where its former rows are still there.
  LoadState? _notRefreshed;

  /// The list was narrowed or is being read again: what is there answers the question before.
  bool _replacing = false;

  @override
  void initState() {
    super.initState();
    _controller.addListener(_onScroll);
    refresh();
  }

  @override
  void dispose() {
    _controller.removeListener(_onScroll);
    _controller.dispose();
    super.dispose();
  }

  void _onScroll() {
    // `_error == null` is the part that matters: a page that failed leaves `_page` where it
    // was, so without it every further scroll event asked the server for the same page again
    // — and the reader, sitting at the bottom of the list, is the one generating those
    // events. The tail now says what happened and offers the retry (FLU-02).
    if (_controller.position.extentAfter < 400 &&
        _state != LoadState.loading &&
        _error == null &&
        _page < _lastPage) {
      _load(_page + 1);
    }
  }

  /// The last row: the next page arriving, the next page having failed, or the end.
  ///
  /// A failed page used to render the same spinner as a page still on its way, for as long
  /// as the reader cared to wait.
  Widget _tail(BuildContext context) {
    final failure = _error;

    if (failure != null) {
      final strings = Strings.of(context);
      final colors = PremierColors.of(context);
      final sentence = failure.isForbidden
          ? 'state.forbidden'
          : failure.isOffline
          ? 'state.offline'
          : 'state.error';

      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 14),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Flexible(
              child: Text(
                strings(sentence),
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: failure.isForbidden ? colors.muted : PremierColors.of(context).negative,
                ),
              ),
            ),
            // Nothing is gained by asking again for a page this account may not read.
            if (!failure.isForbidden) ...[
              const SizedBox(width: 10),
              TextButton(
                onPressed: _state == LoadState.loading
                    ? null
                    : () => _page < _lastPage ? _load(_page + 1) : refresh(),
                child: Text(strings('app.retry')),
              ),
            ],
          ],
        ),
      );
    }

    if (_page >= _lastPage) return const SizedBox(height: 8);

    return const Padding(
      padding: EdgeInsets.symmetric(vertical: 18),
      child: Center(child: CircularProgressIndicator.adaptive()),
    );
  }

  @override
  Future<void> refresh() => _load(1, replace: true);

  @override
  void forgetAnswer() {
    _generation++;
    _items.clear();
    _total = 0;
    _meta = const {};
    _state = LoadState.idle;
    _error = null;
    _notRefreshed = null;
    _replacing = false;
  }

  Future<void> _load(int page, {bool replace = false}) async {
    final generation = ++_generation;
    setState(() {
      if (asksAnother()) forgetAnswer();
      _generation = generation;
      _state = LoadState.loading;
      _error = null;
      _replacing = replace && _items.isNotEmpty;
    });

    try {
      final result = await widget.fetch(page);
      if (!mounted || generation != _generation) return;
      setState(() {
        if (replace) _items.clear();
        _items.addAll(result.rows);
        _page = result.page;
        _lastPage = result.lastPage;
        _total = result.total;
        _meta = result.meta;
        _state = _items.isEmpty ? LoadState.empty : LoadState.ready;
        _notRefreshed = null;
        _replacing = false;
      });
    } on ApiException catch (cause) {
      if (!mounted || generation != _generation) return;
      setState(() {
        _error = cause;
        _state = cause.isForbidden
            ? LoadState.forbidden
            : cause.isOffline
            ? LoadState.offline
            : LoadState.error;
        // What this account may no longer read is not left lying there.
        if (cause.isForbidden) _items.clear();
        if (replace) _notRefreshed = _items.isEmpty ? null : _state;
        _replacing = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    if (_items.isEmpty && (_state == LoadState.loading || _state == LoadState.idle)) {
      return ListView(padding: pageRoom(context), children: [Shape.rows(8)]);
    }

    if (_items.isEmpty) {
      return RefreshIndicator(
        onRefresh: refresh,
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            if (_state == LoadState.empty) ?widget.above,
            const SizedBox(height: 60),
            StateBlock(
              state: _state == LoadState.empty ? LoadState.empty : _state,
              title: _state == LoadState.empty ? widget.emptyText : null,
              onRetry: refresh,
            ),
          ],
        ),
      );
    }

    final room = pageRoom(context);
    final sides = EdgeInsets.only(left: room.left, right: room.right);

    return RefreshIndicator(
      onRefresh: refresh,
      child: CustomScrollView(
        controller: _controller,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: sides + EdgeInsets.only(top: room.top, bottom: Space.two),
            sliver: SliverToBoxAdapter(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (widget.above case final above?)
                    Padding(padding: const EdgeInsets.only(bottom: 14), child: above),
                  if (widget.header != null) widget.header!,
                  ?widget.metaHeader?.call(context, _meta),
                  if (_notRefreshed case final ended?)
                    StaleNotice(
                      state: ended,
                      onRetry: _replacing ? null : refresh,
                      margin: const EdgeInsets.only(bottom: 8),
                    )
                  else if (_error != null && _error!.isOffline)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: StatusChip(
                        strings('state.offline'),
                        tone: PremierColors.of(context).warning,
                      ),
                    ),
                  Text(
                    // A bare "545" at the top of a list says nothing about what was
                    // counted; the API's own total, named.
                    strings.plural('list.count', _total, {
                      'n': Formats(Localizations.localeOf(context).languageCode).count(_total),
                    }),
                    style: Theme.of(context).textTheme.labelSmall,
                  ),
                ],
              ),
            ),
          ),
          SliverPadding(
            padding: sides,
            sliver: DecoratedSliver(
              decoration: BoxDecoration(
                color: context.shades.tile,
                borderRadius: BorderRadius.circular(Corner.tile),
              ),
              sliver: SliverList.separated(
                itemCount: _items.length,
                separatorBuilder: (_, _) => const Divider(indent: 18, endIndent: 18),
                itemBuilder: (context, at) {
                  // One sheet of rows: a card of a row gives up its own ground for that of the sheet.
                  final row = Ground(
                    child: CardTheme(
                      data: _rowOf(at),
                      child: Builder(builder: (context) => widget.itemBuilder(context, _items[at])),
                    ),
                  );

                  // Seen to be waiting: these are the rows of the question before.
                  return _replacing ? Opacity(opacity: 0.55, child: row) : row;
                },
              ),
            ),
          ),
          SliverPadding(
            padding: sides + EdgeInsets.only(bottom: room.bottom),
            sliver: SliverToBoxAdapter(child: _tail(context)),
          ),
        ],
      ),
    );
  }

  /// The first and the last keep a finger inside the corners of the sheet.
  CardThemeData _rowOf(int at) => CardThemeData(
    color: context.shades.tile.withValues(alpha: 0),
    elevation: 0,
    margin: EdgeInsets.zero,
    clipBehavior: Clip.antiAlias,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(
        top: at == 0 ? const Radius.circular(Corner.tile) : Radius.zero,
        bottom: at == _items.length - 1 ? const Radius.circular(Corner.tile) : Radius.zero,
      ),
    ),
  );
}

Color orderStateTone(BuildContext context, String state) => switch (state) {
  'sale' || 'done' => PremierColors.of(context).positive,
  'cancel' => PremierColors.of(context).negative,
  'draft' || 'sent' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

Color paymentStateTone(BuildContext context, String? state) => switch (state) {
  'paid' || 'in_payment' => PremierColors.of(context).positive,
  'partial' => PremierColors.of(context).warning,
  'reversed' || 'invoicing_legacy' => PremierColors.of(context).info,
  _ => PremierColors.of(context).negative,
};

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  final _list = GlobalKey<PagedListState<OrderRow>>();

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
    // §15: this list is headed with whatever this business calls an order. The shell fetches
    // the profile; this rebuilds the heading if the answer lands while the list is open.
    widget.auth.terminology.addListener(_onTerminology);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    widget.auth.terminology.removeListener(_onTerminology);
    super.dispose();
  }

  void _reload() => _list.currentState?.refresh();

  void _onTerminology() {
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: Text(
          widget.auth.terminology.term('orders', strings('orders.title'), arabic: strings.isArabic),
        ),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: PagedList<OrderRow>(
        key: _list,
        emptyText: strings('orders.empty'),
        fetch: (page) => widget.auth.records.orders({
          'page': page,
          'per_page': 25,
          ...widget.filters.recordQuery,
        }),
        itemBuilder: (context, order) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    order.name,
                    textAlign: readersEdge(context),
                    textDirection: directionOf(order.name),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                // A gap the chip cannot be pushed into. Without it, a long record
                // number ends flush against the status in Arabic, where the title is
                // laid out from the other edge and the two run together.
                const SizedBox(width: 10),
                StatusChip(
                  strings.or('orders.states.${order.state}', order.state),
                  tone: orderStateTone(context, order.state),
                ),
              ],
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      // The company first, then whose order it is. A `Row` and not a `Wrap`:
                      // the chip has a ceiling of its own and the name takes what is left, so
                      // a long customer name ellipsises instead of pushing the chip off the
                      // card — which is what a `Wrap` would do, since it hands its children
                      // unbounded width and an ellipsis never fires.
                      ...companyRowChip(widget.filters, order.companyId),
                      Expanded(
                        child: Text(
                          order.partner ?? '—',
                          textAlign: readersEdge(context),
                          textDirection: directionOf(order.partner ?? ''),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  // The figure first, then the rest of the line; the rest drops below it
                  // rather than being cut off when a long amount leaves it no room.
                  FigureRow(
                    start: MoneyText(
                      order.amountTotal,
                      currency: order.currency,
                      decimals: moneyDecimals([order.currencyDecimals]),
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500),
                    ),
                    end: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          formats.date(order.dateOrder),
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
              RecordDetailScreen.order(
                auth: widget.auth,
                id: order.id,
                title: order.name,
                filters: widget.filters,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class InvoicesScreen extends StatefulWidget {
  const InvoicesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried through to an invoice's own screen, so a question asked from there is asked
  /// under the scope the rest of the app is reading under.
  final FiltersController filters;

  @override
  State<InvoicesScreen> createState() => _InvoicesScreenState();
}

class _InvoicesScreenState extends State<InvoicesScreen> {
  bool _overdueOnly = false;

  @override
  void initState() {
    super.initState();
    // The scope control in this app bar writes to the filter controller, and this screen has
    // to answer it or the control is a control that appears to do nothing.
    widget.filters.addListener(_onFilters);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    super.dispose();
  }

  /// Rebuild, so the list is re-keyed on the companies below and starts again at page one.
  void _onFilters() {
    if (mounted) setState(() {});
  }

  /// The companies the reader has chosen, as the record endpoints read them.
  ///
  /// This list used to send none, and relied on the server resolving the scope from the
  /// selection it has stored for the reader. That is true as far as it goes — `ResolveCompanyContext`
  /// does fall through to the stored selection — but it means the list answers under a scope
  /// written by a *previous* request, and `PUT /api/v1/companies/selection` is fired and not
  /// awaited. Naming the companies in the query makes this list's answer this reader's current
  /// choice, whatever the stored one is, which is note 1's "it applies to every screen".
  ///
  /// Only the companies. The period is deliberately absent: this list is sorted by due date
  /// and covers the whole ledger, there is no period control on this screen, and a query that
  /// narrowed it by the dashboard's date range would quietly hide half the overdue register.
  Map<String, dynamic> get _companyQuery {
    final ids = widget.filters.companyIds;
    return ids.isEmpty ? const {} : {'companies': ids.toList()..sort()};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('invoices.title')),
        actions: [
          // Note 1: which companies these invoices are from, said and changeable, on a screen
          // that had no filter control of any kind. Not the whole `FilterButton`: there is no
          // period on this list to change, and a period control that changed nothing would be
          // worse than none.
          ScopePill(filters: widget.filters),
          IconButton(
            tooltip: strings('kpi.overdue'),
            isSelected: _overdueOnly,
            onPressed: () => setState(() => _overdueOnly = !_overdueOnly),
            icon: const Icon(Signs.clock),
            selectedIcon: Icon(Signs.clock, color: PremierColors.of(context).negative),
          ),
        ],
      ),
      body: PagedList<InvoiceRow>(
        key: ValueKey('$_overdueOnly|${(widget.filters.companyIds.toList()..sort()).join(',')}'),
        emptyText: strings('invoices.empty'),
        fetch: (page) => widget.auth.records.invoices({
          'page': page,
          'per_page': 25,
          if (_overdueOnly) 'overdue': 1,
          'sort': 'due_date',
          'direction': 'asc',
          ..._companyQuery,
        }),
        itemBuilder: (context, invoice) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    invoice.name,
                    textAlign: readersEdge(context),
                    textDirection: directionOf(invoice.name),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                // A gap the chip cannot be pushed into. Without it, a long record
                // number ends flush against the status in Arabic, where the title is
                // laid out from the other edge and the two run together.
                const SizedBox(width: 10),
                StatusChip(
                  invoice.paymentState != null
                      ? strings.or(
                          'invoices.paymentStates.${invoice.paymentState}',
                          invoice.paymentState!,
                        )
                      : strings.or('invoices.states.${invoice.state}', invoice.state),
                  tone: paymentStateTone(context, invoice.paymentState),
                ),
              ],
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    // Same shape as the orders list above, and for the same reason: a `Row`
                    // so the chip keeps its width and the customer's name ellipsises, not a
                    // `Wrap`, which hands its children unbounded width so the ellipsis never
                    // fires and the card overflows instead.
                    children: [
                      ...companyRowChip(widget.filters, invoice.companyId),
                      Expanded(
                        child: Text(
                          invoice.partner ?? '—',
                          textAlign: readersEdge(context),
                          textDirection: directionOf(invoice.partner ?? ''),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  // The figure first, then the rest of the line; the rest drops below it
                  // rather than being cut off when a long amount leaves it no room.
                  FigureRow(
                    start: MoneyText(
                      invoice.amountTotal,
                      currency: invoice.currency,
                      decimals: moneyDecimals([invoice.currencyDecimals]),
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500),
                    ),
                    // A credit note is never overdue, whatever its residual says.
                    //
                    // Odoo reports a customer credit note's `amount_residual` as a positive
                    // magnitude — the repository's own fixtures carry the negative on
                    // `amount_residual_signed` — so an unapplied credit arrived here with a
                    // positive outstanding figure and a day count, and was drawn with the
                    // same red "321 days overdue" chip as a debt. The owner reading this
                    // list is reading it to chase late payers, and this is money the
                    // business owes. The API has always said which is which; nothing read
                    // it.
                    end: invoice.isCreditNote
                        ? StatusChip(
                            strings('invoices.creditNote'),
                            tone: PremierColors.of(context).info,
                          )
                        : (invoice.daysOverdue ?? 0) > 0
                        ? StatusChip(
                            strings.plural('invoices.overdueBy', invoice.daysOverdue!),
                            tone: PremierColors.of(context).negative,
                          )
                        : Text(
                            strings('invoices.due', {'date': formats.date(invoice.dueDate)}),
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(fontSize: TypeStep.zero),
                          ),
                  ),
                  if (invoice.amountResidual != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Wrap(
                        spacing: 4,
                        children: [
                          Text(
                            strings('invoices.residual'),
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(fontSize: TypeStep.zero),
                          ),
                          MoneyText(
                            invoice.amountResidual,
                            decimals: moneyDecimals([invoice.currencyDecimals]),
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
              RecordDetailScreen.invoice(
                auth: widget.auth,
                id: invoice.id,
                title: invoice.name,
                filters: widget.filters,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class ProductsScreen extends StatefulWidget {
  const ProductsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ProductsScreen> createState() => _ProductsScreenState();
}

class _ProductsScreenState extends State<ProductsScreen> {
  final _search = TextEditingController();
  String _query = '';

  @override
  void initState() {
    super.initState();
    // §15: a services company sells Services, not Products.
    widget.auth.terminology.addListener(_onTerminology);
    // And the scope control in this app bar has to move the list, or it is a control that
    // appears to do nothing.
    widget.filters.addListener(_onFilters);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    widget.auth.terminology.removeListener(_onTerminology);
    _search.dispose();
    super.dispose();
  }

  void _onTerminology() {
    if (mounted) setState(() {});
  }

  /// Rebuild, so the list is re-keyed on the companies below and starts again at page one.
  void _onFilters() {
    if (mounted) setState(() {});
  }

  /// The companies the reader has chosen, as the record endpoints read them. See the invoice
  /// list's own copy for why only the companies and not the period.
  Map<String, dynamic> get _companyQuery {
    final ids = widget.filters.companyIds;
    return ids.isEmpty ? const {} : {'companies': ids.toList()..sort()};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: Text(
          widget.auth.terminology.term(
            'products',
            strings('products.title'),
            arabic: strings.isArabic,
          ),
        ),
        // Note 1 on a screen that had no filter control at all. Only the scope: this list has
        // no period, and a period control that changed nothing would be worse than none.
        actions: [ScopePill(filters: widget.filters)],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
            child: FindField(
              says: strings('app.search'),
              controller: _search,
              onSubmitted: (value) => setState(() => _query = value.trim()),
            ),
          ),
          Expanded(
            child: PagedList<ProductRow>(
              key: ValueKey('$_query|${(widget.filters.companyIds.toList()..sort()).join(',')}'),
              emptyText: strings('products.empty'),
              fetch: (page) => widget.auth.records.products({
                'page': page,
                'per_page': 25,
                if (_query.isNotEmpty) 'search': _query,
                ..._companyQuery,
              }),
              itemBuilder: (context, product) => Card(
                child: ListTile(
                  contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 6),
                  title: Text(
                    product.name,
                    textAlign: readersEdge(context),
                    textDirection: directionOf(product.name),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  subtitle: Padding(
                    padding: const EdgeInsets.only(top: 4),
                    // Code, brand and price on one line where they fit, and on a
                    // second where they do not: pushed apart by a spacer, a long
                    // brand left the price nowhere to go.
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        // Inside the wrap rather than on a line of its own: Odoo keeps a
                        // product once per database and shares it between the companies of
                        // that database, so `company_id` is null for most of them and a row
                        // of its own would be mostly empty. The chip appears only on the
                        // products that really are pinned to one company.
                        ...companyRowChip(widget.filters, product.companyId),
                        if (product.sku != null)
                          Directionality(
                            textDirection: TextDirection.ltr,
                            child: Text(
                              product.sku!,
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(fontSize: TypeStep.zero),
                            ),
                          ),
                        if (product.brand != null)
                          StatusChip(product.brand!, tone: PremierColors.of(context).brand),
                        MoneyText(
                          product.listPrice,
                          currency: product.currency,
                          decimals: moneyDecimals([product.currencyDecimals]),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(fontSize: TypeStep.zero),
                        ),
                      ],
                    ),
                  ),
                  onTap: () => openPage(
                    context,
                    RecordDetailScreen.product(
                      auth: widget.auth,
                      id: product.id,
                      title: product.name,
                      filters: widget.filters,
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
