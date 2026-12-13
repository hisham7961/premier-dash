/// One record, in full.
///
/// Rendered from whatever the detail endpoint returns rather than from a fixed list of
/// fields, so a field added on the server appears here without a release. Money keys are
/// recognised by name and printed through the decimal formatter; everything else is printed
/// as the API wrote it.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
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

  /// Keys whose values are amounts. Everything here is printed as a decimal string; nothing
  /// here is ever parsed into a double.
  static const _moneyKeys = {
    'amount_untaxed',
    'amount_tax',
    'amount_total',
    'amount_outstanding',
    'amount_total_company',
    'amount_untaxed_signed_company',
    'amount_total_signed_company',
    'list_price',
    'cost',
    'unit_price',
    'subtotal',
    'total',
    'price_unit',
    'price_subtotal',
    'price_total',
  };

  static const _hiddenKeys = {'id', 'company_id', 'items', 'lines', 'number', 'name'};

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
          final items = (data['items'] as List?) ?? (data['lines'] as List?) ?? const [];
          final currency = data['currency'] as String?;

          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
            children: [
              SectionCard(
                title: title,
                child: Column(
                  children: [
                    for (final entry in data.entries)
                      if (!_hiddenKeys.contains(entry.key) &&
                          entry.value is! Map &&
                          entry.value is! List)
                        _Field(label: entry.key, value: entry.value, currency: currency),
                    for (final entry in data.entries)
                      if (entry.value is Map)
                        for (final nested in (entry.value as Map).cast<String, dynamic>().entries)
                          if (nested.value is! Map && nested.value is! List)
                            _Field(
                              label: '${entry.key}.${nested.key}',
                              value: nested.value,
                              currency: currency,
                            ),
                  ],
                ),
              ),
              if (items.isNotEmpty) ...[
                const SizedBox(height: 14),
                SectionCard(
                  title: strings('orders.lines', {'n': items.length}),
                  child: Column(
                    children: [
                      for (final line in items.whereType<Map>())
                        _Line(line: line.cast<String, dynamic>(), currency: currency),
                    ],
                  ),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

class _Field extends StatelessWidget {
  const _Field({required this.label, required this.value, this.currency});

  final String label;
  final Object? value;
  final String? currency;

  @override
  Widget build(BuildContext context) {
    if (value == null) return const SizedBox.shrink();

    final colors = PremierColors.of(context);
    final isMoney = RecordDetailScreen._moneyKeys.contains(label.split('.').last);
    final isDate = label.contains('date') || label.endsWith('_at');

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 4,
            child: Text(
              label.replaceAll('_', ' ').replaceAll('.', ' · '),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            flex: 5,
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              child: isMoney
                  ? MoneyText(
                      value,
                      currency: currency,
                      decimals: 3,
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: 13.5, fontWeight: FontWeight.w600),
                    )
                  : Text(
                      isDate
                          ? Formats(Localizations.localeOf(context).languageCode).dateTime('$value')
                          : '$value',
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontSize: 13.5),
                      textAlign: TextAlign.end,
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.line, this.currency});

  final Map<String, dynamic> line;
  final String? currency;

  @override
  Widget build(BuildContext context) {
    // A note line carries no figures; printing a zero beside it would invent one.
    final isNote = line['is_note'] == true;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${line['description'] ?? line['name'] ?? '—'}',
            style: Theme.of(context).textTheme.bodyLarge
                ?.copyWith(fontSize: 13.5, fontStyle: isNote ? FontStyle.italic : FontStyle.normal),
          ),
          if (!isNote) ...[
            const SizedBox(height: 4),
            Row(
              children: [
                Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(
                    '${line['quantity'] ?? ''} × ',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                  ),
                ),
                MoneyText(
                  line['unit_price'],
                  decimals: 3,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                ),
                const Spacer(),
                MoneyText(
                  line['total'] ?? line['subtotal'],
                  currency: currency,
                  decimals: 3,
                  style: Theme.of(context).textTheme.bodyLarge
                      ?.copyWith(fontSize: 13, fontWeight: FontWeight.w700),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
