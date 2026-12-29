/// What a group comes to by the latest report that was worked out on the whole of it, and the way to ask for the next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/market_pieces.dart' show openAndReturn;
import 'group_pieces.dart';
import 'report_asking.dart';
import 'report_screen.dart';

class LatestReport extends StatelessWidget {
  const LatestReport(this.desk, {super.key});

  final GroupDesk desk;

  /// The latest one with figures, of the whole group before one of a part of it.
  Json? get _latest {
    final reports = [
      for (final report in rowsOf(desk.group['reports']))
        if (isWorkedOut(report)) report,
    ];

    return reports.where((one) => codeOf(one['reach']) == 'group').firstOrNull ??
        reports.firstOrNull;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final ask = [if (AskForReport.isOffered(desk)) AskForReport(desk)];
    final latest = _latest;
    if (latest == null || !desk.seesFigures) {
      return GroupLead(
        name: desk.nameIn(strings),
        about: switch (mapOrNull(desk.group['head'])) {
          final head? => strings('consolidation.groups.head', {'company': named(head['name'])}),
          null => null,
        },
        reading: rowsOf(desk.group['reports']).isEmpty
            ? strings('consolidation.overview.noReports')
            : null,
        under: ask,
      );
    }

    final id = idOf(latest['id']);
    final period = mapOf(latest['period']);

    return AsyncSection<Json>(
      key: ValueKey(id),
      load: () => desk.repository.report(id),
      shape: const LeadShape(),
      builder: (context, report) => GroupLead(
        name: said(strings, latest['kind']),
        about: [
          desk.nameIn(strings),
          strings('consolidation.report.result'),
          ?formatsOf(context).range('${period['from']}', '${period['to']}'),
        ].join('  ·  '),
        state: standingMark(strings, latest),
        metric: totalled(report, 'result'),
        onOpen: () => openAndReturn(context, GroupReportScreen(desk: desk, report: id)),
        under: [
          ?totalsAgainst(
            strings,
            report,
            const ['income', 'expenses'],
            {'expenses': context.shades.critical},
          ),
          ...ask,
        ],
      ),
    );
  }
}
