/// Suppliers: the directory and one supplier in full.
///
/// A supplier here is a commercial partner, so a distributor kept in Odoo as a head office
/// plus two branch accounts is one entry. The id carried between these two screens is the
/// Odoo commercial partner id, not a local key, because the same supplier must be one record
/// whichever of the companies bought from it.
///
/// The headline figure is what has been *committed* — the value of confirmed purchase orders
/// — and the screen says so in as many words. Committed is not spent: the money leaves on a
/// posted bill and a payment, which are the two sections further down. Reading a commitment
/// as an expense is the single easiest way to misread a purchasing page, so the note is not
/// optional furniture.
library;

import 'dart:math' as math;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/records.dart' hide Page;
import '../../models/ask_about.dart';
import '../../models/papers.dart' show amidLine;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'purchase_orders_screen.dart';
import 'record_detail_screens.dart';
import 'record_news.dart';

class SuppliersScreen extends StatefulWidget {
  const SuppliersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SuppliersScreen> createState() => _SuppliersScreenState();
}

class _SuppliersScreenState extends State<SuppliersScreen> {
  final _list = GlobalKey<PagedListState<SupplierRow>>();

  String _term = '';

  /// What they are measured by: what was ordered from them in the period, or what is owed to them today. It sets the
  /// order of the rows and the figure each of them leads with.
  bool _byOwed = false;

  bool get _canSeePayables => widget.auth.user?.can('finance.view_payables') ?? false;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _list.currentState?.refresh();

  void _onSearch(String value) {
    final term = value.trim();
    if (term == _term) return;
    setState(() => _term = term);
    _reload();
  }

  void _measure(bool byOwed) {
    if (byOwed == _byOwed) return;
    setState(() => _byOwed = byOwed);
    _reload();
  }

  Future<void> _open(SupplierRow supplier) => openPage(
    context,
    SupplierDetailScreen(
      auth: widget.auth,
      filters: widget.filters,
      id: supplier.id,
      title: supplier.name,
    ),
  );

  /// How many were ordered from, and for the first of them the two sides beside each other: what was ordered, and what
  /// is still owed.
  Widget _lead(BuildContext context, List<SupplierRow> rows, int total, Cuts? grip) {
    final strings = Strings.of(context);
    final (from, to) = widget.filters.window();

    return LeadTile(
      name: strings('suppliers.title'),
      about: Formats(strings.locale.languageCode).range('$from', '$to'),
      metric: Metric(state: MetricState.ok, raw: total),
      kind: MetricKind.count,
      matter: (hues) => hues.amber,
      grip: grip,
      drawing: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (_canSeePayables)
            Segments<bool>(
              isWide: true,
              choices: [(false, strings('suppliers.ordered')), (true, strings('suppliers.owed'))],
              chosen: _byOwed,
              onChoose: _measure,
            ),
          _BothSides(
            rows.take(MediaQuery.sizeOf(context).width >= Sides.window ? 10 : 5).toList(),
            hasOwed: _canSeePayables,
            onOpen: _open,
          ),
        ],
      ),
      foot: Builder(
        builder: (context) => ProseText(
          strings('suppliers.orderedIs'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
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
        title: ScreenTitle(strings('suppliers.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: PagedList<SupplierRow>(
        key: _list,
        emptyText: strings('suppliers.empty'),
        counts: (context, total) => strings.plural('suppliers.counted', total),
        order: strings(_byOwed ? 'suppliers.byOwed' : 'suppliers.byOrdered'),
        lead: _lead,
        picks: [
          FindPick(term: _term, says: strings('suppliers.searchPlaceholder'), onFind: _onSearch),
        ],
        cautions: (context, meta) => [
          Caution(
            title: strings('suppliers.scopeTitle'),
            body: strings('suppliers.scopeNote'),
            sign: Signs.building,
          ),
        ],
        fetch: (page) => widget.auth.records.suppliers({
          'page': page,
          'per_page': 25,
          'sort': _byOwed ? 'payable' : 'committed',
          'direction': 'desc',
          if (_term.isNotEmpty) 'search': _term,
          ...widget.filters.query,
        }),
        // The name and the figure the rows are ordered by; under them where they are, how many orders were placed with
        // them, and the other of the two figures. The companies a supplier deals with are a row of their own below,
        // because a supplier is a counterparty and not a document: the same one commonly sells to several of the
        // owner's companies, so there is no single company the row belongs to.
        itemBuilder: (context, supplier) {
          final other = _byOwed ? supplier.committed : supplier.openPayable;
          final isSaid =
              (_byOwed || _canSeePayables) &&
              other.isAvailable &&
              double.parse('${other.decimal}') != 0;

          return EntryRow(
            name: supplier.name,
            about: formats.facts([
              ?supplier.place(formats),
              strings.plural('purchases.counted', supplier.orders),
            ]),
            figure: Figure(
              _byOwed ? supplier.openPayable : supplier.committed,
              style: EntryRow.figureStyle(context),
            ),
            // Nothing owed has no word; what nobody can say has one, or the two would read alike.
            under: _canSeePayables && !_byOwed && !other.isAvailable
                ? '${strings('suppliers.openPayable')}: ${amidLine(strings('metric.unavailable'))}'
                : !isSaid
                ? null
                : strings(_byOwed ? 'suppliers.orderedShort' : 'suppliers.owedShort', {
                    'amount': formats.money(other.decimal, decimals: other.displayDecimals ?? 3),
                  }),
            // Capped at three with a count for the rest: a supplier who deals with every company would otherwise
            // push the row's own facts off the bottom of it.
            beneath:
                companyChipsVisible(widget.filters.available, widget.filters.companyIds) &&
                    supplier.companyIds.isNotEmpty
                ? Wrap(
                    spacing: Space.two,
                    runSpacing: Space.one,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      for (final id in supplier.companyIds.take(3))
                        CompanyChip(
                          companyId: id,
                          companies: widget.filters.available,
                          dense: true,
                          labelled: false,
                        ),
                      if (supplier.companyIds.length > 3)
                        Text(
                          '+${supplier.companyIds.length - 3}',
                          style: context.type.bodySmall?.copyWith(fontSize: TypeStep.zero),
                        ),
                    ],
                  )
                : null,
            goesOn: true,
            onTap: () => _open(supplier),
          );
        },
      ),
    );
  }
}

/// Suppliers one under another, each with two bars that begin at the middle: what was ordered grows to where the reader
/// begins, what is owed to where they end, both on one scale. The figures stand in the rows; a press opens the supplier.
class _BothSides extends StatelessWidget {
  const _BothSides(this.suppliers, {required this.hasOwed, required this.onOpen});

  final List<SupplierRow> suppliers;
  final bool hasOwed;
  final void Function(SupplierRow supplier) onOpen;

  static double _of(Metric metric) =>
      metric.isAvailable ? math.max(0, double.tryParse('${metric.decimal}') ?? 0) : 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final most = suppliers.fold<double>(
      0,
      (most, one) => [most, _of(one.committed), if (hasOwed) _of(one.openPayable)].reduce(math.max),
    );
    if (most == 0) return const SizedBox.shrink();
    String said(Metric metric) =>
        '${formats.money(metric.decimal, decimals: metric.displayDecimals ?? 3)} ${metric.currency}';

    Widget bar(double value, HueStep hue, {required bool isFirst}) => Align(
      alignment: isFirst && hasOwed
          ? AlignmentDirectional.centerEnd
          : AlignmentDirectional.centerStart,
      child: Once(
        builder: (context, far) => FractionallySizedBox(
          widthFactor: (value / most * far).clamp(0.012, 1),
          child: Container(
            height: Space.four,
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: isFirst && hasOwed
                    ? AlignmentDirectional.centerEnd
                    : AlignmentDirectional.centerStart,
                end: isFirst && hasOwed
                    ? AlignmentDirectional.centerStart
                    : AlignmentDirectional.centerEnd,
                colors: [hue.deep, hue.hue],
              ),
              borderRadius: BorderRadiusDirectional.horizontal(
                start: isFirst ? const Radius.circular(Corner.mark) : Radius.zero,
                end: isFirst && hasOwed ? Radius.zero : const Radius.circular(Corner.mark),
              ),
            ),
          ),
        ),
      ),
    );

    return Semantics(
      container: true,
      label: strings('suppliers.boughtAndOwed'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in suppliers)
            Semantics(
              button: true,
              label:
                  '${one.name}, ${strings('suppliers.ordered')} ${said(one.committed)}'
                  '${hasOwed && one.openPayable.isAvailable ? ', ${strings('suppliers.owed')} ${said(one.openPayable)}' : ''}',
              excludeSemantics: true,
              onTap: () => onOpen(one),
              child: RowTouch(
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                onTap: () => onOpen(one),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    NameText(
                      one.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      textAlign: hasOwed ? TextAlign.center : null,
                      style: context.type.bodySmall,
                    ),
                    Row(
                      children: [
                        Expanded(child: bar(_of(one.committed), context.hues.amber, isFirst: true)),
                        if (hasOwed) ...[
                          Container(width: 2, height: Space.five, color: context.shades.line),
                          Expanded(
                            child: bar(_of(one.openPayable), context.hues.coral, isFirst: false),
                          ),
                        ],
                      ],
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

/// One supplier: what the business owes them beside what they still have to bring, as two pillars on one line; what is
/// asked of them grips into it with their number. Then how old what is owed is, the period, and the papers.
class SupplierDetailScreen extends StatelessWidget {
  const SupplierDetailScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.title,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The counterparty identity, `"<connectionId>:<odooId>"` — not a number. See
  /// `SupplierRow.id`.
  final String id;
  final String title;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return OwnPage(
      auth: auth,
      page: 'supplier',
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(title),
          actions: [
            AskAboutButton(
              auth: auth,
              filters: filters,
              subject: AskSubject(kind: AskSubject.supplier, id: id, label: title),
              compact: true,
            ),
          ],
        ),
        body: AsyncView<Map<String, dynamic>>(
          skeleton: const PageShape(hasDrawing: true),
          load: () => auth.records.supplier(id, filters.query),
          builder: (context, data, state) => data.isEmpty
              ? StateBlock(state: LoadState.empty, body: strings('suppliers.empty'))
              : _Supplier(auth: auth, filters: filters, data: data),
        ),
      ),
    );
  }
}

Map<String, dynamic> _mapOf(Object? value) =>
    value is Map ? value.cast<String, dynamic>() : const {};

bool _isSome(Metric metric) => metric.isAvailable && !(metric.decimal?.isZero ?? true);

class _Supplier extends StatelessWidget {
  const _Supplier({required this.auth, required this.filters, required this.data});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, dynamic> data;

  static const _ages = [
    'current',
    'overdue_1_30',
    'overdue_31_60',
    'overdue_61_90',
    'overdue_90_plus',
  ];

  @override
  Widget build(BuildContext context) {
    final open = _mapOf(data['open_commitments']);
    final awaited = open['orders_awaiting_receipt'] as int? ?? 0;

    return PageBody(
      hasSides: true,
      pieces: [
        Sides([
          if (awaited == 0)
            _lead(context, open, null)
          else if (Gripping.isFor(context))
            Gripping(
              above: (grip) => _lead(context, open, grip),
              below: (grip) => _awaited(context, awaited, grip),
            )
          else ...[
            _lead(context, open, null),
            _awaited(context, awaited, null),
          ],
          ?_owed(context, open),
          Aside(_period(context)),
          Aside(_toDate(context)),
          Aside(_Papers(auth: auth, filters: filters, data: data)),
          _facts(context),
        ]),
      ],
    );
  }

  Widget _lead(BuildContext context, Map<String, dynamic> open, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final chips = companyHeaderChips(filters, data);
    final owed = Metric.from(data['open_payable']);
    final last = _mapOf(data['lifetime'])['last_order_at'] as String?;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('suppliers.betweenUs'),
      about: formats.facts([data['city'] as String?, data['country_name'] as String?]),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (chips.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.three),
                  child: Wrap(spacing: Space.two, runSpacing: Space.one, children: chips),
                ),
              _TwoPillars([
                (strings('suppliers.owedNow'), owed, context.hues.coral),
                (
                  strings('suppliers.dueHere'),
                  Metric.from(open['awaiting_receipt']),
                  context.hues.amber,
                ),
              ]),
              const SizedBox(height: Space.two),
              AboveGrip(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (last != null)
                      Text(
                        '${strings('suppliers.lastOrder')}: ${isolated(formats.dayInList(last))}',
                        style: quiet,
                      ),
                    // Each of the two that cannot be told says why; where both say the same it is said once.
                    for (final why in {
                      ?whyUnknown(strings, owed),
                      if (open.isNotEmpty)
                        ?whyUnknown(strings, Metric.from(open['awaiting_receipt'])),
                    })
                      ProseText(why, style: quiet),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  /// The orders whose goods are not all here, and the number to ask about them. It is copied: nothing calls or writes.
  Widget _awaited(BuildContext context, int orders, Cuts? grip) {
    final strings = Strings.of(context);
    final (reach, says) = switch ((data['phone'], data['email'])) {
      (final String phone, _) when phone.isNotEmpty => (phone, 'suppliers.copyPhone'),
      (_, final String email) when email.isNotEmpty => (email, 'suppliers.copyEmail'),
      _ => (null, ''),
    };

    return Tile(
      rank: reach == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('purchases.toCome'))),
            Text(strings.plural('purchases.counted', orders), style: context.type.headlineMedium),
            if (reach != null)
              Wrap(
                spacing: Space.three,
                runSpacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Act(
                    strings(says),
                    kind: ActKind.main,
                    sign: Signs.copy,
                    onPressed: () async {
                      await Clipboard.setData(ClipboardData(text: reach));
                      if (context.mounted) toast(context, strings('app.copied'));
                    },
                  ),
                  Text(
                    reach,
                    textDirection: TextDirection.ltr,
                    style: context.type.titleSmall?.copyWith(fontFeatures: tabular),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// How old what is owed is, and what will be owed next: the goods that came and were not billed yet.
  Widget? _owed(BuildContext context, Map<String, dynamic> open) {
    final strings = Strings.of(context);
    final aging = _mapOf(data['aging']);
    final held = [
      for (final key in _ages)
        if (aging[key] != null)
          if (Metric.from(aging[key]) case final metric when !(metric.decimal?.isZero ?? false))
            (key, metric),
    ];
    final toBill = Metric.from(open['awaiting_bill']);
    final orders = open['orders_awaiting_bill'] as int? ?? 0;
    if (held.isEmpty && open.isEmpty) return null;
    final known = held.where((one) => one.$2.isAvailable).firstOrNull?.$2;
    final why = {for (final (_, metric) in held) ?whyUnknown(strings, metric)};

    return Tile(
      title: held.isEmpty ? null : strings('suppliers.aging'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (held.isNotEmpty)
              Parts(
                [
                  for (final (key, metric) in held)
                    (
                      strings('aging.$key'),
                      metric.isAvailable ? metric.decimal : null,
                      switch (key) {
                        'current' => context.hues.mute.hue,
                        'overdue_1_30' => context.hues.amber.hue,
                        _ => context.hues.coral.hue,
                      },
                    ),
                ],
                says: strings('suppliers.aging'),
                measure: Measure(currency: known?.currency, decimals: known?.displayDecimals ?? 3),
              ),
            for (final one in why)
              ProseText(one, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
            if (open.isNotEmpty)
              EntryRow(
                name: strings('suppliers.awaitingBill'),
                about: switch (whyUnknown(strings, toBill)) {
                  final said? when !why.contains(said) =>
                    '${strings.plural('purchases.counted', orders)}. $said',
                  _ => strings.plural('purchases.counted', orders),
                },
                figure: Figure(toBill, style: EntryRow.figureStyle(context)),
              ),
          ],
        ),
      ),
    );
  }

  /// What was ordered, billed and paid in the days chosen, on one scale.
  Widget _period(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final window = _mapOf(data['window']);
    final range = _mapOf(window['range']);
    final each = [
      (strings('suppliers.did.ordered'), Metric.from(window['committed'])),
      (strings('suppliers.did.billed'), Metric.from(window['billed'])),
      (strings('suppliers.did.paid'), Metric.from(window['paid'])),
    ];
    final known = each.map((one) => one.$2).where((one) => one.isAvailable).firstOrNull;

    return Tile(
      title: strings('suppliers.inPeriod'),
      about: formats.range(range['start'] as String?, range['end'] as String?),
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.amber,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (each.every((one) => one.$2.isAvailable && !_isSome(one.$2)))
                Blank(title: strings('metric.noData'), room: Room.row)
              else if (known != null)
                Bars(
                  [
                    for (final (name, metric) in each)
                      if (metric.isAvailable) Bar(name, metric.decimal),
                  ],
                  measure: Measure(
                    currency: known.currency,
                    decimals: known.displayDecimals ?? 3,
                  ),
                ),
              for (final (name, metric) in each)
                if (!metric.isAvailable)
                  EntryRow(
                    name: name,
                    about: whyUnknown(strings, metric),
                    figure: Figure(metric, style: EntryRow.figureStyle(context)),
                  ),
            ],
          ),
        ),
      ),
    );
  }

  static DateTime? _day(Object? iso) => iso is String ? DateTime.tryParse(iso)?.toUtc() : null;

  /// All that was ordered since the first order, with the days of the orders that are known here.
  Widget _toDate(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final lifetime = _mapOf(data['lifetime']);
    final from = _day(lifetime['first_order_at']);
    final to = Formats.toBusiness(DateTime.now());

    return Tile(
      block: (hues) => hues.amber,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(
              strings('suppliers.toDate'),
              about: strings.plural('purchases.counted', lifetime['orders'] as int? ?? 0),
            ),
            Figure(Metric.from(lifetime['committed']), size: FigureSize.high),
            if (whyUnknown(strings, Metric.from(lifetime['committed'])) case final why?)
              ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
            if (from != null && to.isAfter(from))
              LifeLine(
                from: from,
                to: to,
                on: to,
                happened: {
                  from,
                  ?_day(lifetime['last_order_at']),
                  for (final row in _rowsOf(data['recent_orders'])) ?_day(row['date']),
                }.toList(),
                starts:
                    '${strings('suppliers.firstOrder')}\n${formats.date(lifetime['first_order_at'] as String?)}',
                ends: strings('customers.now'),
              ),
            ProseText(
              strings('suppliers.orderedIs'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ],
        ),
      ),
    );
  }

  Widget _facts(BuildContext context) {
    final strings = Strings.of(context);
    final contacts = data['contacts'] as int? ?? 0;
    final facts = <(String, String?)>[
      (strings('suppliers.phone'), data['phone'] as String?),
      (strings('suppliers.email'), data['email'] as String?),
      (strings('suppliers.vat'), data['vat'] as String?),
      // Only worth a line when there is more than the head contact: "1" tells a reader
      // nothing they did not already assume.
      (strings('suppliers.contacts'), contacts > 1 ? '$contacts' : null),
    ].where((fact) => fact.$2 != null && fact.$2!.isNotEmpty).toList();
    if (facts.isEmpty) return const SizedBox.shrink();

    return Tile(
      title: strings('details.title'),
      child: Pairs([
        for (final (label, value) in facts)
          (label, Text(breakable(value!), textDirection: directionOf(value))),
      ]),
    );
  }
}

List<Map<String, dynamic>> _rowsOf(Object? rows) => [
  for (final row in (rows as List? ?? const []).whereType<Map>()) row.cast<String, dynamic>(),
];

/// Two amounts that face each other, each on its own pillar and both on one scale: the higher one is as high as the
/// drawing.
class _TwoPillars extends StatelessWidget {
  const _TwoPillars(this.each);

  static const _high = 116.0;

  final List<(String, Metric, HueStep)> each;

  static double _of(Metric metric) =>
      metric.isAvailable ? math.max(0, double.tryParse('${metric.decimal}') ?? 0) : 0;

  @override
  Widget build(BuildContext context) {
    final most = each.fold<double>(0, (most, one) => math.max(most, _of(one.$2)));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.two,
            children: [
              for (final (name, metric, hue) in each)
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        name,
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                      const SizedBox(height: Space.one),
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        alignment: AlignmentDirectional.centerStart,
                        child: Figure(metric, size: FigureSize.head),
                      ),
                      const SizedBox(height: Space.two),
                      if (most > 0)
                        ExcludeSemantics(
                          child: Once(
                            builder: (context, far) => Container(
                              height: math.max(3, _of(metric) / most * _high * far),
                              decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                  colors: [hue.lit, hue.hue, hue.deep],
                                ),
                                borderRadius: const BorderRadius.vertical(
                                  top: Radius.circular(Corner.inner),
                                ),
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        ),
        Container(height: 2, color: context.shades.text3),
      ],
    );
  }
}

/// The orders, the bills and the payments, one kind at a time. Each row carries its own currency code: the figures
/// above are converted to one reporting currency and these are not, so a 1.3M dirham bill sitting under a 640K dinar
/// total has to say which is which.
class _Papers extends StatefulWidget {
  const _Papers({required this.auth, required this.filters, required this.data});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, dynamic> data;

  @override
  State<_Papers> createState() => _PapersState();
}

class _PapersState extends State<_Papers> {
  var _shown = 'orders';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final data = widget.data;
    final today = Formats.apiDate(DateTime.now());
    final rows = _rowsOf(data['recent_$_shown']);

    /// What is said of a paper beside its day: only what is not the usual course.
    String? says(Map<String, dynamic> row) => switch (_shown) {
      'orders' => formats.facts([
        formats.dayInList(row['date'] as String?),
        if (row['receipt_status'] case 'partial' || 'pending')
          amidLine(strings('purchases.receipt.${row['receipt_status']}')),
      ]),
      'bills' => switch (row['due_date']) {
        final String due when !(Decimal.tryParse('${row['amount_residual']}')?.isZero ?? true) =>
          // The day it was billed first, as every other paper; then until when it is to be paid.
          formats.facts([
            formats.dayInList(row['invoice_date'] as String?),
            switch (strings(due.compareTo(today) < 0 ? 'customers.lateSince' : 'customers.dueOn', {
              'date': formats.dayInList(due),
            })) {
              final said => row['invoice_date'] == null ? said : amidLine(said),
            },
          ]),
        _ => formats.dayInList(row['invoice_date'] as String?),
      },
      _ => formats.dayInList(row['date'] as String?),
    };
    Widget? opened(Map<String, dynamic> row) => row['id'] is! int
        ? null
        : switch (_shown) {
            'orders' => PurchaseOrderDetailScreen(
              auth: widget.auth,
              id: row['id'] as int,
              title: '${row['number'] ?? ''}',
              // Only so the header knows whether a company label earns its place.
              filters: widget.filters,
            ),
            'bills' => RecordDetailScreen.invoice(
              auth: widget.auth,
              id: row['id'] as int,
              title: '${row['number'] ?? ''}',
              filters: widget.filters,
            ),
            _ => null,
          };

    return Tile(
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Semantics(
              container: true,
              label: strings('suppliers.papers'),
              child: Segments<String>(
                isWide: true,
                choices: [
                  ('orders', strings('nav.orders')),
                  ('bills', strings('suppliers.bills')),
                  if (data['payables_unavailable_reason'] == null)
                    ('payments', strings('suppliers.recentPayments')),
                ],
                chosen: _shown,
                onChoose: (value) => setState(() => _shown = value),
              ),
            ),
            if (rows.isEmpty) Blank(title: strings('suppliers.noDocuments'), room: Room.row),
            for (final row in rows)
              EntryRow(
                name: '${row[_shown == 'payments' ? 'reference' : 'number'] ?? ''}',
                about: says(row),
                figure: Digits(
                  Decimal.tryParse('${row[_shown == 'payments' ? 'amount' : 'amount_total']}'),
                  currency: row['currency'] as String?,
                  decimals: moneyDecimals([row['currency_decimals']]),
                  style: EntryRow.figureStyle(context),
                  mayFold: true,
                ),
                goesOn: opened(row) != null,
                onTap: opened(row) == null ? null : () => openPage(context, opened(row)!),
              ),
          ],
        ),
      ),
    );
  }
}
