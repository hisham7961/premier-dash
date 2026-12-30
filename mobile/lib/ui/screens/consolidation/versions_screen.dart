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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/market_pieces.dart' show openAndReturn;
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
          GroupLead(
            name: governs == null
                ? strings('consolidation.overview.none.${kind.name}')
                : strings('consolidation.versions.nth', {
                    'n': isolated(formatsOf(context).count(countOf(governs['number']))),
                  }),
            about: desk.nameIn(strings),
            reading: governs == null
                ? strings('consolidation.versions.subtitle.${kind.name}')
                : strings('consolidation.versions.governs', {
                    'from': _date(context, governs['effective_from']),
                    'name': named(governs['decided_by']),
                  }),
            onOpen: governs == null ? null : () => _open(context, desk, governs),
            under: [
              // One at a time: two drafts could each undo what the other one says.
              if (hand == null && desk.prepares) NewPaper(desk, kind),
            ],
          ),
          if (hand != null)
            Tile(
              rank: Rank.signal,
              title: strings('consolidation.versions.inHand'),
              child: _version(context, desk, hand, [
                if (hand['effective_from'] != null) _inForceFrom(context, hand),
                _preparedBy(context, hand),
              ]),
            ),
          if (governs != null)
            GroupRecord(
              key: ValueKey(governs['id']),
              load: () => desk.repository.paper(kind, idOf(governs['id'])),
              shape: Shape.rows(4),
              regions: (context, paper) => paperBody(desk, kind, paper),
            ),
          Aside(
            AsyncSection<Json>(
              load: () => desk.repository.papers(kind),
              shape: Shape.rows(3),
              // The one in force and the one being prepared stand over this already: the list is for those before them.
              builder: (context, answer) =>
                  rowsOf(answer['data']).every(
                    (paper) =>
                        [governs, hand].any((one) => one != null && one['id'] == paper['id']),
                  )
                  ? const SizedBox.shrink()
                  : PagedCard(
                      title: strings('consolidation.versions.all'),
                      about: strings('consolidation.versions.subtitle.${kind.name}'),
                      first: answer,
                      page: (page) => desk.repository.papers(kind, page: page),
                      row: (paper) => _version(context, desk, paper, [
                        _inForceFrom(context, paper),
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
          ),
        ];
      },
    );
  }

  Future<void> _open(BuildContext context, GroupDesk desk, Json paper) =>
      openAndReturn(context, PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id'])));

  Widget _version(BuildContext context, GroupDesk desk, Json paper, List<String> lines) => EntryRow(
    name: paperNamed(context, kind, paper),
    state: codeOf(paper['status']) == 'approved'
        ? null
        : statusOf(Strings.of(context), paper['status']),
    about: lines.join('  ·  '),
    goesOn: true,
    onTap: () => _open(context, desk, paper),
  );

  String _date(BuildContext context, Object? at) => isolated(formatsOf(context).date('$at'));

  String _inForceFrom(BuildContext context, Json paper) => Strings.of(context)(
    'consolidation.versions.inForceFrom',
    {'on': _date(context, paper['effective_from'])},
  );

  String _preparedBy(BuildContext context, Json paper) => Strings.of(context)(
    'consolidation.overview.writtenBy',
    {'name': named(paper['prepared_by']), 'on': _date(context, paper['prepared_at'])},
  );
}
