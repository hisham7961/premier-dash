/// Every report asked for on a group, the newest first, of one kind or of both.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../legal/market_pieces.dart' show FindList;
import '../legal/paper_pieces.dart' show RecordHead;
import 'group_pieces.dart';
import 'report_asking.dart';

class GroupReportsScreen extends StatelessWidget {
  const GroupReportsScreen({super.key, required this.desk});

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('consolidation.tabs.${GroupPart.reports.name}'),
      regions: (context, desk) => [
        RecordHead(title: desk.nameIn(strings), lines: [strings('consolidation.reports.subtitle')]),
        if (AskForReport.isOffered(desk)) AskForReport(desk),
        _Asked(desk),
      ],
    );
  }
}

/// The two kinds are chosen between and never stand under one name: a combined view is not a
/// consolidated financial statement.
class _Asked extends StatefulWidget {
  const _Asked(this.desk);

  final GroupDesk desk;

  @override
  State<_Asked> createState() => _AskedState();
}

class _AskedState extends State<_Asked> {
  String? _kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.reports.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceMenu<String?>(
          label: word('kind'),
          value: _kind,
          choices: [
            for (final kind in const [null, 'combined', 'formal']) (kind, word(kind ?? 'both')),
          ],
          onChanged: (kind) => setState(() => _kind = kind),
        ),
        FindList(
          key: ValueKey(_kind),
          ask: (query) => widget.desk.repository.reports(kind: _kind, page: query['page'] as int),
          row: (report, _) => ReportTile(widget.desk, report),
          none: (_) =>
              _kind == null ? strings('consolidation.overview.noReports') : word('noneOfKind'),
        ),
      ],
    );
  }
}
