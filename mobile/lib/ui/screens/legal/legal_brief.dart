/// How the companies stand with the law in a few lines, on a dashboard that is about something else.
///
/// It says and it opens. Whatever has to be done about any of it is done in the Legal Center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

class LegalBrief extends StatelessWidget {
  const LegalBrief({
    super.key,
    required this.companies,
    required this.auth,
    required this.filters,
    this.beside,
  });

  /// The companies the dashboard is about, as the server held them against this reader.
  final List<int> companies;
  final AuthController auth;
  final FiltersController filters;

  /// The answer of the dashboard it is a part of. It is asked again when another one is here.
  final Object? beside;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(companies.join(',')),
    beside: beside,
    load: () => LegalRepository(auth.api).controlTowerBrief(companies: companies),
    builder: (context, answer) => _lines(context, mapOf(answer['data'])),
  );

  Widget _lines(BuildContext context, Json brief) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key) => strings('legal.tower.$key');
    if (brief['companies'] == 0) return ProseText(t('emptyBody'), style: small);

    final met = Metric.from(brief['met']);
    final more = (brief['more'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (saidOf(strings, brief['confirmed']) case final String wrong)
          _line(context, wrong, brief['link'], Urgency.danger),
        for (final row in rowsOf(brief['rows']))
          _line(
            context,
            saidOf(strings, row['said']) ?? '',
            row['link'],
            row['pressing'] == 'late' ? Urgency.danger : null,
          ),
        if (more > 0) ProseText(strings.plural('legal.tower.more', more), style: small),
        if (saidOf(strings, brief['none']) case final String quiet) ProseText(quiet, style: small),
        const Divider(height: 20),
        FigureRow(
          start: Text(t('scoreLabel'), style: small),
          end: met.isAvailable
              ? MetricText(met, kind: MetricKind.percent)
              : Text(t('scoreUnknown'), style: Theme.of(context).textTheme.labelLarge),
        ),
        if (!met.isAvailable)
          ProseText(
            met.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                strings('metric.unavailable'),
            style: small,
          ),
      ],
    );
  }

  /// One thing that wants somebody, which opens the page it is settled on where this phone has it.
  Widget _line(BuildContext context, String words, Object? address, Urgency? tone) {
    final said = SaidText((text: words, tone: tone));
    final open = legalLink(context, address as String?, auth: auth, filters: filters);

    return open == null
        ? Padding(padding: const EdgeInsets.symmetric(vertical: 6), child: said)
        : InkWell(
            onTap: open,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 44),
              child: Row(
                children: [
                  Expanded(child: said),
                  Icon(
                    Icons.chevron_right_rounded,
                    size: 20,
                    color: PremierColors.of(context).subtle,
                  ),
                ],
              ),
            ),
          );
  }
}
