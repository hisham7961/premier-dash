/// The structure of a group, its policy or its accounts: what is in force today in full, what is
/// being prepared, and every version there has been.
///
/// A version is never changed once it is decided, so what a report was worked out with can always be
/// read again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart' show RowTile, RowsCard;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show LinkText, RecordHead;
import 'drafting.dart';
import 'group_pieces.dart';
import 'paper_screen.dart';

class VersionsScreen extends StatelessWidget {
  const VersionsScreen({super.key, required this.desk, required this.kind});

  final GroupDesk desk;

  /// One of [GroupPart.governing].
  final GroupPart kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('consolidation.tabs.${kind.name}'),
      whole: true,
      regions: (context, desk) {
        final hand = mapOrNull(mapOf(desk.group['in_hand'])[kind.governs]);
        final governs = mapOrNull(mapOf(desk.group['governs'])[kind.governs]);

        return [
          RecordHead(
            title: desk.nameIn(strings),
            lines: [strings('consolidation.versions.subtitle.${kind.name}')],
          ),
          if (hand != null)
            RowsCard(
              title: strings('consolidation.versions.inHand'),
              rows: [
                _version(context, desk, hand, [_preparedBy(context, hand)]),
              ],
            )
          // One at a time: two drafts could each undo what the other one says.
          else if (desk.prepares)
            NewPaper(desk, kind),
          if (governs != null)
            _InForce(desk, kind, governs)
          else
            GroupRows(rows: const [], empty: strings('consolidation.overview.none.${kind.name}')),
          AsyncSection<Json>(
            load: () => desk.repository.papers(kind),
            builder: (context, answer) => rowsOf(answer['data']).isEmpty
                ? const SizedBox.shrink()
                : PagedCard(
                    title: strings('consolidation.versions.all'),
                    first: answer,
                    page: (page) => desk.repository.papers(kind, page: page),
                    row: (paper) => _version(context, desk, paper, [
                      strings('consolidation.versions.inForceFrom', {
                        'on': _date(context, paper['effective_from']),
                      }),
                      _preparedBy(context, paper),
                      if (paper['decided_at'] != null)
                        strings('consolidation.versions.decidedBy', {
                          'name': named(paper['decided_by']),
                          'on': _date(context, paper['decided_at']),
                        }),
                    ]),
                    empty: '',
                  ),
          ),
        ];
      },
    );
  }

  Widget _version(BuildContext context, GroupDesk desk, Json paper, List<String> lines) => RowTile(
    title: paperNamed(context, kind, paper),
    chips: [StatusOf(paper['status'])],
    lines: lines,
    onTap: () =>
        openAndReturn(context, PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id']))),
  );

  String _date(BuildContext context, Object? at) => isolated(formatsOf(context).date('$at'));

  String _preparedBy(BuildContext context, Json paper) => Strings.of(context)(
    'consolidation.overview.writtenBy',
    {'name': named(paper['prepared_by']), 'on': _date(context, paper['prepared_at'])},
  );
}

/// The version in force, whole, under which one it is and who approved it.
class _InForce extends StatelessWidget {
  const _InForce(this.desk, this.kind, this.version);

  final GroupDesk desk;
  final GroupPart kind;
  final Json version;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(
          strings('consolidation.overview.inForce', {
            'version': formats.count(countOf(version['number'])),
            'from': isolated(formats.date('${version['effective_from']}')),
            'name': named(version['decided_by']),
          }),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        LinkText(
          strings('consolidation.versions.open'),
          onTap: () => openAndReturn(
            context,
            PaperScreen(desk: desk, kind: kind, paper: idOf(version['id'])),
          ),
        ),
        GroupRecord(
          key: ValueKey(version['id']),
          load: () => desk.repository.paper(kind, idOf(version['id'])),
          rows: 6,
          regions: (context, paper) => [paperBody(desk, kind, paper)],
        ),
      ],
    );
  }
}
