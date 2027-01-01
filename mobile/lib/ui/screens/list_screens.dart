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
import '../../models/analysis.dart';
import '../../models/json.dart' show mapOf;
import '../../models/metric.dart';
import '../../models/papers.dart' show amidLine;
import '../../models/records.dart' hide Page;
import '../../models/records.dart' as api show Page;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart' show ProseText, isolated;
import '../widgets/reading.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'record_detail_screens.dart';
import 'record_news.dart';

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
    this.picks = const [],
    this.counts,
    this.cautions,
    this.find,
    this.note,
    this.lead,
    this.leadStands = false,
    this.leadWaits = false,
    this.order,
    this.of,
  });

  /// What the question hangs on that the page itself is told, as [AsyncSection.of]: where it is another one the rows go and
  /// the first page is asked for again, whatever key this carries.
  final Object? of;

  /// The field that finds one of them, open over the picks.
  final Widget? find;

  /// Under the picks: what the chosen view of the register leaves out, where it leaves anything out.
  final String? note;

  /// What the register opens with, made of what the server says of it: how many there are, and one drawing. The sheet
  /// of rows grips into its foot; in a wide window it stands beside them.
  final Widget Function(BuildContext context, List<T> rows, int total, Cuts? grip)? lead;

  /// Whether [lead] answers of itself and so stands over a register without a row as well.
  final bool leadStands;

  /// Whether the lead tells of itself and of no row: then it is there before the rows are, and stays where it stands
  /// while they come, where there are none and where they could not be read. It is built with no rows for as long.
  final bool leadWaits;

  /// How the rows are ordered, said once in the head of their sheet.
  final String? order;

  final Future<api.Page<T>> Function(int page) fetch;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final String emptyText;

  /// Whom and what the register is shown for: the one line it opens with, the rest of it behind the last pick.
  /// A register that is given none keeps the count alone.
  final List<Widget> picks;

  /// What is counted, in the reader's language and in the plural of the server's own total: "1,179 invoices".
  /// Without it the head says "{n} results", which tells a reader nothing about what was counted.
  final String Function(BuildContext context, int total)? counts;

  /// What has to be known before the rows are read, on the register's own line: the server's own sentence about
  /// what this register leaves out, what a figure in it means, how it is narrowed. [meta] is the API's own, so a
  /// sentence the server wrote is said in the server's words and not in a copy of them kept here.
  final List<Caution> Function(BuildContext context, Map<String, dynamic> meta)? cautions;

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

  /// Whether the server ever answered here. A register that was closed from the first has nothing to narrow; one that
  /// was closed by what was picked keeps its picks, for they are the way out.
  bool _hasAnswered = false;

  /// How the last attempt to begin the list again ended, where its former rows are still there.
  LoadState? _notRefreshed;

  /// The list was narrowed or is being read again: what is there answers the question before.
  bool _replacing = false;

  /// The reader is well inside a long register, so the way back to its first row stands under the thumb.
  bool _deep = false;

  @override
  void initState() {
    super.initState();
    _controller.addListener(_onScroll);
    refresh();
  }

  @override
  void didUpdateWidget(PagedList<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.of == widget.of) return;
    forgetAnswer();
    _page = 1;
    _lastPage = 1;
    _hasAnswered = false;
    _deep = false;
    refresh();
  }

  @override
  void dispose() {
    _controller.removeListener(_onScroll);
    _controller.dispose();
    super.dispose();
  }

  void _onScroll() {
    // Two screens down is where a register stops being a thing one scrolls back up by hand.
    final deep = _controller.position.pixels > 1200;
    if (deep != _deep) setState(() => _deep = deep);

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

  /// In a window so tall that every row stands in it there is nothing to scroll, and the next page would never be asked for:
  /// there it comes by itself, until the window is full or the register at its end.
  void _fill() => WidgetsBinding.instance.addPostFrameCallback((_) {
    if (!mounted || !_controller.hasClients || !_controller.position.hasContentDimensions) return;
    if (_controller.position.maxScrollExtent > 0) return;
    if (_state == LoadState.loading || _error != null || _page >= _lastPage) return;
    _load(_page + 1);
  });

  /// The last row: the next page on its way in the shape of the rows it will be, the next page having failed,
  /// or the end.
  Widget _tail(BuildContext context) {
    final failure = _error;
    final strings = Strings.of(context);

    return MoreRows(
      isReading: _state == LoadState.loading && _items.isNotEmpty,
      isEnd: _page >= _lastPage,
      says: failure == null
          ? null
          : strings(
              failure.isForbidden
                  ? 'state.forbidden'
                  : failure.isOffline
                  ? 'state.offline'
                  : 'state.error',
            ),
      // Nothing is gained by asking again for a page this account may not read. `_error == null` in `_onScroll`
      // is what keeps a failed page from being asked for again by every further scroll event.
      onAgain: failure == null || failure.isForbidden || _state == LoadState.loading
          ? null
          : () => _page < _lastPage ? _load(_page + 1) : refresh(),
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
        _hasAnswered = true;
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
    final isWaiting = _state == LoadState.loading || _state == LoadState.idle;
    if (!isWaiting && _items.isNotEmpty && _page < _lastPage) _fill();
    final stands = widget.leadWaits && _state != LoadState.forbidden;
    final lead = _items.isEmpty && !stands ? null : widget.lead;
    final wide = MediaQuery.sizeOf(context).width;
    // Beside the rows where the window is wide enough for both, and over them where it is not.
    final isBeside = lead != null && wide >= Sides.window;
    final room = pageRoom(context, hasSides: isBeside);
    // Where no row stands there is no count to stand in the cut corner either: the two pieces are whole then.
    final leads =
        lead != null && !isBeside && (_items.isNotEmpty || isWaiting) && Gripping.isFor(context);
    final grip = leads ? SheetGrip(wide - room.horizontal) : null;
    final sides = isBeside
        ? EdgeInsetsDirectional.only(end: room.right).resolve(Directionality.of(context))
        : EdgeInsets.only(left: room.left, right: room.right);

    // One line for the whole head of a register: what is shown of how many, the picks that narrow it, and
    // whatever has to be known before the rows are read. What was five rows on some of these screens — a view
    // switch, a search box, a sentence about the view, a chip for the state of the answer, a bare count — is
    // this. It stands in every state of the register, because the reader who narrowed a register to nothing is
    // the reader who most needs the press that widens it again.
    final counted =
        widget.counts?.call(context, _total) ??
        strings.plural('list.count', _total, {
          'n': Formats(Localizations.localeOf(context).languageCode).count(_total),
        });
    final line = RegisterLine(
      shown: _items.length,
      total: _total,
      // Where a lead stands over the rows, the count stands in the head of their sheet. A register that holds nothing
      // says so in its own words, and one that could not be read has not none.
      counts: lead != null || _items.isEmpty ? null : counted,
      picks: widget.picks,
      cautions: [
        ...?widget.cautions?.call(context, _meta),
        // The same words `StaleNotice` says, on the register's own line instead of in a box of its own above it.
        if (_notRefreshed case final ended?)
          Caution(
            title: strings('state.notRefreshed'),
            body: strings(switch (ended) {
              LoadState.forbidden => 'state.notRefreshedForbidden',
              LoadState.offline => 'state.notRefreshedOffline',
              _ => 'state.notRefreshedError',
            }),
            sign: switch (ended) {
              LoadState.forbidden => Signs.lock,
              LoadState.offline => Signs.wifiOff,
              _ => Signs.syncOff,
            },
            news: switch (ended) {
              LoadState.forbidden => News.calm,
              LoadState.offline => News.watch,
              _ => News.critical,
            },
          )
        // An empty register says it in the place of its rows.
        else if (_items.isNotEmpty && _error != null && _error!.isOffline)
          Caution(
            title: strings('state.offline'),
            body: strings('state.offlineBody'),
            news: News.watch,
          ),
      ],
      act: _notRefreshed == null || _replacing
          ? null
          : WordLink(strings('app.retry'), onPressed: refresh),
    );
    final head = widget.find == null && widget.note == null
        ? line
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (widget.find case final field?)
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: field,
                ),
              line,
              if (widget.note case final note?)
                Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(6, 0, 6, Space.three),
                  child: ProseText(
                    note,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ),
            ],
          );

    // What leads the register is the first thing on it. What narrows the rows, and what is to be known of them, stands
    // where they begin, in the head of their sheet; what forbids to rely on them goes over everything.
    final isOver = lead == null || line.act != null || line.cautions.any((one) => one.isGrave);

    if (_items.isEmpty && !stands && isWaiting) {
      return ListView(
        padding: pageRoom(context),
        children: [
          if (widget.lead != null) ...[
            const LeadShape(hasDrawing: true),
            const SizedBox(height: Space.two),
          ],
          head,
          Shape.rows(8),
        ],
      );
    }

    if (_items.isEmpty && !stands) {
      return RefreshIndicator(
        onRefresh: refresh,
        child: ListView(
          padding: pageRoom(context),
          children: [
            if (widget.lead case final stands?
                when widget.leadStands && _state == LoadState.empty) ...[
              Builder(builder: (context) => stands(context, const [], 0, null)),
              const SizedBox(height: CutCorner.gap),
            ],
            if (_state != LoadState.forbidden || _hasAnswered) head,
            if (_state == LoadState.empty) ?widget.above,
            const SizedBox(height: Space.six),
            StateBlock(
              state: _state == LoadState.empty ? LoadState.empty : _state,
              title: _state == LoadState.empty ? widget.emptyText : null,
              onRetry: refresh,
            ),
          ],
        ),
      );
    }

    final register = RefreshIndicator(
      onRefresh: refresh,
      child: CustomScrollView(
        controller: _controller,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding:
                sides +
                EdgeInsets.only(
                  top: room.top,
                  bottom: isOver || widget.above != null || widget.header != null ? Space.two : 0,
                ),
            sliver: SliverToBoxAdapter(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (widget.above case final above?)
                    Padding(padding: const EdgeInsets.only(bottom: 14), child: above),
                  if (widget.header != null) widget.header!,
                  ?widget.metaHeader?.call(context, _meta),
                  if (!isBeside && isOver) head,
                ],
              ),
            ),
          ),
          if (leads)
            SliverPadding(
              padding: sides,
              sliver: SliverGripping(
                overlap: grip!.overlap,
                child: Builder(builder: (context) => lead(context, _items, _total, grip.above)),
              ),
            )
          else if (lead != null && !isBeside)
            SliverPadding(
              padding: sides + const EdgeInsets.only(bottom: CutCorner.gap),
              sliver: SliverToBoxAdapter(
                child: Builder(builder: (context) => lead(context, _items, _total, null)),
              ),
            ),
          SliverPadding(
            padding: sides,
            sliver: RowsGround(
              grip: grip?.below,
              head: lead == null
                  ? null
                  : _headOfRows(context, counted, grip?.below, isOver ? null : head),
              rows: _items.isEmpty
                  ? SliverToBoxAdapter(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.six),
                        child: isWaiting
                            ? Shape.rows(6)
                            : StateBlock(
                                state: _state,
                                title: _state == LoadState.empty ? widget.emptyText : null,
                                onRetry: refresh,
                              ),
                      ),
                    )
                  : SliverList.separated(
                      itemCount: _items.length,
                      // Held apart by the room between them, not by a rule: a register is a panel and ruled paper is a
                      // ledger's (`SYSTEM.md`, 28 December). A row's own two lines sit closer together than this.
                      separatorBuilder: (_, _) => const SizedBox(height: Space.one),
                      itemBuilder: (context, at) {
                        // One sheet of rows: a card of a row gives up its own ground for that of the sheet.
                        final row = Ground(
                          child: CardTheme(
                            data: _rowOf(at),
                            child: RowSides(
                              18,
                              child: Builder(
                                builder: (context) => widget.itemBuilder(context, _items[at]),
                              ),
                            ),
                          ),
                        );

                        // Seen to be waiting: these are the rows of the question before.
                        return _replacing ? Opacity(opacity: 0.55, child: row) : row;
                      },
                    ),
            ),
          ),
          SliverPadding(
            // The last row keeps clear of the way back to the top, which floats over this corner: a press that
            // can be covered by another press is not a press.
            padding: sides + EdgeInsets.only(bottom: room.bottom + Space.seven + Space.three),
            sliver: SliverToBoxAdapter(
              child: _items.isEmpty ? const SizedBox.shrink() : _tail(context),
            ),
          ),
        ],
      ),
    );

    final page = !isBeside
        ? register
        : Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                flex: 5,
                child: SingleChildScrollView(
                  padding: EdgeInsetsDirectional.only(
                    start: room.left,
                    end: CutCorner.gap,
                    top: room.top,
                    bottom: room.bottom,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (isOver) head,
                      Builder(builder: (context) => lead(context, _items, _total, null)),
                    ],
                  ),
                ),
              ),
              Expanded(flex: 7, child: register),
            ],
          );

    // A register of a thousand rows is read with one thumb, and the way back to its first row belongs where
    // that thumb is. It is not drawn until the reader is well inside, so a list of eight never carries it.
    return Stack(
      children: [
        page,
        PositionedDirectional(
          end: room.right,
          bottom: room.bottom + Space.three,
          child: ToTop(isShown: _deep, onPressed: () => _controller.glideTo(context, 0)),
        ),
      ],
    );
  }

  /// The head of the sheet: how its rows are ordered, and how many of how many stand there.
  Widget _headOfRows(BuildContext context, String counted, Cuts? grip, Widget? narrows) {
    final said = _items.length >= _total
        ? counted
        : Strings.of(context)('list.shownOf', {'shown': '${_items.length}', 'total': counted});
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (widget.order case final order?) Text(order, style: context.type.titleSmall),
        if (_items.isEmpty)
          SizedBox(
            height: Space.five,
            child: _state == LoadState.empty || _error != null
                ? null
                : const Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Shape(height: 13, width: 92),
                  ),
          )
        else
          Semantics(
            liveRegion: true,
            child: Text(
              // "4 of 545 movements", and never 4 at the end of one line with "of" at the start of the next.
              Strings.bound(said),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
      ],
    );

    return Padding(
      padding: EdgeInsets.fromLTRB(20, grip == null ? 16 : 0, 20, Space.one),
      child: narrows == null
          ? BesideGrip(grip, child: words)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                BesideGrip(grip, child: words),
                const SizedBox(height: Space.two),
                narrows,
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
        top: at == 0 && widget.lead == null ? const Radius.circular(Corner.tile) : Radius.zero,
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

/// Which orders the register is about: the four the address of the orders narrows to, on the web as here.
enum OrderLens {
  confirmed,
  toInvoice,
  quotations,
  cancelled;

  /// What is to be invoiced waits since its own day, whichever days are looked at.
  bool get isOfAnyDay => this == toInvoice;

  Map<String, dynamic> asked(FiltersController filters) => switch (this) {
    confirmed => filters.recordQuery,
    toInvoice => {
      if (filters.companyIds.isNotEmpty) 'companies': filters.companyIds.toList()..sort(),
      'invoice_status': 'to invoice',
      'sort': 'date',
      'direction': 'asc',
    },
    quotations => {
      ...filters.recordQuery,
      'state': ['draft'],
    },
    cancelled => {
      ...filters.recordQuery,
      'state': ['cancel'],
    },
  };
}

/// The orders: how many were confirmed on which days, and gripping into that what the business has not invoiced yet, the
/// oldest first. A row says a word only where something of it is still to be done.
class OrdersScreen extends StatefulWidget {
  const OrdersScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.lens = OrderLens.confirmed,
  });

  final AuthController auth;
  final FiltersController filters;

  /// What it opens on, where another page leads to a part of them.
  final OrderLens lens;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  late OrderLens _lens = widget.lens;

  /// Another lens is another register: it begins at its own first row, and nothing of the one before stands under its name.
  var _list = GlobalKey<PagedListState<OrderRow>>();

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

  void _look(OrderLens lens) {
    if (lens == _lens) return;
    setState(() {
      _lens = lens;
      _list = GlobalKey();
    });
  }

  Future<void> _open(OrderRow order) => openPage(
    context,
    RecordDetailScreen.order(
      auth: widget.auth,
      id: order.id,
      title: order.name,
      filters: widget.filters,
    ),
  );

  Widget _lensPick(BuildContext context) {
    final strings = Strings.of(context);

    return ScopePick(
      label: strings('list.view'),
      value: strings('orders.lens.${_lens.name}'),
      sign: Signs.filter,
      onTap: () => openSheet<void>(
        context,
        title: strings('list.view'),
        fits: true,
        builder: (sheet) => Choices<OrderLens>(
          choices: [
            for (final lens in OrderLens.values)
              (lens, strings('orders.lens.${lens.name}'), strings('orders.lensNote.${lens.name}')),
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
    final isUsual = _lens == OrderLens.confirmed;

    return Scaffold(
      appBar: HeadBar(
        title: Text(
          widget.auth.terminology.term('orders', strings('orders.title'), arabic: strings.isArabic),
        ),
        // No days are offered where the rows are of any day.
        actions: [
          if (_lens.isOfAnyDay)
            ScopePill(filters: widget.filters)
          else
            FilterButton(filters: widget.filters),
        ],
      ),
      body: PagedList<OrderRow>(
        key: _list,
        emptyText: strings(switch (_lens) {
          OrderLens.confirmed => 'orders.empty',
          OrderLens.toInvoice => 'orders.noneToInvoice',
          _ => 'orders.noneSuch',
        }),
        // What the rows of a lens share is said once, in the count or in the name of the lens.
        counts: (context, total) =>
            strings.plural(isUsual ? 'orders.confirmed' : 'orders.counted', total),
        order: strings(_lens.isOfAnyDay ? 'orders.oldestFirst' : 'orders.latestFirst'),
        picks: [_lensPick(context)],
        // What waits to be invoiced is of any day: it stands over a period without an order as well.
        leadStands: isUsual,
        lead: (context, rows, total, grip) => isUsual
            ? _OrdersAndWaiting(
                auth: widget.auth,
                filters: widget.filters,
                total: total,
                beside: rows.firstOrNull ?? widget.filters.signature,
                grip: grip,
                onOpen: _open,
                onAll: () => _look(OrderLens.toInvoice),
              )
            : _LensLead(
                lens: _lens,
                filters: widget.filters,
                total: total,
                first: rows.first,
                grip: grip,
              ),
        fetch: (page) => widget.auth.records.orders({
          'page': page,
          'per_page': 25,
          ..._lens.asked(widget.filters),
        }),
        // Whose order it is leads the row: a register headed "Orders" need not say "order" on every line, and
        // a reader looking for one of them remembers the customer, not the number. The number keeps its place
        // on the quiet line with the day, where searching for it still finds it.
        itemBuilder: (context, order) => EntryRow(
          lead: Initial(order.partner ?? order.name),
          name: order.partner ?? order.name,
          about: formats.facts([
            if (order.partner != null) order.name,
            _dayOf(formats, order.dateOrder),
            if (order.deliveryStatus case 'partial' || 'pending' when isUsual || _lens.isOfAnyDay)
              amidLine(strings('orders.delivery.${order.deliveryStatus}')),
            // Confirmed is the state without a word; one that is completed has its own.
            if (order.state == 'done') amidLine(strings('orders.states.done')),
            ?companyRowWord(widget.filters, order.companyId),
          ]),
          state: !isUsual
              ? null
              : orderNews(order.state) != News.calm
              ? NewsMark(
                  strings.or('orders.states.${order.state}', order.state),
                  news: orderNews(order.state),
                )
              : order.invoiceStatus == 'to invoice'
              ? NewsMark(strings('orders.billing.to invoice'), news: News.watch)
              : null,
          figure: _amountOf(context, order),
          onTap: () => _open(order),
        ),
      ),
    );
  }
}

/// A day of this year without its year, which every row would repeat.
String _dayOf(Formats formats, String? iso) =>
    DateTime.tryParse(iso ?? '')?.year == DateTime.now().year
    ? formats.dateShort(iso)
    : formats.date(iso);

Widget _amountOf(BuildContext context, OrderRow order) => Digits(
  Decimal.tryParse(order.amountTotal),
  currency: order.currency,
  decimals: moneyDecimals([order.currencyDecimals]),
  style: EntryRow.figureStyle(context),
  mayFold: true,
);

/// The orders of the days, and what waits to be invoiced since any day gripping into them. The black piece stands from the
/// first moment; the other keeps its place until its count is there, and leaves where nothing waits.
class _OrdersAndWaiting extends StatelessWidget {
  const _OrdersAndWaiting({
    required this.auth,
    required this.filters,
    required this.total,
    required this.beside,
    required this.onOpen,
    required this.onAll,
    this.grip,
  });

  final AuthController auth;
  final FiltersController filters;
  final int total;
  final Object beside;
  final Cuts? grip;
  final void Function(OrderRow order) onOpen;
  final VoidCallback onAll;

  Widget _days(Cuts? grip) =>
      _OrdersLead(auth: auth, filters: filters, total: total, beside: beside, grip: grip);

  /// [waiting] grips into the days with its head and holds the rows with its foot.
  Widget _pair(BuildContext context, Widget Function(BuildContext context, Cuts? grip) waiting) {
    final outer = grip?.bottomEnd;

    return Gripping.isFor(context)
        ? Gripping(
            isBeside: false,
            above: _days,
            below: (grip) => waiting(context, Cuts(topStart: grip?.topStart, bottomEnd: outer)),
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_days(null), waiting(context, null)],
          );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Later<api.Page<OrderRow>>(
      beside: beside,
      load: () => auth.records.orders({...OrderLens.toInvoice.asked(filters), 'per_page': 1}),
      refused: (context) => _days(grip),
      failed: (context, missed) => _pair(
        context,
        (context, grip) => Tile(
          grip: grip,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(grip, child: Headline(strings('orders.billing.to invoice'))),
              AboveGrip(grip, child: missed),
            ],
          ),
        ),
      ),
      builder: (context, found) {
        if (found != null && found.rows.isEmpty) return _days(grip);

        return _pair(context, (context, grip) {
          final oldest = found?.rows.first;

          return Tile(
            rank: oldest == null ? Rank.usual : Rank.signal,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  BesideGrip(grip, child: Headline(strings('orders.billing.to invoice'))),
                  if (oldest == null)
                    const Shape(height: 128)
                  else
                    _Waiting(total: found!.total, oldest: oldest, onOpen: onOpen),
                  const SizedBox(height: Space.three),
                  AboveGrip(
                    grip,
                    child: oldest == null
                        ? null
                        : Align(
                            alignment: AlignmentDirectional.topStart,
                            child: Act(
                              strings('orders.showThem'),
                              kind: ActKind.main,
                              onPressed: onAll,
                            ),
                          ),
                  ),
                ],
              ),
            ),
          );
        });
      },
    );
  }
}

/// How many wait, and the one that has waited longest: whose it is, since when, and what it is worth.
class _Waiting extends StatelessWidget {
  const _Waiting({required this.total, required this.oldest, required this.onOpen});

  final int total;
  final OrderRow oldest;
  final void Function(OrderRow order) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: Space.three,
          crossAxisAlignment: WrapCrossAlignment.end,
          children: [
            Figure(
              Metric(state: MetricState.ok, raw: total),
              kind: MetricKind.count,
              size: FigureSize.high,
            ),
            Padding(
              padding: const EdgeInsets.only(bottom: Space.one),
              child: Text(strings('orders.anyDay'), style: small),
            ),
          ],
        ),
        const SizedBox(height: Space.two),
        EntryRow(
          name: oldest.partner ?? oldest.name,
          about: formats.facts([strings('orders.waitsLongest'), _dayOf(formats, oldest.dateOrder)]),
          figure: _amountOf(context, oldest),
          goesOn: true,
          onTap: () => onOpen(oldest),
        ),
      ],
    );
  }
}

/// A part of the orders: how many there are, one dot for each, and since when or over which days.
class _LensLead extends StatelessWidget {
  const _LensLead({
    required this.lens,
    required this.filters,
    required this.total,
    required this.first,
    this.grip,
  });

  final OrderLens lens;
  final FiltersController filters;
  final int total;
  final OrderRow first;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final (from, to) = filters.window();
    HueStep hue(Spectrum hues) => switch (lens) {
      OrderLens.toInvoice => hues.lime,
      OrderLens.quotations => hues.orchid,
      _ => hues.mute,
    };

    return LeadTile(
      name: strings('orders.lens.${lens.name}'),
      about: lens.isOfAnyDay ? strings('orders.anyDay') : formats.range('$from', '$to'),
      metric: Metric(state: MetricState.ok, raw: total),
      kind: MetricKind.count,
      matter: hue,
      grip: grip,
      drawing: total > CountDots.most
          ? null
          : CountDots([
              (strings('orders.lens.${lens.name}'), total, hue),
            ], says: strings('orders.lens.${lens.name}')),
      foot: !lens.isOfAnyDay
          ? null
          : Builder(
              builder: (context) => Text(
                formats.facts([strings('orders.waitsLongest'), _dayOf(formats, first.dateOrder)]),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
    );
  }
}

/// How many orders were confirmed over the period, and when: their number as the register has it over a column for each
/// day, week or month. The amounts of the rows are in the currency of each order and are not added up here.
class _OrdersLead extends StatelessWidget {
  const _OrdersLead({
    required this.auth,
    required this.filters,
    required this.total,
    required this.beside,
    this.grip,
  });

  final AuthController auth;
  final FiltersController filters;
  final int total;

  /// The first row of the answer it belongs to. Another answer asks for the columns again.
  final Object beside;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final (from, to) = filters.window();
    final grain = filters.grain;

    Widget lead(List<Plot> plots, {bool isComing = false, Widget? missed}) {
      final most = plots.isEmpty
          ? null
          : plots.reduce((most, one) => (one.at ?? 0) > (most.at ?? 0) ? one : most);

      return LeadTile(
        name: strings('kpi.order_count'),
        about: formats.range('$from', '$to'),
        metric: Metric(state: MetricState.ok, raw: total),
        kind: MetricKind.count,
        matter: (hues) => hues.violet,
        grip: grip,
        high: MediaQuery.sizeOf(context).width >= Sides.window ? 220 : 108,
        runsUpToNow: true,
        isComing: isComing,
        plots: plots.length > 1 ? plots : const [],
        says: strings('kpi.order_count'),
        foot:
            missed ??
            (plots.length < 2 || most?.value == null || most!.value == Decimal.zero
                ? null
                : Builder(
                    builder: (context) => ProseText(
                      strings('orders.most', {
                        'n': formats.count(most.at),
                        'when': isolated(most.label),
                      }),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  )),
      );
    }

    return Later<AnalysisResult>(
      beside: beside,
      load: () => auth.intelligence.query({
        ...filters.analyticsQuery,
        'metrics': ['order_count'],
        'grain': grain,
        'limit': 60,
      }),
      refused: (context) => lead(const []),
      failed: (context, missed) => lead(const [], missed: missed),
      builder: (context, found) =>
          lead(courseOf(strings, found, 'order_count', grain: grain), isComing: found == null),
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
        // Which companies these invoices are from, said and changeable. Not the whole `FilterButton`: there is
        // no period on this list to change, and a period control that changed nothing would be worse than none.
        actions: [ScopePill(filters: widget.filters)],
      ),
      body: PagedList<InvoiceRow>(
        key: ValueKey('$_overdueOnly|${(widget.filters.companyIds.toList()..sort()).join(',')}'),
        emptyText: strings('invoices.empty'),
        counts: (context, total) => strings.plural('invoices.counted', total),
        order: strings('invoices.dueFirst'),
        // What is owed is owed as well where none of it is late.
        leadStands: _overdueOnly,
        lead: widget.auth.opensPage('finance')
            ? (context, rows, total, grip) => _OwedLead(
                auth: widget.auth,
                filters: widget.filters,
                beside: rows.firstOrNull ?? 'none of it is late',
                grip: grip,
              )
            : null,
        // What narrows the register stands in its own line in the reader's words, not as a clock in the head
        // bar whose meaning was a tooltip.
        picks: [
          Choice(
            strings('kpi.overdue'),
            isOn: _overdueOnly,
            sign: Signs.clock,
            onChange: (now) => setState(() => _overdueOnly = now),
          ),
        ],
        fetch: (page) => widget.auth.records.invoices({
          'page': page,
          'per_page': 25,
          if (_overdueOnly) 'overdue': 1,
          'sort': 'due_date',
          'direction': 'asc',
          ..._companyQuery,
        }),
        // Whom it is owed by leads; the number, the day it falls due and the company are the quiet line under
        // it. The register is read to chase late payers, so what is late is the one mark on the row and the
        // amount still open stands under the amount of the invoice.
        itemBuilder: (context, invoice) => EntryRow(
          name: invoice.partner ?? invoice.name,
          about: formats.facts([
            if (invoice.partner != null) invoice.name,
            // A credit note is called by its kind; whether it was settled is told beside it.
            if (invoice.isCreditNote && !_saysItselfSettled(invoice))
              ?_paymentWord(strings, invoice),
            if (!invoice.isCreditNote && (invoice.daysOverdue ?? 0) <= 0)
              strings('invoices.due', {'date': formats.dayInList(invoice.dueDate)}),
            ?companyRowWord(widget.filters, invoice.companyId),
          ]),
          state: _invoiceMark(context, invoice, strings),
          figure: Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            mainAxisSize: MainAxisSize.min,
            children: [
              Digits(
                Decimal.tryParse(invoice.amountTotal),
                currency: invoice.currency,
                decimals: moneyDecimals([invoice.currencyDecimals]),
                style: EntryRow.figureStyle(context),
                mayFold: true,
              ),
              // An invoice of which nothing is paid yet says its amount once, and one that is settled says so.
              if (_openPart(invoice) case final open? when open.isZero)
                Text(
                  _isOnItsWay(invoice)
                      ? _paymentWord(strings, invoice)!
                      : strings('invoices.settled'),
                  style: context.type.bodySmall?.copyWith(
                    fontSize: TypeStep.zero,
                    color: context.shades.text3,
                  ),
                )
              else if (_openPart(invoice) case final open?
                  when double.parse('$open') != double.tryParse('${invoice.amountTotal}'))
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      strings('invoices.residual'),
                      style: context.type.bodySmall?.copyWith(
                        fontSize: TypeStep.zero,
                        color: context.shades.text3,
                      ),
                    ),
                    const SizedBox(width: Space.one + 1),
                    Digits(
                      Decimal.tryParse(invoice.amountResidual),
                      decimals: moneyDecimals([invoice.currencyDecimals]),
                      style: context.type.bodySmall?.copyWith(
                        fontSize: TypeStep.zero,
                        color: context.shades.text3,
                      ),
                    ),
                  ],
                ),
            ],
          ),
          goesOn: true,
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
    );
  }

  /// What is still open of it.
  static Decimal? _openPart(InvoiceRow invoice) => Decimal.tryParse(invoice.amountResidual);

  /// What the books call the state of its payment.
  static String? _paymentWord(Strings strings, InvoiceRow invoice) =>
      switch (invoice.paymentState) {
        final state? => strings.or('invoices.paymentStates.$state', state),
        null when invoice.state == 'posted' => null,
        null => strings.or('invoices.states.${invoice.state}', invoice.state),
      };

  /// Paid by the customer and not yet seen at the bank.
  static bool _isOnItsWay(InvoiceRow invoice) => invoice.paymentState == 'in_payment';

  /// Whether what stands under the amount tells that nothing is open.
  static bool _saysItselfSettled(InvoiceRow invoice) =>
      invoicePaymentNews(invoice.paymentState) == News.calm &&
      (_openPart(invoice)?.isZero ?? false);

  /// The one thing worth saying about an invoice's state, most urgent first.
  ///
  /// A credit note is never overdue, whatever its residual says. Odoo reports a customer credit note's
  /// `amount_residual` as a positive magnitude — the repository's own fixtures carry the negative on
  /// `amount_residual_signed` — so an unapplied credit arrived here with a positive outstanding figure and a day
  /// count, and was drawn with the same red "321 days overdue" mark as a debt. The owner reading this list is
  /// reading it to chase late payers, and this is money the business owes. The API has always said which is
  /// which.
  ///
  /// Where nothing is amiss the row carries no mark at all: a register of settled invoices used to draw a green
  /// chip on every line of it, which is the one thing that makes the single unpaid one hard to find.
  NewsMark? _invoiceMark(BuildContext context, InvoiceRow invoice, Strings strings) {
    if (invoice.isCreditNote) {
      return NewsMark(strings('invoices.creditNote'), sign: Signs.back);
    }

    if ((invoice.daysOverdue ?? 0) > 0) {
      return NewsMark(
        strings.plural('invoices.overdueBy', invoice.daysOverdue!),
        news: News.critical,
      );
    }

    final settled = invoicePaymentNews(invoice.paymentState);
    if (settled == News.calm) {
      // Nothing open is said under the amount. Where that is not known, the state says it.
      return _saysItselfSettled(invoice)
          ? null
          : NewsMark(_paymentWord(strings, invoice)!, news: News.calm);
    }

    return NewsMark(
      invoice.paymentState != null
          ? strings.or('invoices.paymentStates.${invoice.paymentState}', invoice.paymentState!)
          : strings.or('invoices.states.${invoice.state}', invoice.state),
      news: settled,
    );
  }
}

/// What is owed to the business, by how long it has been due: the reason the register under it is opened. It is the
/// figure of the finance page and is asked for there, so the two never differ.
class _OwedLead extends StatelessWidget {
  const _OwedLead({required this.auth, required this.filters, required this.beside, this.grip});

  final AuthController auth;
  final FiltersController filters;

  /// The first row of the answer it belongs to. Another answer asks for it again.
  final Object beside;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    Widget lead(Map<String, dynamic> ages, {bool isComing = false, Widget? missed}) {
      final parts = [
        for (final MapEntry(:key, :value) in ages.entries)
          if (key != 'total') (key, Metric.from(value)),
      ];
      final known = parts.map((one) => one.$2).where((one) => one.isAvailable).firstOrNull;

      return LeadTile(
        name: strings('invoices.owed'),
        metric: ages.isEmpty
            ? const Metric(state: MetricState.unavailable)
            : Metric.from(ages['total']),
        hint: const MetricHint(metricKey: 'receivables_ageing', size: 18),
        matter: (hues) => hues.coral,
        grip: grip,
        isComing: isComing,
        foot: missed,
        drawing: isComing
            ? const Shape(height: 190)
            : parts.isEmpty
            ? null
            : Builder(
                builder: (context) => Bars(
                  [
                    for (final (key, metric) in parts)
                      Bar(
                        // How many they are stands with their age, so that the five ages leave the first rows in
                        // sight under them.
                        [
                          strings.or('aging.$key', key),
                          if (metric.meta['records'] case final int count)
                            strings.plural('finance.invoiceCount', count),
                        ].join('  ·  '),
                        metric.isAvailable ? metric.decimal : null,
                        isNotYet: metric.isEstimate,
                        news: key == 'current' ? context.shades.text3 : context.hues.coral.hue,
                      ),
                  ],
                  measure: Measure(
                    currency: known?.currency,
                    decimals: known?.displayDecimals ?? 3,
                  ),
                ),
              ),
      );
    }

    return Later<Map<String, dynamic>>(
      beside: beside,
      load: () => auth.analytics.finance(filters.query),
      refused: (context) => lead(const {}),
      missedSays: strings('state.error'),
      failed: (context, missed) => lead(const {}, missed: missed),
      builder: (context, found) => lead(
        mapOf(mapOf(mapOf(found?['data'] ?? found)['working_capital'])['receivables_ageing']),
        isComing: found == null,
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

  /// By the price, the dearest first; by the cost, where the reader may see it; or by the name.
  String _sort = 'price';

  /// Whether the last answer let this reader see what a product costs.
  bool _costVisible = false;

  static const _sorts = {
    'price': 'products.price',
    'cost': 'products.cost',
    'name': 'products.name',
  };

  void _open(ProductRow product) => openPage(
    context,
    RecordDetailScreen.product(
      auth: widget.auth,
      id: product.id,
      title: product.name,
      filters: widget.filters,
    ),
  );

  void _askOrder() {
    final strings = Strings.of(context);
    openSheet<void>(
      context,
      title: strings('stock.sortBy'),
      fits: true,
      builder: (sheet) => Choices<String>(
        choices: [
          for (final MapEntry(:key, :value) in _sorts.entries)
            if (key != 'cost' || _costVisible) (key, strings(value), null),
        ],
        chosen: _sort,
        onChoose: (value) {
          Navigator.of(sheet).pop();
          setState(() => _sort = value);
        },
      ),
    );
  }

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
    final formats = Formats(Localizations.localeOf(context).languageCode);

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
      body: PagedList<ProductRow>(
        key: ValueKey('$_query|$_sort|${(widget.filters.companyIds.toList()..sort()).join(',')}'),
        emptyText: strings('products.empty'),
        counts: (context, total) => strings.plural('products.counted', total),
        picks: [
          FindPick(
            term: _query,
            says: strings('app.search'),
            onFind: (written) => setState(() => _query = written),
          ),
          ScopePick(
            label: strings('stock.sortBy'),
            value: strings(_sorts[_sort]!),
            sign: Signs.swapDown,
            onTap: _askOrder,
          ),
        ],
        lead: (context, rows, total, grip) =>
            _PriceAndCost(rows, isCostVisible: _costVisible, grip: grip, onOpen: _open),
        fetch: (page) async {
          final answer = await widget.auth.records.products({
            'page': page,
            'per_page': 25,
            'sort': _sort,
            'direction': _sort == 'name' ? 'asc' : 'desc',
            if (_query.isNotEmpty) 'search': _query,
            ..._companyQuery,
          });
          _costVisible = answer.meta['cost_visible'] == true;
          return answer;
        },
        // What a product is called leads; its code and its brand are the quiet line, and its price is the
        // figure at the end with what it costs under it.
        //
        // Odoo keeps a product once per database and shares it between the companies of that database, so
        // `company_id` is null for most of them and the company is named only on those that really are pinned
        // to one.
        itemBuilder: (context, product) => EntryRow(
          name: product.name,
          about: formats.facts([
            ?product.sku,
            ?product.brand,
            ?companyRowWord(widget.filters, product.companyId),
          ]),
          figure: Digits(
            Decimal.tryParse(product.listPrice),
            currency: product.currency,
            decimals: moneyDecimals([product.currencyDecimals]),
            style: EntryRow.figureStyle(context),
            mayFold: true,
          ),
          under: _costVisible ? _costOf(strings, product) : null,
          goesOn: true,
          onTap: () => _open(product),
        ),
      ),
    );
  }
}

/// Whether what a product costs is known. Nought is how the source says that nobody has entered a cost, and not that the
/// goods were free.
bool _hasCost(ProductRow product) => switch (Decimal.tryParse(product.cost)) {
  null => false,
  final cost => !cost.isZero && !cost.negative,
};

String _costOf(Strings strings, ProductRow product) {
  if (!_hasCost(product)) return strings('products.costUnknown');
  final currency = product.costCurrency ?? product.currency;
  final cost = Formats(strings.locale.languageCode).money(
    Decimal.tryParse(product.cost),
    decimals: moneyDecimals([product.costCurrencyDecimals ?? product.currencyDecimals]),
  );

  return strings('products.costIs', {
    'cost': isolated(currency == product.currency ? cost : '$cost $currency'),
  });
}

/// The first products of the list as columns as high as their prices, each filled from below with what it costs: which
/// price leaves much over its cost, and which leaves nothing. The finger puts another product in the place of the first.
class _PriceAndCost extends StatefulWidget {
  const _PriceAndCost(this.rows, {required this.isCostVisible, required this.onOpen, this.grip});

  final List<ProductRow> rows;
  final bool isCostVisible;
  final ValueChanged<ProductRow> onOpen;
  final Cuts? grip;

  @override
  State<_PriceAndCost> createState() => _PriceAndCostState();
}

class _PriceAndCostState extends State<_PriceAndCost> {
  static const _most = 25;

  int? _chosen;

  @override
  void didUpdateWidget(_PriceAndCost old) {
    super.didUpdateWidget(old);
    if (old.rows.firstOrNull?.id != widget.rows.firstOrNull?.id) _chosen = null;
  }

  static double _length(String? amount) =>
      (double.tryParse(amount ?? '') ?? 0).clamp(0, double.infinity).toDouble();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // On one scale stands only what is in one currency.
    final currency = widget.rows.first.currency;
    final drawn = widget.rows.take(_most).where((row) => row.currency == currency).toList();
    final at = (_chosen ?? 0).clamp(0, drawn.length - 1);
    final named = drawn[at];
    final isTurned = Directionality.of(context) == TextDirection.rtl;
    int turned(int place) => isTurned ? drawn.length - 1 - place : place;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: strings(widget.isCostVisible ? 'products.priceAndCost' : 'products.price'),
      child: Builder(
        builder: (context) {
          final violet = context.hues.violet;
          final amber = context.hues.amber;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                liveRegion: _chosen != null,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Digits(
                        Decimal.tryParse(named.listPrice),
                        currency: named.currency,
                        decimals: moneyDecimals([named.currencyDecimals]),
                        style: FigureSize.lead.style(context),
                        mayFold: true,
                      ),
                    ),
                    const SizedBox(height: Space.one),
                    NameText(
                      named.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.type.titleSmall,
                    ),
                    if (widget.isCostVisible)
                      Padding(
                        padding: const EdgeInsets.only(top: Space.one),
                        child: Row(
                          spacing: Space.two,
                          children: [
                            HueMark((hues) => _hasCost(named) ? hues.amber : hues.mute),
                            Flexible(
                              child: Text(
                                _costOf(strings, named),
                                style: context.type.bodySmall?.copyWith(
                                  color: context.shades.text2,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
              if (drawn.length > 1) ...[
                const SizedBox(height: Space.four),
                Finger(
                  count: drawn.length,
                  chosen: turned(at),
                  onChoose: (place) => setState(() => _chosen = turned(place)),
                  child: SizedBox(
                    height: 116,
                    child: Once(
                      builder: (context, far) => CustomPaint(
                        painter: _Prices(
                          [
                            for (var place = 0; place < drawn.length; place++)
                              if (drawn[turned(place)] case final row)
                                (
                                  price: _length(row.listPrice),
                                  cost:
                                      widget.isCostVisible &&
                                          _hasCost(row) &&
                                          (row.costCurrency ?? row.currency) == row.currency
                                      ? _length(row.cost)
                                      : null,
                                ),
                          ],
                          far: far,
                          chosen: _chosen == null ? null : turned(at),
                          whole: widget.isCostVisible ? violet : amber,
                          part: amber,
                          over: context.hues.coral,
                          isCostVisible: widget.isCostVisible,
                        ),
                      ),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: Space.two),
              AboveGrip(
                widget.grip,
                child: Align(
                  alignment: AlignmentDirectional.topStart,
                  child: WordLink.on(
                    strings('products.open'),
                    onPressed: () => widget.onOpen(named),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _Prices extends CustomPainter {
  const _Prices(
    this.each, {
    required this.far,
    required this.chosen,
    required this.whole,
    required this.part,
    required this.over,
    required this.isCostVisible,
  });

  /// From left to right. A cost of null is one that is not known, or not in the currency of the price.
  final List<({double price, double? cost})> each;
  final double far;
  final int? chosen;
  final HueStep whole;
  final HueStep part;
  final HueStep over;
  final bool isCostVisible;

  @override
  void paint(Canvas canvas, Size size) {
    final most = each.fold(
      0.0,
      (most, one) => [most, one.price, one.cost ?? 0].reduce((a, b) => a > b ? a : b),
    );
    if (most <= 0) return;
    final step = size.width / each.length;
    final wide = (step - 3).clamp(2.0, 26.0);

    for (final (at, one) in each.indexed) {
      final left = step * at + (step - wide) / 2;
      final fade = chosen == null || chosen == at ? 1.0 : 0.38;
      double high(double value) => (value / most * size.height * far).clamp(2, size.height);
      final column = RRect.fromLTRBR(
        left,
        size.height - high(one.price),
        left + wide,
        size.height,
        const Radius.circular(3),
      );
      // A price nobody knows the cost of is open.
      if (one.cost == null && isCostVisible) {
        hatch(canvas, column, color: whole.hue.withValues(alpha: fade), step: 5);
        continue;
      }
      final paint = Paint()..color = whole.hue.withValues(alpha: fade);
      final cost = one.cost;
      if (cost == null) {
        canvas.drawRRect(column, paint);
        continue;
      }
      // Where the cost takes all of the price, the column is of what is lost.
      final isOver = cost >= one.price;
      final top = size.height - high(cost);
      if (!isOver && top - 1.5 > column.top) {
        canvas.drawRRect(
          RRect.fromLTRBR(left, column.top, left + wide, top - 1.5, const Radius.circular(3)),
          paint,
        );
      }
      canvas.drawRRect(
        RRect.fromLTRBR(left, top, left + wide, size.height, const Radius.circular(3)),
        Paint()..color = (isOver ? over : part).hue.withValues(alpha: fade),
      );
    }
  }

  @override
  bool shouldRepaint(_Prices old) => true;
}
