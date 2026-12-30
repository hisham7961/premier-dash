/// One draft beside the approved rule it would replace: what each says, and the two passages they were
/// taken from. It decides nothing: a draft is reviewed on its own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/panes.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'changed_text.dart';
import 'compliance_pieces.dart' show LinkLine;
import 'law_pieces.dart';
import 'paper_pieces.dart';

class BesideTheLaw extends StatelessWidget {
  const BesideTheLaw(this.line, {super.key, required this.desk});

  /// `{ draft, approved, others, says, differs, passages }`.
  final Json line;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final says = mapOf(line['says']);
    final approved = mapOrNull(line['approved']);
    final passages = mapOrNull(line['passages']);

    Widget rule(Json rule, String key) {
      final from = rule['effective_from'];

      return LinkLine(
        strings('legal.lawSearch.beside.$key${from == null ? 'NoDay' : ''}', {
          'name': named(titleIn(strings, rule)),
          if (from is String) 'date': isolated(formatsOf(context).date(from)),
        }),
        () => openRule(context, desk, rule['version_id']),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StatusChip(
            saidOf(strings, says) ?? '',
            tone: switch (says['code']) {
              'differs' || 'several' || 'later' => colors.warning,
              'new' => colors.info,
              _ => null,
            },
          ),
        ),
        if (approved != null) rule(approved, 'approved'),
        for (final other in rowsOf(line['others']))
          rule(other, approved == null ? 'other' : 'also'),
        if (rowsOf(line['differs']).isNotEmpty) DifferenceLines(line['differs']),
        if (passages != null)
          LinkLine(
            strings('legal.lawSearch.beside.passages'),
            () => openPage<void>(context, _Passages(passages)),
          ),
      ],
    );
  }
}

/// The two passages place by place, on a page of their own: they are too long for a row.
class _Passages extends StatelessWidget {
  const _Passages(this.compared);

  /// `{ passages: [{ kind, label, before, after, parts }], same, shortened }`.
  final Json compared;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final same = (compared['same'] as num?)?.toInt() ?? 0;
    final rest = compared['shortened'] == true
        ? strings('legal.change.shortened')
        : same > 0
        ? strings.plural('legal.change.same', same)
        : null;

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.lawSearch.beside.passages'))),
      body: ListView(
        padding: pageRoom(context),
        children: [
          Panel(
            title: strings('legal.lawSearch.beside.passages'),
            rows: [
              for (final passage in rowsOf(compared['passages']))
                PanelRow(children: [Passage(passage)]),
              if (rest != null) PanelRow(children: [ProseText(rest)]),
            ],
          ),
        ],
      ),
    );
  }
}
