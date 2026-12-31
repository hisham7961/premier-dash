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
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../../models/records.dart' hide Page;
import '../../models/records.dart' as api show Page;
import '../../models/stock_items.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/inventory/stock_item_row.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart' show isolated;
import 'list_screens.dart';
import 'record_detail_screens.dart';
import 'record_news.dart';

/// The server writes its notes in both languages; show the reader's own.
String? _note(BuildContext context, Map<String, dynamic> meta, String key) {
  final arabic = Localizations.localeOf(context).languageCode == 'ar';
  final value = arabic ? (meta['${key}_ar'] ?? meta[key]) : meta[key];
  final text = value == null ? '' : '$value';

  return text.isEmpty ? null : text;
}

// ------------------------------------------------------------------ payments

class PaymentsScreen extends StatefulWidget {
  const PaymentsScreen({super.key, required this.auth, this.filters});

  final AuthController auth;

  /// For whom and over which days what came in is drawn. The register under it holds every payment there is.
  final FiltersController? filters;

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
      appBar: HeadBar(title: Text(strings('payments.title'))),
      body: PagedList<PaymentRow>(
        key: ValueKey(_withTransfers),
        emptyText: strings('payments.empty'),
        counts: (context, total) => strings.plural('payments.counted', total),
        order: strings('orders.latestFirst'),
        lead: widget.filters != null && widget.auth.opensPage('finance')
            ? (context, rows, total, grip) => _CameInLead(
                auth: widget.auth,
                filters: widget.filters!,
                beside: rows.first,
                grip: grip,
              )
            : null,
        // What the register covers is a choice in the reader's own words on its own line, not a pair of arrows
        // in the head bar whose meaning was a tooltip.
        picks: [
          Choice(
            strings('payments.includeTransfers'),
            isOn: _withTransfers,
            sign: Signs.swap,
            onChange: (now) => setState(() => _withTransfers = now),
          ),
        ],
        // The server's own sentences about what this register counts and what its figures are, on the one line
        // that opens. They were a grey paragraph of up to three sentences above the first payment.
        //
        // Payments Odoo never classified either way: unless transfers are asked for, the server keeps them out
        // of a list headed "payments" — the safe direction, since an unclassified payment cannot be added into
        // collections — but a list that merely came back shorter would disagree with the bank statement for a
        // reason nothing on screen explained. The server sends a count rather than a sentence, so this reads
        // correctly in Arabic, where two is its own form.
        cautions: (context, meta) {
          final unclassified = meta['unclassified_transfers'];

          return [
            if (_note(context, meta, 'scope_note') case final scope?)
              Caution(title: strings('list.scopeTitle'), body: scope, sign: Signs.filter),
            if (unclassified is int && unclassified > 0)
              Caution(
                title: strings('list.withheldTitle'),
                body: strings.plural(
                  _withTransfers ? 'payments.unclassifiedShown' : 'payments.unclassifiedWithheld',
                  unclassified,
                ),
                news: News.watch,
              ),
            if (_note(context, meta, 'amounts_note') case final amounts?)
              Caution(title: strings('list.figuresTitle'), body: amounts, sign: Signs.info),
          ];
        },
        fetch: (page) => widget.auth.records.payments({
          'page': page,
          'per_page': 25,
          'sort': 'date',
          'direction': 'desc',
          if (_withTransfers) 'include_internal_transfers': 1,
        }),
        // Whom the money came from or went to leads the row; the number and the day are the quiet line. Under the
        // collections a payment that came in is the usual one and has no word; one that went out says so beside
        // its colour, so the direction is never a colour alone.
        itemBuilder: (context, payment) => EntryRow(
          name: payment.partner ?? payment.name,
          about: formats.facts([
            if (payment.partner != null) payment.name,
            formats.dayInList(payment.date),
            if (!payment.isInbound) strings('payments.outbound'),
            // One that went through is the usual one and has no word; one still on its way says so.
            if (paymentNews(payment.state) != News.calm)
              strings.or('payments.states.${payment.state}', payment.state),
          ]),
          // Three states. A payment Odoo never classified is not a payment that is not a transfer, and the mark
          // says which of the two it is; a payment that is neither carries no mark at all.
          state: switch (payment.isInternalTransfer) {
            true => NewsMark(strings('payments.transfer'), news: News.watch),
            null => NewsMark(strings('payments.transferUnknown'), sign: Signs.help),
            false => null,
          },
          figure: Digits(
            Decimal.tryParse(payment.amount),
            currency: payment.currency,
            decimals: moneyDecimals([payment.currencyDecimals]),
            style: EntryRow.figureStyle(
              context,
            )?.copyWith(color: payment.isInbound ? context.shades.inflow : context.shades.outflow),
            mayFold: true,
          ),
          goesOn: true,
          onTap: () => openPage(
            context,
            RecordDetailScreen.payment(
              auth: widget.auth,
              id: payment.id,
              title: payment.name,
              filters: widget.filters,
            ),
          ),
        ),
      ),
    );
  }
}

/// What came in over the days that are chosen, as the books have it: a column for each day, week or month of them.
class _CameInLead extends StatelessWidget {
  const _CameInLead({required this.auth, required this.filters, required this.beside, this.grip});

  final AuthController auth;
  final FiltersController filters;

  /// The first row of the answer it belongs to. Another answer asks for the columns again.
  final Object beside;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (from, to) = filters.window();
    final grain = filters.grain;

    Widget lead(AnalysisResult? found, {bool isComing = false}) {
      final plots = courseOf(strings, found, 'collections', grain: grain);

      return LeadTile(
        name: strings('kpi.collections'),
        about: Formats(strings.locale.languageCode).range('$from', '$to'),
        hint: const MetricHint(metricKey: 'collections', size: 18),
        metric: found?.totals['collections'] ?? const Metric(state: MetricState.unavailable),
        matter: (hues) => hues.azure,
        grip: grip,
        high: MediaQuery.sizeOf(context).width >= Sides.window ? 300 : 120,
        runsUpToNow: true,
        isComing: isComing,
        plots: plots.length > 1 ? plots : const [],
        says: strings('kpi.collections'),
      );
    }

    return Later<AnalysisResult>(
      beside: beside,
      load: () => auth.intelligence.query({
        ...filters.analyticsQuery,
        'metrics': ['collections'],
        'grain': grain,
        'limit': 60,
      }),
      refused: (context) => lead(null),
      builder: (context, found) => lead(found, isComing: found == null),
    );
  }
}

// ---------------------------------------------------------------- deliveries

/// What moves: how many of the movements are late, of each kind, and the one that has been late the longest gripping into
/// that. The register follows, the latest day first; what is late alone is read from the oldest on.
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

  /// Which reading of the register what leads it belongs to: read again, both are asked for again.
  Object _reading = Object();

  /// A kind this reader may not open is not offered. The server would refuse it, and an
  /// empty list after choosing a filter reads as "there are none".
  bool _allows(String kind) => widget.auth.user?.can(_permissions[kind]!) ?? false;

  Future<void> _open(DeliveryRow delivery) => openPage(
    context,
    RecordDetailScreen.delivery(auth: widget.auth, id: delivery.id, title: delivery.name),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final offered = _kinds.where(_allows).toList();

    return Scaffold(
      appBar: HeadBar(title: Text(strings('deliveries.title'))),
      body: PagedList<DeliveryRow>(
        key: ValueKey('${_kind ?? ''}:$_lateOnly'),
        emptyText: strings('deliveries.empty'),
        counts: (context, total) => strings.plural('deliveries.counted', total),
        order: strings(_lateOnly ? 'deliveries.longestFirst' : 'deliveries.latestFirst'),
        // Whoever has chosen a kind or what is late has read the piece that leads to them.
        lead: _kind != null || _lateOnly
            ? null
            : (context, rows, total, grip) => _Moving(
                auth: widget.auth,
                kinds: offered,
                beside: _reading,
                total: total,
                grip: grip,
                onOpen: _open,
                onKind: (kind) => setState(() => _kind = kind),
                onLate: () => setState(() => _lateOnly = true),
              ),
        // The kinds were a rail of chips the reader scrolled sideways through, above the first movement. They
        // are one pick now, and what is late is a choice in its own words beside it.
        picks: [
          Choice(
            strings('deliveries.lateOnly'),
            isOn: _lateOnly,
            sign: Signs.clock,
            onChange: (now) => setState(() => _lateOnly = now),
          ),
          if (offered.length >= 2)
            ScopePick(
              label: strings('deliveries.allKinds'),
              value: _kind == null
                  ? strings('deliveries.allKinds')
                  : strings('deliveries.kinds.$_kind'),
              sign: Signs.truck,
              onClear: _kind == null ? null : () => setState(() => _kind = null),
              onTap: () => openSheet<void>(
                context,
                title: strings('deliveries.allKinds'),
                fits: true,
                builder: (sheet) => Choices<String>(
                  choices: [
                    ('', strings('deliveries.allKinds'), null),
                    for (final kind in offered) (kind, strings('deliveries.kinds.$kind'), null),
                  ],
                  chosen: _kind ?? '',
                  onChoose: (value) {
                    Navigator.of(sheet).pop();
                    setState(() => _kind = value.isEmpty ? null : value);
                  },
                ),
              ),
            ),
        ],
        cautions: (context, meta) => [
          if (_note(context, meta, 'date_basis_note') case final basis?)
            Caution(title: strings('list.scopeTitle'), body: basis, sign: Signs.period),
        ],
        fetch: (page) {
          if (page == 1) _reading = Object();

          return widget.auth.records.deliveries({
            'page': page,
            'per_page': 25,
            'sort': 'scheduled',
            'direction': _lateOnly ? 'asc' : 'desc',
            // Sent rather than left to the server's default, so the dates on screen and the
            // dates the list was built from can never be two different things.
            'date_basis': 'scheduled',
            if (_kind != null) 'kind': _kind,
            if (_lateOnly) 'late': 1,
          });
        },
        // Whom the movement is for leads; its number, its kind and the day it is due or was done are the quiet
        // line. A movement that is late is the one mark on the row, and one making its way through the
        // warehouse carries none: a register of deliveries drew a chip on every row of it, green for the
        // ordinary end of one.
        itemBuilder: (context, delivery) => EntryRow(
          name: delivery.partner ?? delivery.name,
          about: formats.facts([
            if (delivery.partner != null) delivery.name,
            if (_kind == null) strings.or('deliveries.kinds.${delivery.kind}', delivery.kind),
            delivery.completedAt != null
                ? strings('deliveries.completedOn', {
                    'date': isolated(formats.dayInList(delivery.completedAt)),
                  })
                // A cancelled movement is not due on any date. Saying it is promises the reader something that
                // is not going to happen.
                : strings(
                    delivery.state == 'cancel'
                        ? 'deliveries.wasScheduledFor'
                        : 'deliveries.scheduledFor',
                    {'date': isolated(formats.dayInList(delivery.scheduledAt))},
                  ),
          ]),
          state: delivery.isLate
              ? NewsMark(
                  strings.plural('deliveries.daysLate', delivery.daysLate ?? 0),
                  news: News.critical,
                )
              : deliveryNews(delivery.state) == News.calm
              ? null
              : NewsMark(
                  strings.or('deliveries.states.${delivery.state}', delivery.state),
                  news: deliveryNews(delivery.state),
                ),
          goesOn: true,
          onTap: () => _open(delivery),
        ),
      ),
    );
  }
}

/// What is known of the movements beside their register: the late ones, the oldest of them, and each kind with its own.
typedef _Movements = ({
  int late,
  DeliveryRow? oldest,
  List<(String kind, int total, int late)> kinds,
});

class _Moving extends StatelessWidget {
  const _Moving({
    required this.auth,
    required this.kinds,
    required this.beside,
    required this.total,
    required this.onOpen,
    required this.onKind,
    required this.onLate,
    this.grip,
  });

  final AuthController auth;
  final List<String> kinds;
  final Object beside;
  final int total;
  final Cuts? grip;
  final void Function(DeliveryRow delivery) onOpen;
  final void Function(String kind) onKind;
  final VoidCallback onLate;

  Future<_Movements> _read() async {
    Future<api.Page<DeliveryRow>> ask(Map<String, dynamic> of) => auth.records.deliveries({
      'page': 1,
      'per_page': 1,
      'sort': 'scheduled',
      'direction': 'asc',
      'date_basis': 'scheduled',
      ...of,
    });
    final found = await Future.wait([
      ask({'late': 1}),
      for (final kind in kinds) ...[
        ask({'kind': kind}),
        ask({'kind': kind, 'late': 1}),
      ],
    ]);

    return (
      late: found.first.total,
      oldest: found.first.rows.firstOrNull,
      kinds: [
        for (final (at, kind) in kinds.indexed)
          (kind, found[1 + at * 2].total, found[2 + at * 2].total),
      ],
    );
  }

  @override
  Widget build(BuildContext context) => Later<_Movements>(
    beside: beside,
    load: _read,
    refused: (context) => _lead(context, null, grip, isRefused: true),
    builder: (context, found) {
      final oldest = found?.oldest;
      if (found != null && oldest == null) return _lead(context, found, grip);

      return Gripping.isFor(context)
          ? Gripping(
              above: (own) => _lead(context, found, own),
              below: (own) => _oldest(
                context,
                oldest,
                Cuts(topStart: own.topStart, bottomEnd: grip?.bottomEnd),
              ),
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [_lead(context, found, null), _oldest(context, oldest, null)],
            );
    },
  );

  /// The late ones where there are any, all of them otherwise: over a band for each kind.
  Widget _lead(BuildContext context, _Movements? found, Cuts? grip, {bool isRefused = false}) {
    final strings = Strings.of(context);
    final late = found?.late ?? 0;
    final isLate = late > 0;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings(isLate ? 'deliveries.lateNow' : 'deliveries.title'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (found == null && !isRefused) ...[
              const Shape(height: 46, width: 120, radius: Corner.inner),
              const SizedBox(height: Space.four),
              for (final _ in kinds) ...[
                const Shape(height: 44, radius: Corner.inner),
                const SizedBox(height: Space.two),
              ],
            ] else ...[
              Figure(
                Metric(state: MetricState.ok, raw: isLate ? late : total),
                kind: MetricKind.count,
                size: FigureSize.lead,
              ),
              if (found != null && found.kinds.any((one) => one.$2 > 0)) ...[
                const SizedBox(height: Space.three),
                _KindBands(found.kinds, onKind: onKind),
              ],
            ],
            const SizedBox(height: Space.two),
            AboveGrip(
              grip,
              child: !isLate
                  ? null
                  : DrawingKey([
                      (strings('deliveries.lateNow'), context.hues.coral.hue),
                      (strings('deliveries.inTime'), context.hues.teal.hue),
                    ]),
            ),
          ],
        ),
      ),
    );
  }

  Widget _oldest(BuildContext context, DeliveryRow? oldest, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    return Tile(
      rank: oldest == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('deliveries.latest'))),
            if (oldest == null)
              const Shape(height: 128)
            else ...[
              Text(
                strings.plural('deliveries.daysLate', oldest.daysLate ?? 0),
                style: context.type.headlineSmall,
              ),
              EntryRow(
                name: oldest.partner ?? oldest.name,
                about: formats.facts([
                  if (oldest.partner != null) oldest.name,
                  strings.or('deliveries.kinds.${oldest.kind}', oldest.kind),
                  strings('deliveries.scheduledFor', {
                    'date': isolated(formats.dayInList(oldest.scheduledAt)),
                  }),
                ]),
                goesOn: true,
                onTap: () => onOpen(oldest),
              ),
              const SizedBox(height: Space.two),
              AboveGrip(
                grip,
                child: Act(strings('orders.showThem'), kind: ActKind.main, onPressed: onLate),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// A deep band for each kind of movement, all on one scale: how many there are, and at its beginning how many of them are
/// late. A press narrows the register to the kind.
class _KindBands extends StatelessWidget {
  const _KindBands(this.kinds, {required this.onKind});

  final List<(String, int, int)> kinds;
  final void Function(String kind) onKind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final most = kinds.fold(1, (most, one) => one.$2 > most ? one.$2 : most);
    final (late, rest) = (context.hues.coral, context.hues.teal);

    return Semantics(
      container: true,
      label: strings('deliveries.byKind'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final (kind, total, behind) in kinds)
            if (total > 0)
              Semantics(
                button: true,
                label:
                    '${strings('deliveries.kinds.$kind')}: ${formats.count(total)}'
                    '${strings.isArabic ? '، ' : ', '}'
                    '${strings('deliveries.lateOf', {'n': formats.count(behind)})}',
                excludeSemantics: true,
                child: InkWell(
                  onTap: () => onKind(kind),
                  borderRadius: BorderRadius.circular(Corner.inner),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              strings('deliveries.kinds.$kind'),
                              style: context.type.bodyMedium,
                            ),
                          ),
                          Text(
                            formats.count(total),
                            style: context.type.titleSmall?.copyWith(fontFeatures: tabular),
                          ),
                        ],
                      ),
                      Once(
                        builder: (context, far) => FractionallySizedBox(
                          alignment: AlignmentDirectional.centerStart,
                          widthFactor: (total / most * far).clamp(0.06, 1),
                          child: Row(
                            spacing: 2,
                            children: [
                              if (behind > 0)
                                Expanded(
                                  flex: behind,
                                  child: _Band(late, words: formats.count(behind)),
                                ),
                              if (total > behind)
                                Expanded(flex: total - behind, child: _Band(rest)),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
        ],
      ),
    );
  }
}

/// One stretch of a band, with its count written into it where there is one.
class _Band extends StatelessWidget {
  const _Band(this.hue, {this.words});

  final HueStep hue;
  final String? words;

  @override
  Widget build(BuildContext context) => Container(
    height: 32,
    alignment: AlignmentDirectional.centerStart,
    padding: const EdgeInsets.symmetric(horizontal: Space.two),
    decoration: BoxDecoration(
      gradient: LinearGradient(
        begin: AlignmentDirectional.centerStart,
        end: AlignmentDirectional.centerEnd,
        colors: [hue.hue, hue.deep],
      ),
      borderRadius: BorderRadius.circular(Corner.mark),
    ),
    child: words == null
        ? null
        : FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(words!, style: context.type.titleSmall?.copyWith(color: hue.on)),
          ),
  );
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
  const StockScreen({super.key, required this.auth, this.filters}) : _opensOnExpired = false;

  /// Opened on the batches that are past their day, where another page has named one of them.
  const StockScreen.expired({super.key, required this.auth, this.filters}) : _opensOnExpired = true;

  final bool _opensOnExpired;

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
  late _StockView _view = widget._opensOnExpired ? _StockView.lots : _StockView.items;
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
  late bool _expiredOnly = widget._opensOnExpired;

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

    return Scaffold(
      appBar: HeadBar(
        // The heading names the screen; the picks on the register's line name the questions. `stock.title` reads
        // "Stock by location", which was this whole screen and is now one of its three views.
        title: Text(strings('stock.pageTitle')),
      ),
      body: switch (_view) {
        _StockView.items => _items(context),
        _StockView.balances => _balances(context),
        _StockView.lots => _lots(context),
      },
    );
  }

  /// Everything that narrows this screen, on the one line its register opens with.
  ///
  /// It was six rows deep before the first item: the heading with a sort menu behind an icon, a rail of three
  /// view chips, a search field, a chip for what is in stock, a rail of warehouses, and the server's sentence
  /// about what is counted. The three views are a pick, the warehouses are a pick, the search is a pick whose
  /// field comes up in a sheet, the sort is a pick, and the sentence is the line that opens.
  List<Widget> _picks(BuildContext context) {
    final strings = Strings.of(context);
    final lots = _view == _StockView.lots;

    return [
      ScopePick(
        label: strings('list.view'),
        value: strings(switch (_view) {
          _StockView.items => 'stock.byItem',
          _StockView.balances => 'stock.byLocation',
          _StockView.lots => 'nav.lots',
        }),
        sign: Signs.layers,
        onTap: () => openSheet<void>(
          context,
          title: strings('list.view'),
          fits: true,
          builder: (sheet) => Choices<_StockView>(
            choices: [
              for (final (view, key) in const [
                (_StockView.items, 'stock.byItem'),
                (_StockView.balances, 'stock.byLocation'),
                (_StockView.lots, 'nav.lots'),
              ])
                (view, strings(key), null),
            ],
            chosen: _view,
            onChoose: (value) {
              Navigator.of(sheet).pop();
              _switchTo(value);
            },
          ),
        ),
      ),
      FindPick(
        term: _query,
        says: strings(lots ? 'stock.searchLotsHint' : 'stock.searchHint'),
        onFind: (written) => setState(() => _query = written),
      ),
      // Both stock views take it, and the item view takes it the same way: the server filters the SUM rather
      // than each quant, so an item whose branches cancel out is not listed as in stock instead of being listed
      // at nought.
      if (lots)
        Choice(
          strings('stock.expiredOnly'),
          isOn: _expiredOnly,
          onChange: (value) => setState(() => _expiredOnly = value),
        )
      else
        Choice(
          strings('stock.inStockOnly'),
          isOn: _inStockOnly,
          onChange: (value) => setState(() => _inStockOnly = value),
        ),
      // Fed by the API and not by the rows on screen: a filter built from the current page could only ever offer
      // what is already visible.
      if (!lots && _warehouses.length >= 2)
        ScopePick(
          label: strings('stock.allWarehouses'),
          value: _warehouseId == null
              ? strings('stock.allWarehouses')
              : _label(_warehouses.firstWhere((one) => one.id == _warehouseId)),
          sign: Signs.building,
          onClear: _warehouseId == null ? null : () => setState(() => _warehouseId = null),
          onTap: () => openSheet<void>(
            context,
            title: strings('stock.allWarehouses'),
            fits: _warehouses.length < 8,
            builder: (sheet) => Choices<int>(
              choices: [
                (0, strings('stock.allWarehouses'), null),
                for (final warehouse in _warehouses) (warehouse.id, _label(warehouse), null),
              ],
              chosen: _warehouseId ?? 0,
              onChoose: (value) {
                Navigator.of(sheet).pop();
                setState(() => _warehouseId = value == 0 ? null : value);
              },
            ),
          ),
        ),
      // The item list sorts on three figures and this is where the choice lives, because there is no table
      // header to press on a phone. Only in that view: the quant list is ordered by the server's own default and
      // the batch list by expiry, which is the whole reason that list exists.
      if (_view == _StockView.items)
        ScopePick(
          label: strings('stock.sortBy'),
          value: strings(switch (_sort) {
            'quantity' => 'stock.onHand',
            'available' => 'stock.freeToUse',
            _ => 'stock.placesSort',
          }),
          sign: Signs.swapDown,
          onTap: () => openSheet<void>(
            context,
            title: strings('stock.sortBy'),
            fits: true,
            builder: (sheet) => Choices<String>(
              choices: [
                for (final sort in _itemSorts)
                  (
                    sort,
                    strings(switch (sort) {
                      'quantity' => 'stock.onHand',
                      'available' => 'stock.freeToUse',
                      _ => 'stock.placesSort',
                    }),
                    null,
                  ),
              ],
              chosen: _sort,
              onChoose: (value) {
                Navigator.of(sheet).pop();
                setState(() => _sort = value);
              },
            ),
          ),
        ),
    ];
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
        counts: (context, total) => strings.plural('stock.counted', total),
        picks: _picks(context),
        // The server's own sentence about what the breakdown covers, including the one thing a reader cannot see
        // from the rows: a warehouse not listed under an item has no recorded position, which is not the same as
        // holding none.
        cautions: (context, meta) => [
          if (_note(context, meta, 'scope_note') case final scope?)
            Caution(title: strings('list.scopeTitle'), body: scope, sign: Signs.filter),
        ],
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
      counts: (context, total) => strings.plural('stock.counted', total),
      picks: _picks(context),
      cautions: (context, meta) => [
        if (_note(context, meta, 'scope_note') case final scope?)
          Caution(title: strings('list.scopeTitle'), body: scope, sign: Signs.filter),
      ],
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
      // What is on the shelf leads: the product, then its code, its warehouse and its batch on the quiet line.
      // How much is on hand is the figure — the one the list is ordered by — and what it is worth and how much
      // of it is spoken for stand under the row. Four figures were competing for one line of a phone; two of
      // them have a line of their own now and none of them is cut.
      //
      // Which company's shelf this is belongs on the quiet line: two companies can each call a store "Main
      // Warehouse" and each hold the same product in it, and without it those rows read as duplicates.
      itemBuilder: (context, row) => EntryRow(
        name: row.product,
        about: formats.facts([
          ?row.sku,
          ?row.warehouse,
          ?row.lot,
          if (widget.filters case final controller?) ?companyRowWord(controller, row.companyId),
        ]),
        figure: Digits(
          Decimal.tryParse(row.quantity),
          written: formats.count(double.tryParse(row.quantity)),
          style: EntryRow.figureStyle(context),
        ),
        under: strings('stock.onHand'),
        beneath: Wrap(
          spacing: Space.four,
          runSpacing: Space.one,
          children: [
            // Valuation is a separate permission. Where it is withheld the row says so; a zero would read as
            // worthless stock.
            if (row.value != null)
              Digits(
                Decimal.tryParse(row.value),
                currency: row.valueCurrency,
                decimals: moneyDecimals([row.valueCurrencyDecimals]),
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text3,
                ),
              )
            else
              Text(
                strings('stock.valueHidden'),
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text3,
                ),
              ),
            if (row.available != null)
              Text(
                strings('stock.reservedAndAvailable', {
                  'reserved': formats.count(double.tryParse(row.reserved ?? '0')),
                  'available': formats.count(double.tryParse(row.available ?? '0')),
                }),
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text3,
                ),
              ),
          ],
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
      counts: (context, total) => strings.plural('stock.counted', total),
      picks: _picks(context),
      // The batch number is an identifier and the quantity of the batch is its own figure, said as such: "on
      // hand" is a position on a shelf and belongs to the other view of this screen. How long it has left is
      // the one mark on the row, and a batch with weeks left carries none.
      itemBuilder: (context, row) {
        final days = row.daysRemaining;

        return EntryRow(
          name: row.product ?? '—',
          about: formats.facts([
            row.lot,
            ?row.sku,
            formats.date(row.expiryDate?.toIso8601String()),
          ]),
          state: days == null
              ? null
              : NewsMark(
                  // Said in words, not only in a colour: an export may be printed and a reader may not separate
                  // red from amber. "Expires today" is written out rather than left to the plural table: the
                  // Zero form only exists in Arabic, so English fell through to the base and said "0 days left"
                  // on the one row that needed acting on this morning.
                  days < 0
                      ? strings.plural('stock.expiredDaysAgo', -days)
                      : days == 0
                      ? strings('stock.expiresToday')
                      : strings.plural('stock.daysLeft', days),
                  news: days < 0
                      ? News.critical
                      : days <= 14
                      ? News.watch
                      : News.calm,
                ),
          figure: Digits(
            Decimal.tryParse(row.quantity),
            written: formats.count(double.tryParse(row.quantity)),
            style: EntryRow.figureStyle(context),
          ),
          under: strings('stock.batchLabel'),
        );
      },
    );
  }
}
