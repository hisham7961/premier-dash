/// The months of one set of books on their shelf, as the closing periods say how far each of them is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;

/// Months a shelf holds at most. What lies before them stands in the rows.
const _most = 12;

class MonthsClosed extends StatelessWidget {
  const MonthsClosed(this.periods, {super.key, this.behind = const [], this.isNamed = false});

  /// Every period of these books.
  final List<Json> periods;

  /// Those the next filing rests on: a line runs under them.
  final List<Json> behind;

  /// Says whose books they are, where there are several.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final resting = [
      for (final row in periods)
        if (behind.contains(row)) row,
    ];
    final months = _months();
    final whose = inLanguage(strings, periods.first['company'], periods.first['company_ar']) ?? '';
    final books = [
      for (final month in months)
        if (_of(month) case final row)
          MonthBook(
            formats.bucket(month, 'month'),
            switch (row?['status']) {
              null => BookIs.unopened,
              'approved' => BookIs.closed,
              'in_review' => BookIs.waits,
              'reopened' => BookIs.again,
              _ => BookIs.open,
            },
            row == null
                ? strings('legal.closing.notOpened')
                : inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
            isMarked: resting.contains(row),
          ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (isNamed) NameText(whose, style: context.type.titleSmall),
        MonthShelf(
          books,
          says: together(strings, [whose, for (final one in books) '${one.name}: ${one.says}']),
          atRest: resting.isEmpty
              ? null
              : ProseText(
                  '${strings('legal.closing.drawnFrom')}: '
                  '${formats.list([for (final row in resting) isolated(periodName(strings, row))])}',
                  style: context.type.bodySmall,
                ),
        ),
      ],
    );
  }

  /// The first day of every month from the first period to the last that is over.
  List<String> _months() {
    final today = Formats.toBusiness(DateTime.now());
    final over = DateTime.utc(today.year, today.month - 1);
    DateTime month(Object? day) {
      final on = DateTime.parse('$day');

      return DateTime.utc(on.year, on.month);
    }

    var first = over;
    var last = over;
    for (final row in periods) {
      if (row['period_start'] == null || row['period_end'] == null) continue;
      if (month(row['period_start']).isBefore(first)) first = month(row['period_start']);
      if (month(row['period_end']).isAfter(last)) last = month(row['period_end']);
    }
    final count = (last.year - first.year) * 12 + last.month - first.month + 1;

    return [
      for (var back = count.clamp(1, _most) - 1; back >= 0; back--)
        Formats.apiDate(DateTime.utc(last.year, last.month - back)),
    ];
  }

  /// The period a month is closed in. Where several hold it, the shortest says how far its books are.
  Json? _of(String month) {
    final middle = '${month.substring(0, 8)}15';
    Json? found;
    int? days;
    for (final row in periods) {
      final from = '${row['period_start']}';
      final to = '${row['period_end']}';
      if (from.compareTo(middle) > 0 || to.compareTo(middle) < 0) continue;
      final long = DateTime.parse(to).difference(DateTime.parse(from)).inDays;
      if (days == null || long < days) {
        found = row;
        days = long;
      }
    }

    return found;
  }
}
