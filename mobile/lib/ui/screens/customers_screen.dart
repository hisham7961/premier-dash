/// Customers: the directory and one customer in full.
///
/// A customer here is a commercial partner, so a hospital kept in Odoo as a purchasing
/// office plus three delivery addresses is one entry, named after the office. The id carried
/// between these two screens is the Odoo commercial partner id, not a local key, because the
/// same customer must be one record whichever of the companies it traded with.
///
/// Revenue and the open balance arrive as metrics, not numbers. A customer who buys in
/// dirhams from one company and dinars from another has no total on a day with no rate on
/// file, and the row says so rather than showing a figure that is not true.
///
/// The second view is the segmentation, which deliberately does NOT follow the page filter:
/// a segment describes the customer, and "who are my champions" should not change meaning
/// because somebody narrowed the screen to last week. It is a view of this screen rather
/// than a module of its own, because it answers a question about the same list.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart' show Clipboard, ClipboardData;

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/metric.dart';
import '../../models/papers.dart' show amidLine;
import '../../models/records.dart' hide Page;
import '../../models/segmentation.dart';
import '../../models/ask_about.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/customer/customer_products_panel.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/standing.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'record_detail_screens.dart';
import 'record_news.dart';

class CustomersScreen extends StatefulWidget {
  const CustomersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends State<CustomersScreen> {
  final _list = GlobalKey<PagedListState<CustomerRow>>();
  final _segments = GlobalKey<AsyncViewState<Segmentation>>();
  final _search = TextEditingController();

  String _term = '';
  String _view = 'list';

  /// Which customers the list is about. Every customer the mirror holds by default — not
  /// only those who ordered in the selected period.
  static const _customerViews = [
    'all',
    'active',
    'with_orders',
    'with_invoices',
    'outstanding',
    'dormant',
    'suppliers',
  ];
  String _customerView = 'all';

  /// What they are measured by: what they bought in the period, or what they owe today. It sets the size of the bodies,
  /// the order of the rows and the figure a row leads with, all three at once.
  bool _byBalance = false;
  String? _chosen;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    _search.dispose();
    super.dispose();
  }

  void _reload() => _list.currentState?.refresh();

  void _onSearch(String value) {
    final term = value.trim();
    if (term == _term) return;
    setState(() => _term = term);
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PopScope(
      // The way back leads from the segments to the customers first: they are two sides of one page.
      canPop: _view == 'list',
      onPopInvokedWithResult: (left, _) => left ? null : setState(() => _view = 'list'),
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('customers.title')),
          actions: [
            if (_view == 'list')
              FilterButton(filters: widget.filters)
            else
              // Whatever came of the segments, nothing at all among it, the list is one press away.
              IconButton(
                icon: const Icon(Signs.people),
                tooltip: strings('segments.viewList'),
                onPressed: () => setState(() => _view = 'list'),
              ),
          ],
        ),
        body: _view == 'segments' ? _segmentsView(context) : _listView(context),
      ),
    );
  }

  /// The other side of this page: who the customers are, or what kinds of customer there are. Two choices need no sheet;
  /// the one that is not shown stands at the foot of the black piece.
  Widget _otherSide(BuildContext context) {
    final strings = Strings.of(context);
    final other = _view == 'list' ? 'segments' : 'list';

    return WordLink.on(
      strings(other == 'segments' ? 'segments.viewSegments' : 'segments.viewList'),
      sign: other == 'segments' ? Signs.layers : null,
      onPressed: () => setState(() => _view = other),
    );
  }

  /// Which customers the register is about. Seven of them, each with the server's own sentence for what it
  /// leaves out: the sentence belongs beside the choice it describes, not on a line of the page under a row of
  /// chips that said the same words with no explanation at all.
  Widget _whichPick(BuildContext context) {
    final strings = Strings.of(context);

    return ScopePick(
      label: strings('customers.title'),
      value: strings('customers.view.$_customerView'),
      sign: Signs.filter,
      onTap: () => openSheet<void>(
        context,
        title: strings('customers.title'),
        fits: true,
        builder: (sheet) => Choices<String>(
          choices: [
            for (final view in _customerViews)
              (view, strings('customers.view.$view'), strings('customers.viewNote.$view')),
          ],
          chosen: _customerView,
          onChoose: (value) {
            Navigator.of(sheet).pop();
            if (value == _customerView) return;
            setState(() => _customerView = value);
            _reload();
          },
        ),
      ),
    );
  }

  Widget _segmentsView(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return AsyncView<Segmentation>(
      key: _segments,
      load: () => widget.auth.records.customerSegments({
        if (widget.filters.query['company_id'] != null)
          'company_id': widget.filters.query['company_id'],
      }),
      builder: (context, segmentation, state) {
        if (!segmentation.isAvailable) {
          return StateBlock(state: LoadState.empty, body: strings('segments.notPermitted'));
        }

        if (segmentation.coverage.withOrders == 0) {
          return StateBlock(state: LoadState.empty, body: strings('segments.empty'));
        }

        // Whoever may be lost comes first: they are the ones a call can still bring back.
        final here = segmentation.segments.where((row) => row.customers > 0);
        final chosen =
            here.where((row) => row.id == _chosen).firstOrNull ??
            here.where((row) => SegmentBars.mayBeLost.contains(row.id)).firstOrNull ??
            here.firstOrNull;
        final coverage = segmentation.coverage;

        Widget lead(Cuts? grip) => LeadTile(
          name: strings('segments.distribution'),
          about: strings('segments.coverage', {
            'scored': formats.count(coverage.scored),
            'withOrders': formats.count(coverage.withOrders),
          }),
          metric: Metric(state: MetricState.ok, raw: coverage.scored),
          kind: MetricKind.count,
          matter: (hues) => hues.orchid,
          grip: grip,
          drawing: SegmentBars(
            segmentation: segmentation,
            chosen: chosen?.id,
            onChoose: (value) => setState(() => _chosen = value),
          ),
          foot: _otherSide(context),
        );
        Widget named(Cuts? grip) => _OneSegment(row: chosen!, coverage: coverage, grip: grip);

        return PageBody(
          pieces: [
            Sides([
              if (chosen == null)
                lead(null)
              else if (Gripping.isFor(context))
                Gripping(above: lead, below: named)
              else
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [lead(null), named(null)],
                ),
              if (chosen != null)
                Aside(
                  RowPanel(
                    title: strings('segments.inSegment', {'segment': chosen.labelText(arabic)}),
                    children: [
                      for (final member in segmentation.inSegment(chosen.id))
                        EntryRow(
                          name: member.name ?? '—',
                          // The two measurements behind the first two scores. The scores themselves are not repeated
                          // here: three bare digits need a legend, and the figures they came from do not.
                          about: member.daysSinceOrder == 0
                              ? strings('segments.orderedToday')
                              : strings.plural('segments.daysAgo', member.daysSinceOrder, {
                                  'count': formats.count(member.daysSinceOrder),
                                }),
                          under: strings.plural('customers.ordersCount', member.orders, {
                            'count': formats.count(member.orders),
                          }),
                          figure: MoneyText(
                            member.revenue,
                            currency: member.currency,
                            decimals: moneyDecimals([member.currencyDecimals]),
                            style: EntryRow.figureStyle(context),
                          ),
                          goesOn: true,
                          onTap: () => openPage(
                            context,
                            CustomerDetailScreen(
                              auth: widget.auth,
                              filters: widget.filters,
                              id: member.id,
                              title: member.name ?? '',
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              Aside(
                Tile(
                  padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
                  child: SegmentRulesPanel(segmentation: segmentation),
                ),
              ),
            ]),
          ],
        );
      },
    );
  }

  /// How many customers the view holds, and whom most of the revenue comes from: the first page of the register is the
  /// largest of them, for it is ordered by revenue, and each lies there as large as its own.
  Widget _lead(BuildContext context, List<CustomerRow> rows, int total, Cuts? grip) {
    final strings = Strings.of(context);
    final (from, to) = widget.filters.window();
    final canSeeBalances = widget.auth.user?.can('finance.view_receivables') ?? false;
    final drawn = [
      for (final one in rows.take(12))
        if (_measured(one).isAvailable && double.parse('${_measured(one).decimal}') > 0) one,
    ];
    final first = drawn.firstOrNull == null ? null : _measured(drawn.first);

    return LeadTile(
      name: strings('customers.view.$_customerView'),
      about: Formats(strings.locale.languageCode).range('$from', '$to'),
      metric: Metric(state: MetricState.ok, raw: total),
      kind: MetricKind.count,
      matter: _byBalance ? (hues) => hues.coral : (hues) => hues.orchid,
      grip: grip,
      drawing: !canSeeBalances && drawn.length < 3
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (canSeeBalances)
                  Segments<bool>(
                    isWide: true,
                    choices: [
                      (false, strings('customers.bought')),
                      (true, strings('customers.owe')),
                    ],
                    chosen: _byBalance,
                    onChoose: (value) {
                      if (value == _byBalance) return;
                      setState(() => _byBalance = value);
                      _reload();
                    },
                  ),
                if (drawn.length >= 3)
                  Bodies(
                    [
                      for (final one in drawn)
                        Body(one.name, _measured(one).decimal!, onOpen: () => _openCustomer(one)),
                    ],
                    says: strings(_byBalance ? 'customers.owing' : 'customers.bodies', {
                      'n': drawn.length,
                    }),
                    measure: Measure(currency: first!.currency, decimals: first.displayDecimals),
                    high: MediaQuery.sizeOf(context).width >= Sides.window ? 300 : 140,
                  ),
              ],
            ),
      foot: _otherSide(context),
    );
  }

  Metric _measured(CustomerRow customer) => _byBalance ? customer.openBalance : customer.revenue;

  Future<void> _openCustomer(CustomerRow customer) => openPage(
    context,
    CustomerDetailScreen(
      auth: widget.auth,
      filters: widget.filters,
      id: customer.id,
      title: customer.name,
    ),
  );

  Widget _listView(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final canSeeBalances = widget.auth.user?.can('finance.view_receivables') ?? false;

    return PagedList<CustomerRow>(
      key: _list,
      emptyText: strings('customers.empty'),
      counts: (context, total) => strings.plural('customers.counted', total),
      // Finding one of them is what most readers come for: the field stands open over the picks. What the chosen view
      // leaves out is said under them as long as it leaves anything out.
      find: FindField(controller: _search, says: strings('customers.find'), onSubmitted: _onSearch),
      picks: [_whichPick(context)],
      note: _customerView == 'all' ? null : strings('customers.viewNote.$_customerView'),
      order: strings(_byBalance ? 'customers.byBalance' : 'customers.byRevenue'),
      lead: _lead,
      // The way to the segments stands in it, for a view without anybody as well.
      leadStands: true,
      fetch: (page) => widget.auth.records.customers({
        'page': page,
        'per_page': 25,
        'sort': _byBalance ? 'balance' : 'revenue',
        'direction': 'desc',
        'view': _customerView,
        if (_term.isNotEmpty) 'search': _term,
        ...widget.filters.query,
      }),
      // The name and the figure the rows are ordered by; under them where they are, how many orders they placed, and
      // the other of the two figures. Who owes nothing has no word about it.
      itemBuilder: (context, customer) {
        final other = _byBalance ? customer.revenue : customer.openBalance;
        final isSaid = canSeeBalances && other.isAvailable && double.parse('${other.decimal}') != 0;

        // No letter before the name: a company of three words keeps its line for it.
        return EntryRow(
          name: customer.name,
          about: formats.facts([
            ?customer.place(formats),
            strings.plural('customers.ordersCount', customer.orders, {
              'count': formats.count(customer.orders),
            }),
          ]),
          figure: Figure(_measured(customer), style: EntryRow.figureStyle(context)),
          under: isSaid
              ? strings(
                  _byBalance
                      ? 'customers.boughtFor'
                      // More was paid than is owed: that is theirs, and not a debt with a minus before it.
                      : other.decimal!.negative
                      ? 'customers.inCredit'
                      : 'customers.owes',
                  {
                    'amount': formats.money(
                      !_byBalance && other.decimal!.negative ? -other.decimal! : other.decimal,
                      decimals: other.displayDecimals ?? 3,
                    ),
                  },
                )
              // Nothing owed has no word; what nobody can say has one, or the two would read alike.
              : canSeeBalances && !_byBalance && !other.isAvailable
              ? '${strings('customers.openBalance')}: ${amidLine(strings('metric.unavailable'))}'
              : null,
          goesOn: true,
          onTap: () => _openCustomer(customer),
        );
      },
    );
  }
}

/// The segment that is open: what it means and what its customers ordered, on the colour its dots have over it.
class _OneSegment extends StatelessWidget {
  const _OneSegment({required this.row, required this.coverage, this.grip});

  final SegmentTotal row;
  final SegmentCoverage coverage;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      block: SegmentBars.hueOf(row.id),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(row.labelText(strings.isArabic))),
            Text(row.descriptionText(strings.isArabic), style: context.type.bodyMedium),
            NameAndFigure(
              least: 120,
              way: Directionality.of(context),
              children: [
                Text(strings('segments.revenue'), style: context.type.bodySmall),
                MoneyText(
                  row.revenue,
                  currency: coverage.currency,
                  decimals: moneyDecimals([coverage.currencyDecimals]),
                  style: context.type.titleLarge,
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// One customer: what they owe over its ages with what has been late for longest beside it, then all they ever ordered
/// along its days, then their papers, where they stand and how they pay. The segment and the settlement history both print their own working, so
/// neither is a verdict the reader has to take on faith.
///
/// Note ٣ added two things to this screen, and the first of them was already built.
///
/// **A row opens its document.** "بدي إذا ضغطت يظهرلي الفاتورة نفسها أو الطلب": the order and
/// invoice screens exist, with their lines, their units and their currencies, and the rows here
/// were simply inert — `_Documents` drew a number, a date and an amount and took no tap. So the
/// fix is a tap handler and not a screen, which is the same thing it turned out to be on the web.
/// Payments stay inert deliberately: the owner said so in the same breath — "المدفوعات لا مشكلة" —
/// and a payment is reached from the payments list, which is where a reader who wants one goes.
///
/// **A fourth view, of products.** [CustomerProductsPanel], beside the documents.
class CustomerDetailScreen extends StatelessWidget {
  const CustomerDetailScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.title,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The counterparty identity, `"<connectionId>:<odooId>"` — not a number. See
  /// `CustomerRow.id`.
  final String id;
  final String title;

  static const _agingKeys = [
    'current',
    'overdue_1_30',
    'overdue_31_60',
    'overdue_61_90',
    'overdue_90_plus',
  ];

  /// Opens the document a row stands for, or nothing at all.
  ///
  /// Null, and so a row that does not look tappable and is not, where the page of that document is not
  /// this reader's. This screen opens to somebody who may read neither orders nor invoices.
  ///
  /// A row whose `id` is missing is not opened either. The server sends one on every row; a tap
  /// that pushed a screen for record 0 would ask for a document that is not this customer's.
  void Function(Map<String, dynamic> row)? _opener(BuildContext context, RecordKind kind) {
    if (!auth.opensPage(kind.name)) return null;

    return (row) {
      final recordId = row['id'];
      if (recordId is! int) return;

      openPage(
        context,
        kind == RecordKind.invoice
            ? RecordDetailScreen.invoice(
                auth: auth,
                id: recordId,
                title: '${row['number'] ?? ''}',
                filters: filters,
              )
            : RecordDetailScreen.order(
                auth: auth,
                id: recordId,
                title: '${row['number'] ?? ''}',
                filters: filters,
              ),
      );
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return OwnPage(
      auth: auth,
      page: 'customer',
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(title),
          actions: [
            AskAboutButton(
              auth: auth,
              filters: filters,
              subject: AskSubject(kind: AskSubject.customer, id: id, label: title),
              compact: true,
            ),
          ],
        ),
        body: AsyncView<Map<String, dynamic>>(
          load: () => auth.records.customer(id, filters.query),
          builder: (context, data, state) {
            if (data.isEmpty) {
              return StateBlock(state: LoadState.empty, body: strings('customers.empty'));
            }

            final lifetime = mapOf(data['lifetime']);
            final window = mapOf(data['window']);
            final formats = Formats(Localizations.localeOf(context).languageCode);
            final range = mapOf(window['range']);
            final balance = Metric.from(data['open_balance']);
            final ages = [
              for (final key in _agingKeys)
                if (mapOf(data['aging'])[key] case final Object age) (key, Metric.from(age)),
            ];
            // The oldest age in which anything is still open, the last of them being the longest ago.
            final late = ages
                .where((one) => one.$1 != 'current' && !(one.$2.decimal?.isZero ?? true))
                .lastOrNull;

            Widget owed(Cuts? grip) => LeadTile(
              name: strings('customers.openBalance'),
              about: formats.facts([data['city'] as String?, data['country_name'] as String?]),
              metric: balance,
              matter: (hues) => hues.coral,
              grip: grip,
              drawing: _AgeParts(ages: ages),
            );
            Widget ordered(Cuts? grip, {bool leads = false}) =>
                _Ordered(data: data, lifetime: lifetime, grip: grip, leads: leads);
            Widget overdue(Cuts? grip) =>
                _Overdue(age: late!.$1, metric: late.$2, data: data, grip: grip);

            return PageBody(
              pieces: [
                Sides([
                  if (!balance.isAvailable)
                    ordered(null, leads: true)
                  else if (Gripping.isFor(context))
                    Gripping(above: owed, below: late == null ? ordered : overdue)
                  else
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [owed(null), late == null ? ordered(null) : overdue(null)],
                    ),
                  if (balance.isAvailable && late != null) ordered(null),
                  if (!balance.isAvailable) _NotKnown(balance: balance, ages: ages),
                  Aside(
                    RowPanel(
                      foot: Text(
                        formats.range(range['start'] as String?, range['end'] as String?) ?? '',
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                      children: [
                        for (final (name, answer) in [
                          ('customers.periodRevenue', window['revenue']),
                          ('customers.periodInvoiced', window['invoiced']),
                          ('customers.periodCollected', window['collected']),
                        ])
                          if (Metric.from(answer) case final Metric metric)
                            EntryRow(
                              name: strings(name),
                              about: whyUnknown(strings, metric),
                              figure: Figure(metric),
                            ),
                      ],
                    ),
                  ),
                  _Papers(data: data, auth: auth, filters: filters, id: id, opener: _opener),
                  if (data['segment'] != null)
                    Aside(SegmentCard(body: (data['segment'] as Map).cast<String, dynamic>())),
                  if (data['payment_behaviour'] != null)
                    Aside(
                      PaymentCard(
                        body: (data['payment_behaviour'] as Map).cast<String, dynamic>(),
                        rangeNote: strings('payment.rangeNote'),
                      ),
                    ),
                  Aside(_Facts(data: data, lifetime: lifetime)),
                ]),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// What is owed where the whole of it is not known, or not for this reader: why, and the ages that are known.
class _NotKnown extends StatelessWidget {
  const _NotKnown({required this.balance, required this.ages});

  final Metric balance;
  final List<(String, Metric)> ages;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          EntryRow(
            name: strings('customers.openBalance'),
            about: whyUnknown(strings, balance),
            figure: Figure(balance, style: EntryRow.figureStyle(context)),
          ),
          if (ages.isNotEmpty) _AgeParts(ages: ages),
        ],
      ),
    );
  }
}

/// What is still open, by how long it has been due: one bar, and under it only the ages that hold something.
class _AgeParts extends StatelessWidget {
  const _AgeParts({required this.ages});

  final List<(String, Metric)> ages;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hues = context.hues;
    final held = [
      for (final one in ages)
        if (!(one.$2.decimal?.isZero ?? false)) one,
    ];
    final known = held.where((one) => one.$2.isAvailable).firstOrNull?.$2;
    if (held.isEmpty) return const SizedBox.shrink();

    return Parts(
      [
        for (final (key, metric) in held)
          (
            strings.or('aging.$key', key),
            metric.isAvailable ? metric.decimal : null,
            switch (key) {
              'current' => hues.mute.hue,
              'overdue_1_30' => hues.amber.hue,
              _ => hues.coral.hue,
            },
          ),
      ],
      says: strings('customers.aging'),
      measure: Measure(currency: known?.currency, decimals: known?.displayDecimals ?? 3),
    );
  }
}

/// What has been late for longest: how many invoices, and how to reach whoever owes them.
class _Overdue extends StatelessWidget {
  const _Overdue({required this.age, required this.metric, required this.data, this.grip});

  final String age;
  final Metric metric;
  final Map<String, dynamic> data;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (reach, says) = switch ((data['phone'], data['email'])) {
      (final String phone, _) when phone.isNotEmpty => (phone, 'customers.copyPhone'),
      (_, final String email) when email.isNotEmpty => (email, 'customers.copyEmail'),
      _ => (null, ''),
    };
    final count = (metric.meta['records'] as num?)?.toInt();

    return Tile(
      // On the signal where there is something to be done about it, else in the colour of what is late.
      rank: reach == null ? Rank.usual : Rank.signal,
      block: reach == null ? (hues) => hues.coral : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings('kpi.overdue'), about: strings.or('aging.$age', age)),
            ),
            if (count == null)
              Figure(metric, size: FigureSize.high)
            else
              Text(strings.plural('invoices.counted', count), style: context.type.headlineMedium),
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
}

/// All they ever ordered, along the days from the first order to today, with a bead for each order that is known here:
/// how long they have been here, and how long it is since they last bought.
class _Ordered extends StatelessWidget {
  const _Ordered({required this.data, required this.lifetime, this.grip, this.leads = false});

  final Map<String, dynamic> data;
  final Map<String, dynamic> lifetime;
  final Cuts? grip;

  /// The balance is not for this reader: this is the answer then.
  final bool leads;

  static DateTime? _day(Object? iso) => iso is String ? DateTime.tryParse(iso)?.toUtc() : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final orders = lifetime['orders'] as int? ?? 0;
    final from = _day(lifetime['first_order_at']);
    final to = Formats.toBusiness(DateTime.now());
    final happened = {
      ?from,
      ?_day(lifetime['last_order_at']),
      for (final row in listOf(data['recent_orders']))
        if (row is Map) ?_day(row['date']),
    }.toList();

    return Tile(
      rank: leads ? Rank.lead : Rank.usual,
      block: leads ? null : (hues) => hues.violet,
      grip: grip,
      child: InHue(
        (hues) => hues.violet,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(
                grip,
                child: Headline(
                  strings('customers.lifetimeRevenue'),
                  about: formats.facts([
                    if (leads) ...[data['city'] as String?, data['country_name'] as String?],
                    strings.plural('customers.ordersCount', orders, {
                      'count': formats.count(orders),
                    }),
                    if (lifetime['last_order_at'] case final String last)
                      strings('customers.lastOn', {'date': formats.dayInList(last)}),
                  ]),
                ),
              ),
              Figure(
                Metric.from(lifetime['revenue']),
                size: leads ? FigureSize.lead : FigureSize.high,
              ),
              if (whyUnknown(strings, Metric.from(lifetime['revenue'])) case final why?)
                ProseText(
                  why,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              if (from != null && to.isAfter(from))
                LifeLine(
                  from: from,
                  to: to,
                  on: to,
                  happened: happened,
                  starts:
                      '${strings('customers.firstOrder')}\n${formats.date(lifetime['first_order_at'] as String?)}',
                  ends: strings('customers.now'),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Their papers, one kind at a time under names that all stay in sight. It opens on the invoices, which is what a call
/// is about; the products are asked for when they are first looked at.
class _Papers extends StatefulWidget {
  const _Papers({
    required this.data,
    required this.auth,
    required this.filters,
    required this.id,
    required this.opener,
  });

  final Map<String, dynamic> data;
  final AuthController auth;
  final FiltersController filters;
  final String id;
  final void Function(Map<String, dynamic> row)? Function(BuildContext context, RecordKind kind)
  opener;

  @override
  State<_Papers> createState() => _PapersState();
}

class _PapersState extends State<_Papers> {
  late String _shown = listOf(widget.data['recent_invoices']).isEmpty ? 'orders' : 'invoices';
  bool _askedProducts = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final data = widget.data;
    final today = Formats.apiDate(DateTime.now());
    final hasPayments = data['payments_unavailable_reason'] == null;

    /// What is said of an invoice: its day, and only where something is still open since when it is late or until when
    /// it has time. A credit note is never late, whatever is left of it.
    String? invoiceSays(Map<String, dynamic> row) {
      final due = row['due_date'] as String?;
      final day = formats.dayInList(row['invoice_date'] as String?);
      if (row['is_credit_note'] == true) {
        return formats.facts([strings('invoices.creditNote'), day]);
      }
      if (due == null || !_isOpen(row)) return day;

      return strings(due.compareTo(today) < 0 ? 'customers.lateSince' : 'customers.dueOn', {
        'date': formats.dayInList(due),
      });
    }

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Semantics(
            container: true,
            label: strings('customers.papers'),
            child: Segments<String>(
              isWide: true,
              choices: [
                ('invoices', strings('nav.invoices')),
                ('orders', strings('nav.orders')),
                if (hasPayments) ('payments', strings('nav.payments')),
                (
                  'products',
                  // The owner's own word for them, where there is one.
                  widget.auth.terminology.term(
                    'products',
                    strings('products.title'),
                    arabic: strings.isArabic,
                  ),
                ),
              ],
              chosen: _shown,
              onChoose: (value) => setState(() {
                _shown = value;
                _askedProducts = _askedProducts || value == 'products';
              }),
            ),
          ),
          if (_shown == 'invoices')
            _Documents(
              title: strings('customers.recentInvoices'),
              rows: listOf(data['recent_invoices']),
              leading: (row) => '${row['number'] ?? ''}',
              // A credit note with the sign its kind gives it, and said in words beside it.
              //
              // Odoo reports a customer credit note's total as a positive magnitude, so an unapplied credit sat
              // here looking exactly like an invoice of the same size — beside an open balance on the same screen
              // that had already netted it off.
              trailingAmount: (row) => row['is_credit_note'] == true
                  ? _negated(row['amount_total'])
                  : row['amount_total'],
              currency: (row) => row['currency'] as String?,
              caption: invoiceSays,
              under: (row) {
                if (row['is_credit_note'] == true || !_isOpen(row)) return null;
                final open = Decimal.tryParse('${row['amount_residual']}');
                if (open == null ||
                    double.tryParse('$open') == double.tryParse('${row['amount_total']}')) {
                  return strings('customers.notPaid');
                }

                return strings('customers.stillOpen', {
                  'amount': formats.money(
                    open,
                    decimals: moneyDecimals([row['currency_decimals']]),
                  ),
                });
              },
              filters: widget.filters,
              onTap: widget.opener(context, RecordKind.invoice),
            )
          else if (_shown == 'orders')
            _Documents(
              title: strings('customers.recentOrders'),
              rows: listOf(data['recent_orders']),
              leading: (row) => '${row['number'] ?? ''}',
              trailingAmount: (row) => row['amount_total'],
              currency: (row) => row['currency'] as String?,
              caption: (row) => formats.dayInList(row['date'] as String?),
              filters: widget.filters,
              onTap: widget.opener(context, RecordKind.order),
            )
          else if (_shown == 'payments')
            _Documents(
              title: strings('customers.recentPayments'),
              rows: listOf(data['recent_payments']),
              leading: (row) => '${row['reference'] ?? ''}',
              trailingAmount: (row) => row['amount'],
              currency: (row) => row['currency'] as String?,
              caption: (row) => formats.dayInList(row['date'] as String?),
              filters: widget.filters,
            ),
          // Asked for once and kept, so that a look at an invoice does not ask for them again.
          if (_askedProducts)
            Visibility(
              visible: _shown == 'products',
              maintainState: true,
              child: CustomerProductsPanel(
                auth: widget.auth,
                filters: widget.filters,
                customerId: widget.id,
              ),
            ),
        ],
      ),
    );
  }

  static bool _isOpen(Map<String, dynamic> row) =>
      !(Decimal.tryParse('${row['amount_residual']}')?.isZero ?? true);
}

class _Facts extends StatelessWidget {
  const _Facts({required this.data, required this.lifetime});

  final Map<String, dynamic> data;
  final Map<String, dynamic> lifetime;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final facts = <(String, String?)>[
      (strings('customers.email'), data['email'] as String?),
      (strings('customers.phone'), data['phone'] as String?),
      (strings('customers.vat'), data['vat'] as String?),
      (strings('customers.firstOrder'), formats.date(lifetime['first_order_at'] as String?)),
      (strings('customers.lastOrder'), formats.date(lifetime['last_order_at'] as String?)),
      (strings('customers.lifetimeOrders'), formats.count(lifetime['orders'] as int? ?? 0)),
    ].where((fact) => fact.$2 != null && fact.$2!.isNotEmpty).toList();

    return Tile(
      // Not the name: the screen is already titled with it, and a card headed with the
      // same words twice tells the reader nothing the second time.
      title: strings('details.title'),
      child: Pairs([for (final (label, value) in facts) (label, value!)]),
    );
  }
}

/// A document amount with the sign its kind gives it, as a string and never as a double.
///
/// These arrive at the column's stored scale of six, so the sign goes on the text: parsing to a
/// double to negate it would change the figure in its last places on the way.
Object? _negated(Object? amount) {
  if (amount == null) return null;

  final text = amount.toString().trim();

  if (text.isEmpty || text.startsWith('-')) return amount;

  // A nought with a minus in front of it is not an improvement.
  return RegExp(r'^0*([.,]0*)?$').hasMatch(text) ? amount : '-$text';
}

class _Documents extends StatelessWidget {
  const _Documents({
    required this.title,
    required this.rows,
    required this.leading,
    required this.trailingAmount,
    required this.currency,
    required this.caption,
    required this.filters,
    this.under,
    this.onTap,
  });

  final String title;

  /// Quiet under the amount: what is still open of it, where anything is.
  final String? Function(Map<String, dynamic> row)? under;
  final List<dynamic> rows;
  final String Function(Map<String, dynamic> row) leading;
  final Object? Function(Map<String, dynamic> row) trailingAmount;
  final String? Function(Map<String, dynamic> row) currency;
  final String? Function(Map<String, dynamic> row) caption;

  /// The reader's grant, for note 6's company label. Every one of these rows carries the company
  /// that issued it, and a customer's documents genuinely span several: an identity belongs to as
  /// many of the owner's companies as deal with it, which is why its own source block names a list
  /// of them. `companyRowChip` decides whether the label is worth the line.
  final FiltersController filters;

  /// What a tap opens, or null where nothing should. Note ٣'s first request, and the reason a row
  /// shows an arrow at all — a row that cannot be opened must not look as though it can.
  final void Function(Map<String, dynamic> row)? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(title, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        if (rows.isEmpty) Blank(title: strings('customers.noDocuments'), room: Room.row),
        for (final row in rows.whereType<Map<String, dynamic>>())
          EntryRow(
            name: leading(row),
            about: [
              ?caption(row),
              // Which of the companies of the owner issued it, where more than one is in view.
              ?companyRowWord(filters, row['company_id'] as int?),
            ].join(' · '),
            figure: MoneyText(
              trailingAmount(row),
              currency: currency(row),
              decimals: moneyDecimals([row['currency_decimals']]),
              style: EntryRow.figureStyle(context),
            ),
            under: under?.call(row),
            // The sign that something opens stands only where something does.
            goesOn: onTap != null,
            onTap: onTap == null ? null : () => onTap!(row),
          ),
      ],
    );
  }
}
