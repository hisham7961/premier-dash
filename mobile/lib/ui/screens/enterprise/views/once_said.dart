/// A reason as the server writes it says one sentence for every day it is true of: forty of them, where a source told
/// too much for a month. Here it is said once, with all of its days.
library;

final _day = RegExp(r'(\d{1,2}) (\p{L}+ \d{4})', unicode: true);
final _end = RegExp(r'(?<=[.؟?!]) +');

/// [said] with sentences that differ in nothing but their day drawn together. What followed the first of them, and
/// follows each of the others in the same words, is not said again. Everything else stays as it came.
String onceSaid(String said, {required bool isArabic}) {
  final told = <({String around, List<(int, String)> days, List<String> after})>[];
  final at = <String, int>{};
  var isAgain = false;
  int? last;
  for (final sentence in said.split(_end)) {
    final days = _day.allMatches(sentence).toList();
    if (days.length == 1) {
      final around = sentence.replaceRange(days.single.start, days.single.end, '\u0000');
      final day = (int.parse(days.single[1]!), days.single[2]!);
      isAgain = at.containsKey(around);
      last = at.putIfAbsent(around, () {
        told.add((around: around, days: [], after: []));
        return told.length - 1;
      });
      if (!told[last].days.contains(day)) told[last].days.add(day);
    } else if (last == null || (isAgain && !told[last].after.contains(sentence))) {
      // Words of their own: they belong to none of the days.
      told.add((around: sentence, days: const [], after: []));
      last = null;
    } else if (!isAgain) {
      told[last].after.add(sentence);
    }
  }

  return [
    for (final one in told) ...[
      if (one.days.isEmpty)
        one.around
      else
        (one.days.length > 1 && isArabic
                ? one.around.replaceFirst('يوم \u0000', 'أيام \u0000')
                : one.around)
            .replaceFirst('\u0000', _written(one.days, isArabic: isArabic)),
      ...one.after,
    ],
  ].join(' ');
}

/// Days of one month stand before its name, and three that follow each other as the first and the last of them, which
/// run from left to right in both languages.
String _written(List<(int, String)> days, {required bool isArabic}) {
  final comma = isArabic ? '، ' : ', ';
  final months = <String, List<int>>{};
  for (final (day, month) in days) {
    months.putIfAbsent(month, () => []).add(day);
  }

  return [
    for (final MapEntry(key: month, value: own) in months.entries)
      '${_runs(own..sort()).map((run) => run.$2 - run.$1 > 1
          ? '\u2066${run.$1}–${run.$2}\u2069'
          : run.$1 == run.$2
          ? '${run.$1}'
          : '${run.$1}$comma${run.$2}').join(comma)} $month',
  ].join(comma);
}

List<(int, int)> _runs(List<int> days) {
  final runs = <(int, int)>[];
  for (final day in days) {
    if (runs.isNotEmpty && runs.last.$2 == day - 1) {
      runs.last = (runs.last.$1, day);
    } else {
      runs.add((day, day));
    }
  }

  return runs;
}
