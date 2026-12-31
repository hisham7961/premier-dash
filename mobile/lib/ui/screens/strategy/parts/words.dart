/// How a page of the center writes a coded value, a day and a count, and two small things nearly every one
/// of them needs: parts under one another, and a line over a list that says what it is about.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import 'said.dart';

/// A coded value of the server, `{value, label}`, or a row that carries the label itself.
String? codedOf(Strings strings, Object? coded) => sentenceOf(strings, mapOf(coded)['label']);

String? dayOf(BuildContext context, Object? day) =>
    day is String ? formatsOf(context).date(day) : null;

/// The same in a row of a list: without the year that everybody knows.
String? dayInRow(BuildContext context, Object? day) =>
    day is String ? formatsOf(context).dayInList(day) : null;

String countOf(BuildContext context, Object? count) => switch (shareOf(count)) {
  final value? => formatsOf(context).count(value),
  null => Strings.of(context)('strategy.parts.notKnown'),
};

/// Several short things on one line, in the order they were said.
String beside(Strings strings, Iterable<String?> all) => [
  for (final one in all)
    if (one != null && one.isNotEmpty) one,
].join(strings.isArabic ? '، ' : ', ');

/// A coded value as a chip.
Widget codedChip(BuildContext context, Object? coded, Signal Function(Object? value) signal) =>
    StateChip(codedOf(Strings.of(context), coded) ?? '', signal(mapOf(coded)['value']));

/// Rows under one another in a page of their own.
class PartsBelow extends StatelessWidget {
  const PartsBelow(this.children, {super.key, this.spacing = 14});

  final List<Widget> children;
  final double spacing;

  @override
  Widget build(BuildContext context) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: spacing, children: children);
}

/// What a list is about, over it: a [CenterList] has a title and no line under it.
class ListNote extends StatelessWidget {
  const ListNote(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}
