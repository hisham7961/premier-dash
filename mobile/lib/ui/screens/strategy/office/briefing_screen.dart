/// The briefing of today, and how this reader wants to be told of the ones to come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow;
import '../strategy_page.dart';
import 'brief_body.dart';
import 'brief_work.dart';
import 'office_parts.dart';
import 'telling_part.dart';
import 'write_brief.dart';

class BriefingScreen extends StatefulWidget {
  const BriefingScreen({super.key, required this.auth, required this.filters, this.show});

  final AuthController auth;
  final FiltersController filters;

  /// What a link opens it on: `settings`, or the day.
  final String? show;

  @override
  State<BriefingScreen> createState() => _BriefingScreenState();
}

class _BriefingScreenState extends State<BriefingScreen> {
  late String _show = widget.show == 'settings' ? 'settings' : 'today';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.briefing',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        ProseText(say(context, 'briefing.subtitle'), style: Theme.of(context).textTheme.bodySmall),
        CenterTabs(
          tabs: [
            for (final one in const ['today', 'settings']) (one, say(context, 'briefing.$one')),
          ],
          value: _show,
          onChanged: (show) => setState(() => _show = show),
        ),
        if (_show == 'settings')
          HowToldPart(key: const ValueKey('settings'), desk: desk)
        else
          AsyncSection<Json>(
            key: const ValueKey('today'),
            load: desk.repository.today,
            rows: 6,
            panel: true,
            builder: (context, today) => _today(context, today, desk),
          ),
      ];
    },
  );

  Widget _today(BuildContext context, Json today, OfficeDesk desk) {
    final grave = rowsOf(today['grave']);
    final brief = mapOrNull(today['brief']);
    // How the last look ended. That nothing is listed says something only beside that.
    final looked = mapOrNull(today['looked']);

    return PartsBelow([
      if (grave.isNotEmpty || looked != null)
        RowsCard(
          title: say(context, 'briefing.grave'),
          note: grave.isEmpty ? null : say(context, 'briefing.graveNote'),
          rows: [for (final one in grave) _GraveRow(one, desk: desk)],
          foot: [
            if (looked != null) SaidLines(looked['said']),
            if (looked?['at'] case final last?)
              ProseText(
                say(context, 'briefing.lookedAt', {'at': at(context, last)}),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
      WaitingCard(mapOf(today['waiting']), desk: desk),
      if (brief != null) ...[
        BriefHead(brief, desk: desk, isOnItsOwn: false),
        BriefBody(brief, desk: desk),
      ] else
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              ProseText(say(context, 'briefing.none')),
              WriteBrief(desk: desk),
            ],
          ),
        ),
    ]);
  }
}

/// Something critical, who took it on, and one button to do so. Taken on, nobody else is asked.
class _GraveRow extends StatelessWidget {
  const _GraveRow(this.one, {required this.desk});

  final Json one;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) => RowTile(
    title: sentence(context, one['said']) ?? sentence(context, one['title']) ?? '',
    chips: [if (one['severity'] case final String severity) SeverityChip(severity)],
    lines: [
      say(context, 'brief.written', {'at': at(context, one['made_at'])}),
      takenBy(context, mapOf(one['marks'])),
    ],
    onTap: desk.tap(context, one['link'] as String?),
    children: [if (!isTaken(one)) ActBar(first: takeOnAct(context, one['id'], desk))],
  );
}
