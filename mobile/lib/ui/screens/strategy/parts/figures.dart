/// A figure of a company's books in the center, with the days it is of and the companies it is made of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';

/// `{id, metric, days: {start, end}, parts: [{company_id, name, metric}]}`, as every piece hands one on.
class CenterFigure extends StatelessWidget {
  const CenterFigure({
    super.key,
    required this.label,
    required this.figure,
    this.kind = MetricKind.money,
    this.onTap,
  });

  final String label;
  final Map<String, dynamic> figure;
  final MetricKind kind;

  /// Opens the page the figure comes from.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final parts = [for (final part in listOf(figure['parts'])) mapOf(part)];
    final days = daysTold(strings, mapOf(figure['days']));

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
              end: MetricText(Metric.from(figure['metric']), kind: kind, strong: true),
            ),
          ),
        ),
        if (days != null) Text(days, style: small),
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
                    end: MetricText(Metric.from(part['metric']), kind: kind),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// The days a figure is of in words, or null where it is of no days.
String? daysTold(Strings strings, Map<String, dynamic> days) {
  final (start, end) = (days['start'], days['end']);
  if (end is! String) return null;
  final formats = Formats(strings.locale.languageCode);

  return start is String && start != end
      ? strings('strategy.parts.figure.between', {
          'from': formats.date(start),
          'to': formats.date(end),
        })
      : strings('strategy.parts.figure.on', {'day': formats.date(end)});
}
