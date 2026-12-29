/// Every report asked for on a group, the newest first, of one kind or of both.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'group_pieces.dart';
import 'latest_report.dart';

class GroupReportsScreen extends StatelessWidget {
  const GroupReportsScreen({super.key, required this.desk});

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('consolidation.tabs.${GroupPart.reports.name}'),
      regions: (context, desk) => [_Asked(desk)],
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
    final desk = widget.desk;
    String word(String key) => strings('consolidation.reports.$key');

    return Sides([
      LatestReport(desk),
      Aside(
        AsyncSection<Json>(
          key: ValueKey(_kind),
          load: () => _ask(1),
          shape: Shape.rows(4),
          builder: (context, answer) => PagedCard(
            first: answer,
            about: word('subtitle'),
            head: [
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: Segments<String?>(
                  isWide: true,
                  choices: [
                    for (final kind in const [null, 'combined', 'formal'])
                      (kind, word(kind ?? 'both')),
                  ],
                  chosen: _kind,
                  onChoose: (kind) => setState(() => _kind = kind),
                ),
              ),
            ],
            page: _ask,
            row: (report) => ReportTile(desk, report),
            empty: _kind == null ? strings('consolidation.overview.noReports') : word('noneOfKind'),
          ),
        ),
      ),
    ]);
  }

  Future<Json> _ask(int page) => widget.desk.repository.reports(kind: _kind, page: page);
}
