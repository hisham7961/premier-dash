/// A tax worked out line by line, and what stands behind each line.
///
/// Every figure is the server's. Nothing here adds, converts or rounds.
library;

import '../core/money.dart';
import 'json.dart';
import 'papers.dart' show Json, rowsOf;
import 'metric.dart';

/// The taxes a working can be asked for, in the order they are offered.
const workingKinds = ['vat_return', 'sales_tax', 'corporate_tax', 'withholding_tax'];

Metric amountOf(Json line) => Metric.from(line['amount']);
Metric baseOf(Json line) => Metric.from(line['base']);

bool _isNought(Json line) => amountOf(line).decimal?.isZero ?? false;
double _size(Metric metric) => double.tryParse('${metric.raw}')?.abs() ?? 0;

/// How large a line is among the others.
double sizeOf(Json line) => _size(amountOf(line));

Json? _lastTotal(Json working) =>
    rowsOf(working['lines']).where((line) => line['level'] == 'total').lastOrNull;

/// What a working comes to: the last total of all.
Metric resultOf(Json working) => Metric.from(_lastTotal(working)?['amount']);

/// The lines of a working under the heading they stand beneath, or under the total they lead to where they have none.
class WorkingPart {
  WorkingPart(this.heading);

  final Json? heading;
  Json? total;

  /// From the largest to the smallest, one whose amount is not known before them all.
  final List<Json> steps = [];

  /// Those that come to nothing.
  final List<Json> noughts = [];

  /// What only stands beside the figures and is no part of them.
  final List<Json> memos = [];
}

List<WorkingPart> partsOf(Json working) {
  final parts = <WorkingPart>[];
  WorkingPart open(Json? heading) {
    parts.add(WorkingPart(heading));

    return parts.last;
  }

  for (final line in rowsOf(working['lines'])) {
    final level = line['level'];
    if (level == 'heading') {
      open(line);
      continue;
    }
    final isBehindATotal = parts.isEmpty || parts.last.total != null && level != 'memo';
    final part = isBehindATotal ? open(null) : parts.last;
    switch (level) {
      case 'total':
        part.total = line;
      case 'memo':
        part.memos.add(line);
      default:
        (_isNought(line) ? part.noughts : part.steps).add(line);
    }
  }
  for (final part in parts) {
    final steps = [...part.steps];
    part.steps
      ..clear()
      ..addAll(steps.where((line) => !amountOf(line).isAvailable))
      ..addAll(
        steps.where((line) => amountOf(line).isAvailable).toList()
          ..sort((a, b) => sizeOf(b).compareTo(sizeOf(a))),
      );
  }

  return parts;
}

/// One line on the way to the last total, with whether it is added or taken off.
typedef WayStep = ({Json line, Decimal value, bool isAdded});

/// As many steps as a drawing can hold and be read.
const _mostSteps = 8;

/// The way to the last total: from what the total says it is made of. Where that is one other total, the steps are that
/// one's. One line at one rate has no way and is [only]: so many of every hundred.
({List<WayStep> steps, Json? only}) wayOf(Json working) {
  const none = (steps: <WayStep>[], only: null);
  final last = _lastTotal(working);
  if (last == null || !amountOf(last).isAvailable) return none;

  final byKey = {for (final line in rowsOf(working['lines'])) line['key']: line};
  List<(Json, int)> madeOf(Json line) => [
    for (final MapEntry(:key, value: sign) in mapOf(line['made_of']).entries)
      if (byKey[key] case final one? when !_isNought(one)) (one, (sign as num).toInt()),
  ];
  var parts = madeOf(last);
  while (parts.length == 1 && parts.first.$1['level'] == 'total' && parts.first.$2 > 0) {
    parts = madeOf(parts.first.$1);
  }
  // Lines are read by their size. Totals keep the order of the return, for each is taken from the one before it.
  if (parts.every((one) => one.$1['level'] == 'line')) {
    parts.sort((a, b) => sizeOf(b.$1).compareTo(sizeOf(a.$1)));
  } else {
    final order = byKey.keys.toList();
    parts.sort((a, b) => order.indexOf(a.$1['key']).compareTo(order.indexOf(b.$1['key'])));
  }
  if (parts.length == 1) {
    final line = parts.first.$1;

    return line['rate'] != null && baseOf(line).isAvailable
        ? (steps: const <WayStep>[], only: line)
        : none;
  }
  final currency = amountOf(last).currency;
  if (parts.length < 2 ||
      parts.length > _mostSteps ||
      parts.any(
        (one) => amountOf(one.$1).decimal == null || amountOf(one.$1).currency != currency,
      )) {
    return none;
  }

  return (
    steps: [
      for (final (line, sign) in parts)
        if (amountOf(line).decimal case final amount?)
          (
            line: line,
            value: sign < 0 ? -amount : amount,
            isAdded: (sizeOf(line) == 0 || !'${amountOf(line).raw}'.startsWith('-')) == sign > 0,
          ),
    ],
    only: null,
  );
}

/// The lines of a working whose total is not known, each with its size by what it was charged on, and whether it is one
/// that holds the total up. Nothing where the total is known, or where no line says why it is not.
List<({Json line, bool isOpen, double size})> heldBy(Json working) {
  final last = _lastTotal(working);
  if (last == null || amountOf(last).isAvailable) return const [];

  final lines = rowsOf(working['lines']).where((line) => line['level'] == 'line').toList();
  bool isOpen(Json line) => !amountOf(line).isAvailable;
  if (!lines.any(isOpen)) return const [];
  final isSized = lines.where(isOpen).every((line) => _size(baseOf(line)) > 0);

  return [
    for (final line in lines)
      if (!isSized || _size(baseOf(line)) > 0)
        (line: line, isOpen: isOpen(line), size: isSized ? _size(baseOf(line)) : 1.0),
  ]..sort((a, b) {
    if (a.isOpen != b.isOpen) return a.isOpen ? -1 : 1;

    return b.size.compareTo(a.size);
  });
}
