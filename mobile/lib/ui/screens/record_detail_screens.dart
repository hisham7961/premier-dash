/// One record, in full: an order, an invoice, a product.
///
/// Written out field by field, not walked over whatever the endpoint happened to return.
/// The generic version printed the API's own key names as labels — "amount untaxed",
/// "invoice status", "customer · partner id" — in English, down the middle of an Arabic
/// screen, with Odoo's raw codes as the values and an internal partner id among them. A
/// field added on the server now needs a line here, which is the right price for a screen
/// the owner reads.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../../core/money.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

/// Which endpoint a detail screen reads.
enum RecordKind { order, invoice, product }

class RecordDetailScreen extends StatelessWidget {
  const RecordDetailScreen._({
    required this.auth,
    required this.id,
    required this.title,
    required this.kind,
  });

  factory RecordDetailScreen.order({
    required AuthController auth,
    required int id,
    required String title,
  }) => RecordDetailScreen._(auth: auth, id: id, title: title, kind: RecordKind.order);

  factory RecordDetailScreen.invoice({
    required AuthController auth,
    required int id,
    required String title,
  }) => RecordDetailScreen._(auth: auth, id: id, title: title, kind: RecordKind.invoice);

  factory RecordDetailScreen.product({
    required AuthController auth,
    required int id,
    required String title,
  }) => RecordDetailScreen._(auth: auth, id: id, title: title, kind: RecordKind.product);

  final AuthController auth;
  final int id;
  final String title;
  final RecordKind kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis)),
      body: AsyncView<Map<String, dynamic>>(
        load: () => switch (kind) {
          RecordKind.order => auth.records.order(id),
          RecordKind.invoice => auth.records.invoice(id),
          RecordKind.product => auth.records.product(id),
        },
        builder: (context, data, state) {
          if (data.isEmpty) {
            return StateBlock(state: LoadState.empty, body: strings('state.empty'));
          }

          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
            children: switch (kind) {
              RecordKind.order => _order(context, data),
              RecordKind.invoice => _invoice(context, data),
              RecordKind.product => _product(context, data),
            },
          );
        },
      ),
    );
  }

  // ---------------------------------------------------------------- order

  List<Widget> _order(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final currency = data['currency'] as String?;
    final customer = (data['customer'] as Map?)?.cast<String, dynamic>() ?? const {};
    final state = '${data['state'] ?? ''}';
    final items = (data['items'] as List?) ?? const [];

    return [
      SectionCard(
        title: strings('details.title'),
        trailing: state.isEmpty
            ? null
            : StatusChip(strings.or('orders.states.$state', state), tone: _orderTone(state)),
        child: _Fields([
          (strings('orders.customer'), _text(customer['name'])),
          (strings('orders.date'), _text(formats.dateTime(data['date_order'] as String?))),
          (strings('orders.salesperson'), _text(data['salesperson'])),
          (strings('orders.reference'), _text(data['customer_reference'])),
          (strings('orders.delivery'), _chip(strings, 'orders.delivery.', data['delivery_status'])),
          (strings('orders.billing'), _chip(strings, 'orders.billing.', data['invoice_status'])),
          (strings('details.syncedAt'), _text(formats.dateTime(data['synced_at'] as String?))),
        ]),
      ),
      const SizedBox(height: 14),
      _Totals(
        currency: currency,
        rows: [
          (strings('orders.untaxed'), data['amount_untaxed']),
          (strings('orders.tax'), data['amount_tax']),
        ],
        total: (strings('orders.total'), data['amount_total']),
      ),
      if (items.isNotEmpty) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings.plural('orders.lines', items.length),
          child: Column(
            children: [
              for (final line in items.whereType<Map>())
                _Line(line: line.cast<String, dynamic>(), currency: currency),
            ],
          ),
        ),
      ],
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
      SectionCard(
        title: strings('details.title'),
        trailing: payment == null
            ? (state.isEmpty ? null : StatusChip(strings.or('invoices.states.$state', state)))
            : StatusChip(
                strings.or('invoices.paymentStates.$payment', payment),
                tone: _paymentTone(payment),
              ),
        child: _Fields([
          (strings('invoices.customer'), _text(customer['name'])),
          if (data['is_credit_note'] == true)
            (strings('invoices.type'), _text(strings('invoices.creditNote'))),
          (strings('invoices.date'), _text(formats.date(data['invoice_date'] as String?))),
          (
            strings('invoices.dueDate'),
            overdue != null && overdue > 0
                ? _StatusValue(
                    text: formats.date(data['due_date'] as String?),
                    chip: strings.plural('invoices.overdueBy', overdue),
                    tone: Tone.negative,
                  )
                : _text(formats.date(data['due_date'] as String?)),
          ),
          (strings('invoices.state'), _text(strings.or('invoices.states.$state', state))),
          (strings('invoices.source'), _text(data['source_document'])),
          (strings('details.syncedAt'), _text(formats.dateTime(data['synced_at'] as String?))),
        ]),
      ),
      const SizedBox(height: 14),
      _Totals(
        currency: currency,
        rows: [
          (strings('orders.untaxed'), data['amount_untaxed']),
          (strings('orders.tax'), data['amount_tax']),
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
                strings('invoices.companyNote'),
              )
            : null,
      ),
      if (items.isNotEmpty) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings.plural('orders.lines', items.length),
          child: Column(
            children: [
              for (final line in items.whereType<Map>())
                _Line(line: line.cast<String, dynamic>(), currency: currency),
            ],
          ),
        ),
      ],
    ];
  }

  // -------------------------------------------------------------- product

  List<Widget> _product(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final currency = data['currency'] as String?;
    final brand = (data['brand'] as Map?)?.cast<String, dynamic>();
    final active = data['active'] == true;
    final cost = data['cost'];
    final hasCost = cost != null && '$cost'.isNotEmpty && (double.tryParse('$cost') ?? 0) > 0;

    return [
      SectionCard(
        title: strings('details.title'),
        trailing: StatusChip(
          strings(active ? 'products.active' : 'products.inactive'),
          tone: active ? Tone.positive : null,
        ),
        child: _Fields([
          (strings('products.sku'), _text(data['sku'])),
          (strings('products.brand'), _text(brand?['name'])),
          (strings('products.uom'), _text(data['unit'])),
          (strings('products.barcode'), _text(data['barcode'])),
          (strings('details.syncedAt'), _text(formats.dateTime(data['synced_at'] as String?))),
        ]),
      ),
      const SizedBox(height: 14),
      SectionCard(
        title: strings('products.priceAndStock'),
        child: _Fields([
          (
            strings('products.price'),
            MoneyText(data['list_price'], currency: currency, decimals: 3),
          ),
          (
            strings('products.cost'),
            hasCost
                ? MoneyText(cost, currency: currency, decimals: 3)
                : _muted(context, strings('products.costNotRecorded')),
          ),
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
        ]),
      ),
    ];
  }

  // --------------------------------------------------------------- pieces

  static Widget? _text(Object? value) {
    final text = value == null ? '' : '$value';
    return text.isEmpty ? null : _Value(text);
  }

  static Widget _muted(BuildContext context, String text) => Text(
    text,
    textAlign: TextAlign.end,
    style: Theme.of(context).textTheme.bodySmall?.copyWith(color: PremierColors.of(context).subtle),
  );

  static Widget? _chip(Strings strings, String prefix, Object? value) {
    final key = value == null ? '' : '$value';
    return key.isEmpty ? null : StatusChip(strings.or('$prefix$key', key));
  }

  static Color? _orderTone(String state) => switch (state) {
    'sale' || 'done' => Tone.positive,
    'cancel' => Tone.negative,
    _ => null,
  };

  static Color? _paymentTone(String? state) => switch (state) {
    'paid' => Tone.positive,
    'partial' || 'in_payment' => Tone.warning,
    'not_paid' => Tone.negative,
    _ => null,
  };
}

/// A value as it should read: in its own direction, hard against the end of the row.
class _Value extends StatelessWidget {
  const _Value(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Text(
    text,
    textAlign: TextAlign.end,
    textDirection: directionOf(text),
    style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontSize: 13.5),
  );
}

/// A date with something to say about it, such as how overdue it is.
class _StatusValue extends StatelessWidget {
  const _StatusValue({required this.text, required this.chip, required this.tone});

  final String text;
  final String chip;
  final Color tone;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.end,
    children: [
      _Value(text),
      const SizedBox(height: 4),
      StatusChip(chip, tone: tone),
    ],
  );
}

/// Label on one side, value on the other; a row with no value is not drawn at all.
class _Fields extends StatelessWidget {
  const _Fields(this.rows);

  final List<(String, Widget?)> rows;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return Column(
      children: [
        for (final (label, value) in rows)
          if (value != null)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    flex: 3,
                    child: Text(
                      label,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    flex: 4,
                    child: Align(alignment: AlignmentDirectional.centerEnd, child: value),
                  ),
                ],
              ),
            ),
      ],
    );
  }
}

/// The money at the foot of a document: the parts, then the total on its own.
class _Totals extends StatelessWidget {
  const _Totals({required this.currency, required this.rows, required this.total, this.footnote});

  final String? currency;
  final List<(String, Object?)> rows;
  final (String, Object?) total;

  /// Label, amount, its currency, and the sentence that keeps it from being mistaken for
  /// the document's own total.
  final (String, Object?, String, String)? footnote;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return SectionCard(
      title: strings('details.totals'),
      subtitle: currency,
      child: Column(
        children: [
          _Fields([
            for (final (label, value) in rows)
              if (value != null && '$value'.isNotEmpty) (label, MoneyText(value, decimals: 3)),
          ]),
          const Padding(padding: EdgeInsets.symmetric(vertical: 8), child: Divider(height: 1)),
          Row(
            children: [
              Expanded(
                child: Text(
                  total.$1,
                  style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
              MoneyText(
                total.$2,
                currency: currency,
                decimals: 3,
                style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
              ),
            ],
          ),
          if (footnote != null && '${footnote!.$2}'.isNotEmpty) ...[
            const SizedBox(height: 12),
            _Fields([(footnote!.$1, MoneyText(footnote!.$2, currency: footnote!.$3, decimals: 3))]),
            const SizedBox(height: 4),
            Text(
              footnote!.$4,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11.5),
            ),
          ],
        ],
      ),
    );
  }
}

/// One line of a document: what it was, how many, at what price, for how much.
class _Line extends StatelessWidget {
  const _Line({required this.line, this.currency});

  final Map<String, dynamic> line;
  final String? currency;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    // A note line carries no figures; printing a zero beside it would invent one.
    final isNote = line['is_note'] == true;
    final description = '${line['description'] ?? line['name'] ?? '—'}';
    final quantity = Metric.from({'state': 'ok', 'value': line['quantity']});

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            description,
            textDirection: directionOf(description),
            style: theme.textTheme.bodyLarge?.copyWith(
              fontSize: 13.5,
              fontStyle: isNote ? FontStyle.italic : FontStyle.normal,
            ),
          ),
          if (!isNote) ...[
            const SizedBox(height: 4),
            Row(
              children: [
                Flexible(
                  child: Directionality(
                    textDirection: TextDirection.ltr,
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        MoneyText(
                          quantity.decimal,
                          decimals: quantity.displayDecimals,
                          style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        ),
                        Text(' × ', style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5)),
                        MoneyText(
                          line['unit_price'],
                          decimals: 3,
                          style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        ),
                      ],
                    ),
                  ),
                ),
                const Spacer(),
                MoneyText(
                  line['total'] ?? line['subtotal'],
                  currency: currency,
                  decimals: 3,
                  style: theme.textTheme.bodyLarge?.copyWith(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
            if (line['delivered'] != null || line['invoiced'] != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  [
                    if (line['delivered'] != null)
                      '${strings('orders.delivered')} '
                          '${_trim(line['delivered'])}',
                    if (line['invoiced'] != null)
                      '${strings('orders.invoiced')} '
                          '${_trim(line['invoiced'])}',
                  ].join(' · '),
                  style: theme.textTheme.bodySmall?.copyWith(
                    fontSize: 11,
                    color: PremierColors.of(context).subtle,
                  ),
                ),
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
