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

import 'dart:async' show unawaited;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../../models/papers.dart' show amidLine;
import '../../models/records.dart' hide Page;
import '../../models/records.dart' as api show Page;
import '../../models/stock_items.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/inventory/item_places.dart';
import '../widgets/inventory/places.dart';
import '../widgets/inventory/stock_item_row.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart' show ProseText, isolated;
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
            if (!payment.isInbound) amidLine(strings('payments.outbound')),
            // One that went through is the usual one and has no word; one still on its way says so.
            if (paymentNews(payment.state) != News.calm)
              amidLine(strings.or('payments.states.${payment.state}', payment.state)),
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

    Widget lead(AnalysisResult? found, {bool isComing = false, Widget? missed}) {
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
        foot: missed,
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
      missedSays: strings('state.error'),
      failed: (context, missed) => lead(null, missed: missed),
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
            if (_kind == null)
              switch (strings.or('deliveries.kinds.${delivery.kind}', delivery.kind)) {
                final kind => delivery.partner == null ? kind : amidLine(kind),
              },
            // What is not done yet says whether it is ready to go. Where a mark on the row says it, or it is over,
            // the line does not say it again.
            if (delivery.completedAt == null &&
                delivery.state != 'cancel' &&
                (delivery.isLate || deliveryNews(delivery.state) == News.calm))
              amidLine(strings.or('deliveries.states.${delivery.state}', delivery.state)),
            // How many days late it is stands beside its name, and is counted from the day it was due.
            if (!delivery.isLate || delivery.daysLate == null)
              delivery.completedAt != null
                  ? amidLine(
                      strings('deliveries.completedOn', {
                        'date': isolated(formats.dayInList(delivery.completedAt)),
                      }),
                    )
                  // A cancelled movement is not due on any date. Saying it is promises the reader something that
                  // is not going to happen.
                  : amidLine(
                      strings(
                        delivery.state == 'cancel'
                            ? 'deliveries.wasScheduledFor'
                            : 'deliveries.scheduledFor',
                        {'date': isolated(formats.dayInList(delivery.scheduledAt))},
                      ),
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
    failed: (context, missed) => _lead(context, null, grip, isRefused: true, missed: missed),
    builder: (context, found) {
      final oldest = found?.oldest;
      if (found != null && oldest == null) return _lead(context, found, grip);

      return Gripping.isFor(context)
          ? Gripping(
              isBeside: false,
              above: (own) => _lead(context, found, own),
              below: (own) => _oldest(
                context,
                oldest,
                Cuts(topStart: own?.topStart, bottomEnd: grip?.bottomEnd),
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
  Widget _lead(
    BuildContext context,
    _Movements? found,
    Cuts? grip, {
    bool isRefused = false,
    Widget? missed,
  }) {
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
                  ? missed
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
                  switch (strings.or('deliveries.kinds.${oldest.kind}', oldest.kind)) {
                    final kind => oldest.partner == null ? kind : amidLine(kind),
                  },
                  amidLine(
                    strings('deliveries.scheduledFor', {
                      'date': isolated(formats.dayInList(oldest.scheduledAt)),
                    }),
                  ),
                ]),
                goesOn: true,
                onTap: () => onOpen(oldest),
              ),
              const SizedBox(height: Space.two),
              AboveGrip(
                grip,
                child: Align(
                  alignment: AlignmentDirectional.topStart,
                  child: Act(strings('orders.showThem'), kind: ActKind.main, onPressed: onLate),
                ),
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
                onTap: () => onKind(kind),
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
      _areShelvesKnown = false;
    });
    if (others) _loadWarehouses();
  }

  Set<int> _companies = const {};

  /// How much lies in each warehouse, counted in what the rows count, and narrowed by what narrows them. Null while it
  /// is on its way, empty where it could not be had: the shelves then stand by their names, and it can be asked again.
  Map<int, int>? _held;

  /// The batches that are past their day, and the one that has been longest. Null while it is on its way.
  ({int total, LotRow? oldest})? _past;

  /// What stands over the rows and could not be had.
  bool _isPastUnread = false;
  bool _areShelvesUnread = false;

  /// Whether the warehouses were answered for, be it with none.
  bool _areShelvesKnown = false;

  Object? _placesAsked;
  Object? _pastAsked;

  /// More warehouses than this are offered by name in a sheet and are not counted one by one.
  static const _mostShelves = 8;

  /// The warehouses in the order their hues are given out, which no narrowing changes.
  List<int> get _order => [for (final one in _warehouses) one.id]..sort();

  bool get _hasShelves => _warehouses.isNotEmpty && _warehouses.length <= _mostShelves;

  /// Reads what stands over the rows. The same question is asked again only where the rows are asked for again.
  void _readHead(int page) {
    if (page != 1) return;
    unawaited(_readPast());
    if (_view != _StockView.lots) unawaited(_readPlaces());
  }

  Object? _rowsAsked;

  /// What the last answer says of itself, the server's sentence about what is counted among it.
  Map<String, dynamic>? _counted;

  /// Called as the rows are asked for. A first page of the same question means that somebody pulled the page down, and
  /// then what stands over the rows is read again with them.
  void _beginRows(int page) {
    if (page == 1 &&
        _isAgain((
          _view,
          _warehouseId,
          _query,
          _inStockOnly,
          _expiredOnly,
          _sort,
          _scopeSignature,
        ))) {
      _placesAsked = null;
      _pastAsked = null;
      if (_areShelvesUnread) {
        _areShelvesUnread = false;
        unawaited(_loadWarehouses());
      }
    }
    _readHead(page);
  }

  /// Whether the rows of the same question are read once more: somebody pulled the page down.
  bool _isAgain(Object question) {
    final isSame = _rowsAsked == question;
    _rowsAsked = question;
    return isSame;
  }

  Future<void> _readPast() async {
    final question = _scopeSignature;
    if (_pastAsked == question) return;
    _pastAsked = question;
    _past = null;
    _isPastUnread = false;
    try {
      final found = await widget.auth.records.lots({
        'page': 1,
        'per_page': 1,
        'sort': 'expiry',
        'direction': 'asc',
        'expired_only': 1,
        ..._companyScope,
      });
      if (!mounted || _pastAsked != question) return;
      setState(() => _past = (total: found.total, oldest: found.rows.firstOrNull));
    } catch (_) {
      if (mounted && _pastAsked == question) setState(() => _isPastUnread = true);
    }
  }

  /// Asks once more for what stands over the rows and did not come. The rows stay as they are.
  void _readHeadAgain() => setState(() {
    if (_areShelvesUnread) {
      _areShelvesUnread = false;
      unawaited(_loadWarehouses());
    } else if (_held?.isEmpty ?? false) {
      _placesAsked = null;
      unawaited(_readPlaces());
    }
    if (_isPastUnread) {
      _pastAsked = null;
      unawaited(_readPast());
    }
  });

  Future<void> _readPlaces() async {
    if (!_hasShelves) return;
    final question = (_view, _query, _inStockOnly, _scopeSignature, _order.join(','));
    if (_placesAsked == question) return;
    _placesAsked = question;
    _held = null;
    final byItem = _view == _StockView.items;
    final ids = _order;
    Future<int> count(int warehouse) async {
      final of = {
        'page': 1,
        'per_page': 1,
        'in_stock_only': _inStockOnly ? 1 : 0,
        'warehouse_id': warehouse,
        if (_query.isNotEmpty) 'search': _query,
        ..._companyScope,
      };
      return byItem
          ? (await widget.auth.records.stockByItem(of)).total
          : (await widget.auth.records.stock(of)).total;
    }

    Map<int, int> found;
    try {
      final counts = await Future.wait(ids.map(count));
      found = {for (final (at, id) in ids.indexed) id: counts[at]};
    } catch (_) {
      found = const {};
    }
    if (mounted && _placesAsked == question) setState(() => _held = found);
  }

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
      if (!mounted || asked != _companies) return;
      setState(() {
        _warehouses = rows;
        _areShelvesKnown = true;
        _areShelvesUnread = false;
      });
      if (_view != _StockView.lots) unawaited(_readPlaces());
    } catch (_) {
      // The list itself still works, unfiltered. The shelves say that they are not here, and can be asked again.
      if (mounted && asked == _companies) setState(() => _areShelvesUnread = true);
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

  /// What narrows the rows, in their head. The three views stand on the black piece with every one of them in sight,
  /// and so do the warehouses, as their shelves; where there are more than those can hold they are a pick here.
  List<Widget> _picks(BuildContext context) {
    final strings = Strings.of(context);
    final lots = _view == _StockView.lots;

    return [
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
      if (!lots && _warehouses.length > _mostShelves)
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

  /// What stands over the rows, whatever they are: the three views, and under them what the chosen one leads with.
  Widget _head(BuildContext context, Widget child, {Cuts? grip}) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Segments<_StockView>(
            choices: [
              for (final (view, key) in const [
                (_StockView.items, 'stock.byItem'),
                (_StockView.balances, 'stock.byLocation'),
                (_StockView.lots, 'nav.lots'),
              ])
                (view, Strings.of(context)(key)),
            ],
            chosen: _view,
            onChoose: _switchTo,
            isWide: true,
          ),
          const SizedBox(height: Space.four),
          child,
        ],
      ),
    ),
  );

  /// Where it lies: a shelf for each warehouse, and gripping into it the batch that is longest past its day.
  Widget _whereItLies(BuildContext context, int total, Cuts? grip) {
    final strings = Strings.of(context);
    final oldest = _past?.oldest;
    // Its place is kept while it is on its way, and where it did not come the piece says so.
    final waits = oldest != null || (_past == null && !_isPastUnread);
    Widget past(BuildContext context, Cuts? grip) =>
        oldest == null ? _pastDayComing(context, grip) : _pastDay(context, oldest, grip);
    final hasNoCounts = _hasShelves && (_held?.isEmpty ?? false);
    // Where the rows did not come either, they say it, and asking for them asks for this as well.
    final isUnread = _counted != null && (_areShelvesUnread || _isPastUnread || hasNoCounts);
    final isNamed = _counted != null || !(_areShelvesUnread || hasNoCounts);
    Widget shelves(BuildContext context, Cuts? own) => _head(
      context,
      grip: own,
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (_warehouses.length > _mostShelves)
            Builder(builder: (context) => _inAll(context, total))
          else if (isNamed && (_hasShelves || !_areShelvesKnown)) ...[
            Headline(strings(_view == _StockView.items ? 'stock.whereItems' : 'stock.whereLines')),
            const SizedBox(height: Space.three),
          ],
          if (isNamed && (_hasShelves || (!_areShelvesKnown && !_areShelvesUnread)))
            _Shelves(
              [
                for (final id in _order)
                  if (_warehouses.where((one) => one.id == id).firstOrNull case final one?)
                    (id: id, name: _label(one), held: _held?[id]),
              ],
              isWaiting: _held == null,
              order: _order,
              chosen: _warehouseId,
              onChoose: (id) => setState(() => _warehouseId = id == _warehouseId ? null : id),
            ),
          if (isUnread) ...[
            const SizedBox(height: Space.two),
            Missed(says: strings('state.error'), onAgain: _readHeadAgain),
          ],
          _whatIsCounted(context, own),
        ],
      ),
    );
    if (!waits) return shelves(context, grip);

    return Gripping.isFor(context)
        ? Gripping(
            isBeside: false,
            above: (own) => shelves(context, own),
            below: (own) =>
                past(context, Cuts(topStart: own?.topStart, bottomEnd: grip?.bottomEnd)),
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [shelves(context, null), past(context, null)],
          );
  }

  /// More warehouses than have a shelf each: what lies in all of them, or in the one that was picked over the rows.
  Widget _inAll(BuildContext context, int total) {
    final strings = Strings.of(context);
    final one = _warehouses.where((one) => one.id == _warehouseId).firstOrNull;
    final says = one == null ? strings('stock.allWarehouses') : _label(one);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Headline(says),
        if (_counted == null)
          const Shape(height: 44)
        else ...[
          Text(
            strings.plural(
              _view == _StockView.items ? 'stock.counted' : 'stock.linesCounted',
              total,
            ),
            style: context.type.headlineMedium,
          ),
          CountDots([(says, total, (hues) => hues.amber)], says: says),
        ],
      ],
    );
  }

  /// The server's own sentence about what the breakdown covers, behind its name at the foot of the shelves: a warehouse
  /// not listed under an item has no recorded position, which is not the same as holding none.
  Widget _whatIsCounted(BuildContext context, Cuts? grip) {
    final said = _counted == null ? null : _note(context, _counted!, 'scope_note');
    final strings = Strings.of(context);

    return AboveGrip(
      grip,
      child: said == null
          ? null
          : Align(
              alignment: AlignmentDirectional.centerStart,
              heightFactor: 1,
              child: WordLink(
                strings('list.scopeTitle'),
                onPressed: () => openSheet<void>(
                  context,
                  title: strings('list.scopeTitle'),
                  fits: true,
                  builder: (sheet) => ProseText(said, style: sheet.type.bodyMedium),
                ),
              ),
            ),
    );
  }

  /// The shape of the piece below, in its place: no colour before there is something that waits.
  Widget _pastDayComing(BuildContext context, Cuts? grip) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: const Shape(height: 24)),
        const Shape(height: 44),
        AboveGrip(grip, child: const Shape(height: 44)),
      ],
    ),
  );

  Widget _pastDay(BuildContext context, LotRow oldest, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Row(
                children: [
                  Expanded(child: Headline(strings('stock.expiredOnly'))),
                  Text(formats.count(_past?.total), style: FigureSize.head.style(context)),
                ],
              ),
            ),
            EntryRow(
              name: oldest.product ?? oldest.lot,
              about: _endOf(strings, oldest.daysRemaining ?? 0),
            ),
            const SizedBox(height: Space.one),
            AboveGrip(
              grip,
              child: Align(
                alignment: AlignmentDirectional.topStart,
                child: Act(
                  strings('orders.showThem'),
                  kind: ActKind.main,
                  onPressed: () => setState(() {
                    _query = '';
                    _expiredOnly = true;
                    _warehouseId = null;
                    _view = _StockView.lots;
                  }),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// How far off the day of a batch is, in words. "Expires today" is written out rather than left to the plural table:
  /// the Zero form only exists in Arabic, so English fell through to the base and said "0 days left" on the one row
  /// that needed acting on this morning.
  static String _endOf(Strings strings, int days) => days < 0
      ? strings.plural('stock.expiredDaysAgo', -days)
      : days == 0
      ? strings('stock.expiresToday')
      : strings.plural('stock.daysLeft', days);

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
        leadWaits: true,
        lead: (context, rows, total, grip) => _whereItLies(context, total, grip),
        emptyText: strings('stock.empty'),
        counts: (context, total) => strings.plural('stock.counted', total),
        picks: _picks(context),
        fetch: (page) async {
          _beginRows(page);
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
          _counted = answer.meta;
          return answer;
        },
        itemBuilder: (context, item) => StockItemRow(
          item: item,
          // `PagedList` hands its builder the page's meta through the header only, so the row
          // is given the controller's copy; both come from the same answer.
          meta: _itemsMeta,
          filters: widget.filters,
          order: _order,
          isInOne: _warehouseId != null,
          byFree: _sort == 'available',
        ),
      ),
    );
  }

  Widget _balances(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return PagedList<StockRow>(
      key: ValueKey(('balances', _warehouseId, _query, _inStockOnly, _scopeSignature)),
      leadWaits: true,
      lead: (context, rows, total, grip) => _whereItLies(context, total, grip),
      emptyText: strings('stock.empty'),
      counts: (context, total) => strings.plural('stock.linesCounted', total),
      picks: _picks(context),
      cautions: (context, meta) => [
        // Valuation is a separate permission. Where it is withheld that is said once, over the rows it is true of; a
        // nought in each would read as worthless stock.
        if (meta['valuation_visible'] == false)
          Caution(title: strings('stock.valueHidden'), body: strings('stock.valueHiddenWhy')),
      ],
      fetch: (page) async {
        _beginRows(page);
        final answer = await widget.auth.records.stock({
          'page': page,
          'per_page': 25,
          'sort': 'quantity',
          'direction': 'desc',
          'in_stock_only': _inStockOnly ? 1 : 0,
          if (_warehouseId != null) 'warehouse_id': _warehouseId,
          if (_query.isNotEmpty) 'search': _query,
          ..._companyScope,
        });
        _counted = answer.meta;
        return answer;
      },
      // What is on the shelf leads: how much of it is the figure, what it is worth stands under that, and what is
      // spoken for under the name. The warehouse is named where the rows are of several, by the hue its shelf has.
      //
      // Which company's shelf this is belongs on the quiet line: two companies can each call a store "Main
      // Warehouse" and each hold the same product in it, and without it those rows read as duplicates.
      itemBuilder: (context, row) {
        final reserved = Decimal.tryParse(row.reserved);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        // Where this reader may see what the stock is worth, a row whose worth is not known says so; where they may
        // not, it is said once over the rows.
        // What is free is what is there as long as nothing of it is spoken for, and has no words of its own then.
        final isHeld =
            row.available != null &&
            (reserved?.isZero == false ||
                double.tryParse(row.available!) != double.tryParse(row.quantity));
        final isUnvalued = row.value == null && _counted?['valuation_visible'] != false;

        return EntryRow(
          name: row.product,
          about: formats.facts([
            if (row.sku case final sku?) isolated(sku),
            if (_warehouseId == null) ?row.warehouse,
            if (row.lot case final lot?) isolated(lot),
            if (widget.filters case final controller?) ?companyRowWord(controller, row.companyId),
          ]),
          figureText: ItemPlaces.quantity(formats, row.quantity),
          beneath: row.value == null && !isUnvalued && !isHeld
              ? null
              : Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    if (isHeld)
                      Text(
                        strings('stock.reservedAndAvailable', {
                          'reserved': ItemPlaces.quantity(formats, row.reserved ?? '0'),
                          'available': ItemPlaces.quantity(formats, row.available),
                        }),
                        style: quiet,
                      ),
                    if (row.value != null)
                      Digits(
                        Decimal.tryParse(row.value),
                        currency: row.valueCurrency,
                        decimals: moneyDecimals([row.valueCurrencyDecimals]),
                        style: quiet,
                      )
                    else if (isUnvalued)
                      Text(strings('stock.valueHidden'), style: quiet),
                  ],
                ),
        );
      },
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
      emptyText: strings(_expiredOnly ? 'stock.noneExpired' : 'stock.lotsEmpty'),
      leadWaits: true,
      lead: (context, rows, total, grip) => _whenItEnds(context, rows, total, grip),
      fetch: (page) async {
        if (page == 1) _isLotsRead = false;
        try {
          return await widget.auth.records.lots({
            'page': page,
            'per_page': 25,
            'sort': 'expiry',
            'direction': 'asc',
            if (_expiredOnly) 'expired_only': 1,
            if (_query.isNotEmpty) 'search': _query,
            ..._companyScope,
          });
        } finally {
          _isLotsRead = true;
        }
      },
      counts: (context, total) => strings.plural('stock.batchesCounted', total),
      picks: _picks(context),
      // The list is in the order of their days, so how far off the day is is the figure of the row, and how much of it
      // there is stands under that. Only what is over, or nearly, takes a colour.
      itemBuilder: (context, row) {
        final days = row.daysRemaining;

        return EntryRow(
          name: row.product ?? '—',
          about: formats.facts([
            isolated(row.lot),
            formats.dayInList(row.expiryDate?.toIso8601String()),
            if (row.sku case final sku?) isolated(sku),
            if (widget.filters case final controller?) ?companyRowWord(controller, row.companyId),
          ]),
          figure: days == null || days > 14
              ? null
              : NewsMark(_endOf(strings, days), news: days < 0 ? News.critical : News.watch),
          figureText: days == null || days <= 14 ? null : _endOf(strings, days),
          under: strings('stock.inThisBatch', {'n': ItemPlaces.quantity(formats, row.quantity)}),
        );
      },
    );
  }

  /// Whether the batches were answered for: until then their line of days is drawn as its shape.
  bool _isLotsRead = false;

  /// The next batch to go out of date, and every batch read so far on the line of the days.
  Widget _whenItEnds(BuildContext context, List<LotRow> rows, int total, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final dated = [
      for (final row in rows)
        if (row.daysRemaining != null) row,
    ];
    final next = dated.where((row) => row.daysRemaining! >= 0).firstOrNull ?? dated.firstOrNull;
    final isOver = (next?.daysRemaining ?? 0) < 0;
    // The server sends each day with how far off it is; the ends of the line are counted from the same two.
    String on(int days) => formats.dayInList(
      next?.expiryDate?.add(Duration(days: days - next.daysRemaining!)).toIso8601String(),
    );

    if (next == null && _isLotsRead) return _head(context, grip: grip, AboveGrip(grip));

    return _head(
      context,
      grip: grip,
      Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Headline(strings(_expiredOnly || isOver ? 'stock.longestPast' : 'stock.nextToEnd')),
            const SizedBox(height: Space.two),
            if (next == null)
              const Shape(height: 148, radius: Corner.inner)
            else
              DueDays(
                [
                  for (final row in dated)
                    DueDay(
                      row.product ?? row.lot,
                      row.daysRemaining!,
                      says: _endOf(strings, row.daysRemaining!),
                    ),
                ],
                says: strings('stock.lotsTitle'),
                today: strings('range.today'),
                starts: on,
                ends: on,
              ),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// Where the stock lies: a shelf for each warehouse with a box for what lies on it, all in boxes of one size, so that a
/// fuller shelf is seen to be fuller. A shelf that is pressed narrows the rows to it, and pressed again lets them all in.
class _Shelves extends StatelessWidget {
  const _Shelves(
    this.each, {
    required this.isWaiting,
    required this.order,
    required this.chosen,
    required this.onChoose,
  });

  final List<({int id, String name, int? held})> each;
  final bool isWaiting;
  final List<int> order;
  final int? chosen;
  final ValueChanged<int> onChoose;

  static const _box = Size(9, 11);
  static const _gap = 3.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    if (each.isEmpty) return const Shape(height: 128, radius: Corner.inner);

    final most = each.fold(0, (most, one) => (one.held ?? 0) > most ? one.held! : most);
    // The fewer the shelves, the higher they are filled.
    final layers = each.length <= 2
        ? 3
        : each.length <= 4
        ? 2
        : 1;

    return LayoutBuilder(
      builder: (context, room) {
        final along = ((room.maxWidth + _gap) / (_box.width + _gap)).floor();
        final stands = _stands(most, along * layers);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in each)
              Semantics(
                button: true,
                selected: one.id == chosen,
                label: [
                  one.name,
                  if (one.held case final held?) formats.count(held),
                ].join(strings.isArabic ? '، ' : ', '),
                excludeSemantics: true,
                onTap: () => onChoose(one.id),
                child: RowTouch(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  onTap: () => onChoose(one.id),
                  child: AnimatedOpacity(
                    duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
                    opacity: chosen == null || chosen == one.id ? 1 : 0.42,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [
                        Row(
                          spacing: Space.two,
                          children: [
                            Expanded(child: NameText(one.name, style: context.type.titleSmall)),
                            if (one.id == chosen) const Icon(Signs.check, size: 18),
                            if (one.held case final held?)
                              Text(
                                formats.count(held),
                                textDirection: TextDirection.ltr,
                                style: FigureSize.head.style(context),
                              )
                            else if (isWaiting)
                              const Shape(height: 21, width: 34),
                          ],
                        ),
                        if (one.held != null || isWaiting)
                          Once(
                            builder: (context, far) => CustomPaint(
                              size: Size(
                                room.maxWidth,
                                _layersOf(one.held ?? 0, stands, along) * (_box.height + _gap) + 2,
                              ),
                              painter: _Boxes(
                                ((one.held ?? 0) / stands * far).ceil(),
                                along: along,
                                hue: hueOfPlace(one.id, order)(context.hues),
                                shelf: context.shades.line,
                                way: Directionality.of(context),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            if (stands > 1)
              Text(
                strings('stock.eachBox', {'n': formats.count(stands)}),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
          ],
        );
      },
    );
  }

  static int _layersOf(int held, int stands, int along) =>
      ((held / stands).ceil() / along).ceil().clamp(1, 99);

  /// How many one box stands for, so that the fullest shelf holds: one, two, five, ten, and on in the same steps.
  static int _stands(int most, int room) {
    var ten = 1;
    while (true) {
      for (final step in const [1, 2, 5]) {
        if (most <= room * step * ten) return step * ten;
      }
      ten *= 10;
    }
  }
}

class _Boxes extends CustomPainter {
  const _Boxes(
    this.count, {
    required this.along,
    required this.hue,
    required this.shelf,
    required this.way,
  });

  final int count;
  final int along;
  final HueStep hue;
  final Color shelf;
  final TextDirection way;

  @override
  void paint(Canvas canvas, Size size) {
    final foot = size.height - 2;
    canvas.drawRRect(
      RRect.fromLTRBR(0, foot, size.width, size.height, const Radius.circular(1)),
      Paint()..color = shelf,
    );
    final body = Paint()..color = hue.hue;
    final lid = Paint()..color = hue.lit;
    for (var at = 0; at < count; at++) {
      final (across, up) = (at % along, at ~/ along);
      final far = across * (_Shelves._box.width + _Shelves._gap);
      final left = way == TextDirection.ltr ? far : size.width - far - _Shelves._box.width;
      final box =
          Offset(left, foot - 1 - (up + 1) * _Shelves._box.height - up * _Shelves._gap) &
          _Shelves._box;
      canvas
        ..drawRRect(RRect.fromRectAndRadius(box, const Radius.circular(2)), body)
        ..drawRect(Rect.fromLTWH(box.left, box.top + 2, box.width, 1.5), lid);
    }
  }

  @override
  bool shouldRepaint(_Boxes old) =>
      old.count != count ||
      old.along != along ||
      old.hue != hue ||
      old.shelf != shelf ||
      old.way != way;
}
