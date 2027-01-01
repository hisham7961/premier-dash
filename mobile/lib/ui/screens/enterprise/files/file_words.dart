/// How a file stands and what it covers, in the words and colours both pages use.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show inLanguage;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;

bool isUnderWay(Map<String, dynamic> file) =>
    const {'looking', 'taking', 'undoing'}.contains(mapOf(file['state'])['key']);

String? nameOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['name'], mapOf(one)['name_ar']);

String? saidOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['text'], mapOf(one)['text_ar']);

NewsMark stateMark(Strings strings, Map<String, dynamic> file) => NewsMark(
  nameOf(strings, file['state']) ?? '',
  news: switch (mapOf(file['state'])['key']) {
    'looked' => News.signal,
    'stopped' => News.critical,
    'taken' => News.good,
    _ => News.calm,
  },
);

/// The days it covers, or null where it names none. In a list the year that runs is left out.
String? daysHeld(BuildContext context, Map<String, dynamic> file, {bool isInList = false}) {
  final from = file['from'] as String?;
  final to = file['to'] as String?;
  if (from == null || to == null) return null;
  final formats = formatsOf(context);

  final days = isInList ? formats.rangeInList(from, to) : formats.range(from, to);

  return isolated(
    (from == to ? null : days) ?? (isInList ? formats.dayInList(from) : formats.date(from)),
  );
}
