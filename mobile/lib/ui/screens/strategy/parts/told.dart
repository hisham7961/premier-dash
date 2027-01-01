/// What several pieces of the center say in the same way: sentences, days, counts and shares as text, and
/// figures under one another with the reason where one is missing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../widgets/figure_text.dart' show proseFromTheRight;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'facts.dart' show kindOf;
import 'said.dart';

String notKnown(BuildContext context) => Strings.of(context)('strategy.parts.notKnown');

String? sentence(BuildContext context, Object? said) => sentenceOf(Strings.of(context), said);

/// The same set apart in a line, in the direction of the language it is said in and not in that of its first letter: one
/// that begins with a name of the other language fell apart round it. What somebody typed stands alike in both languages
/// and keeps its own direction.
String? sentenceApart(BuildContext context, Object? said) {
  final words = sentence(context, said);
  if (words == null) return null;

  final isArabic = Strings.of(context).isArabic;
  final both = mapOf(said is Map && said['said'] != null ? said['said'] : said);
  final isOurs = both['text'] != both['text_ar'] && words == both[isArabic ? 'text_ar' : 'text'];
  if (!isOurs) return isolated(words);

  return isArabic ? '\u2067${proseFromTheRight(words)}\u2069' : '\u2066$words\u2069';
}

/// The words for a severity.
String gravity(BuildContext context, String severity) =>
    Strings.of(context)('strategy.parts.severity.$severity');

String? moment(BuildContext context, Object? at) =>
    at is String ? formatsOf(context).dateTime(at) : null;

/// The same in a row of a list, without the year everybody knows.
String? momentInRow(BuildContext context, Object? at) =>
    at is String ? formatsOf(context).momentInList(at) : null;

String? dayOf(BuildContext context, Object? on) =>
    on is String ? formatsOf(context).date(on) : null;

String countOf(BuildContext context, Object? number) => switch (shareOf(number)) {
  final value? => formatsOf(context).count(value),
  null => notKnown(context),
};

/// A share as it was worked out, with two places at the most.
String shareIn(BuildContext context, Object? percent) =>
    valueText(Strings.of(context), percent, 'percent') ?? notKnown(context);

/// What a lever is moved by, with its sign.
String signedShare(BuildContext context, Object? percent) => switch (Decimal.tryParse('$percent')) {
  final value? => isolated(
    '${const MoneyFormat().format(value, decimals: placesOf(percent).clamp(0, 2), signed: true)}%',
  ),
  null => notKnown(context),
};

/// How the server names the kind of a figure, as a part of the center draws it.
MetricKind kindIn(Object? kind, Metric metric) =>
    kind == 'percentage' ? MetricKind.percent : kindOf({'kind': kind}, metric);

/// A few figures about one thing under one another. Why one is missing stands beneath, once, and names it
/// where it is not true of all of them.
class FiguresOf extends StatelessWidget {
  const FiguresOf(this.figures, {super.key, this.kind, this.beneath = const []});

  /// What each is called and the figure as the server sent it.
  final List<(String, Object?)> figures;
  final Object? kind;

  /// Rows that stand with them.
  final List<Widget> beneath;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final read = [for (final (label, figure) in figures) (label, Metric.from(figure))];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        for (final (label, metric) in read)
          FigureRow(
            start: Text(label, style: small),
            end: MetricText(metric, kind: kindIn(kind, metric)),
          ),
        ...beneath,
        SaidLines(notesOf(strings, read), isQuiet: true),
      ],
    );
  }
}

/// Why some of these figures are missing and what others rest on, each sentence once.
List<String> notesOf(Strings strings, List<(String, Metric)> figures) => [
  for (final note in figureNotes(figures, strings, basis: true))
    note.all
        ? note.text
        : '${note.labels.map(isolated).join(strings.isArabic ? '، ' : ', ')}: ${note.text}',
];
