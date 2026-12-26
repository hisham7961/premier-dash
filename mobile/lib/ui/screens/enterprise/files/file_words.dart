/// How a file stands and what it covers, in the words and colours both pages use.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show inLanguage;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';

const _signals = <String, Signal>{
  'looking': Signal.info,
  'looked': Signal.warning,
  'taking': Signal.info,
  'taken': Signal.positive,
  'stopped': Signal.danger,
  'undoing': Signal.info,
};

bool isUnderWay(Map<String, dynamic> file) =>
    const {'looking', 'taking', 'undoing'}.contains(mapOf(file['state'])['key']);

String? nameOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['name'], mapOf(one)['name_ar']);

String? saidOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['text'], mapOf(one)['text_ar']);

StateChip stateChip(Strings strings, Map<String, dynamic> file) => StateChip(
  nameOf(strings, file['state']) ?? '',
  _signals[mapOf(file['state'])['key']] ?? Signal.none,
);

/// The days it covers, or null where it names none.
String? daysOf(BuildContext context, Map<String, dynamic> file) {
  final from = file['from'] as String?;
  final to = file['to'] as String?;
  if (from == null || to == null) return null;
  final formats = formatsOf(context);

  return isolated((from == to ? null : formats.range(from, to)) ?? formats.date(from));
}
