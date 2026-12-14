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

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart' hide Page;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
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

Color paymentStateTone(String state) => switch (state) {
  'paid' || 'posted' || 'reconciled' => Tone.positive,
  'in_process' => Tone.warning,
  'cancel' => Tone.negative,
  _ => Tone.info,
};

Color deliveryStateTone(String state) => switch (state) {
  'done' => Tone.positive,
  'cancel' => Tone.negative,
  'waiting' => Tone.warning,
  _ => Tone.info,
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
      appBar: AppBar(
        title: Text(strings('payments.title')),
        actions: [
          IconButton(
            tooltip: strings('payments.includeTransfers'),
            isSelected: _withTransfers,
            onPressed: () => setState(() => _withTransfers = !_withTransfers),
            icon: const Icon(Icons.swap_horiz_outlined),
            selectedIcon: const Icon(Icons.swap_horiz_rounded, color: Tone.warning),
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
          final lines = [scope, amounts].whereType<String>();

          return lines.isEmpty ? null : _MetaNote(lines.join('\n'));
        },
        itemBuilder: (context, payment) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    payment.name,
                    textDirection: directionOf(payment.name),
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
                  strings(payment.isInbound ? 'payments.inbound' : 'payments.outbound'),
                  tone: payment.isInbound ? Tone.positive : null,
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
                    textDirection: directionOf(payment.partner ?? ''),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      MoneyText(
                        payment.amount,
                        currency: payment.currency,
                        decimals: 3,
                        style: Theme.of(context).textTheme.bodyLarge
                            ?.copyWith(fontSize: 14, fontWeight: FontWeight.w700),
                      ),
                      const Spacer(),
                      if (payment.isInternalTransfer)
                        StatusChip(strings('payments.transfer'), tone: Tone.warning)
                      else
                        Text(
                          formats.date(payment.date),
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        ),
                    ],
                  ),
                ],
              ),
            ),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => RecordDetailScreen.payment(
                  auth: widget.auth,
                  id: payment.id,
                  title: payment.name,
                ),
              ),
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
      appBar: AppBar(
        title: Text(strings('deliveries.title')),
        actions: [
          IconButton(
            tooltip: strings('deliveries.lateOnly'),
            isSelected: _lateOnly,
            onPressed: () => setState(() => _lateOnly = !_lateOnly),
            icon: const Icon(Icons.schedule_outlined),
            selectedIcon: const Icon(Icons.schedule_rounded, color: Tone.negative),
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
            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            title: Row(
              children: [
                Expanded(
                  child: Text(
                    delivery.name,
                    textDirection: directionOf(delivery.name),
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
                  strings.or('deliveries.states.${delivery.state}', delivery.state),
                  tone: deliveryStateTone(delivery.state),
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
                    textDirection: directionOf(delivery.partner ?? ''),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      Text(
                        strings.or('deliveries.kinds.${delivery.kind}', delivery.kind),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: 11.5, fontWeight: FontWeight.w600),
                      ),
                      const Spacer(),
                      if (delivery.isLate)
                        StatusChip(
                          strings.plural('deliveries.daysLate', delivery.daysLate ?? 0),
                          tone: Tone.negative,
                        )
                      else
                        Text(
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
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        ),
                    ],
                  ),
                ],
              ),
            ),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => RecordDetailScreen.delivery(
                  auth: widget.auth,
                  id: delivery.id,
                  title: delivery.name,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

// --------------------------------------------------------------------- stock

class StockScreen extends StatefulWidget {
  const StockScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<StockScreen> createState() => _StockScreenState();
}

class _StockScreenState extends State<StockScreen> {
  List<WarehouseOption> _warehouses = const [];
  int? _warehouseId;

  @override
  void initState() {
    super.initState();
    _loadWarehouses();
  }

  /// The picker is fed by the API, not by the rows on screen: a filter built from the
  /// current page could only ever offer what is already visible.
  Future<void> _loadWarehouses() async {
    try {
      final rows = await widget.auth.records.warehouses();
      if (mounted) setState(() => _warehouses = rows);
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: AppBar(title: Text(strings('stock.title'))),
      body: PagedList<StockRow>(
        key: ValueKey(_warehouseId),
        emptyText: strings('stock.empty'),
        header: _warehouses.length < 2
            ? null
            : _ChipRail(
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
              ),
        fetch: (page) => widget.auth.records.stock({
          'page': page,
          'per_page': 25,
          'sort': 'quantity',
          'direction': 'desc',
          if (_warehouseId != null) 'warehouse_id': _warehouseId,
        }),
        metaHeader: (context, meta) {
          final note = _note(context, meta, 'scope_note');
          return note == null ? null : _MetaNote(note);
        },
        itemBuilder: (context, row) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            title: Text(
              row.product,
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
                  Text(
                    [
                      row.sku,
                      row.warehouse,
                      row.lot,
                    ].whereType<String>().where((part) => part.isNotEmpty).join(' · '),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      Text(
                        strings('stock.onHandIs', {
                          'n': formats.count(double.tryParse(row.quantity)),
                        }),
                        style: Theme.of(context).textTheme.bodyLarge
                            ?.copyWith(fontSize: 14, fontWeight: FontWeight.w700),
                      ),
                      const Spacer(),
                      // Valuation is a separate permission. Where it is withheld the row
                      // says so; a zero would read as worthless stock.
                      if (row.value != null)
                        MoneyText(
                          row.value,
                          currency: row.valueCurrency,
                          decimals: 3,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        )
                      else
                        Text(
                          strings('stock.valueHidden'),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(fontSize: 11.5, color: PremierColors.of(context).subtle),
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
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
