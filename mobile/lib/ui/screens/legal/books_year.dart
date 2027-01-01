/// The months of a year of a company's books, drawn and told: which year is looked at, the months that
/// say the same as one line, and what came in and went out in each of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import 'act_sheet.dart' show formatsOf;

/// The year that is looked at, and the way to another one.
class YearPick extends StatelessWidget {
  const YearPick({super.key, required this.year, required this.years, required this.onYear});

  /// Null where the server names no other year to look at.
  static Widget? among(Json meta, ValueChanged<int> onYear) => switch (listOf(meta['years'])) {
    final years when years.length > 1 => YearPick(
      year: countOf(meta['year']),
      years: [for (final one in years) countOf(one)],
      onYear: onYear,
    ),
    _ => null,
  };

  final int year;
  final List<int> years;
  final ValueChanged<int> onYear;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final says = strings('legal.books.months.year');

    return ScopePick(
      label: says,
      value: '$year',
      onTap: () async {
        final chosen = await showChoiceSheet<int>(
          context,
          title: says,
          value: year,
          choices: [for (final one in years) (one, '$one', null)],
        );
        if (chosen != null && chosen != year) onYear(chosen);
      },
    );
  }
}

/// Months that follow each other and say the same, kept together in the order they came in.
List<List<Json>> runsOf(List<Json> months, Object? Function(Json month) says) {
  final runs = <List<Json>>[];
  Object? last;
  for (final month in months) {
    final now = says(month);
    if (runs.isNotEmpty && now != null && now == last) {
      runs.last.add(month);
    } else {
      runs.add([month]);
    }
    last = now;
  }

  return runs;
}

/// What a run of months is called: one by its name, several by the first and the last of them.
String runName(BuildContext context, List<Json> run) {
  final names = [for (final one in run) '${one['month']}']..sort();

  return names.length == 1
      ? formatsOf(context).bucket('${names.single}-01', 'month')
      : formatsOf(context).monthRange(names.first, names.last);
}

/// The year of its entries as a drawing: what each month came to, or how it stands.
Widget yearOf(
  BuildContext context,
  List<Json> months, {
  required String says,
  required String Function(Json month) tells,
}) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  double? amount(Object? metric) {
    final one = Metric.from(metric);

    return metric != null && one.isAvailable ? double.tryParse('${one.raw}')?.abs() : null;
  }

  return CameAndWent(
    [
      for (final one in [
        ...months,
      ]..sort((one, other) => '${one['month']}'.compareTo('${other['month']}')))
        MonthMoved(
          formats.bucket('${one['month']}-01', 'month'),
          tells(one),
          short: formats.bucketShort('${one['month']}-01', 'month'),
          came: amount(one['income']),
          went: amount(one['expenses']),
          isUnknown: one['state'] == 'unknown',
        ),
    ],
    says: says,
    names: (strings('legal.books.months.in'), strings('legal.books.months.out')),
  );
}
