/// The papers of a case that only some people may know of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated, written;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart';
import 'form_asks.dart';
import 'paper_pieces.dart';

/// The papers of a case that only some people may know of.
///
/// Drawn only for somebody who may read them. To anybody else the section itself would say that
/// there is something here.
class CasePapers extends StatefulWidget {
  const CasePapers({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  State<CasePapers> createState() => _CasePapersState();
}

class _CasePapersState extends State<CasePapers> {
  final _section = GlobalKey<AsyncSectionState<List<Json>>>();

  Future<void> _again(Object _) async => _section.currentState?.refresh();

  Future<void> _isMarked(Object answer) async {
    final copies = answer is Json ? answer['redacted_copies_marked'] : null;
    if (copies is int && copies > 0) {
      sayDone(context, Strings.of(context)('legal.case.papers.copiesToo', {'count': '$copies'}));
    }

    return _again(answer);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (desk, one) = (widget.desk, widget.one);

    return AsyncSection<List<Json>>(
      key: _section,
      load: () => casesOf(desk).privilegedPapers(idOf(one['id'])),
      rows: 1,
      called: strings('legal.case.papers.title'),
      builder: (context, papers) => Tile(
        title: strings('legal.case.papers.title'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (papers.isEmpty) Text(strings('legal.case.papers.none')),
            for (final paper in papers) ...[
              EntryRow(
                name: caseName(strings, paper),
                state: paper['is_redacted_copy'] == true
                    ? NewsMark(strings('legal.room.paper.redacted'))
                    : null,
                about: [
                  if (paper['privilege_reason'] case final why?) written('$why'),
                  together(strings, [
                    inLanguage(
                      strings,
                      paper['classification_label'],
                      paper['classification_label_ar'],
                    ),
                    strings('legal.case.papers.markedBy', {
                      'name': named(paper['privileged_by']),
                      'date': isolated(formats.date('${paper['privileged_at'] ?? ''}')),
                    }),
                  ]),
                ].join('\n'),
              ),
              if (desk.mayFile)
                ActRow([
                  RecordAct.asking(
                    strings('legal.case.papers.lift'),
                    () => liftPaperSheet(strings, desk, paper),
                    quiet: true,
                  ),
                ], done: _again),
            ],
            SmallWords([strings('legal.case.papers.note')]),
            if (desk.mayFile)
              ActRow([
                RecordAct(
                  strings('legal.case.papers.mark'),
                  () => sheetOf(context, casesOf(desk).documents, (all) {
                    final marked = {for (final paper in papers) paper['id']};

                    return markPaperSheet(strings, desk, one, [
                      for (final paper in all)
                        if (!marked.contains(paper['id'])) paper,
                    ]);
                  }),
                ),
              ], done: _isMarked),
          ],
        ),
      ),
    );
  }
}
