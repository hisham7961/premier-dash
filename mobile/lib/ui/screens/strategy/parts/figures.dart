/// A figure of a company's books in the center, with the days it is of and the companies it is made of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'facts.dart';
import 'said.dart';

/// `{id, kind, metric, days: {start, end}, parts: [{company_id, name, metric}]}`, as every piece hands one on.
class CenterFigure extends StatelessWidget {
  const CenterFigure({
    super.key,
    required this.label,
    required this.figure,
    this.kind,
    this.source,
    this.asOf,
    this.stale,
    this.onTap,
  });

  final String label;
  final Map<String, dynamic> figure;

  /// How it is written, where the figure does not say it itself.
  final MetricKind? kind;

  /// Where it is from, in words: a sentence of the server or one of the page.
  final Object? source;
  final String? asOf;

  /// As [Freshness] takes it.
  final Object? stale;

  /// Opens the page the figure comes from.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final parts = [for (final part in listOf(figure['parts'])) mapOf(part)];
    final days = daysTold(strings, figure['days']);
    final metric = Metric.from(figure['metric']);
    final notes = [
      for (final note in figureNotes([(label, metric)], strings, basis: true)) note.text,
    ];
    final ofParts = [
      for (final note in figureNotes(
        [for (final part in parts) ('${part['name'] ?? ''}', Metric.from(part['metric']))],
        strings,
        basis: true,
      ))
        if (!notes.contains(note.text))
          note.all
              ? note.text
              : '${note.labels.map(isolated).join(strings.isArabic ? '، ' : ', ')}: ${note.text}',
    ];
    final isOld = stale != null && stale != false;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: onTap == null ? 0 : 48),
            child: FigureRow(
              start: Text(label),
              end: MetricText(metric, kind: kind ?? kindOf(figure, metric), strong: true),
            ),
          ),
        ),
        SaidLines(notes, isQuiet: true),
        if (days != null) Text(days, style: small),
        if (sentenceOf(strings, source) case final from?)
          ProseText(strings('strategy.parts.figure.source', {'source': from}), style: small),
        if (asOf != null || isOld) Freshness(asOf: asOf, stale: stale),
        // One company behind the figure is the company itself, and nothing to unfold.
        if (parts.length > 1)
          Folded(
            bare: true,
            title: strings('strategy.parts.figure.parts'),
            children: [
              for (final part in parts)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: FigureRow(
                    start: Text(isolated('${part['name'] ?? ''}')),
                    end: MetricText(
                      Metric.from(part['metric']),
                      kind: kind ?? kindOf(figure, Metric.from(part['metric'])),
                    ),
                  ),
                ),
              SaidLines(ofParts, isQuiet: true),
            ],
          ),
      ],
    );
  }
}

(String, String)? _spanOf(Object? days) {
  final (start, end) = switch (days) {
    final String day => (day, day),
    {'start': final Object? from, 'end': final Object? to} => (from ?? to, to ?? from),
    {'end': final Object? to} => (to, to),
    _ => (null, null),
  };

  return start is String && end is String ? (start, end) : null;
}

/// The days something is of, as a line of its own: `{start, end}` or a day. Null where it is of no days.
/// Inside a sentence they are [daysNamed].
String? daysTold(Strings strings, Object? days) {
  final formats = Formats(strings.locale.languageCode);

  return switch (_spanOf(days)) {
    null => null,
    (final start, final end) when start == end => strings('strategy.parts.figure.on', {
      'day': formats.date(end),
    }),
    (final start, final end) => strings('strategy.parts.figure.between', {
      'from': formats.date(start),
      'to': formats.date(end),
    }),
  };
}

/// The same days as a name, for a sentence that brings its own preposition: "About {days}".
String? daysNamed(Strings strings, Object? days) => switch (_spanOf(days)) {
  null => null,
  (final start, final end) => Formats(strings.locale.languageCode).range(start, end),
};
